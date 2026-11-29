<?php
declare(strict_types=1);

/**
 * 钩子注册表：数据库驱动存 hook_registry 表，文件驱动存 JSON。
 * 这里只负责把驱动里的注册表读进内存，HookManager::knownHooks() 再合并。
 */
class HookRegistry
{
    private static array $extra = [];
    private static bool $loaded = false;

    public static function load(object $driver): void
    {
        self::$loaded = true;
        self::$extra = [];
        if (!method_exists($driver, 'getHookRegistry')) { return; }

        try {
            $rows = $driver->getHookRegistry();
        } catch (\Throwable $e) {
            if (function_exists('codexLog')) {
                @codexLog('hook', '读取钩子注册表失败：' . $e->getMessage());
            }
            return;
        }
        if (!is_array($rows)) { return; }

        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $name = trim((string)($row['name'] ?? ''));
            if ($name === '' || !preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,79}$/', $name)) { continue; }
            if (array_key_exists('enabled', $row) && !$row['enabled']) { continue; }
            self::$extra[$name] = [
                (string)($row['description'] ?? ''),
                (string)($row['signature'] ?? ''),
            ];
        }
    }

    public static function extraHooks(): array
    {
        return self::$extra;
    }

    /**
     * 把 HookManager 的核心钩子写入注册表，保留已有的自定义/扩展钩子。
     * 返回写入的核心钩子数量。
     */
    public static function seed(object $driver): int
    {
        if (!method_exists($driver, 'getHookRegistry') || !method_exists($driver, 'saveHookRegistry')) {
            return 0;
        }
        $rows = [];
        try {
            $existing = $driver->getHookRegistry();
            if (is_array($existing)) {
                foreach ($existing as $row) {
                    if (is_array($row) && trim((string)($row['name'] ?? '')) !== '') {
                        $rows[trim((string)$row['name'])] = $row;
                    }
                }
            }
        } catch (\Throwable $e) {
            $rows = [];
        }

        $count = 0;
        foreach (HookManager::coreHooks() as $name => $meta) {
            $rows[$name] = [
                'name' => (string)$name,
                'description' => (string)($meta[0] ?? ''),
                'signature' => (string)($meta[1] ?? ''),
                'source' => 'core',
                'enabled' => 1,
            ];
            $count++;
        }
        try {
            $driver->saveHookRegistry(array_values($rows));
        } catch (\Throwable $e) {
            if (function_exists('codexLog')) {
                @codexLog('hook', '写入钩子注册表失败：' . $e->getMessage());
            }
            return 0;
        }
        return $count;
    }
}
