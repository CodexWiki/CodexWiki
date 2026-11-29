<?php
global $cfg, $driver;

$page = (string)($_GET['page'] ?? ($page ?? '首页'));
$GLOBALS['pageTitle'] = '版本对比 - ' . $page;

$from = (string)($_GET['from'] ?? '');
$to   = (string)($_GET['to'] ?? 'cur');

function diffLoad(string $page, string $rev): array
{
    global $driver;
    if ($rev === 'cur' || $rev === '') {
        $text  = $driver->readPage($page);
        $stamp = time();
        foreach ($driver->listPages() as $lp) {
            if ($lp['title'] === $page) { $stamp = $lp['time']; break; }
        }
        return ['text' => $text, 'rev' => '当前', 'time' => $stamp, 'exists' => $text !== ''];
    }
    $rid = (int)$rev;
    $text = $driver->readRevision($page, $rid);
    return ['text' => $text, 'rev' => (string)$rid, 'time' => $rid, 'exists' => $text !== '' || $rid > 0];
}

$left  = diffLoad($page, $from === '' ? 'cur' : $from);
$right = diffLoad($page, $to);
$rows  = diffLines($left['text'], $right['text']);

$added = 0; $removed = 0;
foreach ($rows as $r) {
    if ($r[0] === 'add') { $added++; }
    if ($r[0] === 'del') { $removed++; }
}

$revs = $driver->revisionMeta($page);
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">版本对比：<?= h($page) ?></div>
<div class="mw-page-sub">
    <span>旧版 <?= h($left['rev']) ?> → 新版 <?= h($right['rev']) ?></span>
    <span>·</span>
    <span style="color:#14866d">新增 <?= $added ?> 行</span>
    <span>·</span>
    <span style="color:#c0392b">删除 <?= $removed ?> 行</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab" href="<?= linkTo('view', ['page' => $page]) ?>">词条</a>
    <?php if (can('edit')): ?><a class="mw-page-tab" href="<?= linkTo('editloading', ['page' => $page]) ?>"><?= h(t('edit', '编辑')) ?></a><?php endif; ?>
    <a class="mw-page-tab" href="<?= linkTo('history', ['page' => $page]) ?>"><?= h(t('history', '历史')) ?></a>
    <a class="mw-page-tab is-active" href="<?= h(linkTo('history', ['page' => $page])) ?>"><?= h(t('compare', '版本对比')) ?></a>
</div>

<?php if ($left['text'] === '' && $right['text'] === ''): ?>
    <div class="mw-notice"><div>两个版本都为空，无法对比。请从修订历史里选择有效的版本号。</div></div>
<?php else: ?>
    <?php

    $pairs = [];
    $pendingDel = [];
    foreach ($rows as $r) {
        if ($r[0] === 'del') { $pendingDel[] = $r[1]; continue; }
        if ($r[0] === 'add') {
            if ($pendingDel) {
                $pairs[] = [array_shift($pendingDel), $r[1]];
            } else {
                $pairs[] = [$pairs ? null : null, $r[1]];
            }
            continue;
        }
        foreach ($pendingDel as $d) { $pairs[] = [$d, null]; }
        $pendingDel = [];
        $pairs[] = [$r[1], $r[1]];
    }
    foreach ($pendingDel as $d) { $pairs[] = [$d, null]; }

    $lnL = 0; $lnR = 0;
    ?>
    <table class="mw-diff-split">
        <thead>
            <tr>
                <th class="num">#</th>
                <th>旧版 <?= h($left['rev']) ?></th>
                <th class="num">#</th>
                <th>新版 <?= h($right['rev']) ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($pairs as $pair):
            [$l, $r] = $pair;
            $same = ($l !== null && $r !== null && $l === $r);
            if ($l !== null) { $lnL++; }
            if ($r !== null) { $lnR++; }
        ?>
            <tr>
                <td class="num"><?= $l !== null ? $lnL : '' ?></td>
                <td class="<?= $l === null ? 'empty' : ($same ? 'ctx' : 'del') ?>">
                    <?= $l === null ? '' : '<code>' . h((string)$l) . '</code>' ?>
                </td>
                <td class="num"><?= $r !== null ? $lnR : '' ?></td>
                <td class="<?= $r === null ? 'empty' : ($same ? 'ctx' : 'add') ?>">
                    <?= $r === null ? '' : '<code>' . h((string)$r) . '</code>' ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<h2 style="font-size:21px;margin:22px 0 10px;">选择其它版本</h2>
<ul class="mw-list">
    <li>
        <a href="<?= h(linkTo('diff', ['page' => $page, 'from' => 'cur', 'to' => 'cur'])) ?>">当前版本</a>
    </li>
    <?php foreach (array_slice($revs, 0, 10) as $f):
        $rid = (int)$f['rev']; ?>
        <li>
            <a href="<?= h(linkTo('diff', ['page' => $page, 'from' => (string)$rid, 'to' => 'cur'])) ?>">
                版本 <?= $rid ?>（<?= h(date('Y-m-d H:i', $rid)) ?>）与当前对比
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<?php cwHook('OnDiffRender', []); require CODEX_ROOT . '/Skins/default/footer.php'; ?>
