<?php
declare(strict_types=1);

/**
 * 评论数据库存储。只在 driver=sqlite/mysql 时启用；file 驱动完全走原文件逻辑。
 */

function cwCommentsDbMode(): bool
{
    $driver = strtolower((string)($GLOBALS['cfg']['driver'] ?? 'file'));
    return $driver === 'sqlite' || $driver === 'mysql' || $driver === 'sql';
}

function cwCommentsDbPdo(): ?PDO
{
    static $pool = [];
    $cfg = (array)($GLOBALS['cfg'] ?? []);
    $kind = !empty($cfg['sqlite']['file']) ? 'sqlite' : 'mysql';
    $key = $kind . '|' . json_encode($cfg['sqlite'] ?? $cfg['sql'] ?? []);
    if (isset($pool[$key]) && $pool[$key] instanceof PDO) { return $pool[$key]; }
    try {
        if ($kind === 'sqlite') {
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
        $pool[$key] = $pdo;
        return $pdo;
    } catch (Throwable $e) {
        error_log('CW comments db: ' . $e->getMessage());
        return null;
    }
}

function cwCommentsDbEnsure(): void
{
    $pdo = cwCommentsDbPdo();
    if (!$pdo) { return; }
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS cw_comments (
            row_id      INTEGER PRIMARY KEY AUTOINCREMENT,
            scope       TEXT NOT NULL,
            target      TEXT NOT NULL,
            lang        TEXT NOT NULL DEFAULT '',
            cid         INTEGER NOT NULL,
            parent      INTEGER NOT NULL DEFAULT 0,
            author      TEXT NOT NULL DEFAULT '',
            uid         TEXT NOT NULL DEFAULT '',
            body        TEXT NOT NULL DEFAULT '',
            likes_json  TEXT NOT NULL DEFAULT '{}',
            created_at  TEXT NOT NULL DEFAULT '',
            UNIQUE(scope, target, lang, cid)
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cw_comments_target ON cw_comments(scope, target, lang, cid)');
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS cw_comments (
            row_id      BIGINT AUTO_INCREMENT PRIMARY KEY,
            scope       VARCHAR(8) NOT NULL,
            target      VARCHAR(255) NOT NULL,
            lang        VARCHAR(40) NOT NULL DEFAULT '',
            cid         INT NOT NULL,
            parent      INT NOT NULL DEFAULT 0,
            author      VARCHAR(255) NOT NULL DEFAULT '',
            uid         VARCHAR(80) NOT NULL DEFAULT '',
            body        MEDIUMTEXT NOT NULL,
            likes_json  TEXT NOT NULL,
            created_at  DATETIME NOT NULL,
            UNIQUE KEY uniq_cw_comment (scope, target, lang, cid),
            KEY idx_cw_comments_target (scope, target, lang, cid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}

function cwCommentsDbEncode(string $plain): string
{
    if ($plain === '') { return ''; }
    $enc = function_exists('cwAtRestEncode') ? cwAtRestEncode($plain) : '';
    return is_string($enc) && $enc !== '' ? $enc : $plain;
}

function cwCommentsDbDecode(string $stored): string
{
    if ($stored === '') { return ''; }
    if (function_exists('cwAtRestIsEncrypted') && cwAtRestIsEncrypted($stored)) {
        $plain = cwAtRestDecode($stored);
        return is_string($plain) ? $plain : '';
    }
    return $stored;
}

function cwCommentsDbPageRead(string $page): array
{
    cwCommentsDbEnsure();
    $pdo = cwCommentsDbPdo();
    if (!$pdo) { return []; }
    $st = $pdo->prepare('SELECT cid, parent, author, uid, body, created_at FROM cw_comments
        WHERE scope = ? AND target = ? AND lang = ? ORDER BY cid ASC');
    $st->execute(['page', $page, '']);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[] = [
            'id' => (int)$r['cid'],
            'parent' => (int)$r['parent'],
            'user' => (string)$r['author'],
            'uid' => (string)$r['uid'],
            'time' => (string)$r['created_at'],
            'text' => cwCommentsDbDecode((string)$r['body']),
        ];
    }
    return $out;
}

function cwCommentsDbPageReplace(string $page, array $comments): bool
{
    cwCommentsDbEnsure();
    $pdo = cwCommentsDbPdo();
    if (!$pdo) { return false; }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM cw_comments WHERE scope = ? AND target = ? AND lang = ?')
            ->execute(['page', $page, '']);
        $ins = $pdo->prepare('INSERT INTO cw_comments
            (scope, target, lang, cid, parent, author, uid, body, likes_json, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($comments as $c) {
            $cid = (int)($c['id'] ?? 0);
            if ($cid <= 0) { continue; }
            $ins->execute([
                'page', $page, '', $cid, (int)($c['parent'] ?? 0),
                (string)($c['user'] ?? ''), (string)($c['uid'] ?? ''),
                cwCommentsDbEncode((string)($c['text'] ?? '')),
                '{}', (string)($c['time'] ?? date('Y-m-d H:i:s')),
            ]);
        }
        $pdo->commit();
        cwCommentsDbCacheClear();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('CW comments page save: ' . $e->getMessage());
        return false;
    }
}

function cwCommentsDbCacheClear(string $id = '', string $lang = ''): void
{
    $GLOBALS['cwCommentsDbReadCache'] = [];
    $GLOBALS['cwCommentsDbIndexCache'] = [];
}

function cwCommentsDbPostRead(string $id, string $lang = ''): array
{
    $key = $id . "\0" . $lang;
    if (isset($GLOBALS['cwCommentsDbReadCache'][$key])) { return $GLOBALS['cwCommentsDbReadCache'][$key]; }
    cwCommentsDbEnsure();
    $pdo = cwCommentsDbPdo();
    if (!$pdo) { return []; }
    $st = $pdo->prepare('SELECT cid, parent, author, uid, body, likes_json, created_at FROM cw_comments
        WHERE scope = ? AND target = ? AND lang = ? ORDER BY cid ASC');
    $st->execute(['post', $id, $lang]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $likes = json_decode((string)$r['likes_json'], true);
        $out[] = [
            'id' => (int)$r['cid'],
            'parent' => (int)$r['parent'],
            'author' => (string)$r['author'],
            'uid' => (string)$r['uid'],
            'text' => cwCommentsDbDecode((string)$r['body']),
            'time' => (int)strtotime((string)$r['created_at']),
            'likes' => is_array($likes) ? $likes : [],
        ];
    }
    $GLOBALS['cwCommentsDbReadCache'][$key] = $out;
    return $out;
}

function cwCommentsDbPostReplace(string $id, string $lang, array $comments): bool
{
    cwCommentsDbEnsure();
    $pdo = cwCommentsDbPdo();
    if (!$pdo) { return false; }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM cw_comments WHERE scope = ? AND target = ? AND lang = ?')
            ->execute(['post', $id, $lang]);
        $ins = $pdo->prepare('INSERT INTO cw_comments
            (scope, target, lang, cid, parent, author, uid, body, likes_json, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($comments as $c) {
            $cid = (int)($c['id'] ?? 0);
            if ($cid <= 0) { continue; }
            $time = $c['time'] ?? time();
            $at = is_numeric($time) ? date('Y-m-d H:i:s', (int)$time) : (string)$time;
            $ins->execute([
                'post', $id, $lang, $cid, (int)($c['parent'] ?? 0),
                (string)($c['author'] ?? $c['user'] ?? ''), (string)($c['uid'] ?? ''),
                cwCommentsDbEncode((string)($c['text'] ?? '')),
                json_encode(is_array($c['likes'] ?? null) ? $c['likes'] : [], JSON_UNESCAPED_UNICODE),
                $at,
            ]);
        }
        $pdo->commit();
        cwCommentsDbCacheClear($id, $lang);
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('CW comments post save: ' . $e->getMessage());
        return false;
    }
}

function cwCommentsDbPostIndex(string $id, string $lang = ''): array
{
    $key = $id . "\0" . $lang;
    if (isset($GLOBALS['cwCommentsDbIndexCache'][$key])) { return $GLOBALS['cwCommentsDbIndexCache'][$key]; }
    $comments = cwCommentsDbPostRead($id, $lang);
    $byId = [];
    foreach ($comments as $c) { $byId[(int)$c['id']] = $c; }
    $roots = [];
    $rootOf = [];
    foreach ($comments as $c) {
        $cid = (int)$c['id'];
        $p = (int)$c['parent'];
        $guard = 0;
        $root = $cid;
        while ($p > 0 && isset($byId[$p]) && $guard < 50) {
            $root = $p;
            $p = (int)$byId[$p]['parent'];
            $guard++;
        }
        $rootOf[$cid] = $root;
        if ((int)$c['parent'] === 0) { $roots[] = $cid; }
    }
    sort($roots);
    $idx = [
        'version' => 1,
        'roots' => $roots,
        'root_of' => $rootOf,
        'next' => $comments === [] ? 1 : max(array_keys($byId)) + 1,
        'total' => count($comments),
    ];
    $GLOBALS['cwCommentsDbIndexCache'][$key] = $idx;
    return $idx;
}

function cwCommentsDbPostThread(string $id, int $rootId, string $lang = ''): array
{
    if ($rootId <= 0) { return []; }
    $idx = cwCommentsDbPostIndex($id, $lang);
    $out = [];
    foreach (cwCommentsDbPostRead($id, $lang) as $c) {
        if ((int)($idx['root_of'][(int)$c['id']] ?? 0) === $rootId) { $out[] = $c; }
    }
    return $out;
}

function cwCommentsDbDepth(array $comments, int $id): int
{
    $byId = [];
    foreach ($comments as $c) { $byId[(int)$c['id']] = $c; }
    $depth = 0;
    $seen = [];
    while ($id > 0 && isset($byId[$id]) && !isset($seen[$id])) {
        $seen[$id] = true;
        $depth++;
        if ($depth > 20) { return 0; }
        $id = (int)$byId[$id]['parent'];
    }
    return $depth;
}

function cwCommentsDbPostAdd(string $id, string $user, string $text, int $parent, string $lang = ''): bool
{
    $text = trim($text);
    if ($text === '' || mb_strlen($text) > 1000) { return false; }
    $idx = cwCommentsDbPostIndex($id, $lang);
    if ($idx['total'] >= (defined('CW_COMMUNITY_MAX_TOTAL') ? CW_COMMUNITY_MAX_TOTAL : 1000)) { return false; }
    $comments = cwCommentsDbPostRead($id, $lang);
    if ($parent > 0) {
        $exists = false;
        $direct = 0;
        foreach ($comments as $c) {
            if ((int)$c['id'] === $parent) { $exists = true; }
            if ((int)$c['parent'] === $parent) { $direct++; }
        }
        if (!$exists || $direct >= (defined('CW_COMMUNITY_MAX_DIRECT') ? CW_COMMUNITY_MAX_DIRECT : 100)) { return false; }
        if (cwCommentsDbDepth($comments, $parent) >= (defined('CW_COMMUNITY_MAX_DEPTH') ? CW_COMMUNITY_MAX_DEPTH : 8)) { return false; }
    }
    $rootId = $parent > 0 ? (int)($idx['root_of'][$parent] ?? 0) : 0;
    if ($parent > 0 && $rootId <= 0) { return false; }

    $pdo = cwCommentsDbPdo();
    if (!$pdo) { return false; }
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT MAX(cid) FROM cw_comments WHERE scope = ? AND target = ? AND lang = ?');
        $st->execute(['post', $id, $lang]);
        $next = max((int)($st->fetchColumn() ?: 0) + 1, (int)$idx['next']);
        $ins = $pdo->prepare('INSERT INTO cw_comments
            (scope, target, lang, cid, parent, author, uid, body, likes_json, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([
            'post', $id, $lang, $next, $parent,
            $user, (string)(function_exists('cwUserUid') ? cwUserUid($user) : ''),
            cwCommentsDbEncode($text), '{}', date('Y-m-d H:i:s'),
        ]);
        $pdo->commit();
        cwCommentsDbCacheClear($id, $lang);
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('CW comments add: ' . $e->getMessage());
        return false;
    }
}

function cwCommentsDbPostDelete(string $id, string $user, int $cid, string $lang = ''): bool
{
    if ($cid <= 0) { return false; }
    $comments = cwCommentsDbPostRead($id, $lang);
    $target = null;
    $byId = [];
    foreach ($comments as $c) { $byId[(int)$c['id']] = $c; }
    foreach ($comments as $c) { if ((int)$c['id'] === $cid) { $target = $c; break; } }
    if ($target === null) { return false; }
    $isModerator = function_exists('can') && can('moderate');
    if (!$isModerator && (string)($target['author'] ?? '') !== $user) { return false; }

    $remove = [$cid => true];
    do {
        $changed = false;
        foreach ($comments as $c) {
            $child = (int)$c['id'];
            $parent = (int)$c['parent'];
            if (isset($remove[$parent]) && !isset($remove[$child])) { $remove[$child] = true; $changed = true; }
        }
    } while ($changed);

    $pdo = cwCommentsDbPdo();
    if (!$pdo) { return false; }
    $pdo->beginTransaction();
    try {
        $del = $pdo->prepare('DELETE FROM cw_comments WHERE scope = ? AND target = ? AND lang = ? AND cid = ?');
        foreach ($remove as $rid => $_) { $del->execute(['post', $id, $lang, (int)$rid]); }
        $pdo->commit();
        cwCommentsDbCacheClear($id, $lang);
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('CW comments delete: ' . $e->getMessage());
        return false;
    }
}

function cwCommentsDbPostToggleLike(string $id, string $user, int $cid, string $lang = ''): bool
{
    $comments = cwCommentsDbPostRead($id, $lang);
    $found = false;
    $likes = [];
    foreach ($comments as $c) {
        if ((int)$c['id'] === $cid) { $found = true; $likes = is_array($c['likes'] ?? null) ? $c['likes'] : []; break; }
    }
    if (!$found) { return false; }
    if (isset($likes[$user])) { unset($likes[$user]); } else { $likes[$user] = 1; }
    $pdo = cwCommentsDbPdo();
    if (!$pdo) { return false; }
    $st = $pdo->prepare('UPDATE cw_comments SET likes_json = ? WHERE scope = ? AND target = ? AND lang = ? AND cid = ?');
    $ok = $st->execute([json_encode($likes, JSON_UNESCAPED_UNICODE), 'post', $id, $lang, $cid]);
    cwCommentsDbCacheClear($id, $lang);
    return $ok;
}

/**
 * 数据库模式下的评论文件迁移：仅在 cw_comments 为空时执行。
 * 返回统计；已有数据库评论时跳过，避免重复覆盖。
 */
function cwCommentsDbImportFiles(): array
{
    if (!cwCommentsDbMode()) {
        return ['skipped' => true, 'reason' => 'not-db', 'pages' => 0, 'page_rows' => 0, 'posts' => 0, 'post_rows' => 0];
    }
    cwCommentsDbEnsure();
    $pdo = cwCommentsDbPdo();
    if (!$pdo) {
        return ['skipped' => true, 'reason' => 'no-pdo', 'pages' => 0, 'page_rows' => 0, 'posts' => 0, 'post_rows' => 0];
    }
    if ((int)$pdo->query('SELECT COUNT(*) FROM cw_comments')->fetchColumn() > 0) {
        return ['skipped' => true, 'reason' => 'not-empty', 'pages' => 0, 'page_rows' => 0, 'posts' => 0, 'post_rows' => 0];
    }

    $dbDriver = (string)($GLOBALS['cfg']['driver'] ?? '');
    $GLOBALS['cfg']['driver'] = 'file';
    require_once __DIR__ . '/comments_home.php';
    require_once __DIR__ . '/community.php';

    $stats = ['skipped' => false, 'reason' => '', 'pages' => 0, 'page_rows' => 0, 'posts' => 0, 'post_rows' => 0];
    try {
        foreach (glob(CODEX_ROOT . '/Data/Comments/*/comments.json') ?: [] as $file) {
            $data = cwReadJson($file);
            if (!is_array($data)) { continue; }
            $page = trim((string)($data['page'] ?? ''));
            $comments = is_array($data['comments'] ?? null) ? $data['comments'] : [];
            if ($page === '' || $comments === []) { continue; }
            if (cwCommentsDbPageReplace($page, $comments)) {
                $stats['pages']++;
                $stats['page_rows'] += count($comments);
            }
        }
        foreach (glob(CODEX_ROOT . '/Data/Posts/*.json') ?: [] as $file) {
            if (str_ends_with($file, '.comments.json')) { continue; }
            $data = cwReadJson($file);
            $id = (string)($data['id'] ?? '');
            if (!preg_match('/^[a-f0-9]{12}$/', $id)) { continue; }
            $langs = [''];
            if (function_exists('cwCommunityTranslations')) {
                foreach (array_keys(cwCommunityTranslations($id)) as $code) {
                    $code = trim((string)$code);
                    if ($code !== '' && !in_array($code, $langs, true)) { $langs[] = $code; }
                }
            }
            foreach ($langs as $lang) {
                $comments = cwCommunityComments($id, $lang);
                if ($comments === []) { continue; }
                if (cwCommentsDbPostReplace($id, $lang, $comments)) {
                    $stats['posts']++;
                    $stats['post_rows'] += count($comments);
                }
            }
        }
    } finally {
        $GLOBALS['cfg']['driver'] = $dbDriver;
        cwCommentsDbCacheClear();
    }
    return $stats;
}
