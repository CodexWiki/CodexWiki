<?php
declare(strict_types=1);

function cwSyntaxAjax(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    if (!isLoggedIn()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => '请先登录'], JSON_UNESCAPED_UNICODE);
        return;
    }

    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['_csrf'] ?? '');
    $sessionToken = (string)($_SESSION['csrf'] ?? '');
    if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => '令牌无效，请刷新页面'], JSON_UNESCAPED_UNICODE);
        return;
    }

    $text = (string)($_POST['text'] ?? '');
    if (strlen($text) > 65536) {
        $text = substr($text, 0, 65536);
    }

    require_once CODEX_ROOT . '/Code/syntax_check.php';
    $issues = cwCheckWikiText($text, '正在编辑的内容');

    $issues = array_slice($issues, 0, 30);

    $counts = ['error' => 0, 'warn' => 0];
    foreach ($issues as $i) {
        $sev = $i['severity'] ?? 'error';
        $counts[$sev] = ($counts[$sev] ?? 0) + 1;
    }

    echo json_encode([
        'ok'     => true,
        'issues' => $issues,
        'counts' => $counts,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
