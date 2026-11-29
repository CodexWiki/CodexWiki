<?php
declare(strict_types=1);

function cwImageRuntimeIssues(): array
{
    $issues = [];
    if (!extension_loaded('gd')) { return ['GD 扩展未安装']; }
    $need = [
        'imagecreatefromjpeg', 'imagecreatefrompng', 'imagecreatefromgif', 'imagecreatefromwebp',
        'imagejpeg', 'imagepng', 'imagegif', 'imagewebp',
        'imagecreatetruecolor', 'imagecopyresampled', 'imagesx', 'imagesy', 'imagedestroy',
        'imagealphablending', 'imagesavealpha', 'imagecolorallocatealpha', 'imagefilledrectangle',
    ];
    foreach ($need as $fn) {
        if (!function_exists($fn)) { $issues[] = $fn; }
    }
    return $issues;
}

function cwImageRuntimeOk(): bool
{
    return cwImageRuntimeIssues() === [];
}

function cwImageSize(string $path): ?array
{
    if (!is_file($path) || filesize($path) < 12) { return null; }
    $fh = @fopen($path, 'rb');
    if (!$fh) { return null; }
    $head = (string)fread($fh, 32);

    if (str_starts_with($head, "\x89PNG")) {
        $w = unpack('N', substr($head, 16, 4))[1] ?? 0;
        $h = unpack('N', substr($head, 20, 4))[1] ?? 0;
        fclose($fh);
        return ($w > 0 && $h > 0) ? ['width' => (int)$w, 'height' => (int)$h] : null;
    }

    if (str_starts_with($head, 'GIF8')) {
        $w = unpack('v', substr($head, 6, 2))[1] ?? 0;
        $h = unpack('v', substr($head, 8, 2))[1] ?? 0;
        fclose($fh);
        return ['width' => (int)$w, 'height' => (int)$h];
    }

    if (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') {
        $chunk = substr($head, 12, 4);
        fclose($fh);
        if ($chunk === 'VP8X') {
            $raw = (string)file_get_contents($path, false, null, 24, 6);
            if (strlen($raw) >= 6) {
                $w = (ord($raw[0]) | (ord($raw[1]) << 8) | (ord($raw[2]) << 16)) + 1;
                $h = (ord($raw[3]) | (ord($raw[4]) << 8) | (ord($raw[5]) << 16)) + 1;
                return ['width' => (int)$w, 'height' => (int)$h];
            }
        }
        if ($chunk === 'VP8 ') {
            $raw = (string)file_get_contents($path, false, null, 26, 4);
            if (strlen($raw) >= 4) {
                return ['width' => ord($raw[0]) | (ord($raw[1]) << 8),
                        'height' => ord($raw[2]) | (ord($raw[3]) << 8)];
            }
        }
        return null;
    }

    if (str_starts_with($head, "\xFF\xD8")) {
        fseek($fh, 2);
        $guard = 0;
        while (!feof($fh) && $guard++ < 200) {
            $marker = (string)fread($fh, 2);
            if (strlen($marker) < 2 || $marker[0] !== "\xFF") { break; }
            $type = ord($marker[1]);

            if (($type >= 0xC0 && $type <= 0xCF) && !in_array($type, [0xC4, 0xC8, 0xCC], true)) {
                $len = unpack('n', (string)fread($fh, 2))[1] ?? 0;
                fread($fh, 1);
                $h = unpack('n', (string)fread($fh, 2))[1] ?? 0;
                $w = unpack('n', (string)fread($fh, 2))[1] ?? 0;
                fclose($fh);
                return ($w > 0 && $h > 0) ? ['width' => (int)$w, 'height' => (int)$h] : null;
            }
            $len = unpack('n', (string)fread($fh, 2))[1] ?? 0;
            if ($len < 2) { break; }
            fseek($fh, $len - 2, SEEK_CUR);
        }
        fclose($fh);
        return null;
    }

    fclose($fh);
    return null;
}

function cwImageThumb(string $src, int $width = 320): ?string
{

    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $__url = null;
        $GLOBALS['hooks']->run('BeforeThumb', [$src, $width, &$__url]);
        if (is_string($__url) && $__url !== '') { return $__url; }
    }

    if (!is_file($src) || !extension_loaded('gd')) { return null; }
    $info = @getimagesize($src);
    if (!$info || $info[0] <= 0) { return null; }
    if ($info[0] > 8000 || $info[1] > 8000 || ($info[0] * $info[1]) > 16000000) { return null; }
    if ($info[0] <= $width) { return null; }

    $name = basename($src);
    $thumbDir = CODEX_ROOT . '/Data/Images/thumb';
    if (!is_dir($thumbDir)) { @mkdir($thumbDir, 0755, true); }
    
    $__usePng = !function_exists('imagejpeg');
    $outName  = pathinfo($name, PATHINFO_FILENAME) . '-' . $width . 'w.' . ($__usePng ? 'png' : 'jpg');
    $outPath  = $thumbDir . '/' . $outName;
    if (is_file($outPath) && filemtime($outPath) >= filemtime($src)) {
        return 'Data/Images/thumb/' . $outName;
    }

    $srcRes = null;
    switch ($info[2]) {
        case IMAGETYPE_JPEG:
            if (function_exists('imagecreatefromjpeg')) { $srcRes = @imagecreatefromjpeg($src); }
            break;
        case IMAGETYPE_PNG:
            if (function_exists('imagecreatefrompng')) { $srcRes = @imagecreatefrompng($src); }
            break;
        case IMAGETYPE_GIF:
            if (function_exists('imagecreatefromgif')) { $srcRes = @imagecreatefromgif($src); }
            break;
        case IMAGETYPE_WEBP:
            if (function_exists('imagecreatefromwebp')) { $srcRes = @imagecreatefromwebp($src); }
            break;
    }
    if (!$srcRes && function_exists('imagecreatefromstring')) {
        $srcRes = @imagecreatefromstring((string)@file_get_contents($src));
    }
    if (!$srcRes) {
        
        
        $im = trim((string)@shell_exec('command -v convert 2>/dev/null'));
        if ($im !== '' && function_exists('exec') && !$__usePng) {
            $cmd = escapeshellarg($im) . ' ' . escapeshellarg($src)
                 . ' -auto-orient -resize ' . $width . 'x -quality 82 '
                 . escapeshellarg($outPath) . ' 2>/dev/null';
            @exec($cmd, $o, $rc);
            if ($rc === 0 && is_file($outPath)) { return 'Data/Images/thumb/' . $outName; }
        }
        return null;
    }

    $ratio = $width / $info[0];
    $h = (int)max(1, round($info[1] * $ratio));
    $dst = imagecreatetruecolor($width, $h);

    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
    imagefilledrectangle($dst, 0, 0, $width, $h, $transparent);
    imagecopyresampled($dst, $srcRes, 0, 0, 0, 0, $width, $h, $info[0], $info[1]);
    $ok = $__usePng ? @imagepng($dst, $outPath, 8) : @imagejpeg($dst, $outPath, 82);
    return $ok ? 'Data/Images/thumb/' . $outName : null;
}

function cwImageUsage($driver, string $filename): array
{
    $needle = 'File:' . $filename;
    $needle2 = basename($filename);
    $out = [];
    foreach ($driver->listPages() as $p) {
        $t = (string)$p['title'];
        $c = $driver->readPage($t);
        if ($c === '') { continue; }
        if (mb_stripos($c, $needle) !== false
            || (mb_stripos($c, '<gallery') !== false && mb_stripos($c, $needle2) !== false)) {
            $out[] = $t;
        }
    }
    sort($out);
    return $out;
}

function cwImageOrphans($driver): array
{
    $dir = CODEX_ROOT . '/Data/Images';
    $out = [];
    foreach (glob($dir . '/*') ?: [] as $f) {
        if (!is_file($f)) { continue; }
        $name = basename($f);
        if (str_starts_with($name, '.')) { continue; }
        if (cwImageUsage($driver, $name)) { continue; }
        $out[] = [
            'name' => $name,
            'size' => (int)filesize($f),
            'time' => (int)filemtime($f),
        ];
    }
    usort($out, fn($a, $b) => $b['size'] <=> $a['size']);
    return $out;
}

function cwFormatBytes(int $bytes): string
{
    if ($bytes < 1024) { return $bytes . ' B'; }
    if ($bytes < 1048576) { return round($bytes / 1024, 1) . ' KB'; }
    if ($bytes < 1073741824) { return round($bytes / 1048576, 2) . ' MB'; }
    return round($bytes / 1073741824, 2) . ' GB';
}




function cwImagePaletteCopy($src, int $colors)
{
    $w = imagesx($src);
    $h = imagesy($src);
    $dst = imagecreatetruecolor($w, $h);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagefilledrectangle($dst, 0, 0, $w, $h, imagecolorallocatealpha($dst, 255, 255, 255, 127));
    imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
    imagetruecolortopalette($dst, false, max(2, $colors));
    imagealphablending($dst, true);
    imagesavealpha($dst, true);
    return $dst;
}


function cwImageSanitize(string $path): bool
{
    if (!is_file($path) || cwImageRuntimeIssues() !== []) { return false; }
    $info = @getimagesize($path);
    if (!$info || $info[0] < 1 || $info[1] < 1) { return false; }
    if ($info[0] > 8000 || $info[1] > 8000 || ($info[0] * $info[1]) > 16000000) { return false; }
    $type = (int)$info[2];

    if ($type === IMAGETYPE_GIF) {
        $rawGif = (string)@file_get_contents($path);
        $anim = cwGifParse($rawGif);
        if (!empty($anim) && count($anim['frames']) > 1) {
            $built = cwGifAnimateBuild($anim, 1.0);
            if ($built !== '') {
                $tmp = $path . '.anim';
                if (@file_put_contents($tmp, $built) !== false) {
                    $oi = @getimagesize($tmp);
                    if ($oi && strtolower((string)($oi['mime'] ?? '')) === 'image/gif'
                        && @rename($tmp, $path)) {
                        @chmod($path, 0640);
                        return true;
                    }
                    @unlink($tmp);
                }
            }
            return false;
        }
    }

    $src = null;
    if ($type === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
        $src = @imagecreatefromjpeg($path);
    } elseif ($type === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
        $src = @imagecreatefrompng($path);
    } elseif ($type === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
        $src = @imagecreatefromwebp($path);
    } elseif ($type === IMAGETYPE_GIF && function_exists('imagecreatefromgif')) {
        $src = @imagecreatefromgif($path);
    }
    if (!$src) { return false; }

    if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($path);
        $o = (int)($exif['Orientation'] ?? 1);
        if ($o === 3) { $src = imagerotate($src, 180, 0); }
        elseif ($o === 6) { $src = imagerotate($src, -90, 0); }
        elseif ($o === 8) { $src = imagerotate($src, 90, 0); }
        elseif ($o === 2) { imageflip($src, IMG_FLIP_HORIZONTAL); }
        elseif ($o === 5) { $src = imagerotate($src, -90, 0); imageflip($src, IMG_FLIP_HORIZONTAL); }
        elseif ($o === 7) { $src = imagerotate($src, 90, 0); imageflip($src, IMG_FLIP_HORIZONTAL); }
        elseif ($o === 4) { imageflip($src, IMG_FLIP_VERTICAL); }
        if (!$src) { return false; }
    }

    $w = imagesx($src); $h = imagesy($src);
    $dst = imagecreatetruecolor($w, $h);
    if (!$dst) { @cwGdRelease($src); return false; }
    if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $trans = imagecolorallocatealpha($dst, 255, 255, 255, 127);
        imagefilledrectangle($dst, 0, 0, $w, $h, $trans);
    } else {
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $w, $h, $white);
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $w, $h);

    $tmp = $path . '.clean';
    if ($type === IMAGETYPE_JPEG) { $ok = @imagejpeg($dst, $tmp, 90); }
    elseif ($type === IMAGETYPE_PNG) { $ok = @imagepng($dst, $tmp, 6); }
    elseif ($type === IMAGETYPE_GIF) { $ok = @imagegif($dst, $tmp); }
    else { $ok = function_exists('imagewebp') ? @imagewebp($dst, $tmp, 90) : false; }

    @cwGdRelease($src);
    @cwGdRelease($dst);
    if (!$ok || !is_file($tmp) || filesize($tmp) <= 0) { @unlink($tmp); return false; }
    $outInfo = @getimagesize($tmp);
    $expected = $type === IMAGETYPE_JPEG ? 'image/jpeg'
        : ($type === IMAGETYPE_PNG ? 'image/png'
        : ($type === IMAGETYPE_GIF ? 'image/gif' : 'image/webp'));
    if (!$outInfo || strtolower((string)($outInfo['mime'] ?? '')) !== $expected) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    @chmod($path, 0640);
    return true;
}

function cwImageShrink(string $path, int $maxBytes = 200000): int
{
    if (!is_file($path) || !extension_loaded('gd')) {
        return is_file($path) ? (int)filesize($path) : 0;
    }
    $size = (int)filesize($path);
    if ($size <= $maxBytes) { return $size; }

    $info = @getimagesize($path);
    if (!$info || $info[0] < 1 || $info[1] < 1) { return $size; }
    if ($info[0] > 8000 || $info[1] > 8000 || ($info[0] * $info[1]) > 16000000) { return $size; }
    $type = (int)$info[2];

    if ($type === IMAGETYPE_GIF) {
        $anim = cwGifParse((string)@file_get_contents($path));
        if (!empty($anim) && count($anim['frames']) > 1) {
            $n = cwGifAnimateCompress($path, $maxBytes);
            return $n > 0 ? $n : $size;
        }
    }

    $src = null;
    
    
    switch ($type) {
        case IMAGETYPE_JPEG:
            if (function_exists('imagecreatefromjpeg')) { $src = @imagecreatefromjpeg($path); }
            break;
        case IMAGETYPE_PNG:
            if (function_exists('imagecreatefrompng')) { $src = @imagecreatefrompng($path); }
            break;
        case IMAGETYPE_WEBP:
            if (function_exists('imagecreatefromwebp')) { $src = @imagecreatefromwebp($path); }
            break;
        case IMAGETYPE_GIF:
            if (function_exists('imagecreatefromgif')) { $src = @imagecreatefromgif($path); }
            break;
        default: return $size;
    }
    if (!$src) { return $size; }

    $w0 = imagesx($src);
    $h0 = imagesy($src);

    if ($type === IMAGETYPE_PNG) {
        return cwShrinkPng($path, $src, $maxBytes, $size, $w0, $h0);
    }

    
    $tmp = $path . '.shrink';
    $best = $size;
    foreach ([85, 78, 70, 62, 54, 46, 38, 30] as $q) {
        if ($type === IMAGETYPE_WEBP && function_exists('imagewebp')) {
            $ok = @imagewebp($src, $tmp, $q);
        } elseif ($type === IMAGETYPE_JPEG && function_exists('imagejpeg')) {
            $ok = @imagejpeg($src, $tmp, $q);
        } elseif ($type === IMAGETYPE_GIF && function_exists('imagegif')) {
            $ok = @imagegif($src, $tmp);
        } else {
            $ok = false;
        }
        if (!$ok) { break; }
        clearstatcache(true, $tmp);
        $bytes = (int)@filesize($tmp);
        if ($bytes > 0 && $bytes <= $maxBytes) {
            @rename($tmp, $path);
            @cwGdRelease($src);
            return $bytes;
        }
        if ($bytes > 0 && $bytes < $best) { $best = $bytes; }
    }

    
    $cur = $best > 0 ? $best : $size;
    $scale = sqrt($maxBytes / max(1, $cur)) * 0.92;
    $scale = max(0.10, min(0.92, $scale));
    for ($round = 0; $round < 8; $round++) {
        $nw = max(1, (int)round($w0 * $scale));
        $nh = max(1, (int)round($h0 * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        if ($type === IMAGETYPE_WEBP) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefilledrectangle($dst, 0, 0, $nw, $nh, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w0, $h0);
        if ($type === IMAGETYPE_WEBP && function_exists('imagewebp')) {
            $ok = @imagewebp($dst, $tmp, 72);
        } elseif ($type === IMAGETYPE_JPEG && function_exists('imagejpeg')) {
            $ok = @imagejpeg($dst, $tmp, 72);
        } elseif ($type === IMAGETYPE_GIF && function_exists('imagegif')) {
            $ok = @imagegif($dst, $tmp);
        } else {
            $ok = false;
        }
        @cwGdRelease($dst);
        if (!$ok) { break; }
        clearstatcache(true, $tmp);
        $bytes = (int)@filesize($tmp);
        if ($bytes > 0 && $bytes <= $maxBytes) {
            @rename($tmp, $path);
            @cwGdRelease($src);
            return $bytes;
        }
        $scale *= 0.82;
        if ($scale < 0.08) { break; }
    }

    @unlink($tmp);
    @cwGdRelease($src);
    return $size;
}


function cwShrinkPng(string $path, $src, int $maxBytes, int $origSize, int $w0, int $h0): int
{
    $tmp = $path . '.shrink';

    $try = function ($img, int $colors) use ($tmp) {
        $cand = $colors > 0 ? cwImagePaletteCopy($img, $colors) : $img;
        $ok = @imagepng($cand, $tmp, 9);
        if ($colors > 0) { @cwGdRelease($cand); }
        if (!$ok) { return -1; }
        clearstatcache(true, $tmp);
        return (int)@filesize($tmp);
    };

    $bytes = $try($src, 0);
    if ($bytes > 0 && $bytes <= $maxBytes) { @rename($tmp, $path); @cwGdRelease($src); return $bytes; }

    $bytes = $try($src, 256);
    if ($bytes > 0 && $bytes <= $maxBytes) { @rename($tmp, $path); @cwGdRelease($src); return $bytes; }

    $cur = $bytes > 0 ? $bytes : $origSize;
    $scale = sqrt($maxBytes / max(1, $cur)) * 0.90;
    $scale = max(0.10, min(0.90, $scale));
    for ($round = 0; $round < 8; $round++) {
        $nw = max(1, (int)round($w0 * $scale));
        $nh = max(1, (int)round($h0 * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefilledrectangle($dst, 0, 0, $nw, $nh, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w0, $h0);
        $b = $try($dst, 256);
        @cwGdRelease($dst);
        if ($b > 0 && $b <= $maxBytes) { @rename($tmp, $path); @cwGdRelease($src); return $b; }
        $scale *= 0.82;
        if ($scale < 0.08) { break; }
    }

    @unlink($tmp);
    @cwGdRelease($src);
    return $origSize;
}

/**
 * 生成小体积缩略图（目标几十 KB）。输出格式与原图一致，保留透明通道（GIF 除外）。
 * 返回 width/height/size，失败返回空数组。
 */
function cwImageThumbnail(string $src, string $dest, int $maxBytes = 40960, int $maxLong = 240): array
{
    if (!is_file($src) || cwImageRuntimeIssues() !== []) { return []; }
    $info = @getimagesize($src);
    if (!$info || (int)$info[0] < 1 || (int)$info[1] < 1) { return []; }
    $type = (int)$info[2];
    if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) { return []; }

    if (($type === IMAGETYPE_GIF || $type === IMAGETYPE_WEBP) && function_exists('exec')) {
        $bin = '';
        foreach (['/usr/bin/convert', '/usr/local/bin/convert'] as $cand) {
            if (is_file($cand) && is_executable($cand)) { $bin = $cand; break; }
        }
        if ($bin !== '') {
            $dir0 = dirname($dest);
            if (!is_dir($dir0)) { @mkdir($dir0, 0755, true); }
            foreach ([$maxLong, (int)round($maxLong * 0.75), (int)round($maxLong * 0.55)] as $long) {
                foreach ([82, 74, 66, 58, 50] as $q) {
                    $tmp = $dest . '.statictmp';
                    @unlink($tmp);
                    @exec(escapeshellarg($bin) . ' ' . escapeshellarg($src) . '[0]'
                        . ' -auto-orient -resize ' . (int)$long . 'x' . (int)$long
                        . ' -strip -quality ' . (int)$q
                        . ' -define webp:method=4 ' . escapeshellarg('webp:' . $tmp) . ' 2>/dev/null', $o, $rc);
                    if ($rc === 0 && is_file($tmp) && (int)@filesize($tmp) <= $maxBytes) {
                        $ti = @getimagesize($tmp);
                        if ($ti && (int)$ti[0] > 0) {
                            if (@rename($tmp, $dest)) {
                                @chmod($dest, 0644);
                                clearstatcache(true, $dest);
                                return ['width' => (int)$ti[0], 'height' => (int)$ti[1], 'size' => (int)@filesize($dest)];
                            }
                        }
                    }
                    @unlink($tmp);
                }
            }
        }
    }

    $loaders = [
        IMAGETYPE_JPEG => 'imagecreatefromjpeg',
        IMAGETYPE_PNG  => 'imagecreatefrompng',
        IMAGETYPE_GIF  => 'imagecreatefromgif',
        IMAGETYPE_WEBP => 'imagecreatefromwebp',
    ];
    $loader = $loaders[$type] ?? null;
    $srcImg = $loader ? @$loader($src) : false;
    if (!$srcImg) { return []; }

    $w0 = imagesx($srcImg); $h0 = imagesy($srcImg);
    $dir = dirname($dest);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) { @cwGdRelease($srcImg); return []; }

    $bestTmp = ''; $bestSize = PHP_INT_MAX; $bestW = 0; $bestH = 0;
    foreach ([$maxLong, (int)round($maxLong * 0.75), (int)round($maxLong * 0.55)] as $long) {
        $scale = min(1, $long / max($w0, $h0));
        $nw = max(1, (int)round($w0 * $scale));
        $nh = max(1, (int)round($h0 * $scale));
        $dstImg = imagecreatetruecolor($nw, $nh);
        if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
            imagealphablending($dstImg, false);
            imagesavealpha($dstImg, true);
            imagefilledrectangle($dstImg, 0, 0, $nw, $nh, imagecolorallocatealpha($dstImg, 255, 255, 255, 127));
        } else {
            imagefilledrectangle($dstImg, 0, 0, $nw, $nh, imagecolorallocate($dstImg, 255, 255, 255));
        }
        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $nw, $nh, $w0, $h0);

        foreach (($type === IMAGETYPE_JPEG || $type === IMAGETYPE_WEBP) ? [84, 76, 68, 60, 52] : [0] as $q) {
            $tmp = $dest . '.thumbtmp';
            if ($type === IMAGETYPE_JPEG) { $ok = @imagejpeg($dstImg, $tmp, $q); }
            elseif ($type === IMAGETYPE_PNG) {
                $pal = cwImagePaletteCopy($dstImg, 128);
                $ok = @imagepng($pal, $tmp, 9);
                @cwGdRelease($pal);
            } elseif ($type === IMAGETYPE_GIF) { $ok = @imagegif($dstImg, $tmp); }
            else { $ok = @imagewebp($dstImg, $tmp, $q); }
            if (!$ok || !is_file($tmp)) { continue; }
            $bytes = (int)@filesize($tmp);
            if ($bytes <= 0) { @unlink($tmp); continue; }
            if ($bytes <= $maxBytes && $bytes < $bestSize) {
                if ($bestTmp !== '' && is_file($bestTmp)) { @unlink($bestTmp); }
                $bestTmp = $tmp; $bestSize = $bytes; $bestW = $nw; $bestH = $nh;
            } else {
                @unlink($tmp);
            }
            if ($bestSize <= $maxBytes && $bytes <= $maxBytes) { break 2; }
        }
        @cwGdRelease($dstImg);
        if ($bestSize <= $maxBytes) { break; }
    }
    @cwGdRelease($srcImg);

    if ($bestTmp === '' || !is_file($bestTmp)) { return []; }
    if (!@rename($bestTmp, $dest)) { @unlink($bestTmp); return []; }
    @chmod($dest, 0644);
    clearstatcache(true, $dest);
    return ['width' => $bestW, 'height' => $bestH, 'size' => (int)@filesize($dest)];
}

/* ---------- 动画 GIF：逐帧解码、GD 重编码、重新封装 ---------- */

function cwGifSkipSubBlocks(string $raw, int &$pos): void
{
    $len = strlen($raw);
    while ($pos < $len) {
        $n = ord($raw[$pos++]);
        if ($n === 0) { return; }
        $pos += $n;
    }
}

function cwGifReadSubBlocks(string $raw, int &$pos): string
{
    $len = strlen($raw); $data = '';
    while ($pos < $len) {
        $n = ord($raw[$pos++]);
        if ($n === 0) { return $data; }
        $data .= substr($raw, $pos, $n);
        $pos += $n;
    }
    return $data;
}

function cwGifLzwDecode(string $data, int $minCode, int $expected): string
{
    $clear = 1 << $minCode;
    $eoi = $clear + 1;
    $codeSize = $minCode + 1;
    $dict = [];
    for ($i = 0; $i < $clear; $i++) { $dict[$i] = [$i]; }
    $next = $eoi + 1;
    $prev = null;
    $out = '';
    $bit = 0; $bitsTotal = strlen($data) * 8;
    while ($bit + $codeSize <= $bitsTotal) {
        $code = 0;
        for ($i = 0; $i < $codeSize; $i++) {
            $b = ord($data[(int)floor(($bit + $i) / 8)]);
            $code |= ((($b >> (($bit + $i) % 8)) & 1) << $i);
        }
        $bit += $codeSize;
        if ($code === $clear) {
            $dict = [];
            for ($i = 0; $i < $clear; $i++) { $dict[$i] = [$i]; }
            $codeSize = $minCode + 1;
            $next = $eoi + 1;
            $prev = null;
            continue;
        }
        if ($code === $eoi) { break; }
        if ($prev === null) {
            if (!isset($dict[$code])) { break; }
            $entry = $dict[$code];
        } else {
            if (isset($dict[$code])) {
                $entry = $dict[$code];
            } elseif ($code === $next) {
                $entry = array_merge($prev, [$prev[0]]);
            } else {
                break;
            }
            $dict[$next] = array_merge($prev, [$entry[0]]);
            $next++;
            if ($next === (1 << $codeSize) && $codeSize < 12) { $codeSize++; }
        }
        foreach ($entry as $v) {
            $out .= chr((int)$v);
            if (strlen($out) >= $expected) { return $out; }
        }
        $prev = $entry;
    }
    return $out;
}

function cwGifParse(string $raw): array
{
    $len = strlen($raw);
    if ($len < 13 || substr($raw, 0, 3) !== 'GIF') { return []; }
    $lsd = unpack('vwidth/vheight/Cpacked/Cbg/Caspect', substr($raw, 6, 7));
    if (!$lsd) { return []; }
    $w = (int)$lsd['width']; $h = (int)$lsd['height'];
    if ($w < 1 || $h < 1) { return []; }
    $packed = (int)$lsd['packed'];
    $pos = 13;
    $gct = [];
    if ($packed & 0x80) {
        $count = 1 << (($packed & 0x07) + 1);
        if ($pos + $count * 3 > $len) { return []; }
        for ($i = 0; $i < $count; $i++) {
            $gct[$i] = [ord($raw[$pos]), ord($raw[$pos + 1]), ord($raw[$pos + 2])];
            $pos += 3;
        }
    }
    $frames = [];
    $gce = ['delay' => 0, 'disposal' => 0, 'transparent' => -1];
    $loop = null;
    while ($pos < $len) {
        $block = ord($raw[$pos++]);
        if ($block === 0x3B) { break; }
        if ($block === 0x21) {
            if ($pos >= $len) { break; }
            $label = ord($raw[$pos++]);
            if ($label === 0xF9) {
                $n = ord($raw[$pos++] ?? "\0");
                if ($n < 4 || $pos + $n > $len) { break; }
                $d = substr($raw, $pos, $n);
                $gce['disposal'] = ((int)ord($d[0]) >> 2) & 0x07;
                $gce['delay'] = (int)unpack('v', substr($d, 1, 2))[1];
                $gce['transparent'] = ((int)ord($d[0]) & 0x01) ? (int)ord($d[3]) : -1;
                $pos += $n;
                if ($pos < $len && ord($raw[$pos]) === 0) { $pos++; }
            } elseif ($label === 0xFF) {
                $n = ord($raw[$pos++] ?? "\0");
                $app = substr($raw, $pos, $n); $pos += $n;
                $sub = cwGifReadSubBlocks($raw, $pos);
                if (strtoupper(substr($app, 0, 8)) === 'NETSCAPE' && strlen($sub) >= 3) {
                    $loop = (int)unpack('v', substr($sub, 1, 2))[1];
                }
            } else {
                cwGifSkipSubBlocks($raw, $pos);
            }
            continue;
        }
        if ($block !== 0x2C) { break; }
        if ($pos + 9 > $len) { break; }
        $desc = unpack('vleft/vtop/vwidth/vheight/Cpacked', substr($raw, $pos, 9));
        $pos += 9;
        if (!$desc) { break; }
        $fw = (int)$desc['width']; $fh = (int)$desc['height'];
        $left = (int)$desc['left']; $top = (int)$desc['top'];
        $ip = (int)$desc['packed'];
        $palette = $gct;
        if ($ip & 0x80) {
            $count = 1 << (($ip & 0x07) + 1);
            if ($pos + $count * 3 > $len) { break; }
            $palette = [];
            for ($i = 0; $i < $count; $i++) {
                $palette[$i] = [ord($raw[$pos]), ord($raw[$pos + 1]), ord($raw[$pos + 2])];
                $pos += 3;
            }
        }
        if ($pos >= $len) { break; }
        $minCode = ord($raw[$pos++]);
        $dataStart = $pos;
        $data = cwGifReadSubBlocks($raw, $pos);
        $dataBlocks = substr($raw, $dataStart, $pos - $dataStart);
        $indices = cwGifLzwDecode($data, $minCode, $fw * $fh);
        if (strlen($indices) < $fw * $fh || empty($palette)) { continue; }
        if (($ip & 0x40) !== 0) {
            $rows = []; $p = 0;
            foreach ([0, 8, 4, 2] as $start) {
                for ($y = $start; $y < $fh; $y += 8) {
                    $rows[$y] = substr($indices, $p * $fw, $fw); $p++;
                }
            }
            $indices = '';
            for ($y = 0; $y < $fh; $y++) {
                $indices .= $rows[$y] ?? str_repeat("\0", $fw);
            }
        }
        $frames[] = [
            'left' => $left, 'top' => $top, 'width' => $fw, 'height' => $fh,
            'indices' => $indices, 'palette' => $palette,
            'min_code' => $minCode, 'data' => $data, 'blocks' => $dataBlocks,
            'delay' => (int)$gce['delay'], 'disposal' => (int)$gce['disposal'],
            'transparent' => (int)$gce['transparent'],
        ];
        $gce = ['delay' => 0, 'disposal' => 0, 'transparent' => -1];
        if (count($frames) > 400) { break; }
    }
    if (empty($frames)) { return []; }
    return ['width' => $w, 'height' => $h, 'frames' => $frames, 'loop' => $loop];
}

function cwGifAnimateBuild(array $gif, float $scale): string
{
    $sw = max(1, (int)round(((int)$gif['width']) * $scale));
    $sh = max(1, (int)round(((int)$gif['height']) * $scale));
    if ($sw > 8000 || $sh > 8000) { return ''; }
    $out = "GIF89a" . pack('vvCCC', $sw, $sh, 0x70, 0, 0);
    if ($gif['loop'] !== null) {
        $out .= "\x21\xFF\x0BNETSCAPE2.0\x03\x01" . pack('v', max(0, (int)$gif['loop'])) . "\x00";
    }
    foreach ($gif['frames'] as $fr) {
        $nw = max(1, (int)round(((int)$fr['width']) * $scale));
        $nh = max(1, (int)round(((int)$fr['height']) * $scale));
        $left = max(0, (int)round(((int)$fr['left']) * $scale));
        $top = max(0, (int)round(((int)$fr['top']) * $scale));
        $srcW = (int)$fr['width']; $srcH = (int)$fr['height'];
        $palette = $fr['palette'];
        $trans = (int)$fr['transparent'];
        $im = @imagecreate($nw, $nh);
        if (!$im) { return ''; }
        $handles = [];
        foreach ($palette as $i => $rgb) {
            $handles[$i] = imagecolorallocate($im, (int)$rgb[0], (int)$rgb[1], (int)$rgb[2]);
        }
        if ($trans >= 0 && isset($handles[$trans])) { imagecolortransparent($im, $handles[$trans]); }
        $idx = $fr['indices'];
        for ($y = 0; $y < $nh; $y++) {
            $sy = min($srcH - 1, (int)floor($y / $scale));
            for ($x = 0; $x < $nw; $x++) {
                $sx = min($srcW - 1, (int)floor($x / $scale));
                $pi = ord($idx[$sy * $srcW + $sx] ?? "\0");
                if ($trans >= 0 && $pi === $trans) { continue; }
                if (isset($handles[$pi])) { imagesetpixel($im, $x, $y, $handles[$pi]); }
            }
        }
        $tmp = tempnam(sys_get_temp_dir(), 'cwgif');
        if ($tmp === false) { @cwGdRelease($im); return ''; }
        $ok = @imagegif($im, $tmp);
        @cwGdRelease($im);
        if (!$ok) { @unlink($tmp); return ''; }
        $one = cwGifParse((string)@file_get_contents($tmp));
        @unlink($tmp);
        if (empty($one['frames'][0])) { return ''; }
        $of = $one['frames'][0];
        $opal = $of['palette'];
        $count = count($opal);
        $bits = max(1, min(8, (int)ceil(log(max(2, $count), 2))));
        $table = 1 << $bits;
        $out .= "\x21\xF9\x04" . chr((((int)$fr['disposal'] & 0x07) << 2) | ((int)$of['transparent'] >= 0 ? 1 : 0))
            . pack('v', max(0, (int)$fr['delay'])) . chr(max(0, min(255, (int)$of['transparent']))) . "\x00";
        $out .= "\x2C" . pack('vvvvC', $left, $top, $nw, $nh, 0x80 | ($bits - 1));
        for ($i = 0; $i < $table; $i++) {
            $rgb = $opal[$i] ?? [0, 0, 0];
            $out .= chr((int)$rgb[0]) . chr((int)$rgb[1]) . chr((int)$rgb[2]);
        }
        $out .= chr((int)$of['min_code']) . $of['blocks'];
    }
    $out .= "\x3B";
    return $out;
}

function cwGifAnimateCompress(string $path, int $maxBytes): int
{
    $raw = (string)@file_get_contents($path);
    $gif = cwGifParse($raw);
    if (empty($gif) || count($gif['frames']) < 2) { return 0; }
    $scale = 1.0;
    $best = ''; $bestSize = PHP_INT_MAX;
    for ($round = 0; $round < 9; $round++) {
        $built = cwGifAnimateBuild($gif, $scale);
        if ($built === '') { break; }
        $size = strlen($built);
        if ($size <= $maxBytes) {
            if (@file_put_contents($path, $built) === false) { return 0; }
            @chmod($path, 0640);
            clearstatcache(true, $path);
            return (int)@filesize($path);
        }
        if ($size < $bestSize) { $best = $built; $bestSize = $size; }
        $ratio = sqrt($maxBytes / max(1, $size)) * 0.92;
        $scale *= max(0.55, min(0.92, $ratio));
        if ($scale < 0.03) { break; }
    }
    if ($best !== '' && $bestSize <= $maxBytes) {
        if (@file_put_contents($path, $best) === false) { return 0; }
        @chmod($path, 0640);
        clearstatcache(true, $path);
        return (int)@filesize($path);
    }
    return 0;
}

function cwGifToWebp(string $src, string $dest, int $maxBytes = 200000, int $maxSide = 2048): bool
{
    if (!is_file($src) || !function_exists('exec')) { return false; }
    $bin = '';
    foreach (['/usr/bin/convert', '/usr/local/bin/convert'] as $cand) {
        if (is_file($cand) && is_executable($cand)) { $bin = $cand; break; }
    }
    if ($bin === '') { return false; }
    $info = @getimagesize($src);
    $srcW = max(1, (int)($info[0] ?? 1));
    $srcH = max(1, (int)($info[1] ?? 1));
    $sides = [$maxSide, 1536, 1280, 1024, 768, 512, 384, 256];
    $qualities = [90, 50, 10, 1];
    foreach ($sides as $side) {
        $resize = ($srcW > $side || $srcH > $side) ? (' -resize ' . (int)$side . 'x' . (int)$side) : '';
        foreach ($qualities as $q) {
            $tmp = $dest . '.try.' . bin2hex(random_bytes(3)) . '.webp';
            @unlink($tmp);
            $cmd = escapeshellarg($bin) . ' ' . escapeshellarg($src)
                 . ' -layers Optimize' . $resize
                 . ' -strip -quality ' . (int)$q
                 . ' -define webp:method=0 ' . escapeshellarg($tmp) . ' 2>/dev/null';
            $out = []; $rc = 1;
            @exec($cmd, $out, $rc);
            if ($rc === 0 && is_file($tmp) && (int)@filesize($tmp) <= $maxBytes) {
                $info = @getimagesize($tmp);
                if ($info && strtolower((string)($info['mime'] ?? '')) === 'image/webp') {
                    @chmod($tmp, 0600);
                    if (@rename($tmp, $dest)) { @chmod($dest, 0640); clearstatcache(true, $dest); return true; }
                }
            }
            @unlink($tmp);
        }
    }
    return false;
}
