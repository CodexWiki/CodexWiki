<?php
declare(strict_types=1);


class MetaExt
{
    public static function tagMeta(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<table class="cw-kv">' . $c . '</table>';
    }

    public static function tagReading(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<span class="cw-muted">阅读时长约 ' . $c . ' 分钟</span>';
    }

    public static function fnWords(array $args): string
    {
        $t = (string)($args[0] ?? "");
        return (string)mb_strlen(preg_replace("/\s+/u", "", $t) ?? $t);
    }
}
