<?php
declare(strict_types=1);



header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => '只接受 POST']);
    exit;
}
if (!csrfCheck()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => '会话已过期，请刷新页面']);
    exit;
}

$user = (string)($_SESSION['user'] ?? '');
if ($user === '') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => '未登录']);
    exit;
}

if (in_array(userGroup(), ['', 'guest'], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => '没有修改偏好的权限']);
    exit;
}

$key = (string)($_POST['font'] ?? '');
$all = cwFontCatalog();
if (!isset($all[$key])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '没有这个字体：' . $key]);
    exit;
}

$prefs = prefsLoad($user);
$prefs['font'] = $key;
prefsSave($user, $prefs);

echo json_encode([
    'ok'     => true,
    'font'   => $key,
    'label'  => $all[$key]['label'],
    'family' => $all[$key]['stack'],
], JSON_UNESCAPED_UNICODE);
