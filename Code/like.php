<?php
declare(strict_types=1);

require_once CODEX_ROOT . '/Code/engagement.php';

$page = trim((string)($_GET['page'] ?? ''));
if ($page === '' || !cwPageExists($page)) {
    http_response_code(404);
    require CODEX_ROOT . '/Code/notfound.php';
    return;
}

if (!isLoggedIn()) {
    header('Location: ' . linkTo('login', ['next' => linkTo('view', ['page' => $page])]), true, 302);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !csrfCheck()) {
    http_response_code(400);
    echo 'bad request';
    return;
}

$user = (string)($_SESSION['user'] ?? '');
if ($user === '') {
    http_response_code(403);
    echo 'forbidden';
    return;
}

cwMetricLikeToggle('page:' . $page, $user);
$back = (string)($_POST['back'] ?? '');
if ($back === 'home') {
    header('Location: ' . linkTo('home') . '#comments', true, 303);
} else {
    header('Location: ' . linkTo('view', ['page' => $page]) . '#reactions', true, 303);
}
exit;
