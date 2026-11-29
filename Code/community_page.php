<?php
global $cfg, $driver, $hooks;
require_once CODEX_ROOT . '/Code/community.php';
cwCommunityHandlePost();
$GLOBALS['pageTitle'] = t('community_title', '社区帖子');
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h(t('community_title', '社区帖子')) ?></div>
<div class="mw-page-sub"><span><?= h(t('community_subtitle', '支持楼中楼与点赞')) ?></span></div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('community')) ?>"><?= h(t('community_title', '社区帖子')) ?></a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= h(linkTo('special')) ?>"><?= h(t('special', '特殊页面')) ?></a>
</div>

<?= cwCommunityRender() ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
