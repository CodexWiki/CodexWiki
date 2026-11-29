<?php
declare(strict_types=1);

/**
 * 数据库模式的页面统计读写。
 * 只由 metrics.php 在 driver=sqlite/mysql 时调用。
 */

function cwMetricDbMode(): bool
{
    $driver = strtolower((string)($GLOBALS['cfg']['driver'] ?? 'file'));
    return $driver === 'sqlite' || $driver === 'mysql' || $driver === 'sql';
}

function cwMetricDbPdo(): ?PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) { return $pdo; }
    $cfg = (array)($GLOBALS['cfg'] ?? []);
    $driver = strtolower((string)($cfg['driver'] ?? ''));
    try {
        if ($driver === 'sqlite') {
            $file = (string)($cfg['sqlite']['file'] ?? (CODEX_ROOT . '/Data/codexwiki.sqlite'));
            $pdo = new PDO('sqlite:' . $file, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA busy_timeout = 5000');
        } else {
            $c = (array)($cfg['sql'] ?? []);
            $dsn = 'mysql:host=' . ($c['host'] ?? '127.0.0.1')
                . ';port=' . (int)($c['port'] ?? 3306)
                . ';dbname=' . ($c['dbname'] ?? '')
                . ';charset=' . ($c['charset'] ?? 'utf8mb4');
            $pdo = new PDO($dsn, (string)($c['user'] ?? ''), (string)($c['pass'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        }
        return $pdo;
    } catch (Throwable $e) {
        error_log('CW metrics db: ' . $e->getMessage());
        return null;
    }
}

function cwMetricDbSqlite(): bool
{
    return strtolower((string)($GLOBALS['cfg']['driver'] ?? '')) === 'sqlite';
}

function cwMetricDbDelta(string $hash, string $subject, string $column, int $delta): void
{
    $pdo = cwMetricDbPdo();
    if (!$pdo || !in_array($column, ['views', 'likes'], true)) { return; }
    $now = date('Y-m-d H:i:s');
    if (cwMetricDbSqlite()) {
        $sql = "INSERT INTO cw_page_metrics (subject_hash, subject, views, likes, updated_at)
                VALUES (?, ?, ?, ?, ?)
                ON CONFLICT(subject_hash) DO UPDATE SET
                    {$column} = cw_page_metrics.{$column} + ?,
                    updated_at = excluded.updated_at";
        $pdo->prepare($sql)->execute([
            $hash, $subject,
            $column === 'views' ? max(0, $delta) : 0,
            $column === 'likes' ? max(0, $delta) : 0,
            $now, max(0, $delta),
        ]);
    } else {
        $sql = "INSERT INTO cw_page_metrics (subject_hash, subject, views, likes, updated_at)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE {$column} = {$column} + ?, updated_at = VALUES(updated_at)";
        $pdo->prepare($sql)->execute([
            $hash, $subject,
            $column === 'views' ? max(0, $delta) : 0,
            $column === 'likes' ? max(0, $delta) : 0,
            $now, max(0, $delta),
        ]);
    }
}

function cwMetricDbViewBump(string $subject): void
{
    $subject = cwMetricSubject($subject);
    if ($subject === '') { return; }
    cwMetricDbDelta(cwMetricHash($subject), $subject, 'views', 1);
}

function cwMetricDbViewCount(string $subject): int
{
    $pdo = cwMetricDbPdo();
    if (!$pdo) { return 0; }
    $st = $pdo->prepare('SELECT views FROM cw_page_metrics WHERE subject_hash = ?');
    $st->execute([cwMetricHash($subject)]);
    return max(0, (int)($st->fetchColumn() ?: 0));
}

function cwMetricDbViewSeed(string $subject, int $count): void
{
    if ($count <= 0) { return; }
    $subject = cwMetricSubject($subject);
    if ($subject === '') { return; }
    cwMetricDbDelta(cwMetricHash($subject), $subject, 'views', $count);
}

function cwMetricDbAllViews(): array
{
    $pdo = cwMetricDbPdo();
    if (!$pdo) { return []; }
    $out = [];
    foreach ($pdo->query('SELECT subject, views FROM cw_page_metrics') ?: [] as $row) {
        $out[(string)$row['subject']] = max(0, (int)$row['views']);
    }
    return $out;
}

function cwMetricDbLikeCount(string $subject): int
{
    $pdo = cwMetricDbPdo();
    if (!$pdo) { return 0; }
    $st = $pdo->prepare('SELECT likes FROM cw_page_metrics WHERE subject_hash = ?');
    $st->execute([cwMetricHash($subject)]);
    return max(0, (int)($st->fetchColumn() ?: 0));
}

function cwMetricDbLikeVoters(string $subject): array
{
    $pdo = cwMetricDbPdo();
    if (!$pdo) { return []; }
    $out = [];
    $st = $pdo->prepare('SELECT username FROM cw_page_like_voters WHERE subject_hash = ?');
    $st->execute([cwMetricHash($subject)]);
    foreach ($st->fetchAll() as $row) {
        $u = (string)($row['username'] ?? '');
        if ($u !== '') { $out[$u] = 'like'; }
    }
    return $out;
}

function cwMetricDbLikeToggle(string $subject, string $user): bool
{
    $subject = cwMetricSubject($subject);
    if ($subject === '' || $user === '') { return false; }
    $pdo = cwMetricDbPdo();
    if (!$pdo) { return false; }
    $hash = cwMetricHash($subject);
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT 1 FROM cw_page_like_voters WHERE subject_hash = ? AND username = ? LIMIT 1');
        $st->execute([$hash, $user]);
        $exists = (bool)$st->fetchColumn();
        if ($exists) {
            $pdo->prepare('DELETE FROM cw_page_like_voters WHERE subject_hash = ? AND username = ?')
                ->execute([$hash, $user]);
            $floor = cwMetricDbSqlite() ? 'MAX(0, likes - 1)' : 'GREATEST(0, likes - 1)';
            $pdo->prepare("UPDATE cw_page_metrics SET likes = {$floor}, updated_at = ? WHERE subject_hash = ?")
                ->execute([date('Y-m-d H:i:s'), $hash]);
            $pdo->commit();
            return false;
        }
        $pdo->prepare('INSERT INTO cw_page_like_voters (subject_hash, username, block_no, created_at) VALUES (?, ?, 0, ?)')
            ->execute([$hash, $user, date('Y-m-d H:i:s')]);
        cwMetricDbDelta($hash, $subject, 'likes', 1);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('CW metrics like: ' . $e->getMessage());
        return false;
    }
}

function cwMetricDbLikeSeed(string $subject, array $voters): void
{
    if ($voters === [] || cwMetricDbLikeCount($subject) > 0) { return; }
    $pdo = cwMetricDbPdo();
    if (!$pdo) { return; }
    $hash = cwMetricHash($subject);
    $pdo->beginTransaction();
    try {
        $n = 0;
        foreach ($voters as $u => $type) {
            $u = (string)$u;
            if ((string)$type !== 'like' || $u === '') { continue; }
            try {
                $pdo->prepare('INSERT INTO cw_page_like_voters (subject_hash, username, block_no, created_at) VALUES (?, ?, 0, ?)')
                    ->execute([$hash, $u, date('Y-m-d H:i:s')]);
                $n++;
            } catch (Throwable $e) {
                // 重复投票忽略
            }
        }
        if ($n > 0) { cwMetricDbDelta($hash, cwMetricSubject($subject), 'likes', $n); }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }
}

function cwMetricDbAllLikes(): array
{
    $pdo = cwMetricDbPdo();
    if (!$pdo) { return []; }
    $out = [];
    foreach ($pdo->query('SELECT subject, likes FROM cw_page_metrics') ?: [] as $row) {
        $out[(string)$row['subject']] = max(0, (int)$row['likes']);
    }
    return $out;
}

/**
 * 从文件统计迁移时使用：精确设置总数并补齐点赞人，不累加。
 */
function cwMetricDbImportSubject(string $subject, int $views, int $likes, array $voters = []): void
{
    $subject = cwMetricSubject($subject);
    if ($subject === '') { return; }
    $pdo = cwMetricDbPdo();
    if (!$pdo) { return; }
    $hash = cwMetricHash($subject);
    $now = date('Y-m-d H:i:s');
    if (cwMetricDbSqlite()) {
        $sql = 'INSERT INTO cw_page_metrics (subject_hash, subject, views, likes, updated_at)
                VALUES (?, ?, ?, ?, ?)
                ON CONFLICT(subject_hash) DO UPDATE SET views = excluded.views, likes = excluded.likes, updated_at = excluded.updated_at';
    } else {
        $sql = 'INSERT INTO cw_page_metrics (subject_hash, subject, views, likes, updated_at)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE views = VALUES(views), likes = VALUES(likes), updated_at = VALUES(updated_at)';
    }
    $pdo->prepare($sql)->execute([$hash, $subject, max(0, $views), max(0, $likes), $now]);

    foreach ($voters as $u => $type) {
        $u = (string)$u;
        if ((string)$type !== 'like' || $u === '') { continue; }
        try {
            $pdo->prepare('INSERT INTO cw_page_like_voters (subject_hash, username, block_no, created_at) VALUES (?, ?, 0, ?)')
                ->execute([$hash, $u, $now]);
        } catch (Throwable $e) {
            // 已存在则跳过
        }
    }
}
