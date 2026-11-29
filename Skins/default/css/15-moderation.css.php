/* 审核、封禁与通知。全部沿用 CW 的排版变量，不另起视觉体系。 */
.cw-bell {
    position: relative;
    right: auto;
    bottom: auto;
    z-index: 250;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    margin: 0 8px 0 2px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: transparent;
    color: var(--text);
    cursor: pointer;
    box-shadow: none;
}
.cw-bell:hover { background: var(--bg-hover); }
.cw-bell img { width: 19px; height: 19px; display: block; }
.cw-bell-badge {
    position: absolute;
    top: -3px;
    right: -3px;
    min-width: 15px;
    height: 15px;
    padding: 0 4px;
    border-radius: 2px;
    background: var(--accent);
    color: #fff;
    font-size: 10px;
    line-height: 15px;
    text-align: center;
    font-weight: 600;
    box-sizing: border-box;
}
.cw-bell-pop {
    position: fixed;
    top: 60px;
    right: 16px;
    bottom: auto;
    z-index: 260;
    width: min(330px, calc(100vw - 24px));
    max-height: min(420px, 55vh);
    overflow: hidden;
    display: flex;
    flex-direction: column;
    text-align: left;
    background: var(--bg);
    border: 1px solid var(--border);
    border-radius: 2px;
    box-shadow: none;
    color: var(--text);
}
.cw-bell-pop[hidden] { display: none; }
.cw-bell-pop-head, .cw-bell-pop-foot {
    flex: 0 0 auto;
    display: flex; align-items: center; justify-content: space-between;
    padding: 8px 10px; border-bottom: 1px solid var(--border-faint);
    background: var(--bg-subtle);
}
.cw-bell-pop-head { position: relative; min-height: 36px; overflow: hidden; }
.cw-bell-pop-head.is-loading {
    background-color: var(--skeleton-base, var(--bg-hover, #eaecf0));
    background-image: linear-gradient(135deg, var(--skeleton-stripe, var(--bg-subtle, #f8f9fa)) 25%, transparent 25%, transparent 50%, var(--skeleton-stripe, var(--bg-subtle, #f8f9fa)) 50%, var(--skeleton-stripe, var(--bg-subtle, #f8f9fa)) 75%, transparent 75%, transparent);
    background-size: 1.4285714em 1.4285714em;
    animation: oo-ui-pendingElement-stripes 650ms linear infinite;
}
@keyframes oo-ui-pendingElement-stripes {
    0% { background-position: -1.4285714em 0; }
    100% { background-position: 0 0; }
}



.cw-bell-pop-head strong { font-size: 12px; font-weight: 600; }
.cw-bell-pop-head a, .cw-bell-pop-foot a {
    font-size: 12px; color: var(--link); text-decoration: none;
}
.cw-bell-pop-head a:hover, .cw-bell-pop-foot a:hover { text-decoration: underline; }
.cw-bell-pop-foot { border-bottom: 0; border-top: 1px solid var(--border-faint); justify-content: center; }
.cw-bell-empty { margin: 0; padding: 14px 10px; color: var(--text-muted); font-size: 12.5px; text-align: center; }
.cw-bell-list { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
.cw-bell-item {
    display: block; padding: 8px 10px; border-bottom: 1px solid var(--border-faint);
    text-decoration: none; color: var(--text);
}
.cw-bell-item:hover { background: var(--bg-hover); text-decoration: none; }
.cw-bell-item.is-unread { border-left: 3px solid var(--accent); padding-left: 7px; }
.cw-bell-item-title { display: block; font-size: 12.5px; font-weight: 600; line-height: 1.45; }
.cw-bell-item-body { display: block; margin-top: 2px; font-size: 12px; color: var(--text-muted); line-height: 1.45; word-break: break-word; }
.cw-bell-item-foot { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-top: 4px; }
.cw-bell-item-time { font-size: 11px; color: var(--text-subtle); white-space: nowrap; }
.cw-bell-item-read { font-size: 10.5px; line-height: 1.35; padding: 0 4px; border: 1px solid var(--border); border-radius: 2px; color: var(--text-subtle); }
.cw-bell-item-read.is-unread { border-color: var(--accent); color: var(--accent); }
.cw-bell-loading { padding: 22px 10px; text-align: center; }
.cw-bell-progress { margin-top: 9px; color: var(--text-muted); font-size: 11.5px; line-height: 1.65; word-break: break-word; }
.cw-bell-bar { height: 4px; background: var(--border-faint); border-radius: 2px; overflow: hidden; }
.cw-bell-bar-fill { width: 0; height: 100%; background: var(--accent); transition: width .15s linear; }
.cw-bell-progress-meta { margin-top: 5px; }
.cw-bell-progress[hidden] { display: none; }
.cw-bell-skel-wrap { padding: 8px 10px 10px; }
.cw-bell-skel-text {
    margin-bottom: 7px;
    font-size: 12px;
    line-height: 1.5;
    color: var(--text-muted);
    text-align: center;
}
.cw-bell-skel {
    width: 100%;
    height: 36px;
    border-radius: 2px;
    background-color: var(--bg-hover, #eaecf0);
    background-image: linear-gradient(135deg, var(--bg, #fff) 25%, transparent 25%, transparent 50%, var(--bg, #fff) 50%, var(--bg, #fff) 75%, transparent 75%, transparent);
    background-size: 1.4285714em 1.4285714em;
    animation: cw-bell-stripes 650ms linear infinite;
}
@keyframes cw-bell-stripes {
    0% { background-position: 1.4285714em 0; }
    100% { background-position: 0 0; }
}
html[data-theme="dark"] .cw-bell img { filter: invert(1); }
@media (prefers-color-scheme: dark) { html[data-theme="auto"] .cw-bell img { filter: invert(1); } }
@media (max-width: 600px) {
    .cw-bell-pop { top: 56px; right: 12px; bottom: auto; max-height: 60vh; }
}
