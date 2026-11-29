<?php
declare(strict_types=1);


class CodeExt
{
    public static function tagTerminal(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<pre class="cw-code" style="background:#1e1f22;color:#d7dae0;border-color:#2b2d31">$ ' . $c . '</pre>';
    }

    public static function tagFile(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div class="cw-panel" style="display:flex;gap:8px;align-items:center"><strong>' . ($t !== '' ? $t : '文件') . '</strong><span class="cw-muted">' . $c . '</span></div>';
    }

    public static function tagCodeLine(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<code>' . $c . '</code>';
    }
}
