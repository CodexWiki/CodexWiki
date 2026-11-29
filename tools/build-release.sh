#!/usr/bin/env bash
set -euo pipefail

# 构建 CodexWiki 发布包。
# 用法：
#   tools/build-release.sh                  # 纯净版（对外开源）
#   tools/build-release.sh pure             # 纯净版（对外开源）
#   tools/build-release.sh enterprise       # 企业版（内部自用）
#   tools/build-release.sh pure /tmp/out    # 指定输出目录
#
# 两个版本都不包含 Data/、CodexWikiSettings.php、密钥、备份和用户上传。

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
EDITION="${1:-pure}"
OUT="${2:-$ROOT/dist}"

case "$EDITION" in
  pure|enterprise) ;;
  *) echo "未知版本：$EDITION（只能是 pure 或 enterprise）" >&2; exit 1 ;;
esac

mkdir -p "$OUT"
VERSION="$(head -1 "$ROOT/VERSION" | tr -d '[:space:]')"
STAMP="$(date +%Y%m%d-%H%M%S)"
if [ "$EDITION" = "enterprise" ]; then
  LABEL="企业版"
else
  LABEL="纯净版"
fi
NAME="CodexWiki-${LABEL}-${VERSION}-${STAMP}"

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
PKG="$TMP/$NAME"
mkdir -p "$PKG"

COMMON_EXCLUDES=(
  '/Data/'
  '/CodexWikiSettings.php'
  '/Settings.php'
  '/dist/'
  '/.git/'
  '/.gitignore'
  '*.zip'
  '*.sha512'
  '.DS_Store'
  '/-strip'
  '/runtime/*.log'
  '/Editions/'
)

PURE_EXCLUDES=(
  '/tools/seed_comments.php'
  '/tools/bench_stress.php'
  '/docs/release-checklist.md'
)

RSYNC_ARGS=(-a)
for E in "${COMMON_EXCLUDES[@]}"; do RSYNC_ARGS+=(--exclude "$E"); done
if [ "$EDITION" = "pure" ]; then
  for E in "${PURE_EXCLUDES[@]}"; do RSYNC_ARGS+=(--exclude "$E"); done
fi

rsync "${RSYNC_ARGS[@]}" "$ROOT/" "$PKG/"

# 企业版覆盖层
if [ "$EDITION" = "enterprise" ]; then
  rsync -a "$ROOT/Editions/enterprise/" "$PKG/"
fi

# 发布包必须不带真实配置、用户数据、密钥和备份
for FORBIDDEN in "$PKG/CodexWikiSettings.php" "$PKG/Settings.php" "$PKG/Data/Cache" "$PKG/Data/Keys" "$PKG/Data/Backups"; do
  if [ -e "$FORBIDDEN" ]; then
    echo "拒绝打包：包含禁止项 $FORBIDDEN" >&2
    exit 1
  fi
done

# 纯净版不能带内部脚本
if [ "$EDITION" = "pure" ]; then
  for INTERNAL in "tools/seed_comments.php" "tools/bench_stress.php" "docs/release-checklist.md"; do
    if [ -e "$PKG/$INTERNAL" ]; then
      echo "拒绝打包：纯净版包含内部文件 $INTERNAL" >&2
      exit 1
    fi
  done
fi

printf '%s\n' "$EDITION" > "$PKG/EDITION"
mkdir -p "$PKG/Data"
: > "$PKG/Data/.gitkeep"
cat > "$PKG/RELEASE.json" <<EOF
{
  "name": "CodexWiki",
  "edition": "$EDITION",
  "edition_label": "$LABEL",
  "version": "$VERSION",
  "built_at": "$(date -Iseconds)",
  "license": "GPL-3.0"
}
EOF

ZIP="$OUT/$NAME.zip"
( cd "$TMP" && zip -qr "$ZIP" "$NAME" )
SHA="$(sha512sum "$ZIP" | awk '{print $1}')"
printf '%s  %s\n' "$SHA" "$(basename "$ZIP")" > "$ZIP.sha512"

echo "版本：$LABEL ($EDITION)"
echo "已生成：$ZIP"
echo "SHA512：$SHA"
echo "文件数：$(find "$PKG" -type f | wc -l)"
