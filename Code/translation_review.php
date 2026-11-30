<?php
declare(strict_types=1);

require_once CODEX_ROOT . '/Code/translations.php';

if (!can('moderate')) {
    http_response_code(403);
    exit(t('permission_denied', '权限不足'));
}

if ((string)($_GET['ajax'] ?? '') === 'count') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $items = cwTranslationQueueList();
    echo json_encode(['ok' => true, 'count' => count($items), 'latest' => array_values(array_slice($items, 0, 3))], JSON_UNESCAPED_UNICODE);
    exit;
}

$focus = (string)($_GET['focus'] ?? '');

$flash = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit(t('csrf_expired', '会话已过期（CSRF 校验失败），请刷新页面后重试。'));
    }
    $id = (string)($_POST['id'] ?? '');
    $action = (string)($_POST['action'] ?? '');
    $reason = trim((string)($_POST['reason'] ?? ''));
    if ($action === 'reject' && $reason === '') {
        $flash = t('transreview_reason_required', '驳回时必须填写原因。');
    } else {
        $ok = cwTranslationReviewApply($id, $action, $reason, (string)($_SESSION['user'] ?? ''));
        $flash = $ok
            ? ($action === 'approve' ? t('transreview_approved', '已通过并通知贡献者。') : t('transreview_rejected', '已驳回并通知贡献者。'))
            : t('transreview_failed', '处理失败，条目可能已被其他管理员处理。');
    }
}

$items = cwTranslationQueueList();
$GLOBALS['pageTitle'] = t('transreview_title', '翻译审核');
require CODEX_ROOT . '/Skins/default/header.php';
?>
<div class="mw-page-title"><?= h(t('transreview_title', '翻译审核')) ?></div>
<div class="mw-page-sub"><?= h(t('transreview_sub', '通过后译文才会显示在「其他语言」；驳回会通知贡献者修改。')) ?></div>
<?php if ($flash !== ''): ?><div class="mw-notice"><div><?= h($flash) ?></div></div><?php endif; ?>
<?php if ($items === []): ?>
<div class="mw-notice"><div><?= h(t('transreview_empty', '当前没有待审核的翻译贡献。')) ?></div></div>
<?php else: ?>
<div class="cw-transreview-list">
<?php foreach ($items as $id => $item): ?>
<?php
$type = (string)($item['type'] ?? 'post');
$target = (string)($item['target'] ?? '');
$lang = (string)($item['lang'] ?? '');
$title = (string)($item['title'] ?? $target);
$submitter = (string)($item['submitter'] ?? '');
$tr = $type === 'page' ? cwPageTranslation($target, $lang, true) : cwCommunityTranslation($target, $lang, true);
$viewLink = $type === 'page'
    ? linkTo('home', ['hlang' => $lang]) . '#page-top'
    : linkTo('home', ['ppost' => $target, 'plang' => $lang]) . '#post-' . $target;
?>
<fieldset class="cw-transreview-item<?= $focus !== '' && $focus === (string)$id ? ' is-focus' : '' ?>" id="review-<?= h((string)$id) ?>">
  <legend class="cw-transreview-legend"><?= h($type === 'page' ? t('transreview_page', '页面') : t('transreview_post', '帖子')) ?> · <?= h(cwTranslationLangLabel($lang)) ?> · <?= h($submitter) ?></legend>
  <div class="cw-transreview-head">
    <strong><?= h($title) ?></strong>
    <span class="cw-transreview-meta"><?= h(date('Y-m-d H:i', (int)($item['time'] ?? 0))) ?></span>
    <span class="cw-transreview-sha">SHA1: <?= h((string)($tr['checksum'] ?? '无')) ?></span>
    <a href="<?= h($viewLink) ?>"><?= h(t('transreview_view', '查看')) ?></a>
  </div>
  <pre class="cw-transreview-body"><?= h(mb_substr((string)($tr['content'] ?? ''), 0, 800, 'UTF-8')) ?></pre>
  <form method="post" class="cw-transreview-form">
    <?= csrfField() ?>
    <input type="hidden" name="id" value="<?= h((string)$id) ?>">
    <input type="hidden" name="action" value="approve">
    <button type="submit" class="mw-btn mw-btn-primary"><?= h(t('transreview_approve', '通过')) ?></button>
  </form>
  <form method="post" class="cw-transreview-form cw-transreview-reject">
    <?= csrfField() ?>
    <input type="hidden" name="id" value="<?= h((string)$id) ?>">
    <input type="hidden" name="action" value="reject">
    <input class="mw-input" type="text" name="reason" maxlength="200" placeholder="<?= h(t('transreview_reason', '驳回原因')) ?>" required>
    <button type="submit" class="mw-btn"><?= h(t('transreview_reject', '驳回')) ?></button>
  </form>
</fieldset>
<?php endforeach; ?>
</div>
<?php endif; ?>
<style>
.cw-transreview-list { display:grid; gap:10px; margin:12px 0; }
.cw-transreview-item { min-width:0; margin:0; border:1px solid var(--border); border-left:3px solid var(--link); background:var(--bg-page); padding:10px 12px 12px; border-radius:0; }
.cw-transreview-legend { padding:0 .5em; font-size:12.5px; font-weight:700; color:var(--text); }
.cw-transreview-head { display:flex; flex-wrap:wrap; gap:8px; align-items:baseline; font-size:13px; }
.cw-transreview-meta { color:var(--text-subtle); font-size:12px; }
.cw-transreview-sha { color:var(--text-subtle); font-size:11px; font-family:var(--mono,monospace); }
.cw-transreview-item.is-focus { outline:2px solid #2563eb; outline-offset:2px; }
.cw-transreview-body { margin:8px 0; padding:8px 10px; max-height:180px; overflow:auto; white-space:pre-wrap; background:var(--bg-subtle); border:1px solid var(--border-light); border-radius:2px; font:12.5px/1.6 var(--mono,monospace); }
.cw-transreview-form { display:inline-flex; gap:8px; margin-right:8px; align-items:center; flex-wrap:wrap; }
.cw-transreview-form .mw-btn { min-height:34px; }
.cw-transreview-reject .mw-input { min-width:220px; height:34px; }
.cw-transreview-sha { border:1px dashed var(--border); border-radius:2px; padding:1px 6px; }
</style>
<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
