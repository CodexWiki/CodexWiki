<?php
declare(strict_types=1);

class CodeBlock
{
    public static function init(ExtParserContext $parser): void
    {
        $parser->registerTag('codeblock', [self::class, 'tagCode']);
    }

    public static function tagCode(string $input, array $args, ExtParserContext $parser, ExtFrame $frame): string
    {
        $code = rtrim($input, "\n");
        if ($code === '') { return ''; }

        $lang = strtolower(trim((string)($args['lang'] ?? '')));
        $lang = preg_replace('/[^a-z0-9+#._-]/', '', $lang) ?? '';
        $title = trim(strip_tags((string)($args['title'] ?? '')));

        $bar = '<div class="cw-codeblock-bar">';
        if ($lang !== '') { $bar .= '<span class="cw-codeblock-lang">' . h($lang) . '</span>'; }
        if ($title !== '') { $bar .= '<span class="cw-codeblock-title">' . h($title) . '</span>'; }
        $bar .= '</div>';

        return '<div class="cw-codeblock">' . $bar . '<pre><code>' . h($code) . '</code></pre></div>';
    }
}
