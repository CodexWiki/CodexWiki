# 参与贡献

1. Fork 后新建分支，提交前跑 `php -l` 与 `qa/langcheck.php`。
2. 不要提交 `Data/`、`CodexWikiSettings.php`、`Data/Keys/`、`Data/System/api_key` 等运行时文件。
3. 新增界面文案必须走 `t('key', '默认')`，并在 `Languages/packs/en.php`、`zh-hans.php`、`zh-hant.php` 同步补键。
4. 任何涉及写操作的入口必须同时通过：集中 CSRF、跨站判定、限流；不要只在自己页面里校验。
5. 提交信息用中文或英文均可，说明改了什么、为什么。
