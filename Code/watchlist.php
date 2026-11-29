<?php
requirePerm('read');
if (!isLoggedIn()) { requireLogin(); }
$GLOBALS['pageTitle'] = '监视列表';

$me = (string)($_SESSION['user'] ?? '');
$pages = watchList($me);

$rows = [];
foreach ($pages as $p) {
    $m = watchMeta($p);
    $rows[] = ['page' => $p, 'rev' => $m['rev'], 'author' => $m['author'], 'summary' => $m['summary']];
}
usort($rows, fn($a, $b) => $b['rev'] <=> $a['rev']);

require CODEX_ROOT . '/Skins/default/header.php';
?>

<div class="mw-page-sub">
    <span>账号 <?= h($me) ?> 的监视清单</span>
    <span>·</span>
    <span>共 <?= count($rows) ?> 项</span>
    <span>·</span>
    <span>保存在你的监视列表里</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('watchlist')) ?>">监视列表</a>
    <a class="mw-page-tab" href="<?= h(linkTo('recent')) ?>">近期变更</a>
    <a class="mw-page-tab" href="<?= h(linkTo('contributions', ['user' => $me])) ?>">我的贡献</a>
</div>

<?php if (!$rows): ?>
    <div class="mw-notice">
        <div>
            还没有监视任何词条。打开任一词条，在标题下方的页签行点「监视」，它就会出现在这里。
        </div>
    </div>
<?php else: ?>
<div class="mw-table-wrap">
<table class="mw-table">
    <thead>
        <tr>
            <th style="width:38%">词条</th>
            <th style="width:26%">最近修订</th>
            <th style="width:22%">修订者</th>
            <th style="width:14%">操作</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td><a href="<?= h(linkTo('view', ['page' => $r['page']])) ?>"><?= h($r['page']) ?></a></td>
            <td>
                <?= $r['rev'] > 0 ? h(date('Y-m-d H:i', $r['rev'])) : '—' ?>
                <?php if ($r['summary'] !== ''): ?>
                <div class="mw-cell-note"><?= h($r['summary']) ?></div>
                <?php endif; ?>
            </td>
            <td><?= $r['author'] !== '' ? h($r['author']) : '—' ?></td>
            <td>
                <a href="<?= h(linkTo('history', ['page' => $r['page']])) ?>">历史</a>
                ·
                <a href="<?= h(linkTo('diff', ['page' => $r['page'], 'from' => (string)$r['rev'], 'to' => 'cur'])) ?>">对比</a>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
