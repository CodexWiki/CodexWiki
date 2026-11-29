<?php
declare(strict_types=1);

/**
 * 把文件存储中的评论导入数据库。
 * 页面评论来自 Data/Comments/<hash>/comments.json；
 * 社区评论来自 Data/Posts/<id>.comments.json 及其分片。
 * 已存在的同一 scope/target/lang 会先清空再按文件内容重建，可重复执行。
 */

if (PHP_SAPI !== 'cli') { exit("仅限命令行运行\n"); }
define('CODEX_ROOT', dirname(__DIR__));
ob_start();
require CODEX_ROOT . '/Code/bootstrap.php';
ob_end_clean();
require_once CODEX_ROOT . '/Code/comments_db.php';
require_once CODEX_ROOT . '/Code/comments_home.php';
require_once CODEX_ROOT . '/Code/community.php';

if (!cwCommentsDbMode()) {
    fwrite(STDERR, "当前不是数据库驱动，先把 driver 改成 sqlite 或 mysql。\n");
    exit(1);
}

$dbDriver = (string)($GLOBALS['cfg']['driver'] ?? '');
cwCommentsDbEnsure();
$GLOBALS['cfg']['driver'] = 'file';
$pageCount = 0;
$pageRows = 0;
$postCount = 0;
$postRows = 0;

foreach (glob(CODEX_ROOT . '/Data/Comments/*/comments.json') ?: [] as $file) {
    $data = cwReadJson($file);
    if (!is_array($data)) { continue; }
    $page = trim((string)($data['page'] ?? ''));
    $comments = is_array($data['comments'] ?? null) ? $data['comments'] : [];
    if ($page === '' || $comments === []) { continue; }
    if (cwCommentsDbPageReplace($page, $comments)) {
        $pageCount++;
        $pageRows += count($comments);
        echo "PAGE {$page}  " . count($comments) . " 条\n";
    }
}

foreach (glob(CODEX_ROOT . '/Data/Posts/*.json') ?: [] as $file) {
    if (str_ends_with($file, '.comments.json')) { continue; }
    $data = cwReadJson($file);
    $id = (string)($data['id'] ?? '');
    if (!preg_match('/^[a-f0-9]{12}$/', $id)) { continue; }
    $langs = [''];
    if (function_exists('cwCommunityTranslations')) {
        foreach (array_keys(cwCommunityTranslations($id)) as $code) {
            $code = trim((string)$code);
            if ($code !== '' && !in_array($code, $langs, true)) { $langs[] = $code; }
        }
    }
    foreach ($langs as $lang) {
        $comments = cwCommunityComments($id, $lang);
        if ($comments === []) { continue; }
        if (cwCommentsDbPostReplace($id, $lang, $comments)) {
            $postCount++;
            $postRows += count($comments);
            echo "POST {$id}" . ($lang !== '' ? " [{$lang}]" : '') . '  ' . count($comments) . " 条\n";
        }
    }
}
$GLOBALS['cfg']['driver'] = $dbDriver;

echo "评论导入完成：页面 {$pageCount} 个 / {$pageRows} 条；社区 {$postCount} 个 / {$postRows} 条\n";
