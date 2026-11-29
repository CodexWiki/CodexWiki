<?php
return [
    'site_name'        => 'CodexWiki',
    'edition'          => 'pure',
    'edition_fingerprint' => '201fa17e74f58d8839d793f08d3bc6ecf51e9db7108aadca530846e74cf1712d7e1fc3937b5a5def804d019079abfd7c2af5781fcdc3474399bafd743eeb23a6',
    'site_url'         => 'http://localhost:8082',
    'force_https'      => false,
    'trusted_proxies'  => ['127.0.0.1', '::1'],
    'session_ttl'     => 604800,
    'site_slogan'      => '一卷可自托管的数字典籍',
    'wordmark_text'    => '',
    'default_lang'     => 'zh-hans',
    'timezone'         => 'Asia/Shanghai',
    'default_skin'     => 'default',

    'driver'           => 'file',

    
    'tls_enabled' => true,
    'tls_listen'  => '0.0.0.0:8443',
    'tls_curves'  => ['X25519MLKEM768', 'X25519', 'CurveP256'],

    
    'wgUserProfileDisplay' => [
        'profile'   => true,
        'avatar'    => true,
        'stats'     => true,
        'activity'  => false,
        'articles'  => false,
        'awards'    => false,
        'board'     => false,
        'custom'    => false,
        'foes'      => false,
        'friends'   => false,
        'games'     => false,
        'gifts'     => false,
        'interests' => false,
        'personal'  => false,
        'userboxes' => false,
    ],
    'wgAvatarEnabled'  => true,
    'wgAvatarMaxSize'  => 2097152,

    'file' => [
        'rev_suffix'     => '.g',
        'thumb_max_long' => 240,
        'index_file'     => 'Data/Index/invert.index',
    ],

    'sql' => [
        'host'    => '127.0.0.1',
        'dbname'  => 'codexwiki',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    'max_upload'       => 20 * 1024 * 1024,
    'allow_ext'        => ['png', 'jpg', 'jpeg', 'gif', 'webp'],

    'darkmode_default' => false,
    'show_powered_by'  => true,

    'custom' => [],

    
    'hooks' => [],
];
