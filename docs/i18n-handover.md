# CodexWiki 多语言（i18n）扩展开发说明

> 这份文档是给接手这个任务的 AI 工程师看的。读完它应该能直接动手，不需要回头问需求方。
> 目标：把 CodexWiki 的多语言能力从「界面语言可切」扩展到「词条级多语言 + 错误码多语言 + RTL 布局」，对齐 第三方 Wiki 的 i18n 体验。

---

## 0. 项目硬约束（违反即返工）

| 约束 | 说明 |
|---|---|
| 真 PHP，无框架 | PHP 8.1，禁止 composer、禁止框架、禁止 ORM |
| 文件优先存储 | 词条是 `Data/Revisions/Wikiword/<标题编码>.g`（gzip），历史是 `Data/Revisions/history/` |
| 不引入危险功能 | 不开放任意 HTML、无 `eval`、无 shell_exec 处理用户输入、无自删词条接口 |
| 不引入外部 CDN/CSS | CSS 全内联在 `Skins/default/header.php`，不允许外链字体 |
| 只做电脑版 | viewport 1180，最小宽 1080，不做手机适配 |
| 所有特殊页只显示中文名 | URL 是 `Special:XXX`，浏览器标题和页面标题用中文 |
| 管理员只能命令行授予 | `tools/grant.php create <名> <密码> sysop` |
| 中文输出 | 错误提示、界面文案默认中文；多语言扩展要让英文用户看到英文 |

站点根目录：`/home/user/Doubao/chats/865666251897602/CodexWiki/`
本地起站：`(cd CodexWiki && setsid nohup php -S 127.0.0.1:8082 > /tmp/php_8082.log 2>&1 &)`

---

## 1. 现有 i18n 基础（已经做完，不要重做）

| 已有 | 位置 | 说明 |
|---|---|---|
| 语言注册表 | `Languages/registry.php` | 返回数组：`code => ['native'=>母语名,'name'=>English,'dir'=>'ltr'|'rtl']`，已登记 40+ 种语言 |
| 语言包 | `Languages/packs/<code>.php` | 每个文件返回关联数组 `['key'=>'文案', ...]`，**不是 JSON** |
| 语言加载 | `Code/bootstrap.php` 第 87-100 行 | 加载 registry、回退包 `en.php`、当前语言包；`$GLOBALS['langs']` / `$GLOBALS['lang']` / `$GLOBALS['langCode']` / `$GLOBALS['langDir']` |
| 文案函数 | `Code/functions.php` 第 684 行 `t($key, $default)` | 取当前语言文案，缺键回退 default |
| 顶部语言选择器 | `Skins/default/header.php` 第 1325 行 | `<select onchange="switchLang(this.value)">` |
| 用户语言偏好 | `Data/Users/prefs.json` 或 `prefsLoad()` | 登录用户的语言偏好已持久化 |
| Cookie 兜底 | bootstrap 里读 `$_SESSION['lang']` / `$_COOKIE` | 已实现 |

**现状的缺口（这次要做的）：**

1. 词条级多语言：`首页/lang:en`、`首页/lang:es` 这类翻译页不存在
2. 词条页没有「语言切换栏」（列出已有翻译版本）
3. 错误码体系（`Code/errors.php`）只有中文，未走 `t()` 函数
4. RTL 布局：`registry.php` 里 `ar/fa/he` 已标 `dir=rtl`，但 CSS 没有 RTL 翻转样式
5. `Special:LanguageVersions`（全站多语言版本列表）不存在
6. CLI `tools/lang.php` 不存在
7. 魔法词 `{{LANG}}` `{{LANGNAME}}` 未注册（已有的是 `{{PAGENAME}}` 等，在 `Code/functions.php::expandTemplates`）
8. 钩子 `BeforeLanguageLoad` / `AfterLanguageChange` 未登记
9. `<lang lang="fr">文本</lang>` 标签未注册
10. 编辑器提示文字未走 `t()`

---

## 2. 待做清单（按优先级）

### P0 — 词条多语言

**命名约定**：`<原标题>/lang:<代码>`，例如：
- `首页`（中文主词条）
- `首页/lang:en`（英文翻译）
- `首页/lang:es`（西班牙语翻译）

**要改的文件：**

1. **`Drivers/FileDriver.php`**
   - `slug()` 已经把 `/` 编码成 `%2F`，所以 `首页/lang:en` 在磁盘上是 `首页%2Flang%3Aen.g`，**不需要新存储格式**
   - 但要加一个辅助函数：`languageVariants(string $title): array`，扫 `Data/Revisions/Wikiword/`，返回 `[code => 文件]`

2. **`Code/view.php`**
   - 在标题栏下方、正文之前，渲染一个「语言切换栏」：列出 `languageVariants($page)` 返回的所有代码，每个代码链到对应翻译页
   - 若用户访问 `首页/lang:en`，页头小字显示「这是 首页 的英语版本」

3. **`Code/functions.php::expandTemplates`**
   - 注册新魔法词：
     - `{{LANG}}` → 当前语言代码（如 `zh-hans`）
     - `{{LANGNAME}}` → 当前语言母语名（如 `简体中文`）

### P0 — 错误码多语言

**现状**：`Code/errors.php` 的 `cwErrorTable()` 返回硬编码中文。

**做法**：
- 把错误码的 `title` 和 `fix` 改成 `t('err_'.$code.'_title', '中文默认')` 形式
- 在 `Languages/packs/en.php` 里补上对应的英文 key
- 中文包 `zh-hans.php` 里也补全（即使默认就是中文，也走 `t()` 保持统一）

错误码清单见 `Code/errors.php::cwErrorTable()`，共 21 个，每个要译 2 个字段（title、fix）。

### P1 — RTL 布局

**`Skins/default/header.php`** 里已有 `<html dir="<?= $GLOBALS['langDir'] ?>">`，但 CSS 没有 RTL 规则。

补一组 CSS：
```css
html[dir="rtl"] .mw-main { flex-direction: row-reverse; }
html[dir="rtl"] .mw-tools-bar { right: auto; left: 0; }
html[dir="rtl"] .mw-notice { border-left: none; border-right: 3px solid ...; }
```
关键：不要写新样式表，全部追加到现有 `<style>` 块末尾。

### P1 — Special:LanguageVersions

**新文件 `Code/language_versions.php`**：
- 扫所有词条，找出哪些有 `/lang:` 子页
- 输出表格：主词条 | 已有语言列表 | 链接到缺失语言的「创建翻译」页
- 路由 `languageversions` 加入：
  - `Code/bootstrap.php` 的 case
  - `Code/functions.php::specialPageMap()` 和 `specialPageLabels()`
  - `Code/special.php` 的索引列表

### P1 — CLI `tools/lang.php`

```bash
php tools/lang.php list              # 列出所有 registry 里的语言
php tools/lang.php check <code>      # 对比 en.php，列出该语言包缺的 key
php tools/lang.php stats            # 每个语言包的 key 数 / 覆盖率
php tools/lang.php export <code>     # 导出该语言包为 JSON 给翻译者
```

`check` 命令就是 `array_diff_key(en.php, 当前包)`，不要做别的。

### P2 — `<lang lang="fr">文本</lang>` 标签

在 `Hooks/ParserFunctions.php::boot()` 里 `addTag('lang', ...)`：
- 输出 `<span lang="fr">文本</span>`
- CSS 加 `[lang="fr"] { font-family: ... }`（不要引外部字体）

### P2 — 钩子登记

在 `Hooks/HookManager.php::knownHooks()` 里加：
- `BeforeLanguageLoad`：参数 `(&$curLang)`，可改语言选择
- `AfterLanguageChange`：参数 `($old, $new, $userId)`

只登记，不强制埋点；埋点在 bootstrap 加载语言包前后。

---

## 3. 安全红线（做的时候别踩）

1. **语言包只能服务器文件层改**：网页端不做「上传语言 JSON」功能。管理员想改翻译，直接改 `Languages/packs/*.php` 文件。
2. **词条翻译页也走编辑保护**：`首页/lang:en` 应继承主词条的保护级别，不能因为它是子页就放开。
3. **不引入翻译 API**：不要接 Google Translate / DeepL，全部是人工写。
4. **RTL 不要破坏 LTR**：所有 RTL 规则用 `html[dir="rtl"]` 前缀包裹，LTR 页面零影响。
5. **语言选择器不要加新页面**：沿用顶部下拉框，不要做语言设置向导页。

---

## 4. 验收标准（做完自测）

```bash
# 1. 所有改动文件 lint 通过
for f in $(find Code Hook Lang tools -name '*.php'); do php -l $f; done

# 2. 本地起站后这些路由不报错
for r in home view settings syntaxcheck special languageversions; do
  curl -s -o /dev/null -w "$r=%{http_code}\n" "http://127.0.0.1:8082/?r=$r"
done

# 3. 切换语言后界面文案真的变了
curl -s -b cookie.txt "http://127.0.0.1:8082/?lang=en" | grep -q "Log in"
curl -s -b cookie.txt "http://127.0.0.1:8082/?lang=zh-hans" | grep -q "登录"

# 4. 错误码多语言
curl -s "http://127.0.0.1:8082/?lang=en&r=syntaxcheck" | grep -q "CW-1001"  # 码不变，说明变英文

# 5. 创建一个翻译页，词条页出现语言切换栏
# 手动：编辑 首页/lang:en，写 "Welcome to CodexWiki"，保存后访问 首页 应看到 EN 链接
```

---

## 5. 不要做的事

- 禁止：不要把语言包改成 JSON（项目统一 PHP 数组）
- 禁止：不要重写 `t()` 函数
- 禁止：不要新增 CSS 文件
- 禁止：不要新增 JS 文件
- 禁止：不要加翻译记忆库 / 机器翻译
- 禁止：不要改 FileDriver 的存储格式
- 禁止：不要动 `Code/protect_rules.php`（刚做完的编辑保护，别动）

---

## 6. 关键文件速查

| 想改什么 | 去哪改 |
|---|---|
| 界面文案 key | `Languages/packs/<code>.php` |
| 新语言登记 | `Languages/registry.php` |
| 文案函数 | `Code/functions.php::t()` |
| 词条渲染 | `Code/view.php` |
| 新特殊页 | `Code/<name>.php` + bootstrap case + specialPageMap + specialPageLabels + special.php 索引 |
| 新解析器函数 | `Hooks/ParserFunctions.php::boot()` |
| 新钩子点 | `Hooks/HookManager.php::knownHooks()` |
| 错误码 | `Code/errors.php::cwErrorTable()` |
| 配置开关 | `Code/config.php::cwDefaultConfig()` + `Data/site.json` |
| 样式 | `Skins/default/header.php` 的 `<style>` 块末尾 |
