<?php
require_once CODEX_ROOT . '/Code/validate.php';
require_once CODEX_ROOT . '/Code/pwclient.php';

global $cfg;

$user = (string)($_SESSION['user'] ?? '');
if ($user === '') {
    requireLogin();
}

$usersFile = CODEX_ROOT . '/Data/Users/users.json';
$users = cwReadJson($usersFile);
$users = is_array($users) ? $users : [];
$row = is_array($users[$user] ?? null) ? $users[$user] : [];

$msg = '';
$err = '';
$newRecovery = '';
$tab = (string)($_POST['tab'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit(lt('account_session_expired', '会话已过期，请刷新页面重试。'));
    }

    if (cwPasswordMode() === 'wasm' && !cwClientOnlyPasswordEnabled()
        && in_array($tab, ['main', 'second'], true)) {
        $err = lt('account_err_wasm', '浏览器端 Argon2id 只提交哈希，服务端无法复核密码强度；该模式默认关闭。请先改回 pbkdf2，或显式打开 security.allow_client_only_password。');
        $tab = '';
    }

    if ($tab === 'dev') {
        $fp = (string)($_POST['fp'] ?? '');
        if (preg_match('/^[0-9a-f]{128}$/', $fp)) {
            cwJsonTransaction(cwDeviceFile($user), function (array $d) use ($fp) {
                unset($d[$fp]);
                return $d;
            });
            $msg = lt('account_device_removed', '该设备已移除，之后需重新登录才会再次登记。');
            codexLog('security', lt('account_log_device_removed', '移除设备'), $user . ' · ' . substr($fp, 0, 16));
        } else {
            $err = lt('account_device_invalid', '设备标识不正确。');
        }
    }

    if ($tab === 'main') {
        $pw2  = (string)($_POST['pw2'] ?? '');
        $cur  = (string)($_POST['curpw2'] ?? '');
        $new  = (string)($_POST['newpass'] ?? '');
        $new2 = (string)($_POST['newpass2'] ?? '');

        if (cwPasswordMode() !== 'wasm') {
            $cur = (string)($_POST['curpw2_text'] ?? $cur);
            $new = (string)($_POST['newpass_text'] ?? $new);
        }

        if (!cwVerifySecond($cur, $row)) {
            $err = lt('account_err_pw2_wrong', '二级密码不正确。');
        } elseif ($new !== $new2) {
            $err = lt('account_err_new_mismatch', '两次输入的新密码不一致。');
        } elseif (cwPasswordMode() !== 'wasm' && ($__i = cwValidatePassword($new, $user, (string)($row['email'] ?? ''))) !== []) {
            $err = cwIssuesText($__i);
        } else {
            $ok = cwJsonTransaction($usersFile, function (array $u) use ($user, $new) {
                if (!isset($u[$user])) { return $u; }
                $u[$user]['hash'] = cwHashPassword($new);
                $u[$user]['client'] = cwIsClientValue($new) ? 1 : 0;
                return $u;
            });
            $msg = $ok ? lt('account_main_updated', '主密码已更新，下次登录请使用新密码。') : lt('account_write_failed', '写入失败，请稍后再试。');
        }
    } elseif ($tab === 'second') {
        $cur  = (string)($_POST['curpass'] ?? '');
        $s    = (string)($_POST['newpw2'] ?? '');
        $s2   = (string)($_POST['newpw2_2'] ?? '');

        if (cwPasswordMode() !== 'wasm') {
            $cur = (string)($_POST['curpass_text'] ?? $cur);
            $s   = (string)($_POST['newpw2_text'] ?? $s);
        }

        if (!cwVerifyPassword($user, $cur, $row)) {
            $err = lt('account_err_main_wrong', '主密码不正确。');
        } elseif ($s !== $s2) {
            $err = lt('account_err_pw2_mismatch', '两次输入的二级密码不一致。');
        } elseif (cwPasswordMode() !== 'wasm' && ($__i2 = cwValidatePassword($s, $user, (string)($row['email'] ?? ''))) !== []) {
            $err = cwIssuesText($__i2);
        } elseif ($s === $cur) {
            $err = lt('account_err_pw2_same', '二级密码不能与主密码相同。');
        } else {
            $ok = cwJsonTransaction($usersFile, function (array $u) use ($user, $s) {
                if (!isset($u[$user])) { return $u; }
                $u[$user]['pw2'] = cwSecondStore($s);
                return $u;
            });
            $msg = $ok ? lt('account_pw2_updated', '二级密码已更新。') : lt('account_write_failed', '写入失败，请稍后再试。');
        }
    }
}

$hasSecond = (string)($row['pw2'] ?? '') !== '';
$GLOBALS['pageTitle'] = lt('account_title', '账号安全');
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h(lt('account_title', '账号安全')) ?></div>
<div class="mw-page-sub"><span><?= h($user) ?></span></div>

<?php if ($msg !== ''): ?>
<div class="mw-notice mw-notice-ok"><div><?= h($msg) ?></div></div>
<?php endif; ?>
<?php if ($err !== ''): ?>
<div class="mw-notice mw-notice-err"><div><?= h($err) ?></div></div>
<?php endif; ?>

<div class="mw-panel">
    <div class="mw-panel-title"><?= h(lt('account_status', '状态')) ?></div>
    <table class="mw-table">
        <tbody>
            <tr><td><?= h(lt('account_main_pw', '主密码')) ?></td><td><?= h(lt('account_set', '已设置')) ?></td></tr>
            <tr><td><?= h(lt('account_second_pw', '二级密码')) ?></td><td><?= $hasSecond ? h(lt('account_second_set_desc', '已设置，忘记主密码时可用于登录或找回')) : h(lt('account_not_set', '未设置')) ?></td></tr>
            <tr><td><?= h(lt('account_recovery', '备用码')) ?></td><td><?= cwRecoveryHas($user) ? h(lt('account_recovery_set', '已设置，到参数设置查看')) : h(lt('account_not_set', '未设置')) ?> · <a href="<?= h(linkTo('settings', ['section' => 'security'])) ?>"><?= h(lt('settings', '参数设置')) ?></a></td></tr>
        </tbody>
    </table>
</div>

<div class="mw-panel">
    <div class="mw-panel-title"><?= h(lt('account_change_main', '修改主密码')) ?></div>
    <form method="post" id="cw-acc-main" action="<?= linkTo('account') ?>" style="max-width:460px">
        <?= csrfField() ?>
        <input type="hidden" name="tab" value="main">
        <input type="hidden" name="username" value="<?= h($user) ?>">
        <div class="mw-field">
            <label for="curpw2"><?= h(lt('account_current_pw2', '当前二级密码')) ?></label>
            <input class="mw-input" id="curpw2" name="curpw2" type="password" required autocomplete="off"<?= $hasSecond ? '' : ' disabled' ?>>
            <?php if (!$hasSecond): ?><div class="mw-hint"><?= h(lt('account_need_pw2_first', '你还没有设置二级密码，暂时不能在这里改主密码。')) ?></div><?php endif; ?>
        </div>
        <div class="mw-field">
            <label for="newpass"><?= h(lt('account_new_main', '新主密码')) ?></label>
            <input class="mw-input" id="newpass" name="newpass" type="password" required minlength="14" maxlength="200" autocomplete="new-password">
        </div>
        <div class="mw-field">
            <label for="newpass2"><?= h(lt('account_confirm_new_main', '确认新主密码')) ?></label>
            <input class="mw-input" id="newpass2" name="newpass2" type="password" required minlength="14" maxlength="200" autocomplete="new-password">
        </div>
        <div class="mw-btn-row">
            <button type="submit" class="mw-btn mw-btn-primary"<?= $hasSecond ? '' : ' disabled' ?>><?= h(lt('account_update_main', '更新主密码')) ?></button>
        </div>
    </form>
</div>

<div class="mw-panel">
    <div class="mw-panel-title"><?= h(lt('account_set_second', '设置或修改二级密码')) ?></div>
    <form method="post" id="cw-acc-second" action="<?= linkTo('account') ?>" style="max-width:460px">
        <?= csrfField() ?>
        <input type="hidden" name="tab" value="second">
        <input type="hidden" name="username" value="<?= h($user) ?>">
        <div class="mw-field">
            <label for="curpass"><?= h(lt('account_current_main', '当前主密码')) ?></label>
            <input class="mw-input" id="curpass" name="curpass" type="password" required autocomplete="off">
        </div>
        <div class="mw-field">
            <label for="newpw2"><?= h(lt('account_second_pw', '二级密码')) ?></label>
            <input class="mw-input" id="newpw2" name="newpw2" type="password" required minlength="14" maxlength="200" autocomplete="new-password">
        </div>
        <div class="mw-field">
            <label for="newpw2_2"><?= h(lt('account_confirm_pw2', '确认二级密码')) ?></label>
            <input class="mw-input" id="newpw2_2" name="newpw2_2" type="password" required minlength="14" maxlength="200" autocomplete="new-password">
        </div>
        <div class="mw-btn-row">
            <button type="submit" class="mw-btn mw-btn-primary"><?= h(lt('account_save_second', '保存二级密码')) ?></button>
        </div>
    </form>
</div>

<?php if (cwPasswordMode() === 'wasm'): ?>
<?= cwClientSubmitScript('cw-acc-main', 'username', [
    ['from' => 'curpw2',   'to' => 'curpw2',   'salt' => ':pw2', 'strength' => false],
    ['from' => 'newpass',  'to' => 'newpass',  'salt' => ':v1',  'strength' => true],
    ['from' => 'newpass2', 'to' => 'newpass2', 'salt' => ':v1',  'strength' => true],
]) ?>
<?= cwClientSubmitScript('cw-acc-second', 'username', [
    ['from' => 'curpass',  'to' => 'curpass',  'salt' => ':v1',  'strength' => false],
    ['from' => 'newpw2',   'to' => 'newpw2',   'salt' => ':pw2', 'strength' => true],
    ['from' => 'newpw2_2', 'to' => 'newpw2_2', 'salt' => ':pw2', 'strength' => true],
]) ?>
<?php endif; ?>

<div class="mw-section">
    <h2 class="mw-section-title"><?= h(lt('account_devices', '登录设备')) ?></h2>
    <p class="mw-hint"><?= h(lt('account_devices_hint', '每台设备在首次访问时会分配一个种子，服务端据此计算 SHA-512 指纹。同一设备指纹固定不变，指纹前 16 位即可区分设备。')) ?></p>
<?php
$cwDevs  = cwReadJson(cwDeviceFile($user));
$cwCur   = cwDeviceFingerprint();
if (!$cwDevs):
?>
    <div class="mw-notice"><div><?= h(lt('account_no_devices', '还没有登记任何设备。')) ?></div></div>
<?php else: ?>
    <table class="mw-table">
        <thead><tr><th style="width:34%"><?= h(lt('account_device', '设备')) ?></th><th style="width:30%"><?= h(lt('account_fingerprint', '指纹（SHA-512 前 16 位）')) ?></th><th style="width:22%"><?= h(lt('account_last_active', '最后活跃')) ?></th><th style="width:14%"><?= h(lt('account_actions', '操作')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($cwDevs as $fp => $d): ?>
            <tr>
                <td><?= h((string)($d['name'] ?? lt('account_unknown_device', '未知设备'))) ?><?= $fp === $cwCur ? ' <strong>' . h(lt('account_current_device_tag', '（当前设备）')) . '</strong>' : '' ?></td>
                <td><code><?= h(substr((string)$fp, 0, 16)) ?></code></td>
                <td><?= h(date('Y-m-d H:i', (int)($d['last'] ?? 0))) ?></td>
                <td>
                    <?php if ($fp !== $cwCur): ?>
                    <form method="post" action="<?= linkTo('account') ?>" style="margin:0">
                        <?= csrfField() ?>
                        <input type="hidden" name="tab" value="dev">
                        <input type="hidden" name="fp" value="<?= h((string)$fp) ?>">
                        <button class="mw-btn" type="submit"><?= h(lt('account_remove', '移除')) ?></button>
                    </form>
                    <?php else: ?>
                    <span class="mw-hint"><?= h(lt('account_current', '当前')) ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>



<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
