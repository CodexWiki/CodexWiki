#!/bin/sh
# 站点启动时拉起 ML-KEM 常驻服务；没有它也能跑（PHP 会退回一次性进程，约慢 100ms）
# 临时目录统一用站内 Data/Cache/tmp，和 PHP 侧 cwTmpDir() 保持一致
DIR=$(cd "$(dirname "$0")" && pwd)
ROOT=$(cd "$DIR/../.." && pwd)
T="$ROOT/Data/Cache/tmp"
mkdir -p "$T" 2>/dev/null
SOCK="$T/cw_kem.sock"
LOG="$T/kem_server.log"

if [ -S "$SOCK" ]; then
  exit 0
fi
cd "$DIR" || exit 1
CW_KEM_SOCK="$SOCK" setsid nohup python3 kem_server.py > "$LOG" 2>&1 &
sleep 1
exit 0
