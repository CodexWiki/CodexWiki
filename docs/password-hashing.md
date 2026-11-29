# 密码哈希：Argon2id

## 结论

CodexWiki 的密码分两段：**浏览器端算 Argon2id，服务端只存 SHA-256 存证**。

客户端（`resources/crypto/argon2.umd.min.js`，hash-wasm）：`iterations=3`、`memorySize=65536`（64 MiB）、
`parallelism=1`、`hashLength=64` 字节 → 输出 128 位十六进制，实测约 288 ms（Chromium）。
服务端收到 hex 后只做 `hash_equals(hash('sha256', $hex), $stored)`，微秒级，**不做任何 Argon2 重算**。
明文口令永不落到服务端；没有 WASM 能力时直接拒绝登录，不回退到服务端哈希。

**分层设计**：客户端先用 WASM 的 Argon2id 算 19MB/2 轮（约 70ms），服务端再对结果算
19MB/2 轮（约 16ms）。两层叠加，服务器单次只需 19MB / 16ms，而不是 64MB / 110ms。
这是 PHP 内置算法（`PASSWORD_ARGON2ID`，PHP 7.4 起），前提是编译时带 sodium 或 libargon2。

## 为什么要换

bcrypt 的抗暴破能力被 GPU 摊薄：它只吃 CPU 和极小内存，一张显卡可以并行几百路。
Argon2id 是内存硬（memory-hard）设计，每算一次要真占 64MB 内存，显存和带宽先成为瓶颈，
同样预算下暴力破解的单次成本高一个数量级。同时它被 OWASP 明确列为首选口令哈希。

## 实现在哪

| 位置 | 作用 |
|---|---|
| `Code/security.php` | `CW_ARGON_OPTS` 常量、`cwHasArgon2id()`、`cwHashPassword()`、`cwHashAlgo()` |
| `Code/register.php` | 注册写库用 `cwHashPassword()` |
| `Code/install.php` | 建站时管理员密码用 `cwHashPassword()` |
| `Code/login.php` | 校验后检测旧哈希，登录成功即升级 |
| `Code/status.php` | 系统状态页显示当前实际算法 |

## 旧哈希怎么办

不用批量迁移。登录分支里做了这件事：

```php
if (defined('PASSWORD_ARGON2ID')
    && password_needs_rehash($hash, PASSWORD_ARGON2ID, CW_ARGON_OPTS)) {
    $users[$name]['hash'] = password_hash($pass, PASSWORD_ARGON2ID, CW_ARGON_OPTS);
    // 写回 users.json
}
```

用户下次登录时顺手升级，密码明文只在内存里过一遍，不落盘。

## 环境探测与回退

`cwHasArgon2id()` 会同时检查常量是否定义、`password_algos()` 里是否真有 `argon2id`。
没有就退回 bcrypt，注册流程不会因为算法缺失直接 fatal。

编译选项参考（从源码装 PHP 时别漏这两条）：

```
--with-sodium          # 提供 Argon2id
--with-zlib            # 词条 gzip 存储要用
```

## 实测记录（2026-11-14）

```
支持 Argon2id: 是
可用算法: 2y, argon2i, argon2id
新注册用户哈希: $argon2id$v=19$m=65536,t=4,p=1$…
单次哈希耗时: 107-124 ms
管理员 chenmo 首次登录: bcrypt → Argon2id（自动升级，无需手改数据）
```


## WASM 客户端哈希（本轮新增）

原 HxsSecurityPro 自带的 `resources/crypto/argon2.umd.min.js`（hash-wasm，MIT，29K，
WASM 内联）现在真的参与登录和注册了。

流程：

```
浏览器                          服务器
────────────────────────────────────────────────────────
密码 Test@12345
  ↓ hash-wasm argon2id(19MB/2轮, salt=codexwiki:<用户名>:v1)
128 位 hex
  ↓ POST password=<hex> + client_hash=1
                                Argon2id(19MB/2轮) → users.json
                              标记 client=1
```

登录时同一流程得到同一 hex，服务器只做一次 `password_verify`。

**为什么明文可以真正不离开浏览器**：salt 绑定用户名且参数公开可复现，
同一账号同一密码永远得到同一个 hex，所以服务器不需要原始口令也能验证。

**兼容**：`users.json` 里没有 `client` 标记的老账号（例如 `chenmo`）继续走明文校验，
不受影响。实测老账号登录 302 正常。

**降级**：浏览器算不出来（禁 JS / WASM 被策略拦）会提交 `client_hash=0` 走明文路径；
`client=1` 的账号在无 JS 环境下无法登录，页面给出明确提示
「这个账号使用了浏览器端加密，请在启用 JavaScript 的浏览器里登录」，
不静默失败。

## 量子加密（ML-KEM-768）的现状

`resources/crypto/mlkem.js`（54K，liboqs WASM）和 `tools/pqc/kyber_py`（纯 Python 实现）
都在位。服务端链路已验证：

```
python3 封装/解封装一致: True · 共享密钥 32 字节 · 密文 1088 字节
```

浏览器端这个库在本机 Node 环境里调不通（`generateKey` 传 usages 后报
`Unsupported algorithm`），而我没有验证过浏览器实测。所以**没有把它接进登录链路**——
一个没跑通的环节塞进认证流程，出问题就是全站登不进去。

要做的话顺序应该是：先在真实浏览器里跑通 `generateKey → encapsulateBits → decapsulateBits`，
再用 `exportKey raw` 把公钥交给 Python 侧做 `decaps`，两端共享密钥比对一致，最后才谈接入登录。

## 两种模式与开关

| 模式 | 存证格式 | 服务端开销 | 启用方式 |
|---|---|---|---|
| `pbkdf2`（默认） | `$pbkdf2-sha512$i=10000$salt$dk` | `hash_pbkdf2` 几毫秒，无内存压力 | 出厂默认，无需操作 |
| `wasm` | 64 位 hex（`SHA-256(客户端 Argon2id 结果)`） | `hash_equals` 微秒级 | `php tools/crypto.php on` |

命令行：

```
php tools/crypto.php status   # 看当前模式与账号分布
php tools/crypto.php on       # 启用浏览器端 Argon2id
php tools/crypto.php off      # 回退服务端 PBKDF2-HMAC-SHA512
```

模式写在 `CodexWikiSettings.php` 的 `password.mode`。切换模式不会自动转换已有账号的存证，
切换后旧账号需要用原口令重新登录一次（或重设口令）来完成迁移。
