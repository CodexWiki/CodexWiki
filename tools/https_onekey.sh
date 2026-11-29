#!/data/data/com.termux/files/usr/bin/bash
# 一键拿到「浏览器认可的正规 HTTPS 地址」。
#
# 背景：127.0.0.1 拿不到公共 CA 签发的证书 —— Let's Encrypt 不给 IP 签发，
# 所以本地回环只可能是自签。唯一能一键拿到、且任何浏览器都显示正常的路，
# 是 Cloudflare 快速隧道：公网地址那一侧的证书由 Cloudflare 签发。
#
# 用法：
#   bash tools/https_onekey.sh
#
# 它会依次做：
#   1. 确保 Caddy 在 8443 跑着（没有就起）
#   2. 确保 cloudflared 存在（没有就下，之后常驻不再下）
#   3. 起隧道，抓出 https://xxx.trycloudflare.com 地址
#   4. 自检这个地址能不能通，打印结果
#
# 注意：快速隧道是匿名隧道，每次重启地址都会变。
# 想要固定域名得用命名隧道（cloudflared tunnel login / create），那是另一套。

set -u

SITE="$(pwd)"
CFLOG="$HOME/cf_tunnel.log"

if [ ! -f "$SITE/Caddyfile" ]; then
    echo "!! 当前目录没有 Caddyfile，先 cd /storage/emulated/0/CodexWiki 再跑"
    exit 1
fi

# ---------- 1. Caddy ----------
if ! curl -s -o /dev/null --max-time 3 --noproxy '*' -k "https://127.0.0.1:8443/"; then
    echo "== Caddy 没在 8443 上响应，启动中"
    pkill -x caddy 2>/dev/null
    sleep 1
    (setsid nohup caddy run --config "$SITE/Caddyfile" > "$SITE/caddy.log" 2>&1 &)
    for i in 1 2 3 4 5 6 7 8 9 10; do
        sleep 1
        curl -s -o /dev/null --max-time 2 --noproxy '*' -k "https://127.0.0.1:8443/" && break
    done
    if ! curl -s -o /dev/null --max-time 3 --noproxy '*' -k "https://127.0.0.1:8443/"; then
        echo "!! Caddy 起不来，看 caddy.log"
        tail -n 10 "$SITE/caddy.log" 2>/dev/null
        exit 1
    fi
    echo "== Caddy 已就绪"
else
    echo "== Caddy 已在运行"
fi

# ---------- 2. cloudflared ----------
BIN=""
for cand in "${PREFIX:-}/bin/cloudflared" "$HOME/bin/cloudflared" "$HOME/.tmp/cloudflared"; do
    if [ -x "$cand" ]; then BIN="$cand"; break; fi
done

if [ -z "$BIN" ]; then
    BIN="${PREFIX:-$HOME}/bin/cloudflared"
    echo "== 首次下载 cloudflared 到 $BIN"
    mkdir -p "$(dirname "$BIN")" 2>/dev/null
    ARCH="$(uname -m)"
    case "$ARCH" in
        aarch64|arm64) PKG="cloudflared-linux-arm64" ;;
        armv7l|armv8l)  PKG="cloudflared-linux-arm" ;;
        *)             PKG="cloudflared-linux-amd64" ;;
    esac
    curl -fL --max-time 180 -o "$BIN" \
        "https://github.com/cloudflare/cloudflared/releases/latest/download/$PKG" || {
        echo "!! cloudflared 下载失败"; exit 1; }
    chmod +x "$BIN"
fi
echo "== 用 $BIN"

# ---------- 3. 起隧道 ----------
pkill -x cloudflared 2>/dev/null
sleep 1
rm -f "$CFLOG"

echo "== 启动隧道（绕过代理，否则连不上 api.trycloudflare.com）"
setsid nohup env -u http_proxy -u https_proxy -u HTTP_PROXY -u HTTPS_PROXY \
    -u ALL_PROXY -u all_proxy \
    "$BIN" tunnel --url "https://127.0.0.1:8443" --no-tls-verify --no-autoupdate \
    > "$CFLOG" 2>&1 &

URL=""
for i in $(seq 1 25); do
    sleep 1
    URL=$(grep -oE "https://[a-z0-9-]+\.trycloudflare\.com" "$CFLOG" 2>/dev/null \
          | grep -v api | head -1)
    [ -n "$URL" ] && break
done

if [ -z "$URL" ]; then
    echo "!! 隧道没起来"
    tail -n 6 "$CFLOG"
    exit 1
fi

# ---------- 4. 自检 ----------
sleep 2
CODE=$(curl -s -o /dev/null -w "%{http_code}" --max-time 15 --noproxy '*' "$URL/" 2>/dev/null)

echo
echo "=========================================="
echo "  正规 HTTPS 地址（证书由 Cloudflare 签）"
echo "  $URL"
echo "=========================================="
echo "  自检首屏：HTTP $CODE"
echo "  登录页：$URL/?r=login"
echo "  安装页：$URL/install.php"
echo
echo "  后台服务："
echo "    Caddy      127.0.0.1:8443（自签，只给隧道用）"
echo "    cloudflared 已后台运行，日志 $CFLOG"
echo
echo "  关掉：pkill -x cloudflared"
echo "  地址每次重启都会变，想固定要用命名隧道"
