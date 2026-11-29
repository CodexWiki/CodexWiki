<?php
declare(strict_types=1);



$GLOBALS['cwHooks'] = $GLOBALS['cwHooks'] ?? [];


function cwAddHook(string $name, callable $fn, int $priority = 10): void
{
    if ($name === '' || !is_callable($fn)) { return; }
    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->add($name, $fn, $priority);
        return;
    }
    $GLOBALS['cwHooks'][$name][] = ['p' => $priority, 'f' => $fn];
}


function cwRunHook(string $name, array $args = [], bool $abortable = false): bool
{
    
    
    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        return $GLOBALS['hooks']->run($name, $args, $abortable);
    }

    $list = $GLOBALS['cwHooks'][$name] ?? [];
    if ($list === []) { return true; }

    usort($list, static function (array $a, array $b): int {
        return $a['p'] <=> $b['p'];
    });

    foreach ($list as $h) {
        
        
        
        try {
            $ret = call_user_func_array($h['f'], [&$args]);
        } catch (Throwable $e) {
            
            if (function_exists('codexLog')) {
                @codexLog('hook', '钩子 ' . $name . ' 执行出错：' . $e->getMessage());
            }
            continue;
        }

        if ($abortable && $ret === false) { return false; }
    }
    return true;
}


function cwHookExists(string $name): bool
{
    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        return in_array($name, $GLOBALS['hooks']->list(), true);
    }
    return !empty($GLOBALS['cwHooks'][$name]);
}


function cwHookList(): array
{
    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $out = [];
        foreach ($GLOBALS['hooks']->listDetailed() as $name => $info) {
            $out[$name] = (int)$info['count'];
        }
        ksort($out);
        return $out;
    }
    $out = [];
    foreach ($GLOBALS['cwHooks'] as $name => $list) {
        $out[$name] = count($list);
    }
    ksort($out);
    return $out;
}


function cwLoadHooksFromConfig(array $cfg): void
{
    $hooks = $cfg['hooks'] ?? [];
    if (!is_array($hooks)) { return; }
    foreach ($hooks as $name => $list) {
        foreach ((array)$list as $fn) {
            if (is_callable($fn)) { cwAddHook((string)$name, $fn); }
        }
    }
}




