#!/data/data/com.termux/files/usr/bin/bash
# 一键把 Caddy 的 TLS 换成 mkcert 签的 127.0.0.1 证书，并重启。
#
# 用法：在站点根目录（含 Caddyfile 的地方）执行
#   bash tools/fix_tls.sh
#
# 做的事：
#   1. 没有证书就生成（mkcert，SAN 含 127.0.0.1 / localhost / ::1）
#   2. 备份 Caddyfile
#   3. 把 tls 那行指向 certs/fullchain.pem + certs/key.pem
#   4. 重启 caddy，打印日志
#   5. 打印根证书位置（装到手机系统后浏览器才不报危险）

set -u

SITE="$(pwd)"
CERT="$SITE/certs/fullchain.pem"
KEY="$SITE/certs/key.pem"
CF="$SITE/Caddyfile"

echo "== 站点目录：$SITE"

if [ ! -f "$CF" ]; then
    echo "!! 当前目录没有 Caddyfile，先 cd 到站点根目录再跑"
    exit 1
fi

# ---------- 1. 证书 ----------
mkdir -p "$SITE/certs"

if [ -f "$CERT" ] && [ -f "$KEY" ]; then
    echo "== 证书已存在，跳过生成"
else
    if ! command -v mkcert >/dev/null 2>&1; then
        echo "== 没装 mkcert，先装"
        pkg install -y mkcert || { echo "!! mkcert 装不上"; exit 1; }
    fi
    echo "== 生成证书"
    mkcert -cert-file "$CERT" -key-file "$KEY" 127.0.0.1 localhost ::1 || {
        echo "!! 证书生成失败"; exit 1; }
fi

if ! openssl x509 -in "$CERT" -noout -ext subjectAltName 2>/dev/null | grep -q "IP Address:127.0.0.1"; then
    echo "!! 证书里没有 IP:127.0.0.1，Chrome 会报名称不匹配"
    echo "   删掉 certs 重新生成：rm -rf certs && mkcert -cert-file certs/fullchain.pem -key-file certs/key.pem 127.0.0.1 localhost ::1"
fi

# ---------- 2. 备份 ----------
BACKUP="$CF.bak.$(date +%Y%m%d%H%M%S)"
cp "$CF" "$BACKUP"
echo "== Caddyfile 已备份：$BACKUP"

# ---------- 3. 改 tls 行 ----------
if grep -qE "^\s*tls\s" "$CF"; then
    sed -i "s|^[[:space:]]*tls[[:space:]].*|    tls $CERT $KEY|" "$CF"
    echo "== tls 行已替换"
else
    # 没有 tls 行就插到第一个站点块的开括号后面
    echo "== Caddyfile 里没有 tls 行，需要手工加："
    echo "    tls $CERT $KEY"
fi

echo "== 现在的 tls 行："
grep -nE "^\s*tls\s" "$CF" || echo "   (无)"

# ---------- 4. 重启 ----------
echo "== 重启 caddy"
pkill -x caddy 2>/dev/null
sleep 1
(setsid nohup caddy run --config "$CF" > "$SITE/caddy.log" 2>&1 &)
sleep 3

echo "== caddy.log 尾部："
tail -n 15 "$SITE/caddy.log" 2>/dev/null || echo "   (没有日志)"

# ---------- 5. 验证 ----------
echo "== 证书信息："
openssl s_client -connect 127.0.0.1:8443 </dev/null 2>/dev/null \
  | openssl x509 -noout -subject -ext subjectAltName -dates 2>/dev/null \
  || echo "   连不上 8443，检查 caddy 有没有起来"

echo
echo "== 根证书位置（装到手机系统：设置 → 安全 → 加密与凭据 → 安装证书 → CA 证书）"
echo "   $(mkcert -CAROOT 2>/dev/null)/rootCA.pem"
echo
echo "== 导出到下载目录："
echo "   cp \"\$(mkcert -CAROOT)/rootCA.pem\" ~/storage/downloads/cw-ca.crt"
