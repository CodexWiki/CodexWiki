# 安全对抗测试记录

测试环境：本机 HTTPS 入口（Caddy 反代 → PHP 8.5），2026-11-14。

## 测试结果

| 攻击类型 | 载荷 | 结果 |
| --- | --- | --- |
| 敏感文件直连 | `/Data/System/master.key`、`users.json`、`invert.index` | 404 |
| 源码直连 | `/Code/functions.php`、`/Drivers/FileDriver.php`、`CodexWikiSettings.php`、`router.php` | 404 |
| 路径穿越 | `page=../../../../etc/passwd`、`..\..\windows` | 400 |
| 数组参数 | `?page[]=x` | 400 |
| 超长参数 | `page`/`q` 超 200 字符 | 414 |
| CSRF | 无令牌 POST 登录、注册 | 403 |
| 反射 XSS | 搜索框注入 `<script>` | 已转义，原样标签未出现 |
| 会话固定 | 登录前后对比 Cookie | SID 已重新生成 |
| 未登录访问 | `account`、`settings`、`config`、`upload`、`edit` | 403 / 302（edit 为只读源码视图） |
| 恶意上传 | `shell.php` | 扩展白名单拒绝 |
| 伪造图片 | 仅含 PNG 魔数、无有效图像 | 拒绝，未落盘 |
| 登录爆破 | 连续错误密码 | 第 5 次后锁定 15 分钟 |
| SQL 注入 | `' OR 1=1--`、`1;DROP TABLE users` | 无 SQL 报错、无异常响应 |
| Host 头注入 | 伪造 Host | 正常处理，无反射 |

## 本轮修正

1. **路径穿越**：`page` 参数未做校验，`../../etc/passwd` 返回 200 并回显输入。
   现入口层拦截含 `..`、空字节、控制字符的标题，直接 400。
2. **账号枚举**：登录失败区分「账号不存在」与「密码错误」，可用于探测账号是否存在。
   现统一为「用户名或密码错误」。
3. 会话固定：确认登录时调用 `session_regenerate_id(true)`。

## 已知未覆盖

- 登录限流按 IP 计数，换 IP 可绕过。
- 一次性恢复码消耗逻辑已实现，但 TOTP 尚未在界面提供绑定向导。
- 用户私有数据（草稿、个人设置）目前仍为明文落盘。

## 设备指纹

- 每台设备首次访问时，服务端生成 32 字节随机种子，写入 `CW_DEVICE` Cookie
  （一年有效、`HttpOnly`、`SameSite=Lax`、HTTPS 下带 `Secure`）。
- 指纹 = `SHA-512("codexwiki-device|" + 种子)`，共 128 位十六进制。
- 同一设备指纹固定；换设备、清 Cookie、换浏览器即视为新设备。
- 落盘于 `Data/Users/Devices/<md5(用户名)>.json`，单账号最多保留最近 20 台。
- 「账号安全」页可查看设备名、指纹前 16 位、最后活跃时间，并移除陌生设备。

注意：这是 Cookie 级标识，不是硬件级绑定。清空浏览器数据会得到新指纹，
它用于「发现异常登录、管理会话」而不是强制性的设备准入。

## 硬件密钥登录（已停用）

硬件密钥登录与绑定入口已全部移除；登录页仅保留密码登录和“记住这台设备 30 天”。
旧的 `?r=webauthn` 接口统一返回 410，不再参与登录。

## 滚动 SHA-256 令牌

每次请求生成 `CW_TICK = SHA-256(random || 上一次令牌 || 时间)`，
写入会话与 Cookie（`HttpOnly`、`SameSite=Lax`、HTTPS 下 `Secure`）。
每个请求的值都不同，旧值不可复用，用于标记「本次访问」。

## 验签实现（不依赖 openssl）

1. 有 `openssl_verify` 扩展 → 走原生快路径（毫秒级）。
2. 没有扩展 → 内置纯 PHP 实现（`Code/bignum.php` + `Code/ecc.php`），
   自实现 256 位大数运算、P-256 曲线点运算、ECDSA 验签，
   不依赖 GMP / BCMath / openssl。

纯 PHP 路径实测：验签正确（与 openssl 交叉验证一致）、篡改签名与换消息均被拒，
单次耗时约 7 秒 —— 这是 PHP 做 256 位椭圆曲线运算的现实代价。

## 内置 OpenSSL（随包分发）

`runtime/openssl/` 内含 openssl 3.0.2 命令行与 libcrypto/libssl，
运行时通过 `LD_LIBRARY_PATH` 指向该目录，不依赖宿主机的 PHP openssl 扩展。

轻量方式：`openssl dgst -sha256 -verify <pub.pem> -signature <sig.bin> <data.bin>`

验签优先级：

1. PHP 的 `openssl_verify` 扩展（若存在，毫秒级）
2. 内置 openssl 命令行（约 34 ms，宿主无扩展也能用）
3. 纯 PHP ECDSA（约 7 秒，无二进制可用时兜底）

内置二进制为 x86_64 Linux 版本。其他架构请删除 `runtime/openssl/`，
系统会自动回退到纯 PHP 实现（功能不缺失，只是慢）。

## 硬件密钥验签的执行顺序（开源版）

1. PHP 的 `openssl_verify` 扩展 —— 若存在，毫秒级。
2. `runtime/openssl/` 里的 openssl 命令行 —— 由 `tools/bundle-openssl.sh` 生成。
3. 内置纯 PHP ECDSA（`bignum.php` + `ecc.php`）—— 都不存在时兜底，约 7 秒。

仓库默认不带 `runtime/openssl/`（那会多占 2.3M 且只有单一架构可用）。
部署后执行一次：

```sh
sh tools/bundle-openssl.sh
```

脚本会按当前机器的架构，把本机 openssl 与它依赖的库复制进来并自检。
x86_64、ARM 都能用，不需要跨架构分发二进制。

## 图片与性能（1.0-LTS）

**上传自动压缩到 200 KB 以内**（`cwImageShrink`）：
先按质量 85 → 46 逐级重编码，仍超标再按 0.85 → 0.24 逐级缩小尺寸。
PNG 保持透明、GIF 动画不重编码。实测 220 KB 的 2400×1600 图压到 165 KB，耗时 36 ms。

**图片懒加载**：文件列表、素材表、正文插图统一带 `loading="lazy" decoding="async"`，
首屏之外的图不参与初次渲染，滚动到位才取。

**搜索提速**：`cwPlainTextFromTitle()` 优先读 `Data/Cache/plain/` 的纯文本缓存，
缓存有效时完全跳过词条解密。19 条词条的查询从 31–45 ms 降到 17–20 ms。

## PHP 版本安全审查（安装硬门槛）

`Code/phpguard.php` 的 `cwPhpSecurityAudit()`：低于所在分支最低安全版本，
或分支已停止安全维护（≤ 8.0），安装程序直接拒绝，按钮不可点。

| 分支 | 最低安全版本 | 代表性漏洞 |
|---|---|---|
| 8.5 | 8.5.0 | 暂无公开高危 |
| 8.4 | 8.4.1 | 早期修复 |
| 8.3 | 8.3.14 | CVE-2024-8925 / 8926 / 8927 |
| 8.2 | 8.2.29 | 2025 年内多个修复 |
| 8.1 | 8.1.31 | CVE-2024-4577（Windows CGI 可远程执行） |
| ≤ 8.0 | 拒绝 | 已停止安全维护 |

自测结果：7.4.33 拒绝、8.0.30 拒绝、8.1.20 拒绝、8.1.31 放行、8.3.8 拒绝、8.5.12 放行。
表随官方安全公告更新即可，无需改逻辑。

## PNG 压缩

PNG 走「无损 9 级 → 减色 256 → 按比例缩一次 → 再减色」四步，
减色用调色板量化，尺寸不变、透明保留。
实测 2.15 MB 的高熵 PNG 压到 138 KB，耗时 169 ms。

## CVE 自查结论

**第三方依赖面：零。** 项目没有 `composer.json`、没有 `vendor/`、不引外部包，
所以不存在「某个 Composer 包爆了 CVE、整站跟着中招」这类风险。

**PHP 版本面：已封堵。** `Code/phpguard.php` 在安装时拦截低于分支最低安全版本的 PHP，
≤ 8.0 一律拒装（已停止安全维护，后续漏洞不会有补丁）。

**OpenSSL 面：已收窄。** `runtime/openssl/` 不再随包分发，条形包内不含旧版 libcrypto。
需要硬件加速验签的部署者，用 `tools/bundle-openssl.sh` 自行从系统拷贝，
版本由所在系统决定、由系统包管理器打补丁。

**自研代码审计（已修复项）**
- XSS：12 种 payload 全部转义，`hText()` 用 `ENT_QUOTES`，`allowSafeHtml()` 校验标签平衡，`cwFinalSanitize()` 兜底
- 路径穿越：`page=../../../../etc/passwd` 由 200 改为 400
- CSRF：无令牌 POST 返回 403
- 会话固定：登录前后 SID 变化，旧会话作废
- 账号枚举：失败提示统一为「用户名或密码错误」
- SQL 注入：全站不用 SQL（JSON/文件存储），安装程序的库名已过滤反引号
- 命令执行：全部 `exec`/`shell_exec` 调用点均使用 `escapeshellarg`，无参数直传
- 上传：扩展名白名单、像素上限、伪造 PNG 被拒且不落盘
- 暴力破解：同一账号连续失败 5 次锁定 15 分钟

**已知遗留（如实记录）**
1. 纯 PHP ECDSA 验签单次约 7 秒。未装 openssl 扩展的机器上，攻击者可反复提交假签名消耗 CPU；
   有 openssl 扩展时走原生路径（毫秒级），不触发该路径。
2. WebAuthn 只在服务端用模拟 attestation 做过单元验证，真机安全密钥未实测。
3. 客户端派生参数（Argon2id 的 memorySize=65536）写在 `resources/crypto/kdf.js` 里，能被读到；隐藏只是不让人一眼看到，不是密码学意义上的不可知。
