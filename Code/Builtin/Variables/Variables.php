<?php
declare(strict_types=1);


class Variables
{
    public static function init(ExtParserContext $parser): void
    {
        $parser->registerFunction('pagename', [self::class, 'fnPageName']);
        $parser->registerFunction('pagesize', [self::class, 'fnPageSize']);
        $parser->registerFunction('pagedate', [self::class, 'fnPageDate']);
        $parser->registerFunction('sitename', [self::class, 'fnSiteName']);
    }

    public static function fnPageName(ExtParserContext $parser, ExtFrame $frame, array $args): string
    {
        return h($parser->getTitle());
    }

    public static function fnPageSize(ExtParserContext $parser, ExtFrame $frame, array $args): string
    {
        $title = $parser->getTitle();
        if ($title === '' || !function_exists('codexPagePath')) { return '—'; }
        $f = codexPagePath($title);
        if (!is_file($f)) { return '—'; }
        $raw = (string)@file_get_contents($f);
        $text = function_exists('cwPageDecode') ? cwPageDecode($raw) : $raw;
        if ($text === false || $text === '') { return '—'; }
        return (string)mb_strlen((string)$text, 'UTF-8');
    }

    public static function fnPageDate(ExtParserContext $parser, ExtFrame $frame, array $args): string
    {
        $title = $parser->getTitle();
        if ($title === '' || !function_exists('codexPagePath')) { return '—'; }
        $f = codexPagePath($title);
        if (!is_file($f)) { return '—'; }
        $fmt = trim((string)($args[0] ?? 'Y-m-d'));
        return date($fmt === '' ? 'Y-m-d' : $fmt, (int)@filemtime($f));
    }

    public static function fnSiteName(ExtParserContext $parser, ExtFrame $frame, array $args): string
    {
        global $cfg;
        $name = (string)($cfg['site_name'] ?? '');
        return h($name !== '' ? $name : 'CodexWiki');
    }
}
