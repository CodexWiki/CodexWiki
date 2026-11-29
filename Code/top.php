<?php
declare(strict_types=1);

global $cfg;
require_once CODEX_ROOT . '/Code/engagement.php';

$GLOBALS['pageTitle'] = t('top_title', 'Top 榜');
$type = (string)($_GET['type'] ?? 'hot');
if (!in_array($type, ['hot', 'views', 'likes'], true)) { $type = 'hot'; }

$views = cwViewsRead();
foreach (cwMetricAllLikes() as $subject => $likeTotal) {
    if (strpos($subject, 'page:') === 0) {
        $title = substr($subject, 5);
        if ($title !== '' && cwPageExists($title) && !array_key_exists($title, $views)) { $views[$title] = 0; }
    }
}
$views = array_filter($views, static fn($title) => cwPageExists((string)$title), ARRAY_FILTER_USE_KEY);
$rows = [];
foreach ($views as $title => $n) {
    $title = trim((string)$title);
    if ($title === '') { continue; }
    $reaction = cwReactionGet($title);
    $viewsN = max(0, (int)$n);
    $likesN = max(0, (int)($reaction['like'] ?? 0));
    $rows[] = [
        'title' => $title,
        'views' => $viewsN,
        'likes' => $likesN,
        'score' => $viewsN + $likesN * 5,
    ];
}

usort($rows, static function (array $a, array $b) use ($type): int {
    if ($type === 'views') {
        return ($b['views'] <=> $a['views']) ?: ($b['likes'] <=> $a['likes']) ?: strcmp($a['title'], $b['title']);
    }
    if ($type === 'likes') {
        return ($b['likes'] <=> $a['likes']) ?: ($b['views'] <=> $a['views']) ?: strcmp($a['title'], $b['title']);
    }
    return ($b['score'] <=> $a['score']) ?: ($b['views'] <=> $a['views']) ?: strcmp($a['title'], $b['title']);
});

$rows = array_slice($rows, 0, 100);
$totalTitles = count($views);
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><img class="cw-metric-icon" style="width:22px;height:22px;vertical-align:-3px;margin-right:5px" src="resources/metrics/top.svg" alt=""><?= h(t('top_title', 'Top 榜')) ?></div>
<div class="mw-page-sub">
    <span>按观看人数、点赞数综合排名，最多显示前 100 名</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab<?= $type === 'hot' ? ' is-active' : '' ?>" href="<?= h(linkTo('top', ['type' => 'hot'])) ?>"><?= h(t('top_tab_hot', '综合榜')) ?></a>
    <a class="mw-page-tab<?= $type === 'views' ? ' is-active' : '' ?>" href="<?= h(linkTo('top', ['type' => 'views'])) ?>">观看榜</a>
    <a class="mw-page-tab<?= $type === 'likes' ? ' is-active' : '' ?>" href="<?= h(linkTo('top', ['type' => 'likes'])) ?>"><?= h(t('top_tab_likes', '点赞榜')) ?></a>
</div>

<div class="mw-notice">
    综合热度 = 观看人数 + 点赞数 × 5。观看榜按观看人数优先，点赞榜按点赞数优先。
    <span> · <?= h(sprintf(t('top_count', '已统计 %s 个词条'), number_format($totalTitles))) ?></span>
</div>

<?php if ($rows === []): ?>
<div class="mw-notice"><?= h(t('top_empty', '还没有浏览和点赞数据。')) ?></div>
<?php else: ?>
<table class="mw-table mw-table-top">
    <thead>
        <tr>
            <th scope="col">#</th>
            <th scope="col"><?= h(t('top_col_title', '词条')) ?></th>
            <th scope="col"><img class="cw-metric-icon" src="resources/metrics/view.svg" alt="">观看人数</th>
            <th scope="col"><img class="cw-metric-icon" src="resources/metrics/like.svg" alt=""><?= h(t('top_col_likes', '点赞')) ?></th>
            <th scope="col"><?= h(t('top_col_score', '热度')) ?></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $i => $r): ?>
        <tr>
            <td class="cw-rank"><?php if ($i < 3): ?><img class="cw-rank-medal" src="resources/metrics/top<?= $i + 1 ?>.svg" alt="Top <?= $i + 1 ?>"><?php else: ?><span class="cw-rank-num"><?= $i + 1 ?></span><?php endif; ?></td>
            <td><a href="<?= h(linkTo('view', ['page' => $r['title']])) ?>"><?= h($r['title']) ?></a></td>
            <td><?= number_format((int)$r['views']) ?></td>
            <td><?= number_format((int)$r['likes']) ?></td>
            <td><strong><?= number_format((int)$r['score']) ?></strong></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
