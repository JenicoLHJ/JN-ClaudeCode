#!/usr/bin/env bash
# ═══════════════════════════════════════════════════════════════
#  JN-ClaudeCode · deploy.sh — publish the site to cc.jnqj.net
#
#  Uploads site/ via FTP (credentials in gitignored tools/ftp.json),
#  then verifies that PHP actually executes on the server. If PHP
#  is NOT executing (config.php would be served as plain text),
#  the server-side config.php is removed immediately to avoid any
#  secret exposure.
#
#  Usage: bash scripts/deploy.sh          (FTP home = web root)
#         WEBROOT=/subdir bash scripts/deploy.sh
# ═══════════════════════════════════════════════════════════════
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
WEBROOT="${WEBROOT:-/}"
SITE_URL="https://cc.jnqj.net"

echo "── pre-deploy checks ──"
python3 scripts/check_i18n.py
bash scripts/check_secrets.sh

echo "── upload site/ → $WEBROOT ──"
python3 tools/ftp.py putdir site "$WEBROOT"

echo "── verify PHP execution ──"
sleep 2
ME="$(curl -sk --max-time 20 "$SITE_URL/api/me.php" || true)"
CFG="$(curl -sk --max-time 20 "$SITE_URL/api/config.php" || true)"
case "$CFG" in
  *'"db"'*|*'return ['*|*'CHANGE_ME'*|*'pass'*|*'api_key'*)
    echo "⚠ PHP does NOT appear to execute — config.php source is publicly served!"
    echo "⚠ Removing server config.php to prevent secret exposure…"
    python3 tools/ftp.py rm "$WEBROOT/api/config.php" || true
    exit 2 ;;
esac
case "$ME" in
  *'"ok"'*) echo "✓ PHP backend alive: $ME" ;;
  '') echo "⚠ Empty response from api/me.php — check nginx FastCGI config" ;;
  *'<?php'*)
    echo "⚠ api/me.php served as source — PHP not executing; removing config.php"
    python3 tools/ftp.py rm "$WEBROOT/api/config.php" || true
    exit 2 ;;
  *) echo "? Unexpected api/me.php response: ${ME:0:100}" ;;
esac

echo "── smoke ──"
curl -sk -o /dev/null -w "home: %{http_code}\n" "$SITE_URL/"
curl -sk -o /dev/null -w "docs: %{http_code}\n" "$SITE_URL/docs.html"
curl -sk -o /dev/null -w "console: %{http_code}\n" "$SITE_URL/console.html"
curl -sk --max-time 20 "$SITE_URL/api/heartbeat.php" | head -c 300; echo
echo "Deploy finished."
