<?php
global $cfg, $driver;

if (!isLoggedIn()) { requireLogin(); }
$__isSysop = function_exists('userGroup') && userGroup() === 'sysop';
if (!$__isSysop) {
    http_response_code(403);
    $GLOBALS['pageTitle'] = t('perm_denied', '权限不足');
    require CODEX_ROOT . '/Skins/default/header.php';
    echo '<div class="mw-page-title">' . h(t('perm_denied', '权限不足')) . '</div>';
    echo '<div class="mw-notice mw-notice-warning"><div>这个页面会暴露服务器版本、密钥状态与备份清单，只对管理员开放。</div></div>';
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}


$mayRun  = (string)($_SESSION['user'] ?? '') !== '';
$action  = (string)($_POST['action'] ?? '');
$message = '';

if ($action === 'scan' && $mayRun) {
    if (!csrfCheck()) { http_response_code(403); exit('无效的请求令牌'); }
    $report = healthScan();

    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->run('OnHealthCheck', [&$report]);
    }
    healthSave($report);
    $message = '自检完成，扫描 ' . $report['checked'] . ' 个存储单元，损坏 ' . count($report['broken']) . ' 处。';
} elseif ($action === 'seal' && $mayRun) {
    if (!csrfCheck()) { http_response_code(403); exit('无效的请求令牌'); }
    $list = healthReport()['plaintext'] ?? [];
    $r = healthSealPlain($list);
    $report = healthScan();
    healthSave($report);
    $message = '明文迁移完成：成功 ' . $r['ok'] . ' 个，失败 ' . $r['fail'] . ' 个。'
        . ($r['errors'] ? ' ' . implode('；', array_slice($r['errors'], 0, 3)) : '');
} elseif ($action === 'backup' && $mayRun) {
    if (!csrfCheck()) { http_response_code(403); exit('无效的请求令牌'); }
    $php = PHP_BINARY;
    $cmd = escapeshellarg($php) . ' ' . escapeshellarg(CODEX_ROOT . '/bin/backup.php') . ' 2>&1';
    @exec($cmd, $out, $rc);
    $message = '备份已执行（退出码 ' . $rc . '）：' . implode(' ', array_slice($out, -3));
}

$report  = healthReport();
$backups = healthBackups(true);
$abStatus = json_decode((string)@file_get_contents(CODEX_ROOT . '/Data/System/backup-status.json'), true);
$abPid = (int)trim((string)@file_get_contents(CODEX_ROOT . '/Data/System/auto-backup.pid'));
$abRunning = $abPid > 0 && function_exists('posix_kill') && @posix_kill($abPid, 0);
$abLast = is_array($abStatus) && !empty($abStatus['time']) ? (string)$abStatus['time'] : '';
$abName = is_array($abStatus) && !empty($abStatus['name']) ? (string)$abStatus['name'] : '';
$broken  = $report['broken'] ?? [];
$audit   = function_exists('healthKeyAudit') ? healthKeyAudit() : null;
$advice  = ($audit && !$audit['decrypt_ok']) ? healthKeyAdvice($audit) : ['', ''];

$__ht = t('health', '系统健康');
$GLOBALS['pageTitle'] = $__ht;
require __DIR__ . '/../Skins/default/header.php';
?>
<div class="mw-content">
    <h1 class="mw-page-title"><?= h($__ht) ?></h1>

    <?php if ($message): ?>
        <div class="mw-notice"><?= h($message) ?></div>
    <?php endif; ?>

    <?php $__plain = $report['plaintext'] ?? []; ?>
    <?php if ($__plain): ?>
        <div class="mw-notice mw-notice-warning">
            <div>
                <?= h(sprintf(t('health_plain_warning', 'Found %s plaintext page files (left by old installs or before the first edit); backups, logs and misconfigured directories can read them directly.'), count($__plain))) ?>
                <?php if ($mayRun): ?>
                    <form method="post" action="<?= h(linkTo('health')) ?>" style="margin-top:.5rem">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="seal">
                        <button type="submit" class="mw-btn"><?= h(t('health_migrate_plain', 'Migrate all to encrypted')) ?></button>
                    </form>
                <?php endif; ?>
                <div class="mw-hint"><?= h(sprintf(t('health_plain_example', 'Examples: %s'), implode(', ', array_slice($__plain, 0, 3)))) ?></div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($audit): ?>
        <?php if (!$audit['decrypt_ok']): ?>
            <div class="mw-notice mw-notice-error">
                <div>
                    <strong><?= h(sprintf(t('health_key_fail', 'Key check failed: %s'), $advice[0])) ?></strong><br>
                    <?= h(sprintf(t('health_sample', 'Test sample: %s'), $audit['sample'] !== '' ? $audit['sample'] : t('health_no_page', '(no pages)'))) ?><br>
                    <?= h(sprintf(t('health_reason', 'Reason: %s'), $audit['reason'])) ?><br>
                    <?= h(sprintf(t('health_advice', 'Advice: %s'), $advice[1])) ?>
                </div>
            </div>
        <?php else: ?>
            <div class="mw-notice" style="border-left-color:#14866d">
                <div><?= h(sprintf(t('health_key_pass', 'Key check passed: master key %s bytes · public key %s bytes · encrypted private key %s bytes'), (int)$audit['key']['master'], (int)$audit['key']['pk'], (int)$audit['key']['sk'])) ?><?= $audit['checked'] > 0 ? h(sprintf(t('health_sampled', ' · sampled %s files decrypted OK'), (int)$audit['checked'])) : '' ?></div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($report): ?>
        <p class="mw-page-desc">
            <?= h(sprintf(t('health_last_scan', 'Last self-check: %s · scanned %s storage units · storage driver %s · %s'), fmtTime((int)$report['time']), (int)$report['checked'], t('driver_' . ($report['driver'] ?? 'file'), $report['driver'] ?? 'file'), $broken ? sprintf(t('health_damaged', '%s damaged'), count($broken)) : t('health_all_ok', 'all OK'))) ?>
        </p>
    <?php else: ?>
        <p class="mw-page-desc"><?= h(t('health_no_scan', 'No self-check has run yet. The daily 00:00 backup task will run one automatically.')) ?></p>
    <?php endif; ?>

    <?php if ($broken): ?>
        <h2 class="mw-h2"><?= h(t('health_damage_list', 'Damage list')) ?></h2>
        <table class="mw-table">
            <colgroup><col style="width:56%"><col style="width:44%"></colgroup>
            <thead><tr><th><?= h(t('health_file', 'File')) ?></th><th><?= h(t('health_reason_col', 'Reason')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($broken as $b): ?>
                <tr>
                    <td><code><?= h((string)$b['file']) ?></code></td>
                    <td><?= h((string)$b['reason']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="mw-hint"><?= h(t('health_recover_hint', 'Restore the latest backup below: unzip it and overwrite the affected files.')) ?></p>
    <?php endif; ?>

    <div class="mw-notice"><div>
        <strong><?= h(sprintf(t('health_auto_backup', 'Auto backup: %s'), $abRunning ? t('health_running', 'running') : t('health_not_running', 'not running'))) ?></strong>
        · <?= h(sprintf(t('health_last_success', 'last success: %s'), $abLast !== '' ? $abLast : t('health_none', 'none'))) ?>
        <?php if ($abName !== ''): ?> · <?= h($abName) ?><?php endif; ?>
        <?= h(t('health_auto_backup_note', ' · runs daily, keeps the latest 30 full-site archives')) ?>
    </div></div>
    <h2 class="mw-h2"><?= h(sprintf(t('health_backup_list', 'Backup archives (latest %s, up to 30 kept)'), count($backups))) ?></h2>
    <?php if ($backups): ?>
        <table class="mw-table">
            <colgroup><col style="width:52%"><col style="width:24%"><col style="width:24%"></colgroup>
            <thead><tr><th><?= h(t('health_file', 'File')) ?></th><th><?= h(t('health_time', 'Time')) ?></th><th><?= h(t('health_size', 'Size')) ?></th></tr></thead>
            <tbody>
            <?php foreach (array_slice($backups, 0, 30) as $b): ?>
                <tr>
                    <td><code><?= h($b['name']) ?></code></td>
                    <td><?= h(fmtTime((int)$b['time'])) ?></td>
                    <td><?= round($b['size'] / 1024, 1) ?> KB</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p class="mw-hint"><?= h(t('health_no_backups', 'No backup archives yet.')) ?></p>
    <?php endif; ?>

    <h2 class="mw-h2"><?= h(t('health_key_backup', 'Key backup')) ?></h2>
    <?php if (userGroup() === 'sysop'): ?>
        <p class="mw-hint">
            <?= h(t('health_key_backup_hint', 'Backup archives contain pages, history and user data, but not keys; download keys separately for security. Without them, all CWENC4 pages are unreadable, so store them offline.')) ?>
        </p>
        <form method="post" action="<?= h(linkTo('keybackup')) ?>">
            <?= csrfField() ?>
            <button type="submit" class="mw-btn"><?= h(t('health_download_key', 'Download key backup (zip)')) ?></button>
        </form>
    <?php else: ?>
        <p class="mw-hint"><?= h(t('health_admin_only', 'Only administrators can export keys.')) ?></p>
    <?php endif; ?>

    <h2 class="mw-h2"><?= h(t('health_task_settings', 'Task settings')) ?></h2>
    <table class="mw-table">
        <colgroup><col style="width:34%"><col style="width:66%"></colgroup>
        <tbody>
        <tr><td><?= h(t('health_schedule', 'Schedule')) ?></td><td><?= h(t('health_schedule_value', 'Daily at 00:00 (system crontab)')) ?></td></tr>
        <tr><td><?= h(t('health_command', 'Command')) ?></td><td><code>php bin/auto-backup.php</code> <?= h(t('health_internal_call', '(calls bin/backup.php internally)')) ?></td></tr>
        <tr><td><?= h(t('health_scope', 'Scope')) ?></td><td><?= h(t('health_scope_value', 'Full site code + Data (pages, history, images, user data)')) ?></td></tr>
        <tr><td><?= h(t('health_log', 'Log file')) ?></td><td><code>Data/System/backup.log</code></td></tr>
        </tbody>
    </table>

    <?php if ($mayRun): ?>
        <form method="post" style="margin-top:16px;display:flex;gap:8px;flex-wrap:wrap">
            <?= csrfField() ?>
            <button class="mw-btn mw-btn-primary" name="action" value="scan" type="submit"><?= h(t('health_run_scan', 'Run self-check now')) ?></button>
            <button class="mw-btn" name="action" value="backup" type="submit"><?= h(t('health_run_backup', 'Run backup now')) ?></button>
        </form>
    <?php else: ?>
        <p class="mw-hint"><?= h(t('health_login_hint', 'Log in to run self-check and backup manually.')) ?></p>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../Skins/default/footer.php'; ?>
