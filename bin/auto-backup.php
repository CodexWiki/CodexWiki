<?php
declare(strict_types=1);

define('CODEX_ROOT', dirname(__DIR__));
$php = PHP_BINARY;
$pidFile = CODEX_ROOT . '/Data/System/auto-backup.pid';
$statusFile = CODEX_ROOT . '/Data/System/backup-status.json';
$logFile = CODEX_ROOT . '/Data/System/auto-backup.log';
$lock = CODEX_ROOT . '/Data/System/.auto-backup.lock';

function ab_log(string $msg): void
{
    global $logFile;
    @file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND);
}

if (is_file($pidFile)) {
    $old = (int)trim((string)@file_get_contents($pidFile));
    if ($old > 0 && function_exists('posix_kill') && @posix_kill($old, 0)) {
        exit(0);
    }
}
$fp = @fopen($lock, 'c');
if ($fp === false || !@flock($fp, LOCK_EX | LOCK_NB)) { exit(0); }
@file_put_contents($pidFile, (string)getmypid());
@chmod($pidFile, 0600);
register_shutdown_function(static function () use ($pidFile, $lock): void {
    @unlink($pidFile);
    if (is_resource($lock)) { @flock($lock, LOCK_UN); @fclose($lock); }
});
ab_log('自动备份守护进程启动，PID ' . getmypid());

function ab_run(): int
{
    global $php;
    $cmd = escapeshellarg($php) . ' ' . escapeshellarg(CODEX_ROOT . '/bin/backup.php') . ' --keep=30 2>&1';
    $out = [];
    $rc = 0;
    @exec($cmd, $out, $rc);
    ab_log('备份任务退出码 ' . $rc . '：' . implode(' | ', array_slice($out, -4)));
    return $rc;
}

function ab_last_ok(): int
{
    global $statusFile;
    $j = json_decode((string)@file_get_contents($statusFile), true);
    if (!is_array($j) || empty($j['ok']) || empty($j['time'])) { return 0; }
    return (int)strtotime((string)$j['time']);
}

// 启动时若超过 24 小时没有成功备份，立即补一份；之后每小时检查一次。
for (;;) {
    $last = ab_last_ok();
    if ($last <= 0 || (time() - $last) >= 86400) {
        ab_run();
    }
    $wait = 3600;
    if ($last > 0) {
        $remain = 86400 - (time() - $last);
        if ($remain > 60) { $wait = min($wait, $remain); }
    }
    sleep(max(60, $wait));
}
