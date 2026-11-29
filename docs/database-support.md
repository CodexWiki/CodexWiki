# 数据库支持与边界

本文说明 CodexWiki 当前支持的存储方式、各自的适用范围，以及切换数据库时**会迁移什么、不会迁移什么**。

## 支持矩阵

| 驱动 | 值 | 状态 | 适用场景 |
| --- | --- | --- | --- |
| 文件 | `file` | 稳定 | 单机小站、无数据库环境、最省部署 |
| SQLite | `sqlite` | 可用 | 单机小到中型站，零后台进程 |
| MySQL / MariaDB | `mysql` | 已在 MariaDB 10.6 实机通过 | 多用户、需要独立数据库服务的站点 |

CodexWiki **不支持 PostgreSQL**。`Drivers/SqlDriver.php` 的 PDO DSN 固定为 `mysql:`，传入其他数据库会直接连接失败。

## 数据库里存什么

数据库模式（`sqlite` / `mysql`）下，以下内容写入数据库表：

- `pages`：词条正文（加密后存储）、作者、更新时间
- `history`：历史修订
- `files`：上传文件登记
- `hook_registry`：扩展钩子清单
- `cw_users` / `cw_user_settings` / `cw_user_devices` 等：账号与设置
- `cw_posts`：社区帖子
- `cw_page_metrics`：页面浏览与点赞汇总
- `cw_page_view_blocks` / `cw_page_like_voters`：浏览分块与点赞人
- `cw_comments`：页面评论与社区帖子评论，正文加密，点赞人 JSON
- `cw_search_tokens`：搜索索引
- `cw_json_docs`：由 JSON 文件迁移过来的账号、帖子等记录

## 不在数据库里的内容

- `Data/Images/`、`Data/Avatars/`：媒体文件仍在磁盘
- `Data/Keys/`：主密钥和 ML-KEM 私钥，永远不要入库
- `Data/Metrics/`：文件模式下使用的浏览/点赞分片；数据库模式下由 `cw_page_metrics` 等表承接

## 从文件模式切到数据库

1. 备份 `CodexWikiSettings.php` 和整个 `Data/`。
2. 在 `CodexWikiSettings.php` 里把 `driver` 改成 `sqlite` 或 `mysql`，并填写对应配置。
3. 运行 `php update.php` 建表。
4. 如果已有文件词条，用导入脚本逐条 `readPage()` 后 `savePage()` 写入数据库。
5. 运行 `php tools/metrics-file-to-db.php`，把旧浏览/点赞统计导入 `cw_page_metrics`、`cw_page_like_voters`。
6. 运行 `php tools/comments-file-to-db.php`，把旧页面/社区评论导入 `cw_comments`；`update.php` 在评论表为空时也会自动导入。
7. 运行 `php tools/history-file-to-db.php`，把历史修订连同作者、摘要、原时间导入 `history`。
8. 运行 `php tools/json-store-migrate.php to-db`，把账号、帖子等 JSON 记录写入 `cw_json_docs`。
9. 运行 `php tools/doctor.php` 和 `php tools/smoke-test.php` 验收。

原文件不会被删除，迁移是复制，不是把文件变成数据库引擎。确认数据库内容完整前不要删 `Data/`。

## 当前测试状态

- SQLite：建表、写入、读取、搜索、分页、计数、账号、帖子均已跑通
- MySQL / MariaDB：MariaDB 10.6.23 实机通过建表、CRUD、历史、统计、点赞与 HTTP 冒烟，见 `docs/mysql-certification.md`
- MySQL 8.x、主从复制、连接池未实测
- 历史修订：已由 `tools/history-file-to-db.php` 单独迁移，正式站已导入 5 条
- 评论：正式站已导入 506 条（页面 4、社区 502），SQLite/MySQL 均实机通过
- 浏览与点赞：已由 `tools/metrics-file-to-db.php` 导入，正式站已迁移 2 个统计主体
- 图片、头像、上传文件：仍为文件/对象存储，这是有意边界，不是遗漏
- 评论已入库，不再是文件存储
