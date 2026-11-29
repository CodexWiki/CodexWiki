<?php
global $cfg;

$GLOBALS['pageTitle'] = t('special', '特殊页面');

$pageCount  = cwPageCount();
$imageCount = count(array_filter(glob(CODEX_ROOT . '/Data/Images/*') ?: [], 'is_file'));
$extCount   = class_exists('ExtensionRegistry') ? count(ExtensionRegistry::listExtensions()) : 0;

function specialRow(string $title, string $url, string $desc = '', string $meta = ''): string
{
    return '<li><a href="' . h($url) . '">' . h($title) . '</a></li>';
}
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h(t('special', '特殊页面')) ?></div>
<div class="mw-page-sub">
    <span><?= h(sprintf(t('special_count', '共 %d 项，点名称直接进入'), 49)) ?></span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= linkTo('special') ?>"><?= h(t('special', '特殊页面')) ?></a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('allpages') ?>"><?= h(t('allpages', '所有页面')) ?></a>
    <a class="mw-page-tab" href="<?= linkTo('version') ?>"><?= h(t('version_info', '版本信息')) ?></a>
</div>

<h2 style="font-size:17px;margin:6px 0 12px;"><?= h(t('special_group_pages', '页面')) ?></h2>
<ul class="mw-list mw-splist">
    <?= specialRow(t('allpages', '所有页面'), linkTo('allpages'), '按名称排列站内全部词条', $pageCount . ' 条') ?>
    <?= specialRow(t('recent', '近期变更'), linkTo('recent'), '按最后修改时间倒序列出词条') ?>
    <?= specialRow(t('random', '随机页面'), linkTo('random'), '随机跳转到任意一个词条') ?>
    <?= specialRow(t('entry_search', '词条搜索'), linkTo('search'), '关键词检索，支持 intitle: / insource: / -排除 语法') ?>
    <?= specialRow(t('category_index', '分类索引'), linkTo('category'), '按 [[Category:名称]] 汇总的词条分类') ?>
    <?= specialRow(t('page_info', '页面信息'), linkTo('info', ['page' => '首页']), '字数、修订次数、链入链出等实时统计') ?>
    <?= specialRow(t('links_here', '链入页面'), linkTo('links', ['page' => '首页']), '反查哪些词条链接到当前词条，并列出本页出链') ?>
    <?= specialRow(t('history', '修订历史'), linkTo('history', ['page' => '首页']), '版本记录、作者、编辑摘要，可回退到任一版本') ?>
    <?= specialRow(t('diff', '版本对比'), linkTo('diff', ['page' => '首页', 'from' => 1, 'to' => 2]), '行级 LCS 差异对比') ?>
    <?= specialRow(t('templates', '模板列表'), linkTo('templates'), '以「模板:」开头的可复用词条片段') ?>
</ul>

<h2 style="font-size:17px;margin:26px 0 12px;"><?= h(t('special_group_maintenance', '编辑与维护')) ?></h2>
<ul class="mw-list mw-splist">
    <?= specialRow(t('edit_entry', '编辑词条'), linkTo('editloading', ['page' => '首页']), '源码编辑，保存生成新修订（需登录）') ?>
    <?= specialRow(t('new_entry', '新建词条'), linkTo('editloading', ['page' => '新词条']), '用不存在的标题打开编辑页即新建（需登录）') ?>
    <?= specialRow(t('move_page', '移动页面'), linkTo('move', ['page' => '首页']), '重命名或移动词条，历史版本一并迁移（需登录）') ?>
    <?= specialRow(t('upload_file', '上传文件'), linkTo('upload'), '上传图片附件，单文件上限 20MB（需登录）') ?>
    <?= specialRow(t('file_list', '文件列表'), linkTo('files'), '查看已上传的全部文件与许可', $imageCount . ' 个文件') ?>
    <?= specialRow(t('reindex', '重建索引'), linkTo('reindex'), '重建倒排索引，修复搜索结果缺失（需维护权限，二次确认）') ?>
    <?= specialRow(t('protect_page', '保护页面'), linkTo('protect', ['page' => '首页']), '受保护词条只有设置者能编辑（需登录）') ?>
    <?= specialRow(t('namespaces', '命名空间'), linkTo('namespaces'), '帮助 / 模板 / 用户 / 文件 / 分类 前缀与子页面写法') ?>
    <?= specialRow(t('watchlist', '监视列表'), linkTo('watchlist'), '收藏关注的词条，看它们的最近修订（需登录）') ?>
    <?= specialRow(t('groups', '用户组'), linkTo('groups'), '四个组与权限矩阵，升权只能命令行完成') ?>
    <?= specialRow(t('contributions', '用户贡献'), linkTo('contributions'), '按账号汇总每个人的编辑记录') ?>
    <?= specialRow(t('logs', '操作日志'), linkTo('logs'), '上传、编辑、移动等操作审计记录') ?>
    <?= specialRow(t('recent_feed', '最近更改订阅'), linkTo('recent', ['feed' => 'rss']), 'RSS / Atom 两种订阅格式') ?>
</ul>

<h2 style="font-size:17px;margin:26px 0 12px;"><?= h(t('special_group_config', '列表与配置')) ?></h2>
<ul class="mw-list mw-splist">
    <?= specialRow(t('newpages', '新页面'), linkTo('newpages'), '按创建时间倒序列出最近的词条') ?>
    <?= specialRow(t('config', '站点配置'), linkTo('config'), '查看运行参数、密码模式与静态加密开关') ?>
</ul>

<h2 style="font-size:17px;margin:26px 0 12px;"><?= h(t('special_group_data', '数据与导出')) ?></h2>
<ul class="mw-list mw-splist">
    <?= specialRow(t('export', '导出词条'), linkTo('export'), '导出通用 Wiki XML，可迁移到其它 wiki') ?>
    <?= specialRow(t('import_entries', '导入词条'), linkTo('import'), '接受标准 Wiki 导出的 XML，已有同名不覆盖') ?>
    <?= specialRow(t('sitemap', '站点地图'), linkTo('sitemap'), 'sitemap.xml，供搜索引擎收录') ?>
    <?= specialRow(t('assets', '站点素材'), linkTo('assets'), '查看 logo、favicon、页脚徽章等服务器端资源') ?>
</ul>

<h2 style="font-size:17px;margin:26px 0 12px;"><?= h(t('special_group_system', '扩展与系统')) ?></h2>
<ul class="mw-list mw-splist">
    <?= specialRow(t('version', '版本信息'), linkTo('version'), '引擎版本、运行环境、扩展作者与来源', $extCount . ' 个扩展') ?>
    <?= specialRow(t('extguide', '扩展开发指南'), linkTo('extguide'), '从零写一个扩展：目录、清单、钩子、条件') ?>
    <?= specialRow(t('statistics', '站点统计'), linkTo('statistics'), '词条、修订、图片、账号、语言数量与最近变更') ?>
    <?= specialRow(t('health', '系统健康'), linkTo('health'), '备份与损坏自检，含每日备份结果') ?>
    <?= specialRow(t('settings', '参数设置'), linkTo('settings'), '外观、语言、内容宽度') ?>
    <?= specialRow(t('login', '登录'), linkTo('login'), '使用账号登录本站') ?>
    <?= specialRow(t('register', '注册账号'), linkTo('register'), '创建新的本地账号') ?>
</ul>

<div class="mw-page-foot">
    <span><?= h(t('special_footer', '这些页面由引擎直接生成，不依赖词条内容。')) ?></span>
</div>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
