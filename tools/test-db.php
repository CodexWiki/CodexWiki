<?php
declare(strict_types=1);

/**
 * 数据库驱动自测。
 * 默认只测 SQLite，使用临时目录和临时主密钥，不碰站点数据。
 *
 * MySQL 可选：
 *   CW_TEST_MYSQL=1 CW_TEST_MYSQL_HOST=127.0.0.1 CW_TEST_MYSQL_DB=cw_test \
 *   CW_TEST_MYSQL_USER=user CW_TEST_MYSQL_PASS=pass php tools/test-db.php
 * 请只指向专用测试库，脚本会建表和写测试词条。
 */

define('CODEX_ROOT', dirname(__DIR__));
$sqliteFile = sys_get_temp_dir() . '/cw-db-test-' . bin2hex(random_bytes(4)) . '.sqlite';

require __DIR__ . '/../Code/crypto.php';
require __DIR__ . '/../Code/atrest.php';
require __DIR__ . '/../Code/comments_db.php';
require __DIR__ . '/../Drivers/DriverInterface.php';
require __DIR__ . '/../Drivers/SqliteDriver.php';
require __DIR__ . '/../Drivers/SqlDriver.php';

$fail = 0;
$check = static function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
};

echo "== SQLite ==\n";
$sqlite = new SqliteDriver(['sqlite' => ['file' => $sqliteFile]]);
$sqlite->savePage('测试词条', 'Alpha Beta Gamma 测试正文', 'tester', '测试');
$sqlite->savePage('测试词条', 'Alpha Beta Gamma 测试正文 v2', 'tester', '再次编辑');
$check('写入后读取', $sqlite->readPage('测试词条') === 'Alpha Beta Gamma 测试正文 v2');
$check('搜索命中', count($sqlite->search('Gamma')) > 0);
$check('页数统计', $sqlite->countPages() >= 1);
$check('列表包含词条', in_array('测试词条', array_column($sqlite->listPages(), 'title'), true));
$check('二次编辑产生历史', $sqlite->countRevisions() >= 1);

$GLOBALS['cfg'] = ['driver' => 'sqlite', 'sqlite' => ['file' => $sqliteFile]];
$GLOBALS['driver'] = $sqlite;
$page = '评论测试页';
$comments = [
    ['id' => 1, 'parent' => 0, 'user' => 'tester', 'uid' => '1', 'time' => '2026-11-29 10:00:00', 'text' => '第一条'],
    ['id' => 2, 'parent' => 1, 'user' => 'tester', 'uid' => '1', 'time' => '2026-11-29 10:01:00', 'text' => '回复'],
];
$check('SQLite 页面评论写入', cwCommentsDbPageReplace($page, $comments));
$check('SQLite 页面评论读回', count(cwCommentsDbPageRead($page)) === 2);
$post = 'abcdef123456';
$postComments = [
    ['id' => 1, 'parent' => 0, 'author' => 'tester', 'uid' => '1', 'text' => '根', 'time' => time(), 'likes' => []],
    ['id' => 2, 'parent' => 1, 'author' => 'tester', 'uid' => '1', 'text' => '子', 'time' => time(), 'likes' => ['a' => 1]],
];
$check('SQLite 社区评论写入', cwCommentsDbPostReplace($post, '', $postComments));
$check('SQLite 社区评论读回', count(cwCommentsDbPostRead($post, '')) === 2);
$check('SQLite 社区评论索引', cwCommentsDbPostIndex($post, '')['total'] === 2);
$check('SQLite 社区评论线程', count(cwCommentsDbPostThread($post, 1, '')) === 2);
$check('SQLite 社区评论新增', cwCommentsDbPostAdd($post, 'tester', '新根', 0, ''));
$check('SQLite 社区评论新增后=3', count(cwCommentsDbPostRead($post, '')) === 3);
$check('SQLite 社区评论点赞', cwCommentsDbPostToggleLike($post, 'tester', 2, '') && isset(cwCommentsDbPostRead($post, '')[1]['likes']['tester']));
$check('SQLite 社区评论删除根', cwCommentsDbPostDelete($post, 'tester', 1, ''));
$check('SQLite 社区评论删除后=1', count(cwCommentsDbPostRead($post, '')) === 1);

unset($sqlite);
@unlink($sqliteFile);
@unlink($sqliteFile . '-wal');
@unlink($sqliteFile . '-shm');

if (getenv('CW_TEST_MYSQL') === '1') {
    echo "== MySQL ==\n";
    $cfg = ['sql' => [
        'host' => getenv('CW_TEST_MYSQL_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('CW_TEST_MYSQL_PORT') ?: 3306),
        'dbname' => getenv('CW_TEST_MYSQL_DB') ?: 'cw_test',
        'user' => getenv('CW_TEST_MYSQL_USER') ?: 'cwtest',
        'pass' => getenv('CW_TEST_MYSQL_PASS') ?: '',
        'charset' => 'utf8mb4',
    ]];
    try {
        $mysql = new SqlDriver($cfg);
        $mysql->savePage('测试词条', 'Alpha Beta Gamma 测试正文', 'tester', '测试');
        $tag = bin2hex(random_bytes(3));
        $title = 'MySQL测试词条' . $tag;
        $mysql->savePage($title, 'Alpha Beta Gamma 测试正文', 'tester', '测试');
        $check('MySQL 写入后读取', $mysql->readPage($title) === 'Alpha Beta Gamma 测试正文');
        $check('MySQL 搜索命中', count($mysql->search('Gamma')) > 0);
        $check('MySQL 页数统计', $mysql->countPages() >= 1);
        $check('MySQL 二次编辑产生历史', $mysql->countRevisions() >= 1);
        $check('MySQL 历史导入', $mysql->importRevision($title, '导入版正文', 'alice', '导入', time() - 60));
        $meta = $mysql->revisionMeta($title);
        $check('MySQL 历史作者保留', count($meta) >= 1 && ($meta[0]['author'] ?? '') === 'alice');
        $revId = (int)($meta[0]['rev'] ?? 0);
        $check('MySQL 历史正文解密', $revId > 0 && $mysql->readRevision($title, $revId) === '导入版正文');

        $GLOBALS['cfg'] = $cfg;
        $GLOBALS['driver'] = $mysql;
        require_once CODEX_ROOT . '/Code/metrics.php';
        $subject = 'page:' . $title;
        cwMetricViewBump($subject);
        cwMetricViewBump($subject);
        $check('MySQL 浏览计数', cwMetricViewCount($subject) === 2);
        $check('MySQL 点赞开启', cwMetricLikeToggle($subject, 'dbtester') === true);
        $check('MySQL 点赞数', cwMetricLikeCount($subject) === 1);
        $check('MySQL 点赞人去重', array_keys(cwMetricLikeVoters($subject)) === ['dbtester']);
        $check('MySQL 点赞取消', cwMetricLikeToggle($subject, 'dbtester') === false);
        $check('MySQL 点赞数归零', cwMetricLikeCount($subject) === 0);

        $mPage = 'MySQL评论页' . $tag;
        $mComments = [
            ['id' => 1, 'parent' => 0, 'user' => 'tester', 'uid' => '1', 'time' => '2026-11-29 10:00:00', 'text' => '第一条'],
            ['id' => 2, 'parent' => 1, 'user' => 'tester', 'uid' => '1', 'time' => '2026-11-29 10:01:00', 'text' => '回复'],
        ];
        $check('MySQL 页面评论写入', cwCommentsDbPageReplace($mPage, $mComments));
        $check('MySQL 页面评论读回', count(cwCommentsDbPageRead($mPage)) === 2);
        $mPost = substr($tag . 'abcd1234', 0, 12);
        $mPostComments = [
            ['id' => 1, 'parent' => 0, 'author' => 'tester', 'uid' => '1', 'text' => '根', 'time' => time(), 'likes' => []],
            ['id' => 2, 'parent' => 1, 'author' => 'tester', 'uid' => '1', 'text' => '子', 'time' => time(), 'likes' => []],
        ];
        $check('MySQL 社区评论写入', cwCommentsDbPostReplace($mPost, '', $mPostComments));
        $check('MySQL 社区评论读回', count(cwCommentsDbPostRead($mPost, '')) === 2);
        $check('MySQL 社区评论索引', cwCommentsDbPostIndex($mPost, '')['total'] === 2);
        $check('MySQL 社区评论新增', cwCommentsDbPostAdd($mPost, 'tester', '新根', 0, ''));
        $check('MySQL 社区评论新增后=3', count(cwCommentsDbPostRead($mPost, '')) === 3);
        $check('MySQL 社区评论点赞', cwCommentsDbPostToggleLike($mPost, 'tester', 2, '') && isset(cwCommentsDbPostRead($mPost, '')[1]['likes']['tester']));
        $check('MySQL 社区评论删除根', cwCommentsDbPostDelete($mPost, 'tester', 1, ''));
        $check('MySQL 社区评论删除后=1', count(cwCommentsDbPostRead($mPost, '')) === 1);
    } catch (Throwable $e) {
        $check('MySQL 连接与 CRUD：' . $e->getMessage(), false);
    }
} else {
    echo "SKIP MySQL（未设置 CW_TEST_MYSQL=1）\n";
}

echo $fail === 0 ? "\n数据库测试通过\n" : "\n数据库测试失败 {$fail} 项\n";
exit($fail === 0 ? 0 : 1);
