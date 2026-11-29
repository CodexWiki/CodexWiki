<?php
declare(strict_types=1);


function cwMigrateLayout(): void
{
    if (!defined('CODEX_ROOT')) { return; }

    $top = [
        'File'   => 'Data',
        'Ext'    => 'Extensions',
        'Hook'   => 'Hooks',
        'Lang'   => 'Languages',
        'Skin'   => 'Skins',
        'Driver' => 'Drivers',
    ];
    foreach ($top as $old => $new) {
        $o = CODEX_ROOT . '/' . $old;
        $n = CODEX_ROOT . '/' . $new;
        if (!is_dir($o) || is_link($o)) { continue; }
        if (is_dir($n)) {
            
            cwMergeDir($o, $n);
            @rmdir($o);
        } else {
            @rename($o, $n);
        }
    }

    $inner = [
        'cache'    => 'Cache',
        'Cache'    => 'Cache',
        'rev'      => 'Revisions',
        'Wikidata' => 'Index',
        'Userdata' => 'Users',
        'image'    => 'Images',
        'protect'  => 'Protection',
        'watch'    => 'Watchlist',
        'backup'   => 'Backups',
        'log'      => 'Logs',
    ];
    foreach ($inner as $old => $new) {
        $o = CODEX_ROOT . '/Data/' . $old;
        $n = CODEX_ROOT . '/Data/' . $new;
        if (!is_dir($o) || $old === $new) { continue; }
        if (!is_dir($n)) { @rename($o, $n); continue; }
        cwMergeDir($o, $n);
        @rmdir($o);
    }
}


function cwMergeDir(string $from, string $to, int $depth = 0): void
{
    if ($depth > 6 || !is_dir($from)) { return; }
    if (!is_dir($to)) { @mkdir($to, 0755, true); }
    foreach (scandir($from) ?: [] as $e) {
        if ($e === '.' || $e === '..') { continue; }
        $src = $from . '/' . $e;
        $dst = $to . '/' . $e;
        if (is_dir($src) && !is_link($src)) {
            cwMergeDir($src, $dst, $depth + 1);
        } elseif (!file_exists($dst)) {
            @rename($src, $dst) || @copy($src, $dst);
        }
    }
}
