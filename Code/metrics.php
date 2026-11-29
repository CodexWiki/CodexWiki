<?php
declare(strict_types=1);

require_once __DIR__ . '/metrics_db.php';

const CW_METRIC_LIKES_PER_FILE = 100;
const CW_METRIC_VIEWS_PER_FILE = 1000;

function cwMetricRoot(string $kind): string
{
    return CODEX_ROOT . '/Data/Metrics/' . ($kind === 'likes' ? 'Likes' : 'Views');
}

function cwMetricSubject(string $subject): string
{
    $subject = trim($subject);
    if ($subject === '') { return ''; }
    if (strpos($subject, 'page:') !== 0 && strpos($subject, 'post:') !== 0) {
        $subject = 'page:' . $subject;
    }
    return $subject;
}

function cwMetricHash(string $subject): string
{
    return hash('sha256', cwMetricSubject($subject));
}

function cwMetricDir(string $kind, string $subject): string
{
    return cwMetricRoot($kind) . '/' . cwMetricHash($subject);
}

function cwMetricIndexFile(string $kind, string $subject): string
{
    return cwMetricDir($kind, $subject) . '/index.g';
}

function cwMetricBlockFile(string $kind, string $subject, int $seq): string
{
    return cwMetricDir($kind, $subject) . '/' . str_pad((string)$seq, 6, '0', STR_PAD_LEFT) . '.g';
}

function cwMetricRead(string $file): array
{
    return is_file($file) ? cwReadJson($file) : [];
}

function cwMetricWrite(string $file, array $data): bool
{
    return cwSaveJson($file, $data);
}

function cwMetricLock(string $dir, callable $fn)
{
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    $fp = @fopen($dir . '/.lock', 'c');
    if (!$fp) { return $fn(); }
    @chmod($dir . '/.lock', 0600);
    try {
        if (@flock($fp, LOCK_EX)) { return $fn(); }
        return $fn();
    } finally {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}

function cwMetricIndex(string $kind, string $subject, bool $create = true): array
{
    $subject = cwMetricSubject($subject);
    if ($subject === '') { return []; }
    $file = cwMetricIndexFile($kind, $subject);
    $d = cwMetricRead($file);
    if ($d === [] && $create) {
        $d = ['subject' => $subject, 'total' => 0, 'files' => 0, 'updated' => time()];
        cwMetricWrite($file, $d);
        @chmod($file, 0600);
    }
    return $d;
}

function cwMetricSaveIndex(string $kind, string $subject, array $d): void
{
    $d['subject'] = cwMetricSubject($subject);
    $d['updated'] = time();
    cwMetricWrite(cwMetricIndexFile($kind, $subject), $d);
    @chmod(cwMetricIndexFile($kind, $subject), 0600);
}

/* ---------------- 点赞 ---------------- */

function cwMetricLikeFiles(string $subject): array
{
    $dir = cwMetricDir('likes', $subject);
    if (!is_dir($dir)) { return []; }
    $out = [];
    foreach (glob($dir . '/*.g') ?: [] as $f) {
        if (basename($f) === 'index.g') { continue; }
        if (preg_match('/^(\d{6})\.g$/', basename($f), $m)) { $out[(int)$m[1]] = $f; }
    }
    ksort($out);
    return $out;
}

function cwMetricLikeItems(string $subject): array
{
    $items = [];
    foreach (cwMetricLikeFiles($subject) as $f) {
        $d = cwMetricRead($f);
        foreach ((array)($d['items'] ?? []) as $it) {
            if (is_array($it) && !empty($it['u'])) { $items[] = $it; }
        }
    }
    return $items;
}

function cwMetricLikeVoters(string $subject): array
{
    if (cwMetricDbMode()) { return cwMetricDbLikeVoters($subject); }
    $out = [];
    foreach (cwMetricLikeItems($subject) as $it) { $out[(string)$it['u']] = 'like'; }
    return $out;
}

function cwMetricLikeCount(string $subject): int
{
    if (cwMetricDbMode()) { return cwMetricDbLikeCount($subject); }
    $d = cwMetricIndex('likes', $subject, false);
    if ($d !== []) { return max(0, (int)($d['total'] ?? 0)); }
    return count(cwMetricLikeItems($subject));
}

function cwMetricLikeRegistryFile(): string
{
    return cwMetricRoot('likes') . '/registry.g';
}

function cwMetricLikeRegistryUpdate(string $subject, int $total, int $files): void
{
    $file = cwMetricLikeRegistryFile();
    cwJsonTransaction($file, static function (array $d) use ($subject, $total, $files): array {
        $reg = is_array($d['subjects'] ?? null) ? $d['subjects'] : [];
        $reg[$subject] = ['hash' => cwMetricHash($subject), 'total' => $total, 'files' => $files, 'updated' => time()];
        $d['subjects'] = $reg;
        $d['updated'] = time();
        return $d;
    });
}

function cwMetricLikeToggle(string $subject, string $user): bool
{
    if (cwMetricDbMode()) { return cwMetricDbLikeToggle($subject, $user); }
    $subject = cwMetricSubject($subject);
    if ($subject === '' || $user === '') { return false; }
    $dir = cwMetricDir('likes', $subject);
    return (bool)cwMetricLock($dir, static function () use ($subject, $user, $dir): bool {
        $idx = cwMetricIndex('likes', $subject);
        $files = cwMetricLikeFiles($subject);
        $foundSeq = 0;
        foreach ($files as $seq => $f) {
            $block = cwMetricRead($f);
            $items = array_values((array)($block['items'] ?? []));
            foreach ($items as $k => $it) {
                if ((string)($it['u'] ?? '') === $user) { $foundSeq = (int)$seq; $foundKey = (int)$k; break 2; }
            }
        }

        if ($foundSeq > 0) {
            $f = cwMetricBlockFile('likes', $subject, $foundSeq);
            $block = cwMetricRead($f);
            $items = array_values((array)($block['items'] ?? []));
            $items = array_values(array_filter($items, static fn($it) => (string)($it['u'] ?? '') !== $user));
            $block['seq'] = $foundSeq;
            $block['items'] = $items;
            cwMetricWrite($f, $block);
            $idx['total'] = max(0, (int)($idx['total'] ?? 0) - 1);
            $idx['files'] = count($files);
            cwMetricSaveIndex('likes', $subject, $idx);
            cwMetricLikeRegistryUpdate($subject, (int)$idx['total'], (int)$idx['files']);
            return false;
        }

        $seq = count($files);
        $lastFile = $seq > 0 ? cwMetricBlockFile('likes', $subject, $seq) : '';
        $last = $lastFile !== '' ? cwMetricRead($lastFile) : [];
        $items = array_values((array)($last['items'] ?? []));
        if ($seq === 0 || count($items) >= CW_METRIC_LIKES_PER_FILE) {
            $seq++;
            $lastFile = cwMetricBlockFile('likes', $subject, $seq);
            $items = [];
        }
        $items[] = ['u' => $user, 't' => time()];
        cwMetricWrite($lastFile, ['seq' => $seq, 'items' => $items]);
        @chmod($lastFile, 0600);
        $idx['total'] = (int)($idx['total'] ?? 0) + 1;
        $idx['files'] = $seq;
        cwMetricSaveIndex('likes', $subject, $idx);
        cwMetricLikeRegistryUpdate($subject, (int)$idx['total'], (int)$idx['files']);
        return true;
    });
}

function cwMetricLikeSeed(string $subject, array $voters): void
{
    if (cwMetricDbMode()) { cwMetricDbLikeSeed($subject, $voters); return; }
    $subject = cwMetricSubject($subject);
    if ($subject === '' || $voters === []) { return; }
    if (cwMetricIndex('likes', $subject, false) !== []) { return; }
    $dir = cwMetricDir('likes', $subject);
    cwMetricLock($dir, static function () use ($subject, $voters): void {
        if (cwMetricIndex('likes', $subject, false) !== []) { return; }
        $items = [];
        foreach ($voters as $u => $type) {
            if ((string)$type === 'like' && (string)$u !== '') { $items[] = ['u' => (string)$u, 't' => time()]; }
        }
        if ($items === []) { return; }
        $seq = 0;
        $chunks = array_chunk($items, CW_METRIC_LIKES_PER_FILE);
        foreach ($chunks as $chunk) {
            $seq++;
            cwMetricWrite(cwMetricBlockFile('likes', $subject, $seq), ['seq' => $seq, 'items' => $chunk]);
            @chmod(cwMetricBlockFile('likes', $subject, $seq), 0600);
        }
        cwMetricSaveIndex('likes', $subject, ['subject' => $subject, 'total' => count($items), 'files' => $seq]);
        cwMetricLikeRegistryUpdate($subject, count($items), $seq);
    });
}

function cwMetricAllLikes(): array
{
    if (cwMetricDbMode()) { return cwMetricDbAllLikes(); }
    $d = cwMetricRead(cwMetricLikeRegistryFile());
    $reg = is_array($d['subjects'] ?? null) ? $d['subjects'] : [];
    $out = [];
    foreach ($reg as $subject => $row) {
        $out[(string)$subject] = max(0, (int)($row['total'] ?? 0));
    }
    return $out;
}

/* ---------------- 浏览 ---------------- */

function cwMetricViewBlock(string $subject, int $seq): array
{
    return cwMetricRead(cwMetricBlockFile('views', $subject, $seq));
}

function cwMetricViewBump(string $subject): void
{
    if (cwMetricDbMode()) { cwMetricDbViewBump($subject); return; }
    $subject = cwMetricSubject($subject);
    if ($subject === '') { return; }
    $dir = cwMetricDir('views', $subject);
    cwMetricLock($dir, static function () use ($subject): void {
        $idx = cwMetricIndex('views', $subject);
        $seq = max(1, (int)($idx['files'] ?? 0));
        $block = cwMetricViewBlock($subject, $seq);
        $views = max(0, (int)($block['views'] ?? 0));
        if ($seq === 1 && $block === [] && (int)($idx['total'] ?? 0) === 0) {
            $block = ['seq' => 1, 'views' => 0];
        }
        if ($views >= CW_METRIC_VIEWS_PER_FILE) {
            $seq++;
            $block = ['seq' => $seq, 'views' => 0];
        }
        $block['seq'] = $seq;
        $block['views'] = $views + 1;
        cwMetricWrite(cwMetricBlockFile('views', $subject, $seq), $block);
        @chmod(cwMetricBlockFile('views', $subject, $seq), 0600);
        $idx['total'] = (int)($idx['total'] ?? 0) + 1;
        $idx['files'] = $seq;
        cwMetricSaveIndex('views', $subject, $idx);
    });
}

function cwMetricViewCount(string $subject): int
{
    if (cwMetricDbMode()) { return cwMetricDbViewCount($subject); }
    $d = cwMetricIndex('views', $subject, false);
    if ($d !== []) { return max(0, (int)($d['total'] ?? 0)); }
    $sum = 0;
    foreach (glob(cwMetricDir('views', $subject) . '/*.g') ?: [] as $f) {
        if (basename($f) === 'index.g') { continue; }
        $sum += max(0, (int)(cwMetricRead($f)['views'] ?? 0));
    }
    return $sum;
}

function cwMetricAllViews(): array
{
    if (cwMetricDbMode()) { return cwMetricDbAllViews(); }
    $out = [];
    $root = cwMetricRoot('views');
    foreach (glob($root . '/*/index.g') ?: [] as $f) {
        $d = cwMetricRead($f);
        $subject = (string)($d['subject'] ?? '');
        if ($subject !== '') { $out[$subject] = max(0, (int)($d['total'] ?? 0)); }
    }
    return $out;
}

function cwMetricViewSeed(string $subject, int $count): void
{
    if (cwMetricDbMode()) { cwMetricDbViewSeed($subject, $count); return; }
    $subject = cwMetricSubject($subject);
    if ($subject === '' || $count <= 0) { return; }
    $dir = cwMetricDir('views', $subject);
    cwMetricLock($dir, static function () use ($subject, $count): void {
        $idx = cwMetricIndex('views', $subject);
        $total = max(0, (int)($idx['total'] ?? 0));
        $seq = max(0, (int)($idx['files'] ?? 0));
        $block = $seq > 0 ? cwMetricViewBlock($subject, $seq) : [];
        $used = max(0, (int)($block['views'] ?? 0));
        if ($seq === 0) { $seq = 1; $used = 0; }
        $left = $count;
        while ($left > 0) {
            $room = CW_METRIC_VIEWS_PER_FILE - $used;
            if ($room <= 0) { $seq++; $used = 0; continue; }
            $n = min($room, $left);
            $used += $n;
            cwMetricWrite(cwMetricBlockFile('views', $subject, $seq), ['seq' => $seq, 'views' => $used]);
            @chmod(cwMetricBlockFile('views', $subject, $seq), 0600);
            $left -= $n;
        }
        cwMetricSaveIndex('views', $subject, ['subject' => $subject, 'total' => $total + $count, 'files' => $seq]);
    });
}
