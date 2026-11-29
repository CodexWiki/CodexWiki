<?php
global $cfg;

$GLOBALS['pageTitle'] = '模板列表';

$templates = [];
foreach (cwPageTitles() as $__t) {
    if (!str_starts_with($__t, '模板:')) { continue; }
    $title = $__t;
    $body  = $GLOBALS['driver']->readPage($__t);
    $templates[] = [
        'title' => $title,
        'name'  => mb_substr($title, 3, null, 'UTF-8'),
        'size'  => mb_strlen($body, 'UTF-8'),
        'mtime' => time(),
        'broken'=> false,
        'params'=> preg_match_all('/\{\{\{\w+\}\}\}/u', $body),
    ];
}
usort($templates, fn($a, $b) => strcmp($a['name'], $b['name']));
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">模板列表</div>
<div class="mw-page-sub">
    <span>可复用的词条片段</span>
    <span>·</span>
    <span><?= count($templates) ?> 个模板</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('templates')) ?>">模板列表</a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('special') ?>"><?= h(t('special', '特殊页面')) ?></a>
</div>

<div class="cw-box" style="margin:12px 0 18px;">
    <strong>怎么用：</strong>在任意词条里写 <code>{{模板:名称|参数1|参数2}}</code>，
    展开时模板正文中的 <code>{{{1}}}</code> 会被第一个参数替换，<code>{{{2}}}</code> 换第二个，依此类推。
    最多展开 3 层，循环引用会被截断。
</div>

<table class="mw-table">
    <colgroup><col style="width:26%"><col style="width:38%"><col style="width:16%"><col style="width:20%"></colgroup>
    <thead><tr><th>模板</th><th>调用写法</th><th>参数量</th><th>大小 / 修改时间</th></tr></thead>
    <tbody>
    <?php foreach ($templates as $t): ?>
        <tr>
            <td><a href="<?= h(linkTo('view', ['page' => $t['title']])) ?>"><?= h($t['title']) ?></a></td>
            <td><code>{{模板:<?= h($t['name']) ?><?= $t['params'] > 0 ? '|参数1' : '' ?>}}</code></td>
            <td><?= (int)$t['params'] ?></td>
            <td><?= $t['broken'] ? '<span style="color:#b42318;">文件损坏</span>' : $t['size'] . ' 字' ?>
                <br><span style="color:var(--text-subtle);font-size:12px;"><?= h(date('Y-m-d H:i', $t['mtime'])) ?></span></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$templates): ?>
        <tr><td colspan="4" style="text-align:center;color:var(--text-subtle);">
            还没有模板。新建一个标题以「模板:」开头的词条，它就会出现在这里。
        </td></tr>
    <?php endif; ?>
    </tbody>
</table>

<div class="mw-page-foot">
    <span>模板就是普通词条，只是标题前缀为「模板:」；删除该词条即删除模板。</span>
</div>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
