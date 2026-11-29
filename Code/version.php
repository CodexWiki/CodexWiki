<?php
global $cfg, $driver;

$__isSysop = function_exists('userGroup') && userGroup() === 'sysop';
if (!$__isSysop) {
    http_response_code(403);
    $GLOBALS['pageTitle'] = t('perm_denied', '权限不足');
    require CODEX_ROOT . '/Skins/default/header.php';
    echo '<div class="mw-page-title">' . h(t('perm_denied', '权限不足')) . '</div>';
    echo '<div class="mw-notice mw-notice-warning"><div>这个页面会暴露服务器版本、密钥状态与备份清单，只对管理员开放。</div></div>';
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}


$__vt = t('version', '版本信息');
$GLOBALS['pageTitle'] = $__vt;

define('CW_CORE_VERSION', '1.0.0-beta.53');
define('CW_CORE_CHANNEL', 'Beta 测试版 · 2026-11-29');

$langCount = count(glob(CODEX_ROOT . '/Languages/packs/*.php') ?: []) + 1;

$dbVersion = null;
if (($cfg['driver'] ?? 'file') !== 'file') {
    try {
        $dbVersion = $driver->version ?? null;
        if ($dbVersion === null && method_exists($driver, 'pdo')) {
            $pdo = $driver->pdo();
            $dbVersion = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
        }
    } catch (Throwable $e) {
        $dbVersion = '（无法读取）';
    }
}

$extensions = class_exists('ExtensionRegistry') ? ExtensionRegistry::listExtensions() : [];
$extErrors  = class_exists('ExtensionRegistry') ? ExtensionRegistry::listErrors() : [];
$hookPoints = class_exists('HookManager') && isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager
    ? $GLOBALS['hooks']->listDetailed()
    : [];

$funcList = method_exists('ParserFunctions', 'listFunctions') ? ParserFunctions::listFunctions() : [];
$tagList  = method_exists('ParserFunctions', 'listTags') ? ParserFunctions::listTags() : [];

$pageCount = cwPageCount();
$histCount = cwRevisionCount();

$skin = $cfg['skin'] ?? 'default';
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h($__vt) ?></div>
<div class="mw-page-sub"><span>CodexWiki 引擎、运行环境与已装载扩展</span></div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= linkTo('version') ?>"><?= h($__vt) ?></a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('special') ?>"><?= h(t('special', '特殊页面')) ?></a>
</div>

<h2 style="font-size:17px;margin:10px 0 12px;">引擎</h2>
<table class="mw-table">
    <colgroup><col style="width:34%"><col style="width:66%"></colgroup>
    <tbody>
        <tr><td>引擎名称</td><td>CodexWiki</td></tr>
        <tr><td>引擎版本</td><td><?= h(CW_CORE_VERSION) ?>（<?= h(CW_CORE_CHANNEL) ?>）</td></tr>
        <tr><td>内核定位</td><td>词条优先的纯文件维基引擎，可切换 SQL 后端</td></tr>
        <tr><td>皮肤</td><td><?= h($skin) ?>（经典百科风格 · 单文件内联样式）</td></tr>
        <tr><td>词条数 / 历史版本</td><td><?= $pageCount ?> / <?= $histCount ?></td></tr>
        <tr><td>语言包</td><td><?= (int)$langCount ?> 套（含注册表）</td></tr>
        <tr><td>入口</td><td><code>/</code> 与查询式路由 <code>?r=…</code>（不暴露 index.php）</td></tr>
    </tbody>
</table>

<h2 style="font-size:17px;margin:20px 0 12px;">运行环境</h2>
<table class="mw-table">
    <colgroup><col style="width:34%"><col style="width:66%"></colgroup>
    <tbody>
        <tr><td>PHP 版本</td><td><?= h(PHP_VERSION) ?>（<?= h(PHP_SAPI) ?>）</td></tr>
        <tr><td>PHP 扩展</td><td><?= h(implode(' · ', array_filter([
            'zlib'     => extension_loaded('zlib') ? 'zlib' : '',
            'sqlite3'  => extension_loaded('sqlite3') ? 'sqlite3' : '',
            'pdo_mysql'=> extension_loaded('pdo_mysql') ? 'pdo_mysql' : '',
            'mbstring' => extension_loaded('mbstring') ? 'mbstring' : '',
            'json'     => extension_loaded('json') ? 'json' : '',
        ]))) ?></td></tr>
        <tr><td>存储驱动</td><td><?= h($cfg['driver'] ?? 'file') ?><?= $dbVersion ? '（服务端 ' . h($dbVersion) . '）' : '' ?></td></tr>
        <tr><td>时区</td><td><?= h(date_default_timezone_get()) ?></td></tr>
        <tr><td>站点地址</td><td><?= h($cfg['site_url'] ?? '（未设置）') ?></td></tr>
        <tr><td>服务器时间</td><td><?= h(date('Y-m-d H:i:s')) ?></td></tr>
    </tbody>
</table>

<h2 style="font-size:17px;margin:20px 0 12px;">已装载扩展（<?= count($extensions) ?>）</h2>
<?php if (!$extensions): ?>
    <p style="color:var(--text-subtle);font-size:13px;">当前没有装载任何扩展。把扩展放进扩展目录并登记清单即可注册。</p>
<?php else: ?>
<table class="mw-table">
    <colgroup>
        <col style="width:16%"><col style="width:10%"><col style="width:16%">
        <col style="width:10%"><col style="width:40%"><col style="width:8%">
    </colgroup>
    <thead>
        <tr>
            <th>扩展</th><th>版本</th><th>作者</th><th>类型</th><th>说明</th><th>钩子</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($extensions as $e): ?>
        <tr>
            <td><strong><?= h($e['name']) ?></strong><br>
                <small style="color:var(--text-subtle);"><?= h($e['file'] ?? '') ?></small></td>
            <td><?= h($e['version'] ?? '—') ?></td>
            <td><?= h($e['author'] ?? '—') ?></td>
            <td><?= h($e['type'] ?? 'general') ?></td>
            <td><?= h($e['description'] ?? '') ?>
                <?php if (!empty($e['functions']) || !empty($e['tags'])): ?>
                    <br><small style="color:var(--text-subtle);">
                    解析器函数 <?= (int)($e['functions'] ?? 0) ?> 个 · 标签 <?= (int)($e['tags'] ?? 0) ?> 个</small>
                <?php endif; ?>
            </td>
            <td><?= (int)($e['hooks'] ?? 0) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<?php if ($extErrors): ?>
<h2 style="font-size:17px;margin:20px 0 12px;">装载告警</h2>
<ul style="font-size:13px;color:#b42318;">
    <?php foreach ($extErrors as $err): ?>
        <li><?= h($err) ?></li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<h2 style="font-size:17px;margin:20px 0 12px;">钩子点与订阅</h2>
<?php if (!$hookPoints): ?>
    <p style="color:var(--text-subtle);font-size:13px;">当前没有钩子被订阅。</p>
<?php else: ?>
<table class="mw-table">
    <colgroup><col style="width:26%"><col style="width:12%"><col style="width:62%"></colgroup>
    <thead><tr><th>钩子点</th><th>订阅数</th><th>处理函数</th></tr></thead>
    <tbody>
    <?php foreach ($hookPoints as $point => $items): ?>
        <tr>
            <td><code><?= h($point) ?></code></td>
            <td><?= count((array)$items) ?></td>
            <td>
                <?php
                $names = [];
                foreach ((array)$items as $it) {
                    $names[] = is_array($it) ? ($it['handler'] ?? $it['id'] ?? '—') : (string)$it;
                }
                echo h(implode('，', $names));
                ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<?php if ($funcList || $tagList): ?>
<h2 style="font-size:17px;margin:20px 0 12px;">解析器函数与标签</h2>
<table class="mw-table">
    <colgroup><col style="width:30%"><col style="width:70%"></colgroup>
    <tbody>
        <tr><td>解析器函数</td><td><?= h(implode(' · ', array_keys((array)$funcList))) ?: '—' ?></td></tr>
        <tr><td>标签扩展</td><td><?= h(implode(' · ', array_keys((array)$tagList))) ?: '—' ?></td></tr>
    </tbody>
</table>
<?php endif; ?>

<p style="margin:18px 0 0;font-size:12.5px;color:var(--text-subtle);">
    扩展声明格式见 <a href="<?= h(linkTo('extguide')) ?>">扩展开发指南</a> 与
    首页 <a href="<?= h(linkTo('home')) ?>#sec-十、用法：扩展">「十、用法：扩展」</a> 一节。
</p>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
