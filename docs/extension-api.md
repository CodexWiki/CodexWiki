# CodexWiki 扩展开发契约

给要写扩展的人（或 AI）看的完整说明书。读完后你应该能不修改内核任何文件，
写出一个能装载、能被正文调用、能被卸载的扩展。

版本基线：1.0-LTS。全站扩展位于 `Extensions/`，**不需要 Composer，不需要命名空间，不需要构建步骤**。

---

## 一、目录结构与装载

```
Extensions/
├── AdvancedSyntax.php        ← 单文件扩展（无清单，靠文件名约定）
├── manifest.php              ← 旧式清单（保留兼容）
├── MyExtensions/                    ← 目录扩展（推荐）
│   ├── extension.json        ← 清单，必须叫这个名字
│   └── MyExt.php             ← 类文件，名字随意，会被自动 require
└── _template/                ← 官方骨架，复制即用（默认停用）
```

装载顺序（`Code/bootstrap.php` 的真实代码）：

```
require Hooks/HookManager.php
require Hooks/ExtensionRegistry.php
require Hooks/ParserFunctions.php
require Extensions/*.php                 单文件扩展
require Extensions/<扩展名>/*.php         目录扩展的类
ExtensionRegistry::boot()         读清单，装配 hooks / parserFunctions / tags
ParserFunctions::boot()           内核内置函数（if / expr / switch / len …）
```

三个结论：

1. **你的类文件不需要自己 include**，内核已经 require 过了
2. **清单缺失或 JSON 语法错**，内核会把错误记进「装载告警」，站点不白屏
3. `"enabled": false` 只停止装配，文件保留；删目录等于彻底卸载

---

## 二、清单格式

```json
{
  "name": "MyExt",
  "type": "parserhook",
  "version": "0.1.0",
  "author": "你的名字",
  "license": "GPL-2.0-or-later",
  "description": "一句话说明这个扩展做什么",
  "enabled": true,

  "hooks": [
    ["RenderHtml", "MyExt::onRenderHtml", 20]
  ],
  "parserFunctions": [
    ["myfn", "MyExt::fnMy"]
  ],
  "tags": [
    ["mytag", "MyExt::tagMy"]
  ]
}
```

字段规则：

| 字段 | 必填 | 说明 |
|---|---|---|
| `name` | 是 | 必须与目录名完全一致，否则装载告警 |
| `enabled` | 是 | `false` 时不装配任何东西 |
| `hooks` | 否 | **三元组**：`[钩子名, "类::方法", 优先级]`。优先级数字小者先执行，默认 10 |
| `parserFunctions` | 否 | **二元组**：`[函数名, "类::方法"]`，调用形式 `{{#函数名:参数}}` |
| `tags` | 否 | **二元组**：`[标签名, "类::方法"]`，调用形式 `<标签名 属性="值">内容</标签名>` |

⚠️ 三个最常见的错误：

1. 把 `hooks` 写成 `{"RenderHtml": "MyExt::m"}`（MW 的写法）——**本站只认三元组数组**
2. `name` 与目录名不一致 —— 会出现在「装载告警」里
3. 方法名拼错大小写 —— PHP 方法名不区分大小写，但类名区分

---

## 三、解析器函数

### 签名

```php
public static function fnMy(array $args): string
```

- `$args` 是按 `|` 切开的参数数组，**已转义**（`&` `<` `>` 已变成实体）
- 必须返回字符串；返回值会被当作已渲染 HTML 直接插入
- 抛出异常不会白屏，内核会把它变成一条 `<code class="cw-expr-error">函数执行失败：…</code>`

### 调用与参数

```
{{#myfn:甲|乙|丙}}     →  $args = ['甲', '乙', '丙']
{{#myfn:}}             →  $args = ['']
```

不支持命名参数（`{{#myfn:a=1}}` 会被当成一个普通参数 `a=1`）。

### 示例

```php
public static function fnMy(array $args): string
{
    $name = trim((string)($args[0] ?? ''));
    if ($name === '') { return ''; }
    return '<span style="color:#3366cc;">' . $name . '</span>';
}
```

---

## 四、标签

### 签名

```php
public static function tagMy(array $a): string
```

- `$a['content']` 是标签体（已转义）
- `$a['属性名']` 是每个属性（已转义），属性名转小写
- 自闭合写法 `<mytag/>` 也会进来，此时 `content` 为空串

### 两个必须知道的限制

1. **内层标签先被渲染**：`<outer><inner/></outer>` 里，`outer` 拿到的是 `inner` **渲染后的 HTML**，不是原始写法
2. **内核只认成对标签与自闭合标签**：`<mytag>` 没配 `</mytag>` 会被原样留给浏览器（通常什么都不显示）

### 属性解析

```php
$title = (string)($a['title'] ?? '');   // 对应 title="…"
```

属性名里的连字符保留原样：`<mytag data-x="1">` → `$a['data-x']`。

---

## 五、钩子（完整清单）

### 已埋点（订了真的会跑，共 29 个）

| 钩子 | 参数 | 触发时机 | 可拦截 |
|---|---|---|---|
| `BeforeRender` | `(string $title, string &$text)` | 正文解析前，拿到原始 wiki 源码 | 否 |
| `RenderWikiText` | `(string &$text)` | 正文解析后，包 HTML 前 | 否 |
| `RenderHtml` | `(string &$html)` | 整页 HTML 生成完毕 | 否 |
| `AfterRender` | `(string &$html)` | 同上，更晚 | 否 |
| `AfterEdit` | `(string $title, string $content)` | 编辑页输出前 | 否 |
| `BeforeEdit` | `(string $title, string &$content)` | 打开编辑页时 | 否 |
| `BeforeSave` | `(string $title, string &$content, string $summary)` | 保存前 | 返回 `false` 中止 |
| `AfterSave` | `(string $title, string &$content, string $author, string $summary)` | 保存成功后 | 否 |
| `BeforeMove` | `(string $from, string &$to)` | 移动前，可改目标名 | 否 |
| `AfterMove` | `(string $from, string $to)` | 移动完成 | 否 |
| `BeforeUpload` | `(string &$filename, string &$desc, array $file)` | 上传校验前 | 返回 `false` 中止 |
| `AfterUpload` | `(string $filename, string $path)` | 落盘成功后 | 否 |
| `UploadRejected` | `(string $filename, string $reason)` | 上传被拒 | 否 |
| `BeforeLogin` | `(string &$user)` | 登录校验前 | 返回 `false` 中止 |
| `AfterLogin` | `(string $user)` | 登录成功 | 否 |
| `BeforeRegister` | `(string &$user)` | 注册校验前 | 返回 `false` 中止 |
| `AfterRegister` | `(string $user, string $group)` | 注册成功 | 否 |
| `PermissionDenied` | `(string $perm, string $user, string $group)` | 权限不足被拒 | 否 |
| `BeforeSearch` | `(string &$q, array &$results)` | 搜索开始时，可改写查询串 | 否 |
| `AfterSearch` | `(string $q, array &$results)` | 结果集生成后，可过滤或重排 | 否 |
| `BeforePageList` | `(string &$kind, array &$pages)` | 所有页面 / 近期变更取数后 | 否 |
| `BeforeTalkPost` | `(string $page, string &$text)` | 讨论发帖前 | 返回 `false` 中止 |
| `AfterTalkPost` | `(string $page, int $postId)` | 发帖成功 | 否 |
| `BeforeExport` | `(array &$titles)` | 导出前，可增删词条列表 | 否 |
| `AfterExport` | `(string &$xml, int $count)` | XML 组装完、输出前 | 否 |
| `OnHealthCheck` | `(array &$report)` | 系统自检扫描后 | 否 |
| `OnPageView` | `(string $title)` | 词条页被查看 | 否 |
| `BeforeLog` | `(string &$channel, string &$action, string &$detail)` | 写日志前，可脱敏 | 否 |

> `$kind` 的取值：`allpages` / `recent`，方便同一个处理函数区分列表来源。

### 白名单里保留、但**确实没埋点**的（2 个）

`BeforeDelete` `AfterDelete`

本站没有「删除词条」功能（只有修订回滚），所以这两个点无处可埋。
它们留在 `HookManager::knownHooks()` 里只为了兼容按名订阅的历史扩展 ——
**订了不会跑**，别指望。

### 方法签名要求

```php
public static function onRenderHtml(string &$html): void { $html .= '…'; }
```

- 参数**必须**按上表原样声明（引用传递不能少 `&`，否则改不到原值）
- 返回值：`void` 或 `bool`；`false` 表示「中止后续处理函数」（仅标了可拦截的钩子有效）

### 递归保护

同一个钩子在执行栈上再次触发时会被跳过。**不要在钩子里调用会再次触发同一钩子的函数**
（例如在 `BeforeSave` 里保存另一个词条），否则第二次调用会被吞掉，看起来像「没生效」。

---

## 六、可用的内核函数

扩展里可以直接调用（都是全局函数）：

| 函数 | 用途 |
|---|---|
| `h($s)` / `hText($s)` | HTML 转义（`h` 转引号，`hText` 用 `ENT_NOQUOTES`） |
| `linkTo('view', ['page' => 'X'])` | 生成站内链接 |
| `t('key', '默认值')` | 读语言包 |
| `codexLog('类型', '对象', '说明')` | 写操作日志 |
| `isLoggedIn()` | 是否已登录 |
| `hasPerm('edit')` | 权限判断 |
| `cwTextSummary()` `cwTextWordCount()` | 文本工具（`Code/textutil.php`） |
| `cwFormatBytes()` | 字节数格式化 |
| `cwErrorInfo('CW-1001')` | 查错误码含义 |

**不要**在扩展里做的事：

- 直接 `echo`（会插到错误位置，破坏页面结构）
- 写 `Data/` 下的数据文件（会和内核的存储格式打架）
- 执行用户提供的代码（`eval`、`include $用户输入`）
- 访问网络（页面渲染时联网会把整站拖慢，且不好排查）
- 修改 `$_SESSION` / `$_GET` 的语义

---

## 七、与 第三方 Wiki 扩展的差异（不提供兼容层）

本引擎已删除 第三方 Wiki 兼容层，第三方 MW 扩展不能直接装载，必须按下面的差异重写成 CodexWiki 原生清单。**核心差异一句话**：

> MW 扩展依赖对象（`Article` `Parser` `OutputPage` `Title`），
> CW 里这些全没有，处理函数必须改成「标量 + 引用」。

| 第三方 Wiki | CodexWiki |
|---|---|
| `OutputPage &$out` + `$out->addHTML()` | `string &$html` + 字符串拼接 |
| `$out->addModules()`（ResourceLoader） | 自己输出 `<style>` / `<script>`（必须内联，不许外部文件） |
| `wfMessage('key')->text()` | `t('key', '默认值')` |
| `"Hooks": {"X": "Class::m"}` | `"hooks": [["X", "Class::m", 20]]` |
| `ParserFirstCallInit` 里 `$parser->setHook()` | 清单里写 `tags` |
| `$parser->setFunctionHook()` | 清单里写 `parserFunctions` |
| `wfAddExtensionStyle()` | 直接输出 `<style>` |
| 数据库 schema 升级 | 不支持，改用 `Data/<名字>/` 文件存储 |

**不支持的四类功能**（不要硬改，直接按 CW 原生方式实现或放弃）：特殊页注册、API 模块、ResourceLoader 样式包、数据库 schema 升级。

---

## 八、验收清单（每次改完都跑）

```bash
# 1. 语法
php -l Extensions/MyExtensions/MyExt.php
python3 -c "import json;json.load(open('Extensions/MyExtensions/extension.json'))"

# 2. 装载（必须复刻真实顺序，否则会误报「处理函数不存在」）
php -r '
define("CODEX_ROOT", getcwd());
require "Hooks/HookManager.php";
$h = new HookManager();
foreach (glob("Hooks/*.php") as $f) { if (basename($f,".php") !== "HookManager") require_once $f; }
foreach (glob("Extensions/*.php") as $f) { require_once $f; }
foreach (glob("Extensions/*/*.php") as $f) { if (basename($f) !== "manifest.php") require_once $f; }
require_once "Hooks/ExtensionRegistry.php";
ExtensionRegistry::boot($h);
ParserFunctions::boot();
foreach (ExtensionRegistry::listExtensions() as $k => $v) {
    echo $k, " hooks=", $v["hooks"], " fn=", $v["functions"], " tags=", $v["tags"], "\n";
}
echo "装载错误 ", count(ExtensionRegistry::listErrors()), " 条\n";
foreach (ExtensionRegistry::listErrors() as $e) { echo "  ", $e, "\n"; }'

# 3. 渲染（在站点上建一个测试词条，写进你的函数/标签，看输出）
php -r 'define("CODEX_ROOT",getcwd()); require "Code/cache.php"; echo cwCacheFlush()," 条缓存已清\n";'
```

第 3 步清缓存是必须的：**缓存键已包含代码指纹**（`cwCacheCodeVersion()` 取
`Code/functions.php`、`Code/view.php`、`Skins/default/header.php`、所有 `Extensions/*/extension.json`
与 `Extensions/*.php` 的最近 mtime），正常情况下改完自动失效；但如果你改的是别的文件
（比如只改了 `Extensions/MyExtensions/MyExt.php` 的方法体），指纹不会变，需要手动清一次。

---

## 九、本站现有扩展（可参考）

| 扩展 | 提供 | 值得学的地方 |
|---|---|---|
| `Extensions/AdvancedSyntax.php` | 2 钩子 | 单文件扩展的最小形态 |
| `Extensions/HelloExtensions/` | 1 钩子 + 1 函数 + 1 标签 | 三种形态齐全，注释最详细 |
| `Extensions/UtilityExtensions/` | 9 函数 + 7 标签 | 字符串与数值处理，含各种上限防护 |
| `Extensions/TimeExtensions/` | 5 标签 | 时间类排版，日期解析失败如何优雅降级 |
| `Extensions/UiExtensions/` | 6 标签 + 1 钩子 | 组件库，钩子注入脚本只注入一次的做法 |
| `Extensions/_template/` | 骨架 | 复制即用，默认 `enabled: false` |
