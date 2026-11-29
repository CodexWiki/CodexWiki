<?php
declare(strict_types=1);


class SecExt
{
    public static function tagFingerprint(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<code class="cw-break" style="font-size:12px">' . $c . '</code>';
    }

    public static function tagLevel(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<span class="cw-box" style="border-left-color:' . hText((string)($a['color'] ?? '#14866d')) . ';padding:4px 10px">' . $c . '</span>';
    }

    public static function fnHash(array $args): string
    {
        $algo = strtolower((string)($args[0] ?? "sha256"));
        $data = (string)($args[1] ?? "");
        if (!in_array($algo, ["sha256", "sha512", "md5"], true)) { $algo = "sha256"; }
        return '<code>' . hash($algo, $data) . '</code>';
    }
}
