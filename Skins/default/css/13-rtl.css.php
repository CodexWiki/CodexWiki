

[dir="rtl"] body { direction: rtl; }


[dir="rtl"] .mw-sidebar {
    left: auto;
    right: 0;
    border-right: none;
    border-left: 1px solid var(--border-faint);
}
[dir="rtl"] .mw-sidebar.collapsed { transform: translateX(100%); }


[dir="rtl"] .mw-main {
    margin-left: 0;
    margin-right: var(--sidebar-w);
}


[dir="rtl"] .mw-header-right {
    margin-left: 0;
    margin-right: auto;
}


[dir="rtl"] .mw-content-text,
[dir="rtl"] .cw-lic-content,
[dir="rtl"] .mw-edittabs { text-align: right; }


[dir="rtl"] ul,
[dir="rtl"] ol {
    padding-left: 0;
    padding-right: 1.6em;
}


[dir="rtl"] pre,
[dir="rtl"] code,
[dir="rtl"] .mw-code {
    direction: ltr;
    text-align: left;
    unicode-bidi: isolate;
}


[dir="rtl"] input[type="search"],
[dir="rtl"] input[type="text"],
[dir="rtl"] textarea { direction: rtl; }


[dir="rtl"] .mw-article img {
    display: block;
    margin: 10px auto;
    clear: both;
    float: none;
}

/* 手机视图下侧栏已隐藏，RTL 不能再给 main 留 sidebar 宽度，否则整页被挤出屏幕 */
html[data-view="mobile"][dir="rtl"] .mw-main {
    margin-right: 0 !important;
    margin-left: 0 !important;
}
html[data-view="mobile"][dir="rtl"] .mw-content-wrapper {
    padding-right: 12px !important;
    padding-left: 12px !important;
}
