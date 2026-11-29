<?php

$GLOBALS['pageTitle'] = function_exists('t') ? t('license_title', 'Licenses') : 'Licenses';
if (!in_array((string)($GLOBALS['langCode'] ?? 'zh-hans'), ['zh-hans','zh-hant','zh-hk','zh-tw'], true)) { $GLOBALS['cwSkipUiTranslate'] = true; }


function cwMdRender(string $md): string
{
    $lines = preg_split("/\r\n|\n|\r/", $md);
    $out   = [];
    $inUl  = false;
    $inOl  = false;
    $inP   = false;

    $closeAll = function () use (&$out, &$inUl, &$inOl, &$inP) {
        if ($inUl) { $out[] = '</ul>'; $inUl = false; }
        if ($inOl) { $out[] = '</ol>'; $inOl = false; }
        if ($inP)  { $out[] = '</p>';  $inP  = false; }
    };

    foreach ($lines as $raw) {
        $line = rtrim($raw);
        if (trim($line) === '') { $closeAll(); continue; }

        if (preg_match('/^-{3,}$/', trim($line))) {
            $closeAll();
            $out[] = '<hr class="cw-lic-hr">';
            continue;
        }
        if (preg_match('/^#\s+(.+)$/u', $line, $m)) {
            $closeAll();
            $out[] = '<h2 class="cw-lic-h2">' . cwMdInline($m[1]) . '</h2>';
            continue;
        }
        if (preg_match('/^##\s+(.+)$/u', $line, $m)) {
            $closeAll();
            $out[] = '<h3 class="cw-lic-h3">' . cwMdInline($m[1]) . '</h3>';
            continue;
        }
        if (preg_match('/^###\s+(.+)$/u', $line, $m)) {
            $closeAll();
            $out[] = '<h4 class="cw-lic-h4">' . cwMdInline($m[1]) . '</h4>';
            continue;
        }
        if (preg_match('/^\|(.+)\|$/u', $line, $m)) {
            $closeAll();
            $cells = array_map('trim', explode('|', trim($m[1], '|')));
            if (implode('', $cells) === '' || preg_match('/^[-: ]+$/', implode('', $cells))) {
                continue;
            }
            $out[] = '<tr>' . implode('', array_map(fn($c) => '<td>' . cwMdInline($c) . '</td>', $cells)) . '</tr>';
            continue;
        }
        if (preg_match('/^[-*]\s+(.+)$/u', $line, $m)) {
            if (!$inUl) { $closeAll(); $out[] = '<ul class="cw-lic-ul">'; $inUl = true; }
            $out[] = '<li>' . cwMdInline($m[1]) . '</li>';
            continue;
        }
        if (preg_match('/^\d+\.\s+(.+)$/u', $line, $m)) {
            if (!$inOl) { $closeAll(); $out[] = '<ol class="cw-lic-ol">'; $inOl = true; }
            $out[] = '<li>' . cwMdInline($m[1]) . '</li>';
            continue;
        }
        
        
        if (preg_match('/^\*\*([^*]+)\*\*$/', trim($line), $m)) {
            $closeAll();
            $out[] = '<p class="cw-lic-subhead"><strong>' . h($m[1]) . '</strong></p>';
            continue;
        }
        if (($inUl || $inOl) && preg_match('/^\s{2,}(.+)$/u', $line, $m)) {
            $out[] = '<li class="cw-lic-sub">' . cwMdInline($m[1]) . '</li>';
            continue;
        }

        if (!$inP) { $closeAll(); $out[] = '<p class="cw-lic-p">'; $inP = true; }
        $out[] = cwMdInline($line);
    }
    $closeAll();

    $html = implode("\n", $out);
    return preg_replace('#((?:<tr>.+?</tr>\n?)+)#s', '<table class="cw-lic-table">$1</table>', $html) ?? $html;
}

function cwMdInline(string $s): string
{
    $s = h($s);
    $s = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/u', function ($m) {
        return '<a href="' . $m[2] . '" rel="noopener noreferrer" target="_blank">' . $m[1] . '</a>';
    }, $s) ?? $s;
    $s = preg_replace_callback('/(^|[^"\'>])(https?:\/\/[^\s<]+)/u', function ($m) {
        return $m[1] . '<a href="' . $m[2] . '" rel="noopener noreferrer" target="_blank">' . $m[2] . '</a>';
    }, $s) ?? $s;
    $s = preg_replace('/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $s) ?? $s;
    $s = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $s) ?? $s;
    return $s;
}


function cwLicenseDocs(): array
{
    $out = [];
    foreach (glob(CODEX_ROOT . '/licenses/*.md') ?: [] as $f) {
        $base = basename($f, '.md');
        $raw  = (string)@file_get_contents($f);
        if ($raw === '') { continue; }
        $title = $base;
        if (preg_match('/^\s*#\s+(.+)$/mu', $raw, $m)) { $title = trim($m[1]); }
        $out[$base] = [
            'file'  => $f,
            'slug'  => $base,
            'title' => $title,
            'md'    => $raw,
            'size'  => strlen($raw),
        ];
    }
    uksort($out, fn($a, $b) => strcmp($a, $b));
    return $out;
}

$docs = cwLicenseDocs();
$want = trim((string)($_GET['doc'] ?? ''));
if ($want === '' || !isset($docs[$want])) { $want = 'GPL-3.0'; }
if (!isset($docs[$want]) && $docs) { $want = array_key_first($docs); }
$__lang = (string)($GLOBALS['langCode'] ?? 'zh-hans');
if (!in_array($__lang, ['zh-hans', 'zh-hant', 'zh-hk', 'zh-tw'], true) && isset($docs[$want . '.en'])) {
    $want .= '.en';
}

$fUser = (string)($_SESSION['user'] ?? '');
$fAll  = function_exists('cwFontCatalog') ? cwFontCatalog() : [];
$fCur  = function_exists('cwFontCurrent') ? cwFontCurrent() : '';

require CODEX_ROOT . '/Skins/default/header.php';
?>

<div class="mw-page-title"><?= h(t('license_title', 'Licenses')) ?></div>
<div class="mw-page-sub">
    <span><strong><?= h(sprintf(t('license_core', 'Core license: %s (only)'), 'GPL-3.0-or-later')) ?></strong></span>
    <span>·</span>
    <span><?= h(t('license_content_note', 'Content CC BY-SA 4.0 · all fonts are open-source licensed (OFL / Apache-2.0 / CC BY-SA 4.0)')) ?></span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('license')) ?>"><?= h(t('license_title', 'Licenses')) ?></a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= h(linkTo('special')) ?>"><?= h(t('special', '特殊页面')) ?></a>
    <a class="mw-page-tab" href="<?= h(linkTo('version')) ?>"><?= h(t('version', 'Version information')) ?></a>
</div>

<?php if ($fAll): ?>
<section class="cw-lic-fontsec">
    <div class="cw-lic-fontsec-head">
        <h3 class="cw-lic-h3"><?= h(t('license_ui_fonts', 'Interface fonts')) ?></h3>
        <span class="cw-lic-fontsec-note"><?= h(t('license_fonts_note', 'All open-source fonts (OFL / Apache-2.0 / CC BY-SA 4.0), no commercial fonts')) ?></span>
    </div>

    <?php if ($fUser === ''): ?>
        <div class="cw-lic-fontlock"><?= h(t('license_fontlock', 'You can switch fonts without logging in; the choice is stored only in this browser and resets after clearing browser data.')) ?></div>
    <?php endif; ?>

    <div class="cw-lic-fontgrid">
        <?php foreach ($fAll as $k => $f): ?>
        <button type="button"
                class="cw-fontitem cw-lic-fontitem<?= $k === $fCur ? ' is-on' : '' ?>"
                data-font="<?= h((string)$k) ?>"
                style="font-family:<?= h((string)$f['stack']) ?>">
            <span class="cw-fontitem-name"><?= h((string)$f['label']) ?><span class="cw-cdn-dot" data-dot="<?= h((string)$k) ?>" title="<?= h(t('license_cdn_checking', 'Checking CDN')) ?>"></span></span>
            <span class="cw-fontitem-kind"><?= h((string)$f['kind']) ?></span>
            <span class="cw-fontitem-note"><?= h((string)$f['note']) ?></span>
        </button>
        <?php endforeach; ?>
    </div>

    <div class="cw-lic-fontmsg" id="cw-lic-fontmsg">
        <?= h(sprintf(t('license_current_font', 'Current font: %s; click any item to switch instantly'), (string)($fAll[$fCur]['label'] ?? $fCur))) ?>
    </div>
</section>

<script>
(function () {
    var grid = document.querySelector('.cw-lic-fontgrid');
    var msg = document.getElementById('cw-lic-fontmsg');
    if (!grid || !msg) { return; }

    var logged = <?= $fUser !== '' ? 'true' : 'false' ?>;
    var fonts = <?= json_encode(array_map(fn($v) => [
        'css' => $v['css'],
        'css_extra' => array_values((array)($v['css_extra'] ?? [])),
        'stack' => $v['stack'],
        'label' => $v['label'],
        'sri' => (string)($v['sri'] ?? ''),
    ], $fAll), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;


    var current = <?= json_encode($fCur) ?>;

    function ensureCss(key) {
        var f = fonts[key];
        if (!f) { return; }
        var urls = [f.css].concat(f.css_extra || []);
        urls.forEach(function (href, i) {
            if (!href) { return; }
            var slot = key + '-' + i;
            var sel = 'link[data-cwfont="' + slot + '"]';
            if (document.querySelector(sel)) { return; }
            var l = document.createElement('link');
            l.rel = 'stylesheet';
            l.href = href;
            l.crossOrigin = 'anonymous';
            l.referrerPolicy = 'no-referrer';
            if (i === 0 && f.sri) { l.integrity = f.sri; }
            l.setAttribute('data-cwfont', slot);
            document.head.appendChild(l);
        });
    }

    function apply(key) {
        var f = fonts[key];
        if (!f) { return; }
        ensureCss(key);
        document.documentElement.style.setProperty('--cw-font-body', f.stack);
        document.documentElement.style.setProperty('--cw-font-head', f.stack);
    }

    function mark(key) {
        grid.querySelectorAll('.cw-fontitem').forEach(function (o) {
            o.classList.toggle('is-on', o.dataset.font === key);
        });
    }


    if (!logged) {
        try {
            var saved = localStorage.getItem('codexwiki_font');
            if (saved && fonts[saved]) { apply(saved); current = saved; mark(saved); }
        } catch (e) {}
    }




    var keys = Object.keys(fonts);
    var total = keys.length;
    var doneCount = 0, okCount = 0, badList = [];

    function markDot(key, state, tip) {
        var dot = document.querySelector('.cw-cdn-dot[data-dot="' + key + '"]');
        if (!dot) { return; }
        dot.classList.remove('is-wait', 'is-ok', 'is-bad');
        dot.classList.add(state);
        dot.title = tip;
    }

    function finish() {
        if (doneCount < total) { return; }
        if (badList.length >= 5) {
            msg.innerHTML = '字体 CDN 有 <strong class="cw-cdn-bad">' + badList.length
                + '</strong> 个端点没正常返回：' + badList.slice(0, 6).join('、')
                + (badList.length > 6 ? ' 等' : '')
                + '。这么多一起失败，多数是当前网络到 jsdelivr 不通，不一定是被劫持。';
        } else if (badList.length) {
            var lbl = fonts[current] ? fonts[current].label : current;
            msg.textContent = '当前字体：' + lbl + '，点任意一项即时切换（' + okCount
                + ' 个正常，' + badList.length + ' 个没加载上，多半是网络波动）';
        } else {
            var lbl = fonts[current] ? fonts[current].label : current;
            msg.textContent = '当前字体：' + lbl + '，点任意一项即时切换（' + okCount + ' 个 CDN 端点全部正常）';
        }
    }

    function loadOne(key) {
        if (document.querySelector('link[data-cwfont-probe="' + key + '"]')) { doneCount++; okCount++; finish(); return; }
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = fonts[key].css;
        link.crossOrigin = 'anonymous';
        link.referrerPolicy = 'no-referrer';
        if (fonts[key].sri) { link.integrity = fonts[key].sri; }
        link.setAttribute('data-cwfont-probe', key);
        markDot(key, 'is-wait', '正在请求 CDN…');
        link.addEventListener('load', function () {
            doneCount++; okCount++;
            markDot(key, 'is-ok', 'CDN 已返回正常样式表');
            finish();
        });
        link.addEventListener('error', function () {


            if (link.integrity) {
                var retry = document.createElement('link');
                retry.rel = 'stylesheet';
                retry.href = fonts[key].css;
                retry.crossOrigin = 'anonymous';
                retry.referrerPolicy = 'no-referrer';
                retry.setAttribute('data-cwfont-probe', key);
                retry.addEventListener('load', function () {
                    doneCount++; okCount++;
                    markDot(key, 'is-ok', 'CDN 正常返回（内容与校验值不符，已降级加载）');
                    finish();
                });
                retry.addEventListener('error', function () {
                    doneCount++; badList.push(fonts[key] ? fonts[key].label : key);
                    markDot(key, 'is-bad', 'CDN 未返回内容，可能被拦截或被替换');
                    finish();
                });
                document.head.appendChild(retry);
                return;
            }
            doneCount++; badList.push(fonts[key] ? fonts[key].label : key);
            markDot(key, 'is-bad', 'CDN 未返回内容，可能被拦截或被替换');
            finish();
        });
        document.head.appendChild(link);
    }

    var queue = keys.slice();
    var timer = setInterval(function () {
        if (!queue.length) { clearInterval(timer); return; }
        for (var i = 0; i < 4 && queue.length; i++) { loadOne(queue.shift()); }
    }, 120);

    grid.querySelectorAll('.cw-fontitem').forEach(function (item) {
        item.addEventListener('click', function () {
            var key = item.dataset.font;


            try { localStorage.setItem('codexwiki_font', key); } catch (e) {}

            apply(key);
            mark(key);
            msg.textContent = '已切换到「' + fonts[key].label + '」';

            if (!logged) {
                msg.textContent = '已切换到「' + fonts[key].label + '」，仅保存在本机浏览器';
                return;
            }

            var fd = new FormData();
            fd.append('font', key);
            fd.append('_csrf', <?= json_encode(csrfToken()) ?>);
            fetch('?r=fontset', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d.ok) { msg.textContent = '已在本机切换，但保存到账号失败：' + (d.error || '未知错误'); }
                })
                .catch(function () { msg.textContent = '已在本机切换，保存到账号失败，检查网络'; });
        });
    });
})();
</script>
<?php endif; ?>

<?php
if (isset($docs[$want]) && !cwUiUsesChinese()) {
    $enFile = CODEX_ROOT . '/licenses/' . $docs[$want]['slug'] . '.en.md';
    if (is_file($enFile)) {
        $docs[$want]['file'] = $enFile;
        $docs[$want]['md'] = (string)@file_get_contents($enFile);
        $docs[$want]['size'] = (int)@filesize($enFile);
    }
}
?>
<?php if (isset($docs[$want])): ?>
<div class="cw-lic-body cw-lic-single">
    <div class="cw-lic-head">
        <span class="cw-lic-file">licenses/<?= h($docs[$want]['slug']) ?>.md</span>
        <span class="cw-lic-mtime"><?= h(date('Y-m-d H:i', (int)@filemtime($docs[$want]['file']))) ?> · <?= number_format($docs[$want]['size'] / 1024, 1) ?> KB</span>
    </div>
    <div class="cw-lic-content">
        <?= cwMdRender($docs[$want]['md']) ?>
    </div>
</div>
<?php else: ?>
<div class="mw-notice mw-notice-warning"><div>licenses 目录为空，请重新解压安装包。</div></div>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
