<?php
declare(strict_types=1);

require_once CODEX_ROOT . '/Code/moderation_lib.php';

function cwNoticesT(string $key, string $zh, string $en): string
{
    return t($key, cwUiUsesChinese() ? $zh : $en);
}

if (!isLoggedIn()) {
    requireLogin(linkTo('notices'));
}

$me = (string)($_SESSION['user'] ?? '');
$notice = '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit('无效的请求令牌');
    }
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'markread') {
        cwModMarkRead($me, trim((string)($_POST['id'] ?? '')));
        header('Location: ' . linkTo('notices'), true, 303);
        exit;
    }
    if ($do === 'markall') {
        cwModMarkRead($me);
        header('Location: ' . linkTo('notices', ['marked' => 'all']), true, 303);
        exit;
    }
    if ($do === 'setread') {
        cwModSetRead($me, trim((string)($_POST['id'] ?? '')), (int)($_POST['read'] ?? 0) === 1);
        header('Location: ' . linkTo('notices'), true, 303);
        exit;
    }
}

if (isset($_GET['marked']) && $_GET['marked'] === 'all') {
    $notice = cwNoticesT('mod_all_marked', '所有通知已标为已读。', 'All notifications marked as read.');
}

$rows = cwModNotifications($me);
$total = count($rows);
$limit = max(10, (int)($_GET['limit'] ?? 10));
$limit = min(max(10, $total), $limit);
$shown = array_slice($rows, 0, $limit);
$unread = cwModUnreadCount($me);

$GLOBALS['pageTitle'] = cwNoticesT('mod_notifications', '通知', 'Notifications');
require CODEX_ROOT . '/Skins/default/header.php';
?>
<div class="mw-page-title"><?= h(cwNoticesT('mod_notifications', '通知', 'Notifications')) ?></div>
<div class="mw-page-sub">
    <span><?= h(cwNoticesT('mod_notice_subtitle', '独立通知中心，与审核台分开。', 'Standalone notification centre, separate from moderation.')) ?></span>
    <span>·</span>
    <span><?= h($me) ?><?= $unread > 0 ? ' · ' . $unread . ' ' . h(cwNoticesT('mod_unread', '条未读', 'unread')) : '' ?></span>
</div>

<?php if ($notice !== ''): ?>
<div class="mw-notice mw-notice-success"><div><?= h($notice) ?></div></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
<div class="mw-notice mw-notice-warning"><div><?= h($error) ?></div></div>
<?php endif; ?>

<div class="cw-notice-toolbar">
    <form method="post" action="<?= h(linkTo('notices')) ?>">
        <?= csrfField() ?>
        <input type="hidden" name="do" value="markread">
        <input type="hidden" name="id" value="">
        <button class="mw-btn mw-btn-primary" type="submit"><?= h(cwNoticesT('mod_all_read', '全部已读', 'Mark all read')) ?></button>
    </form>
    <a class="mw-btn" href="<?= h(linkTo('moderation')) ?>"><?= h(cwNoticesT('mod_back_console', '返回审核台', 'Back to moderation')) ?></a>
</div>

<?php if ($shown === []): ?>
<p class="mw-empty"><?= h(cwNoticesT('mod_no_notifications', '还没有通知。', 'No notifications yet.')) ?></p>
<?php else: ?>
<div class="cw-mod-notifs">
    <?php foreach ($shown as $n): ?>
    <article class="cw-mod-notif<?= empty($n['read']) ? ' is-unread' : '' ?>">
        <div class="cw-mod-notif-head">
            <strong><?= h((string)($n['title'] ?? '')) ?></strong>
        </div>
        <p><?= h((string)($n['body'] ?? '')) ?></p>
        <div class="cw-notif-foot">
            <?php if (!empty($n['link'])): ?>
            <a class="mw-btn" href="<?= h((string)$n['link']) ?>"><?= h(cwNoticesT('mod_open', '查看', 'Open')) ?></a>
            <?php else: ?><span></span><?php endif; ?>
            <div class="cw-notif-right">
                <time class="cw-notif-time" datetime="<?= h(date('c', (int)($n['created'] ?? 0))) ?>"><?= h(fmtTime((int)($n['created'] ?? 0))) ?></time>
                <form method="post" action="<?= h(linkTo('notices')) ?>" class="cw-notif-read-form">
                    <?= csrfField() ?>
                    <input type="hidden" name="do" value="setread">
                    <input type="hidden" name="id" value="<?= h((string)($n['id'] ?? '')) ?>">
                    <input type="hidden" name="read" value="<?= empty($n['read']) ? '1' : '0' ?>">
                    <button class="cw-notif-read <?= empty($n['read']) ? 'is-unread' : 'is-read' ?>" type="submit" title="<?= h(cwNoticesT('mod_toggle_read', '点击切换已读/未读', 'Toggle read/unread')) ?>">
                        <?= h(empty($n['read']) ? cwNoticesT('mod_unread', '未读', 'Unread') : cwNoticesT('mod_read', '已读', 'Read')) ?>
                    </button>
                </form>
            </div>
        </div>
    </article>
    <?php endforeach; ?>
</div>
<?php if ($total > $limit): ?>
<p class="cw-mod-more"><a class="mw-btn" href="<?= h(linkTo('notices', ['limit' => min($total, $limit + 5)])) ?>"><?= h(cwNoticesT('mod_view_more_notifications', '查看更多通知', 'View more notifications')) ?></a></p>
<?php endif; ?>
<?php endif; ?>
<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
