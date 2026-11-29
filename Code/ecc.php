<?php
declare(strict_types=1);



function eccCurve(): array
{
    static $c = null;
    if ($c !== null) { return $c; }

    $c = [
        'p'  => bnFromHex('ffffffff00000001000000000000000000000000ffffffffffffffffffffffff'),
        'n'  => bnFromHex('ffffffff00000000ffffffffffffffffbce6faada7179e84f3b9cac2fc632551'),
        'gx' => bnFromHex('6b17d1f2e12c4247f8bce6e563a440f277037d812deb33a0f4a13945d898c296'),
        'gy' => bnFromHex('4fe342e2fe1a7f9b8ee7eb4a7c0f9e162bce33576b315ececbb6406837bf51f5'),
        'b'  => bnFromHex('5ac635d8aa3a93e7b3ebbd55769886bc651d06b0cc53b0f63bce3c3e27d2604b'),
    ];
    return $c;
}

function eccInfinity(): array
{
    return [bnZero(), bnFromHex('1'), bnZero()];
}

function eccIsInfinity(array $P): bool
{
    return bnCmp($P[2], bnZero()) === 0;
}


function eccDouble(array $P): array
{
    $c = eccCurve();
    if (eccIsInfinity($P) || bnCmp($P[1], bnZero()) === 0) { return eccInfinity(); }

    [$X, $Y, $Z] = $P;
    $p = $c['p'];

    $Y2 = bnMulMod($Y, $Y, $p);
    $Z2 = bnMulMod($Z, $Z, $p);
    $S  = bnMulMod(bnMulMod($X, $Y2, $p), bnFromHex('4'), $p);
    
    $M  = bnMulMod(
        bnMulMod(bnFromHex('3'), bnSubMod($X, $Z2, $p), $p),
        bnAddMod($X, $Z2, $p),
        $p
    );
    $X3 = bnSubMod(bnMulMod($M, $M, $p), bnMulMod($S, bnFromHex('2'), $p), $p);
    $Y2sq = bnMulMod($Y2, $Y2, $p);
    $Y3 = bnSubMod(bnMulMod($M, bnSubMod($S, $X3, $p), $p),
                   bnMulMod(bnFromHex('8'), $Y2sq, $p), $p);
    $Z3 = bnMulMod(bnMulMod(bnFromHex('2'), $Y, $p), $Z, $p);

    return [$X3, $Y3, $Z3];
}


function eccAdd(array $P, array $Q): array
{
    $c = eccCurve();
    if (eccIsInfinity($P)) { return $Q; }
    if (eccIsInfinity($Q)) { return $P; }

    [$X1, $Y1, $Z1] = $P;
    [$X2, $Y2, $Z2] = $Q;
    $p = $c['p'];

    $Z1sq = bnMulMod($Z1, $Z1, $p);
    $Z2sq = bnMulMod($Z2, $Z2, $p);
    $U1 = bnMulMod($X1, $Z2sq, $p);
    $U2 = bnMulMod($X2, $Z1sq, $p);
    $S1 = bnMulMod(bnMulMod($Y1, bnMulMod($Z2sq, $Z2, $p), $p), bnFromHex('1'), $p);
    $S2 = bnMulMod($Y2, bnMulMod($Z1sq, $Z1, $p), $p);

    $H = bnSubMod($U2, $U1, $p);
    $R = bnSubMod($S2, $S1, $p);

    if (bnCmp($H, bnZero()) === 0) {
        if (bnCmp($R, bnZero()) === 0) { return eccDouble($P); }
        return eccInfinity();
    }

    $H2 = bnMulMod($H, $H, $p);
    $H3 = bnMulMod($H2, $H, $p);
    $U1H2 = bnMulMod($U1, $H2, $p);

    $X3 = bnSubMod(bnSubMod(bnMulMod($R, $R, $p), $H3, $p), bnMulMod(bnFromHex('2'), $U1H2, $p), $p);
    $Y3 = bnSubMod(bnMulMod($R, bnSubMod($U1H2, $X3, $p), $p), bnMulMod($S1, $H3, $p), $p);
    $Z3 = bnMulMod(bnMulMod($H, $Z1, $p), $Z2, $p);

    return [$X3, $Y3, $Z3];
}


function eccMul(array $P, array $k): array
{
    $R = eccInfinity();
    $bits = BN_LIMBS * 16;
    for ($i = $bits - 1; $i >= 0; $i--) {
        $R = eccDouble($R);
        $limb = $k[$i >> 4] ?? 0;
        if ((($limb >> ($i & 15)) & 1) === 1) { $R = eccAdd($R, $P); }
    }
    return $R;
}


function eccToAffine(array $P): array
{
    $c = eccCurve();
    if (eccIsInfinity($P)) { return [bnZero(), bnZero()]; }
    $Zi = bnInvMod($P[2], $c['p']);
    $Zi2 = bnMulMod($Zi, $Zi, $c['p']);
    return [
        bnMulMod($P[0], $Zi2, $c['p']),
        bnMulMod($P[1], bnMulMod($Zi2, $Zi, $c['p']), $c['p']),
    ];
}

function eccBase(): array
{
    $c = eccCurve();
    return [$c['gx'], $c['gy'], bnFromHex('1')];
}


function ecdsaParseDer(string $der)
{
    $len = strlen($der);
    if ($len < 8 || ord($der[0]) !== 0x30) { return false; }

    $pos = 2;
    if ((ord($der[1]) & 0x80) !== 0) { $pos = 2 + (ord($der[1]) & 0x7f) + 1; }

    if ($pos >= $len || ord($der[$pos]) !== 0x02) { return false; }
    $rLen = ord($der[$pos + 1]);
    $rHex = bin2hex(substr($der, $pos + 2, $rLen));
    $pos += 2 + $rLen;

    if ($pos >= $len || ord($der[$pos]) !== 0x02) { return false; }
    $sLen = ord($der[$pos + 1]);
    $sHex = bin2hex(substr($der, $pos + 2, $sLen));

    return [bnFromHex($rHex), bnFromHex($sHex)];
}


function ecdsaVerify(array $pubX, array $pubY, string $message, string $derSig): bool
{
    $c = eccCurve();
    $rs = ecdsaParseDer($derSig);
    if ($rs === false) { return false; }
    [$r, $s] = $rs;

    if (bnCmp($r, $c['n']) >= 0 || bnCmp($s, $c['n']) >= 0) { return false; }
    if (bnCmp($r, bnZero()) === 0 || bnCmp($s, bnZero()) === 0) { return false; }

    
    $e = bnFromHex(hash('sha256', $message));
    $e = bnMod($e, $c['n']);

    $w  = bnInvMod($s, $c['n']);
    $u1 = bnMulMod($e, $w, $c['n']);
    $u2 = bnMulMod($r, $w, $c['n']);

    $Q = [$pubX, $pubY, bnFromHex('1')];
    $P1 = eccMul(eccBase(), $u1);
    $P2 = eccMul($Q, $u2);
    $R  = eccAdd($P1, $P2);

    if (eccIsInfinity($R)) { return false; }

    [$x] = eccToAffine($R);
    $xModN = bnMod($x, $c['n']);
    return bnCmp($xModN, $r) === 0;
}


function eccParsePem(string $pem)
{
    if (!preg_match('/-----BEGIN PUBLIC KEY-----(.*?)-----END PUBLIC KEY-----/s', $pem, $m)) { return false; }
    $der = base64_decode(preg_replace('/\s+/', '', $m[1]), true);
    if ($der === false) { return false; }

    $pointPos = strpos($der, "\x03\x42\x00\x04");
    if ($pointPos === false) { return false; }

    $xy = substr($der, $pointPos + 4, 64);
    if (strlen($xy) !== 64) { return false; }

    return [bnFromHex(bin2hex(substr($xy, 0, 32)), ), bnFromHex(bin2hex(substr($xy, 32, 32)) )];
}
