# JN-ClaudeCode · 金牛ClaudeCode

**金牛ClaudeCode** — the all-in-one Claude Code companion from 金牛论坛 (JNQJ.net),
built on top of the open-source [CC Switch](https://github.com/farion1231/cc-switch).
One gateway for Claude Code, Codex, OpenCode, DeepSeek Harness & more:
switch API providers in one click, manage MCP / Skills / Prompts, and keep
everything up to date over-the-air from GitHub.

English | [简体中文](README.zh-CN.md)

- 🏛️ Official site: **https://cc.jnqj.net**
- 📦 Releases / OTA channel: **https://github.com/JenicoLHJ/JN-ClaudeCode/releases**
- 🐮 Brand: 金牛论坛®️ · 粤ICP备20023262号

## Highlights

| | |
|---|---|
| 🎨 Design | Anthropic-inspired cream & gold-thread flat style, golden-ratio layout, fully responsive from 320px to 4K |
| 🌍 i18n | 12 languages, English by default, strict no-mixed-language switching |
| 🔐 Access | 金牛ID OAuth 2.0 or e-mail verification code (金牛邮箱API) |
| 🔄 OTA | GitHub Releases as the upgrade channel; 60s heartbeat monitor with server-side cache |
| 🐮 Logo | Golden bull + routing gateway emblem, thin-line flat SVG |

## Repository layout

```
site/        Official website (deploy to cc.jnqj.net web root)
  api/       PHP backend: e-mail codes, 金牛ID OAuth, OTA heartbeat, sessions
client/      jncc CLI — enable Claude Code + OTA self-update (bash & PowerShell)
scripts/     release.sh (GitHub backup + OTA), deploy.sh (FTP), i18n & secret checks
tools/       FTP helper (credentials in gitignored tools/ftp.json)
```

## Quick start

### Website

```bash
cp site/api/config.example.php site/api/config.php   # fill in secrets
bash scripts/deploy.sh                               # FTP upload to cc.jnqj.net
```

### Client (enable Claude Code)

```bash
# macOS / Linux
bash client/jncc.sh install     # install CC Switch + JN client
bash client/jncc.sh enable      # check & guide Claude Code enablement
bash client/jncc.sh update      # OTA self-update from GitHub Releases
bash client/jncc.sh heartbeat   # watch GitHub every 60s, auto-update
```

Windows: run the equivalent commands in `client/jncc.ps1` (PowerShell).

## Release = backup + OTA (one command)

```bash
bash scripts/release.sh 1.0.1 "Short release notes"
```

1. Bumps `version.json` + CHANGELOG
2. Commits & pushes source to GitHub (backup)
3. Tags `vX.Y.Z`, creates a GitHub Release with the site/client zip (OTA artifact)
4. The 60s heartbeat on the site & clients picks it up automatically

## Security notes

- Real credentials live ONLY in gitignored files (`tools/ftp.json`, `site/api/config.php`).
- Run `bash scripts/check_secrets.sh` before every push (wired into release.sh).
- The public repo contains `config.example.php` placeholders only.

## Links

- CC Switch (upstream): https://github.com/farion1231/cc-switch · https://ccswitch.io
- 金牛ID: https://id.jnqj.net · 金牛邮箱API: https://mail.jnqj.net
- Contact: Jenico@vip.qq.com

## License

MIT © 2026 JenicoLHJ & 金牛论坛 (JNQJ.net)
