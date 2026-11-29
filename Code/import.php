<?php
global $cfg, $driver;

requirePerm('maintain');
$GLOBALS['pageTitle'] = '导入词条';

$messages = [];
$done     = null;

$maxBytes = 5 * 1024 * 1024;
$iniUp = cwIniBytes((string)ini_get('upload_max_filesize'));
$iniPost = cwIniBytes((string)ini_get('post_max_size'));
if ($iniUp > 0)  { $maxBytes = min($maxBytes, $iniUp); }
if ($iniPost > 0) { $maxBytes = min($maxBytes, $iniPost); }

$maxPages = 500;
$maxPerPage = 512 * 1024;

function cwImportFmt(int $b): string
{
    if ($b >= 1048576) { return round($b / 1048576, 1) . ' MB'; }
    if ($b >= 1024)    { return round($b / 1024) . ' KB'; }
    return $b . ' B';
}

function cwIniBytes(string $v): int
{
    $v = trim($v);
    if ($v === '') { return 0; }
    $num = (int)$v;
    $unit = strtolower(substr($v, -1));
    if ($unit === 'g') { $num *= 1024 * 1024 * 1024; }
    elseif ($unit === 'm') { $num *= 1024 * 1024; }
    elseif ($unit === 'k') { $num *= 1024; }
    return $num;
}

function cwImportRejectDtd(string $xml): void
{
    if (preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
        throw new RuntimeException('XML 含有 DOCTYPE / ENTITY 声明，出于安全考虑拒绝导入。'
            . '标准 Wiki 导出的文件不会有这些内容。');
    }
}

function cwImportParse(string $xml): array
{
    cwImportRejectDtd($xml);
    if (function_exists('simplexml_load_string')) {
        return cwImportParseXml($xml);
    }
    return cwImportParseRegex($xml);
}

function cwImportParseXml(string $xml): array
{
    $prev = libxml_use_internal_errors(true);
    $doc  = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
    $errs = libxml_get_errors();
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    if ($doc === false) {
        $first = $errs[0] ?? null;
        throw new RuntimeException($first
            ? trim($first->message) . '（第 ' . $first->line . ' 行）'
            : 'XML 无法解析');
    }

    $pages = [];
    foreach ($doc->xpath('//*[local-name()="page"]') ?: [] as $p) {
        $title = trim((string)($p->xpath('*[local-name()="title"]')[0] ?? ''));
        if ($title === '') { continue; }
        $text = '';
        $revs = $p->xpath('*[local-name()="revision"]') ?: [];
        if ($revs) {
            $t = $revs[0]->xpath('*[local-name()="text"]');
            if ($t) { $text = (string)$t[0]; }
        }
        $author = '';
        if ($revs) {
            $c = $revs[0]->xpath('*[local-name()="contributor"]/*[local-name()="username"]');
            if ($c) { $author = trim((string)$c[0]); }
        }
        $pages[] = ['title' => $title, 'text' => $text, 'author' => $author];
    }
    return $pages;
}

function cwImportParseRegex(string $xml): array
{
    if (stripos($xml, '<codexwiki') === false && stripos($xml, '<page') === false) {
        throw new RuntimeException('看起来不是标准 Wiki 导出的 XML（找不到根节点或 <page>）');
    }
    if (!preg_match_all('/<page>(.*?)<\/page>/su', $xml, $pm, PREG_SET_ORDER)) {
        return [];
    }

    $pages = [];
    foreach ($pm as $row) {
        $body = $row[1];

        if (!preg_match('/<title>(.*?)<\/title>/su', $body, $tm)) { continue; }
        $title = trim(cwXmlDecode($tm[1]));
        if ($title === '') { continue; }

        $text = '';
        if (preg_match('/<text[^>]*>(.*?)<\/text>/su', $body, $tx)) {
            $text = cwXmlDecode($tx[1]);
        }

        $author = '';
        if (preg_match('/<contributor>.*?<username>(.*?)<\/username>/su', $body, $am)) {
            $author = trim(cwXmlDecode($am[1]));
        }

        $pages[] = ['title' => $title, 'text' => $text, 'author' => $author];
    }
    return $pages;
}

function cwXmlDecode(string $s): string
{
    return strtr($s, [
        '&lt;'   => '<',
        '&gt;'   => '>',
        '&quot;' => '"',
        '&apos;' => "'",
        '&amp;'  => '&',
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfCheck()) {
        http_response_code(403);
        exit('会话已过期（CSRF 校验失败），请刷新页面后重试。');
    }

    $xml = '';
    $via = '';

    if (!empty($_FILES['xmlfile']['tmp_name']) && is_uploaded_file($_FILES['xmlfile']['tmp_name'])) {
        $size = (int)($_FILES['xmlfile']['size'] ?? 0);
        if ($size <= 0) {
            $messages[] = ['type' => 'error', 'text' => '上传的文件是空的。'];
        } elseif ($size > $maxBytes) {
            $messages[] = ['type' => 'error', 'text' => '文件超过 5 MB 上限（当前 '
                . cwImportFmt($size) . '）。'];
        } else {
            $xml = (string)file_get_contents($_FILES['xmlfile']['tmp_name']);
            $via = '文件 ' . h((string)($_FILES['xmlfile']['name'] ?? ''));
        }
    } elseif (trim((string)($_POST['xmltext'] ?? '')) !== '') {
        $xml = (string)$_POST['xmltext'];
        $via = '粘贴的文本';

        if (strlen($xml) > $maxBytes) {
            $messages[] = ['type' => 'error', 'text' => '粘贴内容超过上限 '
                . cwImportFmt($maxBytes) . '（当前 ' . cwImportFmt(strlen($xml)) . '）。'];
            $xml = '';
        }
    }

    if ($xml === '') {
        if (!$messages) { $messages[] = ['type' => 'error', 'text' => '没有收到 XML 内容。']; }
    } else {
        try {
            $pages = cwImportParse($xml);
        } catch (RuntimeException $e) {
            $messages[] = ['type' => 'error', 'text' => 'XML 解析失败：' . $e->getMessage()];
            $pages = [];
        }

        if ($pages) {
            if (count($pages) > $maxPages) {
                $messages[] = ['type' => 'error', 'text' => '一次最多导入 ' . $maxPages
                    . ' 篇，本次文件含 ' . count($pages) . ' 篇，已被拒绝。'];
            } else {
                $ok = 0; $skip = 0; $fail = 0;
                $failList = [];
                $author = (string)($_SESSION['user'] ?? '导入');

                if ($GLOBALS['hooks']->run('BeforeImport', [&$pages, $author]) === false) {
                    $messages[] = ['type' => 'error', 'text' => '导入被扩展拦截。'];
                    $pages = [];
                }

                foreach ($pages as $pg) {
                    $title = $pg['title'];

                    $issues = cwValidateTitle($title);
                    if ($issues) {
                        $fail++;
                        $failList[] = $title . '：' . $issues[0]['message'];
                        continue;
                    }
                    if ($pg['text'] === '') {
                        $skip++;
                        continue;
                    }
                    if (strlen($pg['text']) > $maxPerPage) {
                        $fail++;
                        $failList[] = $title . '：正文超过单篇上限 '
                            . cwImportFmt($maxPerPage) . '，已跳过';
                        continue;
                    }

                    if ($driver->readPage($title) !== '') {
                        $skip++;
                        continue;
                    }

                    if ($driver->savePage($title, $pg['text'], $author, '从 XML 导入')) {
                        $ok++;
                    } else {
                        $fail++;
                        $failList[] = $title . '：写入失败（检查 Data/Revisions/Wikiword 权限）';
                    }
                }

                $GLOBALS['hooks']->run('AfterImport', [$ok, $skip, $fail]);
                $done = ['total' => count($pages), 'ok' => $ok, 'skip' => $skip, 'fail' => $fail];
                $messages[] = ['type' => $ok > 0 ? 'ok' : 'warn',
                    'text' => '导入完成：成功 ' . $ok . ' 篇，已存在跳过 ' . $skip
                        . ' 篇，失败 ' . $fail . ' 篇（来源：' . $via . '）。'];
                foreach (array_slice($failList, 0, 10) as $f) {
                    $messages[] = ['type' => 'error', 'text' => $f];
                }
                codexLog('import', 'import', '导入 ' . $ok . ' 篇 / 跳过 ' . $skip . ' / 失败 ' . $fail);
            }
        } elseif (!$messages) {
            $messages[] = ['type' => 'warn', 'text' => 'XML 里没有找到任何 <page> 节点。'];
        }
    }
}

$mayImport = can('maintain');
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">导入词条</div>
<div class="mw-page-sub">
    <span>接受标准 Wiki 导出格式的 XML</span>
    <span>·</span>
    <span>已有同名词条会跳过，不覆盖线上内容</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= h(linkTo('import')) ?>">导入</a>
    <a class="mw-page-tab" href="<?= h(linkTo('export')) ?>">导出</a>
</div>

<?php foreach ($messages as $m): ?>
<div class="mw-notice" style="border-left-color:<?= $m['type'] === 'ok' ? '#14866d' : ($m['type'] === 'warn' ? '#b7791f' : '#c0392b') ?>">
    <div><?= h($m['text']) ?></div>
</div>
<?php endforeach; ?>

<?php if (!$mayImport): ?>
<div class="mw-notice" style="border-left-color:#b7791f">
    <div>导入会批量改写全站内容，只有<strong>管理员</strong>能使用。当前账号权限不够。</div>
</div>
<?php else: ?>

<form method="post" action="<?= h(linkTo('import')) ?>" enctype="multipart/form-data" class="mw-form">
    <?= csrfField() ?>

    <label class="mw-label" for="imp-file">上传 XML 文件</label>
    <input class="mw-input" id="imp-file" type="file" name="xmlfile" accept=".xml,text/xml,application/xml">
    <div class="mw-muted" style="font-size:12.5px;margin-top:4px;">
        上限 <?= h(cwImportFmt($maxBytes)) ?>（取站点设定与 PHP 配置的较小值），最多 <?= $maxPages ?> 篇，单篇正文 <?= h(cwImportFmt($maxPerPage)) ?>。
    </div>

    <label class="mw-label" for="imp-text" style="margin-top:16px">或者直接粘贴 XML 内容</label>
    <textarea class="mw-input" id="imp-text" name="xmltext" rows="10"
        placeholder="&lt;page&gt;&#10;  &lt;title&gt;示例&lt;/title&gt;&#10;  &lt;revision&gt;&lt;text&gt;正文&lt;/text&gt;&lt;/revision&gt;&#10;&lt;/page&gt;"></textarea>

    <div class="mw-form-actions">
        <button class="mw-btn mw-btn-primary" type="submit">开始导入</button>
        <a class="mw-btn" href="<?= h(linkTo('export')) ?>">先导出一份看看格式</a>
    </div>
</form>

<h2 style="font-size:17px;margin:24px 0 10px;">规则说明</h2>
<table class="mw-table">
    <colgroup><col style="width:26%"><col style="width:74%"></colgroup>
    <tbody>
        <tr><td>接受的格式</td><td>Wiki 标准 XML 导出（<code>export-0.10/0.11</code>），只读取 <code>&lt;title&gt;</code> 与 <code>&lt;revision&gt;&lt;text&gt;</code></td></tr>
        <tr><td>同名冲突</td><td>目标站已有该词条 → <strong>跳过</strong>，不覆盖。要替换请先在目标站删除，或改名导入</td></tr>
        <tr><td>作者归属</td><td>XML 里有 <code>&lt;contributor&gt;&lt;username&gt;</code> 就记原作者，否则记当前导入人</td></tr>
        <tr><td>不导入的东西</td><td>历史版本、图片文件、用户账号、站点配置、权限设置</td></tr>
        <tr><td>失败处理</td><td>单篇失败不影响其它篇，失败原因逐条列出（最多显示 10 条）</td></tr>
    </tbody>
</table>

<?php endif; ?>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
