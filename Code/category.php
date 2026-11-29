<?php
global $cfg, $driver;

$catName = trim((string)($_GET['name'] ?? ''));
$GLOBALS['pageTitle'] = $catName === '' ? '分类列表' : '分类：' . $catName;

$members = [];
$allCats = [];
foreach ($driver->listPages() as $lp) {
    $title = $lp['title'];
    $body  = $driver->readPage($title);
    if (!preg_match_all('/\[\[Category:(.+?)(?:\|.*?)?\]\]/iu', $body, $m)) { continue; }
    $cats = array_unique(array_map('trim', $m[1]));
    foreach ($cats as $c) { $allCats[$c] = ($allCats[$c] ?? 0) + 1; }
    if ($catName !== '' && in_array($catName, $cats, true)) {
        $members[] = ['title' => $title, 'time' => $lp['time'], 'size' => $lp['size']];
    }
}
if ($catName === '') { ksort($allCats); }
usort($members, fn($a, $b) => strcmp($a['title'], $b['title']));
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">
    <?= $catName === '' ? '分类列表' : '分类：' . h($catName) ?>
</div>
<div class="mw-page-sub">
    <?php if ($catName === ''): ?>
        <span>共 <?= count($allCats) ?> 个分类</span>
        <span>·</span>
        <span>由词条里的 <code>[[Category:名称]]</code> 自动汇总</span>
    <?php else: ?>
        <span>共 <?= count($members) ?> 个词条</span>
        <span>·</span>
        <span><a href="<?= h(linkTo('category')) ?>">返回全部分类</a></span>
    <?php endif; ?>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab<?= $catName === '' ? ' is-active' : '' ?>" href="<?= h(linkTo('category')) ?>">分类</a>
    <a class="mw-page-tab" href="<?= h(linkTo('allpages')) ?>"><?= h(t('allpages', '所有页面')) ?></a>
</div>

<?php if ($catName === ''): ?>
    <?php if (empty($allCats)): ?>
        <div class="mw-notice"><div>站内还没有任何分类。在词条里写 <code>[[Category:分类名]]</code> 即可创建。</div></div>
    <?php else: ?>
        <div class="mw-catlist">
            <?php foreach ($allCats as $name => $n): ?>
                <a class="mw-cat-chip" href="<?= h(linkTo('category', ['name' => $name])) ?>">
                    <?= h($name) ?> <span class="mw-cat-count"><?= $n ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php else: ?>
    <ul class="mw-list">
        <?php foreach ($members as $m): ?>
            <li>
                <a href="<?= h(linkTo('view', ['page' => $m['title']])) ?>"><?= h($m['title']) ?></a>
                <div class="mw-list-desc"><?= h(fmtTime($m['time'])) ?> · <?= round($m['size'] / 1024, 1) ?> KB</div>
            </li>
        <?php endforeach; ?>
        <?php if (empty($members)): ?>
            <li style="color:var(--text-muted)">该分类下暂时没有词条。</li>
        <?php endif; ?>
    </ul>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
