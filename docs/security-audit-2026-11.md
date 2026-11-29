# 安全与缺陷审计（2026-11-20，开源前）

## 范围与方法

- 全部 PHP 文件静态扫描：26 条规则 × 345 个文件，命中 1357 条原始告警（大量为模板白名单/数字输出等误报，已逐类人工复核）。
- 路由模糊测试：39 个路由 × 22 个参数 × 2 组 XSS 载荷，约 1700 次请求。
- 链接完整性：从 21 个页面抓 138 条站内链接，0 条死链。
- 表单检查：所有 POST 表单均带 `_csrf`。
- 文件暴露：`.git`、`Data/Keys`、`CodexWikiSettings.php`、备份包、composer.json、README、docs 等 13 条路径。
- 特殊页面：39 个路由逐个请求，无 5xx。
- 方法/协议：PUT / DELETE / TRACE / OPTIONS 均 405。
- API：14 个读写边界用例（缺参、超长、负偏移、无 key、未知 action）。
- 导出：6 种格式 + 不存在词条 + 非法格式。
- 标题边界：路径穿越、控制字符、超长、尾随空格、中文/英文混排。

## 本轮确认并修复（13 项）

| # | 级别 | 问题 | 位置 | 修复 |
|---|---|---|---|---|
| 1 | 高 | JSON-LD 里 `headline`/`description` 未做 `<` 转义，构造页面名可闭合 `</script>` 执行脚本 | `Skins/default/header.php` | `json_encode` 加 `JSON_HEX_TAG/AMP/APOS/QUOT`，实测载荷不再出现 |
| 2 | 高 | `?clear=1` 任何被封 IP 都能自己解封 | `Code/bootstrap.php` | 只有 `sysop` 登录后才允许清除 |
| 3 | 高 | 验证码 TTL 只有 5 秒，输完账号密码再拖就必然过期 | `Code/captcha_lib.php` | 改为 120 秒，倒计时同步按整数秒显示 |
| 4 | 中 | `api&action=revisions` 返回服务器绝对路径 | `Code/api.php` | 只返回文件名 + rev 数字 |
| 5 | 中 | Host 头可污染 canonical/og:url | `Code/functions.php` | 优先 `site_url`；未配置时用 `SERVER_NAME`，不再用 `HTTP_HOST` |
| 6 | 中 | `composer.json`、`*.md`、`.env`、备份包可被直接下载 | `router.php` | 增加源码/配置/文档后缀黑名单，统一 404 |
| 7 | 中 | API 允许写入 `../x` 这类页面名，网页端打不开，落盘成脏文件 | `Code/api.php` | 拒绝含 `..` 或控制字符的标题 |
| 8 | 低 | 导出不存在的词条返回 200 空文件；非法格式静默退化成 XML | `Code/export.php` | 分别返回 404 / 400 |
| 9 | 低 | MathExt 用 `eval` 求值 | `extensions/optional/MathExt` | 换成调度场算法，纯四则运算，无 eval；已单测 8 组表达式 |
| 10 | 低 | 测试数据残留（测试词条、讨论、缓存） | `Data/` | 全部清理，词条恢复 5 个正式页 |
| 11 | 低 | 验证码倒计时用了未定义的 `left`，初始显示 NaN，且带小数 | `Code/captcha_lib.php` | 初始用 TTL，后续 `Math.ceil(left)`，整数秒 |
| 12 | 高 | `page.beforeDisplay` 复用了 beforeRender 的输出上下文，导致扩展内容整段重复（徽章、阅读时长都出现两份） | `Engine/ExtensionEngine.php` | beforeRender 追加后清空 `$out->html`，两阶段各自独立 |
| 13 | 中 | 只带 `?page=某词条` 的书签/外链会落到首页 | `Code/bootstrap.php` | 有 `page` 且无 `r` 时补 `r=view` |

## 复核后判定为非问题（抽样）

- 上传：后缀白名单 + 魔术字节 + 可执行代码扫描 + SVG 显式拒绝，均已生效。
- 登录：`password_verify` + `session_regenerate_id` + 失败限流 + 设备指纹。
- CSRF：集中校验，失败达阈值封 IP（`hash_equals` 比较）。
- 重定向：`next` 只允许站内相对地址，外部 URL 被丢弃。
- 页面正文：`<script>`、事件属性、`javascript:` 链接全部转义或剥离。
- 讨论：评论正文按 HTML 转义输出。
- API：写接口必须 `X-API-Key`（`hash_equals`），GET 写请求 404/401。

## 生态扩展（本轮新增 4 个）

`PageTrail`（面包屑）、`AutoToc`（自动目录）、`LinkCard`（链接卡）、`CodeBlock`（代码块），
全部原生清单、可后台启停、缓存自动失效；写法见 `extensions/engine/README.md`。

## 上线前仍需处理（非代码缺陷）

1. 配 `site_url`（现在 canonical 用 SERVER_NAME，正式域名要写死）。
2. 固定域名 + 证书（当前 trycloudflare 临时隧道会变）。
3. `Data/Keys` 离线备份。
4. 管理员口令更换、测试账号清理。
5. 生产环境关闭 `install.php`（已 403，但建议物理移走）。
6. 压测：验证码 30 张/分钟、API 限流按预期。


## 2026-11-21 复测追加

| # | 等级 | 问题 | 位置 | 处理 |
|---|---|---|---|---|
| 14 | 高 | `?r=reindex` 是纯 GET，管理员被外站链接诱导打开就会直接重建索引（CSRF/资源消耗） | `Code/reindex.php`、`Code/bootstrap.php` | GET 只出确认页；POST 必须带 CSRF 才执行。实测 GET 200 且索引 mtime 不变、无 CSRF POST 403、带 CSRF POST 302 且索引更新 |
| 15 | 中 | 强安全响应头被后面一段“统一响应头”覆盖成 `SAMEORIGIN` / `strict-origin-when-cross-origin` | `Code/bootstrap.php` | 删除重复弱头，最终值恢复 `X-Frame-Options: DENY`、`Referrer-Policy: same-origin`、`Permissions-Policy` 含 `payment`/`usb`；自检新增断言 |
| 16 | 低 | 上传提示区直接输出 `$m['text']`，扩展钩子写入的原始 HTML 可绕过 | `Code/upload.php` | 统一走 `cwFinalSanitize()`，保留普通提示与安全标签，剥离脚本/事件属性 |
| 17 | 低 | 重建索引确认页也吃 3 次/10 分钟限流，管理员点几次就 429 | `Code/bootstrap.php` | GET 确认页单独放宽到 10 次/10 分钟；POST 重建仍 3 次/10 分钟 |

自动检测同步（当时）：网页安全测试台曾做到 23 / 23 通过，新增“XSS 渲染：危险标签与事件属性”“响应头：强策略未被覆盖”，并把 `reindex` 必须 POST + CSRF 纳入 A01 检查。该测试台及入口已在后续版本移除，现行验收改用 `tools/security_audit.php`。

仍未闭环：真实浏览器 HTTP 级 XSS 回放、全部 POST 写操作全量回归、API 私密页 ACL。

| 18 | 中 | 2MB 请求体上限放在 CSRF 之后，3MB 非 multipart POST 在编辑页返回 403 而不是 413，且先解析超大表单 | `Code/bootstrap.php` | 上限移到 POST 入口、CSRF 之前；multipart 仍由 upload 自己的额度处理。实测 3MB 到编辑页/API key 均为 413 |

| 19 | 低 | `?r=logout` 是 GET，外站一个 `<img src="?r=logout">` 就能把已登录用户强制踢下线 | `Code/logout.php`、`Skins/default/header.php` | 页头改成 POST 小表单 + CSRF；GET 返回 405。实测 GET 405 且会话保留，POST 302 且会话退出 |
