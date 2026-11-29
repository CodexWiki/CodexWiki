<?php
declare(strict_types=1);

class PageTrail
{
    public static function onBeforeRender(string &$html, ExtOutputContext $out): void
    {
        $title = trim($out->getTitle());
        $home = function_exists('t') ? t('home', '首页') : ExtensionEngine::message('trail.home', '首页');
        // 首页内部标题是 Home，非中文界面显示名是本地化首页名，两种都不能再生成面包屑。
        if ($title === '' || $title === '首页' || $title === 'Home' || $title === $home || strpos($html, 'cw-trail') !== false) { return; }

        $ns = '';
        $pos = strrpos($title, '/');
        if ($pos !== false && $pos > 0) {
            $ns = substr($title, 0, $pos);
        }

        $items = ['<a href="' . h(linkTo('home')) . '">' . h($home) . '</a>'];
        if ($ns !== '') { $items[] = '<span class="cw-trail-ns">' . h($ns) . '</span>'; }
        $items[] = '<span class="cw-trail-cur">' . h($title) . '</span>';

        $html = '<nav class="cw-trail" aria-label="' . h($home) . '">'
            . implode('<span class="cw-trail-sep">/</span>', $items)
            . '</nav>' . "\n" . $html;
    }
}
