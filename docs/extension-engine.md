# 扩展引擎（自研）

`Engine/ExtensionEngine.php` 是本站自己的扩展框架，**不引入 第三方 Wiki 代码**，
只借鉴它的分层思路：清单驱动 → 类自动加载 → 钩子总线 → 解析钩子 → 样式/消息。
**语法沿用大家熟悉的写法**（`{{#函数:参数}}`、`<标签 属性="值">`），
但清单字段、钩子名、扩展 API 全部是本站自己的命名，不复用 第三方 Wiki 的名字。

## 目录

```
extensions/engine/<Name>/
  extension.json
  <类文件>.php
  css/…（可选）
```

## 清单（原生格式）

```json
{
  "engine": "codexwiki",
  "name": "ReadTime",
  "version": "1.0.0",
  "type": "parserhook",
  "description": "…",
  "requires": {"codexwiki": ">=1.0.0-alpha", "extensions": ["OtherExt"]},
  "autoload": {"ReadTime": "ReadTime.php"},
  "hooks": {"parser.firstCallInit": [["ReadTime::init", 10]]},
  "messages": {"zh-hans": {"readtime.chars": "全文约 %d 字"}},
  "resources": {"styles": ["css/readtime.css"]}
}
```

- `requires.codexwiki` 做版本比较，不满足就跳过并记录告警
- `requires.extensions` 做依赖排序，缺依赖/成环都会报错
- `enabled: false` 或后台停用时只登记、不加载

## 钩子

| 事件 | 签名 | 时机 |
|---|---|---|
| `parser.firstCallInit` | `(ExtParserContext $parser)` | 解析器就绪，注册标签/函数 |
| `page.beforeRender` | `(&$html, ExtOutputContext $out)` | 生成 HTML 后 |
| `page.beforeDisplay` | `(ExtOutputContext $out)` | 输出前收尾 |
| `page.saved` | `($title, $text)` | 保存成功 |

优先级数字小者先跑。

## 扩展里能用的 API

- `$parser->registerTag('tag', fn)` / `$parser->registerFunction('name', fn)`
- `$parser->getTitle()`：当前词条（解析期动态取，装载期不用）
- `$out->addHtml()` / `$out->getTitle()` / `$out->msg()`
- `ExtensionEngine::message('key', '兜底')`
- `h()`：HTML 转义

## 自带扩展

`PageTrail`（面包屑）、`AutoToc`（自动目录）、`ReadingTime`（阅读时长）、
`KeyHint`（快捷键）、`LinkCard`（站外链接卡）、`CodeBlock`（代码块）、
`Variables`（页面变量）、`EngineBadge` / `HelloCard`（示例）。
完整清单与第三方扩展写法见 `extensions/engine/README.md`。

## 命令行

```
php tools/ext.php list          # 列出 + 启停状态
php tools/ext.php check         # 只校验清单，不启站
php tools/ext.php disable Name
php tools/ext.php enable Name
```

后台「扩展管理」页也能勾选启停，写 `Data/System/engine_extensions.json`。

## 缓存

页面 HTML 缓存 key 会混入 `ExtensionEngine::signature()`（清单 mtime + 启用状态），
启停或升级扩展后旧缓存自动失效，不会出现“关了扩展页面还在跑旧标签”。
