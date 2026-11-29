<?php
declare(strict_types=1);


class StatusExt
{
    public static function tagStatus(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:' . hText((string)($a['color'] ?? '#14866d')) . ';margin-right:5px"></span>' . $c;
    }

    public static function tagUptime(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<span class="cw-num cw-muted">运行 ' . $c . '</span>';
    }
}
