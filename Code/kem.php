<?php
declare(strict_types=1);



const CW_KEM_MAGIC     = 'CWKEM1:';
const CW_PQC_MAGIC     = 'CWENC4:';


function cwKemTmpDir(): string
{
    if (function_exists('cwTmpDir')) { return cwTmpDir(); }
    $d = sys_get_temp_dir();
    if (!is_dir($d)) { @mkdir($d, 0700, true); }
    return rtrim($d, '/');
}

function cwKemSock(): string
{
    return cwKemTmpDir() . '/cw_kem.sock';
}

function cwKemBridge(): string
{
    return CODEX_ROOT . '/tools/pqc/cw_kem.py';
}


function cwKemCall(array $req, bool $allowSocket = true): ?array
{
    
    if ($allowSocket && file_exists(cwKemSock())) {
        $sock = @stream_socket_client('unix://' . cwKemSock(), $errno, $errstr, 1.0);
        if ($sock) {
            stream_set_timeout($sock, 5);
            fwrite($sock, json_encode($req, JSON_UNESCAPED_UNICODE) . "\n");
            $line = fgets($sock, 200000);
            fclose($sock);
            $out = is_string($line) ? json_decode($line, true) : null;
            if (is_array($out) && !empty($out['ok'])) { return $out; }
        }
    }

    
    if (!is_file(cwKemBridge())) { return null; }
    $cmd = '/usr/bin/env python3 ' . escapeshellarg(cwKemBridge());
    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open($cmd, $spec, $pipes, CODEX_ROOT . '/tools/pqc');
    if (!is_resource($proc)) { return null; }
    fwrite($pipes[0], json_encode($req, JSON_UNESCAPED_UNICODE) . "\n");
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $line = '';
    $deadline = microtime(true) + 8.0;
    $timedOut = false;
    while (true) {
        $chunk = @stream_get_contents($pipes[1]);
        if (is_string($chunk) && $chunk !== '') { $line .= $chunk; }
        if (strpos($line, "\n") !== false) { break; }
        $st = proc_get_status($proc);
        if (!$st || empty($st['running'])) { break; }
        if (microtime(true) >= $deadline) { $timedOut = true; break; }
        usleep(3000);
    }
    if ($timedOut) { @proc_terminate($proc, 9); }
    @fclose($pipes[1]);
    @fclose($pipes[2]);
    @proc_close($proc);
    if ($timedOut) { return null; }
    $out = json_decode(trim((string)$line), true);
    return is_array($out) ? $out : null;
}

function cwKemPaths(): array
{
    $dir = CODEX_ROOT . '/Data/Keys';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    return [$dir . '/mlkem_pk.bin', $dir . '/mlkem_sk.enc'];
}


function cwKemPublicKey(): ?string
{
    static $cache = null;
    if ($cache !== null) { return $cache; }
    [$pkPath] = cwKemPaths();
    if (!is_file($pkPath)) { return null; }
    $raw = (string)@file_get_contents($pkPath);
    if ($raw === '') { return null; }

    
    
    
    
    if (strlen($raw) === 1184) {
        $cache = bin2hex($raw);
        return $cache;
    }
    $hex = trim($raw);
    
    
    
    if (preg_match('/^[0-9a-f]{2368}$/i', $hex)) {
        $cache = strtolower($hex);
        return $cache;
    }
    return null;
}


function cwKemFingerprint(): string
{
    $pk = cwKemPublicKey();
    if ($pk === null) { return ''; }
    $bin = @hex2bin($pk);
    if (!is_string($bin)) { return ''; }
    return substr(hash('sha256', $bin), 0, 16);
}


function cwKemInit(): bool
{
    if (cwKemPublicKey() !== null) { return true; }

    [$pkPath, $skEncPath] = cwKemPaths();

    
    
    if (is_file($pkPath) || is_file($skEncPath)) {
        
        
        $pkSz = is_file($pkPath) ? (int)@filesize($pkPath) : 0;
        $skSz = is_file($skEncPath) ? (int)@filesize($skEncPath) : 0;
        $GLOBALS['cwKemError'] = sprintf(
            '密钥文件存在但不可用（公钥 %d 字节、加密私钥 %d 字节），已阻止重新生成。'
            . '请从 keys.zip 恢复，恢复前不要重装。',
            $pkSz, $skSz
        );
        return false;
    }

    $r = cwKemCall(['op' => 'keygen'], false);
    if (!is_array($r) || empty($r['ok'])) { return false; }
    $pkHex = (string)($r['ek'] ?? $r['pk'] ?? '');
    $skHex = (string)($r['dk'] ?? $r['sk'] ?? '');
    if ($pkHex === '' || $skHex === '') { return false; }

    [$pkPath, $skEncPath] = cwKemPaths();

    
    $master = cwAtRestSubkey('kanon', 4);
    $nonce  = random_bytes(12);
    $tag    = '';
    if (function_exists('openssl_encrypt')) {
        $ct = openssl_encrypt($skHex, 'aes-256-gcm', $master, OPENSSL_RAW_DATA, $nonce, $tag, 'cw/mlkem/sk', 16);
        if ($ct === false) { return false; }
        $blob = $nonce . $ct . $tag;
    } elseif (function_exists('sodium_crypto_secretbox')) {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $blob  = $nonce . sodium_crypto_secretbox($skHex, $nonce, $master);
    } else {
        return false;
    }

    if (@file_put_contents($pkPath, $pkHex, LOCK_EX) === false) { return false; }
    @chmod($pkPath, 0644);
    if (@file_put_contents($skEncPath, $blob, LOCK_EX) === false) { return false; }
    @chmod($skEncPath, 0600);
    return true;
}


function cwKemSecretKey(): ?string
{
    static $cache = null;
    if ($cache !== null) { return $cache; }
    [$pkPath, $skEncPath] = cwKemPaths();
    if (!is_file($skEncPath)) { return null; }
    $blob   = (string)@file_get_contents($skEncPath);
    $master = cwAtRestSubkey('kanon', 4);

    if (function_exists('openssl_decrypt')) {
        $nonce = substr($blob, 0, 12);
        $ct    = substr($blob, 12, -16);
        $tag   = substr($blob, -16);
        $pt    = @openssl_decrypt($ct, 'aes-256-gcm', $master, OPENSSL_RAW_DATA, $nonce, $tag, 'cw/mlkem/sk');
    } elseif (function_exists('sodium_crypto_secretbox_open')) {
        $nonce = substr($blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $pt    = @sodium_crypto_secretbox_open(substr($blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $master);
    } else {
        return null;
    }

    
    if (!is_string($pt) || !preg_match('/^[0-9a-f]{4800}$/i', $pt)) { return null; }
    $cache = $pt;
    return $cache;
}


function cwKemEncap(): ?array
{
    $pk = cwKemPublicKey();
    if ($pk === null) { return null; }
    $r = cwKemCall(['op' => 'encaps', 'pk' => $pk, 'ek' => $pk]);
    if (!is_array($r) || empty($r['ok']) || empty($r['ct']) || empty($r['ss'])) { return null; }
    $ct = (string)$r['ct'];
    $ss = (string)$r['ss'];
    
    
    if (!preg_match('/^[0-9a-f]{2176}$/i', $ct) || !preg_match('/^[0-9a-f]{64}$/i', $ss)) { return null; }
    return ['ct' => strtolower($ct), 'ss' => strtolower($ss)];
}


function cwKemDecap(string $ctHex): ?string
{
    $sk = cwKemSecretKey();
    if ($sk === null) { return null; }
    if (!preg_match('/^[0-9a-f]{2176}$/i', $ctHex)) { return null; }
    $r = cwKemCall(['op' => 'decaps', 'sk' => $sk, 'dk' => $sk, 'ct' => $ctHex]);
    if (!is_array($r) || empty($r['ok']) || empty($r['ss'])) { return null; }
    $ss = (string)$r['ss'];
    if (!preg_match('/^[0-9a-f]{64}$/i', $ss)) { return null; }
    return strtolower($ss);
}

function cwKemReady(): bool
{
    [$pkPath, $skPath] = cwKemPaths();
    return cwKemPublicKey() !== null
        && is_file($skPath) && @filesize($skPath) > 0
        
        
        && cwKemSecretKey() !== null;
}



function cwKeyHealth(): array
{
    $mf = function_exists('cwMasterKeyFile')
        ? cwMasterKeyFile()
        : CODEX_ROOT . '/Data/System/SHA256';
    $master = is_file($mf) ? (int)@filesize($mf) : 0;
    [$pkPath, $skPath] = cwKemPaths();
    $pk = is_file($pkPath) ? (int)@filesize($pkPath) : 0;
    $sk = is_file($skPath) ? (int)@filesize($skPath) : 0;

    $ready = ($master === 32) && ($pk > 0) && ($sk > 0) && cwKemReady();

    if ($ready) {
        return ['master' => $master, 'pk' => $pk, 'sk' => $sk,
                'ready' => true, 'level' => 'ok', 'message' => '三项齐全'];
    }

    
    
    
    
    $existMaster = is_file($mf);
    $existPk = is_file($pkPath);
    $existSk = is_file($skPath);

    $level = 'broken';
    if (!$existMaster && !$existPk && !$existSk) {
        $level = 'missing';
    } elseif ($master === 32 && !$existPk && !$existSk) {
        $level = 'partial';
    }

    $detail = [];
    if ($master !== 32) { $detail[] = '主密钥 ' . ($master === 0 ? '缺失或为空' : $master . ' 字节（应为 32）'); }
    if ($pk <= 0)      { $detail[] = '公钥 ' . ($pk === 0 ? '缺失或为空' : $pk . ' 字节'); }
    if ($sk <= 0)      { $detail[] = '加密私钥 ' . ($sk === 0 ? '缺失或为空' : $sk . ' 字节'); }

    $message = match ($level) {
        'missing' => '尚未生成任何密钥，全新安装会自动初始化',
        'partial' => '主密钥就绪，后量子密钥尚未生成（安装流程会自动补上）',
        default   => implode(' · ', $detail) . '，只能用备份恢复',
    };

    return ['master' => $master, 'pk' => $pk, 'sk' => $sk,
            'ready' => false, 'level' => $level, 'message' => $message];
}
