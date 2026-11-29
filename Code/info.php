<?php
global $cfg, $driver, $page;

$GLOBALS['pageTitle'] = t('pageinfo', '页面信息') . ' - ' . $page;

$text   = $driver->readPage($page);
$exists = $text !== '';
$rawLen = strlen($text);

$cjk   = preg_match_all('/[\x{4e00}-\x{9fa5}]/u', $text);
$words = str_word_count(preg_replace('/[\x{4e00}-\x{9fa5}]/u', ' ', $text));
$wordCount = (int)$cjk + (int)$words;

$lineCount = $text === '' ? 0 : substr_count($text, "\n") + 1;

$lastMod = 0;
foreach ($driver->listPages() as $lp) {
    if ($lp['title'] === $page) { $lastMod = $lp['time']; break; }
}

$revs = $driver->revisionMeta($page);
$revCount = count($revs) + ($exists ? 1 : 0);
$created  = $lastMod;
foreach ($revs as $r) {
    if ($created === 0 || $r['time'] < $created) { $created = $r['time']; }
}

preg_match_all('/\[\[([^\]\|]+)(?:\|[^\]]*)?\]\]/', $text, $m);
$outLinks = count($m[1] ?? []);
$outSet   = array_unique($m[1] ?? []);

$inLinks = [];
foreach ($driver->listPages() as $lp) {
    $t = $lp['title'];
    if ($t === $page) { continue; }
    $c = $driver->readPage($t);
    if (mb_stripos($c, '[[' . $page) !== false) { $inLinks[] = $t; }
}

preg_match_all('/\[\[File:([^\]\|]+)/', $text, $fm);
$imgCount  = count($fm[1] ?? []);
preg_match_all('/\{\{[a-z]+\|/', $text, $sm);
$syntaxUse = count($sm[0] ?? []);

$sections = preg_match_all('/^==\s*(.+?)\s*==\s*$/mu', $text, $sec) ? count($sec[1]) : 0;
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h(t('pageinfo', '页面信息')) ?>：<?= h($page) ?></div>
<div class="mw-page-sub">
    <span><?= h($exists ? t('page_exists', 'Page exists') : t('page_not_created', 'Page not created yet')) ?></span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab" href="<?= h(linkTo('view', ['page' => $page])) ?>"><?= h(t('home', '词条')) ?></a>
    <?php if (can('edit')): ?><a class="mw-page-tab" href="<?= h(linkTo('editloading', ['page' => $page])) ?>"><?= h(t('edit', '编辑')) ?></a><?php endif; ?>
    <a class="mw-page-tab" href="<?= h(linkTo('history', ['page' => $page])) ?>"><?= h(t('history', '历史')) ?></a>
    <a class="mw-page-tab is-active" href="<?= h(linkTo('info', ['page' => $page])) ?>"><?= h(t('pageinfo', '页面信息')) ?></a>
</div>

<table class="mw-table">
    <colgroup>
        <col style="width:28%">
        <col style="width:72%">
    </colgroup>
    <tbody>
        <tr><td><?= h(t('page_name', 'Page name')) ?></td><td><strong><?= h($page) ?></td></tr>
        <tr><td><?= h(t('byte_size', 'Byte size (with markup)')) ?></td><td><?= number_format($rawLen) ?> <?= h(t('bytes', 'bytes')) ?> · <?= round($rawLen / 1024, 1) ?> KB</td></tr>
        <tr><td><?= h(t('words', 'Words')) ?></td><td><?= h(sprintf(t('word_count', '%s characters / %s words'), number_format($cjk), number_format($words))) ?></td></tr>
        <tr><td><?= h(t('line_count', 'Lines')) ?></td><td><?= number_format($lineCount) ?> <?= h(t('lines', 'lines')) ?></td></tr>
        <tr><td><?= h(t('section_count', 'Sections')) ?></td><td><?= $sections ?> <?= h(t('h2_count', 'level-2 headings')) ?></td></tr>
        <tr><td><?= h(t('revision_count', 'Revisions')) ?></td><td><?= $revCount ?> <?= h(t('times', 'times')) ?></td></tr>
        <tr><td><?= h(t('created_at', 'Created')) ?></td><td><?= $created ? h(fmtTime($created)) : '—' ?></td></tr>
        <tr><td><?= h(t('last_modified', 'Last modified')) ?></td><td><?= $lastMod ? h(fmtTime($lastMod)) : '—' ?></td></tr>
        <tr><td><?= h(t('internal_links', 'Internal links')) ?></td><td><?= $outLinks ?> <?= h(t('places', 'places')) ?> (<?= count($outSet) ?> <?= h(t('distinct_targets', 'distinct targets')) ?>)</td></tr>
        <tr><td><?= h(t('backlinks', 'Backlinks')) ?></td><td><?= count($inLinks) ?> <?= h(t('pages', 'pages')) ?><?= $inLinks ? h(t('colon', ':')) : '' ?><?= $inLinks ? h(implode('、', array_slice($inLinks, 0, 8))) : '' ?></td></tr>
        <tr><td><?= h(t('embedded_images', 'Embedded images')) ?></td><td><?= $imgCount ?> <?= h(t('images', 'images')) ?></td></tr>
        <tr><td><?= h(t('extension_calls', 'Extension syntax calls')) ?></td><td><?= $syntaxUse ?> <?= h(t('places', 'places')) ?></td></tr>
        <tr><td><?= h(t('storage_status', 'Storage status')) ?></td><td><?= h($exists ? t('stored_in_wiki', 'Stored in page database') : t('not_stored', 'Not stored')) ?></td></tr>
    </tbody>
</table>

<div class="mw-page-foot">
    <span><?= h(t('realtime_stats_note', 'Statistics are computed live by the engine and not cached to disk.')) ?></span>
</div>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
