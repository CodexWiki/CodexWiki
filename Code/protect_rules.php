<?php
function defaultProtectRules(): array
{
    $rules = [
        ['level' => 'full', 'pattern' => '首页'],
        ['level' => 'full', 'pattern' => '特殊页面'],
        ['level' => 'full', 'pattern' => '隐私政策'],
        ['level' => 'full', 'pattern' => '免责声明'],
        ['level' => 'full', 'pattern' => '使用条款'],
        ['level' => 'full', 'pattern' => '关于CodexWiki'],
        ['level' => 'semi', 'pattern' => '模板:*'],
        ['level' => 'semi', 'pattern' => '帮助:*'],
    ];

    // 初始页标题会跟随安装语言；把当前语言的四个标题也纳入默认保护，避免英文站漏保护。
    if (function_exists('t')) {
        foreach ([
            'footer_privacy'    => '隐私政策',
            'footer_about'      => '关于CodexWiki',
            'footer_disclaimer' => '免责声明',
            'footer_terms'      => '使用条款',
        ] as $key => $fallback) {
            $title = trim((string)t($key, $fallback));
            if ($title !== '' && $title !== $fallback) {
                $rules[] = ['level' => 'full', 'pattern' => $title];
            }
        }
    }
    return $rules;
}

function protectRulesFile(): string
{
    return CODEX_ROOT . '/Data/System/protectrules.json';
}

function protectRules(): array
{
    static $cache = null;
    if ($cache !== null) { return $cache; }
    $f = protectRulesFile();
    if (is_file($f)) {
        $d = json_decode((string)@file_get_contents($f), true);
        if (is_array($d) && $d) { return $cache = $d; }
    }
    return $cache = defaultProtectRules();
}

function protectRulesSave(array $rules): void
{
    $dir = dirname(protectRulesFile());
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    cwSaveJson(protectRulesFile(), array_values($rules));
}


function protectRulesHistoryFile(): string
{
    return CODEX_ROOT . '/Data/System/protectrules-history.json';
}

function protectRulesHistory(): array
{
    $f = protectRulesHistoryFile();
    if (!is_file($f)) { return []; }
    $d = json_decode((string)@file_get_contents($f), true);
    return is_array($d) ? array_values($d) : [];
}

function protectRulesHistorySave(array $entries): void
{
    $dir = dirname(protectRulesHistoryFile());
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    cwSaveJson(protectRulesHistoryFile(), array_values($entries));
}

function protectRulesAdd(string $level, string $pattern): array
{
    $level = trim($level);
    $pattern = trim($pattern);
    if (!in_array($level, ['full', 'semi'], true)) {
        return [false, '级别只能是 full 或 semi。'];
    }
    if ($pattern === '') {
        return [false, '标题不能为空。'];
    }
    foreach (protectRules() as $r) {
        if ((string)($r['level'] ?? '') === $level && (string)($r['pattern'] ?? '') === $pattern) {
            return [false, '这条规则已经存在，没有重复添加。'];
        }
    }
    $rules = protectRules();
    $rules[] = ['level' => $level, 'pattern' => $pattern];
    protectRulesSave($rules);
    $h = protectRulesHistory();
    $h[] = ['action' => 'add', 'level' => $level, 'pattern' => $pattern, 'time' => time(), 'undone' => false];
    protectRulesHistorySave($h);
    return [true, '已添加：' . $level . ' ' . $pattern];
}

function protectRulesCanUndo(): bool
{
    foreach (array_reverse(protectRulesHistory()) as $e) {
        if (($e['action'] ?? '') === 'add' && empty($e['undone'])) { return true; }
    }
    return false;
}

function protectRulesUndoLast(): array
{
    $h = protectRulesHistory();
    for ($i = count($h) - 1; $i >= 0; $i--) {
        if (($h[$i]['action'] ?? '') !== 'add' || !empty($h[$i]['undone'])) { continue; }
        $level = (string)($h[$i]['level'] ?? '');
        $pattern = (string)($h[$i]['pattern'] ?? '');
        $rules = protectRules();
        for ($j = count($rules) - 1; $j >= 0; $j--) {
            if ((string)($rules[$j]['level'] ?? '') === $level && (string)($rules[$j]['pattern'] ?? '') === $pattern) {
                array_splice($rules, $j, 1);
                protectRulesSave($rules);
                break;
            }
        }
        $h[$i]['undone'] = true;
        $h[$i]['undo_time'] = time();
        protectRulesHistorySave($h);
        return [true, '已撤销：' . $level . ' ' . $pattern];
    }
    return [false, '没有可撤销的新增规则。'];
}

function protectPatternMatch(string $pattern, string $title): bool
{
    $pattern = trim($pattern);
    if ($pattern === '') { return false; }
    if (str_ends_with($pattern, '*')) {
        $prefix = substr($pattern, 0, -1);
        return $prefix !== '' && (mb_strpos($title, $prefix) === 0);
    }
    if (mb_strpos($pattern, '*') === 0) {
        $suffix = substr($pattern, 1);
        return $suffix !== '' && (mb_strlen($title) >= mb_strlen($suffix)) && mb_substr($title, -mb_strlen($suffix)) === $suffix;
    }
    return $title === $pattern;
}

function protectLevelOf(string $title): string
{
    $rank = ['none' => 0, 'semi' => 1, 'full' => 2];
    $level = 'none';
    foreach (protectRules() as $r) {
        $l = (string)($r['level'] ?? 'none');
        $p = (string)($r['pattern'] ?? '');
        if (!isset($rank[$l])) { continue; }
        if (protectPatternMatch($p, $title) && $rank[$l] > $rank[$level]) {
            $level = $l;
        }
    }
    return $level;
}

function canEditTitle(string $title): bool
{
    $level = protectLevelOf($title);
    $group = userGroup();
    if ($level === 'full') { return $group === 'sysop'; }
    if (!isLoggedIn()) { return false; }   
    if ($level === 'semi') { return true; }
    return true;
}

function protectLevelLabel(string $level): string
{
    return ['none' => '不保护', 'semi' => '半保护（仅登录用户）', 'full' => '全保护（仅管理员）'][$level] ?? $level;
}
