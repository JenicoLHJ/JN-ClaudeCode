<?php
/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · jnid_callback.php
   OAuth 2.0 callback: verify state → exchange code for token →
   fetch userinfo → upsert user → open session → redirect.
   ═══════════════════════════════════════════════════════════════ */
require __DIR__ . "/bootstrap.php";

$home = current_base_url();

function jnid_fail(string $home, string $reason): void
{
    header("Location: " . $home . "/index.html?auth_error=" . rawurlencode($reason), true, 302);
    exit;
}

if (isset($_GET["error"])) {
    $e = (string) $_GET["error"];
    jnid_fail($home, $e === "access_denied" || $e === "user_cancel" ? "denied" : "state");
}

$code  = (string) ($_GET["code"] ?? "");
$state = (string) ($_GET["state"] ?? "");

if ($code === "" || $state === "" || !hash_equals((string) ($_SESSION["jnid_state"] ?? ""), $state)) {
    jnid_fail($home, "state");
}

$next = safe_next((string) ($_SESSION["jnid_next"] ?? "console.html"));
unset($_SESSION["jnid_state"], $_SESSION["jnid_next"]);

$jnid = $GLOBALS["CONFIG"]["jnid"];
$api  = rtrim((string) $jnid["api"], "/");

/* redirect_uri must byte-match the one used in the authorize step */
$redirectUri = current_base_url() . "/api/jnid_callback.php";

$tok = curl_post_form($api . "?action=token", [
    "grant_type"    => "authorization_code",
    "client_id"     => (string) $jnid["client_id"],
    "client_secret" => (string) $jnid["client_secret"],
    "code"          => $code,
    "redirect_uri"  => $redirectUri,
]);

if (empty($tok["access_token"])) {
    jn_debug_log("jnid-token", json_encode($tok, JSON_UNESCAPED_UNICODE));
    jnid_fail($home, "server");
}

$ui = curl_get_bearer($api . "?action=userinfo", (string) $tok["access_token"]);
jn_debug_log("jnid-userinfo", json_encode($ui, JSON_UNESCAPED_UNICODE));

/* Extract user fields defensively — accept common response shapes. */
$u = $ui["data"] ?? $ui["user"] ?? $ui;
if (!is_array($u)) $u = [];

$identity = null;
foreach (["id", "uid", "open_id", "openid", "sub", "userid"] as $k) {
    if (isset($u[$k]) && $u[$k] !== "") { $identity = (string) $u[$k]; break; }
}
$email  = strtolower(trim((string) ($u["email"] ?? "")));
$name   = null;
foreach (["name", "nickname", "nick", "username", "screen_name"] as $k) {
    if (!empty($u[$k])) { $name = (string) $u[$k]; break; }
}
$avatar = null;
foreach (["avatar", "avatar_url", "avatarUrl", "picture", "head_url"] as $k) {
    if (!empty($u[$k])) { $avatar = (string) $u[$k]; break; }
}

if ($identity === null && $email === "") {
    jnid_fail($home, "server");
}

try {
    $pdo = db();

    $user = null;
    if ($identity !== null) {
        $stmt = $pdo->prepare("SELECT * FROM jn_users WHERE identity = ?");
        $stmt->execute([$identity]);
        $user = $stmt->fetch();
    }
    if (!$user && $email !== "") {
        $stmt = $pdo->prepare("SELECT * FROM jn_users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
    }

    $raw = json_encode($ui, JSON_UNESCAPED_UNICODE);

    if ($user) {
        $pdo->prepare(
            "UPDATE jn_users
                SET identity = COALESCE(identity, ?),
                    email    = COALESCE(?, email),
                    name     = COALESCE(?, name),
                    avatar   = COALESCE(?, avatar),
                    auth_type = 'jnid',
                    provider_raw = ?,
                    last_login_at = NOW()
              WHERE id = ?"
        )->execute([$identity, $email ?: null, $name, $avatar, $raw, (int) $user["id"]]);
        $user["id"] = (int) $user["id"];
    } else {
        $pdo->prepare(
            "INSERT INTO jn_users (identity, email, name, avatar, auth_type, provider_raw, created_at, last_login_at)
             VALUES (?, ?, ?, ?, 'jnid', ?, NOW(), NOW())"
        )->execute([$identity, $email ?: null, $name, $avatar, $raw]);
        $user = [
            "id" => (int) $pdo->lastInsertId(), "identity" => $identity, "email" => $email ?: null,
            "name" => $name, "avatar" => $avatar, "auth_type" => "jnid",
            "created_at" => date("Y-m-d H:i:s"), "last_login_at" => date("Y-m-d H:i:s"),
        ];
    }
} catch (Throwable $e) {
    jn_debug_log("db", $e->getMessage());
    jnid_fail($home, "server");
}

session_regenerate_id(true);
$_SESSION["uid"]  = (int) $user["id"];
$_SESSION["auth"] = "jnid";

header("Location: " . $home . "/" . $next . "?login=jnid", true, 302);
exit;
