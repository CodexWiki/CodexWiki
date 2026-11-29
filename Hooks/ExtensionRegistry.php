<?php
declare(strict_types=1);

class ExtensionRegistry
{

    private static array $loaded = [];

    private static array $errors = [];

    public static function boot(HookManager $hooks): void
    {
        $manifests = [];

        
        $dirs = [];
        $rootExt = CODEX_ROOT . '/Extensions';
        if (is_dir($rootExt)) {
            $dirs[] = $rootExt;
        }
        foreach (glob(CODEX_ROOT . '/Code/Builtin/*', GLOB_ONLYDIR) ?: [] as $builtinDir) {
            $builtinManifest = @json_decode((string)@file_get_contents($builtinDir . '/extension.json'), true);
            if (is_array($builtinManifest) && (($builtinManifest['engine'] ?? '') === 'codexwiki')) { continue; }
            $dirs[] = $builtinDir;
        }

        foreach ($dirs as $d) {
            foreach (['/manifest.php' => 'php', '/extension.json' => 'json'] as $suffix => $kind) {
                $f = $d . $suffix;
                if (is_file($f)) { $manifests[] = [$kind, $f]; }
            }
        }


        foreach ($manifests as $entry) {
            [$__kind, $file] = $entry;
            try {
                if ($__kind === 'json') {
                    $raw = (string)@file_get_contents($file);
                    $m = json_decode($raw, true);
                    if (!is_array($m)) {
                        self::$errors[] = basename(dirname($file)) . '：extension.json 解析失败（' . json_last_error_msg() . '）';
                        continue;
                    }

                    if (isset($m['extensions']) && is_array($m['extensions'])) { $m = $m['extensions']; }

                } else {
                    $m = require $file;
                }
            } catch (\Throwable $e) {
                self::$errors[] = basename(dirname($file)) . '：清单读取失败 ' . $e->getMessage();
                continue;
            }
            if (!is_array($m)) { continue; }

            $list = isset($m[0]) ? $m : [$m];
            foreach ($list as $one) {
                if (!is_array($one)) { continue; }


                if (array_key_exists('enabled', $one) && $one['enabled'] === false) {
                    self::$loaded[(string)($one['name'] ?? '未命名')] = [
                        'name' => (string)($one['name'] ?? '未命名'),
                        'version' => (string)($one['version'] ?? '—'),
                        'author' => (string)($one['author'] ?? '—'),
                        'description' => (string)($one['description'] ?? ''),
                        'license' => (string)($one['license'] ?? ''),
                        'type' => (string)($one['type'] ?? 'general'),
                        'file' => str_replace(CODEX_ROOT . '/', '', $file),
                        'hooks' => 0, 'functions' => 0, 'tags' => 0,
                        'disabled' => true,
                    ];
                    continue;
                }
                self::install($one, $hooks, $file);
            }
        }
    }

    private static function install(array $m, HookManager $hooks, string $file): void
    {
        $name = (string)($m['name'] ?? basename(dirname($file)));
        $count = ['hooks' => 0, 'functions' => 0, 'tags' => 0];

        
        
        
        $dir = dirname($file);
        if ($dir !== CODEX_ROOT . '/Extensions') {
            foreach (glob($dir . '/*.php') ?: [] as $__php) {
                if (basename($__php) === 'manifest.php' || basename($__php) === 'extension.json') { continue; }
                require_once $__php;
            }
        } else {
            
            $rootPhp = $dir . '/' . $name . '.php';
            if (is_file($rootPhp)) { require_once $rootPhp; }
        }

        $knownHooks = class_exists('HookManager') ? HookManager::knownHooks() : [];
        foreach ((array)($m['hooks'] ?? []) as $h) {
            if (!is_array($h) || empty($h[0]) || empty($h[1])) {
                self::$errors[] = "{$name}：钩子清单项缺少名称或回调";
                continue;
            }
            $hookName = (string)$h[0];
            if ($knownHooks && !isset($knownHooks[$hookName])) {
                self::$errors[] = "{$name}：未知钩子 {$hookName}";
                continue;
            }
            $cb = self::resolve((string)$h[1]);
            if ($cb === null) {
                self::$errors[] = "{$name}：钩子处理函数 {$h[1]} 不存在";
                continue;
            }
            $hooks->add($hookName, $cb, (int)($h[2] ?? 10));
            $count['hooks']++;
        }

        if (class_exists('ParserFunctions')) {
            foreach ((array)($m['parserFunctions'] ?? []) as $f) {
                if (!is_array($f) || empty($f[0]) || empty($f[1])) {
                    self::$errors[] = "{$name}：解析函数清单项缺少名称或回调";
                    continue;
                }
                $fnName = strtolower((string)$f[0]);
                $cb = self::resolve((string)$f[1]);
                if ($cb === null) {
                    self::$errors[] = "{$name}：解析函数 {$f[1]} 不存在";
                    continue;
                }
                if (in_array($fnName, ParserFunctions::listFunctions(), true)) {
                    self::$errors[] = "{$name}：解析函数 {$f[0]} 已被注册，跳过重复项";
                    continue;
                }
                ParserFunctions::addFunction($fnName, $cb);
                $count['functions']++;
            }
            foreach ((array)($m['tags'] ?? []) as $t) {
                if (!is_array($t) || empty($t[0]) || empty($t[1])) {
                    self::$errors[] = "{$name}：标签清单项缺少名称或回调";
                    continue;
                }
                $tagName = strtolower((string)$t[0]);
                $cb = self::resolve((string)$t[1]);
                if ($cb === null) {
                    self::$errors[] = "{$name}：标签 {$t[1]} 不存在";
                    continue;
                }
                if (in_array($tagName, ParserFunctions::listTags(), true)) {
                    self::$errors[] = "{$name}：标签 {$t[0]} 已被注册，跳过重复项";
                    continue;
                }
                ParserFunctions::addTag($tagName, $cb);
                $count['tags']++;
            }
        }

        self::$loaded[$name] = [
            'name'    => $name,
            'version' => (string)($m['version'] ?? '—'),
            'author'  => (string)($m['author'] ?? '—'),
            'description' => (string)($m['description'] ?? ''),
            'license' => (string)($m['license'] ?? ''),
            'type'    => (string)($m['type'] ?? 'general'),
            'file'    => str_replace(CODEX_ROOT . '/', '', $file),
            'hooks'   => $count['hooks'],
            'functions' => $count['functions'],
            'tags'    => $count['tags'],
        ];
    }

    private static function resolve(string $spec): ?callable
    {
        if (strpos($spec, '::') !== false) {
            [$cls, $method] = explode('::', $spec, 2);
            if (!class_exists($cls) || !method_exists($cls, $method)) { return null; }
            return [$cls, $method];
        }
        if (function_exists($spec)) { return $spec; }
        if (class_exists($spec)) { return $spec; }
        return null;
    }

    public static function listExtensions(): array
    {
        return self::$loaded;
    }

    public static function listErrors(): array
    {
        return self::$errors;
    }
}
