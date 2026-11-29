# CodexWiki 安全基线 · OWASP Top 10 (2021) 对照

本文是本站安全防御的**唯一权威清单**。每一节都写清楚：OWASP 要求什么、本站怎么做的、代码在哪、还剩什么风险。

维护原则：**不做假装的安全**。做不到或不愿做的地方直接写"未覆盖"，不写"已加固"充数。

---

## A01 访问控制失效（Broken Access Control）

### 本站措施

| 层 | 做法 | 位置 |
|---|---|---|
| 页面级 | 写操作页统一 `requirePerm('xxx')`；未登录访问直接 302 到登录页 | `Code/groups.php` |
| 能力级 | `can('edit')` / `can('move')` / `can('upload')` 逐项判定，不靠页面名猜 | 同上 |
| 对象级 | 词条保护三档（无 / 半 / 全），`protectLevelOf()` + `canEditTitle()` 双重判定 | `Code/protect_rules.php` |
| 敏感页 | `apidoc.php` 用 `requirePerm('debug')`，普通用户直接看不到这个文件的存在 | `apidoc.php` |
| 导入导出 | `export` 只导出公开词条，`import` 要 `maintain`（等价 sysop） | `Code/export.php` / `Code/import.php` |
| 越权写入 | 段落编辑保存时从**磁盘**读全文再合并，不信客户端传来的全文 | `Code/edit.php` |

### 设计上刻意不做的事

- **不做站内改权限**。管理员只能由服务器命令行授予（`tools/user.php`）。网页端没有"把某人提成管理员"的入口，从根本上掐掉提权链。
- **不开放删除功能**。没有删词条、删用户、删文件的能力，也就没有对应的越权删除风险。

### 残余风险

`import` 权限可以创建任意命名空间页面（含 `模板:`）。这是刻意保留的管理能力，不属于漏洞，但只该给信得过的人。

---

## A02 加密机制失效（Cryptographic Failures）

### 本站措施

| 项 | 做法 |
|---|---|
| 密码存储 | `password_hash()` 走 PHP 默认算法（当前为 bcrypt），`password_verify()` 校验，**不存明文、不自造哈希** |
| 密码比对 | 常数时间比较由 `password_verify()` 内部保证，不受时序攻击 |
| 会话 Cookie | `HttpOnly`（JS 读不到）+ `SameSite=Lax`（跨站 POST 不带）+ HTTPS 下自动加 `Secure` |
| 传输 | 生产环境经 Cloudflare 隧道走 HTTPS，检测到 HTTPS 时自动下发 HSTS |
| 敏感数据外泄 | 词条正文、日志里不写密码、不写原 IP（限速表只存 `md5(ip)`） |

### 未覆盖

- **不支持用户自定义密码策略强度**。注册只有长度下限，没有复杂度要求。
- **本地开发环境是 HTTP**，此时 `Secure` 不生效（代码里按实际协议判断，不硬编码）。

---

## A03 注入（Injection）

### 本站措施

| 类型 | 做法 | 位置 |
|---|---|---|
| SQL 注入 | MySQL / SQLite 驱动全部走 PDO **预处理语句**，SQL 里不拼用户输入 | `Drivers/SqlDriver.php`、`Drivers/SqliteDriver.php` |
| XSS（输出） | 所有输出走 `h()` / `hText()`（`htmlspecialchars`）。`hText()` 用 `ENT_NOQUOTES` 是给正文段落用的，标签内属性一律用 `h()` | `Code/functions.php` |
| XSS（富文本） | `allowSafeHtml()` 只放行白名单标签，`<script>` / `on*` / `javascript:` 一律清掉 | `Code/functions.php` |
| 路径穿越 | 标题里的 `/` 编码成 `%2F` 后落盘，`../` 无法构造；文件名一律 `basename()` | `Drivers/FileDriver.php`、`Code/files.php` |
| 命令注入 | 唯一调用外部命令的地方（备份打包）用 `escapeshellarg()` 包裹并固定参数 | `Code/backup.php` |
| 文件上传 | **读真实图像头**（`getimagesize()`），扩展名与真实 MIME 不一致直接拒绝——只改后缀的 PHP 木马过不了 | `Code/security.php::cwValidateImageUpload()` |
| XML 解析 | 出现 `<!DOCTYPE` / `<!ENTITY` 直接拒绝（挡 XXE 与 billion laughs） | `Code/import.php::cwImportRejectDtd()` |
| 头部注入 | 重定向目标只接受本站相对路径，拒绝 `://` 与 `//`（防开放重定向） | `Code/login.php` |

### 实测记录

- 传一个内容是 `<?php echo "pwned"; ?>` 的 `fake.jpg` → 返回「不是能被识别的图片（可能被改了扩展名）」。
- 传一个实体炸弹 XML → 返回「XML 含有 DOCTYPE / ENTITY 声明，出于安全考虑拒绝导入」，落盘 0 个。

---

## A04 不安全设计（Insecure Design）

### 本站措施

| 设计原则 | 落地 |
|---|---|
| 默认拒绝 | 未登录默认只能读；任何写操作先过权限，权限不足直接挡，不是"先做再检查" |
| 失败要响 | 配置解析失败不静默吞掉，记一条 `CW-2001` 并在 Special:Config 里显示；语法检查 52 条错误码 |
| 限幅 | 导入 ≤500 篇、单篇 ≤512KB、单文件 ≤2MB（取 PHP 实际配置）；`repeat` ≤50、`pad` ≤200、`chart` ≤20 条 |
| 不设计危险能力 | 无任意 HTML 执行、无站内删档、无站内提权、无远程请求 |
| 可回退 | 每次保存前旧版本进历史；编辑支持回滚；有 `tools/backup.php` |

### 残余风险

`enable_tabs` 等扩展会在页面里注入一小段 JS。这在设计上等价于"允许扩展作者执行代码"，所以扩展必须由站长自己放进去，不能由网页端安装。

---

## A05 安全配置错误（Security Misconfiguration）

### 本站措施（`Code/bootstrap.php` 统一发头）

```
Content-Security-Policy: default-src 'self'; img-src 'self' data: https:;
  style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline';
  font-src 'self' data:; connect-src 'self'; object-src 'none';
  base-uri 'self'; frame-ancestors 'none'; form-action 'self'
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: same-origin
Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=()
Cross-Origin-Opener-Policy: same-origin
Strict-Transport-Security: max-age=31536000; includeSubDomains   (仅 HTTPS)
```

- **错误不回显**：`display_errors=0`，错误进服务器日志，访客看不到绝对路径与堆栈。
- **点击劫持**：`frame-ancestors 'none'` + `X-Frame-Options: DENY` 双保险。
- **MIME 嗅探**：`nosniff` 让浏览器不把 `.jpg` 当脚本执行。

### 为什么 CSP 里有 `unsafe-inline`

本站样式与脚本全部内联在 `header.php` 里（你明确要求不引外部 `.css` / `.js`）。要严格禁用内联就得拆外部文件，与你的要求冲突。取舍是：**宁可放开内联，也不引第三方资源**——没有外部源可被篡改，供应链风险为零。

### 未覆盖

- 没有 `Content-Security-Policy-Report-Only` 收集端（会往外部发请求，属于引外部依赖）。
- `php -S` 内置服务器不做 `.htaccess` 那类目录保护；生产部署需在 Caddy/Nginx 层再关目录列表。

---

## A06 脆弱和过时的组件（Vulnerable and Outdated Components）

### 本站措施

- **零第三方依赖**。没有 Composer 包、没有 vendor 目录、没有前端框架、没有 CDN 引用。供应链攻击面为零，这是本项目最大的安全优势。
- 唯一外部依赖是 PHP 自身与 `cloudflared`（隧道），由站长自己升级。

### 未覆盖

- 代码里没有做 PHP 版本下限的显式检查与告警（建议 PHP ≥ 8.0）。

---

## A07 身份识别与认证失效（Identification and Authentication Failures）

### 本站措施

| 攻击 | 防御 | 位置 |
|---|---|---|
| 暴力破解 | 同一来源失败 5 次锁 15 分钟；锁定期内连正确密码也拒 | `Code/security.php` |
| 账号枚举 | **"账号不存在"也计入失败次数**，堵住无限枚举用户名 | `Code/login.php` |
| 会话固定 | 登录成功后 `session_regenerate_id(true)` 换发新 ID | 同上 |
| 会话窃取 | Cookie `HttpOnly` + `SameSite=Lax`，XSS 拿不到也跨站带不走 | `Code/bootstrap.php` |
| CSRF | 所有 POST 走 `csrfCheck()`；令牌随会话生成 | `Code/functions.php` |
| 注册滥用 | `enable_registration` 开关，默认由站长控制 | `Data/site.json` |

### 实测记录

连续 5 次错密码 → 第 6 次返回「尝试次数过多，请 15 分钟后再试。」；正确密码登录 → 302，Cookie 名 `CW_SESSION`，带 `HttpOnly` `SameSite=Lax`。

### 未覆盖

- 没有双因素认证。
- 没有"异地登录提醒"。

---

## A08 软件和数据完整性失效（Software and Data Integrity Failures）

### 本站措施

| 项 | 做法 |
|---|---|
| 上传完整性 | 真实图像头校验（见 A03），拒绝伪装扩展名的文件 |
| 反序列化 | **全站不使用 `unserialize()`**，配置与用户数据统一 `json_decode`，天然免疫 PHP 对象注入 |
| 词条完整性 | 每次保存前旧版本进 `Data/Revisions/History/`，可回滚；`tools/backup.php` 打全站包 |
| 模板完整性 | 模板是普通词条，改错可回滚，不会静默污染全站 |
| 缓存完整性 | 缓存键含代码指纹 `cwCacheCodeVersion()`，代码变了旧缓存自动失效 |

### 未覆盖

- 备份包没有签名校验（本站无"从备份自动恢复"功能，所以不存在被投毒包还原的风险）。

---

## A09 安全日志与监控失效（Security Logging and Monitoring Failures）

### 本站措施

| 事件 | 是否记录 | 落点 |
|---|---|---|
| 登录失败 | 记（含未知账号） | `Data/Logs/security.log` |
| 登录成功 | 记 | `Data/Logs/wordlogs.log` |
| 词条保存 | 记（含摘要） | 同上 |
| 上传 | 记 | `Data/Logs/uploadlogs.log` |
| 上传被拒 | 记 | 同上（`UploadRejected` 钩子） |
| 导入被拒 | 显示在结果页 | 导入页消息区 |
| 配置损坏 | 记 `CW-2001` | Special:Config |
| 健康巡检 | 有专门页面 | Special:Health |

- **日志只写服务器端**，网页端没有任何读日志的入口（工具栏里的日志项已删除）。
- 日志不含密码、不含原 IP（限速表用 `md5(ip)`）。

### 未覆盖

- 没有告警通道（发现爆破不会主动通知管理员，只能事后看文件）。
- 日志没有自动轮转，靠 `tools/` 手工清理。

---

## A10 服务端请求伪造（SSRF）

### 本站措施

- **全站没有出站请求能力**：没有 `curl_exec()`、没有 `fsockopen()`、没有对远程地址的 `file_get_contents()`。搜遍全站源码确认零出站。
- 导入只解析本地字符串，不去拉取远程 XML（不提供"从 URL 导入"这种便利功能，正是为了不引入 SSRF）。
- 外链在正文里只是链接文本，服务器不会去访问。

### 结论

**这一类对本站不适用，且不是"暂时不做"，是设计上根本不具备该能力。**

---

## 附：安全相关的总清单

| 编号 | 措施 | 状态 |
|---|---|---|
| 1 | 安全响应头（CSP / nosniff / DENY / Referrer / Permissions） | 已实施 |
| 2 | 会话 Cookie HttpOnly + SameSite + Secure | 已实施 |
| 3 | 登录后换发 session ID | 已实施 |
| 4 | 登录失败限速（5 次 / 15 分钟） | 已实施，实测通过 |
| 5 | 账号枚举也计数 | 已实施 |
| 6 | 上传真实图像头校验 | 已实施，实测通过 |
| 7 | XML 拒绝 DOCTYPE / ENTITY | 已实施，实测通过 |
| 8 | 导入大小上限取 PHP 真实配置 | 已实施 |
| 9 | 单篇正文 512KB 上限 | 已实施 |
| 10 | 生产不显示错误细节 | 已实施 |
| 11 | 密码 bcrypt + 常数时间校验 | 原有 |
| 12 | 全站输出转义 + 富文本白名单 | 原有 |
| 13 | SQL 全预处理 | 原有 |
| 14 | 路径穿越防护 | 原有 |
| 15 | 开放重定向防护 | 原有 |
| 16 | 无第三方依赖 | 原有（设计） |
| 17 | 无出站请求（SSRF 免疫） | 原有（设计） |
| 18 | 无站内提权 / 无删除功能 | 原有（设计） |

## 不做的功能（明确记录，避免以后有人提议时重复讨论）

- 站内改权限 / 站内提成管理员 —— 提权链的根，永远不做
- 站内删除词条 / 用户 / 文件 —— 破坏性操作，永远不做
- 任意 HTML / 任意脚本执行 —— 等于把站交给访客
- 从 URL 导入 XML —— 引入 SSRF
- 公开 API 文档与入口 —— 你明确拒绝过
- 双因素认证 —— 单人自用站点，收益低于复杂度
- 安全头报表收集端点 —— 会往外部发请求，破坏"零外部依赖"
