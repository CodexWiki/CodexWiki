<?php
/**
 * HelloExt - CodexWiki 扩展示例
 * 功能：AfterRender 标记、{{#hello:}} 解析函数、<badge> 标签
 */
class HelloExt
{
    public static function onAfterRender(string &$html): void
    {
        $mark = '<span data-cw-helloext="active" hidden></span>';
        if (strpos($html, 'data-cw-helloext="active"') !== false) { return; }
        $bodyPos = strripos($html, '</body>');
        if ($bodyPos !== false) {
            $html = substr_replace($html, $mark . "\n", $bodyPos, 0);
        } else {
            $html .= "\n" . $mark . "\n";
        }
    }

    public static function fnHello(array $args): string
    {
        $who = trim((string)($args[0] ?? ''));
        if ($who === '') { $who = '世界'; }
        return '<span class="cw-hello" style="color:#0a7d32;font-weight:600;">你好，'
            . hText($who) . '！</span>';
    }

    public static function tagBadge(array $a): string
    {
        $tone = strtolower((string)($a['tone'] ?? 'default'));
        $map  = [
            'ok'      => ['#e6f4ea', '#0a7d32'],
            'warn'    => ['#fff4e5', '#b26a00'],
            'error'   => ['#fdecea', '#b42318'],
            'default' => ['#eef0f2', '#54595d'],
        ];
        [$bg, $fg] = $map[$tone] ?? $map['default'];
        $content = hText((string)($a['content'] ?? ''));
        return '<span class="cw-badge" style="display:inline-block;padding:1px 8px;border-radius:10px;'
            . 'background:' . $bg . ';color:' . $fg . ';font-size:12.5px;line-height:1.7;">'
            . $content . '</span>';
    }
}
