#!/usr/bin/env python3
"""CodexWiki 后量子密钥服务（ML-KEM-768）

Unix socket 常驻，PHP 用一行 JSON 一次调用的方式与它通信。
密钥文件落在 Data/Keys/，权限 0600，只有本机用户可读。

协议（每连接一问一答，行分隔 JSON）：
  {"op":"status"}                  -> {"ok":true,"ready":bool}
  {"op":"keygen"}                  -> {"ok":true,"pk":"<hex>"}
  {"op":"encaps"}                  -> {"ok":true,"ct":"<hex>","ss":"<hex>"}
  {"op":"decaps","ct":"<hex>"}     -> {"ok":true,"ss":"<hex>"}
"""
import json
import os
import socket
import socketserver
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
from kyber_py.ml_kem import ML_KEM_768  # noqa: E402

ROOT = os.path.abspath(os.path.join(HERE, '..', '..'))
KEYDIR = os.path.join(ROOT, 'Data', 'Keys')
PK_PATH = os.path.join(KEYDIR, 'mlkem_pk.bin')
SK_PATH = os.path.join(KEYDIR, 'mlkem_sk.bin')
import tempfile as _tf, os as _os
SOCK_PATH = _os.environ.get('CW_KEM_SOCK') or _os.path.join(_tf.gettempdir(), 'cw_kem.sock')

_pk = None
_sk = None


def load():
    global _pk, _sk
    if os.path.isfile(PK_PATH) and os.path.isfile(SK_PATH):
        with open(PK_PATH, 'rb') as f:
            _pk = f.read()
        with open(SK_PATH, 'rb') as f:
            _sk = f.read()
        if len(_pk) == 1184 and len(_sk) == 2400:
            return True
    _pk = _sk = None
    return False


def keygen():
    """生成密钥对。

    安全约束：
    - 已有密钥时绝不覆盖，覆盖会让旧词条永久解不开（2026-11-15 已发生过一次）。
    - 私钥不再明文落盘，交给 PHP 侧用主密钥加密后存 mlkem_sk.enc。
    """
    global _pk, _sk
    os.makedirs(KEYDIR, exist_ok=True)
    if os.path.exists(PK_PATH) or os.path.exists(SK_PATH):
        raise RuntimeError('密钥已存在，拒绝重新生成')
    ek, dk = ML_KEM_768.keygen()
    # 只写公钥（公开数据），私钥仅在内存中返回，由 PHP 加密落盘
    with open(PK_PATH, 'wb') as f:
        f.write(ek)
    os.chmod(PK_PATH, 0o644)
    _pk, _sk = ek, dk
    return ek


def handle(req):
    op = req.get('op')
    if op == 'status':
        return {'ok': True, 'ready': _pk is not None and _sk is not None}
    if op == 'keygen':
        if not load():
            keygen()
        if _sk is None:
            raise RuntimeError('服务端无内存私钥，私钥由 PHP 侧保管')
        return {'ok': True, 'pk': _pk.hex(), 'dk': _sk.hex()}
    if op == 'encaps':
        pk_hex = req.get('pk') or req.get('ek')
        if pk_hex:
            try:
                pk = bytes.fromhex(pk_hex)
            except ValueError:
                return {'ok': False, 'error': 'bad-pk'}
            if len(pk) != 1184:
                return {'ok': False, 'error': 'bad-pk-len'}
        else:
            if _pk is None and not load():
                return {'ok': False, 'error': 'no-key'}
            pk = _pk
        ss, ct = ML_KEM_768.encaps(pk)
        return {'ok': True, 'ct': ct.hex(), 'ss': ss.hex()}
    if op == 'decaps':
        sk_hex = req.get('sk') or req.get('dk')
        if sk_hex:
            try:
                sk = bytes.fromhex(sk_hex)
            except ValueError:
                return {'ok': False, 'error': 'bad-sk'}
            if len(sk) != 2400:
                return {'ok': False, 'error': 'bad-sk-len'}
        else:
            if _sk is None and not load():
                return {'ok': False, 'error': 'no-key'}
            sk = _sk
        try:
            ct = bytes.fromhex(req.get('ct', ''))
        except ValueError:
            return {'ok': False, 'error': 'bad-ct'}
        if len(ct) != 1088:
            return {'ok': False, 'error': 'bad-len'}
        return {'ok': True, 'ss': ML_KEM_768.decaps(sk, ct).hex()}
    return {'ok': False, 'error': 'unknown-op'}


class Handler(socketserver.BaseRequestHandler):
    def handle(self):
        try:
            data = b''
            while b'\n' not in data and len(data) < 65536:
                chunk = self.request.recv(4096)
                if not chunk:
                    break
                data += chunk
            if not data:
                return
            try:
                req = json.loads(data.decode('utf-8', 'ignore').strip())
            except ValueError:
                self.request.sendall(b'{"ok":false,"error":"bad-json"}\n')
                return
            res = handle(req)
            self.request.sendall((json.dumps(res, separators=(',', ':')) + '\n').encode())
        except Exception as exc:
            try:
                self.request.sendall(
                    (json.dumps({'ok': False, 'error': str(exc)[:120]}) + '\n').encode())
            except Exception:
                pass


class Server(socketserver.ThreadingUnixStreamServer):
    daemon_threads = True
    allow_reuse_address = True


def main():
    load()
    if os.path.exists(SOCK_PATH):
        try:
            os.unlink(SOCK_PATH)
        except OSError:
            pass
    srv = Server(SOCK_PATH, Handler)
    os.chmod(SOCK_PATH, 0o600)
    srv.serve_forever()


if __name__ == '__main__':
    main()
