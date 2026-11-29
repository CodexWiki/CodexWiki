<?php
declare(strict_types=1);

class AutoToc
{
    private const MIN_HEADINGS = 3;

    public static function onBeforeRender(string &$html, ExtOutputContext $out): void
    {
        if (trim($out->getTitle()) === '') { return; }
        if (strpos($html, 'cw-toc-smart') !== false) { return; }

        $items = [];
        $firstPos = null;
        $seq = 0;

        $html = preg_replace_callback('/<h([23])([^>]*)>(.*?)<\/h\1>/su', function (array $m) use (&$items, &$firstPos, &$seq): string {
            $tag = $m[1];
            $attrs = $m[2];
            $label = trim(strip_tags($m[3]));
            if ($label === '') { return $m[0]; }

            if (preg_match('/\sid="([^"]+)"/u', $attrs, $im)) {
                $id = $im[1];
            } else {
                $seq++;
                $id = 'cw-sec-' . $seq;
                $attrs .= ' id="' . $id . '"';
            }
            $items[] = ['level' => (int)$tag, 'id' => $id, 'label' => $label];
            return '<h' . $tag . $attrs . '>' . $m[3] . '</h' . $tag . '>';
        }, $html) ?? $html;

        if (count($items) < self::MIN_HEADINGS) { return; }

        $nav = '<nav class="cw-toc-smart"><div class="cw-toc-smart-title">'
            . h(ExtensionEngine::message('toc.title', '目录')) . '</div><ol>';
        foreach ($items as $it) {
            $nav .= '<li class="cw-toc-lv' . $it['level'] . '"><a href="#' . h($it['id']) . '">' . h($it['label']) . '</a></li>';
        }
        $nav .= '</ol></nav>';

        $firstPos = strpos($html, '<h2');
        if ($firstPos === false) { $firstPos = strpos($html, '<h3'); }
        if ($firstPos === false) { $html = $nav . "\n" . $html; return; }
        // 标题常被解析器包在 <div class="mw-heading">（flex 行）里；目录必须插在这个
        // 包裹层之前，否则会变成「目录在左、标题在右」并被挤成窄列换行。
        $wrapPos = strrpos(substr($html, 0, $firstPos), '<div class="mw-heading"');
        if ($wrapPos !== false) { $firstPos = $wrapPos; }
        $html = substr($html, 0, $firstPos) . $nav . "\n" . substr($html, $firstPos);
    }
}
