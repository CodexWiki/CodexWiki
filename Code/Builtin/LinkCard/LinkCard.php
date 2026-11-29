<?php
declare(strict_types=1);

class LinkCard
{
    public static function init(ExtParserContext $parser): void
    {
        $parser->registerTag('linkcard', [self::class, 'tagCard']);
    }

    public static function tagCard(string $input, array $args, ExtParserContext $parser, ExtFrame $frame): string
    {
        $url = trim((string)($args['url'] ?? ''));
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host'])) {
            return '<span class="cw-linkcard-error">链接卡片：只支持 http/https 地址</span>';
        }

        $title = trim((string)($args['title'] ?? ''));
        if ($title === '') { $title = (string)$parts['host']; }
        $desc = trim(strip_tags($input));
        $site = (string)$parts['host'];

        $html = '<a class="cw-linkcard" href="' . h($url) . '" target="_blank" rel="noopener noreferrer nofollow">'
            . '<span class="cw-linkcard-site">' . h($site) . '</span>'
            . '<span class="cw-linkcard-title">' . h($title) . '</span>';
        if ($desc !== '') {
            $html .= '<span class="cw-linkcard-desc">' . h($desc) . '</span>';
        }
        return $html . '</a>';
    }
}
