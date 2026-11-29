<?php
declare(strict_types=1);

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8090', '/');
$pass = 0;
$fail = 0;

function cwApiTest(string $base, string $path, string $method = 'GET', array $post = []): array
{
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    if ($post !== []) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $head = substr($raw, 0, $headSize);
    $body = substr($raw, $headSize);
    return ['code' => $code, 'head' => $head, 'body' => $body, 'json' => json_decode($body, true)];
}

function cwCheck(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "PASS {$name}\n";
    } else {
        $fail++;
        echo "FAIL {$name} {$detail}\n";
    }
}

$r = cwApiTest($base, '/api.php?action=ping');
cwCheck('ping 200', $r['code'] === 200 && ($r['json']['ok'] ?? false) === true, 'code=' . $r['code']);
cwCheck('ping JSON', strpos((string)$r['head'], 'Content-Type: application/json') !== false);

$r = cwApiTest($base, '/api.php?action=siteinfo');
cwCheck('siteinfo 200', $r['code'] === 200 && ($r['json']['ok'] ?? false) === true);
cwCheck('siteinfo version', ($r['json']['site']['version'] ?? '') !== '');

$r = cwApiTest($base, '/api.php?action=page.get&page=' . rawurlencode('首页'));
cwCheck('page.get 200', $r['code'] === 200 && ($r['json']['page']['title'] ?? '') === '首页');
cwCheck('page.get content', strlen((string)($r['json']['page']['content'] ?? '')) > 100);

$r = cwApiTest($base, '/api.php?action=page.get&page=' . rawurlencode('不存在的词条CWAPI'));
cwCheck('page.get missing 404', $r['code'] === 404);

$r = cwApiTest($base, '/api.php?action=page.list&limit=3');
cwCheck('page.list', $r['code'] === 200 && count((array)($r['json']['pages'] ?? [])) <= 3);

$r = cwApiTest($base, '/api.php?action=search&q=wiki');
cwCheck('search', $r['code'] === 200 && is_array($r['json']['results'] ?? null));

$r = cwApiTest($base, '/api.php?action=hxs_password_type&username=admin');
cwCheck('password type', $r['code'] === 200 && in_array($r['json']['hxs_password_type']['type'] ?? '', ['legacy', 'hxsargon2id'], true));

$r = cwApiTest($base, '/api.php?action=page.save', 'POST', ['page' => 'CWApiTest', 'content' => 'x']);
cwCheck('write requires auth', $r['code'] === 401);

$r = cwApiTest($base, '/api.php?action=unknown_cw_api');
cwCheck('unknown action 404', $r['code'] === 404);

$r = cwApiTest($base, '/api.php?action=ping', 'DELETE');
cwCheck('method 405', $r['code'] === 405);

$r = cwApiTest($base, '/Code/functions.php');
cwCheck('direct PHP blocked', in_array($r['code'], [404, 410], true), 'code=' . $r['code']);

echo "\nAPI 测试：{$pass} 通过，{$fail} 失败\n";
exit($fail === 0 ? 0 : 1);
