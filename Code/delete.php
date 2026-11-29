<?php
requirePerm('delete');

global $cfg, $page, $driver;

$title = $page;
$exists = $driver->readPage($title) !== '';

$GLOBALS['pageTitle'] = '删除词条：' . $title;
require CODEX_ROOT . '/Skins/default/header.php';

echo '<div class="mw-page-title">删除词条</div>';

if (!empty($cfg['read_only'])) {
    echo '<div class="mw-notice mw-notice-warning"><div>站点处于只读模式，不能删除。</div></div>';
} elseif (!canEditTitle($title)) {
    
    echo '<div class="mw-notice mw-notice-error"><div>词条处于保护状态，你的账号不能删除它。</div></div>';
} elseif (!$exists) {
    echo '<div class="mw-notice"><div>词条 <strong>' . h($title) . '</strong> 不存在，无需删除。</div></div>';
} else {
    $done = false;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrfCheck()) {
            echo '<div class="mw-notice mw-notice-error"><div>校验失败，请重新提交。</div></div>';
        } elseif (trim((string)($_POST['confirm'] ?? '')) !== 'DELETE') {
            echo '<div class="mw-notice mw-notice-error"><div>确认框里必须原样输入 <strong>DELETE</strong>。</div></div>';
        } else {
            $revs = count($driver->revisionMeta($title));
            cwRunHook('ArticleDelete', ['page' => $title, 'user' => (string)($_SESSION['user'] ?? '')]);
            $__lock = cwLock('page:' . $title, 8000);
            if ($__lock === null) {
                $ok = false;
            } else {
                $ok = $driver->deletePage($title);
                cwUnlock($__lock);
            }
            if ($ok) { cwHook('OnDeletePage', [&$title]); }
            $done = $ok;
            if ($ok) {
                cwRunHook('ArticleDeleteComplete', ['page' => $title, 'user' => (string)($_SESSION['user'] ?? '')]);
            }
            if ($ok) {
                codexLog('wordlogs', '删除词条', $title . ' · 清理 ' . $revs . ' 个历史版本 · ' . cwClientIp());
                echo '<div class="mw-notice mw-notice-tip"><div>已删除 <strong>' . h($title) . '</strong>，清掉 ' . $revs . ' 个历史版本。';
                echo ' <a href="' . h(linkTo('allpages')) . '">回到全部页面</a></div></div>';
            } else {
                echo '<div class="mw-notice mw-notice-warning"><div>删除失败，文件可能被占用或权限不足。</div></div>';
            }
        }
    }
    if (!$done) {
        echo '<div class="mw-notice mw-notice-warning"><div>这个操作不可撤销。词条正文和全部历史版本都会从磁盘上删掉。</div></div>';
        echo '<form method="post" action="' . h(linkTo('delete', ['page' => $title])) . '">';
        echo csrfField();
        echo '<div class="mw-field"><label>输入 DELETE 确认</label>';
        echo '<input class="mw-input" type="text" name="confirm" autocomplete="off" placeholder="DELETE"></div>';
        echo '<div class="mw-field"><button class="mw-btn mw-btn-danger" type="submit">永久删除</button> ';
        echo '<a class="mw-btn" href="' . h(linkTo('view', ['page' => $title])) . '">取消</a></div>';
        echo '</form>';
    }
}

require CODEX_ROOT . '/Skins/default/footer.php';
