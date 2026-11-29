/* stylelint-disable-next-line @stylistic/indentation */
.oo-ui-pendingElement-pending {
  background-color: var(--skeleton-base, var(--bg-hover, #eaecf0));
  background-image: linear-gradient(135deg, var(--skeleton-stripe, var(--bg-subtle, #f8f9fa)) 25%, transparent 25%, transparent 50%, var(--skeleton-stripe, var(--bg-subtle, #f8f9fa)) 50%, var(--skeleton-stripe, var(--bg-subtle, #f8f9fa)) 75%, transparent 75%, transparent);
  background-size: 1.4285714em 1.4285714em;
  animation: oo-ui-pendingElement-stripes 650ms linear infinite;
}
.oo-ui-pendingElement-pending:dir( rtl ) {
  background-image: linear-gradient(45deg, var(--skeleton-stripe, var(--bg-subtle, #f8f9fa)) 25%, transparent 25%, transparent 50%, var(--skeleton-stripe, var(--bg-subtle, #f8f9fa)) 50%, var(--skeleton-stripe, var(--bg-subtle, #f8f9fa)) 75%, transparent 75%, transparent);
  animation-direction: reverse;
}
@keyframes oo-ui-pendingElement-stripes {
  0% {
    background-position: -1.4285714em 0;
  }
  100% {
    background-position: 0 0;
  }
}
.oo-ui-textInputWidget .oo-ui-pendingElement-pending {
  background-color: var(--background-color-interactive, #eaecf0);
}
.oo-ui-textInputWidget.oo-ui-widget-enabled .oo-ui-inputWidget-input[readonly]:not( .oo-ui-pendingElement-pending ) {
  background-color: var(--background-color-neutral-subtle, #f8f9fa);
}
.oo-ui-progressBarWidget:not( .oo-ui-pendingElement-pending ) {
  background-color: var(--background-color-base, #fff);
}
.oo-ui-selectFileInputWidget-dropTarget .oo-ui-pendingElement-pending {
  background-repeat: repeat;
}
.oo-ui-selectFileInputWidget-dropTarget .oo-ui-pendingElement-pending {
  background-size: 1.4285714em 1.4285714em;
}
.wiki-thumb{float:left;width:200px;margin:2px 10px 6px 0;cursor:zoom-in;outline:none}
.wiki-thumb .tframe{border:1px solid #a2a9b1;background:#f8f9fa;padding:3px;border-radius:1px}
.wiki-thumb .timg{width:100%;height:146px;border-radius:1px}
.wiki-thumb .timg-img{width:100%;height:146px;object-fit:contain;background:#fff;display:none;border-radius:1px}
.wiki-thumb.loaded .timg-wait{display:none}
.wiki-thumb.loaded .timg-img{display:block}
.wiki-thumb .tcap{font-size:11.5px;color:#54595d;padding:5px 2px 0;line-height:1.45}
.wiki-thumb:active .tframe,.wiki-thumb:focus .tframe{border-color:#36c;box-shadow:0 0 0 2px rgba(51,102,204,.18)}
.clear{clear:both}
.cw-homefile{display:grid;grid-template-columns:minmax(0,1fr) 220px;gap:22px;align-items:center;border:1px solid var(--border-light,#c8ccd1);border-radius:2px;background:var(--bg,#fff);padding:14px 16px;margin:18px 0}
.cw-homefile-code{min-width:0}
.cw-homefile-code .k{font-size:11px;color:#72777d;margin:0 0 6px;letter-spacing:.04em}
.cw-homefile-code pre{margin:0 0 10px;padding:10px 12px;border:1px solid #c8ccd1;background:#f8f9fa;border-radius:2px;overflow:auto;font:12px/1.6 ui-monospace,SFMono-Regular,Consolas,monospace;white-space:pre-wrap;word-break:break-all;overflow-wrap:anywhere}
.cw-homefile-code p{margin:0;font-size:12.5px;color:#54595d;line-height:1.7}
.cw-homefile-code a{color:#36c}
.cw-homefile-side{justify-self:end}
.cw-homefile-side .wiki-thumb{float:none;margin:0;width:200px}
.cw-homefile-side .wiki-thumb .timg{height:146px}
.cw-homefile-side .wiki-thumb .timg-img{height:146px}
.cw-homefile-side .wiki-thumb.loaded .timg-wait{display:none}
.cw-homefile-side .wiki-thumb.loaded .timg-img{display:block}
@media(max-width:760px){.cw-homefile{grid-template-columns:1fr;gap:12px}.cw-homefile-side{justify-self:start}}

.cw-homefile-side .tframe { position: relative; height: 154px; box-sizing: border-box; }
.cw-homefile-side .timg-img { display: block; position: absolute; inset: 0; opacity: 0; transition: opacity .4s; }
.cw-homefile-side .wiki-thumb.loaded .timg-img { opacity: 1; }
.cdx-progress-bar{box-sizing:border-box;overflow-x:hidden}
.cdx-progress-bar__bar{background-color:var(--background-color-progressive, #36c);width:33.33%;height:100%}
.cdx-progress-bar--disabled .cdx-progress-bar__bar{background-color:var(--background-color-disabled, #dadde3)}
.cdx-progress-bar:not(.cdx-progress-bar--disabled) .cdx-progress-bar__bar:not(.cdx-progress-bar__bar--determinate){animation-name:cdx-animation-progress-bar__bar;animation-duration:1.6s;animation-timing-function:linear;animation-iteration-count:infinite}
.cdx-progress-bar__bar--determinate{width:calc((var(--cdx-progress-value, 0) / var(--cdx-progress-max, 100)) * 100%)}
.cdx-progress-bar:not(.cdx-progress-bar--inline){background-color:var(--background-color-base, #fff);position:relative;z-index:1;height:.75rem;max-width:none;border:1px solid var(--border-color-progressive, #36c);border-width:1px;border-style:solid;border-color:var(--border-color-progressive, #36c);border-radius:2px}
.cdx-progress-bar:not(.cdx-progress-bar--inline).cdx-progress-bar--disabled{border-color:var(--border-color-disabled, #c8ccd1)}
.cdx-progress-bar--inline{width:100%;height:.25rem}
.cdx-progress-bar__label{color:var(--color-base, #202122);font-size:var(--font-size-small, .875rem);white-space:wrap}
.cdx-progress-bar__labels{display:flex;justify-content:space-between}
.cdx-progress-bar__label--start{text-align:left}
.cdx-progress-bar__label--end{text-align:right}
@keyframes cdx-animation-progress-bar__bar{0%{transform:translate(-100%)}to{transform:translate(300%)}}
.cdx-menu__progress-bar.cdx-progress-bar{position:absolute;top:0}
/* stylelint-disable-next-line @stylistic/indentation */
.oo-ui-progressBarWidget {
  box-sizing: border-box;
  position: relative;
  z-index: 0;
  max-width: 50em;
  overflow: hidden;
}
.oo-ui-progressBarWidget:not( .oo-ui-progressBarWidget-inline) {
  border: 1px solid var(--border-color-base, #a2a9b1);
  border-radius: 9999px;
  box-shadow: 0 2px 2px 0 rgba(0, 0, 0, 0.2);
}
.oo-ui-progressBarWidget:not( .oo-ui-pendingElement-pending ) {
  background-color: var(--background-color-base, #fff);
}
.oo-ui-progressBarWidget-bar {
  height: 1em;
  transition-property: width;
  transition-duration: 100ms;
}
.oo-ui-progressBarWidget-inline .oo-ui-progressBarWidget-bar {
  height: 0.28571429em;
}
.oo-ui-progressBarWidget-indeterminate .oo-ui-progressBarWidget-bar {
  animation: oo-ui-progressBarWidget-slide 1.6s infinite linear;
  width: 33%;
  transform: translate(-25%);
}
.oo-ui-progressBarWidget.oo-ui-widget-enabled .oo-ui-progressBarWidget-bar {
  background-color: var(--background-color-progressive, #36c);
}
.oo-ui-progressBarWidget.oo-ui-widget-disabled .oo-ui-progressBarWidget-bar {
  background-color: var(--background-color-disabled, #c8ccd1);
}
@keyframes oo-ui-progressBarWidget-slide {
  from {
    transform: translate(-100%);
  }
  to {
    transform: translate(300%);
  }
}
.iview{position:fixed;inset:0;background:rgba(0,0,0,.84);display:none;align-items:center;justify-content:center;padding:18px;z-index:20}
.iview.on{display:flex}
.iv{width:100%;max-width:360px;background:#fff;border-radius:3px;overflow:hidden}
.iv-h{display:flex;align-items:center;justify-content:space-between;padding:9px 12px;border-bottom:1px solid #eaecf0;
 font-family:ui-monospace,Menlo,Consolas,monospace;font-size:11.5px}
.iv-h .x{background:none;border:0;font-size:20px;line-height:1;color:#54595d;cursor:pointer;padding:0 2px}
.iv-body{padding:22px 16px 18px;text-align:center}
.iv-t{font-size:12.5px;color:#202122;margin:12px 0 0}
.iv-hint{font-size:11px;color:#72777d;margin:8px 0 0;min-height:1.4em}
.iv-img{max-width:100%;max-height:52vh;display:none;margin:0 auto;border-radius:2px}
.iv-body.loaded .iv-img{display:block}
.iv-body.loaded .iv-bar{display:none}
.iv-bar .cdx-progress-bar { margin: 10px 0 0; }
.iv-t b { color: #36c; font-variant-numeric: tabular-nums; }

.iview { z-index: 10050; }

.iv-img { display: block; visibility: hidden; }
.iv-body.loaded .iv-img { visibility: visible; }

.iv-h span { min-width: 0; overflow-wrap: anywhere; word-break: break-all; line-height: 1.35; font-size: 9.5px; }
.iv-t { overflow-wrap: anywhere; word-break: break-all; }

/* 全屏查看器：点缩略图后加载层覆盖整个视口 */
.iview{padding:0;align-items:stretch;justify-content:stretch;background:#000}
.iv{width:100%;height:100%;max-width:none;border-radius:0;background:#0d0e10;display:flex;flex-direction:column;overflow:hidden}
.iv-h{flex:0 0 auto;background:#17181c;border-bottom:1px solid #2a2c31;color:#c9ced6;padding:10px 14px;min-height:44px;box-sizing:border-box}
.iv-h .x{color:#c9ced6;font-size:24px;line-height:1;padding:0 6px}
.iv-body{flex:1 1 auto;min-height:0;padding:0;position:relative;display:flex;align-items:center;justify-content:center;background:#0d0e10;text-align:center}
.iv-bar{position:absolute;inset:0;z-index:3;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:16px;padding:24px;box-sizing:border-box;background-color:#101114;background-image:repeating-linear-gradient(135deg,#14151a 0,#14151a 10px,#17181d 10px,#17181d 20px)}
.iv-loading-title{color:#f2f4f7;font-size:22px;font-weight:600;letter-spacing:.08em;margin:0}
.iv-bar .oo-ui-progressBarWidget{width:min(520px,78vw);max-width:none;box-shadow:none;border-color:#4a4f59;background:#202228}
.iv-bar .oo-ui-progressBarWidget-bar{background-color:#4f8cff}
.iv-bar .cdx-progress-bar{width:min(520px,78vw);margin:0;height:10px;background:#202228;border-color:#4a4f59}
.iv-bar .cdx-progress-bar__bar{background-color:#4f8cff}
.iv-t{max-width:min(560px,82vw);margin:0;color:#aab0ba;font-size:10.5px;line-height:1.6;word-break:break-all;overflow-wrap:anywhere}
.iv-t b{color:#7fb0ff}
.iv-body .iv-hint{margin:0;color:#8b919b;font-size:11px}
.iv-img{max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain;border-radius:0;margin:auto}
.iv-body.loaded .iv-hint{position:absolute;right:14px;bottom:12px;z-index:2;background:rgba(0,0,0,.66);color:#d7dbe2;padding:4px 8px;border-radius:3px}
@media(max-width:760px){.iv-h{padding:8px 10px;min-height:40px}.iv-loading-title{font-size:19px}.iv-bar{gap:12px;padding:16px}.iv-body.loaded .iv-hint{right:8px;bottom:8px}}

.iv-h-titles{display:flex;flex-direction:column;gap:2px;min-width:0;line-height:1.35}
.iv-hash{font:9.5px/1.35 ui-monospace,Menlo,Consolas,monospace;color:#9298a2;word-break:break-all;overflow-wrap:anywhere;letter-spacing:.01em}
@media(max-width:760px){.iv-hash{font-size:8.5px}}

/* 画廊翻页：左右按钮、页码、当前文件名 */
.iv{position:relative}
.iv-h-right{display:flex;align-items:center;gap:10px;flex:0 0 auto}
.iv-count{font:11px/1.2 ui-monospace,Menlo,Consolas,monospace;color:#aeb4bd;white-space:nowrap}
.iv-nav{position:absolute;top:50%;transform:translateY(-50%);z-index:6;width:48px;height:48px;border-radius:50%;border:1px solid rgba(255,255,255,.28);background:rgba(12,14,18,.72);color:#fff;font:28px/1 system-ui,sans-serif;display:flex;align-items:center;justify-content:center;cursor:pointer;padding:0;backdrop-filter:blur(4px);transition:background .18s,border-color .18s}
.iv-nav:hover,.iv-nav:focus-visible{background:rgba(45,85,150,.86);border-color:rgba(140,190,255,.75);outline:none}
.iv-prev{left:18px}
.iv-next{right:18px}
.iv-page{position:absolute;left:50%;bottom:14px;transform:translateX(-50%);z-index:6;color:#d3d8e0;background:rgba(0,0,0,.68);border:1px solid rgba(255,255,255,.12);border-radius:20px;padding:4px 13px;font:11px/1.4 ui-monospace,Menlo,Consolas,monospace;letter-spacing:.05em;white-space:nowrap}
@media(max-width:760px){.iv-nav{width:40px;height:40px;font-size:23px}.iv-prev{left:8px}.iv-next{right:8px}.iv-page{bottom:8px;font-size:10px;padding:3px 10px}.iv-count{font-size:10px}.iv-h-right{gap:6px}}
.iv-nav[disabled]{opacity:.28;cursor:default;pointer-events:none}

.iv-metrics{display:grid;grid-template-columns:1fr auto 1fr;align-items:baseline;width:min(520px,78vw);color:#d6dbe3;font:11px/1.4 ui-monospace,Menlo,Consolas,monospace;font-variant-numeric:tabular-nums;letter-spacing:.01em}
.iv-speed{justify-self:start;color:#8fc2ff;white-space:nowrap}
.iv-loaded{justify-self:center;white-space:nowrap}
.iv-total{justify-self:end;color:#9aa1ac;white-space:nowrap}
@media(max-width:760px){.iv-metrics{font-size:10px;width:82vw}.iv-speed{letter-spacing:0}}
