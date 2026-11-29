<?php
requirePerm('maintain');
global $cfg;

$GLOBALS['pageTitle'] = '日志';

$channel = ($_GET['channel'] ?? 'wordlogs') === 'Serverlogs' ? 'Serverlogs' : 'wordlogs';
$logged  = !empty($_SESSION['user']);

function readLogTail(string $channel, int $limit = 200): array
{
    $dir = CODEX_ROOT . '/Data/Logs/' . $channel;
    if (!is_dir($dir)) { return []; }
    $files = glob($dir . '/*.log') ?: [];
    if (!$files) { return []; }
    sort($files);
    $rows = [];
    foreach (array_reverse($files) as $f) {
        if (count($rows) >= $limit) { break; }
        $lines = @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach (array_reverse($lines) as $ln) {
            if (str_starts_with($ln, 'CWLOG1:') && function_exists('cwAtRestDecode')) {
                $plain = cwAtRestDecode(substr($ln, 7));
                if ($plain !== '') { $ln = $plain; }
            }
            $j = json_decode($ln, true);
            if (!is_array($j)) { continue; }
            $j['file'] = basename($f);
            $rows[] = $j;
            if (count($rows) >= $limit) { break; }
        }
    }
    return $rows;
}

$rows = readLogTail($channel);
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">日志</div>
<div class="mw-page-sub">
    <span>当前频道：<?= $channel === 'Serverlogs' ? '服务日志' : '内容操作日志' ?></span>
    <span>·</span>
    <span>最近 <?= count($rows) ?> 条</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab <?= $channel === 'wordlogs' ? 'is-active' : '' ?>" href="?r=logs&channel=wordlogs">内容操作</a>
    <a class="mw-page-tab <?= $channel === 'Serverlogs' ? 'is-active' : '' ?>" href="?r=logs&channel=Serverlogs">服务日志</a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('files') ?>"><?= h(t('files', '文件列表')) ?></a>
</div>

<?php if (empty($rows)): ?>
    <div class="mw-notice">
        <div>该频道还没有记录。上传文件、保存词条之后会自动写入对应日志频道。</div>
    </div>
<?php else: ?>
    <table class="mw-table">
        <thead>
            <tr>
                <th style="width:160px">时间</th>
                <th style="width:130px">用户</th>
                <th style="width:150px">动作</th>
                <th>详情</th>
                <th style="width:130px">来源地址</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= h(date('Y-m-d H:i:s', (int)($r['t'] ?? 0))) ?></td>
                    <td><?= h(($r['user'] ?? '') !== '' ? $r['user'] : '匿名') ?></td>
                    <td><?= h((string)($r['action'] ?? '')) ?></td>
                    <td><?= h((string)($r['detail'] ?? '')) ?></td>
                    <td><?= $logged ? h((string)($r['ip'] ?? '')) : '—' ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
