<?php
declare(strict_types=1);

define('CODEX_ROOT', dirname(__DIR__));

$settingsFile = CODEX_ROOT . '/CodexWikiSettings.php';
$cfg = is_file($settingsFile)
    ? require $settingsFile
    : require CODEX_ROOT . '/Code/default_settings.php';
if (!is_array($cfg)) { $cfg = []; }

@date_default_timezone_set((string)($cfg['timezone'] ?? 'Asia/Shanghai'));

require_once CODEX_ROOT . '/Code/errors.php';
require_once CODEX_ROOT . '/Code/config.php';
require_once CODEX_ROOT . '/Code/functions.php';
require_once CODEX_ROOT . '/Code/crypto.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/health.php';

function bk_log(string $msg, bool $isError = false): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . ($isError ? '[ERROR] ' : '') . $msg . PHP_EOL;
    if ($isError) { fwrite(STDERR, $line); } else { echo $line; }
    $log = CODEX_ROOT . '/Data/System/backup.log';
    $dir = dirname($log);
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    @file_put_contents($log, $line, FILE_APPEND);
}

function bk_size(int $bytes): string
{
    if ($bytes >= 1048576) { return round($bytes / 1048576, 2) . ' MB'; }
    if ($bytes >= 1024)    { return round($bytes / 1024, 1) . ' KB'; }
    return $bytes . ' B';
}

function bk_encrypt(string $path): bool
{
    if (!function_exists('cwMasterKey')) { return false; }
    $bin = trim((string)@shell_exec('command -v openssl 2>/dev/null'));
    if ($bin === '') { return false; }
    try { $key = cwMasterKey(); } catch (Throwable $e) { return false; }
    if (strlen($key) !== 32) { return false; }
    $enc = $path . '.enc';
    @unlink($enc);
    $cmd = escapeshellarg($bin) . ' enc -aes-256-cbc -pbkdf2 -iter 200000 -salt'
         . ' -pass pass:' . escapeshellarg(bin2hex($key))
         . ' -in ' . escapeshellarg($path)
         . ' -out ' . escapeshellarg($enc) . ' 2>/dev/null';
    $out = []; $rc = 1;
    @exec($cmd, $out, $rc);
    if ($rc !== 0 || !is_file($enc) || (int)@filesize($enc) < 1024) { @unlink($enc); return false; }
    @chmod($enc, 0600);
    @unlink($path);
    return is_file($enc);
}

function bk_create(): array
{
    $backupDir = CODEX_ROOT . '/Data/Backups';
    if (!is_dir($backupDir)) { @mkdir($backupDir, 0755, true); }

    $name = 'site-backup-' . date('Ymd-His') . '.tar.gz';
    $path = $backupDir . '/' . $name;

    $hasTar = trim((string)@shell_exec('command -v tar 2>/dev/null')) !== '';
    if ($hasTar) {
        $cmd = 'tar czf ' . escapeshellarg($path)
             . ' -C ' . escapeshellarg(CODEX_ROOT)
             . ' --exclude=' . escapeshellarg('Data/Backups')
             . ' --exclude=' . escapeshellarg('Data/Cache')
             . ' --exclude=' . escapeshellarg('Data/System')
             . ' --exclude=' . escapeshellarg('Data/Keys/mlkem_sk.enc')
             . ' --exclude=' . escapeshellarg('Data/Keys/tls.key')
             . ' --exclude=' . escapeshellarg('Data/System/backup.log')
             . ' --exclude=' . escapeshellarg('Data/System/auto-backup.log')
             . ' --exclude=' . escapeshellarg('runtime')
             . ' --exclude=' . escapeshellarg('.git')
             . ' . 2>&1';
        @exec($cmd, $out, $rc);
        if ($rc !== 0 || !is_file($path)) {
            @file_put_contents(CODEX_ROOT . '/Data/System/backup-status.json', json_encode(['time'=>date('c'),'ok'=>false,'error'=>'打包失败：' . implode(' ', array_slice($out, 0, 3))], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
            return ['ok' => false, 'msg' => '打包失败：' . implode(' ', array_slice($out, 0, 3))];
        }
    } else {

        
        
        
        $tarPath = str_replace('.tar.gz', '.tar', $path);
        try {
            $tar = new PharData($tarPath);
            $tar->buildFromDirectory(CODEX_ROOT, '/^(?!Data\/Backups|Data\/Cache|Data\/System|Data\/Keys\/mlkem_sk\.enc|Data\/Keys\/tls\.key|runtime|\.git).*/');
            $tar->compress(Phar::GZ);
            unset($tar);
            @unlink($tarPath);
            if (is_file($tarPath . '.gz')) {
                @rename($tarPath . '.gz', $path);
            }
            if (!is_file($path)) {
                return ['ok' => false, 'msg' => '压缩包生成失败，请安装 tar 命令后重试'];
            }
        } catch (Throwable $e) {
            @unlink($tarPath);
            @unlink($tarPath . '.gz');
            return ['ok' => false, 'msg' => '压缩包生成失败：' . $e->getMessage()];
        }
    }

    @chmod($path, 0600);
    $size = (int)@filesize($path);
    $verify = @shell_exec('tar tzf ' . escapeshellarg($path) . ' 2>/dev/null');
    if ($size < 1024 || $verify === null
        || strpos($verify, 'start.php') === false
        || strpos($verify, 'Code/bootstrap.php') === false) {
        @unlink($path);
        return ['ok' => false, 'msg' => '打包校验失败：压缩包不完整或缺少核心文件'];
    }

    $files = substr_count((string)$verify, "\n");
    if (!bk_encrypt($path)) {
        @unlink($path);
        @unlink($path . '.enc');
        return ['ok' => false, 'msg' => '备份加密失败：主密钥或 openssl 不可用，已拒绝生成明文备份'];
    }
    $name .= '.enc';
    $path .= '.enc';
    $size = (int)@filesize($path);

    $status = [
        'time' => date('c'),
        'ok' => true,
        'name' => $name,
        'size' => $size,
        'files' => $files,
        'scope' => 'site-no-keys-encrypted',
    ];
    @file_put_contents(CODEX_ROOT . '/Data/System/backup-status.json', json_encode($status, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    return ['ok' => true, 'name' => $name, 'size' => $size];
}

function bk_prune(int $keep): int
{
    $list = healthBackups(true);
    $removed = 0;
    foreach (array_slice($list, $keep) as $b) {
        if (@unlink(CODEX_ROOT . '/Data/Backups/' . $b['name'])) { $removed++; }
    }
    return $removed;
}

$argvList   = $argv ?? [];
$doBackup   = !in_array('--no-backup', $argvList, true);
$keep       = 30;
foreach ($argvList as $a) {
    if (str_starts_with($a, '--keep=')) { $keep = max(1, (int)substr($a, 7)); }
}

bk_log('=== 每日备份开始 ===');

$backupResult = ['ok' => false, 'msg' => '已跳过'];
if ($doBackup) {
    $backupResult = bk_create();
    if ($backupResult['ok']) {
        bk_log('备份完成：' . $backupResult['name'] . '（' . bk_size((int)$backupResult['size']) . '）');
        $removed = bk_prune($keep);
        if ($removed > 0) { bk_log('清理旧备份 ' . $removed . ' 份，保留最近 ' . $keep . ' 份'); }
    } else {
        bk_log($backupResult['msg'], true);
    }
}

$report = healthScan();
healthSave($report);
bk_log('自检完成：扫描 ' . $report['checked'] . ' 个存储单元，驱动 ' . $report['driver']
     . '，损坏 ' . count($report['broken']) . ' 处');

$code = 0;
if ($report['broken']) {
    foreach ($report['broken'] as $b) {
        bk_log($b['file'] . '：' . $b['reason'], true);
    }
    bk_log('自检发现 ' . count($report['broken']) . ' 处损坏，页面左上角将显示告警（?r=health 查看详情）', true);
    $code = 2;
}
if ($doBackup && !$backupResult['ok']) { $code = $code ?: 1; }

bk_log('=== 结束（退出码 ' . $code . '）===');
exit($code);
