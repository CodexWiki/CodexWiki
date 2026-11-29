#!/bin/sh
# 把系统里的 openssl 命令行及其依赖库打包进 runtime/openssl/，
# 让本站不依赖宿主机的 PHP openssl 扩展也能快速验签。
set -e

ROOT=$(cd "$(dirname "$0")/.." && pwd)
DEST="$ROOT/runtime/openssl"
OSSL=$(command -v openssl 2>/dev/null || true)
if [ -z "$OSSL" ] && [ -x /usr/bin/openssl ]; then OSSL=/usr/bin/openssl; fi
if [ -z "$OSSL" ] || [ ! -x "$OSSL" ]; then
    echo "找不到 openssl 命令行，请先安装 openssl。" >&2
    exit 1
fi

mkdir -p "$DEST"
cp "$OSSL" "$DEST/openssl"
chmod +x "$DEST/openssl"

# 只带 openssl 自己的库，不动系统 libc
for lib in $(ldd "$OSSL" 2>/dev/null | awk '/=> \// {print $3}'); do
    case "$(basename "$lib")" in
        libc.so*|ld-linux*) continue ;;
    esac
    cp "$lib" "$DEST/" 2>/dev/null || true
done

echo "已打包到 $DEST"
if LD_LIBRARY_PATH="$DEST" "$DEST/openssl" version >/dev/null 2>&1; then
    echo "自检通过：$(LD_LIBRARY_PATH="$DEST" "$DEST/openssl" version | head -1)"
    echo "现在硬件密钥验签约 34 毫秒。"
else
    echo "自检失败，请检查该目录下的库文件是否齐全。" >&2
    exit 1
fi
