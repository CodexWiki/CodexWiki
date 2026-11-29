<?php
declare(strict_types=1);


class MediaExt
{
    public static function tagFigure(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<figure style="margin:12px 0"><img src="' . hText((string)($a['src'] ?? '')) . '" alt="' . $t . '" loading="lazy" decoding="async" style="max-width:100%;height:auto">' . ($c !== '' ? '<figcaption>' . $c . '</figcaption>' : '') . '</figure>';
    }

    public static function tagAudio(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<audio controls preload="none" style="width:100%;max-width:480px" src="' . hText((string)($a['src'] ?? '')) . '"></audio>';
    }

    public static function tagVideo(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<video controls preload="none" playsinline style="max-width:100%;height:auto" src="' . hText((string)($a['src'] ?? '')) . '"></video>';
    }
}
