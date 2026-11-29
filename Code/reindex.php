<?php
requirePerm('maintain');
global $driver;



if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit('会话已过期（CSRF 校验失败），请刷新页面后重试。');
    }
    if (!$driver->rebuildIndex()) {
        http_response_code(500);
        $indexError = '索引重建失败：请检查 Data/Index 可写权限与主密钥。';
    } else {
        header('Location: ' . linkTo('special'));
        exit;
    }
}

$GLOBALS['pageTitle'] = '重建索引';
require CODEX_ROOT . '/Skins/default/header.php';
?>
<div class="mw-page-title">重建索引</div>
<div class="mw-page-sub"><span>重建倒排索引，修复搜索结果缺失</span></div>
<div class="mw-notice mw-notice-warning">
    <div>这个操作会扫描全部词条并重写索引，词条多时会占用一些时间。确认后再执行。</div>
</div>
<?php if (!empty($indexError)): ?>
<div class="mw-notice mw-notice-warning"><div><?= h($indexError) ?></div></div>
<?php endif; ?>
<form method="post" action="<?= h(linkTo('reindex')) ?>" class="mw-form">
    <?= csrfField() ?>
    <div class="mw-btn-row">
        <button type="submit" class="mw-btn mw-btn-primary">开始重建</button>
        <a class="mw-btn" href="<?= h(linkTo('special')) ?>">取消</a>
    </div>
</form>
<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
