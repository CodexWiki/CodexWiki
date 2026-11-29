<?php
declare(strict_types=1);

class MWCompat
{
    public static function boot(): void
    {
        ParserFunctions::addFunction('tag', [self::class, 'fnTag']);
        ParserFunctions::addFunction('anchorencode', [self::class, 'fnAnchor']);
        ParserFunctions::addFunction('urlencode', [self::class, 'fnUrlEncode']);
        ParserFunctions::addFunction('localurl', [self::class, 'fnLocalUrl']);
        ParserFunctions::addFunction('fullurl', [self::class, 'fnFullUrl']);
        ParserFunctions::addFunction('formatnum', [self::class, 'fnFormatNum']);
        ParserFunctions::addTag('categorytree', [self::class, 'tagCategoryTree']);
    }

    private const TAGS = [
        'span', 'div', 'code', 'pre', 'b', 'strong', 'i', 'em',
        'small', 'sup', 'sub', 'blockquote', 'br', 'hr',
    ];

    public static function fnTag(array $a): string
    {
        $tag = strtolower(trim((string)($a[0] ?? 'span')));
        if (!in_array($tag, self::TAGS, true)) { return ''; }
        $content = htmlspecialchars_decode((string)($a[1] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE);

        $attrs = [];
        foreach (array_slice($a, 2) as $spec) {
            $spec = trim((string)$spec);
            if ($spec === '' || strpos($spec, '=') === false) { continue; }
            [$name, $value] = explode('=', $spec, 2);
            $name = strtolower(trim($name));
            $value = htmlspecialchars_decode(trim($value, " \t\n\r\0\x0B\"'"), ENT_QUOTES | ENT_SUBSTITUTE);
            if ($name === 'class') {
                $value = preg_replace('/[^A-Za-z0-9 _-]/', '', $value) ?? '';
                if ($value !== '') { $attrs[] = 'class="' . h($value) . '"'; }
            } elseif ($name === 'id') {
                $value = preg_replace('/[^A-Za-z0-9_-]/', '', $value) ?? '';
                if ($value !== '') { $attrs[] = 'id="' . h($value) . '"'; }
            }
        }

        if (in_array($tag, ['br', 'hr'], true)) {
            return '<' . $tag . ($attrs ? ' ' . implode(' ', $attrs) : '') . '>';
        }
        return '<' . $tag . ($attrs ? ' ' . implode(' ', $attrs) : '') . '>'
            . h($content) . '</' . $tag . '>';
    }

    public static function fnAnchor(array $a): string
    {
        $text = htmlspecialchars_decode((string)($a[0] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE);
        $text = trim(preg_replace('/[\s\x{200B}-\x{200F}]+/u', '_', $text) ?? '');
        $text = preg_replace('/[^\p{L}\p{N}_.-]/u', '', $text) ?? '';
        return $text === '' ? '' : $text;
    }

    public static function fnUrlEncode(array $a): string
    {
        return rawurlencode(htmlspecialchars_decode((string)($a[0] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE));
    }

    public static function fnLocalUrl(array $a): string
    {
        $page = trim(htmlspecialchars_decode((string)($a[0] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE));
        return $page === '' ? '' : linkTo('view', ['page' => $page]);
    }

    public static function fnFullUrl(array $a): string
    {
        $local = self::fnLocalUrl($a);
        if ($local === '') { return ''; }
        $base = rtrim((string)($GLOBALS['cfg']['site_url'] ?? ''), '/');
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        return $base . '/' . ltrim($local, '/');
    }

    public static function fnFormatNum(array $a): string
    {
        $raw = trim(htmlspecialchars_decode((string)($a[0] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE));
        $raw = str_replace([',', '，', ' '], '', $raw);
        if (!is_numeric($raw)) { return ''; }
        return number_format((float)$raw, 0, '.', ',');
    }

    public static function tagCategoryTree(array $a): string
    {
        $cat = trim(htmlspecialchars_decode((string)($a['category'] ?? $a['content'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE));
        if ($cat === '' || !isset($GLOBALS['driver']) || !is_object($GLOBALS['driver'])) { return ''; }
        if (!method_exists($GLOBALS['driver'], 'listPages') || !method_exists($GLOBALS['driver'], 'readPage')) { return ''; }

        $items = [];
        foreach ($GLOBALS['driver']->listPages() as $page) {
            $title = (string)($page['title'] ?? '');
            if ($title === '') { continue; }
            $body = (string)$GLOBALS['driver']->readPage($title);
            if (preg_match('/\[\[Category:\s*' . preg_quote($cat, '/') . '\s*(?:\|[^\]]*)?\]\]/iu', $body)) {
                $items[] = $title;
                if (count($items) >= 100) { break; }
            }
        }
        if ($items === []) { return '<div class="cw-cat-tree cw-muted">Category:' . h($cat) . '</div>'; }

        $out = '<div class="cw-cat-tree"><div class="cw-cat-tree-head">Category:' . h($cat) . '</div><ul>';
        foreach ($items as $title) {
            $out .= '<li><a href="' . h(linkTo('view', ['page' => $title])) . '">' . h($title) . '</a></li>';
        }
        return $out . '</ul></div>';
    }
}
