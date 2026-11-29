# 启用 TLS

CodexWiki 本身跑在 PHP 内置服务器（`php -S`）上，**内置服务器不支持 HTTPS**。
要上线，必须在前置一层反向代理做 TLS 终止，并让它把 `X-Forwarded-Proto: https`
透传给 PHP —— 程序靠这个头来开启 `Secure` Cookie 与 HSTS。

## 必须透传的头

```
X-Forwarded-Proto: https
Host: <真实域名>
```

漏了 `X-Forwarded-Proto`，会话 Cookie 不会带 `Secure`，HSTS 也不会下发，
等于 TLS 只加密了链路、没锁住 Cookie 回落到 HTTP 的可能。

## Caddy（推荐，自动签发证书）

复制 `deploy/Caddyfile.example`，把 `wiki.example.com` 换成你的域名：

```bash
caddy run --config Caddyfile
```

Caddy 会自动申请 Let's Encrypt 证书并续期，无需手写 SSL 参数。

## nginx + Let's Encrypt

复制 `deploy/nginx.conf.example`，用 certbot 签发：

```bash
certbot --nginx -d wiki.example.com
```

## 本地自签测试

`deploy/Caddyfile.local.example` 用 Caddy 的 `tls internal` 生成自签证书，
在 `https://localhost:8443` 上起一个本地 HTTPS 前端，适合内网/开发环境自测：

```bash
caddy run --config deploy/Caddyfile.local.example
curl -k https://localhost:8443/
```

自签证书浏览器会报不受信任，这是预期行为，不代表配置错误。

## 验证清单

```bash
curl -I https://你的域名/ | grep -i strict-transport
curl -I https://你的域名/?r=login | grep -i set-cookie
```

预期结果：

- `strict-transport-security: max-age=31536000; includeSubDomains`
- `set-cookie: CW_SESSION=...; path=/; secure; HttpOnly; SameSite=Lax`

只要 `Secure` 出现，说明 `X-Forwarded-Proto` 已经正确透传。
