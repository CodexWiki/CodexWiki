<?php
function cwDefaultConfig(): array
{
    return [
        'site_name'         => 'CodexWiki',
        'site_url'          => '',
        'site_slogan'       => '自研 PHP Wiki 引擎',
        'default_lang'      => 'zh-hans',
        'default_skin'      => 'default',
        'driver'            => 'file',
        'max_upload'        => 20971520,
        'allow_ext'         => ['png', 'jpg', 'jpeg', 'gif', 'webp'],
        'darkmode_default'  => false,
        'show_powered_by'   => true,
        'custom'            => [],

        'read_only'          => false,
        'enable_registration' => true,
        'enable_upload'      => true,
        'maintenance_notice' => '',
        'seo_description'    => '',
        'enable_cache'       => true,
        'cache_ttl'          => 3600,
    ];
}

function cwParseLooseJson(string $raw): array
{

    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);

    $clean = '';
    $len = strlen($raw);
    $i = 0;
    while ($i < $len) {
        $c = $raw[$i];

        
        
        
        if ($c === '"' || $c === "'") {
            $q = $c;
            $clean .= '"';
            $i++;
            while ($i < $len) {
                $ch = $raw[$i];
                if ($ch === '\\' && $i + 1 < $len) {
                    $nx = $raw[$i + 1];
                    if ($q === "'" && $nx === "'") { $clean .= "'"; }
                    elseif ($q === "'" && $nx === '"') { $clean .= '\\"'; }
                    else { $clean .= $ch . $nx; }
                    $i += 2;
                    continue;
                }
                if ($ch === $q) {
                    $clean .= '"';
                    $i++;
                    break;
                }
                
                if ($q === "'" && $ch === '"') { $clean .= '\\"'; $i++; continue; }
                $clean .= $ch;
                $i++;
            }
            continue;
        }

        if ($c === '/' && $i + 1 < $len && $raw[$i + 1] === '*') {
            $end = strpos($raw, '*/', $i + 2);
            $end = $end === false ? $len - 2 : $end;
            for ($k = $i; $k < $end + 2; $k++) {
                $clean .= ($raw[$k] === "\n") ? "\n" : ' ';
            }
            $i = $end + 2;
            continue;
        }

        if (($c === '/' && $i + 1 < $len && $raw[$i + 1] === '/') || $c === '#') {
            while ($i < $len && $raw[$i] !== "\n") { $clean .= ' '; $i++; }
            continue;
        }
        $clean .= $c;
        $i++;
    }

    $clean = preg_replace('/,\s*([}\]])/', '$1', $clean);

    $clean = preg_replace('/([{,]\s*)([A-Za-z_][A-Za-z0-9_\-]*)\s*:/', '$1"$2":', $clean);

    $data = json_decode($clean, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        $off = cwJsonErrorOffset($clean);
        $line = $off < 0 ? 1 : cwOffsetToLine($clean, $off);
        return [null, json_last_error_msg(), $line];
    }
    return [$data, null, 0];
}

function cwJsonErrorOffset(string $s): int
{
    $len = strlen($s);
    $i = 0;
    $failAt = -1;

    $ws = function () use ($s, $len, &$i) {
        while ($i < $len && strpbrk($s[$i], " \t\r\n") !== false) { $i++; }
    };

    $parseString = function () use ($s, $len, &$i, &$failAt) {
        if ($i >= $len || $s[$i] !== '"') { $failAt = $i; return false; }
        $i++;
        while ($i < $len) {
            $c = $s[$i];
            if ($c === '\\') { $i += 2; continue; }
            if ($c === '"') { $i++; return true; }
            if (ord($c) < 0x20) { $failAt = $i; return false; }
            $i++;
        }
        $failAt = $i;
        return false;
    };

    $parseValue = null;
    $parseValue = function () use (&$parseValue, $s, $len, &$i, &$failAt, $ws, $parseString) {
        $ws();
        if ($i >= $len) { $failAt = $i; return false; }
        $c = $s[$i];
        if ($c === '{') {
            $i++;
            $ws();
            if ($i < $len && $s[$i] === '}') { $i++; return true; }
            while (true) {
                $ws();
                if (!$parseString()) { return false; }
                $ws();
                if ($i >= $len || $s[$i] !== ':') { $failAt = $i; return false; }
                $i++;
                if (!$parseValue()) { return false; }
                $ws();
                if ($i < $len && $s[$i] === ',') { $i++; continue; }
                if ($i < $len && $s[$i] === '}') { $i++; return true; }
                $failAt = $i;
                return false;
            }
        }
        if ($c === '[') {
            $i++;
            $ws();
            if ($i < $len && $s[$i] === ']') { $i++; return true; }
            while (true) {
                if (!$parseValue()) { return false; }
                $ws();
                if ($i < $len && $s[$i] === ',') { $i++; continue; }
                if ($i < $len && $s[$i] === ']') { $i++; return true; }
                $failAt = $i;
                return false;
            }
        }
        if ($c === '"') { return $parseString(); }
        if ($c === '-' || $c === '+' || ($c >= '0' && $c <= '9')) {
            if (preg_match('/^-?\d+(\.\d+)?([eE][+-]?\d+)?/', $s, $m, 0, $i)) {
                $i += strlen($m[0]);
                return true;
            }
            $failAt = $i;
            return false;
        }
        foreach ([['true', 4], ['false', 5], ['null', 4]] as [$lit, $l]) {
            if (substr($s, $i, $l) === $lit) { $i += $l; return true; }
        }
        $failAt = $i;
        return false;
    };

    $ok = $parseValue();
    if ($ok) {
        $ws();
        if ($i < $len) { return $i; }
        return -1;
    }
    return $failAt < 0 ? $i : $failAt;
}

function cwOffsetToLine(string $s, int $offset): int
{
    if ($offset <= 0) { return 1; }
    return substr_count(substr($s, 0, $offset), "\n") + 1;
}

function cwLoadConfig(array &$errors = []): array
{
    static $cache = null;
    if ($cache !== null) { return $cache; }

    $cfg = cwDefaultConfig();

    $__cwSettingsFile = CODEX_ROOT . '/CodexWikiSettings.php';
    if (!is_file($__cwSettingsFile)) { $__cwSettingsFile = CODEX_ROOT . '/Settings.php'; }
    if (is_file($__cwSettingsFile)) {
        
        
        
        
        $tmp = $GLOBALS['cwSettingsRaw'] ?? null;
        if (!is_array($tmp)) {
            $tmp = (static function (string $f) {
                return include $f;
            })($__cwSettingsFile);
        }

        if (!is_array($tmp)) {
            
            $__msg = '站点配置文件没有返回有效数组，站点拒绝启动。请联系管理员检查配置或从备份恢复。';
            $errors[] = cwIssue('CW-2004', basename($__cwSettingsFile), 1, '未返回数组');
            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, $__msg . "\n");
                exit(1);
            }
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
            echo '<meta charset="utf-8"><title>配置读取失败</title>'
               . '<div style="font-family:system-ui,-apple-system,sans-serif;max-width:640px;'
               . 'margin:60px auto;line-height:1.75;color:#222">'
               . '<h2 style="color:#b42318;font-size:20px;margin:0 0 12px">配置读取失败</h2>'
               . '<p style="margin:0 0 8px">' . htmlspecialchars($__msg) . '</p>'
               . '<p style="margin:0;color:#667085;font-size:13px">配置文件格式不正确，已停止启动。</p></div>';
            exit;
        }

        foreach ($tmp as $k => $v) { $cfg[$k] = $v; }
    }

    $siteJson = CODEX_ROOT . '/Data/site.json';
    if (is_file($siteJson)) {
        [$data, $err, $line] = cwParseLooseJson((string)file_get_contents($siteJson));
        if ($data === null) {
            $errors[] = cwIssue('CW-2001', 'Data/site.json', max(1, $line), (string)$err);
        } elseif (is_array($data)) {
            foreach ($data as $k => $v) {
                if (!array_key_exists($k, $cfg) && !in_array($k, ['file', 'sql', 'cache', 'uploads'], true)) {
                    $errors[] = cwIssue('CW-2003', 'Data/site.json', 1, (string)$k);
                }
                $cfg[$k] = $v;
            }
        }
    }

    foreach ([['max_upload', 'int'], ['darkmode_default', 'bool'], ['show_powered_by', 'bool']] as [$k, $t]) {
        if (!isset($cfg[$k])) { continue; }
        if ($t === 'int' && !is_int($cfg[$k])) {
            $errors[] = cwIssue('CW-2002', 'Data/site.json', 1, $k . ' 应为整数');
        }
        if ($t === 'bool' && !is_bool($cfg[$k])) {
            $errors[] = cwIssue('CW-2002', 'Data/site.json', 1, $k . ' 应为 true/false');
        }
    }

    
    if (function_exists('cwLoadHooksFromConfig')) {
        cwLoadHooksFromConfig($cfg);
    }

    return $cache = $cfg;
}

function cwConfigSummary(array $cfg): array
{
    $items = [];
    foreach ($cfg as $k => $v) {
        if (is_array($v)) {
            $items[$k] = count($v) . ' 项';
        } elseif (is_bool($v)) {
            $items[$k] = $v ? 'true' : 'false';
        } elseif ($v === '') {
            $items[$k] = '（空）';
        } else {
            $items[$k] = (string)$v;
        }
    }
    return $items;
}
