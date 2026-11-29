<?php
class TimeExt
{

    public static function tagTimeline(array $a): string
    {
        $content = (string)($a['content'] ?? '');
        if (!preg_match_all(
            '/<item\s+date="([^"]*)"(?:\s+title="([^"]*)")?\s*(?:\/>|>(.*?)<\/item>)/su',
            $content, $m, PREG_SET_ORDER
        )) {
            return '<span class="cw-muted">timeline：没有找到 &lt;item&gt; 子项</span>';
        }

        $items = array_slice($m, 0, 30);
        $last  = count($items) - 1;
        $html  = '<div class="cw-tl">';

        foreach ($items as $i => $row) {
            $desc = trim((string)($row[3] ?? ''));
            $html .= '<div class="cw-tl-row">';

            $html .= '<div class="cw-tl-date">' . trim((string)$row[1]) . '</div>';

            $html .= '<div class="cw-tl-axis"><span class="cw-tl-dot"></span>';
            if ($i !== $last) {
                $html .= '<span class="cw-tl-line" style="min-height:'
                    . ($desc !== '' ? '22' : '14') . 'px"></span>';
            }
            $html .= '</div>';

            $html .= '<div class="cw-tl-body" style="padding-bottom:'
                . ($i === $last ? '2' : '16') . 'px">';
            $title = trim((string)($row[2] ?? ''));
            if ($title !== '') { $html .= '<div class="cw-tl-title">' . $title . '</div>'; }
            if ($desc !== '')  { $html .= '<div class="cw-tl-desc">' . $desc . '</div>'; }
            $html .= '</div>';

            $html .= '</div>';
        }

        return $html . '</div>';
    }

    public static function tagCalendar(array $a): string
    {
        $year  = (int)($a['year'] ?? date('Y'));
        $month = (int)($a['month'] ?? date('m'));

        if ($year < 1900 || $year > 2200) {
            return '<span class="cw-muted">calendar：年份超出范围（1900-2200）</span>';
        }
        if ($month < 1 || $month > 12) {
            return '<span class="cw-muted">calendar：月份必须是 1-12</span>';
        }

        $firstTs  = mktime(0, 0, 0, $month, 1, $year);
        $days     = (int)date('t', $firstTs);
        $firstDow = (int)date('w', $firstTs);
        $today    = (date('Y') == $year && date('m') == $month) ? (int)date('d') : 0;

        $html  = '<div class="cw-cal">';
        $html .= '<div class="cw-cal-title">' . $year . ' 年 ' . $month . ' 月</div>';
        $html .= '<table><tr>';
        foreach (['日', '一', '二', '三', '四', '五', '六'] as $idx => $w) {
            $wk = ($idx === 0 || $idx === 6) ? ' class="cw-cal-wk"' : '';
            $html .= '<th' . $wk . '>' . $w . '</th>';
        }
        $html .= '</tr><tr>';

        $cell = 0;
        for ($i = 0; $i < $firstDow; $i++) { $html .= '<td></td>'; $cell++; }

        for ($d = 1; $d <= $days; $d++) {
            if ($cell > 0 && $cell % 7 === 0) { $html .= '</tr><tr>'; }
            $cls = '';
            if ($d === $today)                          { $cls = ' class="cw-cal-today"'; }
            elseif ($cell % 7 === 0 || $cell % 7 === 6) { $cls = ' class="cw-cal-wk"'; }
            $html .= '<td' . $cls . '>' . $d . '</td>';
            $cell++;
        }
        while ($cell % 7 !== 0) { $html .= '<td></td>'; $cell++; }

        return $html . '</tr></table></div>';
    }

    public static function tagSince(array $a): string
    {
        $raw = trim((string)($a['date'] ?? ''));
        $ts  = strtotime($raw);
        if ($ts === false) {
            return '<span class="cw-muted">since：无法识别日期「' . $raw . '」</span>';
        }
        $days  = (int)floor((time() - $ts) / 86400);
        $label = trim((string)($a['label'] ?? ''));

        if ($days < 0) { return '<span class="cw-num">还有 ' . abs($days) . ' 天</span>'; }
        return '<span class="cw-num">' . ($label !== '' ? $label . ' ' : '')
            . '已经过去 ' . $days . ' 天</span>';
    }

    public static function tagCountdown(array $a): string
    {
        $raw = trim((string)($a['to'] ?? ''));
        $ts  = strtotime($raw);
        if ($ts === false) {
            return '<span class="cw-muted">countdown：无法识别日期「' . $raw . '」</span>';
        }
        $label = trim((string)($a['label'] ?? '距离目标'));
        $days  = (int)ceil(($ts - time()) / 86400);

        if ($days <= 0) { return '<span class="cw-num">' . $label . '：已到</span>'; }
        return '<span class="cw-num">' . $label . '：还有 <strong>' . $days . '</strong> 天</span>';
    }

    public static function tagProgress(array $a): string
    {
        $max = (float)($a['max'] ?? 100);
        $val = (float)($a['value'] ?? 0);
        if ($max <= 0) { $max = 100; }
        $val = max(0, min($val, $max));
        $pct = (int)round(($val / $max) * 100);
        $label = trim((string)($a['label'] ?? ''));

        $html = '<div class="cw-prog">';
        if ($label !== '') {
            $html .= '<div class="cw-prog-head"><span class="cw-muted">' . $label
                . '</span><span class="cw-muted cw-num">' . $pct . '%</span></div>';
        }
        $html .= '<div class="cw-prog-track"><div class="cw-prog-fill" style="width:'
            . $pct . '%"></div></div>';
        return $html . '</div>';
    }
}
