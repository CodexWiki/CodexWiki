
.cw-box {
    margin: 14px 0; padding: 10px 14px;
    border: 1px solid var(--border-light);
    border-left: 3px solid var(--accent);
    border-radius: 2px;
    background: var(--bg-subtle);
    font-size: 14px;
}
.cw-box-title { font-weight: 700; margin-bottom: 4px; }
.cw-box-body { color: inherit; line-height: 1.7; }
.cw-box-note    { border-left-color: #36c; }
.cw-box-warning { border-left-color: #d33; background: #fdf3f3; color: #7a1a1a; }

html[data-theme="dark"] .cw-box-warning {
    background: #3a2320;
    border: 1px solid #5a2f2a;
    border-left: 3px solid #e05252;
    color: #f0b8b0;
}
html[data-theme="dark"] .cw-box-warning .cw-box-title { color: #ff8f85; }
html[data-theme="dark"] .cw-box-warning .cw-box-body { color: #f0b8b0; }
html[data-theme="dark"] .cw-box { background: #26292d; border-color: #3a3d41; }
html[data-theme="dark"] .cw-box-warning { background: #3a2320 !important; border-color: #5a2f2a; }
html[data-theme="dark"] .cw-box-note { background: #1f2a3a; border-left-color: #6ea8ff; }
html[data-theme="dark"] .cw-box-tip { background: #1e2f2a; border-left-color: #4db6a0; }
.cw-box-tip     { border-left-color: #14866d; }
.cw-quote {
    margin: 14px 0; padding: 8px 14px;
    border-left: 3px solid var(--border-light);
    color: var(--text-subtle);
    font-style: italic;
}
.cw-code {
    margin: 14px 0; padding: 12px 14px;
    background: #f6f8fa; border: 1px solid var(--border-light);
    border-radius: 2px; overflow-x: auto;
    font-family: ui-monospace, Menlo, Consolas, monospace;
    font-size: 13px; line-height: 1.6; white-space: pre;
}
.cw-code code { font-family: inherit; }
.cw-expr-error { font-size: 12.5px; color: #d33; }

