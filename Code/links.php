<?php
global $cfg, $driver;

$target = trim((string)($_GET['page'] ?? ''));
$GLOBALS['pageTitle'] = '链入页面';

$incoming = [];
$outgoing = [];

$extractLinks = function (string $body): array {
    $out = [];
    if (!preg_match_all('/\[\[([^\]|]+)(?:\|([^\]]*))?\]\]/u', $body, $m, PREG_SET_ORDER)) {
        return $out;
    }
    foreach ($m as $one) {
        $link = trim($one[1]);
        if (preg_match('/^(File|文件|Image|图像|Media|媒体)\s*:/iu', $link)) { continue; }
        $link = preg_replace('/#.*$/u', '', $link);
        $link = trim($link);
        if ($link !== '') { $out[$link] = ($out[$link] ?? 0) + 1; }
    }
    return $out;
};

if ($target !== '') {
    foreach ($driver->listPages() as $lp) {
        $t = (string)$lp['title'];
        if ($t === $target) { continue; }
        $body = $driver->readPage($t);
        $hits = $extractLinks($body);
        if (isset($hits[$target])) { $incoming[$t] = $hits[$target]; }
    }
    $exists = $driver->readPage($target) !== '';
    $outgoing = $extractLinks($driver->readPage($target));
}

arsort($incoming, SORT_NATURAL);
ksort($outgoing, SORT_NATURAL);
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">链入页面</div>
<div class="mw-page-sub">
    <?php if ($target === ''): ?>
        <span>未指定词条</span>
    <?php else: ?>
        <span>目标：<?= h($target) ?></span>
        <span>·</span>
        <span>共 <?= count($incoming) ?> 个页面链接到本词条</span>
        <span>·</span>
        <span><?= $exists ? '词条存在' : '词条尚未创建' ?></span>
    <?php endif; ?>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="?r=links&amp;page=<?= h(rawurlencode($target)) ?>">链入页面</a>
    <a class="mw-page-tab" href="?r=view&amp;page=<?= h(rawurlencode($target)) ?>">返回词条</a>
</div>

<?php if ($target === ''): ?>
    <div class="mw-notice">用法：在地址后加 <code>page=词条名</code>，例如 <code>?r=links&amp;page=首页</code>。也可以在词条页右侧「工具」里点「链入页面」。</div>
<?php else: ?>

<div class="mw-section-title">链入本词条的页面</div>
<?php if (!$incoming): ?>
    <div class="mw-notice">没有任何词条用 <code>[[<?= h($target) ?>]]</code> 链接到这里。</div>
<?php else: ?>
    <ul class="mw-list">
        <?php foreach ($incoming as $src => $n): ?>
            <li>
                <a href="?r=view&amp;page=<?= h(rawurlencode($src)) ?>"><?= h($src) ?></a>
                <span class="mw-list-desc">链接 <?= (int)$n ?> 次</span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<div class="mw-section-title">本词条指向的页面</div>
<?php if (!$outgoing): ?>
    <div class="mw-notice">本词条正文里没有 <code>[[ ]]</code> 形式的内部链接。</div>
<?php else: ?>
    <ul class="mw-list">
        <?php foreach ($outgoing as $dst => $n): ?>
            <li>
                <a href="?r=view&amp;page=<?= h(rawurlencode($dst)) ?>"><?= h($dst) ?></a>
                <span class="mw-list-desc">出现 <?= (int)$n ?> 次</span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
