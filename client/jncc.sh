#!/usr/bin/env bash
# ═══════════════════════════════════════════════════════════════
#  JN-ClaudeCode · jncc — client CLI (macOS / Linux)
#  Enable Claude Code · install CC Switch · OTA self-update via
#  GitHub Releases with a 60-second heartbeat monitor.
#
#  Usage:
#    jncc status      show environment + OTA state
#    jncc install     download & install CC Switch + jncc itself
#    jncc enable      install/verify Claude Code & guide provider setup
#    jncc update      OTA self-update from GitHub Releases
#    jncc heartbeat   watch GitHub every 60s, auto-update on new releases
# ═══════════════════════════════════════════════════════════════
set -euo pipefail

REPO="JenicoLHJ/JN-ClaudeCode"
CC_REPO="farion1231/cc-switch"
VERSION="1.0.3"            # kept in sync with version.json by scripts/release.sh
GH_API="https://api.github.com"
HEARTBEAT_SECONDS=60       # OTA heartbeat interval (spec: 60 s)
JNCC_BIN_DIR="${JNCC_BIN_DIR:-$HOME/.local/bin}"

GOLD='\033[38;5;179m'; GREEN='\033[32m'; RED='\033[31m'; DIM='\033[2m'; RST='\033[0m'
ok()   { printf "${GREEN}✓${RST} %s\n" "$1"; }
info() { printf "${GOLD}▸${RST} %s\n" "$1"; }
warn() { printf "${RED}!${RST} %s\n" "$1"; }
die()  { warn "$1"; exit 1; }
have() { command -v "$1" >/dev/null 2>&1; }

api_latest_tag() {
  curl -fsSL --connect-timeout 10 --max-time 30 \
    -H "Accept: application/vnd.github+json" -H "User-Agent: jncc/$VERSION" \
    "$GH_API/repos/$1/releases/latest" | sed -n 's/.*"tag_name": *"\([^"\]*\)".*/\1/p' | head -1
}

api_assets() {
  curl -fsSL --connect-timeout 10 --max-time 30 \
    -H "Accept: application/vnd.github+json" -H "User-Agent: jncc/$VERSION" \
    "$GH_API/repos/$1/releases/latest" | sed -n 's/.*"browser_download_url": *"\([^"\]*\)".*/\1/p'
}

ver_gt() { # ver_gt A B → success when A > B (portable dotted numeric compare)
  awk -v a="${1#v}" -v b="${2#v}" 'BEGIN {
    na = split(a, A, "."); nb = split(b, B, ".");
    n = (na > nb ? na : nb);
    for (i = 1; i <= n; i++) {
      x = (i <= na ? A[i] : 0) + 0; y = (i <= nb ? B[i] : 0) + 0;
      if (x > y) exit 0; if (x < y) exit 1;
    }
    exit 1 }'
}

install_jncc_from() { # $1 = path to a jncc.sh to install
  mkdir -p "$JNCC_BIN_DIR"
  cp "$1" "$JNCC_BIN_DIR/jncc.tmp" && chmod +x "$JNCC_BIN_DIR/jncc.tmp"
  mv "$JNCC_BIN_DIR/jncc.tmp" "$JNCC_BIN_DIR/jncc"
  ok "jncc installed → $JNCC_BIN_DIR/jncc"
  case ":$PATH:" in
    *":$JNCC_BIN_DIR:"*) ;;
    *) warn "Add to PATH:  export PATH=\"$JNCC_BIN_DIR:\$PATH\"";;
  esac
}

cmd_status() {
  info "JN-ClaudeCode client v$VERSION"
  if have claude; then
    ok "Claude Code CLI: $(claude --version 2>/dev/null | head -1 || echo installed)"
  else
    warn "Claude Code CLI not found — run: jncc enable"
  fi
  case "$(uname -s)" in
    Darwin)
      if ls /Applications 2>/dev/null | grep -qi "cc.switch"; then ok "CC Switch installed"; else warn "CC Switch not installed — run: jncc install"; fi ;;
    Linux)
      if have cc-switch || [ -x "$JNCC_BIN_DIR/cc-switch" ]; then ok "CC Switch installed"; else warn "CC Switch not installed — run: jncc install"; fi ;;
  esac
  local latest=""
  latest=$(api_latest_tag "$REPO" 2>/dev/null || echo "")
  if [ -n "$latest" ]; then
    if ver_gt "${latest#v}" "$VERSION"; then info "OTA: new version $latest — run: jncc update"
    else ok "OTA: up to date (v$VERSION)"; fi
  else
    warn "OTA: GitHub unreachable"
  fi
}

cmd_install() {
  info "Installing CC Switch (upstream) + jncc client…"
  local os arch tag url app dest
  os=$(uname -s); arch=$(uname -m)
  tag=$(api_latest_tag "$CC_REPO") || die "Cannot reach GitHub API for cc-switch"
  info "Latest CC Switch release: $tag"
  case "$os" in
    Darwin)
      url=""
      if [ "$arch" = "arm64" ]; then
        url=$(api_assets "$CC_REPO" | grep -Ei 'macos.*(arm64|aarch64|universal).*\.dmg' | head -1 || true)
      fi
      [ -z "$url" ] && url=$(api_assets "$CC_REPO" | grep -Ei 'macos.*\.dmg' | head -1 || true)
      [ -z "$url" ] && url=$(api_assets "$CC_REPO" | grep -Ei '\.dmg' | head -1 || true)
      [ -n "$url" ] || die "No macOS .dmg asset found in $tag — download manually"
      info "Downloading $(basename "$url")…"
      curl -fL --connect-timeout 15 -o "${TMPDIR:-/tmp}/cc-switch.dmg" "$url" || die "Download failed"
      info "Mounting DMG…"
      hdiutil attach "${TMPDIR:-/tmp}/cc-switch.dmg" -nobrowse -mountpoint /Volumes/ccswitch-mnt >/dev/null
      app=$(find /Volumes/ccswitch-mnt -maxdepth 2 -name "*.app" -print -quit 2>/dev/null || true)
      hdiutil detach /Volumes/ccswitch-mnt >/dev/null 2>&1 || true
      [ -n "$app" ] || die "No .app found inside the DMG"
      dest="/Applications/$(basename "$app")"
      rm -rf "$dest" 2>/dev/null || true
      cp -R "$app" "$dest" && ok "Installed $dest"
      ;;
    Linux)
      if [ "$arch" = "aarch64" ] || [ "$arch" = "arm64" ]; then
        url=$(api_assets "$CC_REPO" | grep -Ei 'linux.*(arm64|aarch64).*\.appimage' | head -1 || true)
      elif [ "$arch" = "x86_64" ]; then
        url=$(api_assets "$CC_REPO" | grep -Ei 'linux.*(x86_64|x64|amd64).*\.appimage' | head -1 || true)
      fi
      [ -z "$url" ] && url=$(api_assets "$CC_REPO" | grep -Ei '\.AppImage' | head -1 || true)
      [ -z "$url" ] && url=$(api_assets "$CC_REPO" | grep -Ei '\.deb' | head -1 || true)
      [ -n "$url" ] || die "No Linux asset found in $tag — download manually"
      mkdir -p "$JNCC_BIN_DIR"
      info "Downloading $(basename "$url")…"
      case "$url" in
        *.deb) die "Please install the .deb manually: sudo dpkg -i $(basename "$url")" ;;
        *) curl -fL --connect-timeout 15 -o "$JNCC_BIN_DIR/cc-switch.AppImage" "$url" \
             && chmod +x "$JNCC_BIN_DIR/cc-switch.AppImage" \
             && ln -sf "$JNCC_BIN_DIR/cc-switch.AppImage" "$JNCC_BIN_DIR/cc-switch" \
             && ok "Installed $JNCC_BIN_DIR/cc-switch (AppImage may need libfuse2)" ;;
      esac
      ;;
    *) die "Unsupported OS for auto-install — see https://github.com/$CC_REPO/releases" ;;
  esac
  local src; src=$(cd "$(dirname "$0")" && pwd)/jncc.sh
  [ -f "$src" ] || src="$0"
  if [ "$src" != "$JNCC_BIN_DIR/jncc" ]; then install_jncc_from "$src"; fi
  ok "Done. Next: jncc enable"
}

cmd_enable() {
  info "Checking the environment for Claude Code…"
  if have claude; then
    ok "Claude Code CLI present: $(claude --version 2>/dev/null | head -1 || true)"
  else
    warn "Claude Code CLI not found."
    if have npm; then
      info "Installing via npm: npm install -g @anthropic-ai/claude-code"
      npm install -g @anthropic-ai/claude-code && ok "Claude Code installed" || die "npm install failed"
    else
      info "Installing via the official native installer…"
      curl -fsSL https://claude.ai/install.sh | bash && ok "Claude Code installed" || die "Install failed — see https://docs.anthropic.com/en/docs/claude-code"
    fi
  fi
  echo
  info "Provider configuration (pick one):"
  echo "  1. Open CC Switch → choose Anthropic official API or your own gateway → Enable"
  echo "  2. Or generate a settings snippet at https://cc.jnqj.net/console.html"
  echo "  3. Or edit ~/.claude/settings.json directly (see the docs page)"
  echo
  case "$(uname -s)" in
    Darwin) open -a "CC Switch" 2>/dev/null && ok "Launched CC Switch" || info "Open CC Switch manually from Applications" ;;
    Linux)  [ -x "$JNCC_BIN_DIR/cc-switch" ] && { nohup "$JNCC_BIN_DIR/cc-switch" >/dev/null 2>&1 & ok "Launched CC Switch"; } || true ;;
  esac
  echo
  ok "Verify with: claude --version    then start with: claude"
}

cmd_update() {
  info "Checking GitHub Releases for $REPO…"
  local latest; latest=$(api_latest_tag "$REPO") || die "GitHub unreachable — cannot check for updates"
  info "Latest: ${latest} · installed: v$VERSION"
  if ! ver_gt "${latest#v}" "$VERSION"; then ok "Already up to date."; return 0; fi
  info "OTA update v$VERSION → ${latest#v} starting…"
  local zipball="${TMPDIR:-/tmp}/jncc-update.zip" tmpdir="${TMPDIR:-/tmp}/jncc-update"
  curl -fL --connect-timeout 15 -o "$zipball" "https://github.com/$REPO/archive/refs/tags/$latest.zip" || die "Download failed"
  rm -rf "$tmpdir"; mkdir -p "$tmpdir"
  unzip -q "$zipball" -d "$tmpdir" || die "Unzip failed"
  local src; src=$(find "$tmpdir" -maxdepth 3 -type f -name "jncc.sh" | head -1)
  [ -n "$src" ] || die "Malformed release archive (no client/jncc.sh)"
  install_jncc_from "$src"
  ok "Updated to ${latest#v} — run 'jncc status' to confirm"
}

cmd_heartbeat() {
  info "OTA heartbeat monitor — GitHub checked every ${HEARTBEAT_SECONDS}s (Ctrl-C to stop)"
  trap 'echo; info "heartbeat stopped"; exit 0' INT TERM
  while true; do
    ts=$(date '+%H:%M:%S')
    latest=$(api_latest_tag "$REPO" 2>/dev/null || echo "")
    if [ -z "$latest" ]; then
      printf "${DIM}%s${RST} heartbeat: GitHub unreachable (will retry)\n" "$ts"
    elif ver_gt "${latest#v}" "$VERSION"; then
      printf "${GOLD}%s${RST} heartbeat: new version %s — auto-updating…\n" "$ts" "$latest"
      cmd_update || warn "auto-update failed; retrying next cycle"
    else
      printf "${DIM}%s${RST} heartbeat: v%s up to date\n" "$ts" "$VERSION"
    fi
    sleep "$HEARTBEAT_SECONDS"
  done
}

cmd="${1:-help}"; shift || true
case "$cmd" in
  status)    cmd_status ;;
  install)   cmd_install ;;
  enable)    cmd_enable ;;
  update)    cmd_update ;;
  heartbeat) cmd_heartbeat ;;
  version)   echo "$VERSION" ;;
  help|*) cat <<'USAGE'
JN-ClaudeCode · jncc — client CLI

  jncc status      show environment + OTA state
  jncc install     download & install CC Switch + jncc itself
  jncc enable      install/verify Claude Code & guide provider setup
  jncc update      OTA self-update from GitHub Releases
  jncc heartbeat   watch GitHub every 60 s, auto-update on new releases
  jncc version     print client version

Windows: use client/jncc.ps1 (PowerShell) with the same commands.
USAGE
  ;;
esac
