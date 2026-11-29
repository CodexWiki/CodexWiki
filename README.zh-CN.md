# CodexWiki

轻量、可加密、文件优先的 PHP Wiki 引擎。不依赖第三方 Wiki 程序，核心代码自研。

本仓库只包含**纯净版**源码。企业版、内部部署配置、真实密钥和用户数据不进入本仓库。

## 主要特性

- 词条、历史修订和元数据保存到文件或数据库，支持文件、SQLite、MySQL 驱动
- 页面内容可选静态加密，支持 AES-256-GCM 与后量子密钥封装
- 统一 `/api.php` 网关：程序化读写全部走 API，按 IP 与动作限流，写操作强制 CSRF
- 191 种界面语言包，1040 个界面键全量覆盖
- 内置审核员组：举报通知、账号/IP 封禁、CIDR 匹配、封禁标识与申诉流程
- 集中 POST 防线：CSRF、跨站判定、内容类型白名单、只读路由禁写、限流
- 内置 19 个业务扩展和 8 个引擎扩展，扩展管理页可查看和启停
- PWA manifest：手机可添加到主屏幕，不依赖第三方脚本

## 环境要求

- PHP 8.1+，需要 `mbstring`、`sqlite3`、`curl`、`xml`、`zlib`
- 需要 `gd`，并且要能处理 JPEG / PNG / GIF / WebP
- 可选 MySQL / MariaDB
- 推荐 Caddy 或 Nginx + PHP-FPM
- 临时演示可运行 `php -S 127.0.0.1:8082 router.php`，必须带 `router.php`

## 安装

1. 把源码解压到站点目录，确保根目录可写
2. 浏览器打开 `install.php`，按向导设置站点名、管理员和加密密钥
3. 安装完成后登录管理员账号
4. `Data/`、`Code/`、`bin/` 建议移出 Web 根目录；至少不要直接暴露 `Data/`

安装后可以运行只读检查：

```bash
php tools/smoke-test.php
php tools/smoke-test.php https://wiki.example.com
```

需要验证全新安装和数据库驱动时：

```bash
tools/test-install.sh
php tools/test-db.php
```

## 统一 API

所有程序化读写统一走 `/api.php`，不要直接引用 `Code/` 下的脚本。

读取动作包括：

- `ping`
- `siteinfo`
- `health`
- `page.get`
- `page.list`
- `search`
- `history`
- `password.type`

写入动作包括：

- `page.save`
- `page.delete`

写操作需要登录、具备对应权限，并携带 CSRF 令牌。API 文档见 [docs/api.md](docs/api.md)。

## 安全

- 密钥默认在 `Data/Keys/`，务必备份并异地保存；密钥丢失后密文无法恢复
- 生产环境不要把 `Data/` 暴露为静态目录
- 漏洞请按 [SECURITY.md](SECURITY.md) 私下报告，不要开公开 issue

## 发布包

```bash
./tools/build-release.sh pure
./tools/build-release.sh enterprise
```

`pure` 用于对外开源，会排除内部测试脚本、真实配置、数据库、密钥、备份和用户上传。  
`enterprise` 仅用于内部部署，不对外发布。

## 许可

GPL-3.0，见 [LICENSE](LICENSE)。

English documentation: [README.en.md](README.en.md)
