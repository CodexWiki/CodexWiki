#!/usr/bin/env bash
set -euo pipefail

# 从当前源码做一次干净安装 + 升级 + 冒烟测试。
# 不碰正式站点数据，全部在临时目录完成。
# 用法：tools/test-install.sh [端口]

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PORT="${1:-18089}"
PHP_BIN="${PHP_BIN:-php}"
WORK="$(mktemp -d "${TMPDIR:-/tmp}/cw-install-test.XXXXXX")"
SITE="$WORK/site"
SERVER_PID=""

cleanup() {
  if [ -n "$SERVER_PID" ] && kill -0 "$SERVER_PID" 2>/dev/null; then
    kill "$SERVER_PID" 2>/dev/null || true
  fi
  # 安装站点会拉起后量子服务，按临时站点路径精确回收，避免遗留进程
  for pid in $(pgrep -f "$SITE/tools/pqc/kem_server.py" 2>/dev/null || true); do
    kill "$pid" 2>/dev/null || true
  done
  rm -rf "$WORK"
}
trap cleanup EXIT

mkdir -p "$SITE"
rsync -a \
  --exclude '/Data/' \
  --exclude '/dist/' \
  --exclude '/CodexWikiSettings.php' \
  --exclude '/Settings.php' \
  --exclude '/.git/' \
  "$ROOT/" "$SITE/"

cd "$SITE"
echo "== 环境自检 =="
"$PHP_BIN" tools/check-env.php

echo "== 干净安装 =="
"$PHP_BIN" bin/reset.php --confirm --install \
  --admin=installtest \
  --pass='InstallTest-2026!' \
  --site='Install Test' \
  --lang=zh-hans 2>&1 | tail -12

echo "== 升级 =="
"$PHP_BIN" update.php

echo "== 启动临时站点 =="
"$PHP_BIN" -d memory_limit=512M -S "127.0.0.1:$PORT" router.php > "$WORK/server.log" 2>&1 &
SERVER_PID=$!

for i in $(seq 1 30); do
  if "$PHP_BIN" -r '$c=@file_get_contents("http://127.0.0.1:'"$PORT"'/?r=login"); exit($c===false?1:0);' 2>/dev/null; then
    break
  fi
  sleep 0.3
done

echo "== 冒烟测试 =="
"$PHP_BIN" tools/smoke-test.php "http://127.0.0.1:$PORT"
"$PHP_BIN" tools/api-test.php "http://127.0.0.1:$PORT"

echo "== 旧配置名自动迁移 =="
mv CodexWikiSettings.php Settings.php
"$PHP_BIN" update.php > "$WORK/rename.log" 2>&1
grep -q '配置文件名已迁移' "$WORK/rename.log"
test -f CodexWikiSettings.php
test ! -f Settings.php
"$PHP_BIN" tools/smoke-test.php "http://127.0.0.1:$PORT" | tail -1
echo "干净安装测试通过"
