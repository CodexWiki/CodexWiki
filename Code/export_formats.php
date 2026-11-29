<?php
declare(strict_types=1);

function cwWikiToMarkdown(string $wikitext): string
{
    $text = str_replace(["\r\n", "\r"], "\n", $wikitext);

    $refs = [];
    $text = preg_replace_callback('/<ref>(.*?)<\/ref>/su', function ($m) use (&$refs) {
        $refs[] = trim($m[1]);
        return '[^' . count($refs) . ']';
    }, $text) ?? $text;
    $text = str_replace('<references/>', '', $text);
    $text = preg_replace('/<references\s*\/>/u', '', $text) ?? $text;

    $text = preg_replace_callback('/\{\|(.*?)\|\}/su', function ($m) {
        $rows = [];
        $lines = preg_split("/\n/", trim($m[1]));
        $isHeader = false;
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line === '|-') { $isHeader = false; continue; }
            if (str_starts_with($line, '!')) {
                $cells = preg_split('/!!/', ltrim($line, '!'));
                $rows[] = ['h', array_map('trim', $cells)];
                $isHeader = true;
                continue;
            }
            if (str_starts_with($line, '|')) {
                $cells = preg_split('/\|\|/', ltrim($line, '|'));
                $rows[] = ['d', array_map('trim', $cells)];
            }
        }
        if (!$rows) { return ''; }

        $header = null;
        foreach ($rows as $r) {
            if ($r[0] === 'h') { $header = $r[1]; break; }
        }
        if ($header === null) {
            $cols = count($rows[0][1]);
            $header = array_fill(0, $cols, '');
        }
        $out = "\n| " . implode(' | ', $header) . " |\n";
        $out .= "| " . implode(' | ', array_fill(0, count($header), '---')) . " |\n";
        foreach ($rows as $r) {
            if ($r[0] === 'h') { continue; }
            $out .= "| " . implode(' | ', $r[1]) . " |\n";
        }
        return $out;
    }, $text) ?? $text;

    $headTokens = [];
    $text = preg_replace_callback('/^[=]{2,6}\s*(.*?)\s*[=]{2,6}$/mu', function ($m) use (&$headTokens) {
        $token = "%%H" . count($headTokens) . "%%";
        $headTokens[$token] = "\n## " . trim($m[1]) . "\n";
        return $token;
    }, $text) ?? $text;

    $text = preg_replace_callback('/\[\[File:(.*?)\]\]/su', function ($m) {
        $parts = explode('|', $m[1]);
        $file = trim($parts[0]);
        $alt = '';
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '' && !preg_match('/^(左|右|居中|none|left|right|center|1|\d+)$/u', $p)) { $alt = $p; }
        }
        return '![' . ($alt !== '' ? $alt : $file) . '](Data/Images/' . $file . ')';
    }, $text) ?? $text;

    $text = preg_replace_callback('/\[\[([^\]|]+)\|([^\]]+)\]\]/u', function ($m) {
        return '[' . trim($m[2]) . '](' . cwMarkdownEscapeUrl(trim($m[1])) . ')';
    }, $text) ?? $text;
    $text = preg_replace_callback('/\[\[([^\]]+)\]\]/u', function ($m) {
        $t = trim($m[1]);
        return '[' . $t . '](' . cwMarkdownEscapeUrl($t) . ')';
    }, $text) ?? $text;

    $text = preg_replace_callback('/\[(https?:\/\/[^\s\]]+)\s+([^\]]+)\]/u', function ($m) {
        return '[' . trim($m[2]) . '](' . trim($m[1]) . ')';
    }, $text) ?? $text;

    $text = preg_replace("/'''(.+?)'''/su", '**$1**', $text) ?? $text;
    $text = preg_replace("/''(.+?)''/su", '*$1*', $text) ?? $text;

    $text = preg_replace('/^(\*+)\s+/mu', '- ', $text) ?? $text;
    $text = preg_replace('/^(#+)\s+/mu', '1. ', $text) ?? $text;

    $text = preg_replace_callback('/\{\{(.+?)\}\}/su', function ($m) {
        return '`{{' . trim($m[1]) . '}}`';
    }, $text) ?? $text;

    $text = preg_replace('/<[^>]{0,200}>/u', '', $text) ?? $text;

    if ($refs) {
        $text .= "\n\n";
        foreach ($refs as $i => $r) {
            $text .= '[^' . ($i + 1) . ']: ' . $r . "\n";
        }
    }

    foreach ($headTokens as $token => $html) { $text = str_replace($token, $html, $text); }

    $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
    return trim($text) . "\n";
}

function cwMarkdownEscapeUrl(string $s): string
{
    return str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $s);
}

function cwWikiToPlainText(string $wikitext): string
{
    $text = str_replace(["\r\n", "\r"], "\n", $wikitext);

    $text = preg_replace_callback('/\{\|(.*?)\|\}/su', function ($m) {
        $lines = preg_split("/\n/", trim($m[1]));
        $out = '';
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line === '|-') { continue; }
            if (str_starts_with($line, '!')) {
                $cells = preg_split('/!!/', ltrim($line, '!'));
            } elseif (str_starts_with($line, '|')) {
                $cells = preg_split('/\|\|/', ltrim($line, '|'));
            } else {
                continue;
            }
            $out .= implode('  |  ', array_map('trim', $cells)) . "\n";
        }
        return $out;
    }, $text) ?? $text;

    $text = preg_replace_callback('/^[=]{2,6}\s*(.*?)\s*[=]{2,6}$/mu', function ($m) {
        $t = trim($m[1]);
        return "\n" . $t . "\n" . str_repeat('=', mb_strlen($t, 'UTF-8')) . "\n";
    }, $text) ?? $text;

    $text = preg_replace_callback('/\[\[File:([^|\]]+)([^\]]*)\]\]/u', function ($m) {
        return '［图片：' . trim($m[1]) . '］';
    }, $text) ?? $text;

    $text = preg_replace_callback('/\[\[([^\]|]*)\|([^\]]*)\]\]/u', fn($m) => $m[2], $text) ?? $text;
    $text = preg_replace_callback('/\[\[([^\]]*)\]\]/u', fn($m) => $m[1], $text) ?? $text;
    $text = preg_replace_callback('/\[(https?:\/\/[^\s\]]+)\s+([^\]]+)\]/u', fn($m) => $m[2] . '（' . $m[1] . '）', $text) ?? $text;

    $text = str_replace(["'''", "''"], '', $text);

    $text = preg_replace('/^(\*+)\s+/mu', '· ', $text) ?? $text;
    $text = preg_replace('/^(#+)\s+/mu', '· ', $text) ?? $text;

    $text = preg_replace('/\{\{[^{}]{0,300}\}\}/u', '', $text) ?? $text;
    $text = preg_replace('/<[^>]{0,200}>/u', '', $text) ?? $text;

    $text = preg_replace('/__\w+__/', '', $text) ?? $text;

    $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
    return trim($text) . "\n";
}

function cwPageToJson(array $page): string
{
    $content = (string)($page['content'] ?? '');
    $data = [
        'schema'      => 'codexwiki.page/1',
        'title'       => (string)($page['title'] ?? ''),
        'revision'    => (int)($page['rev'] ?? 0),
        'author'      => (string)($page['author'] ?? ''),
        'summary'     => (string)($page['summary'] ?? ''),
        'modified'    => (string)($page['time'] ?? ''),
        'wikitext'    => $content,
        'plaintext'   => cwWikiToPlainText($content),
        'markdown'    => cwWikiToMarkdown($content),
        'characters'  => cwTextWordCount($content),
        'words'       => cwTextWords($content),
        'keywords'    => array_keys(cwTextKeywords($content, 8)),
    ];
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
}

function cwSendDownload(string $filename, string $mime): void
{

    $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'export';
    header('Content-Type: ' . $mime . '; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
    header('X-Content-Type-Options: nosniff');
}
