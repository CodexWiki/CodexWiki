<?php
/**
 * CodexWiki 配置样例。
 *
 * 正常安装不需要手动复制本文件：打开 install.php 按向导生成 CodexWikiSettings.php。
 * 只在需要手动部署或改数据库时复制为 CodexWikiSettings.php，并填入自己的值。
 */

return array_merge(
    require __DIR__ . '/Code/default_settings.php',
    [
        'site_name'    => 'My CodexWiki',
        'site_url'     => 'https://wiki.example.com',
        'default_lang' => 'zh-hans',

        // file / sqlite / mysql
        'driver'       => 'file',

        // driver=sqlite 时使用
        'sqlite' => [
            'file' => __DIR__ . '/Data/codexwiki.sqlite',
        ],

        // driver=mysql 时使用；不要把真实口令提交到仓库
        'sql' => [
            'host'    => '127.0.0.1',
            'port'    => 3306,
            'dbname'  => 'codexwiki',
            'user'    => 'codexwiki',
            'pass'    => 'CHANGE_ME',
            'charset' => 'utf8mb4',
        ],

        'security' => [
            'require_hardware' => false,
        ],

        'atrest' => [
            'enabled' => true,
        ],
    ]
);
