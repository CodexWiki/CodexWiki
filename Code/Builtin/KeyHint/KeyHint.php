<?php
declare(strict_types=1);


class KeyHint
{
    public static function init(ExtParserContext $parser): void
    {
        $parser->registerTag('key', [self::class, 'tagKey']);
        $parser->registerTag('keycombo', [self::class, 'tagCombo']);
    }

    public static function tagKey(string $input, array $args, ExtParserContext $parser, ExtFrame $frame): string
    {
        $label = trim(strip_tags($input));
        if ($label === '') { return ''; }
        return '<kbd class="cw-key">' . h($label) . '</kbd>';
    }

    public static function tagCombo(string $input, array $args, ExtParserContext $parser, ExtFrame $frame): string
    {
        $raw = trim(strip_tags($input));
        if ($raw === '') { return ''; }
        $sep = ExtensionEngine::message('keyhint.join', '+');
        $keys = preg_split('/\s*\+\s*/u', $raw) ?: [];
        $out = [];
        foreach ($keys as $k) {
            if ($k === '') { continue; }
            $out[] = '<kbd class="cw-key">' . h($k) . '</kbd>';
        }
        return implode('<span class="cw-key-sep">' . h($sep) . '</span>', $out);
    }
}
