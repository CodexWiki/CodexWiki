<?php
$GLOBALS['pageTitle'] = '用户组';

$defs   = groupDefs();
$perms  = permDefs();
$me     = userGroup();
$myName = (string)($_SESSION['user'] ?? '');
$isSysop = can('maintain');

require CODEX_ROOT . '/Skins/default/header.php';
?>

<div class="mw-page-sub">
    <span>五个组写死在代码里</span>
    <span>·</span>
    <span>升权只能在服务器命令行完成</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('groups')) ?>">用户组</a>
    <a class="mw-page-tab" href="<?= h(linkTo('contributions')) ?>">用户贡献</a>
    <?php if (isLoggedIn()): ?>
    <a class="mw-page-tab" href="<?= h(linkTo('user')) ?>">我的账号</a>
    <?php endif; ?>
</div>

<div class="mw-notice">
    <div>
        <?php if ($myName === ''): ?>
            你现在是<strong>访客</strong>，只有阅读权限。<a href="<?= h(linkTo('register')) ?>">注册</a>后自动成为「用户」组。
        <?php else: ?>
            账号 <strong><?= h($myName) ?></strong> 当前属于 <strong><?= h(groupLabel($me)) ?></strong> 组。
            组别由服务器管理员用命令行指定，站点内没有自升入口。
        <?php endif; ?>
    </div>
</div>

<h2>权限矩阵</h2>

<div class="mw-table-wrap">
<table class="mw-table mw-table-matrix">
    <thead>
        <tr>
            <th style="width:26%">权限</th>
            <?php foreach ($defs as $key => $d): ?>
            <th style="width:14.8%"<?= $key === $me ? ' class="is-me"' : '' ?>>
                <?= h($d['label']) ?>
                <div class="mw-cell-note"><?= h($key) ?></div>
            </th>
            <?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($perms as $pk => $plabel): ?>
        <tr>
            <td><?= h($plabel) ?><div class="mw-cell-note"><?= h($pk) ?></div></td>
            <?php foreach ($defs as $key => $d): ?>
            <td<?= $key === $me ? ' class="is-me"' : '' ?>>
                <?php if (in_array($pk, $d['perms'], true)): ?>
                    <span class="mw-yes">有</span>
                <?php else: ?>
                    <span class="mw-no">无</span>
                <?php endif; ?>
            </td>
            <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>

<h2>组说明</h2>
<ul>
    <?php foreach ($defs as $key => $d): ?>
    <li>
        <strong><?= h($d['label']) ?></strong>
        <code><?= h($key) ?></code>
        —— <?= h($d['desc']) ?>
        <?php if ($key === 'sysop'): ?>
        （<strong>只能命令行授予</strong>）
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
</ul>

<h2>怎么获得管理员</h2>
<p>
    站点没有任何"申请管理员""提升权限"的按钮，注册后一律是「用户」组。管理员只能在服务器上执行命令：
    </p>

<pre class="mw-code"># 在站点根目录执行（<code>php</code> 用绝对路径更稳）
php tools/grant.php list                       # 查看所有账号与组
php tools/grant.php grant 陈默 sysop            # 把某个账号提到管理员
php tools/grant.php grant 陈默 editor           # 降为编辑者
php tools/grant.php revoke 陈默                 # 退回普通用户组
php tools/grant.php create 陈默 密码 sysop      # 直接建一个管理员账号
php tools/grant.php passwd 陈默 新密码          # 改密码</pre>

<p class="mw-cell-note">
    这些命令读写 <code>Data/Users/users.json</code> 里的 <code>group</code> 字段，
    站点运行期只读取该字段，没有任何接口能写入它。
</p>

<?php if ($isSysop): ?>
<h2>成员列表</h2>
<?php
$users = codexUsers(true);
uasort($users, function ($a, $b) { return ($a['created'] ?? 0) <=> ($b['created'] ?? 0); });
?>
<?php if (empty($users)): ?>
<p class="mw-cell-note">还没有任何账号。用上面的 <code>create</code> 命令建第一个。</p>
<?php else: ?>
<div class="mw-table-wrap">
<table class="mw-table">
    <thead>
        <tr>
            <th style="width:34%">账号</th>
            <th style="width:22%">用户组</th>
            <th style="width:24%">注册时间</th>
            <th style="width:20%">操作</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($users as $name => $u): ?>
        <?php $g = userGroup((string)$name); ?>
        <tr>
            <td><?= h((string)$name) ?></td>
            <td><?= h(groupLabel($g)) ?> <span class="mw-cell-note"><?= h($g) ?></span></td>
            <td><?= !empty($u['created']) ? h(date('Y-m-d H:i', (int)$u['created'])) : '—' ?></td>
            <td>
                <a href="<?= h(linkTo('contributions', ['user' => (string)$name])) ?>">贡献</a>
                ·
                <a href="<?= h(linkTo('user', ['name' => (string)$name])) ?>">用户页</a>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>
<p class="mw-cell-note">改组要离开网页，用 <code>php tools/grant.php grant 账号 组名</code>。</p>
<?php endif; ?>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
