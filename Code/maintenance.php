<?php
global $cfg, $driver;

$CW_KINDS = [
    'newpages'        => ['新页面', '按创建时间倒序（取最近修订时间近似）'],
];

$kind = $kind ?? 'newpages';
[$kindTitle, $kindDesc] = $CW_KINDS[$kind] ?? ['维护清单', ''];

$pages = [];
foreach (glob(CODEX_ROOT . '/Data/Revisions/Wikiword/*.g') ?: [] as $f) {
    $title = str_replace('%2F', '/', basename($f, '.g'));
    $raw = @file_get_contents($f);
    $body = $raw === false ? '' : (string)cwPageDecode($raw);
    $pages[$title] = [
        'body'  => $body,
        'size'  => mb_strlen(preg_replace('/\s+/u', '', $body)),
        'mtime' => (int)filemtime($f),
        'file'  => $f,
    ];
}

$isRedirect = function (string $body): ?string {
    if (preg_match('/^#REDIRECT\s*\[\[(.+?)(?:\|.*)?\]\]/iu', $body, $m)) {
        return trim($m[1]);
    }
    return null;
};

$rows = [];
$q = trim((string)($_GET['prefix'] ?? ''));

if ($kind === 'lonely') {

    $inbound = [
        '首页' => true, '关于CodexWiki' => true, '隐私政策' => true,
        '免责声明' => true, '使用条款' => true, '语法帮助' => true, '特殊页面' => true,
    ];
    if (function_exists('t')) {
        foreach ([
            'footer_privacy'    => '隐私政策',
            'footer_about'      => '关于CodexWiki',
            'footer_disclaimer' => '免责声明',
            'footer_terms'      => '使用条款',
        ] as $__k => $__fallback) {
            $__title = trim((string)t($__k, $__fallback));
            if ($__title !== '') { $inbound[$__title] = true; }
        }
    }
    foreach ($pages as $t => $p) {
        foreach (pageOutlinks($p['body']) as $l => $_) {
            $inbound[$l] = true;
        }
    }
    foreach ($pages as $t => $p) {
        if (!isset($inbound[$t])) {
            $rows[] = [$t, $p['size'] . ' 字', $p['mtime'], '没有任何链入'];
        }
    }
    usort($rows, fn($a, $b) => strcmp($a[0], $b[0]));

} elseif ($kind === 'uncat') {
    foreach ($pages as $t => $p) {
        if (!preg_match('/\[\[Category:/iu', $p['body']) && $isRedirect($p['body']) === null) {
            $rows[] = [$t, $p['size'] . ' 字', $p['mtime'], '未归入分类'];
        }
    }

} elseif ($kind === 'short') {
    foreach ($pages as $t => $p) {
        if ($p['size'] > 0 && $p['size'] < 200) {
            $rows[] = [$t, $p['size'] . ' 字', $p['mtime'], '偏短，可补充内容'];
        }
    }
    usort($rows, fn($a, $b) => (int)$a[1] <=> (int)$b[1]);

} elseif ($kind === 'long') {
    foreach ($pages as $t => $p) {
        if ($p['size'] >= 8000) {
            $rows[] = [$t, $p['size'] . ' 字', $p['mtime'], '考虑拆成子页面'];
        }
    }
    usort($rows, fn($a, $b) => (int)$b[1] <=> (int)$a[1]);

} elseif ($kind === 'newpages' || $kind === 'ancient') {
    foreach ($pages as $t => $p) {
        $rows[] = [$t, $p['size'] . ' 字', $p['mtime'], date('Y-m-d H:i', $p['mtime'])];
    }
    usort($rows, fn($a, $b) => $kind === 'newpages' ? $b[2] <=> $a[2] : $a[2] <=> $b[2]);

} elseif ($kind === 'redirects') {
    foreach ($pages as $t => $p) {
        $to = $isRedirect($p['body']);
        if ($to !== null) {
            $rows[] = [$t, $to, $p['mtime'], isset($pages[$to]) ? '目标存在' : '目标不存在'];
        }
    }

} elseif ($kind === 'dblredirects') {
    foreach ($pages as $t => $p) {
        $to = $isRedirect($p['body']);
        if ($to !== null && isset($pages[$to])) {
            $to2 = $isRedirect($pages[$to]['body']);
            if ($to2 !== null) {
                $rows[] = [$t, $to . ' → ' . $to2, $p['mtime'], '多跳一层，建议直接指向最终目标'];
            }
        }
    }

} elseif ($kind === 'brokenredirects') {
    foreach ($pages as $t => $p) {
        $to = $isRedirect($p['body']);
        if ($to !== null && !isset($pages[$to])) {
            $rows[] = [$t, $to, $p['mtime'], '目标词条不存在'];
        }
    }

} elseif ($kind === 'prefix') {
    foreach ($pages as $t => $p) {
        if ($q === '' || mb_stripos($t, $q) === 0) {
            $rows[] = [$t, $p['size'] . ' 字', $p['mtime'], ''];
        }
    }
    usort($rows, fn($a, $b) => strcmp($a[0], $b[0]));

} elseif ($kind === 'protected') {
    foreach (glob(CODEX_ROOT . '/Data/Protection/*.json') ?: [] as $pf) {
        $d = json_decode((string)@file_get_contents($pf), true) ?: [];
        $t = rawurldecode(basename($pf, '.json'));
        $rows[] = [$t, (string)($d['user'] ?? '—'), (int)($d['time'] ?? 0), (string)($d['reason'] ?? '')];
    }

} elseif ($kind === 'newfiles') {
    $files = array_filter(glob(CODEX_ROOT . '/Data/Images/*') ?: [], 'is_file');
    usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
    foreach (array_slice($files, 0, 200) as $f) {
        $name = basename($f);
        $rows[] = [$name, round(filesize($f) / 1024, 1) . ' KB', (int)filemtime($f), ''];
    }
}

$GLOBALS['pageTitle'] = $kindTitle;
require CODEX_ROOT . '/Skins/default/header.php';
?>

<div class="mw-page-sub">
    <span><?= h($kindDesc) ?></span>
    <span>·</span>
    <span>共 <?= count($rows) ?> 项</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('special')) ?>"><?= h($kindTitle) ?></a>
    <a class="mw-page-tab" href="<?= h(linkTo('allpages')) ?>">所有页面</a>
    <a class="mw-page-tab" href="<?= h(linkTo('recent')) ?>">近期变更</a>
</div>

<?php if ($kind === 'prefix'): ?>
<form method="get" action="" class="mw-btn-row" style="margin-bottom:12px">
    <input type="hidden" name="r" value="prefix">
    <input class="mw-input" name="prefix" value="<?= h($q) ?>" placeholder="标题前缀，例如 快速" style="max-width:280px">
    <button class="mw-btn" type="submit">筛选</button>
    <a class="mw-btn" href="<?= h(linkTo('allpages')) ?>">清空</a>
</form>
<?php endif; ?>

<?php if (!$rows): ?>
    <div class="mw-notice"><div>这一类目前没有条目。</div></div>
<?php else: ?>
<div class="mw-table-wrap">
<table class="mw-table">
    <thead>
        <tr>
            <th style="width:<?= $kind === 'newfiles' ? '34%' : '40%' ?>"><?= $kind === 'newfiles' ? '文件' : '词条' ?></th>
            <th style="width:26%"><?= in_array($kind, ['redirects','dblredirects','brokenredirects'], true) ? '指向' : ($kind === 'protected' ? '保护者' : '大小 / 信息') ?></th>
            <th style="width:20%">时间</th>
            <th style="width:14%">备注</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach (array_slice($rows, 0, 300) as $r): ?>
        <tr>
            <td>
                <?php if ($kind === 'newfiles'): ?>
                    <?= h((string)$r[0]) ?>
                <?php else: ?>
                    <a href="<?= h(linkTo('view', ['page' => (string)$r[0]])) ?>"><?= h((string)$r[0]) ?></a>
                <?php endif; ?>
            </td>
            <td><?= h((string)$r[1]) ?></td>
            <td><?= $r[2] ? h(date('Y-m-d H:i', (int)$r[2])) : '—' ?></td>
            <td><?= h((string)$r[3]) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php if (count($rows) > 300): ?>
<p class="mw-cell-note">只显示前 300 项，共 <?= count($rows) ?> 项。</p>
<?php endif; ?>
<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
