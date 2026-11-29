<?php
require_once CODEX_ROOT . '/Code/validate.php';
global $cfg, $driver, $hooks, $page;


if (!isLoggedIn()) { requireLogin(); }

$__level = protectLevelOf($page);
if ($__level !== 'none' && !canEditTitle($page)) {
    $__body = $driver->readPage($page);
    $GLOBALS['pageTitle'] = t('edit_source_title', '查看源代码') . ':' . $page;
    require CODEX_ROOT . '/Skins/default/header.php';
    echo '<div class="mw-page-title">' . h(t('edit_source_title', '查看源代码')) . ':' . h($page) . '</div>';
    echo '<div class="mw-notice mw-notice-warning"><div>';
    echo h(t('edit_source_no_perm', '这个词条处于受保护状态，你没有编辑权限，只能查看源代码。'));
    echo h(sprintf(t('edit_identity', '当前身份是 %s。'), groupLabel(userGroup())));
    if ($__level === 'full') {
        echo h(t('edit_admin_only', '需要管理员（sysop）组才能编辑，权限只能由服务器命令行授予。'));
    }
    echo h(t('edit_discuss', '可在讨论页提出修改意见。'));
    echo '</div></div>';
    echo '<div class="mw-field"><label>' . h(t('edit_current_content', '当前内容（只读）')) . '</label>';
    echo '<textarea class="mw-textarea" readonly rows="24" style="font-family:var(--mono,monospace)">' . h($__body) . '</textarea></div>';
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}

requirePerm('edit');

if (!empty($cfg['read_only'])) {
    $GLOBALS['pageTitle'] = t('edit_readonly_title', '站点处于只读模式');
    require CODEX_ROOT . '/Skins/default/header.php';
    echo '<div class="mw-page-title">' . h(t('edit_readonly_title', '站点处于只读模式')) . '</div>';
    echo '<div class="mw-notice mw-notice-warning"><div>' . h(t('edit_readonly_notice', '站长开启了只读模式，任何人都不能编辑词条。要恢复编辑，请让站长关闭只读模式。')) . '</div></div>';
    echo '<p><a class="mw-btn" href="' . h(linkTo('view', ['page' => $page])) . '">' . h(t('edit_back_entry', '返回词条')) . '</a></p>';
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}

$__protFile = CODEX_ROOT . '/Data/Protection/' . rawurlencode($page) . '.json';
if (is_file($__protFile)) {
    $__prot = json_decode((string)@file_get_contents($__protFile), true) ?: [];
    if (($__prot['level'] ?? 'none') === 'edit' && (string)($__prot['user'] ?? '') !== (string)($_SESSION['user'] ?? '')) {
        $GLOBALS['pageTitle'] = t('edit_protected_title', '词条已保护');
        require CODEX_ROOT . '/Skins/default/header.php';
        echo '<div class="mw-page-title">' . h(t('edit_protected_title', '词条已保护')) . '</div>';
        echo '<div class="mw-notice mw-notice-error"><div>';
        echo h(sprintf(t('edit_protected_by', '「%s」已由 %s 保护'), $page, (string)($__prot['user'] ?? '—')));
        if (!empty($__prot['reason'])) { echo h(sprintf(t('edit_protected_reason', '（原因：%s）'), (string)$__prot['reason'])); }
        echo h(t('edit_protected_hint', '，你没有编辑权限。可到讨论页提出修改建议，'));
        echo h(t('edit_protected_view', '或到词条页只读浏览。'));
        echo '</div></div>';
        require CODEX_ROOT . '/Skins/default/footer.php';
        exit;
    }
}

$GLOBALS['pageTitle'] = t('edit', '编辑') . ' ' . $page;
$preview = '';
$conflict = null;
$filterError = '';
$content = '';
$summary = '';
$isRollback = false;
$revParam  = (int)($_GET['rev'] ?? 0);
$undoParam = (int)($_GET['undo'] ?? 0);
$section   = trim((string)($_GET['section'] ?? ''));
$baseRev   = latestRevOf($page);
require_once CODEX_ROOT . '/Code/lint_panel.php';
$cwLintIssues = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit(t('csrf_expired', '会话已过期（CSRF 校验失败），请刷新页面后重试。'));
    }
    $newContent = (string)($_POST['content'] ?? '');
    $summary    = trim((string)($_POST['summary'] ?? ''));
    $action     = (string)($_POST['action'] ?? 'save');
    $postedBase = (int)($_POST['base_rev'] ?? 0);
    $force      = !empty($_POST['force']);

    
    
    if ($action === 'save' && trim($newContent) === ''
        && $driver->readPage($page) !== ''
        && (string)($_POST['blank_ok'] ?? '') !== '1') {
        $content     = '';
        $filterError = t('edit_blank_blocked', '正文是空的，已拒绝保存。确实要清空这篇词条，请勾选「确认清空」。');
        $action      = 'blank_blocked';
    }

    
    
    if ($action === 'save' && !cwCaptchaGate($_POST['captcha_x'] ?? '')) {
        $content     = (string)($_POST['content'] ?? '');
        $filterError = t('edit_captcha_blocked', '拼图验证未通过：这次没有保存，请刷新页面后重新拖动滑块。');
        $action      = 'captcha_blocked';
    }

    if ($action === 'preview') {
        $preview = $newContent;
        $cwLintIssues = cwLintBeforeSave($page, $newContent);
    } elseif ($action === 'save') {
        $diskNow = $driver->readPage($page);


        if (!$force && $postedBase > 0 && $baseRev > $postedBase && $diskNow !== $newContent) {
            $conflict = ['disk' => $diskNow, 'yours' => $newContent, 'latest' => $baseRev];
            $content = $newContent;
        } else {

            $postSection = (int)($_POST['section_no'] ?? 0);
            if ($postSection > 0) {
                $fullNow = $driver->readPage($page);
                if ($fullNow !== '') {
                    $merged = cwSectionReplace($fullNow, $postSection, $newContent);
                    if ($merged !== '') { $newContent = $merged; }
                }
            }

            $__ci = cwValidateContent($newContent);
            $__si = cwValidateSummary($summary);
            $__allowSave = $hooks->run('BeforeSave', [$page, &$newContent, $summary])
                && cwRunHook('PageContentSave', ['text' => &$newContent, 'page' => $page,
                                                'summary' => $summary, 'user' => (string)($_SESSION['user'] ?? '')], true);
            if ($__ci !== [] || $__si !== []) {
                $content = $newContent;
                $filterError = cwIssuesText(array_merge($__ci, $__si));
            } elseif ($__allowSave === false) {
                $content = $newContent;
                $filterError = $GLOBALS['cwFilterError']
                    ?? t('edit_filter_blocked', '内容未通过检查，已取消保存。');
            } else {
            $__lock = cwLock('page:' . $page, 8000);
            if ($__lock === null) {
                $content = $newContent;
                $filterError = t('edit_lock_busy', '该词条正在被其他请求写入，请稍候重试。');
                $__savedOk = false;
            } else {
                $__savedOk = $driver->savePage($page, $newContent, $_SESSION['user'] ?? '匿名', $summary);
                cwUnlock($__lock);
            }
            if (!$__savedOk) {
                
                $__saveErr = (string)($GLOBALS['cwSaveError'] ?? '');
                $content      = $newContent;
                $filterError  = $__saveErr !== '' ? $__saveErr : t('edit_save_failed', '保存失败，请稍后重试（磁盘或权限问题）。');
            } else {
            $hooks->run('AfterSave', [$page, &$newContent, $_SESSION['user'] ?? '匿名', $summary]);
            cwRunHook('PageContentSaveComplete', ['text' => &$newContent, 'page' => $page,
                                                  'summary' => $summary, 'user' => (string)($_SESSION['user'] ?? '')]);
            codexLog('wordlogs', '保存词条', $page . ($summary !== '' ? ' · ' . $summary : ''));
            header('Location: ' . linkTo('view', ['page' => $page]) . '&saved=1');
            exit;
            }
            }
        }
    }
}

if ($conflict === null && $preview === '' && $revParam > 0) {
    $old = $driver->readRevision($page, $revParam);
    if ($old !== '') {
        $content = $old;
        $isRollback = true;
    }
} elseif ($conflict === null && $preview === '' && $undoParam > 0) {
    $meta = $driver->revisionMeta($page);
    $prev = 0;
    foreach ($meta as $m) {
        if ((int)$m['rev'] < $undoParam) { $prev = (int)$m['rev']; break; }
    }
    if ($prev > 0) {
        $content = $driver->readRevision($page, $prev);
    }
    $isRollback = true;
    $summary = sprintf(t('edit_rollback_summary', '撤销修订 %d'), $undoParam);
}

if ($content === '' && $conflict === null && $preview === '') {
    $content = $driver->readPage($page);
}

$sectionNo = (int)$section;
$sectionTitle = '';
$fullText = '';
if ($sectionNo > 0 && $conflict === null && $preview === '') {
    $fullText = $driver->readPage($page);
    $secs = cwSections($fullText);
    if (isset($secs[$sectionNo])) {
        $sectionTitle = $secs[$sectionNo]['title'];
        $content = cwSectionText($fullText, $sectionNo);

        $GLOBALS['pageTitle'] = sprintf(t('edit_section_title', '编辑 %s · 节「%s」'), $page, $sectionTitle);
    } else {
        $sectionNo = 0;
    }
}
$hooks->run('BeforeEdit', [$page, &$content]);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $cwLintIssues = cwLintBeforeSave($page, $content);
}
?>
<?php

if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
    $GLOBALS['hooks']->run('AfterEdit', [$page, (string)($content ?? '')]);
}
require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title"><?= h(t('edit', '编辑')) ?>：<?= h($page) ?></div>
<div class="mw-page-sub">
    <?php if ($isRollback): ?>
        <span><?= h(t('edit_rollback_notice', '正在编辑历史版本，保存后会生成一条新修订')) ?></span>
    <?php else: ?>
        <span><?php
            $__fileExists = cwPageExists($page);
            if ($content !== '') { echo h(t('edit_modify', '修改已有词条')); }
            elseif ($__fileExists) { echo h(t('edit_unreadable', '词条文件存在但读不出内容，保存会覆盖它')); }
            else { echo h(t('edit_new', '创建新词条')); }
        ?></span>
    <?php endif; ?>
    <span>·</span>
    <span><?= pageStats($content) ?></span>
    <span>·</span>
    <span><?= h(sprintf(t('edit_current_rev', '当前修订 r%d'), (int)$baseRev)) ?></span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab" href="<?= linkTo('view', ['page' => $page]) ?>"><?= h(t('view_entry', '词条')) ?></a>
    <a class="mw-page-tab is-active" href="<?= linkTo('edit', ['page' => $page]) ?>"><?= h(t('edit', '编辑')) ?></a>
    <a class="mw-page-tab" href="<?= linkTo('history', ['page' => $page]) ?>"><?= h(t('history', '历史')) ?></a>
    <span class="mw-page-tabs-spacer"></span>
    <span class="mw-page-tab" style="color:var(--text-muted);cursor:default"><?= h(t('edit_in_progress', '正在编辑中')) ?></span>
</div>

<?php if ($conflict !== null): ?>
    <div class="mw-notice mw-notice-error">
        <div>
            <strong><?= h(t('edit_conflict_title', '编辑冲突：')) ?></strong><?= h(sprintf(t('edit_conflict_detail', '你打开编辑页之后，已经有人保存了新版本（r%d）。'), (int)$conflict['latest'])) ?>
            <?= h(t('edit_conflict_compare', '下面是「站点当前版本」与「你写的内容」的并排对照，确认后再决定怎么处理。')) ?>
        </div>
    </div>

    <?php
    $rows = diffLines($conflict['disk'], $conflict['yours']);
    $pairs = [];
    $pending = [];
    foreach ($rows as $r) {
        if ($r[0] === 'del') { $pending[] = $r[1]; continue; }
        if ($r[0] === 'add') {
            $pairs[] = [$pending ? array_shift($pending) : null, $r[1]];
            continue;
        }
        foreach ($pending as $d) { $pairs[] = [$d, null]; }
        $pending = [];
        $pairs[] = [$r[1], $r[1]];
    }
    foreach ($pending as $d) { $pairs[] = [$d, null]; }
    ?>
    <table class="mw-diff-split">
        <thead>
            <tr>
                <th class="num">#</th>
                <th><?= h(t('edit_site_version', '站点当前版本')) ?></th>
                <th class="num">#</th>
                <th><?= h(t('edit_your_version', '你写的内容')) ?></th>
            </tr>
        </thead>
        <tbody>
        <?php $lnL = 0; $lnR = 0; ?>
        <?php foreach ($pairs as $pair): ?>
            <?php [$a, $b] = $pair; $same = ($a !== null && $b !== null && $a === $b);
            if ($a !== null) { $lnL++; } if ($b !== null) { $lnR++; } ?>
            <tr>
                <td class="num"><?= $a !== null ? $lnL : '' ?></td>
                <td class="<?= $a === null ? 'empty' : ($same ? 'ctx' : 'del') ?>"><?= $a !== null ? '<code>' . h((string)$a) . '</code>' : '' ?></td>
                <td class="num"><?= $b !== null ? $lnR : '' ?></td>
                <td class="<?= $b === null ? 'empty' : ($same ? 'ctx' : 'add') ?>"><?= $b !== null ? '<code>' . h((string)$b) . '</code>' : '' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <form method="post" action="<?= h(linkTo('edit', ['page' => $page])) ?>">
        <?= csrfField() ?>
        <input type="hidden" name="content" value="<?= h($conflict['yours']) ?>">
        <input type="hidden" name="base_rev" value="<?= (int)$conflict['latest'] ?>">
        <input type="hidden" name="force" value="1">
        <div class="mw-field">
            <label><?= h(t('edit_summary', '编辑摘要')) ?></label>
            <input class="mw-input" name="summary" maxlength="200" value="<?= h($summary) ?>">
        </div>
        <div class="mw-btn-row">
            <button class="mw-btn mw-btn-primary" type="submit" name="action" value="save"><?= h(t('edit_use_mine', '用我的版本覆盖保存')) ?></button>
            <a class="mw-btn" href="<?= h(linkTo('edit', ['page' => $page])) ?>"><?= h(t('edit_discard', '丢弃我的修改')) ?></a>
            <a class="mw-btn" href="<?= h(linkTo('diff', ['page' => $page, 'from' => (string)$conflict['latest'], 'to' => 'cur'])) ?>"><?= h(t('edit_view_diff', '只查看差异')) ?></a>
        </div>
    </form>

<?php else: ?>

<?= cwLintPanel($cwLintIssues) ?>

<?php if ($filterError !== ''): ?>
<div class="mw-notice mw-notice-warning">
    <div><strong><?= h(t('edit_not_saved', '没有保存。')) ?></strong><?= h($filterError) ?><?= h(t('edit_not_saved_hint', '你写的内容还在下面的编辑框里，改完再存一次即可。')) ?></div>
</div>
<?php endif; ?>

<div class="mw-notice">
    <div><?= h(sprintf(t('edit_editing_notice', '正在编辑词条「%s」，保存后旧版本自动归档到修订历史。'), $page)) ?>
    <?= h(t('edit_draft_notice', '编辑框内容每 10 秒存一份浏览器本地草稿，误关页面可恢复。')) ?></div>
</div>

<form method="post" action="<?= linkTo('edit', ['page' => $page]) ?>" id="editform">
    <?= csrfField() ?>
    <input type="hidden" name="base_rev" value="<?= (int)$baseRev ?>">
    <?php if ($sectionNo > 0): ?>
    <input type="hidden" name="section_no" value="<?= $sectionNo ?>">
    <?php endif; ?>
    <div class="mw-edittoolbar">
        <button type="button" class="mw-tool" title="<?= h(t('edit_bold_t', '粗体 Ctrl+B')) ?>" onclick="wrapSel(&quot;'''&quot;, &quot;'''&quot;)"><?= cwIcon('bold-a') ?><b>B</b></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_italic_t', '斜体 Ctrl+I')) ?>" onclick="wrapSel(&quot;''&quot;, &quot;''&quot;)"><?= cwIcon('italic-a') ?><i>I</i></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_strike_t', '删除线')) ?>" onclick="wrapSel('&lt;s&gt;', '&lt;/s&gt;')"><?= cwIcon('strikethrough-a') ?><s>S</s></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_h2_t', '二级标题')) ?>" onclick="wrapSel('== ', ' ==')">H2</button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_h3_t', '三级标题')) ?>" onclick="wrapSel('=== ', ' ===')">H3</button>
        <span class="mw-tool-sep"></span>
        <button type="button" class="mw-tool" title="<?= h(t('edit_internal_link_t', '内部链接')) ?>" onclick="insertLink()"><?= cwIcon('link') ?><?= h(t('edit_internal_link', '内链')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_external_link_t', '外部链接')) ?>" onclick="insertExtLink()"><?= cwIcon('linkExternal-ltr') ?><?= h(t('edit_external_link', '外链')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_image_t', '嵌入图片')) ?>" onclick="insertFile()"><?= cwIcon('image') ?><?= h(t('edit_image', '图片')) ?></button>
        <span class="mw-tool-sep"></span>
        <button type="button" class="mw-tool" title="<?= h(t('edit_bullet_t', '无序列表')) ?>" onclick="prefixLines('* ')"><?= cwIcon('listBullet-ltr') ?><?= h(t('edit_bullet', '无序')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_numbered_t', '有序列表')) ?>" onclick="prefixLines('# ')"><?= cwIcon('listNumbered-ltr') ?><?= h(t('edit_numbered', '有序')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_table_t', '插入表格')) ?>" onclick="insertTable()"><?= cwIcon('table') ?><?= h(t('edit_table', '表格')) ?></button>
        <span class="mw-tool-sep"></span>
        <button type="button" class="mw-tool" title="<?= h(t('edit_note_t', '提示框')) ?>" onclick="wrapSel('&lt;note&gt;', '&lt;/note&gt;')"><?= h(t('edit_note', '提示')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_warning_t', '警告框')) ?>" onclick="wrapSel('&lt;warning&gt;', '&lt;/warning&gt;')"><?= h(t('edit_warning', '警告')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_quote_t', '引用块')) ?>" onclick="wrapSel('&lt;quote&gt;', '&lt;/quote&gt;')"><?= cwIcon('quotes-ltr') ?><?= h(t('edit_quote', '引用')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_code_t', '代码块')) ?>" onclick="wrapSel('&lt;code&gt;', '&lt;/code&gt;')"><?= cwIcon('code') ?><?= h(t('edit_code', '代码')) ?></button>
        <span class="mw-tool-sep"></span>
        <button type="button" class="mw-tool" title="<?= h(t('edit_footnote_t', '脚注')) ?>" onclick="insertRef()"><?= cwIcon('references-ltr') ?><?= h(t('edit_footnote', '脚注')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_signature_t', '签名')) ?>" onclick="wrapSel('~~~~', '')"><?= cwIcon('signature-ltr') ?><?= h(t('edit_signature', '签名')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_nowiki_t', '不解析')) ?>" onclick="wrapSel('&lt;nowiki&gt;', '&lt;/nowiki&gt;')">nowiki</button>
        <span class="mw-tool-sep"></span>
        <button type="button" class="mw-tool" title="<?= h(t('edit_category_t', '插入分类 [[Category:分类名]]')) ?>" onclick="insertCategory()"><?= h(t('edit_category', '分类')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_template_t', '插入模板调用')) ?>" onclick="insertTemplateCall()"><?= h(t('edit_template', '模板')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_gallery_t', '插入画廊')) ?>" onclick="insertGallery()"><?= h(t('edit_gallery', '画廊')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_collapse_t', '插入折叠块')) ?>" onclick="insertCollapse()"><?= h(t('edit_collapse', '折叠')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_math_t', '插入公式')) ?>" onclick="insertMath()"><?= h(t('edit_math', '公式')) ?></button>
        <span class="mw-tool-sep"></span>
        <button type="button" class="mw-tool" title="<?= h(t('edit_find_t', '查找替换 Ctrl+F')) ?>" onclick="openFindPanel()"><?= h(t('edit_find', '查找')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_symbols_t', '插入特殊字符')) ?>" onclick="openCharPanel()"><?= h(t('edit_symbols', '符号')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_fullwidth_t', '把全角标点转半角')) ?>" onclick="cleanFullWidth()"><?= h(t('edit_fullwidth', '全角')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_fullscreen_t', '全屏编辑')) ?>" onclick="toggleFullscreen()" id="btn-fullscreen"><?= h(t('edit_fullscreen', '全屏')) ?></button>
        <span class="mw-tool-sep"></span>
        <button type="button" class="mw-tool" title="<?= h(t('edit_undo_t', '撤销上一步')) ?>" onclick="editorUndo()"><?= h(t('edit_undo', '撤销')) ?></button>
        <button type="button" class="mw-tool" title="<?= h(t('edit_redo_t', '重做上一步')) ?>" onclick="editorRedo()"><?= h(t('edit_redo', '重做')) ?></button>
    </div>

    <textarea class="mw-textarea with-toolbar" name="content" id="editor" spellcheck="false"
              placeholder="<?= h(t('edit_placeholder', "在此输入词条内容。== 标题 == 建章节，'''粗体'''、''斜体''，[[词条]] 内链，[[File:文件名.png|右|1]] 嵌图，* / ** 列表，{| 表格 |}，<ref>脚注</ref>。")) ?>"><?= h($content) ?></textarea>

    <div id="syntax-live" class="mw-syntax-live" style="display:none;"></div>

    <div class="mw-editor-status">
        <span id="stat-chars">0 <?= h(t('edit_chars_unit', '字')) ?></span>
        <span>·</span>
        <span id="stat-lines">0 <?= h(t('edit_lines_unit', '行')) ?></span>
        <span>·</span>
        <span id="stat-saved"><?= h(t('edit_draft_unsaved', '草稿：未保存')) ?></span>
        <span class="mw-editor-status-spacer"></span>
        <span class="mw-cell-note"><?= h(t('edit_status_hint', 'Tab 缩进 · Ctrl+B 粗体 · Ctrl+I 斜体 · Ctrl+S 预览')) ?></span>
    </div>

    <div id="find-panel" class="mw-tool-panel" style="display:none;">
        <div class="mw-tool-panel-row">
            <label for="find-needle"><?= h(t('edit_find', '查找')) ?></label>
            <input class="mw-input" id="find-needle" type="text" placeholder="<?= h(t('edit_find_ph', '要查找的文字')) ?>">
            <label for="find-repl"><?= h(t('edit_replace', '替换为')) ?></label>
            <input class="mw-input" id="find-repl" type="text" placeholder="<?= h(t('edit_replace_ph', '留空则不替换')) ?>">
        </div>
        <div class="mw-tool-panel-row">
            <label class="mw-check"><input class="mw-check-input" id="find-regex" type="checkbox"> <?= h(t('edit_regex', '正则')) ?></label>
            <label class="mw-check"><input class="mw-check-input" id="find-case" type="checkbox"> <?= h(t('edit_case', '区分大小写')) ?></label>
            <span class="mw-tool-panel-spacer"></span>
            <button type="button" class="mw-btn mw-btn-sm" onclick="findNext()"><?= h(t('edit_find_next', '查下一个')) ?></button>
            <button type="button" class="mw-btn mw-btn-sm" onclick="replaceOne()"><?= h(t('edit_replace_one', '替换一处')) ?></button>
            <button type="button" class="mw-btn mw-btn-sm" onclick="replaceAll()"><?= h(t('edit_replace_all', '全部替换')) ?></button>
            <button type="button" class="mw-btn mw-btn-sm" onclick="closeFindPanel()"><?= h(t('edit_close', '关闭')) ?></button>
        </div>
        <div class="mw-cell-note" id="find-result"></div>
    </div>

    <div id="char-panel" class="mw-tool-panel" style="display:none;">
        <div class="mw-tool-panel-row mw-char-grid">
            <?php foreach ([
                '，' => '全角逗号', '。' => '句号', '、' => '顿号', '：' => '冒号', '；' => '分号',
                '“' => '左引号', '”' => '右引号', '‘' => '左单引', '’' => '右单引', '（' => '左括号',
                '）' => '右括号', '《' => '书名号', '》' => '书名号', '—' => '破折号', '·' => '中点',
                '→' => '箭头', '←' => '箭头', '↑' => '箭头', '↓' => '箭头', '×' => '乘号',
                '≠' => '不等', '≤' => '小于等于', '≥' => '大于等于', '∞' => '无穷', '√' => '根号',
                '∑' => '求和', '∫' => '积分', '≈' => '约等', '±' => '正负', '°' => '度',
            ] as $ch => $label): ?>
                <button type="button" class="mw-char" title="<?= h($label) ?>"
                        onclick="insertChar(<?= json_encode($ch) ?>)"><?= h($ch) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="mw-tool-panel-row">
            <span class="mw-cell-note"><?= h(t('edit_char_hint', '点一下插入到光标处。')) ?></span>
            <span class="mw-tool-panel-spacer"></span>
            <button type="button" class="mw-btn mw-btn-sm" onclick="closeCharPanel()"><?= h(t('edit_close', '关闭')) ?></button>
        </div>
    </div>

    <div class="mw-field">
        <label for="summary"><?= h(t('edit_summary', '编辑摘要')) ?></label>
        <input class="mw-input" id="summary" name="summary" type="text"
               value="<?= h($summary) ?>" placeholder="<?= h(t('edit_summary_ph', '简要说明本次修改（选填）')) ?>" maxlength="200">
    </div>

    <div class="mw-btn-row">
        <?= cwCaptchaWidget() ?>
        <button type="submit" name="action" value="save" class="mw-btn mw-btn-primary"><?= h(t('edit_save_page', '保存页面')) ?></button>
        <button type="submit" name="action" value="preview" class="mw-btn"><?= h(t('preview', '预览')) ?></button>
        <label style="margin-left:10px;font-size:12px;color:#666;user-select:none;">
            <input type="checkbox" name="blank_ok" value="1"> <?= h(t('edit_blank_confirm', '确认清空')) ?>
        </label>
        <a class="mw-btn" href="<?= linkTo('view', ['page' => $page]) ?>"><?= h(t('cancel', '取消')) ?></a>
        <button type="button" class="mw-btn" onclick="clearDraft()"><?= h(t('edit_clear_draft', '清除本地草稿')) ?></button>
        <span class="mw-hint"><?= h(t('edit_save_hint', '保存后旧版本自动写入修订历史。')) ?></span>
    </div>
</form>

<?php if ($preview !== ''): ?>
    <h2 style="font-size:17px;margin:26px 0 12px;"><?= h(t('edit_preview_title', '预览（未保存）')) ?></h2>
    <?= buildTOC($preview) ?>
    <article class="mw-article mw-preview-box" style="padding:16px;border:1px solid var(--border-light);border-radius:3px;background:var(--bg-subtle)">
        <?= renderWikiText($preview) ?>
    </article>
    <form method="post" action="<?= h(linkTo('edit', ['page' => $page])) ?>" style="margin-top:10px">
        <?= csrfField() ?>
        <input type="hidden" name="content" value="<?= h($preview) ?>">
        <input type="hidden" name="base_rev" value="<?= (int)$baseRev ?>">
        <button class="mw-btn mw-btn-primary" type="submit" name="action" value="save"><?= h(t('edit_confirm_save', '确认保存这个版本')) ?></button>
    </form>
    <p class="mw-cell-note"><?= h(t('edit_preview_note', '预览不写磁盘；点「确认保存」才生成新修订。')) ?></p>
<?php endif; ?>

<?php endif; ?>

<script>
(function () {
    const ta = document.getElementById('editor');
    if (!ta) return;
    const draftKey = 'cwdraft:' + <?= json_encode($page) ?>;
    const undoStack = [], redoStack = [];

    function snapshot() {
        undoStack.push({ v: ta.value, s: ta.selectionStart, e: ta.selectionEnd });
        if (undoStack.length > 60) undoStack.shift();
        redoStack.length = 0;
    }
    window.editorUndo = function () {
        if (!undoStack.length) return;
        redoStack.push({ v: ta.value, s: ta.selectionStart, e: ta.selectionEnd });
        const p = undoStack.pop();
        ta.value = p.v; ta.selectionStart = p.s; ta.selectionEnd = p.e;
        ta.focus(); updateStat();
    };
    window.editorRedo = function () {
        if (!redoStack.length) return;
        undoStack.push({ v: ta.value, s: ta.selectionStart, e: ta.selectionEnd });
        const p = redoStack.pop();
        ta.value = p.v; ta.selectionStart = p.s; ta.selectionEnd = p.e;
        ta.focus(); updateStat();
    };

    window.wrapSel = function (before, after) {
        snapshot();
        const s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
        ta.value = v.slice(0, s) + before + v.slice(s, e) + after + v.slice(e);
        ta.focus();
        ta.selectionStart = s + before.length;
        ta.selectionEnd = e + before.length;
        updateStat();
    };

    window.prefixLines = function (prefix) {
        snapshot();
        const s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
        const lineStart = v.lastIndexOf('\n', s - 1) + 1;
        const seg = v.slice(lineStart, e);
        ta.value = v.slice(0, lineStart) + seg.split('\n').map(l => prefix + l).join('\n') + v.slice(e);
        ta.focus(); updateStat();
    };

    window.insertLink = async function () {
        const t = await cwPrompt(<?= json_encode(t('edit_prompt_link', '要链接的词条名称：')) ?>, '', <?= json_encode(t('edit_internal_link', '内部链接')) ?>);
        if (!t) return;
        const label = await cwPrompt(<?= json_encode(t('edit_prompt_link_label', '显示文字（留空则同词条名）：')) ?>, '', <?= json_encode(t('edit_prompt_link_label_title', '显示的词条名')) ?>);
        wrapSel('[[' + t + (label ? '|' + label : '') + ']]', '');
    };
    window.insertExtLink = async function () {
        const u = await cwPrompt(<?= json_encode(t('edit_prompt_ext', '外部链接地址（http/https）：')) ?>, 'https://', <?= json_encode(t('edit_external_link', '外部链接')) ?>);
        if (!u) return;
        if (!/^https?:/i.test(u)) { await cwAlert(<?= json_encode(t('edit_alert_http', '只接受 http 或 https 地址')) ?>); return; }
        const label = await cwPrompt(<?= json_encode(t('edit_prompt_ext_label', '显示文字（留空显示网址）：')) ?>, '', <?= json_encode(t('edit_prompt_ext_label_title', '显示的链接文字')) ?>);
        wrapSel(label ? '[' + u + ' ' + label + ']' : u, '');
    };
    window.insertFile = async function () {
        const n = await cwPrompt(<?= json_encode(t('edit_prompt_file', '图片文件名（如 example.png）：')) ?>, '', <?= json_encode(t('edit_image_t', '嵌入图片')) ?>);
        if (!n) return;
        const align = await cwPrompt(<?= json_encode(t('edit_prompt_align', '对齐：左 / 右 / 留空（默认）')) ?>, <?= json_encode(t('edit_prompt_align_right', '右')) ?>, <?= json_encode(t('edit_prompt_align_title', '图片对齐')) ?>);
        wrapSel('[[File:' + n + (align ? '|' + align : '') + '|1]]', '');
    };
    window.insertTable = function () {
        snapshot();
        const tpl = '{|\n! 列一 !! 列二\n|-\n| 甲 || 乙\n|-\n| 丙 || 丁\n|}';
        const s = ta.selectionStart;
        ta.value = ta.value.slice(0, s) + tpl + ta.value.slice(ta.selectionEnd);
        ta.focus(); updateStat();
    };
    window.insertRef = async function () {
        const t = await cwPrompt(<?= json_encode(t('edit_prompt_footnote', '脚注内容：')) ?>, '', <?= json_encode(t('edit_footnote_t', '插入脚注')) ?>);
        if (!t) return;
        wrapSel('<ref>' + t + '</ref>', '');
    };

    function updateStat() {
        const v = ta.value;
        const c = document.getElementById('stat-chars');
        const l = document.getElementById('stat-lines');
        if (c) c.textContent = v.replace(/\s/g, '').length + <?= json_encode(t('edit_chars_unit', '字')) ?>;
        if (l) l.textContent = (v ? v.split('\n').length : 0) + <?= json_encode(t('edit_lines_unit', '行')) ?>;
    }
    ta.addEventListener('input', updateStat);
    updateStat();

    const savedEl = document.getElementById('stat-saved');
    function saveDraft() {
        try {
            localStorage.setItem(draftKey, JSON.stringify({ v: ta.value, t: Date.now() }));
            if (savedEl) savedEl.textContent = <?= json_encode(t('edit_draft_prefix', '草稿：')) ?> + new Date().toLocaleTimeString();
        } catch (e) {}
    }
    setInterval(saveDraft, 10000);
    window.clearDraft = function () {
        try { localStorage.removeItem(draftKey); } catch (e) {}
        if (savedEl) savedEl.textContent = <?= json_encode(t('edit_draft_cleared', '草稿：已清除')) ?>;
    };
    try {
        const raw = localStorage.getItem(draftKey);
        if (raw) {
            const d = JSON.parse(raw);
            if (d && d.v && d.v !== ta.value) {
                cwConfirm(<?= json_encode(t('edit_restore_prefix', '发现 ')) ?> + new Date(d.t).toLocaleString() + <?= json_encode(t('edit_restore_suffix', ' 的本地草稿，要恢复吗？')) ?>, <?= json_encode(t('edit_restore_title', '恢复草稿')) ?>)
                    .then(function (yes) {
                        if (yes) { ta.value = d.v; updateStat(); }
                    });
            }
        }
    } catch (e) {}

    ta.addEventListener('keydown', function (e) {
        if (e.key === 'Tab') {
            e.preventDefault();
            snapshot();
            const s = ta.selectionStart, en = ta.selectionEnd;
            ta.value = ta.value.slice(0, s) + '  ' + ta.value.slice(en);
            ta.selectionStart = ta.selectionEnd = s + 2;
            return;
        }
        if (!(e.ctrlKey || e.metaKey)) return;
        const k = e.key.toLowerCase();
        if (k === 'b') { e.preventDefault(); wrapSel("'''", "'''"); }
        else if (k === 'i') { e.preventDefault(); wrapSel("''", "''"); }
        else if (k === 'k') { e.preventDefault(); insertLink(); }
        else if (k === 'f') { e.preventDefault(); openFindPanel(); }
        else if (k === 's') {
            e.preventDefault();
            const btn = document.querySelector('#editform button[value="preview"]');
            if (btn) btn.click();
        }
    });

    const sec = <?= json_encode($section) ?>;
    if (sec) {
        const marker = '== ' + sec + ' ==';
        const idx = ta.value.indexOf(marker);
        if (idx >= 0) {
            ta.focus();
            ta.setSelectionRange(idx, idx + marker.length);
            ta.scrollTop = Math.max(0, (ta.value.slice(0, idx).split('\n').length - 3) * 21);
        }
    }

    

    function replaceSelection(text, keepSel) {
        snapshot();
        const s = ta.selectionStart, e = ta.selectionEnd;
        ta.value = ta.value.slice(0, s) + text + ta.value.slice(e);
        ta.focus();
        if (keepSel) { ta.selectionStart = ta.selectionEnd = s + text.length; }
        updateStat();
    }

    window.insertChar = function (ch) { replaceSelection(ch, true); };

    window.insertCategory = async function () {
        const c = await cwPrompt(<?= json_encode(t('edit_prompt_category', '分类名（不需要写「Category:」前缀）：')) ?>, '', <?= json_encode(t('edit_category_t', '插入分类')) ?>);
        if (!c) return;
        wrapSel('\n[[Category:' + c + ']]', '\n');
    };

    window.insertTemplateCall = async function () {
        const t = await cwPrompt(<?= json_encode(t('edit_prompt_template', '模板名（如「引用框」）：')) ?>, '', <?= json_encode(t('edit_template_t', '插入模板调用')) ?>);
        if (!t) return;
        const p1 = await cwPrompt(<?= json_encode(t('edit_prompt_param', '参数 1（留空则不带参数）：')) ?>, '', <?= json_encode(t('edit_prompt_param_title', '模板参数')) ?>);
        wrapSel('{{' + t + (p1 ? '|' + p1 : '') + '}}', '');
    };

    window.insertGallery = function () {
        wrapSel('<gallery>\n文件名1.png|说明一\n文件名2.png|说明二\n</gallery>', '');
    };

    window.insertCollapse = async function () {
        const title = await cwPrompt(<?= json_encode(t('edit_prompt_collapse', '折叠块的标题：')) ?>, <?= json_encode(t('edit_prompt_collapse_default', '展开查看')) ?>, <?= json_encode(t('edit_collapse_t', '插入折叠块')) ?>);
        wrapSel('<collapse title="' + (title || <?= json_encode(t('edit_prompt_collapse_default', '展开查看')) ?>) + '">\n折叠起来的内容\n</collapse>', '');
    };

    window.insertMath = async function () {
        const f = await cwPrompt(<?= json_encode(t('edit_prompt_math', '公式内容（如 E = mc^2）：')) ?>, '', <?= json_encode(t('edit_math_t', '插入公式')) ?>);
        if (!f) return;
        wrapSel('<math>' + f + '</math>', '');
    };

    window.cleanFullWidth = async function () {
        const map = { '，': ',', '。': '.', '、': ',', '：': ':', '；': ';', '（': '(', '）': ')',
                      '“': '"', '”': '"', '‘': "'", '’': "'", '《': '<', '》': '>', '！': '!', '？': '?' };
        const before = ta.value;
        let after = before;
        Object.keys(map).forEach(function (k) { after = after.split(k).join(map[k]); });
        if (after === before) { await cwAlert(<?= json_encode(t('edit_alert_no_fullwidth', '没有需要转换的全角标点')) ?>); return; }
        snapshot();
        ta.value = after;
        updateStat();
        await cwAlert(<?= json_encode(t('edit_alert_fullwidth_done', '已转换全角标点。如果只想改个别地方，按「撤销」退回。')) ?>, <?= json_encode(t('edit_alert_fullwidth_title', '标点已转换')) ?>);
    };

    window.toggleFullscreen = function () {
        const on = document.body.classList.toggle('mw-editor-fullscreen');
        const btn = document.getElementById('btn-fullscreen');
        if (btn) btn.textContent = on ? <?= json_encode(t('edit_exit_fullscreen', '退出全屏')) ?> : <?= json_encode(t('edit_fullscreen', '全屏')) ?>;
        ta.focus();
    };

    
    let findState = { index: 0 };

    window.openFindPanel = function () {
        const p = document.getElementById('find-panel');
        if (p) { p.style.display = 'block'; document.getElementById('find-needle').focus(); }
    };
    window.closeFindPanel = function () {
        const p = document.getElementById('find-panel');
        if (p) p.style.display = 'none';
    };
    function findResult(msg) {
        const el = document.getElementById('find-result');
        if (el) el.textContent = msg;
    }
    function buildFindRe() {
        const needle = document.getElementById('find-needle').value;
        if (!needle) { findResult(<?= json_encode(t('edit_find_need', '请先填写查找内容')) ?>); return null; }
        const useRe = document.getElementById('find-regex').checked;
        const useCase = document.getElementById('find-case').checked;
        try {
            const src = useRe ? needle : needle.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            return new RegExp(src, useCase ? 'g' : 'gi');
        } catch (e) {
            findResult(<?= json_encode(t('edit_find_regex_error', '正则表达式有误：')) ?> + e.message);
            return null;
        }
    }
    window.findNext = function () {
        const re = buildFindRe();
        if (!re) return;
        const v = ta.value;
        re.lastIndex = 0;
        let m, list = [];
        while ((m = re.exec(v)) !== null) {
            list.push([m.index, m.index + m[0].length]);
            if (m.index === re.lastIndex) re.lastIndex++;
            if (list.length > 5000) break;
        }
        if (!list.length) { findResult(<?= json_encode(t('edit_find_none', '没有找到')) ?>); return; }

        let pos = findState.index % list.length;
        const hit = list[pos];
        findState.index = pos + 1;
        ta.focus();
        ta.setSelectionRange(hit[0], hit[1]);
        const lineNo = v.slice(0, hit[0]).split('\n').length;
        findResult(<?= json_encode(t('edit_find_pos_prefix', '第 ')) ?> + (pos + 1) + ' / ' + list.length + <?= json_encode(t('edit_find_pos_mid', ' 处，位于第 ')) ?> + lineNo + <?= json_encode(t('edit_find_pos_suffix', ' 行')) ?>);

        const approx = v.slice(0, hit[0]).split('\n').length;
        ta.scrollTop = Math.max(0, (approx - 4) * 21);
    };
    window.replaceOne = function () {
        const re = buildFindRe();
        if (!re) return;
        const repl = document.getElementById('find-repl').value;
        const s = ta.selectionStart, e = ta.selectionEnd;
        const sel = ta.value.slice(s, e);
        re.lastIndex = 0;
        if (re.test(sel)) {
            snapshot();
            ta.value = ta.value.slice(0, s) + sel.replace(re, repl) + ta.value.slice(e);
            updateStat();
            findResult(<?= json_encode(t('edit_replace_one_done', '已替换 1 处')) ?>);
        } else {
            findNext();
            findResult(<?= json_encode(t('edit_replace_miss', '光标处不是匹配内容，已跳到下一个')) ?>);
        }
    };
    window.replaceAll = function () {
        const re = buildFindRe();
        if (!re) return;
        const repl = document.getElementById('find-repl').value;
        const before = ta.value;
        const after = before.replace(re, repl);
        if (after === before) { findResult(<?= json_encode(t('edit_replace_none', '没有可替换的内容')) ?>); return; }
        const n = (before.match(re) || []).length;
        snapshot();
        ta.value = after;
        updateStat();
        findResult(<?= json_encode(t('edit_replace_prefix', '已替换 ')) ?> + n + <?= json_encode(t('edit_replace_suffix', ' 处')) ?>);
    };

    
    window.openCharPanel = function () {
        const p = document.getElementById('char-panel');
        if (p) p.style.display = 'block';
    };
    window.closeCharPanel = function () {
        const p = document.getElementById('char-panel');
        if (p) p.style.display = 'none';
    };

    
    const liveEl = document.getElementById('syntax-live');
    let liveTimer = null, liveSeq = 0;
    const csrfValue = <?= json_encode(csrfToken()) ?>;
    const ajaxUrl = <?= json_encode(linkTo('syntaxajax')) ?>;

    function renderLive(result) {
        if (!liveEl) return;
        if (!result || !result.ok) { liveEl.style.display = 'none'; return; }
        const issues = result.issues || [];
        if (!issues.length) {
            liveEl.className = 'mw-syntax-live is-ok';
            liveEl.textContent = <?= json_encode(t('edit_lint_ok', '语法检查：没有发现问题')) ?>;
            liveEl.style.display = 'block';
            return;
        }
        const counts = result.counts || {};
        liveEl.className = 'mw-syntax-live is-bad';
        liveEl.innerHTML = '';
        const head = document.createElement('div');
        head.className = 'mw-syntax-live-head';
        head.textContent = <?= json_encode(t('edit_lint_head', '语法检查：错误 ')) ?> + (counts.error || 0) + <?= json_encode(t('edit_lint_warn', ' 条，警告 ')) ?> + (counts.warn || 0) + <?= json_encode(t('edit_lint_end', ' 条')) ?>;
        liveEl.appendChild(head);
        const ul = document.createElement('ul');
        ul.className = 'mw-syntax-live-list';
        issues.slice(0, 6).forEach(function (it) {
            const li = document.createElement('li');
            li.textContent = <?= json_encode(t('edit_lint_line', '第 ')) ?> + it.line + <?= json_encode(t('edit_lint_line_mid', ' 行 · ')) ?> + it.code + ' · ' + it.message;
            ul.appendChild(li);
        });
        liveEl.appendChild(ul);
        liveEl.style.display = 'block';
    }

    function runLiveCheck() {
        if (!ta.value) { if (liveEl) liveEl.style.display = 'none'; return; }
        const seq = ++liveSeq;
        const body = new URLSearchParams();
        body.set('text', ta.value);
        fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrfValue, 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); })
          .then(function (d) { if (seq === liveSeq) renderLive(d); })
          .catch(function () {  });
    }

    ta.addEventListener('input', function () {
        if (liveTimer) clearTimeout(liveTimer);
        liveTimer = setTimeout(runLiveCheck, 900);
    });

    if (ta.value) setTimeout(runLiveCheck, 1200);

})();
</script>

<script>
(function () {
    var ta = document.getElementById('editor');
    var form = document.getElementById('editform') || (ta ? ta.closest('form') : null);
    if (!ta || !form) return;

    var key = 'cw-draft:' + <?= json_encode((string)$page) ?> + ':' + <?= (int)$sectionNo ?>;
    var timer = null;

    function save() {
        try {
            localStorage.setItem(key, JSON.stringify({ text: ta.value, time: Date.now() }));
        } catch (e) {  }
    }

    function load() {
        try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { return null; }
    }

    function clear() {
        try { localStorage.removeItem(key); } catch (e) {}
    }

    function banner(draft) {
        var bar = document.createElement('div');
        bar.className = 'cw-draft-bar';
        bar.style.cssText = 'margin:8px 0;padding:8px 10px;border:1px solid rgba(0,0,0,.15);border-radius:6px;font-size:13px;display:flex;gap:10px;align-items:center;flex-wrap:wrap';
        var t = new Date(draft.time);
        var txt = document.createElement('span');
        txt.textContent = <?= json_encode(t('edit_draft_older_prefix', '发现本地草稿（')) ?> + t.toLocaleString() + <?= json_encode(t('edit_draft_older_suffix', '），和当前正文不一致。')) ?>;
        var use = document.createElement('button');
        use.type = 'button';
        use.textContent = <?= json_encode(t('edit_restore_title', '恢复草稿')) ?>;
        use.addEventListener('click', function () { ta.value = draft.text; bar.remove(); save(); });
        var drop = document.createElement('button');
        drop.type = 'button';
        drop.textContent = <?= json_encode(t('edit_discard_short', '丢弃')) ?>;
        drop.addEventListener('click', function () { clear(); bar.remove(); });
        bar.appendChild(txt); bar.appendChild(use); bar.appendChild(drop);
        ta.parentNode.insertBefore(bar, ta);
    }

    var d = load();
    if (d && typeof d.text === 'string' && d.text !== '' && d.text !== ta.value) {
        banner(d);
    }

    ta.addEventListener('input', function () {
        if (timer) clearTimeout(timer);
        timer = setTimeout(save, 800);
    });

    form.addEventListener('submit', clear);
})();
</script>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
