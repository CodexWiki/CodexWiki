
.mw-sidebar {
    position: fixed;
    top: 0; left: 0; bottom: 0;
    width: var(--sidebar-w);
    background: transparent;
    border-right: none;
    overflow-y: auto;
    padding: 12px 0 80px;
    z-index: 100;
}
.mw-sidebar.collapsed { transform: translateX(-100%); }


.mw-logo {
    padding: 4px 12px 16px;
    border-bottom: 1px solid var(--border-faint);
    margin-bottom: 8px;
}
.mw-logo-link {
    display: flex; align-items: center; gap: 10px;
    text-decoration: none !important;
}
.mw-logo-mark {
    flex: 0 0 auto;
    display: block;
    width: 40px; height: 40px;
    line-height: 0;
}
.mw-logo-text { display: flex; flex-direction: column; min-width: 0; }
.mw-logo-name {
    font-size: 16px; font-weight: 700;
    color: var(--accent); letter-spacing: .3px;
    line-height: 1.2;
}
.mw-logo-tagline {
    font-size: 10.5px; color: var(--text-muted);
    line-height: 1.35; margin-top: 2px;
}


.mw-nav-section { padding: 6px 12px 10px; }
.mw-nav-title {
    font-size: 11px; font-weight: 600;
    color: var(--text-muted);
    text-transform: uppercase; letter-spacing: .5px;
    padding: 4px 8px; margin-bottom: 2px;
}
.mw-nav-section ul { list-style: none; }
.mw-nav-section li a {
    display: block;
    padding: 5px 8px; border-radius: 2px;
    font-size: 13px; color: var(--link);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.mw-nav-section li a:hover {
    background: var(--bg-hover); text-decoration: none;
}
.mw-nav-section li a.is-active {
    font-weight: 600;
    color: var(--text);
    background: var(--bg-hover);
}


.mw-sidebar-bottom {
    padding: 10px 12px; margin-top: 8px;
    border-top: 1px solid var(--border-faint);
}
.mw-sidebar-action {
    display: block; padding: 6px 8px; border-radius: 2px;
    font-size: 12.5px; color: var(--text-subtle);
}
.mw-sidebar-action:hover { background: var(--bg-hover); text-decoration: none; }


.mw-main {
    margin-left: var(--sidebar-w);
    padding-top: var(--header-h);
    min-height: 100vh;
    display: flex; flex-direction: column;
}


.mw-header {
    position: fixed !important;
    top: 0 !important;
    left: 0;
    right: 0;
    z-index: 50;
    background: var(--bg);
    border-bottom: 1px solid var(--border-light);
    height: var(--header-h);
}
.mw-header-inner {
    display: flex; align-items: center; gap: 12px;
    height: 100%; padding: 0 16px;
    max-width: 100%;
}
.mw-header-left { display: flex; align-items: center; gap: 8px; flex: 0 0 auto; }
.mw-icon-btn {
    display: flex; align-items: center; justify-content: center;
    width: 32px; height: 32px; border: none; border-radius: 2px;
    background: transparent; color: var(--text-subtle); cursor: pointer;
}
.mw-icon-btn:hover { background: var(--bg-hover); }


.mw-search { flex: 1 1 auto; max-width: 480px; }
.mw-search form { position: relative; display: flex; }
.mw-search-label {
    position: absolute; left: 12px; top: -9px;
    font-size: 11px; color: var(--text-muted);
    background: var(--bg); padding: 0 4px;
    pointer-events: none;
    
    white-space: nowrap;
    max-width: calc(100% - 60px);
    overflow: hidden;
    text-overflow: ellipsis;
}
.mw-search input[type=search] {
    width: 100%; height: 32px;
    padding: 5px 36px 5px 12px;
    border: 1px solid var(--border); border-radius: 2px;
    background: var(--bg); color: var(--text);
    font-size: 13px; font-family: inherit;
    outline: none;
}
.mw-search input[type=search]:focus { border-color: var(--link); }
.mw-search-btn {
    position: absolute; right: 2px; top: 2px;
    width: 28px; height: 28px;
    display: flex; align-items: center; justify-content: center;
    border: none; border-radius: 2px;
    background: transparent; color: var(--text-subtle); cursor: pointer;
}
.mw-search-btn:hover { background: var(--bg-hover); }


.mw-search-compact { flex: 0 0 auto !important; width: auto !important; max-width: none !important; }
.mw-search-icon {
    display: flex; align-items: center; justify-content: center;
    width: 44px; height: 44px; border-radius: 4px;
    color: var(--text-subtle);
}
.mw-search-icon:hover { background: var(--bg-hover); }
.mw-search-icon .cw-icon { width: 22px; height: 22px; }


.cw-search-page { display: flex; gap: 8px; margin: 4px 0 14px; }
.cw-search-page input[type=search] {
    flex: 1 1 auto; min-width: 0;
    height: 40px; padding: 0 12px;
    border: 1px solid var(--border); border-radius: 2px;
    background: var(--bg); color: var(--text);
    font-size: 15px; font-family: inherit; outline: none;
}
.cw-search-page input[type=search]:focus { border-color: var(--link); }
.cw-search-page-btn {
    flex: 0 0 auto; height: 40px; padding: 0 18px;
    border: 1px solid var(--border); border-radius: 2px;
    background: var(--bg-hover); color: var(--text);
    font-size: 14px; font-family: inherit; cursor: pointer;
}
.cw-search-page-btn:hover { background: var(--link); color: #fff; border-color: var(--link); }


.mw-header-right { display: flex; align-items: center; gap: 4px; margin-left: auto; flex: 0 0 auto; }
.mw-header-link {
    padding: 6px 10px; border-radius: 2px;
    font-size: 12.5px; color: var(--text-subtle); white-space: nowrap;
}
.mw-header-link:hover { background: var(--bg-hover); text-decoration: none; }

.mw-lang-select {
    height: 28px;
    min-width: 110px;
    max-width: 150px;
    flex: 0 0 auto;
    width: 118px;
    padding: 2px 6px;
    border: 1px solid var(--border-light);
    border-radius: 2px;
    background: var(--bg);
    color: var(--text-subtle);
    font-size: 12px;
    font-family: inherit;
    cursor: pointer;
}
.mw-header-icon { display: flex; align-items: center; justify-content: center; width: 32px; padding: 6px; }



.cw-lic-wrap { display: flex; gap: 18px; align-items: flex-start; margin: 12px 0 24px; }
.cw-lic-nav {
    flex: 0 0 240px;
    border: 1px solid var(--border-light);
    background: var(--bg-elev, var(--bg));
    padding: 6px;
    position: sticky; top: calc(var(--header-h) + 8px);
}
.cw-lic-nav-item {
    display: flex; justify-content: space-between; align-items: baseline;
    gap: 8px; padding: 7px 9px; border-radius: 2px;
    font-size: 13px; color: var(--text-subtle);
    text-decoration: none;
}
.cw-lic-nav-item:hover { background: var(--bg-hover); text-decoration: none; }
.cw-lic-nav-item.is-active { background: var(--bg-hover); color: var(--text); font-weight: 600; }
.cw-lic-nav-name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cw-lic-nav-size { flex: 0 0 auto; font-size: 11px; color: var(--text-muted); }
.cw-lic-nav-empty { padding: 10px; font-size: 13px; color: var(--text-muted); }

.cw-lic-body {
    flex: 1 1 auto; min-width: 0;
    border: 1px solid var(--border-light);
    padding: 18px 22px 26px;
    background: var(--bg);
}
.cw-lic-head {
    display: flex; justify-content: space-between; align-items: baseline;
    gap: 10px; padding-bottom: 10px; margin-bottom: 14px;
    border-bottom: 1px solid var(--border-faint);
    font-size: 12px; color: var(--text-muted);
}
.cw-lic-file { font-family: ui-monospace, "SFMono-Regular", Menlo, monospace; }
.cw-lic-content { font-size: 14.5px; line-height: 1.85; color: var(--text); }
.cw-lic-h2 { font-size: 20px; margin: 0 0 14px; font-weight: 600; }
.cw-lic-h3 { font-size: 16px; margin: 22px 0 10px; font-weight: 600; }
.cw-lic-h4 { font-size: 14.5px; margin: 16px 0 8px; font-weight: 600; }
.cw-lic-p { margin: 0 0 12px; }
.cw-lic-ul, .cw-lic-ol { margin: 0 0 12px; padding-left: 22px; }
.cw-lic-ul li, .cw-lic-ol li { margin: 4px 0; }
.cw-lic-sub { list-style: none; margin-left: -14px; color: var(--text-subtle); font-size: 13.5px; }
.cw-lic-table { border-collapse: collapse; width: 100%; margin: 0 0 14px; font-size: 13.5px; }
.cw-lic-table td { border: 1px solid var(--border-light); padding: 6px 10px; word-break: break-word; }
.cw-lic-table td:first-child { width: 42%; }
.cw-lic-content code {
    font-family: ui-monospace, "SFMono-Regular", Menlo, monospace;
    font-size: 13px; background: var(--bg-hover); padding: 1px 5px; border-radius: 2px;
}
.cw-lic-content a { color: var(--link); }

@media (max-width: 900px) {
    .cw-lic-wrap { flex-direction: column; }
    .cw-lic-nav { flex: 1 1 auto; width: 100%; position: static; }
}


.cw-lic-single { margin: 12px 0 18px; }
.cw-lic-hr { border: 0; border-top: 1px solid var(--border-light); margin: 22px 0; }


.cw-lic-fontsec {
    margin: 18px 0 28px; padding: 16px 20px 18px;
    border: 1px solid var(--border-light); background: var(--bg-elev, var(--bg));
}
.cw-lic-fontsec-head { display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap; margin-bottom: 4px; }
.cw-lic-fontsec-head .cw-lic-h3 { margin: 0; }
.cw-lic-fontsec-note { font-size: 12px; color: var(--text-muted); }
.cw-lic-fontlock { font-size: 13px; color: var(--text-muted); margin: 6px 0 10px; }
.cw-lic-fontgrid {
    display: grid; gap: 8px; margin-top: 10px;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
}
.cw-lic-fontitem {
    display: block; width: 100%; min-width: 0; text-align: left;
    padding: 10px 12px; border: 1px solid var(--border-light); border-radius: 4px;
    background: var(--bg); cursor: pointer; color: var(--text);
    overflow: hidden;
}
.cw-lic-fontitem:hover:not(:disabled) { border-color: var(--link); }
.cw-lic-fontitem.is-on { border-color: var(--link); background: rgba(51,102,204,.06); }
.cw-lic-fontitem:disabled { cursor: default; opacity: .82; }
.cw-lic-fontitem .cw-fontitem-name { display: block; font-size: 15px; }
.cw-lic-fontitem .cw-fontitem-kind { display: inline-block; margin: 3px 0 0; font-size: 11px;
    color: var(--text-muted); border: 1px solid var(--border-light); border-radius: 3px; padding: 0 5px; }
.cw-lic-fontitem .cw-fontitem-name,
.cw-lic-fontitem .cw-fontitem-note { overflow-wrap: anywhere; word-break: break-word; }
.cw-lic-fontitem .cw-fontitem-note { display: block; margin-top: 3px; font-size: 12px; color: var(--text-subtle); }
.cw-lic-fontmsg { margin-top: 10px; font-size: 12px; color: var(--text-muted); }

@media (max-width: 640px) {
    .cw-lic-fontgrid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .cw-lic-fontsec { padding: 14px 14px 16px; }
}
.cw-lic-subhead { margin: 14px 0 4px; font-weight: 600; }


.cw-cdn-dot {
    display: inline-block; width: 7px; height: 7px; border-radius: 50%;
    margin-left: 5px; vertical-align: 1px; background: #a2a9b1;
}
.cw-cdn-dot.is-wait { background: #a2a9b1; animation: cwDotPulse 1s ease-in-out infinite alternate; }
.cw-cdn-dot.is-ok   { background: #2e7d32; }
.cw-cdn-dot.is-bad  { background: #c0392b; }
@keyframes cwDotPulse { from { opacity: .35 } to { opacity: 1 } }
.cw-cdn-bad { color: #c0392b; }
