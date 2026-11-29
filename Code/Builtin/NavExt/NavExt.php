<?php
declare(strict_types=1);


class NavExt
{
    public static function tagBreadcrumb(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div class="cw-muted" style="margin:8px 0;font-size:12.5px">' . $c . '</div>';
    }

    public static function tagAnchor(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<a id="' . hText((string)($a['id'] ?? '')) . '"></a>';
    }

    public static function tagJump(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<a class="mw-btn mw-btn-small" href="' . hText((string)($a['to'] ?? '#')) . '">' . ($c !== '' ? $c : '前往') . '</a>';
    }
}
