<?php
/**
 * 统一 UI 字号：正文与界面文字统一 12px；只有页面主标题放大到 24px。
 * 层级只靠字重、间距和颜色区分。
 */
?>
:root { --cw-ui-fs: 12px; --cw-title-fs: 40px; }
html, body, body * { font-size: var(--cw-ui-fs) !important; }
html { -webkit-text-size-adjust: 100%; text-size-adjust: 100%; }

/* 压掉移动端样式里带 !important 的旧字号。 */
.mw-logo-name,
html[data-view="mobile"] .mw-logo-name,
.mw-article h2:not(.mw-page-title),
.mw-article h3,
.mw-article h4,
.mw-article h5,
.mw-article h6,
html[data-view] .mw-article h2:not(.mw-page-title),
html[data-view] .mw-article h3,
html[data-view] .mw-article h4,
html[data-view] .mw-article h5,
html[data-view] .mw-article h6 { font-size: var(--cw-ui-fs) !important; }

/* 只有页面主标题用大字号，其余一律 12px。 */
.mw-page-title,
.mw-article h1 { font-size: var(--cw-title-fs) !important; font-weight: 400; line-height: 1.2; }
.mw-page-title .mw-title-text { font-size: inherit !important; font-weight: inherit; line-height: inherit; font-family: inherit; }
@media (max-width: 720px) {
  .mw-page-title, .mw-article h1 { font-size: 36px !important; }
}

/* CW metrics icons */
.cw-metric-icon { width: 14px; height: 14px; vertical-align: -2px; margin-right: 3px; opacity: .88; }
.mw-page-stats { display: flex; flex-wrap: wrap; gap: 14px; margin: 6px 0 10px; color: #666; }
.cw-metric { display: inline-flex; align-items: center; white-space: nowrap; }
.mw-table-top .cw-rank { width: 56px; }
.mw-table-top .cw-rank-medal { width: 20px; height: 20px; vertical-align: middle; }
.mw-table-top .cw-rank-num { display: inline-block; min-width: 20px; text-align: center; color: #777; }
@media (prefers-color-scheme: dark) {
  .mw-page-stats { color: #aaa; }
}

.cw-post-stats { display: flex; flex-wrap: wrap; align-items: center; gap: 16px; margin-top: 12px; padding-top: 10px; border-top: 1px solid var(--cw-border, #ddd); }
.cw-post-like-btn, .cw-like-big {
  display: inline-flex; align-items: center; justify-content: center; gap: 5px;
  min-height: 40px; padding: 7px 16px; border: 1px solid var(--cw-border, #ccc); border-radius: 6px;
  background: var(--cw-surface, #fff); color: inherit; cursor: pointer;
  font-size: 16px !important; line-height: 1.2; text-decoration: none;
}
.cw-post-like-btn .cw-metric-icon, .cw-like-big .cw-metric-icon { width: 20px; height: 20px; margin-right: 1px; }
.cw-post-like-btn.is-on { color: #c0392b; border-color: #c0392b; }
