<?php
global $cfg;

$GLOBALS['pageTitle'] = lt('recovery_login', '备用码登录');
$error = '';
$usersFile = CODEX_ROOT . '/Data/Users/users.json';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit(lt('login_csrf_expired'));
    }
    $name = trim((string)($_POST['username'] ?? ''));
    $code = (string)($_POST['recovery_code'] ?? '');

    if (!cwCaptchaGate($_POST['captcha_x'] ?? '')) {
        $error = lt('login_captcha_failed');
    }

    if (cwLoginThrottleCheck($name)) {
        http_response_code(429);
        header('Retry-After: 900');
        $error = lt('login_too_many_attempts');
    }

    $users = cwReadJson($usersFile);
    if ($name !== '' && is_array($users) && !isset($users[$name])) {
        foreach ($users as $k => $v) {
            if (strcasecmp((string)$k, $name) === 0) { $name = (string)$k; break; }
        }
    }

    if ($error === '' && ($name === '' || $code === '')) {
        $error = lt('login_empty_fields');
    } elseif ($error === '' && !cwRecoveryVerify($name, $code)) {
        cwLoginThrottleHit($name);
        codexLog('security', '备用码登录失败', $name . ' · ' . cwClientIp());
        $error = lt('recovery_invalid', '备用码不正确或已使用。');
    } elseif ($error === '') {
        if (session_status() === PHP_SESSION_ACTIVE) { @session_regenerate_id(true); }
        cwLoginThrottleReset($name);
        cwDeviceTouch($name);
        $_SESSION['user'] = $name;
        $_SESSION['cw_fp'] = cwDeviceFingerprint();
        $_SESSION['cw_born'] = time();
        if (!empty($_POST['remember']) && empty($users[$name]['totp'])) { cwRememberIssue($name); }
        codexLog('security', '备用码登录', $name);
        $next = (string)($_POST['next'] ?? $_GET['next'] ?? '');
        $safe = ($next !== '')
            && (strpos($next, '://') === false)
            && (strpos($next, '//') !== 0)
            && (strpos($next, '\\') === false)
            && !preg_match('/[\x00-\x1f\x7f]/', $next)
            && ($next[0] === '?' || $next[0] === '/');
        header('Location: ' . ($safe ? $next : linkTo('user')));
        exit;
    }
}
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h(lt('recovery_login', '备用码登录')) ?></div>
<div class="mw-page-sub"><span><?= h(lt('recovery_login_sub', '忘记密码时，用账号页生成的一次性备用码进入。')) ?></span></div>

<div class="mw-page-tabs">
    <a class="mw-page-tab" href="<?= linkTo('login') ?>"><?= h(lt('login')) ?></a>
    <a class="mw-page-tab is-active" href="<?= linkTo('recovery') ?>"><?= h(lt('recovery_login', '备用码登录')) ?></a>
</div>

<?php if ($error !== ''): ?>
    <div class="mw-notice" style="border-left-color:#c0392b"><div><?= h($error) ?></div></div>
<?php endif; ?>

<form method="post" id="cw-recovery-form" action="<?= linkTo('recovery') ?>" style="max-width:460px">
    <input type="hidden" name="next" value="<?= h($_GET['next'] ?? '') ?>">
    <?= csrfField() ?>
    <div class="mw-field">
        <label for="username"><?= h(lt('username')) ?></label>
        <input class="mw-input" id="username" name="username" type="text" required autocomplete="username">
    </div>
    <div class="mw-field">
        <label for="recovery_code"><?= h(lt('recovery_code', '备用码')) ?></label>
        <input class="mw-input" id="recovery_code" name="recovery_code" type="text" required
               autocomplete="off" spellcheck="false" inputmode="numeric" maxlength="6" pattern="[0-9]{6}"
               placeholder="000000">
        <div class="mw-hint"><?= h(lt('recovery_code_hint', '输入 4 个备用码中的任意一个 6 位数字；用过即失效并自动补一个新的。')) ?></div>
    </div>
    <div class="mw-field" style="display:flex;align-items:center;gap:8px;margin:2px 0 12px">
        <input id="recovery_remember" name="remember" value="1" type="checkbox">
        <label for="recovery_remember" style="margin:0"><?= h(lt('login_remember', '记住这台设备 30 天，下次免密进入')) ?></label>
    </div>
    <div class="mw-btn-row">
        <?= cwCaptchaWidget() ?>
        <button type="submit" class="mw-btn mw-btn-primary"><?= h(lt('recovery_login', '备用码登录')) ?></button>
        <a class="mw-btn" href="<?= linkTo('login') ?>"><?= h(lt('back_to_password', '返回密码登录')) ?></a>
    </div>
</form>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
