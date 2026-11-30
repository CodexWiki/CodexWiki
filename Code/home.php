<?php
global $cfg, $driver, $hooks;
require_once CODEX_ROOT . '/Code/engagement.php';
require_once CODEX_ROOT . '/Code/translations.php';
require_once CODEX_ROOT . '/Code/comments_home.php';

$GLOBALS['pageTitle'] = t('home', '首页');
$desired = cwUiUsesChinese() ? '首页' : t('home', '首页');
$page = (function_exists('cwPageExists') && cwPageExists($desired)) ? $desired : '首页';
$content = $driver->readPage($page);
$stats = pageStats($content);
$__hlang = (string)($_GET['hlang'] ?? '');
$GLOBALS['cwPageViewLang'] = preg_match('/^[a-z0-9-]{2,16}$/', $__hlang) ? $__hlang : '';
$__pageTr = $GLOBALS['cwPageViewLang'] !== '' ? cwPageTranslation($page, $GLOBALS['cwPageViewLang'], false) : null;
if ($__pageTr !== null) {
    $content = (string)$__pageTr['content'];
    $stats = pageStats($content);
}
$__ppost = (string)($_GET['ppost'] ?? '');
$__plang = (string)($_GET['plang'] ?? '');
$GLOBALS['cwPostViewId'] = preg_match('/^[a-f0-9]{12}$/', $__ppost) ? $__ppost : '';
$GLOBALS['cwPostViewLang'] = preg_match('/^[a-z0-9-]{2,16}$/', $__plang) ? $__plang : '';
$__homeAuthor = cwPageLatestAuthor($page);
?>
<?php
if ($page !== '') { cwBumpView($page); }
$__homeViews = cwViewCount($page);
$__homeRx = cwReactionGet($page);
$__homeMe = isLoggedIn() ? (string)($_SESSION['user'] ?? '') : '';
$__homeMine = (string)($__homeRx['voters'][$__homeMe] ?? '');
require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title" id="page-top"><span class="mw-title-text"><?= h(t('home', '首页')) ?><?php if ($__pageTr !== null): ?><span class="cw-post-lang-badge cw-page-lang-badge"><?= h(cwTranslationLangLabel($GLOBALS['cwPageViewLang'])) ?></span><?php endif; ?></span><span class="mw-title-views"><img class="cw-metric-icon" src="resources/metrics/view.svg" alt="">观看人数 <?= number_format($__homeViews) ?></span></div>

<?= cwArticleTabs($page, true) ?>



<article class="mw-article">
    <?php if (is_file(CODEX_ROOT . '/Data/Images/LoadTest-100MB.png')): ?>
    <?= renderWikiText('[[File:LoadTest-100MB.png|right|200]]') ?>
    <?php endif; ?>
    <?= renderWikiText($content) ?>
    <?php if ($__pageTr !== null): ?><?= cwTranslationByline($__pageTr, (string)($GLOBALS['cwPageViewLang'] ?? '')) ?><?php endif; ?>
</article>
<div style="clear:both"></div>

<?= cwPageLangBar($page, isLoggedIn() ? (string)($_SESSION['user'] ?? '') : '') ?>

<?= cwHomeCommentsRender() ?>

<div class="cw-post-stats cw-home-stats">
    <?php if ($__homeMe === ''): ?>
        <a class="cw-metric cw-like-big" href="<?= h(linkTo('login', ['next' => linkTo('home')])) ?>"><img class="cw-metric-icon" src="resources/metrics/like.svg" alt="">点赞 <?= (int)$__homeRx['like'] ?></a>
    <?php else: ?>
        <form method="post" action="<?= h(linkTo('like', ['page' => $page])) ?>" class="cw-inline-form cw-metric">
            <?= csrfField() ?><input type="hidden" name="back" value="home">
            <button type="submit" class="cw-post-like-btn<?= $__homeMine === 'like' ? ' is-on' : '' ?>"><img class="cw-metric-icon" src="resources/metrics/<?= $__homeMine === 'like' ? 'liked' : 'like' ?>.svg" alt="">点赞 <?= (int)$__homeRx['like'] ?></button>
        </form>
    <?php endif; ?>
</div>

<div class="mw-page-foot">
    <span><?= h(t('last_edited', '本页面最后修订于')) ?> <?= fmtTime((static function () use ($page): int { if (isset($GLOBALS['cfg']['driver']) && $GLOBALS['cfg']['driver'] !== 'file') { return time(); } $f = codexPagePath($page); return is_file($f) ? (int)filemtime($f) : time(); })()) ?></span>
</div>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
