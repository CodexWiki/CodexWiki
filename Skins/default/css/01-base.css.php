

:root {
    color-scheme: <?= $cwTheme === 'auto' ? 'light dark' : h($cwTheme) ?>;
    --bg: #ffffff;
    --bg-subtle: #f8f9fa;
    --bg-hover: #eaecf0;
    --text: #202122;
    --text-subtle: #54595d;
    --text-muted: #72777d;
    --link: #3366cc;
    --link-hover: #2a4b8d;
    --link-visited: #6b4ba1;
    --accent: #c0392b;
    --border: #a2a9b1;
    --border-light: #c8ccd1;
    --border-faint: #eaecf0;
    --skeleton-base: #eaecf0;
    --skeleton-stripe: #f8f9fa;
    --sidebar-w: 224px;
    --header-h: 50px;
    --content-max: <?= prefsWidthPx($GLOBALS['prefs']['width'] ?? 'standard') ?>;
    --thumb-size: <?= (int)($GLOBALS['prefs']['thumbsize'] ?? 220) ?>px;
}
body { font-size: <?= prefsFontPx($GLOBALS['prefs']['fontsize'] ?? 'normal') ?>; }
.mw-file img { max-width: var(--thumb-size); height: auto; }


@media (prefers-color-scheme: dark) {
    html[data-theme="auto"] {
        --bg: #101418;
        --bg-subtle: #27292d;
        --bg-hover: #3a3d42;
        --text: #eaecf0;
        --text-subtle: #c8ccd1;
        --text-muted: #9aa0a6;
        --link: #7ba7ff;
        --link-hover: #a8c4ff;
        --link-visited: #b59cf0;
        --accent: #e05c4b;
        --border: #54595d;
        --border-light: #3a3d42;
        --border-faint: #27292d;
        --skeleton-base: #27292d;
        --skeleton-stripe: #3a3d42;
    }
}

html[data-theme="dark"] {
    --bg: #101418;
    --bg-subtle: #27292d;
    --bg-hover: #3a3d42;
    --text: #eaecf0;
    --text-subtle: #c8ccd1;
    --text-muted: #9aa0a6;
    --link: #7ba7ff;
    --link-hover: #a8c4ff;
    --link-visited: #b59cf0;
    --accent: #e05c4b;
    --border: #54595d;
    --border-light: #3a3d42;
    --border-faint: #27292d;
    --skeleton-base: #27292d;
    --skeleton-stripe: #3a3d42;
}


* { box-sizing: border-box; margin: 0; padding: 0; }

html { -webkit-text-size-adjust: 100%; min-width: 0; background: var(--bg); }

body {
    
    
    font-family: var(--cw-font-body, "Noto Sans CJK SC", "Noto Sans SC",
                 "Droid Sans Fallback", sans-serif);
    line-height: 1.7;
    color: var(--text);
    background: var(--bg);
}

a { color: var(--link); text-decoration: none; }
a:hover { color: var(--link-hover); text-decoration: underline; }
a:visited { color: var(--link-visited); }

