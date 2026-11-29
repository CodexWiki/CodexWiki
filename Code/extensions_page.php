<?php
declare(strict_types=1);

global $cfg;

if (!isLoggedIn()) { requireLogin(); }
$isAdmin = userGroup() === 'sysop';
if (!$isAdmin) {
    http_response_code(403);
    $GLOBALS['pageTitle'] = t('perm_denied', '权限不足');
    require CODEX_ROOT . '/Skins/default/header.php';
    echo '<div class="mw-page-title">' . h(t('perm_denied', '权限不足')) . '</div>';
    echo '<div class="mw-notice mw-notice-warning"><div>扩展管理只对管理员开放。</div></div>';
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}


function cwExtMeta(string $dir): array
{
    $name = basename($dir);
    $meta = ['name' => $name, 'version' => '—', 'description' => '', 'hooks' => 0, 'parserFunctions' => 0, 'tags' => 0, 'engine' => false];
    $json = $dir . '/extension.json';
    if (is_file($json)) {
        $d = json_decode((string)@file_get_contents($json), true);
        if (is_array($d)) {
            $manifestName = trim((string)($d['name'] ?? ''));
            if ($manifestName !== '') { $meta['name'] = $manifestName; }
            $meta['version'] = (string)($d['version'] ?? '—');
            $meta['description'] = (string)($d['description'] ?? '');
            $meta['hooks'] = is_array($d['hooks'] ?? null) ? count($d['hooks']) : 0;
            $meta['parserFunctions'] = is_array($d['parserFunctions'] ?? null) ? count($d['parserFunctions']) : 0;
            $meta['tags'] = is_array($d['tags'] ?? null) ? count($d['tags']) : 0;
            $meta['engine'] = (($d['engine'] ?? '') === 'codexwiki');
        }
    }
    return $meta;
}

$builtinDirs = array_values(array_filter(glob(CODEX_ROOT . '/Code/Builtin/*', GLOB_ONLYDIR) ?: [], fn($d) => basename($d)[0] !== '_'));
$coreDirs = [];
foreach ($builtinDirs as $d) {
    $m = cwExtMeta($d);
    if (!$m['engine']) { $coreDirs[] = $d; }
}
$rootExtDir = CODEX_ROOT . '/Extensions';
if (is_file($rootExtDir . '/extension.json')) { $coreDirs[] = $rootExtDir; }

$engineMsg = '';
$engList = class_exists('ExtensionEngine') ? ExtensionEngine::listExtensions() : [];
$engErr  = class_exists('ExtensionEngine') ? ExtensionEngine::errors() : [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !empty($_POST['engine_save']) && class_exists('ExtensionEngine')) {
    if (!csrfCheck()) { http_response_code(403); exit('无效的请求令牌'); }
    foreach ($engList as $e) {
        $n = (string)($e['name'] ?? '');
        if ($n !== '') { ExtensionEngine::setEnabled($n, !empty($_POST['eng_' . $n])); }
    }
    $engineMsg = '引擎扩展启停已保存，刷新后生效。';
    $engList = ExtensionEngine::listExtensions();
}

$GLOBALS['pageTitle'] = '扩展管理';
require CODEX_ROOT . '/Skins/default/header.php';
?>
<div class="mw-page-title">扩展管理</div>
<div class="mw-page-sub"><span>业务扩展来自 <code>Code/Builtin</code> 和根目录 <code>Extensions</code>；两份清单都参与装载。</span></div>

<?php $regErrs = class_exists('ExtensionRegistry') ? ExtensionRegistry::listErrors() : []; ?>
<?php if ($engineMsg): ?>
<div class="mw-notice"><div><?= h($engineMsg) ?></div></div>
<?php endif; ?>
<?php if ($regErrs): ?>
<div class="mw-notice mw-notice-warning"><div><strong>扩展装载告警</strong><ul>
<?php foreach ($regErrs as $e): ?><li><?= h((string)$e) ?></li><?php endforeach; ?>
</ul></div></div>
<?php endif; ?>

<h2 class="mw-h2">内置业务扩展（Code/Builtin + Extensions，常开，<?= count($coreDirs) ?> 个）</h2>
<table class="mw-table">
    <colgroup><col style="width:26%"><col style="width:16%"><col style="width:32%"><col style="width:26%"></colgroup>
    <tbody>
    <?php foreach ($coreDirs as $d): $m = cwExtMeta($d); ?>
        <tr>
            <td style="white-space:nowrap"><strong><?= h($m['name']) ?></strong></td>
            <td style="white-space:nowrap"><?= h($m['version']) ?></td>
            <td><?= h(mb_substr($m['description'], 0, 90, 'UTF-8')) ?></td>
            <td><?= (int)$m['hooks'] ?> 钩子 / <?= (int)$m['tags'] ?> 标签</td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<h2 class="mw-h2">引擎扩展（<?= count($engList) ?> 个）</h2>
<?php if (!$engList): ?>
<div class="mw-notice"><div>还没有引擎扩展。清单放在 <code>Code/Builtin/&lt;Name&gt;/extension.json</code>。</div></div>
<?php else: ?>
<table class="mw-table">
    <colgroup><col style="width:18%"><col style="width:9%"><col style="width:9%"><col style="width:64%"></colgroup>
    <tbody>
    <?php foreach ($engList as $e): ?>
        <tr>
            <td><strong><?= h($e['name']) ?></strong></td>
            <td><?= h($e['version']) ?></td>
            <td><code><?= h($e['format']) ?></code></td>
            <td><?= h(mb_substr($e['description'], 0, 110, 'UTF-8')) ?><?= !empty($e['disabled']) ? '（已停用）' : '' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<form method="post" action="<?= h(linkTo('extensions')) ?>">
    <?= csrfField() ?>
    <input type="hidden" name="engine_save" value="1">
    <table class="mw-table">
        <colgroup><col style="width:8%"><col style="width:22%"><col style="width:70%"></colgroup>
        <tbody>
        <?php foreach ($engList as $e): $n = (string)$e['name']; $on = empty($e['disabled']); ?>
            <tr>
                <td><input type="checkbox" name="eng_<?= h($n) ?>" <?= $on ? 'checked' : '' ?>></td>
                <td><strong><?= h($n) ?></strong></td>
                <td><?= h(mb_substr((string)$e['description'], 0, 110, 'UTF-8')) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p><button type="submit" class="mw-btn">保存引擎扩展启停</button></p>
</form>
<?php endif; ?>
<?php if ($engErr): ?>
<div class="mw-notice mw-notice-warning"><div><strong>引擎装载告警</strong><ul>
<?php foreach ($engErr as $e): ?><li><?= h((string)$e) ?></li><?php endforeach; ?>
</ul></div></div>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
