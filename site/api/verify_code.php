<?php
/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · verify_code.php
   POST {email, code} → verify, upsert user, open a session.
   ═══════════════════════════════════════════════════════════════ */
require __DIR__ . "/bootstrap.php";

if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
    json_out(["ok" => false, "code" => "server"], 405);
}

$body  = read_json_body();
$email = strtolower(trim((string) ($body["email"] ?? "")));
$code  = trim((string) ($body["code"] ?? ""));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_out(["ok" => false, "code" => "invalid_email"]);
}
if (!preg_match('/^\d{4,8}$/', $code)) {
    json_out(["ok" => false, "code" => "code_required"]);
}

try {
    $pdo = db();
} catch (Throwable $e) {
    jn_debug_log("db", $e->getMessage());
    json_out(["ok" => false, "code" => "server"]);
}

/* ---- find a usable code ---- */
$stmt = $pdo->prepare(
    "SELECT * FROM jn_login_codes
      WHERE email = ? AND used = 0
      ORDER BY id DESC LIMIT 5"
);
$stmt->execute([$email]);
$candidates = $stmt->fetchAll();

$match = null;
$expiredSeen = false;
foreach ($candidates as $c) {
    if (strtotime((string) $c["expires_at"]) < time()) {
        $expiredSeen = true;
        continue;
    }
    if ((int) $c["attempts"] >= 5) continue;
    if (password_verify($code, (string) $c["code_hash"])) {
        $match = $c;
        break;
    }
    /* wrong guess: bump attempts on the newest candidate */
    if ($match === null && $expiredSeen === false) {
        $pdo->prepare("UPDATE jn_login_codes SET attempts = attempts + 1 WHERE id = ?")
            ->execute([(int) $c["id"]]);
    }
}

if ($match === null) {
    if (!$candidates) {
        json_out(["ok" => false, "code" => "code_required"]);
    }
    json_out(["ok" => false, "code" => $expiredSeen ? "code_expired" : "code_wrong"]);
}

$pdo->prepare("UPDATE jn_login_codes SET used = 1 WHERE id = ?")->execute([(int) $match["id"]]);

/* ---- upsert user ---- */
$stmt = $pdo->prepare("SELECT * FROM jn_users WHERE email = ?");
$stmt->execute([$email]);
$user = $stmt->fetch();

if ($user) {
    $pdo->prepare("UPDATE jn_users SET last_login_at = NOW() WHERE id = ?")->execute([(int) $user["id"]]);
} else {
    $pdo->prepare(
        "INSERT INTO jn_users (email, auth_type, created_at, last_login_at)
         VALUES (?, 'email', NOW(), NOW())"
    )->execute([$email]);
    $id = (int) $pdo->lastInsertId();
    $user = [
        "id" => $id, "identity" => null, "email" => $email, "name" => null,
        "avatar" => null, "auth_type" => "email", "provider_raw" => null,
        "created_at" => date("Y-m-d H:i:s"), "last_login_at" => date("Y-m-d H:i:s"),
    ];
}

/* ---- session ---- */
session_regenerate_id(true);
$_SESSION["uid"]  = (int) $user["id"];
$_SESSION["auth"] = "email";

json_out(["ok" => true, "user" => user_public($user)]);
