# CodexWiki 代码结构说明

给接手的人看的模块地图。按目录列出每个文件的职责、公开函数、依赖关系，
以及「什么时候会用到它」。改动前先读这里，别去猜。

版本基线：1.0-LTS（alpha）。全站 62 个 Code 模块，无外部 CSS、无框架、无 Composer。

---

## 一、Code —— 服务端与页面

Code 目录同时承担「业务逻辑」和「页面模板」两个角色。命名规律：

- 页面路由文件（`?r=xxx` 对应 `Code/xxx.php`）：顶部有 `global $cfg, $driver;`，中间渲染，末尾 `require Skins/default/footer.php`
- 纯逻辑库（不直接渲染）：只定义函数，可被任意页面或 CLI 引入

### 1.1 基础设施

| 文件 | 职责 | 关键函数 |
|---|---|---|
| `bootstrap.php` | 唯一入口，装配配置/驱动/语言/钩子/扩展，分发路由 | 无（执行流） |
| `config.php` | 容错 JSON 解析器 + 默认配置 + 读写 | `cwDefaultConfig()` `cwLoadConfig()` `cwParseLooseJson()` `cwJsonErrorOffset()` `cwSaveConfig()` |
| `errors.php` | 错误码权威表（52 条，五段编号） | `cwErrorTable()` `cwErrorInfo()` `cwErrorCodeHtml()` |
| `functions.php` | 渲染与路由的公共函数集中地 | `renderWikiText()` `expandTemplates()` `allowSafeHtml()` `codexPagePath()` `linkTo()` `h()` `specialPageMap()` |
| `textutil.php` | 纯文本处理（含中文） | `cwTextSummary()` `cwTextWordCount()` `cwToHalfWidth()` `cwHighlight()` `cwTextKeywords()` `cwPinyinInitial()` |
| `validate.php` | 所有用户输入的校验闸门 | `cwValidateTitle()` `cwValidateSummary()` `cwValidateUploadName()` `cwValidateUsername()` `cwValidatePassword()` |
| `cache.php` | 页面渲染缓存（文件存储） | `cwCacheKey()` `cwCacheGet()` `cwCacheSet()` `cwCacheFlush()` `cwCachePrune()` `cwCacheStats()` |
| `pagestats.php` | 全站统计引擎（供状态页与 CLI 共用） | `cwStatsOverview()` `cwStatsTopEditors()` `cwStatsDailyEdits()` `cwStatsCategories()` `cwStatsAsciiChart()` |
| `imagetools.php` | 图片尺寸探测、缩略图、引用统计 | `cwImageSize()` `cwImageThumb()` `cwImageUsage()` `cwImageOrphans()` `cwFormatBytes()` |
| `export_formats.php` | wiki 语法 → Markdown / 纯文本 / JSON | `cwWikiToMarkdown()` `cwWikiToPlainText()` `cwPageToJson()` `cwSendDownload()` |
| `search_rank.php` | 查询解析、相关性打分、片段摘取 | `cwSearchParseQuery()` `cwSearchScore()` `cwSearchMatch()` `cwSearchSnippet()` |
| `syntax_ajax.php` | 编辑器实时语法检查端点（登录 + CSRF，64KB 上限） | `cwSyntaxAjax()` |
| `related` 逻辑 | 相关词条（共享出链 3 分 + 共同分类 2 分），在 `view.php` 内 | 无独立文件 |

### 1.2 词条生命周期

| 文件 | 路由 | 说明 |
|---|---|---|
| `view.php` | `?r=view` | 读词条 → 渲染（带缓存）→ 埋点 `OnPageView` |
| `edit.php` | `?r=edit` | 编辑器；保存前跑校验 + 语法检查 + `BeforeSave` |
| `history.php` | `?r=history` | 修订列表 |
| `diff.php` | `?r=diff` | 两版差异（并排 / 逐行） |
| `info.php` | `?r=info` | 页面信息（字数、链入、模板、分类、缓存年龄） |
| `move.php` | `?r=move` | 改名并迁移历史 |
| `protect.php` / `protect_rules.php` | `?r=protect` | 三档保护 none/semi/full |
| `delete` 不存在 | — | 按设计不提供页面自删 |

### 1.3 检索与聚合

| 文件 | 说明 |
|---|---|
| `search.php` | 走 `search_rank.php`：分词 → 过滤 → 打分 → 排序 → 高亮 |
| `recent.php` | 近期变更，支持按命名空间与天数过滤 |
| `allpages.php` / `prefix.php` | 全站目录，支持字母分组（`cwGroupByInitial`） |
| `category.php` / `uncat.php` | 分类索引 / 未分类 |
| `lonely.php` / `short.php` / `long.php` / `ancient.php` / `newpages.php` | 五类页面巡检清单 |
| `links.php` | 链入页面（反查引用） |
| `templates.php` | 模板列表与展开预览 |
| `files.php` / `newfiles.php` | 文件清单（含引用数与未使用标记） |
| `namespaces.php` | 命名空间说明 |

### 1.4 用户与权限

| 文件 | 说明 |
|---|---|
| `groups.php` | 四个用户组写死：guest / user / editor / sysop |
| `groups_page.php` | 权限矩阵（显示「有 / 无」） |
| `login.php` / `logout.php` / `register.php` | 会话与注册（注册开关受配置控制） |
| `prefs.php` | 个人参数（主题、宽度、字号、搜索高亮、条数） |
| `contributions.php` / `user.php` | 用户贡献与用户页 |
| `watch.php` / `watch_action.php` / `watchlist.php` | 监视列表 |

### 1.5 站点与容量

| 文件 | 说明 |
|---|---|
| `status.php` | 存储、内容统计、编辑曲线、排行、分类分布、运行环境 |
| `health.php` / `health_page.php` | 系统健康检查项 |
| `settings.php` / `config_page.php` / `default_settings.php` | 参数设置（分段：常规/编辑保护/缓存等） |
| `maintenance.php` | 维护清单特殊页集合 |
| `logs.php` | 操作日志 |
| `reindex.php` | 重建倒排索引（GET 确认页，POST + CSRF 执行） |
| `sitemap.php` | sitemap.xml |
| `special.php` | 特殊页索引（纯链接三列网格） |
| `version.php` / `assets.php` / `extguide.php` / `apidoc.php` | 版本、站点素材、扩展指南、接口说明（均需相应权限） |
| `syntaxcheck.php` / `syntax_check.php` | 语法检查页 + 检查器实现 |
| `syntax_ajax.php` | 编辑时实时检查（`?r=syntaxajax`），返回行号 + 错误码 |
| `lint_panel.php` | 编辑页保存前的软提示面板 |
| `notfound.php` | 404 |
| `install.php` | 安装向导 |
| `home.php` | 首页（受 full 保护，仅管理员可改） |
| `branding.php` | 品牌素材唯一读取入口（只读 `resources/`） |

---

## 二、Driver —— 存储驱动

| 文件 | 说明 |
|---|---|
| `DriverInterface.php` | 统一接口：`readPage` `writePage` `pageExists` `listPages` `deletePage` `revisionMeta` 等 |
| `FileDriver.php` | 默认实现。词条存 `Data/Revisions/Wikiword/<slug>.g`（gzip），历史 `Data/Revisions/history/<slug>.<ts>.g` |
| `SqliteDriver.php` | SQLite 单文件实现 |
| `SqlDriver.php` | MySQL / MariaDB 实现 |

切换驱动只改 `Data/site.json` 的 `driver` 字段，上层代码零改动。

**slug 规则**（三处必须一致）：空格 → `_`，斜杠 → `%2F`，其余 `rawurlencode`。

---

## 三、Hook —— 钩子与扩展

| 文件 | 说明 |
|---|---|
| `HookManager.php` | 注册 / 触发 / 优先级 / 可中止 / 递归保护 |
| `ExtensionRegistry.php` | 读 `Extensions/*/extension.json`，把 `hooks` / `parserFunctions` / `tags` 装到管理器 |
| `ParserFunctions.php` | `{{#fn:参数}}` 解析器函数注册表（if/ifeq/expr/switch/len/sub/pos/replace 等） |

**内置扩展**

| 扩展 | 提供 |
|---|---|
| `Extensions/AdvancedSyntax.php` | 2 个钩子，表格与嵌套列表的行为开关 |
| `Extensions/HelloExtensions/` | 1 钩子 + `{{#hello:}}` + `<badge>` |
| `Extensions/TimeExtensions/` | 5 个标签：`<timeline>` `<calendar>` `<since>` `<countdown>` `<progress>` |
| `Extensions/UiExtensions/` | 6 个标签：`<tabs>` `<stat>` `<statgroup>` `<rating>` `<quote-card>` `<grid>`，外加 RenderHtml 钩子注入 tab 脚本 |
| `Extensions/_template/` | 扩展骨架，`enabled:false`，复制改名即用 |
| `Extensions/UtilityExtensions/` | 9 个解析器函数（count/upper/pad/formatnum/plural/time/anchorencode/urlencode/repeat）+ 7 个标签（kbd/mark/abbr/steps/keyvalue/compare/chart） |

**装载顺序（不可改）**：

```
require Hooks/*.php
  → require Extensions/*.php
  → require Extensions/*/*.php
  → ExtensionRegistry::boot()
  → ParserFunctions::boot()
```

顺序错了会误报「处理函数不存在」。已有 30 个钩子点，其中 18 个真实埋点。

---

## 四、Skin —— 界面

全部内联在 `header.php` / `footer.php` / `toolbar.php`，**没有外部 .css 文件**。
只做电脑端（`viewport width=1180`，`html{min-width:1080px}`，媒体查询阈值 `max-width:0px`）。

工具栏分组：修订历史 / 链入页面 / 近期变更 / 所有页面 / 特殊页面 + 外观 + 参数设置 + 页面信息。

---

## 四分之一、扩展开发契约

写扩展前先读 `docs/extension-api.md`，里面有：

- 目录结构与**真实装载顺序**（`require Hooks/*` → `require Extensions/*.php` → `require Extensions/<名>/*.php` → `ExtensionRegistry::boot()` → `ParserFunctions::boot()`）
- 清单字段规则：`hooks` 是**三元组** `[钩子名, "类::方法", 优先级]`，`parserFunctions`/`tags` 是二元组
- 29 个**已埋点**钩子及精确参数签名；2 个白名单遗留项（`BeforeDelete` `AfterDelete`，没埋点）
- 与 第三方 Wiki 扩展的差异说明（本站不提供兼容层，第三方扩展须重写）
- 验收清单：`php -l` + 复刻装载顺序的验证脚本 + 清缓存

## 四分之三、段落编辑

`Code/functions.php` 里三个函数支撑「只编辑一节」：

| 函数 | 作用 |
|---|---|
| `cwSections($text)` | 按 `== 标题 ==` 切分，返回每节的标题与行号区间，序号从 1 |
| `cwSectionText($text, $n)` | 取出第 n 节原文（含标题行） |
| `cwSectionReplace($full, $n, $new)` | 把新内容合并回全文；新内容缺标题行时自动补回原标题 |

链路：`view.php` 用 `cwAnnotateSections()` 给每个 `<h2>` 挂「编辑」链接
→ `?r=edit&page=X&section=N` → `edit.php` 只载入该节、标题栏标语节名
→ 保存时把提交内容 `cwSectionReplace()` 回全文再落盘。
只有登录且有 `edit` 权限才挂链接。


## 安全模块（对照 OWASP）

| 文件 | 职责 |
|---|---|
| `Code/security.php` | 登录失败限速（5 次锁 15 分钟）、客户端 IP、上传真实图像头校验 |
| `Code/bootstrap.php` | 全局安全响应头、会话 Cookie 属性、生产环境关闭错误回显 |
| `docs/security-owasp.md` | OWASP Top 10 逐项对照，含"未覆盖"与"刻意不做"清单 |

安全基线以 `docs/security-owasp.md` 为准，改安全相关代码请同步更新那份文档。

## 五、Lang —— 语言包

`Languages/packs/<code>.php`，返回 PHP 数组（**不是 JSON**）。缺键自动回退英文，再回退代码里的默认值。

当前状态：**73 个语言包，111 键，覆盖率 100%**。
其中约 30 个核心键（搜索/登录/编辑/保存/标题/作者/时间/摘要等）由人工逐语言翻译；
其余键在 `tools/langcheck.php --fill` 时以英文补齐，文件内用注释
`// --- 以下键暂用英文，待母语者校对 ---` 分隔，方便接手的人只翻那一截。

新增语言三步：
1. 复制 `Languages/en.php` 为新代码
2. 翻译数组值，键名不动
3. 在语言选择器注册表里登记

---

## 六、tools —— 命令行

| 脚本 | 用途 |
|---|---|
| `doctor.php` | 体检：文件权限、扩展、驱动、索引、PHP 版本 |
| `grant.php` | 账号管理：list / create / grant / revoke / passwd / delete / promote |
| `stats.php` | 统计报告，`--json` / `--days=N` |
| `langcheck.php` | 语言包覆盖率检查，`--fill` 用英文补齐缺失键，`--json` 机器可读 |
| `env-restore.sh` | 环境自愈：装 PHP、起站点、拉 cloudflared、建隧道、写 tunnel-*.txt |

---

## 七、File —— 数据目录

| 路径 | 内容 |
|---|---|
| `Data/Revisions/Wikiword` | 词条正文（gzip `.g`） |
| `Data/Revisions/history` | 历史版本 + `.meta.json`（作者、摘要、字数） |
| `Data/Images` | 上传图片；`thumb/` 存缩略图 |
| `Data/Index` | 倒排索引、分类映射 |
| `Data/Users` | 账号、个人设置、封禁 |
| `Data/System` | 隧道、保护规则、锁 |
| `Data/Cache/pages` | 渲染缓存（可安全清空） |
| `Data/Logs` | 操作日志 |
| `resources/` | 品牌素材（logo、favicon、页脚图），唯一读取入口 |

**打包备份时排除**：`Data/Images/thumb`、`Data/Backups`、`Data/Logs`、`Data/Discussions/*.json`、`Data/Protection/*.json`、`Data/Users/users.json`、`Data/Watchlist/*`、`Data/Cache`。

---

## 八、改代码前的三条规矩

1. **不要新增外部 CSS / JS 文件**。界面样式一律进 `header.php` 的内联 `<style>`。
2. **不要让普通用户能改首页与管理页面**。`protect_rules.php` 已把它们锁成 full，绕开保护等于开后门。
3. **新增或修改 PHP 文件后必须 `php -l` 检查语法**，语法错误会让整站白屏。
