<?php
declare(strict_types=1);

if (is_file(__DIR__ . '/CodexWikiSettings.php')) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not Found');
}

define('CODEX_INSTALL', true);

require __DIR__ . '/start.php';
require __DIR__ . '/Code/install.php';
