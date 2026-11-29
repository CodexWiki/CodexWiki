#!/data/data/com.termux/files/usr/bin/sh
# CodexWiki 一键启动：Caddy + PHP
# 有 php-fpm 时让 Caddy 直连 fpm（不映射端口），没有就退回到 php -S + 反代
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT" || exit 1

TLS_PORT="${CW_TLS_PORT:-8443}"
PHP_PORT="${CW_PHP_PORT:-8080}"
FPM_SOCK="${PREFIX:-/usr}/var/run/php-fpm.sock"

caddy stop >/dev/null 2>&1
pkill -f "php -S" >/dev/null 2>&1
pkill -f "php-fpm" >/dev/null 2>&1
sleep 1

if command -v php-fpm >/dev/null 2>&1; then
    mkdir -p "$(dirname "$FPM_SOCK")" 2>/dev/null
    php-fpm -D -y /dev/null 2>/dev/null || php-fpm -D
    sleep 2
    cat > Caddyfile <<CADDY
:$TLS_PORT {
    root * $ROOT
    encode gzip zstd
    php_fastcgi unix/$FPM_SOCK
    file_server
    tls internal
}
CADDY
    MODE="php-fpm"
else
    php -S 127.0.0.1:$PHP_PORT router.php >/dev/null 2>&1 &
    sleep 1
    cat > Caddyfile <<CADDY
:$TLS_PORT {
    reverse_proxy 127.0.0.1:$PHP_PORT {
        header_up Host {host}
    }
    tls internal
}
CADDY
    MODE="php -S 反代"
fi

caddy start --config Caddyfile >/dev/null 2>&1
sleep 2

echo "  模式      : $MODE"
echo "  HTTPS     : https://0.0.0.0:$TLS_PORT"
echo "  站点目录  : $ROOT"
command -v caddy >/dev/null 2>&1 && caddy list-modules >/dev/null 2>&1 && echo "  Caddy     : 运行中"
