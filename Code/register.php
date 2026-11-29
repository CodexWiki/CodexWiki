<?php
require_once CODEX_ROOT . '/Code/validate.php';
global $cfg;

if (empty($GLOBALS['cfg']['enable_registration'])) {
    $GLOBALS['pageTitle'] = lt('register_closed_title');
    require CODEX_ROOT . '/Skins/default/header.php';
    echo '<div class="mw-page-title">' . h(lt('register_closed_title')) . '</div>';
    echo '<div class="mw-notice"><div>' . h(lt('register_closed_body')) . '</div></div>';
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}

$GLOBALS['pageTitle'] = lt('register_title');
$error = '';
$cwRegI18n = [
    'pwMin' => lt('register_pw_min'),
    'pwClasses' => lt('register_pw_classes'),
    'pwRepeat' => lt('register_pw_repeat'),
    'pwWeak' => lt('register_pw_weak'),
    'pwSequence' => lt('register_pw_sequence'),
    'pwYear' => lt('register_pw_year'),
    'pwPattern' => lt('register_pw_pattern'),
    'pwIdentity' => lt('register_pw_identity'),
    'pwUnique' => lt('register_pw_unique'),
    'pwScore' => lt('register_pw_score'),
    'pwMainMismatch' => lt('register_pw_main_mismatch'),
    'pw2Mismatch' => lt('register_pw2_mismatch'),
    'pw2Same' => lt('register_pw2_same'),
    'scoreLabel' => lt('register_score_label'),
    'scoreFail' => lt('register_score_fail'),
    'scorePass' => lt('register_score_pass'),
    'scoreMin' => lt('register_score_min'),
    'strengthTitle' => lt('register_strength_title'),
];

$usersFile = CODEX_ROOT . '/Data/Users/users.json';
$users = cwReadJson($usersFile);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit(lt('login_csrf_expired'));
    }
    if (!cwCaptchaGate($_POST['captcha_x'] ?? '')) {
        $error = lt('login_captcha_failed');
    }
    $name  = trim($_POST['username'] ?? '');
    $uidInput = trim((string)($_POST['uid'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? '';
    $pass2 = $_POST['password2'] ?? '';
    $pw2   = (string)($_POST['pw2'] ?? '');
    $pw22  = (string)($_POST['pw2_2'] ?? '');

    $cwRegBlocked = false;
    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        if ($GLOBALS['hooks']->run('BeforeRegister', [&$name]) === false) {
            $cwRegBlocked = true;
        }
    }

    if ($error !== '') {
        
    } elseif (cwPasswordMode() === 'wasm' && !cwClientOnlyPasswordEnabled()) {
        $error = lt('register_wasm_error');
    } elseif ($cwRegBlocked) {
        $error = lt('register_blocked');
    } elseif (($__iu = cwValidateUsername($name)) !== []) {
        $error = cwIssuesText($__iu);
    } elseif ($uidInput !== '' && !cwUidValid($uidInput)) {
        $error = lt('register_uid_invalid', 'UID 只能使用数字和英文字母，长度 1–16 位。');
    } elseif ($uidInput !== '' && cwUidOwner($users, $uidInput) !== '') {
        $error = lt('register_uid_taken', '这个 UID 已经被占用。');
    } elseif ($email === '') {
        $error = lt('register_email_required');
    } elseif (mb_strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = lt('register_email_invalid');
    } elseif (($cwEmailOwner = cwEmailOwner($users, $email)) !== '') {
        $error = sprintf(lt('register_email_taken'), $cwEmailOwner);
    } elseif (!cwIsClientValue($pass) && ($__ip = cwValidatePassword($pass, $name, $email)) !== []) {
        $error = cwIssuesText($__ip);
    } elseif ($pass !== $pass2) {
        $error = lt('register_password_mismatch');
    } elseif ($pw2 === '') {
        $error = lt('register_second_required');
    } elseif (!cwIsClientValue($pw2) && ($__i2 = cwValidatePassword($pw2, $name, $email)) !== []) {
        $error = cwIssuesText($__i2);
    } elseif ($pw2 !== $pw22) {
        $error = lt('register_second_mismatch');
    } elseif ($pw2 === $pass) {
        $error = lt('register_second_same');
    } elseif (isset($users[$name])) {
        $error = lt('register_username_taken');
    } else {

        $uidRace = false;
        $ok = cwJsonTransaction($usersFile, function (array $u) use ($name, $email, $pass, $pw2, $uidInput, &$uidRace) {
            if (isset($u[$name])) { return false; }
            $uid = $uidInput !== '' ? $uidInput : cwNextUid($u);
            if (cwUidOwner($u, $uid) !== '') { $uidRace = true; return false; }
            $u[$name] = [
                'uid'     => $uid,
                'hash'    => cwHashPassword($pass),
                'email'   => $email,
                'pw2'     => cwSecondStore($pw2),
                'client'  => cwIsClientValue($pass) ? 1 : 0,
                'created' => time(),
                'group'   => 'user',
            ];
            return $u;
        });
        if (!$ok) {
            $error = $uidRace ? lt('register_uid_taken', '这个 UID 已经被占用。') : lt('register_username_taken');
        } else {
            $users = cwReadJson($usersFile);
            if (isset($GLOBALS['hooks'])) { $GLOBALS['hooks']->run('AfterRegister', [$name, 'user']); }
            cwRunHook('AddNewAccount', ['user' => $name, 'email' => $email]);
            
            
            
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_regenerate_id(true);
            }
            $_SESSION['user'] = $name;
            codexLog('wordlogs', '注册', (string)$_SESSION['user']);
            $cwRegTime = date('Y-m-d H:i');
            if (function_exists('cwModNotifyI18n')) {
                cwModNotifyI18n($name, 'register', 'notif_register_title', 'notif_register_body', [$cwRegTime, $name], linkTo('notices'));
            }
            if (function_exists('cwModNotifyAuditorsI18n')) {
                cwModNotifyAuditorsI18n('register_admin', 'notif_register_admin_title', 'notif_register_admin_body', [$cwRegTime, $name], linkTo('moderation'));
            }
            header('Location: ' . linkTo('user'));
            exit;
        }
    }
}
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h(lt('register_title')) ?></div>
<div class="mw-page-sub"><span><?= h(lt('register_subtitle_private', '账号数据保存在加密账号库中，不公开明文。')) ?></span></div>

<div class="mw-page-tabs">
    <a class="mw-page-tab" href="<?= linkTo('login') ?>"><?= h(lt('login')) ?></a>
    <a class="mw-page-tab is-active" href="<?= linkTo('register') ?>"><?= h(lt('register')) ?></a>
</div>

<?php if ($error !== ''): ?>
    <div class="mw-notice" style="border-left-color:#c0392b"><div><?= h($error) ?></div></div>
<?php endif; ?>

<form method="post" id="cw-register-form" action="<?= linkTo('register') ?>" style="max-width:420px">
    <?= csrfField() ?>
    <fieldset class="mw-fieldset">
    <legend><?= h(lt('register')) ?></legend>
    <div class="mw-field">
        <label for="username"><?= h(lt('username')) ?></label>
        <input class="mw-input" id="username" name="username" type="text" required
               value="<?= h($_POST['username'] ?? '') ?>" autocomplete="username">
    </div>
    <div class="mw-field">
        <label for="uid"><?= h(lt('register_uid', 'UID')) ?></label>
        <input class="mw-input" id="uid" name="uid" type="text" maxlength="16"
               pattern="[A-Za-z0-9]{1,16}" autocomplete="off" spellcheck="false"
               value="<?= h($_POST['uid'] ?? '') ?>">
        <div class="mw-hint"><?= h(lt('register_uid_hint', '可选，1–16 位数字或英文字母（大小写均可），只能用这些字符。留空自动分配数字 UID。UID 不可重复，保存时用 AES-256-GCM 加密。')) ?></div>
    </div>
    <div class="mw-field">
        <label for="email"><?= h(lt('email')) ?></label>
        <input class="mw-input" id="email" name="email" type="email" required
               value="<?= h($_POST['email'] ?? '') ?>" autocomplete="email">
        <div class="mw-hint"><?= h(lt('register_email_hint')) ?></div>
    </div>
    <div class="mw-field">
        <label for="password"><?= h(lt('password')) ?></label>
        <input class="mw-input" id="password" name="password" type="password" required
               minlength="14" maxlength="200" autocomplete="new-password">
        <div class="mw-hint"><?= h(cwPasswordPolicyText()) ?></div>
        <div style="margin-top:6px;height:6px;background:#e5e7eb;border-radius:3px;overflow:hidden">
            <div id="cw-pw-bar" style="height:6px;width:0%;background:#c0392b;transition:width .15s,background .15s"></div>
        </div>
        <div class="mw-hint" id="cw-pw-score"><?= h(sprintf(lt('register_score_label'), '0')) ?><?= h(lt('register_score_min')) ?></div>
    </div>
    <div class="mw-field">
        <label for="password2"><?= h(lt('register_confirm_password')) ?></label>
        <input class="mw-input" id="password2" name="password2" type="password" required
               minlength="14" maxlength="200" autocomplete="new-password">
    </div>
    <div class="mw-field">
        <label for="pw2"><?= h(lt('register_secondary')) ?></label>
        <input class="mw-input" id="pw2" name="pw2" type="password" required
               minlength="14" maxlength="200" autocomplete="new-password">
        <div class="mw-hint"><?= h(lt('register_secondary_hint')) ?></div>
    </div>
    <div class="mw-field">
        <label for="pw2_2"><?= h(lt('register_confirm_secondary')) ?></label>
        <input class="mw-input" id="pw2_2" name="pw2_2" type="password" required
               minlength="14" maxlength="200" autocomplete="new-password">
    </div>
    <div class="mw-btn-row">
        <?= cwCaptchaWidget() ?>
        <button type="submit" class="mw-btn mw-btn-primary"><?= h(lt('register')) ?></button>
        <a class="mw-btn" href="<?= linkTo('login') ?>"><?= h(lt('register_have_account')) ?></a>
    </div>
    </fieldset>
</form>

<script>
var cwRegI18n = <?= json_encode($cwRegI18n, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
(function () {
  var form = document.getElementById('cw-register-form');
  if (!form) { return; }
  var weak = <?= json_encode(cwWeakPasswordList(), JSON_UNESCAPED_UNICODE) ?>;
  var seqs = ['abcdefghijklmnopqrstuvwxyz','0123456789','qwertyuiop','asdfghjkl','zxcvbnm'];

  function identityHit(low, norm, u, e) {
    var toks = [];
    if (u && u.length >= 3) { toks.push(u.toLowerCase()); }
    if (e) {
      var local = e.toLowerCase().split('@')[0];
      if (local.length >= 3) { toks.push(local); }
      toks.push(e.toLowerCase());
    }
    for (var t = 0; t < toks.length; t++) {
      if (toks[t] && (low.indexOf(toks[t]) >= 0 || norm.indexOf(toks[t]) >= 0)) { return true; }
    }
    return false;
  }

  function score(v, u, e) {
    var len = v.length;
    if (!len) { return 0; }
    var c = 0;
    if (/[a-z]/.test(v)) { c++; }
    if (/[A-Z]/.test(v)) { c++; }
    if (/[0-9]/.test(v)) { c++; }
    if (/[^A-Za-z0-9]/.test(v)) { c++; }
    var unique = new Set(v.split('')).size;
    var special = (v.match(/[^A-Za-z0-9]/g) || []).length;
    var sc = Math.min(40, Math.round(len * 2.6)) + c * 8
      + Math.min(12, Math.round((unique / len) * 12)) + Math.min(10, special * 4);
    var low = v.toLowerCase();
    var norm = low.replace(/0/g,'o').replace(/1/g,'i').replace(/3/g,'e').replace(/4/g,'a').replace(/5/g,'s').replace(/@/g,'a').replace(/\$/g,'s');
    for (var i = 0; i < weak.length; i++) {
      if (low === weak[i] || norm === weak[i] || (weak[i].length >= 5 && (low.indexOf(weak[i]) >= 0 || norm.indexOf(weak[i]) >= 0))) { sc -= 40; break; }
    }
    if (/(?:19|20)\d{2}/.test(v)) { sc -= 15; }
    if (/(.{2,4})\1{2,}/.test(v)) { sc -= 20; }
    for (var s = 0; s < seqs.length; s++) {
      for (var j = 0; j + 3 <= seqs[s].length; j++) {
        var tri = seqs[s].slice(j, j + 3);
        if (low.indexOf(tri) >= 0 || low.indexOf(tri.split('').reverse().join('')) >= 0) { sc -= 25; s = seqs.length; break; }
      }
    }
    if (identityHit(low, norm, u, e)) { sc -= 30; }
    if (unique < 8) { sc -= 25; }
    return Math.max(0, Math.min(100, sc));
  }

  function policy(v, u, e) {
    if (v.length < 14) { return cwRegI18n.pwMin; }
    var c = 0;
    if (/[a-z]/.test(v)) { c++; }
    if (/[A-Z]/.test(v)) { c++; }
    if (/[0-9]/.test(v)) { c++; }
    if (/[^A-Za-z0-9]/.test(v)) { c++; }
    if (c < 4) { return cwRegI18n.pwClasses; }
    if (/(.)\1{2,}/.test(v)) { return cwRegI18n.pwRepeat; }
    var low = v.toLowerCase();
    var norm = low.replace(/0/g,'o').replace(/1/g,'i').replace(/3/g,'e').replace(/4/g,'a').replace(/5/g,'s').replace(/@/g,'a').replace(/\$/g,'s');
    for (var i = 0; i < weak.length; i++) {
      if (low === weak[i] || norm === weak[i] || (weak[i].length >= 5 && (low.indexOf(weak[i]) >= 0 || norm.indexOf(weak[i]) >= 0))) {
        return cwRegI18n.pwWeak.replace('%s', weak[i]);
      }
    }
    for (var s = 0; s < seqs.length; s++) {
      for (var j = 0; j + 3 <= seqs[s].length; j++) {
        var tri = seqs[s].slice(j, j + 3);
        if (low.indexOf(tri) >= 0 || low.indexOf(tri.split('').reverse().join('')) >= 0) {
          return cwRegI18n.pwSequence.replace('%s', tri);
        }
      }
    }
    if (/(?:19|20)\d{2}/.test(v)) { return cwRegI18n.pwYear; }
    if (/(.{2,4})\1{2,}/.test(v)) { return cwRegI18n.pwPattern; }
    if (identityHit(low, norm, u, e)) { return cwRegI18n.pwIdentity; }
    if (new Set(v.split('')).size < 8) { return cwRegI18n.pwUnique; }
    var sc = score(v, u, e);
    if (sc < 80) { return cwRegI18n.pwScore.replace('%s', sc); }
    return '';
  }

  function formError() {
    var u = (form.querySelector('[name=username]') || {}).value || '';
    var e = (form.querySelector('[name=email]') || {}).value || '';
    var p = (form.querySelector('[name=password]') || {}).value || '';
    var p2 = (form.querySelector('[name=password2]') || {}).value || '';
    var s = (form.querySelector('[name=pw2]') || {}).value || '';
    var s2 = (form.querySelector('[name=pw2_2]') || {}).value || '';
    var err = policy(p, u, e);
    if (!err) { err = policy(s, u, e); }
    if (!err && p !== p2) { err = cwRegI18n.pwMainMismatch; }
    if (!err && s !== s2) { err = cwRegI18n.pw2Mismatch; }
    if (!err && p === s) { err = cwRegI18n.pw2Same; }
    return err;
  }

  var bar = document.getElementById('cw-pw-bar');
  var label = document.getElementById('cw-pw-score');
  function paintScore() {
    if (!bar || !label) { return; }
    var u = (form.querySelector('[name=username]') || {}).value || '';
    var e = (form.querySelector('[name=email]') || {}).value || '';
    var v = (form.querySelector('[name=password]') || {}).value || '';
    var sc = score(v, u, e);
    var err = v ? policy(v, u, e) : '';
    bar.style.width = sc + '%';
    bar.style.background = (sc >= 80 && !err) ? '#1a7f37' : (sc >= 60 ? '#b7791f' : '#c0392b');
    label.textContent = cwRegI18n.scoreLabel.replace('%s', sc) + (v ? (err ? cwRegI18n.scoreFail : cwRegI18n.scorePass) : cwRegI18n.scoreMin);
  }
  ['password', 'username', 'email'].forEach(function (n) {
    var el = form.querySelector('[name=' + n + ']');
    if (el) { el.addEventListener('input', paintScore); }
  });
  paintScore();
  function showError(err) {
    if (typeof cwAlert === 'function') { cwAlert(err, cwRegI18n.strengthTitle); }
    else { alert(err); }
  }

  var btn = form.querySelector('button[type=submit]');
  if (btn) {
    btn.addEventListener('click', function (ev) {
      var err = formError();
      if (!err) { return; }
      ev.preventDefault();
      ev.stopImmediatePropagation();
      showError(err);
    }, true);
  }
  form.addEventListener('submit', function (ev) {
    var err = formError();
    if (!err) { return; }
    ev.preventDefault();
    ev.stopImmediatePropagation();
    showError(err);
  }, true);
})();
</script>

<?php if (cwPasswordMode() === 'wasm') {
    echo cwClientSubmitScript('cw-register-form', 'username', [
        ['from' => 'password',  'to' => 'password',  'salt' => ':v1', 'strength' => true],
        ['from' => 'password2', 'to' => 'password2', 'salt' => ':v1', 'strength' => true],
        ['from' => 'pw2',       'to' => 'pw2',       'salt' => ':pw2', 'strength' => true],
        ['from' => 'pw2_2',     'to' => 'pw2_2',     'salt' => ':pw2', 'strength' => true],
    ]);
} ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
