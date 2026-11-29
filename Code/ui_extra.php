<?php

function cwI18nCacheFile(string $lang): string
{
    static $cache = [];
    if ($lang === '') { return ''; }
    if (isset($cache[$lang])) { return $cache[$lang]; }
    $cands = [
        dirname(CODEX_ROOT, 2) . '/.cw_i18n/' . $lang . '.json',
        dirname(CODEX_ROOT) . '/.cw_i18n/' . $lang . '.json',
        CODEX_ROOT . '/.cw_i18n/' . $lang . '.json',
    ];
    foreach ($cands as $f) {
        if (is_file($f)) { return $cache[$lang] = $f; }
    }
    return $cache[$lang] = '';
}

function cwUiUsesChinese(): bool
{
    $code = (string)($GLOBALS['langCode'] ?? 'zh-hans');
    return in_array($code, ['zh-hans', 'zh-hant', 'zh-hk', 'zh-tw'], true);
}

/**
 * 中文 UI 词条 -> 当前语言。
 * 先取语言包里的同义词条（真正的目标语言），没有对应键时退回英文。
 * 这样 191 套语言包、方言包都走同一套词条，不再把中文写死在页面里。
 */
function cwUiMap(): array
{
    static $map = null;
    if ($map !== null) { return $map; }

    $extra = require __DIR__ . '/ui_extra_data.php';
    $en    = require CODEX_ROOT . '/Languages/packs/en.php';
    $zh    = require CODEX_ROOT . '/Languages/packs/zh-hans.php';
    $lang  = (array)($GLOBALS['lang'] ?? []);

    $enToKey = [];
    foreach ($en as $k => $v) {
        if (is_string($v) && $v !== '') { $enToKey[$v] = $k; }
    }

    $map = [];
    $fromPack = [];
    foreach ($zh as $k => $v) {
        if (is_string($v) && $v !== '' && preg_match('/\p{Han}/u', $v)) {
            $native = isset($lang[$k]) && $lang[$k] !== '';
            $map[$v] = $native ? (string)$lang[$k] : (string)($en[$k] ?? $v);
            if ($native) { $fromPack[$v] = true; }
        }
    }
    foreach ($extra as $zhText => $enText) {
        if (!is_string($zhText) || !is_string($enText)) { continue; }
        $out = $enText;
        $native = false;
        if (isset($enToKey[$enText])) {
            $k = $enToKey[$enText];
            if (isset($lang[$k]) && $lang[$k] !== '') { $out = (string)$lang[$k]; $native = true; }
        }
        $map[$zhText] = $out;
        if ($native) { $fromPack[$zhText] = true; }
    }
    // 机器翻译缓存只补语言包没有的词条，不能覆盖语言包里已有的原生译法。
    $packLang = (string)($GLOBALS['langCode'] ?? '');
    if ($packLang !== '' && !in_array($packLang, ['zh-hans', 'zh-hant', 'zh-hk', 'zh-tw'], true)) {
        $i18nFile = cwI18nCacheFile($packLang);
        if (is_file($i18nFile)) {
            $data = json_decode((string)@file_get_contents($i18nFile), true);
            if (is_array($data) && isset($data['strings']) && is_array($data['strings'])) {
                foreach ($data['strings'] as $zhText => $targetText) {
                    if (!is_string($zhText) || !is_string($targetText) || $targetText === '') { continue; }
                    if (!isset($fromPack[$zhText])) { $map[$zhText] = $targetText; }
                }
            }
        }
    }
    // 单字映射会把“所有/没有/已有”拆坏，只保留整词与整句映射。
    foreach ($map as $k => $v) {
        if (preg_match('/^\p{Han}$/u', (string)$k)) { unset($map[$k]); }
        if ((string)$k === '」' || (string)$k === '、') { unset($map[$k]); }
    }
    uksort($map, static fn($a, $b) => strlen($b) <=> strlen($a));
    return $map;
}

function cwUiPatterns(string $text): string
{
    $rules = [
        '/^Total (\d+) 分类$/u' => 'Total $1 categories',
        '/^Total (\d+) 文件$/u' => 'Total $1 files',
        '/^Total (\d+) 项$/u' => 'Total $1 items',
        '/^Total (\d+) 页面链接到本Page$/u' => 'Total $1 pages link to this page',
        '/^Recent (\d+) entries修改记录$/u' => 'Recent $1 changes',
        '/^共 (\d+) 项$/u' => '$1 items',
        '/^共 (\d+) 个词条$/u' => '$1 entries',
        '/^(\d+) 个模板$/u' => '$1 templates',
        '/^(\d+) 字$/u' => '$1 words',
        '/^字数 (\d+) · 词条 (\d+)$/u' => '$1 words · $2 entries',
        '/^合计 ([\d.]+) (KB|MB|GB|B)$/u' => '$1 $2 total',
        '/^已Create account · 管理员 · UID (\d+)$/u' => 'Account created · Administrator · UID $1',
        '/^Signed in: (.+)$/u' => 'Signed in: $1',
        '/^Current：用户：(.+)$/u' => 'Current: User: $1',
        '/^User (.+) 的Watch清单$/u' => "$1's watchlist",
        '/^Revision (\d+)（([^）]+)）与CurrentCompare$/u' => 'Revision $1 ($2) compared with current',
        '/^旧版 (\d+) → 新版 (\d+)$/u' => 'Old revision $1 → New revision $2',
        '/^新增 (\d+) lines$/u' => '$1 lines added',
        '/^删除 (\d+) lines$/u' => '$1 lines removed',
        '/^Recent (\d+) entries修改记录$/u' => 'Recent $1 changes',
        '/^（占 ([\d.]+ (?:KB|MB|GB|B))）$/u' => '($1)',
        '/^(?:版本|Revision) (\d+)（([^）]+)）(?:与|compared with)CurrentCompare$/u' => 'Revision $1 ($2) compared with current',
        '/^旧版 (.+?) → 新版 (.+)$/u' => 'Old revision $1 → New revision $2',
        '/^处理函数 (\d+)$/u' => '$1 handlers',
        '/^订阅数 (\d+)$/u' => '$1 subscriptions',
    ];
    foreach ($rules as $re => $rep) {
        $text = preg_replace($re, $rep, $text) ?? $text;
    }
    return $text;
}

function cwUiTranslateText(string $text): string
{
    if ($text === '' || !preg_match('/\p{Han}/u', $text)) { return $text; }
    $text = cwUiPatterns($text);
    $map  = cwUiMap();
    static $exact = ['有' => 'Yes', '无' => 'No', '或' => 'or', '值' => 'Value', '项' => 'Item', '窄' => 'Narrow', '宽' => 'Wide'];
    if (isset($exact[$text])) { return $exact[$text]; }
    $out  = strtr($text, $map);
    $out  = cwUiPatterns($out);
    static $cleanup = null;
    if ($cleanup === null) { $cleanup = require __DIR__ . '/ui_cleanup_data.php'; }
    $out = strtr($out, $cleanup);
    // 不再把残留 UI 文本写进 /tmp 明文日志。
    return $out;
}

function cwUiTranslateHtml(string $html): string
{
    if (!empty($GLOBALS['cwSkipUiTranslate'])) { return $html; }
    if (cwUiUsesChinese()) { return $html; }

    // 保护脚本、样式、代码块，避免把 CSS/JS 里的中文也当 UI 改写。
    $parts = preg_split('#(<(?:script|style|textarea)\b[^>]*>.*?</(?:script|style|textarea)>)#is',
        $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts)) { return $html; }

    foreach ($parts as $i => $part) {
        if ($i % 2 === 1) { continue; }
        $parts[$i] = preg_replace_callback('/(>|^)([^<]*)(?=<)/u',
            static fn(array $m): string => $m[1] . cwUiTranslateText($m[2]), $part);
    }
    $html = implode('', $parts);

    // 输入框占位符、按钮提示、图片 alt 也属于 UI。
    $html = preg_replace_callback(
        '/\b(placeholder|title|aria-label|alt)="([^"]*)"/u',
        static function (array $m): string {
            $v = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return $m[1] . '="' . h(cwUiTranslateText($v)) . '"';
        },
        $html
    );
    static $finalCleanup = null;
    if ($finalCleanup === null) { $finalCleanup = require __DIR__ . '/ui_cleanup_data.php'; }
    $html = strtr($html, $finalCleanup);
    return $html;
}

/**
 * 登录 / 注册 / 账号页优先取运行时语言缓存里的完整译文。
 * 语言包里已有完整译法时不覆盖；缓存缺这条时再退回语言包。
 */
function lt(string $key, string $default = ''): string
{
    static $zh = null;
    if ($zh === null) {
        $f = CODEX_ROOT . '/Languages/packs/zh-hans.php';
        $zh = is_file($f) ? (array)require $f : [];
    }
    $z = (string)($zh[$key] ?? $default);
    if ($z === '') { return t($key, $default); }
    if (cwUiUsesChinese()) { return t($key, $z); }
    $packed = t($key, $z);
    // 语言包本身没有夹英文时优先用语言包，避免运行时缓存里的残片覆盖完整译文。
    $enWords = '/(?:\b(?:the|and|to|of|in|for|with|is|are|this|that|from|by|on|or|not|you|your|can|only|sign|login|password|account|page|search|user|settings|edit|record|primary|secondary|hardware|device|reset|browser|error|failed|bound|typing)\b)/i';
    if ($packed !== '' && $packed !== $key && !preg_match($enWords, $packed)) { return $packed; }
    $lang = (string)($GLOBALS['langCode'] ?? '');
    $file = cwI18nCacheFile($lang);
    if ($lang !== '' && is_file($file)) {
        $d = json_decode((string)@file_get_contents($file), true);
        $v = is_array($d) && isset($d['strings'][$z]) ? (string)$d['strings'][$z] : '';
        if ($v !== '' && $v !== $z && !preg_match('/\p{Han}/u', $v)) { return $v; }
    }
    return t($key, $z);
}
