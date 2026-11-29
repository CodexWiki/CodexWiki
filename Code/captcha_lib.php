<?php
declare(strict_types=1);



function cwCaptchaConfig(): array
{
    return ['w' => 300, 'h' => 150, 'pw' => 56, 'tol' => 6, 'ttl' => 120];
}


function cwCaptchaBackground(int $w, int $h)
{
    
    
    $files = [];
    foreach (['webp', 'jpg', 'jpeg', 'png'] as $__ext) {
        $files = array_merge($files, glob(CODEX_ROOT . '/resources/captcha/*.' . $__ext) ?: []);
    }
    
    $files = array_values(array_filter($files, function (string $f): bool {
        $e = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if ($e === 'webp') { return function_exists('imagecreatefromwebp'); }
        if ($e === 'png')  { return function_exists('imagecreatefrompng'); }
        return function_exists('imagecreatefromjpeg') || function_exists('imagecreatefromstring');
    }));
    if ($files === []) { return null; }
    $file = $files[array_rand($files)];

    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $src = null;
    
    
    if ($ext === 'webp') {
        if (function_exists('imagecreatefromwebp')) { $src = @imagecreatefromwebp($file); }
    } elseif ($ext === 'png') {
        if (function_exists('imagecreatefrompng')) { $src = @imagecreatefrompng($file); }
    } else {
        if (function_exists('imagecreatefromjpeg')) { $src = @imagecreatefromjpeg($file); }
        elseif (function_exists('imagecreatefromstring')) { $src = @imagecreatefromstring((string)@file_get_contents($file)); }
    }
    if (!$src) { return null; }

    $sw = imagesx($src); $sh = imagesy($src);
    $scale = max($w / $sw, $h / $sh);
    $cw = (int)ceil($sw * $scale); $ch = (int)ceil($sh * $scale);
    $ox = (int)(($cw - $w) / 2); $oy = (int)(($ch - $h) / 2);

    $bg = imagecreatetruecolor($w, $h);
    imagecopyresampled($bg, $src, -$ox, -$oy, 0, 0, $cw, $ch, $sw, $sh);
    cwGdRelease($src);

    return $bg;
}


function cwCaptchaMask(int $size, string $shape, int $pad = 0, ?int $rotDeg = null)
{
    $S = 8;                       
    $big = imagecreatetruecolor($size * $S, $size * $S);
    $black = imagecolorallocate($big, 0, 0, 0);
    imagefilledrectangle($big, 0, 0, $size * $S, $size * $S, $black);
    $white = imagecolorallocate($big, 255, 255, 255);
    $c = ($size * $S) / 2;

    if ($shape === 'circle') {
        $d = $size * $S - 32 - 2 * $pad * $S;
        imagefilledellipse($big, (int)$c, (int)$c, (int)$d, (int)$d, $white);
    } elseif ($shape === 'moon') {
        $r = ($size * $S - 40 - 2 * $pad * $S) / 2;
        imagefilledellipse($big, (int)$c, (int)$c, (int)($r * 2), (int)($r * 2), $white);
        $cut = imagecolorallocate($big, 0, 0, 0);
        $dx = random_int(0, 1) ? 1 : -1;
        imagefilledellipse($big, (int)($c + $dx * $r * 0.62), (int)($c - $r * 0.18),
            (int)($r * 1.75), (int)($r * 1.75), $cut);
    } else { 
        $R = ($size * $S - 32 - 2 * $pad * $S) / 2;
        $r = $R * 0.44;
        
        $rot = deg2rad($rotDeg ?? random_int(-18, 18));
        $pts = [];
        for ($i = 0; $i < 10; $i++) {
            $rad = ($i % 2 === 0) ? $R : $r;
            $ang = $rot - M_PI / 2 + $i * M_PI / 5;
            $pts[] = (int)($c + $rad * cos($ang));
            $pts[] = (int)($c + $rad * sin($ang));
        }
        imagefilledpolygon($big, $pts, $white);
    }

    $mask = imagecreatetruecolor($size, $size);
    imagecopyresampled($mask, $big, 0, 0, 0, 0, $size, $size, $size * $S, $size * $S);
    cwGdRelease($big);

    return $mask;
}


function cwCaptchaDecoy(&$bg, string $shape, int $pw, int $rot, int $px, int $py, int $w, int $h): void
{
    if ($w - $pw < 12 || $h - $pw < 12) { return; }

    $rot2 = $rot + (random_int(0, 1) ? 1 : -1) * random_int(22, 40);
    $mask = cwCaptchaMask($pw, $shape, 0, $rot2);

    $best = null;
    for ($i = 0; $i < 60; $i++) {
        $x = random_int(6, max(7, $w - $pw - 6));
        $y = random_int(4, max(5, $h - $pw - 4));
        $dx = $x - $px;
        $dy = $y - $py;
        if (sqrt($dx * $dx + $dy * $dy) > $pw * 1.5) { $best = [$x, $y]; break; }
    }
    if ($best === null) { $best = [$px > $w / 2 ? 6 : $w - $pw - 6, $py > $h / 2 ? 4 : $h - $pw - 4]; }
    [$dx0, $dy0] = $best;

    for ($y = 0; $y < $pw; $y++) {
        for ($x = 0; $x < $pw; $x++) {
            $m = imagecolorat($mask, $x, $y);
            $cov = ($m >> 16) & 0xFF;
            if ($cov <= 4) { continue; }
            $col = imagecolorat($bg, $dx0 + $x, $dy0 + $y);
            $r = ($col >> 16) & 0xFF; $g = ($col >> 8) & 0xFF; $b = $col & 0xFF;

            if ($cov >= 210) {           
                $nr = (int)($r * 0.5); $ng = (int)($g * 0.5); $nb = (int)($b * 0.5);
            } else {                     
                $k = $cov / 255;
                $nr = (int)($r * (1 - $k) + 235 * $k);
                $ng = (int)($g * (1 - $k) + 238 * $k);
                $nb = (int)($b * (1 - $k) + 240 * $k);
            }
            imagesetpixel($bg, $dx0 + $x, $dy0 + $y, imagecolorallocate($bg, $nr, $ng, $nb));
        }
    }
    cwGdRelease($mask);
}

function cwCaptchaIssue(): array
{
    $c = cwCaptchaConfig();

    
    $now = time();
    $bucket = $_SESSION['cwcap_issue'] ?? ['t' => $now, 'n' => 0];
    if ($now - (int)$bucket['t'] > 60) { $bucket = ['t' => $now, 'n' => 0]; }
    $bucket['n']++;
    $_SESSION['cwcap_issue'] = $bucket;
    if ($bucket['n'] > 30) {
        return ['ok' => false, 'error' => 'rate_limited'];
    }
    $w = $c['w']; $h = $c['h'];
    $pw = random_int(52, 64);   
    $shapes = ['circle', 'star', 'moon'];
    $shape = $shapes[random_int(0, count($shapes) - 1)];

    if (!function_exists('imagecreatetruecolor')) {
        return ['ok' => false, 'error' => 'gd_missing'];
    }

    $bg = cwCaptchaBackground($w, $h);
    if (!$bg) {
        
        $bg = imagecreatetruecolor($w, $h);
        for ($x = 0; $x < $w; $x++) {
            $col = imagecolorallocate($bg, 20 + (int)($x * 175 / $w), 45 + (int)($x * 110 / $w), 95 + (int)($x * 135 / $w));
            imageline($bg, $x, 0, $x, $h, $col);
        }
        for ($i = 0; $i < 200; $i++) {
            imagesetpixel($bg, random_int(0, $w - 1), random_int(0, $h - 1),
                imagecolorallocate($bg, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
    }

    $px = random_int(24, $w - $pw - 24);
    $py = random_int(10, $h - $pw - 10);

    $rot   = random_int(-15, 15);              
    $mask  = cwCaptchaMask($pw, $shape, 0, $rot);
    $outer = cwCaptchaMask($pw, $shape, -3, $rot);   

    
    $piece = imagecreatetruecolor($pw, $pw);
    imagesavealpha($piece, true);
    imagealphablending($piece, false);
    $trans = imagecolorallocatealpha($piece, 0, 0, 0, 127);
    imagefilledrectangle($piece, 0, 0, $pw - 1, $pw - 1, $trans);

    
    $lumSum = 0; $lumCnt = 0;
    for ($y = 0; $y < $pw; $y++) {
        for ($x = 0; $x < $pw; $x++) {
            $m = imagecolorat($mask, $x, $y);
            if ((($m >> 16) & 0xFF) <= 8) { continue; }
            $col = imagecolorat($bg, $px + $x, $py + $y);
            $lumSum += 0.299 * (($col >> 16) & 0xFF) + 0.587 * (($col >> 8) & 0xFF) + 0.114 * ($col & 0xFF);
            $lumCnt++;
        }
    }
    $darkBg = ($lumCnt > 0 && ($lumSum / $lumCnt) < 110);

    for ($y = 0; $y < $pw; $y++) {
        for ($x = 0; $x < $pw; $x++) {
            $m = imagecolorat($mask, $x, $y);
            $cov = (($m >> 16) & 0xFF);      
            if ($cov <= 4) { continue; }
            $col = imagecolorat($bg, $px + $x, $py + $y);
            $r = ($col >> 16) & 0xFF; $g = ($col >> 8) & 0xFF; $b = $col & 0xFF;

            
            $alpha = 127 - (int)round($cov * 127 / 255);
            imagesetpixel($piece, $x, $y, imagecolorallocatealpha($piece, $r, $g, $b, $alpha));

            
            if ($darkBg) {
                $hr = (int)($r * 0.42 + 255 * 0.58);
                $hg = (int)($g * 0.42 + 255 * 0.58);
                $hb = (int)($b * 0.42 + 255 * 0.58);
            } else {
                
                $hr = (int)($r * 0.6); $hg = (int)($g * 0.6); $hb = (int)($b * 0.6);
            }
            imagesetpixel($bg, $px + $x, $py + $y, imagecolorallocate($bg, $hr, $hg, $hb));
        }
    }

    
    cwCaptchaDecoy($bg, $shape, $pw, $rot, $px, $py, $w, $h);

    
    
    if (function_exists('imagewebp')) { $__ext = 'webp'; $__mime = 'image/webp'; }
    elseif (function_exists('imagejpeg')) { $__ext = 'jpg'; $__mime = 'image/jpeg'; }
    else { $__ext = 'png'; $__mime = 'image/png'; }

    $__dump = function ($im, bool $keepAlpha) use ($__ext) {
        ob_start();
        if ($__ext === 'webp') { imagewebp($im, null, 82); }
        elseif ($__ext === 'jpg') { imagejpeg($im, null, 82); }
        elseif ($keepAlpha) {
            
            imagesavealpha($im, true);
            imagealphablending($im, false);
            imagepng($im, null, 9);
        } else {
            
            @imagetruecolortopalette($im, false, 128);
            imagepng($im, null, 9);
        }
        return (string)ob_get_clean();
    };
    $pieceImg = $__dump($piece, true);
    $bgImg    = $__dump($bg, false);
    cwGdRelease($piece); cwGdRelease($bg);

    $_SESSION['cwcap'] = ['x' => $px, 'y' => $py, 't' => time(), 'key' => bin2hex(random_bytes(8))];

    return [
        'ok' => true,
        'bg' => 'data:' . $__mime . ';base64,' . base64_encode($bgImg),
        'piece' => 'data:' . $__mime . ';base64,' . base64_encode($pieceImg),
        'ext' => $__ext,
        'w' => $w, 'h' => $h, 'pw' => $pw, 'y' => $py,
        'shape' => $shape,
        'ttl' => $c['ttl'],
        'key' => (string)($_SESSION['cwcap']['key'] ?? ''),
    ];
}

function cwCaptchaVerify($x): bool
{
    $c = cwCaptchaConfig();
    $s = $_SESSION['cwcap'] ?? null;
    unset($_SESSION['cwcap']);

    if (!is_array($s)) { return false; }
    if (time() - (int)($s['t'] ?? 0) > $c['ttl']) { return false; }
    if (!is_numeric($x)) { return false; }

    $ok = abs((float)$x - (float)($s['x'] ?? 0)) <= $c['tol'];
    if ($ok) {
        
        $_SESSION['cwcap_pass'] = ['t' => time(), 'key' => (string)($s['key'] ?? '')];
    }
    return $ok;
}


function cwCaptchaGate($x): bool
{
    if (cwCaptchaVerify($x)) { return true; }
    $pass = $_SESSION['cwcap_pass'] ?? null;
    if (is_array($pass) && time() - (int)($pass['t'] ?? 0) <= 60) {
        unset($_SESSION['cwcap_pass']);
        return true;
    }
    return false;
}


function cwCaptchaWidget(): string
{
    $c = cwCaptchaConfig();
    $w = (int)$c['w']; $h = (int)$c['h']; $pw = (int)$c['pw'];
    $max = $w - $pw;
    $pct = round($pw * 100 / $w, 2);
    $ttl = (int)$c['ttl'];

    $cwCapI18n = json_encode([
        'timeout' => t('captcha_timeout'),
        'service' => t('captcha_service_unavailable'),
        'network' => t('captcha_network_error'),
        'expired' => t('captcha_expired'),
        'dragFirst' => t('captcha_drag_first'),
        'checking' => t('captcha_checking'),
        'misaligned' => t('captcha_misaligned'),
        'pass' => t('captcha_pass'),
        'requestFailed' => t('captcha_request_failed'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $cwCapClose = h(t('captcha_close'));
    $cwCapTitle = h(t('captcha_title'));
    $cwCapInstr = h(t('captcha_instruction'));
    $cwCapHold = h(t('captcha_hold'));
    $cwCapRefresh = h(t('captcha_refresh'));
    $cwCapVerify = h(t('captcha_verify'));
    return <<<HTML
<div class="cw-cap-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:99999;padding:calc(12px + env(safe-area-inset-top, 0px)) calc(12px + env(safe-area-inset-right, 0px)) calc(12px + env(safe-area-inset-bottom, 0px)) calc(12px + env(safe-area-inset-left, 0px));box-sizing:border-box;align-items:center;justify-content:center;overflow-y:auto;overscroll-behavior:contain">
  <div class="cw-cap-card" style="position:relative;margin:auto;background:#fff;color:#111;border:1px solid #c8ccd1;padding:12px;width:100%;max-width:380px;max-height:calc(100dvh - 24px - env(safe-area-inset-top, 0px) - env(safe-area-inset-bottom, 0px));overflow-y:auto;box-sizing:border-box">
    <button type="button" class="cw-cap-close" aria-label="{$cwCapClose}"
            style="position:absolute;top:2px;right:4px;width:32px;height:32px;border:0;background:none;font-size:22px;line-height:1;color:#555;cursor:pointer">×</button>
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;padding-right:28px">
      <div style="font-weight:600;font-size:15px">{$cwCapTitle}</div>
      <div class="cw-cap-timer" style="font-size:13px;color:#c2410c;font-variant-numeric:tabular-nums">{$ttl}s</div>
    </div>
    <div style="font-size:12px;color:#555;margin-bottom:8px">{$cwCapInstr}</div>
    <div class="cw-cap-stage" style="position:relative;width:100%;aspect-ratio:{$w}/{$h};background:#000;border:1px solid #c8ccd1;overflow:hidden">
      <img class="cw-cap-bg" alt="" style="display:block;width:100%;height:100%">
      <img class="cw-cap-piece" alt="" style="position:absolute;top:0;left:0;width:{$pct}%;cursor:grab">
    </div>
    <div class="cw-cap-track" style="position:relative;height:42px;margin-top:10px;border-radius:21px;background:#eef1f5;border:1px solid #d8dee6;overflow:hidden;touch-action:none">
      <div class="cw-cap-fill" style="position:absolute;left:0;top:0;height:100%;width:0;background:#dbeafe"></div>
      <div class="cw-cap-handle" style="position:absolute;left:2px;top:1px;width:56px;height:38px;border-radius:19px;background:#2563eb;color:#fff;display:flex;align-items:center;justify-content:center;cursor:grab;user-select:none;box-shadow:0 2px 6px rgba(37,99,235,.35)">
        <span style="font-size:16px">→</span>
      </div>
      <div class="cw-cap-hint" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:13px;color:#8892a0;pointer-events:none">{$cwCapHold}</div>
    </div>
    <div class="cw-cap-msg" style="font-size:12px;color:#b91c1c;min-height:16px;margin-top:6px"></div>
    <div style="display:flex;gap:8px">
      <button type="button" class="cw-cap-refresh" style="flex:0 0 auto;padding:8px 12px;font-size:13px;border:1px solid #d8dee6;background:#fff;border-radius:6px">{$cwCapRefresh}</button>
      <button type="button" class="cw-cap-ok" style="flex:1;padding:9px;background:#2563eb;color:#fff;border:0;border-radius:6px;font-size:14px">{$cwCapVerify}</button>
    </div>
    <input type="hidden" name="captcha_x" value="">
  </div>
</div>
<script>
(function(){
  var overlay = document.currentScript.previousElementSibling;
  if (!overlay) { return; }
  var stage = overlay.querySelector('.cw-cap-stage');
  var bg = overlay.querySelector('.cw-cap-bg');
  var piece = overlay.querySelector('.cw-cap-piece');
  var track = overlay.querySelector('.cw-cap-track');
  var handle = overlay.querySelector('.cw-cap-handle');
  var fill = overlay.querySelector('.cw-cap-fill');
  var hint = overlay.querySelector('.cw-cap-hint');
  var hidden = overlay.querySelector('input[name="captcha_x"]');
  var timerEl = overlay.querySelector('.cw-cap-timer');
  var msgEl = overlay.querySelector('.cw-cap-msg');
  var refresh = overlay.querySelector('.cw-cap-refresh');
  var closeBtn = overlay.querySelector('.cw-cap-close');
  var okBtn = overlay.querySelector('.cw-cap-ok');
  var form = null, submitter = null, cur = null, scale = 1;
  var dragging = false, failed = false, ticker = null, deadline = 0, maxVal = 1, travel = 1;
  var TTL = {$ttl};
  var I = {$cwCapI18n};

  function stopTimer(){ if (ticker) { clearInterval(ticker); ticker = null; } }
  function fail(text){
    failed = true; stopTimer();
    msgEl.textContent = text;
    okBtn.disabled = true; okBtn.style.opacity = '.55';
  }
  function startTimer(){
    stopTimer(); failed = false; okBtn.disabled = false; okBtn.style.opacity = '1';
    deadline = Date.now() + TTL * 1000;
    timerEl.textContent = Math.ceil(TTL) + 's';
    ticker = setInterval(function(){
      var left = (deadline - Date.now()) / 1000;
      if (left <= 0) { timerEl.textContent = '0.0s'; fail(I.timeout); return; }
      timerEl.textContent = Math.ceil(left) + 's';
    }, 100);
  }

  function place(v){
    var x = Math.max(0, Math.min(maxVal, v));
    hidden.value = x;
    var left = x * scale;
    piece.style.left = left + 'px';
    var hp = travel > 0 ? (x / maxVal) * (travel) : 0;
    handle.style.left = (2 + hp) + 'px';
    fill.style.width = (hp + 58) + 'px';
    hint.style.display = (x > 0) ? 'none' : 'flex';
  }

  function load(keepMsg){
    fetch('?r=captcha&_=' + Date.now(), {credentials:'same-origin'})
      .then(function(r){ return r.json(); })
      .then(function(d){
        if (!d || !d.ok) { fail(I.service); return; }
        cur = d;
        scale = stage.clientWidth / d.w;
        bg.src = d.bg; piece.src = d.piece;
        piece.style.width = (d.pw * scale) + 'px';
        piece.style.top = (d.y * scale) + 'px';
        maxVal = d.w - d.pw;
        travel = Math.max(1, track.clientWidth - handle.offsetWidth - 4);
        place(0);
        if (!keepMsg) { msgEl.textContent = ''; }
        startTimer();
      })
      .catch(function(){ fail(I.network); });
  }

  function pointerX(e){
    var r = track.getBoundingClientRect();
    var cx = (e.touches ? e.touches[0].clientX : e.clientX);
    var px = cx - r.left - handle.offsetWidth / 2;
    return Math.max(0, Math.min(travel, px));
  }

  function onDown(e){
    if (failed) { return; }
    if (!dragging) { msgEl.textContent = ''; }
    dragging = true;
    handle.style.cursor = 'grabbing';
    if (e.cancelable) { e.preventDefault(); }
    onMove(e);
  }
  function onMove(e){
    if (!dragging || failed) { return; }
    var px = pointerX(e);
    place((px / travel) * maxVal);
    if (e.cancelable) { e.preventDefault(); }
  }
  function onUp(){ if (dragging) { dragging = false; handle.style.cursor = 'grab'; } }

  handle.addEventListener('mousedown', onDown);
  document.addEventListener('mousemove', onMove);
  document.addEventListener('mouseup', onUp);
  handle.addEventListener('touchstart', onDown, {passive:false});
  document.addEventListener('touchmove', onMove, {passive:false});
  document.addEventListener('touchend', onUp);

  refresh.addEventListener('click', function(){ msgEl.textContent=''; load(); });

  // 右上角叉：直接关掉遮罩，停掉倒计时，不提交、不刷新页面
  function closePanel(){
    stopTimer();
    overlay.style.display = 'none';
    document.body.style.overflow = '';
    if (form) { form.dataset.capOpen = ''; }
  }
  if (closeBtn) { closeBtn.addEventListener('click', closePanel); }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && overlay.style.display !== 'none') { closePanel(); }
  });

  var checking = false;
  okBtn.addEventListener('click', function(){
    if (failed) { msgEl.style.color = '#b91c1c'; msgEl.textContent = I.expired; return; }
    if (hidden.value === '' || Number(hidden.value) <= 0) { msgEl.style.color = '#b91c1c'; msgEl.textContent = I.dragFirst; return; }
    if (checking) { return; }
    checking = true;
    msgEl.style.color = '#555'; msgEl.textContent = I.checking;
    okBtn.disabled = true;
    fetch('?r=captcha&action=check', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'x=' + encodeURIComponent(hidden.value),
      credentials: 'same-origin'
    })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        checking = false; okBtn.disabled = false;
        if (!d || !d.ok) {
          // 没拖准：红字提示「未通过」，绝不刷新页面，原表单内容都还在
          msgEl.style.color = '#b91c1c';
          msgEl.textContent = I.misaligned;
          load(true);       // 换一张题，但保留红字提示
          return;
        }
        msgEl.style.color = '#14866d';
        msgEl.textContent = I.pass;
        overlay.style.display = 'none'; stopTimer();
        if (form) { form.dataset.capOpen = ''; form.dataset.capPass = '1'; }
        if (form && form.requestSubmit) { form.requestSubmit(submitter || undefined); }
        else if (form) { form.submit(); }
      })
      .catch(function () {
        checking = false; okBtn.disabled = false;
        msgEl.style.color = '#b91c1c';
        msgEl.textContent = I.requestFailed;
      });
  });

  function attach(){
    form = overlay.closest('form');
    if (!form) { return; }
    form.addEventListener('submit', function(e){
      if (form.dataset.capPass === '1') { return; }
      var b = e.submitter || null;
      if (b && b.name === 'action' && b.value === 'preview') { return; }
      e.preventDefault();
      submitter = b;
      if (form) { form.dataset.capOpen = '1'; }
      overlay.style.display = 'flex';
      load();
    }, true);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', attach);
  } else { attach(); }
})();
</script>
HTML;
}
