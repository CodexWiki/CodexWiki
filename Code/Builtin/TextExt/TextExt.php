<?php
declare(strict_types=1);


class TextExt
{
    public static function tagCenter(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div style="text-align:center;margin:10px 0">' . $c . '</div>';
    }

    public static function tagIndent(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div style="margin-left:2.5em;padding-left:10px;border-left:2px solid var(--border-faint)">' . $c . '</div>';
    }

    public static function tagSmall(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<span style="font-size:12.5px;color:var(--text-subtle)">' . $c . '</span>';
    }
}
