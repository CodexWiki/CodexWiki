<?php
global $cfg;

$GLOBALS['pageTitle'] = '站点素材';

$defs  = brandSlotDefs();
$roots = brandRoots();
$overrideExists = is_dir($roots['resources']);
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">站点素材</div>
<div class="mw-page-sub"><span>站点标识资源 · 仅服务器端可更换</span></div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= linkTo('assets') ?>">站点素材</a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('version') ?>">版本信息</a>
    <a class="mw-page-tab" href="<?= linkTo('special') ?>"><?= h(t('special', '特殊页面')) ?></a>
</div>

<div class="cw-box" style="margin:12px 0 18px;">
    <strong>没有上传入口。</strong>
    这里不提供任何网页上传按钮——素材属于站点自身标识，只能由服务器管理员通过文件系统放入。
    站内用户（包括已登录账号）无法通过网页替换，因此不存在“被人改掉 logo”的路径。
</div>

<h2 style="font-size:17px;margin:6px 0 12px;">当前生效的素材</h2>
<table class="mw-table">
    <colgroup>
        <col style="width:10%"><col style="width:14%"><col style="width:28%">
        <col style="width:12%"><col style="width:12%"><col style="width:16%"><col style="width:18%">
    </colgroup>
    <thead>
        <tr><th>预览</th><th>槽位</th><th>用途</th><th>当前文件</th><th>来源</th><th>大小 / 修改时间</th><th>建议尺寸</th></tr>
    </thead>
    <tbody>
    <?php foreach ($defs as $slot => $def): ?>
        <?php $f = brandFile($slot); ?>
        <tr>
            <td>
                <?php if ($f): ?>
                    <img src="<?= h($f['url']) ?>?v=<?= (int)$f['mtime'] ?>"
                         alt="<?= h($def[0]) ?>" loading="lazy" decoding="async"
                         style="max-width:64px;max-height:36px;display:block;">
                <?php else: ?>
                    <span style="color:var(--text-subtle);font-size:12px;">未放置</span>
                <?php endif; ?>
            </td>
            <td><strong><?= h($def[0]) ?></strong><br><code style="font-size:11.5px;"><?= h($slot) ?></code></td>
            <td style="font-size:12.5px;"><?= h($def[1]) ?></td>
            <td style="font-size:12px;">
                <?php if ($f): ?>
                    <code><?= h($f['file']) ?></code>
                <?php else: ?>
                    <span style="color:var(--text-subtle);">—</span>
                <?php endif; ?>
            </td>
            <td>
                <?php if ($f && $f['custom']): ?>
                    <span style="color:#0a7d32;font-weight:600;">服务器覆盖</span>
                <?php elseif ($f): ?>
                    <span style="color:var(--text-subtle);">随包默认</span>
                <?php else: ?>
                    <span style="color:var(--text-subtle);">使用内置绘制</span>
                <?php endif; ?>
            </td>
            <td style="font-size:12px;">
                <?php if ($f): ?>
                    <?= number_format($f['size'] / 1024, 1) ?> KB<br>
                    <span style="color:var(--text-subtle);"><?= h(date('Y-m-d H:i', $f['mtime'])) ?></span>
                <?php else: ?>
                    <span style="color:var(--text-subtle);">—</span>
                <?php endif; ?>
            </td>
            <td style="font-size:12px;"><?= h($def[2]) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<h2 style="font-size:17px;margin:22px 0 12px;">怎么更换</h2>

<p style="font-size:13.5px;line-height:1.8;">
所有品牌素材只从 <strong>resources 目录</strong>读取，没有第二处。
把文件丢进覆盖目录就算换掉，不需要改代码、也不需要重启，下一次刷新立即生效
（URL 里带 <code>?v=修改时间</code>，浏览器不会拿旧缓存）。
</p>

<table class="mw-table">
    <colgroup><col style="width:26%"><col style="width:74%"></colgroup>
    <tbody>
        <tr><td>资源目录（放这里生效）</td>
            <td><code>resources/</code>
                <?php if ($overrideExists): ?>
                    <span style="color:#0a7d32;">（目录已就绪）</span>
                <?php else: ?>
                    <span style="color:#b42318;">（目录尚未创建，先 mkdir -p 建出来）</span>
                <?php endif; ?>
            </td></tr>
        <tr><td>文件命名</td>
            <td><code>槽位名.svg</code> 或 <code>槽位名.png</code>（也支持 <code>.webp</code>），例如 <code>logo.svg</code>、<code>a3.png</code></td></tr>
        <tr><td>支持的格式</td><td>SVG（矢量，推荐）、PNG、WebP</td></tr>
        <tr><td>六个槽位</td>
            <td><?php
                $names = [];
                foreach ($defs as $slot => $def) { $names[] = '<code>' . h($slot) . '</code>'; }
                echo implode(' · ', $names);
            ?></td></tr>
    </tbody>
</table>

<h3 style="font-size:14px;margin:18px 0 8px;">服务器上操作（示例，以下路径都相对站点根目录）</h3>
<pre class="cw-code" style="font-size:12.5px;line-height:1.7;"># 1. 建资源目录（只需一次）
mkdir -p resources

# 2. 放入新图标（SVG 或 PNG 均可，文件名必须叫 logo.svg / logo.png）
cp your-logo.svg   resources/logo.svg

# 3. 换页脚徽章
cp badge.svg       resources/a3.svg

# 4. 用一张图替换整条页脚版权文字（可选项）
cp footer-text.svg resources/footer-text.svg

# 5. 刷新页面即可，无需重启 PHP</pre>

<h3 style="font-size:14px;margin:18px 0 8px;">恢复默认</h3>
<p style="font-size:13.5px;line-height:1.8;">
删除 resources 目录里的对应文件即可，页面会自动回落到随包默认素材或内置绘制。
</p>

<h3 style="font-size:14px;margin:18px 0 8px;">为什么不做成网页上传</h3>
<p style="font-size:13.5px;line-height:1.8;">
logo、favicon、页脚版权这类东西属于站点身份，一旦给了网页入口，任何拿到账号的人都能替换，
进而用于钓鱼（把 logo 换成别家的、把页脚版权换成伪造声明）。所以这六个槽位只认文件系统，
职责边界是：<strong>网页端只读，服务器端可写</strong>。
</p>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
