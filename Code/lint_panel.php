<?php
function cwLintBeforeSave(string $title, string $content): array
{
    $path = 'Data/Revisions/Wikiword/' . str_replace('/', '%2F', $title) . '.g';
    return cwCheckWikiText($content, $path);
}

function cwLintPanel(array $issues): string
{
    if (!$issues) { return ''; }
    $html = '<div class="mw-notice mw-notice-warning"><div>';
    $html .= '<strong>语法检查发现 ' . count($issues) . ' 处问题</strong>（不阻止保存，但建议先修）：';
    $html .= '<ul style="margin:8px 0 0 18px;padding:0">';
    foreach (array_slice($issues, 0, 8) as $i) {
        $html .= '<li>第 <strong>' . (int)$i['line'] . '</strong> 行 · <code>' . h($i['code']) . '</code> · '
              . h($i['message']) . ' <span class="mw-cell-note">（' . h($i['fix']) . '）</span></li>';
    }
    $html .= '</ul>';
    if (count($issues) > 8) {
        $html .= '<p class="mw-cell-note">还有 ' . (count($issues) - 8) . ' 条，修正前面这些后重新保存即可继续检。</p>';
    }
    $html .= '</div></div>';
    return $html;
}
