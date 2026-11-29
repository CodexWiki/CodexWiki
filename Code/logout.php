<?php


if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: text/plain; charset=utf-8');
    exit('Method Not Allowed');
}
if (!csrfCheck()) {
    http_response_code(403);
    exit('会话已过期（CSRF 校验失败），请刷新页面后重试。');
}

$__logoutUser = (string)($_SESSION['user'] ?? '');
cwRememberRevoke();
$__cookie = session_get_cookie_params();
$__name = session_name();
session_unset();
session_destroy();
if ($__name !== '') {
    @setcookie($__name, '', [
        'expires' => time() - 42000,
        'path' => (string)($__cookie['path'] ?? '/'),
        'domain' => (string)($__cookie['domain'] ?? ''),
        'secure' => (bool)($__cookie['secure'] ?? false),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}
$GLOBALS['hooks']->run('UserLogout', [$__logoutUser]);
cwRunHook('UserLogoutComplete', ['user' => $__logoutUser]);

header('Cache-Control: no-store, max-age=0');
header('Clear-Site-Data: "cache", "storage"');
codexLog('wordlogs', '退出', '');
header('Location: ' . linkTo('home'));
exit;
