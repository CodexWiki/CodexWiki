<?php
declare(strict_types=1);


header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$name = trim((string)($GLOBALS['cfg']['site_name'] ?? 'CodexWiki')) ?: 'CodexWiki';
$lang = (string)($GLOBALS['langCode'] ?? 'zh-hans');
$dir  = (string)($GLOBALS['langDir'] ?? 'ltr');

$out = [
    'id'               => './',
    'name'             => $name,
    'short_name'       => mb_substr($name, 0, 12, 'UTF-8'),
    'description'      => $name . ' · ' . t('manifest_description', 'Self-built PHP wiki engine'),
    'start_url'        => './',
    'scope'            => './',
    'display'          => 'standalone',
    'display_override' => ['standalone', 'minimal-ui'],
    'background_color' => '#ffffff',
    'theme_color'      => '#101418',
    'lang'             => $lang,
    'dir'              => $dir,
    'orientation'      => 'any',
    'icons'            => [[
        'src'     => 'resources/favicon.svg',
        'sizes'   => 'any',
        'type'    => 'image/svg+xml',
        'purpose' => 'any',
    ]],
];

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
