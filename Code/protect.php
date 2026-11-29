<?php
global $cfg, $page, $hooks;

$GLOBALS['pageTitle'] = '保护:' . $page;
requirePerm('protect');

$protDir  = CODEX_ROOT . '/Data/Protection';
if (!is_dir($protDir)) { @mkdir($protDir, 0755, true); }
$protFile = $protDir . '/' . rawurlencode($page) . '.json';

function protectState(string $file): array
{
    if (!is_file($file)) { return ['level' => 'none']; }
    $d = json_decode((string)@file_get_contents($file), true);
    return is_array($d) ? $d : ['level' => 'none'];
}

$messages = [];
$state = protectState($protFile);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit('会话已过期（CSRF 校验失败），请刷新页面后重试。');
    }
    $action = $_POST['action'] ?? '';
    $reason = trim((string)($_POST['reason'] ?? ''));
    $user   = (string)($_SESSION['user'] ?? '');

    if ($action === 'protect') {

        if ($hooks->run('BeforeProtect', [$page, 'edit', $user]) === false) {
            $messages[] = ['type' => 'error', 'text' => '保护操作被扩展拦截。'];
            $action = '';
        }

        elseif (($state['level'] ?? 'none') === 'edit' && (string)($state['user'] ?? '') !== $user) {
            $messages[] = ['type' => 'error', 'text' => '该词条已被 ' . h((string)$state['user']) . ' 保护，只有其本人可以修改保护状态。'];
        } else {
            $ok = cwSaveJson($protFile, [
                'level'  => 'edit',
                'user'   => $user,
                'time'   => date('Y-m-d H:i:s'),
                'reason' => $reason,
            ]);
            if ($ok) {
                codexLog('wordlogs', '保护词条', $page . ($reason !== '' ? ' · ' . $reason : ''));
                header('Location: ' . linkTo('protect', ['page' => $page]) . '&done=1');
                exit;
            }
            $messages[] = ['type' => 'error', 'text' => '写入保护规则失败，请联系管理员检查目录权限。'];
        }
    } elseif ($action === 'unprotect') {
        if (($state['level'] ?? 'none') !== 'edit') {
            $messages[] = ['type' => 'error', 'text' => '该词条当前没有保护。'];
        } elseif ((string)($state['user'] ?? '') !== $user) {
            $messages[] = ['type' => 'error', 'text' => '只有设置保护的人可以解除保护。'];
        } else {
            @unlink($protFile);
            codexLog('wordlogs', '解除保护', $page);
            header('Location: ' . linkTo('protect', ['page' => $page]) . '&done=1');
            exit;
        }
    }
    $state = protectState($protFile);
}

$isProtected = ($state['level'] ?? 'none') === 'edit';
$owner = (string)($state['user'] ?? '');
$pageExists = cwPageExists($page);
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">保护:<?= h($page) ?></div>
<div class="mw-page-sub">
    <span>词条保护设置</span>
    <span>·</span>
    <span><?= $isProtected ? '已保护，只有 ' . h($owner) . ' 可编辑' : '未保护，已登录用户都可编辑' ?></span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab" href="<?= h(linkTo('view', ['page' => $page])) ?>">词条</a>
    <a class="mw-page-tab" href="<?= h(linkTo('editloading', ['page' => $page])) ?>">编辑</a>
    <a class="mw-page-tab" href="<?= h(linkTo('history', ['page' => $page])) ?>">历史</a>
    <a class="mw-page-tab is-active" href="<?= h(linkTo('protect', ['page' => $page])) ?>">保护</a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('special') ?>"><?= h(t('special', '特殊页面')) ?></a>
</div>

<?php foreach ($messages as $m): ?>
<div class="mw-notice mw-notice-<?= $m['type'] === 'error' ? 'error' : 'ok' ?>"><div><?= h($m['text']) ?></div></div>
<?php endforeach; ?>
<?php if (isset($_GET['done'])): ?>
<div class="mw-notice mw-notice-ok"><div>保护状态已更新。</div></div>
<?php endif; ?>

<h2 style="font-size:16px;margin:12px 0 10px;">当前状态</h2>
<table class="mw-table">
    <colgroup><col style="width:26%"><col style="width:74%"></colgroup>
    <tbody>
        <tr><td>词条</td><td><?= h($page) ?><?= $pageExists ? '' : '（词条尚不存在）' ?></td></tr>
        <tr><td>保护级别</td><td><?= $isProtected ? '<strong style="color:#b42318;">已保护（edit）</strong>' : '未保护' ?></td></tr>
        <?php if ($isProtected): ?>
        <tr><td>设置者</td><td><?= h($owner) ?></td></tr>
        <tr><td>设置时间</td><td><?= h((string)($state['time'] ?? '—')) ?></td></tr>
        <tr><td>原因</td><td><?= h((string)($state['reason'] ?? '—')) ?></td></tr>
        <?php endif; ?>
    </tbody>
</table>

<h2 style="font-size:16px;margin:20px 0 10px;"><?= $isProtected ? '解除保护' : '开启保护' ?></h2>
<form method="post">
    <?= csrfField() ?>
    <?php if ($isProtected): ?>
        <input type="hidden" name="action" value="unprotect">
        <p style="font-size:13.5px;line-height:1.8;">
            解除后，所有已登录用户都可以编辑这个词条。
            <?php if ($owner !== ($_SESSION['user'] ?? '')): ?>
                <br><span style="color:#b42318;">当前登录账号不是保护者，无法解除。</span>
            <?php endif; ?>
        </p>
        <button type="submit" class="mw-btn" <?= $owner !== ($_SESSION['user'] ?? '') ? 'disabled' : '' ?>>解除保护</button>
    <?php else: ?>
        <input type="hidden" name="action" value="protect">
        <div style="margin:6px 0;">
            <label for="reason" style="font-size:13px;">保护原因（可选）</label>
            <input class="mw-input" id="reason" name="reason" type="text" placeholder="例如：定稿词条，防止误改" style="max-width:520px;">
        </div>
        <p style="font-size:13px;color:var(--text-subtle);line-height:1.8;">
            保护后，除你之外的账号打开「编辑」会被拦截为只读；你没有删除该词条，只是限制了写入。
        </p>
        <button type="submit" class="mw-btn mw-btn-primary">开启保护</button>
    <?php endif; ?>
</form>

<div class="mw-page-foot">
    <span>保护状态已写入站点保护规则；解除保护请在本页操作。</span>
</div>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
