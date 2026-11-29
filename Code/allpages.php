<?php
global $cfg, $driver;

$GLOBALS['pageTitle'] = '所有页面';

$prefix = mb_strtoupper((string)($_GET['prefix'] ?? ''));
$cwPer = 100;
$cwTotal = method_exists($driver, 'countPages') ? (int)$driver->countPages($prefix) : 0;
$cwPages = max(1, (int)ceil($cwTotal / $cwPer));
$cwCur = max(1, min($cwPages, (int)($_GET['p'] ?? 1)));
$pages = $driver->listPagesChunk(($cwCur - 1) * $cwPer, $cwPer, $prefix);
usort($pages, fn($a, $b) => strcmp($a['title'], $b['title']));

$cwListKind = 'allpages';
if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
    $GLOBALS['hooks']->run('BeforePageList', [&$cwListKind, &$pages]);
}
$index = method_exists($driver, 'pageInitials') ? $driver->pageInitials() : [];
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">所有页面</div>
<div class="mw-page-sub">
    <span>共 <?= $cwTotal ?> 个词条</span>
    <span>·</span>
    <span>按标题首字归类</span>
    <span>·</span>
    <span><?= $prefix === '' ? '按名称排序' : '筛选首字 ' . h($prefix) ?></span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab" href="<?= linkTo('special') ?>"><?= h(t('special', '特殊页面')) ?></a>
    <a class="mw-page-tab is-active" href="<?= linkTo('allpages') ?>"><?= h(t('allpages', '所有页面')) ?></a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('recent') ?>"><?= h(t('recent', '近期变更')) ?></a>
</div>

<div class="mw-alpha">
    <a class="mw-alpha-item<?= $prefix === '' ? ' is-active' : '' ?>" href="<?= h(linkTo('allpages')) ?>">全部</a>
    <?php foreach (array_keys($index) as $ch): ?>
        <a class="mw-alpha-item<?= $prefix === $ch ? ' is-active' : '' ?>"
           href="<?= h(linkTo('allpages', ['prefix' => $ch])) ?>"><?= h($ch) ?></a>
    <?php endforeach; ?>
</div>

<table class="mw-table">
    <colgroup>
        <col style="width:44%">
        <col style="width:28%">
        <col style="width:14%">
        <col style="width:14%">
    </colgroup>
    <thead>
        <tr><th>词条名称</th><th><?= h(t('summary', '最后修改')) ?></th><th><?= h(t('size', '大小')) ?></th><th>操作</th></tr>
    </thead>
    <tbody>
    <?php foreach ($pages as $p): ?>
        <tr>
            <td><a href="<?= linkTo('view', ['page' => $p['title']]) ?>"><?= h($p['title']) ?></a></td>
            <td><?= fmtTime($p['time']) ?></td>
            <td><?= round($p['size'] / 1024, 1) ?> KB</td>
            <td><a href="<?= linkTo('history', ['page' => $p['title']]) ?>"><?= h(t('history', '历史')) ?></a> ·
                <a href="<?= linkTo('editloading', ['page' => $p['title']]) ?>"><?= h(t('edit', '编辑')) ?></a></td>
        </tr>
    <?php endforeach; ?>
    <?php if (empty($pages)): ?>
        <tr><td colspan="4" style="text-align:center"><?= h(t('no_pages', '还没有任何词条')) ?></td></tr>
    <?php endif; ?>
    </tbody>
</table>

<?php if ($cwPages > 1): ?>
<div class="mw-pager">
    <?php if ($cwCur > 1): ?><a class="mw-btn" href="<?= h(linkTo('allpages', ['prefix' => $prefix, 'p' => $cwCur - 1])) ?>">上一页</a><?php endif; ?>
    <span style="margin:0 10px;">第 <?= $cwCur ?> / <?= $cwPages ?> 页</span>
    <?php if ($cwCur < $cwPages): ?><a class="mw-btn" href="<?= h(linkTo('allpages', ['prefix' => $prefix, 'p' => $cwCur + 1])) ?>">下一页</a><?php endif; ?>
</div>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
