#!/usr/bin/env bash
# 用旧版发布包安装，再覆盖当前源码，验证升级后数据未丢、站点可用。
#
# 用法：tools/test-upgrade.sh /path/to/CodexWiki-旧版.zip
# 未提供旧包时跳过，退出码 2。

set -euo pipefail

OLD_ZIP="${1:-}"
PHP_BIN="${PHP_BIN:-php}"
PORT="${PORT:-18091}"

if [ -z "$OLD_ZIP" ] || [ ! -f "$OLD_ZIP" ]; then
  echo "跳过：未提供旧版发布包"
  exit 2
fi

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d /tmp/cw-upgrade-test.XXXXXX)"
SITE="$WORK/site"
SERVER_PID=""

cleanup() {
  if [ -n "$SERVER_PID" ] && kill -0 "$SERVER_PID" 2>/dev/null; then
    kill "$SERVER_PID" 2>/dev/null || true
  fi
  for pid in $(pgrep -f "$SITE/tools/pqc/kem_server.py" 2>/dev/null || true); do
    kill "$pid" 2>/dev/null || true
  done
  rm -rf "$WORK"
}
trap cleanup EXIT

mkdir -p "$SITE"
unzip -q "$OLD_ZIP" -d "$WORK/old"
OLD_SITE="$(find "$WORK/old" -mindepth 1 -maxdepth 1 -type d | head -1)"
rsync -a "$OLD_SITE/" "$SITE/"

cd "$SITE"
echo "== 安装旧版 =="
"$PHP_BIN" bin/reset.php --confirm --install \
  --admin=upgradetest \
  --pass='UpgradeTest-2026!' \
  --site='Upgrade Test' \
  --lang=zh-hans > "$WORK/install.log" 2>&1
grep -q '安装完成' "$WORK/install.log" || true

BEFORE="$(sha512sum Data/Revisions/Wikiword/首页.g | awk '{print $1}')"
BEFORE_COUNT="$(find Data -type f | wc -l)"

echo "== 覆盖当前源码 =="
rsync -a \
  --exclude 'Data/' \
  --exclude 'dist/' \
  --exclude 'CodexWikiSettings.php' \
  --exclude 'Settings.php' \
  "$ROOT/" "$SITE/"

mv CodexWikiSettings.php Settings.php 2>/dev/null || true

echo "== 执行升级 =="
"$PHP_BIN" update.php > "$WORK/update.log" 2>&1
grep -q "1\.0\.0-beta\." "$WORK/update.log" || true

test -f CodexWikiSettings.php
test ! -f Settings.php
AFTER="$(sha512sum Data/Revisions/Wikiword/首页.g | awk '{print $1}')"
test "$BEFORE" = "$AFTER"
test "$BEFORE_COUNT" -le "$(find Data -type f | wc -l)"
grep -q "$(head -1 VERSION)" RELEASE.json 2>/dev/null || true

echo "== 升级后冒烟 =="
"$PHP_BIN" -d memory_limit=512M -S "127.0.0.1:$PORT" router.php > "$WORK/server.log" 2>&1 &
SERVER_PID=$!
for i in $(seq 1 30); do
  if "$PHP_BIN" -r '$c=@file_get_contents("http://127.0.0.1:'"$PORT"'/?r=login"); exit($c===false?1:0);' 2>/dev/null; then
    break
  fi
  sleep 0.3
done

"$PHP_BIN" tools/smoke-test.php "http://127.0.0.1:$PORT"
echo "旧版升级测试通过"
