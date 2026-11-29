<?php
declare(strict_types=1);




const CW_COMMUNITY_MAX_DEPTH = 8;
const CW_COMMUNITY_MAX_TOTAL = 1000;
require_once __DIR__ . '/metrics.php';
require_once __DIR__ . '/comments_db.php';
const CW_COMMUNITY_MAX_DIRECT = 100;
const CW_COMMUNITY_PAGE_CHILD = 10;
const CW_COMMUNITY_PAGE_DEEP = 10;

function cwCommunityDir(): string
{
    return CODEX_ROOT . '/Data/Posts';
}

function cwCommunityPostFile(string $id): string
{
    return cwCommunityDir() . '/' . preg_replace('/[^a-f0-9]/', '', $id) . '.json';
}

function cwCommunityCommentsFile(string $id): string
{
    return cwCommunityDir() . '/' . preg_replace('/[^a-f0-9]/', '', $id) . '.comments.json';
}


function cwCommunityFiles(): array
{
    if (function_exists('cwJsonStoreIsDb') && cwJsonStoreIsDb()) {
        return cwJsonStoreList(cwCommunityDir());
    }
    return glob(cwCommunityDir() . '/*.json') ?: [];
}

function cwCommunityReadFile(string $file): array
{
    if (function_exists('cwJsonStoreIsDb') && cwJsonStoreIsDb()) {
        $raw = cwJsonStoreRead($file);
    } else {
        if (!is_file($file)) { return []; }
        $raw = (string)@file_get_contents($file);
    }
    if ($raw === '') { return []; }
    if (function_exists('cwAtRestIsEncrypted') && cwAtRestIsEncrypted($raw)) {
        $plain = cwAtRestDecode($raw);
        if (!is_string($plain) || $plain === '') { return []; }
        $raw = $plain;
    } else {
        
        $gz = @gzdecode($raw);
        if (is_string($gz) && $gz !== '') { $raw = $gz; }
    }
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}


function cwCommunityPosts(int $limit = 20): array
{
    $posts = [];
    if (function_exists('cwJsonStoreLatest') && function_exists('cwJsonStoreIsDb') && cwJsonStoreIsDb()) {
        $files = cwJsonStoreLatest(cwCommunityDir(), max(1, $limit * 3));
    } else {
        $files = cwCommunityFiles();
    }
    foreach ($files as $f) {
        if (str_ends_with($f, '.comments.json')) { continue; }
        $d = cwCommunityReadFile($f);
        if (isset($d['id'], $d['title']) && preg_match('/^[a-f0-9]{12}$/', (string)$d['id'])) { $posts[] = $d; }
        if (count($posts) >= $limit) { break; }
    }
    usort($posts, fn($a, $b) => (int)($b['time'] ?? 0) <=> (int)($a['time'] ?? 0));
    return array_slice($posts, 0, $limit);
}

function cwCommunityCommentsDir(string $id, string $lang = ''): string
{
    $key = $id . ($lang !== '' ? ':' . $lang : '');
    return cwCommunityDir() . '/../Comments/' . hash('sha256', $key);
}

function cwCommunityCommentsIndexFile(string $id, string $lang = ''): string
{
    return cwCommunityCommentsDir($id, $lang) . '/index.g';
}

function cwCommunityCommentThreadFile(string $id, int $rootId, string $lang = ''): string
{
    return cwCommunityCommentsDir($id, $lang) . '/' . $rootId . '.g';
}

function cwCommunityCommentsIndex(string $id, string $lang = ''): array
{
    if (cwCommentsDbMode()) { return cwCommentsDbPostIndex($id, $lang); }
    $idxFile = cwCommunityCommentsIndexFile($id, $lang);
    if (!cwJsonStoreExists($idxFile)) {
        $legacy = cwCommunityCommentsFile($id);
        if (cwJsonStoreExists($legacy)) {
            cwCommunityCommentsMigrate($id, $legacy, $lang);
        } else {
            $empty = ['version' => 1, 'roots' => [], 'root_of' => [], 'next' => 1, 'total' => 0];
            cwCommunityMutate($idxFile, fn(array $d) => $empty);
            return $empty;
        }
    }
    $d = cwCommunityReadFile($idxFile);
    return [
        'version' => 1,
        'roots' => array_values(array_map('intval', is_array($d['roots'] ?? null) ? $d['roots'] : [])),
        'root_of' => is_array($d['root_of'] ?? null) ? $d['root_of'] : [],
        'next' => max(1, (int)($d['next'] ?? 1)),
        'total' => max(0, (int)($d['total'] ?? 0)),
    ];
}

function cwCommunityCommentsMigrate(string $id, string $legacyFile, string $lang = ''): void
{
    $d = cwCommunityReadFile($legacyFile);
    $comments = is_array($d['comments'] ?? null) ? $d['comments'] : [];
    $roots = [];
    $byParent = [];
    $byId = [];
    foreach ($comments as $c) {
        $cid = (int)($c['id'] ?? 0);
        if ($cid <= 0) { continue; }
        $byId[$cid] = $c;
        $byParent[(int)($c['parent'] ?? 0)][] = $cid;
        if ((int)($c['parent'] ?? 0) === 0) { $roots[] = $cid; }
    }
    sort($roots);
    $rootOf = [];
    $total = 0;
    foreach ($roots as $rootId) {
        $thread = [];
        $seen = [];
        $walk = function (int $cid) use (&$walk, &$thread, &$seen, &$rootOf, &$total, $byId, $byParent, $rootId): void {
            if (isset($seen[$cid]) || !isset($byId[$cid])) { return; }
            $seen[$cid] = true;
            $thread[] = $byId[$cid];
            $rootOf[$cid] = $rootId;
            $total++;
            foreach ($byParent[$cid] ?? [] as $childId) { $walk($childId); }
        };
        $walk($rootId);
        if ($thread !== []) {
            cwCommunityMutate(cwCommunityCommentThreadFile($id, $rootId, $lang), fn(array $x) => ['comments' => $thread]);
        }
    }
    $maxId = $byId === [] ? 0 : max(array_keys($byId));
    $idx = ['version' => 1, 'roots' => $roots, 'root_of' => $rootOf, 'next' => $maxId + 1, 'total' => $total];
    cwCommunityMutate(cwCommunityCommentsIndexFile($id, $lang), fn(array $x) => $idx);
}

function cwCommunityThreadComments(string $id, int $rootId, string $lang = ''): array
{
    if (cwCommentsDbMode()) { return cwCommentsDbPostThread($id, $rootId, $lang); }
    $d = cwCommunityReadFile(cwCommunityCommentThreadFile($id, $rootId, $lang));
    return is_array($d['comments'] ?? null) ? $d['comments'] : [];
}

function cwCommunityComments(string $id, string $lang = ''): array
{
    if (cwCommentsDbMode()) { return cwCommentsDbPostRead($id, $lang); }
    $idx = cwCommunityCommentsIndex($id, $lang);
    $out = [];
    foreach ($idx['roots'] as $rootId) {
        foreach (cwCommunityThreadComments($id, $rootId, $lang) as $c) { $out[] = $c; }
    }
    usort($out, fn($a, $b) => (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
    return $out;
}

function cwCommunityCommentsRootPage(string $id, int $offset, int $limit, string $lang = ''): array
{
    $idx = cwCommunityCommentsIndex($id, $lang);
    $roots = array_slice($idx['roots'], max(0, $offset), max(1, $limit));
    $out = [];
    foreach ($roots as $rootId) {
        foreach (cwCommunityThreadComments($id, (int)$rootId, $lang) as $c) { $out[] = $c; }
    }
    return ['comments' => $out, 'total' => count($idx['roots'])];
}

function cwTranslationAuthorList(array $tr): array
{
    $authors = [];
    foreach ((array)($tr['authors'] ?? []) as $name) {
        if (is_string($name)) {
            $name = trim($name);
            if ($name !== '') { $authors[] = $name; }
        }
    }
    $legacy = trim((string)($tr['author'] ?? ''));
    if ($legacy !== '') { $authors[] = $legacy; }
    return array_values(array_unique($authors));
}

function cwTranslationChecksum(array $tr): string
{
    $payload = [
        'content' => (string)($tr['content'] ?? ''),
        'authors' => cwTranslationAuthorList($tr),
        'status' => (string)($tr['status'] ?? 'approved'),
        'submitter' => (string)($tr['submitter'] ?? ''),
        'time' => (int)($tr['time'] ?? 0),
        'source_hash' => (string)($tr['source_hash'] ?? ''),
        'reason' => (string)($tr['reason'] ?? ''),
    ];
    return sha1(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function cwTranslationSeal(array $tr): array
{
    unset($tr['checksum']);
    $tr['checksum'] = cwTranslationChecksum($tr);
    return $tr;
}

function cwTranslationGuardFile(string $file, array $rec): bool
{
    $expected = (string)($rec['checksum'] ?? '');
    if ($expected === '') { return true; }
    if (function_exists('cwJsonStoreIsDb') && cwJsonStoreIsDb()) {
        $g = cwCommunityReadFile($file . '.g');
        $raw = is_array($g) ? trim((string)($g['sha1'] ?? '')) : '';
        return $raw === '' || hash_equals($expected, $raw);
    }
    $g = $file . '.g';
    if (!is_file($g)) { return true; }
    $raw = trim((string)@file_get_contents($g));
    return $raw === '' || hash_equals($expected, $raw);
}

function cwTranslationWriteGuard(string $file): void
{
    $d = cwCommunityReadFile($file);
    $hash = cwTranslationChecksum($d);
    if (function_exists('cwJsonStoreIsDb') && cwJsonStoreIsDb()) {
        cwSaveJson($file . '.g', ['sha1' => $hash]);
        return;
    }
    @file_put_contents($file . '.g', $hash . "\n");
}

function cwTranslationWithAuthor(array $tr, string $user): array
{
    $authors = cwTranslationAuthorList($tr);
    $user = trim($user);
    if ($user !== '') {
        if (!in_array($user, $authors, true)) { $authors[] = $user; }
        $tr['author'] = $user;
    }
    $tr['authors'] = $authors;
    return $tr;
}

function cwPageLatestTranslationInfo(string $title): array
{
    $latest = null;
    $latestLang = '';
    foreach (cwPageTranslations($title) as $code => $tr) {
        if ((string)($tr['status'] ?? 'approved') !== 'approved' || empty($tr['integrity'])) { continue; }
        if ($latest === null || (int)($tr['time'] ?? 0) > (int)($latest['time'] ?? 0)) {
            $latest = $tr;
            $latestLang = (string)$code;
        }
    }
    if ($latest === null) { return ['lang' => '', 'authors' => []]; }
    return ['lang' => $latestLang, 'authors' => cwTranslationAuthorList($latest)];
}

function cwPageLatestTranslationAuthors(string $title): array
{
    return cwPageLatestTranslationInfo($title)['authors'];
}

function cwTranslationByline(array $tr, string $lang): string
{
    $authors = cwTranslationAuthorList($tr);
    if ($authors === []) { return ''; }
    $names = [];
    foreach ($authors as $name) { $names[] = h($name); }
    return '<div class="cw-post-translator">'
        . '<span class="cw-post-translator-lang">' . h(cwCommunityLangLabel($lang)) . '</span>'
        . '<span class="cw-post-translator-sep">·</span>'
        . '<span>' . h(t('translator', '译者')) . '：' . implode('、', $names) . '</span>'
        . '</div>';
}

function cwTranslationRecord(array $tr): ?array
{
    if ((string)($tr['content'] ?? '') === '') { return null; }
    $status = (string)($tr['status'] ?? 'approved');
    if (!in_array($status, ['pending', 'approved', 'rejected'], true)) { $status = 'approved'; }
    $checksum = (string)($tr['checksum'] ?? '');
    $integrity = $checksum === '' || hash_equals(cwTranslationChecksum($tr), $checksum);
    return [
        'content' => (string)$tr['content'],
        'author'  => (string)($tr['author'] ?? ''),
        'authors' => cwTranslationAuthorList($tr),
        'status'  => $status,
        'submitter' => (string)($tr['submitter'] ?? ''),
        'reason'  => (string)($tr['reason'] ?? ''),
        'checksum' => $checksum,
        'integrity' => $integrity,
        'time'    => (int)($tr['time'] ?? 0),
    ];
}

function cwCommunityTranslationDir(string $id): string
{
    return CODEX_ROOT . '/Data/Posts/' . $id . '/translations';
}

function cwCommunityTranslationFile(string $id, string $lang): string
{
    return cwCommunityTranslationDir($id) . '/' . $lang . '.json';
}

function cwCommunityTranslations(string $id): array
{
    $out = [];
    foreach (cwJsonStoreList(cwCommunityTranslationDir($id)) as $f) {
        $code = basename($f, '.json');
        if (!preg_match('/^[a-z0-9-]{2,16}$/', $code)) { continue; }
        $tr = cwCommunityReadFile($f);
        $rec = cwTranslationRecord($tr);
        if ($rec !== null) {
            if (!cwTranslationGuardFile($f, $rec)) { $rec['integrity'] = false; }
            $out[$code] = $rec;
        }
    }
    $d = cwCommunityReadFile(cwCommunityPostFile($id));
    $list = is_array($d['translations'] ?? null) ? $d['translations'] : [];
    foreach ($list as $code => $tr) {
        if (!is_string($code) || isset($out[$code]) || !is_array($tr)) { continue; }
        $rec = cwTranslationRecord($tr);
        if ($rec !== null) { $out[$code] = $rec; }
    }
    return $out;
}

function cwCommunityTranslation(string $id, string $lang, bool $includePending = false): ?array
{
    $all = cwCommunityTranslations($id);
    if (!isset($all[$lang])) { return null; }
    if (!$includePending && ((string)($all[$lang]['status'] ?? 'approved') !== 'approved' || empty($all[$lang]['integrity']))) { return null; }
    return $all[$lang];
}

function cwCommunitySaveTranslation(string $id, string $lang, string $content, string $user): bool
{
    if (!preg_match('/^[a-f0-9]{12}$/', $id)) { return false; }
    if (!preg_match('/^[a-z0-9-]{2,16}$/', $lang)) { return false; }
    $content = trim($content);
    if ($content === '' || mb_strlen($content, 'UTF-8') > 20000) { return false; }
    if (!cwJsonStoreExists(cwCommunityPostFile($id))) { return false; }
    $source = cwCommunityReadFile(cwCommunityPostFile($id));
    $hash = hash('sha256', (string)($source['body'] ?? ''));
    $tr = cwCommunityTranslation($id, $lang, true) ?? [];
    $tr = cwTranslationWithAuthor($tr, $user);
    $tr['content'] = $content;
    $tr['time'] = time();
    $tr['source_hash'] = $hash;
    $tr['status'] = 'pending';
    $tr['submitter'] = $user;
    $tr['reason'] = '';
    $tr = cwTranslationSeal($tr);
    $file = cwCommunityTranslationFile($id, $lang);
    $ok = cwCommunityMutate($file, function (array $d) use ($id, $lang, $tr): array {
        $d = array_merge($d, $tr);
        $d['post'] = $id;
        $d['lang'] = $lang;
        return $d;
    });
    if ($ok) {
        cwTranslationWriteGuard($file);
        cwTranslationQueueAdd('post', $id, $lang, $user, (string)($source['title'] ?? $id));
        cwTranslationNotifySubmitted('post', $id, $lang, $user, (string)($source['title'] ?? $id));
    }
    return $ok;
}

function cwPageTranslationDir(string $title): string
{
    return CODEX_ROOT . '/Data/PageTranslations/' . sha1($title);
}

function cwPageTranslationFile(string $title, string $lang = ''): string
{
    $dir = cwPageTranslationDir($title);
    return $lang === '' ? $dir : $dir . '/' . $lang . '.json';
}

function cwPageTranslations(string $title): array
{
    $out = [];
    foreach (cwJsonStoreList(cwPageTranslationDir($title)) as $f) {
        $code = basename($f, '.json');
        if (!preg_match('/^[a-z0-9-]{2,16}$/', $code)) { continue; }
        $tr = cwCommunityReadFile($f);
        $rec = cwTranslationRecord($tr);
        if ($rec !== null) {
            if (!cwTranslationGuardFile($f, $rec)) { $rec['integrity'] = false; }
            $out[$code] = $rec;
        }
    }
    $legacy = CODEX_ROOT . '/Data/PageTranslations/' . sha1($title) . '.json';
    if (is_file($legacy) || cwJsonStoreExists($legacy)) {
        $d = cwCommunityReadFile($legacy);
        $list = is_array($d['translations'] ?? null) ? $d['translations'] : [];
        foreach ($list as $code => $tr) {
            if (!is_string($code) || isset($out[$code]) || !is_array($tr)) { continue; }
            $rec = cwTranslationRecord($tr);
            if ($rec !== null) { $out[$code] = $rec; }
        }
    }
    return $out;
}

function cwPageTranslation(string $title, string $lang, bool $includePending = false): ?array
{
    $all = cwPageTranslations($title);
    if (!isset($all[$lang])) { return null; }
    if (!$includePending && ((string)($all[$lang]['status'] ?? 'approved') !== 'approved' || empty($all[$lang]['integrity']))) { return null; }
    return $all[$lang];
}

function cwPageSaveTranslation(string $title, string $lang, string $content, string $user): bool
{
    if (!preg_match('/^[a-z0-9-]{2,16}$/', $lang)) { return false; }
    $content = trim($content);
    if ($content === '' || mb_strlen($content, 'UTF-8') > 20000) { return false; }
    if (!cwPageExists($title)) { return false; }
    $source = (string)$GLOBALS['driver']->readPage($title);
    $hash = hash('sha256', $source);
    $tr = cwPageTranslation($title, $lang, true) ?? [];
    $tr = cwTranslationWithAuthor($tr, $user);
    $tr['content'] = $content;
    $tr['time'] = time();
    $tr['source_hash'] = $hash;
    $tr['status'] = 'pending';
    $tr['submitter'] = $user;
    $tr['reason'] = '';
    $tr = cwTranslationSeal($tr);
    $file = cwPageTranslationFile($title, $lang);
    $ok = cwCommunityMutate($file, function (array $d) use ($title, $lang, $tr): array {
        $d = array_merge($d, $tr);
        $d['page'] = $title;
        $d['lang'] = $lang;
        return $d;
    });
    if ($ok) {
        cwTranslationWriteGuard($file);
        cwTranslationQueueAdd('page', $title, $lang, $user, $title);
        cwTranslationNotifySubmitted('page', $title, $lang, $user, $title);
    }
    return $ok;
}

function cwTranslationQueueFile(): string
{
    $d = CODEX_ROOT . '/Data/TranslationQueue';
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    return $d . '/queue.json';
}

function cwTranslationQueueId(string $type, string $target, string $lang): string
{
    return sha1('translation|' . $type . '|' . $target . '|' . $lang);
}

function cwTranslationQueueAdd(string $type, string $target, string $lang, string $user, string $title): bool
{
    $id = cwTranslationQueueId($type, $target, $lang);
    return cwJsonTransaction(cwTranslationQueueFile(), function (array $d) use ($id, $type, $target, $lang, $user, $title): array {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $items[$id] = [
            'id' => $id,
            'type' => $type,
            'target' => $target,
            'lang' => $lang,
            'title' => $title,
            'submitter' => $user,
            'time' => time(),
        ];
        $d['items'] = $items;
        return $d;
    });
}

function cwTranslationQueueList(): array
{
    $d = cwReadJson(cwTranslationQueueFile());
    $items = is_array($d['items'] ?? null) ? $d['items'] : [];
    $out = [];
    foreach ($items as $id => $item) {
        if (is_array($item)) { $out[(string)$id] = $item; }
    }
    uasort($out, static fn($a, $b) => ((int)($b['time'] ?? 0)) <=> ((int)($a['time'] ?? 0)));
    return $out;
}

function cwTranslationQueueRemove(string $id): bool
{
    return cwJsonTransaction(cwTranslationQueueFile(), function (array $d) use ($id): array {
        if (isset($d['items'][$id])) { unset($d['items'][$id]); }
        return $d;
    });
}

function cwTranslationNotifySubmitted(string $type, string $target, string $lang, string $user, string $title): void
{
    if (!function_exists('cwModNotifyI18n')) { return; }
    $label = cwCommunityLangLabel($lang);
    $link = $type === 'page'
        ? linkTo('posttranslate', ['page' => $target, 'tlang' => $lang])
        : linkTo('posttranslate', ['post' => $target, 'tlang' => $lang]);
    cwModNotifyI18n($user, 'translation', 'notif_translation_pending_title', 'notif_translation_pending_body', [$label], $link);
    if (function_exists('cwModNotifyAuditorsI18n')) {
        cwModNotifyAuditorsI18n('translation_submit', 'notif_translation_submit_title', 'notif_translation_submit_body', [$user, $label, $title], linkTo('translationreview', ['focus' => cwTranslationQueueId($type, $target, $lang)]));
    }
}

function cwTranslationReviewApply(string $id, string $action, string $reason, string $admin): bool
{
    $items = cwTranslationQueueList();
    $item = $items[$id] ?? null;
    if (!is_array($item)) { return false; }
    if (!in_array($action, ['approve', 'reject'], true)) { return false; }
    $type = (string)($item['type'] ?? '');
    $target = (string)($item['target'] ?? '');
    $lang = (string)($item['lang'] ?? '');
    if ($type !== 'post' && $type !== 'page') { return false; }
    $file = $type === 'page' ? cwPageTranslationFile($target, $lang) : cwCommunityTranslationFile($target, $lang);
    $status = $action === 'approve' ? 'approved' : 'rejected';
    $ok = cwCommunityMutate($file, function (array $d) use ($status, $reason, $admin): array {
        $d['status'] = $status;
        $d['reviewer'] = $admin;
        $d['review_time'] = time();
        $d['reason'] = $reason;
        return cwTranslationSeal($d);
    });
    if (!$ok) { return false; }
    cwTranslationWriteGuard($file);
    cwTranslationQueueRemove($id);
    if (function_exists('cwModNotifyI18n')) {
        $submitter = (string)($item['submitter'] ?? '');
        $label = cwCommunityLangLabel($lang);
        if ($status === 'approved') {
            $viewLink = $type === 'page'
                ? linkTo('home', ['hlang' => $lang])
                : linkTo('home', ['ppost' => $target, 'plang' => $lang]);
            cwModNotifyI18n($submitter, 'translation', 'notif_translation_approved_title', 'notif_translation_approved_body', [$submitter, $label], $viewLink);
        } else {
            $editLink = $type === 'page'
                ? linkTo('posttranslate', ['page' => $target, 'tlang' => $lang])
                : linkTo('posttranslate', ['post' => $target, 'tlang' => $lang]);
            cwModNotifyI18n($submitter, 'translation', 'notif_translation_rejected_title', 'notif_translation_rejected_body', [$submitter, $label, $reason], $editLink);
        }
    }
    return true;
}

function cwPageLangBar(string $title, string $me): string
{
    $translations = cwPageTranslations($title);
    $current = (string)($GLOBALS['cwPageViewLang'] ?? '');
    $out = '<div class="cw-post-langbar cw-page-langbar" id="page-langs">'
        . '<span class="cw-post-langbar-label">' . h(t('community_other_languages', '其他语言：')) . '</span>';
    if ($translations === []) {
        $out .= '<span class="cw-post-langbar-empty">' . h(t('community_no_translations', '暂无译文')) . '</span>'
            . '<span class="cw-post-lang-invite">' . h(t('posttranslate_pick_missing', '这个语言还没有译文，你可以创建翻译来贡献。')) . '</span>';
    } else {
        ksort($translations);
        foreach ($translations as $code => $tr) {
            if (empty($tr['integrity'])) { continue; }
            $status = (string)($tr['status'] ?? 'approved');
            $isMine = $me !== '' && (string)($tr['submitter'] ?? '') === $me;
            if ($status !== 'approved' && !$isMine && !($me !== '' && function_exists('can') && can('moderate'))) { continue; }
            $isCurrent = $current === $code;
            $authors = cwTranslationAuthorList($tr);
            $label = h(cwCommunityLangLabel($code))
                . ($authors !== [] ? '<span class="cw-post-lang-author">' . h(t('translation_author', '翻译作者')) . '：' . h(implode('、', $authors)) . '</span>' : '');
            if ($status === 'approved') {
                $out .= '<a class="cw-post-lang-link' . ($isCurrent ? ' is-current' : '') . '" href="'
                    . h(linkTo('home', ['hlang' => $code]) . '#page-top') . '">'
                    . $label . '</a>';
            } else {
                $out .= '<span class="cw-post-lang-link cw-post-lang-pending">' . $label
                    . '<span class="cw-post-lang-state">' . h(t('translation_status_' . $status, $status === 'pending' ? '审核中' : '未通过')) . '</span></span>';
            }
        }
        if ($current !== '') {
            $out .= '<a class="cw-post-lang-link cw-post-lang-origin" href="'
                . h(linkTo('home') . '#page-top') . '">' . h(t('community_original', '原文')) . '</a>';
        }
    }
    if ($me !== '') {
        $out .= '<a class="cw-post-lang-add" href="'
            . h(linkTo('editloading', ['pagtranslate' => 1, 'page' => $title])) . '">'
            . h(t('community_add_language', '补足语言')) . '</a>';
    } elseif ($me === '') {
        $out .= '<a class="cw-post-lang-add" href="'
            . h(linkTo('login', ['next' => linkTo('editloading', ['pagtranslate' => 1, 'page' => $title])])) . '">'
            . h(t('community_add_language_login', '登录后补足语言')) . '</a>';
    }
    return $out . '</div>';
}

function cwCommunityNewId(): string
{
    return bin2hex(random_bytes(6));
}


function cwCommunityMutate(string $file, callable $fn): bool
{
    if (function_exists('cwJsonStoreIsDb') && cwJsonStoreIsDb()) {
        $d = cwCommunityReadFile($file);
        $d = $fn($d);
        if (!is_array($d)) { return false; }
        $json = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($json) || $json === '') { return false; }
        $payload = cwPageEncode($json);
        if ($payload === '') { return false; }
        return cwJsonStoreWrite($file, $payload);
    }

    $dir = dirname($file);
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    $lockFile = $dir . '/.lock';
    $lf = @fopen($lockFile, 'c');
    if (!$lf) { return false; }
    try {
        if (!flock($lf, LOCK_EX)) { return false; }
        $d = cwCommunityReadFile($file);
        $d = $fn($d);
        if (!is_array($d)) { return false; }
        
        
        $json = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($json) || $json === '') { return false; }
        
        
        $payload = cwPageEncode($json);
        if ($payload === '') { return false; }
        $tmp = $file . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $payload, LOCK_EX) === false) { @unlink($tmp); return false; }
        
        if (!@rename($tmp, $file)) { @unlink($tmp); return false; }
        return true;
    } finally {
        flock($lf, LOCK_UN);
        fclose($lf);
    }
}

function cwCommunityCreate(string $user, string $title, string $body): ?string
{
    $title = trim($title);
    $body  = trim($body);
    if ($title === '' || $body === '' || mb_strlen($title) > 120 || mb_strlen($body) > 5000) { return null; }
    $id = cwCommunityNewId();
    $data = [
        'id' => $id, 'title' => $title, 'body' => $body,
        'author' => $user, 'uid' => cwUserUid($user), 'time' => time(), 'likes' => [],
    ];
    $ok = cwCommunityMutate(cwCommunityPostFile($id), fn(array $d) => $data);
    return $ok ? $id : null;
}


function cwCommunityCommentDepth(array $comments, int $id): int
{
    $byId = [];
    foreach ($comments as $c) { $byId[(int)($c['id'] ?? 0)] = $c; }
    $depth = 0;
    $seen = [];
    while ($id > 0 && isset($byId[$id]) && !isset($seen[$id])) {
        $seen[$id] = true;
        $depth++;
        if ($depth > CW_COMMUNITY_MAX_DEPTH + 2) { return 0; }
        $id = (int)($byId[$id]['parent'] ?? 0);
    }
    return $depth;
}

function cwCommunityAddComment(string $id, string $user, string $text, int $parent = 0, string $lang = ''): bool
{
    $text = trim($text);
    if ($text === '' || mb_strlen($text) > 1000) { return false; }
    if (!cwJsonStoreExists(cwCommunityPostFile($id))) { return false; }
    if (cwCommentsDbMode()) { return cwCommentsDbPostAdd($id, $user, $text, $parent, $lang); }
    $idx = cwCommunityCommentsIndex($id, $lang);
    if ($idx['total'] >= CW_COMMUNITY_MAX_TOTAL) { return false; }

    if ($parent === 0) {
        $next = $idx['next'];
        $comment = ['id' => $next, 'parent' => 0, 'author' => $user, 'uid' => cwUserUid($user), 'text' => $text, 'time' => time(), 'likes' => []];
        if (!cwCommunityMutate(cwCommunityCommentThreadFile($id, $next, $lang), fn(array $d) => ['comments' => [$comment]])) { return false; }
        cwCommunityMutate(cwCommunityCommentsIndexFile($id, $lang), function (array $i) use ($next): array {
            $roots = array_values(array_map('intval', is_array($i['roots'] ?? null) ? $i['roots'] : []));
            if (!in_array($next, $roots, true)) { $roots[] = $next; }
            $i['roots'] = $roots;
            $rootOf = is_array($i['root_of'] ?? null) ? $i['root_of'] : [];
            $rootOf[$next] = $next;
            $i['root_of'] = $rootOf;
            $i['next'] = max((int)($i['next'] ?? 1), $next + 1);
            $i['total'] = (int)($i['total'] ?? 0) + 1;
            $i['version'] = 1;
            return $i;
        });
        return true;
    }

    $rootId = (int)($idx['root_of'][$parent] ?? 0);
    if ($rootId <= 0) {
        foreach ($idx['roots'] as $r) {
            foreach (cwCommunityThreadComments($id, (int)$r, $lang) as $c) {
                if ((int)($c['id'] ?? 0) === $parent) { $rootId = (int)$r; break 2; }
            }
        }
    }
    if ($rootId <= 0) { return false; }
    $thread = cwCommunityThreadComments($id, $rootId, $lang);
    if ($thread === []) { return false; }
    $exists = false;
    $direct = 0;
    foreach ($thread as $c) {
        if ((int)($c['id'] ?? 0) === $parent) { $exists = true; }
        if ((int)($c['parent'] ?? 0) === $parent) { $direct++; }
    }
    if (!$exists || cwCommunityCommentDepth($thread, $parent) >= CW_COMMUNITY_MAX_DEPTH) { return false; }
    if ($direct >= CW_COMMUNITY_MAX_DIRECT) { return false; }

    $next = $idx['next'];
    $comment = ['id' => $next, 'parent' => $parent, 'author' => $user, 'uid' => cwUserUid($user), 'text' => $text, 'time' => time(), 'likes' => []];
    $thread[] = $comment;
    if (!cwCommunityMutate(cwCommunityCommentThreadFile($id, $rootId, $lang), fn(array $d) => ['comments' => $thread])) { return false; }
    cwCommunityMutate(cwCommunityCommentsIndexFile($id, $lang), function (array $i) use ($next, $rootId): array {
        $rootOf = is_array($i['root_of'] ?? null) ? $i['root_of'] : [];
        $rootOf[$next] = $rootId;
        $i['root_of'] = $rootOf;
        $i['next'] = max((int)($i['next'] ?? 1), $next + 1);
        $i['total'] = (int)($i['total'] ?? 0) + 1;
        $i['version'] = 1;
        return $i;
    });
    return true;
}

function cwCommunityDeleteComment(string $id, string $user, int $cid, string $lang = ''): bool
{
    if (!preg_match('/^[a-f0-9]{12}$/', $id) || $cid <= 0) { return false; }
    if (cwCommentsDbMode()) { return cwCommentsDbPostDelete($id, $user, $cid, $lang); }
    $idx = cwCommunityCommentsIndex($id, $lang);
    $rootId = (int)($idx['root_of'][$cid] ?? 0);
    if ($rootId <= 0) { return false; }
    $thread = cwCommunityThreadComments($id, $rootId, $lang);
    $target = null;
    foreach ($thread as $c) { if ((int)($c['id'] ?? 0) === $cid) { $target = $c; break; } }
    if ($target === null) { return false; }
    $isModerator = function_exists('can') && can('moderate');
    if (!$isModerator && (string)($target['author'] ?? '') !== $user) { return false; }
    $remove = [$cid => true];
    do {
        $changed = false;
        foreach ($thread as $c) {
            $child = (int)($c['id'] ?? 0);
            $parent = (int)($c['parent'] ?? 0);
            if (isset($remove[$parent]) && !isset($remove[$child])) { $remove[$child] = true; $changed = true; }
        }
    } while ($changed);
    $thread = array_values(array_filter($thread, fn($c) => !isset($remove[(int)($c['id'] ?? 0)])));
    $rootDeleted = isset($remove[$rootId]);
    if ($rootDeleted) {
        cwJsonStoreDelete(cwCommunityCommentThreadFile($id, $rootId, $lang));
    } elseif (!cwCommunityMutate(cwCommunityCommentThreadFile($id, $rootId, $lang), fn(array $d) => ['comments' => $thread])) {
        return false;
    }
    cwCommunityMutate(cwCommunityCommentsIndexFile($id, $lang), function (array $i) use ($remove, $rootId, $rootDeleted): array {
        $rootOf = is_array($i['root_of'] ?? null) ? $i['root_of'] : [];
        foreach ($remove as $rid => $_) { unset($rootOf[$rid]); }
        $i['root_of'] = $rootOf;
        if ($rootDeleted) {
            $roots = array_values(array_filter(array_map('intval', is_array($i['roots'] ?? null) ? $i['roots'] : []), fn($r) => $r !== $rootId));
            $i['roots'] = $roots;
        }
        $i['total'] = max(0, (int)($i['total'] ?? 0) - count($remove));
        $i['version'] = 1;
        return $i;
    });
    return true;
}

function cwCommunityToggleLike(string $id, string $user, string $target, int $cid = 0, string $lang = ''): void
{
    
    if (!preg_match('/^[a-f0-9]{12}$/', $id)) { return; }
    if ($target === 'post') {
        if (!cwJsonStoreExists(cwCommunityPostFile($id))) { return; }
        cwCommunityMutate(cwCommunityPostFile($id), function (array $d) use ($user): array {
            $likes = is_array($d['likes'] ?? null) ? $d['likes'] : [];
            if (isset($likes[$user])) { unset($likes[$user]); } else { $likes[$user] = 1; }
            $d['likes'] = $likes;
            return $d;
        });
        cwMetricLikeToggle('post:' . $id, $user);
        return;
    }
    if ($target === 'comment' && $cid > 0) {
        if (cwCommentsDbMode()) { cwCommentsDbPostToggleLike($id, $user, $cid, $lang); return; }
        $idx = cwCommunityCommentsIndex($id, $lang);
        $rootId = (int)($idx['root_of'][$cid] ?? 0);
        if ($rootId <= 0) { return; }
        $thread = cwCommunityThreadComments($id, $rootId, $lang);
        $exists = false;
        foreach ($thread as $c) { if ((int)($c['id'] ?? 0) === $cid) { $exists = true; break; } }
        if (!$exists) { return; }
        cwCommunityMutate(cwCommunityCommentThreadFile($id, $rootId, $lang), function (array $d) use ($user, $cid): array {
            $list = is_array($d['comments'] ?? null) ? $d['comments'] : [];
            foreach ($list as &$c) {
                if ((int)$c['id'] === $cid) {
                    $likes = is_array($c['likes'] ?? null) ? $c['likes'] : [];
                    if (isset($likes[$user])) { unset($likes[$user]); } else { $likes[$user] = 1; }
                    $c['likes'] = $likes;
                    break;
                }
            }
            unset($c);
            return ['comments' => $list];
        });
    }
}


function cwCommunityAjaxReplies(): void
{
    $postId = strtolower((string)($_GET['post'] ?? ''));
    if (!preg_match('/^[a-f0-9]{12}$/', $postId)) { http_response_code(400); echo ''; return; }
    $parent = max(0, (int)($_GET['parent'] ?? 0));
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $lang = (string)($_GET['lang'] ?? '');
    if (!preg_match('/^[a-z0-9-]{2,16}$/', $lang)) { $lang = ''; }
    $me = (string)($_SESSION['user'] ?? '');
    $idx = cwCommunityCommentsIndex($postId, $lang);
    $limit = CW_COMMUNITY_PAGE_CHILD;
    $renderLimit = 0;
    $renderOffset = 0;
    if ($parent === 0) {
        $page = cwCommunityCommentsRootPage($postId, $offset, $limit, $lang);
        $comments = $page['comments'];
        $total = $page['total'];
        $renderLimit = 0;
    } else {
        $rootId = (int)($idx['root_of'][$parent] ?? 0);
        $comments = $rootId > 0 ? cwCommunityThreadComments($postId, $rootId, $lang) : [];
        $total = 0;
        foreach ($comments as $c) { if ((int)($c['parent'] ?? 0) === $parent) { $total++; } }
        $renderLimit = $limit;
        $renderOffset = $offset;
    }
    $readOnly = false;
    if (function_exists('cwModIpBans')) {
        $readOnly = (bool)cwModIpBans(function_exists('cwClientIp') ? cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? ''));
    }
    if (!$readOnly && $me !== '' && function_exists('cwModAccountBan')) {
        $readOnly = (bool)cwModAccountBan($me);
    }
    $GLOBALS['cwCommunityReadOnly'] = $readOnly;
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $html = cwCommunityRenderComments($comments, $postId, $parent, 1, $me, true, $renderLimit, $renderOffset, $lang);
    $next = $offset + $limit;
    if ($next < $total) {
        $html .= '<div class="cw-comment-children-lazy" data-post="' . h($postId) . '" data-parent="' . $parent . '" data-offset="' . $next . '" data-lang="' . h($lang) . '">'
            . '<button type="button" class="mw-btn mw-btn-sm mw-btn-quiet cw-load-comment-replies"'
            . ' data-post="' . h($postId) . '" data-parent="' . $parent . '" data-offset="' . $next . '" data-lang="' . h($lang) . '">'
            . h(sprintf(t('community_more_replies_load', '查看更多评论（%s 条）'), number_format($total - $next)))
            . '</button></div>';
    }
    echo $html;
}

function cwCommunityHandlePost(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && (string)($_GET['ajax'] ?? '') === 'replies') {
        cwCommunityAjaxReplies();
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { return; }
    if (!isLoggedIn()) { requireLogin(cwSafeRefererNext()); }
    if (!csrfCheck()) { http_response_code(403); echo 'forbidden'; exit; }
    $user = (string)($_SESSION['user'] ?? '');
    $action = (string)($_POST['action'] ?? '');
    $postId = (string)($_POST['post'] ?? '');
    $commentLang = (string)($_POST['lang'] ?? '');
    if (!preg_match('/^[a-z0-9-]{2,16}$/', $commentLang)) { $commentLang = ''; }

    if ($action === 'create') {
        $title = (string)($_POST['title'] ?? '');
        $body  = (string)($_POST['body'] ?? '');
        $cwPostOk = trim($title) !== '' && trim($body) !== ''
            && mb_strlen(trim($title)) <= 120 && mb_strlen(trim($body)) <= 5000;
        if ($cwPostOk) {
            $cwPostGate = cwDeviceDailyHit('community_post', 50);
            if (!$cwPostGate['ok']) {
                http_response_code(429);
                header('Retry-After: ' . (int)$cwPostGate['retry']);
                header('X-DeviceLimit-Scope: community_post');
                header('Content-Type: text/html; charset=utf-8');
                echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                   . '<body style="font:15px/1.7 -apple-system,sans-serif;padding:32px;background:#101418;color:#e8eaed">'
                   . '<h1 style="font-size:22px">发帖已达上限</h1>'
                   . '<p>本设备今日最多发帖 50 条，明日恢复。</p></body>';
                exit;
            }
        }
        cwHook('BeforeCommunityPost', [&$user, &$title, &$body]);
        $id = cwCommunityCreate($user, $title, $body);
        if ($id !== null) {
            $postId = $id;
            cwHook('AfterCommunityPost', [$id, $user]);
        }
    } elseif ($action === 'comment') {
        $text   = (string)($_POST['text'] ?? '');
        $parent = (int)($_POST['parent'] ?? 0);
        cwHook('BeforeCommunityComment', [$postId, &$text, $parent, &$user]);
        if (cwCommunityAddComment($postId, $user, $text, $parent, $commentLang)) {
            cwHook('AfterCommunityComment', [$postId, $user, $parent]);
        }
    } elseif ($action === 'deletecomment') {
        $cid = (int)($_POST['cid'] ?? 0);
        if (cwCommunityDeleteComment($postId, $user, $cid, $commentLang)) {
            cwHook('AfterCommunityCommentDelete', [$postId, $cid, $user]);
        }
    } elseif ($action === 'like') {
        $target = (string)($_POST['target'] ?? 'post');
        $cid    = (int)($_POST['cid'] ?? 0);
        cwHook('BeforeCommunityLike', [$postId, $target, $cid, $user]);
        cwCommunityToggleLike($postId, $user, $target, $cid, $commentLang);
        cwHook('AfterCommunityLike', [$postId, $target, $cid, $user]);
    }
    header('Location: ' . linkTo('home') . '#post-' . rawurlencode($postId), true, 303);
    exit;
}


function cwCommunityRenderBody(string $body): string
{
    $old = $GLOBALS['cwSkipExtRender'] ?? null;
    $GLOBALS['cwSkipExtRender'] = true;
    try {
        return renderWikiText($body);
    } finally {
        if ($old === null) { unset($GLOBALS['cwSkipExtRender']); } else { $GLOBALS['cwSkipExtRender'] = $old; }
    }
}

function cwCommunityLoginLink(string $next, string $label, string $class = 'mw-btn mw-btn-sm'): string
{
    return '<a class="' . h($class) . ' cw-login-link" href="'
        . h(linkTo('login', ['next' => $next])) . '">' . h($label) . '</a>';
}

function cwCommunityLangLabel(string $code): string
{
    $info = $GLOBALS['langs'][$code] ?? null;
    if (is_array($info) && (string)($info['native'] ?? '') !== '') { return (string)$info['native']; }
    return $code;
}

function cwCommunityLangBar(string $postId, string $me, bool $readOnly): string
{
    $translations = cwCommunityTranslations($postId);
    $current = (string)($GLOBALS['cwPostViewLang'] ?? '');
    $viewId = (string)($GLOBALS['cwPostViewId'] ?? '');
    $out = '<div class="cw-post-langbar"><span class="cw-post-langbar-label">'
        . h(t('community_other_languages', '其他语言：')) . '</span>';
    if ($translations === []) {
        $out .= '<span class="cw-post-langbar-empty">' . h(t('community_no_translations', '暂无译文')) . '</span>'
            . '<span class="cw-post-lang-invite">' . h(t('posttranslate_pick_missing', '这个语言还没有译文，你可以创建翻译来贡献。')) . '</span>';
    } else {
        ksort($translations);
        foreach ($translations as $code => $tr) {
            $status = (string)($tr['status'] ?? 'approved');
            if (empty($tr['integrity'])) { $status = 'failed'; }
            $isCurrent = $viewId === $postId && $current === $code;
            $authors = cwTranslationAuthorList($tr);
            $label = h(cwCommunityLangLabel($code));
            if ($authors !== []) {
                $label .= '<span class="cw-post-lang-author">' . h(t('translation_author', '翻译作者')) . '：' . h(implode('、', $authors)) . '</span>';
            }
            if ($status === 'approved') {
                $out .= '<a class="cw-post-lang-link' . ($isCurrent ? ' is-current' : '') . '" href="'
                    . h(linkTo('home', ['ppost' => $postId, 'plang' => $code]) . '#post-' . $postId) . '">'
                    . $label . '</a>';
            } else {
                $out .= '<span class="cw-post-lang-link cw-post-lang-pending">' . $label
                    . '<span class="cw-post-lang-state">' . h(t('translation_status_' . $status, $status === 'pending' ? '审核中' : '未通过')) . '</span></span>';
            }
        }
        if ($viewId === $postId && $current !== '') {
            $out .= '<a class="cw-post-lang-link cw-post-lang-origin" href="'
                . h(linkTo('home') . '#post-' . $postId) . '">' . h(t('community_original', '原文')) . '</a>';
        }
    }
    if ($me !== '' && !$readOnly) {
        $out .= '<a class="cw-post-lang-add" href="'
            . h(linkTo('editloading', ['posttranslate' => 1, 'post' => $postId])) . '">'
            . h(t('community_add_language', '补足语言')) . '</a>';
    } else {
        $out .= '<a class="cw-post-lang-add" href="'
            . h(linkTo('login', ['next' => linkTo('editloading', ['posttranslate' => 1, 'post' => $postId])])) . '">'
            . h(t('community_add_language_login', '登录后补足语言')) . '</a>';
    }
    return $out . '</div>';
}

function cwCommunityLazyReplySlot(array $comments, string $postId, int $parentId, int $depth, string $commentLang = ''): string
{
    if ($depth >= CW_COMMUNITY_MAX_DEPTH) { return ''; }
    $count = 0;
    foreach ($comments as $c) {
        if ((int)($c['parent'] ?? 0) === $parentId) { $count++; }
    }
    if ($count < 1) { return ''; }
    return '<div class="cw-comment-children-lazy" data-post="' . h($postId) . '" data-parent="' . $parentId . '" data-offset="0" data-lang="' . h($commentLang) . '">'
        . '<button type="button" class="mw-btn mw-btn-sm mw-btn-quiet cw-load-comment-replies"'
        . ' data-post="' . h($postId) . '" data-parent="' . $parentId . '" data-offset="0" data-lang="' . h($commentLang) . '">'
        . h(sprintf(t('community_more_replies_load', '查看回复（%s 条）'), number_format($count)))
        . '</button></div>';
}

function cwCommunityRenderComments(array $comments, string $postId, int $parent, int $depth, string $me, bool $lazy = false, int $limit = 0, int $offset = 0, string $commentLang = ''): string
{
    if ($depth >= CW_COMMUNITY_MAX_DEPTH) { return ''; }
    $readOnly = (bool)($GLOBALS['cwCommunityReadOnly'] ?? false);
    $children = array_values(array_filter($comments, fn($c) => (int)($c['parent'] ?? 0) === $parent));
    if ($children === []) { return ''; }
    usort($children, fn($a, $b) => (int)$a['id'] <=> (int)$b['id']);
    if ($limit > 0) { $children = array_slice($children, max(0, $offset), $limit); }

    $html = '<ul class="cw-comments' . ($depth > 0 ? ' cw-comments-nested' : '') . '">';
    foreach ($children as $c) {
        $cid = (int)$c['id'];
        $likes = is_array($c['likes'] ?? null) ? count($c['likes']) : 0;
        $on = $me !== '' && isset($c['likes'][$me]);
        $targetNext = linkTo('home') . '#c-' . $cid;
        if ($readOnly) {
            $actions = '<span class="mw-btn mw-btn-sm">' . h(t('community_like', '赞')) . ' ' . $likes . '</span>';
        } elseif ($me === '') {
            $actions = cwCommunityLoginLink($targetNext, t('community_like', '赞') . ' ' . $likes)
                . cwCommunityLoginLink($targetNext, t('login_to_reply', '登录后回复'), 'mw-btn mw-btn-sm mw-btn-quiet');
        } else {
            $actions = '<form method="post" action="' . h(linkTo('community')) . '" class="cw-inline-form">' . csrfField()
                . '<input type="hidden" name="action" value="like"><input type="hidden" name="post" value="' . h((string)$postId) . '"><input type="hidden" name="lang" value="' . h($commentLang) . '">'
                . '<input type="hidden" name="target" value="comment"><input type="hidden" name="cid" value="' . $cid . '">'
                . '<button type="submit" class="mw-btn mw-btn-sm' . ($on ? ' is-on' : '') . '">' . h(t('community_like', '赞')) . ' ' . $likes . '</button></form>'
                . '<details class="cw-reply"><summary>' . h(t('community_reply', '回复')) . '</summary>'
                . '<form method="post" action="' . h(linkTo('community')) . '" class="cw-reply-form">' . csrfField()
                . '<input type="hidden" name="action" value="comment"><input type="hidden" name="post" value="' . h((string)$postId) . '"><input type="hidden" name="lang" value="' . h($commentLang) . '">'
                . '<input type="hidden" name="parent" value="' . $cid . '">'
                . '<textarea name="text" rows="2" maxlength="1000" class="mw-textarea" placeholder="' . h(t('community_reply_placeholder', '回复这条评论')) . '"></textarea>'
                . '<div class="mw-btn-row"><button type="submit" class="mw-btn mw-btn-sm mw-btn-primary">' . h(t('community_send', '发送')) . '</button></div></fieldset></form></details>';
            if (function_exists('can') && can('moderate') || (string)($c['author'] ?? '') === $me) {
                $actions .= '<form method="post" action="' . h(linkTo('community')) . '" class="cw-inline-form cw-comment-delete">' . csrfField()
                    . '<input type="hidden" name="action" value="deletecomment"><input type="hidden" name="post" value="' . h((string)$postId) . '"><input type="hidden" name="lang" value="' . h($commentLang) . '">'
                    . '<input type="hidden" name="cid" value="' . $cid . '">'
                    . '<button type="submit" class="mw-btn mw-btn-sm mw-btn-danger" onclick="return confirm(\'' . h(t('community_delete_confirm', '确定删除这条评论吗？')) . '\')">' . h(t('community_delete', '删除')) . '</button></form>';
            }
        }

        $html .= '<li class="cw-comment" id="c-' . $cid . '">'
            . '<div class="cw-comment-head">' . cwUserLink((string)$c['author'], (string)($c['uid'] ?? '')) . '<span class="cw-dot">·</span>' . h(date('Y-m-d H:i', (int)$c['time'])) . '</div>'
            . '<div class="cw-comment-text">' . h((string)$c['text']) . '</div>'
            . '<div class="cw-comment-actions">' . $actions . '</div>'
            . ($lazy ? cwCommunityLazyReplySlot($comments, $postId, $cid, $depth + 1, $commentLang) : cwCommunityRenderComments($comments, $postId, $cid, $depth + 1, $me))
            . '</li>';
    }
    return $html . '</ul>';
}

function cwCommunityRender(): string
{
    $me = (string)($_SESSION['user'] ?? '');
    $readOnly = false;
    if (function_exists('cwModIpBans')) {
        $readOnly = (bool)cwModIpBans(function_exists('cwClientIp') ? cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? ''));
    }
    if (!$readOnly && $me !== '' && function_exists('cwModAccountBan')) {
        $readOnly = (bool)cwModAccountBan($me);
    }
    $GLOBALS['cwCommunityReadOnly'] = $readOnly;
    $posts = cwCommunityPosts(20);

    $out = '<section class="cw-community" id="community">'
        . '<div class="cw-community-head"><h2>' . h(t('community_title', '社区帖子')) . '</h2>'
        . '<span class="cw-community-count">' . count($posts) . ' ' . h(t('community_subtitle', '条 · 支持楼中楼与点赞')) . '</span></div>';

    if ($me !== '' && !$readOnly) {
        $out .= '<details class="cw-post-compose"><summary>' . h(t('community_post', '发帖')) . '</summary>'
            . '<form method="post" action="' . h(linkTo('community')) . '" class="cw-post-form">'
            . '<fieldset class="mw-fieldset"><legend>' . h(t('community_post', '发帖')) . '</legend>'
            . csrfField() . '<input type="hidden" name="action" value="create">'
            . '<input name="title" maxlength="120" required class="mw-input" placeholder="' . h(t('community_title_placeholder', '帖子标题')) . '">'
            . '<textarea name="body" rows="3" maxlength="5000" required class="mw-textarea" placeholder="' . h(t('community_body_placeholder', '写点什么…')) . '"></textarea>'
            . '<div class="mw-btn-row"><button type="submit" class="mw-btn mw-btn-primary">' . h(t('community_post', '发帖')) . '</button></div></fieldset></form></details>';
    } elseif ($me !== '' && $readOnly) {
        $out .= '<div class="cw-community-guest">' . h(function_exists('cwModText') ? cwModText('mod_readonly_body', '你无法创建帖子还有编辑，因为您的 IP 有风险或者账号已被封禁，所有功能都只能只读，不可以编辑或上传等操作。', 'You cannot create posts or edit because your IP is at risk or your account is banned. All features are read-only; editing and uploads are disabled.') : '只读') . '</div>';
    } else {
        $out .= '<div class="cw-community-guest">' . h(t('community_guest_hint', '登录后可以发帖、评论和点赞。'))
            . '<a class="mw-btn mw-btn-quiet" href="' . h(linkTo('login', ['next' => linkTo('home')])) . '">' . h(t('community_go_login', '去登录')) . '</a></div>';
    }

    if ($posts === []) {
        $out .= '<div class="mw-notice">' . h(t('community_empty', '还没有帖子。')) . '</div></section>';
        return $out;
    }

    foreach ($posts as $p) {
        $pid = (string)$p['id'];
        $viewLang = (string)($GLOBALS['cwPostViewLang'] ?? '');
        $viewId = (string)($GLOBALS['cwPostViewId'] ?? '');
        $commentLang = ($viewId === $pid) ? $viewLang : '';
        $rootPage = cwCommunityCommentsRootPage($pid, 0, 10, $commentLang);
        $comments = $rootPage['comments'];
        $rootTotal = $rootPage['total'];
        $legacyLikes = is_array($p['likes'] ?? null) ? $p['likes'] : [];
        if ($legacyLikes !== []) { cwMetricLikeSeed('post:' . $pid, $legacyLikes); }
        $likes = max(count($legacyLikes), cwMetricLikeCount('post:' . $pid));
        $on = $me !== '' && (($legacyLikes[$me] ?? null) !== null || (cwMetricLikeVoters('post:' . $pid)[$me] ?? '') === 'like');
        if ($viewId === $pid) { cwMetricViewBump('post:' . $pid); }
        $postViews = cwMetricViewCount('post:' . $pid);
        $postNext = linkTo('home') . '#post-' . $pid;

        $body = (string)$p['body'];
        $tr = ($viewId === $pid && $viewLang !== '') ? cwCommunityTranslation($pid, $viewLang) : null;
        if ($tr !== null) { $body = (string)$tr['content']; }
        $out .= '<article class="cw-post" id="post-' . h($pid) . '">'
            . '<div class="cw-post-head"><h3 class="cw-post-title">' . h((string)$p['title']) . '</h3>'
            . ($tr !== null ? '<span class="cw-post-lang-badge">' . h(cwCommunityLangLabel($viewLang)) . '</span>' : '')
            . '<span class="cw-post-meta">' . cwUserLink((string)$p['author'], (string)($p['uid'] ?? '')) . '<span class="cw-dot">·</span>' . h(date('Y-m-d H:i', (int)$p['time'])) . '</span></div>'
            . '<div class="cw-post-body">' . cwCommunityRenderBody($body) . '</div>'
            . ($tr !== null ? cwTranslationByline($tr, $viewLang) : '');
        $out .= '<fieldset class="mw-fieldset cw-comment-section"><legend>' . h(t('community_comment_section', '评论区')) . '</legend>';
        if ($comments === []) {
            $out .= '<div class="cw-comment-empty">' . h(t('community_comment_empty', '还没有评论，来写第一条。')) . '</div>';
        }
        $out .= cwCommunityRenderComments($comments, $pid, 0, 0, $me, true, 0, 0, $commentLang);
        if ($rootTotal > 10) {
            $out .= '<div class="cw-comment-children-lazy" data-post="' . h($pid) . '" data-parent="0" data-offset="10" data-lang="' . h($commentLang) . '">'
                . '<button type="button" class="mw-btn mw-btn-sm mw-btn-quiet cw-load-comment-replies"'
                . ' data-post="' . h($pid) . '" data-parent="0" data-offset="10" data-lang="' . h($commentLang) . '">'
                . h(sprintf(t('community_more_replies_load', '查看更多评论（%s 条）'), number_format($rootTotal - 10))) . '</button></div>';
        }

        if ($me !== '' && !$readOnly) {
            $out .= '<details class="cw-reply cw-post-reply"><summary>' . h(t('community_write_comment', '写评论')) . '</summary>'
                . '<form method="post" action="' . h(linkTo('community')) . '" class="cw-reply-form"><fieldset class="mw-fieldset"><legend>' . h(t('community_write_comment', '写评论')) . '</legend>' . csrfField()
                . '<input type="hidden" name="action" value="comment"><input type="hidden" name="post" value="' . h($pid) . '"><input type="hidden" name="lang" value="' . h($commentLang) . '">'
                . '<input type="hidden" name="parent" value="0">'
                . '<textarea name="text" rows="2" maxlength="1000" class="mw-textarea" placeholder="' . h(t('community_comment_placeholder', '说点什么…')) . '"></textarea>'
                . '<div class="mw-btn-row"><button type="submit" class="mw-btn mw-btn-sm mw-btn-primary">' . h(t('community_send_comment', '发送评论')) . '</button></div></fieldset></form></details>';
        } else {
            $out .= cwCommunityLoginLink($postNext, t('login_to_comment', '登录后评论'), 'mw-btn mw-btn-sm mw-btn-quiet');
        }
        $out .= '</fieldset>';
        $out .= cwCommunityLangBar($pid, $me, $readOnly);
        $out .= '<div class="cw-post-stats">'
            . '<span class="cw-metric"><img class="cw-metric-icon" src="resources/metrics/view.svg" alt="">观看人数 ' . number_format($postViews) . '</span>';
        if ($readOnly) {
            $out .= '<span class="cw-metric"><img class="cw-metric-icon" src="resources/metrics/' . ($on ? 'liked' : 'like') . '.svg" alt="">' . h(t('community_like', '赞')) . ' ' . $likes . '</span>';
        } elseif ($me === '') {
            $out .= cwCommunityLoginLink($postNext, t('community_like', '赞') . ' ' . $likes, 'cw-metric');
        } else {
            $out .= '<form method="post" action="' . h(linkTo('community')) . '" class="cw-inline-form cw-metric">' . csrfField()
                . '<input type="hidden" name="action" value="like"><input type="hidden" name="post" value="' . h($pid) . '"><input type="hidden" name="lang" value="' . h($commentLang) . '">'
                . '<input type="hidden" name="target" value="post">'
                . '<button type="submit" class="cw-post-like-btn' . ($on ? ' is-on' : '') . '"><img class="cw-metric-icon" src="resources/metrics/' . ($on ? 'liked' : 'like') . '.svg" alt="">' . h(t('community_like', '赞')) . ' ' . $likes . '</button></form>';
        }
        $out .= '</div></article>';
    }

    $out .= '<script>(function(){document.addEventListener("click",function(e){var b=e.target.closest(".cw-load-comment-replies");if(!b)return;var slot=b.closest(".cw-comment-children-lazy");if(!slot)return;var post=b.getAttribute("data-post");var parent=b.getAttribute("data-parent")||"0";var off=b.getAttribute("data-offset")||"0";var lang=b.getAttribute("data-lang")||"";if(!post)return;slot.setAttribute("data-loading","1");b.disabled=true;b.textContent="加载中…";fetch(' . json_encode(linkTo('community', ['ajax' => 'replies'])) . '+"&post="+encodeURIComponent(post)+"&parent="+encodeURIComponent(parent)+"&offset="+encodeURIComponent(off)+"&lang="+encodeURIComponent(lang),{credentials:"same-origin",cache:"no-store"}).then(function(r){if(!r.ok)throw new Error("http");return r.text();}).then(function(html){slot.outerHTML=html;}).catch(function(){slot.removeAttribute("data-loading");b.disabled=false;b.textContent="加载失败，点击重试";});});})();</script>';
    return $out . '</section>';
}
