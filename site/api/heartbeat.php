<?php
/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · heartbeat.php — GitHub OTA monitor
   Clients poll this endpoint every 60 s (the heartbeat). The
   server re-checks GitHub Releases at most once per 60 s too,
   using ETag conditional requests (304 responses are rate-limit
   free) and a file cache, so the whole audience shares one
   upstream poll. Falls back to stale cache when GitHub is
   unreachable (common from some networks) instead of failing.
   ═══════════════════════════════════════════════════════════════ */
require __DIR__ . "/bootstrap.php";

if (($_SERVER["REQUEST_METHOD"] ?? "") !== "GET") {
    json_out(["ok" => false, "code" => "server"], 405);
}

function jn_vercmp(string $a, string $b): int
{
    $clean = static function (string $v): array {
        $v = preg_replace('/[^0-9.]/', "", $v);
        $p = array_map("intval", explode(".", $v));
        return array_pad($p, 3, 0);
    };
    return $clean($a) <=> $clean($b);
}

$ota     = $GLOBALS["CONFIG"]["ota"];
$current = "0.0.0";
$versionFile = dirname(__DIR__) . "/version.json";
if (is_file($versionFile)) {
    $v = json_decode((string) file_get_contents($versionFile), true);
    if (is_array($v) && !empty($v["version"])) $current = (string) $v["version"];
}

$cacheDir  = __DIR__ . "/cache";
$cacheFile = $cacheDir . "/ota.json";
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
$cache = is_file($cacheFile) ? json_decode((string) file_get_contents($cacheFile), true) : null;
if (!is_array($cache)) $cache = ["fetched_at" => 0, "etag" => null, "data" => null];

$ttl   = max(30, (int) ($ota["heartbeat_cache_seconds"] ?? 60));
$now   = time();
$age   = $now - (int) $cache["fetched_at"];
$stale = false;

if (!($cache["data"] !== null && $age < $ttl)) {
    /* ---- re-check GitHub ---- */
    $url     = rtrim((string) $ota["github_api"], "/") . "/repos/" . $ota["repo"] . "/releases/latest";
    $headers = ["User-Agent: JN-ClaudeCode-OTA/1.0", "Accept: application/vnd.github+json"];
    if (!empty($cache["etag"])) $headers[] = "If-None-Match: " . $cache["etag"];

    $respHeaders = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_HEADERFUNCTION => static function ($_ch, $h) use (&$respHeaders) {
            if (stripos($h, "etag:") === 0) $respHeaders["etag"] = trim(substr($h, 5));
            return strlen($h);
        },
    ]);
    $body   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $cerr   = curl_error($ch);
    curl_close($ch);

    if ($status === 304) {
        $cache["fetched_at"] = $now;
        @file_put_contents($cacheFile, json_encode($cache), LOCK_EX);
    } elseif ($status === 200) {
        $rel = json_decode((string) $body, true);
        if (is_array($rel) && !empty($rel["tag_name"])) {
            $zip = null;
            foreach (($rel["assets"] ?? []) as $a) {
                if (substr(strtolower((string) ($a["name"] ?? "")), -4) === ".zip") {
                    $zip = $a["browser_download_url"] ?? null;
                    break;
                }
            }
            $data = [
                "tag"          => (string) $rel["tag_name"],
                "published_at" => $rel["published_at"] ?? null,
                "html_url"     => $rel["html_url"] ?? ("https://github.com/" . $ota["repo"] . "/releases"),
                "zip"          => $zip,
            ];
            $prevTag = $cache["data"]["tag"] ?? null;
            $cache   = ["fetched_at" => $now, "etag" => $respHeaders["etag"] ?? null, "data" => $data];
            @file_put_contents($cacheFile, json_encode($cache), LOCK_EX);

            if ($prevTag !== null && $prevTag !== $data["tag"]) {
                try {
                    $pdo = db();
                    $pdo->prepare(
                        "INSERT INTO jn_ota_events (event, version, detail, created_at)
                         VALUES ('new_release', ?, ?, NOW())"
                    )->execute([$data["tag"], $prevTag . " -> " . $data["tag"]]);
                } catch (Throwable $e) {
                    /* OTA event log is best-effort */
                }
            }
        } elseif ($status === 404) {
            /* No releases published yet — current version is the latest. */
            $cache["data"] = [
                "tag"          => "v" . $current,
                "published_at" => null,
                "html_url"     => "https://github.com/" . $ota["repo"] . "/releases",
                "zip"          => null,
            ];
            $cache["fetched_at"] = $now;
            @file_put_contents($cacheFile, json_encode($cache), LOCK_EX);
        } else {
            jn_debug_log("ota-github", "status=" . $status . " curl=" . $cerr);
        }
    } else {
        jn_debug_log("ota-github", "status=" . $status . " curl=" . $cerr);
    }

    if ($cache["data"] === null || (time() - (int) $cache["fetched_at"]) >= $ttl + 3600) {
        if ($cache["data"] === null) {
            json_out([
                "ok"       => false,
                "status"   => "unreachable",
                "current"  => $current,
                "latest"   => $current,
                "checked_at" => date("c"),
            ]);
        }
        $stale = true;
    }
}

$data   = $cache["data"];
$latest = ltrim((string) ($data["tag"] ?? ("v" . $current)), "vV");
if ($latest === "") $latest = $current;

json_out([
    "ok"               => true,
    "status"           => $stale ? "stale" : "ok",
    "current"          => $current,
    "latest"           => $latest,
    "update_available" => jn_vercmp($latest, $current) > 0,
    "html_url"         => $data["html_url"] ?? ("https://github.com/" . $ota["repo"] . "/releases"),
    "zip_url"          => $data["zip"] ?? null,
    "published_at"     => $data["published_at"] ?? null,
    "checked_at"       => date("c", (int) $cache["fetched_at"]),
]);
