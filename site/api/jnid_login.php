<?php
/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · jnid_login.php
   Starts the 金牛ID OAuth 2.0 flow. The redirect_uri is built
   dynamically from the current request (scheme + host + port),
   per integration requirement. The site domain must be present
   in the app's callback whitelist at id.jnqj.net.
   ═══════════════════════════════════════════════════════════════ */
require __DIR__ . "/bootstrap.php";

if (($_SERVER["REQUEST_METHOD"] ?? "") !== "GET") {
    json_out(["ok" => false, "code" => "server"], 405);
}

$jnid = $GLOBALS["CONFIG"]["jnid"];
if (empty($jnid["client_id"]) || ($jnid["client_id"] ?? "") === "CHANGE_ME_JNID_API_KEY") {
    json_out(["ok" => false, "code" => "server", "message" => "jnid not configured"]);
}

$next = safe_next((string) ($_GET["next"] ?? "console.html"));

$redirectUri = current_base_url() . "/api/jnid_callback.php";
$state       = bin2hex(random_bytes(16));

$_SESSION["jnid_state"] = $state;
$_SESSION["jnid_next"]  = $next;

$url = $jnid["authorize"] . "?" . http_build_query([
    "response_type" => "code",
    "client_id"     => $jnid["client_id"],
    "redirect_uri"  => $redirectUri,
    "state"         => $state,
    "scope"         => $jnid["scope"] ?? "basic profile",
]);

header("Location: " . $url, true, 302);
exit;
