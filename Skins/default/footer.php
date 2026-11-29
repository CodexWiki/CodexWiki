        </main>

        <?php require CODEX_ROOT . '/Skins/default/toolbar.php'; ?>
    </div>

    
    <?php $GLOBALS['hooks']->run('SkinAfterContent', [&$GLOBALS['pageTitle']]); ?>
<footer class="mw-footer">
        <div class="mw-footer-inner">
            <?php
            // 初始页面标题跟随语言生成；老站点若仍是中文初始页，则回退到中文标题，避免 404。
            $__footerTitle = static function (string $key, string $zhFallback): string {
                $tr = t($key, $zhFallback);
                if (function_exists('cwPageExists')) {
                    if ($tr !== $zhFallback && cwPageExists($tr)) { return $tr; }
                    if (cwPageExists($zhFallback)) { return $zhFallback; }
                }
                return $tr;
            };
            $__privacyPage = $__footerTitle('footer_privacy', '隐私政策');
            $__aboutPage   = $__footerTitle('footer_about', '关于CodexWiki');
            $__disclaimerPage = $__footerTitle('footer_disclaimer', '免责声明');
            $__termsPage   = $__footerTitle('footer_terms', '使用条款');
            ?>
            <ul class="mw-footer-links">
                <li><a href="<?= linkTo('view', ['page' => $__privacyPage]) ?>"><?= h(t('footer_privacy', '隐私政策')) ?></a></li>
                <li><a href="<?= linkTo('view', ['page' => $__aboutPage]) ?>"><?= h(t('footer_about', '关于 CodexWiki')) ?></a></li>
                <li><a href="<?= linkTo('view', ['page' => $__disclaimerPage]) ?>"><?= h(t('footer_disclaimer', '免责声明')) ?></a></li>
                <li><a href="<?= linkTo('view', ['page' => $__termsPage]) ?>"><?= h(t('footer_terms', '使用条款')) ?></a></li>
                <li><a href="<?= linkTo('license') ?>"><?= h(t('footer_license', '开源协议')) ?></a></li>
            </ul>
            <div class="mw-footer-copy-row">
                <?php if (hasBrand('footer-text')): ?>
                <p class="mw-footer-copy">
                    <?= brandImg('footer-text', 'mw-footer-copy-img', sprintf(t('footer_copyright_alt'), $cfg['site_name']), 'height:20px;width:auto;display:block;') ?>
                </p>
                <?php else: ?>
                <p class="mw-footer-copy">
                    &copy; 2026 <?= h($cfg['site_name']) ?>
                </p>
                <?php endif; ?>
                <?php
                $__viewUrl = function (string $v): string {
                    $q = $_GET;
                    unset($q['view']);
                    $q['view'] = $v;
                    return '?' . http_build_query($q);
                };
                $__curView = (string)($GLOBALS['cwView'] ?? 'auto');
                ?>
                <div class="mw-viewswitch">
                    <span><?= h(t('view_label', '视图')) ?>：</span>
                    <a href="<?= h($__viewUrl('mobile')) ?>" class="<?= $__curView === 'mobile' ? 'is-on' : '' ?>"><?= h(t('view_mobile', '手机版')) ?></a>
                    <a href="<?= h($__viewUrl('desktop')) ?>" class="<?= $__curView === 'desktop' ? 'is-on' : '' ?>"><?= h(t('view_desktop', '电脑版')) ?></a>
                </div>
                <?php if (($GLOBALS['cwView'] ?? 'auto') === 'mobile'): ?>
                <div class="mw-footer-badges">
                    <a class="mw-footer-badge" href="<?= linkTo('view', ['page' => $__aboutPage]) ?>"
                       title="<?= h(t('footer_powered', 'Powered by CodexWiki 自研引擎')) ?>">
                        <?php if (hasBrand('a3')): ?>
                        <?= brandImg('a3', 'mw-footer-badge-svg', 'Powered by CodexWiki', 'height:20px;width:auto;display:block;') ?>
                        <?php else: ?>
                        <img src="resources/a3.svg?v=<?= (int)@filemtime(CODEX_ROOT . '/resources/a3.svg') ?>" alt="Powered by CodexWiki" width="112.5" height="29" loading="lazy" decoding="async">
                        <?php endif; ?>
                    </a>
                </div>
                <?php else: ?>
                <div class="mw-footer-badges">
                    <a class="mw-footer-badge" href="https://www.gnu.org/licenses/gpl-3.0.html"
                       target="_blank" rel="noopener noreferrer"
                       title="<?= h(t('footer_gpl', 'GNU 通用公共许可证第 3 版（官网）')) ?>">
                        <img src="resources/a1.svg?v=<?= (int)@filemtime(CODEX_ROOT . '/resources/a1.svg') ?>" alt="GPL-3.0" width="133.6" height="29" loading="lazy" decoding="async">
                    </a>
                    <?php if (hasBrand('a2')): ?>
                    <a class="mw-footer-badge" href="<?= linkTo('view', ['page' => $__aboutPage]) ?>"
                       title="HWCFA">
                        <?= brandImg('a2', 'mw-footer-badge-svg', 'HWCFA', 'height:24px;width:auto;display:block;') ?>
                    </a>
                    <?php endif; ?>
                    <a class="mw-footer-badge<?= ($GLOBALS['cwView'] ?? 'auto') === 'mobile' ? ' is-cw-mini' : '' ?>" href="<?= linkTo('view', ['page' => $__aboutPage]) ?>"
                       title="<?= h(t('footer_powered')) ?>">
                        <?php if (($GLOBALS['cwView'] ?? 'auto') === 'mobile'): ?>
                        <span class="mw-badge-cw" aria-label="Powered by CodexWiki">CW</span>
                        <?php elseif (hasBrand('a3')): ?>
                        <?= brandImg('a3', 'mw-footer-badge-svg', 'Powered by CodexWiki', 'height:20px;width:auto;display:block;') ?>
                        <?php else: ?>
                        <span class="mw-footer-badge-text">Powered by <strong>CodexWiki</strong></span>
                        <?php endif; ?>
                    </a>
                    <a class="mw-footer-badge" href="https://creativecommons.org/licenses/by-sa/4.0/"
                       target="_blank" rel="noopener noreferrer"
                       title="<?= h(t('footer_cc', 'CC BY-SA 4.0 署名—相同方式共享（官网）')) ?>">
                        <img src="resources/a4.svg?v=<?= (int)@filemtime(CODEX_ROOT . '/resources/a4.svg') ?>" alt="CC BY-SA 4.0" width="76.6" height="29" loading="lazy" decoding="async">
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </footer>
</div>


<?php require __DIR__ . '/imageviewer.php'; ?>

<div class="mw-toast" id="mw-toast" role="status" aria-live="polite"></div>

<script src="resources/js/lang-picker.js?v=20261128m"></script>
<script>
function switchLang(v) {
    const u = new URL(location.href);
    u.searchParams.set('lang', v);
    location.href = u.toString();
}
function toast(msg) {
    const t = document.getElementById('mw-toast');
    t.textContent = msg;
    t.classList.add('show');
    clearTimeout(window.__toastTimer);
    window.__toastTimer = setTimeout(() => t.classList.remove('show'), 2000);
}
function toggleSidebar() {
    const sb = document.getElementById('mw-sidebar');
    if (window.matchMedia('(max-width: 760px)').matches) {
        sb.classList.toggle('open');
    } else {
        sb.classList.toggle('collapsed');
    }
}
function setTheme(t) {
    const root = document.documentElement;
    let v = t;
    if (t === 'auto') v = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    root.setAttribute('data-theme', v);
    localStorage.setItem('codexwiki_theme', t);
}
function setWidth(w) {
    const max = { narrow: '864px', standard: '960px', wide: '100%' }[w] || '960px';
    document.documentElement.style.setProperty('--content-max', max);
    localStorage.setItem('codexwiki_width', w);
}
function setFont(d) {
    let size = parseInt(localStorage.getItem('codexwiki_fontsize') || '16');
    if (d === 0) size = 16; else size += d;
    size = Math.max(12, Math.min(22, size));
    document.body.style.fontSize = size + 'px';
    localStorage.setItem('codexwiki_fontsize', size);
}
(function () {
    const t = localStorage.getItem('codexwiki_theme');
    if (t) setTheme(t);
    const w = localStorage.getItem('codexwiki_width');
    if (w) setWidth(w);
    const fs = localStorage.getItem('codexwiki_fontsize');
    if (fs) document.body.style.fontSize = fs + 'px';
})();
</script>

<script>

function setBarHidden(hidden) {
    document.body.classList.toggle('bar-hidden', !!hidden);
    try { localStorage.setItem('codexwiki_bar_hidden', hidden ? '1' : '0'); } catch (e) {}
    if (!hidden) {
        var tip = document.getElementById('mw-bar-restored');
        if (tip) {
            tip.classList.remove('is-off');
            void tip.offsetWidth;          // 重启动画
            tip.classList.add('is-on');
            setTimeout(function () { tip.classList.remove('is-on'); }, 2200);
        }
    }
}


(function () {
    function sameUrl(href) {
        try {
            var a = new URL(href, location.href);
            if (a.origin !== location.origin) { return false; }
            return a.pathname === location.pathname && a.search === location.search;
        } catch (e) { return false; }
    }
    document.addEventListener('click', function (ev) {
        if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) { return; }
        var a = ev.target && ev.target.closest ? ev.target.closest('a') : null;
        if (!a || !a.getAttribute('href')) { return; }
        var href = a.getAttribute('href');
        if (href.charAt(0) === '#') { return; }
        if (sameUrl(href)) { ev.preventDefault(); }
    }, false);
})();



function cwFingerprint(cb) {
    function toBytes(str) {
        var arr = new Uint8Array(str.length);
        for (var i = 0; i < str.length; i++) { arr[i] = str.charCodeAt(i) & 0xff; }
        return arr;
    }
    function fallback(str) {
        var h1 = 5381, h2 = 52711;
        for (var i = 0; i < str.length; i++) {
            var c = str.charCodeAt(i);
            h1 = ((h1 * 33) ^ c) >>> 0;
            h2 = ((h2 * 31) ^ c) >>> 0;
        }
        return ('00000000' + h1.toString(16)).slice(-8) + ('00000000' + h2.toString(16)).slice(-8);
    }
    var n = navigator, sc = screen, ua = n.userAgent || '';
    var sw = Math.min(sc.width || 0, sc.height || 0);
    var sh = Math.max(sc.width || 0, sc.height || 0);
    var parts = [
        ua, n.platform || '', n.language || '', String(n.hardwareConcurrency || 0),
        String(n.deviceMemory || 0), String(sw), String(sh),
        String(sc.colorDepth || 0), String(window.devicePixelRatio || 1),
        String(new Date().getTimezoneOffset()),
        String(n.maxTouchPoints || 0),
        String(window.innerWidth || 0), String(window.innerHeight || 0)
    ];
    try {
        var cv = document.createElement('canvas');
        cv.width = 220; cv.height = 40;
        var ctx = cv.getContext('2d');
        if (ctx) {
            ctx.textBaseline = 'top';
            ctx.font = '14px serif';
            ctx.fillStyle = '#f60';
            ctx.fillText('CodexWiki/指纹', 2, 2);
            parts.push((cv.toDataURL() || '').slice(-96));
        }
    } catch (e) {}
    var src = parts.join('|');
    try {
        if (window.crypto && crypto.subtle && crypto.subtle.digest) {
            crypto.subtle.digest('SHA-512', toBytes(src)).then(function (buf) {
                var hex = '';
                var u8 = new Uint8Array(buf);
                for (var i = 0; i < u8.length; i++) { hex += ('00' + u8[i].toString(16)).slice(-2); }
                cb(hex, 'sha512');
            }).catch(function () { cb(fallback(src), 'djb2'); });
            return;
        }
    } catch (e) {}
    cb(fallback(src), 'djb2');
}


function cwEnvCollect() {
    var flags = [], detail = {}, hard = [];
    function add(f, isHard) { if (flags.indexOf(f) === -1) { flags.push(f); } if (isHard && hard.indexOf(f) === -1) { hard.push(f); } }
    try {
        var ua = navigator.userAgent || '';
        var mobile = /Mobile|Android|iPhone|iPad|iPod|Windows Phone/i.test(ua);
        var touch = (navigator.maxTouchPoints || 0) > 0 || ('ontouchstart' in window) || (navigator.msMaxTouchPoints || 0) > 0;
        var dpr = window.devicePixelRatio || 1;
        var sw = Math.min(screen.width || 0, screen.height || 0);
        var sh = Math.max(screen.width || 0, screen.height || 0);

        detail = {
            screen: sw + 'x' + sh, dpr: dpr, touch: touch, mobile: mobile,
            outer: (window.outerWidth || 0) + 'x' + (window.outerHeight || 0),
            inner: (window.innerWidth || 0) + 'x' + (window.innerHeight || 0),
            lang: navigator.language || '', langs: (navigator.languages || []).join(','),
            platform: navigator.platform || '', cores: navigator.hardwareConcurrency || 0,
            mem: navigator.deviceMemory || 0, tz: '', webdriver: false,
            ua: ua.slice(0, 140)
        };

        if (navigator.webdriver === true) { add('webdriver', true); detail.webdriver = true; }
        if (/HeadlessChrome|PhantomJS|Selenium|WebDriver|Puppeteer|Playwright|Cypress|Nightmare|HtmlUnit/i.test(ua)) {
            add('automation-ua', true);
        }
        if (sw <= 0 || sh <= 0) { add('screen-zero', true); }
        if (!mobile && (window.outerWidth || 0) <= 0 && (window.outerHeight || 0) <= 0) {
            add('headless-window', true);
        }
        if (dpr <= 0 || dpr > 5) { add('dpr-anomaly', false); }
        if (mobile && !touch) { add('mobile-no-touch', false); }
        if (!mobile && touch && /Windows NT|Win64|WOW64/i.test(ua) && (navigator.maxTouchPoints || 0) === 0) {
            add('win-touch-mismatch', false);
        }
        if (!navigator.language || (navigator.languages && navigator.languages.length === 0)) {
            add('language-anomaly', false);
        }

        try {
            detail.tz = (Intl.DateTimeFormat().resolvedOptions().timeZone || '');
            if (!detail.tz) { add('timezone-missing', false); }
        } catch (e) { add('timezone-missing', false); }

        try {
            if (!mobile && navigator.plugins && navigator.plugins.length === 0) { add('plugins-empty', false); }
        } catch (e) {}

        try {
            if (!mobile && /Chrome\//.test(ua) && !/Edg\//.test(ua) && typeof window.chrome === 'undefined') {
                add('chrome-object-missing', false);
            }
        } catch (e) {}

        try {
            var gl = document.createElement('canvas').getContext('webgl');
            if (gl) {
                var ext = gl.getExtension('WEBGL_debug_renderer_info');
                var renderer = ext ? (gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) || '') : '';
                detail.webgl = renderer.slice(0, 90);
                if (/SwiftShader|llvmpipe|software rasterizer|Microsoft Basic Render/i.test(renderer)) {
                    add('software-renderer', false);
                }
            } else {
                add('webgl-missing', false);
            }
        } catch (e) {}

        try {
            localStorage.setItem('cw_env_t', '1');
            localStorage.removeItem('cw_env_t');
        } catch (e) { add('storage-blocked', false); }

        try {
            if (!navigator.cookieEnabled) { add('cookie-blocked', true); }
        } catch (e) {}
    } catch (e) { add('env-error', true); }

    try {
        var bg = getComputedStyle(document.documentElement).getPropertyValue('--bg').trim();
        if (!bg) { add('css-var-missing', true); }
    } catch (e) { add('css-var-missing', true); }

    try {
        document.cookie = 'CW_T=1;path=/;samesite=lax';
        if (document.cookie.indexOf('CW_T=') === -1) { add('cookie-blocked', true); }
        document.cookie = 'CW_T=;path=/;max-age=0';
    } catch (e) { add('cookie-blocked', true); }

    return { flags: flags, hard: hard, detail: detail };
}
window.cwEnvCollect = cwEnvCollect;

function cwEnvReport(flags, hard, detail) {
    cwFingerprint(function (fp, algo) {
        try {
            fetch(location.pathname + '?r=selfcheck', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    flags: flags, detail: detail,
                    url: location.href.slice(0, 200),
                    fingerprint: fp, algo: algo
                })
            });
        } catch (e) {}
    });
}

setTimeout(function () {
    var r = cwEnvCollect();
    ['resources/favicon.svg'].forEach(function (src) {
        var im = new Image();
        im.onerror = function () { if (r.flags.indexOf('asset-missing:' + src) === -1) { r.flags.push('asset-missing:' + src); } };
        im.src = src;
    });

    cwEnvReport(r.flags, r.hard, r.detail);

    // 只有明确的高风险项才提示；普通隐私设置差异不弹警告。
    if (!r.hard.length) { return; }
    var bar = document.createElement('div');
    bar.textContent = <?= json_encode(t('footer_env_alert', '检测到浏览器环境异常，写操作已限制')) ?>;
    bar.style.cssText = 'position:fixed;left:0;right:0;bottom:0;top:auto;z-index:900;background:#c0392b;color:#fff;'
                      + 'font:12px/1.6 -apple-system,sans-serif;padding:6px 12px;text-align:center;pointer-events:none';
    if (document.body) { document.body.appendChild(bar); }
}, 1600);

(function () {
    var btn  = document.getElementById('cw-tools-toggle');
    var mask = document.querySelector('.cw-tools-mask');
    if (!btn) { return; }
    function setOpen(open) {
        document.body.classList.toggle('cw-tools-open', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    btn.addEventListener('click', function () {
        setOpen(!document.body.classList.contains('cw-tools-open'));
    });
    if (mask) { mask.addEventListener('click', function () { setOpen(false); }); }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { setOpen(false); }
    });
    
    var bar = document.querySelector('.mw-rightbar');
    if (bar) {
        bar.addEventListener('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('a')) { setOpen(false); }
        });
    }
})();
(function () {
    try {
        if (localStorage.getItem('codexwiki_bar_hidden') === '1') {
            document.body.classList.add('bar-hidden');
        }
    } catch (e) {}
})();

(function () {
    var input = document.getElementById('mw-search-input');
    if (!input) { return; }
    var touched = false;
    ['pointerdown', 'touchstart', 'keydown'].forEach(function (ev) {
        input.addEventListener(ev, function () { touched = true; }, { once: true, passive: true });
    });
    if (input.form) {
        input.form.addEventListener('submit', function () { input.blur(); });
    }
    var onSearchPage = /(^|[?&])r=search(&|$)/.test(location.search);
    function settle() {
        if (touched || !onSearchPage) { return; }
        if (document.activeElement === input) { input.blur(); }
        if (window.scrollY > 0) { window.scrollTo(0, 0); }
    }
    window.addEventListener('load', function () {
        setTimeout(settle, 0);
        setTimeout(settle, 150);
        setTimeout(settle, 400);
    });
})();
</script>
<div id="mw-bar-restored" class="mw-bar-restored" role="status"><?= h(t('footer_toolbar_restored', '工具栏已恢复')) ?></div>


<div class="cw-dlg-mask" id="cw-dlg-mask" hidden>
    <div class="cw-dlg" role="dialog" aria-modal="true" aria-labelledby="cw-dlg-title">
        <div class="cw-dlg-title" id="cw-dlg-title"><?= h(t('dialog_tip', '提示')) ?></div>
        <div class="cw-dlg-body" id="cw-dlg-body"></div>
        <input class="cw-dlg-input" id="cw-dlg-input" type="text" hidden>
        <div class="cw-dlg-foot">
            <button type="button" class="mw-btn" id="cw-dlg-cancel"><?= h(t('dialog_cancel', '取消')) ?></button>
            <button type="button" class="mw-btn mw-btn-primary" id="cw-dlg-ok"><?= h(t('dialog_ok', '确定')) ?></button>
        </div>
    </div>
</div>

<style>
.cw-dlg-mask{position:fixed;inset:0;z-index:1000;display:flex;align-items:center;justify-content:center;
    padding:20px;background:rgba(0,0,0,.45)}
.cw-dlg-mask[hidden]{display:none}
.cw-dlg{width:min(420px,100%);max-height:80vh;display:flex;flex-direction:column;
    background:var(--bg,#fff);color:var(--text,#202122);border:1px solid var(--border,#a2a9b1);
    border-radius:8px;box-shadow:0 12px 40px rgba(0,0,0,.34);
    font:14px/1.6 var(--cw-font-body,inherit)}
.cw-dlg-title{padding:14px 16px 6px;font-weight:700;font-size:15px}
.cw-dlg-body{padding:0 16px 14px;overflow:auto;white-space:pre-wrap;word-break:break-word}
.cw-dlg-input{margin:0 16px 14px;padding:8px 10px;border:1px solid var(--border,#a2a9b1);
    border-radius:4px;background:var(--bg-input,#fff);color:var(--text,#202122);
    font:14px/1.4 var(--cw-font-body,inherit)}
.cw-dlg-input[hidden]{display:none}
.cw-dlg-foot{display:flex;justify-content:flex-end;gap:8px;padding:10px 16px;
    border-top:1px solid var(--border-light,#eaecf0)}
</style>

<script>
(function () {
    var mask = document.getElementById('cw-dlg-mask');
    var titleEl = document.getElementById('cw-dlg-title');
    var bodyEl = document.getElementById('cw-dlg-body');
    var inputEl = document.getElementById('cw-dlg-input');
    var okBtn = document.getElementById('cw-dlg-ok');
    var cancelBtn = document.getElementById('cw-dlg-cancel');
    if (!mask) { return; }

    var resolver = null;
    var mode = 'alert';

    function close(result) {
        mask.hidden = true;
        document.removeEventListener('keydown', onKey);
        var r = resolver;
        resolver = null;
        if (r) { r(result); }
    }

    function onKey(e) {
        if (e.key === 'Escape') {
            e.preventDefault();
            close(mode === 'prompt' ? null : false);
        } else if (e.key === 'Enter' && mask.hidden === false) {

            if (e.target === inputEl || mode !== 'prompt') {
                e.preventDefault();
                okBtn.click();
            }
        }
    }

    function open(opts) {
        mode = opts.type || 'alert';
        titleEl.textContent = opts.title || (mode === 'prompt' ? <?= json_encode(t('dialog_prompt', '请输入')) ?> : <?= json_encode(t('dialog_tip', '提示')) ?>);
        bodyEl.textContent = opts.msg || '';
        bodyEl.hidden = (opts.msg || '') === '';

        if (mode === 'prompt') {
            inputEl.hidden = false;
            inputEl.value = opts.value || '';
            setTimeout(function () { inputEl.focus(); inputEl.select(); }, 30);
        } else {
            inputEl.hidden = true;
            inputEl.value = '';
        }
        cancelBtn.hidden = (mode === 'alert');
        okBtn.textContent = (mode === 'alert') ? <?= json_encode(t('dialog_got_it', '知道了')) ?> : <?= json_encode(t('dialog_ok', '确定')) ?>;

        mask.hidden = false;
        document.addEventListener('keydown', onKey);
        if (mode !== 'prompt') { setTimeout(function () { okBtn.focus(); }, 30); }

        return new Promise(function (resolve) { resolver = resolve; });
    }

    okBtn.addEventListener('click', function () {
        close(mode === 'prompt' ? inputEl.value : true);
    });
    cancelBtn.addEventListener('click', function () {
        close(mode === 'prompt' ? null : false);
    });
    mask.addEventListener('click', function (e) {
        if (e.target === mask) { close(mode === 'prompt' ? null : false); }
    });




    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || !form.dataset || !form.dataset.cwConfirm) { return; }
        if (form.dataset.cwConfirmed === '1') { return; }
        e.preventDefault();
        cwConfirm(form.dataset.cwConfirm, <?= json_encode(t('dialog_confirm', '请确认')) ?>).then(function (yes) {
            if (yes) {
                form.dataset.cwConfirmed = '1';
                if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
            }
        });
    }, true);

    window.cwAlert = function (msg, title) { return open({ type: 'alert', msg: msg, title: title }); };
    window.cwConfirm = function (msg, title) { return open({ type: 'confirm', msg: msg, title: title }); };
    window.cwPrompt = function (msg, value, title) {
        return open({ type: 'prompt', msg: msg, value: value, title: title });
    };
})();
</script>

<?php

$__fUser = (string)($_SESSION['user'] ?? '');
if ($__fUser !== '' && function_exists('cwFontCatalog')):
    $__fAll = cwFontCatalog();
    $__fCur = cwFontCurrent();
?>
<button type="button" class="cw-fontbtn" id="cw-fontbtn" aria-expanded="false" aria-controls="cw-fontpanel"
        title="<?= h(t('font_settings', '字体设置')) ?>">
    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
        <path d="M5 20l5.5-14h3L19 20M7.6 15h8.8" fill="none" stroke="currentColor"
              stroke-width="2" stroke-linecap="round"/>
    </svg>
    <span><?= h(t('font_label', '字体')) ?></span>
</button>

<div class="cw-fontpanel" id="cw-fontpanel" role="dialog" aria-label="<?= h(t('font_settings', '字体设置')) ?>" hidden>
    <div class="cw-fontpanel-head">
        <strong><?= h(t('font_panel_title', '页面字体')) ?></strong>
        <button type="button" class="cw-fontpanel-x" id="cw-fontpanel-x" aria-label="<?= h(t('font_close', '关闭')) ?>">&times;</button>
    </div>
    <div class="cw-fontpanel-list">
        <?php foreach ($__fAll as $__k => $__f): ?>
        <button type="button" class="cw-fontitem<?= $__k === $__fCur ? ' is-on' : '' ?>"
                data-font="<?= h($__k) ?>"
                style="font-family:<?= h($__f['stack']) ?>">
            <span class="cw-fontitem-name"><?= h($__f['label']) ?></span>
            <span class="cw-fontitem-kind"><?= h($__f['kind']) ?></span>
            <span class="cw-fontitem-note"><?= h($__f['note']) ?></span>
        </button>
        <?php endforeach; ?>
    </div>
    <div class="cw-fontpanel-foot" id="cw-fontmsg"><?= h(t('font_cdn_msg', '字体从 CDN 加载，选中即生效')) ?></div>
</div>

<style>
.cw-fontbtn{position:fixed;right:16px;bottom:16px;z-index:900;display:flex;align-items:center;gap:6px;
    padding:9px 14px;border:1px solid var(--border,#a2a9b1);border-radius:999px;
    background:var(--bg,#fff);color:var(--text,#202122);font:14px/1 var(--cw-font-body,inherit);
    cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.14)}
.cw-fontbtn:hover{border-color:var(--link,#3366cc);color:var(--link,#3366cc)}
.cw-fontpanel{position:fixed;right:16px;bottom:64px;z-index:901;width:min(340px,calc(100vw - 32px));
    max-height:min(70vh,520px);overflow:auto;border:1px solid var(--border,#a2a9b1);
    border-radius:8px;background:var(--bg,#fff);box-shadow:0 6px 24px rgba(0,0,0,.22)}
.cw-fontpanel[hidden]{display:none}
.cw-fontpanel-head{display:flex;align-items:center;justify-content:space-between;
    padding:10px 12px;border-bottom:1px solid var(--border-light,#eaecf0);position:sticky;top:0;
    background:var(--bg,#fff)}
.cw-fontpanel-x{border:0;background:none;font-size:20px;line-height:1;cursor:pointer;color:var(--text,#202122);padding:0 4px}
.cw-fontpanel-list{display:flex;flex-direction:column;padding:6px}
.cw-fontitem{display:grid;grid-template-columns:1fr auto;grid-template-areas:"n k" "t t";
    gap:2px 8px;text-align:left;padding:9px 10px;border:1px solid transparent;border-radius:6px;
    background:none;cursor:pointer;color:var(--text,#202122);font-size:15px}
.cw-fontitem:hover{background:var(--bg-sub,#f8f9fa)}
.cw-fontitem.is-on{border-color:var(--link,#3366cc);background:rgba(51,102,204,.06)}
.cw-fontitem-name{grid-area:n;font-size:15px}
.cw-fontitem-kind{grid-area:k;font-size:11px;color:var(--text-sub,#72777d);align-self:center;
    border:1px solid var(--border-light,#eaecf0);border-radius:3px;padding:1px 5px}
.cw-fontitem-note{grid-area:t;font-size:13px;color:var(--text-sub,#72777d);line-height:1.5}
.cw-fontpanel-foot{padding:8px 12px;border-top:1px solid var(--border-light,#eaecf0);
    font-size:12px;color:var(--text-sub,#72777d);position:sticky;bottom:0;background:var(--bg,#fff)}
@media (max-width:520px){.cw-fontpanel{right:8px;left:8px;width:auto;bottom:58px}}
</style>

<script>
(function () {
    var btn = document.getElementById('cw-fontbtn');
    var panel = document.getElementById('cw-fontpanel');
    var x = document.getElementById('cw-fontpanel-x');
    var msg = document.getElementById('cw-fontmsg');
    if (!btn || !panel) { return; }

    function open(on) {
        panel.hidden = !on;
        btn.setAttribute('aria-expanded', on ? 'true' : 'false');
    }
    btn.addEventListener('click', function () { open(panel.hidden); });
    if (x) { x.addEventListener('click', function () { open(false); }); }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { open(false); }
    });

    function apply(family) {
        document.documentElement.style.setProperty('--cw-font-body', family);
        document.documentElement.style.setProperty('--cw-font-head', family);
    }

    panel.querySelectorAll('.cw-fontitem').forEach(function (item) {
        item.addEventListener('click', function () {
            var key = item.dataset.font;
            msg.textContent = <?= json_encode(t('font_saving', '正在保存…')) ?>;
            var fd = new FormData();
            fd.append('font', key);
            fd.append('_csrf', <?= json_encode(csrfToken()) ?>);
            fetch('?r=fontset', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d.ok) { msg.textContent = d.error || <?= json_encode(t('font_save_failed', '保存失败')) ?>; return; }
                    apply(d.family);
                    panel.querySelectorAll('.cw-fontitem').forEach(function (o) {
                        o.classList.toggle('is-on', o.dataset.font === key);
                    });
                    msg.textContent = <?= json_encode(t('font_switched_prefix', '已切换到「')) ?> + d.label + <?= json_encode(t('font_switched_suffix', '」')) ?>;
                })
                .catch(function () { msg.textContent = <?= json_encode(t('font_network_failed', '保存失败，检查网络')) ?>; });
        });
    });
})();
</script>
<?php endif; ?>

<style>

.mw-content img.cw-img{opacity:0;transition:opacity .35s ease;background:
linear-gradient(100deg,#eceff3 25%,#f6f8fa 37%,#eceff3 63%);
background-size:400% 100%;animation:cwShimmer 1.4s ease infinite}
.mw-content img.cw-img.is-loaded{opacity:1;animation:none;background:none}
@keyframes cwShimmer{0%{background-position:100% 0}100%{background-position:-100% 0}}
@media (prefers-reduced-motion:reduce){.mw-content img.cw-img{animation:none;transition:none}}
</style>
<script>
(function(){

  var imgs = document.querySelectorAll('.mw-content img, .cw-post-body img');
  if (!imgs.length) { return; }
  var show = function (im) { im.classList.add('is-loaded'); };
  imgs.forEach(function (im) {
    im.classList.add('cw-img');
    if (!im.getAttribute('loading')) { im.setAttribute('loading', 'lazy'); }
    im.setAttribute('decoding', 'async');
    if (im.complete && im.naturalWidth > 0) { show(im); return; }
    im.addEventListener('load', function(){ show(im); }, { once: true });
    im.addEventListener('error', function(){ show(im); }, { once: true });
  });

  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) {
        if (e.isIntersecting) { var im = e.target; im.loading = 'eager'; io.unobserve(im); }
      });
    }, { rootMargin: '250px 0px' });
    imgs.forEach(function (im) { io.observe(im); });
  }
})();
</script>
<div class="cw-beta-wm" aria-hidden="true"></div>
<style>

.cw-beta-wm{position:fixed;inset:0;z-index:2;pointer-events:none;opacity:.06;background-image:url("data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%2264%22%20height%3D%2264%22%20viewBox%3D%220%200%2064%2064%22%3E%3Cg%20transform%3D%22rotate%28-45%2032%2032%29%22%20shape-rendering%3D%22crispEdges%22%3E%3Cpath%20fill%3D%22%23000%22%20d%3D%22M12%2C20h1v1h-1zM13%2C20h1v1h-1zM14%2C20h1v1h-1zM15%2C20h1v1h-1zM16%2C20h1v1h-1zM17%2C20h1v1h-1zM13%2C21h1v1h-1zM14%2C21h1v1h-1zM17%2C21h1v1h-1zM18%2C21h1v1h-1zM13%2C22h1v1h-1zM14%2C22h1v1h-1zM17%2C22h1v1h-1zM18%2C22h1v1h-1zM13%2C23h1v1h-1zM14%2C23h1v1h-1zM15%2C23h1v1h-1zM16%2C23h1v1h-1zM17%2C23h1v1h-1zM13%2C24h1v1h-1zM14%2C24h1v1h-1zM17%2C24h1v1h-1zM18%2C24h1v1h-1zM13%2C25h1v1h-1zM14%2C25h1v1h-1zM17%2C25h1v1h-1zM18%2C25h1v1h-1zM12%2C26h1v1h-1zM13%2C26h1v1h-1zM14%2C26h1v1h-1zM15%2C26h1v1h-1zM16%2C26h1v1h-1zM17%2C26h1v1h-1zM20%2C20h1v1h-1zM21%2C20h1v1h-1zM22%2C20h1v1h-1zM23%2C20h1v1h-1zM24%2C20h1v1h-1zM25%2C20h1v1h-1zM26%2C20h1v1h-1zM21%2C21h1v1h-1zM22%2C21h1v1h-1zM26%2C21h1v1h-1zM21%2C22h1v1h-1zM22%2C22h1v1h-1zM24%2C22h1v1h-1zM21%2C23h1v1h-1zM22%2C23h1v1h-1zM23%2C23h1v1h-1zM24%2C23h1v1h-1zM21%2C24h1v1h-1zM22%2C24h1v1h-1zM24%2C24h1v1h-1zM21%2C25h1v1h-1zM22%2C25h1v1h-1zM26%2C25h1v1h-1zM20%2C26h1v1h-1zM21%2C26h1v1h-1zM22%2C26h1v1h-1zM23%2C26h1v1h-1zM24%2C26h1v1h-1zM25%2C26h1v1h-1zM26%2C26h1v1h-1zM28%2C20h1v1h-1zM29%2C20h1v1h-1zM30%2C20h1v1h-1zM31%2C20h1v1h-1zM32%2C20h1v1h-1zM33%2C20h1v1h-1zM28%2C21h1v1h-1zM30%2C21h1v1h-1zM31%2C21h1v1h-1zM33%2C21h1v1h-1zM30%2C22h1v1h-1zM31%2C22h1v1h-1zM30%2C23h1v1h-1zM31%2C23h1v1h-1zM30%2C24h1v1h-1zM31%2C24h1v1h-1zM30%2C25h1v1h-1zM31%2C25h1v1h-1zM29%2C26h1v1h-1zM30%2C26h1v1h-1zM31%2C26h1v1h-1zM32%2C26h1v1h-1zM38%2C20h1v1h-1zM39%2C20h1v1h-1zM37%2C21h1v1h-1zM38%2C21h1v1h-1zM39%2C21h1v1h-1zM40%2C21h1v1h-1zM36%2C22h1v1h-1zM37%2C22h1v1h-1zM40%2C22h1v1h-1zM41%2C22h1v1h-1zM36%2C23h1v1h-1zM37%2C23h1v1h-1zM40%2C23h1v1h-1zM41%2C23h1v1h-1zM36%2C24h1v1h-1zM37%2C24h1v1h-1zM38%2C24h1v1h-1zM39%2C24h1v1h-1zM40%2C24h1v1h-1zM41%2C24h1v1h-1zM36%2C25h1v1h-1zM37%2C25h1v1h-1zM40%2C25h1v1h-1zM41%2C25h1v1h-1zM36%2C26h1v1h-1zM37%2C26h1v1h-1zM40%2C26h1v1h-1zM41%2C26h1v1h-1zM44%2C23h1v1h-1zM45%2C23h1v1h-1zM46%2C23h1v1h-1zM47%2C23h1v1h-1zM48%2C23h1v1h-1zM49%2C23h1v1h-1zM5%2C30h1v1h-1zM6%2C30h1v1h-1zM7%2C30h1v1h-1zM8%2C30h1v1h-1zM4%2C31h1v1h-1zM5%2C31h1v1h-1zM8%2C31h1v1h-1zM9%2C31h1v1h-1zM8%2C32h1v1h-1zM9%2C32h1v1h-1zM6%2C33h1v1h-1zM7%2C33h1v1h-1zM8%2C33h1v1h-1zM5%2C34h1v1h-1zM6%2C34h1v1h-1zM4%2C35h1v1h-1zM5%2C35h1v1h-1zM8%2C35h1v1h-1zM9%2C35h1v1h-1zM4%2C36h1v1h-1zM5%2C36h1v1h-1zM6%2C36h1v1h-1zM7%2C36h1v1h-1zM8%2C36h1v1h-1zM9%2C36h1v1h-1zM13%2C30h1v1h-1zM14%2C30h1v1h-1zM15%2C30h1v1h-1zM16%2C30h1v1h-1zM17%2C30h1v1h-1zM12%2C31h1v1h-1zM13%2C31h1v1h-1zM17%2C31h1v1h-1zM18%2C31h1v1h-1zM12%2C32h1v1h-1zM13%2C32h1v1h-1zM16%2C32h1v1h-1zM17%2C32h1v1h-1zM18%2C32h1v1h-1zM12%2C33h1v1h-1zM13%2C33h1v1h-1zM15%2C33h1v1h-1zM16%2C33h1v1h-1zM17%2C33h1v1h-1zM18%2C33h1v1h-1zM12%2C34h1v1h-1zM13%2C34h1v1h-1zM14%2C34h1v1h-1zM15%2C34h1v1h-1zM17%2C34h1v1h-1zM18%2C34h1v1h-1zM12%2C35h1v1h-1zM13%2C35h1v1h-1zM14%2C35h1v1h-1zM17%2C35h1v1h-1zM18%2C35h1v1h-1zM13%2C36h1v1h-1zM14%2C36h1v1h-1zM15%2C36h1v1h-1zM16%2C36h1v1h-1zM17%2C36h1v1h-1zM21%2C30h1v1h-1zM22%2C30h1v1h-1zM23%2C30h1v1h-1zM24%2C30h1v1h-1zM20%2C31h1v1h-1zM21%2C31h1v1h-1zM24%2C31h1v1h-1zM25%2C31h1v1h-1zM24%2C32h1v1h-1zM25%2C32h1v1h-1zM22%2C33h1v1h-1zM23%2C33h1v1h-1zM24%2C33h1v1h-1zM21%2C34h1v1h-1zM22%2C34h1v1h-1zM20%2C35h1v1h-1zM21%2C35h1v1h-1zM24%2C35h1v1h-1zM25%2C35h1v1h-1zM20%2C36h1v1h-1zM21%2C36h1v1h-1zM22%2C36h1v1h-1zM23%2C36h1v1h-1zM24%2C36h1v1h-1zM25%2C36h1v1h-1zM30%2C30h1v1h-1zM31%2C30h1v1h-1zM32%2C30h1v1h-1zM29%2C31h1v1h-1zM30%2C31h1v1h-1zM28%2C32h1v1h-1zM29%2C32h1v1h-1zM28%2C33h1v1h-1zM29%2C33h1v1h-1zM30%2C33h1v1h-1zM31%2C33h1v1h-1zM32%2C33h1v1h-1zM28%2C34h1v1h-1zM29%2C34h1v1h-1zM32%2C34h1v1h-1zM33%2C34h1v1h-1zM28%2C35h1v1h-1zM29%2C35h1v1h-1zM32%2C35h1v1h-1zM33%2C35h1v1h-1zM29%2C36h1v1h-1zM30%2C36h1v1h-1zM31%2C36h1v1h-1zM32%2C36h1v1h-1zM36%2C33h1v1h-1zM37%2C33h1v1h-1zM38%2C33h1v1h-1zM39%2C33h1v1h-1zM40%2C33h1v1h-1zM41%2C33h1v1h-1zM46%2C30h1v1h-1zM47%2C30h1v1h-1zM45%2C31h1v1h-1zM46%2C31h1v1h-1zM47%2C31h1v1h-1zM46%2C32h1v1h-1zM47%2C32h1v1h-1zM46%2C33h1v1h-1zM47%2C33h1v1h-1zM46%2C34h1v1h-1zM47%2C34h1v1h-1zM46%2C35h1v1h-1zM47%2C35h1v1h-1zM44%2C36h1v1h-1zM45%2C36h1v1h-1zM46%2C36h1v1h-1zM47%2C36h1v1h-1zM48%2C36h1v1h-1zM49%2C36h1v1h-1zM54%2C30h1v1h-1zM55%2C30h1v1h-1zM53%2C31h1v1h-1zM54%2C31h1v1h-1zM55%2C31h1v1h-1zM54%2C32h1v1h-1zM55%2C32h1v1h-1zM54%2C33h1v1h-1zM55%2C33h1v1h-1zM54%2C34h1v1h-1zM55%2C34h1v1h-1zM54%2C35h1v1h-1zM55%2C35h1v1h-1zM52%2C36h1v1h-1zM53%2C36h1v1h-1zM54%2C36h1v1h-1zM55%2C36h1v1h-1zM56%2C36h1v1h-1zM57%2C36h1v1h-1z%22%2F%3E%3C%2Fg%3E%3C%2Fsvg%3E");background-repeat:repeat;background-size:2cm 2cm;background-position:0 0;user-select:none}
html[data-theme="dark"] .cw-beta-wm{opacity:.075;filter:invert(1)}
@media (prefers-color-scheme:dark){html[data-theme="auto"] .cw-beta-wm{opacity:.075;filter:invert(1)}}
@media (max-width: 900px){.cw-beta-wm{display:none}}
@media print{.cw-beta-wm{display:none}}
</style>
<?php cwHook('OnFooterBuild', []); ?>
</body>
</html>
