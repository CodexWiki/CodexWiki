<?php
declare(strict_types=1);

// 页面翻译与翻译审核共用的底层函数；社区帖子功能已从这里分离并删除。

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
        $g = cwTranslationReadFile($file . '.g');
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
    $d = cwTranslationReadFile($file);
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
        . '<span class="cw-post-translator-lang">' . h(cwTranslationLangLabel($lang)) . '</span>'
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
        $tr = cwTranslationReadFile($f);
        $rec = cwTranslationRecord($tr);
        if ($rec !== null) {
            if (!cwTranslationGuardFile($f, $rec)) { $rec['integrity'] = false; }
            $out[$code] = $rec;
        }
    }
    $legacy = CODEX_ROOT . '/Data/PageTranslations/' . sha1($title) . '.json';
    if (is_file($legacy) || cwJsonStoreExists($legacy)) {
        $d = cwTranslationReadFile($legacy);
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
    $ok = cwTranslationMutate($file, function (array $d) use ($title, $lang, $tr): array {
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
    $label = cwTranslationLangLabel($lang);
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
    $ok = cwTranslationMutate($file, function (array $d) use ($status, $reason, $admin): array {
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
        $label = cwTranslationLangLabel($lang);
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
            $label = h(cwTranslationLangLabel($code))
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

function cwTranslationMutate(string $file, callable $fn): bool
{
    if (function_exists('cwJsonStoreIsDb') && cwJsonStoreIsDb()) {
        $d = cwTranslationReadFile($file);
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
        $d = cwTranslationReadFile($file);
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

function cwTranslationLangLabel(string $code): string
{
    $info = $GLOBALS['langs'][$code] ?? null;
    if (is_array($info) && (string)($info['native'] ?? '') !== '') { return (string)$info['native']; }
    return $code;
}

