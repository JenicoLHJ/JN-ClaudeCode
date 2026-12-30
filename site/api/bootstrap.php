<?php
/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · bootstrap.php
   Session · config · JSON helpers · MySQL (lazy migrate) · curl
   Included by every API endpoint. Secrets live in config.php,
   which is gitignored and never part of the public repo.
   ═══════════════════════════════════════════════════════════════ */
declare(strict_types=1);

error_reporting(E_ALL);
ini_set("display_errors", "0");
ini_set("log_errors", "1");

const JN_ROOT = __DIR__;

$CONFIG_PATH = JN_ROOT . "/config.php";
if (!is_file($CONFIG_PATH)) {
    http_response_code(503);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(["ok" => false, "code" => "server", "message" => "config.php missing"], JSON_UNESCAPED_UNICODE);
    exit;
}
$GLOBALS["CONFIG"] = require $CONFIG_PATH;

/* ---------- session ---------- */
function jn_is_https(): bool
{
    if (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") return true;
    if (isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https") return true;
    if (isset($_SERVER["HTTP_X_FORWARDED_SSL"]) && $_SERVER["HTTP_X_FORWARDED_SSL"] === "on") return true;
    return false;
}

session_set_cookie_params([
    "lifetime" => 0,
    "path"     => "/",
    "httponly" => true,
    "samesite" => "Lax",
    "secure"   => jn_is_https(),
]);
session_name("JNCCSESS");
session_start();

/* ---------- TLS trust store ----------
   The server PHP ships without a CA bundle (curl fails with
   "unable to get local issuer certificate"), so we ship cacert.pem
   next to this file and pin it on every outbound HTTPS call. */
define("JN_CAINFO", is_file(__DIR__ . "/cacert.pem") ? (__DIR__ . "/cacert.pem") : "");

function jn_curl(string $url, array $opts)
{
    $ch   = curl_init($url);
    $base = [CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2];
    if (JN_CAINFO !== "") $base[CURLOPT_CAINFO] = JN_CAINFO;
    curl_setopt_array($ch, $base + $opts);
    return $ch;
}

/* ---------- helpers ---------- */
function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_body(): array
{
    $raw  = file_get_contents("php://input");
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : [];
}

function client_ip(): string
{
    return (string) ($_SERVER["REMOTE_ADDR"] ?? "0.0.0.0");
}

function current_base_url(): string
{
    $scheme = jn_is_https() ? "https" : "http";
    $host   = (string) ($_SERVER["HTTP_HOST"] ?? "cc.jnqj.net"); /* keeps :port when present */
    return $scheme . "://" . $host;
}

function safe_next(string $next): string
{
    $b = basename(str_replace("\\", "/", $next));
    return preg_match('/^[A-Za-z0-9._-]+\.html$/', $b) ? $b : "console.html";
}

function curl_post_json(string $url, array $payload, int $timeout = 20): array
{
    $ch = jn_curl($url, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => ["Content-Type: application/json", "Accept: application/json"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $data = json_decode((string) $res, true);
    return is_array($data) ? $data : [];
}

function curl_post_form(string $url, array $payload, int $timeout = 20): array
{
    $ch = jn_curl($url, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($payload),
        CURLOPT_HTTPHEADER     => ["Accept: application/json"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $data = json_decode((string) $res, true);
    return is_array($data) ? $data : [];
}

function curl_get_bearer(string $url, string $token, int $timeout = 20): array
{
    $ch = jn_curl($url, [
        CURLOPT_HTTPHEADER     => ["Authorization: Bearer " . $token, "Accept: application/json"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $data = json_decode((string) $res, true);
    return is_array($data) ? $data : [];
}

function jn_debug_log(string $name, string $line): void
{
    /* Server-local temp dir — never inside the web tree. */
    $dir = sys_get_temp_dir();
    @file_put_contents($dir . "/jncc-" . $name . ".log", date("c") . " " . $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

/* ---------- mail template ---------- */
function mail_html(string $code): string
{
    $c = htmlspecialchars($code, ENT_QUOTES, "UTF-8");
    return '<div style="font-family:Georgia,serif;background:#FAF9F5;padding:32px 16px;">'
        . '<div style="max-width:520px;margin:0 auto;background:#FFFDF7;border:1px solid rgba(176,141,62,.35);border-radius:8px;padding:34px;">'
        . '<div style="text-align:center;color:#B08D3E;font-size:13px;letter-spacing:.22em;">金牛ClaudeCode · JN-ClaudeCode</div>'
        . '<h1 style="font-weight:400;color:#1C1A17;font-size:22px;text-align:center;margin:18px 0 4px;">登录验证码</h1>'
        . '<p style="text-align:center;color:#7A7264;font-size:13px;margin:0 0 22px;">Login verification code</p>'
        . '<div style="text-align:center;font-size:34px;letter-spacing:.35em;color:#8A6D2F;font-family:Menlo,Consolas,monospace;padding:14px 0;border-top:1px solid rgba(176,141,62,.25);border-bottom:1px solid rgba(176,141,62,.25);">' . $c . '</div>'
        . '<p style="color:#4A443B;font-size:13px;line-height:1.8;margin:20px 0 0;">验证码 10 分钟内有效。如果这不是你的操作，请忽略此邮件。<br>'
        . '<span style="color:#7A7264;">This code expires in 10 minutes. If you did not request it, you can safely ignore this email.</span></p>'
        . '<p style="color:#7A7264;font-size:12px;margin:26px 0 0;border-top:1px solid rgba(176,141,62,.2);padding-top:14px;">'
        . "©️ 金牛论坛®️ 版权所有。 | ©️ JNQJ.net All Right.<br>"
        . '联系邮箱：Jenico@vip.qq.com · <a href="https://cc.jnqj.net" style="color:#8A6D2F;">cc.jnqj.net</a></p>'
        . '</div></div>';
}

/* ---------- database (lazy PDO + migrate) ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $c   = $GLOBALS["CONFIG"]["db"];
    $dsn = sprintf("mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4", $c["host"], (int) ($c["port"] ?? 3306), $c["name"]);
    $pdo = new PDO($dsn, (string) $c["user"], (string) $c["pass"], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    jn_migrate($pdo);
    return $pdo;
}

function jn_migrate(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS jn_users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            identity VARCHAR(64) NULL,
            email VARCHAR(190) NULL,
            name VARCHAR(100) NULL,
            avatar VARCHAR(500) NULL,
            auth_type VARCHAR(20) NOT NULL DEFAULT 'email',
            provider_raw TEXT NULL,
            created_at DATETIME NOT NULL,
            last_login_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_identity (identity),
            UNIQUE KEY uq_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS jn_login_codes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(190) NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            expires_at DATETIME NOT NULL,
            used TINYINT NOT NULL DEFAULT 0,
            attempts TINYINT NOT NULL DEFAULT 0,
            ip VARCHAR(45) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_email (email),
            KEY idx_ip (ip),
            KEY idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS jn_ota_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event VARCHAR(40) NOT NULL,
            version VARCHAR(40) NOT NULL,
            detail TEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

function user_public(array $u): array
{
    return [
        "id"            => (int) $u["id"],
        "name"          => $u["name"] ?? null,
        "email"         => $u["email"] ?? null,
        "avatar"        => $u["avatar"] ?? null,
        "auth_type"     => $u["auth_type"] ?? "email",
        "created_at"    => $u["created_at"] ?? null,
        "last_login_at" => $u["last_login_at"] ?? null,
    ];
}
