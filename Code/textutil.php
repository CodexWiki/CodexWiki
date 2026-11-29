<?php
declare(strict_types=1);

function cwTextLength(string $s): int
{
    return mb_strlen($s, 'UTF-8');
}

function cwTextWordCount(string $s): int
{

    $s = preg_replace('/<[^>]{0,200}>/u', '', $s) ?? '';

    $s = preg_replace('/[\{\}\[\]\|=*#\'~\-]{1,}/u', ' ', $s) ?? '';

    $s = preg_replace('/[\s\p{Zs}]+/u', '', $s) ?? '';
    return mb_strlen($s, 'UTF-8');
}

function cwTextWords(string $s): int
{
    $words = preg_match_all('/[A-Za-z0-9_\']+|\p{Han}|\p{Hiragana}|\p{Katakana}|\p{Hangul}/u', $s, $m);
    return (int)$words;
}

function cwTextSummary(string $s, int $limit = 160, string $ellipsis = '…'): string
{
    $s = (string)$s;

    $s = preg_replace('/^[=]{2,6}.*?[=]{2,6}[ \t]*$/mu', '', $s) ?? '';

    $s = preg_replace('/\{\{[^{}]{0,200}\}\}/u', '', $s) ?? '';
    $s = preg_replace('/\[\[(?:File|文件):[^\]]*\]\]/iu', '', $s) ?? '';
    $s = preg_replace('/\[\[([^\]|]*)\|([^\]]*)\]\]/u', '$2', $s) ?? '';
    $s = preg_replace('/\[\[([^\]]*)\]\]/u', '$1', $s) ?? '';

    $s = preg_replace('/<[^>]{0,200}>/u', '', $s) ?? '';

    $s = preg_replace('/^[>*#\-\s]+/mu', '', $s) ?? '';

    $s = preg_replace('/[\s\p{Zs}]+/u', ' ', $s) ?? '';
    $s = trim($s);

    if ($limit <= 0 || cwTextLength($s) <= $limit) {
        return $s;
    }
    return mb_substr($s, 0, $limit, 'UTF-8') . $ellipsis;
}

function cwTextFirstParagraph(string $s, int $limit = 220): string
{
    $blocks = preg_split('/\n{2,}/', (string)$s) ?: [];
    foreach ($blocks as $b) {
        $b = trim($b);
        if ($b === '') { continue; }

        if (preg_match('/^[=\{\|\*#<]/u', $b)) { continue; }
        $text = cwTextSummary($b, $limit);
        if ($text !== '' && cwTextLength($text) >= 8) { return $text; }
    }
    return '';
}

function cwTextTruncate(string $s, int $max): string
{
    if ($max <= 0) { return ''; }
    if (mb_strlen($s, 'UTF-8') <= $max) { return $s; }
    return mb_substr($s, 0, $max, 'UTF-8');
}

function cwSlugify(string $title): string
{
    $title = trim($title);
    $title = str_replace([' ', "\t"], '_', $title);
    $title = str_replace('/', '%2F', $title);
    return rawurlencode($title);
}

function cwUnslugify(string $slug): string
{
    $title = rawurldecode($slug);
    $title = str_replace('%2F', '/', $title);
    return str_replace('_', ' ', $title);
}

function cwToHalfWidth(string $s): string
{
    $s = (string)$s;

    $s = str_replace("\xE3\x80\x80", ' ', $s);

    $out = '';
    $len = mb_strlen($s, 'UTF-8');
    for ($i = 0; $i < $len; $i++) {
        $ch = mb_substr($s, $i, 1, 'UTF-8');
        $code = mb_ord($ch, 'UTF-8');
        if ($code >= 0xFF01 && $code <= 0xFF5E) {
            $out .= chr($code - 0xFEE0);
        } elseif ($ch === "\u{3000}") {
            $out .= ' ';
        } else {
            $out .= $ch;
        }
    }
    return $out;
}

function cwToFullWidth(string $s): string
{
    $out = '';
    $len = mb_strlen((string)$s, 'UTF-8');
    for ($i = 0; $i < $len; $i++) {
        $ch = mb_substr((string)$s, $i, 1, 'UTF-8');
        $code = mb_ord($ch, 'UTF-8');
        if ($code >= 0x21 && $code <= 0x7E) {
            $out .= mb_chr($code + 0xFEE0, 'UTF-8');
        } elseif ($ch === ' ') {
            $out .= "\u{3000}";
        } else {
            $out .= $ch;
        }
    }
    return $out;
}

function cwCjkRatio(string $s): float
{
    $total = 0;
    $cjk = 0;
    $len = mb_strlen((string)$s, 'UTF-8');
    for ($i = 0; $i < $len; $i++) {
        $ch = mb_substr((string)$s, $i, 1, 'UTF-8');
        if (preg_match('/\s/u', $ch)) { continue; }
        $total++;
        if (preg_match('/\p{Han}|\p{Hiragana}|\p{Katakana}|\p{Hangul}/u', $ch)) { $cjk++; }
    }
    return $total === 0 ? 0.0 : (float)($cjk / $total);
}

function cwHighlight(string $html, string $query): string
{
    $query = trim($query);
    if ($query === '' || $html === '') { return $html; }

    $terms = preg_split('/[\s，。、；：！？（）【】]+/u', $query) ?: [];
    $terms = array_values(array_filter(array_map('trim', $terms), fn($t) => cwTextLength($t) >= 1));
    if (!$terms) { return $html; }

    usort($terms, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));

    $pattern = implode('|', array_map(fn($t) => preg_quote($t, '/'), $terms));
    return preg_replace('/(' . $pattern . ')/iu', '<mark class="cw-hl">$1</mark>', $html) ?? $html;
}

function cwTextKeywords(string $s, int $limit = 12): array
{
    $plain = cwTextSummary($s, 100000, '');
    $freq = [];

    if (preg_match_all('/[A-Za-z][A-Za-z0-9\-]{2,}/', $plain, $m)) {
        foreach ($m[0] as $w) {
            $w = mb_strtolower($w, 'UTF-8');
            $freq[$w] = ($freq[$w] ?? 0) + 1;
        }
    }

    $len = cwTextLength($plain);
    for ($i = 0; $i + 2 <= $len; $i++) {
        $pair = mb_substr($plain, $i, 2, 'UTF-8');
        if (!preg_match('/^\p{Han}{2}$/u', $pair)) { continue; }
        $freq[$pair] = ($freq[$pair] ?? 0) + 1;
    }

    $stop = ['这个', '那个', '可以', '我们', '他们', '什么', '因为', '所以', '但是', '如果',
        '就是', '已经', '没有', '一个', '以及', '或者', '不是', '这样', '那么', '并且',
        'the', 'and', 'for', 'with', 'that', 'this', 'you', 'are', 'was', 'not'];
    foreach ($stop as $w) { unset($freq[$w]); }

    arsort($freq);
    $filtered = [];
    foreach ($freq as $w => $n) {
        if ($n < 2 && count($filtered) >= 6) { continue; }
        $filtered[$w] = $n;
        if (count($filtered) >= $limit) { break; }
    }
    return $filtered;
}

function cwPinyinInitial(string $s): string
{
    static $map = null;
    if ($map === null) {
        $map = [
            '阿' => 'A', '八' => 'B', '擦' => 'C', '搭' => 'D', '俄' => 'E', '发' => 'F',
            '嘎' => 'G', '哈' => 'H', '击' => 'J', '喀' => 'K', '拉' => 'L', '妈' => 'M',
            '拿' => 'N', '哦' => 'O', '啪' => 'P', '期' => 'Q', '然' => 'R', '撒' => 'S',
            '塌' => 'T', '挖' => 'W', '昔' => 'X', '压' => 'Y', '匝' => 'Z',
        ];
    }
    $first = mb_substr(trim($s), 0, 1, 'UTF-8');
    if ($first === '') { return '#'; }
    if (preg_match('/[A-Za-z]/', $first)) { return strtoupper($first); }
    if (preg_match('/[0-9]/', $first)) { return '0-9'; }
    if (isset($map[$first])) { return $map[$first]; }

    $code = mb_ord($first, 'UTF-8');
    if ($code >= 0x4E00 && $code <= 0x9FFF) {
        $buckets = ['A' => 0x4E00, 'B' => 0x4E10, 'C' => 0x4E30, 'D' => 0x4E50,
            'E' => 0x4E70, 'F' => 0x4E90, 'G' => 0x4EB0, 'H' => 0x4ED0,
            'J' => 0x4EF0, 'K' => 0x4F10, 'L' => 0x4F30, 'M' => 0x4F50,
            'N' => 0x4F70, 'O' => 0x4F90, 'P' => 0x4FB0, 'Q' => 0x4FD0,
            'R' => 0x4FF0, 'S' => 0x5010, 'T' => 0x5030, 'W' => 0x5050,
            'X' => 0x5070, 'Y' => 0x5090, 'Z' => 0x50B0];
        $pick = 'Z';
        foreach ($buckets as $letter => $start) {
            if ($code >= $start) { $pick = $letter; }
        }
        return $pick;
    }
    return '#';
}

function cwGroupByInitial(array $titles): array
{
    $groups = [];
    foreach ($titles as $title => $payload) {
        $k = cwPinyinInitial((string)$title);
        $groups[$k][$title] = $payload;
    }
    ksort($groups);
    return $groups;
}
