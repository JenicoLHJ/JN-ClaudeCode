# 部署指南 · DEPLOY

本文档说明如何把 JN-ClaudeCode 官网发布到 **https://cc.jnqj.net**，以及上线前需要完成的账号侧配置。

## 1. 服务器与环境

| 项 | 值 |
|---|---|
| 域名 | cc.jnqj.net（解析到 1.95.167.53，Let's Encrypt 证书有效） |
| Web | nginx（站点根目录当前为默认欢迎页） |
| 后端 | PHP（api/*.php）+ MySQL |
| 数据库 | `cc_jnqj_net` / 用户 `cc_jnqj_net` |
| FTP | `cc.jnqj.net:21`，用户 `cc_jnqj_net`（FileZilla Server） |

## 2. 上线前必须在控制台完成的三件事

1. **放行 FTP 被动端口（当前阻塞部署）**
   - 云服务器安全组 + Windows 防火墙需放行 FileZilla 的被动端口段（例如 50000-50100），并在 FileZilla Server 设置里固定该范围。
   - 现状：FTP 登录成功，但所有数据连接（LIST / STOR / RETR）都返回
     `425 Can't open data connection`，说明被动端口段被拦截。
2. **金牛ID 回调白名单**
   - 在 id.jnqj.net 的应用管理里，把域名 `cc.jnqj.net`（HTTPS）加入回调白名单。
   - 现状：授权入口返回 `OAUTH-403 回调地址未授权`。
3. **金牛邮箱API 密钥**
   - 现状：系统提示「API密钥无效或已吊销」，需要在 mail.jnqj.net 后台重新生成并替换
     `site/api/config.php` 里的 `mail.api_key`。

## 3. 配置

```bash
cp site/api/config.example.php site/api/config.php   # 填入真实凭据（已被 .gitignore 忽略）
```

`config.php` 永不入库、不进发布 zip（`release.sh` 的 zip 已排除）。

## 4. 部署

```bash
bash scripts/deploy.sh            # 上传 site/ 到 FTP 根目录（Web 根目录）
WEBROOT=/subdir bash scripts/deploy.sh   # 如站点在子目录
```

`deploy.sh` 会依次执行：

1. `scripts/check_i18n.py`（12 语言键一致性）
2. `scripts/check_secrets.sh`（凭据泄漏扫描）
3. FTP 上传 `site/`
4. **探测 PHP 是否真正执行**：请求 `/api/me.php` 与 `/api/config.php`；
   若发现 `config.php` 被当静态源码返回，会立刻删除服务器上的 `config.php` 防止泄密并退出
5. 页面冒烟（首页 / docs / console / heartbeat）

## 5. 发布 = 备份 + OTA（一条命令）

```bash
bash scripts/release.sh 1.0.4 "版本说明"
```

流程：密钥扫描 → 版本号提升（version.json ×2、jncc.sh、jncc.ps1）→ CHANGELOG →
git 提交 + tag + push（源码备份到 GitHub）→ 创建 GitHub Release 并上传
`JN-ClaudeCode-vX.Y.Z.zip`（OTA 工件）。

网站与客户端的 **60 秒心跳**（`site/assets/js/ota.js` / `client/jncc.sh heartbeat`）
会自动感知新版本。

## 6. 上线后验证清单

```bash
curl -s https://cc.jnqj.net/api/me.php        # 期望 {"ok":false,"code":"auth_required"}
curl -s https://cc.jnqj.net/api/heartbeat.php # 期望 ok:true + latest 版本号
curl -s -o /dev/null -w '%{http_code}' https://cc.jnqj.net/api/download.php?p=win  # 未登录应为 401
```

浏览器：打开 https://cc.jnqj.net 切换 12 种语言；点击「Sign in」测试金牛ID与邮箱验证码；
登录后进入控制台查看 OTA 状态与心跳日志。
