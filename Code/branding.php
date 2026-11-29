<?php
function brandSlotDefs(): array
{
    return [
        'logo'         => ['站点图标', '页头左上角的圆形图标，同时作为默认 favicon', '48×48（正方形，透明背景）'],
        'wordmark'     => ['文字标识', '页头 "CodexWiki" 文字整条；可放图片，未放图片时显示 wordmark_text 或站点名', '约 200×40（横向，留白透明）'],
        'favicon'      => ['浏览器图标', '标签页、书签栏里的图标', '32×32 或 64×64'],
        'a2' => ['制作方徽章', '页脚版权栏第二个徽章；放置后替代默认小组标识', '约 200×40（横向，透明）'],
        'a3' => ['页脚徽章', '右下角 "Powered by CodexWiki" 徽章', '约 172×22'],
        'footer-text'  => ['页脚版权文字', '页脚整条版权说明；放置后替代文字排版', '约 720×24（单行）'],
        'og'           => ['分享图', '预留：社交分享预览图（PNG 优先）', '1200×630'],
    ];
}

function brandExts(): array
{
    // PNG/WebP 优先：放置自定义位图时，自动覆盖随包自带的 SVG 默认图。
    return ['png', 'webp', 'svg'];
}

function brandFile(string $slot): ?array
{
    $defs = brandSlotDefs();
    if (!isset($defs[$slot])) {
        return null;
    }

    $roots = [
        ['dir' => CODEX_ROOT . '/resources', 'url' => 'resources', 'custom' => true],
    ];

    foreach ($roots as $root) {
        foreach (brandExts() as $ext) {
            $path = $root['dir'] . '/' . $slot . '.' . $ext;
            if (is_file($path)) {
                return [
                    'slot'   => $slot,
                    'name'   => $defs[$slot][0],
                    'path'   => $path,
                    'url'    => $root['url'] . '/' . $slot . '.' . $ext,
                    'file'   => $slot . '.' . $ext,
                    'custom' => $root['custom'],
                    'ext'    => $ext,
                    'size'   => (int)@filesize($path),
                    'mtime'  => (int)@filemtime($path),
                ];
            }
        }
    }
    return null;
}

function hasBrand(string $slot): bool
{
    return brandFile($slot) !== null;
}

function isBrandCustom(string $slot): bool
{
    $f = brandFile($slot);
    return $f !== null && $f['custom'];
}

function brandImg(string $slot, string $class = '', string $alt = '', string $style = ''): string
{
    $f = brandFile($slot);
    if ($f === null) {
        return '';
    }
    $attrs = ' src="' . h($f['url']) . '?v=' . $f['mtime'] . '"';
    if ($class !== '') { $attrs .= ' class="' . h($class) . '"'; }
    if ($alt !== '')   { $attrs .= ' alt="' . h($alt) . '"'; }
    if ($style !== '') { $attrs .= ' style="' . h($style) . '"'; }
    return '<img' . $attrs . '>';
}

function brandRoots(): array
{
    return [
        'resources' => CODEX_ROOT . '/resources',
    ];
}
