<?php
require_once CODEX_ROOT . '/Code/validate.php';
require_once CODEX_ROOT . '/Code/prefs.php';
global $cfg, $driver;

$uidReq = trim((string)($_GET['uid'] ?? ''));
$target = '';
if ($uidReq !== '') {
    $uidRow = cwUidValid($uidReq) ? cwUserByUid($uidReq) : null;
    if ($uidRow === null) {
        http_response_code(404);
        $GLOBALS['pageTitle'] = '用户不存在';
        require CODEX_ROOT . '/Skins/default/header.php';
        echo '<div class="mw-page-title">用户不存在</div>'
           . '<div class="mw-notice mw-notice-warning"><div>没有这个 UID。</div></div>';
        require CODEX_ROOT . '/Skins/default/footer.php';
        exit;
    }
    $target = (string)$uidRow['name'];
} else {
    $target = trim((string)($_GET['u'] ?? ($_SESSION['user'] ?? '')));
}
if ($target === '') { $target = (string)($_SESSION['user'] ?? ''); }
if ($target === '') {
    requireLogin();
}

if (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}][A-Za-z0-9_\-\x{4e00}-\x{9fa5}]{0,31}$/u', $target)) {
    http_response_code(404);
    $GLOBALS['pageTitle'] = '用户不存在';
    require CODEX_ROOT . '/Skins/default/header.php';
    echo '<div class="mw-page-title">用户不存在</div>'
       . '<div class="mw-notice mw-notice-warning"><div>没有这个用户名。</div></div>';
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}
$isSelf = ($target === (string)($_SESSION['user'] ?? ''));


$disp = $cfg['wgUserProfileDisplay'] ?? [];
$show = static fn(string $k, bool $dflt = false): bool => (bool)($disp[$k] ?? $dflt);
$avatarOn = (bool)($cfg['wgAvatarEnabled'] ?? true) && $show('avatar', true);

$usersFile = CODEX_ROOT . '/Data/Users/users.json';
$users = cwReadJson($usersFile);
$info  = $users[$target] ?? null;

$prefs = prefsLoad($target);
$bio = trim((string)($prefs['bio'] ?? ''));


$edits = 0;
$histDir = CODEX_ROOT . '/Data/Revisions/history';
foreach (glob($histDir . '/*.meta.json') ?: [] as $mf) {
    $m = cwMetaReadFile($mf);
    if (($m['author'] ?? '') === $target) { $edits++; }
}
$created = (int)($info['created'] ?? 0);
$uid     = (string)($info['uid'] ?? '');
$group   = (string)($info['group'] ?? ($info ? 'user' : ''));

$GLOBALS['pageTitle'] = '用户：' . $target;


$avatarMsg = '';
if ($isSelf && $avatarOn && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'avatar') {
    if (!csrfCheck()) {
        $avatarMsg = '校验失败，请重试。';
    } elseif (empty($_FILES['avatar']['tmp_name'])) {
        $cl  = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        $lim = (string)ini_get('upload_max_filesize');
        $avatarMsg = $cl > 0
            ? '文件超过服务器上限（' . $lim . '），请先压缩再传。'
            : '没有收到文件。';
    } else {
        $avatarMsg = cwSaveAvatar($target, $_FILES['avatar']);
    }
}

require CODEX_ROOT . '/Skins/default/header.php';
?>
<div class="mw-page-title"><?= $show('profile', true) ? '用户：' . h($target) : h($target) ?></div>
<div class="mw-page-sub"><span><?= $info ? '已注册' : '未注册账号' ?><?= $group !== '' ? ' · ' . h(groupLabel($group)) : '' ?><?= $uid !== '' ? ' · UID ' . h($uid) : '' ?></span></div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(cwUserProfileUrl($target, $uid)) ?>">用户页</a>
    <?php if ($isSelf): ?>
    <a class="mw-page-tab" href="<?= h(linkTo('settings', ['section' => 'profile'])) ?>">参数设置</a>
    <?php endif; ?>
    <a class="mw-page-tab" href="<?= h(linkTo('contributions', ['u' => $target])) ?>">贡献</a>
    <a class="mw-page-tab" href="<?= h(linkTo('watchlist')) ?>">监视列表</a>
</div>

<div class="cw-profile">
    <?php if ($avatarOn): ?>
    <div class="cw-profile-avatar">
        <img src="<?= h(linkTo('avatar', ['u' => $target])) ?>" alt="<?= h($target) ?> 的头像" width="96" height="96">
        <?php if ($isSelf): ?>
        <form method="post" action="<?= h(linkTo('profile', ['u' => $target])) ?>" enctype="multipart/form-data" class="cw-avatar-form">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="avatar">
            <label class="cw-avatar-btn">更换头像
                <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp,image/gif" onchange="this.form.submit()">
            </label>
            <span class="cw-avatar-hint">PNG / JPG / WebP / GIF，2MB 以内；GIF 头像自动转为动态 WebP，保留动画并压到 200KB 以下</span>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="cw-profile-body">
        <?php if ($avatarMsg !== ''): ?>
        <div class="mw-notice mw-notice-warning"><div><?= h($avatarMsg) ?></div></div>
        <?php endif; ?>

        <?php if (isLoggedIn() && !$isSelf && $info): ?>
        <p class="cw-profile-report"><a class="mw-btn" href="<?= h(linkTo('moderation', ['action' => 'report', 'u' => $target])) ?>"><?= h(cwModText('mod_report_profile', '举报此用户', 'Report this user')) ?></a></p>
        <?php endif; ?>

        <?php if ($show('stats', true)): ?>
        <div class="cw-profile-stats">
            <div class="cw-stat"><b><?= $edits ?></b><span>编辑次数</span></div>
            <div class="cw-stat"><b><?= $created ? h(fmtTime($created)) : '—' ?></b><span>注册时间</span></div>
            <div class="cw-stat"><b><?= h($group !== '' ? groupLabel($group) : '—') ?></b><span>用户组</span></div>
        </div>
        <?php endif; ?>

        <?php if ($show('profile', true)): ?>
        <div class="cw-profile-bio">
            <?php
            $bio = $bio;
            if ($bio === '') {
                echo '<p class="mw-empty">这位用户还没有写个人简介。</p>';
            } else {
                echo '<p>' . nl2br(h($bio)) . '</p>';
            }
            ?>
            <?php if ($isSelf): ?>
            <a class="mw-btn" href="<?= h(linkTo('prefs', ['tab' => 'profile'])) ?>">编辑个人简介</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($isSelf): ?>
        <div class="mw-notice"><div>这是你的用户主页。别人访问 <code>?r=profile&amp;u=<?= h($target) ?></code> 会看到同一页。</div></div>
        <?php endif; ?>
    </div>
</div>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
