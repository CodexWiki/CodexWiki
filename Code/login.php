<?php
global $cfg;

const CW_LOGIN_DUMMY_HASH = '$pbkdf2-sha512$i=1000000$g/aenLTcXoJH5TC+dU98OUb1UBovRBqM3g6O8GVg4Ac=$BfG3qmFIj1t7Osfn45w6LoS8jNB3wi1Bo7p9aUaCcQRWC4Szm/hjObj0mVSG/ZeICPDak1sRD1l7GCDpSUIWpQ==';

$GLOBALS['pageTitle'] = lt('login');
$error = '';
$msg = '';

$usersFile = CODEX_ROOT . '/Data/Users/users.json';
$users = cwReadJson($usersFile);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit(lt('login_csrf_expired'));
    }
    $name = trim($_POST['username'] ?? '');
    $pass = $_POST['password'] ?? '';

    $cwDevSuccessId = cwDeviceLimitIdentity(true);
    $cwDevAttempt = cwDeviceDailyHit('login_attempt', 50);
    if (!$cwDevAttempt['ok']) {
        http_response_code(429);
        header('Retry-After: ' . (int)$cwDevAttempt['retry']);
        header('X-DeviceLimit-Scope: login_attempt');
        $error = '本设备今日登录操作已达 50 次上限，明日恢复。';
    }
    $cwDevSlot = cwDeviceDailyPeek('login_success', 5, $cwDevSuccessId);
    if ($error === '' && !$cwDevSlot['ok']) {
        http_response_code(429);
        header('Retry-After: ' . (int)$cwDevSlot['retry']);
        header('X-DeviceLimit-Scope: login_success');
        $error = '本设备今日登录次数已达 5 次上限，明日恢复。';
    }

    if (!cwCaptchaGate($_POST['captcha_x'] ?? '')) {
        $error = lt('login_captcha_failed');
    }

    if (cwLoginThrottleCheck($name)) {
        
        http_response_code(429);
        header('Retry-After: 900');
        $error = lt('login_too_many_attempts');
    }

    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        if ($GLOBALS['hooks']->run('BeforeLogin', [&$name]) === false) {
            $error = lt('login_blocked_by_extension');
        }
    }
    
    
    if ($name !== '' && !isset($users[$name]) && isset($users)) {
        foreach ($users as $__k => $__v) {
            if (strcasecmp((string)$__k, $name) === 0) { $name = (string)$__k; break; }
        }
    }

    if ($error !== '') {

    } elseif ($name === '' || $pass === '') {
        $error = lt('login_empty_fields');
    } elseif (!isset($users[$name])) {

        
        cwVerifyPassword($name, (string)$pass, ['hash' => CW_LOGIN_DUMMY_HASH]);
        unset($GLOBALS['cwPwHint']);
        cwLoginThrottleHit($name);
        $error = lt('login_bad_credentials');
        codexLog('security', '登录失败', '未知账号 · ' . cwClientIp());
        cwHook('OnLoginFailed', [&$name, &$error]);
    } elseif (!cwVerifyPassword($name, $pass, $users[$name])
        && !cwVerifySecond((string)($_POST['password_alt'] ?? ''), $users[$name])) {
        cwLoginThrottleHit($name);
        $error = (string)($GLOBALS['cwPwHint'] ?? '') !== ''
            ? (string)$GLOBALS['cwPwHint']
            : lt('login_bad_credentials');

        codexLog('security', '登录失败', $name . ' · ' . cwClientIp());
        cwHook('OnLoginFailed', [&$name, &$error]);
    } else {

        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_regenerate_id(true);
        }
        cwLoginThrottleReset($name);

        $cwCurHash = (string)($users[$name]['hash'] ?? '');
        if (!cwPasswordHashCurrent($cwCurHash)) {
            $cwPassHex = cwIsClientValue((string)$pass);

            $upgraded = cwJsonTransaction($usersFile, function (array $u) use ($name, $pass, $cwPassHex) {
                if (!isset($u[$name])) { return $u; }
                $u[$name]['hash'] = cwHashPassword((string)$pass);
                if ($cwPassHex) { $u[$name]['client'] = 1; }
                return $u;
            });
            if ($upgraded) {
                codexLog('security', '哈希格式迁移', $name);
            }
        }

        if (!empty($users[$name]['totp'])) {
            $tc = trim((string)($_POST['totp_code'] ?? ''));
            if ($tc === '') {
                $error = '这个账号已启用 TOTP，登录框里的动态码必须填写。';
                cwLoginThrottleHit($name);
                codexLog('security', 'TOTP未填写', $name);
            } elseif (!cwTotpCheckOrRecovery($name, $tc, $users[$name])) {
                $error = '动态码或备用码不正确。';
                cwLoginThrottleHit($name);
                codexLog('security', 'TOTP验证失败', $name);
            } else {
                codexLog('security', 'TOTP登录成功', $name);
            }
        }

        if ($error === '') {
            $cwDevLogin = cwDeviceDailyHit('login_success', 5, $cwDevSuccessId);
            if (!$cwDevLogin['ok']) {
                http_response_code(429);
                header('Retry-After: ' . (int)$cwDevLogin['retry']);
                header('X-DeviceLimit-Scope: login_success');
                $error = '本设备今日登录次数已达 5 次上限，明日恢复。';
            }
        }

        if ($error === '') {
        if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
            $GLOBALS['hooks']->run('AfterLogin', [$name]);
        }
        cwRunHook('UserLoginComplete', ['user' => $name]);
        $cwDeviceAlert = function_exists('cwDeviceLoginAlert') ? cwDeviceLoginAlert($name) : ['alert' => false, 'new' => false, 'network' => false];
        cwDeviceTouch($name);
        $_SESSION['user'] = $name;
        $_SESSION['cw_fp'] = cwDeviceFingerprint();
        $_SESSION['cw_born'] = time();
        if (!empty($_POST['remember']) && empty($users[$name]['totp'])) { cwRememberIssue($name); }
        codexLog('security', '登录成功', (string)$_SESSION['user']);
        if (!empty($cwDeviceAlert['network']) && function_exists('cwModNotifyI18n')) {
            $cwLoginTime = date('Y-m-d H:i');
            cwModNotifyI18n($name, 'login', 'notif_login_title', 'notif_login_body', [$cwLoginTime], linkTo('settings'));
        }

        $next = (string)($_GET['next'] ?? $_POST['next'] ?? '');
        $safeNext = ($next !== '')
            && (strpos($next, '://') === false)
            && (strpos($next, '//') !== 0)
            && (strpos($next, '\\') === false)
            && !preg_match('/[\x00-\x1f\x7f]/', $next)
            && ($next[0] === '?' || $next[0] === '/');
        if ($safeNext) {
            header('Location: ' . $next);
        } else {
            header('Location: ' . linkTo('user'));
        }
        exit;
        }
    }
}
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h(lt('login')) ?></div>
<div class="mw-page-sub"><span><?= h(lt('login_subtitle')) ?></span></div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= linkTo('login') ?>"><?= h(lt('login')) ?></a>
    <a class="mw-page-tab" href="<?= linkTo('register') ?>"><?= h(lt('register')) ?></a>
</div>

<?php if ($error !== ''): ?>
    <div class="mw-notice" style="border-left-color:#c0392b"><div><?= h($error) ?></div></div>
<?php endif; ?>


<form method="post" id="cw-login-form" action="<?= linkTo('login') ?>" style="max-width:420px">
    <input type="hidden" name="next" value="<?= h($_GET['next'] ?? '') ?>">
    <?= csrfField() ?>
    <fieldset class="mw-fieldset">
    <legend><?= h(lt('login')) ?></legend>
    <div class="mw-field">
        <label for="username"><?= h(lt('username')) ?></label>
        <input class="mw-input" id="username" name="username" type="text" required autocomplete="username" value="<?= h((string)($_POST['username'] ?? '')) ?>">
    </div>
    <div class="mw-field">
        <label for="password"><?= h(lt('login_password')) ?></label>
        <input class="mw-input" id="password" name="password" type="password" required autocomplete="current-password">
        <div class="mw-hint"><?= h(lt('login_password_hint')) ?></div>
    </div>
    <div class="mw-field">
        <label for="totp_code">动态码（已启用 TOTP 的账号必填）</label>
        <input class="mw-input" id="totp_code" name="totp_code" type="text" inputmode="numeric"
               maxlength="6" pattern="[0-9]{6}" autocomplete="one-time-code" placeholder="000000">
        <div class="mw-hint">没启用 TOTP 可以留空；启用后输入验证器里的 6 位码，也可以用备用码。</div>
    </div>
    <div class="mw-field" style="display:flex;align-items:center;gap:8px;margin:2px 0 12px">
        <input id="remember" name="remember" value="1" type="checkbox" checked>
        <label for="remember" style="margin:0"><?= h(lt('login_remember', '记住这台设备 30 天，下次免密进入')) ?></label>
    </div>
    <div class="mw-hint" style="margin:-8px 0 12px">已启用 TOTP 的账号不会免密登录，每次仍需密码和动态码。</div>
    <div class="mw-btn-row">
        <?= cwCaptchaWidget() ?>
        <button type="submit" class="mw-btn mw-btn-primary"><?= h(lt('login')) ?></button>
        <a class="mw-btn" href="<?= linkTo('home') ?>"><?= h(lt('back_home')) ?></a>
    </div>
    </fieldset>
</form>

<?php if (cwPasswordMode() === 'wasm') {
    echo cwClientSubmitScript('cw-login-form', 'username', [
        ['from' => 'password', 'to' => 'password', 'salt' => ':v1', 'strength' => false],
        ['from' => 'password', 'to' => 'password_alt', 'salt' => ':pw2', 'strength' => false],
    ]);
} ?>

<p class="mw-hint"><a href="<?= linkTo('recovery') ?>"><?= h(lt('recovery_login', '备用码登录')) ?></a> · <?= h(lt('login_no_account')) ?> <a href="<?= linkTo('register') ?>"><?= h(lt('login_register_now')) ?></a></p>
<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
