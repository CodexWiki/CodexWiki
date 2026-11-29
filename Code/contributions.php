<?php
global $cfg;

$GLOBALS['pageTitle'] = '用户贡献';

$userFilter = trim((string)($_GET['user'] ?? ''));
$limit      = max(20, min(500, (int)($_GET['limit'] ?? 100)));

$rows = [];
$users = [];
foreach (glob(CODEX_ROOT . '/Data/Revisions/history/*.meta.json') ?: [] as $f) {
    $base = basename($f, '.meta.json');
    if (!preg_match('/^(.+)\.(\d+)$/u', $base, $m)) { continue; }
    $title = $m[1];
    $rev   = (int)$m[2];
    $meta  = cwMetaReadFile($f);
    $author = is_array($meta) ? (string)($meta['author'] ?? '匿名') : '匿名';
    $summary = is_array($meta) ? (string)($meta['summary'] ?? '') : '';
    $time = is_array($meta) ? (int)($meta['time'] ?? 0) : 0;

    $users[$author] = ($users[$author] ?? 0) + 1;
    if ($userFilter !== '' && $author !== $userFilter) { continue; }

    $rows[] = ['title' => $title, 'rev' => $rev, 'author' => $author, 'summary' => $summary, 'time' => $time];
}

usort($rows, fn($a, $b) => $b['time'] <=> $a['time']);
$rows = array_slice($rows, 0, $limit);
arsort($users);
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">用户贡献</div>
<div class="mw-page-sub">
    <span>来自修订历史的编辑记录</span>
    <span>·</span>
    <span><?= count($users) ?> 个账号</span>
    <span>·</span>
    <span>最近 <?= count($rows) ?> 条</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('contributions')) ?>">用户贡献</a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= h(linkTo('recent')) ?>">近期变更</a>
    <a class="mw-page-tab" href="<?= linkTo('special') ?>"><?= h(t('special', '特殊页面')) ?></a>
</div>

<div class="cw-box" style="margin:12px 0 16px;">
    <strong>按账号筛选：</strong>
    <?php if ($userFilter !== ''): ?>
        当前只看「<?= h($userFilter) ?>」，
        <a href="<?= h(linkTo('contributions')) ?>">查看全部</a>
    <?php else: ?>
        点击账号名可只看此人的编辑
    <?php endif; ?>
</div>

<div class="mw-panel-row" style="margin-bottom:14px;">
    <?php foreach ($users as $u => $n): ?>
        <a class="mw-chip" style="text-decoration:none;<?= $u === $userFilter ? 'font-weight:700;' : '' ?>"
           href="<?= h(linkTo('contributions', ['user' => $u])) ?>"><?= h((string)$u) ?> · <?= $n ?></a>
    <?php endforeach; ?>
    <?php if (!$users): ?><span style="color:var(--text-subtle);font-size:13px;">还没有任何编辑记录。</span><?php endif; ?>
</div>

<div class="cw-table-scroll">
<table class="mw-table cw-contrib-table">
    <thead><tr><th>修订</th><th>词条</th><th>账号</th><th>摘要</th><th>时间</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><a href="<?= h(linkTo('history', ['page' => $r['title']])) ?>">#<?= (int)$r['rev'] ?></a></td>
            <td><a href="<?= h(linkTo('view', ['page' => $r['title']])) ?>"><?= h($r['title']) ?></a></td>
            <td><a href="<?= h(linkTo('contributions', ['user' => $r['author']])) ?>"><?= h($r['author']) ?></a></td>
            <td><?= $r['summary'] !== '' ? h($r['summary']) : '<span style="color:var(--text-subtle);">—</span>' ?></td>
            <td><?= $r['time'] ? h(date('Y-m-d H:i', $r['time'])) : '—' ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?>
        <tr><td colspan="5" style="text-align:center;color:var(--text-subtle);">没有匹配的记录</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>

<div class="mw-page-foot">
    <span>数据来自历史修订记录；编辑摘要为空时，仍会保留对应修订号。</span>
</div>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
