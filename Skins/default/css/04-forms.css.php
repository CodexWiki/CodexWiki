
.mw-fieldset {
    min-width: 0; margin: 10px 0; padding: 10px 12px 12px;
    border: 1px solid var(--border); border-radius: 0;
    background: var(--bg); box-sizing: border-box;
}
.mw-fieldset > legend {
    padding: 0 .5em; font-size: 13px; font-weight: 700; line-height: 1.3;
    color: var(--text); background: inherit; border-radius: 0;
}
.mw-fieldset > legend .mw-legend-note { font-weight: 400; color: var(--text-subtle); font-size: 12px; }

.mw-textarea {
    width: 100%; min-height: 420px;
    padding: 12px; border: 1px solid var(--border); border-radius: 2px;
    background: var(--bg); color: var(--text);
    font-family: ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace;
    font-size: 13.5px; line-height: 1.7;
    resize: vertical; outline: none;
}
.mw-textarea:focus { border-color: var(--link); }

.mw-field { margin: 14px 0; }
.mw-field label {
    display: block; font-size: 12.5px; font-weight: 600;
    color: var(--text-subtle); margin-bottom: 5px;
}
.mw-input, .mw-select {
    width: 100%; height: 34px; padding: 5px 10px;
    border: 1px solid var(--border); border-radius: 2px;
    background: var(--bg); color: var(--text);
    font-size: 14px; font-family: inherit; line-height: 1.25; outline: none;
}
.mw-input:focus, .mw-select:focus { border-color: var(--link); }


.mw-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    box-sizing: border-box; min-height: 34px; max-width: 28rem;
    margin: 0; padding: 0 11px;
    border-width: 1px; border-style: solid; border-radius: 2px;
    font-family: inherit; font-size: 14px; font-weight: 700; line-height: 1.25;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    text-transform: none; cursor: pointer;
    transition-property: background-color, color, border-color, box-shadow;
    transition-duration: .1s;
    background-color: #f8f9fa; color: #404244; border-color: #72777d;
    vertical-align: middle; text-decoration: none;
}
.mw-btn:hover { background-color: #eaecf0; border-color: #27292d; color: #404244; }
.mw-btn:active { background-color: #dadde3; border-color: #202122; color: #404244; }
.mw-btn:focus { outline: 1px solid transparent; }
.mw-btn:focus:not(:active) { border-color: #36c; box-shadow: inset 0 0 0 1px #36c; }
.mw-btn:focus-visible { outline: 2px solid #36c; outline-offset: 2px; }


.mw-btn-primary {
    background-color: #36c; color: #fff; border-color: #2856b0;
}
.mw-btn-primary:hover { background-color: #3056a9; color: #fff; border-color: transparent; }
.mw-btn-primary:active { background-color: #233566; color: #fff; border-color: transparent; }
.mw-btn-primary:focus:not(:active) {
    border-color: #36c;
    box-shadow: inset 0 0 0 1px #36c, inset 0 0 0 2px #fff;
}


.mw-btn-danger {
    background-color: #bf3c2c; color: #fff; border-color: #8f2b1f;
}
.mw-btn-danger:hover { background-color: #9f3526; color: #fff; border-color: transparent; }
.mw-btn-danger:active { background-color: #612419; color: #fff; border-color: transparent; }


.mw-btn-quiet {
    background-color: var(--bg-subtle); color: #36c; border-color: var(--border);
}
.mw-btn-quiet:hover { background-color: #d9e2ff; color: #3056a9; border-color: var(--link); }
.mw-btn-quiet:active { background-color: #b6d4fb; color: #233566; border-color: transparent; }


.mw-btn-sm { min-height: 26px; padding: 0 6px; gap: 4px; font-size: 13px; line-height: 1.2; }
.mw-btn-lg { min-height: 44px; padding: 0 15px; }
.mw-btn-block { display: flex; width: 100%; max-width: none; }


.mw-btn:disabled, .mw-btn[disabled], .mw-btn[aria-disabled="true"] {
    background-color: #c8ccd1; color: #fff; border-color: #c8ccd1; cursor: default;
}
.mw-btn:disabled:hover, .mw-btn[disabled]:hover { background-color: #c8ccd1; border-color: #c8ccd1; }
.mw-btn-row { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin: 18px 0; }


.mw-edittoolbar {
    display: flex; gap: 2px; flex-wrap: wrap;
    padding: 6px; margin-bottom: -1px;
    background: var(--bg-subtle);
    border: 1px solid var(--border); border-bottom: none;
    border-radius: 2px 2px 0 0;
}
.mw-tool {
    padding: 4px 10px; border: none; border-radius: 2px;
    background: transparent; color: var(--text-subtle);
    font-size: 12.5px; cursor: pointer; font-family: inherit;
}
.mw-tool:hover { background: var(--bg-hover); }
.mw-textarea.with-toolbar { border-radius: 0 0 2px 2px; }


.mw-table {
    width: 100%; border-collapse: collapse;
    font-size: 13px; table-layout: fixed;
}
.mw-table th, .mw-table td {
    padding: 8px 10px; text-align: left;
    border-bottom: 1px solid var(--border-faint);
    vertical-align: top;
}
.mw-table th {
    background: var(--bg-subtle);
    font-weight: 600; color: var(--text-subtle);
    border-bottom: 1px solid var(--border-light);
    font-size: 12.5px;
}
.mw-table tr:hover td { background: var(--bg-subtle); }

.mw-list { list-style: none; }
.mw-list li {
    padding: 10px 12px; margin-bottom: 6px;
    background: var(--bg-subtle);
    border: 1px solid var(--border-light);
    border-radius: 2px;
    font-size: 13.5px;
}
.mw-list li .mw-list-desc { color: var(--text-subtle); font-size: 12.5px; margin-top: 2px; }

.mw-hint { font-size: 12.5px; color: var(--text-muted); margin: 6px 0; }
.mw-codeblock {
    background: var(--bg-subtle); border: 1px solid var(--border-light);
    border-radius: 2px; padding: 12px; margin: 12px 0;
    font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 12.5px;
    color: var(--text-subtle); white-space: pre-wrap;
}
.mw-preview-img {
    max-width: 100%; max-height: 260px; margin: 10px 0;
    border: 1px solid var(--border-light); border-radius: 2px;
}
.mw-file-picker {
    padding: 10px; border: 1px dashed var(--border);
    border-radius: 2px; background: var(--bg-subtle);
}


.mw-footer {
    border-top: 1px solid var(--border-light);
    padding: 20px 16px 32px;
    background: var(--bg-subtle);
    
    -webkit-user-select: none;
    user-select: none;
}
.mw-footer a { -webkit-user-select: text; user-select: text; }
.mw-footer-inner { max-width: var(--content-max); margin: 0 auto; }
.mw-footer-links {
    display: flex; gap: 18px; flex-wrap: wrap;
    list-style: none; margin-bottom: 10px;
}
.mw-footer-links a { font-size: 12.5px; color: var(--link); }
.mw-footer-copy { font-size: 12px; color: var(--text-muted); }


.mw-toast {
    position: fixed; left: 50%; bottom: 40px;
    transform: translate(-50%, 20px);
    padding: 10px 20px; border-radius: 2px;
    background: #202122; color: #fff;
    font-size: 13px; opacity: 0; pointer-events: none;
    transition: opacity .2s, transform .2s;
    z-index: 999;
}
.mw-toast.show { opacity: 1; transform: translate(-50%, 0); }



@media (min-width: 761px) {
    .mw-icon-btn.hamburger-only { display: none; }
}
@media print {
    .mw-sidebar, .mw-header, .mw-footer, .mw-toast { display: none; }
    }

