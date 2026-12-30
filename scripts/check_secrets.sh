#!/usr/bin/env bash
# ═══════════════════════════════════════════════════════════════
#  JN-ClaudeCode · check_secrets.sh
#  Scans the repository for any real secret value (read at runtime
#  from the gitignored credential files — this script itself
#  contains no secrets) and verifies secret files are untracked.
#  Exit 0 = clean. Wire it into every push/release.
# ═══════════════════════════════════════════════════════════════
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
FAIL=0

SECRETS_FILE="$ROOT/tools/ftp.json"
CONFIG_FILE="$ROOT/site/api/config.php"

VALUES=""
if [ -f "$SECRETS_FILE" ]; then
  v=$(python3 -c "import json;d=json.load(open('$SECRETS_FILE'));print(d.get('passwd',''))" 2>/dev/null || true)
  [ -n "$v" ] && VALUES="$VALUES$v\n"
fi
if [ -f "$CONFIG_FILE" ]; then
  v=$(python3 - <<'PY' 2>/dev/null || true
import re
s = open("site/api/config.php", encoding="utf-8").read()
for m in re.finditer(r'"(?:pass|api_key|client_secret|client_id)"\s*=>\s*"([^"]+)"', s):
    v = m.group(1)
    if v and "CHANGE_ME" not in v:
        print(v)
PY
)
  [ -n "$v" ] && VALUES="$VALUES$v\n"
fi

while IFS= read -r s; do
  [ -z "$s" ] && continue
  hits=$(grep -rInF -- "$s" --exclude-dir=.git --exclude-dir=cache --exclude=check_secrets.sh . 2>/dev/null \
    | grep -v '^\./tools/ftp\.json' | grep -v '^\./site/api/config\.php' || true)
  if [ -n "$hits" ]; then
    echo "LEAK: a real secret value appears in repository content:"
    echo "$hits"
    FAIL=1
  fi
done <<< "$VALUES"

if git rev-parse --git-dir >/dev/null 2>&1; then
  if git ls-files 2>/dev/null | grep -qE '^tools/ftp\.json$|^site/api/config\.php$'; then
    echo "LEAK: secret file is tracked by git (should be ignored)"
    FAIL=1
  fi
fi

if [ "$FAIL" -eq 0 ]; then
  echo "✓ secret scan clean (no credential values in repo content; secret files untracked)"
else
  echo "✗ secret scan FAILED — fix the leaks before pushing"
fi
exit "$FAIL"
