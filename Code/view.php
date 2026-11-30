<?php
require_once CODEX_ROOT . '/Code/pagestats.php';
require_once CODEX_ROOT . '/Code/engagement.php';
require_once CODEX_ROOT . '/Code/translations.php';
require_once CODEX_ROOT . '/Code/comments_home.php';
global $cfg, $driver, $hooks, $page;

$GLOBALS['pageTitle'] = $page;
$content = $driver->readPage($page);

if ($content !== '' && preg_match('/^#REDIRECT\s*\[\[(.+?)(?:\|.*)?\]\]/iu', $content, $rm)) {
    $target = trim($rm[1]);

    $__redirect = true;
    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $__redirect = $GLOBALS['hooks']->run('BeforeRedirect', [$page, &$target]) !== false;
    }
    if ($__redirect && $target !== '' && mb_strtolower($target) !== mb_strtolower($page)) {
        header('Location: ' . linkTo('view', ['page' => $target]), true, 302);
        exit;
    }
}

$exists  = $content !== '';


if ($exists && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    cwBumpView($page);
}


if (!$exists && !cwPageExists($page)) {
    http_response_code(404);
}

if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
    $GLOBALS['hooks']->run('OnPageView', [$page]);
    if (!$exists) { $GLOBALS['hooks']->run('PageNotFound', [$page]); }
}

$damaged = false;
if (!$exists) {
    
    
    $__p = codexPagePath($page);
    if (is_file($__p)) {
        $__raw   = @file_get_contents($__p);
        $__plain = ($__raw === false || $__raw === '') ? false : cwPageDecode($__raw);
        $damaged = ($__plain === false || $__plain === '');
    }
}
$stats   = pageStats($content);
?>
<?php

if (preg_match('/\{\{DISPLAYTITLE:([^}]+)\}\}/u', (string)($content ?? ''), $__dm)) {
    $GLOBALS['cwDisplayTitle'] = trim($__dm[1]);
}
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<?php
$nsLabel  = pageNamespace($page);
$baseName = namespaceBaseName($page);
$parentPg = pageParent($page);
?>
<?php if ($parentPg !== ''): ?>
<div class="mw-breadcrumb">
    <a href="<?= h(linkTo('view', ['page' => $parentPg])) ?>"><?= h($parentPg) ?></a>
    <span>›</span>
    <span><?= h(namespaceSubName($page)) ?></span>
</div>
<?php endif; ?>
<div class="mw-page-title">
    <span class="mw-title-text"><?php if ($nsLabel !== ''): ?><span class="mw-ns-badge"><?= h($nsLabel) ?></span><?php endif; ?><?= h($baseName) ?></span>
    <?php if ($exists && empty($isSpecial)): ?><span class="mw-title-views"><img class="cw-metric-icon" src="resources/metrics/view.svg" alt="">观看人数 <?= number_format(cwViewCount($page)) ?></span><?php endif; ?>
</div>
<?php if (!$exists): ?>
<div class="mw-page-sub">
    <span><?= h(t('view_not_created', '此页面尚未创建')) ?></span>
</div>
<?php endif; ?>



<?php if (isset($_GET['watch'])): ?>
<div class="mw-notice" style="border-left-color:#14866d">
    <div><?= h($_GET['watch'] === '1' ? t('view_watch_added', '已加入监视列表。') : t('view_watch_removed', '已从监视列表移除。')) ?>
        <a href="<?= h(linkTo('watchlist')) ?>"><?= h(t('view_watchlist', '查看监视列表')) ?></a>
    </div>
</div>
<?php endif; ?>
<?= cwArticleTabs($page, false) ?>

<?php if ($damaged): ?>
    <div class="mw-notice mw-notice-error"><div>
        <strong><?= h(t('view_damaged', '这个词条读不出来')) ?></strong>：可能是密钥不一致或文件损坏，请联系管理员检查备份与密钥。
        <?= h(t('view_key_blocked', '在恢复前，编辑这个词条会被拒绝保存，不会覆盖现有数据。')) ?>
    </div></div>
<?php elseif (!$exists): ?>
    <div class="mw-notice">
        <div><?= h(sprintf(t('view_missing', 'CodexWiki 中还没有名为「%s」的词条。你可以在左侧工具中点击「编辑此页」创建它。'), $page)) ?></div>
    </div>
    <div class="mw-btn-row">
        <?php if (can('edit')): ?><a class="mw-btn mw-btn-primary" href="<?= linkTo('editloading', ['page' => $page]) ?>"><?= h(t('view_create_page', '创建此页面')) ?></a><?php endif; ?>
        <a class="mw-btn" href="<?= linkTo('search', ['q' => $page]) ?>"><?= h(t('view_search_similar', '搜索相似词条')) ?></a>
    </div>
<?php else: ?>
    <?php

    $cats = [];
    if (preg_match_all('/\[\[Category:(.+?)(?:\|.*?)?\]\]/iu', $content, $cm)) {
        $cats = array_values(array_unique(array_map('trim', $cm[1])));
    }
    ?>
    <?php if (($GLOBALS['cwFlags']['toc'] ?? true) !== false): ?>
        <?php endif; ?>
    <article class="mw-article" id="cw-article">
        <?php

        $__ck = '';
        if ($content !== '' && !empty($cfg['enable_cache'])) {
            $__ck = cwCacheKey($page, $content, 'view');
            $__hit = cwCacheGet($__ck);
            if ($__hit !== null) {
                echo '<!-- cache hit -->' . $__hit;
            } else {
                
                
                $__html = cwAnnotateSections(renderWikiText($content), $page);
                cwRunHook('OutputPageBeforeHTML', ['text' => &$__html, 'page' => $page]);
                cwCacheSet($__ck, $__html, (int)($cfg['cache_ttl'] ?? 3600));
                cwCacheTouch($page);
                echo '<!-- cache miss -->' . $__html;
            }
        } else {
            $__out = cwAnnotateSections(renderWikiText($content), $page);
            cwRunHook('OutputPageBeforeHTML', ['text' => &$__out, 'page' => $page]);
            echo $__out;
        }
        ?>
    </article>

    <?php if ($exists && empty($isSpecial)): $__rx = cwReactionGet($page); $__me = (string)($_SESSION['user'] ?? ''); $__mine = (string)($__rx['voters'][$__me] ?? ''); ?>
    <div class="mw-react" id="reactions">
        <form method="post" action="<?= h(linkTo('like', ['page' => $page])) ?>" class="cw-inline-form">
            <?= csrfField() ?>
            <input type="hidden" name="type" value="like">
            <button type="submit" class="mw-btn mw-btn-sm cw-like-big<?= $__mine === 'like' ? ' is-on' : '' ?>"<?= $__me === '' ? ' disabled title="' . h(t('view_like_title', '登录后可点赞')) . '"' : '' ?>><img class="cw-metric-icon" src="resources/metrics/<?= $__mine === 'like' ? 'liked' : 'like' ?>.svg" alt="">点赞 · <?= (int)$__rx['like'] ?></button>
        </form>
        <?php if ($__me === ''): ?>
            <a href="<?= h(linkTo('login', ['next' => linkTo('view', ['page' => $page])])) ?>" class="cw-react-login"><?= h(t('view_react_login', '登录后参与')) ?></a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($exists && empty($isSpecial)): ?>
        <?= cwHomeCommentsRender($page) ?>
    <?php endif; ?>

    <?php

    $subs = [];
    foreach (cwPageTitles() as $__st) {
        if (str_starts_with($__st, $page . '/')) { $subs[] = $__st; }
    }
    sort($subs);
    ?>
    <?php if ($subs): ?>
    <section class="mw-subpages">
        <h2><?= h(t('view_subpages', '子页面')) ?></h2>
        <ul>
            <?php foreach ($subs as $sp): ?>
            <li><a href="<?= h(linkTo('view', ['page' => $sp])) ?>"><?= h(namespaceSubName($sp)) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>

    <?php if ($cats): ?>
    <div class="mw-catbar">
        <span class="mw-catbar-label"><?= h(t('view_category', '分类')) ?>：</span>
        <?php foreach ($cats as $c): ?>
            <a class="mw-cat-chip" href="<?= h(linkTo('category', ['name' => $c])) ?>"><?= h($c) ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>

<?php
if (!isset($isSpecial) || !$isSpecial) {
    $__rel = function_exists('cwRelatedPages') ? cwRelatedPages($page, 8) : [];
    if ($__rel !== []) {
?>
<div class="mw-related">
    <div class="mw-related-title"><?= h(t('view_related', '相关词条')) ?></div>
    <ul class="mw-related-list">
        <?php foreach ($__rel as $__t): ?>
            <li><a href="<?= h(linkTo('view', ['page' => $__t])) ?>"><?= h($__t) ?></a></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php } } ?>

<div class="mw-page-foot">
    <span><?= h(t('last_edited', '本页面最后修订于')) ?> <?= fmtTime((static function () use ($page): int {
        if (isset($GLOBALS['cfg']['driver']) && $GLOBALS['cfg']['driver'] !== 'file') { return time(); }
        $f = codexPagePath($page);
        return is_file($f) ? (int)filemtime($f) : time();
    })()) ?></span>
    <span>·</span>
    <span><?= h(t('view_page_name', '页面名称')) ?>：<?= h($page) ?></span>
    <span>·</span>
    <span><?= h(sprintf(t('view_views', '阅读 %d 次'), (int)cwViewCount($page))) ?></span>
    <span>·</span>
    <a href="<?= linkTo('history', ['page' => $page]) ?>"><?= h(t('view_revisions', '查看修订记录')) ?></a>
</div>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
