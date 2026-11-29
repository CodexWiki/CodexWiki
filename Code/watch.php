<?php
function watchFile(string $user): string
{
    return CODEX_ROOT . '/Data/Watchlist/' . str_replace('/', '_', $user) . '.json';
}

function watchList(string $user): array
{
    if ($user === '') return [];
    $f = watchFile($user);
    if (!cwJsonStoreExists($f)) return [];
    $d = cwReadJson($f);
    $p = is_array($d['pages'] ?? null) ? $d['pages'] : [];
    return array_values(array_filter(array_map('strval', $p), fn($v) => $v !== ''));
}

function isWatched(string $user, string $page): bool
{
    return in_array($page, watchList($user), true);
}

function watchSave(string $user, array $pages): bool
{
    $dir = CODEX_ROOT . '/Data/Watchlist';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $pages = array_values(array_unique($pages));
    return cwSaveJson(watchFile($user), ['pages' => $pages]);
}

function watchMeta(string $page): array
{
    
    
    $slug = basename(codexPagePath($page), '.g');
    $hist = CODEX_ROOT . '/Data/Revisions/history/' . $slug;
    $files = glob($hist . '.*.g') ?: [];
    $rev = 0;
    $author = '';
    $summary = '';
    foreach ($files as $f) {
        if (preg_match('/\.(\d+)\.g$/', $f, $m) && (int)$m[1] > $rev) {
            $rev = (int)$m[1];
            $metaF = $hist . '.' . $rev . '.meta.json';
            if (is_file($metaF)) {
                $meta = cwMetaReadFile($metaF);
                $author = (string)($meta['author'] ?? '');
                $summary = (string)($meta['summary'] ?? '');
            }
        }
    }
    if ($rev === 0) {
        $cur = codexPagePath($page);
        if (is_file($cur)) {
            $rev = (int)filemtime($cur);
        }
    }
    return ['rev' => $rev, 'author' => $author, 'summary' => $summary];
}
