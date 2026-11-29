<?php
declare(strict_types=1);

class ParserFunctions
{

    private static array $functions = [];

    private static array $tags = [];

    private static array $refs = [];
    private static array $refNames = [];

    private static array $tokens = [];

    private static bool $booted = false;

    public static function addFunction(string $name, callable $cb): void
    {
        self::$functions[strtolower($name)] = $cb;
    }

    public static function addTag(string $name, callable $cb): void
    {
        self::$tags[strtolower($name)] = $cb;
    }

    
    public static function callFunction(string $name, array $args): string
    {
        $n = strtolower($name);
        if (!isset(self::$functions[$n])) { return ''; }
        try { return (string)(self::$functions[$n])($args); }
        catch (\Throwable $e) { return ''; }
    }

    public static function listFunctions(): array
    {
        return array_keys(self::$functions);
    }

    public static function listTags(): array
    {
        return array_keys(self::$tags);
    }

    public static function boot(): void
    {
        if (self::$booted) { return; }
        self::$booted = true;

        self::addFunction('if', function (array $a): string {
            $cond = trim($a[0] ?? '');
            $truthy = $cond !== '' && $cond !== '0' && strtolower($cond) !== 'false'
                   && strtolower($cond) !== 'no' && strtolower($cond) !== 'null';
            return $truthy ? (string)($a[1] ?? '') : (string)($a[2] ?? '');
        });

        self::addFunction('ifeq', function (array $a): string {
            $x = trim($a[0] ?? '');
            $y = trim($a[1] ?? '');
            return $x === $y ? (string)($a[2] ?? '') : (string)($a[3] ?? '');
        });

        self::addFunction('expr', function (array $a): string {
            $raw = implode('|', $a);
            try {
                $v = self::calc($raw);
            } catch (\Throwable $e) {
                return '<code class="cw-expr-error">表达式错误：' . h($raw) . '</code>';
            }
            return (string)$v;
        });

        self::addFunction('switch', function (array $a): string {
            $value = trim($a[0] ?? '');
            $default = '';
            foreach (array_slice($a, 1) as $seg) {
                $pos = strpos($seg, '=');
                if ($pos === false) { continue; }
                $key = trim(substr($seg, 0, $pos));
                $val = substr($seg, $pos + 1);
                if ($key === '#default' || $key === '*') { $default = $val; continue; }
                if ($key === $value) { return $val; }
            }
            return $default;
        });

        self::addFunction('len', fn(array $a): string => (string)mb_strlen(trim((string)($a[0] ?? ''))));

        self::addFunction('sub', function (array $a): string {
            $t = (string)($a[0] ?? '');
            $st = (int)trim((string)($a[1] ?? 0));
            $ln = isset($a[2]) ? (int)trim((string)$a[2]) : null;
            if ($ln === null) { return mb_substr($t, $st); }
            return mb_substr($t, $st, max(0, $ln));
        });

        self::addFunction('pos', function (array $a): string {
            $p = mb_strpos((string)($a[0] ?? ''), (string)($a[1] ?? ''));
            return $p === false ? '' : (string)$p;
        });

        self::addFunction('replace', function (array $a): string {
            return str_replace((string)($a[1] ?? ''), (string)($a[2] ?? ''), (string)($a[0] ?? ''));
        });

        self::addFunction('time', function (array $a): string {
            $fmt = trim((string)($a[0] ?? 'Y-m-d'));
            return date($fmt === '' ? 'Y-m-d' : $fmt);
        });

        self::addFunction('titleparts', function (array $a): string {
            $segs = explode('/', (string)($a[0] ?? ''));
            $start = (int)trim((string)($a[1] ?? 1));
            $count = isset($a[2]) ? (int)trim((string)$a[2]) : count($segs);
            $pick = array_slice($segs, max(0, $start - 1), max(0, $count));
            return implode('/', $pick);
        });

        self::addFunction('lower', fn(array $a): string => mb_strtolower(trim((string)($a[0] ?? ''))));
        self::addFunction('upper', fn(array $a): string => mb_strtoupper(trim((string)($a[0] ?? ''))));
        self::addFunction('trim', fn(array $a): string => trim((string)($a[0] ?? '')));

        
        self::addTag('ref', function (array $a): string {
            $text = trim((string)($a['content'] ?? ''));
            $name = trim((string)($a['name'] ?? ''));
            if (mb_strlen($name) > 64) { $name = mb_substr($name, 0, 64); }
            if ($name !== '' && isset(self::$refNames[$name])) {
                $n = self::$refNames[$name];
                return '<sup class="cw-ref" id="cite-' . $n . '"><a href="#note-' . $n . '">[' . $n . ']</a></sup>';
            }
            $n = count(self::$refs) + 1;
            self::$refs[] = $text;
            if ($name !== '') { self::$refNames[$name] = $n; }
            if ($text === '') {
                return '<sup class="cw-ref cw-ref-empty" title="引用内容为空"><a href="#note-' . $n . '">[' . $n . ']</a></sup>';
            }
            return '<sup class="cw-ref" id="cite-' . $n . '"><a href="#note-' . $n . '">[' . $n . ']</a></sup>';
        });
        
        
        self::addTag('references', function (array $a): string {
            return '<!--CW_REFS-->';
        });

        self::addTag('note', fn(array $a): string => self::box('note', '提示', $a['content']));

        self::addTag('warning', fn(array $a): string => self::box('warning', '警告', $a['content']));

        self::addTag('tip', fn(array $a): string => self::box('tip', '技巧', $a['content']));

        self::addTag('quote', fn(array $a): string => '<blockquote class="cw-quote">'
            . nl2br(h((string)($a['content'] ?? ''))) . '</blockquote>');

        self::addTag('code', function (array $a): string {
            $lang = preg_replace('/[^a-zA-Z0-9_+#-]/', '', (string)($a['lang'] ?? ''));
            return '<pre class="cw-code" data-lang="' . h($lang) . '"><code>'
                 . h((string)($a['content'] ?? '')) . '</code></pre>';
        });

        self::addTag('poem', fn(array $a): string => '<div class="cw-poem">'
            . nl2br(h((string)($a['content'] ?? ''))) . '</div>');

        self::addTag('syntaxhighlight', function (array $a): string {
            $lang = preg_replace('/[^a-zA-Z0-9_+#-]/', '', (string)($a['lang'] ?? 'text'));
            $lines = preg_split("/\r\n|\n|\r/", (string)($a['content'] ?? ''));
            $out = '<div class="cw-hl"><div class="cw-hl-bar">' . h($lang !== '' ? $lang : 'text') . '</div><table class="cw-hl-table">';
            foreach ($lines as $i => $l) {
                $out .= '<tr><td class="cw-hl-num">' . ($i + 1) . '</td><td class="cw-hl-line"><code>'
                     . h($l) . '</code></td></tr>';
            }
            return $out . '</table></div>';
        });

        self::addTag('gallery', function (array $a): string {
            $rows = preg_split("/\r\n|\n|\r/", trim((string)($a['content'] ?? '')));
            $out = '<div class="cw-gallery">';
            foreach ($rows as $row) {
                $row = trim($row);
                if ($row === '') { continue; }
                $parts = explode('|', $row, 2);
                $name = trim($parts[0]);
                $cap = isset($parts[1]) ? trim($parts[1]) : '';
                if ($name === '' || strpbrk($name, '/\\') !== false) { continue; }
                $url = 'Data/Images/' . rawurlencode($name);
                if (!is_file(CODEX_ROOT . '/Data/Images/' . $name)) {

                    $out .= '<figure class="cw-gallery-item cw-gallery-missing"><div class="cw-gallery-ph">缺少文件<br><code>'
                         . h($name) . '</code></div>';
                } else {
                    $out .= '<figure class="cw-gallery-item"><img src="' . h($url) . '" alt="' . h($cap) . '" loading="lazy">';
                }
                if ($cap !== '') { $out .= '<figcaption>' . h($cap) . '</figcaption>'; }
                $out .= '</figure>';
            }
            return $out . '</div>';
        });

    }

    
    public static function renderRefList(): string
    {
        if (!self::$refs) {
            return '<div class="cw-refs cw-refs-empty">本条目还没有引用来源。</div>';
        }
        $out = '<div class="cw-refs"><div class="cw-refs-title">参考资料</div><ol>';
        foreach (self::$refs as $i => $t) {
            $out .= '<li id="note-' . ($i + 1) . '">' . ($t === '' ? '（空引用）' : h($t))
                . ' <a class="cw-ref-back" href="#cite-' . ($i + 1) . '" title="回到引用处">↩</a></li>';
        }
        return $out . '</ol></div>';
    }

    
    public static function onRenderHtml(string &$html): void
    {
        if (strpos($html, '<!--CW_REFS-->') !== false) {
            $html = str_replace('<!--CW_REFS-->', self::renderRefList(), $html);
        } elseif (self::$refs) {
            $html .= "\n" . self::renderRefList();
        }
    }

    public static function process(string $text): string
    {
        self::boot();
        self::$tokens = [];
        self::$refs = [];
        self::$refNames = [];

        for ($round = 0; $round < 6; $round++) {
            $before = $text;

            $text = preg_replace_callback(
                '/\{\{\s*#([a-zA-Z0-9_-]+)\s*:\s*((?:(?!\{\{).)*?)\}\}/su',
                [self::class, 'cbFunction'],
                $text
            ) ?? $text;

            $text = preg_replace_callback(
                '/<([a-zA-Z][a-zA-Z0-9_-]*)((?:\s+[a-zA-Z_-]+\s*=\s*"[^"]*")*)\s*>(.*?)<\/\1>/su',
                [self::class, 'cbTag'],
                $text
            ) ?? $text;

            $text = preg_replace_callback(
                '/<([a-zA-Z][a-zA-Z0-9_-]*)((?:\s+[a-zA-Z_-]+\s*=\s*"[^"]*")*)\s*\/>/u',
                function (array $m): string {
                    if (!isset(self::$tags[strtolower($m[1])])) {
                        return $m[0];
                    }
                    return self::cbTag([$m[0], $m[1], $m[2], '']);
                },
                $text
            ) ?? $text;

            if ($text === $before) { break; }
        }
        return $text;
    }

    public static function restore(string $html): string
    {
        if (!self::$tokens) { return $html; }
        return strtr($html, self::$tokens);
    }

    private static function cbFunction(array $m): string
    {
        $name = strtolower($m[1]);
        $body = $m[2];
        if (!isset(self::$functions[$name])) {
            return '<code class="cw-expr-error">未知函数 #' . h($name) . '</code>';
        }

        $args = array_map(
            fn($s) => hText(trim($s)),
            explode('|', $body)
        );
        try {
            $out = (string)(self::$functions[$name])($args);
        } catch (\Throwable $e) {
            return '<code class="cw-expr-error">函数执行失败：' . h($e->getMessage()) . '</code>';
        }
        return self::token($out);
    }

    private static function cbTag(array $m): string
    {
        $name = strtolower($m[1]);
        if (!isset(self::$tags[$name])) {
            return $m[0];
        }
        $attrs = [];
        if (!empty($m[2]) && preg_match_all('/([a-zA-Z_-]+)\s*=\s*"([^"]*)"/u', $m[2], $am, PREG_SET_ORDER)) {
            foreach ($am as $one) { $attrs[strtolower($one[1])] = $one[2]; }
        }
        $attrs['content'] = $m[3];
        try {
            $out = (string)(self::$tags[$name])($attrs);
        } catch (\Throwable $e) {
            return '<code class="cw-expr-error">标签执行失败：' . h($e->getMessage()) . '</code>';
        }
        return self::token($out);
    }

    private static function token(string $html): string
    {
        $key = 'CWHKTOKEN' . count(self::$tokens) . 'X';
        self::$tokens[$key] = $html;
        return $key;
    }

    private static function box(string $type, string $title, string $content): string
    {
        return '<div class="cw-box cw-box-' . h($type) . '" role="note">'
             . '<div class="cw-box-title">' . h($title) . '</div>'
             . '<div class="cw-box-body">' . nl2br(h($content)) . '</div></div>';
    }

    public static function calc(string $expr): int|float
    {
        $expr = trim($expr);
        if ($expr === '' || !preg_match('/^[0-9+\-*\/%^(). \t]+$/', $expr)) {
            throw new \InvalidArgumentException('表达式只允许数字与 + - * / % ^ ( )');
        }
        $pos = 0;
        $val = self::parseExpr($expr, $pos);
        self::skipSpace($expr, $pos);
        if ($pos < strlen($expr)) {
            throw new \InvalidArgumentException('表达式存在无法解析的部分');
        }
        return (abs($val - round($val)) < 1e-9) ? (int)round($val) : round($val, 10);
    }

    private static function skipSpace(string $s, int &$i): void
    {
        while ($i < strlen($s) && ($s[$i] === ' ' || $s[$i] === "\t")) { $i++; }
    }

    private static function parseExpr(string $s, int &$i): float
    {
        $v = self::parseTerm($s, $i);
        while (true) {
            self::skipSpace($s, $i);
            if ($i >= strlen($s)) { break; }
            $c = $s[$i];
            if ($c === '+' || $c === '-') {
                $i++;
                $rhs = self::parseTerm($s, $i);
                $v = ($c === '+') ? $v + $rhs : $v - $rhs;
                continue;
            }
            break;
        }
        return $v;
    }

    private static function parseTerm(string $s, int &$i): float
    {
        $v = self::parseUnary($s, $i);
        while (true) {
            self::skipSpace($s, $i);
            if ($i >= strlen($s)) { break; }
            $c = $s[$i];
            if ($c === '*' || $c === '/' || $c === '%') {
                $i++;
                $rhs = self::parseUnary($s, $i);
                if ($c === '*') { $v *= $rhs; }
                elseif ($c === '/') {
                    if (abs($rhs) < 1e-12) { throw new \InvalidArgumentException('除数不能为零'); }
                    $v /= $rhs;
                } else {
                    if (abs($rhs) < 1e-12) { throw new \InvalidArgumentException('除数不能为零'); }
                    $v = fmod($v, $rhs);
                }
                continue;
            }
            break;
        }
        return $v;
    }

    private static function parseUnary(string $s, int &$i): float
    {
        self::skipSpace($s, $i);
        if ($i < strlen($s) && $s[$i] === '-') { $i++; return -self::parseUnary($s, $i); }
        if ($i < strlen($s) && $s[$i] === '+') { $i++; return self::parseUnary($s, $i); }
        return self::parsePower($s, $i);
    }

    private static function parsePower(string $s, int &$i): float
    {
        $base = self::parseAtom($s, $i);
        self::skipSpace($s, $i);
        if ($i < strlen($s) && $s[$i] === '^') {
            $i++;
            return $base ** self::parseUnary($s, $i);
        }
        return $base;
    }

    private static function parseAtom(string $s, int &$i): float
    {
        self::skipSpace($s, $i);
        if ($i >= strlen($s)) { throw new \InvalidArgumentException('表达式不完整'); }
        if ($s[$i] === '(') {
            $i++;
            $v = self::parseExpr($s, $i);
            self::skipSpace($s, $i);
            if ($i >= strlen($s) || $s[$i] !== ')') { throw new \InvalidArgumentException('括号不匹配'); }
            $i++;
            return $v;
        }
        if (preg_match('/\G[0-9]+(?:\.[0-9]+)?/', $s, $m, 0, $i)) {
            $i += strlen($m[0]);
            return (float)$m[0];
        }
        throw new \InvalidArgumentException('表达式含非法字符');
    }
}
