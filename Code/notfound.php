<?php
$GLOBALS['hooks']->run('PageNotFound', [(string)($_GET['page'] ?? '')]);
http_response_code(404);
codexLog('Serverlogs', '页面不存在', (string)($_GET['r'] ?? '') . ' · ' . (string)($_GET['page'] ?? ''));
$GLOBALS['pageTitle'] = t('page_missing', '页面不存在');
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h(t('page_missing', '页面不存在')) ?></div>
<div class="mw-page-sub"><span>404</span></div>

<div class="mw-notice">
    <div>你访问的地址在 CodexWiki 中不存在，可能链接已失效或输入有误。</div>
</div>

<h2 style="font-size:17px;margin:18px 0 12px;">可以试试这些入口</h2>
<ul class="mw-list">
    <li><a href="<?= linkTo('home') ?>">返回首页</a></li>
    <li><a href="<?= linkTo('allpages') ?>">所有页面列表</a></li>
    <li><a href="<?= linkTo('search') ?>">搜索词条</a></li>
    <li><a href="<?= linkTo('special') ?>"><?= h(t('special', '特殊页面')) ?></a></li>
</ul>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
