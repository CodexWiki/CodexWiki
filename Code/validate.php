<?php
declare(strict_types=1);

function cwValidateTitle(string $title): array
{
    $issues = [];
    $t = trim($title);

    if ($t === '') {
        return [['field' => 'title', 'code' => 'CW-4101', 'message' => '标题不能为空']];
    }
    if (mb_strlen($t, 'UTF-8') > 100) {
        $issues[] = ['field' => 'title', 'code' => 'CW-4102',
            'message' => '标题最长 100 个字符，当前 ' . mb_strlen($t, 'UTF-8') . ' 个'];
    }
    if (preg_match('/[\\\\*?"<>|]/', $t)) {
        $issues[] = ['field' => 'title', 'code' => 'CW-4103',
            'message' => '标题不能包含 \\ * ? " < > | 这些字符'];
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $t)) {
        $issues[] = ['field' => 'title', 'code' => 'CW-4104',
            'message' => '标题包含控制字符，请重新输入'];
    }
    if (preg_match('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]/u', $t)) {
        $issues[] = ['field' => 'title', 'code' => 'CW-4109',
            'message' => '标题包含零宽或方向控制字符，请删掉后重试'];
    }
    if (mb_substr($t, 0, 1, 'UTF-8') === '.') {
        $issues[] = ['field' => 'title', 'code' => 'CW-4105',
            'message' => '标题不能以点开头'];
    }
    if (preg_match('/^[\s\p{P}\p{S}]+$/u', $t)) {
        $issues[] = ['field' => 'title', 'code' => 'CW-4106',
            'message' => '标题不能只有符号'];
    }

    if (preg_match('#//+#', $t)) {
        $issues[] = ['field' => 'title', 'code' => 'CW-4107',
            'message' => '标题里不能出现连续的斜杠'];
    }

    if (strpos($t, '..') !== false) {
        $issues[] = ['field' => 'title', 'code' => 'CW-4108',
            'message' => '标题不能包含 ..'];
    }
    return $issues;
}

function cwValidateSummary(string $summary): array
{
    $s = trim($summary);
    if ($s === '') { return []; }
    $issues = [];
    if (mb_strlen($s, 'UTF-8') > 200) {
        $issues[] = ['field' => 'summary', 'code' => 'CW-4111',
            'message' => '编辑摘要最长 200 个字符，当前 ' . mb_strlen($s, 'UTF-8') . ' 个'];
    }
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $s)) {
        $issues[] = ['field' => 'summary', 'code' => 'CW-4112',
            'message' => '摘要包含不可见控制字符'];
    }
    return $issues;
}

function cwValidateContent(string $content, int $maxBytes = 2097152): array
{
    $issues = [];
    if (strlen($content) > $maxBytes) {
        $issues[] = ['field' => 'content', 'code' => 'CW-4121',
            'message' => '正文超过 ' . round($maxBytes / 1048576, 1) . ' MB，请拆分到子页面'];
    }
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $content)) {
        $issues[] = ['field' => 'content', 'code' => 'CW-4122',
            'message' => '正文包含二进制控制字符，可能粘贴了错误内容'];
    }
    return $issues;
}

function cwValidateUploadName(string $filename, array $allowExt = ['png', 'jpg', 'jpeg', 'gif', 'webp']): array
{
    $issues = [];
    $name = trim(basename($filename));

    if ($name === '') {
        return [['field' => 'file', 'code' => 'CW-4131', 'message' => '文件名为空']];
    }
    if (strlen($name) > 120) {
        $issues[] = ['field' => 'file', 'code' => 'CW-4132', 'message' => '文件名过长，请控制在 120 字节以内'];
    }
    if (!preg_match('/^[A-Za-z0-9_\-\x{4e00}-\x{9fa5}]+(?:\.[A-Za-z0-9]+)$/u', $name)) {
        $issues[] = ['field' => 'file', 'code' => 'CW-4133',
            'message' => '文件名只能包含字母、数字、下划线、连字符、中文，且只能有一个扩展名'];
    }

    if (preg_match('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}]/u', $name)) {
        $issues[] = ['field' => 'file', 'code' => 'CW-4137', 'message' => '文件名包含控制字符或方向伪装字符，已拒绝'];
    }
    if (preg_match('/\.(php|phtml|phar|asp|jsp|cgi|sh|exe|bat|js|html?)\./i', $name)) {
        $issues[] = ['field' => 'file', 'code' => 'CW-4134', 'message' => '检测到双扩展名，已拒绝'];
    }
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, array_map('strtolower', $allowExt), true)) {
        $issues[] = ['field' => 'file', 'code' => 'CW-4135',
            'message' => '扩展名 ' . ($ext === '' ? '（空）' : $ext) . ' 不在允许列表（' . implode(' / ', $allowExt) . '）'];
    }

    $reserved = ['logo', 'wordmark', 'favicon', 'a2', 'a3', 'footer-text', 'og'];
    if (in_array(strtolower(pathinfo($name, PATHINFO_FILENAME)), $reserved, true)) {
        $issues[] = ['field' => 'file', 'code' => 'CW-4136',
            'message' => '这个文件名是站点品牌保留名，不能用于普通上传'];
    }
    return $issues;
}

function cwCleanQuery(string $q, int $maxLen = 80): string
{
    $q = cwToHalfWidth($q);
    $q = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $q) ?? '';
    $q = preg_replace('/[<>{}|]/u', ' ', $q) ?? '';
    $q = preg_replace('/[\s\p{Zs}]+/u', ' ', $q) ?? '';
    return cwTextTruncate(trim($q), $maxLen);
}

function cwValidateUsername(string $name): array
{
    $issues = [];
    $n = trim($name);
    if ($n === '') {
        return [['field' => 'username', 'code' => 'CW-4141', 'message' => '用户名不能为空']];
    }
    if (mb_strlen($n, 'UTF-8') < 2 || mb_strlen($n, 'UTF-8') > 30) {
        $issues[] = ['field' => 'username', 'code' => 'CW-4142', 'message' => '用户名长度需在 2-30 个字符之间'];
    }
    if (!preg_match('/^[\p{Han}A-Za-z0-9_\-\.]+$/u', $n)) {
        $issues[] = ['field' => 'username', 'code' => 'CW-4143',
            'message' => '用户名只能包含中文、字母、数字、下划线、连字符、点'];
    }
    if (preg_match('/^\.|\.$/', $n)) {
        $issues[] = ['field' => 'username', 'code' => 'CW-4144', 'message' => '用户名不能以点开头或结尾'];
    }
    if (preg_match('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]/u', $n)) {
        $issues[] = ['field' => 'username', 'code' => 'CW-4146', 'message' => '用户名包含零宽字符，已拒绝'];
    }
    if (in_array(mb_strtolower($n, 'UTF-8'), ['admin', 'root', 'sysop', 'guest', 'system'], true)) {
        $issues[] = ['field' => 'username', 'code' => 'CW-4145', 'message' => '这个用户名是系统保留字'];
    }
    return $issues;
}

function cwPasswordPolicyText(): string
{
    return t('register_password_policy');
}


function cwPasswordScore(string $pass, string $username = '', string $email = ''): int
{
    $len = mb_strlen($pass, 'UTF-8');
    if ($len === 0) { return 0; }

    $classes = 0;
    if (preg_match('/[a-z]/', $pass)) { $classes++; }
    if (preg_match('/[A-Z]/', $pass)) { $classes++; }
    if (preg_match('/[0-9]/', $pass)) { $classes++; }
    if (preg_match('/[^A-Za-z0-9]/u', $pass)) { $classes++; }

    $chars = preg_split('//u', $pass, -1, PREG_SPLIT_NO_EMPTY);
    $unique = is_array($chars) ? count(array_unique($chars)) : 0;
    $special = preg_match_all('/[^A-Za-z0-9]/u', $pass);

    $score = min(40, (int)round($len * 2.6));
    $score += $classes * 8;
    $score += min(12, (int)round(($unique / max(1, $len)) * 12));
    $score += min(10, (int)$special * 4);

    $low = mb_strtolower($pass, 'UTF-8');
    $norm = strtr($low, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '@' => 'a', '$' => 's']);
    $weak = cwWeakPasswordList();
    foreach ($weak as $w) {
        if ($low === $w || $norm === $w || (mb_strlen($w, 'UTF-8') >= 5
            && (mb_strpos($low, $w) !== false || mb_strpos($norm, $w) !== false))) {
            $score -= 40;
            break;
        }
    }
    if (preg_match('/(?:19|20)\d{2}/', $pass)) { $score -= 15; }
    if (preg_match('/(.{2,4})\1{2,}/u', $pass)) { $score -= 20; }
    if (cwPasswordHasSequence($low)) { $score -= 25; }
    if (cwPasswordHitsIdentity($low, $norm, $username, $email)) { $score -= 30; }
    if ($unique < 8) { $score -= 25; }

    return max(0, min(100, $score));
}

function cwWeakPasswordList(): array
{
    return [
        'password', 'passw0rd', 'p@ssword', 'pa55word', '123456', '1234567',
        '12345678', '123456789', '1234567890', 'qwerty', 'qwertyui', 'qwerty123',
        'abc123', 'abc12345', '111111', '000000', '666666', '888888', '123123',
        'admin', 'admin123', 'root', 'root1234', 'welcome', 'welcome1', 'letmein',
        'letmein1', 'iloveyou', 'monkey', 'dragon', 'master', 'shadow', 'superman',
        'batman', 'trustno1', 'sunshine', 'princess', 'flower', 'freedom', 'starwars',
        'computer', 'michelle', 'jessica', 'daniel', 'michael', 'hello123', 'secret',
        'hunter', 'ranger', 'buster', 'soccer', 'hockey', 'killer', 'george',
        'charlie', 'thomas', 'robert', 'access', 'matrix', 'mustang', 'merlin',
        'diamond', 'bigdog', 'snoopy', 'football', 'baseball', 'whatever', 'lovely',
        'aaaa1111', 'codexwiki', 'wiki1234', 'changeme', 'default123', 'test1234',
        '1qaz2wsx', 'qazwsx', 'zaq12wsx', '!qaz2wsx', 'passw0rd!', 'p@ssw0rd',
    ];
}

function cwPasswordHasSequence(string $low): bool
{
    $seqs = ['abcdefghijklmnopqrstuvwxyz', '0123456789', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm'];
    foreach ($seqs as $seq) {
        for ($i = 0; $i + 3 <= strlen($seq); $i++) {
            $tri = substr($seq, $i, 3);
            if (mb_strpos($low, $tri) !== false || mb_strpos($low, strrev($tri)) !== false) {
                return true;
            }
        }
    }
    return false;
}

function cwPasswordHitsIdentity(string $low, string $norm, string $username = '', string $email = ''): bool
{
    $tokens = [];
    $u = mb_strtolower(trim($username), 'UTF-8');
    if (mb_strlen($u, 'UTF-8') >= 3) { $tokens[] = $u; }
    $e = mb_strtolower(trim($email), 'UTF-8');
    if ($e !== '') {
        $local = strstr($e, '@', true);
        if ($local !== false && mb_strlen($local, 'UTF-8') >= 3) { $tokens[] = $local; }
        if (mb_strlen($e, 'UTF-8') >= 3) { $tokens[] = $e; }
    }
    foreach ($tokens as $t) {
        if (mb_strpos($low, $t) !== false || mb_strpos($norm, $t) !== false) { return true; }
    }
    return false;
}

function cwValidatePassword(string $pass, string $username = '', string $email = ''): array
{
    $issues = [];

    $len = mb_strlen($pass, 'UTF-8');
    if ($len < 14) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4151',
            'message' => '密码至少 14 个字符，当前 ' . $len . ' 个'];
    }
    if (strlen($pass) > 200) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4152', 'message' => '密码过长'];
    }
    if (preg_match('/^\d+$/u', $pass)) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4153', 'message' => '密码不能是纯数字'];
    }

    $classes = 0;
    if (preg_match('/[a-z]/', $pass)) { $classes++; }
    if (preg_match('/[A-Z]/', $pass)) { $classes++; }
    if (preg_match('/[0-9]/', $pass)) { $classes++; }
    if (preg_match('/[^A-Za-z0-9]/u', $pass)) { $classes++; }
    if ($classes < 4) {
        $missing = [];
        if (!preg_match('/[a-z]/', $pass)) { $missing[] = '小写字母'; }
        if (!preg_match('/[A-Z]/', $pass)) { $missing[] = '大写字母'; }
        if (!preg_match('/[0-9]/', $pass)) { $missing[] = '数字'; }
        if (!preg_match('/[^A-Za-z0-9]/u', $pass)) { $missing[] = '特殊字符'; }
        $issues[] = ['field' => 'password', 'code' => 'CW-4154',
            'message' => '密码必须同时包含大写字母、小写字母、数字、特殊字符，还缺：'
                . implode('、', $missing)];
    }

    
    if (preg_match('/(.)\1{2,}/u', $pass)) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4155',
            'message' => '密码里有连续重复 3 次以上的字符'];
    }

    $low = mb_strtolower($pass, 'UTF-8');
    
    $norm = strtr($low, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '@' => 'a', '$' => 's']);
    foreach (cwWeakPasswordList() as $w) {
        if ($low === $w || $norm === $w || (mb_strlen($w, 'UTF-8') >= 5
            && (mb_strpos($low, $w) !== false || mb_strpos($norm, $w) !== false))) {
            $issues[] = ['field' => 'password', 'code' => 'CW-4156',
                'message' => '密码包含常见弱口令「' . $w . '」，换一个'];
            break;
        }
    }

    
    if (cwPasswordHasSequence($low)) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4158',
            'message' => '密码包含连续序列或键盘顺序，换掉 abc/123/qwerty 这类片段'];
    }

    
    if (preg_match('/(?:19|20)\d{2}/', $pass)) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4163',
            'message' => '密码不能包含 1900-2099 的年份'];
    }

    
    if (preg_match('/(.{2,4})\1{2,}/u', $pass)) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4162',
            'message' => '密码里有重复片段，不要用 ababab 这类结构'];
    }

    
    if (cwPasswordHitsIdentity($low, $norm, $username, $email)) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4159',
            'message' => '密码不能包含用户名或邮箱'];
    }

    
    $chars = preg_split('//u', $pass, -1, PREG_SPLIT_NO_EMPTY);
    if (is_array($chars) && count(array_unique($chars)) < 8) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4160',
            'message' => '密码重复字符太多，至少要有 8 个不同字符'];
    }

    if (preg_match('/^(.)\1+$/u', $pass)) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4157',
            'message' => '密码不能是同一个字符重复'];
    }

    $score = cwPasswordScore($pass, $username, $email);
    if ($score < 80) {
        $issues[] = ['field' => 'password', 'code' => 'CW-4161',
            'message' => '密码强度评分 ' . $score . '/100，至少需要 80：再长一点、增加不同字符，避开常见词/年份/序列'];
    }
    return $issues;
}

function cwIssuesText(array $issues): string
{
    $parts = [];
    foreach ($issues as $i) {
        $parts[] = ($i['code'] ?? '') . ' ' . ($i['message'] ?? '');
    }
    return implode('；', $parts);
}
