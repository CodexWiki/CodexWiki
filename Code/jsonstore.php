<?php
declare(strict_types=1);

/**
 * 用户 JSON 存储层。
 * file 模式：Data 下的 .json 文件。
 * sqlite/mysql 模式：按业务实体拆表，每个实体一行，行内仍是 CWJSON1 密文。
 * 兼容旧版 cw_json_docs：新表没有数据时回退读取旧表，写入新表后清掉对应旧行。
 */

function cwJsonStoreCfg(): array
{
    if (isset($GLOBALS['cfg']) && is_array($GLOBALS['cfg'])) { return $GLOBALS['cfg']; }

    static $loaded = null;
    if (is_array($loaded)) { return $loaded; }

    $f = CODEX_ROOT . '/CodexWikiSettings.php';
    if (!is_file($f)) { $f = CODEX_ROOT . '/Settings.php'; }
    if (is_file($f)) {
        $v = require $f;
        if (is_array($v)) {
            $GLOBALS['cfg'] = $v;
            return $loaded = $v;
        }
    }
    return $loaded = [];
}

function cwJsonStoreDriver(): string
{
    $d = (string)(cwJsonStoreCfg()['driver'] ?? 'file');
    return in_array($d, ['sqlite', 'mysql'], true) ? $d : 'file';
}

function cwJsonStoreIsDb(): bool
{
    return cwJsonStoreDriver() !== 'file';
}

function cwJsonStoreKey(string $path): ?string
{
    $root = rtrim(str_replace('\\', '/', CODEX_ROOT), '/') . '/Data/';
    $p = str_replace('\\', '/', $path);
    if (strpos($p, $root) !== 0) { return null; }
    return substr($p, strlen($root));
}

function cwJsonStorePath(string $key): string
{
    return CODEX_ROOT . '/Data/' . ltrim(str_replace('\\', '/', $key), '/');
}

function cwJsonStoreTables(): array
{
    return [
        'cw_users'           => 'username',
        'cw_user_settings'   => 'username',
        'cw_user_devices'    => 'device_key',
        'cw_ban_user_log'    => 'entry_key',
        'cw_watchlist'       => 'username',
        'cw_reactions'       => 'reaction_key',
        'cw_posts'           => 'entry_key',
        'cw_post_translations' => 'entry_key',
        'cw_page_translations' => 'entry_key',
        'cw_translation_checks' => 'entry_key',
    ];
}

function cwJsonStoreCreateTables(PDO $pdo): void
{
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    foreach (cwJsonStoreTables() as $table => $col) {
        if ($sqlite) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS {$table} (
                {$col} TEXT PRIMARY KEY,
                payload TEXT NOT NULL,
                updated_at INTEGER NOT NULL
            )");
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS {$table} (
                {$col} VARCHAR(255) PRIMARY KEY,
                payload LONGTEXT NOT NULL,
                updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        cwJsonStoreCreateIndex($pdo, "idx_{$table}_updated", $table, 'updated_at');
    }
    if ($sqlite) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS cw_json_docs (
            doc_key TEXT PRIMARY KEY,
            doc_value TEXT NOT NULL,
            updated_at INTEGER NOT NULL
        )');
    } else {
        $pdo->exec('CREATE TABLE IF NOT EXISTS cw_json_docs (
            doc_key VARCHAR(255) PRIMARY KEY,
            doc_value LONGTEXT NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
    cwJsonStoreCreateIndex($pdo, 'idx_cw_json_docs_updated', 'cw_json_docs', 'updated_at');
}

/**
 * 幂等建索引：SQLite 用 IF NOT EXISTS，MySQL 捕获重复索引错误。
 */
function cwJsonStoreCreateIndex(PDO $pdo, string $name, string $table, string $column): void
{
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec("CREATE INDEX IF NOT EXISTS {$name} ON {$table}({$column})");
        } else {
            $pdo->exec("CREATE INDEX {$name} ON {$table}({$column})");
        }
    } catch (Throwable $e) {
        // 索引已存在或数据库不支持该索引时保持可运行。
    }
}

function cwJsonStorePdo(): ?PDO
{
    static $pdo = null;
    static $sig = '';

    $cfg = cwJsonStoreCfg();
    $driver = cwJsonStoreDriver();
    if ($driver === 'file') { return null; }

    $sigNow = $driver . '|' . json_encode($driver === 'sqlite' ? ($cfg['sqlite'] ?? []) : ($cfg['sql'] ?? []));
    if ($sigNow !== $sig) {
        $pdo = null;
        $sig = $sigNow;
    } elseif ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        if ($driver === 'sqlite') {
            $file = (string)($cfg['sqlite']['file'] ?? (CODEX_ROOT . '/Data/codexwiki.sqlite'));
            $dir = dirname($file);
            if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
            $pdo = new PDO('sqlite:' . $file, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        } else {
            $c = $cfg['sql'] ?? [];
            $port = (int)($c['port'] ?? 3306);
            $dsn = "mysql:host={$c['host']};port={$port};dbname={$c['dbname']};charset=" . ($c['charset'] ?? 'utf8mb4');
            $pdo = new PDO($dsn, (string)($c['user'] ?? ''), (string)($c['pass'] ?? ''), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        }
        cwJsonStoreCreateTables($pdo);
    } catch (Throwable $e) {
        $GLOBALS['cwJsonStoreError'] = $e->getMessage();
        $pdo = null;
    }
    return $pdo;
}

/**
 * 返回 [table, key-column, row-key]；null 表示该键没有专用表。
 */
function cwJsonStoreSpec(string $key): ?array
{
    if ($key === 'Users/users.json') {
        return ['cw_users', 'username', ''];
    }
    if (preg_match('#^Posts/([a-f0-9]{12})/translations/([a-z0-9-]{2,16})\.json\.g$#', $key, $m)) {
        return ['cw_translation_checks', 'entry_key', $m[1] . '__' . $m[2] . '__g'];
    }
    if (preg_match('#^PageTranslations/([a-f0-9]{40})/([a-z0-9-]{2,16})\.json\.g$#', $key, $m)) {
        return ['cw_translation_checks', 'entry_key', $m[1] . '__' . $m[2] . '__g'];
    }
    if (preg_match('#^Posts/([a-f0-9]{12})/translations/([a-z0-9-]{2,16})\.json$#', $key, $m)) {
        return ['cw_post_translations', 'entry_key', $m[1] . '__' . $m[2]];
    }
    if (preg_match('#^PageTranslations/([a-f0-9]{40})/([a-z0-9-]{2,16})\.json$#', $key, $m)) {
        return ['cw_page_translations', 'entry_key', $m[1] . '__' . $m[2]];
    }
    $map = [
        'Users/UserSettings/' => ['cw_user_settings', 'username'],
        'Users/Devices/'      => ['cw_user_devices', 'device_key'],
        'Users/BanUserLog/'   => ['cw_ban_user_log', 'entry_key'],
        'Watchlist/'          => ['cw_watchlist', 'username'],
        'Reactions/'          => ['cw_reactions', 'reaction_key'],
        'Posts/'              => ['cw_posts', 'entry_key'],
    ];
    foreach ($map as $prefix => [$table, $col]) {
        if (str_starts_with($key, $prefix) && str_ends_with($key, '.json')) {
            $row = substr($key, strlen($prefix), -5);
            if ($row !== '' && strpos($row, '/') === false) {
                return [$table, $col, $row];
            }
        }
    }
    return null;
}

function cwJsonStoreDbLegacyRead(string $key): string
{
    $pdo = cwJsonStorePdo();
    if (!$pdo) { return ''; }
    try {
        $st = $pdo->prepare('SELECT doc_value FROM cw_json_docs WHERE doc_key = ? LIMIT 1');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? '' : (string)$v;
    } catch (Throwable $e) {
        return '';
    }
}

function cwJsonStoreDbLegacyDelete(string $key): void
{
    $pdo = cwJsonStorePdo();
    if (!$pdo) { return; }
    try {
        $st = $pdo->prepare('DELETE FROM cw_json_docs WHERE doc_key = ?');
        $st->execute([$key]);
    } catch (Throwable $e) {}
}

function cwJsonStoreUpsert(PDO $pdo, string $table, string $col, string $row, string $payload): bool
{
    $now = time();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $st = $pdo->prepare("INSERT INTO {$table} ({$col}, payload, updated_at) VALUES (?,?,?)
            ON CONFLICT({$col}) DO UPDATE SET payload = excluded.payload, updated_at = excluded.updated_at");
        return $st->execute([$row, $payload, $now]);
    }
    $st = $pdo->prepare("INSERT INTO {$table} ({$col}, payload, updated_at) VALUES (?,?,NOW())
        ON DUPLICATE KEY UPDATE payload = VALUES(payload), updated_at = NOW()");
    return $st->execute([$row, $payload]);
}

function cwJsonStoreDbRead(string $key): string
{
    $pdo = cwJsonStorePdo();
    $path = cwJsonStorePath($key);
    if (!$pdo) { return ''; }

    $spec = cwJsonStoreSpec($key);
    if ($spec === null) {
        return cwJsonStoreDbLegacyRead($key);
    }
    [$table, $col, $row] = $spec;

    try {
        if ($table === 'cw_users') {
            $rows = $pdo->query('SELECT username, payload FROM cw_users ORDER BY username')->fetchAll();
            if (!$rows) { return cwJsonStoreDbLegacyRead($key); }
            $out = [];
            foreach ($rows as $r) {
                $plain = cwAtRestDecode((string)$r['payload'], $path);
                $u = is_string($plain) ? json_decode($plain, true) : null;
                if (is_array($u)) { $out[(string)$r['username']] = $u; }
            }
            $json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($json)) { return ''; }
            $enc = cwAtRestJsonEncode($json, $path);
            return is_string($enc) ? $enc : '';
        }

        $st = $pdo->prepare("SELECT payload FROM {$table} WHERE {$col} = ? LIMIT 1");
        $st->execute([$row]);
        $v = $st->fetchColumn();
        return $v === false ? cwJsonStoreDbLegacyRead($key) : (string)$v;
    } catch (Throwable $e) {
        $GLOBALS['cwJsonStoreError'] = $e->getMessage();
        return '';
    }
}

function cwJsonStoreDbWrite(string $key, string $value): bool
{
    $pdo = cwJsonStorePdo();
    $path = cwJsonStorePath($key);
    if (!$pdo) { return false; }

    $plain = cwAtRestIsEncrypted($value) ? cwAtRestDecode($value, $path) : $value;
    if (!is_string($plain)) {
        $GLOBALS['cwJsonStoreError'] = 'JSON 解密失败：' . (string)($GLOBALS['cwAtRestError'] ?? '');
        return false;
    }
    $data = json_decode($plain, true);
    if (!is_array($data)) {
        $GLOBALS['cwJsonStoreError'] = 'JSON 结构不合法';
        return false;
    }

    $spec = cwJsonStoreSpec($key);
    if ($spec === null) {
        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $st = $pdo->prepare('INSERT INTO cw_json_docs (doc_key, doc_value, updated_at) VALUES (?,?,?)
                    ON CONFLICT(doc_key) DO UPDATE SET doc_value = excluded.doc_value, updated_at = excluded.updated_at');
                return $st->execute([$key, $value, time()]);
            }
            $st = $pdo->prepare('INSERT INTO cw_json_docs (doc_key, doc_value, updated_at) VALUES (?,?,NOW())
                ON DUPLICATE KEY UPDATE doc_value = VALUES(doc_value), updated_at = NOW()');
            return $st->execute([$key, $value]);
        } catch (Throwable $e) {
            $GLOBALS['cwJsonStoreError'] = $e->getMessage();
            return false;
        }
    }
    [$table, $col, $row] = $spec;

    try {
        $pdo->beginTransaction();
        if ($table === 'cw_users') {
            $pdo->exec('DELETE FROM cw_users');
            foreach ($data as $username => $user) {
                if (!is_array($user)) { continue; }
                $uj = json_encode($user, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (!is_string($uj)) { continue; }
                $enc = cwAtRestJsonEncode($uj, $path);
                if (!is_string($enc) || $enc === '') { throw new RuntimeException('用户行加密失败'); }
                cwJsonStoreUpsert($pdo, $table, $col, (string)$username, $enc);
            }
        } else {
            cwJsonStoreUpsert($pdo, $table, $col, $row, $value);
        }
        $pdo->commit();
        // 旧 KV 行清掉，避免下次回退读到旧明文/旧密文副本。
        cwJsonStoreDbLegacyDelete($key);
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $GLOBALS['cwJsonStoreError'] = $e->getMessage();
        return false;
    }
}

function cwJsonStoreDbDelete(string $key): bool
{
    $pdo = cwJsonStorePdo();
    if (!$pdo) { return false; }
    $spec = cwJsonStoreSpec($key);
    try {
        if ($spec !== null) {
            [$table, $col, $row] = $spec;
            if ($table === 'cw_users') {
                $pdo->exec('DELETE FROM cw_users');
            } else {
                $st = $pdo->prepare("DELETE FROM {$table} WHERE {$col} = ?");
                $st->execute([$row]);
            }
        }
        cwJsonStoreDbLegacyDelete($key);
        return true;
    } catch (Throwable $e) {
        $GLOBALS['cwJsonStoreError'] = $e->getMessage();
        return false;
    }
}

function cwJsonStoreDbExists(string $key): bool
{
    $pdo = cwJsonStorePdo();
    if (!$pdo) { return false; }
    $spec = cwJsonStoreSpec($key);
    try {
        if ($spec !== null) {
            [$table, $col, $row] = $spec;
            if ($table === 'cw_users') {
                return (int)$pdo->query('SELECT COUNT(*) FROM cw_users')->fetchColumn() > 0;
            }
            $st = $pdo->prepare("SELECT 1 FROM {$table} WHERE {$col} = ? LIMIT 1");
            $st->execute([$row]);
            if ($st->fetchColumn() !== false) { return true; }
        }
        $st = $pdo->prepare('SELECT 1 FROM cw_json_docs WHERE doc_key = ? LIMIT 1');
        $st->execute([$key]);
        return $st->fetchColumn() !== false;
    } catch (Throwable $e) {
        return false;
    }
}

function cwJsonStoreDbKeys(string $prefix): array
{
    $pdo = cwJsonStorePdo();
    if (!$pdo) { return []; }

    $map = [
        'Users/UserSettings' => ['cw_user_settings', 'username', 'Users/UserSettings/'],
        'Users/Devices'      => ['cw_user_devices', 'device_key', 'Users/Devices/'],
        'Users/BanUserLog'   => ['cw_ban_user_log', 'entry_key', 'Users/BanUserLog/'],
        'Watchlist'          => ['cw_watchlist', 'username', 'Watchlist/'],
        'Reactions'          => ['cw_reactions', 'reaction_key', 'Reactions/'],
        'Posts'              => ['cw_posts', 'entry_key', 'Posts/'],
    ];
    try {
        if (preg_match('#^Posts/([a-f0-9]{12})/translations$#', $prefix, $m)) {
            $st = $pdo->prepare('SELECT entry_key FROM cw_post_translations WHERE entry_key LIKE ? ORDER BY entry_key');
            $st->execute([$m[1] . '__%']);
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $r) {
                $lang = substr((string)$r, 14);
                if (preg_match('/^[a-z0-9-]{2,16}$/', $lang)) {
                    $out[] = 'Posts/' . $m[1] . '/translations/' . $lang . '.json';
                }
            }
            return $out;
        }
        if (preg_match('#^PageTranslations/([a-f0-9]{40})$#', $prefix, $m)) {
            $st = $pdo->prepare('SELECT entry_key FROM cw_page_translations WHERE entry_key LIKE ? ORDER BY entry_key');
            $st->execute([$m[1] . '__%']);
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $r) {
                $lang = substr((string)$r, 42);
                if (preg_match('/^[a-z0-9-]{2,16}$/', $lang)) {
                    $out[] = 'PageTranslations/' . $m[1] . '/' . $lang . '.json';
                }
            }
            return $out;
        }
        if (isset($map[$prefix])) {
            [$table, $col, $pathPrefix] = $map[$prefix];
            $rows = $pdo->query("SELECT {$col} FROM {$table} ORDER BY {$col}")->fetchAll(PDO::FETCH_COLUMN);
            $out = [];
            foreach ($rows as $r) { $out[] = $pathPrefix . (string)$r . '.json'; }
            return $out;
        }
        if ($prefix === 'Users') {
            return (int)$pdo->query('SELECT COUNT(*) FROM cw_users')->fetchColumn() > 0 ? ['Users/users.json'] : [];
        }
        $st = $pdo->prepare('SELECT doc_key FROM cw_json_docs WHERE doc_key LIKE ? ORDER BY doc_key');
        $st->execute([rtrim($prefix, '/') . '/%']);
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        return [];
    }
}

function cwJsonStoreRead(string $path): string
{
    if (cwJsonStoreIsDb()) {
        $key = cwJsonStoreKey($path);
        return $key === null ? '' : cwJsonStoreDbRead($key);
    }
    if (!is_file($path)) { return ''; }
    $raw = @file_get_contents($path);
    return $raw === false ? '' : (string)$raw;
}

function cwJsonStoreWrite(string $path, string $payload): bool
{
    if ($payload === '') { return false; }
    if (cwJsonStoreIsDb()) {
        $key = cwJsonStoreKey($path);
        return $key !== null && cwJsonStoreDbWrite($key, $payload);
    }

    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) { return false; }
    if (function_exists('cwJsonNeedsAes') && cwJsonNeedsAes($path)) { @chmod($dir, 0700); }
    $tmp = $path . '.tmp' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $payload) === false) { @unlink($tmp); return false; }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    @chmod($path, 0600);
    return true;
}

function cwJsonStoreExists(string $path): bool
{
    if (cwJsonStoreIsDb()) {
        $key = cwJsonStoreKey($path);
        return $key !== null && cwJsonStoreDbExists($key);
    }
    return is_file($path);
}

function cwJsonStoreDelete(string $path): bool
{
    if (cwJsonStoreIsDb()) {
        $key = cwJsonStoreKey($path);
        return $key !== null && cwJsonStoreDbDelete($key);
    }
    return !is_file($path) || @unlink($path);
}

function cwJsonStoreMove(string $old, string $new): bool
{
    if ($old === $new) { return true; }
    $raw = cwJsonStoreRead($old);
    if ($raw === '') { return false; }
    if (cwAtRestIsEncrypted($raw)) {
        $dec = cwAtRestDecode($raw, $old);
        if (!is_string($dec)) { return false; }
        $data = json_decode($dec, true);
        if (!is_array($data)) { return false; }
        if (cwJsonNeedsAes($new)) {
            $enc = cwAtRestJsonEncode($dec, $new);
            if (!is_string($enc) || $enc === '' || !cwJsonStoreWrite($new, $enc)) { return false; }
        } else {
            if (!cwJsonStoreWrite($new, $dec)) { return false; }
        }
    } else {
        if (!cwJsonStoreWrite($new, $raw)) { return false; }
    }
    cwJsonStoreDelete($old);
    return true;
}

function cwJsonStoreList(string $dir): array
{
    $rel = cwJsonStoreKey(rtrim($dir, '/') . '/x');
    if ($rel === null) { return []; }
    $prefix = rtrim(str_replace('/x', '', $rel), '/');

    if (cwJsonStoreIsDb()) {
        return array_map('cwJsonStorePath', cwJsonStoreDbKeys($prefix));
    }
    $out = [];
    foreach (glob(rtrim($dir, '/') . '/*.json') ?: [] as $f) {
        if (is_file($f)) { $out[] = $f; }
    }
    return $out;
}

/**
 * 按 updated_at 倒序取最近若干条实体，避免百万级目录全量 list + 逐条解密。
 */
function cwJsonStoreLatest(string $dir, int $limit = 20, string $excludeSuffix = '.comments'): array
{
    if (!cwJsonStoreIsDb() || $limit <= 0) { return []; }
    $probe = rtrim($dir, '/') . '/x.json';
    $key = cwJsonStoreKey($probe);
    if ($key === null) { return []; }
    $spec = cwJsonStoreSpec($key);
    if ($spec === null) { return []; }
    [$table, $col] = $spec;
    $prefix = rtrim(substr($key, 0, -strlen('x.json')), '/');
    $pdo = cwJsonStorePdo();
    if (!$pdo) { return []; }
    try {
        $sql = "SELECT {$col} AS row_key FROM {$table}";
        $where = [];
        if ($excludeSuffix !== '' && $table === 'cw_posts') {
            $where[] = "{$col} NOT LIKE ?";
        }
        if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
        $sql .= ' ORDER BY updated_at DESC LIMIT ' . $limit;
        $st = $pdo->prepare($sql);
        if ($where) { $st->execute(['%' . $excludeSuffix]); } else { $st->execute(); }
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $row) {
            $out[] = cwJsonStorePath(($prefix !== '' ? $prefix . '/' : '') . $row . '.json');
        }
        return $out;
    } catch (Throwable $e) {
        $GLOBALS['cwJsonStoreError'] = $e->getMessage();
        return [];
    }
}

function cwJsonStoreCount(string $dir): int
{
    if (cwJsonStoreIsDb()) {
        $rel = cwJsonStoreKey(rtrim($dir, '/') . '/x');
        if ($rel === null) { return 0; }
        return count(cwJsonStoreDbKeys(rtrim(str_replace('/x', '', $rel), '/'))); 
    }
    return count(glob(rtrim($dir, '/') . '/*.json') ?: []);
}
