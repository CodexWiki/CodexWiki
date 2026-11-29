<?php
$GLOBALS['pageTitle'] = '扩展开发指南';

$ext = class_exists('ExtensionRegistry') ? ExtensionRegistry::listExtensions() : [];
$errs = class_exists('ExtensionRegistry') ? ExtensionRegistry::listErrors() : [];
$hookList = class_exists('HookManager') ? HookManager::knownHooks() : [];
?>
<?php require CODEX_ROOT . '/Skins/default/header.php'; ?>

<div class="mw-page-title">扩展开发指南</div>
<div class="mw-page-sub">
    <span>从零写一个 CodexWiki 扩展</span>
    <span>·</span>
    <span>当前已装载 <?= count($ext) ?> 个</span>
</div>

<div class="mw-page-tabs">
    <a class="mw-page-tab is-active" href="<?= linkTo('extguide') ?>">扩展开发指南</a>
    <span class="mw-page-tabs-spacer"></span>
    <a class="mw-page-tab" href="<?= linkTo('version') ?>">版本信息</a>
    <?php if (isLoggedIn()): ?>
    <?php endif; ?>
</div>

<div class="cw-box" style="margin:12px 0 18px;">
    <strong>一句话：</strong>在 <code>Code/Builtin/&lt;名称&gt;/</code> 或根目录 <code>Extensions/</code> 放类文件 + 一份 <code>extension.json</code>，
    内核启动时会自动 require 类文件、按清单装配钩子与解析器函数，整个过程不需要改任何内核代码。
</div>

<h2 style="font-size:17px;margin:8px 0 12px;">一、最小结构</h2>
<pre class="cw-code" style="font-size:12.5px;line-height:1.75;">CodexWiki/
├── Extensions/
│   ├── HelloExt.php          ← 根目录单文件扩展，启动时按 name 加载
│   └── extension.json        ← 根目录清单
└── Code/Builtin/
    └── AdvancedSyntax/
        ├── AdvancedSyntax.php  ← 类定义，启动时自动加载
        └── extension.json      ← 子目录清单</pre>

<p style="font-size:13.5px;line-height:1.8;">
根目录 <code>Extensions/</code> 适合单文件扩展；子目录 <code>Code/Builtin/&lt;Name&gt;/</code> 适合带资源、模板或多个类文件的扩展。
两份目录都会被注册器扫描，<code>enabled</code> 为 <code>true</code> 才装载。
</p>

<p style="font-size:13.5px;line-height:1.8;">
<strong>清单可以是 JSON</strong>：<code>manifest.php</code> 与 <code>extension.json</code> 二选一，
内核两种都会扫，字段与下表完全一致。
本站的 <code>Code/Builtin/AdvancedSyntax/extension.json</code> 就是一份可直接复制的模板。
</p>

<h2 style="font-size:17px;margin:22px 0 12px;">二、清单字段</h2>
<table class="mw-table">
    <colgroup><col style="width:20%"><col style="width:12%"><col style="width:68%"></colgroup>
    <thead><tr><th>字段</th><th>必填</th><th>说明</th></tr></thead>
    <tbody>
        <tr><td><code>name</code></td><td>是</td><td>扩展名，唯一标识，展示在「版本信息」页</td></tr>
        <tr><td><code>type</code></td><td>否</td><td><code>parserhook</code> / <code>specialpage</code> / <code>apimodule</code> / <code>general</code></td></tr>
        <tr><td><code>version</code></td><td>否</td><td>版本号，写进清单后版本页可直接看到</td></tr>
        <tr><td><code>author</code></td><td>否</td><td>作者，版本页「作者」列显示</td></tr>
        <tr><td><code>license</code></td><td>否</td><td>许可协议，例如 <code>GPL-2.0-or-later</code></td></tr>
        <tr><td><code>description</code></td><td>否</td><td>一句话说明它做什么</td></tr>
        <tr><td><code>enabled</code></td><td>否</td><td>写 <code>false</code> 可停用但保留文件，版本页会标为未启用</td></tr>
        <tr><td><code>hooks</code></td><td>否</td><td><code>[钩子名, "Class::method", 优先级]</code>，优先级默认 10，数字越大越晚执行</td></tr>
        <tr><td><code>parserFunctions</code></td><td>否</td><td><code>[函数名, "Class::method"]</code>，对应 <code>{{#函数名: 参数}}</code></td></tr>
        <tr><td><code>tags</code></td><td>否</td><td><code>[标签名, "Class::method"]</code>，对应 <code>&lt;标签名&gt;内容&lt;/标签名&gt;</code></td></tr>
    </tbody>
</table>

<h2 style="font-size:17px;margin:22px 0 12px;">三、可用钩子点（<?= count($hookList) ?> 个，自动同步）</h2>
<p class="cw-muted" style="font-size:13px;margin-bottom:8px;">这张表直接读 <code>HookManager::knownHooks()</code>，内核加了新钩子这里会自动出现，不会过时。</p>
<table class="mw-table">
    <colgroup><col style="width:26%"><col style="width:38%"><col style="width:36%"></colgroup>
    <thead><tr><th>钩子名</th><th>触发时机</th><th>参数签名</th></tr></thead>
    <tbody>
    <?php foreach ($hookList as $hName => $h): ?>
        <tr><td><code><?= h((string)$hName) ?></code></td><td><?= h((string)($h[0] ?? '')) ?></td><td><code><?= h((string)($h[1] ?? '')) ?></code></td></tr>
    <?php endforeach; ?>
    </tbody>
</table>

<h2 style="font-size:17px;margin:22px 0 12px;">四、创建条件（全部满足才算一个合格扩展）</h2>
<ol style="font-size:13.5px;line-height:1.9;">
    <li><strong>放在扩展目录下</strong>：子目录 <code>Code/Builtin/&lt;名称&gt;/</code>，或根目录 <code>Extensions/&lt;名称&gt;.php</code>；两种都由注册器扫描。</li>
    <li><strong>清单返回数组</strong>：<code>manifest.php</code> 必须 <code>return [...]</code>，一份清单可声明多个扩展（外层数组）。</li>
    <li><strong>可调用的处理函数</strong>：写 <code>"Class::method"</code>，类与方法都必须真实存在；解析失败会在「版本信息」页的装载告警里列出。</li>
    <li><strong>只走注册面</strong>：钩子用 <code>HookManager::add()</code>、函数用 <code>ParserFunctions::addFunction()</code>、标签用 <code>addTag()</code>，不要直接 <code>echo</code>、不要改内核全局变量。</li>
    <li><strong>输出必须转义</strong>：函数参数已由内核转义；自己拼 HTML 时对动态内容用 <code>hText()</code>，否则等于给站点开后门。</li>
    <li><strong>自己兜住异常</strong>：处理函数里抛异常会让整页 500，用 <code>try/catch</code> 包住。</li>
    <li><strong>不依赖用户登录态做危险操作</strong>：写文件、发请求前先判断 <code>isLoggedIn()</code> 与 CSRF。</li>
</ol>

<h2 style="font-size:17px;margin:22px 0 12px;">五、示例：HelloExt（本站已装载）</h2>

<p style="font-size:13.5px;line-height:1.8;">清单 <code>Code/Builtin/HelloCode/Builtin/manifest.php</code>：</p>
<pre class="cw-code" style="font-size:12.5px;line-height:1.7;">return [
    [
        'name'            =&gt; 'HelloExt',
        'type'            =&gt; 'parserhook',
        'version'         =&gt; '0.1.0',
        'author'          =&gt; '示例作者',
        'license'         =&gt; 'GPL-2.0-or-later',
        'description'     =&gt; '演示扩展：钩子注入、解析器函数、标签',
        'hooks'           =&gt; [['RenderHtml', 'HelloExt::onRenderHtml', 20]],
        'parserFunctions' =&gt; [['hello', 'HelloExt::fnHello']],
        'tags'            =&gt; [['badge', 'HelloExt::tagBadge']],
    ],
];</pre>

<p style="font-size:13.5px;line-height:1.8;">类文件 <code>Code/Builtin/HelloCode/Builtin/HelloExt.php</code> 里三个方法：</p>
<pre class="cw-code" style="font-size:12.5px;line-height:1.7;">class HelloExt
{

    public static function onRenderHtml(string &amp;$html): void
    {
        $html .= "\n&lt;!-- HelloExt: RenderHtml 钩子已执行 --&gt;";
    }


    public static function fnHello(array $args): string
    {
        $who = trim($args[0] ?? '') ?: '世界';
        return '&lt;span&gt;你好，' . $who . '！&lt;/span&gt;';
    }


    public static function tagBadge(array $a): string
    {
        $content = hText((string)($a['content'] ?? ''));
        return '&lt;span class="badge"&gt;' . $content . '&lt;/span&gt;';
    }
}</pre>

<h3 style="font-size:14px;margin:18px 0 8px;">实测</h3>
<p style="font-size:13.5px;line-height:1.9;">
在任意词条里写 <code>{{#hello:世界}}</code> 显示
<span style="color:#0a7d32;font-weight:600;">你好，世界！</span><br>
写 <code>&lt;badge tone="ok"&gt;验证通过&lt;/badge&gt;</code> 显示
<span style="display:inline-block;padding:1px 8px;border-radius:10px;background:#e6f4ea;color:#0a7d32;font-size:12.5px;">验证通过</span>
</p>

<h2 style="font-size:17px;margin:22px 0 12px;">六、调试与卸载</h2>
<table class="mw-table">
    <colgroup><col style="width:26%"><col style="width:74%"></colgroup>
    <tbody>
        <tr><td>确认是否装载</td><td><a href="<?= h(linkTo('version')) ?>">版本信息</a> 页的「已装载扩展」表，能看到名称、版本、作者、钩子数</td></tr>
        <tr><td>看钩子订阅</td><td>版本页的「钩子点与订阅」区块会列出当前每个钩子的订阅者<?php if (isLoggedIn()): ?>，本页上方「可用钩子点」表格是实时生成的清单<?php endif; ?></td></tr>
        <tr><td>装载报错</td><td>版本页顶部「装载告警」会列出「类不存在」「清单读取失败」等具体原因</td></tr>
        <tr><td>临时停用</td><td>清单里加 <code>'enabled' =&gt; false</code>，文件保留，钩子不再装配</td></tr>
        <tr><td>彻底卸载</td><td>删除 <code>Code/Builtin/HelloCode/Builtin/</code> 整个目录，下一次请求即不再加载</td></tr>
    </tbody>
</table>

<?php if ($errs): ?>
<h2 style="font-size:17px;margin:22px 0 12px;">当前装载告警</h2>
<ul style="font-size:13px;color:#b42318;">
    <?php foreach ($errs as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>

<h2 style="font-size:17px;margin:26px 0 12px;">八、本站随附的 UtilityExt（9 函数 + 7 标签）</h2>
<p style="font-size:13.5px;line-height:1.8;">
    UtilityExt 是一个「纯排版工具」扩展，不需要任何权限就能在正文里用。
    全部实现都在 <code>Code/Builtin/UtilityCode/Builtin/UtilityExt.php</code>，没有任何文件读写或网络访问。
</p>

<table class="mw-table">
    <colgroup><col style="width:38%"><col style="width:62%"></colgroup>
    <thead><tr><th>写法</th><th>效果</th></tr></thead>
    <tbody>
        <tr><td><code>{{#count:文字}}</code></td><td>统计可见字数（不算空白），与页面信息栏口径一致</td></tr>
        <tr><td><code>{{#upper:hello}}</code></td><td>转大写，输出 <code>HELLO</code></td></tr>
        <tr><td><code>{{#pad:5|6|right}}</code></td><td>补到 6 个字符宽，<code>right</code> 表示右对齐；上限 200</td></tr>
        <tr><td><code>{{#formatnum:1234567.891|2}}</code></td><td>千分位，输出 <code>1,234,567.89</code></td></tr>
        <tr><td><code>{{#plural:2|item|items}}</code></td><td>按数字选单复数</td></tr>
        <tr><td><code>{{#time:Y年m月d日}}</code></td><td>当前时间；格式串只接受安全字符</td></tr>
        <tr><td><code>{{#anchorencode:语法 帮助}}</code></td><td>生成锚点安全的编码</td></tr>
        <tr><td><code>{{#urlencode:a b}}</code></td><td>URL 编码，输出 <code>a%20b</code></td></tr>
        <tr><td><code>{{#repeat:ab|3}}</code></td><td>重复拼接，次数上限 50，总长上限 2 万字符</td></tr>
    </tbody>
</table>

<table class="mw-table" style="margin-top:14px;">
    <colgroup><col style="width:38%"><col style="width:62%"></colgroup>
    <thead><tr><th>标签</th><th>用途</th></tr></thead>
    <tbody>
        <tr><td><code>&lt;kbd&gt;Ctrl+B&lt;/kbd&gt;</code></td><td>键盘按键样式，写操作说明时比纯文本清楚</td></tr>
        <tr><td><code>&lt;mark&gt;重点&lt;/mark&gt;</code></td><td>黄底高亮，只用于真正需要注意的一两个词</td></tr>
        <tr><td><code>&lt;abbr title="全称"&gt;缩写&lt;/abbr&gt;</code></td><td>悬浮显示全称</td></tr>
        <tr><td><code>&lt;steps&gt;&lt;step title="一"&gt;…&lt;/step&gt;&lt;/steps&gt;</code></td><td>步骤条，自动编号</td></tr>
        <tr><td><code>&lt;keyvalue&gt;&lt;kv k="键"&gt;值&lt;/kv&gt;&lt;/keyvalue&gt;</code></td><td>键值表，比手写表格省事</td></tr>
        <tr><td><code>&lt;compare&gt;&lt;row a="旧" b="新"/&gt;&lt;/compare&gt;</code></td><td>前后对比表，左右标题可用 left / right 属性改</td></tr>
        <tr><td><code>&lt;chart&gt;&lt;bar label="甲" value="30"/&gt;&lt;/chart&gt;</code></td><td>纯 CSS 条形图，最多 20 条，不引入图表库</td></tr>
    </tbody>
</table>

<p style="font-size:13px;color:var(--text-subtle);line-height:1.8;">
    这 7 个标签与 9 个函数在 <code>Code/Builtin/UtilityCode/Builtin/extension.json</code> 里声明，
    内核启动时按清单自动装配。想加自己的函数，复制这份清单改名字即可，
    不需要动 <code>Hooks/</code> 或 <code>Code/</code> 一行代码。
</p>

<div class="mw-page-foot">
    <span>扩展只改行为，不改数据格式；删掉扩展后词条内容仍然完整可读。</span>
</div>

<?php require CODEX_ROOT . '/Skins/default/footer.php'; ?>
