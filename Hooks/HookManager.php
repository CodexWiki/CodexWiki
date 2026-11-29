<?php
declare(strict_types=1);

class HookManager
{

    private array $hooks = [];

    private array $running = [];

    private int $seq = 0;

    public static function coreHooks(): array
    {
        return [

            'BeforeInitialize'   => ['框架启动、扩展装载完成后', '(string $route)'],
            'AfterInitialize'    => ['框架初始化全部完成', '()'],
            'BeforePageDisplay'  => ['页面骨架输出前，可改标题或注入 head', '(&$title, &$route)'],
            'SkinAfterContent'   => ['正文渲染之后、页脚之前', '(string $title)'],
            'UserLogout'         => ['用户退出登录时', '(string $user)'],
            'BeforeChangePassword'=> ['修改密码校验前，可拒绝', '(string $user, string $field)'],
            'AfterChangePassword' => ['密码修改成功后', '(string $user, string $field)'],
            'ParserAfterParse'   => ['wiki 解析完成、HTML 收尾前', '(string $title, string &$html)'],
            'BeforeRender'    => ['渲染前置：可改写正文原文', '($title, &$text)'],
            'RenderWikiText'  => ['wiki 语法解析中：可截获 {{...}} 语法块', '(string &$text)'],
            'RenderHtml'      => ['生成 HTML 后、解析器回填前', '(string &$html)'],
            'AfterRender'     => ['最终 HTML，可做全文级替换或注入', '(string &$html)'],

            'BeforeEdit'      => ['打开编辑页时，可预填或锁定初始内容', '($title, &$content)'],
            'AfterEdit'       => ['编辑页输出前', '($title, string $content)'],
            'BeforeSave'      => ['保存词条前，可校验或改写内容', '($title, &$content, $summary)'],
            'AfterSave'       => ['保存词条后，可写通知或统计', '($title, &$content, $author, $summary)'],
            'BeforeDelete'    => ['删除词条或修订前', '($title, $revId)'],
            'AfterDelete'     => ['删除完成后', '($title, $revId)'],
            'BeforeMove'      => ['移动 / 重命名词条前', '($from, &$to)'],
            'AfterMove'       => ['移动完成后', '($from, $to)'],

            'BeforeUpload'    => ['上传前，可拒绝或改名', '(string &$filename, $tmpPath)'],
            'AfterUpload'     => ['上传完成后', '($filename, $url)'],
            'UploadRejected'  => ['上传被拒（保留名 / 类型 / 大小）', '($filename, $reason)'],

            'BeforeLogin'     => ['登录校验前，可拦截或记录', '(string &$user)'],
            'AfterLogin'      => ['登录成功后', '($user)'],
            'BeforeRegister'  => ['注册写库前，可校验用户名', '(string &$user)'],
            'AfterRegister'   => ['注册成功后', '($user, $group)'],
            'PermissionDenied'=> ['权限不足被拒时', '($perm, $user, $group)'],

            'BeforeSearch'    => ['搜索前，可改写查询串', '(string &$q, &$options)'],
            'AfterSearch'     => ['搜索完成，可过滤或排序结果', '(string $q, array &$results)'],
            'BeforePageList'  => ['列表类特殊页（所有页面 / 近期变更等）取数前', '(string &$kind, array &$pages)'],

            'BeforeTalkPost'  => ['讨论页发帖前，可做字数或敏感词校验', '($page, &$text)'],
            'AfterTalkPost'   => ['发帖成功后', '($page, $postId)'],
            'BeforeExport'    => ['导出 XML 前', '(array &$pages)'],
            'AfterExport'     => ['导出完成', '(string $xml, int $count)'],
            'OnPageView'      => ['词条被浏览时（可用于热度统计）', '($title)'],
            'OnHealthCheck'   => ['自检执行前后', '(array &$report)'],
            'BeforeLog'       => ['写日志前，可脱敏或丢弃', '(string &$channel, string &$action, string &$detail)'],

            'BeforeRedirect'  => ['处理 #REDIRECT 前，可改目标或返回 false 取消跳转', '(string $page, string &$target)'],
            'PageNotFound'    => ['词条不存在时（可用于建页面、引导或统计）', '(string $page)'],
            'BeforeThumb'     => ['生成缩略图前，可给替代地址', '(string $src, int $width, &$url)'],
            'BeforeTemplate'  => ['模板展开前，可改模板原文', '(string &$text, int $depth)'],

            'BeforeImport'    => ['XML 导入写库前，可拒绝或改标题', '(array &$pages, string $author)'],
            'AfterImport'     => ['导入结束', '(int $ok, int $skip, int $fail)'],

            'BeforeProtect'   => ['设置页面保护前，可拒绝', '(string $page, string $level, string $user)'],
            'BeforeWatch'     => ['订阅 / 取消订阅前，可拒绝', '(string $page, string $user, bool $watching)'],

            'BeforeLanguageLoad' => ['语言包加载前，可改当前语言代码', '(string &$langCode)'],
            'AfterLanguageLoad'  => ['语言包加载后，可读取或补充词条', '(string $langCode, array &$lang)'],

            'BeforeIndexRebuild' => ['倒排索引扫描完成、写盘前，可增删词条', '(array &$index)'],
            'AfterIndexRebuild'  => ['索引重建写盘成功后', '(array $index, int $tokens, int $postings)'],
            'BeforeIndexUpdate'  => ['词条保存后、增量写索引前', '(string $title, array &$index, string $content)'],
            'AfterIndexUpdate'   => ['增量索引写盘成功后', '(string $title, array $index)'],

            'BeforeCommunityPost'    => ['社区发帖写盘前，可拒绝或改标题正文', '(string &$user, string &$title, string &$body)'],
            'AfterCommunityPost'     => ['社区发帖成功后', '(string $postId, string $user)'],
            'BeforeCommunityComment' => ['社区评论写盘前，可拒绝或改正文', '(string $postId, string &$text, int $parent, string &$user)'],
            'AfterCommunityComment'  => ['社区评论成功后', '(string $postId, string $user, int $parent)'],
            'BeforeCommunityLike'    => ['社区点赞切换前，可拒绝', '(string $postId, string $target, int $commentId, string $user)'],
            'AfterCommunityLike'     => ['社区点赞切换后', '(string $postId, string $target, int $commentId, string $user)'],
        ];
    }

    public static function knownHooks(): array
    {
        $hooks = self::coreHooks();
        if (class_exists('HookRegistry')) {
            foreach (HookRegistry::extraHooks() as $name => $meta) {
                if (!isset($hooks[$name])) { $hooks[$name] = $meta; }
            }
        }
        return $hooks;
    }

    public function add(string $name, callable $callback, int $priority = 10): bool
    {
        if (!isset(self::knownHooks()[$name])) {
            if (function_exists('codexLog')) {
                @codexLog('hook', '拒绝注册未知钩子：' . $name);
            }
            return false;
        }
        $id = self::callbackId($callback);
        foreach ($this->hooks[$name] ?? [] as $h) {
            if ($h['id'] === $id) { return false; }
        }
        $this->hooks[$name][] = [
            'cb'       => $callback,
            'priority' => $priority,
            'id'       => $id,
            'seq'      => $this->seq++,
        ];
        usort($this->hooks[$name], function ($a, $b) {
            return $a['priority'] === $b['priority']
                ? $a['seq'] <=> $b['seq']
                : $a['priority'] <=> $b['priority'];
        });
        return true;
    }

    public function remove(string $name, callable $callback): bool
    {
        $id = self::callbackId($callback);
        if (empty($this->hooks[$name])) { return false; }
        $before = count($this->hooks[$name]);
        $this->hooks[$name] = array_values(array_filter(
            $this->hooks[$name],
            fn($h) => $h['id'] !== $id
        ));
        return count($this->hooks[$name]) < $before;
    }

    public function run(string $name, array $args = [], bool $abortable = true): bool
    {
        return $this->dispatch($name, $args, $abortable);
    }

    public function emit(string $name, mixed ...$args): bool
    {
        return $this->dispatch($name, $args, true);
    }

    private function dispatch(string $name, array $args, bool $abortable = true): bool
    {
        if (empty($this->hooks[$name])) { return true; }
        if (!empty($this->running[$name])) {
            return true;
        }
        $this->running[$name] = true;
        try {
            foreach ($this->hooks[$name] as $h) {
                
                
                
                
                
                try {
                    $callArgs = $this->prepareArgs($h['cb'], $args);
                    $ret = call_user_func_array($h['cb'], $callArgs);
                } catch (\Throwable $e) {
                    
                    if (function_exists('codexLog')) {
                        @codexLog('hook', '钩子 ' . $name . ' 执行出错：' . $e->getMessage());
                    }
                    continue;
                }
                if ($abortable && $ret === false) {
                    return false;
                }
            }
            return true;
        } finally {
            unset($this->running[$name]);
        }
    }

    
    private function prepareArgs(callable $cb, array &$args): array
    {
        $n = count($args);
        if ($n === 0) { return []; }

        $sig = self::signature($cb);

        
        if ($sig['params'] === 1 && $n > 1 && ($sig['first'] === 'array' || $sig['first'] === '')) {
            return [&$args];
        }

        
        $want = $sig['params'] > 0 ? $sig['params'] : $n;
        $out  = [];
        $i    = 0;
        foreach ($args as &$v) {
            if ($i >= $want) { break; }
            $out[$i++] = &$v;
        }
        unset($v);
        return $out;
    }

    private static function signature(callable $cb): array
    {
        static $cache = [];
        $id = self::callbackId($cb);
        if (isset($cache[$id])) { return $cache[$id]; }

        $params = -1;
        $first  = '';
        try {
            $rf = is_array($cb)
                ? new \ReflectionMethod((is_object($cb[0]) ? get_class($cb[0]) : (string)$cb[0]), (string)$cb[1])
                : (is_string($cb) && strpos($cb, '::') !== false
                    ? new \ReflectionMethod($cb)
                    : new \ReflectionFunction($cb));
            $params = $rf->getNumberOfParameters();
            $ps = $rf->getParameters();
            if ($ps) {
                $t = $ps[0]->getType();
                $first = $t instanceof \ReflectionNamedType ? $t->getName() : '';
            }
        } catch (\Throwable $e) {
            $params = -1;
        }
        return $cache[$id] = ['params' => $params, 'first' => $first];
    }

    public function list(): array
    {
        return array_keys($this->hooks);
    }

    public function listDetailed(): array
    {
        $out = [];
        foreach ($this->hooks as $name => $handlers) {
            $items = [];
            foreach ($handlers as $h) {
                $items[] = ['id' => $h['id'], 'priority' => $h['priority']];
            }
            $out[$name] = ['count' => count($handlers), 'handlers' => $items];
        }
        return $out;
    }

    private static function callbackId(callable $cb): string
    {
        if (is_string($cb)) { return $cb; }
        if (is_array($cb)) {
            $cls = is_object($cb[0]) ? get_class($cb[0]) : (string)$cb[0];
            return $cls . '::' . (string)$cb[1];
        }
        if ($cb instanceof Closure) {
            return 'Closure@' . spl_object_id($cb);
        }
        if (is_object($cb)) { return get_class($cb) . '::__invoke'; }
        return 'callable';
    }
}
