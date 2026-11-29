#!/usr/bin/env bash
# Termux 兼容：没有 /tmp 时用 TMPDIR 或 $HOME/.tmp
if [ -d /tmp ] && [ -w /tmp ]; then T=/tmp
elif [ -n "$TMPDIR" ] && [ -d "$TMPDIR" ]; then T="${TMPDIR%/}"
else T="$HOME/.tmp"; mkdir -p "$T" 2>/dev/null
fi
# CodexWiki 内置 TLS 端点（Go 版，支持 X25519MLKEM768）
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BIN="$ROOT/tools/tlsproxy/cw-tls"
LISTEN="${CW_TLS_LISTEN:-0.0.0.0:8443}"
UP="${CW_UPSTREAM:-http://127.0.0.1:8082}"

if [ ! -x "$BIN" ]; then
  echo "缺少 $BIN；没有二进制就改用 tools/tls_start_py.sh" >&2
  exit 1
fi

# 停旧的：优先 pidfile，其次按端口
for f in $T/cw_tls.pid; do
  [ -f "$f" ] && kill "$(cat "$f" 2>/dev/null)" 2>/dev/null
done
PID=$(ss -lntp 2>/dev/null | grep ":${LISTEN##*:} " | grep -oE "pid=[0-9]+" | head -1 | cut -d= -f2)
[ -n "${PID:-}" ] && kill -9 "$PID" 2>/dev/null
sleep 1

CW_ROOT="$ROOT" CW_UPSTREAM="$UP" CW_TLS_LISTEN="$LISTEN" \
  setsid nohup "$BIN" > $T/cw_tls.log 2>&1 &

sleep 2
cat $T/cw_tls.log
