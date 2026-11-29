<?php
if (!isLoggedIn()) {
    requireLogin();
}
if (!csrfCheck()) {
    http_response_code(403);
    exit('会话已过期，请刷新页面重试。');
}

$me   = (string)($_SESSION['user'] ?? '');
$page = trim((string)($_POST['page'] ?? ''));
if ($page === '') {
    header('Location: ' . linkTo('watchlist'));
    exit;
}

$list   = watchList($me);
$wasOn  = in_array($page, $list, true);

if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager
    && $GLOBALS['hooks']->run('BeforeWatch', [$page, $me, !$wasOn]) === false) {
    header('Location: ' . linkTo('view', ['page' => $page]));
    exit;
}
if ($wasOn) {
    $list = array_values(array_diff($list, [$page]));
    $msg = '已取消监视';
} else {
    $list[] = $page;
    $msg = '已监视';
}
watchSave($me, $list);

header('Location: ' . linkTo('view', ['page' => $page, 'watch' => $msg === '已监视' ? '1' : '0']));
exit;
