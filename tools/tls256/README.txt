CodexWiki AES-256 TLS 终结

一、为什么 Caddy 改不了

Go 的 crypto/tls 里，TLS 1.3 的套件表是固定的：

    TLS_AES_128_GCM_SHA256
    TLS_CHACHA20_POLY1305_SHA256
    TLS_AES_256_GCM_SHA384

tls.Config.CipherSuites 的文档明确写着只对 TLS 1.2 及以下生效。
把 CipherSuites 设成 TLS_AES_256_GCM_SHA384 之后实测握手结果：

    New, TLSv1.3, Cipher is TLS_AES_128_GCM_SHA256

也就是说，客户端只要能出 128，服务端一定选 128，改不动。

二、能改的只有 OpenSSL 系

用 openssl s_server 带 -ciphersuites TLS_AES_256_GCM_SHA384 实测：

    New, TLSv1.3, Cipher is TLS_AES_256_GCM_SHA384

所以要在 256，就要把 TLS 终结从 Go 换成 OpenSSL 后端。

三、做法：stunnel 前置

    浏览器 --TLS1.3/AES-256--> stunnel:8443 --HTTP--> Caddy:8080 --HTTP--> PHP

stunnel 用的是系统 OpenSSL，配置里 ciphersuites 直接指定 TLS 1.3 套件。

四、代价

换成 stunnel 之后，密钥交换用的是 OpenSSL 的曲线集合：
- OpenSSL 3.0/3.2：只有 X25519，没有 X25519MLKEM768
- OpenSSL 3.5 及以上：支持 X25519MLKEM768，后量子混合组能保留

Termux 里 `openssl version` 看版本。3.5 以下的话，换 AES-256
就要放弃后量子密钥交换，两者暂时不能兼得。

五、如果两个都要

保持 Caddy 做 TLS 终结（保住 X25519MLKEM768），
接受 AES-128-GCM。TLS 1.3 下 AES-128 的安全强度是 128 位，
抗 Grover 量子搜索约 2^64 次运算，实际不可行，不构成现实威胁。
