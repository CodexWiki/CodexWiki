<?php
$GLOBALS['pageTitle'] = '命名空间';

$defs = namespaceDefs();
$counts = [];
$samples = [];
foreach ($defs as $ns => $d) {
    $counts[$ns] = 0;
    $samples[$ns] = [];
}
foreach (glob(CODEX_ROOT . '/Data/Revisions/Wikiword/*.g') ?: [] as $f) {
    $title = str_replace('%2F', '/', basename($f, '.g'));
    $ns = pageNamespace($title);
    if (!isset($counts[$ns])) { $counts[$ns] = 0; $samples[$ns] = []; }
    $counts[$ns]++;
    if (count($samples[$ns]) < 6) { $samples[$ns][] = $title; }
}

require CODEX_ROOT . '/Skins/default/header.php';
?>

<div class="mw-page-sub">
    <span>用「命名空间:标题」的形式归类词条</span>
    <span>·</span>
    <span>子页面写成「父页/子页」</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('namespaces')) ?>">命名空间</a>
    <a class="mw-page-tab" href="<?= h(linkTo('allpages')) ?>">所有页面</a>
    <a class="mw-page-tab" href="<?= h(linkTo('category')) ?>">分类</a>
</div>

<div class="mw-table-wrap">
<table class="mw-table">
    <thead>
        <tr>
            <th style="width:16%">命名空间</th>
            <th style="width:12%">词条数</th>
            <th style="width:26%">写法</th>
            <th style="width:46%">示例</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($defs as $ns => $d): ?>
        <tr>
            <td><strong><?= h($d['label']) ?></strong></td>
            <td><?= (int)($counts[$ns] ?? 0) ?></td>
            <td><code><?= $ns === '' ? '直接写标题' : h($ns) . ':标题' ?></code></td>
            <td>
                <?php if (!empty($samples[$ns])): ?>
                    <?php foreach ($samples[$ns] as $t): ?>
                        <a href="<?= h(linkTo('view', ['page' => $t])) ?>"><?= h($t) ?></a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <span class="mw-cell-note">暂无</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>

<h2>子页面</h2>
<p>
    标题里带斜杠就是子页面：<code>快速开始/安装</code>。
    父页 <code>快速开始</code> 的页底会自动列出所有子页面，子页面顶部有返回父页的面包屑。
    存储上斜杠会编码为 <code>%2F</code>，避免在文件系统里真的建目录。
</p>

<h2>变量</h2>
<p>正文里可以直接使用这些变量，渲染时替换成实际值：</p>
<div class="mw-table-wrap">
<table class="mw-table">
    <thead><tr><th style="width:40%">写法</th><th>结果</th></tr></thead>
    <tbody>
        <tr><td><code>{{PAGENAME}}</code></td><td>当前词条标题</td></tr>
        <tr><td><code>{{BASEPAGENAME}}</code></td><td>去掉子页面末段后的父标题</td></tr>
        <tr><td><code>{{SUBPAGENAME}}</code></td><td>标题最后一段</td></tr>
        <tr><td><code>{{SITENAME}}</code></td><td>站点名 CodexWiki</td></tr>
        <tr><td><code>{{CURRENTYEAR}}</code> / <code>{{CURRENTTIME}}</code></td><td>当前年 / 时分</td></tr>
        <tr><td><code>{{NUMBEROFPAGES}}</code></td><td>词条总数</td></tr>
        <tr><td><code>{{NUMBEROFEDITS}}</code></td><td>历史修订总数</td></tr>
    </tbody>
</table>
</div>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
