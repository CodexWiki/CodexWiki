<?php
global $cfg, $driver, $page;

$GLOBALS['pageTitle'] = '修订历史 - ' . $page;

$history = [];
foreach ($driver->revisionMeta($page) as $r) {
    $history[] = [
        'rev'     => $r['rev'],
        'time'    => $r['time'],
        'size'    => $r['size'],
        'stats'   => '',
        'summary' => (string)($r['summary'] ?? ''),
        'author'  => (string)($r['author'] ?? ''),
    ];
}

$currentTime = 0;
$currentSize = 0;
$currentAuthor = '';
foreach ($driver->listPages() as $lp) {
    if ($lp['title'] === $page) {
        $currentTime = $lp['time'];
        $currentSize = $lp['size'];
        $currentAuthor = (string)($lp['author'] ?? '');
        break;
    }
}
if ($currentTime === 0) { $currentTime = time(); }
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">修订历史：<?= h($page) ?></div>
<div class="mw-page-sub">
    <span>共 <?= count($history) + 1 ?> 个版本</span>
    <span>·</span>
    <span>按时间从新到旧排列</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab" href="<?= linkTo('view', ['page' => $page]) ?>">词条</a>
    <?php if (can('edit')): ?><a class="mw-page-tab" href="<?= linkTo('editloading', ['page' => $page]) ?>"><?= h(t('edit', '编辑')) ?></a><?php endif; ?>
    <a class="mw-page-tab is-active" href="<?= linkTo('history', ['page' => $page]) ?>"><?= h(t('history', '历史')) ?></a>
</div>

<div class="cw-table-scroll">
<table class="mw-table">
    <colgroup>
        <col style="width:16%">
        <col style="width:16%">
        <col style="width:22%">
        <col style="width:14%">
        <col style="width:32%">
    </colgroup>
    <thead>
        <tr>
            <th><?= h(t('history', '版本')) ?></th>
            <th><?= h(t('time', '时间')) ?></th>
            <th><?= h(t('author', '作者')) ?></th>
            <th><?= h(t('size', '大小')) ?></th>
            <th><?= h(t('summary', '说明')) ?></th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><strong>当前</strong></td>
            <td><?= fmtTime($currentTime) ?></td>
            <td><?= h($currentAuthor !== '' ? $currentAuthor : '匿名') ?></td>
            <td><?= round($currentSize / 1024, 1) ?> KB</td>
            <td>
                最新版本
                <a href="<?= linkTo('view', ['page' => $page]) ?>">查看</a>
                <a href="<?= h(linkTo('diff', ['page' => $page, 'from' => 'cur', 'to' => 'cur'])) ?>">对比</a>
            </td>
        </tr>
        <?php foreach ($history as $h): ?>
        <tr>
            <td>
                <a href="<?= linkTo('history', ['page' => $page, 'rev' => $h['rev']]) ?>">旧版本</a>
            </td>
            <td><?= fmtTime($h['time']) ?></td>
            <td><?= h(($h['author'] ?? '') !== '' ? $h['author'] : '匿名') ?></td>
            <td><?= round($h['size'] / 1024, 1) ?> KB</td>
            <td>
                <?= h($h['stats']) ?>
                <?php if (!empty($h['summary'])): ?>
                    <span class="mw-hist-summary" title="编辑摘要">· <?= h($h['summary']) ?></span>
                <?php endif; ?>
                <a href="<?= h(linkTo('diff', ['page' => $page, 'from' => (string)$h['rev'], 'to' => 'cur'])) ?>">对比当前</a>
                <a href="<?= h(linkTo('edit', ['page' => $page, 'rev' => (int)$h['rev']])) ?>"
                   title="载入这个历史版本的内容继续编辑，保存后生成新修订">回退到此版本</a>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($history)): ?>
        <tr>
            <td colspan="5" style="text-align:center;color:var(--text-muted)">暂无历史版本，这是首次修订。</td>
        </tr>
        <?php endif; ?>
    </tbody>
</table>
</div>

<div class="mw-page-foot">
    <span>旧版本自动归档为独立 .g 文件，文件名格式：词条名.时间戳.g</span>
</div>

<?php cwHook('OnHistoryRender', []); require CODEX_ROOT . '/Skins/default/footer.php'; ?>
