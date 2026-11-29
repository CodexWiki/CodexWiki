<?php
declare(strict_types=1);

require_once CODEX_ROOT . '/Code/moderation_lib.php';

function cwModT(string $key, string $zh, string $en): string
{
    return t($key, cwUiUsesChinese() ? $zh : $en);
}

function cwModStatusText(string $status): string
{
    return match ($status) {
        'pending' => cwModT('mod_status_pending', '待处理', 'Pending'),
        'approved' => cwModT('mod_status_approved', '已通过', 'Approved'),
        'rejected' => cwModT('mod_status_rejected', '未通过', 'Declined'),
        default => $status,
    };
}

function cwModKindText(string $kind): string
{
    return $kind === 'appeal' ? cwModT('mod_kind_appeal', '申诉', 'Appeal') : cwModT('mod_kind_report', '举报', 'Report');
}

function cwModUntilFromPost(): int
{
    if (!empty($_POST['permanent'])) { return 0; }
    $value = max(1, min(3650, (int)($_POST['duration'] ?? 1)));
    $unit = (string)($_POST['unit'] ?? 'hours');
    $seconds = $unit === 'days' ? 86400 : 3600;
    return time() + ($value * $seconds);
}

function cwModReportById(array $state, string $id): ?array
{
    foreach ($state['reports'] as $r) {
        if (is_array($r) && (string)($r['id'] ?? '') === $id) { return $r; }
    }
    return null;
}

function cwModRandId(string $prefix): string
{
    return $prefix . substr(hash('sha512', $prefix . '|' . time() . '|' . random_bytes(16)), 0, 24);
}

if (!isLoggedIn()) {
    requireLogin(linkTo('moderation'));
}

$me = (string)($_SESSION['user'] ?? '');
$isMod = can('moderate');
$action = (string)($_GET['action'] ?? '');
// 旧申诉入口整体下线：无论 GET/POST，一律跳到新的申诉页。
if ($action === 'appeal') {
    header('Location: ' . linkTo('appeal'), true, 302);
    exit;
}
$notice = '';
$error = '';

if (isset($_GET['ok'])) {
    $notice = match ((string)$_GET['ok']) {
        'report' => cwModT('mod_report_sent', '举报已提交，审核员会收到通知。', 'Report submitted. Auditors have been notified.'),
        'appeal' => cwModT('mod_appeal_sent', '申诉已提交，等待审核。', 'Appeal submitted and queued for review.'),
        'ban' => cwModT('mod_ban_saved', '封禁已生效。', 'Ban is active.'),
        'ipban' => cwModT('mod_ipban_saved', 'IP 已加入黑名单。', 'IP added to blacklist.'),
        'unban' => cwModT('mod_unban_saved', '封禁已解除。', 'Ban removed.'),
        default => '',
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 旧申诉提交接口不再处理任何数据，整体迁移到新申诉页。
    if ((string)($_POST['do'] ?? '') === 'appeal') {
        header('Location: ' . linkTo('appeal'), true, 303);
        exit;
    }
    if (!csrfCheck()) {
        http_response_code(403);
        $error = cwModT('mod_csrf', '校验失败，请重试。', 'Verification failed. Try again.');
    } else {
        $do = (string)($_POST['do'] ?? '');

        if ($do === 'report') {
            $target = trim((string)($_POST['target'] ?? ''));
            $reason = cwModReportText((string)($_POST['reason'] ?? ''), 160);
            $details = cwModReportText((string)($_POST['details'] ?? ''), 1200);
            $ipHash = cwModIpHash(function_exists('cwClientIp') ? cwClientIp() : '');
            if (!cwModUserExists($target)) {
                $error = cwModT('mod_no_user', '目标用户不存在。', 'Target user does not exist.');
            } elseif ($target === $me) {
                $error = cwModT('mod_self_report', '不能举报自己。', 'You cannot report yourself.');
            } elseif ($reason === '') {
                $error = cwModT('mod_reason_required', '请填写举报原因。', 'A reason is required.');
            } elseif (cwModReportTextUnsafe($reason) || cwModReportTextUnsafe($details)) {
                $error = cwModT('mod_report_unsafe', '举报内容包含不允许的脚本代码。', 'The report contains disallowed script code.');
            } else {
                $stateNow = cwModState();
                $myPending = 0;
                $duplicate = false;
                $reasonNorm = mb_strtolower($reason, 'UTF-8');
                foreach ($stateNow['reports'] as $r) {
                    if (!is_array($r) || ($r['reporter'] ?? '') !== $me || ($r['kind'] ?? '') !== 'report') { continue; }
                    if (($r['status'] ?? '') === 'pending') { $myPending++; }
                    if ((string)($r['target'] ?? '') === $target
                        && (int)($r['created'] ?? 0) > time() - 86400
                        && mb_strtolower(trim((string)($r['reason'] ?? '')), 'UTF-8') === $reasonNorm) {
                        $duplicate = true;
                    }
                }
                if ($myPending >= 5) {
                    $error = cwModT('mod_report_pending_many', '你还有太多待处理举报，请等待审核。', 'You have too many pending reports. Wait for review.');
                } elseif ($duplicate) {
                    $error = cwModT('mod_report_duplicate', '相同举报已经提交过了。', 'This report has already been submitted.');
                } else {
                    $guard = cwModReportGuard($me, $target, $reason);
                    if ($guard !== '') {
                        $error = match ($guard) {
                            'slow' => cwModT('mod_report_slow', '举报太频繁，请稍后再试。', 'Reports are too frequent. Try again shortly.'),
                            'pair' => cwModT('mod_report_pair', '你对这个用户的举报太频繁。', 'You are reporting this user too often.'),
                            'duplicate' => cwModT('mod_report_duplicate', '相同举报已经提交过了。', 'This report has already been submitted.'),
                            default => cwModT('mod_report_daily', '你提交的举报太多了，请稍后再试。', 'Too many reports. Try again later.'),
                        };
                    }
                }
                if ($error === '') {
                    $rid = cwModRandId('R-');
                    $ok = cwModMutate(function (array $s) use ($rid, $target, $me, $reason, $details, $ipHash) {
                        $s['reports'][] = [
                            'id' => $rid,
                            'kind' => 'report',
                            'target' => $target,
                            'reporter' => $me,
                            'reason' => $reason,
                            'details' => $details,
                            'reporter_ip_hash' => $ipHash,
                            'status' => 'pending',
                            'created' => time(),
                            'reviewed_by' => '',
                            'reviewed_at' => 0,
                            'ban_id' => '',
                            'ip_bans' => [],
                        ];
                        return $s;
                    });
                    if (!$ok) {
                        $error = cwModT('mod_report_failed', '举报提交失败，请重试。', 'Could not submit the report. Try again.');
                    } else {
                        cwModAudit('report_create', [
                            'actor' => $me,
                            'report_id' => $rid,
                            'target' => $target,
                            'ip_hash' => $ipHash,
                        ]);
                        cwModNotifyAuditorsI18n(
                            'report',
                            'notif_report_admin_title',
                            'notif_report_admin_body',
                            [$me, date('Y-m-d H:i'), $target, $reason],
                            linkTo('moderation')
                        );
                        cwModNotifyI18n($me, 'report_sent', 'notif_report_sent_title', 'notif_report_sent_body', [$target], linkTo('moderation'));
                        header('Location: ' . linkTo('moderation', ['ok' => 'report']), true, 302);
                        exit;
                    }
                }
            }
        }

        if ($do === 'appeal') {
            $reason = trim((string)($_POST['reason'] ?? ''));
            $accountBan = cwModAccountBan($me);
            $ipBans = cwModIpBans(function_exists('cwClientIp') ? cwClientIp() : '');
            if ($accountBan === null && $ipBans === []) {
                $error = cwModT('mod_no_ban', '当前没有可申诉的封禁。', 'There is no active ban to appeal.');
            } elseif ($reason === '') {
                $error = cwModT('mod_reason_required', '请填写申诉理由。', 'A reason is required.');
            } else {
                $pend = cwModState()['reports'];
                foreach ($pend as $r) {
                    if (is_array($r) && ($r['kind'] ?? '') === 'appeal' && ($r['reporter'] ?? '') === $me && ($r['status'] ?? '') === 'pending') {
                        $error = cwModT('mod_appeal_pending', '已有一条待审核的申诉。', 'You already have a pending appeal.');
                        break;
                    }
                }
                if ($error === '') {
                    $rid = cwModRandId('A-');
                    $banId = $accountBan !== null ? (string)($accountBan['record']['id'] ?? '') : '';
                    $ipSpecs = [];
                    foreach ($ipBans as $b) { $ipSpecs[] = (string)($b['spec'] ?? ''); }
                    cwModMutate(function (array $s) use ($rid, $me, $reason, $banId, $ipSpecs) {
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
                            'ip_bans' => $ipSpecs,
                        ];
                        return $s;
                    });
                    cwModNotifyAuditorsI18n(
                        'appeal',
                        'notif_appeal_admin_title',
                        'notif_appeal_admin_body',
                        [$me, date('Y-m-d H:i'), $reason],
                        linkTo('moderation')
                    );
                    header('Location: ' . linkTo('moderation', ['ok' => 'appeal']), true, 302);
                    exit;
                }
            }
        }

        if (in_array($do, ['ban', 'ban_ip', 'unban', 'review'], true)) {
            if (!$isMod) {
                $error = cwModT('mod_forbidden', '只有审核员可以执行这个操作。', 'Only auditors can perform this action.');
            }
            if ($error === '' && $do === 'ban_ip') {
                $ipSpec = trim((string)($_POST['ip_spec'] ?? ''));
                $reason = trim((string)($_POST['reason'] ?? ''));
                if ($ipSpec === '') {
                    $error = cwModT('mod_ip_required', '请填写 IP 地址。', 'An IP address is required.');
                } elseif (cwIpSpecNormalize($ipSpec) === '') {
                    $error = cwModT('mod_bad_ip', 'IP 或 CIDR 格式不正确。', 'Invalid IP or CIDR.');
                } elseif ($reason === '') {
                    $error = cwModT('mod_reason_required', '请填写封禁原因。', 'A reason is required.');
                } else {
                    $until = cwModUntilFromPost();
                    cwModBanIp($ipSpec, $reason, $until, $me);
                    header('Location: ' . linkTo('moderation', ['ok' => 'ipban']), true, 302);
                    exit;
                }
            }
            if ($error === '' && $do === 'ban') {
                $target = trim((string)($_POST['target'] ?? ''));
                $reason = trim((string)($_POST['reason'] ?? ''));
                $ipSpec = trim((string)($_POST['ip_spec'] ?? ''));
                $banIp = !empty($_POST['ban_ip']);
                if (!cwModUserExists($target)) {
                    $error = cwModT('mod_no_user', '目标用户不存在。', 'Target user does not exist.');
                } elseif ($reason === '') {
                    $error = cwModT('mod_reason_required', '请填写封禁原因。', 'A reason is required.');
                } elseif ($banIp && $ipSpec !== '' && cwIpSpecNormalize($ipSpec) === '') {
                    $error = cwModT('mod_bad_ip', 'IP 或 CIDR 格式不正确。', 'Invalid IP or CIDR.');
                } else {
                    $until = cwModUntilFromPost();
                    $accountId = cwModBanAccount($target, $reason, $until, $me);
                    $ipId = '';
                    if ($banIp) {
                        if ($ipSpec === '') { $ipSpec = cwModUserLastIp($target); }
                        if ($ipSpec !== '') { $ipId = cwModBanIp($ipSpec, $reason, $until, $me); }
                    }
                    cwModNotifyI18n(
                        $target,
                        'ban',
                        'notif_ban_direct_title',
                        'notif_ban_direct_body',
                        [$reason, cwModDurationText($until)],
                        linkTo('appeal')
                    );
                    header('Location: ' . linkTo('moderation', ['ok' => 'ban']), true, 302);
                    exit;
                }
            }
            if ($error === '' && $do === 'unban') {
                $kind = (string)($_POST['kind'] ?? '');
                $key = trim((string)($_POST['key'] ?? ''));
                if ($kind === 'account') { cwModUnbanAccount($key); }
                if ($kind === 'ip') { cwModUnbanIp($key); }
                header('Location: ' . linkTo('moderation', ['ok' => 'unban']), true, 302);
                exit;
            }
            if ($error === '' && $do === 'review') {
                $rid = trim((string)($_POST['report_id'] ?? ''));
                $decision = (string)($_POST['decision'] ?? '');
                $state = cwModState();
                $report = cwModReportById($state, $rid);
                if ($report === null || ($report['status'] ?? '') !== 'pending') {
                    $error = cwModT('mod_review_missing', '这条举报不存在或已经处理过。', 'This report is missing or already reviewed.');
                } elseif (!in_array($decision, ['approve', 'reject'], true)) {
                    $error = cwModT('mod_review_bad', '审核结论不正确。', 'Invalid review decision.');
                } else {
                    $kind = (string)($report['kind'] ?? 'report');
                    $target = (string)($report['target'] ?? '');
                    $status = $decision === 'approve' ? 'approved' : 'rejected';
                    $reviewNote = trim((string)($_POST['review_note'] ?? ''));
                    $until = cwModUntilFromPost();
                    $banId = '';
                    $ipBans = [];
                    if ($decision === 'approve' && $kind === 'report') {
                        $reason = (string)($report['reason'] ?? '');
                        $banId = cwModBanAccount($target, $reason, $until, $me, $rid);
                        $ipSpec = trim((string)($_POST['ip_spec'] ?? ''));
                        if (!empty($_POST['ban_ip'])) {
                            if ($ipSpec === '') { $ipSpec = cwModUserLastIp($target); }
                            if ($ipSpec !== '' && cwIpSpecNormalize($ipSpec) !== '') {
                                $ipId = cwModBanIp($ipSpec, $reason, $until, $me, $rid);
                                if ($ipId !== '') { $ipBans[] = ['spec' => cwIpSpecNormalize($ipSpec), 'id' => $ipId]; }
                            }
                        }
                        cwModNotifyI18n(
                            $target,
                            'ban',
                            'notif_ban_direct_title',
                            'notif_ban_by_body',
                            [date('Y-m-d H:i'), $me, $reason, cwModDurationText($until)],
                            linkTo('appeal')
                        );
                        $reporter = (string)($report['reporter'] ?? '');
                        if ($reporter !== '' && $reporter !== $target) {
                            cwModNotifyI18n(
                                $reporter,
                                'report_approved',
                                'notif_report_ok_title',
                                'notif_report_ok_body',
                                [date('Y-m-d H:i'), $me, $target],
                                linkTo('moderation')
                            );
                        }
                    }
                    if ($decision === 'approve' && $kind === 'appeal') {
                        cwModUnbanAccount($target);
                        foreach ((array)($report['ip_bans'] ?? []) as $spec) {
                            if (is_string($spec) && $spec !== '') { cwModUnbanIp($spec); }
                        }
                        cwModNotifyI18n(
                            $target,
                            'appeal_approved',
                            'notif_appeal_ok_title',
                            'notif_appeal_ok_body',
                            [date('Y-m-d H:i'), $me],
                            linkTo('moderation')
                        );
                    }
                    if ($decision === 'reject') {
                        if ($kind === 'appeal') {
                            cwModNotifyI18n(
                                $target,
                                'appeal_rejected',
                                'notif_appeal_bad_title',
                                'notif_appeal_bad_body',
                                [date('Y-m-d H:i'), $me, ($reviewNote !== '' ? $reviewNote : cwNotifT(cwNotifLang($target), 'mod_none'))],
                                linkTo('appeal')
                            );
                        } else {
                            $reporter = (string)($report['reporter'] ?? '');
                            if ($reporter !== '') {
                                cwModNotifyI18n(
                                    $reporter,
                                    'report_rejected',
                                    'notif_report_bad_title',
                                    'notif_report_bad_body',
                                    [date('Y-m-d H:i'), $me, $target],
                                    linkTo('moderation')
                                );
                            }
                        }
                    }
                    cwModMutate(function (array $s) use ($rid, $status, $me, $banId, $ipBans, $reviewNote) {
                        foreach ($s['reports'] as &$r) {
                            if (is_array($r) && (string)($r['id'] ?? '') === $rid) {
                                $r['status'] = $status;
                                $r['reviewed_by'] = $me;
                                $r['reviewed_at'] = time();
                                $r['ban_id'] = $banId;
                                $r['review_note'] = $reviewNote;
                                $r['ip_bans'] = array_merge((array)($r['ip_bans'] ?? []), $ipBans);
                                break;
                            }
                        }
                        unset($r);
                        return $s;
                    });
                    cwModAudit('report_review', [
                        'actor' => $me,
                        'report_id' => $rid,
                        'target' => $target,
                        'decision' => $status,
                    ]);
                    header('Location: ' . linkTo('moderation'), true, 302);
                    exit;
                }
            }
        }
    }
}

$myBan = cwModAccountBan($me);
$myIpBans = cwModIpBans(function_exists('cwClientIp') ? cwClientIp() : '');
$state = cwModState();
$reports = [];
foreach ($state['reports'] as $r) {
    if (!is_array($r)) { continue; }
    $reports[] = $r;
}
usort($reports, static fn($a, $b) => ((int)($b['created'] ?? 0)) <=> ((int)($a['created'] ?? 0)));
$pending = array_values(array_filter($reports, static fn($r) => ($r['status'] ?? '') === 'pending' && ($r['kind'] ?? '') === 'appeal'));
$pendingTotal = count($pending);
$pendingLimit = max(5, (int)($_GET['pending_limit'] ?? 5));
$pendingLimit = min($pendingTotal, $pendingLimit);
$pendingShown = array_slice($pending, 0, $pendingLimit);
[$activeAccounts, $activeIps] = cwModDocs();
$myReports = array_values(array_filter($reports, static fn($r) => ($r['reporter'] ?? '') === $me && ($r['kind'] ?? '') === 'report'));
$myAppeals = array_values(array_filter($reports, static fn($r) => ($r['reporter'] ?? '') === $me && ($r['kind'] ?? '') === 'appeal'));

$reportTarget = trim((string)($_GET['u'] ?? ''));
if ($action === 'report' && $reportTarget === '') { $reportTarget = ''; }

$GLOBALS['pageTitle'] = cwModT('mod_title', '审核与封禁', 'Review and bans');
require CODEX_ROOT . '/Skins/default/header.php';
?>
<div class="mw-page-title"><?= h(cwModT('mod_title', '审核与封禁', 'Review and bans')) ?></div>
<div class="mw-page-sub">
    <span><?= h(cwModT('mod_subtitle', '举报、封禁、IP 黑名单与申诉', 'Reports, bans, IP blacklist and appeals')) ?></span>
    <span>·</span>
    <a href="<?= h(linkTo('translationreview')) ?>"><?= h(cwModT('mod_translation_review', '翻译审核', 'Translation review')) ?></a>
    <span>·</span>
    <span><?= h($me) ?><?= $isMod ? ' · ' . h(groupLabel(userGroup())) : '' ?></span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab<?= $action === 'report' ? ' is-active' : '' ?>" href="<?= h(linkTo('moderation', ['action' => 'report'])) ?>"><?= h(cwModT('mod_tab_report', '举报', 'Report')) ?></a>
    <a class="mw-page-tab<?= $action === 'appeal' ? ' is-active' : '' ?>" href="<?= h(linkTo('appeal')) ?>"><?= h(cwModT('mod_tab_appeal', '申诉', 'Appeal')) ?></a>
    <?php if ($isMod): ?>
    <a class="mw-page-tab" href="#mod-console"><?= h(cwModT('mod_tab_console', '审核台', 'Console')) ?></a>
    <?php endif; ?>
</div>

<?php if ($notice !== ''): ?>
<div class="mw-notice mw-notice-success"><div><?= h($notice) ?></div></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
<div class="mw-notice mw-notice-warning"><div><?= h($error) ?></div></div>
<?php endif; ?>

<?php if ($myBan !== null): ?>
<div class="cw-mod-ban-banner">
    <div class="cw-mod-ban-icon" aria-hidden="true">!</div>
    <div>
        <h2><?= h(cwModT('mod_you_banned', '你的账号已被封禁', 'Your account is banned')) ?></h2>
        <p><?= h(sprintf(cwModT('mod_ban_summary', '原因：%s · 剩余：%s · 标识：%s', 'Reason: %s · Remaining: %s · ID: %s'), (string)($myBan['record']['reason'] ?? ''), cwModDurationText((int)($myBan['record']['until'] ?? 0)), cwBanIdShort((string)($myBan['record']['id'] ?? '')))) ?></p>
        <p><?= h(cwModT('mod_readonly_body', '你无法创建帖子还有编辑，因为您的 IP 有风险或者账号已被封禁，所有功能都只能只读，不可以编辑或上传等操作。', 'You cannot create posts or edit because your IP is at risk or your account is banned. All features are read-only; editing and uploads are disabled.')) ?></p>
    </div>
</div>
<?php endif; ?>

<?php if ($myIpBans !== []): ?>
<div class="mw-notice mw-notice-warning">
    <div><?= h(cwModT('mod_ip_here', '当前 IP 已被列入黑名单：不能注册、编辑或上传。', 'This IP is blacklisted: registration, editing and uploads are blocked.')) ?></div>
    <?php $__ipSpecs = []; foreach ($myIpBans as $__ib): if (!empty($__ib['spec'])) { $__ipSpecs[] = (string)$__ib['spec']; } endforeach; ?>
    <div style="margin-top:6px;word-break:break-all;"><?= h(cwModT('mod_ip_current', '您当前的IP地址是', 'Your current IP address is')) ?> <code><?= h(function_exists('cwClientIp') ? cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '')) ?></code><?= h(cwModT('mod_ip_ban_range', '。封禁的地址段是', '. The banned range is')) ?> <code><?= h(implode('、', $__ipSpecs)) ?></code><?= h(cwModT('mod_ip_ban_range_end', '。', '.')) ?></div>
</div>
<?php endif; ?>

<?php if ($myAppeals !== []): ?>
<h2><?= h(cwModT('mod_my_appeals', '我的申诉', 'My appeals')) ?></h2>
<div class="mw-table-wrap"><table class="mw-table">
    <thead><tr><th><?= h(cwModT('mod_status', '状态', 'Status')) ?></th><th><?= h(cwModT('mod_reason', '理由', 'Reason')) ?></th><th><?= h(cwModT('mod_time', '时间', 'Time')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($myAppeals as $r): ?>
    <tr><td><?= h(cwModStatusText((string)($r['status'] ?? ''))) ?></td><td><?= h((string)($r['reason'] ?? '')) ?></td><td><?= h(fmtTime((int)($r['created'] ?? 0))) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>

<?php if ($action === 'report'): ?>
    <?php if (!cwModUserExists($reportTarget)): ?>
    <div class="mw-notice mw-notice-warning"><div><?= h(cwModT('mod_no_user', '目标用户不存在。', 'Target user does not exist.')) ?></div></div>
    <?php else: ?>
    <h2><?= h(sprintf(cwModT('mod_report_heading', '举报 %s', 'Report %s'), $reportTarget)) ?></h2>
    <form method="post" action="<?= h(linkTo('moderation')) ?>" class="cw-mod-form">
        <?= csrfField() ?>
        <input type="hidden" name="do" value="report">
        <input type="hidden" name="target" value="<?= h($reportTarget) ?>">
        <p><label><?= h(cwModT('mod_reason', '原因', 'Reason')) ?><br>
            <input class="mw-input" type="text" name="reason" maxlength="160" required placeholder="<?= h(cwModT('mod_reason_ph', '例如：挑衅、冒充、破坏页面', 'e.g. harassment, impersonation, page vandalism')) ?>"></label></p>
        <p><label><?= h(cwModT('mod_details', '补充说明', 'Details')) ?><br>
            <textarea class="mw-textarea" name="details" rows="5" maxlength="1200" placeholder="<?= h(cwModT('mod_details_ph', '写清楚发生了什么，方便审核员判断。', 'Describe what happened so an auditor can review it.')) ?>"></textarea></label></p>
        <p><button class="mw-btn mw-btn-primary" type="submit"><?= h(cwModT('mod_submit_report', '提交举报', 'Submit report')) ?></button>
        <a class="mw-btn" href="<?= h(cwUserProfileUrl($reportTarget)) ?>"><?= h(cwModT('mod_back_profile', '返回用户页', 'Back to profile')) ?></a></p>
    </form>
    <?php endif; ?>
<?php endif; ?>

<?php if ($action === 'appeal'): ?>
    <?php if ($myBan === null && $myIpBans === []): ?>
    <div class="mw-notice"><div><?= h(cwModT('mod_no_ban', '当前没有可申诉的封禁。', 'There is no active ban to appeal.')) ?></div></div>
    <?php else: ?>
    <h2><?= h(cwModT('mod_appeal_heading', '提交申诉', 'Submit an appeal')) ?></h2>
    <form method="post" action="<?= h(linkTo('moderation')) ?>" class="cw-mod-form">
        <?= csrfField() ?>
        <input type="hidden" name="do" value="appeal">
        <p><label><?= h(cwModT('mod_reason', '申诉理由', 'Reason')) ?><br>
            <textarea class="mw-textarea" name="reason" rows="6" maxlength="160" required placeholder="<?= h(cwModT('mod_appeal_ph', '说明你认为封禁不应成立的原因。', 'Explain why the ban should be lifted.')) ?>"></textarea></label></p>
        <p><button class="mw-btn mw-btn-primary" type="submit"><?= h(cwModT('mod_submit_appeal', '提交申诉', 'Submit appeal')) ?></button></p>
    </form>
    <?php endif; ?>
<?php endif; ?>

<?php if (!$isMod): ?>
<h2><?= h(cwModT('mod_my_reports', '我的举报', 'My reports')) ?></h2>
<?php if ($myReports === []): ?>
<p class="mw-empty"><?= h(cwModT('mod_no_reports', '你还没有提交过举报。', 'You have not submitted any reports.')) ?></p>
<?php else: ?>
<div class="mw-table-wrap"><table class="mw-table">
    <thead><tr><th><?= h(cwModT('mod_target', '对象', 'Target')) ?></th><th><?= h(cwModT('mod_reason', '原因', 'Reason')) ?></th><th><?= h(cwModT('mod_status', '状态', 'Status')) ?></th><th><?= h(cwModT('mod_time', '时间', 'Time')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($myReports as $r): ?>
        <tr><td><?= h((string)($r['target'] ?? '')) ?></td><td><?= h((string)($r['reason'] ?? '')) ?></td><td><?= h(cwModStatusText((string)($r['status'] ?? ''))) ?></td><td><?= h(fmtTime((int)($r['created'] ?? 0))) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
<?php endif; ?>

<?php if ($isMod): ?>
<div id="mod-console"></div>
<h2><?= h(cwModT('mod_console', '审核台', 'Audit console')) ?></h2>

<h3><?= h(cwModT('mod_pending', '待处理', 'Pending')) ?> (<?= count($pending) ?>)</h3>
<?php if ($pending === []): ?>
<p class="mw-empty"><?= h(cwModT('mod_no_pending', '没有待处理的举报或申诉。', 'No pending reports or appeals.')) ?></p>
<?php else: ?>
<div class="mw-table-wrap"><table class="mw-table" id="mod-pending">
    <thead><tr><th><?= h(cwModT('mod_kind', '类型', 'Type')) ?></th><th><?= h(cwModT('mod_target', '对象', 'Target')) ?></th><th><?= h(cwModT('mod_reason', '原因', 'Reason')) ?></th><th><?= h(cwModT('mod_time', '时间', 'Time')) ?></th><th><?= h(cwModT('mod_action', '处理', 'Action')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($pendingShown as $r): ?>
        <tr>
            <td><?= h(cwModKindText((string)($r['kind'] ?? ''))) ?></td>
            <td><?= h((string)($r['target'] ?? '')) ?></td>
            <td><?= h((string)($r['reason'] ?? '')) ?><?php if (!empty($r['details'])): ?><div class="mw-cell-note"><?= h((string)$r['details']) ?></div><?php endif; ?></td>
            <td><?= h(fmtTime((int)($r['created'] ?? 0))) ?></td>
            <td>
                <form method="post" action="<?= h(linkTo('moderation')) ?>" class="cw-mod-review">
                    <?= csrfField() ?>
                    <input type="hidden" name="do" value="review">
                    <input type="hidden" name="report_id" value="<?= h((string)($r['id'] ?? '')) ?>">
                    <select class="mw-select" name="decision">
                        <option value="approve"><?= h(cwModT('mod_approve', '通过', 'Approve')) ?></option>
                        <option value="reject"><?= h(cwModT('mod_reject', '驳回', 'Reject')) ?></option>
                    </select>
                    <?php if (($r['kind'] ?? '') === 'report'): ?>
                    <input class="mw-input" type="number" name="duration" min="1" max="3650" value="24" style="width:70px">
                    <select class="mw-select" name="unit"><option value="hours"><?= h(cwModT('mod_hours', '小时', 'hours')) ?></option><option value="days"><?= h(cwModT('mod_days', '天', 'days')) ?></option></select>
                    <label class="mw-cell-note"><input type="checkbox" name="ban_ip" value="1"> <?= h(cwModT('mod_also_ip', '同时封 IP', 'Ban IP too')) ?></label>
                    <input class="mw-input" type="text" name="ip_spec" placeholder="IPv4/IPv6、CIDR、起止范围" style="width:130px">
                    <?php endif; ?>
                    <input class="mw-input" type="text" name="review_note" maxlength="200" placeholder="<?= h(cwModT('mod_review_note_ph', '审核说明（可选）', 'Review note (optional)')) ?>">
                    <button class="mw-btn mw-btn-primary" type="submit"><?= h(cwModT('mod_submit', '提交', 'Submit')) ?></button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
<?php if ($pendingTotal > $pendingLimit): ?>
<p class="cw-mod-more"><a class="mw-btn" href="<?= h(linkTo('moderation', ['pending_limit' => min($pendingTotal, $pendingLimit + 5)])) ?>#mod-pending"><?= h(cwModT('mod_view_more_appeals', '查看更多申诉', 'View more appeals')) ?></a></p>
<?php endif; ?>

<h3><?= h(cwModT('mod_direct_ban', '直接封禁', 'Direct ban')) ?></h3>
<form method="post" action="<?= h(linkTo('moderation')) ?>" class="cw-mod-form cw-mod-banform">
    <?= csrfField() ?>
    <input type="hidden" name="do" value="ban">
    <p><label><?= h(cwModT('mod_target', '账号', 'Account')) ?><br><input class="mw-input" type="text" name="target" required></label></p>
    <p><label><?= h(cwModT('mod_reason', '原因', 'Reason')) ?><br><input class="mw-input" type="text" name="reason" maxlength="500" required></label></p>
    <p><label><?= h(cwModT('mod_duration', '时长', 'Duration')) ?><br>
        <input class="mw-input" type="number" name="duration" min="1" max="3650" value="24" style="width:90px">
        <select class="mw-select" name="unit"><option value="hours"><?= h(cwModT('mod_hours', '小时', 'hours')) ?></option><option value="days"><?= h(cwModT('mod_days', '天', 'days')) ?></option></select>
        <label class="mw-cell-note"><input type="checkbox" name="permanent" value="1"> <?= h(cwModT('mod_permanent', '永久', 'Permanent')) ?></label>
    </label></p>
    <p><label class="mw-cell-note"><input type="checkbox" name="ban_ip" value="1"> <?= h(cwModT('mod_also_ip', '同时封禁 IP', 'Also ban IP')) ?></label><br>
        <input class="mw-input" type="text" name="ip_spec" placeholder="IPv4/IPv6、CIDR、起止范围" style="width:260px"></label></p>
    <p><button class="mw-btn mw-btn-primary" type="submit"><?= h(cwModT('mod_ban_submit', '执行封禁', 'Apply ban')) ?></button></p>
</form>

<h3><?= h(cwModT('mod_active_accounts', '生效中的账号封禁', 'Active account bans')) ?></h3>
<?php if ($activeAccounts === []): ?>
<p class="mw-empty"><?= h(cwModT('mod_none', '没有。', 'None.')) ?></p>
<?php else: ?>
<div class="mw-table-wrap"><table class="mw-table">
    <thead><tr><th><?= h(cwModT('mod_target', '账号', 'Account')) ?></th><th><?= h(cwModT('mod_reason', '原因', 'Reason')) ?></th><th><?= h(cwModT('mod_left', '剩余', 'Remaining')) ?></th><th><?= h(cwModT('mod_id', '标识 SHA512', 'SHA512 ID')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($activeAccounts as $b): ?>
    <tr><td><?= h((string)$b['user']) ?></td><td><?= h((string)($b['reason'] ?? '')) ?></td><td><?= h(cwModDurationText((int)($b['until'] ?? 0))) ?></td><td class="cw-mod-hash"><?= h(cwBanIdShort((string)($b['id'] ?? ''))) ?></td>
        <td><form method="post" action="<?= h(linkTo('moderation')) ?>" style="display:inline"><?= csrfField() ?><input type="hidden" name="do" value="unban"><input type="hidden" name="kind" value="account"><input type="hidden" name="key" value="<?= h((string)$b['user']) ?>"><button class="mw-btn" type="submit"><?= h(cwModT('mod_unban', '解除', 'Lift')) ?></button></form></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>

<h3><?= h(cwModT('mod_ip_blacklist', 'IP 黑名单', 'IP blacklist')) ?></h3>
<?php
$cwVisitorIp = function_exists('cwClientIp') ? cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
$cwVisitorKnown = $cwVisitorIp !== '0.0.0.0' && filter_var($cwVisitorIp, FILTER_VALIDATE_IP);
$cwVisitorIsV6 = str_contains($cwVisitorIp, ':');
?>
<p class="mw-cell-note"><?= h(cwModT('mod_your_ip', '您的出口 IP 是', 'Your egress IP is')) ?>
<?php if ($cwVisitorKnown): ?><strong class="cw-mod-hash"><?= h($cwVisitorIp) ?></strong>（<?= $cwVisitorIsV6 ? 'IPv6' : 'IPv4' ?>）<?php else: ?><strong><?= h(cwModT('mod_ip_unknown', '未识别（代理未传出口 IP）', 'Unknown (the proxy did not provide an egress IP)')) ?></strong><?php endif; ?></p>
<p class="mw-cell-note"><?= h(cwModT('mod_ip_protocol', '支持 IPv4 / IPv6，可拉黑单地址、CIDR 网段或起止范围', 'IPv4 and IPv6 are supported. You can block any IP address or CIDR range.')) ?></p>
<form method="post" action="<?= h(linkTo('moderation')) ?>" class="cw-mod-form">
    <?= csrfField() ?>
    <input type="hidden" name="do" value="ban_ip">
    <p><label><?= h(cwModT('mod_ip_address', 'IP 地址 / CIDR', 'IP address / CIDR')) ?><br>
        <input class="mw-input" type="text" name="ip_spec" required placeholder="<?= h(cwModT('mod_ip_placeholder', 'IPv4 或 IPv6，例如 192.0.2.1、2001:db8::1/32、203.0.113.10-203.0.113.20', 'IPv4 or IPv6, e.g. 192.0.2.1 / 2001:db8::1')) ?>" style="width:360px"></label></p>
    <p><label><?= h(cwModT('mod_reason', '原因', 'Reason')) ?><br><input class="mw-input" type="text" name="reason" maxlength="500" required></label></p>
    <p><label><?= h(cwModT('mod_duration', '时长', 'Duration')) ?><br>
        <input class="mw-input" type="number" name="duration" min="1" max="3650" value="24" style="width:90px">
        <select class="mw-select" name="unit"><option value="hours"><?= h(cwModT('mod_hours', '小时', 'hours')) ?></option><option value="days"><?= h(cwModT('mod_days', '天', 'days')) ?></option></select>
        <label class="mw-cell-note"><input type="checkbox" name="permanent" value="1"> <?= h(cwModT('mod_permanent', '永久', 'Permanent')) ?></label>
    </label></p>
    <p><button class="mw-btn mw-btn-primary" type="submit"><?= h(cwModT('mod_ip_add', '加入黑名单', 'Add to blacklist')) ?></button></p>
</form>

<h3><?= h(cwModT('mod_active_ips', '生效中的 IP 黑名单', 'Active IP blacklist')) ?></h3>
<?php if ($activeIps === []): ?>
<p class="mw-empty"><?= h(cwModT('mod_none', '没有。', 'None.')) ?></p>
<?php else: ?>
<div class="mw-table-wrap"><table class="mw-table">
    <thead><tr><th>IP / CIDR</th><th><?= h(cwModT('mod_reason', '原因', 'Reason')) ?></th><th><?= h(cwModT('mod_left', '剩余', 'Remaining')) ?></th><th><?= h(cwModT('mod_id', '标识 SHA512', 'SHA512 ID')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($activeIps as $b): ?>
    <tr><td class="cw-mod-hash"><?= h((string)$b['spec']) ?></td><td><?= h((string)($b['reason'] ?? '')) ?></td><td><?= h(cwModDurationText((int)($b['until'] ?? 0))) ?></td><td class="cw-mod-hash"><?= h(cwBanIdShort((string)($b['id'] ?? ''))) ?></td>
        <td><form method="post" action="<?= h(linkTo('moderation')) ?>" style="display:inline"><?= csrfField() ?><input type="hidden" name="do" value="unban"><input type="hidden" name="kind" value="ip"><input type="hidden" name="key" value="<?= h((string)$b['spec']) ?>"><button class="mw-btn" type="submit"><?= h(cwModT('mod_unban', '解除', 'Lift')) ?></button></form></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
