<?php
require_once CODEX_ROOT . '/Code/validate.php';
global $cfg, $driver;

requirePerm('upload');
$GLOBALS['pageTitle'] = '上传文件';
$messages = [];
$uploaded = null;
$cwImageRuntimeIssues = function_exists('cwImageRuntimeIssues') ? cwImageRuntimeIssues() : ['GD 运行时检查不可用'];
if ($cwImageRuntimeIssues !== []) {
    $messages[] = ['type' => 'error', 'text' => '服务器缺少图片处理能力：' . implode('、', $cwImageRuntimeIssues) . '。PHP 必须安装并启用 GD（含 JPEG / PNG / GIF / WebP 编解码），否则上传会被拒绝。'];
}


$__remain = cwUploadBlockRemain();
if ($__remain > 0) {
    $__reason = cwUploadBlockReason();
    require CODEX_ROOT . '/Skins/default/header.php';
    ?>
<div class="mw-page-title">上传已暂停</div>
<div class="mw-notice mw-notice-error">
  <div>
    环境异常：<?= h($__reason !== '' ? $__reason : '未记录原因') ?><br>
    为防写入坏文件，上传功能暂停 <strong id="cw-cd">--:--</strong> 后自动恢复。
  </div>
</div>
<script>
(function () {
  var left = <?= (int)$__remain ?>;
  var el = document.getElementById('cw-cd');
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function tick() {
    if (left <= 0) {
      el.textContent = '00:00';
      location.reload();
      return;
    }
    el.textContent = pad(Math.floor(left / 60)) + ':' + pad(left % 60);
    left -= 1;
    setTimeout(tick, 1000);
  }
  tick();
})();
</script>
    <?php
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['upload']) && $cwImageRuntimeIssues === []) {
    if (!csrfCheck()) {
        http_response_code(403);
        exit('会话已过期（CSRF 校验失败），请刷新页面后重试。');
    }
    $file = $_FILES['upload'];
    $cwOriginalUploadName = (string)($file['name'] ?? '');

    
    $__envBad = cwUploadBlockIfEnvBad();
    if ($__envBad !== '') {
        $messages[] = ['type' => 'error', 'text' => '环境异常（' . h($__envBad) . '），上传已暂停 5 分钟。'];
        $file = null;
    }
    if ($file !== null && function_exists('cwScriptNameBlocked') && cwScriptNameBlocked((string)($file['name'] ?? ''))) {
        $messages[] = ['type' => 'error', 'text' => '文件名包含脚本入口特征，已拒绝。'];
        $file = null;
    }

    if ($file === null) {
        
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        codexLog('wordlogs', '上传失败', (string)($file['name'] ?? '') . ' · 错误码 ' . $file['error']);
        $messages[] = ['type' => 'error', 'text' => '上传失败，错误码：' . $file['error']];
    } elseif ($file['size'] > $cfg['max_upload']) {
        $messages[] = ['type' => 'error', 'text' => '文件超过大小限制（最大 ' . round($cfg['max_upload'] / 1048576) . 'MB）。'];
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        // 无论配置怎么写，服务端只接受这五种位图；防止把 php/phtml 之类混进上传目录。
        $cwAllowedExt = array_values(array_intersect(
            ['png', 'jpg', 'jpeg', 'gif', 'webp'],
            array_map('strtolower', (array)($cfg['allow_ext'] ?? []))
        ));
        if ($cwAllowedExt === []) { $cwAllowedExt = ['png', 'jpg', 'jpeg', 'gif', 'webp']; }
        
        
        if ($ext === 'svg') {
            $messages[] = ['type' => 'error', 'text' => '本站不允许上传 SVG：矢量文件可携带脚本，只能由管理员直接放到服务器。'];
            $file = null;
        } elseif (!in_array($ext, $cwAllowedExt, true)) {
            $messages[] = ['type' => 'error', 'text' => '不允许的文件类型：' . h($ext)];
        } else {
            $license = trim($_POST['license'] ?? '');
            $custom  = trim($_POST['filename'] ?? '');
            $name    = $custom !== '' ? $custom : basename($file['name']);

            $cwBrandReserved = ['logo','wordmark','favicon','a2','a3','footer-text','og'];
            $cwBrandBlocked  = false;
            if (preg_match('/^(' . implode('|', $cwBrandReserved) . ')\.(svg|png|webp|gif)$/i', $name)) {
                $messages[] = ['type' => 'error', 'text' => '「' . h($name) . '」是站点品牌素材的保留文件名，只能由服务器管理员放置，网页端不覆盖。'];
                $cwBrandBlocked = true;
                if (isset($GLOBALS['hooks'])) {
                    $GLOBALS['hooks']->run('UploadRejected', [$name, '品牌保留名']);
                }
            }
            $name    = preg_replace('/[\/\\\\:*?"<>|]/u', '_', $name);
            
            
            $nameExt = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
            if ($custom !== '' && $nameExt !== '' && $nameExt !== strtolower($ext)) {
                $messages[] = ['type' => 'error', 'text' => '自定义文件名的扩展名（' . h($nameExt)
                    . '）和实际图片类型（' . h($ext) . '）不一致，已拒绝。'];
                $cwBrandBlocked = true;
                $name = '';
            }
            
            
            if ($name !== '' && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $name)) {
                $name .= '.' . $ext;
            }
            $__ni = $name === '' ? [] : cwValidateUploadName($name, $cwAllowedExt);
            if ($__ni !== []) {
                $messages[] = ['type' => 'error', 'text' => cwIssuesText($__ni)];
                
                
                $cwBrandBlocked = true;
                $name = '';
            }

            $imgBad = cwValidateImageUpload((string)$file['tmp_name'], $ext);
            if ($imgBad !== '') {
                $messages[] = ['type' => 'error', 'text' => $imgBad];
                $cwBrandBlocked = true;
            }

            $desc = trim($_POST['desc'] ?? '');
            if ($desc !== '') { $desc .= ' · ' . t('license', 'License') . ': ' . $license; } else { $desc = t('license', 'License') . ': ' . $license; }

            if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
                if ($GLOBALS['hooks']->run('BeforeUpload', [&$name, &$desc, $file]) === false) {
                    $messages[] = ['type' => 'error', 'text' =>
                        $GLOBALS['cwUploadError'] ?? '上传被扩展拦截。'];

                    $cwBrandBlocked = true;
                }
            }
            if ($cwBrandBlocked) {

                goto endOfUpload;
            }
            if (function_exists('cwImageSanitize') && !cwImageSanitize((string)$file['tmp_name'])) {
                $messages[] = ['type' => 'error', 'text' => '图片重编码失败，文件可能损坏或带有异常数据，已拒绝。'];
                $cwBrandBlocked = true;
            }
            if (!$cwBrandBlocked && $ext === 'gif') {
                $cwWebpName = preg_replace('/\.gif$/i', '.webp', $name);
                $cwNameIssues = cwValidateUploadName($cwWebpName, ['png', 'jpg', 'jpeg', 'webp']);
                if ($cwNameIssues !== []) {
                    $messages[] = ['type' => 'error', 'text' => cwIssuesText($cwNameIssues)];
                    $cwBrandBlocked = true;
                } elseif (!function_exists('cwGifToWebp')) {
                    $messages[] = ['type' => 'error', 'text' => '服务器缺少 GIF 转 WebP 组件，已拒绝 GIF 上传。'];
                    $cwBrandBlocked = true;
                } else {
                    if (!is_dir(cwTmpDir())) { @mkdir(cwTmpDir(), 0700, true); }
                    $cwWebpTmp = cwTmpDir() . '/gif-' . bin2hex(random_bytes(6)) . '.webp';
                    if (!cwGifToWebp((string)$file['tmp_name'], $cwWebpTmp, 200000, 2048)) {
                        @unlink($cwWebpTmp);
                        $messages[] = ['type' => 'error', 'text' => 'GIF 无法在 200KB 内转换，请降低帧数或分辨率后再上传。'];
                        $cwBrandBlocked = true;
                    } else {
                        $name = $cwWebpName;
                        $ext = 'webp';
                        $file['tmp_name'] = $cwWebpTmp;
                        $file['name'] = $name;
                        $file['type'] = 'image/webp';
                        $file['size'] = (int)@filesize($cwWebpTmp);
                    }
                }
            }
            if ($cwBrandBlocked) { goto endOfUpload; }
            $path = $driver->uploadFile($name, $file['tmp_name'], $desc);
            if ($path === '') {
                $messages[] = ['type' => 'error', 'text' => '写入图片目录失败，请联系管理员检查目录权限。'];
                cwUploadBlock('写入图片目录失败', 300);
            } else {
                cwRunHook('UploadComplete', ['file' => $name, 'user' => (string)($_SESSION['user'] ?? '')]);
                $dest  = CODEX_ROOT . '/Data/Images/' . $name;
                $thumbDest = CODEX_ROOT . '/Data/Images/thumb/' . $name;
                $cwLimit = 300 * 1024;
                $cwTarget = 280 * 1024;
                $thumbInfo = [];
                $rejected = false;

                
                if (in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)
                    && function_exists('cwImageShrink')) {
                    $cwBefore = (int)@filesize($dest);
                    $cwAfter  = cwImageShrink($dest, $cwTarget);
                    clearstatcache(true, $dest);
                    $cwFinal = (int)@filesize($dest);
                    if ($cwFinal <= 0 || $cwFinal > $cwLimit) {
                        @unlink($dest);
                        @unlink($thumbDest);
                        $messages[] = ['type' => 'error', 'text' => '图片压缩后仍然超过 300 KB，已拒绝。请先裁剪或降低分辨率再上传。'];
                        cwUploadBlock('压缩后仍超过 300KB', 300);
                        $rejected = true;
                    } else {
                        $file['size'] = $cwFinal;
                        if (function_exists('cwImageThumbnail')) {
                            $thumbInfo = cwImageThumbnail($dest, $thumbDest, 40 * 1024, 240);
                        }
                    }
                }

                if (!$rejected) {
                    
                    
                    $__cwBlob = (string)@file_get_contents($dest);
                    if (stripos($__cwBlob, '<?php') !== false || stripos($__cwBlob, '<?=') !== false) {
                        @unlink($dest);
                        @unlink($thumbDest);
                        $messages[] = ['type' => 'error', 'text' => '这个文件里夹带了可执行代码，已拒绝。'];
                        cwUploadBlock('图片内含可执行代码', 300);
                        $rejected = true;
                    }
                }

                if (!$rejected) {
                    $info  = @getimagesize($dest);
                    $uploaded = [
                        'name'   => $name,
                        'original_name' => $cwOriginalUploadName,
                        'size'   => $file['size'],
                        'width'  => $info[0] ?? null,
                        'height' => $info[1] ?? null,
                        'mime'   => $info['mime'] ?? $ext,
                        'license'=> $license,
                        'desc'   => trim($_POST['desc'] ?? ''),
                        'path'   => $path,
                        'thumb'  => $thumbInfo !== [] ? 'Data/Images/thumb/' . rawurlencode($name) : $path,
                        'thumb_size' => $thumbInfo['size'] ?? 0,
                        'thumb_width' => $thumbInfo['width'] ?? null,
                        'thumb_height'=> $thumbInfo['height'] ?? null,
                    ];
                    codexLog('wordlogs', '上传文件', $name . ' · ' . $file['size'] . ' 字节');

                    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
                        $GLOBALS['hooks']->run('AfterUpload', [$name, (string)$path]);
                    }
                    $cwOkText = '文件「' . h($name) . '」已上传并压缩至 ' . round($file['size'] / 1024, 1) . ' KB。';
                    if (strcasecmp($cwOriginalUploadName, $name) !== 0 && strtolower((string)pathinfo($cwOriginalUploadName, PATHINFO_EXTENSION)) === 'gif') {
                        $cwOkText .= ' 原文件名「' . h($cwOriginalUploadName) . '」已同步转为 WebP。';
                    }
                    $messages[] = ['type' => 'ok', 'text' => $cwOkText];
                }
            }
            endOfUpload:
        }
    }
}

$images = array_values(array_filter(scandir(CODEX_ROOT . '/Data/Images') ?: [], function ($f) {
    return $f !== '.' && $f !== '..' && $f !== 'thumb' && $f !== '.gitkeep'
        && !str_starts_with($f, '.') && is_file(CODEX_ROOT . '/Data/Images/' . $f);
}));

$metaFile = CODEX_ROOT . '/Data/Images/.upload-meta.json';
$meta = function_exists('cwImageMetaRead') ? cwImageMetaRead($metaFile) : [];
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">上传文件</div>
<div class="mw-page-sub">
    <span>使用下面的表单上传文件</span>
    <span>·</span>
    <span>支持 PNG / JPG / JPEG / GIF / WebP</span>
    <span>·</span>
    <span>GIF 转 WebP ≤ 200KB；其他主图 ≤ 300KB</span>
    <span>·</span>
    <span>缩略图几十 KB</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= linkTo('upload') ?>"><?= h(t('upload', '上传文件')) ?></a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('files') ?>"><?= h(t('files', '文件列表')) ?></a>
</div>

<?php foreach ($messages as $m): ?>
    <div class="mw-notice" style="<?= $m['type'] === 'error' ? 'border-left-color:#c0392b' : 'border-left-color:#14866d' ?>">
        <div><?= cwFinalSanitize((string)$m['text']) ?></div>
    </div>
<?php endforeach; ?>

<?php if ($uploaded): ?>
<h2 style="font-size:17px;margin:18px 0 10px;">已上传文件</h2>
<table class="mw-table">
    <colgroup><col style="width:28%"><col style="width:72%"></colgroup>
    <tbody>
        <tr><td>文件名</td><td><a href="<?= h($uploaded['path']) ?>" target="_blank"><?= h($uploaded['name']) ?></a></td></tr>
        <?php if (!empty($uploaded['original_name']) && strcasecmp((string)$uploaded['original_name'], (string)$uploaded['name']) !== 0): ?>
        <tr><td>原始文件名</td><td><?= h($uploaded['original_name']) ?></td></tr>
        <?php endif; ?>
        <tr><td>大小</td><td><?= round($uploaded['size'] / 1024, 1) ?> KB</td></tr>
        <tr><td>尺寸</td><td><?= $uploaded['width'] ? $uploaded['width'] . ' × ' . $uploaded['height'] . ' px' : '（非位图或无法读取）' ?></td></tr>
        <tr><td>类型</td><td><?= h($uploaded['mime']) ?></td></tr>
        <tr><td><?= h(t('license', 'License')) ?></td><td><?= h($uploaded['license']) ?></td></tr>
        <tr><td>描述</td><td><?= $uploaded['desc'] !== '' ? h($uploaded['desc']) : '（无）' ?></td></tr>
        <tr><td>嵌入语法</td><td><code>[[File:<?= h($uploaded['name']) ?>]]</code>　或　<code>[[File:<?= h($uploaded['name']) ?>|缩略图]]</code></td></tr>
        <tr>
            <td>预览（两种）</td>
            <td>
                <div style="display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap;">
                    <figure style="margin:0;">
                        <a href="<?= h($uploaded['path']) ?>" target="_blank" rel="noopener">
                            <img src="<?= h($uploaded['path']) ?>" alt="压缩图"
                                 style="max-width:180px;max-height:180px;border:1px solid #d8dee6;border-radius:6px;background:#f6f8fa;display:block;">
                        </a>
                        <figcaption style="margin-top:5px;color:#555;font-size:12px;">压缩后的图片 · <?= round($uploaded['size'] / 1024, 1) ?> KB</figcaption>
                    </figure>
                    <?php if (!empty($uploaded['thumb_size'])): ?>
                    <figure style="margin:0;">
                        <a href="<?= h($uploaded['thumb']) ?>" target="_blank" rel="noopener">
                            <img src="<?= h($uploaded['thumb']) ?>" alt="缩略图"
                                 style="max-width:96px;max-height:96px;border:1px solid #d8dee6;border-radius:6px;background:#f6f8fa;display:block;">
                        </a>
                        <figcaption style="margin-top:5px;color:#555;font-size:12px;">缩略图 · <?= round($uploaded['thumb_size'] / 1024, 1) ?> KB</figcaption>
                    </figure>
                    <?php endif; ?>
                </div>
                <p style="color:#666;font-size:12px;margin:8px 0 0;">GIF 已转 WebP 并压到 200 KB 以下，其他主图压到 300 KB 以下；缩略图目标为几十 KB。</p>
            </td>
        </tr>
    </tbody>
</table>
<div class="mw-file-picker" style="margin-top:12px;">
    <img class="mw-preview-img" src="<?= h($uploaded['path']) ?>" alt="<?= h($uploaded['name']) ?>" style="max-height:220px;">
</div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" action="<?= linkTo('upload') ?>" id="cw-upload-form">
    <?= csrfField() ?>
    <fieldset class="mw-fieldset">
    <legend><?= h(t('upload', '上传文件')) ?></legend>
    <table class="mw-form-table">
        <tbody>
            <tr>
                <th><label for="upload">原始文件</label></th>
                <td>
                    <input type="file" id="upload" name="upload" accept=".png,.jpg,.jpeg,.gif,.webp" required
                           onchange="previewPick(this)">
                    <p class="mw-hint" id="pick-hint">尚未选择文件</p>
                    <p class="mw-hint">GIF 统一转 WebP 并压到 200KB 以下，保留动画与循环；其他图片经 GD 重编码压到 300KB 以下。</p>
                    <div id="preview-slot"></div>
                </td>
            </tr>
            <tr>
                <th><label for="filename">目标文件名</label></th>
                <td>
                    <input class="mw-input" id="filename" name="filename" type="text" value="<?= $uploaded ? h($uploaded['name']) : '' ?>" placeholder="留空则使用原始文件名">
                    <p class="mw-hint">文件名保持可读，不使用哈希。扩展名需与文件一致，缺省会自动补上。</p>
                </td>
            </tr>
            <tr>
                <th><label for="desc">文件描述</label></th>
                <td>
                    <textarea class="mw-input" id="desc" name="desc" rows="3" placeholder="这张图的用途、来源或作者说明"></textarea>
                    <p class="mw-hint">描述会记录在文件元信息里，方便以后查找。</p>
                </td>
            </tr>
            <tr>
                <th><label for="license"><?= h(t('license', 'License')) ?></label></th>
                <td>
                    <select class="mw-select" id="license" name="license" required>
                        <option value="CC BY-SA 4.0" selected>CC BY-SA 4.0</option>
                        <option value="CC BY 4.0">CC BY 4.0</option>
                        <option value="CC0 公共领域"><?= h(t('cc0_public_domain', 'CC0 Public Domain')) ?></option>
                        <option value="MIT">MIT</option>
                        <option value="私有版权，仅站内使用">私有版权，仅站内使用</option>
                    </select>
                    <p class="mw-hint">上传即表示你确认拥有该文件的发布权。</p>
                </td>
            </tr>
            <tr>
                <th>监视</th>
                <td>
                    <label style="display:inline-flex;align-items:center;gap:6px;font-weight:400;">
                        <input type="checkbox" name="watch" value="1"> 监视此页
                    </label>
                </td>
            </tr>
            <tr>
                <th></th>
                <td>
                    <div class="mw-btn-row">
                        <button type="submit" class="mw-btn mw-btn-primary"<?= $cwImageRuntimeIssues !== [] ? ' disabled' : '' ?>>上传文件</button>
                        <a class="mw-btn" href="<?= linkTo('home') ?>">取消</a>
                    </div>
                </td>
            </tr>
        </tbody>
    </table>
    </fieldset>
</form>

<h2 style="font-size:17px;margin:26px 0 10px;">已上传文件（<?= count($images) ?>）</h2>
<?php if (empty($images)): ?>
    <p class="mw-hint">还没有上传任何文件。</p>
<?php else: ?>
<table class="mw-table">
    <colgroup><col style="width:64px"><col style="width:34%"><col><col style="width:22%"></colgroup>
    <thead><tr><th>预览</th><th>文件名</th><th>大小 / 尺寸</th><th>上传时间</th></tr></thead>
    <tbody>
    <?php foreach ($images as $img):
        $m = $meta[$img] ?? [];
        $isImg = in_array(strtolower(pathinfo($img, PATHINFO_EXTENSION)), ['png','jpg','jpeg','gif','webp'], true);
        $thumb = CODEX_ROOT . '/Data/Images/thumb/' . $img;
        $src = is_file($thumb) ? 'Data/Images/thumb/' . rawurlencode($img) : 'Data/Images/' . rawurlencode($img);
    ?>
        <tr>
            <td><?php if ($isImg): ?><img src="<?= $src ?>" alt="" style="width:52px;height:52px;object-fit:cover;border:1px solid var(--border-faint);border-radius:2px;display:block;"><?php endif; ?></td>
            <td><a href="<?= h(linkTo('download', ['file' => $img])) ?>"><?= h($img) ?></a>
                <?php if (!empty($m['desc'])): ?><div class="mw-list-desc"><?= h($m['desc']) ?></div><?php endif; ?></td>
            <td><?= round(filesize(CODEX_ROOT . '/Data/Images/' . $img) / 1024, 1) ?> KB<?php if (!empty($m['width'])): ?> / <?= (int)$m['width'] ?> × <?= (int)$m['height'] ?><?php endif; ?></td>
            <td><?= fmtTime(filemtime(CODEX_ROOT . '/Data/Images/' . $img)) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<script>
function previewPick(input) {
    const f = input.files[0];
    if (!f) return;
    document.getElementById('pick-hint').textContent = f.name + ' · ' + (f.size / 1024).toFixed(1) + ' KB';
    const nameInput = document.getElementById('filename');
    if (nameInput && !nameInput.dataset.cwTouched) {
        nameInput.value = f.name;
        nameInput.dataset.cwAutofilled = '1';
    }
    if (nameInput && !nameInput.dataset.cwBound) {
        nameInput.dataset.cwBound = '1';
        nameInput.addEventListener('input', function () {
            nameInput.dataset.cwTouched = '1';
        }, { once: true });
    }
    const slot = document.getElementById('preview-slot');
    if (f.type.startsWith('image/')) {
        const reader = new FileReader();
        reader.onload = e => {
            slot.innerHTML = '<img class="mw-preview-img" src="' + e.target.result + '" alt="预览">';
        };
        reader.readAsDataURL(f);
    } else {
        slot.innerHTML = '';
    }
}
<?php if ($uploaded): ?>
(function () {
    var input = document.getElementById('upload');
    if (input) { input.value = ''; }
    var nameInput = document.getElementById('filename');
    if (nameInput && nameInput.value) {
        nameInput.dataset.cwTouched = '1';
        nameInput.dataset.cwAutofilled = '1';
    }
})();
<?php endif; ?>
</script>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
