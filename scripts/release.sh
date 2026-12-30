#!/usr/bin/env bash
# ═══════════════════════════════════════════════════════════════
#  JN-ClaudeCode · release.sh — one command = backup + OTA push
#
#  1. secret-scan gate (scripts/check_secrets.sh)
#  2. bump version.json / site/version.json / jncc VERSION lines
#  3. CHANGELOG entry
#  4. git commit + tag + push (source backup on GitHub)
#  5. GitHub Release + zip artifact (OTA channel; the 60 s
#     heartbeat on the site and on clients picks it up)
#
#  Usage: bash scripts/release.sh 1.0.1 "Short release notes"
# ═══════════════════════════════════════════════════════════════
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

NEW_VER="${1:?Usage: release.sh <version> [notes]}"
NOTES="${2:-Release $NEW_VER}"
TAG="v$NEW_VER"
REPO_JSON="JenicoLHJ/JN-ClaudeCode"

echo "── 1/5 secret scan ──"
bash scripts/check_secrets.sh

echo "── 2/5 bump version → $NEW_VER ──"
python3 - "$NEW_VER" <<'PY'
import json, re, sys, datetime
v = sys.argv[1]
today = datetime.date.today().isoformat()
for p in ("version.json", "site/version.json"):
    d = json.load(open(p, encoding="utf-8"))
    d["version"] = v
    d["updated"] = today
    with open(p, "w", encoding="utf-8") as f:
        json.dump(d, f, indent=2, ensure_ascii=False)
        f.write("\n")
s = open("client/jncc.sh", encoding="utf-8").read()
s = re.sub(r'^VERSION="[^"]*"', 'VERSION="%s"' % v, s, count=1, flags=re.M)
open("client/jncc.sh", "w", encoding="utf-8").write(s)
s = open("client/jncc.ps1", encoding="utf-8").read()
s = re.sub(r'\$Version = "[^"]*"', '$Version = "%s"' % v, s, count=1)
open("client/jncc.ps1", "w", encoding="utf-8").write(s)
print("bumped", v)
PY

echo "── 3/5 changelog ──"
python3 - "$NEW_VER" "$NOTES" <<'PY'
import sys, datetime
ver, notes = sys.argv[1], sys.argv[2]
p = "CHANGELOG.md"
s = open(p, encoding="utf-8").read()
entry = "## [%s] — %s\n\n### Changed\n- %s\n\n" % (ver, datetime.date.today().isoformat(), notes)
i = s.find("## [")
if i == -1:
    s += "\n" + entry
else:
    s = s[:i] + entry + s[i:]
open(p, "w", encoding="utf-8").write(s)
print("changelog updated")
PY

echo "── 4/5 git commit + tag + push (backup) ──"
git add -A
git commit -m "release: $TAG — $NOTES"
git tag -a "$TAG" -m "$NOTES" 2>/dev/null || git tag -f "$TAG"
BRANCH="$(git rev-parse --abbrev-ref HEAD)"
git push origin "$BRANCH"
git push origin "$TAG"

echo "── 5/5 GitHub Release + OTA artifact ──"
TOKEN="$(printf 'protocol=https\nhost=github.com\n\n' | git credential fill 2>/dev/null | sed -n 's/^password=//p')"
[ -n "$TOKEN" ] || { echo "ERROR: no GitHub credential in git credential helper"; exit 1; }

DIST="$ROOT/dist"
mkdir -p "$DIST"
ZIP="$DIST/JN-ClaudeCode-$TAG.zip"
rm -f "$ZIP"
zip -rq "$ZIP" site client README.md README.zh-CN.md LICENSE CHANGELOG.md version.json scripts docs 2>/dev/null \
  || zip -rq "$ZIP" site client README.md LICENSE CHANGELOG.md version.json scripts
echo "artifact: $ZIP ($(du -h "$ZIP" | cut -f1))"

BODY="$(python3 -c "import json,sys; print(json.dumps({'tag_name': sys.argv[1], 'name': sys.argv[1], 'body': sys.argv[2], 'draft': False, 'prerelease': False}))" "$TAG" "$NOTES")"
curl -fsS -X POST \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/vnd.github+json" \
  "https://api.github.com/repos/$REPO_JSON/releases" \
  -d "$BODY" > /tmp/jn_release.json
UPLOAD_URL="$(python3 -c "import json; print(json.load(open('/tmp/jn_release.json'))['upload_url'])" | sed 's/{?name,label}//')"
curl -fsS -X POST \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/zip" \
  --data-binary @"$ZIP" \
  "$UPLOAD_URL?name=JN-ClaudeCode-$TAG.zip" > /tmp/jn_release_asset.json

echo
echo "✅ Released $TAG"
echo "   https://github.com/$REPO_JSON/releases/tag/$TAG"
echo "   OTA: the 60-second heartbeat will roll this out automatically."
