#!/usr/bin/env bash
# Termux 兼容：没有 /tmp 时用 TMPDIR 或 $HOME/.tmp
if [ -d /tmp ] && [ -w /tmp ]; then T=/tmp
elif [ -n "$TMPDIR" ] && [ -d "$TMPDIR" ]; then T="${TMPDIR%/}"
else T="$HOME/.tmp"; mkdir -p "$T" 2>/dev/null
fi
# 起临时隧道指向内置 TLS 端点（8443），打印公网地址
set -u
TARGET="${CW_TUNNEL_TARGET:-https://127.0.0.1:8443}"

# cloudflared 持久化，避免临时目录被清后反复下载
if [ -x "${PREFIX:-}/bin/cloudflared" ]; then BIN="$PREFIX/bin/cloudflared"
elif [ -x "$HOME/bin/cloudflared" ]; then BIN="$HOME/bin/cloudflared"
elif [ -x "$T/cloudflared" ]; then BIN="$T/cloudflared"
else BIN="${PREFIX:-$HOME}/bin/cloudflared"; fi

if [ ! -x "$BIN" ]; then
  echo "首次下载 cloudflared（之后常驻 $BIN，不再重下）..." >&2
  mkdir -p "$(dirname "$BIN")" 2>/dev/null
  curl -sL --max-time 120 -o "$BIN" "https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-amd64" || exit 1
  chmod +x "$BIN"
fi

pkill -x cloudflared 2>/dev/null
sleep 1
rm -f $HOME/cf_tunnel.log

# 必须绕过 HTTP_PROXY，否则连不上 api.trycloudflare.com
setsid nohup env -u http_proxy -u https_proxy -u HTTP_PROXY -u HTTPS_PROXY -u ALL_PROXY \
  "$BIN" tunnel --url "$TARGET" --no-tls-verify --no-autoupdate > $HOME/cf_tunnel.log 2>&1 &

for i in $(seq 1 20); do
  sleep 1
  U=$(grep -oE "https://[a-z0-9-]+\.trycloudflare\.com" $HOME/cf_tunnel.log 2>/dev/null | grep -v api | head -1)
  if [ -n "${U:-}" ]; then echo "$U"; exit 0; fi
done
echo "隧道没起来，看 $HOME/cf_tunnel.log" >&2
tail -3 $HOME/cf_tunnel.log >&2
exit 1
