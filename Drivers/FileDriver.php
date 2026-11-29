<?php
declare(strict_types=1);

class FileDriver implements WikiDriver
{
    private array $cfg;
    private string $revDir;
    private string $histDir;
    private string $currentDir;
    private string $imgDir;
    private string $thumbDir;
    private string $indexFile;
    private string $suffix;

    public function __construct(array $cfg)
    {
        $this->cfg       = $cfg;
        $this->revDir    = CODEX_ROOT . '/Data/Revisions/Wikiword';
        $this->histDir   = CODEX_ROOT . '/Data/Revisions/history';
        $this->currentDir = CODEX_ROOT . '/Data/Revisions/current';
        $this->imgDir    = CODEX_ROOT . '/Data/Images';
        $this->thumbDir  = CODEX_ROOT . '/Data/Images/thumb';
        $this->indexFile = CODEX_ROOT . '/' . ($cfg['file']['index_file'] ?? 'Data/Index/invert.index');
        $this->suffix     = $cfg['file']['rev_suffix'] ?? '.g';
    }

    private function atomicWrite(string $path, string $data): bool
    {
        if (is_link($path)) { return false; }
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) { return false; }
        $tmp = $path . '.tmp' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $data, LOCK_EX) === false) { @unlink($tmp); return false; }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
        @chmod($path, 0600);
        clearstatcache(true, $path);
        return true;
    }

    private function safeTitle(string $title): bool
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title, 'UTF-8') > 200) { return false; }
        if (preg_match('/[\x00-\x1F\x7F]/u', $title)) { return false; }
        return true;
    }

    private function indexDir(): string
    {
        return CODEX_ROOT . '/Data/Index/invert';
    }

    private function sidecarDir(): string
    {
        return CODEX_ROOT . '/Data/Index/pages';
    }

    private function shardsReady(): bool
    {
        $m = CODEX_ROOT . '/Data/Index/invert-v2.json';
        if (is_link($m) || !is_file($m)) { return false; }
        $d = json_decode((string)@file_get_contents($m), true);
        return is_array($d) && (int)($d['v'] ?? 0) === 2 && is_dir($this->indexDir()) && !is_link($this->indexDir());
    }

    private function shardPath(string $token): string
    {
        return $this->indexDir() . '/' . substr(hash('sha256', $token), 0, 2) . '.idx';
    }

    private function shardRead(string $token): array
    {
        $p = $this->shardPath($token);
        if (!is_file($p) || is_link($p)) { return []; }
        $d = cwIndexRead($p);
        return is_array($d) ? $d : [];
    }

    private function shardWrite(string $bucket, array $data): bool
    {
        $p = $this->indexDir() . '/' . $bucket . '.idx';
        if (!$data) { if (is_file($p)) { @unlink($p); } return true; }
        $enc = cwIndexWrite($data);
        return $enc !== '' && $this->atomicWrite($p, $enc);
    }

    private function migrateLegacyIndex(): bool
    {
        if ($this->shardsReady()) { return true; }
        if (is_link($this->indexFile) || !is_file($this->indexFile)) { return false; }
        $lockFile = CODEX_ROOT . '/Data/Index/.shards.lock';
        $lh = @fopen($lockFile, 'c');
        if ($lh) { flock($lh, LOCK_EX); }
        try {
            if ($this->shardsReady()) { return true; }
            $index = cwIndexRead($this->indexFile);
            if (!is_array($index)) { return false; }
            if (is_link($this->indexDir()) || is_link($this->sidecarDir())) { return false; }
            if (!is_dir($this->indexDir())) { @mkdir($this->indexDir(), 0700, true); }
            if (!is_dir($this->sidecarDir())) { @mkdir($this->sidecarDir(), 0700, true); }

            $buckets = [];
            $sidecars = [];
            $tokenCount = 0;
            foreach ($index as $token => $titles) {
                $token = (string)$token;
                if ($token === '' || !is_array($titles)) { continue; }
                $bucket = substr(hash('sha256', $token), 0, 2);
                if (!isset($buckets[$bucket][$token])) { $buckets[$bucket][$token] = []; $tokenCount++; }
                foreach ($titles as $title) {
                    $title = (string)$title;
                    if ($title === '') { continue; }
                    if (!in_array($title, $buckets[$bucket][$token], true)) { $buckets[$bucket][$token][] = $title; }
                    $sidecars[$title][] = $token;
                }
            }

            foreach (glob($this->indexDir() . '/*.idx') ?: [] as $old) { @unlink($old); }
            foreach ($buckets as $bucket => &$data) {
                foreach ($data as $token => $titles) {
                    sort($titles, SORT_NATURAL | SORT_FLAG_CASE);
                    $data[$token] = array_values(array_unique($titles));
                }
                if (!$this->shardWrite((string)$bucket, $data)) { return false; }
            }
            unset($data);

            foreach ($sidecars as $title => $tokens) {
                $this->sidecarWrite((string)$title, array_values(array_unique($tokens)));
            }

            $manifest = json_encode(['v' => 2, 'time' => time(), 'buckets' => count($buckets), 'tokens' => $tokenCount], JSON_UNESCAPED_UNICODE);
            if (!is_string($manifest) || !$this->atomicWrite(CODEX_ROOT . '/Data/Index/invert-v2.json', $manifest)) { return false; }
            @unlink($this->indexFile);
            return true;
        } finally {
            if ($lh) { flock($lh, LOCK_UN); fclose($lh); }
        }
    }

    private function tokens(string $content): array
    {
        if (!function_exists('cwWikiToPlainText')) { @require_once CODEX_ROOT . '/Code/export_formats.php'; }
        $plain = function_exists('cwWikiToPlainText') ? cwWikiToPlainText($content) : $content;
        preg_match_all('/[\p{Han}]+|[A-Za-z0-9_]+/u', $plain, $m);
        $out = [];
        foreach (($m[0] ?? []) as $chunk) {
            $chunk = is_string($chunk) ? $chunk : '';
            if ($chunk === '') { continue; }
            if (preg_match('/^\p{Han}+$/u', $chunk) === 1) {
                $len = mb_strlen($chunk);
                if ($len === 1) { $out[$chunk] = true; continue; }
                for ($i = 0; $i + 1 < $len; $i++) { $out[mb_substr($chunk, $i, 2)] = true; }
            } else {
                $out[mb_strtolower($chunk)] = true;
            }
        }
        return array_map('strval', array_keys($out));
    }

    private function sidecarPath(string $title): string
    {
        return $this->sidecarDir() . '/' . md5($title) . '.tokens';
    }

    private function sidecarRead(string $title): array
    {
        $p = $this->sidecarPath($title);
        if (!is_file($p) || is_link($p)) { return []; }
        $raw = @file_get_contents($p);
        if ($raw === false || $raw === '') { return []; }
        $plain = cwAtRestIsEncrypted($raw) ? cwAtRestDecode($raw) : $raw;
        $d = is_string($plain) ? json_decode($plain, true) : null;
        return is_array($d) ? array_values(array_filter($d, 'is_string')) : [];
    }

    private function sidecarWrite(string $title, array $tokens): bool
    {
        $enc = cwIndexWrite(array_values(array_unique($tokens)));
        return $enc !== '' && $this->atomicWrite($this->sidecarPath($title), $enc);
    }

    private function slug(string $title): string
    {
        
        
        return str_replace(
            ['%', '/', '\\', '*', '?', '[', ']'],
            ['%25', '%2F', '%5C', '%2A', '%3F', '%5B', '%5D'],
            $title
        );
    }

    private function unslug(string $name): string
    {
        
        
        return str_replace(
            ['%5C', '%2F', '%2A', '%3F', '%5B', '%5D', '%25'],
            ['\\', '/', '*', '?', '[', ']', '%'],
            $name
        );
    }

    private function lockFor(string $title, int $mode = LOCK_EX)
    {
        $lockFile = sys_get_temp_dir() . '/codexwiki_' . md5($this->revDir . '|' . $title) . '.lock';
        $h = @fopen($lockFile, 'c');
        if (!$h) { return null; }
        if (!flock($h, $mode)) { fclose($h); return null; }
        return $h;
    }

    private function unlock($h): void
    {
        if (is_resource($h)) { flock($h, LOCK_UN); fclose($h); }
    }

    public function readPage(string $title): string
    {
        if (!$this->safeTitle($title)) { return ''; }
        $path = $this->revDir . '/' . $this->slug($title) . $this->suffix;
        if (!is_file($path) || is_link($path)) { return ''; }
        $h = $this->lockFor($title, LOCK_SH);
        $raw = @file_get_contents($path);
        $this->unlock($h);
        if ($raw === false) return '';
        $text = cwPageDecode($raw);
        return $text === false ? '' : $text;
    }

    public function savePage(string $title, string $content, string $author, string $summary = ''): bool
    {
        
        
        if (trim($title) === '') {
            $GLOBALS['cwSaveError'] = '词条名不能为空';
            return false;
        }
        if (mb_strlen($title, 'UTF-8') > 200) {
            $GLOBALS['cwSaveError'] = '词条名过长（上限 200 字）';
            return false;
        }
        if (!$this->safeTitle($title)) {
            $GLOBALS['cwSaveError'] = '词条名包含非法控制字符';
            return false;
        }

        $h = $this->lockFor($title, LOCK_EX);
        try {

            $path = $this->revDir . '/' . $this->slug($title) . $this->suffix;
            $prevMeta = $this->readCurrentMeta($title);
            if (is_link($path)) {
                $GLOBALS['cwSaveError'] = '目标词条是符号链接，已拒绝写入';
                return false;
            }
            $old  = '';
            if (is_file($path)) {
                $raw  = @file_get_contents($path);
                $text = ($raw === false || $raw === '') ? '' : cwPageDecode($raw);
                
                
                if ($text === false) {
                    $GLOBALS['cwSaveError'] = '原词条无法解密（'
                        . (string)($GLOBALS['cwAtRestError'] ?? '原因未知')
                        . '），为避免覆盖现有数据，本次保存已拒绝。请先恢复密钥。';
                    return false;
                }
                $old = (string)$text;
            }
            if ($old !== '') {
                $revId = time();

                $slug = $this->slug($title);
                while (is_file($this->histDir . "/{$slug}.{$revId}.g")) { $revId++; }
                $revEnc = cwPageEncode($old);
                if ($revEnc === '') {
                    $GLOBALS['cwSaveError'] = (string)($GLOBALS['cwAtRestError'] ?? '加密失败，已拒绝写入');
                    return false;
                }
                $this->atomicWrite($this->histDir . "/{$slug}.{$revId}.g", $revEnc);

                $__meta = cwMetaWrite([
                    'summary' => (string)($prevMeta['summary'] ?? ''),
                    'author'  => (string)($prevMeta['author'] ?? ''),
                    'time'    => $revId,
                ]);
                if ($__meta !== '') {
                    $this->atomicWrite($this->histDir . "/{$slug}.{$revId}.meta.json", $__meta);
                }
            }

            $enc = cwPageEncode($content);
            if ($enc === '') {
                
                $GLOBALS['cwSaveError'] = (string)($GLOBALS['cwAtRestError'] ?? '加密失败，已拒绝写入');
                return false;
            }
            $ok = $this->atomicWrite($path, $enc);

            
            
            if (!$ok) {
                $GLOBALS['cwSaveError'] = '写入磁盘失败，词条未保存';
                return false;
            }

            $__curMeta = cwMetaWrite([
                'summary' => $summary,
                'author'  => $author,
                'time'    => time(),
            ]);
            if ($__curMeta !== '') {
                $this->atomicWrite($this->currentMetaPath($title), $__curMeta);
            }

            $this->updateIndex($title, $content, $old);
            return true;
        } finally {
            $this->unlock($h);
        }
    }

    public function getHistory(string $title): array
    {
        if (!$this->safeTitle($title)) { return []; }
        $files = glob($this->histDir . "/" . $this->slug($title) . ".*.g") ?: [];
        $files = array_values(array_filter($files, fn($f) => is_file($f) && !is_link($f)));
        rsort($files);
        return $files;
    }

    public function readRevision(string $title, int $revId): string
    {
        if (!$this->safeTitle($title) || $revId <= 0) { return ''; }
        $path = $this->histDir . "/" . $this->slug($title) . ".{$revId}.g";
        if (!is_file($path) || is_link($path)) return '';
        
        
        $raw = @file_get_contents($path);
        if ($raw === false) return '';
        $text = cwPageDecode($raw);
        return is_string($text) ? $text : '';
    }

    public function uploadFile(string $filename, string $tmpPath, string $desc): string
    {
        $filename = basename(str_replace('\\', '/', $filename));
        $ext = strtolower((string)pathinfo($filename, PATHINFO_EXTENSION));
        if ($filename === ''
            || strpos($filename, '..') !== false
            || preg_match('#[/\\\\]#', $filename)
            || !preg_match('/^[\p{L}\p{N}_.-]+$/u', $filename)
            || !in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)) {
            return '';
        }
        if (!is_dir($this->imgDir))  { @mkdir($this->imgDir, 0755, true); }
        if (!is_dir($this->thumbDir)) { @mkdir($this->thumbDir, 0755, true); }

        $dest = $this->imgDir . '/' . $filename;
        if (!move_uploaded_file($tmpPath, $dest) && !@rename($tmpPath, $dest)) { return ''; }
        @chmod($dest, 0600);

        $size = (int)@filesize($dest);
        if ($size <= 0 || $size > 12 * 1024 * 1024) { @unlink($dest); return ''; }
        $info = @getimagesize($dest);
        $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
        $allowedMime = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
        if (!$info || !in_array($mime, $allowedMime, true)) { @unlink($dest); return ''; }

        $this->makeThumb($dest, $this->thumbDir . '/' . $filename, (int)($this->cfg['thumb_max_long'] ?? 240));
        @chmod($this->thumbDir . '/' . $filename, 0600);

        $metaFile = CODEX_ROOT . '/Data/Images/.upload-meta.json';
        $meta = function_exists('cwImageMetaRead') ? cwImageMetaRead($metaFile) : (is_file($metaFile) ? (json_decode((string)file_get_contents($metaFile), true) ?: []) : []);
        if (!is_array($meta)) { $meta = []; }
        $meta[$filename] = [
            'size'    => $size,
            'width'   => $info[0] ?? null,
            'height'  => $info[1] ?? null,
            'mime'    => $mime,
            'desc'    => $desc,
            'time'    => time(),
            'user'    => $_SESSION['user'] ?? '匿名',
        ];
        $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (!is_string($metaJson)) { return ''; }
        if (function_exists('cwAtRestJsonEncode')) { $metaJson = cwAtRestJsonEncode($metaJson, $metaFile); }
        $this->atomicWrite($metaFile, $metaJson);

        return 'Data/Images/' . $filename;
    }

    private function makeThumb(string $src, string $dest, int $maxLong): void
    {
        if (strtolower(pathinfo($src, PATHINFO_EXTENSION)) === 'svg') return;
        if (!function_exists('imagecreatetruecolor')) return;

        $info = @getimagesize($src);
        if (!$info) return;
        if (function_exists('cwImageThumbnail')) {
            $r = cwImageThumbnail($src, $dest, 40960, max(64, min(240, $maxLong)));
            if ($r !== []) { @chmod($dest, 0644); return; }
        }
        [$w, $h] = $info;
        if ($w <= 0 || $h <= 0) return;
        if ($w > 8000 || $h > 8000 || ($w * $h) > 16000000) return;

        $scale = min(1, $maxLong / max($w, $h));
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));

        
        
        $decoders = [
            IMAGETYPE_JPEG => 'imagecreatefromjpeg',
            IMAGETYPE_PNG  => 'imagecreatefrompng',
            IMAGETYPE_GIF  => 'imagecreatefromgif',
            IMAGETYPE_WEBP => 'imagecreatefromwebp',
        ];
        $fn = $decoders[$info[2]] ?? null;
        $im = null;
        if ($fn !== null && function_exists($fn)) { $im = @$fn($src); }
        if (!$im && function_exists('imagecreatefromstring')) {
            $im = @imagecreatefromstring((string)@file_get_contents($src));
        }
        if (!$im) {
            
            $cv = trim((string)@shell_exec('command -v convert 2>/dev/null'));
            if ($cv !== '' && function_exists('exec')) {
                @exec(escapeshellarg($cv) . ' ' . escapeshellarg($src)
                    . ' -auto-orient -resize ' . $maxLong . 'x' . $maxLong
                    . ' -quality 82 ' . escapeshellarg($dest) . ' 2>/dev/null', $o, $rc);
            }
            return;
        }

        $dst = imagecreatetruecolor($nw, $nh);
        if ($info[2] === IMAGETYPE_PNG || $info[2] === IMAGETYPE_WEBP || $info[2] === IMAGETYPE_GIF) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $t = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $nw, $nh, $t);
        }
        imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $writers = [
            IMAGETYPE_JPEG => 'imagejpeg',
            IMAGETYPE_PNG  => 'imagepng',
            IMAGETYPE_GIF  => 'imagegif',
            IMAGETYPE_WEBP => 'imagewebp',
        ];
        $wfn = $writers[$info[2]] ?? null;
        if ($wfn !== null && function_exists($wfn)) {
            if ($wfn === 'imagepng') { @imagepng($dst, $dest, 6); }
            elseif ($wfn === 'imagegif') { @imagegif($dst, $dest); }
            else { @$wfn($dst, $dest, 82); }
        } else {
            @imagepng($dst, $dest, 6);
        }
    }

    public function search(string $keyword): array
    {
        $keyword = mb_strtolower(trim($keyword));
        if ($keyword === '') { return []; }
        if (!$this->shardsReady()) { $this->migrateLegacyIndex(); }
        if ($this->shardsReady()) {
            $idx = $this->shardRead($keyword);
            if (isset($idx[$keyword]) && is_array($idx[$keyword])) {
                return array_slice(array_values($idx[$keyword]), 0, 5000);
            }
            $parts = $this->tokens($keyword);
            if (count($parts) > 1) {
                $result = null;
                foreach ($parts as $part) {
                    $part = mb_strtolower($part);
                    $partIdx = $this->shardRead($part);
                    $set = isset($partIdx[$part]) && is_array($partIdx[$part]) ? array_values($partIdx[$part]) : [];
                    if ($result === null) { $result = $set; }
                    else { $result = array_values(array_intersect($result, $set)); }
                    if (!$result) { return []; }
                }
                return array_slice($result ?? [], 0, 5000);
            }
            return [];
        }
        if (!is_file($this->indexFile)) { return []; }
        $index = cwIndexRead($this->indexFile);
        return isset($index[$keyword]) && is_array($index[$keyword]) ? array_slice(array_values($index[$keyword]), 0, 5000) : [];
    }

    public function rebuildIndex(): bool
    {
        $buckets = [];
        $tokenCount = 0;
        if (is_link($this->indexDir()) || is_link($this->sidecarDir())) { return false; }
        if (!is_dir($this->indexDir())) { @mkdir($this->indexDir(), 0700, true); }
        if (!is_dir($this->sidecarDir())) { @mkdir($this->sidecarDir(), 0700, true); }

        foreach (glob($this->revDir . '/*' . $this->suffix) ?: [] as $f) {
            if (is_link($f) || !is_file($f)) { continue; }
            $title = $this->unslug(basename($f, $this->suffix));
            if (!$this->safeTitle($title)) { continue; }
            $raw = @file_get_contents($f);
            if ($raw === false) { continue; }
            $mtime = (int)@filemtime($f);
            if (function_exists('cwPlainTextFromTitle')) {
                $content = cwPlainTextFromTitle($title, $mtime, function() use ($raw) {
                    return cwPageDecode($raw);
                });
            } else {
                $content = cwPageDecode($raw);
            }
            if (!is_string($content) || $content === '') { continue; }

            $tokens = $this->tokens($content);
            $this->sidecarWrite($title, $tokens);
            foreach ($tokens as $token) {
                $bucket = substr(hash('sha256', $token), 0, 2);
                if (!isset($buckets[$bucket][$token])) { $buckets[$bucket][$token] = []; $tokenCount++; }
                if (!in_array($title, $buckets[$bucket][$token], true)) {
                    $buckets[$bucket][$token][] = $title;
                }
            }
        }

        foreach ($buckets as $bucket => &$data) {
            foreach ($data as $token => $titles) {
                $data[$token] = array_values(array_unique($titles));
                sort($data[$token], SORT_NATURAL | SORT_FLAG_CASE);
            }
        }
        unset($data);

        foreach (glob($this->indexDir() . '/*.idx') ?: [] as $old) { @unlink($old); }
        $postings = 0;
        foreach ($buckets as $bucket => $data) {
            $postings += array_sum(array_map('count', $data));
            if (!$this->shardWrite((string)$bucket, $data)) {
                $GLOBALS['cwAtRestError'] = (string)($GLOBALS['cwAtRestError'] ?? '索引分片写入失败');
                return false;
            }
        }

        $manifest = json_encode(['v' => 2, 'time' => time(), 'buckets' => count($buckets), 'tokens' => $tokenCount], JSON_UNESCAPED_UNICODE);
        if (!is_string($manifest) || !$this->atomicWrite(CODEX_ROOT . '/Data/Index/invert-v2.json', $manifest)) { return false; }
        if (is_file($this->indexFile)) { @unlink($this->indexFile); }

        cwHook('AfterIndexRebuild', [$buckets, count($buckets), $postings]);
        return true;
    }

    public function listRecent(int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));
        $rows = [];
        foreach (glob($this->revDir . '/*' . $this->suffix) ?: [] as $f) {
            if (is_link($f) || !is_file($f)) { continue; }
            $rows[] = ['title' => $this->unslug(basename($f, $this->suffix)), 'file' => $f, 'time' => (int)filemtime($f)];
        }
        usort($rows, static fn($a, $b) => $b['time'] <=> $a['time']);
        $out = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $f = (string)$row['file'];
            $out[] = [
                'title' => (string)$row['title'],
                'time'  => (int)$row['time'],
                'size'  => (int)filesize($f),
                'author' => (string)($this->readCurrentMeta((string)$row['title'])['author'] ?? ''),
            ];
        }
        return $out;
    }

    public function listPages(): array
    {
        $out = [];
        foreach (glob($this->revDir . '/*' . $this->suffix) ?: [] as $f) {
            if (is_link($f) || !is_file($f)) { continue; }
            $out[] = [
                'title' => $this->unslug(basename($f, $this->suffix)),
                'time'  => (int)filemtime($f),
                'size'  => (int)filesize($f),
                'author' => (string)($this->readCurrentMeta($this->unslug(basename($f, $this->suffix)))['author'] ?? ''),
            ];
        }
        return $out;
    }

    
    public function countPages(string $prefix = ''): int
    {
        $n = 0;
        foreach (glob($this->revDir . '/*' . $this->suffix) ?: [] as $f) {
            if (is_link($f) || !is_file($f)) { continue; }
            if ($prefix !== '') {
                $title = $this->unslug(basename($f, $this->suffix));
                if (mb_stripos($title, $prefix) !== 0) { continue; }
            }
            $n++;
        }
        return $n;
    }

    public function listPagesChunk(int $offset, int $limit, string $prefix = ''): array
    {
        static $cacheKey = '';
        static $cacheTitles = [];
        $key = $this->revDir . "\0" . $this->suffix . "\0" . $prefix;
        if ($cacheKey !== $key) {
            $titles = [];
            foreach (glob($this->revDir . '/*' . $this->suffix) ?: [] as $f) {
                if (is_link($f) || !is_file($f)) { continue; }
                $title = $this->unslug(basename($f, $this->suffix));
                if ($prefix !== '' && mb_stripos($title, $prefix) !== 0) { continue; }
                $titles[] = ['title' => $title, 'file' => $f];
            }
            usort($titles, static fn($a, $b) => strcmp((string)$a['title'], (string)$b['title']));
            $cacheTitles = $titles;
            $cacheKey = $key;
        } else {
            $titles = $cacheTitles;
        }
        $out = [];
        foreach (array_slice($titles, max(0, $offset), max(1, min(500, $limit))) as $row) {
            $title = (string)$row['title'];
            $f = (string)$row['file'];
            $out[] = [
                'title' => $title,
                'time'  => (int)filemtime($f),
                'size'  => (int)filesize($f),
                'author' => (string)($this->readCurrentMeta($title)['author'] ?? ''),
            ];
        }
        return $out;
    }

    public function pageInitials(): array
    {
        $out = [];
        foreach (glob($this->revDir . '/*' . $this->suffix) ?: [] as $f) {
            if (is_link($f) || !is_file($f)) { continue; }
            $ch = mb_strtoupper(mb_substr($this->unslug(basename($f, $this->suffix)), 0, 1));
            if ($ch !== '') { $out[$ch] = true; }
        }
        return array_keys($out);
    }

    public function deletePage(string $title): bool
    {
        if (!$this->safeTitle($title)) { return false; }
        $slug = $this->slug($title);
        $path = $this->revDir . '/' . $slug . $this->suffix;
        if (!is_file($path) || is_link($path)) { return false; }
        if (!$this->shardsReady()) { $this->migrateLegacyIndex(); }

        $h = $this->lockFor($title, LOCK_EX);
        try {
            $rawOld = @file_get_contents($path);
            $oldContent = $rawOld === false ? '' : (string)cwPageDecode($rawOld);
            $oldTokens = $this->tokens($oldContent);
            $ok = @unlink($path);
            foreach (glob($this->histDir . '/' . $slug . '.*' . $this->suffix) ?: [] as $f) {
                @unlink($f);
            }
            
            foreach (glob($this->histDir . '/' . $slug . '.*.meta.json') ?: [] as $f) {
                @unlink($f);
            }
            @unlink($this->currentMetaPath($title));
            
            if ($this->shardsReady()) {
                $this->removeFromShards($title, $oldTokens);
            } elseif (is_file($this->indexFile)) {
                $index = cwIndexRead($this->indexFile);
                foreach ($index as $w => $titles) {
                    if (is_array($titles) && in_array($title, $titles, true)) {
                        $index[$w] = array_values(array_filter($titles, fn($t) => $t !== $title));
                        if (!$index[$w]) { unset($index[$w]); }
                    }
                }
                $__enc2 = cwIndexWrite($index);
                if ($__enc2 !== '') {
                    $this->atomicWrite($this->indexFile, $__enc2);
                }
            }
            return $ok;
        } finally {
            $this->unlock($h);
        }
    }

    private function currentMetaPath(string $title): string
    {
        return $this->currentDir . '/' . $this->slug($title) . '.meta.json';
    }

    private function readCurrentMeta(string $title): array
    {
        return cwMetaReadFile($this->currentMetaPath($title));
    }

    public function revisionMeta(string $title): array
    {
        $out = [];
        foreach (glob($this->histDir . '/' . $this->slug($title) . '.*' . $this->suffix) ?: [] as $f) {
            if (preg_match('/\.(\d+)\.g$/i', $f, $m)) {
                $revId  = (int)$m[1];
                $metaF  = $this->histDir . "/" . $this->slug($title) . ".{$revId}.meta.json";
                $meta   = cwMetaReadFile($metaF);
                $out[]  = [
                    'rev'     => $revId,
                    'time'    => $revId,
                    'size'    => (int)filesize($f),
                    'summary' => (string)($meta['summary'] ?? ''),
                    'author'  => (string)($meta['author'] ?? ''),
                ];
            }
        }
        usort($out, fn($a, $b) => $b['rev'] <=> $a['rev']);
        return $out;
    }

    private function removeFromShards(string $title, array $tokens): void
    {
        if (!$tokens) { @unlink($this->sidecarPath($title)); return; }
        $lockFile = CODEX_ROOT . '/Data/Index/.shards.lock';
        $lh = @fopen($lockFile, 'c');
        if ($lh) { flock($lh, LOCK_EX); }
        try {
            $dirty = [];
            foreach ($tokens as $token) {
                $bucket = substr(hash('sha256', $token), 0, 2);
                if (!isset($dirty[$bucket])) { $dirty[$bucket] = $this->shardRead($token); }
                if (isset($dirty[$bucket][$token])) {
                    $dirty[$bucket][$token] = array_values(array_filter(
                        $dirty[$bucket][$token],
                        fn($t) => (string)$t !== $title
                    ));
                    if (!$dirty[$bucket][$token]) { unset($dirty[$bucket][$token]); }
                }
            }
            foreach ($dirty as $bucket => $data) { $this->shardWrite((string)$bucket, $data); }
            @unlink($this->sidecarPath($title));
        } finally {
            if ($lh) { flock($lh, LOCK_UN); fclose($lh); }
        }
    }

    private function updateIndex(string $title, string $content, string $oldContent = ''): void
    {
        if (!$this->shardsReady()) { $this->migrateLegacyIndex(); }
        if ($this->shardsReady()) {
            $lockFile = CODEX_ROOT . '/Data/Index/.shards.lock';
            $lh = @fopen($lockFile, 'c');
            if ($lh) { flock($lh, LOCK_EX); }
            try {
                $oldTokens = $oldContent !== '' ? $this->tokens($oldContent) : $this->sidecarRead($title);
                $newTokens = $this->tokens($content);
                $del = array_values(array_diff($oldTokens, $newTokens));
                $add = array_values(array_diff($newTokens, $oldTokens));
                $dirty = [];

                foreach ($del as $token) {
                    $bucket = substr(hash('sha256', $token), 0, 2);
                    if (!isset($dirty[$bucket])) { $dirty[$bucket] = $this->shardRead($token); }
                    if (isset($dirty[$bucket][$token])) {
                        $dirty[$bucket][$token] = array_values(array_filter(
                            $dirty[$bucket][$token],
                            fn($t) => (string)$t !== $title
                        ));
                        if (!$dirty[$bucket][$token]) { unset($dirty[$bucket][$token]); }
                    }
                }
                foreach ($add as $token) {
                    $bucket = substr(hash('sha256', $token), 0, 2);
                    if (!isset($dirty[$bucket])) { $dirty[$bucket] = $this->shardRead($token); }
                    if (!isset($dirty[$bucket][$token])) { $dirty[$bucket][$token] = []; }
                    if (!in_array($title, $dirty[$bucket][$token], true)) { $dirty[$bucket][$token][] = $title; }
                }
                foreach ($dirty as $bucket => $data) { $this->shardWrite((string)$bucket, $data); }
                $this->sidecarWrite($title, $newTokens);
                cwHook('AfterIndexUpdate', [$title, $dirty]);
            } finally {
                if ($lh) { flock($lh, LOCK_UN); fclose($lh); }
            }
            return;
        }

        $index = cwIndexRead($this->indexFile);

        cwHook('BeforeIndexUpdate', [$title, &$index, $content]);
        if (!is_array($index)) { $index = []; }

        
        
        
        if (!function_exists('cwWikiToPlainText')) {
            @require_once CODEX_ROOT . '/Code/export_formats.php';
        }
        $plain = function_exists('cwWikiToPlainText') ? cwWikiToPlainText($content) : $content;
        preg_match_all('/[\p{Han}]+|[A-Za-z0-9_]+/u', $plain, $m);

        
        
        foreach ($index as $tk => $arr) {
            if (!is_array($arr)) { continue; }
            $pos = array_search($title, $arr, true);
            if ($pos !== false) {
                unset($arr[$pos]);
                $index[$tk] = array_values($arr);
                if ($index[$tk] === []) { unset($index[$tk]); }
            }
        }

        foreach (($m[0] ?? []) as $chunk) {
            $chunk = is_string($chunk) ? $chunk : '';
            if ($chunk === '') { continue; }
            if (preg_match('/^\p{Han}+$/u', $chunk) === 1) {
                $len = mb_strlen($chunk);
                if ($len === 1) { $index[$chunk][] = $title; continue; }
                for ($i = 0; $i + 1 < $len; $i++) {
                    $tok = mb_substr($chunk, $i, 2);
                    if (!in_array($title, $index[$tok] ?? [], true)) { $index[$tok][] = $title; }
                }
            } else {
                $w = mb_strtolower($chunk);
                if (!in_array($title, $index[$w] ?? [], true)) { $index[$w][] = $title; }
            }
        }
        
        
        $__idx = cwIndexWrite($index);
        if ($__idx === '') {
            $GLOBALS['cwAtRestError'] = (string)($GLOBALS['cwAtRestError'] ?? '索引加密失败');
            return;
        }

        $ih = @fopen($this->indexFile . '.lock', 'c');
        if ($ih) { flock($ih, LOCK_EX); }
        $ok = $this->atomicWrite($this->indexFile, $__idx);
        if ($ih) { flock($ih, LOCK_UN); fclose($ih); }
        if ($ok) { cwHook('AfterIndexUpdate', [$title, $index]); }
    }

    private function hookRegistryFile(): string
    {
        return CODEX_ROOT . '/Data/System/hook_registry.json';
    }

    public function ensureHookRegistry(): bool
    {
        $f = $this->hookRegistryFile();
        if (is_file($f)) { return true; }
        $dir = dirname($f);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) { return false; }
        return $this->atomicWrite($f, json_encode(['version' => 1, 'hooks' => []], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function getHookRegistry(): array
    {
        $f = $this->hookRegistryFile();
        if (!is_file($f) || is_link($f)) { return []; }
        $d = json_decode((string)@file_get_contents($f), true);
        if (!is_array($d)) { return []; }
        $rows = $d['hooks'] ?? $d;
        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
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
        $json = json_encode(['version' => 1, 'hooks' => $clean], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return is_string($json) && $this->atomicWrite($this->hookRegistryFile(), $json);
    }
}
