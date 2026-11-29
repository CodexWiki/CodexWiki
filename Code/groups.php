<?php
function groupDefs(): array
{
    return [
        'guest' => [
            'label' => '访客',
            'desc'  => '未登录，只能阅读',
            'perms' => ['read'],
        ],
        'user' => [
            'label' => '用户',
            'desc'  => '注册即得，可编辑、讨论、上传',
            'perms' => ['read', 'edit', 'talk', 'upload'],
        ],
        'editor' => [
            'label' => '编辑者',
            'desc'  => '可移动词条，适合长期维护者',
            'perms' => ['read', 'edit', 'talk', 'upload', 'move'],
        ],
        'auditor' => [
            'label' => '审核员',
            'desc'  => '处理举报、封禁账号与 IP，不参与内容编辑',
            'perms' => ['read', 'moderate'],
        ],
        'sysop' => [
            'label' => '管理员',
            'desc'  => '全部权限，只能由服务器端授予',
            'perms' => ['read', 'edit', 'delete', 'talk', 'upload', 'move', 'protect', 'maintain', 'debug', 'prefs', 'moderate'],
        ],
    ];
}

function permDefs(): array
{
    return [
        'read'     => '阅读词条与特殊页',
        'edit'     => '创建与编辑词条',
        'delete'   => '删除词条',
        'talk'     => '在讨论页发言',
        'upload'   => '上传图片文件',
        'move'     => '移动 / 重命名词条',
        'protect'  => '设置与解除词条保护',
        'maintain' => '重建索引、查看日志、跑备份检查',
        'debug'    => '查看接口文档、钩子与版本细节',
        'prefs'    => '修改站点参数设置',
        'moderate' => '审核举报、封禁账号与 IP',
    ];
}

function codexUsers(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $f = CODEX_ROOT . '/Data/Users/users.json';
        $cache = cwReadJson($f);
    }
    return $cache;
}

function cwUidValid(string $uid): bool
{
    return preg_match('/^[A-Za-z0-9]{1,16}$/D', $uid) === 1;
}

function cwUidOwner(array $users, string $uid): string
{
    if ($uid === '') { return ''; }
    foreach ($users as $name => $row) {
        if (is_array($row) && strcasecmp((string)($row['uid'] ?? ''), $uid) === 0) {
            return (string)$name;
        }
    }
    return '';
}

function cwUserUid(string $name): string
{
    if ($name === '') { return ''; }
    $u = codexUsers()[$name] ?? null;
    return is_array($u) ? (string)($u['uid'] ?? '') : '';
}

function cwUserByUid(string $uid): ?array
{
    if ($uid === '') { return null; }
    foreach (codexUsers() as $name => $row) {
        if (is_array($row) && strcasecmp((string)($row['uid'] ?? ''), $uid) === 0) {
            return ['name' => (string)$name] + $row;
        }
    }
    return null;
}

function cwNextUid(array $users): string
{
    for ($n = 1; $n <= 999999; $n++) {
        $candidate = (string)$n;
        if (cwUidOwner($users, $candidate) === '') { return $candidate; }
    }
    return substr(bin2hex(random_bytes(8)), 0, 16);
}

function cwUserProfileUrl(string $name = '', string $uid = ''): string
{
    if ($uid === '') { $uid = cwUserUid($name); }
    if ($uid !== '') { return linkTo('profile', ['uid' => $uid]); }
    return linkTo('profile', ['u' => $name]);
}

function cwUserLink(string $name, string $uid = ''): string
{
    if ($uid === '') { $uid = cwUserUid($name); }
    $display = $name;
    if ($uid !== '') {
        $row = cwUserByUid($uid);
        if ($row !== null) { $display = (string)$row['name']; }
    }
    if ($display === '') { $display = '未知用户'; }
    if ($uid === '') { return '<span class="cw-user-plain">' . h($display) . '</span>'; }
    $href = cwUserProfileUrl($display, $uid);
    return '<a class="cw-user-link" href="' . h($href) . '"><span class="cw-user-name">'
        . h($display) . '</span><span class="cw-uid">UID ' . h($uid) . '</span></a>';
}

function userGroup(?string $name = null): string
{
    $name = $name ?? (string)($_SESSION['user'] ?? '');
    if ($name === '') return 'guest';

    $users = codexUsers();
    if (!isset($users[$name])) return 'guest';

    $g = (string)($users[$name]['group'] ?? 'user');
    return isset(groupDefs()[$g]) ? $g : 'user';
}

function groupLabel(string $group): string
{
    $label = groupDefs()[$group]['label'] ?? $group;
    if (function_exists('cwModText')) {
        $en = ['guest' => 'Guest', 'user' => 'User', 'editor' => 'Editor', 'auditor' => 'Auditor', 'sysop' => 'Administrator'];
        return cwModText('group_' . $group, $label, $en[$group] ?? $label);
    }
    return function_exists('t') ? t('group_' . $group, $label) : $label;
}

function can(string $perm, ?string $name = null): bool
{
    $defs = groupDefs();
    $g = userGroup($name);
    if (!in_array($perm, $defs[$g]['perms'] ?? [], true)) { return false; }
    $writePerms = ['edit', 'delete', 'upload', 'move', 'protect', 'talk', 'import', 'reindex', 'maintain', 'moderate'];
    if (in_array($perm, $writePerms, true)
        && function_exists('cwModAccountBan')
        && cwModAccountBan((string)($name ?? ($_SESSION['user'] ?? ''))) !== null) {
        return false;
    }
    return true;
}

function requirePerm(string $perm): void
{
    if (!isLoggedIn()) {
        requireLogin();
    }
    if (can($perm)) {
        return;
    }

    http_response_code(403);
    $need = permDefs()[$perm] ?? $perm;
    $me   = groupLabel(userGroup());
    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->run('PermissionDenied', [$perm, (string)($_SESSION['user'] ?? ''), userGroup()]);
    }

    $GLOBALS['pageTitle'] = t('perm_denied', '权限不足');
    require CODEX_ROOT . '/Skins/default/header.php';
    ?>
    <div class="mw-page-title"><?= h(t('perm_denied', '权限不足')) ?></div>
    <div class="mw-page-sub"><span>当前账号：<?= h((string)$_SESSION['user']) ?> · 用户组：<?= h($me) ?></span></div>

    <div class="mw-notice" style="border-left-color:#c0392b">
        <div>
            这个操作需要「<strong><?= h($need) ?></strong>」权限，当前组「<?= h($me) ?>」没有。
        </div>
    </div>

    <p>
        用户组不能在站点界面自行修改。要调整权限，得在服务器上以命令行执行：
    </p>
    <pre class="mw-code">php tools/grant.php grant <?= h((string)$_SESSION['user']) ?> <span style="opacity:.6">sysop|editor|user</span></pre>

    <p><a href="<?= h(linkTo('groups')) ?>">查看全部用户组与权限矩阵</a> · <a href="<?= h(linkTo('view', ['page' => '首页'])) ?>">回到首页</a></p>
    <?php
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}
