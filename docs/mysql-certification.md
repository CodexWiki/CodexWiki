# MySQL 实机认证记录

日期：2026-11-29
版本：CodexWiki `1.0.0-beta.50`（MySQL 认证始于 beta.49，评论入库在 beta.50 追加验证）

## 环境

- 系统：Ubuntu 22.04.5 LTS
- 数据库：MariaDB 10.6.23（Ubuntu 包 `mariadb-server-10.6`）
- 监听：`127.0.0.1:3306`
- 测试库：`cw_test`
- 测试账号：`cwtest`
- 站点驱动：`CodexWikiSettings.php` 中 `driver=mysql`
- 测试方式：独立临时站点，不碰正式站数据

## 已通过项

### 建表

`php update.php` 成功创建：

`pages`、`history`、`files`、`hook_registry`、`cw_search_tokens`、`cw_users`、`cw_user_settings`、`cw_user_devices`、`cw_ban_user_log`、`cw_watchlist`、`cw_reactions`、`cw_posts`、`cw_post_translations`、`cw_page_translations`、`cw_translation_checks`、`cw_json_docs`、`cw_page_metrics`、`cw_page_view_blocks`、`cw_page_like_voters`、`cw_comments`。

### 驱动测试

`CW_TEST_MYSQL=1 php tools/test-db.php` 结果：

- 页面写入、读取
- 搜索命中
- 页数统计
- 二次编辑产生历史
- 历史导入、作者保留、正文解密
- 浏览计数
- 点赞开启、计数、点赞人去重
- 点赞取消、计数归零

全部通过，SQLite 原有 5 项同时通过。

### HTTP 冒烟

独立 MySQL 站点在 `http://127.0.0.1:8096` 跑 `tools/smoke-test.php`，8 项全部通过。访问首页词条后：

```text
views 11 -> 12
页面显示：观看人数 12
```

说明页面请求已经把浏览数写进 MySQL，不只是 CLI 测试。

## 实机发现并修复的问题

取消点赞原 SQL：

```sql
UPDATE cw_page_metrics SET likes = MAX(0, likes - 1) ...
```

SQLite 的 `MAX()` 可当标量函数，MySQL/MariaDB 的 `MAX()` 是聚合函数，直接报 1064，事务回滚，点赞人数和计数都不会减。已按驱动分流：

- SQLite：`MAX(0, likes - 1)`
- MySQL/MariaDB：`GREATEST(0, likes - 1)`

修复后点赞开关、点赞人唯一、计数归零全部通过。

## 边界

- 评论已在 beta.50 进入 `cw_comments`；图片、头像、上传文件仍为文件存储。
- 正式站当前仍使用 SQLite，本次认证在独立测试站完成，没有改动正式站数据。
- 多机高并发、主从复制、连接池、超大表索引未在本次认证范围。
- MySQL 版本只在 MariaDB 10.6 上实测，MySQL 8.x 未单独跑。
