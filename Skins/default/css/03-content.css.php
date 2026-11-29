
.mw-content-wrapper { flex: 0 0 auto; padding: 24px 16px 48px; }
.mw-content {
    max-width: var(--content-max);
    margin: 0 auto;
    width: 100%;
}
.mw-content a { text-decoration: none; }


.mw-page-title {
    font-family: var(--cw-font-head, "Noto Serif SC", "Noto Serif CJK SC", serif);
    font-size: 40px; font-weight: 400; line-height: 1.15;
    color: var(--text); margin: 0.15em 0 0.1em;
    border-bottom: 1px solid var(--border-light);
    padding-bottom: 0.08em;
    display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 8px 14px;
}
.mw-title-text { min-width: 0; }
.mw-title-views { font-family: var(--cw-font-ui, sans-serif); font-size: 12px; font-weight: 400; color: #666; white-space: nowrap; flex: none; }
.mw-page-sub {
    display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
    font-size: 13px; color: var(--text-muted);
    padding-bottom: 8px;
    border-bottom: 1px solid var(--border-faint);
    margin-bottom: 16px;
}


.mw-page-tabs {
    display: flex; align-items: center; gap: 2px;
    border-bottom: 1px solid var(--border-light);
    margin-bottom: 14px; flex-wrap: wrap;
}
.mw-page-tab {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 7px 12px;
    font-size: 13px; color: var(--link);
    border: 1px solid transparent;
    border-bottom: none;
    border-radius: 2px 2px 0 0;
    white-space: nowrap;
}
.mw-page-tabs button.mw-page-tab { font-family: inherit; font-size: 13px; }
.mw-page-tab:hover { background: var(--bg-hover); text-decoration: none; }
.mw-page-tab.is-active {
    color: var(--text); font-weight: 600;
    background: var(--bg-subtle);
    border-color: var(--border-light);
    border-bottom: 1px solid var(--bg-subtle);
    margin-bottom: -1px;
}
.mw-page-tabs-spacer { flex: 1 1 auto; }


.mw-notice {
    display: flex; gap: 10px; align-items: flex-start;
    padding: 10px 14px; margin: 12px 0;
    background: var(--bg-subtle);
    border: 1px solid var(--border-light);
    border-left: 3px solid var(--accent);
    border-radius: 2px;
    font-size: 13px; color: var(--text-subtle);
}


.mw-article { font-size: inherit; line-height: 1.75; }
.mw-article p { margin: 0 0 14px; }
.mw-article h2 {
    font-size: 38px; font-weight: 700; margin: 26px 0 10px;
    padding-bottom: 4px; border-bottom: 1px solid var(--border-faint);
    line-height: 1.2;
}
.mw-article h3 { font-size: 36px; font-weight: 700; margin: 20px 0 8px; line-height: 1.2; }
.mw-article h4 { font-size: 34px; font-weight: 700; margin: 16px 0 6px; line-height: 1.2; }
.mw-article h5 { font-size: 32px; font-weight: 700; margin: 14px 0 5px; line-height: 1.2; }
.mw-article h6 { font-size: 30px; font-weight: 700; margin: 12px 0 4px; line-height: 1.2; }
.mw-article ul, .mw-article ol { margin: 0 0 14px 1.6em; }
.mw-article li { margin-bottom: 4px; }
.mw-article strong { font-weight: 700; }
.mw-article code {
    background: var(--bg-subtle); padding: 1px 5px;
    border-radius: 2px; font-family: ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace;
    font-size: 12.5px;
}
.mw-empty { color: var(--text-muted); font-style: italic; }


.mw-article figure, .mw-file {
    display: inline-block; max-width: 100%;
    margin: 8px 0; padding: 4px;
    border: 1px solid var(--border-light);
    background: var(--bg-subtle);
    border-radius: 2px;
    vertical-align: top;
}
.mw-file-left { float: left; margin: 4px 16px 12px 0; max-width: 45%; }
.mw-file-right { float: right; margin: 4px 0 12px 16px; max-width: 45%; }
.mw-article figure img { display: block; max-width: 100%; height: auto; border-radius: 2px; }

.mw-article img { max-width: 100%; height: auto; box-sizing: border-box; }
.mw-article table { max-width: 100%; }
.mw-article figcaption {
    font-size: 11.5px; color: var(--text-muted);
    text-align: center; padding: 4px 2px;
    border-top: 1px solid var(--border-faint); margin-top: 4px;
}


.mw-toc {
    display: inline-block; min-width: 220px; max-width: 100%;
    margin: 12px 0 20px; padding: 10px 14px;
    background: var(--bg-subtle);
    border: 1px solid var(--border-light);
    border-radius: 2px;
    font-size: 13px;
}
.mw-toc-title {
    font-weight: 700; font-size: 12.5px;
    color: var(--text-subtle);
    padding-bottom: 6px; margin-bottom: 4px;
    border-bottom: 1px solid var(--border-faint);
}
.mw-toc ul { list-style: none; }
.mw-toc li { padding: 2px 0; }


.mw-page-foot {
    margin-top: 32px; padding-top: 12px;
    border-top: 1px solid var(--border-faint);
    font-size: 12px; color: var(--text-muted);
    display: flex; gap: 16px; flex-wrap: wrap;
}




.cw-inline-form { margin: 0; }
.cw-inline-box {
    width: 100%;
    min-height: 46vh;
    box-sizing: border-box;
    font-family: var(--mono, ui-monospace, monospace);
    font-size: 14px;
    line-height: 1.7;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--bg-elev, var(--bg));
    color: var(--text);
    resize: vertical;
}
.cw-inline-bar {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 10px;
    flex-wrap: wrap;
}
.cw-inline-hint { font-size: 12px; opacity: .6; }


.cw-profile {
    display: flex;
    gap: 20px;
    align-items: flex-start;
    margin: 12px 0 20px;
    flex-wrap: wrap;
}
.cw-profile-avatar { flex: 0 0 auto; text-align: center; }
.cw-profile-avatar img {
    width: 96px; height: 96px;
    border-radius: 50%;
    object-fit: cover;
    border: 1px solid var(--border-light);
    background: var(--bg-hover);
    display: block;
}
.cw-avatar-form { margin-top: 8px; }
.cw-avatar-btn {
    display: inline-block;
    font-size: 12px;
    padding: 4px 10px;
    border: 1px solid var(--border);
    border-radius: 6px;
    cursor: pointer;
    color: var(--link);
}
.cw-avatar-btn input[type=file] { display: none; }
.cw-avatar-hint { display: block; margin-top: 4px; font-size: 11px; opacity: .55; }
.cw-profile-body { flex: 1 1 320px; min-width: 0; }
.cw-profile-stats {
    display: flex;
    gap: 22px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}
.cw-stat b { display: block; font-size: 20px; font-weight: 600; }
.cw-stat span { font-size: 12px; opacity: .6; }
.cw-profile-bio { margin: 10px 0; }
.cw-profile-bio p { margin: 0 0 10px; line-height: 1.75; }


.cw-header-user { display: inline-flex; align-items: center; gap: 6px; }
.cw-header-avatar {
    width: 22px; height: 22px;
    border-radius: 50%;
    object-fit: cover;
    border: 1px solid var(--border-light);
    vertical-align: middle;
}
