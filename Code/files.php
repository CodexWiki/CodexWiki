<?php
global $cfg;

$GLOBALS['pageTitle'] = '文件列表';

$dir      = CODEX_ROOT . '/Data/Images';
$metaFile = $dir . '/.upload-meta.json';
$meta     = function_exists('cwImageMetaRead') ? cwImageMetaRead($metaFile) : [];

$files = [];
foreach ((glob($dir . '/*') ?: []) as $f) {
    if (!is_file($f)) { continue; }
    $name = basename($f);
    if ($name === '.gitkeep' || $name === '.upload-meta.json' || str_starts_with($name, '.')) { continue; }
    $m = $meta[$name] ?? [];
    $files[] = [
        'name'   => $name,
        'size'   => $m['size'] ?? filesize($f),
        'width'  => $m['width'] ?? null,
        'height' => $m['height'] ?? null,
        'mime'   => $m['mime'] ?? strtoupper(pathinfo($f, PATHINFO_EXTENSION)),
        'time'   => $m['time'] ?? filemtime($f),
        'user'   => $m['user'] ?? '—',
        'desc'   => $m['desc'] ?? '',
        'ext'    => strtolower(pathinfo($f, PATHINFO_EXTENSION)),
    ];
}
usort($files, fn($a, $b) => $b['time'] <=> $a['time']);

$totalSize = array_sum(array_column($files, 'size'));

require_once CODEX_ROOT . '/Code/imagetools.php';
foreach ($files as $i => $f) {
    $files[$i]['usage'] = cwImageUsage($GLOBALS['driver'], (string)$f['name']);

    if (empty($files[$i]['width']) || empty($files[$i]['height'])) {
        $real = cwImageSize(CODEX_ROOT . '/Data/Images/' . $f['name']);
        if ($real) {
            $files[$i]['width'] = $real['width'];
            $files[$i]['height'] = $real['height'];
        }
    }
}
$orphanCount = count(array_filter($files, fn($f) => empty($f['usage']))) ;

function fmtSize(int $bytes): string
{
    if ($bytes >= 1048576) { return round($bytes / 1048576, 2) . ' MB'; }
    if ($bytes >= 1024)    { return round($bytes / 1024, 1) . ' KB'; }
    return $bytes . ' B';
}
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">文件列表</div>
<div class="mw-page-sub">
    <span>共 <?= count($files) ?> 个文件</span>
    <span>·</span>
    <span>合计 <?= fmtSize((int)$totalSize) ?></span>
    <span>·</span>
    <span>公开图片目录</span>
    <?php if (!empty($files)): ?>
        <span>·</span>
        <span><?= $orphanCount ?> <?= h(t('file_orphans', '个未被任何词条引用')) ?></span>
    <?php endif; ?>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab" href="<?= linkTo('upload') ?>"><?= h(t('upload', '上传文件')) ?></a>
    <a class="mw-page-tab is-active" href="<?= linkTo('files') ?>"><?= h(t('files', '文件列表')) ?></a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('logs') ?>">操作日志</a>
</div>

<?php if (empty($files)): ?>
    <div class="mw-notice"><div><?= h(t('no_files', '还没有上传任何文件')) ?><a href="<?= linkTo('upload') ?>">去上传</a></div></div>
<?php else: ?>
    <table class="mw-table mw-filetable">
        <thead>
            <tr>
                <th style="width:64px">缩略图</th>
                <th><?= h(t('filename', '文件名')) ?></th>
                <th style="width:110px"><?= h(t('file_dims', '尺寸')) ?></th>
                <th style="width:90px">大小</th>
                <th style="width:150px">上传时间</th>
                <th style="width:100px">上传者</th>
                <th style="width:96px"><?= h(t('file_refs', '引用')) ?></th>
                <th><?= h(t('desc_license', 'Description / License')) ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($files as $f):
            $thumbDisk = CODEX_ROOT . '/Data/Images/thumb/' . $f['name'];
            $show = is_file($thumbDisk)
                ? 'Data/Images/thumb/' . rawurlencode($f['name'])
                : 'Data/Images/' . rawurlencode($f['name']);
            $full = linkTo('download', ['file' => $f['name']]);
        ?>
            <tr>
                <td>
                    <a href="<?= h($full) ?>" rel="noopener">
                        <img src="<?= $show ?>" alt="<?= h($f['name']) ?>" loading="lazy" decoding="async"
                             style="width:48px;height:48px;object-fit:cover;border:1px solid var(--border-light);border-radius:2px;background:var(--bg-subtle);">
                    </a>
                </td>
                <td>
                    <a href="<?= h($full) ?>" rel="noopener"><?= h($f['name']) ?></a>
                    <div class="mw-list-desc"><?= h($f['mime']) ?></div>
                </td>
                <td data-label="尺寸"><?= $f['width'] ? h($f['width'] . ' × ' . $f['height']) : ($f['ext'] === 'svg' ? '矢量' : '—') ?></td>
                <td data-label="大小"><?= fmtSize((int)$f['size']) ?></td>
                <td data-label="上传时间"><?= h(date('Y-m-d H:i', (int)$f['time'])) ?></td>
                <td data-label="上传者"><?= h((string)$f['user']) ?></td>
                <td data-label="引用">
                    <?php if (!empty($f['usage'])): ?>
                        <a href="<?= h(linkTo('links', ['page' => 'File:' . $f['name']])) ?>"><?= count($f['usage']) ?> 处</a>
                    <?php else: ?>
                        <span style="color:var(--text-muted)"><?= h(t('file_unused', '未使用')) ?></span>
                    <?php endif; ?>
                </td>
                <td data-label="<?= h(t('desc_license', 'Description / License')) ?>"><?= $f['desc'] !== '' ? h($f['desc']) : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="mw-list-desc" style="margin-top:10px">
        正文中引用：<code>[[File:文件名]]</code>，可加 <code>|左</code> 或 <code>|右</code> 控制环绕方向。
    </p>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
