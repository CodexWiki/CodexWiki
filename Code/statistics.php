<?php
declare(strict_types=1);
global $cfg, $driver;

$GLOBALS['pageTitle'] = '站点统计';

$revDir  = CODEX_ROOT . '/Data/Revisions/Wikiword';
$histDir = CODEX_ROOT . '/Data/Revisions/history';
$imgDir  = CODEX_ROOT . '/Data/Images';

$pageCount = $driver->countPages();

$revCount = cwRevisionCount();
$revBytes = 0;
foreach (glob($histDir . '/*.g') ?: [] as $f) { $revBytes += (int)@filesize($f); }

$imgCount = 0;
$imgBytes = 0;
foreach (glob($imgDir . '/*') ?: [] as $f) {
    if (!is_file($f)) { continue; }
    $imgCount++;
    $imgBytes += (int)@filesize($f);
}

$userCount = 0;
$users = function_exists('codexUsers') ? codexUsers(true) : [];
$userCount = count($users);

$langCount = count($GLOBALS['langs'] ?? []);

$diskTotal = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CODEX_ROOT . '/Data', FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->isFile()) { $diskTotal += $f->getSize(); }
}

$fmt = static function (int $bytes): string {
    if ($bytes >= 1048576) { return round($bytes / 1048576, 2) . ' MB'; }
    if ($bytes >= 1024) { return round($bytes / 1024, 1) . ' KB'; }
    return $bytes . ' B';
};


$recent = [];
foreach (glob($histDir . '/*.g') ?: [] as $f) {
    $base = basename($f, '.g');
    if (!preg_match('/^(.*)\.(\d+)$/u', $base, $m)) { continue; }
    $recent[] = ['slug' => $m[1], 'rev' => (int)$m[2], 'file' => $f];
}
usort($recent, static fn($a, $b) => $b['rev'] <=> $a['rev']);
$recent = array_slice($recent, 0, 10);

require CODEX_ROOT . '/Skins/default/header.php';
?>
<div class="mw-page-title">站点统计</div>
<div class="mw-page-sub">
    <span>全部数字都来自本地数据目录，不依赖外部统计服务</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('statistics')) ?>">统计</a>
    <a class="mw-page-tab" href="<?= h(linkTo('allpages')) ?>"><?= h(t('allpages', '所有页面')) ?></a>
    <a class="mw-page-tab" href="<?= h(linkTo('recent')) ?>"><?= h(t('recent', '近期变更')) ?></a>
</div>

<table class="mw-table">
    <tbody>
    <tr><th style="width:35%">词条数</th><td><?= $pageCount ?></td></tr>
    <tr><th>历史修订数</th><td><?= $revCount ?>（占 <?= h($fmt($revBytes)) ?>）</td></tr>
    <tr><th>图片文件</th><td><?= $imgCount ?>（占 <?= h($fmt($imgBytes)) ?>）</td></tr>
    <tr><th>注册账号</th><td><?= $userCount ?></td></tr>
    <tr><th>界面语言</th><td><?= $langCount ?></td></tr>
    <tr><th>Data 目录占用</th><td><?= h($fmt($diskTotal)) ?></td></tr>
    </tbody>
</table>

<h2 class="mw-heading" style="margin-top:24px;">最近变更</h2>
<?php if ($recent === []): ?>
    <div class="mw-notice"><div>还没有历史修订。</div></div>
<?php else: ?>
<ul class="mw-list">
    <?php foreach ($recent as $r):
        $title = function_exists('cwUnslugify') ? cwUnslugify($r['slug']) : $r['slug'];
        $when  = date('Y-m-d H:i', $r['rev']);
        ?>
        <li>
            <a href="<?= h(linkTo('view', ['page' => $title])) ?>"><?= h($title) ?></a>
            <span class="mw-cell-note"><?= h($when) ?> · <a href="<?= h(linkTo('history', ['page' => $title])) ?>">历史</a></span>
        </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php
require CODEX_ROOT . '/Skins/default/footer.php';
