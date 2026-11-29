#!/usr/bin/env python3
"""CodexWiki 内置 TLS 终止代理（Python 实现）

TLS 1.3，尽可能优先后量子混合组 X25519MLKEM768，
反代到本地 php -S。后量子组是否真的能协商，取决于
Python 绑定的 libssl 是否 ≥ OpenSSL 3.5（本机系统自带是 3.0，不支持）。
"""

import datetime
import http.client
import os
import signal
import socket
import ssl
import sys
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

ROOT = os.environ.get("CW_ROOT") or os.path.abspath(
    os.path.join(os.path.dirname(__file__), "..", "..")
)
UP_HOST = os.environ.get("CW_UP_HOST", "127.0.0.1")
UP_PORT = int(os.environ.get("CW_UP_PORT", "8082"))
LISTEN = os.environ.get("CW_TLS_LISTEN", "0.0.0.0:8443")
CURVES = os.environ.get("CW_TLS_CURVES", "X25519MLKEM768,X25519,P-256")

HOP = {
    "connection", "keep-alive", "proxy-authenticate", "proxy-authorization",
    "te", "trailers", "transfer-encoding", "upgrade", "content-length",
}


def ensure_cert(cert_path, key_path):
    if os.path.isfile(cert_path) and os.path.isfile(key_path):
        return cert_path, key_path
    os.makedirs(os.path.dirname(cert_path), exist_ok=True)
    from cryptography import x509
    from cryptography.hazmat.primitives import hashes, serialization
    from cryptography.hazmat.primitives.asymmetric import ec
    from cryptography.x509.oid import NameOID

    key = ec.generate_private_key(ec.SECP256R1())
    name = x509.Name([
        x509.NameAttribute(NameOID.COMMON_NAME, "CodexWiki"),
        x509.NameAttribute(NameOID.ORGANIZATION_NAME, "HXS"),
        x509.NameAttribute(NameOID.COUNTRY_NAME, "CN"),
    ])
    now = datetime.datetime.now(datetime.timezone.utc)
    cert = (
        x509.CertificateBuilder()
        .subject_name(name)
        .issuer_name(name)
        .public_key(key.public_key())
        .serial_number(x509.random_serial_number())
        .not_valid_before(now - datetime.timedelta(days=1))
        .not_valid_after(now + datetime.timedelta(days=825))
        .add_extension(
            x509.SubjectAlternativeName([
                x509.DNSName("localhost"),
                x509.DNSName("codexwiki.local"),
                x509.IPAddress(__import__("ipaddress").IPv4Address("127.0.0.1")),
                x509.IPAddress(__import__("ipaddress").IPv6Address("::1")),
            ]),
            critical=False,
        )
        .add_extension(x509.BasicConstraints(ca=True, path_length=None), critical=True)
        .sign(key, hashes.SHA256())
    )
    with open(cert_path, "wb") as f:
        f.write(cert.public_bytes(serialization.Encoding.PEM))
    with open(key_path, "wb") as f:
        f.write(key.private_bytes(
            serialization.Encoding.PEM,
            serialization.PrivateFormat.TraditionalOpenSSL,
            serialization.NoEncryption(),
        ))
    os.chmod(key_path, 0o600)
    os.chmod(cert_path, 0o644)
    return cert_path, key_path


class Handler(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"
    server_version = "CodexWiki-TLS"
    sys_version = ""

    def log_message(self, fmt, *args):
        pass

    def _cipher_info(self):
        try:
            c = self.connection.cipher()
            return c[0] if c else "-"
        except Exception:
            return "-"

    def _proxy(self):
        length = int(self.headers.get("Content-Length") or 0)
        body = self.rfile.read(length) if length else None

        headers = {}
        for k, v in self.headers.items():
            if k.lower() in HOP:
                continue
            headers[k] = v
        headers["X-Forwarded-Proto"] = "https"
        headers["X-Forwarded-Host"] = self.headers.get("Host", "")
        headers["X-Forwarded-For"] = self.client_address[0]

        conn = http.client.HTTPConnection(UP_HOST, UP_PORT, timeout=120)
        try:
            conn.request(self.command, self.path, body=body, headers=headers)
            resp = conn.getresponse()
        except Exception as exc:
            self.send_error(502, "upstream: %s" % exc)
            return

        payload = resp.read()
        self.send_response(resp.status, resp.reason)
        for k, v in resp.getheaders():
            if k.lower() in ("connection", "keep-alive", "transfer-encoding", "content-length"):
                continue
            self.send_header(k, v)
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        if self.command != "HEAD":
            self.wfile.write(payload)
        conn.close()

    do_GET = _proxy
    do_POST = _proxy
    do_HEAD = _proxy
    do_PUT = _proxy
    do_DELETE = _proxy
    do_OPTIONS = _proxy
    do_PATCH = _proxy


def build_context(cert_path, key_path):
    ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    ctx.minimum_version = ssl.TLSVersion.TLSv1_3
    ctx.maximum_version = ssl.TLSVersion.TLSv1_3
    ctx.load_cert_chain(cert_path, key_path)
# TLS 1.3 套件由 libssl 默认集合决定

    chosen = None
    for curve in [c.strip() for c in CURVES.split(",") if c.strip()]:
        try:
            ctx.set_ecdh_curve(curve)
            chosen = curve
            break
        except Exception:
            continue
    return ctx, chosen


def main():
    host, _, port = LISTEN.rpartition(":")
    cert, key = ensure_cert(
        os.path.join(ROOT, "Data/Keys/tls.crt"),
        os.path.join(ROOT, "Data/Keys/tls.key"),
    )
    ctx, curve = build_context(cert, key)
    if hasattr(ctx, "num_tickets"):
        ctx.num_tickets = 0

    httpd = ThreadingHTTPServer((host or "0.0.0.0", int(port)), Handler)
    httpd.daemon_threads = True
    httpd.socket = ctx.wrap_socket(httpd.socket, server_side=True)

    print("CodexWiki TLS 代理已启动（Python）")
    print("  监听  https://%s:%s" % (host or "0.0.0.0", port))
    print("  上游  http://%s:%s" % (UP_HOST, UP_PORT))
    print("  曲线  %s" % (curve or "默认"))
    print("  libssl %s" % ssl.OPENSSL_VERSION)

    def bye(signum, frame):
        httpd.shutdown()
        sys.exit(0)

    signal.signal(signal.SIGTERM, bye)
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        pass


if __name__ == "__main__":
    main()
