<?php
declare(strict_types=1);


while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');


if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && strtolower((string)($_GET['action'] ?? '')) === 'check') {
    $x = (string)($_POST['x'] ?? '');
    $ok = cwCaptchaVerify($x);
    echo json_encode(['ok' => $ok, 'reason' => $ok ? '' : 'mismatch'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$data = cwCaptchaIssue();
echo json_encode($data, JSON_UNESCAPED_UNICODE);
exit;
