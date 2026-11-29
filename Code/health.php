<?php
declare(strict_types=1);

function healthFile(): string
{
    return CODEX_ROOT . '/Data/System/health.json';
}

function healthReport(): array
{
    $f = healthFile();
    if (!is_file($f)) { return []; }
    $d = cwReadJson($f);
    return is_array($d) ? $d : [];
}

function healthScan(): array
{
    global $cfg;
    $driver = (string)($cfg['driver'] ?? 'file');
    $broken = [];
    $plainFiles = [];
    $checked = 0;

    if ($driver === 'file') {
        $dirs = [
            CODEX_ROOT . '/Data/Revisions/Wikiword',
            CODEX_ROOT . '/Data/Revisions/history',
        ];
        foreach ($dirs as $dir) {
            foreach (glob($dir . '/*.g') ?: [] as $f) {
                $checked++;
                $raw = @file_get_contents($f);
                if ($raw === false || $raw === '') {
                    $broken[] = ['file' => str_replace(CODEX_ROOT . '/', '', $f), 'reason' => '读取失败（0 字节或无权限）'];
                } elseif (function_exists('cwPageDecode')) {
                    
                    
                    if (!preg_match('/^(CWENC|CWAES|CWBOX|CWHASH)/', $raw)) {
                        $plainFiles[] = str_replace(CODEX_ROOT . '/', '', $f);
                    }
                    unset($GLOBALS['cwAtRestError']);
                    $plain = cwPageDecode($raw);
                    if ($plain === false) {
                        
                        
                        $broken[] = ['file' => str_replace(CODEX_ROOT . '/', '', $f),
                                     'reason' => (string)($GLOBALS['cwAtRestError'] ?? '解密/解压失败')];
                    }
                }
            }
        }

        $idxManifest = CODEX_ROOT . '/Data/Index/invert-v2.json';
        $idx = CODEX_ROOT . '/Data/Index/invert.index';
        if (is_file($idxManifest)) {
            $checked++;
            $__m = json_decode((string)@file_get_contents($idxManifest), true);
            if (!is_array($__m) || (int)($__m['v'] ?? 0) !== 2) {
                $broken[] = ['file' => 'Data/Index/invert-v2.json', 'reason' => '分片索引清单损坏'];
            } else {
                $shards = glob(CODEX_ROOT . '/Data/Index/invert/*.idx') ?: [];
                foreach (array_slice($shards, 0, 5) as $__sf) {
                    $checked++;
                    $__sd = cwIndexRead($__sf);
                    if (!is_array($__sd)) { $broken[] = ['file' => 'Data/Index/invert/' . basename($__sf), 'reason' => '分片解密失败']; }
                }
            }
        } elseif (is_file($idx)) {
            $checked++;
            $__idxData = function_exists('cwIndexRead') ? cwIndexRead($idx) : (json_decode((string)@file_get_contents($idx), true) ?: []);
            if (!is_array($__idxData) || (!$__idxData && filesize($idx) > 20)) {
                $broken[] = ['file' => 'Data/Index/invert.index', 'reason' => 'JSON 解析失败'];
            }
        }

        
        $sj = CODEX_ROOT . '/Data/site.json';
        if (is_file($sj)) {
            $checked++;
            [$__sj, $__sjErr, $__sjLine] = cwParseLooseJson((string)@file_get_contents($sj));
            if ($__sj === null) {
                $broken[] = ['file' => 'Data/site.json', 'reason' => '配置解析失败：' . $__sjErr . '（第 ' . $__sjLine . ' 行）'];
            }
        }

        
        $metas = glob(CODEX_ROOT . '/Data/Revisions/history/*.meta.json') ?: [];
        if ($metas) {
            usort($metas, static fn($a, $b) => (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0));
            foreach (array_slice($metas, 0, 30) as $mf) {
                $checked++;
                unset($GLOBALS['cwAtRestError']);
                if (!cwMetaReadFile($mf)) {
                    $broken[] = ['file' => str_replace(CODEX_ROOT . '/', '', $mf),
                                 'reason' => '元数据解密失败：' . (string)($GLOBALS['cwAtRestError'] ?? '同一套密钥解不开')];
                }
            }
        }

        
        $uf = CODEX_ROOT . '/Data/Users/users.json';
        if (cwJsonStoreExists($uf)) {
            $checked++;
            $rawU = cwJsonStoreRead($uf);
            if (cwAtRestIsEncrypted($rawU)) {
                $rawU = cwAtRestDecode($rawU);
            }
            $__u = is_string($rawU) ? json_decode($rawU, true) : null;
            if (!is_array($__u)) {
                $broken[] = ['file' => 'Data/Users/users.json', 'reason' => 'JSON 解析失败'];
            }
        }
    } elseif ($driver === 'sqlite') {
        $db = (string)($cfg['sqlite']['file'] ?? (CODEX_ROOT . '/Data/codexwiki.sqlite'));
        $dbLabel = 'Data/' . basename($db);
        if (is_file($db)) {
            $checked++;
            try {
                $pdo = new PDO('sqlite:' . $db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $r = $pdo->query('PRAGMA quick_check')->fetchColumn();
                if (strtolower((string)$r) !== 'ok') {
                    $broken[] = ['file' => $dbLabel, 'reason' => '完整性检查未通过：' . $r];
                }
                require_once CODEX_ROOT . '/Drivers/DriverInterface.php';
                require_once CODEX_ROOT . '/Drivers/SqliteDriver.php';
                $__db = new SqliteDriver($cfg);
                foreach ($__db->listPages() as $__p) {
                    $checked++;
                    $__title = (string)($__p['title'] ?? '');
                    if ($__db->readPage($__title) === '') {
                        $broken[] = ['file' => $dbLabel, 'reason' => '词条解密失败：' . $__title];
                    }
                }
                $__uf = CODEX_ROOT . '/Data/Users/users.json';
                if (cwJsonStoreExists($__uf)) {
                    $checked++;
                    $__rawU = cwJsonStoreRead($__uf);
                    if (cwAtRestIsEncrypted($__rawU)) { $__rawU = cwAtRestDecode($__rawU); }
                    if (!is_array(is_string($__rawU) ? json_decode($__rawU, true) : null)) {
                        $broken[] = ['file' => $dbLabel, 'reason' => '用户 JSON 解析失败'];
                    }
                }
            } catch (Throwable $e) {
                $broken[] = ['file' => $dbLabel, 'reason' => '无法打开：' . $e->getMessage()];
            }
        }
    } else {
        try {
            require_once CODEX_ROOT . '/Drivers/SqlDriver.php';
            $d = new SqlDriver($cfg);
            $ref = new ReflectionClass($d);
            $prop = $ref->getProperty('pdo');
            $prop->setAccessible(true);
            $pdo = $prop->getValue($d);
            foreach (['pages', 'history', 'files'] as $t) {
                $checked++;
                $row = $pdo->query('CHECK TABLE ' . $t)->fetch();
                if (stripos((string)($row['Msg_text'] ?? ''), 'OK') === false) {
                    $broken[] = ['file' => '表 ' . $t, 'reason' => (string)($row['Msg_text'] ?? '检查失败')];
                }
            }
        } catch (Throwable $e) {
            $broken[] = ['file' => '数据库连接', 'reason' => $e->getMessage()];
        }
    }

    return ['time' => time(), 'checked' => $checked, 'broken' => $broken, 'driver' => $driver,
            'plaintext' => $plainFiles];
}

function healthSave(array $report): void
{
    $dir = CODEX_ROOT . '/Data/System';
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    cwSaveJson(healthFile(), $report);
}

function healthBackups(bool $withSize = false): array
{
    $out = [];
    foreach (glob(CODEX_ROOT . '/Data/Backups/*') ?: [] as $f) {
        if (!is_file($f)) { continue; }
        $out[] = [
            'name' => basename($f),
            'time' => (int)filemtime($f),
            'size' => (int)filesize($f),
        ];
    }
    usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}



function healthKeyAudit(): array
{
    
    
    $mf = function_exists('cwMasterKeyFile') ? cwMasterKeyFile() : CODEX_ROOT . '/Data/System/SHA256';
    $pk = CODEX_ROOT . '/Data/Keys/mlkem_pk.bin';
    $sk = CODEX_ROOT . '/Data/Keys/mlkem_sk.enc';
    $haveData = (glob(CODEX_ROOT . '/Data/Revisions/Wikiword/*.g') ?: []) !== [];
    if ($haveData && (!is_file($mf) || !is_file($pk) || !is_file($sk))) {
        $miss = [];
        if (!is_file($mf)) { $miss[] = 'Data/System 主密钥（32 字节）'; }
        if (!is_file($pk)) { $miss[] = 'Data/Keys/mlkem_pk.bin（公钥）'; }
        if (!is_file($sk)) { $miss[] = 'Data/Keys/mlkem_sk.enc（加密私钥）'; }
        return ['key' => ['ready' => false, 'level' => 'missing', 'message' => '密钥文件缺失',
                          'master' => is_file($mf) ? (int)@filesize($mf) : 0,
                          'pk' => is_file($pk) ? (int)@filesize($pk) : 0,
                          'sk' => is_file($sk) ? (int)@filesize($sk) : 0],
                'decrypt_ok' => false,
                'reason' => '缺少密钥文件：' . implode('、', $miss),
                'sample' => '', 'checked' => 0];
    }

    $key = function_exists('cwKeyHealth')
        ? cwKeyHealth()
        : ['ready' => false, 'level' => 'missing', 'message' => '密钥体检不可用'];

    $dirs = [CODEX_ROOT . '/Data/Revisions/Wikiword', CODEX_ROOT . '/Data/Revisions/history'];
    $sample = '';
    $reason = '';
    $ok = true;
    $checked = 0;

    foreach ($dirs as $dir) {
        $files = glob($dir . '/*.g') ?: [];
        foreach (array_slice($files, 0, 2) as $f) {
            $raw = @file_get_contents($f);
            if ($raw === false || $raw === '') { continue; }
            $checked++;
            unset($GLOBALS['cwAtRestError']);
            if (cwPageDecode($raw) === false) {
                $ok = false;
                $reason = (string)($GLOBALS['cwAtRestError'] ?? '解密失败');
                $sample = str_replace(CODEX_ROOT . '/', '', $f);
                break 2;
            }
        }
    }

    
    
    $key['master'] = is_file($mf) ? (int)@filesize($mf) : 0;
    $key['pk']     = is_file($pk) ? (int)@filesize($pk) : 0;
    $key['sk']     = is_file($sk) ? (int)@filesize($sk) : 0;

    return ['key' => $key, 'decrypt_ok' => $ok, 'reason' => $reason, 'sample' => $sample, 'checked' => $checked];
}


function healthKeyAdvice(array $audit): array
{
    if ($audit['decrypt_ok']) { return ['', '']; }
    $r = (string)$audit['reason'];

    if (strpos($r, '缺少密钥文件') !== false) {
        return ['磁盘上有加密词条，但站点里没有配套密钥',
                '从原来的机器或 keys.zip 里把 Data/System 的 32 字节主密钥与 Data/Keys/（两个 mlkem 文件）'
                . '原样拷回来；不要重新安装、不要重新生成密钥。'];
    }
    if (strpos($r, '不是同一套') !== false) {
        return ['这套密钥跟磁盘上的词条对不上',
                '说明恢复的是另一套密钥（或密钥被换过）；找回当初加密这批词条的那份'
                . ' Data/System 与 Data/Keys，别用刚生成的。'];
    }
    if (strpos($r, '后量子') !== false) {
        return ['后量子密钥服务没起来（或密钥文件不是这一套）',
                '先确认 python3 与 tools/pqc/kyber_py 可用并启动 tools/pqc/kem_server.py；'
                . '若是换了机器，把 keys.zip 里的 Data/Keys 原样恢复回去。'];
    }
    if (strpos($r, '主密钥') !== false) {
        return ['主密钥与磁盘上的密文对不上',
                '把 keys.zip 里的 Data/System 主密钥（32 字节）恢复回来，覆盖现在的文件；'
                . '千万别重新生成，生成新密钥会让所有旧词条永久打不开。'];
    }
    if (strpos($r, '完整性') !== false) {
        return ['文件完整性校验没过',
                '如果整站每个词条都这样，几乎可以肯定是 Data/System 的主密钥被换过'
                . '（完整性密钥由主密钥派生），把它恢复成原来那 32 字节即可；'
                . '只有个别文件报这个错，才是那个文件被改过或截断。'];
    }
    return ['词条文件读不出来', '先按提示恢复密钥；恢复前不要编辑这些词条，保存会被拒绝以防覆盖。'];
}


function healthSealPlain(array $files): array
{
    $ok = 0; $fail = 0; $errs = [];
    foreach ($files as $rel) {
        $abs = CODEX_ROOT . '/' . ltrim($rel, '/');
        if (!is_file($abs)) { continue; }
        if (!function_exists('cwPageEncode')) { $errs[] = '缺少加密函数'; break; }
        $text = cwPageDecode((string)@file_get_contents($abs));
        if ($text === false) { $fail++; $errs[] = $rel . '：原文件解不开'; continue; }
        $enc = cwPageEncode((string)$text);
        if ($enc === '') { $fail++; $errs[] = $rel . '：' . (string)($GLOBALS['cwAtRestError'] ?? '加密失败'); continue; }
        $tmp = $abs . '.seal.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $enc) === false || !@rename($tmp, $abs)) {
            @unlink($tmp);
            $fail++; $errs[] = $rel . '：写入失败';
            continue;
        }
        $ok++;
    }
    return ['ok' => $ok, 'fail' => $fail, 'errors' => $errs];
}

function healthNoticeHtml(): string
{
    $r = healthReport();
    $stale = empty($r['time']) || (time() - (int)$r['time']) > 86400;

    
    if ($stale) {
        $lock = CODEX_ROOT . '/Data/System/.health.lock';
        $last = is_file($lock) ? (int)@filemtime($lock) : 0;
        if ($last === 0 || time() - $last > 600) {
            @touch($lock);
            $r = healthScan();
            healthSave($r);
        }
    }

    if (empty($r['broken']) || empty($r['time'])) { return ''; }

    $count = count($r['broken']);
    $first = (string)($r['broken'][0]['file'] ?? '');
    $time  = fmtTime((int)$r['time']);

    return '<div class="cw-toast" role="alert">'
        . '<div class="cw-toast-line">检测到 ' . $count . ' 处存储异常，最近一次自检 ' . h($time) . '</div>'
        . '<div class="cw-toast-sub">' . h($first) . ($count > 1 ? ' 等' : '') . '</div>'
        . '<a class="cw-toast-link" href="' . h(linkTo('health')) . '">查看详情</a>'
        . '</div>';
}
