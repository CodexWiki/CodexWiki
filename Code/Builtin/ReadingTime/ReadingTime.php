<?php
declare(strict_types=1);


class ReadingTime
{
    private const CHARS_PER_MINUTE = 400;

    public static function onParserInit(ExtParserContext $parser): void
    {
        $parser->registerFunction('readtime', [self::class, 'fnReadTime']);
    }

    public static function fnReadTime(ExtParserContext $parser, ExtFrame $frame, array $args): string
    {
        $chars = self::countChars((string)($args[0] ?? ''));
        return self::label($chars);
    }

    public static function onBeforeRender(string &$html, ExtOutputContext $out): void
    {
        
        if ($out->getTitle() === '') { return; }
        if (strpos($html, 'cw-readtime') !== false) { return; }

        $body = self::bodyOf($html);
        $chars = self::countChars($body);
        if ($chars < 200) { return; }

        $out->addHtml('<div class="cw-readtime">' . h(self::label($chars)) . '</div>');
    }

    private static function label(int $chars): string
    {
        return sprintf(t('readtime_chars', '%d characters'), $chars)
            . ' · ' . sprintf(t('readtime_minutes', 'about %d min read'), self::minutes($chars));
    }

    private static function bodyOf(string $html): string
    {
        if (preg_match('/<div class="mw-parser-output">(.*?)<div class="mw-page-bottom/su', $html, $m)) {
            return $m[1];
        }
        return $html;
    }

    private static function countChars(string $text): int
    {
        $plain = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return mb_strlen(preg_replace('/\s+/u', '', $plain) ?? '', 'UTF-8');
    }

    private static function minutes(int $chars): int
    {
        return max(1, (int)ceil($chars / self::CHARS_PER_MINUTE));
    }
}
