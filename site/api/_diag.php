<?php
require __DIR__ . "/bootstrap.php";
$out = [];
$ch = curl_init("https://api.github.com/repos/JenicoLHJ/JN-ClaudeCode/releases/latest");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ["User-Agent: diag"], CURLOPT_SSL_VERIFYPEER => true]);
$b = curl_exec($ch);
$out["github_status"] = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$out["github_error"] = curl_error($ch);
$out["github_len"] = strlen((string) $b);
curl_close($ch);
$out["openssl"] = defined("OPENSSL_VERSION_TEXT") ? OPENSSL_VERSION_TEXT : null;
$out["php"] = PHP_VERSION;
try {
    $pdo = db();
    $out["db"] = "ok";
    $out["tables"] = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $out["db_error"] = substr($e->getMessage(), 0, 200);
}
$cd = __DIR__ . "/cache";
$out["cache_dir"] = is_dir($cd) ? (is_writable($cd) ? "writable" : "not-writable") : "missing";
$out["session_cookie_https"] = jn_is_https() ? "yes" : "no";
$out["host"] = $_SERVER["HTTP_HOST"] ?? null;
echo json_encode($out, JSON_UNESCAPED_UNICODE);
