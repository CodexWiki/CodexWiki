<?php
declare(strict_types=1);

function prefsDefaults(): array
{
    return [
        'realname'   => '',
        'nickname'   => '',
        'bio'        => '',
        'language'   => 'zh-hans',

        'theme'      => !empty($GLOBALS['cfg']['darkmode_default']) ? 'dark' : 'light',
        'width'      => 'standard',
        'fontsize'   => 'normal',
        'thumbsize'  => 220,
        
        'font'       => 'noto-serif-sc',
        'editor'     => 'toolbar',
        'watchauto'  => 0,
        'edithelp'   => 1,
        'rcdays'     => 7,
        'rclimit'    => 50,
        'rchidemion' => 0,
        'searchlimit'=> 20,
        'searchhl'   => 1,
        'datefmt'    => 'ymd',

        
        'hw_policy'  => 'inherit',
    ];
}

function prefsFile(string $user): string
{
    return CODEX_ROOT . '/Data/Users/UserSettings/' . sha1($user) . '.json';
}

function prefsLoad(string $user): array
{
    $defaults = prefsDefaults();
    if ($user === '') return $defaults;
    $file = prefsFile($user);
    if (!cwJsonStoreExists($file)) return $defaults;
    $raw = cwReadJson($file);
    if (!is_array($raw)) return $defaults;
    return array_merge($defaults, array_intersect_key($raw, $defaults));
}

function prefsSave(string $user, array $in): array
{
    $defaults = prefsDefaults();
    $clean = $defaults;

    $clean['realname'] = mb_substr(trim((string)($in['realname'] ?? '')), 0, 60);
    $clean['nickname'] = mb_substr(trim((string)($in['nickname'] ?? '')), 0, 60);
    $clean['bio']      = mb_substr(trim((string)($in['bio'] ?? '')), 0, 1200);

    $langIn  = (string)($in['language'] ?? '');
    $langMap = ['Chinese' => 'zh-hans', 'English' => 'en', 'Hak' => 'hak'];
    if (isset($langMap[$langIn])) { $langIn = $langMap[$langIn]; }
    $clean['language'] = isset($GLOBALS['langs'][$langIn]) ? $langIn : $defaults['language'];

    
    $fontIn = (string)($in['font'] ?? '');
    if (function_exists('cwFontCatalog')) {
        $clean['font'] = isset(cwFontCatalog()[$fontIn]) ? $fontIn : $defaults['font'];
    }

    $enums = [
        'theme'     => ['light', 'dark', 'auto'],
        'width'     => ['narrow', 'standard', 'wide'],
        'fontsize'  => ['small', 'normal', 'large'],
        'editor'    => ['wikitext', 'toolbar'],
        'datefmt'   => ['ymd', 'cn'],
        'hw_policy' => ['inherit', 'on', 'off'],
    ];
    foreach ($enums as $k => $allowed) {
        $v = (string)($in[$k] ?? '');
        $clean[$k] = in_array($v, $allowed, true) ? $v : $defaults[$k];
    }

    $clean['thumbsize']   = max(80, min(600, (int)($in['thumbsize'] ?? $defaults['thumbsize'])));
    $clean['rcdays']      = max(1, min(90, (int)($in['rcdays'] ?? $defaults['rcdays'])));
    $clean['rclimit']     = max(5, min(500, (int)($in['rclimit'] ?? $defaults['rclimit'])));
    $clean['searchlimit'] = max(5, min(200, (int)($in['searchlimit'] ?? $defaults['searchlimit'])));

    foreach (['watchauto', 'edithelp', 'rchidemion', 'searchhl'] as $k) {
        $clean[$k] = !empty($in[$k]) ? 1 : 0;
    }

    $dir = CODEX_ROOT . '/Data/Users/UserSettings';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    cwSaveJson(prefsFile($user), $clean);

    return $clean;
}

function prefsWidthPx(string $width): string
{
    return ['narrow' => '864px', 'standard' => '960px', 'wide' => '100%'][$width] ?? '960px';
}

function prefsFontPx(string $size): string
{
    return ['small' => '16px', 'normal' => '17px', 'large' => '19px'][$size] ?? '17px';
}
