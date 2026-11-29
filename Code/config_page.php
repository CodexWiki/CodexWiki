<?php
global $cfg;

requirePerm('maintain');
$GLOBALS['pageTitle'] = '站点配置';

$entries = [
    ['site_name',       '站点名称',        '顶部 logo 旁与浏览器标题里显示的名字'],
    ['site_url',        '站点地址',        '生成绝对链接用，留空则按请求推断'],
    ['site_slogan',     '站点标语',        '页头副标题'],
    ['default_lang',    '默认语言',        '新访客首次进入使用的语言代码'],
    ['default_skin',    '默认皮肤',        'Skin 目录下的皮肤名'],
    ['driver',          '存储驱动',        'file / sqlite / sql'],
    ['max_upload',      '上传上限',        '单文件字节数，默认 20971520（20MB）'],
    ['allow_ext',       '允许的扩展名',    '图片上传白名单'],
    ['darkmode_default','默认深色',        'true / false'],
    ['show_powered_by', '显示引擎标识',    '页脚 Powered by 徽标'],
];

$configIssues = $GLOBALS['cwConfigErrors'] ?? [];
$siteJson = CODEX_ROOT . '/Data/site.json';
$raw = is_file($siteJson) ? (string)file_get_contents($siteJson) : '';
$hasSiteJson = $raw !== '';

require CODEX_ROOT . '/Skins/default/header.php';
?>

<div class="mw-page-sub">
    <span>生效配置与文件校验</span>
    <span>·</span>
    <span><?= $hasSiteJson ? 'Data/site.json 存在' : 'Data/site.json 不存在，全部走默认值' ?></span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('config')) ?>">站点配置</a>
    <a class="mw-page-tab" href="<?= h(linkTo('settings')) ?>">参数设置</a>
    <a class="mw-page-tab" href="<?= h(linkTo('health')) ?>">系统状态</a>
</div>

<?php if ($configIssues): ?>
<h2 style="font-size:17px;margin:18px 0 10px;">配置文件问题</h2>
<div class="mw-table-wrap">
<table class="mw-table">
    <thead><tr><th style="width:16%">错误码</th><th style="width:30%">文件与行号</th><th>说明</th></tr></thead>
    <tbody>
    <?php foreach ($configIssues as $i): ?>
        <tr>
            <td><code><?= h($i['code']) ?></code></td>
            <td><code class="mw-break"><?= h($i['file']) ?></code><br><span class="mw-cell-note">第 <?= (int)$i['line'] ?> 行</span></td>
            <td><?= h($i['message']) ?><br><span class="mw-cell-note">建议：<?= h($i['fix']) ?></span></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php else: ?>
<div class="mw-notice" style="border-left-color:#14866d;"><div>配置文件语法正常。</div></div>
<?php endif; ?>

<h2 style="font-size:17px;margin:22px 0 10px;">当前生效的配置</h2>
<div class="mw-table-wrap">
<table class="mw-table">
    <thead><tr><th style="width:22%">配置键</th><th style="width:22%">名称</th><th>值</th></tr></thead>
    <tbody>
    <?php foreach ($entries as [$key, $label, $desc]): ?>
        <tr>
            <td><code><?= h($key) ?></code></td>
            <td><?= h($label) ?></td>
            <td>
                <?php $v = $cfg[$key] ?? null; ?>
                <code><?= h(is_array($v) ? implode(' / ', (array)$v) : (is_bool($v) ? ($v ? 'true' : 'false') : (string)$v)) ?></code>
                <p class="mw-cell-note"><?= h($desc) ?></p>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<h2 style="font-size:17px;margin:22px 0 10px;">Data/site.json</h2>
<div class="mw-page-sub" style="margin-bottom:8px;">
    <span>支持 // 与 # 注释、无引号键名、单引号字符串、末尾多余逗号</span>
</div>
<?php if ($hasSiteJson): ?>
<textarea class="mw-textarea" readonly rows="14" style="font-family:var(--mono,monospace);font-size:13px"><?= h($raw) ?></textarea>
<p class="mw-hint">这个页面只读。改配置请用服务器上的编辑器直接改 Data/site.json，保存后刷新即可生效。</p>
<?php else: ?>
<div class="mw-notice"><div>还没有 Data/site.json。新建这个文件即可覆盖 CodexWikiSettings.php 里的同名配置，例如：</div></div>
<pre class="mw-code">// 站点配置，改完刷新即生效
{
  site_name: 'CodexWiki',
  site_slogan: '自研 PHP Wiki 引擎',
  max_upload: 10485760,   // 10MB
  darkmode_default: false,
}</pre>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
