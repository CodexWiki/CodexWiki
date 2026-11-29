<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('CODEX_ROOT', dirname(__DIR__));
$base = require CODEX_ROOT . '/Languages/packs/zh-hans.php';
$en = require CODEX_ROOT . '/Languages/packs/en.php';
if (!is_array($base) || !is_array($en)) { fwrite(STDERR, "base packs missing\n"); exit(1); }
$zhLangs = ['zh-hans','zh-hant','zh-hk','zh-tw','hak','yue','nan','wuu','bo','za'];
$files = glob(CODEX_ROOT . '/Languages/packs/*.php') ?: [];
$filled = 0; $langs = 0; $bad = [];
foreach ($files as $file) {
    $lang = basename($file, '.php');
    $pack = include $file;
    if (!is_array($pack)) { $bad[] = $lang; continue; }
    $fallback = in_array($lang, $zhLangs, true) ? $base : $en;
    $changed = false;
    foreach ($base as $k => $v) {
        if (!array_key_exists($k, $pack) || (string)$pack[$k] === '') {
            $pack[$k] = $fallback[$k] ?? $v;
            $filled++; $changed = true;
        }
    }
    if ($changed) {
        $out = "<?php\n// CodexWiki language pack: {$lang}\nreturn " . var_export($pack, true) . ";\n";
        file_put_contents($file, $out, LOCK_EX);
        $langs++;
    }
}
echo "filled={$filled} languages={$langs} bad=" . implode(',', $bad) . "\n";
