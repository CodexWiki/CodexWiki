




.mw-panel-head {
    display: flex; align-items: center; justify-content: space-between;
    gap: 8px; margin: 0 0 4px;
}
.mw-bar-hide {
    flex: 0 0 auto;
    font: inherit; font-size: 11.5px; line-height: 1;
    padding: 4px 8px; color: var(--text-subtle);
    background: var(--bg); border: 1px solid var(--border-light);
    border-radius: 2px; cursor: pointer;
}
.mw-bar-hide:hover { background: var(--bg-hover); color: var(--text); }

.mw-bar-restore {
    position: fixed; right: 10px; top: 62px; z-index: 60;
    display: none; align-items: center; justify-content: center;
    width: 42px; height: 38px; padding: 0;
    background: var(--bg); color: var(--text-subtle);
    border: 1px solid var(--border-light); border-radius: 3px;
    box-shadow: 0 1px 4px rgba(0,0,0,.10);
    cursor: pointer;
}
.mw-bar-restore:hover { background: var(--bg-hover); color: var(--text); }
.mw-bar-restore svg { width: 18px; height: 18px; }

body.bar-hidden .mw-rightbar { display: none !important; }
body.bar-hidden .mw-bar-restore { display: flex; }
body.bar-hidden .mw-content-wrapper { padding-right: 16px !important; }
body.bar-hidden .mw-content { max-width: var(--content-max); }

.mw-bar-restored {
    position: fixed; right: 10px; top: 108px; z-index: 61;
    display: none; padding: 6px 12px;
    font-size: 12.5px; color: var(--text);
    background: var(--bg); border: 1px solid var(--border-light);
    border-left: 3px solid var(--accent); border-radius: 2px;
    box-shadow: 0 2px 10px rgba(0,0,0,.12);
}
.mw-bar-restored.is-on { display: block; animation: cwRestoredFade 2.2s ease forwards; }
@keyframes cwRestoredFade {
    0%   { opacity: 0; transform: translateY(-4px); }
    12%  { opacity: 1; transform: none; }
    80%  { opacity: 1; }
    100% { opacity: 0; }
}


.mw-hist-summary {
    display: inline-block; max-width: 320px; overflow: hidden;
    text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom;
    font-size: 12px; color: var(--text-muted);
}

