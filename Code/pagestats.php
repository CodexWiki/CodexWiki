<?php
declare(strict_types=1);

function cwStatsPageDir(): string
{
    return CODEX_ROOT . '/Data/Revisions/Wikiword';
}

function cwStatsHistDir(): string
{
    return CODEX_ROOT . '/Data/Revisions/history';
}

function cwStatsImageDir(): string
{
    return CODEX_ROOT . '/Data/Images';
}

function cwStatsOverview($driver): array
{
    $pageCount = $driver->countPages();

    $nsCount = [];
    $offset = 0;
    do {
        $chunk = $driver->listPagesChunk($offset, 500);
        $n = count($chunk);
        foreach ($chunk as $p) {
            $t = (string)$p['title'];
            $ns = (strpos($t, ':') !== false) ? mb_substr($t, 0, mb_strpos($t, ':'), 'UTF-8') : '（主）';
            $nsCount[$ns] = ($nsCount[$ns] ?? 0) + 1;
        }
        $offset += $n;
    } while ($n > 0);
    arsort($nsCount);

    $edits = cwRevisionCount();

    $images = 0;
    $imageBytes = 0;
    foreach (glob(cwStatsImageDir() . '/*') ?: [] as $f) {
        if (is_file($f)) { $images++; $imageBytes += (int)filesize($f); }
    }

    $chars = 0;
    $longest = ['title' => '', 'chars' => 0];
    $newest = ['title' => '', 'time' => 0];
    $offset = 0;
    do {
        $chunk = $driver->listPagesChunk($offset, 500);
        $n = count($chunk);
        foreach ($chunk as $p) {
            $t = (string)$p['title'];
            $c = $driver->readPage($t);
            $cnt = cwTextWordCount($c);
            $chars += $cnt;
            if ($cnt > $longest['chars']) { $longest = ['title' => $t, 'chars' => $cnt]; }
            if ((int)$p['time'] > $newest['time']) { $newest = ['title' => $t, 'time' => (int)$p['time']]; }
        }
        $offset += $n;
    } while ($n > 0);

    $usersFile = CODEX_ROOT . '/Data/Users/users.json';
    $users = cwReadJson($usersFile);

    return [
        'pages'       => $pageCount,
        'edits'       => $edits,
        'images'      => $images,
        'imageBytes'  => $imageBytes,
        'chars'       => $chars,
        'users'       => count($users),
        'namespaces'  => $nsCount,
        'longest'     => $longest,
        'newest'      => $newest,
        'byteswap'    => round($chars / max(1, $pageCount), 0),
    ];
}

function cwStatsTopEditors($driver, int $days = 30): array
{
    $since = time() - $days * 86400;
    $byUser = [];
    foreach (glob(cwStatsHistDir() . '/*.meta.json') ?: [] as $f) {
        if (filemtime($f) < $since) { continue; }
        $meta = cwMetaReadFile($f);
        $u = (string)($meta['author'] ?? '');
        if ($u === '') { $u = '（匿名）'; }
        if (!isset($byUser[$u])) { $byUser[$u] = ['user' => $u, 'edits' => 0, 'chars' => 0]; }
        $byUser[$u]['edits']++;
        $byUser[$u]['chars'] += (int)($meta['chars'] ?? 0);
    }
    $list = array_values($byUser);
    usort($list, fn($a, $b) => $b['edits'] <=> $a['edits']);
    return array_slice($list, 0, 20);
}

function cwStatsDailyEdits(int $days = 30): array
{
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $out[date('m-d', strtotime("-{$i} day"))] = 0;
    }
    $since = strtotime('-' . $days . ' days midnight');
    foreach (glob(cwStatsHistDir() . '/*.g') ?: [] as $f) {
        $mtime = (int)filemtime($f);
        if ($mtime < $since) { continue; }
        $k = date('m-d', $mtime);
        if (isset($out[$k])) { $out[$k]++; }
    }
    return $out;
}

function cwStatsCategories($driver): array
{
    $catDir = CODEX_ROOT . '/Data/Index/category';
    $out = [];
    if (!is_dir($catDir)) { return $out; }
    foreach (glob($catDir . '/*.json') ?: [] as $f) {
        $name = basename($f, '.json');
        $list = json_decode((string)@file_get_contents($f), true) ?: [];
        $out[$name] = is_array($list) ? count($list) : 0;
    }
    arsort($out);
    return $out;
}

function cwStatsAsciiChart(array $data, int $width = 40): string
{
    if (!$data) { return ''; }
    $max = max(array_map('intval', array_values($data)) ?: [1]);
    if ($max <= 0) { $max = 1; }
    $lines = [];
    $labelW = 0;
    foreach ($data as $k => $v) { $labelW = max($labelW, mb_strlen((string)$k, 'UTF-8')); }
    foreach ($data as $k => $v) {
        $n = (int)$v;
        $bar = str_repeat('#', (int)round(($n / $max) * $width));
        $lines[] = str_pad((string)$k, $labelW, ' ', STR_PAD_RIGHT) . ' │ ' . $bar . ' ' . $n;
    }
    return implode("\n", $lines);
}

function cwRelatedPages(string $title, int $limit = 8): array
{
    $title = trim($title);
    if ($title === '') { return []; }

    $src = (string)$GLOBALS['driver']->readPage($title);
    if ($src === '') { return []; }

    $cats = [];
    if (preg_match_all('/\[\[(?:Category|分类):([^\|\]]+)/u', $src, $m)) {
        foreach ($m[1] as $c) { $cats[trim($c)] = true; }
    }
    $outgoing = [];
    if (preg_match_all('/\[\[([^\|\]:]+)(?:\|[^\]]*)?\]\]/u', $src, $m)) {
        foreach ($m[1] as $l) {
            $l = trim($l);
            if ($l !== '' && $l !== $title && stripos($l, 'Category:') === false) { $outgoing[$l] = true; }
        }
    }

    $score = [];
    foreach (cwPageTitles() as $t) {
        if ($t === $title) { continue; }
        $s = (string)$GLOBALS['driver']->readPage($t);
        if ($s === '') { continue; }

        $n = 0;
        $back = false;
        if (preg_match_all('/\[\[([^\|\]:]+)(?:\|[^\]]*)?\]\]/u', $s, $mm)) {
            foreach ($mm[1] as $l) {
                $l = trim($l);
                if (isset($outgoing[$l])) { $n++; }
                if ($l === $title) { $back = true; }
            }
        }
        if ($back) { $n += 3; }
        if ($cats !== []) {
            if (preg_match_all('/\[\[(?:Category|分类):([^\|\]]+)/u', $s, $cm)) {
                foreach ($cm[1] as $c) { if (isset($cats[trim($c)])) { $n += 2; } }
            }
        }
        if ($n > 0) { $score[$t] = $n; }
    }

    arsort($score);
    return array_slice(array_keys($score), 0, $limit);
}
