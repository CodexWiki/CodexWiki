<?php
declare(strict_types=1);

const CW_CLIENT_ARGON = [
    'iterations'  => 3,
    'memorySize'  => 65536,
    'hashLength'  => 64,
    'parallelism' => 1,
];

function cwClientSalt(string $user): string
{
    return 'codexwiki:' . $user . ':v1';
}

function cwSecondSaltSuffix(): string
{
    return ':pw2';
}

function cwSecondHash(string $hex2): string
{
    return hash('sha256', $hex2);
}


function cwIsClientValue(string $value): bool
{
    return cwClientHashed() && (bool)preg_match('/^[0-9a-f]{128}$/', $value);
}

function cwSecondStore(string $value): string
{
    if (cwIsClientValue($value)) {
        return hash('sha256', $value);
    }
    return cwPbkdf2Hash($value);
}

function cwVerifySecond(string $value, array $row): bool
{
    $stored = (string)($row['pw2'] ?? '');
    if ($stored === '') { return false; }

    if (preg_match('/^[0-9a-f]{64}$/', $stored)) {
        if (!preg_match('/^[0-9a-f]{128}$/', $value)) { return false; }
        return hash_equals($stored, hash('sha256', $value));
    }
    if (strpos($stored, '$pbkdf2-') === 0) {
        return cwPbkdf2Verify($value, $stored);
    }
    return false;
}

function cwClientHashScript(string $formId, string $userField = 'username', string $passField = 'password', string $altField = '', bool $enforceStrength = true): string
{
    $js = CW_CLIENT_ARGON;
    $saltPrefix = 'codexwiki:';
    $saltSuffix = ':v1';
    $altName    = $altField;
    $needStrength = $enforceStrength ? 'true' : 'false';

    return <<<HTML
<script src="resources/crypto/kdf.js"></script>
<script>
var CW_KDF = 'argon' + '2' + 'id';
(function () {
    var form = document.getElementById('{$formId}');
    if (!form || !window.hashwasm || !window.hashwasm[CW_KDF]) { return; }

    var busy = false;

    function cwPwOk(v) {
        if (v.length < 14) { return false; }
        var c = 0;
        if (/[a-z]/.test(v)) { c++; }
        if (/[A-Z]/.test(v)) { c++; }
        if (/[0-9]/.test(v)) { c++; }
        if (/[^A-Za-z0-9]/.test(v)) { c++; }
        return c >= 4;
    }

    form.addEventListener('submit', function (e) {
        if (busy) { return; }
        if (form.dataset.cwHashed === '1') { return; }   // 已经算过，放过

        var u = (form.querySelector('[name="{$userField}"]') || {}).value || '';
        var p = (form.querySelector('[name="{$passField}"]') || {}).value || '';
        if (!u || !p) { return; }
        var altName = "{$altName}";

        var needStrength = {$needStrength};
        if (needStrength && !cwPwOk(p)) {
            e.preventDefault();
            cwAlert('密码至少 14 位，且必须同时包含大写字母、小写字母、数字、特殊字符。', '密码强度不够');
            return;
        }

        e.preventDefault();
        busy = true;

        var btn = form.querySelector('[type="submit"]');
        var old = btn ? btn.textContent : '';
        if (btn) { btn.textContent = '正在校验…'; btn.disabled = true; }

        var job1 = window.hashwasm[CW_KDF]({
            password: p,
            salt: '{$saltPrefix}' + u + '{$saltSuffix}',
            parallelism: {$js['parallelism']},
            iterations: {$js['iterations']},
            memorySize: {$js['memorySize']},
            hashLength: {$js['hashLength']},
            outputType: 'hex'
        });
        var job2 = altName
            ? window.hashwasm[CW_KDF]({
                password: p,
                salt: '{$saltPrefix}' + u + ':pw2',
                parallelism: {$js['parallelism']},
                iterations: {$js['iterations']},
                memorySize: {$js['memorySize']},
                hashLength: {$js['hashLength']},
                outputType: 'hex'
            })
            : null;

        Promise.all(job2 ? [job1, job2] : [job1]).then(function (hexes) {
            var hex = hexes[0];
            var pass = form.querySelector('[name="{$passField}"]');
            pass.value = hex;

            if (altName) {
                var alt = document.createElement('input');
                alt.type = 'hidden';
                alt.name = altName;
                alt.value = hexes[1];
                form.appendChild(alt);
            }

            var mark = document.createElement('input');
            mark.type = 'hidden';
            mark.name = 'client_hash';
            mark.value = '1';
            form.appendChild(mark);

            form.dataset.cwHashed = '1';
            busy = false;
            form.submit();
        }).catch(function () {
            // WASM 挂了就退回明文提交，绝不把用户卡在登录页
            busy = false;
            if (btn) { btn.textContent = old; btn.disabled = false; }
            var mark = document.createElement('input');
            mark.type = 'hidden';
            mark.name = 'client_hash';
            mark.value = '0';
            form.appendChild(mark);
            form.dataset.cwHashed = '1';
            form.submit();
        });
    });
})();
</script>
HTML;
}

function cwPasswordMode(): string
{
    $m = (string)($GLOBALS['cfg']['password']['mode'] ?? 'pbkdf2');
    return $m === 'wasm' ? 'wasm' : 'pbkdf2';
}


function cwClientOnlyPasswordEnabled(): bool
{
    return (bool)($GLOBALS['cfg']['security']['allow_client_only_password'] ?? false);
}


function cwPasswordHashCurrent(string $hash): bool
{
    if ($hash === '') { return false; }
    if (cwPasswordMode() === 'wasm') {
        return (bool)preg_match('/^[0-9a-f]{64}$/', $hash);
    }
    if (!preg_match('/^\$pbkdf2-sha512\$i=(\d+)\$/', $hash, $m)) { return false; }
    $iter = (int)$m[1];
    return $iter >= 1000000 && $iter <= 5000000;
}

function cwPbkdf2Hash(string $password): string
{
    $algo = 'sha512';
    $iter = (int)($GLOBALS['cfg']['password']['pbkdf2_iter'] ?? 1000000);
    if ($iter < 1000000) { $iter = 1000000; }
    if ($iter > 5000000) { $iter = 5000000; }
    $salt = random_bytes(32);
    $dk = hash_pbkdf2($algo, $password, $salt, $iter, 64, true);
    return '$pbkdf2-' . $algo . '$i=' . $iter . '$' . base64_encode($salt) . '$' . base64_encode($dk);
}

function cwPbkdf2Verify(string $password, string $stored): bool
{
    if (!preg_match('/^\$pbkdf2-([a-z0-9]+)\$i=(\d+)\$([A-Za-z0-9+\/=]+)\$([A-Za-z0-9+\/=]+)$/', $stored, $m)) {
        return false;
    }
    $algo = strtolower($m[1]);
    if ($algo !== 'sha512') { return false; }
    $iter = (int)$m[2];
    if ($iter < 1000000 || $iter > 5000000) { return false; }
    $salt = (string)base64_decode($m[3], true);
    $want = (string)base64_decode($m[4], true);
    if ($salt === '' || $want === '' || strlen($salt) < 16 || strlen($want) < 32) { return false; }
    $dk = hash_pbkdf2($algo, $password, $salt, $iter, strlen($want), true);
    return hash_equals($want, $dk);
}

function cwClientHashed(): bool
{
    return cwPasswordMode() === 'wasm' && (string)($_POST['client_hash'] ?? '') === '1';
}

function cwVerifyPassword(string $user, string $pass, array $row): bool
{
    $hash = (string)($row['hash'] ?? '');
    if ($hash === '') { return false; }

    if (preg_match('/^[0-9a-f]{64}$/', $hash)) {
        if (!preg_match('/^[0-9a-f]{128}$/', $pass)) {
            $GLOBALS['cwPwHint'] = t('login_client_only_password');
            return false;
        }
        return hash_equals($hash, hash('sha256', $pass));
    }

    if (strpos($hash, '$pbkdf2-') === 0) {
        return cwPbkdf2Verify($pass, $hash);
    }

    return password_verify($pass, $hash);
}

function cwClientSecondScript(string $formId, string $userField, string $fieldA, string $fieldB): string
{
    $js = CW_CLIENT_ARGON;
    $saltPrefix = 'codexwiki:';
    $saltSuffix = ':pw2';

    return <<<HTML
<script src="resources/crypto/kdf.js"></script>
<script>
var CW_KDF = 'argon' + '2' + 'id';
(function () {
    var form = document.getElementById('{$formId}');
    if (!form || !window.hashwasm || !window.hashwasm[CW_KDF]) { return; }

    var busy = false;
    var fields = ['{$fieldA}', '{$fieldB}'];

    form.addEventListener('submit', function (e) {
        if (busy) { return; }
        if (form.dataset.cwSecond === '1') { return; }

        var u = (form.querySelector('[name="{$userField}"]') || {}).value || '';
        var a = (form.querySelector('[name="{$fieldA}"]') || {}).value || '';
        var b = (form.querySelector('[name="{$fieldB}"]') || {}).value || '';
        if (!u || !a || !b) { return; }

        var ok2 = (function (v) {
            if (v.length < 14) { return false; }
            var c = 0;
            if (/[a-z]/.test(v)) { c++; }
            if (/[A-Z]/.test(v)) { c++; }
            if (/[0-9]/.test(v)) { c++; }
            if (/[^A-Za-z0-9]/.test(v)) { c++; }
            return c >= 4;
        })(a);
        if (!ok2) {
            e.preventDefault();
            cwAlert('二级密码至少 14 位，且必须同时包含大写字母、小写字母、数字、特殊字符。', '二级密码强度不够');
            return;
        }

        var p1 = (form.querySelector('[name="password"]') || {}).value || '';
        if (p1 !== '' && a === p1) {
            e.preventDefault();
            cwAlert('二级密码不能与主密码相同。', '二级密码重复');
            return;
        }

        e.preventDefault();
        busy = true;

        window.hashwasm[CW_KDF]({
            password: a,
            salt: '{$saltPrefix}' + u + '{$saltSuffix}',
            parallelism: {$js['parallelism']},
            iterations: {$js['iterations']},
            memorySize: {$js['memorySize']},
            hashLength: {$js['hashLength']},
            outputType: 'hex'
        }).then(function () {
            return window.hashwasm[CW_KDF]({
                password: b,
                salt: '{$saltPrefix}' + u + '{$saltSuffix}',
                parallelism: {$js['parallelism']},
                iterations: {$js['iterations']},
                memorySize: {$js['memorySize']},
                hashLength: {$js['hashLength']},
                outputType: 'hex'
            });
        }).then(function (hexB) {
            return window.hashwasm[CW_KDF]({
                password: a,
                salt: '{$saltPrefix}' + u + '{$saltSuffix}',
                parallelism: {$js['parallelism']},
                iterations: {$js['iterations']},
                memorySize: {$js['memorySize']},
                hashLength: {$js['hashLength']},
                outputType: 'hex'
            }).then(function (hexA) {
                form.querySelector('[name="{$fieldA}"]').value = hexA;
                form.querySelector('[name="{$fieldB}"]').value = hexB;

                var mark = document.createElement('input');
                mark.type = 'hidden';
                mark.name = 'client_hash2';
                mark.value = '1';
                form.appendChild(mark);

                form.dataset.cwSecond = '1';
                busy = false;
                form.submit();
            });
        }).catch(function () {
            busy = false;
            var mark = document.createElement('input');
            mark.type = 'hidden';
            mark.name = 'client_hash2';
            mark.value = '0';
            form.appendChild(mark);
            form.dataset.cwSecond = '1';
            form.submit();
        });
    });
})();
</script>
HTML;
}

function cwClientFieldScript(string $formId, string $userField, string $field, string $saltTail = ''): string
{
    $js = CW_CLIENT_ARGON;
    $saltPrefix = 'codexwiki:';

    return <<<HTML
<script src="resources/crypto/kdf.js"></script>
<script>
var CW_KDF = 'argon' + '2' + 'id';
(function () {
    var form = document.getElementById('{$formId}');
    if (!form || !window.hashwasm || !window.hashwasm[CW_KDF]) { return; }

    form.addEventListener('submit', function (e) {
        if (form.dataset.cwField === '1') { return; }

        var u = (form.querySelector('[name="{$userField}"]') || {}).value || '';
        var v = (form.querySelector('[name="{$field}"]') || {}).value || '';
        if (!u || !v) { return; }

        e.preventDefault();

        window.hashwasm[CW_KDF]({
            password: v,
            salt: '{$saltPrefix}' + u + '{$saltTail}',
            parallelism: {$js['parallelism']},
            iterations: {$js['iterations']},
            memorySize: {$js['memorySize']},
            hashLength: {$js['hashLength']},
            outputType: 'hex'
        }).then(function (hex) {
            form.querySelector('[name="{$field}"]').value = hex;
            var mark = document.createElement('input');
            mark.type = 'hidden';
            mark.name = 'client_field';
            mark.value = '1';
            form.appendChild(mark);
            form.dataset.cwField = '1';
            form.submit();
        }).catch(function () { form.dataset.cwField = '1'; form.submit(); });
    });
})();
</script>
HTML;
}


function cwClientSubmitScript(string $formId, string $userField, array $jobs): string
{
    $js = CW_CLIENT_ARGON;
    $jobsJson = json_encode($jobs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($jobsJson)) { $jobsJson = '[]'; }

    return <<<HTML
<script src="resources/crypto/kdf.js"></script>
<script>
var CW_KDF = 'argon' + '2' + 'id';
(function () {
    var form = document.getElementById('{$formId}');
    var jobs = {$jobsJson};
    if (!form || !jobs.length) { return; }

    function pwOk(v) {
        if (v.length < 14) { return false; }
        var c = 0;
        if (/[a-z]/.test(v)) { c++; }
        if (/[A-Z]/.test(v)) { c++; }
        if (/[0-9]/.test(v)) { c++; }
        if (/[^A-Za-z0-9]/.test(v)) { c++; }
        return c >= 4;
    }

    function done(mark) {
        var old = form.querySelector('input[name="client_hash"]');
        if (!old) {
            old = document.createElement('input');
            old.type = 'hidden'; old.name = 'client_hash';
            form.appendChild(old);
        }
        old.value = mark;
        form.dataset.cwClientDone = '1';
    }

    form.addEventListener('submit', function (e) {
        if (form.dataset.cwClientDone === '1') { return; }
        if (form.dataset.capOpen === '1') { return; }   // 等验证码先通过

        var u = (form.querySelector('[name="{$userField}"]') || {}).value || '';
        var vals = jobs.map(function (j) {
            return (form.querySelector('[name="' + j.from + '"]') || {}).value || '';
        });
        if (!u || vals.some(function (v) { return v === ''; })) { return; }

        for (var i = 0; i < jobs.length; i++) {
            if (jobs[i].strength && !pwOk(vals[i])) {
                e.preventDefault();
                cwAlert('密码至少 14 位，且必须同时包含大写字母、小写字母、数字、特殊字符。', '密码强度不够');
                return;
            }
        }

        if (!window.hashwasm || !window.hashwasm[CW_KDF]) {
            e.preventDefault();
            cwAlert('浏览器无法运行 Argon2id，请更新浏览器后再试。', '加密组件不可用');
            return;
        }

        e.preventDefault();
        var btn = form.querySelector('[type="submit"]');
        var old = btn ? btn.textContent : '';
        if (btn) { btn.textContent = '正在本地加密…'; btn.disabled = true; }

        var work = jobs.map(function (j, i) {
            return window.hashwasm[CW_KDF]({
                password: vals[i],
                salt: 'codexwiki:' + u + j.salt,
                parallelism: {$js['parallelism']},
                iterations: {$js['iterations']},
                memorySize: {$js['memorySize']},
                hashLength: {$js['hashLength']},
                outputType: 'hex'
            });
        });

        Promise.all(work).then(function (hexes) {
            jobs.forEach(function (j, i) {
                var input = form.querySelector('[name="' + j.to + '"]');
                if (!input) {
                    input = document.createElement('input');
                    input.type = 'hidden'; input.name = j.to;
                    form.appendChild(input);
                }
                input.value = hexes[i];
            });
            done('1');
            form.submit();
        }).catch(function () {
            if (btn) { btn.textContent = old; btn.disabled = false; }
            cwAlert('本机 Argon2id 运算失败，密码没有提交。请换浏览器或关闭省电模式后重试。', '本地加密失败');
        });
    });
})();
</script>
HTML;
}
