# Changelog — JN-ClaudeCode

All notable changes to this project are documented here.
Releases double as the OTA upgrade channel (see `scripts/release.sh`).

## [1.0.4] — 2026-12-30

### Changed
- Production hardening: bundled CA store so server-side GitHub OTA heartbeat verifies TLS, interface-bound FTP helper, favicon.ico

## [1.0.3] — 2026-12-30

### Changed
- Fix PHP mail template quoting (parse error guard), default language is English on first visit

## [1.0.2] — 2026-12-30

### Changed
- Session-gated download gateway (api/download.php), cc-switch asset matching (.msi/.dmg/x86_64.AppImage), gated download buttons, live message re-translation on language switch

## [1.0.1] — 2026-12-30

### Changed
- OTA channel verification release: end-to-end pipeline test (backup + tag + release artifact)

## [1.0.0] — 2026-12-30

### Added
- Official website for 金牛ClaudeCode (cc.jnqj.net): Anthropic-inspired
  cream & gold-thread flat design, golden-ratio responsive layout.
- 12-language i18n (default English) with strict key parity — no mixed languages.
- Login gate: 金牛ID OAuth 2.0 + e-mail verification code (金牛邮箱API).
- OTA via GitHub Releases: 60-second heartbeat monitor (server-cached, ETag),
  update banner, release assets as upgrade artifacts.
- `jncc` client CLI: status / install / enable Claude Code / OTA self-update.
- Brand logo: golden bull + routing gateway emblem (thin-line flat SVG).
- Release pipeline: source backup to GitHub + Release + OTA push in one command.
