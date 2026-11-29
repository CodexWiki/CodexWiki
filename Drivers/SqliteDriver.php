<?php
declare(strict_types=1);

class SqliteDriver implements WikiDriver
{
    private PDO $pdo;
    private string $dbFile;

    public function __construct(array $cfg)
    {
        $this->dbFile = $cfg['sqlite']['file'] ?? (CODEX_ROOT . '/Data/codexwiki.sqlite');
        $dir = dirname($this->dbFile);
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        $this->pdo = new PDO('sqlite:' . $this->dbFile, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES    => false,
        ]);
        $this->pdo->exec('PRAGMA journal_mode = WAL');
        $this->pdo->exec('PRAGMA busy_timeout = 5000');
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->pdo->exec('PRAGMA trusted_schema = OFF');
        $this->pdo->exec('PRAGMA secure_delete = ON');
        $this->ensureSchema();
    }

    public function ensureSchema(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS pages (
            title      TEXT PRIMARY KEY,
            content    TEXT NOT NULL DEFAULT \'\',
            author     TEXT NOT NULL DEFAULT \'\',
            updated_at TEXT NOT NULL DEFAULT \'\'
        )');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS history (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            title      TEXT NOT NULL,
            content    TEXT NOT NULL,
            author     TEXT NOT NULL DEFAULT \'\',
            created_at TEXT NOT NULL DEFAULT \'\'
        )');
        try { $this->pdo->exec("ALTER TABLE history ADD COLUMN summary TEXT NOT NULL DEFAULT ''"); } catch (\Throwable $ex) {}
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_history_title ON history(title)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_history_title_time ON history(title, created_at)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_history_time ON history(created_at)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_pages_updated ON pages(updated_at)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_pages_author ON pages(author)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS files (
            name        TEXT PRIMARY KEY,
            path        TEXT NOT NULL,
            description TEXT NOT NULL DEFAULT \'\'
        )');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS hook_registry (
            name        TEXT PRIMARY KEY,
            description TEXT NOT NULL DEFAULT \'\',
            signature   TEXT NOT NULL DEFAULT \'\',
            source      TEXT NOT NULL DEFAULT \'core\',
            enabled     INTEGER NOT NULL DEFAULT 1,
            updated_at  TEXT NOT NULL DEFAULT \'\'
        )');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_hook_registry_enabled ON hook_registry(enabled)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_hook_registry_source ON hook_registry(source)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_hook_registry_updated ON hook_registry(updated_at)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS cw_search_tokens (
            token_hash TEXT NOT NULL,
            title      TEXT NOT NULL,
            PRIMARY KEY (token_hash, title)
        )');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_cw_search_tokens_title ON cw_search_tokens(title)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS cw_page_metrics (
            subject_hash TEXT PRIMARY KEY,
            subject      TEXT NOT NULL,
            views        INTEGER NOT NULL DEFAULT 0,
            likes        INTEGER NOT NULL DEFAULT 0,
            updated_at   TEXT NOT NULL DEFAULT \'\'
        )');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_cw_page_metrics_views ON cw_page_metrics(views)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_cw_page_metrics_likes ON cw_page_metrics(likes)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS cw_page_view_blocks (
            subject_hash TEXT NOT NULL,
            block_no     INTEGER NOT NULL,
            views        INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (subject_hash, block_no)
        )');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS cw_page_like_voters (
            subject_hash TEXT NOT NULL,
            username     TEXT NOT NULL,
            block_no     INTEGER NOT NULL DEFAULT 0,
            created_at   TEXT NOT NULL DEFAULT \'\',
            PRIMARY KEY (subject_hash, username)
        )');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_cw_page_like_voters_block ON cw_page_like_voters(subject_hash, block_no)');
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
                $st = $this->pdo->prepare('INSERT INTO history (title, content, author, summary, created_at) VALUES (?,?,?,?,?)');
                $st->execute([$title, $oldEnc, $author, $summary, date('Y-m-d H:i:s')]);
            }
            $st = $this->pdo->prepare('INSERT INTO pages (title, content, author, updated_at) VALUES (?,?,?,?)
                ON CONFLICT(title) DO UPDATE SET content = excluded.content,
                                                 author = excluded.author,
                                                 updated_at = excluded.updated_at');
            $st->execute([$title, $newEnc, $author, date('Y-m-d H:i:s')]);
            $this->searchIndexSync($title, $content);
            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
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
        $v = $st->fetchColumn();
        return $v === false ? '' : $this->dec((string)$v);
    }

    public function uploadFile(string $filename, string $tmpPath, string $desc): string
    {
        $dest = CODEX_ROOT . '/Data/Images/' . $filename;
        if (!is_dir(dirname($dest))) { @mkdir(dirname($dest), 0755, true); }
        if (!@move_uploaded_file($tmpPath, $dest)) { return ''; }
        $st = $this->pdo->prepare('INSERT INTO files (name, path, description) VALUES (?,?,?)
            ON CONFLICT(name) DO UPDATE SET description = excluded.description');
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
        $st = $this->pdo->prepare('INSERT OR IGNORE INTO cw_search_tokens (token_hash, title) VALUES (?,?)');
        foreach ($tokens as $token) {
            $st->execute([cwSearchTokenHash($token), $title]);
        }
    }

    private function searchIndexDelete(string $title): void
    {
        $this->pdo->prepare('DELETE FROM cw_search_tokens WHERE title = ?')->execute([$title]);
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
            $insert = $this->pdo->prepare('INSERT OR IGNORE INTO cw_search_tokens (token_hash, title) VALUES (?,?)');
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
            $st = $this->pdo->prepare('INSERT INTO hook_registry (name, description, signature, source, enabled, updated_at) VALUES (?,?,?,?,?,?)');
            $now = date('c');
            foreach ($clean as $row) {
                $st->execute([$row['name'], $row['description'], $row['signature'], $row['source'], $row['enabled'], $now]);
            }
            $this->pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            return false;
        }
    }
}
