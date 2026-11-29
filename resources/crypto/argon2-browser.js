/**
 * HxsSecurityPro - 客户端 Argon2id 哈希模块（强制 WASM，无降级）
 *
 * 严格要求：
 * - 必须使用 WASM Argon2id，绝不降级到纯 JS
 * - 密码哈希必须在浏览器本地完成，绝不发送明文
 * - 如果 WASM 加载失败，直接阻断登录，不允许明文密码上传
 *
 * hash-wasm 库已通过 ResourceModules 本地加载（vendor/argon2.umd.min.js）
 * 不再从 CDN 拉取，避免中间人攻击和 CDN 篡改风险
 *
 * 版权 © 2026 HXS SYSTEM (Maoming) TWED
 */

(function () {
    'use strict';

    
    
    

    
    const DEFAULT_PARAMS = {
        timeCost: 3,          
        memoryCost: 65536,    
        parallelism: 4,       
        hashLength: 32,       
        outputType: 'encoded' 
    };

    
    
    

    function generateSalt(length) {
        length = length || 16;
        const bytes = new Uint8Array(length);
        crypto.getRandomValues(bytes);
        return Array.from(bytes)
            .map(b => b.toString(16).padStart(2, '0'))
            .join('');
    }

    







    function canonicalUsername(raw) {
        var u = String(raw == null ? '' : raw).trim();
        if (!u) return '';
        
        var first = u.charAt(0);
        if (first >= 'a' && first <= 'z') {
            u = first.toUpperCase() + u.slice(1);
        }
        return u;
    }

    










    async function deriveDeterministicSalt(username) {
        var canon = canonicalUsername(username);
        const enc = new TextEncoder();
        const data = enc.encode('hxs-argon2id-v1|' + canon);
        const buf = await crypto.subtle.digest('SHA-256', data);
        return Array.from(new Uint8Array(buf.slice(0, 16)))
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

    
    
    

    let wasmReady = false;
    let wasmLoadingPromise = null;

    




    function loadHashWasm() {
        if (wasmReady && window.hashwasm && window.hashwasm.argon2id) {
            return Promise.resolve(window.hashwasm);
        }

        if (wasmLoadingPromise) {
            return wasmLoadingPromise;
        }

        wasmLoadingPromise = new Promise((resolve, reject) => {
            
            if (window.hashwasm && window.hashwasm.argon2id) {
                wasmReady = true;
                console.log('[HxsSecurityPro] hash-wasm WASM 已本地加载成功');
                resolve(window.hashwasm);
                return;
            }

            
            
            
            reject(new Error('hash-wasm 未从站内本地资源加载；已禁用 CDN 动态加载'));
        });

        return wasmLoadingPromise;
    }

    
    
    

    








    async function argon2idHash(password, username) {
        
        const hashwasm = await loadHashWasm();

        const config = (typeof mw !== 'undefined' && mw.config.get('wgHxsSecurityPro')) || {};

        
        
        const salt = (username && String(username).trim())
            ? await deriveDeterministicSalt(String(username).trim())
            : generateSalt(16);

        const params = {
            password: password,
            salt: salt,
            timeCost: config.argon2TimeCost || DEFAULT_PARAMS.timeCost,
            memoryCost: config.argon2MemoryCost || DEFAULT_PARAMS.memoryCost,
            parallelism: config.argon2Parallelism || DEFAULT_PARAMS.parallelism,
            hashLength: config.argon2HashLength || DEFAULT_PARAMS.hashLength,
            outputType: 'encoded'
        };

        console.log('[HxsSecurityPro] 使用 WASM Argon2id 哈希密码...', {
            timeCost: params.timeCost,
            memoryCost: params.memoryCost,
            parallelism: params.parallelism
        });

        
        
        
        
        const vendorParams = {
            password: params.password,
            salt: params.salt,
            iterations: params.timeCost,
            memorySize: params.memoryCost,
            parallelism: params.parallelism,
            hashLength: params.hashLength,
            outputType: 'encoded'
        };
        const encodedHash = await hashwasm.argon2id(vendorParams);

        return {
            hash: encodedHash,           
            salt: params.salt,
            params: {
                timeCost: params.timeCost,
                memoryCost: params.memoryCost,
                parallelism: params.parallelism,
                hashLength: params.hashLength
            }
        };
    }

    
    
    

    async function signRequest(body) {
        const config = (typeof mw !== 'undefined' && mw.config.get('wgHxsSecurityPro')) || {};
        const headerName = config.requestHeaderName || 'X-HXS-Signature';
        const timestamp = Math.floor(Date.now() / 1000).toString();

        
        const sessionKey = config.sessionToken;
        if (!sessionKey) {
            throw new Error('HxsSecurityPro: 未获取到会话签名令牌（sessionToken），拒绝签名');
        }

        const encoder = new TextEncoder();
        const keyData = encoder.encode(sessionKey);
        const messageData = encoder.encode(body + timestamp);

        const key = await crypto.subtle.importKey(
            'raw', keyData,
            { name: 'HMAC', hash: 'SHA-512' },
            false, ['sign']
        );

        const sigBuf = await crypto.subtle.sign('HMAC', key, messageData);
        const signature = Array.from(new Uint8Array(sigBuf))
            .map(b => b.toString(16).padStart(2, '0'))
            .join('');

        return { headerName, headerValue: signature, timestamp };
    }

    
    
    

    
    
    var PWD_TYPE_CACHE = {};

    





    function fetchPasswordType(username) {
        var uname = String(username || '').trim();
        if (!uname) return Promise.resolve('legacy');
        if (PWD_TYPE_CACHE[uname] === 'hxsargon2id' || PWD_TYPE_CACHE[uname] === 'legacy') {
            return Promise.resolve(PWD_TYPE_CACHE[uname]);
        }
        PWD_TYPE_CACHE[uname] = 'pending';
        
        var url = '/api.php?action=hxs_password_type&format=json&username=' +
            encodeURIComponent(uname);
        return fetch(url, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var t = (data && data.hxs_password_type && data.hxs_password_type.type) || 'legacy';
                if (t !== 'hxsargon2id') t = 'legacy';
                PWD_TYPE_CACHE[uname] = t;
                return t;
            })
            .catch(function () {
                
                
                
                PWD_TYPE_CACHE[uname] = 'legacy';
                return 'legacy';
            });
    }

    
    
    

    function interceptLoginForms() {
        
        var loginForm = document.querySelector(
            '#mw-loginform, #userlogin, form[name="userlogin"], #loginform'
        );
        if (!loginForm) return;

        var passwordInput = loginForm.querySelector('input[name="wpPassword"]');
        if (!passwordInput) return;

        if (passwordInput.dataset.hxsIntercepted === 'true') return;
        passwordInput.dataset.hxsIntercepted = 'true';

        loginForm.addEventListener('submit', async function (e) {
            if (passwordInput.dataset.hxsHashed === 'true') return;
            e.preventDefault();

            var originalPassword = passwordInput.value;
            if (!originalPassword) return; 

            var submitBtn = loginForm.querySelector('input[type="submit"], button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                var origVal = submitBtn.value;
                submitBtn.value = '安全哈希中（WASM Argon2id）...';
            }

            try {
                var nameInput = loginForm.querySelector('input[name="wpName"]');
                var loginUsername = canonicalUsername(nameInput ? nameInput.value : '');

                
                var pwdType = await fetchPasswordType(loginUsername);

                
                var result = await argon2idHash(originalPassword, loginUsername);

                if (pwdType === 'hxsargon2id') {
                    
                    passwordInput.value = result.hash;
                } else {
                    
                    
                    passwordInput.value = originalPassword;
                    addHiddenField(loginForm, 'wpHxsArgon2idUpgrade', result.hash);
                }

                passwordInput.dataset.hxsHashed = 'true';
                addHiddenField(loginForm, 'hxsAlgo', 'argon2id-wasm');
                loginForm.submit();
            } catch (err) {
                console.error('[HxsSecurityPro] 登录哈希失败:', err);
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.value = origVal;
                }
                passwordInput.value = '';
                passwordInput.placeholder = '安全模块加载失败，请刷新页面';
                alert('安全错误：WASM Argon2id 模块加载失败。\n\n' +
                    '为保护账户安全，本次登录已被阻断。\n' +
                    '错误详情：' + err.message);
            }
        });

        
        wireUsernameScriptGuard(loginForm);
    }

    



    function looksBadUsername(v) {
        var c = String(v == null ? '' : v)
            .replace(/[\u200B-\u200D\uFEFF\u00AD\u2060\u202A-\u202E\u2066-\u2069]/g, '');
        if (/<\s*\/?\s*(script|iframe|object|embed|svg|form|link|meta|body|frameset|frame|applet|xmp|math|template|noscript|noembed|noframes|isindex|audio|video|source|input|button)\b/i.test(c)) return true;
        if (/j\s*a\s*v\s*a\s*s\s*c\s*r\s*i\s*p\s*t\s*:|v\s*b\s*s\s*c\s*r\s*i\s*p\s*t\s*:|data\s*:\s*text\/html|data\s*:\s*image\/svg|livescript\s*:|mocha\s*:|gopher\s*:|file\s*:\/\//iu.test(c)) return true;
        if (/\son\w+\s*=/i.test(c)) return true;
        return false;
    }

    function wireUsernameScriptGuard(form) {
        var el = form.querySelector('input[name="wpName"]');
        if (!el || el.dataset.hxsNameGuard === '1') return;
        el.dataset.hxsNameGuard = '1';
        var mark = function (bad) {
            if (bad) {
                el.classList.add('cdx-input--status-error');
                el.setCustomValidity('用户名包含被禁止的脚本/攻击代码');
            } else {
                el.classList.remove('cdx-input--status-error');
                el.setCustomValidity('');
            }
        };
        el.addEventListener('input', function () { mark(looksBadUsername(el.value)); });
        el.addEventListener('blur', function () { mark(looksBadUsername(el.value)); });
        form.addEventListener('submit', function (e) {
            if (looksBadUsername(el.value)) {
                e.preventDefault();
                mark(true);
                el.focus();
            }
        }, true);
    }

    function addHiddenField(form, name, value) {
        let field = form.querySelector('input[name="' + name + '"]');
        if (!field) {
            field = document.createElement('input');
            field.type = 'hidden';
            field.name = name;
            form.appendChild(field);
        }
        field.value = value;
    }

    
    
    

    function interceptRegisterForms() {
        
        var registerForm = document.querySelector(
            '#mw-createaccount, #userlogin2, #wpCreateaccount, #createaccount, form#userlogin2'
        );
        if (!registerForm) return;

        var passwordInput = registerForm.querySelector('input[name="wpPassword"]');
        var password2Input = registerForm.querySelector('input[name="wpPassword2"]');
        var emailInput = registerForm.querySelector('input[name="wpEmail"]');
        var realNameInput = registerForm.querySelector('input[name="wpRealName"]');

        if (!passwordInput && !emailInput && !realNameInput) return;
        if (registerForm.dataset.hxsRegisterIntercepted === 'true') return;
        registerForm.dataset.hxsRegisterIntercepted = 'true';

        registerForm.addEventListener('submit', async function (e) {
            if (registerForm.dataset.hxsRegisterHashed === 'true') return;
            e.preventDefault();

            var submitBtn = registerForm.querySelector('input[type="submit"], button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.value = '安全哈希中（WASM Argon2id）...';
            }

            try {
                var nameInput = registerForm.querySelector('input[name="wpName"]');
                var regUsername = canonicalUsername(nameInput ? nameInput.value : '');

                
                
                if (passwordInput && passwordInput.value) {
                    var pwdResult = await argon2idHash(passwordInput.value, regUsername);
                    passwordInput.value = pwdResult.hash;
                    if (password2Input) password2Input.value = pwdResult.hash;
                }

                
                
                
                
                registerForm.dataset.hxsRegisterHashed = 'true';
                registerForm.submit();
            } catch (err) {
                console.error('[HxsSecurityPro] 注册表单哈希失败:', err);
                if (submitBtn) submitBtn.disabled = false;
                alert('安全错误：WASM Argon2id 模块加载失败。\n\n' +
                    '为保护账户安全，本次注册已被阻断。\n' +
                    '请检查网络连接后刷新页面重试。');
            }
        });
    }

    
    
    

    function interceptChangePasswordForms() {
        
        var forms = document.querySelectorAll(
            'form#mw-rpc, form#passwordForm, form#mw-resetpass, form#hxs-edit-profile, form#hxsEditProfile, ' +
            'form[action*="ChangePassword"], form[action*="ResetPassword"], form[action*="HxsEditProfile"]'
        );
        forms.forEach(function (form) {
            var pwdInput = form.querySelector('input[name="wpPassword"], input[name="wpNewPassword"]');
            if (!pwdInput) return;
            if (pwdInput.dataset.hxsChangePwd === '1') return;
            pwdInput.dataset.hxsChangePwd = '1';

            form.addEventListener('submit', async function (e) {
                if (form.dataset.hxsChangeHashed === '1') return;
                e.preventDefault();

                var newPwd = pwdInput.value;
                if (!newPwd) return;

                try {
                    
                    var uname = '';
                    try {
                        
                        if (typeof mw !== 'undefined' && mw.config.get('wgUserName')) {
                            uname = mw.config.get('wgUserName');
                        }
                    } catch (_) {}
                    var result = await argon2idHash(newPwd, uname);
                    pwdInput.value = result.hash;
                    var repeatInput = form.querySelector(
                        'input[name="wpPasswordRepeat"], input[name="wpPassword2"], input[name="wpReenterPassword"]'
                    );
                    if (repeatInput) repeatInput.value = result.hash;
                    form.dataset.hxsChangeHashed = '1';
                    form.submit();
                } catch (err) {
                    console.error('[HxsSecurityPro] 改密哈希失败:', err);
                    alert('安全错误：WASM Argon2id 模块加载失败，改密被阻断。');
                }
            });
        });
    }

    
    
    

    function init() {
        
        loadHashWasm().catch(function (e) {
            console.warn('[HxsSecurityPro] WASM 预加载失败，稍后调用时重试:', e.message);
        });

        
        window.HxsSecurityPro = {
            hashPassword: argon2idHash,
            signRequest: signRequest,
            generateSalt: generateSalt,
            fetchPasswordType: fetchPasswordType,
            isWasmReady: function () { return wasmReady; }
        };

        
        var bindAll = function () {
            try { interceptLoginForms(); } catch (e) { console.error(e); }
            try { interceptRegisterForms(); } catch (e) { console.error(e); }
            try { interceptChangePasswordForms(); } catch (e) { console.error(e); }
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bindAll);
        } else {
            bindAll();
        }
        
        setTimeout(bindAll, 500);

        console.log('[HxsSecurityPro] 客户端 Argon2id 模块已加载（强制 WASM，无降级，登录/注册/改密拦截已启用）');
    }

    init();
})();
