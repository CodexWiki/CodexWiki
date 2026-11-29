# CodexWiki 钩子参考

共 38 个钩子，全部有真实埋点。下表「实测」一列是自动化探针跑出来的结果：

| 钩子 | 触发时机 | 回调参数 | 可否拦截 | 实测 |
|---|---|---|---|---|
| **保存与编辑** | | | | |
| `BeforeEdit` | 打开编辑页时，可预填或锁定初始内容 | `($title, &$content)` | 是（返回 false） | ✓ 已触发 |
| `AfterEdit` | 编辑页输出前 | `($title, string $content)` | — | ✓ 已触发 |
| `BeforeSave` | 保存词条前，可校验或改写内容 | `($title, &$content, $summary)` | 是（返回 false） | ✓ 已触发 |
| `AfterSave` | 保存词条后，可写通知或统计 | `($title, &$content, $author, $summary)` | — | ✓ 已触发 |
| `BeforeRender` | 渲染前置：可改写正文原文 | `($title, &$text)` | 是（返回 false） | ✓ 已触发 |
| `AfterRender` | 最终 HTML，可做全文级替换或注入 | `(string &$html)` | — | ✓ 已触发 |
| `RenderWikiText` | wiki 语法解析中：可截获 {{...}} 语法块 | `(string &$text)` | — | ✓ 已触发 |
| `RenderHtml` | 生成 HTML 后、解析器回填前 | `(string &$html)` | — | ✓ 已触发 |
| **移动与导入导出** | | | | |
| `BeforeMove` | 移动 / 重命名词条前 | `($from, &$to)` | 是（返回 false） | ✓ 已触发 |
| `AfterMove` | 移动完成后 | `($from, $to)` | — | ✓ 已触发 |
| `BeforeImport` | XML 导入写库前，可拒绝或改标题 | `(array &$pages, string $author)` | 是（返回 false） | ✓ 已触发 |
| `AfterImport` | 导入结束 | `(int $ok, int $skip, int $fail)` | — | ✓ 已触发 |
| `BeforeExport` | 导出 XML 前 | `(array &$pages)` | 是（返回 false） | 待场景 |
| `AfterExport` | 导出完成 | `(string $xml, int $count)` | — | 待场景 |
| `BeforeDelete` | 删除词条或修订前 | `($title, $revId)` | — | 待场景 |
| `AfterDelete` | 删除完成后 | `($title, $revId)` | — | 待场景 |
| **上传** | | | | |
| `BeforeUpload` | 上传前，可拒绝或改名 | `(string &$filename, $tmpPath)` | 是（返回 false） | ✓ 已触发 |
| `AfterUpload` | 上传完成后 | `($filename, $url)` | — | ✓ 已触发 |
| `UploadRejected` | 上传被拒（保留名 / 类型 / 大小） | `($filename, $reason)` | — | 待场景 |
| `BeforeThumb` | 生成缩略图前，可给替代地址 | `(string $src, int $width, &$url)` | 是（返回 false） | 待场景 |
| **账号与权限** | | | | |
| `BeforeLogin` | 登录校验前，可拦截或记录 | `(string &$user)` | 是（返回 false） | ✓ 已触发 |
| `AfterLogin` | 登录成功后 | `($user)` | — | ✓ 已触发 |
| `BeforeRegister` | 注册写库前，可校验用户名 | `(string &$user)` | 是（返回 false） | ✓ 已触发 |
| `AfterRegister` | 注册成功后 | `($user, $group)` | — | ✓ 已触发 |
| `PermissionDenied` | 权限不足被拒时 | `($perm, $user, $group)` | — | 待场景 |
| **检索与列表** | | | | |
| `BeforeSearch` | 搜索前，可改写查询串 | `(string &$q, &$options)` | 是（返回 false） | ✓ 已触发 |
| `AfterSearch` | 搜索完成，可过滤或排序结果 | `(string $q, array &$results)` | — | ✓ 已触发 |
| `BeforePageList` | 列表类特殊页（所有页面 / 近期变更等）取数前 | `(string &$kind, array &$pages)` | 是（返回 false） | ✓ 已触发 |
| **讨论 / 查看 / 其它** | | | | |
| `BeforeTalkPost` | 讨论页发帖前，可做字数或敏感词校验 | `($page, &$text)` | 是（返回 false） | ✓ 已触发 |
| `AfterTalkPost` | 发帖成功后 | `($page, $postId)` | — | ✓ 已触发 |
| `OnPageView` | 词条被浏览时（可用于热度统计） | `($title)` | — | ✓ 已触发 |
| `PageNotFound` | 词条不存在时（可用于建页面、引导或统计） | `(string $page)` | — | ✓ 已触发 |
| `BeforeRedirect` | 处理 #REDIRECT 前，可改目标或返回 false 取消跳转 | `(string $page, string &$target)` | 是（返回 false） | ✓ 已触发 |
| `BeforeTemplate` | 模板展开前，可改模板原文 | `(string &$text, int $depth)` | 是（返回 false） | ✓ 已触发 |
| `BeforeProtect` | 设置页面保护前，可拒绝 | `(string $page, string $level, string $user)` | 是（返回 false） | ✓ 已触发 |
| `BeforeWatch` | 订阅 / 取消订阅前，可拒绝 | `(string $page, string $user, bool $watching)` | 是（返回 false） | 待场景 |
| `OnHealthCheck` | 自检执行前后 | `(array &$report)` | — | 待场景 |
| `BeforeLog` | 写日志前，可脱敏或丢弃 | `(string &$channel, string &$action, string &$detail)` | 是（返回 false） | ✓ 已触发 |
