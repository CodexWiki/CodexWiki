<?php
global $cfg, $lang;

$route = $_GET['r'] ?? 'home';
$cp    = $_GET['page'] ?? '首页';

$cwReadOnly = false;
if (function_exists('cwModIpBans')) {
    $cwReadOnly = (bool)cwModIpBans(function_exists('cwClientIp') ? cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? ''));
}
if (!$cwReadOnly && isLoggedIn() && function_exists('cwModAccountBan') && function_exists('currentUser')) {
    $cwReadOnly = (bool)cwModAccountBan((string)currentUser());
}

$toolLink = function (string $r, array $p = [], string $label = '') use ($route) {
    $cls = ' class="is-active"';
    $active = $r === $route ? $cls : '';
    $url = '?' . http_build_query(array_merge(['r' => $r], $p));
    return '<li><a href="' . h($url) . '"' . $active . '>' . h($label) . '</a></li>';
};
?>
<aside class="mw-rightbar" aria-label="<?= h(t('toolbar_panel', '工具面板')) ?>">

    <section class="mw-panel">
        <div class="mw-panel-head">
            <h3 class="mw-panel-title"><?= h($lang['tools'] ?? '工具') ?></h3>
            <?php if (($GLOBALS['cwView'] ?? 'auto') !== 'mobile'): ?>
            <button type="button" class="mw-bar-hide" onclick="setBarHidden(true)"
                    title="<?= h(t('toolbar_hide_title', '隐藏工具栏，隐藏后右上角出现三条横线按钮')) ?>"><?= h(t('toolbar_hide', '隐藏')) ?></button>
            <?php endif; ?>
        </div>
        <ul class="mw-panel-list">
            <?php if (in_array($route, ['home', 'view', 'edit', 'history'], true)): ?>
                <?php if (isLoggedIn() && can('edit') && !$cwReadOnly): ?>
                    <?= $toolLink('editloading', ['page' => $cp], ($lang['edit_page'] ?? '编辑此页')) ?>
                <?php endif; ?>
                <?= $toolLink('history', ['page' => $cp], ($lang['page_history'] ?? '修订历史')) ?>
                <?= $toolLink('links', ['page' => $cp], ($lang['what_links_here'] ?? '链入页面')) ?>
                <?php if (isLoggedIn() && can('protect') && !$cwReadOnly): ?>
                <?= $toolLink('protect', ['page' => $cp], t('toolbar_protect', '保护')) ?>
                <?php endif; ?>
            <?php else: ?>
                <li><span class="mw-panel-current"><?= h(t('toolbar_current', 'Current')) ?><?= h(t('toolbar_colon', ':')) ?><?= h(($GLOBALS['specialDisplay'] ?? '') !== '' ? $GLOBALS['specialDisplay'] : ($GLOBALS['pageTitle'] ?? ($lang['special'] ?? '特殊页面'))) ?></span></li>
            <?php endif; ?>
            <?php if (isLoggedIn() && can('upload') && !$cwReadOnly): ?>
                <?= $toolLink('upload', [], ($lang['upload'] ?? '上传文件')) ?>
            <?php endif; ?>
            <?php
            $cwPdfParams = ['page' => $cp];
            if (!empty($_GET['post'])) { $cwPdfParams['post'] = (string)$_GET['post']; }
            ?>
            <?= $toolLink('pdf', $cwPdfParams, t('toolbar_pdf', 'PDF')) ?>
            <?= $toolLink('community', [], t('community_title', '社区帖子')) ?>
            <?= $toolLink('recent', [], ($lang['recent'] ?? '近期变更')) ?>
            <?= $toolLink('allpages', [], ($lang['allpages'] ?? '所有页面')) ?>
            <li><a href="<?= h('?r=top') ?>"<?= $route === 'top' ? ' class="is-active"' : '' ?>><img class="cw-metric-icon" src="resources/metrics/top.svg" alt=""><?= h(t('toolbar_top', 'Top 榜')) ?></a></li>
            <?= $toolLink('special', [], ($lang['special'] ?? '特殊页面')) ?>
        </ul>
    </section>

    <section class="mw-panel">
        <h3 class="mw-panel-title"><?= h($lang['appearance'] ?? '外观') ?></h3>
        <div class="mw-panel-row">
            <button type="button" class="mw-chip" onclick="setTheme('light')"><?= h(t('theme_light', '浅色')) ?></button>
            <button type="button" class="mw-chip" onclick="setTheme('dark')"><?= h(t('theme_dark', '深色')) ?></button>
        </div>
        <div class="mw-panel-row">
            <button type="button" class="mw-chip" onclick="setWidth('narrow')"><?= h(t('width_narrow', '窄')) ?></button>
            <button type="button" class="mw-chip" onclick="setWidth('standard')"><?= h(t('width_standard', '标准')) ?></button>
            <button type="button" class="mw-chip" onclick="setWidth('wide')"><?= h(t('width_wide', '宽')) ?></button>
        </div>
        <div class="mw-panel-row">
            <button type="button" class="mw-chip" onclick="setFont(-1)">A-</button>
            <button type="button" class="mw-chip" onclick="setFont(1)">A+</button>
        </div>
        <ul class="mw-panel-list">
            <li><a href="<?= h(linkTo('settings')) ?>"><?= h($lang['settings'] ?? '参数设置') ?></a></li>
        </ul>
    </section>

    <section class="mw-panel">
        <h3 class="mw-panel-title"><?= h($lang['pageinfo'] ?? '页面信息') ?></h3>
        <ul class="mw-panel-list">
            <?php if (!empty($page) && ($_GET['r'] ?? '') !== 'info'): ?>
            <li><a href="<?= h(linkTo('info', ['page' => $page])) ?>"><?= h(t('pageinfo', '页面信息')) ?></a></li>
            <?php endif; ?>
            <?php if (userGroup() === 'sysop'): ?>
            <?php endif; ?>
            <li><a href="<?= h(linkTo('random')) ?>"><?= h($lang['random'] ?? '随机页面') ?></a></li>
            <li><a href="<?= h(linkTo('export')) ?>"><?= h(t('export', '导出词条')) ?></a></li>
            <li><a href="<?= h(linkTo('recent', ['feed' => 'rss'])) ?>"><?= h(t('rss', 'RSS 订阅')) ?></a></li>
        </ul>
    </section>


</aside>
