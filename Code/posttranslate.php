<?php
require_once CODEX_ROOT . '/Code/translations.php';

$postId    = (string)($_GET['post'] ?? ($_POST['post'] ?? ''));
$sourcePage = trim((string)($_GET['page'] ?? ($_POST['page'] ?? '')));
$lang      = trim((string)($_GET['tlang'] ?? ($_POST['tlang'] ?? '')));
if ($postId !== '') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not found');
}
$isPage    = $sourcePage !== '';

if ($isPage) {
    if (!cwPageExists($sourcePage)) {
        http_response_code(404);
        exit('Page not found');
    }
    $sourceTitle = $sourcePage;
    $sourceBody  = (string)$GLOBALS['driver']->readPage($sourcePage);
} else {
    if (!preg_match('/^[a-f0-9]{12}$/', $postId)) {
        http_response_code(404);
        exit('Post not found');
    }
    $post = cwCommunityReadFile(cwCommunityPostFile($postId));
    if (!isset($post['id'], $post['title'])) {
        http_response_code(404);
        exit('Post not found');
    }
    $sourceTitle = (string)$post['title'];
    $sourceBody  = (string)$post['body'];
}

$next = $isPage
    ? linkTo('editloading', ['pagtranslate' => 1, 'page' => $sourcePage, 'tlang' => $lang])
    : linkTo('editloading', ['posttranslate' => 1, 'post' => $postId, 'tlang' => $lang]);
if (!isLoggedIn()) { requireLogin($next); }

$langs = (array)($GLOBALS['langs'] ?? []);
if ($lang !== '' && !isset($langs[$lang])) { $lang = ''; }
$existing = $lang !== '' ? ($isPage ? cwPageTranslation($sourcePage, $lang, true) : cwCommunityTranslation($postId, $lang, true)) : null;
$messages = [];
$content = $existing !== null ? (string)$existing['content'] : '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit(t('csrf_expired', '会话已过期（CSRF 校验失败），请刷新页面后重试。'));
    }
    if ($lang === '') {
        $messages[] = ['type' => 'error', 'text' => t('posttranslate_select_lang', '请先选择要补足的语言。')];
    } else {
        $content = trim((string)($_POST['content'] ?? ''));
        if ($content === '') {
            $messages[] = ['type' => 'error', 'text' => t('posttranslate_empty', '译文不能为空。')];
        } elseif (mb_strlen($content, 'UTF-8') > 20000) {
            $messages[] = ['type' => 'error', 'text' => t('posttranslate_too_long', '译文过长（上限 20000 字）。')];
        } else {
            $user = (string)($_SESSION['user'] ?? '匿名');
            $ok = $isPage
                ? cwPageSaveTranslation($sourcePage, $lang, $content, $user)
                : cwCommunitySaveTranslation($postId, $lang, $content, $user);
            if ($ok) {
                codexLog('wordlogs', '补足语言', ($isPage ? $sourcePage : $postId) . ' · ' . $lang);
                $redirect = $isPage
                    ? linkTo('posttranslate', ['page' => $sourcePage, 'tlang' => $lang, 'submitted' => 1])
                    : linkTo('posttranslate', ['post' => $postId, 'tlang' => $lang, 'submitted' => 1]);
                header('Location: ' . $redirect, true, 303);
                exit;
            }
            $messages[] = ['type' => 'error', 'text' => t('posttranslate_save_failed', '保存译文失败，请检查数据目录权限。')];
        }
    }
}

$GLOBALS['pageTitle'] = t('posttranslate_title', '补足语言') . '：' . $sourceTitle;
$langLabel = $lang !== '' ? cwTranslationLangLabel($lang) : '';
$sourceLen = mb_strlen($sourceBody, 'UTF-8');
$targetLen = mb_strlen($content, 'UTF-8');
$translations = $isPage ? cwPageTranslations($sourcePage) : cwCommunityTranslations($postId);
$backUrl = $isPage ? linkTo('home') . '#page-top' : linkTo('home') . '#post-' . $postId;
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h(t('posttranslate_title', '补足语言')) ?>：<?= h($sourceTitle) ?></div>
<div class="mw-page-sub">
    <span><?= h(t('posttranslate_sub', '把整篇内容翻译成另一种语言；保存后会自动出现在「其他语言」里。')) ?></span>
</div>

<?php foreach ($messages as $m): ?>
<div class="mw-notice mw-notice-<?= $m['type'] === 'error' ? 'error' : 'ok' ?>"><div><?= h($m['text']) ?></div></div>
<?php endforeach; ?>
<?php if ($existing !== null): ?>
<?php $__st = (string)($existing['status'] ?? 'approved'); ?>
<?php if ($__st === 'pending'): ?>
<div class="mw-notice mw-notice-ok"><div><?= h(t('posttranslate_pending_notice', '已提交管理员审核，审核中。审核通过后才会出现在「其他语言」里。')) ?></div></div>
<?php elseif ($__st === 'rejected'): ?>
<div class="mw-notice mw-notice-error"><div><?= h(sprintf(t('posttranslate_rejected_notice', '上次审核未通过：%s。修改后可再次提交审核。'), (string)($existing['reason'] ?? ''))) ?></div></div>
<?php endif; ?>
<?php endif; ?>

<?php if ($lang === ''): ?>
<div class="mw-notice"><div><?= h(t('posttranslate_choose', '先选择要补足的语言，再进入翻译编辑器。')) ?></div></div>
<form method="get" class="cw-posttranslate-langform">
    <input type="hidden" name="r" value="posttranslate">
    <?php if ($isPage): ?><input type="hidden" name="page" value="<?= h($sourcePage) ?>"><?php else: ?><input type="hidden" name="post" value="<?= h($postId) ?>"><?php endif; ?>
    <label for="cw-pt-lang-search"><strong><?= h(t('posttranslate_language', '目标语言')) ?></strong></label>
    <div class="mw-btn-row" style="margin-top:8px;">
        <input class="mw-input" id="cw-pt-lang-search" type="search" placeholder="<?= h(t('posttranslate_search', '搜索语言')) ?>" autocomplete="off">
        <select class="mw-input" name="tlang" id="cw-pt-lang" size="12" required style="max-width:100%;min-width:260px;">
            <option value=""><?= h(t('posttranslate_choose_short', '请选择语言')) ?></option>
            <?php foreach ($langs as $code => $info): ?>
            <option value="<?= h($code) ?>" data-has="<?= isset($translations[$code]) ? '1' : '0' ?>" data-search="<?= h(mb_strtolower((string)($info['native'] ?? $code) . ' ' . (string)($info['name'] ?? '') . ' ' . $code)) ?>"><?= h((string)($info['native'] ?? $code)) ?> · <?= h((string)($info['name'] ?? '')) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="mw-btn mw-btn-primary"><?= h(t('posttranslate_open_editor', '进入翻译编辑器')) ?></button>
    </div>
    <p class="cw-pt-pick-status" id="cw-pt-pick-status"><?= h(t('posttranslate_pick_hint', '选择语言后会显示该语言的译文状态。')) ?></p>
</form>
<script>
(function () {
    var q = document.getElementById('cw-pt-lang-search');
    var sel = document.getElementById('cw-pt-lang');
    var status = document.getElementById('cw-pt-pick-status');
    if (!q || !sel) return;
    q.addEventListener('input', function () {
        var v = q.value.trim().toLowerCase();
        Array.prototype.forEach.call(sel.options, function (o) {
            if (o.value === '') return;
            o.hidden = v !== '' && (o.getAttribute('data-search') || '').indexOf(v) === -1;
        });
    });
    sel.addEventListener('change', function () {
        var o = sel.options[sel.selectedIndex];
        if (!o || !o.value) { status.textContent = '<?= h(t('posttranslate_pick_hint', '选择语言后会显示该语言的译文状态。')) ?>'; return; }
        status.textContent = o.getAttribute('data-has') === '1'
            ? '<?= h(t('posttranslate_pick_has', '这个语言已经有译文，进入编辑器可以继续修改。')) ?>'
            : '<?= h(t('posttranslate_pick_missing', '这个语言还没有译文，你可以创建翻译来贡献。')) ?>';
    });
})();
</script>
<?php else: ?>
<div class="cw-posttranslate-head">
    <span><?= h(t('posttranslate_target', '翻译为')) ?>：<strong><?= h($langLabel) ?></strong></span>
    <a href="<?= h($isPage ? linkTo('posttranslate', ['page' => $sourcePage]) : linkTo('posttranslate', ['post' => $postId])) ?>"><?= h(t('posttranslate_change_lang', '换语言')) ?></a>
    <a href="<?= h($backUrl) ?>"><?= h(t('posttranslate_back', '返回')) ?></a>
</div>

<?php if ($existing === null): ?>
<div class="mw-notice"><div><?= h(t('posttranslate_invite', '这个语言还没有译文，你可以创建翻译来贡献。')) ?></div></div>
<?php endif; ?>

<details class="cw-posttranslate-source" open>
    <summary><?= h(sprintf(t('posttranslate_source', '原文（%d 字）'), $sourceLen)) ?></summary>
    <pre><?= h($sourceBody) ?></pre>
</details>

<form method="post" action="<?= h(linkTo('posttranslate')) ?>" id="cw-posttranslate-form">
    <?= csrfField() ?>
    <?php if ($isPage): ?><input type="hidden" name="page" value="<?= h($sourcePage) ?>"><?php else: ?><input type="hidden" name="post" value="<?= h($postId) ?>"><?php endif; ?>
    <input type="hidden" name="tlang" value="<?= h($lang) ?>">
    <fieldset class="mw-fieldset">
    <legend><?= h(t('posttranslate_title', '补足语言')) ?><?= $langLabel !== '' ? ' · ' . h($langLabel) : '' ?></legend>
    <div class="mw-edittoolbar">
        <button type="button" class="mw-tool" onclick="wrapSel(&quot;'''&quot;, &quot;'''&quot;)"><b>B</b></button>
        <button type="button" class="mw-tool" onclick="wrapSel(&quot;''&quot;, &quot;''&quot;)"><i>I</i></button>
        <button type="button" class="mw-tool" onclick="wrapSel('== ', ' ==')">H2</button>
        <button type="button" class="mw-tool" onclick="insertLink()"><?= h(t('posttranslate_link', '内链')) ?></button>
        <button type="button" class="mw-tool" onclick="prefixLines('* ')"><?= h(t('posttranslate_list', '列表')) ?></button>
        <span class="mw-tool-sep"></span>
        <button type="button" class="mw-tool" id="cw-pt-load-source"><?= h(t('posttranslate_load_source', '载入原文')) ?></button>
        <span class="mw-editor-status-spacer"></span>
        <span class="mw-cell-note" id="cw-pt-count"><?= h(sprintf(t('posttranslate_count', '译文 %d 字 / 原文 %d 字'), $targetLen, $sourceLen)) ?></span>
    </div>
    <textarea class="mw-textarea with-toolbar" name="content" id="editor" rows="18" spellcheck="false" placeholder="<?= h(t('posttranslate_placeholder', '在这里翻译全文，保留原有的 Wiki 标记。')) ?>"><?= h($content) ?></textarea>
    <div class="mw-btn-row" style="margin-top:10px;">
        <button type="submit" class="mw-btn mw-btn-primary"><?= h(t('posttranslate_save', '保存译文')) ?></button>
        <span class="mw-cell-note"><?= h(t('posttranslate_save_hint', '保存后帖子会立刻增加这个语言入口。')) ?></span>
    </div>
    </fieldset>
</form>

<style>
.cw-posttranslate-head { display:flex; gap:12px; flex-wrap:wrap; align-items:center; margin:8px 0 10px; font-size:12.5px; }
.cw-posttranslate-source { margin:0 0 10px; border:1px solid var(--border-light); border-radius:2px; background:var(--bg-subtle); }
.cw-posttranslate-source > summary { cursor:pointer; padding:7px 10px; font-size:12.5px; font-weight:600; }
.cw-posttranslate-source > pre { margin:0; padding:10px; max-height:220px; overflow:auto; white-space:pre-wrap; word-break:break-word; font:12.5px/1.6 var(--mono,monospace); }
.cw-posttranslate-langform { margin:12px 0; }
#cw-pt-lang { width:100%; box-sizing:border-box; }
.cw-pt-pick-status { margin:10px 0 0; font-size:12.5px; color:var(--text-subtle); }
</style>
<script>
(function () {
    var editor = document.getElementById('editor');
    var count = document.getElementById('cw-pt-count');
    var source = <?= json_encode($sourceBody, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var sourceLen = <?= (int)$sourceLen ?>;
    function update() {
        if (count) count.textContent = '<?= h(t('posttranslate_count_js', '译文 %d 字 / 原文 %d 字')) ?>'.replace('%d', String(editor.value.length)).replace('%d', String(sourceLen));
    }
    window.wrapSel = function (before, after) {
        var s = editor.selectionStart, e = editor.selectionEnd, v = editor.value;
        editor.value = v.slice(0, s) + before + v.slice(s, e) + after + v.slice(e);
        editor.focus(); editor.selectionStart = s + before.length; editor.selectionEnd = e + before.length;
        update();
    };
    window.prefixLines = function (prefix) {
        var s = editor.selectionStart, e = editor.selectionEnd, v = editor.value;
        var start = v.lastIndexOf('\n', s - 1) + 1, end = v.indexOf('\n', e); if (end < 0) end = v.length;
        var block = v.slice(start, end).split('\n').map(function (line) { return prefix + line; }).join('\n');
        editor.value = v.slice(0, start) + block + v.slice(end);
        editor.focus(); update();
    };
    window.insertLink = function () {
        var name = window.prompt('<?= h(t('posttranslate_link_prompt', '输入词条名')) ?>');
        if (name) wrapSel('[[' + name + ']]', '');
    };
    var load = document.getElementById('cw-pt-load-source');
    if (load) load.addEventListener('click', function () {
        if (editor.value.trim() !== '' && !window.confirm('<?= h(t('posttranslate_load_confirm', '译文框已有内容，仍要载入原文吗？')) ?>')) return;
        editor.value = source; editor.focus(); update();
    });
    editor.addEventListener('input', update);
    update();
})();
</script>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
