(function () {
    const headerBtn = document.getElementById('cw-lang-btn');
    const modal = document.getElementById('cw-lang-modal');
    const search = document.getElementById('cw-lang-search');
    const list = document.getElementById('cw-lang-list');
    const topBox = modal ? modal.querySelector('.cw-lang-top') : null;
    const empty = document.getElementById('cw-lang-empty');
    if (!headerBtn || !modal || !search || !list) return;
    const triggers = Array.from(document.querySelectorAll('#cw-lang-btn, [data-cw-lang-trigger]'));
    let activeTrigger = headerBtn;
    let lastFocus = null;
    let readyTimer = null;

    function placeLang() {
        const r = activeTrigger.getBoundingClientRect();
        const vw = window.innerWidth;
        const width = Math.min(360, Math.max(280, vw - 16));
        const left = Math.max(8, Math.min(r.right - width, vw - width - 8));
        const top = r.bottom + 6;
        modal.style.left = left + 'px';
        modal.style.top = top + 'px';
        modal.style.width = width + 'px';
        modal.style.setProperty('--cw-lang-max', Math.max(150, Math.min(180, window.innerHeight - top - 12)) + 'px');
    }

    function setReady(ready) {
        search.disabled = !ready;
        if (topBox) topBox.classList.toggle('is-loading', !ready);
    }
    function closeLang() {
        if (modal.hidden) return;
        modal.hidden = true;
        activeTrigger.setAttribute('aria-expanded', 'false');
        clearTimeout(readyTimer);
        if (lastFocus && lastFocus.focus) lastFocus.focus();
    }
    function openLang(trigger) {
        activeTrigger = trigger;
        lastFocus = document.activeElement;
        modal.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        search.value = '';
        filterLang('');
        setReady(false);
        clearTimeout(readyTimer);
        readyTimer = setTimeout(function () { setReady(true); search.focus(); }, 2000);
        placeLang();
    }
    function filterLang(q) {
        q = (q || '').trim().toLowerCase();
        let shown = 0;
        list.querySelectorAll('.cw-lang-item').forEach(function (a) {
            const hay = (a.getAttribute('data-search') || '').toLowerCase();
            const ok = q === '' || hay.indexOf(q) !== -1;
            a.hidden = !ok;
            if (ok) shown++;
        });
        list.querySelectorAll('.cw-lang-group').forEach(function (g) {
            const any = g.querySelector('.cw-lang-item:not([hidden])');
            g.hidden = !any;
        });
        if (empty) empty.hidden = shown > 0;
    }
    triggers.forEach(function (trigger) {
        trigger.addEventListener('click', function (e) {
            e.stopPropagation();
            if (modal.hidden || activeTrigger !== trigger) openLang(trigger); else closeLang();
        });
    });
    modal.querySelectorAll('[data-lang-close]').forEach(function (el) { el.addEventListener('click', closeLang); });
    function applySearch() { filterLang(search.value); }
    ['input', 'keyup', 'search', 'change', 'compositionend'].forEach(function (ev) {
        search.addEventListener(ev, applySearch);
    });
    search.addEventListener('click', function () { search.focus(); });
    list.addEventListener('click', function (e) {
        const a = e.target.closest('.cw-lang-item');
        if (!a) return;
        e.preventDefault();
        const lang = a.getAttribute('data-lang');
        if (activeTrigger && activeTrigger.getAttribute('data-cw-lang-apply') === 'account') {
            const form = activeTrigger.closest('form');
            const input = form ? form.querySelector('input[name="language"]') : null;
            const token = form ? form.querySelector('input[name="_csrf"]') : null;
            const label = activeTrigger.querySelector('.mw-lang-btn-text');
            const native = a.querySelector('span');
            if (!form || !input || !token) return;
            input.value = lang;
            if (label && native) label.textContent = native.textContent;
            closeLang();
            const body = new URLSearchParams({
                action: 'save',
                section: 'profile',
                language: lang,
                _csrf: token.value
            });
            fetch(location.href, { method: 'POST', body: body })
                .then(function (r) { if (r.ok) location.reload(); })
                .catch(function () { location.reload(); });
            return;
        }
        const u = new URL(location.href);
        u.searchParams.set('lang', lang);
        location.href = u.toString();
    });
    document.addEventListener('click', function (e) {
        if (modal.hidden) return;
        const inTrigger = triggers.some(function (t) { return t.contains(e.target); });
        if (modal.contains(e.target) || inTrigger) return;
        closeLang();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeLang();
    });
    window.addEventListener('resize', function () { if (!modal.hidden) placeLang(); });
    window.addEventListener('scroll', function () { if (!modal.hidden) placeLang(); }, { passive: true });
})();
