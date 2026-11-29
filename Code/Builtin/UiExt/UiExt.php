<?php
class UiExt
{

    public static function tagTabs(array $a): string
    {
        $content = (string)($a['content'] ?? '');
        if (!preg_match_all('/<tab(?:\s+label="([^"]*)")?\s*>(.*?)<\/tab>/su', $content, $m, PREG_SET_ORDER)) {
            return '<span class="cw-muted">tabs：没有找到 &lt;tab&gt; 子项</span>';
        }

        $tabs = array_slice($m, 0, 8);
        static $seq = 0;
        $seq++;
        $group = 'cwtabs' . $seq . '_' . substr(md5($content), 0, 6);

        $html  = '<div class="cw-tabs" data-group="' . $group . '">';
        $html .= '<div class="cw-tabs-bar">';
        foreach ($tabs as $i => $t) {
            $label = trim((string)$t[1]);
            if ($label === '') { $label = '标签 ' . ($i + 1); }
            $html .= '<span role="button" tabindex="0" class="cw-tab-btn' . ($i === 0 ? ' is-on' : '') . '"'
                . ' data-target="' . $group . '-' . $i . '"'
                . ' aria-controls="' . $group . '-' . $i . '">' . $label . '</span>';
        }
        $html .= '</div>';

        foreach ($tabs as $i => $t) {
            $html .= '<div id="' . $group . '-' . $i . '" class="cw-tab-panel"'
                . ' style="display:' . ($i === 0 ? 'block' : 'none') . '">'
                . trim((string)$t[2]) . '</div>';
        }
        return $html . '</div>';
    }

    public static function tagStat(array $a): string
    {
        $value = (string)($a['value'] ?? '');
        $label = (string)($a['label'] ?? '');
        $note  = (string)($a['note'] ?? '');

        $html = '<div class="cw-stat">';
        $html .= '<div class="cw-stat-v cw-num">' . $value . '</div>';
        if ($label !== '') { $html .= '<div class="cw-stat-l">' . $label . '</div>'; }
        if ($note !== '')  { $html .= '<div class="cw-stat-n">' . $note . '</div>'; }
        return $html . '</div>';
    }

    public static function tagStatGroup(array $a): string
    {
        $content = (string)($a['content'] ?? '');

        if (preg_match_all('/<stat\s+([^>]*?)\/>/su', $content, $m, PREG_SET_ORDER)) {
            $html = '<div class="cw-stat-row">';
            foreach (array_slice($m, 0, 6) as $row) {
                $attrs = [];
                if (preg_match_all('/(value|label|note)="([^"]*)"/u', $row[1], $am, PREG_SET_ORDER)) {
                    foreach ($am as $kv) { $attrs[$kv[1]] = $kv[2]; }
                }
                $html .= self::tagStat($attrs);
            }
            return $html . '</div>';
        }

        return '<div class="cw-stat-row">' . trim($content) . '</div>';
    }

    public static function tagRating(array $a): string
    {
        $val = (float)($a['value'] ?? 0);
        $max = (int)($a['max'] ?? 5);
        if ($max <= 0) { $max = 5; }
        if ($max > 10) { $max = 10; }
        $val = max(0, min($val, $max));

        $full  = (int)floor($val);
        $half  = ($val - $full) >= 0.5;
        $empty = $max - $full - ($half ? 1 : 0);

        $stars = str_repeat('★', $full) . ($half ? '⯨' : '')
               . str_repeat('☆', max(0, $empty));

        return '<span class="cw-stars" title="' . $val . ' / ' . $max . '">' . $stars . '</span>'
             . '<span class="cw-muted cw-num" style="margin-left:6px">' . $val . ' / ' . $max . '</span>';
    }

    public static function tagQuoteCard(array $a): string
    {
        $content = trim((string)($a['content'] ?? ''));
        $author  = (string)($a['author'] ?? '');
        $source  = (string)($a['source'] ?? '');

        $html = '<blockquote class="cw-quote">';
        $html .= '<div class="cw-quote-body">' . $content . '</div>';
        if ($author !== '' || $source !== '') {
            $html .= '<div class="cw-quote-meta">— ';
            if ($author !== '') { $html .= $author; }
            if ($source !== '') { $html .= ($author !== '' ? '，《' : '《') . $source . '》'; }
            $html .= '</div>';
        }
        return $html . '</blockquote>';
    }

    public static function tagGrid(array $a): string
    {
        $cols = (int)($a['cols'] ?? 2);
        if ($cols < 2) { $cols = 2; }
        if ($cols > 3) { $cols = 3; }

        $content = (string)($a['content'] ?? '');
        if (!preg_match_all('/<cell>(.*?)<\/cell>/su', $content, $m, PREG_SET_ORDER)) {
            return '<span class="cw-muted">grid：没有找到 &lt;cell&gt; 子项</span>';
        }

        $html = '<div class="cw-grid" style="grid-template-columns:repeat(' . $cols . ',1fr)">';
        foreach (array_slice($m, 0, 12) as $c) {
            $html .= '<div>' . trim((string)$c[1]) . '</div>';
        }
        return $html . '</div>';
    }

    public static function onRenderHtml(string &$html): void
    {
        if (strpos($html, 'cw-tab-btn') === false) { return; }
        if (strpos($html, 'function cwTabSwitch') !== false) { return; }

        $html .= <<<'JS'
<script>
(function () {
    if (window.cwTabSwitch) { return; }
    window.cwTabSwitch = function (btn) {
        var bar = btn.parentNode;
        var box = bar.parentNode;
        var buttons = bar.querySelectorAll('.cw-tab-btn');
        var panels = box.querySelectorAll('.cw-tab-panel');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].classList.toggle('is-on', buttons[i] === btn);
        }
        var target = btn.getAttribute('data-target');
        for (var j = 0; j < panels.length; j++) {
            panels[j].style.display = (panels[j].id === target) ? 'block' : 'none';
        }
    };
    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.cw-tab-btn') : null;
        if (btn) { window.cwTabSwitch(btn); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') { return; }
        var btn = e.target.closest ? e.target.closest('.cw-tab-btn') : null;
        if (btn) { e.preventDefault(); window.cwTabSwitch(btn); }
    });
})();
</script>
JS;
    }
}
