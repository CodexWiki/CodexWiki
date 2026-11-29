<?php
declare(strict_types=1);

require_once CODEX_ROOT . '/Code/imagetools.php';

function cwAvatarAcceptable(string $path): bool
{
    $ok = true;
    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->run('BeforeAvatarCheck', [$path, &$ok]);
    }
    return (bool)$ok;
}

function cwAvatarGifClone($img)
{
    $w = imagesx($img); $h = imagesy($img);
    $n = imagecreatetruecolor($w, $h);
    imagealphablending($n, false);
    imagesavealpha($n, true);
    imagecopy($n, $img, 0, 0, 0, 0, $w, $h);
    return $n;
}

function cwAvatarGifCut(array $gif): array
{
    $w = (int)$gif['width']; $h = (int)$gif['height'];
    if ($w < 1 || $h < 1) { return []; }
    $canvas = imagecreatetruecolor($w, $h);
    if (!$canvas) { return []; }
    $key = imagecolorallocate($canvas, 255, 0, 255);
    imagefill($canvas, 0, 0, $key);
    imagecolortransparent($canvas, $key);
    $snaps = []; $delays = [];
    foreach ($gif['frames'] as $fr) {
        $before = cwAvatarGifClone($canvas);
        $palette = $fr['palette'] ?? [];
        $indices = (string)($fr['indices'] ?? '');
        $fw = (int)$fr['width']; $fh = (int)$fr['height'];
        $left = (int)$fr['left']; $top = (int)$fr['top'];
        $trans = (int)($fr['transparent'] ?? -1);
        $cache = [];
        for ($y = 0; $y < $fh; $y++) {
            for ($x = 0; $x < $fw; $x++) {
                $pi = ord($indices[$y * $fw + $x] ?? "\0");
                if ($trans >= 0 && $pi === $trans) { continue; }
                $rgb = $palette[$pi] ?? null;
                if (!is_array($rgb)) { continue; }
                $ck = $rgb[0] . ',' . $rgb[1] . ',' . $rgb[2];
                if (!isset($cache[$ck])) {
                    $cache[$ck] = imagecolorallocate($canvas, (int)$rgb[0], (int)$rgb[1], (int)$rgb[2]);
                }
                $dx = $left + $x; $dy = $top + $y;
                if ($dx >= 0 && $dx < $w && $dy >= 0 && $dy < $h) {
                    imagesetpixel($canvas, $dx, $dy, $cache[$ck]);
                }
            }
        }
        $snaps[] = cwAvatarGifClone($canvas);
        $delays[] = max(0, (int)($fr['delay'] ?? 0));
        $disposal = (int)($fr['disposal'] ?? 0);
        if ($disposal === 2) {
            imagefill($canvas, 0, 0, $key);
        } elseif ($disposal === 3 && $before) {
            $canvas = $before;
        }
    }
    return ['snapshots' => $snaps, 'delays' => $delays, 'loop' => $gif['loop'] ?? null, 'width' => $w, 'height' => $h];
}

function cwAvatarGifScaleFrame($snap, int $tw, int $th, int $sw, int $sh): array
{
    $pal = imagecreate($tw, $th);
    if (!$pal) { return []; }
    $key = imagecolorallocate($pal, 255, 0, 255);
    imagefill($pal, 0, 0, $key);
    imagecolortransparent($pal, $key);
    for ($y = 0; $y < $th; $y++) {
        $sy = min($sh - 1, (int)floor($y * $sh / $th));
        for ($x = 0; $x < $tw; $x++) {
            $sx = min($sw - 1, (int)floor($x * $sw / $tw));
            $rgb = imagecolorat($snap, $sx, $sy);
            if (($rgb & 0xFFFFFF) === 0xFF00FF) { continue; }
            $r = ($rgb >> 16) & 0xFF; $g = ($rgb >> 8) & 0xFF; $b = $rgb & 0xFF;
            $c = imagecolorresolve($pal, $r, $g, $b);
            imagesetpixel($pal, $x, $y, $c);
        }
    }
    $palette = [];
    $total = imagecolorstotal($pal);
    for ($i = 0; $i < $total; $i++) {
        $c = imagecolorsforindex($pal, $i);
        $palette[$i] = [(int)$c['red'], (int)$c['green'], (int)$c['blue']];
    }
    $indices = '';
    for ($y = 0; $y < $th; $y++) {
        for ($x = 0; $x < $tw; $x++) {
            $indices .= chr((int)imagecolorat($pal, $x, $y));
        }
    }
    return ['width' => $tw, 'height' => $th, 'palette' => $palette, 'indices' => $indices, 'transparent' => $key, 'left' => 0, 'top' => 0, 'disposal' => 1];
}

function cwSaveAnimatedWebp(string $src, string $dest, int $maxBytes): bool
{
    if (!function_exists('exec')) { return false; }
    $bin = '';
    foreach (['/usr/bin/convert', '/usr/local/bin/convert'] as $cand) {
        if (is_file($cand) && is_executable($cand)) { $bin = $cand; break; }
    }
    if ($bin === '') { return false; }
    $tmp = $dest . '.tmp.webp';
    foreach ([92, 88, 84, 80, 76, 72, 68, 64, 60, 56, 52, 48, 44, 40, 36, 32, 28, 24, 20] as $q) {
        @unlink($tmp);
        $cmd = escapeshellarg($bin) . ' ' . escapeshellarg($src)
             . ' -coalesce -resize 128x128 -layers Optimize -quality ' . (int)$q
             . ' ' . escapeshellarg($tmp) . ' 2>/dev/null';
        $out = []; $rc = 1;
        @exec($cmd, $out, $rc);
        if ($rc === 0 && is_file($tmp) && (int)@filesize($tmp) <= $maxBytes) {
            if (!@rename($tmp, $dest)) { @unlink($tmp); return false; }
            @chmod($dest, 0644);
            clearstatcache(true, $dest);
            return true;
        }
    }
    @unlink($tmp);
    return false;
}

function cwAvatarGifDeltaBuild(array $cut, int $side, int $step, int $maxBytes): string
{
    if (empty($cut['snapshots'])) { return ''; }
    $snaps = $cut['snapshots']; $delays = $cut['delays'];
    $w = (int)$cut['width']; $h = (int)$cut['height'];
    $scale = min(1.0, $side / max(1, max($w, $h)));
    $tw = max(1, (int)round($w * $scale));
    $th = max(1, (int)round($h * $scale));
    $frames = [];
    $prev = null;
    $pending = 0;
    foreach ($snaps as $i => $snap) {
        $pending += max(0, (int)($delays[$i] ?? 0));
        if ($i % $step !== 0) {
            if ($frames !== []) { $frames[count($frames) - 1]['delay'] += $pending; }
            $pending = 0;
            continue;
        }
        $cur = imagecreatetruecolor($tw, $th);
        imagecopyresampled($cur, $snap, 0, 0, 0, 0, $tw, $th, $w, $h);
        $minX = $tw; $minY = $th; $maxX = -1; $maxY = -1;
        for ($y = 0; $y < $th; $y++) {
            for ($x = 0; $x < $tw; $x++) {
                $rgb = imagecolorat($cur, $x, $y) & 0xFFFFFF;
                if ($prev !== null && (imagecolorat($prev, $x, $y) & 0xFFFFFF) === $rgb) { continue; }
                if ($x < $minX) { $minX = $x; }
                if ($x > $maxX) { $maxX = $x; }
                if ($y < $minY) { $minY = $y; }
                if ($y > $maxY) { $maxY = $y; }
            }
        }
        if ($maxX < 0) {
            if ($frames !== []) { $frames[count($frames) - 1]['delay'] += $pending; }
            $pending = 0;
            $prev = $cur;
            continue;
        }
        $bw = $maxX - $minX + 1; $bh = $maxY - $minY + 1;
        $pal = imagecreate($bw, $bh);
        $key = imagecolorallocate($pal, 255, 0, 255);
        imagefill($pal, 0, 0, $key);
        imagecolortransparent($pal, $key);
        for ($y = $minY; $y <= $maxY; $y++) {
            for ($x = $minX; $x <= $maxX; $x++) {
                $rgb = imagecolorat($cur, $x, $y) & 0xFFFFFF;
                if ($prev !== null && (imagecolorat($prev, $x, $y) & 0xFFFFFF) === $rgb) { continue; }
                $c = imagecolorresolve($pal, ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
                imagesetpixel($pal, $x - $minX, $y - $minY, $c);
            }
        }
        $palette = [];
        $total = imagecolorstotal($pal);
        for ($ci = 0; $ci < $total; $ci++) {
            $c = imagecolorsforindex($pal, $ci);
            $palette[$ci] = [(int)$c['red'], (int)$c['green'], (int)$c['blue']];
        }
        $indices = '';
        for ($y = 0; $y < $bh; $y++) {
            for ($x = 0; $x < $bw; $x++) {
                $indices .= chr((int)imagecolorat($pal, $x, $y));
            }
        }
        $frames[] = [
            'left' => $minX, 'top' => $minY, 'width' => $bw, 'height' => $bh,
            'palette' => $palette, 'indices' => $indices, 'transparent' => $key,
            'disposal' => 1, 'delay' => $pending,
        ];
        $pending = 0;
        $prev = $cur;
    }
    if ($pending > 0 && $frames !== []) { $frames[count($frames) - 1]['delay'] += $pending; }
    if (count($frames) < 2) { return ''; }
    $g2 = ['width' => $tw, 'height' => $th, 'frames' => $frames, 'loop' => $cut['loop']];
    $built = cwGifAnimateBuild($g2, 1.0);
    if ($built === '' || strlen($built) > $maxBytes) { return ''; }
    return $built;
}

function cwAvatarGifBuild(array $cut, int $step, int $side, int $maxBytes): string
{
    if (empty($cut['snapshots'])) { return ''; }
    $snaps = $cut['snapshots']; $delays = $cut['delays'];
    $w = (int)$cut['width']; $h = (int)$cut['height'];
    $scale = min(1.0, $side / max(1, max($w, $h)));
    $tw = max(1, (int)round($w * $scale));
    $th = max(1, (int)round($h * $scale));
    $frames = [];
    $acc = 0;
    $kept = 0;
    foreach ($snaps as $i => $snap) {
        $acc += max(0, (int)($delays[$i] ?? 0));
        if ($i % $step !== 0) { continue; }
        $fr = cwAvatarGifScaleFrame($snap, $tw, $th, $w, $h);
        if (empty($fr)) { continue; }
        $fr['delay'] = $acc;
        $acc = 0;
        $frames[] = $fr;
        $kept++;
    }
    if ($acc > 0 && $frames !== []) {
        $frames[count($frames) - 1]['delay'] += $acc;
    }
    if ($kept < 2) { return ''; }
    $g2 = ['width' => $tw, 'height' => $th, 'frames' => $frames, 'loop' => $cut['loop']];
    $built = cwGifAnimateBuild($g2, 1.0);
    if ($built === '' || strlen($built) > $maxBytes) { return ''; }
    return $built;
}

function cwSaveAnimatedAvatar(string $src, string $dest, int $maxBytes = 100 * 1024): bool
{
    $raw = (string)@file_get_contents($src);
    $gif = cwGifParse($raw);
    if (empty($gif) || count($gif['frames'] ?? []) < 2) { return false; }
    $cut = cwAvatarGifCut($gif);
    if (empty($cut['snapshots'])) { return false; }

    $steps = [1, 2, 3, 4, 6, 8, 10, 12, 16];
    foreach ($steps as $step) {
        foreach ([96, 80, 64, 48] as $side) {
            $built = cwAvatarGifDeltaBuild($cut, $side, $step, $maxBytes);
            if ($built !== '') {
                if (@file_put_contents($dest, $built) === false) { return false; }
                @chmod($dest, 0644);
                clearstatcache(true, $dest);
                return (int)@filesize($dest) <= $maxBytes;
            }
        }
    }
    foreach ([96, 80, 64, 48, 32] as $side) {
        foreach ($steps as $step) {
            $built = cwAvatarGifBuild($cut, $step, $side, $maxBytes);
            if ($built !== '') {
                if (@file_put_contents($dest, $built) === false) { return false; }
                @chmod($dest, 0644);
                clearstatcache(true, $dest);
                return (int)@filesize($dest) <= $maxBytes;
            }
        }
    }
    return false;
}

function cwSaveAvatar(string $user, array $file): string
{
    if (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}][A-Za-z0-9_\-\x{4e00}-\x{9fa5}]{0,31}$/u', $user)) {
        return '用户名不合法。';
    }
    if ((int)($file['error'] ?? 1) !== UPLOAD_ERR_OK) { return '上传失败，错误码 ' . (int)$file['error']; }
    $size = (int)($file['size'] ?? 0);
    $max  = 2 * 1024 * 1024;
    if ($size <= 0 || $size > $max) { return '文件必须小于 2MB。'; }
    if (function_exists('cwScriptNameBlocked') && cwScriptNameBlocked((string)($file['name'] ?? ''))) {
        return '文件名包含脚本入口特征，已拒绝。';
    }

    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] <= 0 || $info[1] <= 0) { return '这不是有效的图片。'; }
    if (!in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        return '只支持 PNG、JPG、WebP、GIF。';
    }
    if (function_exists('cwImageRuntimeIssues') && cwImageRuntimeIssues() !== []) { return '服务器缺少完整的 GD 图片编解码能力，无法处理头像。'; }
    if (function_exists('cwImagePayloadIssue')) {
        $payloadIssue = cwImagePayloadIssue((string)$file['tmp_name']);
        if ($payloadIssue !== '') { return $payloadIssue; }
    }

    
    $w = (int)$info[0]; $h = (int)$info[1];
    if ($w > 8000 || $h > 8000 || ($w * $h) > 16000000) {
        return '头像尺寸 ' . $w . '×' . $h . ' 超出上限（单边 ≤ 8000、总像素 ≤ 1600 万），请先缩小。';
    }

    $dir = CODEX_ROOT . '/Data/Avatars';
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    $slug = md5($user);
    foreach (['png', 'jpg', 'webp', 'gif'] as $e) { @unlink($dir . '/' . $slug . '.' . $e); }

    if ($info[2] === IMAGETYPE_GIF && function_exists('cwGifParse')) {
        $rawGif = (string)@file_get_contents($file['tmp_name']);
        $parsedGif = cwGifParse($rawGif);
        $frameCount = count($parsedGif['frames'] ?? []);
        if ($frameCount >= 2) {
            if ($frameCount > 300 || ($frameCount * max(1, (int)$w) * max(1, (int)$h)) > 64000000) {
                return '动态头像帧数或解码总量过大，已拒绝。';
            }
            $outWebp = $dir . '/' . $slug . '.webp';
            if (cwSaveAnimatedWebp($file['tmp_name'], $outWebp, 200000)) {
                if (!cwAvatarAcceptable($outWebp)) {
                    @unlink($outWebp);
                    return '这张图片没有通过内容检查，已恢复默认头像。';
                }
                return '';
            }
            return '动态头像必须转换为 WebP；转换失败，已拒绝，不会降级成低帧 GIF。';
        }
    }

    $src = null;
    switch ($info[2]) {
        case IMAGETYPE_PNG:
            if (function_exists('imagecreatefrompng')) { $src = @imagecreatefrompng($file['tmp_name']); }
            break;
        case IMAGETYPE_JPEG:
            if (function_exists('imagecreatefromjpeg')) { $src = @imagecreatefromjpeg($file['tmp_name']); }
            break;
        case IMAGETYPE_WEBP:
            if (function_exists('imagecreatefromwebp')) { $src = @imagecreatefromwebp($file['tmp_name']); }
            break;
        case IMAGETYPE_GIF:
            if (function_exists('imagecreatefromgif')) { $src = @imagecreatefromgif($file['tmp_name']); }
            break;
    }
    if (!$src) { return '图片读取失败，文件可能已损坏。'; }

    $side = min($w, $h);
    $sx = (int)(($w - $side) / 2);
    $sy = (int)(($h - $side) / 2);

    $dst = imagecreatetruecolor(256, 256);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, 256, 256, $side, $side);

    if ($info[2] === IMAGETYPE_GIF && function_exists('imagewebp')) {
        $out = $dir . '/' . $slug . '.webp';
        $saved = false;
        foreach ([92, 86, 80, 74, 68, 60, 52, 44, 36, 28] as $q) {
            if (@imagewebp($dst, $out, $q) && (int)@filesize($out) <= 200000) { $saved = true; break; }
        }
        if (!$saved) { @unlink($out); return 'GIF 头像转换为 WebP 失败，已拒绝。'; }
    } else {
        $out = $dir . '/' . $slug . '.png';
        imagepng($dst, $out, 6);
    }
    @chmod($out, 0644);

    
    if (!cwAvatarAcceptable($out)) {
        @unlink($out);
        return '这张图片没有通过内容检查，已恢复默认头像。';
    }

    return '';
}
