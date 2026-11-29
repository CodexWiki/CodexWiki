
:root { --sidebar-w: 224px; --rightbar-w: 200px; --content-max: 960px; }

.mw-content-wrapper {
    display: flex;
    flex: 0 0 auto;          
    gap: 36px;
    align-items: flex-start;
    justify-content: center;
    width: 100%;
    padding: 24px 16px 48px;
}
.mw-content {
    flex: 0 1 var(--content-max);
    width: 100%;
    max-width: var(--content-max);
    min-width: 0;
    margin: 0;
}

.mw-rightbar {
    flex: 0 0 var(--rightbar-w);
    box-sizing: border-box;
    width: var(--rightbar-w);
    position: sticky;
    top: 64px;
    align-self: flex-start;
    font-size: 12.5px;
    padding: 0 8px 0 14px;
    background: transparent;
    border: none;
    border-left: 1px solid var(--border-faint);
    border-radius: 0;
    max-height: calc(100vh - 84px);
    overflow-y: auto;
}
.mw-panel {
    margin-bottom: 14px;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--border-faint);
}
.mw-panel:last-child { border-bottom: none; }
.mw-panel-title {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: .5px;
    text-transform: uppercase;
    color: var(--text-muted);
    margin-bottom: 6px;
    padding-bottom: 4px;
    border-bottom: 1px solid var(--border-faint);
}
.mw-panel-list { list-style: none; }
.mw-panel-list li a {
    display: block;
    padding: 4px 6px;
    margin-left: -6px;
    border-radius: 2px;
    font-size: 12.5px;
    color: var(--link);
}
.mw-panel-list li a:hover { background: var(--bg-hover); text-decoration: none; }
.mw-panel-list li a.is-active {
    font-weight: 600;
    color: var(--text);
    background: var(--bg-hover);
}
.mw-panel-row { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 6px; }
.mw-chip {
    padding: 3px 9px;
    border: 1px solid var(--border-light);
    border-radius: 2px;
    background: var(--bg);
    color: var(--text-subtle);
    font-size: 11.5px;
    font-family: inherit;
    cursor: pointer;
}
.mw-chip:hover { background: var(--bg-hover); }


.mw-sidebar {
    width: var(--sidebar-w);
    background: transparent;
    border-right: none;
}
.mw-main { margin-left: 0; }
.mw-logo { padding: 16px 12px 18px; }
.mw-logo-link { flex-direction: column; align-items: flex-start; gap: 8px; }
.mw-logo-mark { width: 44px; height: 44px; }
.mw-logo-mark svg { width: 44px; height: 44px; }
.mw-logo-name { font-size: 15px; }
.mw-logo-tagline { font-size: 11px; line-height: 1.4; }


.mw-file-placeholder {
    display: flex; flex-direction: column;
    align-items: center; justify-content: center;
    width: 160px; height: 110px;
    background: var(--bg-hover);
    color: var(--text-muted);
    font-size: 12px; text-align: center;
    border: 1px dashed var(--border);
    border-radius: 2px;
}
.mw-sidebar-bottom { margin-top: auto; }


.mw-form-table { width: 100%; border-collapse: collapse; margin: 8px 0 4px; }
.mw-form-table th {
    text-align: right; vertical-align: top;
    padding: 12px 14px 12px 0;
    font-weight: 700; font-size: 13.5px; width: 15%;
    white-space: nowrap; color: var(--text);
}
.mw-form-table td { padding: 8px 0; }
.mw-form-table input[type=file] { font-size: 13px; }
.mw-form-table .mw-input, .mw-form-table .mw-select { max-width: 520px; }
textarea.mw-input { font-family: inherit; resize: vertical; }


.mw-portlet { padding: 0 12px; margin-bottom: 20px; }
.mw-portlet h3 {
    font-size: 12px; font-weight: 700; letter-spacing: .4px;
    color: var(--text-subtle); margin: 0 0 6px;
    padding: 0 4px; text-transform: none;
}
.mw-portlet ul { list-style: none; margin: 0; padding: 0; }
.mw-portlet li { margin: 0 0 2px; }
.mw-portlet a {
    display: block; padding: 5px 6px; border-radius: 2px;
    font-size: 13px; color: var(--link); text-decoration: none;
}
.mw-portlet a:hover { background: var(--bg-hover); color: var(--link-hover); text-decoration: none; }


.mw-logo-header { padding: 0 14px 0 0; }
.mw-logo-header .mw-logo-link { flex-direction: row; align-items: center; gap: 8px; }
.mw-logo-header .mw-logo-mark { width: 36px; height: 36px; }
.mw-logo-header .mw-logo-mark svg { width: 36px; height: 36px; }
.mw-logo-header .mw-logo-name { font-size: 14px; }
.mw-logo-header .mw-logo-tagline { display: none; }

.mw-panel-current { color: var(--text-subtle); font-size: 12px; padding: 3px 4px; display: block; }




.mw-link-red { color: #d73333 !important; }
.mw-link-red:hover { text-decoration: underline; }






.mw-difftable { font-size: 13px; border-collapse: collapse; }
.mw-difftable code { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 12.5px; }
.mw-diff-sign { width: 22px; text-align: center; user-select: none; }
.mw-diff-del td { background: #ffe9e9; }
.mw-diff-add td { background: #e6f7ea; }
html[data-theme="dark"] .mw-diff-del td { background: #3a2020; }
html[data-theme="dark"] .mw-diff-add td { background: #1e3326; }
.mw-diff-ctx td { color: var(--text-muted); }
.mw-difftable td { padding: 2px 8px; vertical-align: top; }


.mw-footer-copy-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    row-gap: 10px;
    flex-wrap: wrap;
}
.mw-footer-copy-row .mw-footer-copy { margin: 0; flex: 1 1 auto; min-width: 0; }
.mw-footer-badges {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 6px;
    row-gap: 6px;
    flex: 0 0 auto;
    flex-wrap: wrap;
}
.mw-footer-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    flex: 0 0 auto;
    height: 31px;
    padding: 0 8px;
    box-sizing: border-box;
    
    background: #fff;
    border: 1px solid #dfe3e8;
    border-radius: 2px;
    color: #33383d;
    font-size: 11.5px;
    line-height: 1.5;
    text-decoration: none;
    white-space: nowrap;
    transition: border-color .15s, color .15s;
}
.mw-footer-badge.is-placeholder {
    width: 92px;
    height: 31px;
    padding: 0;
    border-style: dashed;
    border-color: #e2e6ea;
    background: #fff;
    box-shadow: none;
    pointer-events: none;
}
.mw-footer-badge:hover {
    background: #fff;
    border-color: #b9c0c8;
    color: #000;
    text-decoration: none;
}
.mw-footer-badge strong { color: #111; font-weight: 600; }
.mw-footer-badge-icon { display: block; flex: 0 0 auto; }
.mw-footer-badge img,
html[data-theme="dark"] .mw-footer-badge img { display: block; height: 29px; width: auto; }
html[data-theme="dark"] .mw-footer-badge {
    background: #fff;
    border-color: #dfe3e8;
    color: #33383d;
}
html[data-theme="dark"] .mw-footer-badge strong { color: #111; }
html[data-theme="dark"] .mw-footer-badge:hover { background: #fff; color: #000; }


.mw-alpha {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin: 0 0 14px;
    padding: 8px 0;
    border-bottom: 1px solid var(--border-light);
}
.mw-alpha-item {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 26px;
    height: 26px;
    padding: 0 6px;
    border: 1px solid var(--border-light);
    border-radius: 2px;
    font-size: 13px;
    color: var(--link);
    text-decoration: none;
}
.mw-alpha-item:hover { background: var(--bg-subtle); text-decoration: none; }
.mw-alpha-item.is-active { background: var(--accent); border-color: var(--accent); color: #fff; }


.mw-catbar {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin: 22px 0 4px;
    padding: 10px 0 0;
    border-top: 1px solid var(--border-light);
    font-size: 13px;
}
.mw-catbar-label { color: var(--text-muted); }
.mw-cat-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 9px;
    border: 1px solid var(--border-light);
    border-radius: 2px;
    background: var(--bg-subtle);
    color: var(--link);
    font-size: 12.5px;
    text-decoration: none;
}
.mw-cat-chip:hover { border-color: var(--border); text-decoration: none; }
.mw-cat-count { color: var(--text-muted); font-size: 11.5px; }
.mw-catlist { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0 20px; }
.mw-notice-warn { border-left-color: #bf3e2e; background: #fff2f0; }
.mw-notice-warning { border-left-color: #b7791f; background: #fff8e6; }
html[data-theme="dark"] .mw-notice-warning { background: #3a3220; color: #f0dca8; }
.mw-notice-error { border-left-color: #c0392b; background: #fdf0ee; color: #6b2a22; }
.mw-lock-hint { color: var(--text-subtle); cursor: default; }
.mw-sitenotice {
    padding: 9px 18px;
    background: #fff8e6;
    border-bottom: 1px solid #e8d8a8;
    color: #6b5320;
    font-size: 13px;
}
html[data-theme="dark"] .mw-sitenotice { background: #3a3220; border-bottom-color: #574a25; color: #f0dca8; }
.mw-lock-hint:hover { background: none; }
.mw-break { word-break: break-all; }
html[data-theme="dark"] .mw-notice-error { background: #3a2320; color: #f3d3cd; }
html[data-theme="dark"] .mw-notice-warn { background: #3a2320; }

