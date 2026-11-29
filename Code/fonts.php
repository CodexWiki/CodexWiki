<?php
declare(strict_types=1);





function cwFontCatalog(): array
{
    $cdn = 'https://fastly.jsdelivr.net/npm/@fontsource/';

    return [
        
        'noto-serif-sc' => [
            'label'  => '思源宋体',
            'kind'   => '宋体',
            'family' => '"Noto Serif SC"',
            'css'    => $cdn . 'noto-serif-sc@5.1.0/index.css',
            'sri'    => 'sha384-+XCDmqBTCgh43b8pgnd7OQHJQbgz20SY6BGViFPgFpyvBnvrXLc4uemVgXOtWZdL',
            'stack'  => '"Noto Serif CJK SC", "Noto Serif SC", "Noto Serif", serif',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],
        'zcool-xiaowei' => [
            'label'  => '站酷小薇',
            'kind'   => '宋体',
            'family' => '"ZCOOL XiaoWei"',
            'css'    => $cdn . 'zcool-xiaowei@5.1.0/index.css',
            'sri'    => 'sha384-26a2eRiNgA/Pe4+qOgUY+E/OD6GYJsR18E0MPzbh965Rxw1YIEct9xuFdAD3rGeo',
            'stack'  => '"ZCOOL XiaoWei", "Noto Serif CJK SC", "Noto Serif SC", serif',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],
        'shippori-mincho' => [
            'label'  => '樱花明朝',
            'kind'   => '宋体',
            'family' => '"Shippori Mincho"',
            'css'    => $cdn . 'shippori-mincho@5.1.0/index.css',
            'sri'    => 'sha384-9q4Z79qHuZTjiuHGJbSjDnYnNxgGaUHjxt9RS/p2GqfQBFF96Mqp08fPwABGYAWw',
            'stack'  => '"Shippori Mincho", "Noto Serif CJK JP", "Noto Serif CJK SC", serif',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],

        
        'noto-sans-sc' => [
            'label'  => '思源黑体',
            'kind'   => '黑体',
            'family' => '"Noto Sans SC"',
            'css'    => $cdn . 'noto-sans-sc@5.1.0/index.css',
            'sri'    => 'sha384-IAvzS2v7NqhjHjpr2dzQGBG0USrVbdydFlCM52JqWlC1NUaY4Hlv9Y8h26gHix8t',
            'stack'  => '"Noto Sans CJK SC", "Noto Sans SC", "Droid Sans Fallback", sans-serif',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],
        'zcool-qingke-huangyou' => [
            'label'  => '站酷庆科黄油',
            'kind'   => '黑体',
            'family' => '"ZCOOL QingKe HuangYou"',
            'css'    => $cdn . 'zcool-qingke-huangyou@5.1.0/index.css',
            'sri'    => 'sha384-Vg3ct07GYEPaf+USIUgsZfNixXDJmynEj9Gww6B+DlXfgmZfzFkUgBkOS1g1KhPW',
            'stack'  => '"ZCOOL QingKe HuangYou", "Noto Sans CJK SC", "Noto Sans SC", sans-serif',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],
        'zen-maru-gothic' => [
            'label'  => '禅圆体',
            'kind'   => '黑体',
            'family' => '"Zen Maru Gothic"',
            'css'    => $cdn . 'zen-maru-gothic@5.1.0/index.css',
            'sri'    => 'sha384-LwBTej6zkgExriIJLvarpnINf2YtXW8jC7dv0hdEziJQZhbpSufRo0gnHzqySrYH',
            'stack'  => '"Zen Maru Gothic", "Noto Sans CJK JP", "Noto Sans CJK SC", sans-serif',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],

        
        'lxgw-wenkai' => [
            'label'  => '霞鹜文楷',
            'kind'   => '楷体',
            'family' => '"LXGW WenKai"',
            
            
            'css'    => 'https://fastly.jsdelivr.net/npm/lxgw-wenkai-webfont@1.7.0/lxgwwenkai-regular.css',
            'sri'    => 'sha384-usAwS4GuP3EymPRjfL7yc7ZFZZl45NeR7Lbl/krLMVINoRHVKYgQG/6WTGXNyNOH',
            'stack'  => '"LXGW WenKai", "Noto Serif CJK SC", serif',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],
        'ma-shan-zheng' => [
            'label'  => '马善政楷书',
            'kind'   => '楷体',
            'family' => '"Ma Shan Zheng"',
            'css'    => $cdn . 'ma-shan-zheng@5.1.0/index.css',
            'sri'    => 'sha384-Bm3Q52KGKxsOCPKdyVBJ7hV/iVlMzVsi1zRir8JcmMx+KGN95FgJYALYp2FYM/SA',
            'stack'  => '"Ma Shan Zheng", "LXGW WenKai", "Noto Serif CJK SC", serif',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],
        'klee-one' => [
            'label'  => '克莱楷书',
            'kind'   => '楷体',
            'family' => '"Klee One"',
            'css'    => $cdn . 'klee-one@5.1.0/index.css',
            'sri'    => 'sha384-wjJAQvTzTsJinRuC1Ve5DVv4feY1EZBT8jqK18cPkWJXTLP0rQYTRFMNMnBpfVTw',
            'stack'  => '"Klee One", "LXGW WenKai", serif',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],

        
        'long-cang' => [
            'label'  => '龙藏体',
            'kind'   => '手写',
            'family' => '"Long Cang"',
            'css'    => $cdn . 'long-cang@5.1.0/index.css',
            'sri'    => 'sha384-WoHELydJpsSQzcd0ouUp4azFtqUw8Cu2YTJeO76gZwBsxIh3tiWws7p6bOPF7plM',
            'stack'  => '"Long Cang", "LXGW WenKai", cursive',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],
        'zhi-mang-xing' => [
            'label'  => '志莽行书',
            'kind'   => '手写',
            'family' => '"Zhi Mang Xing"',
            'css'    => $cdn . 'zhi-mang-xing@5.1.0/index.css',
            'sri'    => 'sha384-xFbDBqOVFozTcvNw0kznaISnK0d+zH+CJ02Evft15ro3Kg1F02xooAx5LkCati1O',
            'stack'  => '"Zhi Mang Xing", "LXGW WenKai", cursive',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],
        'liu-jian-mao-cao' => [
            'label'  => '柳建毛草',
            'kind'   => '手写',
            'family' => '"Liu Jian Mao Cao"',
            'css'    => $cdn . 'liu-jian-mao-cao@5.1.0/index.css',
            'sri'    => 'sha384-/O+kBfvYduXVMCZDqGiTIHJkG4nOGlkSTm6lLGMBkOLn8S2NSGZ17XO2O/DDctnc',
            'stack'  => '"Liu Jian Mao Cao", "LXGW WenKai", cursive',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],
        'yuji-syuku' => [
            'label'  => '悠哉笔迹',
            'kind'   => '手写',
            'family' => '"Yuji Syuku"',
            'css'    => $cdn . 'yuji-syuku@5.1.0/index.css',
            'sri'    => 'sha384-tY6RyG2IUoQnjzSYIYq2lrDYCImIsNQhgTVnEMcCdBFRHz1vUHJhoM+9m9UTltiS',
            'stack'  => '"Yuji Syuku", "LXGW WenKai", cursive',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],
        'zcool-kuaile' => [
            'label'  => '站酷快乐体',
            'kind'   => '卡通',
            'family' => '"ZCOOL KuaiLe"',
            'css'    => $cdn . 'zcool-kuaile@5.1.0/index.css',
            'sri'    => 'sha384-DWlhDciZxPrDIfIap8yNp3d6sYALbTQLqHEeyz/cX1Ujhjxsrsm+5Dz9FKiG8r7L',
            'stack'  => '"ZCOOL KuaiLe", "Noto Sans CJK SC", "Noto Sans SC", sans-serif',
            'note'   => 'The quick brown fox jumps over the lazy dog.',
        ],

        
        'bios-vga' => [
            'label'  => 'BIOS VGA 点阵',
            'kind'   => '点阵',
            'family' => '"Web IBM VGA 8x16"',
            
            
            'css'    => 'https://fastly.jsdelivr.net/npm/@monowind/themes@0.3.5/fonts/vga-font.css',
            
            'css_extra' => [
                'https://fastly.jsdelivr.net/npm/@vp-tw/cjk-web-fonts-fusion-pixel-font@0.0.1/dist/12px/proportional/zh_hans/Fusion-Pixel-12px-Proportional-Simplified-Chinese.css',
            ],
            'sri'    => '',
            'stack'  => '"Web IBM VGA 8x16", "Fusion Pixel 12px Proportional Simplified Chinese", "Noto Sans SC", monospace',
            'note'   => 'ABC 0123 · BIOS 点阵中文',
        ],
    ];
}


function cwFontDefault(): string
{
    return 'noto-serif-sc';
}


function cwFontGet(string $key): array
{
    $all = cwFontCatalog();
    if (!isset($all[$key])) { $key = cwFontDefault(); }
    $f = $all[$key];
    $f['key'] = $key;
    return $f;
}


function cwFontCurrent(): string
{
    $u = (string)($_SESSION['user'] ?? '');
    if ($u === '' || !function_exists('prefsLoad')) { return cwFontDefault(); }
    $p = prefsLoad($u);
    $k = (string)($p['font'] ?? cwFontDefault());
    return isset(cwFontCatalog()[$k]) ? $k : cwFontDefault();
}


function cwFontCss(string $key = ''): string
{
    $k = $key !== '' ? $key : cwFontCurrent();
    $f = cwFontGet($k);
    $fam = $f['stack'];

    
    
    $sriAttr = ' crossorigin="anonymous" referrerpolicy="no-referrer"';
    $cssUrls = array_merge([(string)$f['css']], array_map('strval', (array)($f['css_extra'] ?? [])));
    $out = '';
    foreach ($cssUrls as $cssUrl) {
        if ($cssUrl === '') { continue; }
        $out .= '<link rel="stylesheet" media="print" onload="this.media=\'all\';this.onload=null" href="'
            . htmlspecialchars($cssUrl, ENT_QUOTES) . '"' . $sriAttr . '>' . "\n"
            . '<noscript><link rel="stylesheet" href="' . htmlspecialchars($cssUrl, ENT_QUOTES) . '"' . $sriAttr . '></noscript>' . "\n";
    }
    $out .= '<style>'
        . ':root{--cw-font-body:' . $fam . ';--cw-font-head:' . $fam . ';}'
        . '</style>' . "\n";

    
    
    if ((string)($_SESSION['user'] ?? '') === '') {
        $map = [];
        foreach (cwFontCatalog() as $k => $v) {
            $map[$k] = [
                'css' => $v['css'],
                'css_extra' => array_values((array)($v['css_extra'] ?? [])),
                'stack' => $v['stack'],
                'sri' => (string)($v['sri'] ?? ''),
            ];
        }
        $out .= '<script>(function(){window.CW_FONTS='
            . json_encode($map, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            . ';try{var k=localStorage.getItem("codexwiki_font");'
            . 'if(!k||!window.CW_FONTS[k])return;var f=window.CW_FONTS[k];'
            . 'var urls=[f.css].concat(f.css_extra||[]);'
            . 'urls.forEach(function(href){var l=document.createElement("link");l.rel="stylesheet";l.href=href;document.head.appendChild(l);});'
            . 'document.documentElement.style.setProperty("--cw-font-body",f.stack);'
            . 'document.documentElement.style.setProperty("--cw-font-head",f.stack);'
            . '}catch(e){}})();</script>' . "\n";
    }

    return $out;
}
