<?php
function cwKnownTags(): array
{
    return ['b', 'i', 'u', 's', 'center', 'small', 'big', 'sub', 'sup', 'span', 'div', 'p',
        'br', 'hr', 'blockquote', 'code', 'pre', 'details', 'summary', 'dl', 'dt', 'dd',
        'note', 'warning', 'quote', 'ref', 'references', 'gallery', 'poem', 'syntaxhighlight', 'nowiki'];
}

function cwSelfClosingTags(): array
{
    return ['br', 'hr', 'references'];
}

function cwCheckWikiText(string $text, string $fileLabel = '(正文)'): array
{
    $issues = [];
    $lines = preg_split("/\r\n|\n|\r/", $text);

    $sq = 0;
    $cu = 0;
    $tb = 0;
    $sqStart = 1; $cuStart = 1; $tbStart = 1;
    $stack = [];
    $lastHeading = 0;
    $hasRef = false;
    $hasRefs = false;
    $prevListDepth = 0;
    $prevListKind = '';

    foreach ($lines as $idx => $raw) {
        $ln = $idx + 1;
        $line = $raw;

        $sqBefore = $sq;
        $sq += substr_count($line, '[[') - substr_count($line, ']]');
        if ($sqBefore <= 0 && $sq > 0) { $sqStart = $ln; }

        $cuBefore = $cu;
        $cu += substr_count($line, '{{') - substr_count($line, '}}');
        if ($cuBefore <= 0 && $cu > 0) { $cuStart = $ln; }

        if (preg_match('/^\s*\{\|/u', $line)) { if ($tb === 0) { $tbStart = $ln; } $tb++; }
        if (preg_match('/^\s*\|\}/u', $line)) { $tb--; }

        if ($sq < 0) {
            $issues[] = cwIssue('CW-1001', $fileLabel, $ln, '出现了多余的 ]]');
            $sq = 0;
        }
        if ($cu < 0) {
            $issues[] = cwIssue('CW-1002', $fileLabel, $ln, '出现了多余的 }}');
            $cu = 0;
        }
        if ($tb < 0) {
            $issues[] = cwIssue('CW-1003', $fileLabel, $ln, '出现了多余的 |}');
            $tb = 0;
        }

        if (preg_match('/\[\[\s*\]\]/u', $line)) {
            $issues[] = cwIssue('CW-1009', $fileLabel, $ln);
        }

        if (preg_match('/^(={2,6})(.*?)(\1)\s*$/u', $line, $m)) {
            $level = strlen($m[1]);
            $title = $m[2];
            if ($title !== '' && !preg_match('/^\s/', $title)) {
                $issues[] = cwIssue('CW-1007', $fileLabel, $ln, $line);
            }
            if ($lastHeading > 0 && $level > $lastHeading + 1) {
                $issues[] = cwIssue('CW-1006', $fileLabel, $ln, "从 {$lastHeading} 级跳到 {$level} 级");
            }
            $lastHeading = $level;
        }

        if (preg_match('/^([*#]+)\s+/u', $line, $m)) {
            $depth = strlen($m[1]);
            $kind = substr($m[1], -1);
            if ($depth > $prevListDepth + 1) {
                $issues[] = cwIssue('CW-1008', $fileLabel, $ln, "从 {$prevListDepth} 层跳到 {$depth} 层");
            }
            $prevListDepth = $depth;
            $prevListKind = $kind;
        } elseif (trim($line) === '') {
            $prevListDepth = 0;
        }

        if (preg_match_all('/<(\/?)([a-zA-Z][a-zA-Z0-9]*)([^>]*?)(\/?)>/u', $line, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $tag) {
                $closing = $tag[1] === '/';
                $name = strtolower($tag[2]);
                $slash = $tag[4] === '/';
                if (!in_array($name, cwKnownTags(), true)) { continue; }
                if ($name === 'ref' && !$closing) { $hasRef = true; }
                if ($name === 'references') { $hasRefs = true; }

                if ($closing) {
                    $top = end($stack);
                    if ($top === false) {
                        $issues[] = cwIssue('CW-1004', $fileLabel, $ln, "多余的 </{$name}>");
                    } elseif ($top[0] !== $name) {
                        $issues[] = cwIssue('CW-1005', $fileLabel, $ln,
                            "期望 </{$top[0]}>（第 {$top[1]} 行打开），却遇到 </{$name}>");

                        for ($i = count($stack) - 1; $i >= 0; $i--) {
                            if ($stack[$i][0] === $name) { array_splice($stack, $i); break; }
                        }
                    } else {
                        array_pop($stack);
                    }
                } elseif (!in_array($name, cwSelfClosingTags(), true) && !$slash) {
                    $stack[] = [$name, $ln];
                }
            }
        }

        if (preg_match('/^\s*#redirect/i', $line) && !preg_match('/^\s*#redirect\s*\[\[.+\]\]/iu', $line)) {
            $issues[] = cwIssue('CW-1012', $fileLabel, $ln);
        }
    }

    if ($sq > 0) { $issues[] = cwIssue('CW-1001', $fileLabel, $sqStart, "从这里开始的 [[ 没有闭合（共 {$sq} 处）"); }
    if ($cu > 0) { $issues[] = cwIssue('CW-1002', $fileLabel, $cuStart, "从这里开始的 {{ 没有闭合（共 {$cu} 处）"); }
    if ($tb > 0) { $issues[] = cwIssue('CW-1003', $fileLabel, $tbStart, "从这里的 {| 开始表格没有闭合（共 {$tb} 个）"); }
    foreach ($stack as $s) {
        $issues[] = cwIssue('CW-1004', $fileLabel, (int)$s[1], "<{$s[0]}> 没有结束标记");
    }
    if ($hasRef && !$hasRefs) {
        $issues[] = cwIssue('CW-1014', $fileLabel, count($lines));
    }

    usort($issues, function ($a, $b) {
        if ($a['line'] === $b['line']) { return $a['severity'] === 'error' ? -1 : 1; }
        return $a['line'] <=> $b['line'];
    });
    return $issues;
}

function cwCheckPage(string $title): array
{
    global $driver;
    $body = $driver->readPage($title);
    $file = 'Data/Revisions/Wikiword/' . str_replace('/', '%2F', $title) . '.g';
    return cwCheckWikiText($body, $file);
}
