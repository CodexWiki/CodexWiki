<?php
global $page;

$__postTranslate = !empty($_GET['posttranslate']);
$__pageTranslate = !empty($_GET['pagtranslate']);
$__postId = (string)($_GET['post'] ?? '');
$__pageTitle = trim((string)($_GET['page'] ?? ''));
$__lang   = (string)($_GET['tlang'] ?? '');
if ($__pageTranslate && $__pageTitle !== '') {
    if (!isLoggedIn()) { requireLogin(linkTo('editloading', ['pagtranslate' => 1, 'page' => $__pageTitle, 'tlang' => $__lang])); }
    $editUrl = linkTo('posttranslate', ['page' => $__pageTitle, 'tlang' => $__lang]);
    $title = t('posttranslate_loading_title', '正在准备翻译编辑器');
} elseif ($__postTranslate && preg_match('/^[a-f0-9]{12}$/', $__postId)) {
    if (!isLoggedIn()) { requireLogin(linkTo('editloading', ['posttranslate' => 1, 'post' => $__postId, 'tlang' => $__lang])); }
    $editUrl = linkTo('posttranslate', ['post' => $__postId, 'tlang' => $__lang]);
    $title = t('posttranslate_loading_title', '正在准备翻译编辑器');
} else {
    if (!isLoggedIn()) { requireLogin(); }
    if (!canEditTitle($page)) {
        header('Location: ' . linkTo('edit', ['page' => $page]));
        exit;
    }
    $editUrl = linkTo('edit', ['page' => $page]);
    $title = t('edit_loading_title', '正在准备编辑页');
}
$GLOBALS['pageTitle'] = $title;
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?= h($GLOBALS['langCode'] ?? 'zh-hans') ?>" dir="<?= h($GLOBALS['langDir'] ?? 'ltr') ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?></title>
<style>
:root { color-scheme: light dark; }
body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; background:#f8f9fa; color:#202122; font:15px/1.6 system-ui,-apple-system,"Segoe UI",sans-serif; }
.cw-load { width:min(360px,80vw); text-align:center; }
.cw-load-logo { width:44px; height:44px; object-fit:contain; margin-bottom:14px; }
.cw-load h1 { font-size:22px; line-height:1.25; margin:0 0 8px; font-weight:600; }
.cw-load p { margin:0 0 18px; color:#54595d; font-size:13.5px; min-height:1.5em; }
.cw-track { height:6px; border-radius:3px; background:#eaecf0; overflow:hidden; }
.cw-fill { height:100%; width:0; background:#36c; transition:width .18s ease; }
.cw-pct { margin-top:9px; color:#72767d; font-size:12.5px; font-variant-numeric:tabular-nums; }
@media (prefers-color-scheme:dark) { body { background:#101418; color:#e8eaed; } .cw-track { background:#2a3038; } .cw-load p,.cw-pct { color:#9aa0a6; } .cw-fill { background:#6ea8fe; } }
</style>
</head>
<body>
<div class="cw-load">
    <img class="cw-load-logo" src="resources/logo.png" alt="">
    <h1><?= h($title) ?></h1>
    <p id="cw-load-status">正在准备编辑环境…</p>
    <div class="cw-track"><div class="cw-fill" id="cw-load-fill"></div></div>
    <div class="cw-pct" id="cw-load-pct">0%</div>
</div>
<script>
(function () {
    var url = <?= json_encode($editUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var fill = document.getElementById('cw-load-fill');
    var pct = document.getElementById('cw-load-pct');
    var status = document.getElementById('cw-load-status');
    var read = 0, total = 0, closing = false;
    var started = Date.now();
    var minMs = 1200;
    function set(n, text) {
        if (n < 0) n = 0;
        if (n > 100) n = 100;
        fill.style.width = n + '%';
        pct.textContent = Math.round(n) + '%';
        if (text) status.textContent = text;
    }
    function finish() {
        if (closing) return;
        closing = true;
        set(100, '编辑页已就绪，正在打开…');
        var wait = Math.max(0, minMs - (Date.now() - started));
        setTimeout(function () { location.replace(url); }, wait);
    }
    set(8, '正在准备编辑环境…');
    if (!window.fetch) { setTimeout(finish, 500); return; }
    fetch(url, {credentials: 'same-origin', cache: 'no-store'}).then(function (res) {
        set(30, '正在载入编辑页…');
        total = Number(res.headers.get('content-length') || 0);
        if (!res.ok || !res.body || !res.body.getReader) {
            return res.text();
        }
        var reader = res.body.getReader();
        function pump() {
            return reader.read().then(function (r) {
                if (r.done) return;
                read += r.value ? r.value.length : 0;
                if (total > 0) set(30 + Math.min(60, (read / total) * 60), '正在载入编辑页…');
                else set(52, '正在载入编辑页…');
                return pump();
            });
        }
        return pump();
    }).then(function () {
        set(94, '正在初始化编辑器…');
        finish();
    }).catch(function () {
        set(80, '直接打开编辑页…');
        finish();
    });
})();
</script>
</body>
</html>
