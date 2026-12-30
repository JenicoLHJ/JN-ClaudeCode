# JN-ClaudeCode · 金牛ClaudeCode

**金牛ClaudeCode** —— 金牛论坛（JNQJ.net）出品的一站式 Claude Code 伙伴，构建于开源项目
[CC Switch](https://github.com/farion1231/cc-switch) 之上。一个网关管理 Claude Code、Codex、
OpenCode、DeepSeek Harness 等：一键切换 API 提供商、集中管理 MCP / Skills / Prompts，
并通过 GitHub 实现 OTA 全自动升级。

English | [简体中文](README.md)

- 🏛️ 官方网站：**https://cc.jnqj.net**
- 📦 发布 / OTA 通道：**https://github.com/JenicoLHJ/JN-ClaudeCode/releases**
- 🐮 品牌：金牛论坛®️ · 粤ICP备20023262号

## 亮点

| | |
|---|---|
| 🎨 设计 | Anthropic 风格奶油底金丝细线扁平化，黄金比例布局，320px–4K 全分辨率自适应 |
| 🌍 多语言 | 12 种语言，默认英语，切换彻底、绝不混语 |
| 🔐 登录 | 金牛ID OAuth 2.0 或邮箱验证码（金牛邮箱API） |
| 🔄 OTA | GitHub Releases 即升级通道；60 秒心跳监听（服务端缓存 + ETag） |
| 🐮 LOGO | 金牛 + 路由网关元素，细线扁平 SVG |

## 目录结构

```
site/        官网（部署到 cc.jnqj.net 站点根目录）
  api/       PHP 后端：邮箱验证码、金牛ID OAuth、OTA 心跳、会话
client/      jncc 客户端：启用 Claude Code + OTA 自更新（bash / PowerShell）
scripts/     release.sh（GitHub 备份 + OTA）、deploy.sh（FTP）、i18n 与密钥检查
tools/       FTP 助手（凭据在 gitignored 的 tools/ftp.json）
```

## 快速开始

### 官网

```bash
cp site/api/config.example.php site/api/config.php   # 填入真实凭据
bash scripts/deploy.sh                               # FTP 上传到 cc.jnqj.net
```

### 客户端（启用 Claude Code）

```bash
bash client/jncc.sh install     # 安装 CC Switch + jncc
bash client/jncc.sh enable      # 检查并引导启用 Claude Code
bash client/jncc.sh update      # 从 GitHub Releases OTA 自更新
bash client/jncc.sh heartbeat   # 每 60 秒监听 GitHub，发现新版自动升级
```

Windows：在 PowerShell 中运行 `client/jncc.ps1` 的同名命令。

## 发布 = 备份 + OTA（一条命令）

```bash
bash scripts/release.sh 1.0.1 "版本说明"
```

1. 版本号提升（version.json / CHANGELOG / jncc）
2. 提交并推送源码到 GitHub（备份）
3. 打 tag `vX.Y.Z`，创建 GitHub Release 并上传站点/客户端 zip（OTA 工件）
4. 网站与客户端的 60 秒心跳自动感知并推送升级

## 安全说明

- 真实凭据只存在于 gitignored 文件（`tools/ftp.json`、`site/api/config.php`）。
- 每次推送前运行 `bash scripts/check_secrets.sh`（release.sh 已内置该门禁）。
- 公开仓库仅包含 `config.example.php` 占位模板。

## 链接

- CC Switch（上游）：https://github.com/farion1231/cc-switch · https://ccswitch.io
- 金牛ID：https://id.jnqj.net · 金牛邮箱API：https://mail.jnqj.net
- 联系邮箱：Jenico@vip.qq.com

## 许可

MIT © 2026 JenicoLHJ & 金牛论坛 (JNQJ.net)
