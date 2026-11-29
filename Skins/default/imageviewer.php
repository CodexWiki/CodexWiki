<div class="iview" id="cw-iv" role="dialog" aria-modal="true" aria-label="<?= h(t('imgviewer_title', '图片查看器')) ?>">
    <div class="iv">
        <div class="iv-h">
            <div class="iv-h-titles"><span id="cw-iv-title"></span><span class="iv-hash" id="cw-iv-sha1"></span></div>
            <div class="iv-h-right"><span class="iv-count" id="cw-iv-count">1 / 1</span><button class="x" id="cw-iv-close" type="button" aria-label="<?= h(t('imgviewer_close', '关闭')) ?>">×</button></div>
        </div>
        <div class="iv-body" id="cw-iv-body">
            <div class="iv-bar" id="cw-iv-bar">
                <p class="iv-loading-title"><?= h(t('imgviewer_loading', '正在加载中')) ?></p>
                <div class="iv-metrics" aria-live="polite">
                    <span class="iv-speed" id="cw-iv-speed">↓ 0.00 MB/s</span>
                    <span class="iv-loaded" id="cw-iv-loaded">0.00 MB</span>
                    <span class="iv-total" id="cw-iv-total">0.00 MB</span>
                </div>
                <div class="oo-ui-progressBarWidget oo-ui-progressBarWidget-indeterminate oo-ui-widget-enabled"><div class="oo-ui-progressBarWidget-bar"></div></div>
                <div class="cdx-progress-bar"><div class="cdx-progress-bar__bar cdx-progress-bar__bar--determinate" id="cw-iv-progress" style="--cdx-progress-value:0"></div></div>
                <p class="iv-t" id="cw-iv-text"><span id="cw-iv-msg"></span> <b id="cw-iv-pct">0%</b></p>
            </div>
            <img class="iv-img" id="cw-iv-img" alt="">
            <p class="iv-hint" id="cw-iv-hint"></p>
        </div>
        <button class="iv-nav iv-prev" id="cw-iv-prev" type="button" aria-label="<?= h(t('imgviewer_prev', '上一张')) ?>">‹</button>
        <button class="iv-nav iv-next" id="cw-iv-next" type="button" aria-label="<?= h(t('imgviewer_next', '下一张')) ?>">›</button>
        <div class="iv-page" id="cw-iv-page">1 / 1</div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var links = Array.prototype.slice.call(document.querySelectorAll('.mw-file a[data-cw-image]'));
    if (!links.length) { return; }

    var viewer = document.getElementById('cw-iv');
    var ivBody = document.getElementById('cw-iv-body');
    var ivImg = document.getElementById('cw-iv-img');
    var ivProg = document.getElementById('cw-iv-progress');
    var ivPct = document.getElementById('cw-iv-pct');
    var ivMsg = document.getElementById('cw-iv-msg');
    var ivHint = document.getElementById('cw-iv-hint');
    var ivSpeed = document.getElementById('cw-iv-speed');
    var ivLoaded = document.getElementById('cw-iv-loaded');
    var ivTotal = document.getElementById('cw-iv-total');
    var ivTitle = document.getElementById('cw-iv-title');
    var ivSha1 = document.getElementById('cw-iv-sha1');
    var ivCount = document.getElementById('cw-iv-count');
    var ivPage = document.getElementById('cw-iv-page');
    var prevBtn = document.getElementById('cw-iv-prev');
    var nextBtn = document.getElementById('cw-iv-next');
    var closeBtn = document.getElementById('cw-iv-close');
    var L = {
        loading: <?= json_encode(t('imgviewer_loading', '正在加载中')) ?>,
        failed: <?= json_encode(t('imgviewer_failed', '加载失败')) ?>,
        network: <?= json_encode(t('imgviewer_network', '网络错误')) ?>,
        decode: <?= json_encode(t('imgviewer_decode', '图片解码失败')) ?>,
        empty: <?= json_encode(t('imgviewer_empty', '文件为空')) ?>
    };

    var gallery = links.map(function (a) {
        var im = a.querySelector('img');
        var cap = a.parentNode ? a.parentNode.querySelector('figcaption') : null;
        return {
            file: a.getAttribute('data-cw-file') || (im ? im.alt : '') || '',
            url: a.getAttribute('data-cw-image') || a.getAttribute('href') || '',
            size: parseInt(a.getAttribute('data-cw-size') || '0', 10) || 0,
            hash: a.getAttribute('data-cw-sha1') || '',
            title: (cap ? cap.textContent.trim() : '') || (im ? im.alt : '') || ''
        };
    });

    var cur = 0, token = 0, xhr = null, blobUrl = null, lastFocus = null;
    var lastT = 0, lastBytes = 0, speed = 0;
    var canNav = gallery.length > 1;
    prevBtn.disabled = !canNav;
    nextBtn.disabled = !canNav;

    function fmt(n) {
        if (!isFinite(n) || n < 0) { return '—'; }
        if (n >= 1048576) { return (n / 1048576).toFixed(n >= 10485760 ? 0 : 1) + ' MB'; }
        if (n >= 1024) { return (n / 1024).toFixed(1) + ' KB'; }
        return n + ' B';
    }
    function mb(n) {
        if (!isFinite(n) || n < 0) { return '0.00'; }
        return (n / 1000000).toFixed(2);
    }
    function release() {
        if (xhr) { try { xhr.abort(); } catch (e) {} xhr = null; }
        if (blobUrl) { URL.revokeObjectURL(blobUrl); blobUrl = null; }
    }
    function setMeta(i) {
        var it = gallery[i];
        ivTitle.textContent = (it.file || it.title) + ' · 200px';
        ivSha1.textContent = it.hash ? 'SHA-1: ' + it.hash : '';
        var page = (i + 1) + ' / ' + gallery.length;
        ivCount.textContent = page;
        ivPage.textContent = page;
        ivImg.alt = it.file || it.title;
    }
    function prepare(it) {
        release();
        ivBody.classList.remove('loaded');
        ivImg.removeAttribute('src');
        ivProg.style.setProperty('--cdx-progress-value', '0');
        ivPct.textContent = '0%';
        ivMsg.textContent = (it.file || it.title) + ' ';
        ivHint.textContent = '';
        lastT = 0; lastBytes = 0; speed = 0;
        ivSpeed.textContent = '↓ 0.00 MB/s';
        ivLoaded.textContent = '0.00 MB';
        ivTotal.textContent = mb(it.size) + ' MB';
    }
    function failIv(msg, my) {
        if (my !== token) { return; }
        ivMsg.textContent = L.failed;
        ivPct.textContent = '';
        ivHint.textContent = msg;
    }
    function loadAt(i) {
        if (!gallery.length) { return; }
        var len = gallery.length;
        cur = ((i % len) + len) % len;
        var it = gallery[cur];
        setMeta(cur);
        prepare(it);
        var my = ++token;
        var req = new XMLHttpRequest();
        xhr = req;
        req.open('GET', it.url, true);
        req.responseType = 'blob';
        req.onprogress = function (ev) {
            if (my !== token || !ev.lengthComputable) { return; }
            var p = Math.min(99, Math.round(ev.loaded / ev.total * 100));
            ivProg.style.setProperty('--cdx-progress-value', p);
            ivPct.textContent = p + '%';
            ivLoaded.textContent = mb(ev.loaded) + ' MB';
            ivTotal.textContent = mb(ev.total || it.size) + ' MB';
            var now = performance.now();
            if (!lastT) { lastT = now; lastBytes = ev.loaded; }
            var sec = (now - lastT) / 1000;
            if (sec >= 0.2) {
                var inst = (ev.loaded - lastBytes) / sec;
                speed = speed > 0 ? speed * 0.72 + inst * 0.28 : inst;
                ivSpeed.textContent = '↓ ' + mb(speed) + ' MB/s';
                lastT = now; lastBytes = ev.loaded;
            }
        };
        req.onload = function () {
            if (my !== token) { return; }
            if (req.status !== 200) { failIv('HTTP ' + req.status, my); return; }
            var blob = req.response;
            if (!blob || !blob.size) { failIv(L.empty, my); return; }
            if (blobUrl) { URL.revokeObjectURL(blobUrl); blobUrl = null; }
            blobUrl = URL.createObjectURL(blob);
            ivImg.onload = function () {
                if (my !== token) { return; }
                ivBody.classList.add('loaded');
                ivProg.style.setProperty('--cdx-progress-value', '100');
                ivPct.textContent = '100%';
                ivHint.textContent = ivImg.naturalWidth + ' × ' + ivImg.naturalHeight + ' · ' + mb(blob.size) + ' MB';
            };
            ivImg.onerror = function () { failIv(L.decode, my); };
            ivImg.src = blobUrl;
        };
        req.onerror = function () { failIv(L.network, my); };
        req.send();
    }
    function openIv(e, i) {
        if (e) { e.preventDefault(); }
        lastFocus = document.activeElement;
        viewer.classList.add('on');
        document.body.style.overflow = 'hidden';
        cur = i || 0;
        setMeta(cur);
        prepare(gallery[cur]);
        loadAt(cur);
        closeBtn.focus();
    }
    function closeIv() {
        if (!viewer.classList.contains('on')) { return; }
        token++;
        viewer.classList.remove('on');
        document.body.style.overflow = '';
        release();
        ivBody.classList.remove('loaded');
        ivImg.removeAttribute('src');
        if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
    }
    function go(step) {
        if (!viewer.classList.contains('on') || !canNav) { return; }
        loadAt(cur + step);
    }

    links.forEach(function (a, i) {
        a.addEventListener('click', function (e) { openIv(e, i); });
    });
    closeBtn.addEventListener('click', closeIv);
    prevBtn.addEventListener('click', function () { go(-1); });
    nextBtn.addEventListener('click', function () { go(1); });
    viewer.addEventListener('click', function (e) { if (e.target === viewer) { closeIv(); } });
    document.addEventListener('keydown', function (e) {
        if (!viewer.classList.contains('on')) { return; }
        if (e.key === 'Escape') { closeIv(); }
        else if (e.key === 'ArrowLeft') { e.preventDefault(); go(-1); }
        else if (e.key === 'ArrowRight') { e.preventDefault(); go(1); }
    });
})();
</script>
