<?php
declare(strict_types=1);

class SqlDriver implements WikiDriver
{
    private PDO $pdo;

    public function __construct(array $cfg)
    {
        $c = $cfg['sql'];
        $port = (int)($c['port'] ?? 3306);
        $dsn = "mysql:host={$c['host']};port={$port};dbname={$c['dbname']};charset={$c['charset']}";
        $this->pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->ensureSchema();
    }

    public function ensureSchema(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS pages (
            title      VARCHAR(255) PRIMARY KEY,
            content    MEDIUMTEXT NOT NULL,
            author     VARCHAR(100) NOT NULL DEFAULT '',
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS history (
            id         INT AUTO_INCREMENT PRIMARY KEY,
            title      VARCHAR(255) NOT NULL,
            content    MEDIUMTEXT NOT NULL,
            author     VARCHAR(100) NOT NULL DEFAULT '',
            summary    VARCHAR(500) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_history_title (title)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        try { $this->pdo->exec("ALTER TABLE history ADD COLUMN summary VARCHAR(500) NOT NULL DEFAULT ''"); } catch (\Throwable $e) {}
        
        foreach ([
            'CREATE INDEX idx_pages_updated ON pages (updated_at)',
            'CREATE INDEX idx_pages_author ON pages (author)',
            'CREATE INDEX idx_history_title_time ON history (title, created_at)',
            'CREATE INDEX idx_history_time ON history (created_at)',
        ] as $sql) { try { $this->pdo->exec($sql); } catch (\Throwable $e) {} }
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS files (
            name        VARCHAR(255) PRIMARY KEY,
            path        VARCHAR(500) NOT NULL,
            description TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hook_registry (
            name        VARCHAR(120) PRIMARY KEY,
            description VARCHAR(500) NOT NULL DEFAULT '',
            signature   VARCHAR(255) NOT NULL DEFAULT '',
            source      VARCHAR(32) NOT NULL DEFAULT 'core',
            enabled     TINYINT(1) NOT NULL DEFAULT 1,
            updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        foreach ([
            'CREATE INDEX idx_hook_registry_enabled ON hook_registry (enabled)',
            'CREATE INDEX idx_hook_registry_source ON hook_registry (source)',
            'CREATE INDEX idx_hook_registry_updated ON hook_registry (updated_at)',
        ] as $sql) { try { $this->pdo->exec($sql); } catch (\Throwable $e) {} }
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS cw_search_tokens (
            token_hash CHAR(64) NOT NULL,
            title      VARCHAR(255) NOT NULL,
            PRIMARY KEY (token_hash, title),
            KEY idx_cw_search_tokens_title (title)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS cw_page_metrics (
            subject_hash CHAR(64) PRIMARY KEY,
            subject      VARCHAR(255) NOT NULL,
            views        BIGINT NOT NULL DEFAULT 0,
            likes        BIGINT NOT NULL DEFAULT 0,
            updated_at   DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        foreach ([
            'CREATE INDEX idx_cw_page_metrics_views ON cw_page_metrics (views)',
            'CREATE INDEX idx_cw_page_metrics_likes ON cw_page_metrics (likes)',
        ] as $sql) { try { $this->pdo->exec($sql); } catch (\Throwable $e) {} }
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS cw_page_view_blocks (
            subject_hash CHAR(64) NOT NULL,
            block_no     INT NOT NULL,
            views        INT NOT NULL DEFAULT 0,
            PRIMARY KEY (subject_hash, block_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS cw_page_like_voters (
            subject_hash CHAR(64) NOT NULL,
            username     VARCHAR(255) NOT NULL,
            block_no     INT NOT NULL DEFAULT 0,
            created_at   DATETIME NOT NULL,
            PRIMARY KEY (subject_hash, username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        foreach ([
            'CREATE INDEX idx_cw_page_like_voters_block ON cw_page_like_voters (subject_hash, block_no)',
        ] as $sql) { try { $this->pdo->exec($sql); } catch (\Throwable $e) {} }
    }

    private function enc(string $plain): string
    {
        $enc = cwPageEncode($plain);
        if (!is_string($enc) || $enc === '') {
            throw new RuntimeException((string)($GLOBALS['cwAtRestError'] ?? '词条加密失败'));
        }
        return $enc;
    }

    private function dec(string $stored): string
    {
        if ($stored === '') { return ''; }
        if (function_exists('cwAtRestIsEncrypted') && cwAtRestIsEncrypted($stored)) {
            $plain = cwPageDecode($stored);
            return is_string($plain) ? $plain : '';
        }
        return $stored;
    }

    public function readPage(string $title): string
    {
        $st = $this->pdo->prepare('SELECT content FROM pages WHERE title = ? LIMIT 1');
        $st->execute([$title]);
        $v = $st->fetchColumn();
        return $v === false ? '' : $this->dec((string)$v);
    }

    public function savePage(string $title, string $content, string $author, string $summary = ''): bool
    {
        try {
            $newEnc = $this->enc($content);
        } catch (Throwable $e) {
            $GLOBALS['cwSaveError'] = $e->getMessage();
            return false;
        }

        $this->pdo->beginTransaction();
        try {
            $old = $this->readPage($title);
            if ($old !== '') {
                $oldEnc = $this->enc($old);
                $st = $this->pdo->prepare('INSERT INTO history (title, content, author, summary, created_at) VALUES (?,?,?,?,NOW())');
                $st->execute([$title, $oldEnc, $author, $summary]);
            }

            $st = $this->pdo->prepare('REPLACE INTO pages (title, content, author, updated_at) VALUES (?,?,?,NOW())');
            $st->execute([$title, $newEnc, $author]);
            $this->searchIndexSync($title, $content);
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollBack();
            $GLOBALS['cwSaveError'] = $e->getMessage();
            return false;
        }
    }


    /** 导入历史修订：保留原时间与作者，已存在则跳过。 */
    public function importRevision(string $title, string $content, string $author, string $summary, int $createdAt): bool
    {
        $title = trim($title);
        if ($title === '' || $createdAt <= 0) { return false; }
        $at = date('Y-m-d H:i:s', $createdAt);
        $st = $this->pdo->prepare('SELECT 1 FROM history WHERE title = ? AND created_at = ? LIMIT 1');
        $st->execute([$title, $at]);
        if ($st->fetchColumn()) { return false; }
        $enc = $this->enc($content);
        $ins = $this->pdo->prepare('INSERT INTO history (title, content, author, summary, created_at) VALUES (?,?,?,?,?)');
        return (bool)$ins->execute([$title, $enc, $author, $summary, $at]);
    }

    public function getHistory(string $title): array
    {
        $st = $this->pdo->prepare('SELECT id, author, created_at FROM history WHERE title = ? ORDER BY id DESC');
        $st->execute([$title]);
        return $st->fetchAll();
    }

    public function readRevision(string $title, int $revId): string
    {
        $st = $this->pdo->prepare('SELECT content FROM history WHERE id = ? AND title = ?');
        $st->execute([$revId, $title]);
        return $this->dec((string)($st->fetchColumn() ?: ''));
    }

    public function uploadFile(string $filename, string $tmpPath, string $desc): string
    {
        $dest = CODEX_ROOT . '/Data/Images/' . $filename;
        move_uploaded_file($tmpPath, $dest);
        $st = $this->pdo->prepare('INSERT INTO files (name, path, description) VALUES (?,?,?)');
        $st->execute([$filename, '/Data/Images/' . $filename, $desc]);
        return '/Data/Images/' . $filename;
    }

    public function search(string $keyword): array
    {
        $keyword = trim($keyword);
        if ($keyword === '') { return []; }
        if (!function_exists('cwSearchTokenHash')) { @require_once CODEX_ROOT . '/Code/search_rank.php'; }
        try {
            $st = $this->pdo->prepare('SELECT title FROM cw_search_tokens WHERE token_hash = ? LIMIT 5000');
            $st->execute([cwSearchTokenHash($keyword)]);
            $hits = $st->fetchAll(PDO::FETCH_COLUMN);
            if ($hits) { return array_values(array_map('strval', $hits)); }
            static $hasIndex = null;
            if ($hasIndex === null) {
                $hasIndex = (int)$this->pdo->query('SELECT COUNT(*) FROM cw_search_tokens')->fetchColumn();
            }
            if ($hasIndex > 0) { return []; }
        } catch (Throwable $e) {
            // 旧库还没有检索表时回退到全量扫描。
        }
        return $this->searchLegacy($keyword);
    }

    private function searchLegacy(string $keyword): array
    {
        $rows = $this->pdo->query('SELECT title, content FROM pages')->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $title = (string)$r['title'];
            $text  = $this->dec((string)$r['content']);
            $hit = function_exists('mb_stripos')
                ? (mb_stripos($title, $keyword) !== false || mb_stripos($text, $keyword) !== false)
                : (stripos($title, $keyword) !== false || stripos($text, $keyword) !== false);
            if ($hit) { $out[] = $title; }
        }
        return $out;
    }

    private function searchIndexSync(string $title, string $content): void
    {
        if (!function_exists('cwSearchTokenize')) { @require_once CODEX_ROOT . '/Code/search_rank.php'; }
        $this->pdo->prepare('DELETE FROM cw_search_tokens WHERE title = ?')->execute([$title]);
        $tokens = cwSearchTokenize($content);
        if (!$tokens) { return; }
        $st = $this->pdo->prepare('INSERT IGNORE INTO cw_search_tokens (token_hash, title) VALUES (?,?)');
        foreach ($tokens as $token) {
            $st->execute([cwSearchTokenHash($token), $title]);
        }
    }

    private function searchIndexDelete(string $title): void
    {
        $st = $this->pdo->prepare('DELETE FROM cw_search_tokens WHERE title = ?');
        $st->execute([$title]);
    }

public function listRecent(int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));
        $st = $this->pdo->prepare("SELECT title, LENGTH(content) AS size, updated_at FROM pages ORDER BY updated_at DESC LIMIT ?");
        $st->bindValue(1, $limit, PDO::PARAM_INT);
        $st->execute();
        $out = [];
        while (($r = $st->fetch()) !== false) {
            $out[] = ['title' => (string)$r['title'],
                      'time'  => strtotime((string)$r['updated_at']) ?: time(),
                      'size'  => (int)$r['size']];
        }
        return $out;
    }

    public function listPages(): array
    {
        $st = $this->pdo->query("SELECT title, LENGTH(content) AS size, updated_at FROM pages");
        $out = [];
        while (($r = $st->fetch()) !== false) {
            $out[] = ['title' => (string)$r['title'],
                      'time'  => strtotime((string)$r['updated_at']) ?: time(),
                      'size'  => (int)$r['size']];
        }
        return $out;
    }

    public function listPagesChunk(int $offset, int $limit, string $prefix = ''): array
    {
        $offset = max(0, $offset);
        $limit = max(1, min(500, $limit));
        $sql = "SELECT title, LENGTH(content) AS size, updated_at FROM pages";
        if ($prefix !== '') { $sql .= ' WHERE title LIKE ?'; }
        $sql .= ' ORDER BY title LIMIT ? OFFSET ?';
        $st = $this->pdo->prepare($sql);
        $p = 1;
        if ($prefix !== '') { $st->bindValue($p++, $prefix . '%', PDO::PARAM_STR); }
        $st->bindValue($p++, $limit, PDO::PARAM_INT);
        $st->bindValue($p, $offset, PDO::PARAM_INT);
        $st->execute();
        $out = [];
        while (($r = $st->fetch()) !== false) {
            $out[] = ['title' => (string)$r['title'],
                      'time'  => strtotime((string)$r['updated_at']) ?: time(),
                      'size'  => (int)$r['size']];
        }
        return $out;
    }

    public function pageInitials(): array
    {
        $rows = $this->pdo->query("SELECT DISTINCT SUBSTR(title, 1, 1) AS ch FROM pages ORDER BY ch")->fetchAll(PDO::FETCH_COLUMN);
        $out = [];
        foreach ($rows as $ch) {
            $ch = mb_strtoupper((string)$ch);
            if ($ch !== '') { $out[$ch] = true; }
        }
        return array_keys($out);
    }

    public function revisionMeta(string $title): array
    {
        $st = $this->pdo->prepare("SELECT id, content, created_at, summary, author
                                   FROM history WHERE title = ? ORDER BY id DESC");
        $st->execute([$title]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[] = ['rev' => (int)$r['id'],
                      'time' => strtotime((string)$r['created_at']) ?: time(),
                      'size' => strlen($this->dec((string)$r['content'])),
                      'summary' => (string)($r['summary'] ?? ''),
                      'author' => (string)($r['author'] ?? '')];
        }
        return $out;
    }

    public function countPages(string $prefix = ''): int
    {
        if ($prefix !== '') {
            $st = $this->pdo->prepare('SELECT COUNT(*) FROM pages WHERE title LIKE ?');
            $st->execute([$prefix . '%']);
            return (int)$st->fetchColumn();
        }
        return (int)$this->pdo->query('SELECT COUNT(*) FROM pages')->fetchColumn();
    }

    public function countRevisions(): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM history')->fetchColumn();
    }

    public function deletePage(string $title): bool
    {
        $st = $this->pdo->prepare('SELECT 1 FROM pages WHERE title = ? LIMIT 1');
        $st->execute([$title]);
        if ($st->fetchColumn() === false) { return false; }

        $this->pdo->beginTransaction();
        try {
            $h = $this->pdo->prepare('DELETE FROM history WHERE title = ?');
            $h->execute([$title]);
            $this->searchIndexDelete($title);
            $p = $this->pdo->prepare('DELETE FROM pages WHERE title = ?');
            $p->execute([$title]);
            $this->pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            return false;
        }
    }

    public function rebuildIndex(): bool
    {
        if (!function_exists('cwSearchTokenize')) { @require_once CODEX_ROOT . '/Code/search_rank.php'; }
        try {
            $this->pdo->exec('DELETE FROM cw_search_tokens');
            $last = '';
            $insert = $this->pdo->prepare('INSERT IGNORE INTO cw_search_tokens (token_hash, title) VALUES (?,?)');
            while (true) {
                $st = $this->pdo->prepare('SELECT title, content FROM pages WHERE title > ? ORDER BY title LIMIT 1000');
                $st->execute([$last]);
                $rows = $st->fetchAll();
                if (!$rows) { break; }
                $this->pdo->beginTransaction();
                foreach ($rows as $r) {
                    $title = (string)$r['title'];
                    $plain = $this->dec((string)$r['content']);
                    if ($plain !== '') {
                        foreach (cwSearchTokenize($plain) as $token) {
                            $insert->execute([cwSearchTokenHash($token), $title]);
                        }
                    }
                    $last = $title;
                }
                $this->pdo->commit();
            }
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            $GLOBALS['cwSaveError'] = $e->getMessage();
            return false;
        }
    }

    public function ensureHookRegistry(): bool
    {
        $this->ensureSchema();
        return true;
    }

    public function getHookRegistry(): array
    {
        $rows = $this->pdo->query('SELECT name, description, signature, source, enabled FROM hook_registry ORDER BY name')->fetchAll();
        foreach ($rows as &$row) { $row['enabled'] = (int)($row['enabled'] ?? 0); }
        return $rows;
    }

    public function saveHookRegistry(array $rows): bool
    {
        $clean = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $name = trim((string)($row['name'] ?? ''));
            if ($name === '' || !preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,79}$/', $name)) { continue; }
            $clean[] = [
                'name' => $name,
                'description' => (string)($row['description'] ?? ''),
                'signature' => (string)($row['signature'] ?? ''),
                'source' => (string)($row['source'] ?? 'core'),
                'enabled' => !empty($row['enabled']) ? 1 : 0,
            ];
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec('DELETE FROM hook_registry');
            $st = $this->pdo->prepare('INSERT INTO hook_registry (name, description, signature, source, enabled) VALUES (?,?,?,?,?)');
            foreach ($clean as $row) {
                $st->execute([$row['name'], $row['description'], $row['signature'], $row['source'], $row['enabled']]);
            }
            $this->pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            return false;
        }
    }
}
