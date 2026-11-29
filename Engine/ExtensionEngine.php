<?php
declare(strict_types=1);


class ExtensionEngine
{
    public const HOOKS = [
        'parser.firstCallInit', 'page.beforeRender', 'page.beforeDisplay', 'page.saved',
    ];


    private static bool $booted = false;
    private static array $exts = [];
    private static array $errors = [];
    private static array $messages = [];
    private static array $styles = [];
    private static array $bus = [];      
    private static array $state = [];    

    public static function boot(): void
    {
        if (self::$booted) { return; }
        self::$booted = true;

        self::loadState();

        $dirs = glob(CODEX_ROOT . '/Code/Builtin/*', GLOB_ONLYDIR) ?: [];

        $raw = [];
        foreach ($dirs as $dir) { $raw[] = self::readManifest($dir); }
        $raw = array_values(array_filter($raw));

        
        $order = self::resolveOrder($raw);
        foreach ($order as $e) { self::install($e); }

        $ctx = class_exists('Parser') ? new Parser() : new ExtParserContext();
        self::dispatch('parser.firstCallInit', [$ctx]);
    }

    
    public static function load(string $name): bool
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name)) { self::$errors[] = '非法扩展名 ' . $name; return false; }
        $dirs = [CODEX_ROOT . '/Code/Builtin/' . $name];
        foreach ($dirs as $d) {
            if (is_dir($d)) {
                $e = self::readManifest($d);
                if (!$e) { return false; }
                foreach (self::resolveOrder([$e]) as $one) { self::install($one); }
                return true;
            }
        }
        self::$errors[] = '找不到扩展 ' . $name;
        return false;
    }

    public static function messages(): array { return self::$messages; }

    

    private static function readManifest(string $dir): ?array
    {
        $name = basename($dir);
        $file = $dir . '/extension.json';
        if (!is_file($file)) {
            self::$errors[] = $name . '：缺少 extension.json';
            return null;
        }
        $m = json_decode((string)@file_get_contents($file), true);
        if (!is_array($m)) {
            self::$errors[] = $name . '：extension.json 不是合法 JSON';
            return null;
        }

        
        if ((string)($m['engine'] ?? '') !== 'codexwiki') {
            return null;
        }

        if (($m['name'] ?? '') !== $name) {
            self::$errors[] = $name . '：清单 name 必须与目录名一致';
        }
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', (string)($m['name'] ?? ''))) {
            self::$errors[] = $name . '：name 只能字母开头、字母数字下划线';
            return null;
        }

        return [
            'name' => $name, 'dir' => $dir,
            'version' => (string)($m['version'] ?? '0.0.0'),
            'type' => (string)($m['type'] ?? 'other'),
            'description' => (string)($m['description'] ?? ''),
            'requires' => (array)($m['requires'] ?? []),
            'autoload' => (array)($m['autoload'] ?? []),
            'hooks' => (array)($m['hooks'] ?? []),
            'messages' => (array)($m['messages'] ?? []),
            'resources' => (array)($m['resources'] ?? []),
            'functions' => (array)($m['functions'] ?? []),  
            'enabled' => ($m['enabled'] ?? true) !== false,
        ];
    }

    
    private static function resolveOrder(array $list): array
    {
        $byName = [];
        foreach ($list as $e) { $byName[$e['name']] = $e; }

        $sorted = []; $visiting = [];
        $visit = function (string $n) use (&$visit, &$sorted, &$visiting, $byName): void {
            if (isset($sorted[$n]) || isset($visiting[$n])) {
                if (isset($visiting[$n])) { self::$errors[] = $n . '：扩展依赖成环'; }
                return;
            }
            $visiting[$n] = true;
            $e = $byName[$n] ?? null;
            if ($e) {
                foreach ((array)($e['requires']['extensions'] ?? []) as $dep) {
                    $dep = (string)$dep;
                    if (!isset($byName[$dep])) { self::$errors[] = $n . '：缺少依赖扩展 ' . $dep; continue; }
                    $visit($dep);
                }
                $sorted[$n] = $e;
            }
            unset($visiting[$n]);
        };
        foreach ($byName as $n => $_) { $visit($n); }
        return array_values($sorted);
    }

    

    private static function install(array $e): void
    {
        $name = $e['name'];
        $dir  = $e['dir'];

        if (!($e['enabled'] && (self::$state[$name] ?? true))) {
            self::$exts[$name] = ['name' => $name, 'version' => $e['version'], 'type' => $e['type'],
                'description' => $e['description'], 'format' => 'native',
                'disabled' => true, 'hooks' => 0];
            return;
        }

        try {
            
            $need = (string)($e['requires']['codexwiki'] ?? '');
            if ($need !== '' && !self::versionSatisfies(defined('CW_VERSION') ? CW_VERSION : '1.0.0', $need)) {
                self::$errors[] = $name . '：要求 CodexWiki ' . $need . '，当前 ' . (defined('CW_VERSION') ? CW_VERSION : '?');
                return;
            }

            
            foreach ($e['autoload'] as $class => $rel) {
                $f = $dir . '/' . ltrim((string)$rel, '/');
                if (!is_file($f)) { self::$errors[] = $name . '：类文件缺失 ' . $rel; continue; }
                require_once $f;
            }

            
            $msgs = $e['messages'];
            if (isset($msgs['__files'])) {
                foreach ($msgs['__files'] as $rel) {
                    $f = $dir . '/' . ltrim((string)$rel, '/');
                    if (!is_file($f)) { continue; }
                    $d = json_decode((string)@file_get_contents($f), true);
                    if (is_array($d)) { self::$messages += $d; }
                }
            } else {
                foreach ($msgs as $lang => $kv) {
                    if (!is_array($kv)) { continue; }
                    foreach ($kv as $k => $v) { self::$messages[$k] ??= (string)$v; }
                }
            }

            
            foreach ((array)($e['resources']['styles'] ?? []) as $rel) {
                $f = $dir . '/' . ltrim((string)$rel, '/');
                if (is_file($f)) { self::$styles[$name][] = $f; }
                else { self::$errors[] = $name . '：样式文件缺失 ' . $rel; }
            }

            
            foreach ($e['functions'] as $fn) {
                if (is_callable($fn)) { call_user_func($fn); }
                else { self::$errors[] = $name . '：装载回调不可调用 ' . (is_string($fn) ? $fn : '(array)'); }
            }

            
            foreach ($e['hooks'] as $hook => $entries) {
                if (!in_array($hook, self::HOOKS, true)) {
                    self::$errors[] = $name . '：未知钩子 ' . $hook;
                    continue;
                }
                foreach ((array)$entries as $entry) {
                    $cb = $entry;
                    $prio = 10;
                    if (is_array($entry) && count($entry) === 2 && !is_callable($entry)) {
                        [$cb, $prio] = $entry;
                    }
                    $resolved = self::resolve($cb);
                    if ($resolved === null) {
                        self::$errors[] = $name . '：钩子 ' . $hook . ' 的回调不存在';
                        continue;
                    }
                    self::$bus[$hook][] = [(int)$prio, $resolved];
                }
            }

            self::$exts[$name] = ['name' => $name, 'version' => $e['version'], 'type' => $e['type'],
                'description' => $e['description'], 'format' => 'native',
                'disabled' => false, 'hooks' => count($e['hooks'])];
        } catch (\Throwable $ex) {
            self::$errors[] = $name . '：装载失败 ' . $ex->getMessage();
        }
    }

    private static function resolve($cb): ?callable
    {
        if (is_array($cb) && count($cb) === 2 && is_string($cb[0] ?? null)) {
            return class_exists($cb[0]) ? [$cb[0], $cb[1]] : null;
        }
        if (is_string($cb) && strpos($cb, '::') !== false) {
            [$c, $m] = explode('::', $cb, 2);
            return class_exists($c) ? [$c, $m] : null;
        }
        return is_callable($cb) ? $cb : null;
    }

    

    public static function addHook(string $hook, $cb, int $priority = 10): void
    {
        $resolved = self::resolve($cb);
        if ($resolved === null) { self::$errors[] = '钩子 ' . $hook . ' 注册失败：回调不存在'; return; }
        self::$bus[$hook][] = [$priority, $resolved];
    }

    public static function dispatch(string $hook, array $args = []): void
    {
        if (empty(self::$bus[$hook])) { return; }
        $handlers = self::$bus[$hook];
        usort($handlers, static fn($a, $b) => $a[0] <=> $b[0]);
        foreach ($handlers as [$prio, $cb]) {
            try { call_user_func_array($cb, $args); }
            catch (\Throwable $ex) {
                self::$errors[] = '钩子 ' . $hook . ' 执行异常：' . $ex->getMessage();
                if (function_exists('codexLog')) { codexLog('system', '扩展钩子异常', $hook . '：' . $ex->getMessage()); }
            }
        }
    }

    

    
    public static function renderInto(string &$html): void
    {
        $out = new ExtOutputContext();
        self::dispatch('page.beforeRender', [&$html, $out]);
        if ($out->html !== '') { $html .= "\n" . $out->html; $out->html = ''; }

        $css = '';
        foreach (self::$styles as $ext => $files) {
            foreach ($files as $f) { $css .= "\n/* " . $ext . ' */' . "\n" . (string)@file_get_contents($f); }
        }
        if ($css !== '') {
            $style = '<style data-cw-ext="1">' . $css . '</style>';
            if (stripos($html, '</head>') !== false) {
                $html = preg_replace('#</head>#i', $style . '</head>', $html, 1) ?? $html;
            } else {
                
                $html = $style . "\n" . $html;
            }
        }

        self::dispatch('page.beforeDisplay', [$out]);
        if ($out->html !== '') { $html .= "\n" . $out->html; }
    }

    

    private static function loadState(): void
    {
        $f = CODEX_ROOT . '/Data/System/engine_extensions.json';
        if (is_file($f)) {
            $d = json_decode((string)@file_get_contents($f), true);
            if (is_array($d) && is_array($d['enabled'] ?? null)) { self::$state = $d['enabled']; }
        }
    }

    public static function setEnabled(string $name, bool $on): bool
    {
        self::$state[$name] = $on;
        $f = CODEX_ROOT . '/Data/System/engine_extensions.json';
        @mkdir(dirname($f), 0775, true);
        return @file_put_contents($f, json_encode(['enabled' => self::$state], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) !== false;
    }

    
    public static function signature(): string
    {
        $parts = [];
        $manifestFiles = glob(CODEX_ROOT . '/Code/Builtin/*/extension.json') ?: [];
        foreach ($manifestFiles as $f) {
            $parts[] = basename(dirname($f)) . '|' . @filemtime($f) . '|' . substr(md5((string)@file_get_contents($f)), 0, 8);
        }
        $stateFile = CODEX_ROOT . '/Data/System/engine_extensions.json';
        $parts[] = 'state|' . (@filemtime($stateFile) ?: 0);
        sort($parts);
        return substr(md5(implode('\n', $parts)), 0, 16);
    }

    public static function listExtensions(): array { return self::$exts; }
    public static function errors(): array { return self::$errors; }
    public static function message(string $key, string $fallback = ''): string
    {
        return self::$messages[$key] ?? ($fallback !== '' ? $fallback : $key);
    }

    private static function versionSatisfies(string $have, string $need): bool
    {
        if (!preg_match('/^(>=|<=|>|<|=)?\s*([0-9][0-9A-Za-z.\-]*)$/', trim($need), $mm)) { return true; }
        $op = $mm[1] !== '' ? $mm[1] : '>=';
        return version_compare($have, $mm[2], $op);
    }
}


class ExtParserContext
{
    private ?string $title;

    public function __construct(?string $title = null)
    {
        $this->title = $title;
    }

    public function registerTag(string $tag, callable $cb): void
    {
        ParserFunctions::addTag(strtolower($tag), function (array $a) use ($cb): string {
            $input = (string)($a['content'] ?? '');
            $attrs = [];
            foreach ($a as $k => $v) { if ($k !== 'content') { $attrs[$k] = (string)$v; } }
            $r = $cb($input, $attrs, $this, $this->frame());
            if (is_array($r)) { $r = (string)($r['text'] ?? ''); }
            return (string)$r;
        });
    }

    public function registerFunction(string $name, callable $cb): void
    {
        ParserFunctions::addFunction(strtolower($name), function (array $a) use ($cb): string {
            $args = array_map(static fn($v) => (string)$v, $a);
            $r = $cb($this, $this->frame(), $args);
            if (is_array($r)) { $r = (string)($r[0] ?? ''); }
            return (string)$r;
        });
    }

    public function frame(): ExtFrame { return new ExtFrame(); }
    
    public function getTitle(): string
    {
        return $this->title ?? (string)($GLOBALS['pageTitle'] ?? '');
    }
    public function recursiveParse(string $text): string { return ParserFunctions::process($text); }
}


class ExtFrame
{
    public function expand($text): string { return (string)$text; }
}


class ExtOutputContext
{
    public string $html = '';
    public array $modules = [];

    public function addHtml(string $html): void { $this->html .= $html; }
    public function addHtmlAtEnd(string $html): void { $this->html .= $html; }
    public function addModuleStyles($modules): void { foreach ((array)$modules as $m) { $this->modules[] = (string)$m; } }
    public function getTitle(): string { return (string)($GLOBALS['pageTitle'] ?? ''); }
    public function msg(string $key, string $fallback = ''): string { return ExtensionEngine::message($key, $fallback); }
}
