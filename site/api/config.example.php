<?php
/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · config.example.php
   Copy to config.php (same directory) and fill in real values.
   config.php is listed in .gitignore — NEVER commit or deploy it
   to any public repository. The public repo carries this example.
   ═══════════════════════════════════════════════════════════════ */
return [
    /* MySQL — cc.jnqj.net database */
    "db" => [
        "host" => "127.0.0.1",
        "port" => 3306,
        "name" => "cc_jnqj_net",
        "user" => "cc_jnqj_net",
        "pass" => "CHANGE_ME_DB_PASSWORD",
    ],

    /* 金牛邮箱API — e-mail verification codes (https://mail.jnqj.net/docs.php) */
    "mail" => [
        "endpoint"  => "https://mail.jnqj.net/api/mail/send.php",
        "api_key"   => "CHANGE_ME_MAIL_API_KEY",   /* JNQJ-MailAPI-… */
        "from_name" => "金牛ClaudeCode",
    ],

    /* 金牛ID OAuth 2.0 (https://id.jnqj.net/pages/docs.php)
       NOTE: add the site domain (cc.jnqj.net) to the app's
       callback whitelist in the Jinniu ID console, otherwise
       authorize returns OAUTH-403. */
    "jnid" => [
        "authorize"     => "https://id.jnqj.net/oauth/authorize",
        "api"           => "https://id.jnqj.net/api/oauth.php",
        "client_id"     => "CHANGE_ME_JNID_API_KEY",
        "client_secret" => "CHANGE_ME_JNID_API_SECRET",
        "scope"         => "basic profile",
    ],

    /* OTA — GitHub Releases as the upgrade channel */
    "ota" => [
        "repo"                    => "JenicoLHJ/JN-ClaudeCode",
        "github_api"              => "https://api.github.com",
        "heartbeat_cache_seconds" => 60,   /* server re-checks GitHub at most once per minute */
    ],

    /* Login gate scope:
       "core" = console/downloads gated, marketing pages public
       "all"  = every page requires sign-in */
    "gate_scope" => "core",

    "debug" => [
        /* true: append issued codes to the server TEMP dir (never web-accessible).
           Keep false in production. */
        "email_codes" => false,
    ],
];
