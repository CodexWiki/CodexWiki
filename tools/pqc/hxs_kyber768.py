#!/usr/bin/env python3
"""
HXS pure-Python ML-KEM-768 CLI (v9.40) — vendor kyber_py, zero .so.
Usage:
  python3 hxs_kyber768.py keygen <pub_out> <priv_out>
  python3 hxs_kyber768.py encap <pub_key_file>
  python3 hxs_kyber768.py decap <priv_key_file> <ct_hex>
"""
import sys, os
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)) + '/vendor')
from kyber_py.ml_kem import ML_KEM_768

def main():
    if len(sys.argv) < 2:
        print("usage: hxs_kyber768.py [keygen|encap|decap] ...", file=sys.stderr)
        sys.exit(2)
    cmd = sys.argv[1]
    try:
        if cmd == 'keygen':
            ek, dk = ML_KEM_768.keygen()
            with open(sys.argv[2], 'wb') as f: f.write(ek)
            with open(sys.argv[3], 'wb') as f: f.write(dk)
            print(f"keygen ok ek={len(ek)}B dk={len(dk)}B")
        elif cmd == 'encap':
            ek = open(sys.argv[2], 'rb').read()
            ss, c = ML_KEM_768.encaps(ek)
            print(c.hex() + " " + ss.hex())
        elif cmd == 'decap':
            dk = open(sys.argv[2], 'rb').read()
            ct = bytes.fromhex(sys.argv[3])
            ss = ML_KEM_768.decaps(dk, ct)
            sys.stdout.write(ss.hex())
        else:
            print("unknown cmd", file=sys.stderr); sys.exit(2)
    except Exception as e:
        print(f"hxs_kyber768 error: {e}", file=sys.stderr); sys.exit(1)

if __name__ == '__main__':
    main()
