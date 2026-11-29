<?php
declare(strict_types=1);

class CodexAdvancedSyntax
{
    public const VERSION = '1.0-LTS';

    private static function reset(): void
    {
        $GLOBALS['cwAst'] = [
            'html'    => [],
            'sources' => [],
            'notes'   => [],
        ];
    }

    private static function token(string $html): string
    {
        $i = count($GLOBALS['cwAst']['html']);
        $t = 'CWASTBLOCK' . $i . 'X';
        $GLOBALS['cwAst']['html'][$t] = $html;
        return $t;
    }

    public static function register($hooks): void
    {
        $hooks->add('RenderWikiText', [self::class, 'onRenderText']);
        $hooks->add('RenderHtml',     [self::class, 'onRenderHtml']);
    }

    public static function onRenderText(string &$text): void
    {
        self::reset();

        $text = preg_replace_callback('/\{\{\s*info\s*\|(.*?)\}\}/su',  [self::class, 'parseInfo'],   $text);
        $text = preg_replace_callback('/\{\{\s*tree\s*\|(.*?)\}\}/su',  [self::class, 'parseTree'],   $text);
        $text = preg_replace_callback('/\{\{\s*source\s*\|(.*?)\}\}/su', [self::class, 'parseSource'], $text);
        $text = preg_replace_callback('/\{\{\s*ref\s*\|(.*?)\}\}/su',   [self::class, 'parseRef'],    $text);
        $text = preg_replace_callback('/\{\{\s*lang\s*\|(.*?)\}\}/su',  [self::class, 'parseLang'],   $text);
    }

    private static function parseInfo(array $m): string
    {

        $raw = trim($m[1]);
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        if (count($lines) <= 1 && substr_count($raw, '|') > 0) {
            $lines = preg_split('/\|/', $raw);
        }
        $fields = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            if (preg_match('/^([a-zA-Z0-9_\x{4e00}-\x{9fa5}]+)\s*=\s*(.*)$/u', $line, $kv)) {
                $fields[mb_strtolower($kv[1])] = trim($kv[2]);
            }
        }
        if (!$fields) { return self::token('<div class="cw-syntax-error">信息卡片格式有误：应写成 name=值</div>'); }

        $name = $fields['name'] ?? '';
        $type = $fields['type'] ?? '';
        $desc = $fields['desc'] ?? '';
        $note = $fields['note'] ?? '';
        $img  = self::resolveImage((string)($fields['img'] ?? ''));

        $html = '<aside class="cw-infobox" role="note">';
        if ($name !== '' || $type !== '') {
            $html .= '<div class="cw-infobox-head">';
            if ($name !== '') { $html .= '<div class="cw-infobox-name">' . self::e($name) . '</div>'; }
            if ($type !== '') { $html .= '<div class="cw-infobox-type">' . self::e($type) . '</div>'; }
            $html .= '</div>';
        }
        if ($img !== '') {
            $html .= '<a class="cw-infobox-img" href="' . self::e($img) . '" target="_blank" rel="noopener">'
                   . '<img src="' . self::e($img) . '" alt="' . self::e($name) . '" loading="lazy"></a>';
        }
        if ($desc !== '') {
            $html .= '<div class="cw-infobox-desc">' . self::e($desc) . '</div>';
        }

        $rows = '';
        foreach ($fields as $k => $v) {
            if (in_array($k, ['name', 'type', 'img', 'desc', 'note'], true)) { continue; }
            if ($v === '') { continue; }
            $rows .= '<tr><th>' . self::e($k) . '</th><td>' . self::e($v) . '</td></tr>';
        }
        if ($rows !== '') {
            $html .= '<table class="cw-infobox-table"><tbody>' . $rows . '</tbody></table>';
        }
        if ($note !== '') {
            $html .= '<div class="cw-infobox-note">' . self::e($note) . '</div>';
        }
        $html .= '</aside>';
        return self::token($html);
    }

    private static function resolveImage(string $v): string
    {
        $v = trim($v);
        if ($v === '') { return ''; }
        if (preg_match('#^https?://#i', $v)) {
            return filter_var($v, FILTER_VALIDATE_URL) ? $v : '';
        }
        $v = str_replace(['../', '\\', '/'], '', $v);
        if (!preg_match('/^[\x{4e00}-\x{9fa5}\w\-. ]+\.(png|jpe?g|gif|webp|svg)$/iu', $v)) { return ''; }
        if (is_file(CODEX_ROOT . '/Data/Images/thumb/' . $v)) { return 'Data/Images/thumb/' . rawurlencode($v); }
        if (is_file(CODEX_ROOT . '/Data/Images/' . $v))       { return 'Data/Images/' . rawurlencode($v); }
        return '';
    }

    private static function parseTree(array $m): string
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($m[1]));
        if (!$lines) { return self::token('<div class="cw-syntax-error">树形语法为空</div>'); }

        $rootTitle = trim(array_shift($lines));
        $rootNote  = '';
        if (preg_match('/^(.*?)\s*[｜|]\s*(.*)$/u', $rootTitle, $mm)) {
            $rootTitle = trim($mm[1]);
            $rootNote  = trim($mm[2]);
        }

        $items = [];
        foreach ($lines as $raw) {
            if (trim($raw) === '') { continue; }

            preg_match('/^([│\s]*)/u', $raw, $pre);
            $prefix = $pre[1] ?? '';
            $body   = mb_substr($raw, mb_strlen($prefix));
            $depth  = substr_count($prefix, '│') + (int)floor(substr_count($prefix, ' ') / 2) + 1;
            if (preg_match('/^[├└]?─?\s*/u', $body, $bp)) {
                $body = mb_substr($body, mb_strlen($bp[0]));
            }
            $body = ltrim($body);
            $note = '';
            if (preg_match('/^(.*?)\s*[｜|]\s*(.*)$/u', $body, $mm)) {
                $body = trim($mm[1]);
                $note = trim($mm[2]);
            }
            if ($body === '') { continue; }
            $items[] = ['depth' => max(1, $depth), 'label' => $body, 'note' => $note];
        }

        $html = '<div class="cw-tree">'
              . '<div class="cw-tree-root"><span class="cw-tree-bullet">■</span>'
              . self::e($rootTitle)
              . ($rootNote !== '' ? ' <span class="cw-tree-note">' . self::e($rootNote) . '</span>' : '')
              . '</div>';

        $stack = [];
        foreach ($items as $it) {
            while ($stack && end($stack) >= $it['depth']) {
                $html .= '</div></details>';
                array_pop($stack);
            }
            $html .= '<details class="cw-tree-node" open><summary>'
                   . '<span class="cw-tree-label">' . self::e($it['label']) . '</span>'
                   . ($it['note'] !== '' ? '<span class="cw-tree-note">' . self::e($it['note']) . '</span>' : '')
                   . '</summary><div class="cw-tree-children">';
            $stack[] = $it['depth'];
        }
        while ($stack) {
            $html .= '</div></details>';
            array_pop($stack);
        }
        $html .= '</div>';
        return self::token($html);
    }

    private static function parseSource(array $m): string
    {
        $raw = trim($m[1]);
        $parts = preg_split('/\s*[｜|]\s*/u', $raw, 2);
        $label = trim($parts[0] ?? '');
        $loc   = trim($parts[1] ?? '');
        if ($label === '') { return self::token('<span class="cw-syntax-error">[引用缺名称]</span>'); }

        $GLOBALS['cwAst']['sources'][] = ['label' => $label, 'loc' => $loc];
        $n = count($GLOBALS['cwAst']['sources']);

        $tip = self::e($label) . ($loc !== '' ? ' · ' . self::e($loc) : '');
        $html = '<sup class="cw-cite">'
              . '<a href="#cw-src-' . $n . '" id="cw-citeref-' . $n . '">[' . $n . ']</a>'
              . '<span class="cw-cite-tip">' . $tip . '</span>'
              . '</sup>';
        return self::token($html);
    }

    private static function parseRef(array $m): string
    {
        $note = trim($m[1]);
        if ($note === '') { return self::token('<span class="cw-syntax-error">[脚注为空]</span>'); }

        $GLOBALS['cwAst']['notes'][] = $note;
        $n = count($GLOBALS['cwAst']['notes']);

        $html = '<sup class="cw-fn">'
              . '<a href="#cw-note-' . $n . '" id="cw-noteref-' . $n . '">[注 ' . $n . ']</a>'
              . '<span class="cw-cite-tip">' . self::e($note) . '</span>'
              . '</sup>';
        return self::token($html);
    }

    private static function parseLang(array $m): string
    {
        $vals = [];
        foreach (preg_split('/\r\n|\r|\n/', $m[1]) as $seg) {
            foreach (preg_split('/\s*[|｜]\s*/u', trim($seg)) as $part) {
                if (preg_match('/^([a-zA-Z][a-zA-Z0-9_-]*)\s*=\s*(.*)$/u', $part, $kv)) {
                    $vals[strtolower($kv[1])] = trim($kv[2]);
                }
            }
        }
        if (!$vals) { return ''; }

        $cur = self::currentLang();
        $text = $vals[$cur] ?? '';
        if ($text === '') { $text = $vals['zh'] ?? reset($vals); }
        return $text;
    }

    private static function currentLang(): string
    {

        $code = (string)($GLOBALS['langCode'] ?? '');
        if ($code === '') {
            $legacy = $_SESSION['lang'] ?? 'Chinese';
            $code = ['Chinese' => 'zh-hans', 'Hak' => 'hak', 'English' => 'en'][$legacy] ?? 'zh-hans';
        }
        $code = strtolower(str_replace('_', '-', $code));
        if (str_starts_with($code, 'zh')) { return 'zh'; }
        if (str_starts_with($code, 'hak')) { return 'hak'; }
        if (str_starts_with($code, 'en')) { return 'en'; }
        return $code;
    }

    public static function onRenderHtml(string &$html): void
    {
        $st = $GLOBALS['cwAst'] ?? null;
        if (!is_array($st)) { return; }

        foreach (array_keys($st['html']) as $t) {
            $html = preg_replace('#<p>\s*' . preg_quote($t, '#') . '\s*</p>#u', $t, $html, 1);
        }
        if ($st['html']) {
            $html = strtr($html, $st['html']);
        }

        if (!empty($st['sources'])) {
            $list = '';
            foreach ($st['sources'] as $i => $r) {
                $n = $i + 1;
                $list .= '<li id="cw-src-' . $n . '">'
                       . self::e($r['label'])
                       . ($r['loc'] !== '' ? ' · ' . self::e($r['loc']) : '')
                       . ' <a class="cw-back" href="#cw-citeref-' . $n . '">↑</a></li>';
            }
            $html .= '<section class="cw-refsec"><div class="cw-refsec-title">引用来源</div>'
                   . '<ol class="cw-sourcelist">' . $list . '</ol></section>';
        }

        if (!empty($st['notes'])) {
            $list = '';
            foreach ($st['notes'] as $i => $note) {
                $n = $i + 1;
                $list .= '<li id="cw-note-' . $n . '">' . self::e($note)
                       . ' <a class="cw-back" href="#cw-noteref-' . $n . '">↑</a></li>';
            }
            $html .= '<section class="cw-refsec"><div class="cw-refsec-title">脚注</div>'
                   . '<ol class="cw-footnotes">' . $list . '</ol></section>';
        }

        if (!empty($st['html']) || !empty($st['sources']) || !empty($st['notes'])) {
            $html .= self::styleBlock();
        }
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function styleBlock(): string
    {
        return <<<'CSS'
<style>
/* ===== 高级语法扩展 1.0-LTS ===== */
.cw-infobox {
    float: right; width: 320px; max-width: 100%;
    margin: 0 0 16px 20px; padding: 0;
    border: 1px solid var(--border, #a2a9b1);
    border-radius: 2px;
    background: var(--bg-subtle, #f8f9fa);
    font-size: 14px; line-height: 1.6;
    color: var(--text, #202122);
}
.cw-infobox-head { padding: 10px 12px 8px; border-bottom: 1px solid var(--border-faint, #eaecf0); }
.cw-infobox-name { font-size: 16px; font-weight: 700; }
.cw-infobox-type { font-size: 12.5px; color: var(--text-muted, #72777d); margin-top: 2px; }
.cw-infobox-img { display: block; }
.cw-infobox-img img { display: block; width: 100%; height: auto; max-height: 300px; object-fit: cover; object-position: top center; }
.cw-infobox-desc { padding: 10px 12px; border-bottom: 1px solid var(--border-faint, #eaecf0); }
.cw-infobox-table { width: 100%; border-collapse: collapse; }
.cw-infobox-table th {
    width: 38%; text-align: left; vertical-align: top;
    padding: 7px 12px; font-weight: 700; font-size: 13px;
    border-top: 1px solid var(--border-faint, #eaecf0);
    background: var(--bg-hover, #eaecf0);
}
.cw-infobox-table td { padding: 7px 12px; border-top: 1px solid var(--border-faint, #eaecf0); word-break: break-word; }
.cw-infobox-note { padding: 8px 12px; font-size: 12.5px; color: var(--text-muted, #54595d); }

.cw-tree {
    margin: 14px 0; padding: 10px 14px;
    border-left: 2px solid var(--border-light, #c8ccd1);
    background: var(--bg-subtle, #f8f9fa);
    font-size: 14px;
}
.cw-tree-root { font-weight: 700; margin-bottom: 6px; }
.cw-tree-bullet { margin-right: 6px; color: var(--text-muted, #72777d); }
.cw-tree-node { margin: 2px 0 2px 14px; }
.cw-tree-node summary {
    cursor: pointer; list-style: none;
    padding: 3px 4px; border-radius: 2px;
    display: flex; align-items: baseline; gap: 8px; flex-wrap: wrap;
}
.cw-tree-node summary::-webkit-details-marker { display: none; }
.cw-tree-node summary::before { content: "▸"; color: var(--text-muted, #72777d); }
.cw-tree-node[open] summary::before { content: "▾"; }
.cw-tree-node summary:hover { background: var(--bg-hover, #eaecf0); }
.cw-tree-label { font-weight: 500; }
.cw-tree-note { font-size: 12px; color: var(--text-muted, #72777d); }
.cw-tree-children { margin-left: 16px; }

.cw-cite, .cw-fn { font-size: 12px; line-height: 1; vertical-align: super; }
.cw-cite a, .cw-fn a { color: var(--link, #3366cc); text-decoration: none; padding: 0 1px; }
.cw-cite-tip {
    display: none; position: absolute; z-index: 60;
    transform: translate(-50%, 6px);
    max-width: 260px; width: max-content;
    padding: 6px 9px; font-size: 12px; line-height: 1.5;
    background: var(--bg, #fff); color: var(--text, #202122);
    border: 1px solid var(--border, #a2a9b1); border-radius: 2px;
    box-shadow: none; white-space: normal;
}
.cw-cite { position: relative; display: inline-block; }
.cw-cite:hover .cw-cite-tip, .cw-fn:hover .cw-cite-tip { display: block; }

.cw-refsec { clear: both; margin: 22px 0 0; font-size: 13.5px; }
.cw-refsec-title { font-weight: 700; font-size: 14px; margin-bottom: 6px;
    padding-bottom: 4px; border-bottom: 1px solid var(--border-faint, #eaecf0); }
.cw-sourcelist, .cw-footnotes { margin: 0; padding-left: 22px; }
.cw-sourcelist li, .cw-footnotes li { margin: 3px 0; }
.cw-back { font-size: 12px; text-decoration: none; }
.cw-sourcelist li, .cw-footnotes li { list-style: decimal; }

.cw-syntax-error { color: #d73333; font-size: 12.5px; }

@media (max-width: 760px) {
    .cw-infobox { float: none; width: 100%; margin: 12px 0 16px; }
    .cw-infobox-table th { width: 34%; }
    .cw-tree { font-size: 15px; }
    .cw-cite-tip { max-width: 70vw; transform: none; left: 0; }
}
</style>
CSS;
    }
}

if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
    CodexAdvancedSyntax::register($GLOBALS['hooks']);
}
