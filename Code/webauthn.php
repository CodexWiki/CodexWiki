<?php
declare(strict_types=1);



function cwB64uDecode(string $s): string
{
    $s = strtr($s, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) { $s .= str_repeat('=', 4 - $pad); }
    return (string)base64_decode($s, true);
}

function cwB64uEncode(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}


function cwCborDecode(string $data, ?int &$pos = null)
{
    if ($pos === null) { $pos = 0; }
    $len = strlen($data);
    if ($pos >= $len) { return null; }

    $first = ord($data[$pos++]);
    $major = $first >> 5;
    $info  = $first & 0x1f;

    if ($info === 0x1f) { return null; } 

    if ($info < 24) { $n = $info; }
    elseif ($info === 24) { $n = ord($data[$pos++]); }
    elseif ($info === 25) { $n = unpack('n', substr($data, $pos, 2))[1]; $pos += 2; }
    else {
        $bytes = [26 => 4, 27 => 8][$info] ?? 0;
        if ($bytes === 0) { return null; }
        $n = unpack('N', substr($data, $pos, 4))[1];
        if ($bytes === 8) { $n = unpack('J', substr($data, $pos, 8))[1]; }
        $pos += $bytes;
    }

    switch ($major) {
        case 0: return $n;
        case 1: return -1 - $n;
        case 2: $v = substr($data, $pos, $n); $pos += $n; return $v;
        case 3: $v = substr($data, $pos, $n); $pos += $n; return $v;
        case 5:
            $map = [];
            for ($i = 0; $i < $n; $i++) {
                $k = cwCborDecode($data, $pos);
                $v = cwCborDecode($data, $pos);
                $map[$k] = $v;
            }
            return $map;
        case 6:
            return cwCborDecode($data, $pos); 
        case 7:
            if ($info === 20) { return false; }
            if ($info === 21) { return true; }
            if ($info === 22) { return null; }
            return $n;
        default:
            return null;
    }
}


function cwCoseToPem(array $cose): string
{
    $kty = $cose[1] ?? null;
    $crv = $cose[-1] ?? null;
    $x   = $cose[-2] ?? null;
    $y   = $cose[-3] ?? null;

    if ($kty !== 2 || $crv !== 1 || !is_string($x) || !is_string($y)
        || strlen($x) !== 32 || strlen($y) !== 32) {
        return '';
    }

    
    $algId = hex2bin('301306072a8648ce3d020106082a8648ce3d030107');
    
    $point = "\x03" . chr(strlen($x) + strlen($y) + 2) . "\x00\x04" . $x . $y;
    $pubKeyInfo = cwDerWrap($algId . $point, 0x30);

    return "-----BEGIN PUBLIC KEY-----\n"
        . chunk_split(base64_encode($pubKeyInfo), 64, "\n")
        . "-----END PUBLIC KEY-----\n";
}

function cwDerWrap(string $inner, int $tag): string
{
    $len = strlen($inner);
    if ($len < 128) { return chr($tag) . chr($len) . $inner; }
    $lenBytes = '';
    $tmp = $len;
    while ($tmp > 0) { $lenBytes = chr($tmp & 0xff) . $lenBytes; $tmp >>= 8; }
    return chr($tag) . chr(0x80 | strlen($lenBytes)) . $lenBytes . $inner;
}


function cwWebAuthnParseRegistration(string $attestationB64, string $clientDataB64): array
{
    $raw = cwB64uDecode($attestationB64);
    if ($raw === '') { return ['ok' => false, 'err' => 'attestationObject 解码失败']; }

    $obj = cwCborDecode($raw);
    if (!is_array($obj) || !isset($obj['authData'])) {
        return ['ok' => false, 'err' => 'attestationObject 结构不正确'];
    }

    $auth = (string)$obj['authData'];
    if (strlen($auth) < 37) { return ['ok' => false, 'err' => 'authData 过短']; }

    $flags = ord($auth[32]);
    if (($flags & 0x40) === 0) { return ['ok' => false, 'err' => '缺少 attested credential 数据']; }

    $aaguid     = substr($auth, 37, 16);
    $credLen    = unpack('n', substr($auth, 53, 2))[1];
    $credId     = substr($auth, 55, $credLen);
    $cosePos    = 55 + $credLen;
    $cose       = cwCborDecode($auth, $cosePos);
    $signCount  = unpack('N', substr($auth, 33, 4))[1];

    if (!is_array($cose)) { return ['ok' => false, 'err' => 'COSE 公钥解析失败']; }

    $pem = cwCoseToPem($cose);
    if ($pem === '') { return ['ok' => false, 'err' => '不支持的公钥类型（需 P-256）']; }

    
    $ecX = bin2hex((string)$cose[-2]);
    $ecY = bin2hex((string)$cose[-3]);

    return ['ok' => true, 'id' => cwB64uEncode($credId), 'pem' => $pem,
            'x' => $ecX, 'y' => $ecY, 'signCount' => $signCount];
}




function cwOpensslCliVerify(string $pem, string $data, string $sig): ?bool
{
    $dir = CODEX_ROOT . '/runtime/openssl';
    $bin = $dir . '/openssl';
    if (!is_dir($dir) || !is_file($bin) || !is_executable($bin)) { return null; }
    if (!function_exists('shell_exec')) { return null; }

    $tmpPem = @tempnam(cwTmpDir(), 'cwpem');
    $tmpSig = @tempnam(cwTmpDir(), 'cwsig');
    $tmpDat = @tempnam(cwTmpDir(), 'cwdat');
    if (!$tmpPem || !$tmpSig || !$tmpDat) {
        @unlink((string)$tmpPem);
        @unlink((string)$tmpSig);
        @unlink((string)$tmpDat);
        return null;
    }

    file_put_contents($tmpPem, $pem);
    file_put_contents($tmpSig, $sig);
    file_put_contents($tmpDat, $data);

    $cmd = 'LD_LIBRARY_PATH=' . escapeshellarg($dir) . ' '
         . escapeshellarg($bin) . ' dgst -sha256 -verify ' . escapeshellarg($tmpPem)
         . ' -signature ' . escapeshellarg($tmpSig) . ' ' . escapeshellarg($tmpDat) . ' 2>&1';

    $out = @shell_exec($cmd);

    @unlink($tmpPem);
    @unlink($tmpSig);
    @unlink($tmpDat);

    if (!is_string($out)) { return null; }
    return trim($out) === 'Verified OK';
}

function cwWebAuthnVerifyAssertion(array $credential, string $clientDataB64, string $authDataB64, string $sigB64): bool
{
    $clientData = cwB64uDecode($clientDataB64);
    $authData   = cwB64uDecode($authDataB64);
    $sig        = cwB64uDecode($sigB64);

    if ($clientData === '' || $authData === '' || $sig === '') { return false; }

    $cd = json_decode($clientData, true);
    if (!is_array($cd) || ($cd['type'] ?? '') !== 'webauthn.get') { return false; }

    $data = $authData . hash('sha256', $clientData, true);

    
    
    if (function_exists('openssl_verify') && !empty($credential['pem'])) {
        $key = @openssl_pkey_get_public((string)$credential['pem']);
        if ($key !== false) {
            return openssl_verify($data, $sig, $key, OPENSSL_ALGO_SHA256) === 1;
        }
    }

    
    if (!empty($credential['pem'])) {
        $cli = cwOpensslCliVerify((string)$credential['pem'], $data, $sig);
        if ($cli !== null) { return $cli; }
    }

    $x = (string)($credential['x'] ?? '');
    $y = (string)($credential['y'] ?? '');
    if ($x === '' || $y === '') { return false; }

    return ecdsaVerify(bnFromHex($x), bnFromHex($y), $data, $sig);
}


function cwWebAuthnCheckClientData(string $clientDataB64, string $expectedChallenge, string $expectedOrigin): bool
{
    $cd = json_decode(cwB64uDecode($clientDataB64), true);
    if (!is_array($cd)) { return false; }
    return hash_equals((string)($cd['challenge'] ?? ''), $expectedChallenge)
        && (string)($cd['origin'] ?? '') === $expectedOrigin;
}
