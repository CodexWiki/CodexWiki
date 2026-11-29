<?php
class UtilityExt
{

    public static function fnCount(array $a): string
    {
        $s = (string)($a[0] ?? '');
        $s = preg_replace('/<[^>]{0,300}>/u', '', $s) ?? $s;
        $s = preg_replace('/[\s\p{Zs}]+/u', '', $s) ?? $s;
        return (string)mb_strlen($s, 'UTF-8');
    }

    public static function fnUpper(array $a): string
    {
        return mb_strtoupper((string)($a[0] ?? ''), 'UTF-8');
    }

    public static function fnPad(array $a): string
    {
        $text  = (string)($a[0] ?? '');
        $width = (int)($a[1] ?? 0);
        $where = strtolower(trim((string)($a[2] ?? 'left')));
        if ($width <= 0) { return $text; }
        $width = min($width, 200);
        $len = mb_strlen($text, 'UTF-8');
        if ($len >= $width) { return $text; }
        $need = $width - $len;

        switch ($where) {
            case 'right':
                return str_repeat(' ', $need) . $text;
            case 'both':
                $l = (int)floor($need / 2);
                return str_repeat(' ', $l) . $text . str_repeat(' ', $need - $l);
            default:
                return $text . str_repeat(' ', $need);
        }
    }

    public static function fnFormatNum(array $a): string
    {
        $raw = trim((string)($a[0] ?? ''));
        $dec = isset($a[1]) ? max(0, min(6, (int)$a[1])) : null;

        $clean = str_replace(',', '', $raw);
        if (!preg_match('/^-?\d+(\.\d+)?$/', $clean)) { return $raw; }

        $num = (float)$clean;
        if ($dec === null) {

            $dec = strlen(substr($clean, strpos($clean, '.') + 1)) ?: 0;
            if (strpos($clean, '.') === false) { $dec = 0; }
        }
        return number_format($num, $dec, '.', ',');
    }

    public static function fnPlural(array $a): string
    {
        $n = (float)trim((string)($a[0] ?? '0'));
        $one = (string)($a[1] ?? '');
        $many = (string)($a[2] ?? $one);
        return ($n == 1) ? $one : $many;
    }

    public static function fnTime(array $a): string
    {
        $fmt = trim((string)($a[0] ?? 'Y-m-d H:i'));
        if ($fmt === '') { $fmt = 'Y-m-d H:i'; }
        if (!preg_match('/^[A-Za-z0-9 :\-\/\.\,\x{4e00}-\x{9fa5}]{1,60}$/u', $fmt)) {
            return '<span class="cw-ext-warn">时间格式不合法</span>';
        }
        return date($fmt);
    }

    public static function fnAnchorEncode(array $a): string
    {
        $s = trim((string)($a[0] ?? ''));
        $s = str_replace([' ', "\t"], '_', $s);
        return rawurlencode($s);
    }

    public static function fnUrlEncode(array $a): string
    {
        return rawurlencode((string)($a[0] ?? ''));
    }

    public static function fnRepeat(array $a): string
    {
        $s = (string)($a[0] ?? '');
        $n = (int)($a[1] ?? 0);
        if ($n <= 0 || $s === '') { return ''; }
        $n = min($n, 50);
        if (mb_strlen($s, 'UTF-8') * $n > 20000) { return ''; }
        return str_repeat($s, $n);
    }

    public static function tagKbd(array $a): string
    {
        return '<kbd class="cw-kbd">' . (string)($a['content'] ?? '') . '</kbd>';
    }

    public static function tagMark(array $a): string
    {
        return '<mark class="cw-mark">' . (string)($a['content'] ?? '') . '</mark>';
    }

    public static function tagAbbr(array $a): string
    {
        return '<abbr class="cw-abbr" title="' . (string)($a['title'] ?? '') . '">'
            . (string)($a['content'] ?? '') . '</abbr>';
    }

    public static function tagSteps(array $a): string
    {
        $content = (string)($a['content'] ?? '');
        if (!preg_match_all('/<step(?:\s+title="([^"]*)")?\s*>(.*?)<\/step>/su', $content, $m, PREG_SET_ORDER)) {
            return '<span class="cw-muted">steps：没有找到 &lt;step&gt; 子项</span>';
        }
        $html = '<ol class="cw-steps">';
        foreach ($m as $i => $row) {
            $title = trim((string)($row[1]));
            $body  = trim((string)($row[2]));
            $html .= '<li class="cw-step"><span class="cw-step-no">' . ($i + 1) . '</span>'
                . '<div>' . ($title !== '' ? '<div class="cw-step-title">' . $title . '</div>' : '')
                . '<div class="cw-step-body">' . $body . '</div></div></li>';
        }
        return $html . '</ol>';
    }

    public static function tagKeyValue(array $a): string
    {
        $content = (string)($a['content'] ?? '');
        if (!preg_match_all('/<kv\s+k="([^"]*)"\s*>(.*?)<\/kv>/su', $content, $m, PREG_SET_ORDER)) {
            return '<span class="cw-muted">keyvalue：没有找到 &lt;kv&gt; 子项</span>';
        }
        $html = '<table class="cw-kv">';
        foreach ($m as $row) {
            $html .= '<tr><td>' . trim($row[1]) . '</td><td>' . trim($row[2]) . '</td></tr>';
        }
        return $html . '</table>';
    }

    public static function tagCompare(array $a): string
    {
        $content = (string)($a['content'] ?? '');
        $left  = (string)($a['left'] ?? '之前');
        $right = (string)($a['right'] ?? '之后');
        preg_match_all('/<row\s+a="([^"]*)"\s+b="([^"]*)"\s*\/?>/su', $content, $m, PREG_SET_ORDER);
        if (!$m) {
            return '<span class="cw-muted">compare：没有找到 &lt;row&gt; 子项</span>';
        }
        $html = '<table class="cw-cmp"><tr><th>' . $left . '</th><th>' . $right . '</th></tr>';
        foreach ($m as $row) {
            $html .= '<tr><td class="cw-muted">' . $row[1] . '</td><td>' . $row[2] . '</td></tr>';
        }
        return $html . '</table>';
    }

    public static function tagChart(array $a): string
    {
        $content = (string)($a['content'] ?? '');
        $title   = (string)($a['title'] ?? '');
        preg_match_all('/<bar\s+label="([^"]*)"\s+value="([\-0-9.]+)"\s*\/?>/su', $content, $m, PREG_SET_ORDER);
        if (!$m) {
            return '<span class="cw-muted">chart：没有找到 &lt;bar&gt; 子项</span>';
        }
        $bars = array_slice($m, 0, 20);
        $max = 0.0;
        foreach ($bars as $b) { $max = max($max, (float)$b[2]); }
        if ($max <= 0) { $max = 1.0; }

        $html = '<div class="cw-chart">';
        if ($title !== '') { $html .= '<div class="cw-chart-title">' . $title . '</div>'; }
        foreach ($bars as $b) {
            $pct = max(1, (int)round(((float)$b[2] / $max) * 100));
            $html .= '<div class="cw-bar-row">'
                . '<span class="cw-bar-label">' . $b[1] . '</span>'
                . '<span class="cw-bar-track"><span class="cw-bar-fill" style="width:' . $pct . '%"></span></span>'
                . '<span class="cw-bar-val cw-num">'
                . rtrim(rtrim(number_format((float)$b[2], 2, '.', ','), '0'), '.') . '</span></div>';
        }
        return $html . '</div>';
    }

    public static function onBeforeRender(string &$text): void
    {

        $text = str_replace("\u{3000}\u{3000}", "\u{3000}", $text);
    }
}
