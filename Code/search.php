<?php
global $cfg, $driver;

$GLOBALS['pageTitle'] = '搜索';
$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q, 'UTF-8') > 200) { $q = mb_substr($q, 0, 200, 'UTF-8'); }
$results = [];
if (isset($GLOBALS['hooks'])) { $GLOBALS['hooks']->run('BeforeSearch', [&$q, &$results]); }

if ($q !== '') {
    require_once CODEX_ROOT . '/Code/search_rank.php';
    require_once CODEX_ROOT . '/Code/export_formats.php';

    $parsed = cwSearchParseQuery($q);
    $sort   = (string)($_GET['sort'] ?? 'rank');
    $rows   = [];
    $total  = 0;

    
    $titles = null;
    $candidates = null;
    $candidateTerms = $parsed['terms'];
    if (!$candidateTerms && !empty($parsed['phrases'])) {
        $candidateTerms = $parsed['phrases'];
    }
    if ($candidateTerms !== [] && method_exists($driver, 'search')) {
        $tokens = cwSearchIndexTokens($candidateTerms);
        if ($tokens !== []) {
            $candidates = null;
            $candidateReady = true;
            foreach ($tokens as $tk) {
                $hits = $driver->search($tk);
                if (!is_array($hits) || $hits === []) { $candidateReady = false; break; }
                $set = [];
                foreach ($hits as $h) { $set[(string)$h] = true; }
                $candidates = ($candidates === null) ? $set : array_intersect_key($candidates, $set);
            }
            if (!$candidateReady) { $candidates = null; }
        }
    }

    if ($candidates === null) {
        $titles = $driver->listPages();
        $scan = $titles;
    } else {
        $scan = [];
        foreach (array_keys($candidates) as $t) { $scan[] = ['title' => (string)$t, 'time' => 0]; }
    }

    foreach ($scan as $lp) {
        $t     = (string)$lp['title'];
        $mtime = (int)($lp['time'] ?? 0);

        
        $plain = cwPlainTextFromTitle($t, $mtime, function () use ($driver, $t) {
            return $driver->readPage($t);
        });

        if ($plain === '') { continue; }
        if (!cwSearchMatch($t, $plain, $parsed)) { continue; }
        $total++;

        $score = cwSearchScore($t, $plain, $parsed);
        $snippet = cwSearchSnippet($plain, $parsed, 150);
        $rows[] = [
            'title'   => $t,
            'snippet' => $snippet,
            'score'   => $score,
            'time'    => (int)($lp['time'] ?? 0),
        ];
    }

    if ($sort === 'title') {
        usort($rows, fn($a, $b) => strnatcasecmp($a['title'], $b['title']));
    } elseif ($sort === 'time') {
        usort($rows, fn($a, $b) => $b['time'] <=> $a['time']);
    } else {
        usort($rows, fn($a, $b) => $b['score'] <=> $a['score'] ?: strnatcasecmp($a['title'], $b['title']));
    }

    $limit = (int)($GLOBALS['prefs']['searchlimit'] ?? 20);
    $rows  = array_slice($rows, 0, max(1, $limit));

    $hl = (int)($GLOBALS['prefs']['searchhl'] ?? 1);
    foreach ($rows as $r) {

        $titleHtml = $hl ? cwSearchHighlightTitle($r['title'], $parsed) : h($r['title']);

        $snippetHtml = $hl ? cwHighlight(h($r['snippet']), implode(' ', array_merge($parsed['terms'], $parsed['phrases'])))
                           : h($r['snippet']);
        $results[] = [
            'title'    => $r['title'],
            'titleHtml'=> $titleHtml,
            'snippet'  => $snippetHtml,
            'html'     => true,
            'score'    => $r['score'],
            'time'     => $r['time'],
        ];
    }
    $GLOBALS['searchTotal'] = $total;

    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->run('AfterSearch', [$q, &$results]);
    }
}

$allTotal = ($q === '' || isset($_GET['all'])) && method_exists($driver, 'countPages')
    ? (int)$driver->countPages()
    : 0;
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">搜索</div>

<?php  ?>
<form method="get" action="./" class="cw-search-page" role="search">
    <input type="hidden" name="r" value="search">
    <input type="search" name="q" value="<?= h($q) ?>" placeholder="<?= h($lang['search_placeholder'] ?? '搜索词条，输入关键词') ?>" autocomplete="off" spellcheck="false" aria-label="<?= h(t('search', '搜索')) ?>">
    <button type="submit" class="cw-search-page-btn"><?= h(t('search', '搜索')) ?></button>
</form>

<div class="mw-page-sub">
    <?php if ($q !== ''): ?>
        <span>关键词「<?= h($q) ?>」</span>
        <span>·</span>
        <span><?= h(t('search_results', '搜索结果')) ?> <?= count($results) ?></span>
    <?php else: ?>
        <span>输入关键词查找词条，或浏览全部页面</span>
    <?php endif; ?>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= linkTo('search') ?>"><?= h(t('search', '搜索')) ?></a>
    <span class="mw-page-tabs-spacer"></span>
    <?php if (can('upload')): ?><a class="mw-page-tab" href="<?= linkTo('upload') ?>"><?= h(t('upload', '上传文件')) ?></a><?php endif; ?>
</div>

<?php if ($q === ''): ?>
    <div class="mw-notice">
        <div>在上面的搜索框输入关键词。搜索使用本站倒排索引，直接定位词条，不遍历全部文件。</div>
    </div>
    <?php if (isset($_GET['all'])):
        $cwPer   = 50;
        $cwTotal = $allTotal;
        $cwPages = max(1, (int)ceil($cwTotal / $cwPer));
        $cwCur   = max(1, min($cwPages, (int)($_GET['p'] ?? 1)));
        $cwSlice = $driver->listPagesChunk(($cwCur - 1) * $cwPer, $cwPer);
    ?>
    <h2 style="font-size:17px;margin:18px 0 10px;">全部词条（<?= $cwTotal ?>）</h2>
    <ul class="mw-list">
        <?php foreach ($cwSlice as $p): ?>
            <li><a href="<?= linkTo('view', ['page' => (string)$p['title']]) ?>"><?= h((string)$p['title']) ?></a></li>
        <?php endforeach; ?>
        <?php if ($cwTotal === 0): ?>
            <li style="color:var(--text-muted)"><?= h(t('no_pages', '还没有任何词条')) ?></li>
        <?php endif; ?>
    </ul>
    <?php if ($cwPages > 1): ?>
    <div class="mw-btn-row" style="margin-top:14px;align-items:center;">
        <?php if ($cwCur > 1): ?>
            <a class="mw-btn" href="<?= linkTo('search', ['all' => 1, 'p' => $cwCur - 1]) ?>">上一页</a>
        <?php endif; ?>
        <span style="color:var(--text-muted);font-size:14px;">第 <?= $cwCur ?> / <?= $cwPages ?> 页</span>
        <?php if ($cwCur < $cwPages): ?>
            <a class="mw-btn" href="<?= linkTo('search', ['all' => 1, 'p' => $cwCur + 1]) ?>">下一页</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php else: ?>
    <div class="mw-btn-row" style="margin-top:14px;">
        <a class="mw-btn" href="<?= linkTo('search', ['all' => 1]) ?>">浏览全部词条（<?= $allTotal ?>）</a>
    </div>
    <?php endif; ?>
<?php elseif (empty($results)): ?>
    <div class="mw-notice">
        <div>没有找到包含「<strong><?= h($q) ?></strong>」的词条。</div>
    </div>
    <div class="mw-btn-row">
        <?php if (can('edit')): ?><a class="mw-btn mw-btn-primary" href="<?= linkTo('editloading', ['page' => $q]) ?>">创建词条「<?= h($q) ?>」</a><?php endif; ?>
        <a class="mw-btn" href="<?= linkTo('search') ?>">浏览全部页面</a>
    </div>
<?php else: ?>
    <ul class="mw-list">
        <?php foreach ($results as $r): ?>
            <li>
                <a href="<?= linkTo('view', ['page' => $r['title']]) ?>"><strong><?= $r['titleHtml'] ?? h($r['title']) ?></strong></a>
                <div class="mw-list-desc"><?= !empty($r['html']) ? $r['snippet'] : h($r['snippet']) ?></div>
                <?php if (!empty($r['time'])): ?>
                    <div class="mw-list-meta">最后修改 <?= h(date('Y-m-d', (int)$r['time'])) ?></div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
