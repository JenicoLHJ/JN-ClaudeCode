<?php
/* JN-ClaudeCode · me.php — current session user (or auth_required) */
require __DIR__ . "/bootstrap.php";

if (empty($_SESSION["uid"])) {
    json_out(["ok" => false, "code" => "auth_required"]);
}

try {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM jn_users WHERE id = ?");
    $stmt->execute([(int) $_SESSION["uid"]]);
    $user = $stmt->fetch();
} catch (Throwable $e) {
    jn_debug_log("db", $e->getMessage());
    json_out(["ok" => false, "code" => "server"]);
}

if (!$user) {
    session_destroy();
    json_out(["ok" => false, "code" => "auth_required"]);
}

json_out(["ok" => true, "user" => user_public($user)]);
