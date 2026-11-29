<?php
declare(strict_types=1);


class LayoutExt
{
    public static function tagCols(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div class="cw-grid" style="grid-template-columns:repeat(' . max(1, min(4, (int)($a['n'] ?? 2))) . ',minmax(0,1fr));word-break:break-word">' . $c . '</div>';
    }

    public static function tagDivider(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<hr style="border:0;border-top:1px solid var(--border-light);margin:20px 0">';
    }
}
