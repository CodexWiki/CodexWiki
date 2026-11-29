
.cw-toast {
    position: fixed; top: 64px; left: 12px; z-index: 99999;
    max-width: min(440px, 86vw);
    background: var(--bg-subtle); color: var(--text);
    border: 1px solid #e0c26a; border-left: 4px solid #c0392b;
    border-radius: 3px; padding: 10px 14px;
    box-shadow: 0 2px 10px rgba(0,0,0,.14);
    font-size: 13px; line-height: 1.55;
    animation: cwToastLife 9s ease forwards;
}
.cw-toast-line { font-weight: 600; }
.cw-toast-sub { color: var(--text-subtle); font-size: 12px; margin-top: 2px; word-break: break-all; }
.cw-toast-link { color: var(--link); font-size: 12px; }
@keyframes cwToastLife {
    0%   { opacity: 1; }
    80%  { opacity: 1; }
    100% { opacity: 0; visibility: hidden; }
}
@media (prefers-reduced-motion: reduce) {
    .cw-toast { animation: none; }
}

