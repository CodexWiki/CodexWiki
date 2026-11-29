<?php
declare(strict_types=1);


class DataExt
{
    public static function tagBars(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div class="cw-chart">' . $c . '</div>';
    }

    public static function tagMeter(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div class="cw-prog"><div class="cw-prog-track"><div class="cw-prog-fill" style="width:' . max(0, min(100, (int)($a['value'] ?? 0))) . '%"></div></div></div>';
    }
}
