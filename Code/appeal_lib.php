<?php
declare(strict_types=1);

/**
 * 清理申诉文本：只接受普通文本，拒绝脚本/标签/协议注入。
 * 返回 [ok, 文本, 错误键]。
 */
function cwAppealCleanText(string $raw, int $max = 160): array
{
    $raw = str_replace("\0", '', $raw);
    $raw = trim($raw);
    if ($raw === '') { return [false, '', 'appeal_reason_required']; }
    if (!mb_check_encoding($raw, 'UTF-8')) { return [false, '', 'appeal_bad_encoding']; }
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', $raw)) {
        return [false, '', 'appeal_bad_chars'];
    }
    // 任何 HTML/脚本/伪协议都不进入申诉文本。
    if (preg_match('/<|>|<\s*script|javascript\s*:|data\s*:|vbscript\s*:|<\s*php|<\s*iframe|<\s*svg|on[a-z]+\s*=/iu', $raw)) {
        return [false, '', 'appeal_script_blocked'];
    }
    $text = mb_substr($raw, 0, $max, 'UTF-8');
    return [true, $text, ''];
}

/**
 * 校验上传的封禁凭证。只认 .cwban；返回 [ok, 消息键, 凭证/封禁]。
 */
function cwAppealCheckReceipt(array $file, string $me, string $ip): array
{
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) { return [false, 'appeal_receipt_required', null]; }
    if ($err !== UPLOAD_ERR_OK) { return [false, 'appeal_upload_error', null]; }

    $name = (string)($file['name'] ?? '');
    $base = basename(str_replace('\\', '/', $name));
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}\.cwban$/i', $base)) {
        return [false, 'appeal_bad_ext', null];
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    $size = (int)($file['size'] ?? 0);
    if ($tmp === '' || !is_file($tmp)) { return [false, 'appeal_upload_error', null]; }
    $actual = @filesize($tmp);
    if ($actual === false || $actual <= 0 || $actual > 32768 || $size !== $actual) {
        return [false, 'appeal_bad_size', null];
    }
    if (!is_uploaded_file($tmp) && PHP_SAPI !== 'cli') { return [false, 'appeal_upload_error', null]; }

    $mime = '';
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi !== false) { $mime = (string)finfo_file($fi, $tmp); if (PHP_VERSION_ID < 80500) { finfo_close($fi); } }
    }
    if ($mime !== '' && !in_array($mime, ['application/json', 'text/plain', 'application/octet-stream', 'text/json', 'application/x-json'], true)) {
        return [false, 'appeal_bad_mime', null];
    }

    $raw = file_get_contents($tmp);
    if (!is_string($raw) || $raw === '') { return [false, 'appeal_bad_empty', null]; }

    // 文件内容必须是 JSON 对象，不能夹带脚本/HTML/PHP/事件属性或动态执行代码。
    if (preg_match('/\x00|[\x01-\x08\x0B\x0C\x0E-\x1F]/u', $raw)
        || preg_match('/[<>]|<\s*(script|php|html|iframe|svg|object|embed|link|meta|style|form|input|body|head)\b|<!DOCTYPE|<\?php|javascript\s*:|vbscript\s*:|data\s*:text\/html|on[a-z]+\s*=|\b(eval|Function|atob|btoa|document|window|globalThis|import)\b/iu', $raw)) {
        return [false, 'appeal_file_script', null];
    }
    if (!str_starts_with(ltrim($raw), '{')) { return [false, 'appeal_bad_json', null]; }

    $data = json_decode($raw, true);
    if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
        return [false, 'appeal_bad_json', null];
    }
    if ((string)($data['schema'] ?? '') !== 'cw-ban-v1') { return [false, 'appeal_bad_schema', null]; }
    if ((string)($data['algorithm'] ?? '') !== 'HMAC-SHA512') { return [false, 'appeal_bad_schema', null]; }
    if (!cwModVerifyBanReceipt($data)) { return [false, 'appeal_bad_signature', null]; }

    $banId = (string)($data['ban_id'] ?? '');
    if (!preg_match('/^[a-f0-9]{128}$/i', $banId)) { return [false, 'appeal_bad_schema', null]; }
    $ban = cwModFindBanById($banId);
    if ($ban === null || !cwModActive((array)($ban['record'] ?? []))) {
        return [false, 'appeal_stale', null];
    }

    $scope = (string)($ban['scope'] ?? '');
    $key = (string)($ban['key'] ?? '');
    if ($scope === 'account') {
        if ($key !== $me) { return [false, 'appeal_bad_scope', null]; }
    } elseif ($scope === 'ip') {
        if (!cwIpMatches($ip, $key)) { return [false, 'appeal_bad_scope', null]; }
    } else {
        return [false, 'appeal_bad_scope', null];
    }

    return [true, '', ['receipt' => $data, 'ban' => $ban, 'digest' => hash('sha256', $raw), 'scope' => $scope, 'key' => $key]];
}
