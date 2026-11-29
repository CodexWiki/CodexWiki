
@media (max-width: 768px) {
    html[data-view="auto"] .cw-mobile-rules { display: block; }
}


@media (max-width: 768px) {
    .mw-rightbar { display: none !important; }
    .mw-header { position: sticky !important; top: 0 !important; height: auto !important; padding: 8px 12px !important; }
    .mw-header-inner { flex-wrap: wrap; gap: 8px; }
    .mw-search-form { flex: 1 1 100%; order: 3; }
    .mw-content-wrapper { padding: 14px 12px 40px !important; gap: 0 !important; }
    .mw-content { max-width: 100% !important; flex: 1 1 100%; }
    body { font-size: 16px; }
    .mw-page-title { font-size: 36px; line-height: 1.1; padding-bottom: 0.06em; }
    .mw-page-tabs { flex-wrap: wrap; }
    .mw-content table { display: block; overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .mw-input, .mw-select, .mw-textarea { font-size: 16px; }
    .mw-btn, .mw-page-tab, .mw-footer-link { min-height: 40px; }
    .mw-footer-badges { justify-content: center; }
    .mw-editor-toolbar { flex-wrap: wrap; gap: 4px; }
    .mw-icon-btn { width: 40px; height: 40px; }
    .mw-sidebar { transform: translateX(-100%); }
    .mw-main { margin-left: 0 !important; padding-top: 0 !important; }
}
html[data-view="mobile"] .mw-rightbar { display: none !important; }
html[data-view="mobile"] .mw-header { position: sticky !important; top: 0 !important; height: auto !important; padding: 8px 12px !important; }
html[data-view="mobile"] .mw-content-wrapper { padding: 14px 12px 40px !important; gap: 0 !important; }
html[data-view="mobile"] .mw-content { max-width: 100% !important; }
html[data-view="mobile"] .mw-main { margin-left: 0 !important; padding-top: 0 !important; }
html[data-view="mobile"] .mw-page-title { font-size: 36px; line-height: 1.1; padding-bottom: 0.06em; }
html[data-view="mobile"] .mw-content table { display: block; overflow-x: auto; }
html[data-view="desktop"] .mw-rightbar { display: block; }


.mw-viewswitch {
    display: inline-flex; gap: 8px; align-items: center;
    font-size: 12px; color: var(--text-muted);
}
.mw-viewswitch a {
    padding: 2px 8px; border: 1px solid var(--border-light); border-radius: 2px;
    color: var(--text-subtle); text-decoration: none;
}
.mw-viewswitch a.is-on { background: var(--bg-hover); color: var(--text); font-weight: 600; }


@media (max-width: 900px) {
    .mw-content-wrapper { display: block !important; width: 100% !important; padding: 14px 12px 32px !important; gap: 0 !important; }
    .mw-content { max-width: 100% !important; width: 100% !important; margin: 0 !important; flex: 1 1 auto !important; }
    .mw-footer-inner { max-width: 100% !important; }
    .mw-footer-badges { flex-wrap: wrap !important; justify-content: flex-start !important; }
    .mw-rightbar { display: none !important; }
}
html[data-view="mobile"] .mw-main { margin-left: 0 !important; padding-top: 0 !important; width: 100% !important; max-width: 100% !important; }
html[data-view="mobile"] .mw-content-wrapper { display: block !important; width: 100% !important; max-width: 100% !important; padding: 14px 12px 32px !important; gap: 0 !important; min-width: 0 !important; overflow-x: clip; }
html[data-view="mobile"] .mw-content { max-width: 100% !important; width: 100% !important; margin: 0 !important; flex: 1 1 auto !important; min-width: 0 !important; box-sizing: border-box !important; overflow-wrap: anywhere; }

html[data-view="mobile"] .mw-splist { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
@media (max-width: 900px) {
    .mw-splist { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
}

html[data-view="mobile"], html[data-view="mobile"] body {
    overflow-x: hidden !important; max-width: 100% !important; width: 100% !important;
}
html[data-view="mobile"] body.cw-tools-open { overflow: hidden !important; }
@media (max-width: 900px) {
    html, body { overflow-x: hidden !important; max-width: 100% !important; }
    body.cw-tools-open { overflow: hidden !important; }
}
html[data-view="mobile"] .mw-footer-inner { max-width: 100% !important; }
html[data-view="mobile"] .mw-footer-badges { flex-wrap: wrap !important; justify-content: flex-start !important; }
html[data-view="mobile"] .mw-rightbar { display: none !important; }
html[data-view="mobile"] .mw-header { position: sticky !important; top: 0 !important; }


html[data-view="mobile"] .mw-header { width: 100% !important; left: 0 !important; right: 0 !important; }
html[data-view="mobile"] .mw-header-inner { max-width: 100% !important; width: 100% !important; padding: 0 12px !important; }
html[data-view="mobile"] .mw-footer { width: 100% !important; }
html[data-view="mobile"] body { overflow-x: hidden; }
html[data-view="mobile"] .mw-footer-badge { flex: 0 0 auto; }



html[data-view="mobile"] .mw-file img,
html[data-view="mobile"] .mw-content img {
    max-width: 100% !important; height: auto !important;
}

html[data-view="mobile"] .mw-file-left,
html[data-view="mobile"] .mw-file-right {
    float: none !important; display: inline-block !important; width: fit-content !important;
    max-width: 100% !important; margin: 10px 0 !important; box-sizing: border-box !important;
}
@media (max-width: 900px) {
    .mw-file img, .mw-content img { max-width: 100% !important; height: auto !important; }
    .mw-file-left, .mw-file-right {
        float: none !important; display: inline-block !important; width: fit-content !important;
        max-width: 100% !important; margin: 10px 0 !important; box-sizing: border-box !important;
    }
}


