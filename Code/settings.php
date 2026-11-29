<?php
global $cfg, $prefs;

$GLOBALS['pageTitle'] = '参数设置';
$GLOBALS['cwExtraCss'] = ['resources/css/form-init.css?v=20261125c'];

$user    = (string)($_SESSION['user'] ?? '');
if ($user === '') {
    requireLogin();
}
$tabDefs = [
    'profile'    => '用户资料',
    'appearance' => '外观',
    'editing'    => '编辑',
    'rc'         => '最近更改',
    'search'     => '搜索',
    'misc'       => '杂项',
    'security'   => '安全',
    'protect'    => '编辑保护',
];

if ($user === '' || !can('prefs')) { unset($tabDefs['protect']); }
$section = (string)($_GET['section'] ?? 'profile');
if (!isset($tabDefs[$section])) { $section = 'profile'; }
$showRecovery = [];
$totpSetup = '';
$totpError = '';
$totpRow = [];
$allUsersNow = cwReadJson(CODEX_ROOT . '/Data/Users/users.json');
$totpRow = (array)($allUsersNow[$user] ?? []);
$totpEnabled = !empty($totpRow['totp']);
if ($section === 'security' && (string)($_GET['recovery'] ?? '') === 'show') {
    $showRecovery = cwRecoveryGet($user);
}
if ($section === 'security') {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

$sectionFields = [
    'profile'    => ['realname', 'nickname', 'language', 'bio'],
    'appearance' => ['theme', 'width', 'fontsize', 'thumbsize'],
    'editing'    => ['editor', 'watchauto', 'edithelp'],
    'rc'         => ['rcdays', 'rclimit', 'rchidemion'],
    'search'     => ['searchlimit', 'searchhl'],
    'misc'       => ['datefmt'],
    'security'   => ['hw_policy'],
];

$checkboxes = ['watchauto', 'edithelp', 'rchidemion', 'searchhl'];
$saved = false;
$recoveryError = '';
$renameError = '';
$renamedFrom = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save' && $user !== '') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit('会话已过期（CSRF 校验失败），请刷新页面后重试。');
    }
    $postSection = (string)($_POST['section'] ?? 'profile');
    if (!isset($tabDefs[$postSection])) { $postSection = 'profile'; }
    if ($postSection === 'security' && !empty($_POST['recovery_new'])) {
        $rp = (string)($_POST['recovery_pass'] ?? '');
        $__all = cwReadJson(CODEX_ROOT . '/Data/Users/users.json');
        $rowNow = (array)($__all[$user] ?? []);
        if ($rp === '' || (!cwVerifyPassword($user, $rp, $rowNow) && !cwVerifySecond($rp, $rowNow))) {
            $recoveryError = '生成新的备用码需要输入当前主密码或二级密码。';
        } else {
            $showRecovery = cwRecoveryGenerate($user);
            if (!$showRecovery) { $recoveryError = '备用码写入失败，请稍后再试。'; }
            else { $saved = true; }
        }
    }
    if ($postSection === 'security' && !empty($_POST['totp_start'])) {
        $all = cwReadJson(CODEX_ROOT . '/Data/Users/users.json');
        $row = (array)($all[$user] ?? []);
        if (!empty($row['totp'])) {
            $totpError = 'TOTP 已经启用。要重新绑定请先关闭再启用。';
        } else {
            $pending = (string)($row['totp_pending'] ?? '');
            $pendingAt = (int)($row['totp_pending_at'] ?? 0);
            if ($pending === '' || time() - $pendingAt > 900) {
                $pending = cwTotpSecret();
                cwJsonTransaction(CODEX_ROOT . '/Data/Users/users.json', function (array $u) use ($user, $pending) {
                    if (!isset($u[$user])) { return $u; }
                    $u[$user]['totp_pending'] = $pending;
                    $u[$user]['totp_pending_at'] = time();
                    return $u;
                });
                codexLog('security', '生成TOTP绑定二维码', $user);
            }
            $totpSetup = $pending;
        }
    }
    if ($postSection === 'security' && !empty($_POST['totp_enable'])) {
        $all = cwReadJson(CODEX_ROOT . '/Data/Users/users.json');
        $row = (array)($all[$user] ?? []);
        $pending = (string)($row['totp_pending'] ?? '');
        $pass = (string)($_POST['totp_pass'] ?? '');
        $code = trim((string)($_POST['totp_code'] ?? ''));
        if (!empty($row['totp'])) {
            $totpError = 'TOTP 已经启用。';
        } elseif ($pass === '' || (!cwVerifyPassword($user, $pass, $row) && !cwVerifySecond($pass, $row))) {
            $totpError = '启用 TOTP 需要输入当前主密码或二级密码。';
            $totpSetup = $pending;
        } elseif ($pending === '' || !cwTotpVerify($pending, $code)) {
            $totpError = '动态码不正确，请用验证器重新扫一次或等下一组 6 位码。';
            $totpSetup = $pending;
        } else {
            cwJsonTransaction(CODEX_ROOT . '/Data/Users/users.json', function (array $u) use ($user, $pending) {
                if (!isset($u[$user])) { return $u; }
                $u[$user]['totp'] = $pending;
                unset($u[$user]['totp_pending'], $u[$user]['totp_pending_at']);
                return $u;
            });
            if (!cwRecoveryHas($user)) { cwRecoveryGenerate($user); }
            cwRememberRevoke();
            $totpEnabled = true;
            $saved = true;
            codexLog('security', 'TOTP已启用', $user);
        }
    }
    if ($postSection === 'security' && !empty($_POST['totp_disable'])) {
        $all = cwReadJson(CODEX_ROOT . '/Data/Users/users.json');
        $row = (array)($all[$user] ?? []);
        $pass = (string)($_POST['totp_pass'] ?? '');
        if ($pass === '' || (!cwVerifyPassword($user, $pass, $row) && !cwVerifySecond($pass, $row))) {
            $totpError = '关闭 TOTP 需要输入当前主密码或二级密码。';
        } else {
            cwJsonTransaction(CODEX_ROOT . '/Data/Users/users.json', function (array $u) use ($user) {
                if (!isset($u[$user])) { return $u; }
                unset($u[$user]['totp'], $u[$user]['totp_pending'], $u[$user]['totp_pending_at']);
                return $u;
            });
            $totpEnabled = false;
            $saved = true;
            codexLog('security', 'TOTP已关闭', $user);
        }
    }
    if ($postSection === 'protect') {
        if (userGroup() !== 'sysop') {
            http_response_code(403);
            exit('只有管理员能撤销保护规则。');
        }
        if (isset($_POST['protect_undo'])) {
            [$ok, $msg] = protectRulesUndoLast();
            header('Location: ?r=settings&section=protect&' . ($ok ? 'undo=1' : 'undoerr=' . rawurlencode($msg)));
            exit;
        }
        header('Location: ?r=settings&section=protect&readonly=1');
        exit;
    }
    if ($postSection === 'profile') {
        $newName = trim((string)($_POST['new_username'] ?? ''));
        if ($newName !== '' && $newName !== $user) {
            $issues = cwValidateUsername($newName);
            $allUsers = codexUsers();
            if ($issues !== []) {
                $renameError = $issues[0]['message'] ?? '用户名不合法';
            } elseif (isset($allUsers[$newName])) {
                $renameError = '用户名已被占用：' . $newName;
            } else {
                $oldName = $user;
                $usersFile = CODEX_ROOT . '/Data/Users/users.json';
                $ok = cwJsonTransaction($usersFile, function (array $u) use ($oldName, $newName) {
                    if (!isset($u[$oldName])) { return $u; }
                    $u[$newName] = $u[$oldName];
                    unset($u[$oldName]);
                    return $u;
                });
                if (!$ok) {
                    $renameError = '用户名写入失败，请稍后再试。';
                } else {
                    $oldPref = prefsFile($oldName);
                    $newPref = prefsFile($newName);
                    if (cwJsonStoreExists($oldPref) && $oldPref !== $newPref) { cwJsonStoreMove($oldPref, $newPref); }
                    $oldDev = CODEX_ROOT . '/Data/Users/Devices/' . md5($oldName) . '.json';
                    $newDev = CODEX_ROOT . '/Data/Users/Devices/' . md5($newName) . '.json';
                    if (cwJsonStoreExists($oldDev) && $oldDev !== $newDev) { cwJsonStoreMove($oldDev, $newDev); }
                    $_SESSION['user'] = $newName;
                    $user = $newName;
                    $GLOBALS['users'] = codexUsers(true);
                    codexLog('security', '用户名修改', $oldName . ' → ' . $newName);
                    $renamedFrom = $oldName;
                }
            }
        }
    }
    $in = prefsLoad($user);
    foreach ($sectionFields[$postSection] as $f) {
        $in[$f] = $_POST[$f] ?? (in_array($f, $checkboxes, true) ? 0 : $in[$f]);
    }
    $prefs = $renameError === '' ? prefsSave($user, $in) : prefsLoad($user);
    if (in_array('language', $sectionFields[$postSection], true)) {
        $_SESSION['lang'] = $prefs['language'];
    }
    $GLOBALS['prefs'] = $prefs;
    $section = $postSection;
    $saved = ($renameError === '');
}

$p = $prefs;

function settingsTabUrl(string $section): string
{
    return '?r=settings&section=' . rawurlencode($section);
}
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">参数设置</div>

<?php if ($user === ''): ?>
<div class="mw-page-sub"><span>参数设置只对已登录用户开放</span></div>
<div class="mw-notice" style="border-left-color:#c0392b;">
    <div>您必须登录后才能修改参数设置，当前以匿名身份浏览。</div>
</div>
<div style="margin-top:16px;">
    <a class="mw-btn mw-btn-primary" href="<?= linkTo('login') ?>">登录</a>
    <a class="mw-btn" href="<?= linkTo('register') ?>">注册账号</a>
</div>
<?php require CODEX_ROOT . '/Skins/default/footer.php'; return; ?>
<?php endif; ?>

<div class="mw-page-sub">
    <span>已登录：<?= h($user) ?></span>
    <span>·</span>
    <span>设置保存在服务器，换设备登录后依然生效</span>
</div>

<div class="mw-page-tabs">
    <?php foreach ($tabDefs as $id => $label): ?>
        <a class="mw-page-tab<?= $id === $section ? ' is-active' : '' ?>" href="<?= settingsTabUrl($id) ?>"><?= h($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($saved): ?>
<div class="mw-notice" style="border-left-color:#14866d;"><div>您的参数设置已保存。</div></div>
<?php endif; ?>
<?php if (isset($_GET['undo'])): ?>
<div class="mw-notice" style="border-left-color:#14866d;"><div>已撤销最近一次新增的保护规则。</div></div>
<?php endif; ?>
<?php if (isset($_GET['undoerr'])): ?>
<div class="mw-notice mw-notice-err"><div><?= h((string)$_GET['undoerr']) ?></div></div>
<?php endif; ?>
<?php if (isset($_GET['readonly'])): ?>
<div class="mw-notice mw-notice-warning"><div>保护规则只能通过命令行脚本修改，网页不再提供编辑框。</div></div>
<?php endif; ?>
<?php if ($renamedFrom !== ''): ?>
<div class="mw-notice" style="border-left-color:#14866d;"><div>用户名已从 <strong><?= h($renamedFrom) ?></strong> 改为 <strong><?= h($user) ?></strong>，偏好设置和设备记录已迁移。</div></div>
<?php endif; ?>
<?php if ($recoveryError !== ''): ?>
<div class="mw-notice mw-notice-err"><div><?= h($recoveryError) ?></div></div>
<?php endif; ?>
<?php if ($totpError !== ''): ?>
<div class="mw-notice mw-notice-err"><div><?= h($totpError) ?></div></div>
<?php endif; ?>
<?php if ($renameError !== ''): ?>
<div class="mw-notice mw-notice-err"><div><?= h($renameError) ?></div></div>
<?php endif; ?>

<form method="post" action="<?= settingsTabUrl($section) ?>" class="cw-form-init">
<input type="hidden" name="action" value="save">
<input type="hidden" name="section" value="<?= h($section) ?>">
<?= csrfField() ?>

<?php if ($section === 'protect'): ?>
<h2 style="font-size:17px;margin:10px 0 6px;">保护规则（只读）</h2>
<div class="mw-page-sub" style="margin-bottom:10px;">
    <span>页面保护分级：全保护只有管理员能改，半保护仅登录用户能改</span>
</div>
<?php if (userGroup() !== 'sysop'): ?>
    <div class="mw-notice mw-notice-warning"><div>只有管理员（sysop）可以查看这组规则。</div></div>
<?php else: ?>
<div class="mw-notice" style="border-left-color:#36c;"><div>
    规则只能通过服务器命令行脚本修改，网页编辑框已经关掉。<br>
    只允许新增，网页和脚本都没有“删除”命令；要删掉刚加的一条，只能按撤销或跑 <code>undo</code>。
</div></div>
<table class="mw-form-table">
    <tbody>
        <tr>
            <th>命令行新增</th>
            <td>
<pre class="mw-code">php tools/protect-rules.php add --level=full --pattern=页面名 --confirm
php tools/protect-rules.php add --level=semi --pattern=模板:* --confirm</pre>
                <p class="mw-hint">
                    <code>full</code>：只有管理员能编辑；<code>semi</code>：登录用户可编辑。<br>
                    <code>*</code> 放末尾表示前缀匹配，放开头表示后缀匹配；同一词条命中多条时取最严格的一条。
                </p>
            </td>
        </tr>
        <tr>
            <th>当前生效</th>
            <td>
                <p class="mw-hint">
                <?php $__rules = protectRules(); foreach ($__rules as $r): ?>
                    <code><?= h((string)($r['pattern'] ?? '')) ?></code> → <?= h(protectLevelLabel((string)($r['level'] ?? 'none'))) ?><br>
                <?php endforeach; ?>
                <?php if (!$__rules): ?><span>没有规则，全站词条只要登录就能编辑。</span><?php endif; ?>
                </p>
            </td>
        </tr>
        <tr>
            <th>撤销</th>
            <td>
                <button type="submit" class="mw-btn" name="protect_undo" value="1"<?= protectRulesCanUndo() ? '' : ' disabled' ?>>撤销上一条新增</button>
                <p class="mw-hint">只撤销最近一次通过命令行新增的规则；默认规则和更早的规则不会被这个按钮删掉。命令行等价于 <code>php tools/protect-rules.php undo --confirm</code>。</p>
            </td>
        </tr>
        <tr>
            <th>说明</th>
            <td>
                <p class="mw-hint">
                    受保护的词条，无权用户在「编辑」位置看到的是「查看源代码」，能读不能写。<br>
                    这组规则只约束词条编辑动作，不改变用户组本身；升组用 <code>php tools/grant.php</code>。
                </p>
            </td>
        </tr>
    </tbody>
</table>
<?php endif; ?>

<?php elseif ($section === 'security'): ?>
<h2 style="font-size:17px;margin:10px 0 6px;">安全</h2>
<div class="mw-page-sub" style="margin-bottom:8px;"><span>只影响你自己的账号，不动站点全局策略</span></div>
<table class="mw-form-table">
    <tbody>
        <tr>
            <th>密码状态</th>
            <td>
                <p class="mw-hint">
                    主密码：已设置 · 二级密码：<?= !empty($GLOBALS['users'][$user]['pw2']) ? '已设置（忘记主密码时可直接用它登录）' : '未设置' ?><br>
                    修改入口在 <a href="<?= h(linkTo('account')) ?>">账号安全</a>。
                </p>
            </td>
        </tr>
        <tr>
            <th>二级验证 TOTP</th>
            <td>
                <?php if ($totpEnabled): ?>
                    <p class="mw-hint">已启用。登录时先输密码，再输验证器里的 6 位动态码；也可以用备用码。</p>
                    <div class="mw-field" style="max-width:320px">
                        <label for="totp_pass_off">当前主密码或二级密码</label>
                        <input class="mw-input" id="totp_pass_off" name="totp_pass" type="password" autocomplete="off">
                    </div>
                    <button type="submit" class="mw-btn" name="totp_disable" value="1">关闭 TOTP</button>
                <?php else: ?>
                    <p class="mw-hint">未启用。开启后，任何账号（包括普通用户）登录都要再输一次动态码。</p>
                    <?php if ($totpSetup !== ''): ?>
                        <?php $totpUri = cwTotpUri($totpSetup, $user); ?>
                        <div style="margin:10px 0 12px;padding:12px 14px;border:1px solid #14866d;border-radius:6px;background:#f0fbf7;max-width:380px">
                            <div style="font-size:12px;color:#0a6654;margin-bottom:8px">用验证器扫描这个二维码；二维码和密钥只显示这一次，离开页面即隐藏</div>
                            <div id="cw-totp-qr" data-uri="<?= h($totpUri) ?>" style="width:220px;height:220px;margin:0 auto;background:#fff"></div>
                            <p class="mw-hint" style="margin-top:8px">不要截图发给别人，不要上传到网盘或聊天群。服务器不会把这串密钥写进访问日志。</p>
                            <details style="margin-top:6px"><summary class="mw-hint">扫不了？手动输入密钥</summary><code style="user-select:all;word-break:break-all"><?= h(chunk_split($totpSetup, 4, ' ')) ?></code></details>
                            <p class="mw-hint" style="margin-top:8px">没装验证器：<a href="https://apps.apple.com/cn/app/microsoft-authenticator/id983156458" target="_blank" rel="noopener noreferrer">iPhone 国区 App Store</a> · <a href="https://github.com/beemdevelopment/Aegis/releases/latest" target="_blank" rel="noopener noreferrer">安卓直装 APK（Aegis，开源）</a>。都不经过 Google Play。</p>
                            <div class="mw-field" style="margin-top:8px">
                                <label for="totp_code">验证器里的 6 位动态码</label>
                                <input class="mw-input" id="totp_code" name="totp_code" type="text" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" autocomplete="one-time-code" placeholder="000000">
                            </div>
                            <div class="mw-field">
                                <label for="totp_pass">当前主密码或二级密码</label>
                                <input class="mw-input" id="totp_pass" name="totp_pass" type="password" autocomplete="off">
                            </div>
                            <button type="submit" class="mw-btn mw-btn-primary" name="totp_enable" value="1">确认启用</button>
                        </div>
                    <?php else: ?>
                        <button type="submit" class="mw-btn" name="totp_start" value="1">启用 TOTP（显示二维码）</button>
                    <?php endif; ?>
                <?php endif; ?>
            </td>
        </tr>
        <tr>
            <th>备用码</th>
            <td>
                <?php if ($showRecovery): ?>
                    <div style="margin:6px 0 10px;padding:12px 14px;border:1px solid #14866d;border-radius:6px;background:#f0fbf7">
                        <div style="font-size:12px;color:#0a6654;margin-bottom:8px">备用码（离开本页后隐藏，每码只能用一次）</div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;max-width:340px">
                            <?php foreach ($showRecovery as $__rc): ?>
                                <code style="font-size:20px;letter-spacing:2px;user-select:all;padding:6px 8px;background:#fff;border-radius:4px;text-align:center"><?= h($__rc) ?></code>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <p class="mw-hint">忘记密码时在登录页点「备用码登录」，输入账号和任意一个 6 位码。用过的那一个会自动替换成新的一个，始终保持 4 个。</p>
                <?php elseif (cwRecoveryHas($user)): ?>
                    <p class="mw-hint">备用码已设置，默认隐藏。点下面的按钮才会显示；离开本页后再次隐藏。</p>
                    <a class="mw-btn" href="<?= h(linkTo('settings', ['section' => 'security', 'recovery' => 'show'])) ?>">查看备用码</a>
                <?php else: ?>
                    <p class="mw-hint">还没有备用码。输入当前密码后点「生成新的备用码」，会一次生成 4 个 6 位码。</p>
                <?php endif; ?>
                <div class="mw-field" style="max-width:320px;margin-top:10px">
                    <label for="recovery_pass">当前主密码或二级密码</label>
                    <input class="mw-input" id="recovery_pass" name="recovery_pass" type="password" autocomplete="off">
                    <div class="mw-hint">生成或更换备用码必须验证密码；只查看不需要密码。</div>
                </div>
                <div style="margin-top:10px">
                    <button type="submit" class="mw-btn" name="recovery_new" value="1">生成新的备用码</button>
                </div>
            </td>
        </tr>
    </tbody>
</table>

<?php elseif ($section === 'profile'): ?>
<h2 style="font-size:17px;margin:10px 0 6px;">用户资料</h2>
<div class="mw-page-sub" style="margin-bottom:8px;"><span>这些信息与您的账号关联</span></div>
<table class="mw-form-table">
    <tbody>
        <tr>
            <th>当前用户名</th>
            <td><strong><?= h($user) ?></strong>
                <?php $__uid = cwUserUid($user); if ($__uid !== ''): ?><span class="cw-uid">UID <?= h($__uid) ?></span><?php endif; ?>
                <p class="mw-hint">修改后旧用户名立即释放，偏好设置和设备记录会一起迁移；UID 保持不变。</p></td>
        </tr>
        <tr>
            <th><label for="new_username">新用户名</label></th>
            <td><input class="mw-input" id="new_username" name="new_username" type="text" value="" maxlength="30" autocomplete="off" placeholder="留空则不修改">
                <p class="mw-hint">2–30 个字符，可用中文、字母、数字、下划线、连字符、点；不能与现有账号重名。</p></td>
        </tr>
        <tr>
            <th><label for="realname">真实姓名</label></th>
            <td><input class="mw-input" id="realname" name="realname" type="text" value="<?= h($p['realname']) ?>" maxlength="60">
                <p class="mw-hint">可选。填写后作为编辑署名显示，不填则使用用户名。</p></td>
        </tr>
        <tr>
            <th><label for="bio">个人简介</label></th>
            <td>
                <textarea class="mw-textarea" id="bio" name="bio" rows="5" maxlength="1200" placeholder="介绍一下自己，会显示在你的用户主页上"><?= h((string)($p['bio'] ?? '')) ?></textarea>
                <p class="mw-hint">最多 1200 字，显示在你的用户主页上。</p>
            </td>
        </tr>
        <tr>
            <th><label for="nickname">昵称 / 签名</label></th>
            <td><input class="mw-input" id="nickname" name="nickname" type="text" value="<?= h($p['nickname']) ?>" maxlength="60">
                <p class="mw-hint">签名时显示的名称，留空则用用户名。</p></td>
        </tr>
        <tr>
            <th><label for="cw-account-lang-btn">界面语言</label></th>
            <td>
                <?php
                $curPrefLang = (string)($p['language'] ?? 'zh-hans');
                $curPrefInfo = $GLOBALS['langs'][$curPrefLang] ?? null;
                $curPrefNative = is_array($curPrefInfo) ? (string)($curPrefInfo['native'] ?? $curPrefLang) : $curPrefLang;
                ?>
                <input type="hidden" name="language" id="cw-account-language" value="<?= h($curPrefLang) ?>">
                <button type="button" class="mw-lang-btn cw-lang-field-btn" id="cw-account-lang-btn"
                        data-cw-lang-trigger="account" data-cw-lang-apply="account"
                        aria-haspopup="dialog" aria-expanded="false" aria-controls="cw-lang-modal">
                    <span class="mw-lang-btn-mark" aria-hidden="true">文A</span>
                    <span class="mw-lang-btn-text" id="cw-account-lang-text"><?= h($curPrefNative) ?></span>
                    <svg class="mw-lang-btn-caret" viewBox="0 0 12 12" width="10" height="10" aria-hidden="true"><path d="M2 4l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>
                </button>
                <p class="mw-hint">和页头同一个语言面板，可搜索、按建议语言分组。选中后立即保存到本账号；共 <?= count($GLOBALS['langs'] ?? []) ?> 种可选。</p>
            </td>
        </tr>
    </tbody>
</table>

<?php elseif ($section === 'appearance'): ?>
<h2 style="font-size:17px;margin:10px 0 6px;">外观</h2>
<div class="mw-page-sub" style="margin-bottom:8px;"><span>控制页面的显示方式</span></div>
<table class="mw-form-table">
    <tbody>
        <tr>
            <th>主题配色</th>
            <td>
                <?php foreach (['light' => '浅色', 'dark' => '深色', 'auto' => '跟随系统'] as $k => $v): ?>
                    <label style="display:block;margin:4px 0;font-weight:400;">
                        <input type="radio" name="theme" value="<?= $k ?>"<?= $p['theme'] === $k ? ' checked' : '' ?>> <?= h($v) ?>
                    </label>
                <?php endforeach; ?>
            </td>
        </tr>
        <tr>
            <th>正文宽度</th>
            <td>
                <?php foreach (['narrow' => '窄（864px）', 'standard' => '标准（960px）', 'wide' => '宽（充满窗口）'] as $k => $v): ?>
                    <label style="display:block;margin:4px 0;font-weight:400;">
                        <input type="radio" name="width" value="<?= $k ?>"<?= $p['width'] === $k ? ' checked' : '' ?>> <?= h($v) ?>
                    </label>
                <?php endforeach; ?>
            </td>
        </tr>
        <tr>
            <th>字号</th>
            <td>
                <?php foreach (['small' => '小（15px）', 'normal' => '标准（16px）', 'large' => '大（18px）'] as $k => $v): ?>
                    <label style="display:block;margin:4px 0;font-weight:400;">
                        <input type="radio" name="fontsize" value="<?= $k ?>"<?= $p['fontsize'] === $k ? ' checked' : '' ?>> <?= h($v) ?>
                    </label>
                <?php endforeach; ?>
            </td>
        </tr>
        <tr>
            <th><label for="thumbsize">缩略图尺寸</label></th>
            <td>
                <select class="mw-select" id="thumbsize" name="thumbsize">
                    <?php foreach ([120, 160, 220, 320] as $n): ?>
                        <option value="<?= $n ?>"<?= (int)$p['thumbsize'] === $n ? ' selected' : '' ?>><?= $n ?> px</option>
                    <?php endforeach; ?>
                </select>
                <p class="mw-hint">词条中 [[File:xxx]] 嵌入图片时的显示宽度上限。</p>
            </td>
        </tr>
    </tbody>
</table>

<?php elseif ($section === 'editing'): ?>
<h2 style="font-size:17px;margin:10px 0 6px;">编辑</h2>
<div class="mw-page-sub" style="margin-bottom:8px;"><span>控制编辑页面的行为</span></div>
<table class="mw-form-table">
    <tbody>
        <tr>
            <th>默认编辑器</th>
            <td>
                <label style="display:block;margin:4px 0;font-weight:400;">
                    <input type="radio" name="editor" value="wikitext"<?= $p['editor'] === 'wikitext' ? ' checked' : '' ?>> 纯 wikitext 文本框
                </label>
                <label style="display:block;margin:4px 0;font-weight:400;">
                    <input type="radio" name="editor" value="toolbar"<?= $p['editor'] === 'toolbar' ? ' checked' : '' ?>> 带快捷工具栏（粗体 / 标题 / 链接 / 文件）
                </label>
            </td>
        </tr>
        <tr>
            <th>监视</th>
            <td>
                <label style="display:inline-flex;align-items:center;gap:6px;font-weight:400;">
                    <input type="checkbox" name="watchauto" value="1"<?= $p['watchauto'] ? ' checked' : '' ?>> 自动监视我编辑过的页面
                </label>
            </td>
        </tr>
        <tr>
            <th>编辑帮助</th>
            <td>
                <label style="display:inline-flex;align-items:center;gap:6px;font-weight:400;">
                    <input type="checkbox" name="edithelp" value="1"<?= $p['edithelp'] ? ' checked' : '' ?>> 在编辑页显示语法提示
                </label>
            </td>
        </tr>
    </tbody>
</table>

<?php elseif ($section === 'rc'): ?>
<h2 style="font-size:17px;margin:10px 0 6px;">最近更改</h2>
<div class="mw-page-sub" style="margin-bottom:8px;"><span>控制「近期变更」页面的显示范围</span></div>
<table class="mw-form-table">
    <tbody>
        <tr>
            <th><label for="rcdays">显示天数</label></th>
            <td><input class="mw-input" id="rcdays" name="rcdays" type="number" min="1" max="90" value="<?= (int)$p['rcdays'] ?>" style="max-width:110px;">
                <p class="mw-hint">只显示最近这么多天内的更改（1–90）。</p></td>
        </tr>
        <tr>
            <th><label for="rclimit">显示条数</label></th>
            <td><input class="mw-input" id="rclimit" name="rclimit" type="number" min="5" max="500" value="<?= (int)$p['rclimit'] ?>" style="max-width:110px;">
                <p class="mw-hint">列表最多显示多少条（5–500）。</p></td>
        </tr>
        <tr>
            <th>小编辑</th>
            <td>
                <label style="display:inline-flex;align-items:center;gap:6px;font-weight:400;">
                    <input type="checkbox" name="rchidemion" value="1"<?= $p['rchidemion'] ? ' checked' : '' ?>> 隐藏小编辑
                </label>
            </td>
        </tr>
    </tbody>
</table>

<?php elseif ($section === 'search'): ?>
<h2 style="font-size:17px;margin:10px 0 6px;">搜索</h2>
<div class="mw-page-sub" style="margin-bottom:8px;"><span>搜索结果页的默认行为</span></div>
<table class="mw-form-table">
    <tbody>
        <tr>
            <th><label for="searchlimit">每页结果数</label></th>
            <td>
                <select class="mw-select" id="searchlimit" name="searchlimit">
                    <?php foreach ([10, 20, 50, 100] as $n): ?>
                        <option value="<?= $n ?>"<?= (int)$p['searchlimit'] === $n ? ' selected' : '' ?>><?= $n ?> 条</option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <tr>
            <th>关键词</th>
            <td>
                <label style="display:inline-flex;align-items:center;gap:6px;font-weight:400;">
                    <input type="checkbox" name="searchhl" value="1"<?= $p['searchhl'] ? ' checked' : '' ?>> 在结果摘要中高亮关键词
                </label>
            </td>
        </tr>
    </tbody>
</table>

<?php else: ?>
<h2 style="font-size:17px;margin:10px 0 6px;">杂项</h2>
<div class="mw-page-sub" style="margin-bottom:8px;"><span>日期与时间显示</span></div>
<table class="mw-form-table">
    <tbody>
        <tr>
            <th>日期格式</th>
            <td>
                <label style="display:block;margin:4px 0;font-weight:400;">
                    <input type="radio" name="datefmt" value="ymd"<?= $p['datefmt'] === 'ymd' ? ' checked' : '' ?>> 2026-11-13
                </label>
                <label style="display:block;margin:4px 0;font-weight:400;">
                    <input type="radio" name="datefmt" value="cn"<?= $p['datefmt'] === 'cn' ? ' checked' : '' ?>> 2026年11月13日
                </label>
            </td>
        </tr>
        <tr>
            <th>时区</th>
            <td>Asia/Shanghai（UTC+8）
                <p class="mw-hint">本站固定使用服务器所在时区显示时间。</p></td>
        </tr>
    </tbody>
</table>
<?php endif; ?>

<div class="mw-btn-row" style="margin:22px 0 10px;">
    <?php if ($section !== 'protect'): ?>
    <button type="submit" class="mw-btn mw-btn-primary">保存参数设置</button>
    <?php endif; ?>
    <a class="mw-btn" href="<?= linkTo('user', ['name' => $user]) ?>">我的用户页</a>
</div>
</form>

<?php if ($totpSetup !== ''): ?>
<script src="resources/js/qrcode.min.js?v=20261126a"></script>
<script>
(function(){
    var box=document.getElementById('cw-totp-qr');
    if(!box || typeof QRCode==='undefined') return;
    new QRCode(box, {text: box.getAttribute('data-uri'), width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M});
    box.removeAttribute('title');
    box.title='';
})();
</script>
<?php endif; ?>
<script>
(function(){
    var form=document.querySelector('form.cw-form-init');
    if(!form) return;
    setTimeout(function(){
        form.classList.remove('cw-form-init');
        form.removeAttribute('aria-busy');
    },500);
})();
</script>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
