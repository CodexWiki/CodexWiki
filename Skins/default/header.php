<?php
global $cfg, $lang;
$currentRoute = $_GET['r'] ?? 'home';
$currentPage  = $_GET['page'] ?? '首页';
$GLOBALS['hooks']->run('BeforePageDisplay', [&$GLOBALS['pageTitle'], &$currentRoute]);
?><!DOCTYPE html>
<?php

$cwView = (string)($GLOBALS['cwView'] ?? (isset($cwView) ? $cwView : 'auto'));
if (!in_array($cwView, ['mobile', 'desktop', 'auto'], true)) { $cwView = 'auto'; }
$cwTheme = (string)($GLOBALS['prefs']['theme'] ?? 'light');
if (!in_array($cwTheme, ['light', 'dark', 'auto'], true)) { $cwTheme = 'light'; }

?>
<html lang="<?= h($GLOBALS['langCode'] ?? 'zh-hans') ?>" dir="<?= h($GLOBALS['langDir'] ?? 'ltr') ?>" data-theme="<?= h($cwTheme) ?>" data-view="<?= h($cwView) ?>" data-view-manual="<?= !empty($GLOBALS['cwViewManual']) ? '1' : '0' ?>"<?= $cwTheme === 'light' ? ' style="background:#ffffff"' : ' style="background:#101418"' ?>>
<head>
<meta charset="UTF-8">
<?php
$__edition = (string)($cfg['edition'] ?? 'pure');
$__fp = (string)($cfg['edition_fingerprint'] ?? '');
$__exposeFp = !empty($cfg['expose_fingerprint']);
?>
<?php if ($__edition === 'pure' && $__fp !== ''): ?>
<meta name="cw-edition" content="pure">
<meta name="cw-fingerprint-sha512" content="<?= h($__fp) ?>">
<?php endif; ?>
<meta name="color-scheme" content="<?= h($cwTheme === 'auto' ? 'light dark' : $cwTheme) ?>">
<style>html{background:<?= $cwTheme === 'light' ? '#ffffff' : '#101418' ?>}@media (prefers-color-scheme:light){html[data-theme="auto"]{background:#ffffff}}body{margin:0}
</style>
<link rel="preconnect" href="https://fastly.jsdelivr.net" crossorigin>

<?= cwFontCss() ?>
<meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#101418" media="(prefers-color-scheme: dark)">
<link rel="manifest" href="<?= h(linkTo('manifest')) ?>">
<meta name="viewport" content="<?= $cwView === 'desktop' ? 'width=1180' : 'width=device-width, initial-scale=1' ?>">
<script>

(function () {
    var d = document.documentElement;
    var manual = d.getAttribute('data-view-manual') === '1'
             || /(^|;\s*)(?:__Host-)?CW_VIEW=/.test(document.cookie)
             || /(?:^|[?&])view=(?:mobile|desktop)(?:&|$)/.test(location.search);
    if (manual) { return; }
    var uaData = navigator.userAgentData || null;
    var touch = (navigator.maxTouchPoints || 0) > 0
             || ('ontouchstart' in window)
             || (navigator.msMaxTouchPoints || 0) > 0;
    var dpr = window.devicePixelRatio || 1;
    var scw = (screen && screen.width) ? screen.width : (window.innerWidth || 9999);
    var sch = (screen && screen.height) ? screen.height : (window.innerHeight || 9999);
    var sShort = Math.min(scw, sch);
    
    if (sShort / dpr > 200 && sShort / dpr <= 900) { sShort = sShort / dpr; }
    var sw = sShort;
    var dpr  = window.devicePixelRatio || 1;
    var real;
    var vw = window.innerWidth || document.documentElement.clientWidth || 0;
    var narrow = (vw > 0 && vw <= 900);
    
    var isWin = /Windows NT|Win64|WOW64|Windows 10|Windows 11/i.test(navigator.userAgent || '');
    var wantMobileInUrl = /(?:^|[?&])view=mobile(?:&|$)/.test(location.search);
    if (isWin && !wantMobileInUrl) {
        if (d.getAttribute('data-view') !== 'desktop') {
            d.setAttribute('data-view', 'desktop');
            var vp0 = document.querySelector('meta[name="viewport"]');
            if (vp0) { vp0.setAttribute('content', 'width=1180'); }
        }
        return;
    }
    if (uaData && typeof uaData.mobile === 'boolean') {
        real = (uaData.mobile || (touch && sw <= 900) || narrow) ? 'mobile' : 'desktop';
    } else {
        real = ((touch && sw <= 900) || narrow) ? 'mobile' : 'desktop';
    }
    var cur = d.getAttribute('data-view');
    if (real === cur) { return; }
    d.setAttribute('data-view', real);
    var vp = document.querySelector('meta[name="viewport"]');
    if (vp) {
        vp.setAttribute('content', real === 'mobile'
            ? 'width=device-width, initial-scale=1'
            : 'width=1180');
    }
    
    try {
        document.cookie = 'CW_DEVREAL=' + [sw, dpr, touch ? 1 : 0].join('-') + ';path=/;max-age=' + (86400 * 365) + ';samesite=strict';
    } catch (e) {}
})();
</script>

<?php

$__dt = (string)($GLOBALS['cwDisplayTitle'] ?? '');
$__head = $__dt !== '' ? $__dt : ((($GLOBALS['specialDisplay'] ?? '') !== '' ? $GLOBALS['specialDisplay'] : ($GLOBALS['pageTitle'] ?? '')));
?>
<title><?= h(($__head !== '' ? $__head . ' - ' : '') . $cfg['site_name']) ?></title>
<?php

$__isPost = (($currentRoute === 'view') || ($currentRoute === 'home'));
$__canon  = siteBase() . (string)($_SERVER['REQUEST_URI'] ?? '/');
$__desc   = ($__isPost && $__head !== '')
    ? sprintf(t('meta_entry_desc', '%s：%s 上的词条，支持修订历史、版本对比与全文检索。'), $__head, $cfg['site_name'])
    : (string)($cfg['site_description'] ?? ($cfg['site_name'] . t('site_knowledge_base', ' 知识库')));
?>
<link rel="canonical" href="<?= h($__canon) ?>">
<meta name="description" content="<?= h($__desc) ?>">
<meta property="og:site_name" content="<?= h($cfg['site_name']) ?>">
<meta property="og:title" content="<?= h($__head !== '' ? $__head : $cfg['site_name']) ?>">
<meta property="og:description" content="<?= h($__desc) ?>">
<meta property="og:type" content="<?= $__isPost ? 'article' : 'website' ?>">
<meta property="og:url" content="<?= h($__canon) ?>">
<meta name="twitter:card" content="summary">
<?php if ($__isPost && $__head !== ''): ?>
<script type="application/ld+json">
<?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Article',
    'headline' => $__head,
    'description' => $__desc,
    'url' => $__canon,
    'publisher' => ['@type' => 'Organization', 'name' => $cfg['site_name']],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
</script>
<?php endif; ?>
<?php $cwFav = brandFile('favicon') ?: brandFile('logo'); ?>
<?php if ($cwFav): ?>
<link rel="icon" href="<?= h($cwFav['url']) ?>?v=<?= (int)$cwFav['mtime'] ?>" type="<?= $cwFav['ext'] === 'svg' ? 'image/svg+xml' : 'image/' . $cwFav['ext'] ?>">
<?php else: ?>
<link rel="icon" href="resources/favicon.svg" type="image/svg+xml">
<?php endif; ?>
<style>
<?php
foreach ([
    '01-base', '02-layout', '03-content', '04-forms', '05-rightbar', '06-alert',
    '07-mobile-head', '08-parser', '09-widgets', '10-ext', '11-mobile', '12-drawer',
    '13-rtl', '14-imageviewer', '15-moderation', '16-typography',
] as $cwCssPart) {
    $cwCssFile = __DIR__ . '/css/' . $cwCssPart . '.css.php';
    if (is_file($cwCssFile)) { include $cwCssFile; }
}
?>
</style>
<link rel="stylesheet" href="resources/css/lang-picker.css?v=20261128m">
<?php if (!empty($GLOBALS['cwExtraCss'])): foreach ((array)$GLOBALS['cwExtraCss'] as $__cssUrl): ?>
<link rel="stylesheet" href="<?= h((string)$__cssUrl) ?>">
<?php endforeach; endif; ?>
<?php if (!empty($GLOBALS['cfg']['seo_description'])): ?>
<meta name="description" content="<?= h((string)$GLOBALS['cfg']['seo_description']) ?>">
<?php endif; ?>
</head>
<body<?= (($_GET['bar'] ?? '') === 'hide') ? ' class="bar-hidden"' : '' ?>>
<?php if (!empty($GLOBALS['cfg']['maintenance_notice'])): ?>
<div class="mw-sitenotice"><?= h((string)$GLOBALS['cfg']['maintenance_notice']) ?></div>
<?php endif; ?>
<?= healthNoticeHtml() ?>


<button type="button" class="mw-bar-restore" onclick="setBarHidden(false)"
        aria-label="<?= h(t('header_expand_tools', '展开工具栏')) ?>" title="<?= h(t('header_expand_tools', '展开工具栏')) ?>">
    <img class="cw-icon cw-icon-menu" src="resources/icon-menu.svg" alt="" aria-hidden="true">
</button>




<div class="mw-main">

    
    <header class="mw-header">
        <div class="mw-header-inner">
            <div class="mw-header-left">
                <div class="mw-logo mw-logo-header">
                    <a href="<?= linkTo('home') ?>" class="mw-logo-link" title="<?= h(t('header_home_title', '返回首页')) ?>">
                        <span class="mw-logo-mark" aria-hidden="true">
                            <?php $cwLogo = brandFile('logo'); ?>
                            <?php if ($cwLogo): ?>
                            <img src="<?= h($cwLogo['url']) ?>?v=<?= (int)$cwLogo['mtime'] ?>" alt="<?= h($cfg['site_name']) ?>" style="width:100%;height:100%;object-fit:contain;display:block;">
                            <?php else: ?>
                            <span style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;background:#c0392b;color:#fff;border-radius:50%;font-family:Georgia,serif;font-size:20px;font-weight:700;">C</span>
                            <?php endif; ?>
                        </span>
                        <?php if (hasBrand('wordmark')): ?>
                        <span class="mw-logo-text">
                            <?= brandImg('wordmark', 'mw-logo-wordmark', $cfg['site_name'], 'height:28px;width:auto;display:block;') ?>
                        </span>
                        <?php else: ?>
                        <?php $cwWordmarkText = trim((string)($cfg['wordmark_text'] ?? '')); ?>
                        <span class="mw-logo-text">
                            <span class="mw-logo-name"><?= h($cwWordmarkText !== '' ? $cwWordmarkText : $cfg['site_name']) ?></span>
                            <span class="mw-logo-tagline"><?= h((string)$cfg['site_slogan'] === '一卷可自托管的数字典籍' ? t('site_slogan_default') : $cfg['site_slogan']) ?></span>
                        </span>
                        <?php endif; ?>
                    </a>
                </div>

            </div>

            <?php if ($cwView === 'mobile'): ?>
            <?php  ?>
            <div class="mw-search mw-search-compact">
                <a class="mw-search-icon" href="<?= h(linkTo('search')) ?>" aria-label="<?= h($lang['search'] ?? t('header_search', '搜索')) ?>">
                    <img class="cw-icon cw-icon-search" src="resources/icon-search.svg" alt="">
                </a>
            </div>
            <?php else: ?>
            <div class="mw-search">
                <form method="get" action="./" role="search">
                    <input type="hidden" name="r" value="search">
                    <label class="mw-search-label" for="mw-search-input"><?= h($lang['search'] ?? '搜索') ?> <?= h($cfg['site_name']) ?></label>
                    <input id="mw-search-input" type="search" name="q"
                           value="<?= h($_GET['q'] ?? '') ?>"
                           placeholder="<?= h($lang['search_placeholder'] ?? '搜索词条，输入关键词') ?>" autocomplete="off"
                           spellcheck="false">
                    <button type="submit" class="mw-search-btn" aria-label="<?= h(t('header_search', '搜索')) ?>">
                        <img class="cw-icon cw-icon-search" src="resources/icon-search.svg" alt="">
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <div class="mw-header-right">
                <?php
                $cwBellUser = (string)($_SESSION['user'] ?? '');
                $cwBellCount = ($cwBellUser !== '' && function_exists('cwModUnreadCount')) ? cwModUnreadCount($cwBellUser) : 0;
                ?>
                <?php if ($cwBellUser !== ''): ?>
                <button type="button" class="cw-bell" id="cw-bell-btn" aria-haspopup="dialog" aria-expanded="false" title="<?= h(cwModText('mod_notifications', '通知', 'Notifications')) ?>" aria-label="<?= h(cwModText('mod_notifications', '通知', 'Notifications')) ?>">
                    <img src="resources/icon-bell.svg" alt="" aria-hidden="true">
                    <?php if ($cwBellCount > 0): ?><span class="cw-bell-badge" id="cw-bell-badge"><?= $cwBellCount > 99 ? '99+' : (int)$cwBellCount ?></span><?php endif; ?>
                </button>
                <div class="cw-bell-pop" id="cw-bell-pop" role="dialog" aria-label="<?= h(cwModText('mod_important_notifications', '重要通知', 'Important notifications')) ?>" hidden>
                    <div class="cw-bell-pop-head is-loading oo-ui-pendingElement-pending" id="cw-bell-head">
                        <strong><?= h(cwModText('mod_important_notifications', '重要通知', 'Important notifications')) ?></strong>
                        <a href="<?= h(linkTo('notices', ['mark' => 'all'])) ?>"><?= h(cwModText('mod_all_read', '全部已读', 'Mark all read')) ?></a>
                    </div>
                    <div class="cw-bell-list" id="cw-bell-list">
                        <div class="cw-bell-loading">
                            <div class="cw-bell-skel-text"><?= h(cwModText('mod_loading_notifications', '正在加载中，请不要点刷新。', 'Loading. Please do not refresh.')) ?></div>
                            <div class="cw-bell-progress" id="cw-bell-progress">
                                <div class="cw-bell-bar"><div class="cw-bell-bar-fill" id="cw-bell-bar-fill"></div></div>
                                <div class="cw-bell-progress-meta" id="cw-bell-progress-meta"></div>
                            </div>
                        </div>
                    </div>
                    <div class="cw-bell-pop-foot"><a href="<?= h(linkTo('notices')) ?>"><?= h(cwModText('mod_view_all', '所有通知', 'All notifications')) ?></a></div>
                </div>
                <?php endif; ?>
                <script>
                (function () {
                    var b = document.getElementById('cw-bell-btn');
                    var p = document.getElementById('cw-bell-pop');
                    var list = document.getElementById('cw-bell-list');
                    var head = document.getElementById('cw-bell-head');
                    if (!b || !p || !list) { return; }
                    var loaded = false, loading = false, offset = 0, total = 0;
                    var url = <?= json_encode(linkTo('notifications')) ?>;
                    var emptyText = <?= json_encode(cwModText('mod_no_notifications', '没有收到通知。', 'No notifications yet.')) ?>;
                    var failText = <?= json_encode(cwModText('mod_loading_failed', '通知加载失败，请重试。', 'Could not load notifications. Try again.')) ?>;
                    var progress = document.getElementById('cw-bell-progress');
                    var labelSpeed = <?= json_encode(cwModText('mod_progress_speed', '下载速度', 'Download speed')) ?>;
                    var labelDownloaded = <?= json_encode(cwModText('mod_progress_downloaded', '已下载', 'Downloaded')) ?>;
                    var labelCalculating = <?= json_encode(cwModText('mod_progress_calculating', '计算中', 'calculating')) ?>;
                    var labelUnread = <?= json_encode(cwModText('mod_unread', '未读', 'Unread')) ?>;
                    var labelRead = <?= json_encode(cwModText('mod_read', '已读', 'Read')) ?>;
                    var progressMeta = document.getElementById('cw-bell-progress-meta');
                    var barFill = document.getElementById('cw-bell-bar-fill');
                    var startedAt = 0, totalBytes = 0, receivedBytes = 0;
                    function setOpen(open) {
                        p.hidden = !open;
                        b.setAttribute('aria-expanded', open ? 'true' : 'false');
                        if (open && !loaded && !loading) { load(false); }
                    }
                    function two(n) { return n < 10 ? '0' + n : String(n); }
                    function stamp(ts) {
                        var d = new Date(ts * 1000);
                        return d.getFullYear() + '-' + two(d.getMonth() + 1) + '-' + two(d.getDate()) + ' ' + two(d.getHours()) + ':' + two(d.getMinutes());
                    }
                    function showText(text) {
                        list.textContent = '';
                        var el = document.createElement('p');
                        el.className = 'cw-bell-empty';
                        el.textContent = text;
                        list.appendChild(el);
                    }
                    function appendItem(it) {
                        var a = document.createElement('a');
                        a.className = 'cw-bell-item' + (it.read ? '' : ' is-unread');
                        a.href = it.link || <?= json_encode(linkTo('notices')) ?>;
                        var title = document.createElement('span');
                        title.className = 'cw-bell-item-title';
                        title.textContent = it.title || '';
                        var body = document.createElement('span');
                        body.className = 'cw-bell-item-body';
                        body.textContent = it.body || '';
                        var foot = document.createElement('span');
                        foot.className = 'cw-bell-item-foot';
                        var time = document.createElement('span');
                        time.className = 'cw-bell-item-time';
                        time.textContent = stamp(Number(it.created) || 0);
                        var state = document.createElement('span');
                        state.className = 'cw-bell-item-read ' + (it.read ? 'is-read' : 'is-unread');
                        state.textContent = it.read ? labelRead : labelUnread;
                        foot.appendChild(time); foot.appendChild(state);
                        a.appendChild(title); a.appendChild(body); a.appendChild(foot);
                        list.appendChild(a);
                    }
                    function render(items, append) {
                        if (!append) { list.textContent = ''; }
                        items.forEach(appendItem);
                        if (!append && !items.length) { showText(emptyText); }
                    }
                    function fmtSize(bytes) {
                        var mb = (Number(bytes) || 0) / 1048576;
                        return (mb < 0.1 ? mb.toFixed(4) : mb.toFixed(2)) + ' MB';
                    }
                    function showProgress() {
                        if (!progress) { return; }
                        var elapsed = Math.max((Date.now() - startedAt) / 1000, 0.1);
                        var speed = receivedBytes / elapsed;
                        var speedText = speed <= 0 ? labelCalculating : (speed >= 1048576 ? (speed / 1048576).toFixed(2) + ' MB/s' : (speed / 1024).toFixed(1) + ' KB/s');
                        var pct = totalBytes > 0 ? Math.max(0, Math.min(100, receivedBytes / totalBytes * 100)) : 0;
                        if (progressMeta) { progressMeta.textContent = pct.toFixed(0) + '%　' + labelDownloaded + '：' + fmtSize(receivedBytes) + '　' + labelSpeed + '：' + speedText; }
                        if (barFill) { barFill.style.width = pct.toFixed(1) + '%'; }
                        progress.hidden = false;
                    }
                    function finishProgress() {
                        if (progress) { progress.hidden = true; }
                        if (head) { head.classList.remove('is-loading', 'oo-ui-pendingElement-pending'); }
                    }
                    function readJson(response) {
                        receivedBytes = 0;
                        var clen = Number(response.headers.get('Content-Length')) || 0;
                        if (clen > 0) { totalBytes = clen; }
                        showProgress();
                        if (!response.body || !response.body.getReader) { return response.json(); }
                        var reader = response.body.getReader();
                        var chunks = [], received = 0;
                        function pump() {
                            return reader.read().then(function (res) {
                                if (res.done) {
                                    receivedBytes = received;
                                    showProgress();
                                    return new Blob(chunks).text().then(function (text) {
                                        try { return JSON.parse(text); } catch (e) { return null; }
                                    });
                                }
                                chunks.push(res.value);
                                received += res.value.length;
                                receivedBytes = received;
                                showProgress();
                                return pump();
                            });
                        }
                        return pump();
                    }
                    function startFetch(append) {
                        var fetchUrl = url + (url.indexOf('?') >= 0 ? '&' : '?') + 'offset=' + offset + '&limit=10&_=' + Date.now();
                        fetch(fetchUrl, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                            .then(readJson)
                            .then(function (d) {
                                loading = false;
                                finishProgress();
                                if (!d || !d.ok) { if (!append) { showText(failText); } return; }
                                loaded = true;
                                total = Number(d.total) || total;
                                var items = d.items || [];
                                offset = Number(d.next_offset) || (offset + items.length);
                                render(items, append);
                                var badge = document.getElementById('cw-bell-badge');
                                if (badge) {
                                    if (Number(d.unread) > 0) { badge.textContent = Number(d.unread) > 99 ? '99+' : String(d.unread); }
                                    else { badge.remove(); }
                                }
                            })
                            .catch(function () {
                                loading = false;
                                finishProgress();
                                if (!append) { showText(failText); }
                            });
                    }
                    function load(append) {
                        if (loading) { return; }
                        if (append && total > 0 && offset >= total) { return; }
                        loading = true;
                        if (!append) {
                            if (head) { head.classList.add('is-loading', 'oo-ui-pendingElement-pending'); }
                            offset = 0;
                            list.innerHTML = '<div class="cw-bell-loading"><div class="cw-bell-skel-text">' + <?= json_encode(cwModText('mod_loading_notifications', '正在加载中，请不要点刷新。', 'Loading. Please do not refresh.')) ?> + '</div><div class="cw-bell-progress" id="cw-bell-progress"><div class="cw-bell-bar"><div class="cw-bell-bar-fill" id="cw-bell-bar-fill"></div></div><div class="cw-bell-progress-meta" id="cw-bell-progress-meta"></div></div></div>';
                            progress = document.getElementById('cw-bell-progress');
                            progressMeta = document.getElementById('cw-bell-progress-meta');
                            barFill = document.getElementById('cw-bell-bar-fill');
                            startedAt = Date.now(); totalBytes = 0; receivedBytes = 0;
                            showProgress();
                            var headUrl = url + (url.indexOf('?') >= 0 ? '&' : '?') + 'offset=0&limit=10&_=' + Date.now();
                            fetch(headUrl, {method: 'HEAD', credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                                .then(function (r) { totalBytes = Number(r.headers.get('Content-Length')) || 0; startedAt = Date.now(); receivedBytes = 0; showProgress(); })
                                .catch(function () {})
                                .then(function () { startFetch(false); });
                            return;
                        }
                        startFetch(true);
                    }
                    list.addEventListener('scroll', function () {
                        if (!p.hidden && !loading && total > 0 && offset < total && list.scrollTop + list.clientHeight >= list.scrollHeight - 30) { load(true); }
                    });
                    b.addEventListener('click', function (e) {
                        e.stopPropagation();
                        var open = p.hidden;
                        setOpen(open);
                    });
                    document.addEventListener('click', function (e) {
                        if (!p.hidden && !p.contains(e.target) && !b.contains(e.target)) { setOpen(false); }
                    });
                    document.addEventListener('keydown', function (e) {
                        if (e.key === 'Escape') { setOpen(false); }
                    });
                })();
                </script>
                <?php if (function_exists('can') && can('moderate')): ?>
                <div class="cw-review-toast" id="cw-review-toast" hidden>
                    <button type="button" class="cw-review-toast-close" id="cw-review-toast-close" aria-label="<?= h(cwModText('trans_review_popup_close', '关闭', 'Close')) ?>">×</button>
                    <div class="cw-review-toast-title"><?= h(cwModText('trans_review_popup_title', '翻译待审核', 'Translations awaiting review')) ?></div>
                    <div class="cw-review-toast-body"><strong id="cw-review-toast-count">0</strong> <?= h(cwModText('trans_review_popup_body', '条翻译贡献等待审核', 'translation contributions awaiting review')) ?></div>
                    <a class="mw-btn mw-btn-primary cw-review-toast-link" id="cw-review-toast-link" href="<?= h(linkTo('translationreview')) ?>"><?= h(cwModText('trans_review_popup_action', '立即审核', 'Review now')) ?></a>
                </div>
                <script>
                (function () {
                    var toast = document.getElementById('cw-review-toast');
                    var countEl = document.getElementById('cw-review-toast-count');
                    var link = document.getElementById('cw-review-toast-link');
                    var close = document.getElementById('cw-review-toast-close');
                    if (!toast || !countEl || !link) { return; }
                    var url = <?= json_encode(linkTo('translationreview')) ?>;
                    var lastSig = '';
                    try { lastSig = String(sessionStorage.getItem('cwReviewLastSig') || ''); } catch (e) {}
                    function show(n) {
                        countEl.textContent = String(n);
                        toast.hidden = false;
                        toast.classList.add('is-visible');
                    }
                    function hide() { toast.hidden = true; toast.classList.remove('is-visible'); }
                    if (close) { close.addEventListener('click', hide); }
                    function poll() {
                        var u = url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=count&_=' + Date.now();
                        fetch(u, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                            .then(function (r) { return r.json(); })
                            .then(function (d) {
                                if (!d || !d.ok) { return; }
                                var n = Number(d.count) || 0;
                                var t = (d.latest && d.latest[0] && d.latest[0].time) ? Number(d.latest[0].time) : 0;
                                var sig = n + '|' + t;
                                if (n <= 0) { hide(); }
                                else if (sig !== lastSig) { show(n); }
                                lastSig = sig;
                                try { sessionStorage.setItem('cwReviewLastSig', sig); } catch (e) {}
                            })
                            .catch(function () {});
                    }
                    poll();
                    setInterval(poll, 15000);
                })();
                </script>
                <style>
                .cw-review-toast { position:fixed; right:16px; bottom:16px; z-index:10050; width:min(320px,calc(100vw - 32px)); box-sizing:border-box; background:var(--bg-page,#fff); border:1px solid var(--border,#a2a9b1); border-top:3px solid #2563eb; border-radius:4px; box-shadow:0 10px 30px rgba(0,0,0,.22); padding:12px 34px 12px 14px; font-size:13px; }
                .cw-review-toast.is-visible { animation:cwReviewIn .18s ease-out; }
                .cw-review-toast-close { position:absolute; top:4px; right:6px; width:26px; height:26px; border:0; background:transparent; font-size:20px; line-height:1; cursor:pointer; color:var(--text-subtle,#54595d); }
                .cw-review-toast-title { font-weight:700; font-size:14px; margin-bottom:4px; }
                .cw-review-toast-body { color:var(--text,#202122); margin-bottom:9px; }
                .cw-review-toast-link { display:inline-block; text-decoration:none; }
                @keyframes cwReviewIn { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:translateY(0); } }
                </style>
                <?php endif; ?>
                <?php if (!empty($_SESSION['user'])): ?>
                    <a href="<?= h(cwUserProfileUrl((string)$_SESSION['user'])) ?>" class="mw-header-link cw-header-user"><img class="cw-header-avatar" src="<?= h(linkTo('avatar', ['u' => (string)$_SESSION['user']])) ?>" alt="" width="22" height="22"><?= h($_SESSION['user']) ?></a>
                    <form method="post" action="<?= h(linkTo('logout')) ?>" style="display:inline;margin:0;">
                        <?= csrfField() ?>
                        <button type="submit" class="mw-header-link" style="background:none;border:0;padding:0;font:inherit;color:inherit;cursor:pointer;"><?= h($lang['logout'] ?? '退出') ?></button>
                    </form>
                <?php else: ?>
                    <a href="<?= linkTo('login') ?>" class="mw-header-link"><?= h($lang['login'] ?? '登录') ?></a>
                    <a href="<?= linkTo('register') ?>" class="mw-header-link"><?= h($lang['register'] ?? '注册') ?></a>
                <?php endif; ?>
                <?php
                $__langCode = (string)($GLOBALS['langCode'] ?? 'zh-hans');
                $__langZh = str_starts_with($__langCode, 'zh');
                $__langUi = [
                    'search' => $__langZh ? '搜索语言' : 'Search languages',
                    'suggested' => $__langZh ? '建议的语言' : 'Suggested languages',
                    'all' => $__langZh ? '所有语言' : 'All languages',
                    'empty' => $__langZh ? '没有找到语言' : 'No languages found',
                    'close' => $__langZh ? '关闭' : 'Close',
                ];
                $__langSuggested = ['zh-hans','zh-hant','zh-hk','zh-tw','hak','yue','nan','wuu','en','ja','ko'];
                $__langCurrent = $GLOBALS['langs'][$__langCode] ?? [];
                ?>
                <button type="button" class="mw-lang-btn" id="cw-lang-btn" aria-haspopup="dialog" aria-expanded="false" aria-controls="cw-lang-modal" aria-label="<?= h(t('select_language', '选择语言')) ?>">
                    <span class="mw-lang-btn-mark" aria-hidden="true">文A</span>
                    <span class="mw-lang-btn-text"><?= h($__langCurrent['native'] ?? $__langCode) ?></span>
                    <svg class="mw-lang-btn-caret" viewBox="0 0 12 12" width="10" height="10" aria-hidden="true"><path d="M2 4l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>
                </button>
                <div class="cw-lang-modal" id="cw-lang-modal" hidden>
                    <div class="cw-lang-dialog" role="dialog" aria-modal="true" aria-labelledby="cw-lang-title">
                        <div class="cw-lang-top">
                            <div class="cw-lang-head-wrap">
                                <div class="cw-lang-head-skel cw-lang-skel" aria-hidden="true"></div>
                                <div class="cw-lang-head">
                                    <h2 id="cw-lang-title"><span class="cw-lang-title-text"><?= h(t('select_language', '选择语言')) ?></span></h2>
                                    <button type="button" class="cw-lang-close" data-lang-close aria-label="<?= h($__langUi['close']) ?>">×</button>
                                </div>
                            </div>
                            <div class="cw-lang-search">
                                <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12.5 12.5l4 4" stroke="currentColor" stroke-width="1.6"/></svg>
                                <input type="search" id="cw-lang-search" autocomplete="off" spellcheck="false" placeholder="<?= h($__langUi['search']) ?>" aria-label="<?= h($__langUi['search']) ?>">
                                <div class="cw-lang-search-skel cw-lang-skel" aria-hidden="true"></div>
                            </div>
                        </div>
                        <div class="cw-lang-list" id="cw-lang-list">
                            <section class="cw-lang-group" data-lang-group="suggested">
                                <h3><?= h($__langUi['suggested']) ?></h3>
                                <div class="cw-lang-grid">
                                <?php foreach (($GLOBALS['langs'] ?? []) as $code => $info): if (!in_array($code, $__langSuggested, true)) continue; ?>
                                    <a class="cw-lang-item<?= $__langCode === $code ? ' is-current' : '' ?>" href="?lang=<?= h(rawurlencode($code)) ?>" data-lang="<?= h($code) ?>" data-search="<?= h(mb_strtolower(($info['native'] ?? $code) . ' ' . ($info['name'] ?? '') . ' ' . $code)) ?>">
                                        <span><?= h($info['native'] ?? $code) ?></span><small><?= h($info['name'] ?? '') ?></small>
                                    </a>
                                <?php endforeach; ?>
                                </div>
                            </section>
                            <section class="cw-lang-group" data-lang-group="all">
                                <h3><?= h($__langUi['all']) ?></h3>
                                <div class="cw-lang-grid">
                                <?php foreach (($GLOBALS['langs'] ?? []) as $code => $info): ?>
                                    <a class="cw-lang-item<?= $__langCode === $code ? ' is-current' : '' ?>" href="?lang=<?= h(rawurlencode($code)) ?>" data-lang="<?= h($code) ?>" data-search="<?= h(mb_strtolower(($info['native'] ?? $code) . ' ' . ($info['name'] ?? '') . ' ' . $code)) ?>">
                                        <span><?= h($info['native'] ?? $code) ?></span><small><?= h($info['name'] ?? '') ?></small>
                                    </a>
                                <?php endforeach; ?>
                                </div>
                            </section>
                            <p class="cw-lang-empty" id="cw-lang-empty" hidden><?= h($__langUi['empty']) ?></p>
                        </div>
                    </div>
                </div>
                <a href="<?= linkTo('settings') ?>" class="mw-header-link mw-header-icon" title="<?= h(t('header_settings', '设置')) ?>">
                    <img class="cw-icon cw-icon-settings" src="resources/icon-settings.svg" alt="">
                </a>
                <button type="button" class="mw-icon-btn cw-tools-toggle" id="cw-tools-toggle"
                        aria-label="<?= h(t('header_tools', '工具')) ?>" aria-controls="mw-rightbar" aria-expanded="false">
                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">
                        <path d="M3 5h18M3 12h18M3 19h18" fill="none" stroke="currentColor"
                              stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </button>
            </div>
        </div>
    </header>
    <div class="cw-tools-mask" aria-hidden="true"></div>

    
    <div class="mw-content-wrapper">
        <main class="mw-content" id="mw-content">
