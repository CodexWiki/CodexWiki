<?php
require_once __DIR__ . '/comments_db.php';
function cwHomeCommentsIsHome(string $page): bool
{
    $page = trim($page);
    return $page === '' || $page === 'home' || $page === '首页';
}

function cwHomeCommentsCanonicalPage(string $page): string
{
    return cwHomeCommentsIsHome($page) ? '首页' : trim($page);
}

function cwHomeCommentsPageKey(string $page): string
{
    return hash('sha256', cwHomeCommentsCanonicalPage($page));
}

function cwHomeCommentsRootDir(): string
{
    return CODEX_ROOT . '/Data/Comments';
}

function cwHomeCommentsDir(string $page = 'home'): string
{
    return cwHomeCommentsRootDir() . '/' . cwHomeCommentsPageKey($page);
}

function cwHomeCommentsFile(string $page = 'home'): string
{
    return cwHomeCommentsDir($page) . '/comments.json';
}

function cwHomeCommentsReadRaw(string $page = 'home'): array
{
    if (cwCommentsDbMode()) {
        return cwCommentsDbPageRead(cwHomeCommentsCanonicalPage($page));
    }
    $file = cwHomeCommentsFile($page);
    if (!cwJsonStoreExists($file)) { return []; }
    $data = cwReadJson($file);
    return is_array($data['comments'] ?? null) ? $data['comments'] : [];
}

function cwHomeCommentsRead(string $page = 'home'): array
{
    return cwHomeCommentsReadRaw($page);
}

function cwHomeCommentsSave(array $comments, string $page = 'home'): bool
{
    if (cwCommentsDbMode()) {
        return cwCommentsDbPageReplace(cwHomeCommentsCanonicalPage($page), $comments);
    }
    @mkdir(cwHomeCommentsRootDir(), 0700, true);
    @mkdir(cwHomeCommentsDir($page), 0700, true);
    @chmod(cwHomeCommentsRootDir(), 0700);
    @chmod(cwHomeCommentsDir($page), 0700);
    return cwSaveJson(cwHomeCommentsFile($page), [
        'page' => cwHomeCommentsCanonicalPage($page),
        'sha256' => cwHomeCommentsPageKey($page),
        'comments' => array_values($comments),
    ]);
}

function cwHomeCommentsDepth(array $comments, int $id): int
{
    $byId = [];
    foreach ($comments as $c) { $byId[(int)($c['id'] ?? 0)] = $c; }
    $depth = -1;
    $guard = 0;
    while ($id > 0 && isset($byId[$id]) && $guard < count($byId)) {
        $depth++;
        $id = (int)($byId[$id]['parent'] ?? 0);
        $guard++;
    }
    return ($id === 0 && $depth >= 0) ? $depth : 99;
}

function cwHomeCommentsAdd(string $user, string $text, int $parent = 0, string $page = 'home'): bool
{
    $text = trim($text);
    $maxLen = 200;
    if ($text === '' || mb_strlen($text, 'UTF-8') > $maxLen) { return false; }
    $comments = cwHomeCommentsRead($page);
    if ($parent > 0) {
        $parentComment = null;
        foreach ($comments as $c) { if ((int)($c['id'] ?? 0) === $parent) { $parentComment = $c; break; } }
        if ($parentComment === null) { return false; }
        $parentDepth = cwHomeCommentsDepth($comments, $parent);
        if ($parentDepth >= 2) { return false; }
        $replyLimit = $parentDepth === 0 ? 100 : 10;
        $childCount = 0;
        foreach ($comments as $c) {
            if ((int)($c['parent'] ?? 0) === $parent) { $childCount++; }
        }
        if ($childCount >= $replyLimit) { return false; }
    }
    $next = 1;
    foreach ($comments as $c) { $next = max($next, (int)($c['id'] ?? 0) + 1); }
    $comments[] = [
        'id' => $next,
        'parent' => $parent > 0 ? $parent : 0,
        'user' => $user,
        'uid' => cwUserUid($user),
        'time' => date('Y-m-d H:i:s'),
        'text' => $text,
    ];
    return cwHomeCommentsSave($comments, $page);
}

function cwHomeCommentsDelete(string $user, int $cid, string $page = 'home'): bool
{
    if ($cid <= 0) { return false; }
    $comments = cwHomeCommentsRead($page);
    $target = null;
    foreach ($comments as $c) { if ((int)($c['id'] ?? 0) === $cid) { $target = $c; break; } }
    if ($target === null) { return false; }
    $isModerator = function_exists('can') && can('moderate');
    if (!$isModerator && (string)($target['user'] ?? '') !== $user) { return false; }
    $remove = [$cid => true];
    do {
        $changed = false;
        foreach ($comments as $c) {
            $id = (int)($c['id'] ?? 0);
            $parent = (int)($c['parent'] ?? 0);
            if (!isset($remove[$id]) && isset($remove[$parent])) { $remove[$id] = true; $changed = true; }
        }
    } while ($changed);
    $left = [];
    foreach ($comments as $c) {
        if (!isset($remove[(int)($c['id'] ?? 0)])) { $left[] = $c; }
    }
    return cwHomeCommentsSave($left, $page);
}

function cwHomeCommentsPageUrl(string $page): string
{
    return cwHomeCommentsIsHome($page) ? linkTo('home') : linkTo('view', ['page' => $page]);
}

function cwHomeCommentsHandlePost(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && (string)($_GET['ajax'] ?? '') === 'replies') {
        cwHomeCommentsAjaxReplies();
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && (string)($_GET['ajax'] ?? '') === 'stat') {
        cwHomeCommentsAjaxStat();
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && (string)($_GET['download'] ?? '') === '1') {
        cwHomeCommentsDownload();
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { return; }
    if (!isLoggedIn()) { requireLogin(cwSafeRefererNext()); }
    if (!csrfCheck()) { http_response_code(403); echo 'forbidden'; exit; }
    $user = (string)($_SESSION['user'] ?? '');
    $page = trim((string)($_POST['page'] ?? 'home'));
    if ($page === '') { $page = 'home'; }
    $action = (string)($_POST['action'] ?? 'comment');
    if ($action === 'delete') {
        cwHomeCommentsDelete($user, (int)($_POST['post_id'] ?? $_POST['cid'] ?? 0), $page);
    } else {
        cwHomeCommentsAdd($user, (string)($_POST['text'] ?? ''), (int)($_POST['parent'] ?? 0), $page);
    }
    $back = cwHomeCommentsPageUrl($page);
    header('Location: ' . $back . '#comments', true, 303);
    exit;
}

function cwHomeCommentsDescendantCount(int $id, array $byParent, int $depth = 0): int
{
    if ($depth >= 2) { return 0; }
    $total = 0;
    foreach ($byParent[$id] ?? [] as $child) {
        $total++;
        $total += cwHomeCommentsDescendantCount((int)($child['id'] ?? 0), $byParent, $depth + 1);
    }
    return $total;
}

function cwHomeCommentsRenderNode(array $p, int $depth, int $parentId, array $comments, array $byParent, bool $logged, string $user, bool $isModerator, string $page = 'home', bool $lazyChildren = false): string
{
    $id = (int)($p['id'] ?? 0);
    $pageUrl = cwHomeCommentsPageUrl($page);
    $parentUser = '';
    if ($parentId > 0) {
        foreach ($comments as $c) {
            if ((int)($c['id'] ?? 0) === $parentId) { $parentUser = (string)($c['user'] ?? ''); break; }
        }
    }
    $legend = $depth > 0
        ? sprintf(t('community_comment_reply_legend', '%s 回复 %s 的评论'), (string)($p['user'] ?? ''), $parentUser)
        : sprintf(t('community_comment_legend', '%s 发的帖子'), (string)($p['user'] ?? ''));
    $canDelete = $logged && ($isModerator || (string)($p['user'] ?? '') === $user);
    if ($depth > 2) { return ''; }
    $directCount = count($byParent[$id] ?? []);
    $childTotal = cwHomeCommentsDescendantCount($id, $byParent);

    if ($depth === 0) {
        $html = '<fieldset class="mw-fieldset cw-home-comment" data-depth="0" data-comment-id="' . $id . '">'
            . '<legend><span class="cw-home-comment-user">' . h($legend) . '</span>'
            . '<span class="cw-home-comment-label"> · ' . h((string)($p['time'] ?? '')) . '</span>';
    } else {
        $html = '<div class="cw-home-reply-item" data-depth="' . $depth . '" data-comment-id="' . $id . '">'
            . '<div class="cw-home-reply-head"><span class="cw-home-comment-user">' . h($legend) . '</span>'
            . '<span class="cw-home-comment-label"> · ' . h((string)($p['time'] ?? '')) . '</span>';
    }
    if ($childTotal > 0) {
        if ($directCount !== $childTotal) {
            $countLabel = sprintf(t('community_reply_count_total', '%s 条回复 · 共 %s 条'), number_format($directCount), number_format($childTotal));
        } else {
            $countLabel = sprintf(t('community_reply_count', '%s 条回复'), number_format($childTotal));
        }
        $html .= '<span class="cw-home-reply-count">' . h($countLabel) . '</span>';
    }
    $html .= $depth === 0 ? '</legend>' : '</div>';
    $html .= '<div class="cw-home-comment-text">' . nl2br(h((string)($p['text'] ?? ''))) . '</div>';

    $replyLimit = $depth === 0 ? 100 : 10;
    if ($logged && $depth < 2 && $directCount < $replyLimit) {
        $html .= '<details class="cw-home-reply"><summary>' . h(t('community_reply', '回复')) . '</summary>'
            . '<form method="post" action="' . h(linkTo('comments')) . '#comments" class="cw-home-reply-form">'
            . csrfField()
            . '<input type="hidden" name="page" value="' . h($page) . '">'
            . '<input type="hidden" name="parent" value="' . $id . '">'
            . '<textarea name="text" rows="2" maxlength="200" class="mw-textarea" placeholder="' . h(t('community_reply_placeholder', '回复这条评论')) . '"></textarea>'
            . '<div class="mw-btn-row"><button type="submit" class="mw-btn mw-btn-sm mw-btn-primary">' . h(t('talk_post_reply', '发表回复')) . '</button></div></form></details>';
    }
    if ($canDelete) {
        $html .= '<form method="post" action="' . h(linkTo('comments')) . '#comments" class="cw-inline-form cw-comment-delete">'
            . csrfField()
            . '<input type="hidden" name="page" value="' . h($page) . '">'
            . '<input type="hidden" name="action" value="delete">'
            . '<input type="hidden" name="post_id" value="' . $id . '">'
            . '<button type="submit" class="mw-btn mw-btn-sm mw-btn-danger" onclick="return confirm(' . "'" . h(t('community_delete_confirm', '确定删除这条评论吗？')) . "'" . ')">'
            . h(t('community_delete', '删除')) . '</button></form>';
    }

    if ($depth < 2 && !empty($byParent[$id])) {
        $childrenHtml = '';
        if ($lazyChildren) {
            $shown = 0;
            foreach ($byParent[$id] as $child) {
                if ($shown >= 2) { break; }
                $childrenHtml .= cwHomeCommentsRenderNode($child, $depth + 1, $id, $comments, $byParent, $logged, $user, $isModerator, $page, false);
                $shown++;
            }
            $remaining = $directCount - $shown;
            if ($remaining > 0) {
                $childrenHtml .= '<div class="cw-home-replies-lazy" data-id="' . $id . '" data-offset="' . $shown . '">'
                    . '<button type="button" class="mw-btn mw-btn-sm mw-btn-quiet cw-home-load-replies" data-id="' . $id . '" data-offset="' . $shown . '">'
                    . h(sprintf(t('community_more_replies_load', '查看更多回复（%s 条）'), number_format($remaining)))
                    . '</button></div>';
            }
        } else {
            $shown = 0;
            $hidden = [];
            foreach ($byParent[$id] as $child) {
                if ($shown < 2) { $childrenHtml .= cwHomeCommentsRenderNode($child, $depth + 1, $id, $comments, $byParent, $logged, $user, $isModerator, $page, false); $shown++; }
                else { $hidden[] = $child; }
            }
            if ($hidden !== []) {
                $childrenHtml .= '<details class="cw-home-more-replies"><summary>'
                    . h(sprintf(t('community_more_replies', '更多回复（还有 %d 条）'), count($hidden)))
                    . '</summary>';
                foreach ($hidden as $child) {
                    $childrenHtml .= cwHomeCommentsRenderNode($child, $depth + 1, $id, $comments, $byParent, $logged, $user, $isModerator, $page, false);
                }
                $childrenHtml .= '</details>';
            }
        }
        if ($depth === 0) {
            $html .= '<details open class="cw-home-replies-wrap"><summary>'
                . '<span class="cw-replies-open-label">' . h(t('community_replies_collapse', '收起回复')) . '</span>'
                . '<span class="cw-replies-closed-label">' . h(sprintf(t('community_replies_expand', '展开回复（%s 条）'), number_format($childTotal))) . '</span>'
                . '</summary>' . $childrenHtml . '</details>';
        } else {
            $html .= $childrenHtml;
        }
    }

    $html .= $depth === 0 ? '</fieldset>' : '</div>';
    return $html;
}

function cwHomeCommentsAjaxReplies(): void
{
    $id = (int)($_GET['id'] ?? 0);
    $page = trim((string)($_GET['page'] ?? 'home'));
    if ($page === '') { $page = 'home'; }
    $comments = cwHomeCommentsRead($page);
    $byParent = [];
    foreach ($comments as $p) { $byParent[(int)($p['parent'] ?? 0)][] = $p; }
    $logged = isLoggedIn();
    $user = $logged ? (string)($_SESSION['user'] ?? '') : '';
    $isModerator = $logged && function_exists('can') && can('moderate');
    $out = '';
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    foreach (array_slice($byParent[$id] ?? [], $offset) as $child) {
        $out .= cwHomeCommentsRenderNode($child, 1, $id, $comments, $byParent, $logged, $user, $isModerator, $page, false);
    }
    header('Content-Type: text/html; charset=utf-8');
    echo $out;
    exit;
}

function cwHomeCommentsFileMeta(string $page): array
{
    $page = trim($page);
    if ($page === '') { $page = 'home'; }
    $file = cwHomeCommentsFile($page);
    $bytes = is_file($file) ? (int)@filesize($file) : 0;
    $sha = cwHomeCommentsPageKey($page);
    return [
        'page' => $page,
        'bytes' => $bytes,
        'sha256' => $sha,
        'filename' => 'comments-' . $sha . '.json',
        'file' => $file,
    ];
}

function cwHomeCommentsAjaxStat(): void
{
    $meta = cwHomeCommentsFileMeta((string)($_GET['page'] ?? 'home'));
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode([
        'ok' => true,
        'page' => $meta['page'],
        'bytes' => $meta['bytes'],
        'sha256' => $meta['sha256'],
        'filename' => $meta['filename'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function cwHomeCommentsDownload(): void
{
    $meta = cwHomeCommentsFileMeta((string)($_GET['page'] ?? 'home'));
    if ($meta['bytes'] <= 0 || !is_file($meta['file'])) {
        http_response_code(404);
        echo 'not found';
        exit;
    }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $meta['filename'] . '"');
    header('Content-Length: ' . $meta['bytes']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    readfile($meta['file']);
    exit;
}

function cwHomeCommentsRender(string $page = 'home'): string
{
    $pageUrl = cwHomeCommentsPageUrl($page);
    $comments = cwHomeCommentsRead($page);
    $logged = isLoggedIn();
    $user = $logged ? (string)($_SESSION['user'] ?? '') : '';
    $isModerator = $logged && function_exists('can') && can('moderate');
    $byParent = [];
    foreach ($comments as $p) { $byParent[(int)($p['parent'] ?? 0)][] = $p; }
    $totalBytes = 0;
    if (!(function_exists('cwJsonStoreIsDb') && cwJsonStoreIsDb())) {
        $file = cwHomeCommentsFile($page);
        if (is_file($file)) { $totalBytes = (int)@filesize($file); }
    }
    if ($totalBytes <= 0) {
        foreach ($comments as $c) { $totalBytes += strlen((string)($c['text'] ?? '')); }
    }
    $kb = number_format($totalBytes / 1024, 1, '.', '');

    $out = '<section class="cw-home-comments" id="comments">'
        . '<h2 class="cw-home-comments-title">' . h(t('community_comment_section', '评论区')) . '</h2>'
        . '<div class="cw-home-comments-meta">'
        . '<span class="cw-home-comments-count">' . h(sprintf(t('community_comment_total', '共 %s 条评论'), number_format(count($comments)))) . '</span>'
        . '<span class="cw-home-comments-size">' . h(sprintf(t('community_comment_size', '共 %s KB'), $kb)) . '</span>'
        . '</div>';
    if ($totalBytes >= 1048576) {
        $meta = cwHomeCommentsFileMeta($page);
        $statUrl = linkTo('comments', ['ajax' => 'stat', 'page' => $page]);
        $fileUrl = linkTo('comments', ['download' => '1', 'page' => $page]);
        $out .= '<div class="cw-comment-download" data-stat-url="' . h($statUrl) . '" data-file-url="' . h($fileUrl) . '" data-filename="' . h($meta['filename']) . '">'
            . '<div class="cw-comment-download-head"><span class="cw-comment-download-title">' . h(t('community_file_title', '评论文件')) . '</span>'
            . '<span class="cw-comment-download-size">' . h(t('community_file_statting', '正在统计文件大小…')) . '</span></div>'
            . '<div class="cw-comment-download-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><i></i></div>'
            . '<div class="cw-comment-download-metrics">' . h(t('community_file_metrics_idle', '已下载 0 B · 0.00 MB/s')) . '</div>'
            . '<div class="cw-comment-download-foot"><span class="cw-comment-download-status">' . h(t('community_file_wait', '等待文件大小统计完成…')) . '</span>'
            . '<a class="cw-comment-download-save" hidden download="' . h($meta['filename']) . '">' . h(t('community_file_save', '保存文件')) . '</a></div>'
            . '</div>';
    }

    if ($comments === []) {
        $out .= '<div class="cw-comment-empty">' . h(t('community_comment_empty', '还没有评论，来写第一条。')) . '</div>';
    } else {
        foreach ($byParent[0] ?? [] as $p) {
            $out .= cwHomeCommentsRenderNode($p, 0, 0, $comments, $byParent, $logged, $user, $isModerator, $page, true);
        }
    }

    if ($logged) {
        $out .= '<form method="post" action="' . h(linkTo('comments')) . '#comments" class="cw-home-comment-form">'
            . csrfField()
            . '<input type="hidden" name="page" value="' . h($page) . '">'
            . '<textarea name="text" rows="3" maxlength="200" class="mw-textarea" placeholder="' . h(t('community_comment_placeholder', '说点什么…')) . '"></textarea>'
            . '<div class="mw-btn-row"><button type="submit" class="mw-btn mw-btn-sm mw-btn-primary">' . h(t('community_send_comment', '发送评论')) . '</button></div></form>';
    } else {
        $out .= '<div class="cw-home-comment-login"><a class="mw-btn mw-btn-sm mw-btn-quiet" href="'
            . h(linkTo('login', ['next' => $pageUrl . '#comments'])) . '">'
            . h(t('login_to_comment', '登录后评论')) . '</a></div>';
    }

    $out .= '<script>(function(){document.addEventListener("click",function(e){var b=e.target.closest(".cw-home-load-replies");if(!b)return;var id=b.getAttribute("data-id");var off=b.getAttribute("data-offset")||"0";var slot=b.closest(".cw-home-replies-lazy");if(!id||!slot)return;b.disabled=true;b.textContent="加载中…";fetch(' . json_encode(linkTo('comments')) . '+"&ajax=replies&id="+encodeURIComponent(id)+"&offset="+encodeURIComponent(off)+"&page="+encodeURIComponent(' . json_encode($page) . '),{credentials:"same-origin"}).then(function(r){if(!r.ok)throw new Error("http");return r.text();}).then(function(html){slot.outerHTML=html;}).catch(function(){b.disabled=false;b.textContent="加载失败，点击重试";});});})();</script>';

    $out .= <<<'HTML'
<script>(function(){
  var p=document.querySelector('.cw-comment-download'); if(!p||p.dataset.loaded==='1')return;
  p.dataset.loaded='1';
  var sizeEl=p.querySelector('.cw-comment-download-size');
  var statusEl=p.querySelector('.cw-comment-download-status');
  var metricsEl=p.querySelector('.cw-comment-download-metrics');
  var barEl=p.querySelector('.cw-comment-download-bar i');
  var saveEl=p.querySelector('.cw-comment-download-save');
  var statUrl=p.dataset.statUrl, fileUrl=p.dataset.fileUrl, fileName=p.dataset.filename;
  var total=0, startedAt=0;
  function fmt(n){n=Number(n)||0;if(n<1024)return n+' B';if(n<1048576)return (n/1024).toFixed(1)+' KB';return (n/1048576).toFixed(2)+' MB';}
  function setBar(ratio){barEl.style.width=Math.max(0,Math.min(100,ratio*100)).toFixed(1)+'%';}
  function fail(msg){statusEl.textContent=msg;statusEl.classList.add('is-error');}
  function renderProgress(received,totalBytes,speed){
    setBar(totalBytes?received/totalBytes:0);
    metricsEl.textContent='已下载 '+fmt(received)+' / '+fmt(totalBytes)+' · '+speed.toFixed(2)+' MB/s';
  }
  statusEl.textContent='正在统计文件大小…';
  fetch(statUrl,{credentials:'same-origin',cache:'no-store'}).then(function(r){
    if(!r.ok)throw new Error('stat http');
    return r.json();
  }).then(function(meta){
    if(!meta||!meta.ok||!meta.bytes)throw new Error('stat empty');
    total=Number(meta.bytes)||0;
    sizeEl.textContent='文件大小 '+fmt(total)+'（'+total.toLocaleString()+' 字节）';
    statusEl.textContent='统计完成，开始下载…';
    metricsEl.textContent='已下载 0 B / '+fmt(total)+' · 0.00 MB/s';
    setBar(0);
    startedAt=performance.now();
    return fetch(fileUrl,{credentials:'same-origin',cache:'no-store'});
  }).then(function(res){
    if(!res.ok)throw new Error('download http');
    var declared=Number(res.headers.get('Content-Length'))||0;
    if(declared>0)total=declared;
    if(!res.body||typeof res.body.getReader!=='function'){
      return res.arrayBuffer().then(function(buf){
        var received=buf.byteLength, secs=Math.max((performance.now()-startedAt)/1000,0.001);
        var speed=received/1048576/secs;
        statusEl.textContent='下载完成 · 共 '+fmt(received)+' · 平均 '+speed.toFixed(2)+' MB/s';
        renderProgress(received,total||received,speed);
        if(saveEl){saveEl.href=URL.createObjectURL(new Blob([buf],{type:'application/octet-stream'}));saveEl.hidden=false;}
      });
    }
    var reader=res.body.getReader(), chunks=[], received=0;
    statusEl.textContent='正在下载评论文件…';
    function pump(){
      return reader.read().then(function(step){
        if(step.done){
          var secs=Math.max((performance.now()-startedAt)/1000,0.001);
          var avg=received/1048576/secs;
          statusEl.textContent='下载完成 · 共 '+fmt(received)+' · 平均 '+avg.toFixed(2)+' MB/s';
          renderProgress(received,total||received,avg);
          if(saveEl){saveEl.href=URL.createObjectURL(new Blob(chunks,{type:'application/octet-stream'}));saveEl.hidden=false;}
          return;
        }
        if(step.value){chunks.push(step.value);received+=step.value.length;}
        var secs=Math.max((performance.now()-startedAt)/1000,0.001);
        renderProgress(received,total,received/1048576/secs);
        return pump();
      });
    }
    return pump();
  }).catch(function(){
    fail('下载失败，请刷新重试');
  });
})();</script>
HTML;

    return $out . '</section>';
}