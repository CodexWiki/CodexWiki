# 扩展加密能力接入报告

日期：2026-11-14
范围：把扩展包里自带的加密能力真正接到站点上，并全部在浏览器里跑，服务端不执行任何加密运算。

## 一、接入的四项能力

| 能力 | 来源库 | 载体 | 位置 |
| --- | --- | --- | --- |
| Argon2id 口令派生 | `argon2.umd.min.js`（hash-wasm，29K，WASM 内联） | 浏览器 | `resources/crypto/` |
| ML-KEM-768 抗量子密钥封装 | `mlkem.js`（54K，WASM） | 浏览器 | `resources/crypto/` |
| AES-256-GCM 对称加密 | 浏览器原生 WebCrypto | 浏览器 | 无外部依赖 |
| TOTP 动态口令 | 浏览器原生 WebCrypto HMAC-SHA1 | 浏览器 | 无外部依赖 |

服务器只负责发页面、发库文件、把结果记下来。

## 二、实测数据（Chromium 1180×900，真实浏览器）

| 项目 | 结果 | 耗时 | 细节 |
| --- | --- | --- | --- |
| Argon2id | 通过 | 86–113 ms | 19MB / 2 轮 / 1 线程，输出 128 位十六进制 |
| ML-KEM-768 | 通过 | 9–19 ms | 密文 1088 字节 · 共享密钥 32 字节 · 解封装逐字节一致 |
| AES-256-GCM 往返 | 通过 | 11 ms | 256 位密钥 · IV 12 字节 · 明文还原一致 · 篡改被拒 · AAD 绑定有效 |
| TOTP | 通过 | 10 ms | 6 位动态码，30 秒一片，跨片必不同 |

ML-KEM 的 1088 字节密文、32 字节共享密钥与 Python 侧 `kyber_py` 完全一致，两端参数已对齐。

## 三、踩过的三个坑（都已修）

1. **CSP 拦死 WASM**
   `script-src 'self' 'unsafe-inline'` 不允许 `WebAssembly.compile`，两个库都加载成功但一编译就报 CSP 违规。
   修：CSP 加 `'wasm-unsafe-eval'`（只放行 WASM，不放行 `eval`）。
   影响面：这是全站响应头，任何页面想用 WASM 都必须先过这一关。

2. **`encapsulateBits` 是两参**
   签名是 `encapsulateBits(algorithm, key)`，不是单参。只传 key 时，库把 key 当算法名去校验，抛出 `Unsupported algorithm`。
   这个错误信息极具误导性，看起来像"浏览器不支持 ML-KEM"，实际是参数少了一个。之前 Node 侧也倒在同一个坑上。

3. **`encapsulateBits` 返回对象，不是 ArrayBuffer**
   返回 `{ ciphertext, sharedKey }`，两个都是 ArrayBuffer。直接当密文传进 `decapsulateBits` 会报 `Value must be a BufferSource`。

## 四、历史记录：测试台的两处误报（测试台已移除）

早期安全测试台有 5 项永远标红，原因不是功能坏了，是检测逻辑写错：

- **响应头检查**查的是 `$_SERVER['HTTP_*']`，那是请求头。服务器发出的响应头要用 `headers_list()` 才读得到。
- **上传防线检查**把 `cwValidateImageUpload()` 的返回值当成数组/布尔，它实际返回字符串：空串=通过，非空=拒绝原因。

修完从 3/8 变成 9/9 通过。

## 五、相关入口

网页安全测试台已移除，`?r=security_lab`、`?r=seclab` 及侧栏入口不再存在，直接访问返回 404。当前安全验收改用命令行工具 `tools/security_audit.php`，不再提供网页自检页。

## 六、为什么服务端不再算密码哈希

按"不许用 PHP 自带密码学"的要求，测试台原先在服务端跑 `cwHashPassword()` 的三项已删除，换成只读统计：

```
共 1 个账号 · 浏览器端算的 0 · 服务端 Argon2id 1 · 其它旧格式 0
```

这个统计只读 `Data/Users/users.json`，不做任何运算。
