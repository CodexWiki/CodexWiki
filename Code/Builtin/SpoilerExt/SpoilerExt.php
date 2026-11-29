<?php
declare(strict_types=1);


class SpoilerExt
{
    private static $seq = 0;

    public static function tagSpoiler(array $a): string
    {
        $title  = trim((string)($a['title'] ?? ''));
        $content = (string)($a['content'] ?? '');
        $open    = array_key_exists('open', $a);

        return self::build($title, $content, $open);
    }

    public static function fnSpoiler(array $args): string
    {
        $title   = trim((string)($args[0] ?? ''));
        $content = (string)($args[1] ?? '');
        return self::build($title, $content, false);
    }

    private static function build(string $title, string $content, bool $open): string
    {
        self::$seq++;
        $id = 'cw-spoiler-' . self::$seq;
        $head = $title !== '' ? $title : '展开查看';

        return '<details class="cw-spoiler"' . ($open ? ' open' : '') . '>'
            . '<summary>' . hText($head) . '</summary>'
            . '<div class="cw-spoiler-body">' . $content . '</div>'
            . '</details>';
    }
}
