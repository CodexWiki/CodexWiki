# CodexWiki API

统一入口：`/api.php`。所有程序化读写都从这里进入，不再直接访问 `Code/` 下的 PHP 脚本。

- 响应格式：`application/json; charset=utf-8`
- 成功：`{"ok":true,...}`
- 失败：`{"ok":false,"error":{"code":"...","message":"..."}}`
- 每个请求都带 `X-RateLimit-Limit`、`X-RateLimit-Remaining`，限流触发返回 `429` 和 `Retry-After`
- 写操作必须登录，并带 `_csrf` 或 `X-CSRF-Token` 请求头

## 读取

| 动作 | 方法 | 参数 | 说明 |
|---|---|---|---|
| `ping` | GET | 无 | 连通性检查 |
| `siteinfo` | GET | 无 | 版本、驱动、语言、页数、登录状态、CSRF |
| `health` | GET | 无 | 轻量健康检查，不返回密钥 |
| `page.get` | GET | `page` | 读取词条正文、最新修订号 |
| `page.list` | GET | `offset`、`limit`、`prefix` | 分页列出词条 |
| `search` | GET | `q`、`limit` | 搜索词条标题 |
| `history` | GET | `page`、`limit` | 读取修订元数据，不返回正文 |
| `hxs_password_type` | GET | `username` | 返回 `hxsargon2id` 或 `legacy` |

## 写入

`page.save`（POST）：`page`、`content`、`summary`、`base_rev`、`_csrf`。`base_rev` 落后于最新修订时返回 `409`，需要重新拉取后保存。新建词条不允许空正文；已有词条清空必须显式传 `blank_ok=1`，否则返回 `422 blank_blocked`。

`page.delete`（POST）：`page`、`confirm=DELETE`、`_csrf`。需要管理员 `delete` 权限。

## 限流

| 范围 | 上限 |
|---|---|
| 单 IP 全 API | 180 次 / 分钟 |
| 普通读取 | 120 次 / 分钟 / 动作 |
| 写操作 | 30 次 / 分钟 / 动作 |
| 密码类型探测 | 30 次 / 分钟 |
| 后量子握手 | 20 次 / 分钟 |

页面本身仍由 `index.php` 渲染；直接访问 `Code/*.php`、`router.php`、`CodexWikiSettings.php` 一律 `404`。
