
.cw-panel { border: 1px solid var(--border-faint); border-radius: 3px; padding: 10px 12px; }
.cw-muted { color: var(--text-muted); font-size: 12.5px; }
.cw-num { font-variant-numeric: tabular-nums; }


.cw-tl { margin: 16px 0; padding-left: 4px; }
.cw-tl-row { display: flex; gap: 12px; align-items: flex-start; }
.cw-tl-date { flex: 0 0 104px; text-align: right; padding-top: 2px; color: var(--text-muted); font-size: 12.5px; }
.cw-tl-axis { flex: 0 0 14px; display: flex; flex-direction: column; align-items: center; }
.cw-tl-dot { width: 9px; height: 9px; border-radius: 50%; background: var(--link); margin-top: 5px; }
.cw-tl-line { width: 2px; background: var(--border-faint); margin-top: 2px; }
.cw-tl-body { flex: 1 1 auto; }
.cw-tl-title { font-weight: 600; font-size: 14px; line-height: 1.5; }
.cw-tl-desc { color: var(--text-subtle); font-size: 13.5px; line-height: 1.7; margin-top: 2px; }


.cw-cal { margin: 14px 0; max-width: 420px; }
.cw-cal-title { font-weight: 600; margin-bottom: 6px; }
.cw-cal table { border-collapse: collapse; width: 100%; font-size: 12.5px; text-align: center; }
.cw-cal th { padding: 5px 0; font-weight: 600; background: var(--bg-subtle); border: 1px solid var(--border-faint); }
.cw-cal td { padding: 6px 0; border: 1px solid var(--border-faint); }
.cw-cal .cw-cal-wk { color: var(--accent); }
.cw-cal .cw-cal-today { background: var(--link); color: #fff; font-weight: 700; }


.cw-prog { margin: 12px 0; }
.cw-prog-head { display: flex; justify-content: space-between; margin-bottom: 4px; }
.cw-prog-track { height: 16px; background: var(--bg-hover); border-radius: 8px; overflow: hidden; }
.cw-prog-fill { height: 100%; background: var(--link); border-radius: 8px; }


.cw-tabs { margin: 14px 0; }
.cw-tabs-bar { display: flex; gap: 2px; flex-wrap: wrap; border-bottom: 1px solid var(--border); }
.cw-tab-btn { border: 1px solid var(--border); border-bottom: 0; padding: 6px 14px; font-size: 13.5px; cursor: pointer; border-radius: 3px 3px 0 0; margin-bottom: -1px; background: var(--bg-subtle); color: var(--text); }
.cw-tab-btn.is-on { background: var(--bg); font-weight: 600; }
.cw-tab-panel { padding: 12px 2px; line-height: 1.8; }


.cw-stat-row { display: flex; gap: 10px; flex-wrap: wrap; margin: 14px 0; }
.cw-stat { padding: 12px 14px; border: 1px solid var(--border-faint); border-radius: 4px; background: var(--bg-subtle); min-width: 118px; }
.cw-stat-v { font-size: 22px; font-weight: 700; line-height: 1.2; }
.cw-stat-l { color: var(--text-subtle); font-size: 12.5px; margin-top: 3px; }
.cw-stat-n { color: var(--text-muted); font-size: 11.5px; margin-top: 2px; }


.cw-stars { letter-spacing: 1px; color: #b26a00; font-size: 15px; }
.cw-quote { margin: 14px 0; padding: 12px 16px; border-left: 3px solid var(--link); background: var(--bg-subtle); }
.cw-quote-body { font-size: 14px; line-height: 1.8; }
.cw-quote-meta { margin-top: 8px; color: var(--text-muted); font-size: 12.5px; }
.cw-grid { display: grid; gap: 10px; margin: 14px 0; }
.cw-grid > div { border: 1px solid var(--border-faint); border-radius: 4px; padding: 10px 12px; font-size: 13.5px; line-height: 1.7; background: var(--bg); }


.cw-steps { margin: 14px 0; }
.cw-step { display: flex; gap: 12px; align-items: flex-start; margin-bottom: 10px; }
.cw-step-no { flex: 0 0 26px; height: 26px; border-radius: 50%; background: var(--link); color: #fff; font-size: 12.5px; font-weight: 700; display: flex; align-items: center; justify-content: center; }
.cw-kv { width: 100%; border-collapse: collapse; margin: 12px 0; font-size: 13.5px; }
.cw-kv td { padding: 7px 10px; border: 1px solid var(--border-faint); }
.cw-kv td:first-child { width: 32%; background: var(--bg-subtle); font-weight: 600; }
.cw-cmp { width: 100%; border-collapse: collapse; margin: 12px 0; font-size: 13.5px; }
.cw-cmp th, .cw-cmp td { padding: 7px 10px; border: 1px solid var(--border-faint); text-align: left; }
.cw-cmp th { background: var(--bg-subtle); }
.cw-chart { margin: 14px 0; }
.cw-bar-row { display: flex; align-items: center; gap: 8px; margin: 6px 0; font-size: 12.5px; }
.cw-bar-label { flex: 0 0 88px; color: var(--text-subtle); }
.cw-bar-track { display: block; flex: 1 1 auto; height: 14px; background: var(--bg-hover); border-radius: 3px; overflow: hidden; }
.cw-bar-fill { display: block; height: 14px; background: var(--link); border-radius: 3px; }
.cw-bar-val { flex: 0 0 52px; text-align: right; color: var(--text-muted); }

.cw-kbd { display: inline-block; padding: 1px 6px; border: 1px solid var(--border-light); border-bottom-width: 2px; border-radius: 3px; background: var(--bg-subtle); font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 12.5px; line-height: 1.6; color: var(--text); }
.cw-mark { background: #fde68a; color: #202122; padding: 0 2px; border-radius: 2px; }
.cw-abbr { border-bottom: 1px dotted var(--text-muted); cursor: help; }
.cw-step-title { font-weight: 600; margin-bottom: 3px; }
.cw-step-body { color: var(--text-subtle); font-size: 14px; }
.cw-chart-title { font-weight: 600; margin-bottom: 10px; font-size: 14px; }
html[data-theme="dark"] .cw-mark { background: #7a5c12; color: #ffe9a8; }

.mw-editsection { margin-left: 8px; font-size: 12.5px; font-weight: 400; color: var(--link); text-decoration: none; opacity: .75; }
.mw-editsection:hover { opacity: 1; text-decoration: underline; }

.cw-copyright { display: flex; gap: 12px; align-items: center; padding: 12px 14px; margin: 16px 0; background: var(--bg-subtle); border: 1px solid var(--border-faint); border-left: 3px solid var(--accent); }
.cw-cr-img { width: 42px; height: 42px; flex: 0 0 auto; }
.cw-cr-text { font-size: 13px; color: var(--text-subtle); display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.cw-cr-author { color: var(--text); font-weight: 600; }
.cw-cr-sep, .cw-cr-gap { color: var(--text-muted); }
.cw-cr-license { color: var(--link); }



.mw-related {
    margin: 28px 0 0;
    padding: 12px 0 0;
    border-top: 1px solid var(--border-light);
}
.mw-related-title {
    font-size: 11.5px;
    font-weight: 600;
    letter-spacing: .5px;
    color: var(--text-muted);
    margin-bottom: 8px;
}
.mw-related-list {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    list-style: none;
    margin: 0;
    padding: 0;
}
.mw-related-list li a {
    display: inline-block;
    padding: 3px 10px;
    border: 1px solid var(--border-light);
    border-radius: 2px;
    background: var(--bg-subtle);
    color: var(--link);
    font-size: 12.5px;
    text-decoration: none;
}
.mw-related-list li a:hover { border-color: var(--border); text-decoration: none; }


