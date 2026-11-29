<?php
declare(strict_types=1);

require_once CODEX_ROOT . '/Code/moderation_lib.php';
require_once CODEX_ROOT . '/Code/appeal_lib.php';

if (!isLoggedIn()) { requireLogin(linkTo('appeal')); }
$me = (string)($_SESSION['user'] ?? '');
$ip = function_exists('cwClientIp') ? cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
$accountBan = cwModAccountBan($me);
$ipBans = cwModIpBans($ip);
$hasBan = ($accountBan !== null || $ipBans !== []);
$notice = '';
$error = '';
$values = ['reason' => ''];

if (isset($_GET['ok']) && (string)$_GET['ok'] === 'sent') {
    $notice = cwModText('mod_appeal_sent', '申诉已提交，等待审核。', 'Appeal submitted and queued for review.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfCheck()) {
        $error = cwModText('mod_csrf_bad', '页面已过期，请重新提交。', 'The page expired. Please submit again.');
    } else {
        $values['reason'] = (string)($_POST['reason'] ?? '');
        [$textOk, $reason, $reasonKey] = cwAppealCleanText($values['reason']);
        if (!$hasBan) {
            $error = cwModText('mod_no_ban', '当前没有可申诉的封禁。', 'There is no active ban to appeal.');
        } elseif (!$textOk) {
            $error = cwModText($reasonKey, match ($reasonKey) {
                'appeal_reason_required' => '请填写申诉理由。',
                'appeal_script_blocked' => '申诉理由包含不允许的脚本或标签。',
                'appeal_bad_encoding' => '申诉理由编码无效。',
                default => '申诉理由包含不允许的控制字符。',
            }, match ($reasonKey) {
                'appeal_reason_required' => 'A reason is required.',
                'appeal_script_blocked' => 'The reason contains disallowed script or markup.',
                'appeal_bad_encoding' => 'The reason has an invalid encoding.',
                default => 'The reason contains disallowed control characters.',
            });
        } else {
            $pending = false;
            foreach ((array)(cwModState()['reports'] ?? []) as $r) {
                if (is_array($r) && ($r['kind'] ?? '') === 'appeal' && ($r['reporter'] ?? '') === $me && ($r['status'] ?? '') === 'pending') {
                    $pending = true;
                    break;
                }
            }
            if ($pending) {
                $error = cwModText('mod_appeal_pending', '已有一条待审核的申诉。', 'You already have a pending appeal.');
            } else {
                [$fileOk, $fileKey, $meta] = cwAppealCheckReceipt(
                    is_array($_FILES['receipt'] ?? null) ? $_FILES['receipt'] : [],
                    $me,
                    $ip
                );
                if (!$fileOk) {
                    $error = cwModText($fileKey, match ($fileKey) {
                        'appeal_receipt_required' => '请上传 .cwban 封禁凭证。',
                        'appeal_bad_ext' => '只接受 .cwban 封禁凭证文件。',
                        'appeal_bad_size' => '凭证文件过大或为空。',
                        'appeal_bad_empty' => '凭证文件为空。',
                        'appeal_file_script' => '凭证文件中检测到脚本或 HTML，已拒绝。',
                        'appeal_bad_json' => '凭证不是有效的 JSON 文件。',
                        'appeal_bad_schema' => '凭证格式不正确。',
                        'appeal_bad_mime' => '文件类型不是 JSON 或纯文本，已拒绝。',
                        'appeal_bad_signature' => '凭证签名校验失败，文件可能被篡改。',
                        'appeal_stale' => '凭证对应的封禁已失效。',
                        'appeal_bad_scope' => '凭证不属于当前账号或当前 IP。',
                        'appeal_upload_error' => '文件上传失败，请重试。',
                        default => '凭证校验失败。',
                    }, match ($fileKey) {
                        'appeal_receipt_required' => 'Upload a .cwban ban receipt.',
                        'appeal_bad_ext' => 'Only .cwban ban receipts are accepted.',
                        'appeal_bad_size' => 'The receipt is empty or too large.',
                        'appeal_bad_empty' => 'The receipt file is empty.',
                        'appeal_file_script' => 'Script or HTML was detected in the receipt; rejected.',
                        'appeal_bad_json' => 'The receipt is not valid JSON.',
                        'appeal_bad_schema' => 'The receipt format is invalid.',
                        'appeal_bad_mime' => 'The file type is not JSON or plain text; rejected.',
                        'appeal_bad_signature' => 'Receipt signature verification failed; the file may be tampered with.',
                        'appeal_stale' => 'The ban referenced by this receipt is no longer active.',
                        'appeal_bad_scope' => 'This receipt does not belong to the current account or IP.',
                        'appeal_upload_error' => 'The upload failed. Try again.',
                        default => 'Receipt verification failed.',
                    });
                } else {
                    $rid = 'A-' . substr(hash('sha512', 'appeal|' . $me . '|' . time() . '|' . random_bytes(16)), 0, 24);
                    $banId = (string)($meta['receipt']['ban_id'] ?? '');
                    $scope = (string)($meta['scope'] ?? '');
                    $key = (string)($meta['key'] ?? '');
                    $digest = (string)($meta['digest'] ?? '');
                    cwModMutate(function (array $s) use ($rid, $me, $reason, $banId, $scope, $key, $digest) {
                        $s['reports'][] = [
                            'id' => $rid,
                            'kind' => 'appeal',
                            'target' => $me,
                            'reporter' => $me,
                            'reason' => mb_substr($reason, 0, 160, 'UTF-8'),
                            'details' => '',
                            'status' => 'pending',
                            'created' => time(),
                            'reviewed_by' => '',
                            'reviewed_at' => 0,
                            'ban_id' => $banId,
                            'ip_bans' => $scope === 'ip' ? [$key] : [],
                            'receipt_digest' => $digest,
                            'receipt_schema' => 'cw-ban-v1',
                        ];
                        return $s;
                    });
                    cwModNotifyAuditorsI18n(
                        'appeal',
                        'notif_appeal_admin_title',
                        'notif_appeal_admin_body',
                        [$me, date('Y-m-d H:i'), $reason],
                        linkTo('appeal')
                    );
                    header('Location: ' . linkTo('appeal', ['ok' => 'sent']), true, 302);
                    exit;
                }
            }
        }
    }
}

$GLOBALS['pageTitle'] = cwModText('appeal_title', '封禁申诉', 'Ban appeal');
require CODEX_ROOT . '/Skins/default/header.php';
echo '<div class="mw-page-title">' . h($GLOBALS['pageTitle']) . '</div>';
echo '<div class="mw-page-sub"><span>' . h(cwModText('appeal_intro', '提交申诉必须上传当前封禁对应的 .cwban 封禁凭证；不接受其他文件。', 'An appeal requires the .cwban receipt for the current ban. No other file type is accepted.')) . '</span></div>';
if ($notice !== '') {
    echo '<div class="mw-notice mw-notice-success"><div>' . h($notice) . '</div></div>';
}
if ($error !== '') {
    echo '<div class="mw-notice mw-notice-error"><div>' . h($error) . '</div></div>';
}
if (!$hasBan) {
    echo '<div class="mw-notice"><div>' . h(cwModText('mod_no_ban', '当前没有可申诉的封禁。', 'There is no active ban to appeal.')) . '</div></div>';
    echo '<p><a class="mw-btn" href="' . h(linkTo('home')) . '">' . h(cwModText('mod_back_home', '返回首页', 'Back home')) . '</a></p>';
} else {
    echo '<h2>' . h(cwModText('appeal_heading', '上传凭证并填写申诉理由', 'Upload the receipt and state your reason')) . '</h2>';
    echo '<form method="post" action="' . h(linkTo('appeal')) . '" enctype="multipart/form-data" class="cw-mod-form">';
    echo csrfField();
    echo '<p><label>' . h(cwModText('appeal_receipt_label', '封禁凭证（仅 .cwban）', 'Ban receipt (only .cwban)')) . '<br>';
    echo '<input type="file" id="cwban-receipt" name="receipt" accept=".cwban" required></label></p>';
    echo '<p class="mw-cell-note">' . h(cwModText('appeal_receipt_hint', '在封禁提示页点击“下载封禁凭证”获取。系统会校验签名、封禁状态和归属，并检测文件中是否夹带脚本。', 'Download it from the ban notice page. The server verifies the signature, ban status and ownership, and scans the file for embedded scripts.')) . '</p>';
    echo '<p><label>' . h(cwModText('appeal_reason_label', '申诉理由（纯文本）', 'Reason (plain text only)')) . '<br>';
    echo '<textarea class="mw-textarea" name="reason" rows="6" maxlength="160" required placeholder="' . h(cwModText('mod_appeal_ph', '说明你认为封禁不应成立的原因。', 'Explain why the ban should be lifted.')) . '">' . h((string)$values['reason']) . '</textarea></label></p>';
    echo '<p class="mw-cell-note">' . h(cwModText('appeal_plain_hint', '不接受 HTML、脚本、标签或伪协议；发现即拒绝提交。', 'HTML, scripts, markup and pseudo-protocols are rejected.')) . '</p>';
    echo '<p><button class="mw-btn mw-btn-primary" type="submit">' . h(cwModText('appeal_submit', '提交申诉', 'Submit appeal')) . '</button> ';
    echo '<a class="mw-btn" href="' . h(linkTo('home')) . '">' . h(cwModText('mod_back_home', '返回首页', 'Back home')) . '</a></p>';
    echo '</form>';
}

?>
<script>
(function () {
    var input = document.getElementById('cwban-receipt');
    if (!input) return;
    var msgExt = <?= json_encode(cwModText('appeal_only_cwban', '只接受 .cwban 封禁凭证，其他后缀不允许上传。', 'Only .cwban ban receipts are accepted.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var msgSize = <?= json_encode(cwModText('appeal_bad_size', '凭证文件过大或为空。', 'The receipt is empty or too large.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var msgScript = <?= json_encode(cwModText('appeal_file_script', '凭证文件中检测到脚本或 HTML，已拒绝。', 'Script or HTML was detected in the receipt; rejected.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    input.addEventListener('change', function () {
        var f = input.files && input.files[0];
        if (!f) return;
        if (!/\.cwban$/i.test(f.name)) {
            alert(msgExt);
            input.value = '';
            return;
        }
        if (f.size <= 0 || f.size > 32768) {
            alert(msgSize);
            input.value = '';
            return;
        }
        var reader = new FileReader();
        reader.onload = function () {
            var text = String(reader.result || '');
            if (/<\s*(script|php|html|iframe|svg|object|embed)|<!DOCTYPE|javascript\s*:|vbscript\s*:|data\s*:text\/html|on[a-z]+\s*=|eval\s*\(|Function\s*\(|atob\s*\(|document\.|window\./i.test(text)) {
                alert(msgScript);
                input.value = '';
            }
        };
        reader.readAsText(f);
    });
})();
</script>
<?php
require CODEX_ROOT . '/Skins/default/footer.php';
