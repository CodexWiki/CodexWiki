# 安全加固与缺陷修复（2026-11-14 第二轮）

## 一、最严重的问题：数据目录直接可下载

`php -S` 会把站点根下任何真实文件当静态资源发出去。实测结果：

| 路径 | 修前 | 内容 |
| --- | --- | --- |
| `Data/Users/users.json` | 200 | 全部账号与口令哈希 |
| `Data/System/master.key` | 200 | 32 字节主密钥 |
| `Data/Index/invert.index` | 200 | 105KB 全文索引 |

等于把家底挂在公网上，登录再严也没意义——攻击者不需要登录。

修法：新增 `router.php` 作为内置服务器的路由守卫，只放行两类静态资源：

1. `resources/` 与 `Skins/` 下的图片、字体、脚本、样式
2. `Data/Images/` 下的图片本体与缩略图

其余任何真实存在的文件一律返回 404，且不透露文件是否存在。目录穿越（`..`）直接 400。

同时给 `Data/`、`Data/Users/`、`Data/System/` 各加一份 `.htaccess`，覆盖 Apache 部署的情况。

启动方式已改为：

```
php -S 127.0.0.1:8082 router.php
```

复测：上面三个路径全部 404，站点 15 条路由、静态资源、登录 POST、图片访问全部正常。

## 二、并发写会互相覆盖

词条层原本有 `flock` + 临时文件 rename，但用户数据、个人设置、保护规则这些 JSON 是裸写：

```php
file_put_contents($usersFile, json_encode($users));   // 读 → 改 → 写，全程无锁
```

两个人同时注册，各自读到「1 个账号」的旧快照，后写的会把先写的那个盖掉。

修法：`Code/functions.php` 加两个通用函数：

- `cwAtomicWrite($path, $data)` — 临时文件 + rename，读到的永远是完整版本
- `cwJsonTransaction($path, $fn)` — 排他锁内读-改-写，回调返回新数组

改造点：`register.php`、`login.php`（哈希升级）、`prefs.php`、`protect.php`、`protect_rules.php`、`health.php`、`cache.php`。

注册的重名检查也挪进了锁里，避免两个请求同时抢同一个用户名。

实测：并发注册 4 个 → 全部成功；再并发注册 8 个 → 全部成功，一个没丢。

## 三、搜索随词条数线性变慢

原实现每次搜索都遍历全部词条，逐个 gzip 解压 + 正则剥标签。219 个词条时：

- 冷缓存 **2.0s**
- 命中缓存 0.4–0.7s（提速约 5 倍）

修法：`cwPlainTextCached()` 把剥完标签的纯文本落到 `Data/Cache/plain/`，用词条 mtime 做失效判断。页面没改就直读缓存，省掉解压和正则两条最重的开销。

`rebuildIndex()` 原本按空格分词——中文没有空格，整段中文会变成一个「词」，索引等于废的。现改为中文按相邻二元组切分（「加密算法」→ 加密 / 密算 / 算法），并顺带预热纯文本缓存。实测 219 词条生成 1921 个词元。

## 四、修正一处误判

上一轮我说「权限只有两级」是错的。实际 `Code/groups.php` 已有四组：guest / user / editor / sysop，配套 `can()` 与 `requirePerm()`，权限项九种（read/edit/talk/upload/move/protect/maintain/debug/prefs）。这块原本就是完整的，不需要改。

## 五、当前状态

| 项目 | 状态 |
| --- | --- |
| 敏感文件直连 | 已阻断（404） |
| 并发写覆盖 | 已修（实测 12 并发零丢失） |
| 搜索性能 | 219 词条 0.4s（原 2.0s） |
| 中文索引 | 已修（二元组分词） |
| 全站回归 | 15 条路由 + 静态资源 + 登录 POST 全部正常 |
| PHP 告警 | 0 |

## 输入校验补齐（第 3 轮）

发现 `Code/validate.php` 里六套校验函数只有 `cwValidateTitle` 被 `import.php` 用过，
注册、编辑、上传三条主链路全部绕开了它（注册自己写了 2-20 位正则 + "密码至少 6 位"，
所以 `abc123`、`aaaaaaaa` 都能注册成功）。本轮接入：

- `register.php` → `cwValidateUsername()` + `cwValidatePassword()`
- `edit.php` → `cwValidateContent()` + `cwValidateSummary()`（在 BeforeSave 之前拦）
- `upload.php` → `cwValidateUploadName()`

规则本身也抬高：密码 8 位起、大写/小写/数字/特殊字符四类缺一不可、连续重复 4 次拦截、常见弱口令 18 条黑名单；
标题与用户名拦零宽与方向控制字符（U+200B–200F / 202A–202E / 2060–2064 / FEFF）。

入口层三处加固：

- 数组形式参数（`?page[]=x`）统一 400，原先会 Typeerror 崩溃并写一条 Fatal
- `page` / `r` / `q` 超过 200 字符返回 414
- `router.php` 不再把 `Data/Images` 下的 `svg` 当静态资源放行（SVG 是 XML，可带脚本）；
  且 `/File`、`/Code`、`/Driver`、`/Hook`、`/Lang`、`/Ext`、`/docs`、`/tools`、`/bin`
  前缀一律 404，不再回落到首页

上传另加像素上限：单边 ≤ 8000、总像素 ≤ 2500 万，防解码时内存爆炸。

## 第 4 轮：敏感文件直连与可重复检测

本轮抓到的真实问题不是页面报错，而是“数据文件能被公网直接下载”：

- PHP 内置服务器原先没有带 `router.php` 启动，`/Data/Users/users.json`、`/Data/System/backup.log`、
  `/Data/Posts/<hash>.json` 全部返回 200，账号哈希、UID 密文、帖子密文可被绕过登录直接拿走。
- 统一改为 `php -S 127.0.0.1:8110 -t . router.php` 启动，并在 `router.php` 增加
  `X-Content-Type-Options: nosniff`、`Referrer-Policy: no-referrer`、控制字符/空字节拒绝。
- 根 `.htaccess`、`Data/.htaccess`、`Code/.htaccess`、`tools|bin|qa|docs|release/.htaccess`
  补齐 Apache 部署防线；`Skins/.htaccess` 只禁 PHP 模板，CSS/JS/图片继续放行。
- 未命中路径不再回落首页返回软 200，`/nope`、`/robots.txt`、`/sitemap.xml` 现在都是 404。
- HTTPS 判定改为“`site_url` scheme + 当前 Host 同主机”，Cloudflare 隧道下 Cookie 也能带上
  `Secure`、`HttpOnly`、`SameSite=Strict` 和 HSTS。
安全测试不再随站点分发，发布前用外部压测与安全扫描工具检查；站点自带 `tools/doctor.php` 只做部署体检。

注意：Nginx/FPM 不读 `.htaccess`，部署时必须把 `Data`、`Code`、`tools`、`CodexWikiSettings.php`
写进 `location` 拒绝规则，不能只靠 Apache 文件。

## 第 5 轮：191 个语言/方言逐键覆盖

用户看到的问题不是单个翻译错，而是语言包层面的结构问题：

- 191 个语言包中只有 6 个完整，其余普遍缺 5 个 UID 键；
- 大量包残留 `<unk>` 机器翻译标记；
- 阿拉伯语等把 `%s` / `%d` 写成阿拉伯百分号 `٪ s`，运行时把占位符原样显示；
- 部分包把中文词直接混进非中文句子，形成半中文界面；
- 维吾尔语、阿拉伯语、希伯来语等 RTL 语言被启动逻辑直接删掉，语言列表里根本选不到；
- RTL 手机视图仍给 `main` 留了侧栏宽度，整页向左偏出屏幕 224px。

本轮处理：

1. 以 608 个中文基准键为清单，给所有语言包补齐缺失键，空值和 `<unk>` 清零；
2. 强制把 `٪ s` / `٪d` 统一成 ASCII `%s` / `%d`；
3. 占位符与英文基准不一致的词条，运行时自动退回英文，不再显示 `%s` 字面量；
4. 非汉字语言包中的中文残留改为英文兜底；粤语、吴语、闽南语、日语保留汉字；
5. 取消 RTL 语言过滤，191 个语言/方言全部可选；
6. 修复 RTL 手机视图的 `margin-right`，页面回到 0..390 的正常宽度；
7. 新增 `tools/lang-audit.php`，一条命令审计 191 个包的键、空值、占位符、中文残留和 `<unk>`。

复测：

```text
php tools/lang-audit.php
语言包：191 个 · 基准键 608 个
缺失 0 · 空值 0 · 占位符错位 0 · 中文残留 0 · <unk> 0
全部通过
```

客家语按罗马字恢复为 `Theu-yap`、`Ten-ngip`、`Phien-sia`，去掉 `è/ê/â/á/à/ī` 等重音和组合音标，避免字体缺字方框；390px 页头语言按钮收窄到 82px，语言/齿轮/菜单保持同一行，320px 只保留“文A”，齿轮和菜单不再被挤出屏幕。

阿拉伯语、希伯来语、乌尔都语、维吾尔语实测 `dir=rtl`，390px 手机宽度 `scrollWidth=390`，没有横向溢出。
