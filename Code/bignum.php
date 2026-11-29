<?php
declare(strict_types=1);



const BN_LIMBS = 32;

function bnZero(): array
{
    return array_fill(0, BN_LIMBS, 0);
}

function bnFromHex(string $hex): array
{
    $hex = ltrim($hex, '0');
    if ($hex === '') { return bnZero(); }
    $n = bnZero();
    $pos = 0;
    
    $chunks = str_split(str_pad($hex, (int)(ceil(strlen($hex) / 4)) * 4, '0', STR_PAD_LEFT), 4);
    $chunks = array_reverse($chunks);
    foreach ($chunks as $c) {
        if ($pos >= BN_LIMBS) { break; }
        $n[$pos++] = hexdec($c) & 0xffff;
    }
    return $n;
}

function bnToHex(array $a): string
{
    $out = '';
    for ($i = BN_LIMBS - 1; $i >= 0; $i--) {
        $out .= str_pad(dechex($a[$i] & 0xffff), 4, '0', STR_PAD_LEFT);
    }
    return ltrim($out, '0') === '' ? '0' : ltrim($out, '0');
}

function bnCmp(array $a, array $b): int
{
    for ($i = BN_LIMBS - 1; $i >= 0; $i--) {
        if ($a[$i] !== $b[$i]) { return $a[$i] > $b[$i] ? 1 : -1; }
    }
    return 0;
}

function bnAdd(array $a, array $b): array
{
    $r = bnZero();
    $carry = 0;
    for ($i = 0; $i < BN_LIMBS; $i++) {
        $v = $a[$i] + $b[$i] + $carry;
        $r[$i] = $v & 0xffff;
        $carry = $v >> 16;
    }
    return $r;
}


function bnSub(array $a, array $b): array
{
    $r = bnZero();
    $borrow = 0;
    for ($i = 0; $i < BN_LIMBS; $i++) {
        $v = $a[$i] - $b[$i] - $borrow;
        if ($v < 0) { $v += 0x10000; $borrow = 1; } else { $borrow = 0; }
        $r[$i] = $v & 0xffff;
    }
    return $r;
}


function bnMulRaw(array $a, array $b): array
{
    $r = array_fill(0, BN_LIMBS * 2, 0);
    for ($i = 0; $i < BN_LIMBS; $i++) {
        if ($a[$i] === 0) { continue; }
        $carry = 0;
        for ($j = 0; $j < BN_LIMBS; $j++) {
            $idx = $i + $j;
            $v = $r[$idx] + $a[$i] * $b[$j] + $carry;
            $r[$idx] = $v & 0xffff;
            $carry = $v >> 16;
        }
        $idx = $i + BN_LIMBS;
        while ($carry > 0) {
            $v = $r[$idx] + $carry;
            $r[$idx] = $v & 0xffff;
            $carry = $v >> 16;
            $idx++;
        }
    }
    return $r;
}


function bnMod(array $a, array $m): array
{
    $r = bnZero();
    for ($k = BN_LIMBS * 16 - 1; $k >= 0; $k--) {
        
        $carry = 0;
        for ($j = 0; $j < BN_LIMBS; $j++) {
            $v = ($r[$j] << 1) | $carry;
            $r[$j] = $v & 0xffff;
            $carry = $v >> 16;
        }
        $limb = $a[$k >> 4] ?? 0;
        $r[0] |= ($limb >> ($k & 15)) & 1;
        if (bnCmp($r, $m) >= 0) { $r = bnSub($r, $m); }
    }
    return $r;
}

function bnMulMod(array $a, array $b, array $m): array
{
    return bnMod(bnMulRaw($a, $b), $m);
}

function bnAddMod(array $a, array $b, array $m): array
{
    $s = bnAdd($a, $b);
    if (bnCmp($s, $m) >= 0) { $s = bnSub($s, $m); }
    return $s;
}

function bnSubMod(array $a, array $b, array $m): array
{
    if (bnCmp($a, $b) >= 0) { return bnSub($a, $b); }
    return bnSub(bnAdd($a, $m), $b);
}


function bnModPow(array $base, array $exp, array $mod): array
{
    $r = bnFromHex('1');
    $b = $base;
    while (bnCmp($exp, bnZero()) > 0) {
        if (($exp[0] & 1) === 1) { $r = bnMulMod($r, $b, $mod); }
        bnShiftRight1($exp);
        if (bnCmp($exp, bnZero()) > 0) { $b = bnMulMod($b, $b, $mod); }
    }
    return $r;
}


function bnInvMod(array $a, array $m): array
{
    $e = bnSub($m, bnFromHex('2'));
    return bnModPow($a, $e, $m);
}

function bnShiftRight1(array &$a): void
{
    $carry = 0;
    for ($i = BN_LIMBS - 1; $i >= 0; $i--) {
        $v = $a[$i];
        $a[$i] = (($v >> 1) | ($carry << 15)) & 0xffff;
        $carry = $v & 1;
    }
}
