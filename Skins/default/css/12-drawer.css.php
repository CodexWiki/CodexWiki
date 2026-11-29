
.cw-tools-toggle { display: none; }
.cw-tools-mask { display: none; }

@media (max-width: 900px) {
    .cw-tools-toggle { display: inline-flex; }
}
html[data-view="mobile"] .cw-tools-toggle { display: inline-flex !important; }

html[data-view="mobile"] .mw-rightbar {
    position: fixed !important;
    top: 0; right: 0; bottom: 0;
    width: 78%; max-width: 320px;
    background: var(--bg);
    border-left: 1px solid var(--border-light);
    padding: 18px 14px 90px;
    overflow-y: auto;
    z-index: 200;
    display: block !important;
    transform: translateX(100%);
    transition: transform .22s ease;
    box-shadow: -2px 0 12px rgba(0,0,0,.12);
}
html[data-view="mobile"] body.cw-tools-open .mw-rightbar { transform: translateX(0); }
html[data-view="mobile"] .cw-tools-mask {
    display: none; position: fixed;
    top: 0; right: 0; bottom: 0; left: 0; inset: 0;
    background: rgba(0,0,0,.38); z-index: 150;
}
html[data-view="mobile"] body.cw-tools-open .cw-tools-mask { display: block; }




html[data-view="mobile"] .mw-logo.mw-logo-header,
.mw-logo.mw-logo-header {
    border-bottom: 0 !important;
    padding-bottom: 4px !important;
    margin-bottom: 0 !important;
}
@media (max-width: 900px) {
    .mw-logo.mw-logo-header { border-bottom: 0 !important; padding-bottom: 4px !important; margin-bottom: 0 !important; }
}


html[data-view="mobile"] .mw-rightbar {
    width: auto !important; min-width: 200px !important; max-width: 66% !important;
    top: 0 !important; bottom: 0 !important;
    height: 100vh !important; height: 100dvh !important; max-height: none !important;
    padding: 12px 16px 96px !important;
    border-left: 1px solid var(--border-light);
    box-sizing: border-box;
    margin: 0 !important;
}
html[data-view="mobile"] .mw-rightbar .mw-panel { width: 100% !important; }
html[data-view="mobile"] .mw-rightbar .mw-panel-title { font-size: 13px; }
html[data-view="mobile"] .mw-rightbar .mw-panel-list li { line-height: 2.1; }


html[data-view="mobile"] .mw-header {
    position: sticky !important; top: 0 !important;
    height: auto !important; min-height: 0 !important;
    padding: 8px 12px 8px !important;
    background: var(--bg) !important;
    z-index: 60 !important;
}
html[data-view="mobile"] .mw-main { padding-top: 0 !important; margin-top: 0 !important; }
html[data-view="mobile"] .mw-header-inner { padding: 0 !important; height: auto !important; }

@media (max-width: 900px) {
    .mw-header {
        position: sticky !important; top: 0 !important;
        height: auto !important; padding: 8px 12px 8px !important;
        z-index: 60 !important;
    }
    .mw-main { padding-top: 0 !important; }
}


html[data-view="mobile"] .mw-header-inner {
    flex-wrap: wrap !important;
    row-gap: 8px !important;
    align-items: center !important;
}
html[data-view="mobile"] .mw-header-left { flex: 1 1 auto !important; min-width: 0 !important; }


html[data-view="mobile"] .mw-search-label { display: none !important; }

html[data-view="mobile"] .mw-search {
    position: absolute !important;
    right: 12px !important;
    top: 4px !important;
    order: 0 !important;
    flex: 0 0 auto !important;
    width: 44px !important;
    max-width: 44px !important;
    min-width: 0 !important;
    margin-left: 0 !important;
}
html[data-view="mobile"] .mw-search input[type=search] {
    height: 32px !important;
    font-size: 13px !important;
    padding: 0 30px 0 10px !important;
}
html[data-view="mobile"] .mw-header-right {
    order: 3 !important;
    flex: 1 1 100% !important;
    flex-wrap: wrap !important;
    justify-content: flex-start !important;
    align-items: center !important;
    min-width: 0 !important;
    max-width: 100% !important;
    overflow: visible !important;
    row-gap: 4px !important;
}
html[data-view="mobile"] .mw-header-link {
    flex: 0 1 auto !important;
    min-width: 0 !important;
    max-width: 100% !important;
    white-space: normal !important;
    overflow-wrap: anywhere !important;
    line-height: 1.35 !important;
    padding: 5px 7px !important;
}
html[data-view="mobile"] .mw-lang-btn {
    flex: 0 1 auto !important;
    min-width: 0 !important;
    max-width: min(104px, calc(100vw - 190px)) !important;
    overflow: hidden !important;
}
html[data-view="mobile"] .mw-lang-btn-text {
    min-width: 0 !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
}
html[data-view="mobile"] .mw-lang-select { min-width: 0 !important; max-width: 140px !important; }

/* 390–430px：语言按钮再收窄，保证语言/齿轮/菜单同一行 */
@media (max-width: 430px) {
    html[data-view="mobile"] .mw-lang-btn { max-width: 82px !important; }
}
/* 320–360px 极窄屏：语言按钮只留“文A”，保证齿轮和菜单不被挤出屏幕 */
@media (max-width: 360px) {
    html[data-view="mobile"] .mw-header-right { gap: 2px !important; }
    html[data-view="mobile"] .mw-header-link { padding: 5px 4px !important; font-size: 12px !important; }
    html[data-view="mobile"] .mw-lang-btn { max-width: 58px !important; padding: 5px 6px !important; flex: 0 0 auto !important; }
    html[data-view="mobile"] .mw-lang-btn-text { display: none !important; }
    html[data-view="mobile"] .mw-lang-btn-caret { display: none !important; }
}
/* 手机端选项卡改为单行横向滚动，避免第 4 个选项卡被裁掉 */
html[data-view="mobile"] .mw-page-tabs {
    flex-wrap: nowrap !important;
    overflow-x: auto !important;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
}
html[data-view="mobile"] .mw-page-tabs::-webkit-scrollbar { display: none; }
html[data-view="mobile"] .mw-page-tab { flex: 0 0 auto !important; }

html[data-view="mobile"] .mw-header-left {
    flex: 0 1 auto !important;
    min-width: 0 !important;
    overflow: hidden !important;
}
html[data-view="mobile"] .mw-logo-link { width: auto !important; }
html[data-view="mobile"] .mw-logo-text { min-width: 0 !important; overflow: hidden !important; }
html[data-view="mobile"] .mw-logo-name { font-size: 15px !important; white-space: nowrap !important; }
html[data-view="mobile"] .mw-logo-tagline { display: none !important; }

@media (max-width: 900px) {
    .mw-search-label { display: none !important; }
    .mw-header-inner { flex-wrap: wrap !important; row-gap: 8px !important; }
    .mw-search { order: 2 !important; flex: 0 1 auto !important; width: auto !important; max-width: none !important; margin-left: auto !important; }
    .mw-header-right { order: 3 !important; flex: 1 1 100% !important; flex-wrap: wrap !important; justify-content: flex-end !important; row-gap: 4px !important; }
    .mw-header-link { white-space: normal !important; overflow-wrap: anywhere !important; }
    .mw-logo-tagline { display: none !important; }
}


html[data-view="desktop"] .mw-search {
    flex: 0 1 420px !important;
    width: 420px !important;
    max-width: 420px !important;
    min-width: 0 !important;
}
html[data-view="desktop"] .mw-header-inner { flex-wrap: nowrap !important; }

html[data-view="mobile"] .mw-header-inner {
    width: 100% !important; max-width: 100% !important;
    box-sizing: border-box !important;
}
html[data-view="mobile"] .mw-search,
html[data-view="mobile"] .mw-search form { min-width: 0 !important; max-width: 100% !important; }
html[data-view="mobile"] .mw-search input[type=search] { min-width: 0 !important; width: 100% !important; }


@media (max-width: 900px) {
    .mw-article h2 { font-size: 34px !important; }
    .mw-article h3 { font-size: 32px !important; }
    .mw-article h4 { font-size: 30px !important; }
    .mw-article h5 { font-size: 28px !important; }
    .mw-article h6 { font-size: 26px !important; }
}
html[data-view="mobile"] .mw-article h2 { font-size: 34px !important; }
html[data-view="mobile"] .mw-article h3 { font-size: 32px !important; }
html[data-view="mobile"] .mw-article h4 { font-size: 30px !important; }
html[data-view="mobile"] .mw-article h5 { font-size: 28px !important; }
html[data-view="mobile"] .mw-article h6 { font-size: 26px !important; }


.mw-article h1, .mw-article h2, .mw-article h3,
.mw-article h4, .mw-article h5, .mw-article h6,
.mw-toc-title, .mw-panel-title, .mw-related-title {
    font-family: var(--cw-font-head, "Noto Serif SC", "Noto Serif CJK SC", serif) !important;
    font-weight: 400 !important;
}


.cw-box, .cw-box-note, .cw-box-warning, .cw-box-tip, .cw-quote,
.mw-notice, .mw-notice-info, .mw-notice-warn, .mw-notice-warning, .mw-notice-error,
.mw-syntax-live {
    border-left-width: 1px !important;
    border-left-style: solid !important;
    border-left-color: var(--border-light) !important;
}
html[data-theme="dark"] .cw-box-warning {
    border-left-width: 1px !important;
    border-left-color: #5a2f2a !important;
}


/* 贡献记录等宽表：移动端不压成逐字换行，改为容器内横向滚动 */
html[data-view="mobile"] .cw-table-scroll {
    overflow-x: auto !important;
    -webkit-overflow-scrolling: touch;
    max-width: 100%;
}
html[data-view="mobile"] .cw-table-scroll .mw-table {
    display: table !important;
    min-width: 760px;
    table-layout: auto !important;
}
html[data-view="mobile"] .cw-contrib-table td:nth-child(1),
html[data-view="mobile"] .cw-contrib-table td:nth-child(3),
html[data-view="mobile"] .cw-contrib-table td:nth-child(5),
html[data-view="mobile"] .cw-contrib-table th:nth-child(1),
html[data-view="mobile"] .cw-contrib-table th:nth-child(3),
html[data-view="mobile"] .cw-contrib-table th:nth-child(5) {
    white-space: nowrap;
}
html[data-view="mobile"] .cw-contrib-table td:nth-child(4),
html[data-view="mobile"] .cw-contrib-table th:nth-child(4) {
    min-width: 240px;
}

/* 移动端阅读：目录必须独占整行，正文标题另起一行，避免目录和一级标题并排 */
@media (max-width: 900px) {
    .mw-toc {
        display: block !important;
        width: 100% !important;
        min-width: 0 !important;
        max-width: 100% !important;
        box-sizing: border-box !important;
        clear: both !important;
        margin: 10px 0 16px !important;
    }
    .mw-article {
        display: block !important;
        width: 100% !important;
        max-width: 100% !important;
        clear: both !important;
        min-width: 0 !important;
    }
    html[data-view="mobile"] .mw-article h2,
    .mw-article h2 { font-size: 24px !important; line-height: 1.35 !important; margin: 22px 0 8px !important; }
    html[data-view="mobile"] .mw-article h3,
    .mw-article h3 { font-size: 22px !important; line-height: 1.35 !important; }
    html[data-view="mobile"] .mw-article h4,
    .mw-article h4 { font-size: 20px !important; line-height: 1.35 !important; }
    html[data-view="mobile"] .mw-article h5,
    .mw-article h5 { font-size: 19px !important; line-height: 1.35 !important; }
    html[data-view="mobile"] .mw-article h6,
    .mw-article h6 { font-size: 18px !important; line-height: 1.35 !important; }
}

/* 正文智能目录：强制独占整行，且不能与 h2 所在的 flex 标题行并排 */
.cw-toc-smart {
    display: block !important;
    width: 100% !important;
    max-width: 100% !important;
    min-width: 0 !important;
    box-sizing: border-box !important;
    clear: both !important;
    margin: 14px 0 !important;
}
.cw-toc-smart ol { margin: 0 !important; padding-left: 1.5em !important; }
.cw-toc-smart li { margin: 2px 0; line-height: 1.6; }
@media (max-width: 900px) {
    .mw-heading { display: block !important; }
    .mw-heading > .mw-editsection { margin-left: 0 !important; }
}
