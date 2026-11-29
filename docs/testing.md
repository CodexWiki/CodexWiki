# 测试与验收

CodexWiki 的测试分三层，默认都不碰正式站点数据。

## 1. 只读冒烟测试

```bash
php tools/smoke-test.php
php tools/smoke-test.php https://wiki.example.com
```

覆盖首页、Top 榜、所有页面、社区、词条页、登录页、搜索页和安装入口。只发 GET 请求，不写数据。

## 2. 干净安装测试

```bash
tools/test-install.sh
```

脚本会：

1. 把源码复制到临时目录，排除 `Data/` 和真实配置
2. 运行 `tools/check-env.php`
3. 用 `bin/reset.php --confirm --install` 完成全新安装
4. 运行 `update.php` 验证升级流程
5. 启动临时 PHP 服务并执行冒烟测试
6. 结束后删除临时目录

注意：`bin/reset.php --install` 默认使用文件驱动，这是安装器的基础路径。数据库模式需要额外跑 `tools/test-db.php` 或手工切库验证。

## 3. 旧版发布包升级测试

```bash
tools/test-upgrade.sh /path/to/CodexWiki-旧版.zip
```

脚本用旧版包安装临时站点，覆盖当前源码，把配置改回旧名 `Settings.php`，再跑 `update.php`，最后确认新配置名已生成、首页词条哈希未变、旧文件不减少、8 项冒烟通过。没有旧包时脚本会跳过并返回 2。

## 4. 数据库驱动测试

```bash
php tools/test-db.php
```

对 SQLite 做建表、写入、读取、搜索、分页、计数测试；设置 `CW_TEST_MYSQL=1` 后还会跑 MySQL 的 CRUD、历史、统计和点赞。MySQL 需要先提供专用测试库。

## 5. 持续集成

`.github/workflows/ci.yml` 在 push / PR 时用 PHP 8.2 与 8.4 分别跑：全仓 `php -l`、SQLite 数据库测试、干净安装、旧配置改名、旧版升级脚本和纯净版/企业版构建，并把四个发布产物作为 artifact 上传。

本地可用同样命令预跑：

```bash
find . -path ./Data -prune -o -name '*.php' -print0 | xargs -0 -n 1 php -l
php tools/test-db.php
bash tools/test-install.sh
tools/test-upgrade.sh /path/to/旧版.zip
```

## 6. 上线前人工检查

- 从发布包解压，不覆盖已有 `Data/`
- 访问 `install.php` 完成安装，确认生成的是 `CodexWikiSettings.php`
- 登录后台，确认头像、通知、评论、点赞、Top 榜、翻译入口
- 检查 `Data/Keys/` 已备份
- 检查 `tools/doctor.php` 全部正常
- 手机视图确认页脚、工具栏和评论区分页没有错位

## 当前状态

- 冒烟测试：8/8 通过
- 干净安装：文件驱动通过
- 升级流程：通过
- 旧版安装包升级：beta.47 → beta.48 通过
- 旧配置名迁移：`Settings.php` → `CodexWikiSettings.php` 通过
- SQLite：建表与 CRUD 通过
- 统计迁移：文件统计导入 SQLite，浏览/点赞/点赞人读写与切换通过
- 评论：SQLite/MySQL 页面与社区评论读写、嵌套、点赞、删除子树通过；正式站迁移 506 条
- 历史迁移：文件历史修订导入 SQLite，原作者、摘要、时间保留
- MySQL / MariaDB：MariaDB 10.6.23 实机通过 13 项驱动测试与 8 项 HTTP 冒烟，见 `docs/mysql-certification.md`
- MySQL 8.x 与主从、连接池未实测
