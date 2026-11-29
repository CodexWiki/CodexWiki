<?php
declare(strict_types=1);



const CW_ATREST_MAGIC = 'CWAES1:';   
const CW_ATREST_MAGIC2 = 'CWAES2:';  
const CW_ATREST_AD2   = 'codexwiki/page/v2';
const CW_ATREST_BOX   = 'CWBOX1:';
const CW_ATREST_PQC   = 'CWENC4:';   
const CW_ATREST_AD    = 'codexwiki/page/v1';
const CW_ATREST_HASH  = 'CWHASH:';   
const CW_JSON_MAGIC   = 'CWJSON1:';  
const CW_JSON_MAGIC2  = 'CWJSON2:';  
const CW_JSON_AD      = 'codexwiki/json/v1';
const CW_JSON_AD2     = 'codexwiki/json/v2';


function cwAtRestKey(): string
{
    static $key = null;
    if ($key !== null) { return $key; }

    
    
    
    if (function_exists('cwMasterKey')) {
        return $key = cwMasterKey();
    }

    
    $dir = CODEX_ROOT . '/Data/System';
    $f = function_exists('cwMasterKeyFile') ? cwMasterKeyFile() : '';
    if ($f === '' && is_file($dir . '/SHA256')) { $f = $dir . '/SHA256'; }
    $raw = ($f !== '' && is_file($f)) ? (string)@file_get_contents($f) : '';
    if (strlen($raw) !== 32) {
        throw new RuntimeException('主密钥不可用，请从 keys.zip 恢复 Data/System 下的 32 字节密钥文件');
    }
    return $key = $raw;
}


function cwAtRestAes(): bool
{
    return cwAtRestSodiumAes() || function_exists('openssl_encrypt');
}

function cwAtRestSecretboxAvailable(): bool
{
    return function_exists('sodium_crypto_secretbox') && function_exists('sodium_crypto_secretbox_open');
}

function cwAtRestSodiumAes(): bool
{
    return function_exists('sodium_crypto_aead_aes256gcm_is_available')
        && sodium_crypto_aead_aes256gcm_is_available();
}



function cwAtRestSubkey(string $purpose = 'page', int $ver = 2): string
{
    static $cache = [];
    $k = $purpose . '|' . $ver;
    if (isset($cache[$k])) { return $cache[$k]; }

    $master = cwAtRestKey();
    $salt   = 'codexwiki/atrest/v' . $ver;
    $cache[$k] = hash_hkdf('sha256', $master, 32, 'codexwiki/atrest/' . $purpose . '/v' . $ver, $salt);
    return $cache[$k];
}

function cwAtRestAlgo(): string
{
    if (cwAtRestSodiumAes()) { return 'AES-256-GCM (sodium)'; }
    if (function_exists('openssl_encrypt')) { return 'AES-256-GCM (openssl)'; }
    return 'XSalsa20-Poly1305 (sodium secretbox)';
}


function cwPqcRequired(): bool
{
    
    
    if (is_file(CODEX_ROOT . '/Data/System/pqc_off')) { return false; }
    $v = $GLOBALS['cfg']['pqc_required'] ?? true;
    if (is_string($v)) { $v = in_array(strtolower($v), ['1','true','on','yes'], true); }
    return (bool)$v;
}


function cwAtRestMacKey(): string
{
    static $k = null;
    if ($k !== null) { return $k; }
    $k = cwAtRestSubkey('integ', 5);
    return $k;
}


function cwAtRestSeal(string $payload): string
{
    if ($payload === '') { return ''; }
    return CW_ATREST_HASH . hash_hmac('sha512', $payload, cwAtRestMacKey()) . "\n" . $payload;
}


function cwAtRestUnseal(string $raw): array
{
    if (strpos($raw, CW_ATREST_HASH) !== 0) { return [$raw, null]; }
    $nl = strpos($raw, "\n");
    if ($nl === false) { return [$raw, null]; }
    $mac = substr($raw, strlen(CW_ATREST_HASH), $nl - strlen(CW_ATREST_HASH));
    $payload = substr($raw, $nl + 1);
    if ($payload === '' || !preg_match('/^[0-9a-f]{128}$/', $mac)) { return [$raw, false]; }
    return [$payload, hash_equals(hash_hmac('sha512', $payload, cwAtRestMacKey()), $mac)];
}

function cwAtRestJsonKey(): string
{
    static $k = null;
    if ($k !== null) { return $k; }
    return $k = cwAtRestSubkey('json', 1);
}

function cwAtRestJsonContext(string $path): string
{
    $path = str_replace('\\', '/', $path);
    if ($path === '' || str_starts_with($path, '@')) { return $path; }
    $root = rtrim(str_replace('\\', '/', CODEX_ROOT), '/') . '/';
    if (strpos($path, $root) === 0) { $path = substr($path, strlen($root)); }
    $path = preg_replace('#/+#', '/', $path);
    return ltrim((string)$path, '/');
}

function cwAtRestJsonKeyV2(string $context): string
{
    static $cache = [];
    if (isset($cache[$context])) { return $cache[$context]; }
    $salt = 'codexwiki/json/v2/salt';
    return $cache[$context] = hash_hkdf('sha256', cwAtRestKey(), 32, 'codexwiki/json/file/v2', $salt . '|' . $context);
}

function cwAtRestJsonEncode(string $plain, string $path = ''): string
{
    if ($plain === '') { return ''; }

    if ($path !== '') {
        $context = cwAtRestJsonContext($path);
        $key   = cwAtRestJsonKeyV2($context);
        $nonce = random_bytes(12);
        $aad   = CW_JSON_AD2 . '|' . $context;
        if (cwAtRestSodiumAes()) {
            $ct = sodium_crypto_aead_aes256gcm_encrypt($plain, $aad, $nonce, $key);
            return CW_JSON_MAGIC2 . base64_encode(pack('N', strlen($context)) . $context . $nonce . $ct);
        }
        if (function_exists('openssl_encrypt')) {
            $tag = '';
            $ct  = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
            if ($ct === false) {
                throw new RuntimeException('JSON AES-256-GCM 加密失败：' . (string)openssl_error_string());
            }
            return CW_JSON_MAGIC2 . base64_encode(pack('N', strlen($context)) . $context . $nonce . $ct . $tag);
        }
        throw new RuntimeException('本机没有可用的 AES-256 实现，无法加密用户 JSON');
    }

    $key   = cwAtRestJsonKey();
    $nonce = random_bytes(12);

    if (cwAtRestSodiumAes()) {
        $bin = $nonce . sodium_crypto_aead_aes256gcm_encrypt($plain, CW_JSON_AD, $nonce, $key);
        return CW_JSON_MAGIC . base64_encode($bin);
    }

    if (function_exists('openssl_encrypt')) {
        $tag = '';
        $ct  = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, CW_JSON_AD, 16);
        if ($ct === false) {
            throw new RuntimeException('JSON AES-256-GCM 加密失败：' . (string)openssl_error_string());
        }
        return CW_JSON_MAGIC . base64_encode($nonce . $ct . $tag);
    }

    throw new RuntimeException('本机没有可用的 AES-256 实现，无法加密用户 JSON');
}

function cwAtRestJsonDecode(string $blob, string $path = '')
{
    $isV2 = strpos($blob, CW_JSON_MAGIC2) === 0;
    $magic = $isV2 ? CW_JSON_MAGIC2 : CW_JSON_MAGIC;
    $bin = base64_decode(substr($blob, strlen($magic)), true);
    if ($bin === false || strlen($bin) <= 12 + 16) { return false; }

    if ($isV2) {
        if (strlen($bin) < 4) { return false; }
        $ctx = unpack('N', substr($bin, 0, 4));
        $ctxLen = is_array($ctx) ? (int)($ctx[1] ?? 0) : 0;
        if ($ctxLen <= 0 || $ctxLen > strlen($bin) - 4 - 12 - 16) { return false; }
        $context = substr($bin, 4, $ctxLen);
        $rest = substr($bin, 4 + $ctxLen);
        if ($path !== '' && cwAtRestJsonContext($path) !== $context) {
            $GLOBALS['cwAtRestError'] = 'JSON 文件上下文不匹配：密文可能被移动到别的文件';
            return false;
        }
        $key = cwAtRestJsonKeyV2($context);
        $aad = CW_JSON_AD2 . '|' . $context;
        $nonce = substr($rest, 0, 12);
        $body = substr($rest, 12);
        if (cwAtRestSodiumAes()) {
            $pt = sodium_crypto_aead_aes256gcm_decrypt($body, $aad, $nonce, $key);
            if ($pt !== false) { return $pt; }
        }
        if (function_exists('openssl_decrypt')) {
            $tag = substr($body, -16);
            $ct  = substr($body, 0, -16);
            $pt  = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
            if (is_string($pt)) { return $pt; }
        }
        $GLOBALS['cwAtRestError'] = 'JSON 解密失败：主密钥不匹配、路径不对或文件被改动过';
        return false;
    }

    $nonce = substr($bin, 0, 12);
    $body  = substr($bin, 12);

    if (cwAtRestSodiumAes()) {
        $pt = sodium_crypto_aead_aes256gcm_decrypt($body, CW_JSON_AD, $nonce, cwAtRestJsonKey());
        if ($pt !== false) { return $pt; }
    }

    if (function_exists('openssl_decrypt')) {
        $tag = substr($body, -16);
        $ct  = substr($body, 0, -16);
        $pt  = openssl_decrypt($ct, 'aes-256-gcm', cwAtRestJsonKey(), OPENSSL_RAW_DATA, $nonce, $tag, CW_JSON_AD);
        if (is_string($pt)) { return $pt; }
    }

    $GLOBALS['cwAtRestError'] = '用户 JSON 解密失败：主密钥不匹配或文件被改动过';
    return false;
}

function cwAtRestEncode(string $plain): string
{
    
    $pqc = cwAtRestPqcEncode($plain);
    if ($pqc !== null && $pqc !== '') { return $pqc; }

    
    
    if (cwPqcRequired()) {
        $GLOBALS['cwAtRestError'] = '后量子服务不可用，已按强制策略拒绝写入';
        return '';
    }

    $key = cwAtRestSubkey('page', 2);

    if (cwAtRestSodiumAes()) {
        $nonce = random_bytes(12);
        $bin   = $nonce . sodium_crypto_aead_aes256gcm_encrypt($plain, CW_ATREST_AD2, $nonce, $key);
        return CW_ATREST_MAGIC2 . base64_encode($bin);
    }

    
    
    if (function_exists('openssl_encrypt')) {
        $nonce = random_bytes(12);
        $tag   = '';
        $ct    = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, CW_ATREST_AD2, 16);
        if ($ct === false) { return ''; }
        return CW_ATREST_MAGIC2 . base64_encode($nonce . $ct . $tag);
    }

    
    if (!cwAtRestSecretboxAvailable()) { return ''; }
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $bin   = $nonce . sodium_crypto_secretbox($plain, $nonce, $key);
    return CW_ATREST_BOX . base64_encode($bin);
}


function cwAtRestDecode(string $blob, string $path = '')
{
    if ($blob === '') { return ''; }

    
    [$blob, $sealed] = cwAtRestUnseal($blob);
    if ($sealed === false) {
        $GLOBALS['cwAtRestError'] = '文件完整性校验失败，内容可能被改动过';
        return false;
    }

    if (strpos($blob, CW_JSON_MAGIC2) === 0) { return cwAtRestJsonDecode($blob, $path); }
    if (strpos($blob, CW_JSON_MAGIC) === 0) { return cwAtRestJsonDecode($blob); }
    if (strpos($blob, CW_ATREST_PQC) === 0) { return cwAtRestPqcDecode($blob); }

    $isV2  = strpos($blob, CW_ATREST_MAGIC2) === 0;
    $magic = $isV2 ? CW_ATREST_MAGIC2 : CW_ATREST_MAGIC;
    $key   = $isV2 ? cwAtRestSubkey('page', 2) : null;
    $ad    = $isV2 ? CW_ATREST_AD2 : CW_ATREST_AD;

    if (strpos($blob, $magic) === 0) {
        $bin = base64_decode(substr($blob, strlen($magic)), true);
        if ($bin === false || strlen($bin) <= 12 + 16) { return false; }
        $nonce = substr($bin, 0, 12);
        $body  = substr($bin, 12);

        $k = $key ?? cwAtRestKey();
        if (cwAtRestSodiumAes()) {
            $pt = sodium_crypto_aead_aes256gcm_decrypt($body, $ad, $nonce, $k);
            if ($pt !== false) { return $pt; }
            $GLOBALS['cwAtRestError'] = '主密钥与密文不匹配（Data/System 下的主密钥可能被换过）';
            return false;
        }

        if (function_exists('openssl_decrypt')) {
            $tag = substr($body, -16);
            $ct  = substr($body, 0, -16);
            $pt  = openssl_decrypt($ct, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $nonce, $tag, $ad);
            if ($pt !== false) { return $pt; }
            $GLOBALS['cwAtRestError'] = '主密钥与密文不匹配（Data/System 下的主密钥可能被换过）';
            return false;
        }

        $GLOBALS['cwAtRestError'] = '本机没有可用的 AES 实现，无法解密';
        return false;
    }

    if (strpos($blob, CW_ATREST_BOX) === 0) {
        if (!cwAtRestSecretboxAvailable()) { return false; }
        $bin = base64_decode(substr($blob, strlen(CW_ATREST_BOX)), true);
        if ($bin === false || strlen($bin) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) { return false; }
        $n     = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $nonce = substr($bin, 0, $n);
        $ct    = substr($bin, $n);
        $pt    = sodium_crypto_secretbox_open($ct, $nonce, cwAtRestSubkey('page', 2));
        if ($pt !== false) { return $pt; }
        $GLOBALS['cwAtRestError'] = '主密钥与密文不匹配（Data/System 下的主密钥可能被换过）';
        return false;
    }

    
    $gz = @gzdecode($blob);
    if ($gz !== false) { return $gz; }
    $GLOBALS['cwAtRestError'] = '既不是加密格式，也不是有效的 gzip（文件可能被截断或不是词条文件）';
    return false;
}



function cwAtRestPqcReady(): bool
{
    static $ready = null;
    if ($ready !== null) { return $ready; }
    require_once __DIR__ . '/kem.php';
    $ready = cwKemReady() || cwKemInit();
    return $ready;
}

function cwAtRestPqcEncode(string $plain): ?string
{
    require_once __DIR__ . '/kem.php';
    if (!cwAtRestPqcReady()) { return null; }
    $e = cwKemEncap();
    if ($e === null) { return null; }

    $k = hash_hkdf('sha256', hex2bin($e['ss']), 32, 'codexwiki/pqc/page/v1');
    $nonce = random_bytes(12);
    $tag   = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $nonce, $tag, 'cw/pqc/page/v1', 16);
    if ($ct === false) { return null; }

    return CW_ATREST_PQC . base64_encode(hex2bin($e['ct']) . $nonce . $ct . $tag);
}

function cwAtRestPqcDecode(string $blob)
{
    require_once __DIR__ . '/kem.php';
    $bin = base64_decode(substr($blob, strlen(CW_ATREST_PQC)), true);
    if ($bin === false || strlen($bin) < 1088 + 12 + 16) { return false; }

    $ct     = substr($bin, 0, 1088);
    $nonce  = substr($bin, 1088, 12);
    $rest   = substr($bin, 1100);
    $tag    = substr($rest, -16);
    $ctData = substr($rest, 0, -16);

    $ss = cwKemDecap(bin2hex($ct));
    if ($ss === null) {
        
        
        $pk = CODEX_ROOT . '/Data/Keys/mlkem_pk.bin';
        $sk = CODEX_ROOT . '/Data/Keys/mlkem_sk.enc';
        if (!is_file($pk) || !is_file($sk)) {
            $GLOBALS['cwAtRestError'] = '缺少密钥文件（Data/Keys 下的 mlkem_pk.bin / mlkem_sk.enc），'
                . '词条本身没坏，把密钥拷回来就能读';
        } elseif (function_exists('cwKemSecretKey') && cwKemSecretKey() === null) {
            
            
            $GLOBALS['cwAtRestError'] = '加密私钥文件无法解开（mlkem_sk.enc 损坏，或主密钥被换过）';
        } else {
            $GLOBALS['cwAtRestError'] = '后量子密钥服务没在跑，无法解密该词条（数据未损坏，恢复服务后可读）';
        }
        return false;
    }

    $k  = hash_hkdf('sha256', hex2bin($ss), 32, 'codexwiki/pqc/page/v1');
    $pt = @openssl_decrypt($ctData, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $nonce, $tag, 'cw/pqc/page/v1');
    if (is_string($pt)) { return $pt; }
    $GLOBALS['cwAtRestError'] = '后量子私钥与这条密文不是同一套，或密文被改动过';
    return false;
}

function cwPageDecode(string $raw)
{
    return cwAtRestDecode($raw);
}



function cwPageEncode(string $text): string
{
    $body = cwAtRestEncode($text);
    if ($body === '') { return ''; }
    return cwAtRestSeal($body);
}


function cwAtRestIsEncrypted(string $raw): bool
{
    return strpos($raw, CW_ATREST_HASH) === 0
        || strpos($raw, CW_JSON_MAGIC2) === 0
        || strpos($raw, CW_JSON_MAGIC) === 0
        || strpos($raw, CW_ATREST_MAGIC) === 0
        || strpos($raw, CW_ATREST_MAGIC2) === 0
        || strpos($raw, CW_ATREST_BOX) === 0
        || strpos($raw, CW_ATREST_PQC) === 0;
}


function cwMetaWrite(array $meta): string
{
    $json = json_encode($meta, JSON_UNESCAPED_UNICODE);
    if (!is_string($json) || $json === '') { return ''; }
    
    
    return cwPageEncode($json);
}

function cwMetaRead(string $blob): array
{
    if ($blob === '') { return []; }
    if (cwAtRestIsEncrypted($blob)) {
        $plain = cwAtRestDecode($blob);
        if (!is_string($plain) || $plain === '') { return []; }
        $d = json_decode($plain, true);
        return is_array($d) ? $d : [];
    }
    
    $d = json_decode($blob, true);
    if (is_array($d)) { return $d; }
    $gz = @gzdecode($blob);
    if (is_string($gz) && $gz !== '') {
        $d = json_decode($gz, true);
        if (is_array($d)) { return $d; }
    }
    return [];
}


function cwMetaReadFile(string $path): array
{
    if (!is_file($path)) { return []; }
    return cwMetaRead((string)@file_get_contents($path));
}


function cwIndexWrite(array $index): string
{
    $json = json_encode($index, JSON_UNESCAPED_UNICODE);
    if (!is_string($json) || $json === '') { return ''; }
    
    if (function_exists('cwAtRestJsonEncode')) {
        return cwAtRestJsonEncode($json);
    }
    return cwPageEncode($json);
}

function cwIndexRead(string $path): array
{
    static $cache = [];
    $key = $path . '|' . (is_file($path) ? (int)@filemtime($path) : 0) . '|' . (is_file($path) ? (int)@filesize($path) : 0) . '|' . (is_file($path) ? (int)@fileinode($path) : 0);
    if (array_key_exists($key, $cache)) { return $cache[$key]; }

    if (!is_file($path)) { $cache[$key] = []; return []; }
    $raw = (string)@file_get_contents($path);
    if ($raw === '') { return []; }

    if (cwAtRestIsEncrypted($raw)) {
        $plain = cwAtRestDecode($raw);
        if (!is_string($plain) || $plain === '') { return []; }
        $d = json_decode($plain, true);
        $cache[$key] = is_array($d) ? $d : [];
        return $cache[$key];
    }
    
    $d = json_decode($raw, true);
    $cache[$key] = is_array($d) ? $d : [];
    return $cache[$key];
}
