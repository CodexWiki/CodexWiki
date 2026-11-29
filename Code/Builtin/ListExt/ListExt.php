<?php
declare(strict_types=1);


class ListExt
{
    public static function tagChecklist(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div style="margin:10px 0;line-height:2">' . $c . '</div>';
    }

    public static function tagNumbered(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<ol style="margin:10px 0 10px 1.6em">' . $c . '</ol>';
    }
}
