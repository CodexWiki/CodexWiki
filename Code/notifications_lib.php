<?php
declare(strict_types=1);

/**
 * 通知中心存储与读取。
 * 与审核、封禁、举报逻辑分离，通知文件、发送、已读全部在本文件维护。
 */

function cwNotifFile(): string
{
    $d = CODEX_ROOT . '/Data/Moderation';
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    return $d . '/notifications.json';
}

const CW_NOTIF_TTL = 2592000;

function cwNotifPurgeRows(array $d, int $now = 0): array
{
    $now = $now > 0 ? $now : time();
    $cut = $now - CW_NOTIF_TTL;
    foreach ($d as $user => $rows) {
        if (!is_array($rows)) { unset($d[$user]); continue; }
        $keep = [];
        foreach ($rows as $r) {
            $created = is_array($r) ? (int)($r['created'] ?? 0) : 0;
            if ($created > 0 && $created < $cut) { continue; }
            $keep[] = $r;
        }
        if ($keep === []) { unset($d[$user]); } else { $d[$user] = $keep; }
    }
    return $d;
}

function cwNotifPurge(): void
{
    $file = cwNotifFile();
    if (!is_file($file)) { return; }
    $d = cwReadJson($file);
    if (!is_array($d) || $d === []) { return; }
    $clean = cwNotifPurgeRows($d);
    if ($clean !== $d) {
        cwJsonTransaction($file, static function (array $cur): array {
            return cwNotifPurgeRows($cur);
        });
    }
}

function cwModNotify(string $user, string $type, string $title, string $body, string $link = '', int $created = 0): void
{
    if ($user === '') { return; }
    cwJsonTransaction(cwNotifFile(), function (array $d) use ($user, $type, $title, $body, $link, $created) {
        $d = cwNotifPurgeRows($d);
        if (!isset($d[$user]) || !is_array($d[$user])) { $d[$user] = []; }
        if ($type === 'register') {
            foreach ($d[$user] as $i => $r) {
                if (is_array($r) && (string)($r['type'] ?? '') === 'register') {
                    $d[$user][$i]['title'] = $title;
                    $d[$user][$i]['body'] = $body;
                    $d[$user][$i]['link'] = $link;
                    $d[$user][$i]['created'] = $created > 0 ? $created : time();
                    $d[$user][$i]['read'] = false;
                    return $d;
                }
            }
        }
        $d[$user][] = [
            'id' => substr(hash('sha512', 'notify|' . $user . '|' . $type . '|' . time() . '|' . random_bytes(12)), 0, 32),
            'type' => $type,
            'title' => mb_substr($title, 0, 180, 'UTF-8'),
            'body' => mb_substr($body, 0, 700, 'UTF-8'),
            'link' => $link,
            'created' => $created > 0 ? $created : time(),
            'read' => false,
        ];
        if (count($d[$user]) > 6000) { $d[$user] = array_slice($d[$user], -6000); }
        return $d;
    });
}

function cwModAuditors(): array
{
    $out = [];
    foreach (codexUsers() as $name => $row) {
        if (!is_array($row)) { continue; }
        $g = (string)($row['group'] ?? 'user');
        if ($g === 'auditor' || $g === 'sysop') { $out[] = (string)$name; }
    }
    return $out;
}

function cwModNotifyAuditors(string $type, string $title, string $body, string $link = ''): void
{
    foreach (cwModAuditors() as $name) {
        cwModNotify($name, $type, $title, $body, $link);
    }
}

function cwModNotifications(string $user): array
{
    if ($user === '') { return []; }
    cwNotifPurge();
    $d = cwReadJson(cwNotifFile());
    $rows = $d[$user] ?? [];
    if (!is_array($rows)) { return []; }
    usort($rows, static fn($a, $b) => ((int)($b['created'] ?? 0)) <=> ((int)($a['created'] ?? 0)));
    return $rows;
}

function cwModUnreadCount(string $user): int
{
    $n = 0;
    foreach (cwModNotifications($user) as $r) {
        if (empty($r['read'])) { $n++; }
    }
    return $n;
}

function cwModMarkRead(string $user, string $id = ''): void
{
    if ($user === '') { return; }
    cwJsonTransaction(cwNotifFile(), function (array $d) use ($user, $id) {
        if (!isset($d[$user]) || !is_array($d[$user])) { return $d; }
        foreach ($d[$user] as &$r) {
            if (is_array($r) && ($id === '' || (string)($r['id'] ?? '') === $id)) { $r['read'] = true; }
        }
        unset($r);
        return $d;
    });
}

function cwModNotifyPermissionChange(string $user, string $oldGroup, string $newGroup, string $actor = 'system', string $time = ''): void
{
    $time = $time !== '' ? $time : date('Y-m-d H:i');
    cwModNotifyI18n($user, 'permission', 'notif_permission_title', 'notif_permission_body', [$oldGroup, $newGroup, $actor, $time], linkTo('settings'));
}

function cwModNotifySystemAnnouncement(string $title, string $start, string $end, string $scope, string $actor = 'system'): void
{
    if (!function_exists('can') || !can('maintain')) { return; }
    foreach (cwModAuditors() as $name) {
        cwModNotifyBodyI18n($name, 'system', $title, 'notif_system_body', [$start, $end, $scope], linkTo('notices'));
    }
}

function cwModSetRead(string $user, string $id, bool $read): void
{
    if ($user === '' || $id === '') { return; }
    cwJsonTransaction(cwNotifFile(), function (array $d) use ($user, $id, $read) {
        if (!isset($d[$user]) || !is_array($d[$user])) { return $d; }
        foreach ($d[$user] as &$r) {
            if (is_array($r) && (string)($r['id'] ?? '') === $id) { $r['read'] = $read; }
        }
        unset($r);
        return $d;
    });
}

/**
 * 按“收件人”的语言偏好渲染通知，而不是发件人当前界面语言。
 * 通知在写入时按收件人当时的语言落盘，之后收件人切换语言不会改写旧通知，
 * 只有切换语言之后新产生的通知才会使用新语言。
 */
function cwNotifLang(string $user): string
{
    $langs = $GLOBALS['langs'] ?? [];
    if (!is_array($langs) || $langs === []) {
        $reg = CODEX_ROOT . '/Languages/registry.php';
        if (is_file($reg)) { $langs = require $reg; }
    }
    $fallback = (string)($GLOBALS['cfg']['default_lang'] ?? 'zh-hans');
    $lang = '';
    if ($user !== '' && isset($_SESSION['user']) && $user === (string)$_SESSION['user'] && !empty($_SESSION['lang'])) {
        $lang = (string)$_SESSION['lang'];
    } elseif ($user !== '' && function_exists('prefsLoad')) {
        $p = prefsLoad($user);
        $lang = (string)($p['language'] ?? '');
    } elseif ($user !== '') {
        $f = CODEX_ROOT . '/Data/Users/UserSettings/' . sha1($user) . '.json';
        if (is_file($f)) {
            $raw = json_decode((string)@file_get_contents($f), true);
            if (is_array($raw)) { $lang = (string)($raw['language'] ?? ''); }
        }
    }
    if ($lang === '' || !is_array($langs) || !isset($langs[$lang])) { $lang = $fallback; }
    if (!is_array($langs) || !isset($langs[$lang])) { $lang = 'zh-hans'; }
    return $lang;
}

function cwNotifPack(string $lang): array
{
    static $cache = [];
    if (isset($cache[$lang])) { return $cache[$lang]; }
    $base = require CODEX_ROOT . '/Languages/packs/en.php';
    $base = is_array($base) ? $base : [];
    $file = CODEX_ROOT . '/Languages/packs/' . preg_replace('/[^A-Za-z0-9_-]/', '', $lang) . '.php';
    $pack = is_file($file) ? require $file : [];
    $pack = is_array($pack) ? $pack : [];
    return $cache[$lang] = array_merge($base, $pack);
}

function cwNotifT(string $lang, string $key, array $args = []): string
{
    $pack = cwNotifPack($lang);
    $v = (string)($pack[$key] ?? '');
    if ($v === '') { return $key; }
    if ($args === []) { return $v; }
    try { return vsprintf($v, $args); } catch (Throwable $e) { return $v; }
}

function cwModNotifyI18n(string $user, string $type, string $titleKey, string $bodyKey, array $args = [], string $link = ''): void
{
    if ($user === '') { return; }
    $lang = cwNotifLang($user);
    cwModNotify(
        $user,
        $type,
        cwNotifT($lang, $titleKey, $args),
        cwNotifT($lang, $bodyKey, $args),
        $link
    );
}

function cwModNotifyAuditorsI18n(string $type, string $titleKey, string $bodyKey, array $args = [], string $link = ''): void
{
    foreach (cwModAuditors() as $name) {
        cwModNotifyI18n($name, $type, $titleKey, $bodyKey, $args, $link);
    }
}

function cwModNotifyBodyI18n(string $user, string $type, string $title, string $bodyKey, array $args = [], string $link = ''): void
{
    if ($user === '') { return; }
    cwModNotify($user, $type, $title, cwNotifT(cwNotifLang($user), $bodyKey, $args), $link);
}
