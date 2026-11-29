#!/usr/bin/env python3
"""CodexWiki ML-KEM-768 桥：stdin 收一行 JSON，stdout 回一行 JSON。
纯 Python 实现（kyber_py），不依赖任何 .so / 系统库。

  echo '{"op":"keygen"}' | python3 cw_kem.py
  echo '{"op":"encap","ek":"<hex>"}' | python3 cw_kem.py
  echo '{"op":"decap","dk":"<hex>","ct":"<hex>"}' | python3 cw_kem.py
  echo '{"op":"selftest"}' | python3 cw_kem.py
"""
import sys, os, json, time, hashlib

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from kyber_py.ml_kem import ML_KEM_768


def keypair(seed_hex=None):
    seed = bytes.fromhex(seed_hex) if seed_hex else os.urandom(64)
    ek, dk = ML_KEM_768.key_derive(seed=seed)
    return ek, dk


def main():
    raw = sys.stdin.read(100000).strip()
    try:
        req = json.loads(raw) if raw else {}
    except Exception:
        print(json.dumps({"ok": False, "error": "bad-json"}))
        return

    op = req.get("op", "")
    t0 = time.time()
    try:
        if op == "keygen":
            ek, dk = keypair(req.get("seed"))
            out = {"ok": True, "ek": ek.hex(), "pk": ek.hex(), "dk": dk.hex(), "sk": dk.hex(),
                   "ek_len": len(ek), "dk_len": len(dk)}

        elif op in ("encap", "encaps"):
            ek = bytes.fromhex(req.get("ek") or req.get("pk"))
            ss, ct = ML_KEM_768.encaps(ek)
            out = {"ok": True, "ss": ss.hex(), "ct": ct.hex(),
                   "ct_len": len(ct), "ss_len": len(ss)}

        elif op in ("decap", "decaps"):
            dk = bytes.fromhex(req.get("dk") or req.get("sk"))
            ct = bytes.fromhex(req["ct"])
            ss = ML_KEM_768.decaps(dk, ct)
            out = {"ok": True, "ss": ss.hex(), "ss_len": len(ss)}

        elif op == "selftest":
            ek, dk = keypair()
            ss1, ct = ML_KEM_768.encaps(ek)
            ss2 = ML_KEM_768.decaps(dk, ct)
            tag = hashlib.sha256(ss1).hexdigest()[:16]
            out = {"ok": ss1 == ss2, "match": ss1 == ss2,
                   "ek_len": len(ek), "dk_len": len(dk), "ct_len": len(ct),
                   "ss_len": len(ss1), "ss_tag": tag,
                   "algo": "ML-KEM-768", "impl": "kyber_py (pure python)"}
        else:
            out = {"ok": False, "error": "unknown-op"}
    except Exception as e:
        out = {"ok": False, "error": type(e).__name__ + ": " + str(e)[:200]}

    out["ms"] = round((time.time() - t0) * 1000, 1)
    print(json.dumps(out, ensure_ascii=False))


if __name__ == "__main__":
    main()
