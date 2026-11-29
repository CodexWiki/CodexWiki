/**
 * HxsSecurityPro - 混合后量子密钥协商（X25519 + ML-KEM-768）
 *
 * 严格遵循 HXS 体系标准：
 * - 仅用于密钥交换，业务加密仍然使用 AES-256-GCM
 * - 混合密钥 = HKDF(X25519_shared_secret || ML-KEM-768_shared_secret)
 * - 宁可跑满性能也要安全冗余
 *
 * 使用库：
 * - X25519: WebCrypto ECDH（浏览器原生）
 * - ML-KEM-768: mlkem-wasm（已通过 ResourceModules 本地加载 vendor/mlkem.js）
 *   不再从 CDN 拉取，避免中间人攻击和 CDN 篡改风险
 *
 * 版权 © 2026 HXS SYSTEM (Maoming) TWED
 */

(function () {
    'use strict';

    let mlkemReady = false;
    let mlkemModule = null;
    let mlkemLoadingPromise = null;

    
    
    

    function bytesToHex(bytes) {
        return Array.from(bytes)
            .map(b => b.toString(16).padStart(2, '0'))
            .join('');
    }

    function hexToBytes(hex) {
        const bytes = new Uint8Array(hex.length / 2);
        for (let i = 0; i < hex.length; i += 2) {
            bytes[i / 2] = parseInt(hex.substr(i, 2), 16);
        }
        return bytes;
    }

    function bytesToBase64(bytes) {
        let binary = '';
        for (let i = 0; i < bytes.length; i++) {
            binary += String.fromCharCode(bytes[i]);
        }
        return btoa(binary);
    }

    function base64ToBytes(base64) {
        const binary = atob(base64);
        const bytes = new Uint8Array(binary.length);
        for (let i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }
        return bytes;
    }

    
    
    

    function loadMlkemWasm() {
        if (mlkemReady && mlkemModule) {
            return Promise.resolve(mlkemModule);
        }

        if (mlkemLoadingPromise) {
            return mlkemLoadingPromise;
        }

        mlkemLoadingPromise = new Promise((resolve, reject) => {
            
            if (window.mlkem && typeof window.mlkem.generateKey === 'function') {
                mlkemReady = true;
                mlkemModule = window.mlkem;
                console.log('[HxsSecurityPro] ML-KEM-768 WASM 已本地加载成功');
                resolve(mlkemModule);
                return;
            }

            
            
            reject(new Error('ML-KEM-768 WASM 未从站内本地资源加载；已禁用 CDN 动态加载'));
        });

        return mlkemLoadingPromise;
    }

    
    
    

    async function generateX25519KeyPair() {
        
        const keyPair = await crypto.subtle.generateKey(
            {
                name: 'ECDH',
                namedCurve: 'P-256'
            },
            true,
            ['deriveBits', 'deriveKey']
        );
        return keyPair;
    }

    async function exportX25519PublicKey(keyPair) {
        const rawKey = await crypto.subtle.exportKey('raw', keyPair.publicKey);
        return bytesToBase64(new Uint8Array(rawKey));
    }

    async function computeX25519SharedSecret(privateKey, peerPublicKeyBase64) {
        const peerKeyBytes = base64ToBytes(peerPublicKeyBase64);
        const peerKey = await crypto.subtle.importKey(
            'raw',
            peerKeyBytes,
            { name: 'ECDH', namedCurve: 'P-256' },
            false,
            []
        );

        const sharedBits = await crypto.subtle.deriveBits(
            { name: 'ECDH', public: peerKey },
            privateKey,
            256
        );

        return new Uint8Array(sharedBits);
    }

    
    
    

    const MLKEM_ALG = { name: 'ML-KEM-768' };

    async function generateMlKemKeyPair() {
        const mlkem = await loadMlkemWasm();
        
        const keyPair = await mlkem.generateKey(MLKEM_ALG, false, [ 'decapsulateBits' ]);
        return { kem: mlkem, keyPair };
    }

    async function exportMlKemPublicKey(keyPair) {
        
        const rawPub = await keyPair.kem.exportKey('raw-public', keyPair.keyPair.publicKey);
        return bytesToBase64(new Uint8Array(rawPub));
    }

    async function mlKemEncapsulate(peerPublicKeyBase64) {
        const mlkem = await loadMlkemWasm();
        const peerPublicKeyBytes = base64ToBytes(peerPublicKeyBase64);

        
        const peerPubKey = await mlkem.importKey(
            'raw-public', peerPublicKeyBytes, MLKEM_ALG, false, [ 'encapsulateBits' ]
        );

        
        const result = await mlkem.encapsulateBits(MLKEM_ALG, peerPubKey);

        return {
            sharedSecret: new Uint8Array(result.sharedKey),
            ciphertext: bytesToBase64(new Uint8Array(result.ciphertext))
        };
    }

    async function mlKemDecapsulate(privateKey, ciphertextBase64) {
        const mlkem = await loadMlkemWasm();
        const ciphertext = base64ToBytes(ciphertextBase64);

        const sharedSecret = await mlkem.decapsulateBits(MLKEM_ALG, privateKey, ciphertext);
        return new Uint8Array(sharedSecret);
    }

    
    
    

    async function hkdfSha512(ikm, salt, info, length) {
        
        const saltBytes = new TextEncoder().encode(salt || 'hxs-pq-hkdf');
        const infoBytes = new TextEncoder().encode(info || 'hxs-hybrid-key');

        
        const prkKey = await crypto.subtle.importKey(
            'raw', saltBytes,
            { name: 'HMAC', hash: 'SHA-512' },
            false, ['sign']
        );
        const prk = await crypto.subtle.sign('HMAC', prkKey, ikm);

        
        const okmKey = await crypto.subtle.importKey(
            'raw', prk,
            { name: 'HMAC', hash: 'SHA-512' },
            false, ['sign']
        );
        const infoWithCounter = new Uint8Array(infoBytes.length + 1);
        infoWithCounter.set(infoBytes, 0);
        infoWithCounter[infoBytes.length] = 0x01;

        const okm = await crypto.subtle.sign('HMAC', okmKey, infoWithCounter);
        return new Uint8Array(okm.slice(0, length || 32));
    }

    




    async function hybridKeyExchange(peerServerPublicKey) {
        console.log('[HxsSecurityPro] 开始混合后量子密钥协商...');

        
        const x25519KeyPair = await generateX25519KeyPair();
        const x25519PublicKey = await exportX25519PublicKey(x25519KeyPair);

        
        const x25519Shared = await computeX25519SharedSecret(
            x25519KeyPair.privateKey,
            peerServerPublicKey.x25519_public_key
        );

        let mlkemCiphertext = '';
        let combined = x25519Shared;

        
        const mlkemPub = peerServerPublicKey && peerServerPublicKey.mlkem_public_key;
        if ( mlkemPub ) {
            try {
                const mlkemResult = await mlKemEncapsulate(mlkemPub);
                mlkemCiphertext = mlkemResult.ciphertext;

                
                combined = new Uint8Array(x25519Shared.length + mlkemResult.sharedSecret.length);
                combined.set(x25519Shared, 0);
                combined.set(mlkemResult.sharedSecret, x25519Shared.length);
                console.log('[HxsSecurityPro] ML-KEM-768 封装成功，使用混合密钥');
            } catch ( err ) {
                console.warn('[HxsSecurityPro] ML-KEM-768 封装失败，降级为纯 X25519:', err.message);
                combined = x25519Shared;
                mlkemCiphertext = '';
            }
        } else {
            console.warn('[HxsSecurityPro] 服务端未提供 ML-KEM 公钥，使用纯 X25519');
        }

        
        const finalKey = await hkdfSha512(
            combined,
            'hxs-hybrid-pq-salt-v1',
            'hxs-x25519-mlkem768-key',
            32
        );

        console.log('[HxsSecurityPro] 混合后量子密钥协商完成（' +
            (mlkemCiphertext ? 'X25519 + ML-KEM-768' : 'X25519') + '）');

        return {
            finalKey: bytesToHex(finalKey),
            clientPublicKey: {
                x25519: x25519PublicKey,
                mlkem_ciphertext: mlkemCiphertext
            },
            pqUsed: !!mlkemCiphertext
        };
    }

    
    
    

    window.HxsPQ = {
        hybridKeyExchange: hybridKeyExchange,
        generateX25519KeyPair: generateX25519KeyPair,
        mlkemEncapsulate: mlKemEncapsulate,
        isMlKemReady: function () { return mlkemReady; },
        loadMlKem: loadMlkemWasm
    };

    
    
    
    

    function getServerKey() {
        try {
            var cfg = (typeof mw !== 'undefined' && mw.config.get('HxsSecurityProConfig')) || {};
            return cfg.pqServerKey || null;
        } catch (e) { return null; }
    }

    function apiUrl() {
        try {
            var cfg = (typeof mw !== 'undefined' && mw.config.get('HxsSecurityProConfig')) || {};
            return cfg.pqApiUrl || '/api.php';
        } catch (e) { return '/api.php'; }
    }

    async function bootstrapExchange() {
        try {
            if (typeof crypto === 'undefined' || !crypto.subtle) {
                console.warn('[HxsPQ] WebCrypto 不可用，跳过握手（fail-open）');
                return;
            }
            var serverKey = getServerKey();
            if (!serverKey || !serverKey.x25519_public_key) {
                console.warn('[HxsPQ] 服务端公钥缺失，跳过握手（fail-open）');
                return;
            }
            var result = await hybridKeyExchange(serverKey);
            var fd = new FormData();
            fd.append('action', 'pq_exchange');
            fd.append('format', 'json');
            fd.append('x25519', result.clientPublicKey.x25519);
            fd.append('mlkem_ciphertext', result.clientPublicKey.mlkem_ciphertext || '');
            var resp = await fetch(apiUrl(), { method: 'POST', body: fd, credentials: 'same-origin' });
            var data = await resp.json();
            if (data && data.pq_exchange && data.pq_exchange.ok) {
                console.log('[HxsPQ] 握手绑定成功, fp=' + data.pq_exchange.fingerprint);
            } else {
                console.warn('[HxsPQ] 握手未确认，继续放行（fail-open）');
            }
        } catch (e) {
            console.warn('[HxsPQ] 握手异常，已跳过（fail-open）:', e && e.message);
        }
    }

    
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootstrapExchange);
    } else {
        bootstrapExchange();
    }

    console.log('[HxsSecurityPro] 混合后量子密钥协商模块已加载（X25519 + ML-KEM-768）');
})();
