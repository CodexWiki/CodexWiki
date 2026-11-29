<?php
global $cfg;

$GLOBALS['pageTitle'] = '近期变更';

$rcLimit = (int)($GLOBALS['prefs']['rclimit'] ?? 50);
$rcDays  = (int)($GLOBALS['prefs']['rcdays'] ?? 7);
$rcLoad  = max(20, $rcLimit);
$pages = method_exists($GLOBALS['driver'], 'listRecent')
    ? $GLOBALS['driver']->listRecent($rcLoad)
    : $GLOBALS['driver']->listPages();
$cwListKind = 'recent';
if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
    $GLOBALS['hooks']->run('BeforePageList', [&$cwListKind, &$pages]);
}
usort($pages, fn($a, $b) => $b['time'] <=> $a['time']);
if ($rcDays > 0) {
    $rcCutoff = time() - $rcDays * 86400;
    $pages = array_values(array_filter($pages, static fn($p) => (int)($p['time'] ?? 0) >= $rcCutoff));
}
$feed = (string)($_GET['feed'] ?? '');
if ($feed === 'rss' || $feed === 'atom') {
    while (ob_get_level() > 0) { ob_end_clean(); }
    $site = siteBase();
    $items = array_slice($pages, 0, 20);
    if ($feed === 'rss') {
        header('Content-Type: application/rss+xml; charset=utf-8');
        echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<rss version=\"2.0\"><channel>\n";
        echo '<title>' . htmlspecialchars((string)$cfg['site_name'], ENT_XML1) . " - 近期变更</title>\n";
        echo '<link>' . htmlspecialchars($site, ENT_XML1) . "</link>\n";
        echo "<description>CodexWiki 最近修订的词条</description>\n";
        foreach ($items as $it) {
            echo "<item><title>" . htmlspecialchars($it['title'], ENT_XML1) . "</title>";
            echo '<link>' . htmlspecialchars($site . '/?r=view&page=' . rawurlencode($it['title']), ENT_XML1) . "</link>";
            echo '<pubDate>' . date('r', $it['time']) . "</pubDate>";
            echo '<guid>' . htmlspecialchars($site . '/?r=view&page=' . rawurlencode($it['title']), ENT_XML1) . "</guid></item>\n";
        }
        echo "</channel></rss>";
        exit;
    }
    header('Content-Type: application/atom+xml; charset=utf-8');
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<feed xmlns=\"http://www.w3.org/2005/Atom\">\n";
    echo '<title>' . htmlspecialchars((string)$cfg['site_name'], ENT_XML1) . " - 近期变更</title>\n";
    echo '<link href="' . htmlspecialchars($site, ENT_XML1) . '"/>' . "\n";
    echo '<updated>' . gmdate('Y-m-d\TH:i:s\Z') . "</updated>\n";
    foreach ($items as $it) {
        $url = $site . '/?r=view&page=' . rawurlencode($it['title']);
        echo "<entry><title>" . htmlspecialchars($it['title'], ENT_XML1) . "</title>";
        echo '<link href="' . htmlspecialchars($url, ENT_XML1) . '"/>';
        echo '<updated>' . gmdate('Y-m-d\TH:i:s\Z', $it['time']) . "</updated></entry>\n";
    }
    echo "</feed>";
    exit;
}

$pages = array_slice($pages, 0, $rcLimit);
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">近期变更</div>
<div class="mw-page-sub">
    <span>最近 <?= count($pages) ?> 条修改记录</span>
    <span>·</span>
    <span>按修改时间倒序</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= linkTo('recent') ?>"><?= h(t('recent', '近期变更')) ?></a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('allpages') ?>"><?= h(t('allpages', '所有页面')) ?></a>
</div>

<table class="mw-table">
    <colgroup>
        <col style="width:20%">
        <col style="width:46%">
        <col style="width:20%">
        <col style="width:14%">
    </colgroup>
    <thead>
        <tr><th><?= h(t('time', '时间')) ?></th><th>词条</th><th><?= h(t('size', '大小')) ?></th><th>操作</th></tr>
    </thead>
    <tbody>
    <?php foreach ($pages as $p): ?>
        <tr>
            <td><?= fmtTime($p['time']) ?></td>
            <td><a href="<?= linkTo('view', ['page' => $p['title']]) ?>"><?= h($p['title']) ?></a></td>
            <td><?= round($p['size'] / 1024, 1) ?> KB</td>
            <td><a href="<?= linkTo('history', ['page' => $p['title']]) ?>">查看历史</a></td>
        </tr>
    <?php endforeach; ?>
    <?php if (empty($pages)): ?>
        <tr><td colspan="4" style="text-align:center">暂无修改记录</td></tr>
    <?php endif; ?>
    </tbody>
</table>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
