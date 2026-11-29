<?php
global $cfg, $driver;

$exportPage = (string)($_GET['page'] ?? '');
$allExport  = isset($_GET['all']) && $_GET['all'] === '1';

if ($exportPage === '' && !$allExport) {
    $GLOBALS['pageTitle'] = '导出词条';
    require CODEX_ROOT . '/Skins/default/header.php';
    ?>
    <div class="mw-page-title">导出词条</div>
    <div class="mw-page-sub"><span>导出为通用 Wiki XML，可导入其它 wiki</span></div>
    <div class="mw-page-tabs">
        <a class="mw-page-tab is-active" href="<?= h(linkTo('export')) ?>">导出</a>
        <a class="mw-page-tab" href="<?= h(linkTo('allpages')) ?>"><?= h(t('allpages', '所有页面')) ?></a>
    </div>
    <form method="get" action="./" class="mw-form">
        <input type="hidden" name="r" value="export">
        <label class="mw-label" for="exp-page">词条名（留空并勾选全部则导出整站）</label>
        <input class="mw-input" id="exp-page" type="text" name="page" placeholder="例如：首页">
        <label class="mw-check"><input type="checkbox" name="all" value="1"> <?= h(t('export_all', '导出全部词条')) ?>（<?= count(glob(CODEX_ROOT . '/Data/Revisions/Wikiword/*.g') ?: []) ?> 个）</label>
        <label class="mw-label" for="exp-format">导出格式</label>
        <select class="mw-select" id="exp-format" name="format">
            <option value="xml">Wiki XML（可导入其它 wiki）</option>
            <option value="json">JSON（带作者/摘要/修订号）</option>
            <option value="markdown">Markdown（适合迁到 Git / 静态站）</option>
            <option value="text">纯文本（去掉维基标记）</option>
        </select>
        <div class="mw-form-actions">
            <button class="mw-btn mw-btn-primary" type="submit">下载</button>
            <a class="mw-btn" href="<?= h(linkTo('home')) ?>"><?= h(t('home', '首页')) ?></a>
        </div>
    </form>
    <?php
    require CODEX_ROOT . '/Skins/default/footer.php';
    return;
}

$format = (string)($_GET['format'] ?? 'xml');
if (!in_array($format, ['xml', 'markdown', 'text', 'json'], true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '不支持的导出格式';
    exit;
}


if (!$allExport && $exportPage !== '' && $driver->readPage($exportPage) === '') {
    http_response_code(404);
    $GLOBALS['pageTitle'] = '找不到要导出的词条';
    require CODEX_ROOT . '/Skins/default/header.php';
    echo '<div class="mw-page-title">找不到这个词条</div>'
        . '<div class="mw-notice mw-notice-warning"><div>没有名为「' . h($exportPage) . '」的词条可导出。</div></div>';
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}

$cwExportRows = $allExport ? $GLOBALS['driver']->listPages() : [];
$titles = $allExport
    ? array_map(static fn($p) => (string)$p['title'], $cwExportRows)
    : [$exportPage];

if ($format !== 'xml') {
    require_once CODEX_ROOT . '/Code/export_formats.php';
    $out = [];
    foreach ($titles as $t) {
        $body = $driver->readPage((string)$t);
        if ($body === '') { continue; }
        $meta = $driver->revisionMeta((string)$t)[0] ?? [];
        $page = [
            'title'   => (string)$t,
            'content' => $body,
            'author'  => (string)($meta['author'] ?? ''),
            'summary' => (string)($meta['summary'] ?? ''),
            'time'    => isset($meta['time']) ? date('Y-m-d H:i', (int)$meta['time']) : '',
            'rev'     => (int)($meta['rev'] ?? 0),
        ];
        if ($format === 'markdown') { $out[$t] = cwWikiToMarkdown($body); }
        elseif ($format === 'text') { $out[$t] = cwWikiToPlainText($body); }
        else                        { $out[$t] = json_decode(cwPageToJson($page), true); }
    }
    while (ob_get_level() > 0) { ob_end_clean(); }

    if ($format === 'json') {
        $payload = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $fname = $allExport ? 'codexwiki-all.json' : 'codexwiki-' . preg_replace('/[^\p{L}\p{N}_-]+/u', '_', $exportPage) . '.json';
        cwSendDownload($fname, 'application/json');
        echo $payload;
    } elseif (count($out) > 1) {

        $combined = '';
        foreach ($out as $t => $body) {
            $combined .= ($format === 'markdown' ? '# ' . $t : strtoupper($t)) . "\n\n" . $body . "\n\n";
        }
        $fname = 'codexwiki-all.' . ($format === 'markdown' ? 'md' : 'txt');
        cwSendDownload($fname, $format === 'markdown' ? 'text/markdown' : 'text/plain');
        echo $combined;
    } else {
        $body = (string)reset($out);
        $fname = 'codexwiki-' . preg_replace('/[^\p{L}\p{N}_-]+/u', '_', $exportPage) . '.' . ($format === 'markdown' ? 'md' : 'txt');
        cwSendDownload($fname, $format === 'markdown' ? 'text/markdown' : 'text/plain');
        echo $body;
    }
    codexLog('export', 'export', ($allExport ? '全部词条' : $exportPage) . ' / ' . $format);
    exit;
}
sort($titles, SORT_NATURAL | SORT_FLAG_CASE);
$cwExportTimes = [];
foreach ($cwExportRows as $cwLp) {
    $cwExportTimes[(string)$cwLp['title']] = (int)$cwLp['time'];
}
if (!$allExport && $titles !== []) {
    $cwMeta = $driver->revisionMeta((string)$titles[0])[0] ?? [];
    if (isset($cwMeta['time'])) { $cwExportTimes[(string)$titles[0]] = (int)$cwMeta['time']; }
}

$xml  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
$xml .= "<codexwiki xmlns=\"https://codexwiki.local/xml/export/1.0\" version=\"1.0\" xml:lang=\"zh\">\n";
$xml .= "  <siteinfo>\n";
$xml .= "    <sitename>" . htmlspecialchars((string)$cfg['site_name'], ENT_XML1) . "</sitename>\n";
$xml .= "    <base>" . htmlspecialchars('http://localhost/', ENT_XML1) . "</base>\n";
$xml .= "    <generator>CodexWiki 1.0-LTS</generator>\n";
$xml .= "  </siteinfo>\n";

if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
    $GLOBALS['hooks']->run('BeforeExport', [&$titles]);
}

foreach ($titles as $t) {
    if ($t === '') { continue; }
    $body = $driver->readPage($t);
    if ($body === '') { continue; }
    $stamp = (int)($cwExportTimes[(string)$t] ?? time());
    $xml .= "  <page>\n";
    $xml .= "    <title>" . htmlspecialchars($t, ENT_XML1) . "</title>\n";
    $xml .= "    <revision>\n";
    $xml .= "      <timestamp>" . gmdate('Y-m-d\TH:i:s\Z', $stamp) . "</timestamp>\n";
    $xml .= "      <text xml:space=\"preserve\">" . htmlspecialchars($body, ENT_XML1) . "</text>\n";
    $xml .= "    </revision>\n";
    $xml .= "  </page>\n";
}
$xml .= "</codexwiki>\n";

$fname = $allExport ? ('codexwiki-all-' . date('Ymd') . '.xml')
                    : ('codexwiki-' . preg_replace('/[^\p{L}\p{N}_-]+/u', '_', $exportPage) . '.xml');

if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
    $GLOBALS['hooks']->run('AfterExport', [&$xml, count($titles)]);
}

while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: application/xml; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $fname . '"');
header('Content-Length: ' . strlen($xml));
echo $xml;
codexLog('export', 'export', $allExport ? '全部词条' : $exportPage);
exit;
