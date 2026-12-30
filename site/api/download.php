<?php
/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · download.php — session-gated download gateway
   Requires a signed-in session (Jinniu ID or e-mail code), then
   302-redirects to the matching release asset. Signed-out users
   get 401 and never receive a download URL.
     ?p=win|mac|linux   → CC Switch (upstream) latest release asset
     ?p=source          → JN-ClaudeCode repository
     ?p=jncc            → JN-ClaudeCode latest OTA artifact (.zip)
     ?p=release         → JN-ClaudeCode latest release page
   ═══════════════════════════════════════════════════════════════ */
require __DIR__ . "/bootstrap.php";

if (empty($_SESSION["uid"])) {
    json_out(["ok" => false, "code" => "auth_required"], 401);
}

$p     = (string) ($_GET["p"] ?? "");
$ota   = $GLOBALS["CONFIG"]["ota"];
$repo  = (string) $ota["repo"];
$api   = rtrim((string) $ota["github_api"], "/");

function gh_release(string $api, string $repo, string $cacheKey): array
{
    $dir  = __DIR__ . "/cache";
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $file = $dir . "/" . preg_replace('/[^a-z0-9_-]/i', "_", $cacheKey) . ".json";
    if (is_file($file) && (time() - filemtime($file)) < 300) {
        $d = json_decode((string) file_get_contents($file), true);
        if (is_array($d)) return $d;
    }
    $ch = curl_init($api . "/repos/" . $repo . "/releases/latest");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => ["User-Agent: JN-ClaudeCode/1.0", "Accept: application/vnd.github+json"],
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    $d = json_decode((string) $body, true);
    if (!is_array($d)) $d = [];
    @file_put_contents($file, json_encode($d), LOCK_EX);
    return $d;
}

function pick_asset(array $assets, array $patterns): ?string
{
    foreach ($patterns as $pat) {
        foreach ($assets as $a) {
            $name = strtolower((string) ($a["name"] ?? ""));
            if (preg_match($pat, $name) && !empty($a["browser_download_url"])) {
                return (string) $a["browser_download_url"];
            }
        }
    }
    return null;
}

if ($p === "source") {
    header("Location: https://github.com/" . $repo, true, 302);
    exit;
}
if ($p === "release") {
    header("Location: https://github.com/" . $repo . "/releases", true, 302);
    exit;
}
if ($p === "jncc") {
    $rel = gh_release($api, $repo, "jncc_rel");
    $url = pick_asset($rel["assets"] ?? [], ['/\.zip$/']);
    $url = $url ?: ("https://github.com/" . $repo . "/releases");
    header("Location: " . $url, true, 302);
    exit;
}

$cc = gh_release($api, "farion1231/cc-switch", "ccswitch_rel");
$assets = $cc["assets"] ?? [];
$patterns = [];
if ($p === "win") {
    $patterns = ['/windows.*\.msi$/', '/windows.*\.exe$/', '/\.msi$/'];
} elseif ($p === "mac") {
    $patterns = ['/macos.*\.dmg$/', '/\.dmg$/'];
} elseif ($p === "linux") {
    $patterns = ['/linux.*(x86_64|x64|amd64).*\.appimage$/', '/\.appimage$/', '/\.deb$/'];
}
$url = $patterns ? pick_asset($assets, $patterns) : null;
if ($url === null) {
    /* graceful fallback: the upstream release page */
    $url = "https://github.com/farion1231/cc-switch/releases/latest";
}
header("Location: " . $url, true, 302);
exit;
