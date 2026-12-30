<?php
/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · send_code.php
   POST {email} → issue a 6-digit login code, deliver via
   金牛邮箱API (https://mail.jnqj.net). Rate limited per e-mail
   and per IP; codes expire after 10 minutes.
   ═══════════════════════════════════════════════════════════════ */
require __DIR__ . "/bootstrap.php";

if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
    json_out(["ok" => false, "code" => "server"], 405);
}

$body  = read_json_body();
$email = strtolower(trim((string) ($body["email"] ?? "")));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
    json_out(["ok" => false, "code" => "invalid_email"]);
}

try {
    $pdo = db();
} catch (Throwable $e) {
    jn_debug_log("db", $e->getMessage());
    json_out(["ok" => false, "code" => "server"]);
}

$ip  = client_ip();
$now = time();

/* ---- rate limits ---- */
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS c, MAX(created_at) AS m
       FROM jn_login_codes
      WHERE email = ? AND created_at > (NOW() - INTERVAL 1 HOUR)"
);
$stmt->execute([$email]);
$row = $stmt->fetch();

if ((int) ($row["c"] ?? 0) >= 5) {
    json_out(["ok" => false, "code" => "send_limit"]);
}
if (!empty($row["m"])) {
    $last = strtotime((string) $row["m"]);
    $wait = 60 - ($now - $last);
    if ($wait > 0) {
        json_out(["ok" => false, "code" => "send_wait", "retry_after" => $wait]);
    }
}
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS c FROM jn_login_codes WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)"
);
$stmt->execute([$ip]);
if ((int) $stmt->fetch()["c"] >= 30) {
    json_out(["ok" => false, "code" => "send_limit"]);
}

/* ---- issue code ---- */
$code    = (string) random_int(100000, 999999);
$hash    = password_hash($code, PASSWORD_DEFAULT);
$expires = date("Y-m-d H:i:s", $now + 600);

$pdo->prepare(
    "INSERT INTO jn_login_codes (email, code_hash, expires_at, used, attempts, ip, created_at)
     VALUES (?, ?, ?, 0, 0, ?, NOW())"
)->execute([$email, $hash, $expires, $ip]);

/* ---- deliver via 金牛邮箱API ---- */
$resp = curl_post_json($GLOBALS["CONFIG"]["mail"]["endpoint"], [
    "api_key" => $GLOBALS["CONFIG"]["mail"]["api_key"],
    "to"      => $email,
    "subject" => "【金牛ClaudeCode】登录验证码 " . $code,
    "content" => mail_html($code),
    "is_html" => true,
]);

if (!empty($GLOBALS["CONFIG"]["debug"]["email_codes"])) {
    jn_debug_log("codes", $email . " " . $code . ($resp ? "" : " (no-response)"));
}

if (empty($resp["success"])) {
    /* The row stays: failed sends still count toward rate limits
       (protects against enumeration/abuse of the mail quota). */
    jn_debug_log("mail-fail", $email . " " . json_encode($resp, JSON_UNESCAPED_UNICODE));
    json_out(["ok" => false, "code" => "mail_failed"]);
}

json_out(["ok" => true]);
