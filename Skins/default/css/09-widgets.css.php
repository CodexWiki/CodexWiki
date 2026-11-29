
.mw-diff-split {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    font-size: 13px;
    margin: 8px 0 4px;
}
.mw-diff-split th {
    padding: 6px 8px;
    text-align: left;
    font-size: 12px;
    font-weight: 600;
    color: var(--text-subtle);
    background: var(--bg-subtle);
    border-bottom: 1px solid var(--border);
}
.mw-diff-split td {
    width: 44%;
    vertical-align: top;
    padding: 3px 8px;
    border-bottom: 1px solid var(--border);
}
.mw-diff-split td.num {
    width: 6%;
    text-align: right;
    color: var(--text-subtle);
    font-size: 11px;
    background: var(--bg-subtle);
    user-select: none;
}
.mw-diff-split td code {
    white-space: pre-wrap;
    word-break: break-word;
    background: none;
    padding: 0;
}
.mw-diff-split td.del { background: #fdecea; }
.mw-diff-split td.add { background: #e9f8ef; }
.mw-diff-split td.empty { background: #f6f6f6; }
html[data-theme="dark"] .mw-diff-split td.del { background: #3b2222; }
html[data-theme="dark"] .mw-diff-split td.add { background: #1e3a2a; }
html[data-theme="dark"] .mw-diff-split td.empty { background: #23262b; }


.mw-splist {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 2px 14px;
    list-style: none;
    padding: 0;
    margin: 0 0 8px;
}
.mw-splist li {
    padding: 0;
    border: 0;
    background: none;
}
.mw-splist li a {
    display: block;
    padding: 4px 6px;
    border-radius: 4px;
    font-size: 14px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.mw-splist li a:hover {
    background: var(--bg-hover);
    text-decoration: none;
}



.cw-ic { width: 20px; height: 20px; display: inline-block; vertical-align: -4px; }
.mw-tool .cw-ic { width: 16px; height: 16px; vertical-align: -3px; margin-right: 4px; }
.cw-ic-btn { display: inline-flex; align-items: center; gap: 6px; }


.mw-edittoolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    align-items: center;
    padding: 6px 8px;
    margin: 0;
    background: var(--bg-subtle);
    border: 1px solid var(--border);
    border-bottom: 0;
    border-radius: 3px 3px 0 0;
}
.mw-tool {
    font: inherit;
    font-size: 13px;
    line-height: 1.6;
    padding: 3px 9px;
    cursor: pointer;
    color: var(--text);
    background: var(--bg);
    border: 1px solid var(--border);
    border-radius: 3px;
}
.mw-tool:hover { background: var(--bg-hover); }
.mw-tool-sep { width: 1px; height: 18px; background: var(--border); margin: 0 4px; }
.mw-textarea.with-toolbar { border-radius: 0 0 3px 3px; }
.mw-editor-status {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 5px 8px;
    font-size: 12px;
    color: var(--text-subtle);
    border: 1px solid var(--border);
    border-top: 0;
    border-radius: 0 0 3px 3px;
    margin-bottom: 12px;
}
.mw-editor-status-spacer { flex: 1 1 auto; }


.mw-tool-panel {
    border: 1px solid var(--border);
    border-radius: 3px;
    background: var(--bg-subtle);
    padding: 10px;
    margin: 8px 0;
}
.mw-tool-panel-row {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.mw-tool-panel-row + .mw-tool-panel-row { margin-top: 8px; }
.mw-tool-panel-row label { font-size: 12.5px; color: var(--text-subtle); }
.mw-tool-panel-row input[type="text"] {
    flex: 1 1 160px;
    min-width: 120px;
    padding: 4px 8px;
    font-size: 13px;
    font-family: inherit;
    border: 1px solid var(--border);
    border-radius: 2px;
    background: var(--bg);
    color: var(--text);
}
.mw-tool-panel-spacer { flex: 1 1 auto; }
.mw-btn-small { padding: 3px 9px; font-size: 12.5px; }
.mw-char-grid { gap: 3px; }
.mw-char {
    width: 30px; height: 28px;
    font-size: 15px; line-height: 1;
    border: 1px solid var(--border);
    background: var(--bg);
    color: var(--text);
    border-radius: 2px;
    cursor: pointer;
}
.mw-char:hover { background: var(--bg-hover); }


.mw-syntax-live {
    border: 1px solid var(--border);
    border-left-width: 3px;
    border-radius: 2px;
    padding: 7px 10px;
    margin: 8px 0;
    font-size: 12.5px;
    line-height: 1.6;
}
.mw-syntax-live.is-ok { border-left-color: #36c; color: var(--text-subtle); background: var(--bg-subtle); }
.mw-syntax-live.is-bad { border-left-color: #d33; background: #fdf2f2; color: #7a1c1c; }
body[data-theme="dark"] .mw-syntax-live.is-bad { background: #2a1b1b; color: #f0c0c0; }
.mw-syntax-live-head { font-weight: 600; }
.mw-syntax-live-list { margin: 4px 0 0 18px; padding: 0; }
.mw-syntax-live-list li { margin: 2px 0; }


body.mw-editor-fullscreen .mw-sidebar,
body.mw-editor-fullscreen .mw-toolbar,
body.mw-editor-fullscreen .mw-header,
body.mw-editor-fullscreen .mw-page-foot { display: none !important; }
body.mw-editor-fullscreen .mw-content-wrapper { max-width: 100% !important; }
body.mw-editor-fullscreen .mw-textarea.with-toolbar { min-height: 70vh; }
.mw-editsection {
    font-size: 12px;
    font-weight: normal;
    margin-left: 10px;
    opacity: .75;
}
.mw-heading { display: flex; align-items: baseline; gap: 6px; }
.mw-heading h2, .mw-heading h3, .mw-heading h4 { margin-bottom: 6px; }
.mw-refs {
    margin: 18px 0 0;
    padding: 10px 14px;
    border-top: 1px solid var(--border);
    font-size: 13px;
}
.mw-refs-title { font-weight: 600; margin-bottom: 6px; }
.mw-refs ol { margin: 0 0 0 22px; }
.cw-ref a { font-size: 11px; text-decoration: none; }


.cw-gallery {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
    margin: 16px 0;
}
.cw-gallery-item {
    margin: 0;
    padding: 6px;
    border: 1px solid var(--border-light);
    border-radius: 3px;
    background: var(--bg-subtle);
}
.cw-gallery-item img { width: 100%; height: auto; display: block; }
.cw-gallery-missing { border-style: dashed; }
.cw-gallery-ph {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    height: 110px;
    font-size: 12px;
    color: var(--text-subtle);
    gap: 4px;
}
.cw-gallery-item figcaption {
    font-size: 12px;
    color: var(--text-subtle);
    margin-top: 5px;
    text-align: center;
}
.cw-poem {
    margin: 14px 0;
    padding: 10px 16px;
    border-left: 3px solid var(--border);
    font-family: var(--mono, monospace);
    font-size: 13px;
    line-height: 1.9;
    background: var(--bg-subtle);
}
.cw-hl {
    margin: 16px 0;
    border: 1px solid var(--border-light);
    border-radius: 3px;
    overflow: auto;
}
.cw-hl-bar {
    padding: 4px 10px;
    font-size: 11px;
    color: var(--text-subtle);
    background: var(--bg-subtle);
    border-bottom: 1px solid var(--border-light);
}
.cw-hl-table { border-collapse: collapse; width: 100%; font-size: 13px; }
.cw-hl-num {
    width: 42px;
    text-align: right;
    padding: 1px 8px;
    color: var(--text-subtle);
    background: var(--bg-subtle);
    border-right: 1px solid var(--border-light);
    user-select: none;
}
.cw-hl-line { padding: 1px 10px; font-family: var(--mono, monospace); white-space: pre; }



.cw-community { margin-top: 26px; }
.cw-community-head {
    display: flex; align-items: baseline; gap: 10px;
    padding-bottom: 8px; border-bottom: 1px solid var(--border);
}
.cw-community-head h2 { margin: 0; font-size: 18px; }
.cw-community-count { font-size: 12px; color: var(--text-subtle); }

.cw-post-compose { margin: 12px 0; }
.cw-post-compose > summary { cursor: pointer; display: inline-block; padding: 5px 0; font-size: 13px; font-weight: 700; color: var(--link); }
.cw-post-compose[open] > summary { margin-bottom: 6px; }

.cw-post-form {
    margin: 12px 0; padding: 0;
    border: 0; background: transparent;
}
.cw-post-form .mw-fieldset { margin: 0; background: var(--bg-subtle); }
.cw-post-form .mw-input,
.cw-post-form .mw-textarea { width: 100%; box-sizing: border-box; margin-bottom: 6px; }
.cw-post-form .mw-textarea { min-height: 76px; resize: vertical; }

.cw-comment-section { margin: 10px 0 6px; padding: 9px 10px 10px; background: var(--bg-subtle); }
.cw-home-comments { margin-top: 22px; }
.cw-home-comments-title { margin: 0 0 8px; font-size: 17px; }
.cw-home-comment { margin: 8px 0; padding: 8px 10px 9px; background: var(--bg); }
.cw-home-comment > legend { padding: 0 .5em; font-size: 13.5px; font-weight: 700; }
.cw-home-comment[data-depth="0"] { padding-top: 11px; padding-bottom: 12px; }
.cw-home-reply-item { margin-top: 8px; }
.cw-home-reply-item[data-depth="1"] { margin-left: 14px; }
.cw-home-reply-head { font-size: 12.5px; font-weight: 600; margin-bottom: 2px; }
.cw-home-comment-label { color: var(--text-subtle); font-weight: 400; font-size: 12px; }
.cw-home-comment-text { font-size: 13.5px; line-height: 1.7; }
.cw-home-reply { margin-top: 6px; }
.cw-home-reply > summary { cursor: pointer; font-size: 12px; color: var(--link); }
.cw-home-reply-form { margin-top: 6px; }
.cw-home-reply-form .mw-textarea { width: 100%; box-sizing: border-box; min-height: 52px; resize: vertical; }

.cw-home-comment-form { margin-top: 14px; padding-top: 10px; border-top: 1px solid var(--border-light); }
.cw-home-comment-form .mw-textarea { width: 100%; box-sizing: border-box; min-height: 68px; resize: vertical; }

.cw-comment-delete .mw-btn { min-height: 26px; padding: 0 8px; font-size: 12px; }

.cw-comment-empty { padding: 6px 0 2px; font-size: 12.5px; color: var(--text-subtle); }

.cw-comment-section > legend { padding: 0 .5em; font-size: 12.5px; font-weight: 700; color: var(--text-subtle); }
.cw-comment-section .cw-reply-form .mw-fieldset { background: var(--bg); }

.cw-community-guest {
    display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
    margin: 10px 0; font-size: 13px; color: var(--text-muted);
}

.cw-post {
    margin: 14px 0; padding: 12px;
    border: 1px solid var(--border); border-radius: 0;
    background: var(--bg);
}
.cw-post-head { display: flex; align-items: baseline; gap: 8px; flex-wrap: wrap; }
.cw-post-title { margin: 0; font-size: 16px; line-height: 1.4; }
.cw-post-meta { font-size: 12px; color: var(--text-subtle); }
.cw-dot { margin: 0 5px; opacity: .5; }
.cw-post-body { margin: 8px 0; line-height: 1.75; }
.cw-post-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.cw-post-commentcount { font-size: 12px; color: var(--text-subtle); }
.cw-post-langbar {
    display: flex; align-items: center; gap: 6px; flex-wrap: wrap;
    margin: 8px 0 4px; padding: 6px 8px;
    border: 1px solid var(--border-faint); background: var(--bg-subtle);
    font-size: 12px;
}
.cw-post-langbar-label { color: var(--text-subtle); }
.cw-post-langbar-empty { color: var(--text-subtle); }
.cw-post-lang-invite { color: var(--text-subtle); font-size: 12px; }
.cw-post-lang-link {
    display: inline-flex; align-items: center; gap: 4px;
    min-height: 24px; padding: 0 6px;
    color: var(--link); text-decoration: none;
    border: 1px solid var(--border-light); border-radius: 2px;
    background: var(--bg); line-height: 1.2;
}
.cw-post-lang-link:hover { text-decoration: none; border-color: var(--link); background: var(--bg-hover); }
.cw-post-lang-link.is-current { font-weight: 600; text-decoration: none; box-shadow: inset 0 0 0 1px var(--link); }
.cw-post-lang-origin { color: var(--text-subtle); }
.cw-post-lang-author { margin-left: 4px; font-size: 11px; color: var(--text-subtle); }
.cw-post-lang-pending { color: var(--text-subtle); cursor: default; border-style: dashed; background: var(--bg-subtle); }
.cw-post-lang-state { margin-left: 4px; font-size: 11px; color: #b45309; }
.cw-post-lang-add {
    margin-left: auto; color: var(--link); text-decoration: none;
    display: inline-flex; align-items: center; min-height: 24px;
    border: 1px solid var(--link); border-radius: 2px; padding: 0 8px; line-height: 1.2;
}
.cw-post-lang-add:hover { background: var(--bg-hover); }
.cw-post-translator { margin: 10px 0 2px; padding-top: 7px; border-top: 1px dashed var(--border-faint); font-size: 12px; color: var(--text-subtle); display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
.cw-post-translator-lang { color: var(--link); font-weight: 600; }
.cw-post-translator-sep { opacity: .5; }
.cw-post-lang-badge {
    margin-left: 8px; vertical-align: middle;
    font-size: 11px; color: var(--link); border: 1px solid var(--border-light);
    border-radius: 2px; padding: 0 5px;
}

.cw-comments { list-style: none; margin: 8px 0 0; padding: 0; }
.cw-comments-nested { margin: 6px 0 0 18px; }
.cw-comment-children-lazy { margin: 6px 0 0 18px; }
.cw-load-comment-replies { font-size: 12px; }
.cw-comment {
    margin: 6px 0; padding: 7px 10px;
    border-left: 2px solid var(--border);
    background: var(--bg-subtle);
}
.cw-comment-head { font-size: 12px; color: var(--text-subtle); }
.cw-user-link { display: inline-flex; align-items: center; gap: 6px; color: inherit; text-decoration: none; vertical-align: middle; }
.cw-user-link:hover .cw-user-name { text-decoration: underline; }
.cw-uid { display: inline-block; padding: 0 5px; border: 1px solid var(--border-subtle, #c8ccd1); border-radius: 9px; font-size: 10.5px; line-height: 16px; color: var(--text-subtle); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
.cw-comment-text { margin: 2px 0 5px; white-space: pre-wrap; line-height: 1.65; }
.cw-comment-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }

.cw-reply { display: inline; }
.cw-reply > summary { cursor: pointer; font-size: 12px; color: var(--link); list-style: none; }
.cw-reply > summary::-webkit-details-marker { display: none; }
.cw-reply > summary:hover { color: var(--link-hover); }
.cw-reply-form { margin-top: 6px; }
.cw-reply-form .mw-textarea { width: 100%; box-sizing: border-box; min-height: 56px; resize: vertical; }
.cw-post-reply { display: block; margin-top: 8px; }
.cw-inline-form { display: inline; margin: 0; }

.mw-btn.is-on { background: var(--accent); border-color: var(--accent); color: #fff; }
.mw-btn.is-on:hover { background: var(--link-hover); border-color: var(--link-hover); color: #fff; }

.mw-react { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 14px; font-size: 13px; }
.mw-react-btn { min-height: 28px; padding: 0 9px; }
.cw-react-login { font-size: 12px; color: var(--text-subtle); }

.cw-home-reply-count { margin-left: 6px; color: var(--text-subtle); font-weight: 400; font-size: 12px; }
.cw-home-more-replies { margin-top: 6px; }
.cw-home-more-replies > summary { cursor: pointer; margin-left: 14px; font-size: 12px; color: var(--link); }

.cw-home-comments-meta { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin: 4px 0 10px; color: var(--text-subtle); font-size: 12px; }
.cw-home-comments-count { font-weight: 600; }
.cw-home-comments-size { margin-left: auto; }
.cw-home-replies-lazy { margin: 6px 0 0 14px; }
.cw-home-load-replies { cursor: pointer; }


.cw-home-replies-wrap { margin-top: 6px; }
.cw-home-replies-wrap > summary { cursor: pointer; font-size: 12px; color: var(--link); margin-bottom: 4px; }
.cw-home-replies-wrap[open] .cw-replies-closed-label { display: none; }
.cw-home-replies-wrap:not([open]) .cw-replies-open-label { display: none; }

/* 评论文件统计/下载 */
.cw-comment-download{margin:10px 0 14px;padding:10px 12px;border:1px solid #c8ccd1;background:#f8f9fa;font-size:13px;line-height:1.5}
.cw-comment-download-head{display:flex;align-items:baseline;justify-content:space-between;gap:12px;flex-wrap:wrap}
.cw-comment-download-title{font-weight:700;color:#202122}
.cw-comment-download-size{color:#54595d;font-variant-numeric:tabular-nums}
.cw-comment-download-bar{height:8px;margin:8px 0 6px;background:#e6e8eb;border:1px solid #c8ccd1;overflow:hidden}
.cw-comment-download-bar i{display:block;height:100%;width:0;background:#3366cc;transition:width .12s linear}
.cw-comment-download-metrics{color:#54595d;font-size:12px;font-variant-numeric:tabular-nums}
.cw-comment-download-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:4px;flex-wrap:wrap}
.cw-comment-download-status{color:#54595d;font-size:12px}
.cw-comment-download-status.is-error{color:#b32424}
.cw-comment-download-save{padding:3px 12px;border:1px solid #3366cc;background:#3366cc;color:#fff;text-decoration:none;border-radius:3px;font-size:12px}
.cw-comment-download-save[hidden]{display:none}
