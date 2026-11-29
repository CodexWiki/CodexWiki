#!/usr/bin/env bash
# Termux 兼容：没有 /tmp 时用 TMPDIR 或 $HOME/.tmp
if [ -d /tmp ] && [ -w /tmp ]; then T=/tmp
elif [ -n "$TMPDIR" ] && [ -d "$TMPDIR" ]; then T="${TMPDIR%/}"
else T="$HOME/.tmp"; mkdir -p "$T" 2>/dev/null
fi
# 想要真正的后量子 TLS（X25519MLKEM768）时用这个：
# Go 1.24+ 编译出的 cw-tls 会协商后量子混合组
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BIN="$ROOT/tools/tlsproxy/cw-tls"
[ -x "$BIN" ] || { echo "缺少 $BIN，需 Go 1.24+ 编译" >&2; exit 1; }
if [ -f $T/cw_tls.pid ]; then kill "$(cat $T/cw_tls.pid)" 2>/dev/null; sleep 1; fi
CW_ROOT="$ROOT" CW_UPSTREAM="${CW_UPSTREAM:-http://127.0.0.1:8082}" \
CW_TLS_LISTEN="${CW_TLS_LISTEN:-0.0.0.0:8443}" \
  setsid nohup "$BIN" > $T/cw_tls.log 2>&1 &
sleep 2
cat $T/cw_tls.log
