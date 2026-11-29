<?php
global $cfg, $driver, $page;

requirePerm('move');
$GLOBALS['pageTitle'] = '移动页面 - ' . $page;

$loggedIn = !empty($_SESSION['user']);
$notice = '';
$error  = '';

if (!$loggedIn) {
    $notice = '移动页面需要登录后使用。';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit('会话已过期（CSRF 校验失败），请刷新页面后重试。');
    }
    $newTitle = trim((string)($_POST['new_title'] ?? ''));
    $reason   = trim((string)($_POST['reason'] ?? ''));

    if ($newTitle === '') {
        $error = '新词条名不能为空。';
    } elseif (preg_match('/[\/\\\\:*?"<>|#]/u', $newTitle) || mb_strlen($newTitle) > 100) {
        $error = '新词条名不能包含 / \\ : * ? " < > | # 等字符，且长度不超过 100 字。';
    } elseif ($newTitle === $page) {
        $error = '新旧名称相同，无需移动。';
    } elseif (!canEditTitle($page)) {
        
        
        $error = '源词条处于保护状态，你的账号没有移动它的权限。';
    } elseif (!canEditTitle($newTitle)) {
        $error = '目标词条名处于保护状态，不能把页面移进去。';
    } elseif ($driver->readPage($newTitle) !== '') {
        $error = '目标词条「' . $newTitle . '」已存在，请换一个名称。';
    } else {
        $body = $driver->readPage($page);
        if ($body === '') {
            $error = '源词条不存在，无法移动。';
        } else {
            if (isset($GLOBALS['hooks'])) { $GLOBALS['hooks']->run('BeforeMove', [$page, &$newTitle]); }

            
            
            
            $__lock = cwLock('move:' . $page, 8000);
            if ($__lock === null) { $error = '该词条正在被其他请求修改，请稍候重试。'; }
            $__moved = $__lock !== null && $driver->savePage($newTitle, $body, (string)($_SESSION['user'] ?? '匿名'));
            if ($__lock !== null) { cwUnlock($__lock); }
            if (!$__moved) {
                $error = '写入新词条失败：' . (string)($GLOBALS['cwSaveError'] ?? '磁盘或加密问题')
                       . '。原词条未改动。';
            } else {
            cwRunHook('TitleMoveComplete', ['old' => $page, 'new' => $newTitle, 'user' => (string)($_SESSION['user'] ?? '')]);
            codexLog('Move', 'move', $page . ' → ' . $newTitle . ($reason !== '' ? '（' . $reason . '）' : ''));

            $oldFile = codexPagePath($page);
            if (isset($cfg['driver']) && $cfg['driver'] !== 'file' && method_exists($driver, 'deletePage')) {
                $driver->deletePage($page);
            } elseif (is_file($oldFile)) {
                @unlink($oldFile);
            }

            $histDir = CODEX_ROOT . '/Data/Revisions/history/';
            $oldSlug = str_replace(
                ['%', '/', '\\', '*', '?', '[', ']'],
                ['%25', '%2F', '%5C', '%2A', '%3F', '%5B', '%5D'],
                $page
            );
            $newSlug = str_replace(
                ['%', '/', '\\', '*', '?', '[', ']'],
                ['%25', '%2F', '%5C', '%2A', '%3F', '%5B', '%5D'],
                $newTitle
            );
            
            
            
            
            
            foreach (scandir($histDir) ?: [] as $hf) {
                if ($hf === '.' || $hf === '..') { continue; }
                if (!str_starts_with($hf, $oldSlug . '.')) { continue; }
                $suffix = substr($hf, strlen($oldSlug));
                
                if (!preg_match('/^\.\d+(?:\.meta)?\.(?:g|json)$/', $suffix)) { continue; }
                @rename($histDir . $hf, $histDir . $newSlug . $suffix);
            }
            if (isset($GLOBALS['hooks'])) { $GLOBALS['hooks']->run('AfterMove', [$page, $newTitle]); }
            header('Location: ' . linkTo('view', ['page' => $newTitle]), true, 302);
            exit;
            }
        }
    }
}
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">移动页面：<?= h($page) ?></div>
<div class="mw-page-sub">
    <span>把词条移到新名称，历史版本一并迁移</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab" href="<?= h(linkTo('view', ['page' => $page])) ?>">词条</a>
    <a class="mw-page-tab" href="<?= h(linkTo('history', ['page' => $page])) ?>"><?= h(t('history', '历史')) ?></a>
    <a class="mw-page-tab is-active" href="<?= h(linkTo('move', ['page' => $page])) ?>"><?= h(t('move', '移动页面')) ?></a>
</div>

<?php if ($notice): ?>
    <div class="mw-notice"><div><?= h($notice) ?> <a href="<?= h(linkTo('login')) ?>">去登录</a></div></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="mw-notice mw-notice-warn"><div><?= h($error) ?></div></div>
<?php endif; ?>

<?php if ($loggedIn): ?>
<form method="post" action="<?= h(linkTo('move', ['page' => $page])) ?>" class="mw-form">
    <?= csrfField() ?>
    <label class="mw-label" for="new-title">新词条名</label>
    <input class="mw-input" id="new-title" type="text" name="new_title" maxlength="100"
           value="<?= h($page) ?>" required>

    <label class="mw-label" for="move-reason">原因（可选，写入操作日志）</label>
    <input class="mw-input" id="move-reason" type="text" name="reason" maxlength="80"
           placeholder="例如：统一命名规范">

    <div class="mw-form-actions">
        <button class="mw-btn mw-btn-primary" type="submit">确认移动</button>
        <a class="mw-btn" href="<?= h(linkTo('view', ['page' => $page])) ?>"><?= h(t('cancel', '取消')) ?></a>
    </div>
</form>
<p class="mw-hint">移动后原词条文件会被删除，历史版本迁移到新名称下；正文里指向旧名称的链接不会自动改写。</p>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
