#!/usr/bin/env bash
# Termux 兼容：没有 /tmp 时用 TMPDIR 或 $HOME/.tmp
if [ -d /tmp ] && [ -w /tmp ]; then T=/tmp
elif [ -n "$TMPDIR" ] && [ -d "$TMPDIR" ]; then T="${TMPDIR%/}"
else T="$HOME/.tmp"; mkdir -p "$T" 2>/dev/null
fi
# 纯 Python 版：TLS 1.3，曲线取决于 Python 绑定的 libssl（通常只有 X25519）
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PID=$(ss -lntp 2>/dev/null | grep ":8443 " | grep -oE "pid=[0-9]+" | head -1 | cut -d= -f2)
[ -n "${PID:-}" ] && kill -9 "$PID" 2>/dev/null
sleep 1
CW_ROOT="$ROOT" setsid nohup python3 "$ROOT/tools/tlsproxy/cw_tls.py" > $T/cw_tls_py.log 2>&1 &
sleep 2
cat $T/cw_tls_py.log
