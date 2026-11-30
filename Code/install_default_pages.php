<?php
/**
 * 安装后自动建立的初始页面。
 * 隐私、免责声明、使用条款是页脚固定入口；关于页不再自动创建，留给管理员按需建立。
 * 标题按安装时选择的界面语言取页脚键；正文优先读取 Languages/default_pages.json
 * 中该语言的模板，简体中文优先使用 zh-hans/home，其他没有模板的语言回退英文通用模板。
 */
function cwInstallHomeBody(string $siteName, string $siteUrl, string $lang): ?string
{
    $zhScript = ['zh-hans','zh-hant','zh-hk','zh-tw','yue','wuu','nan','hak','lzh','cdo','cjy','czh','cmn','gan','hsn','mnp'];
    if (in_array($lang, $zhScript, true)) {
        $dpFile = CODEX_ROOT . '/Languages/default_pages.json';
        $dpAll = is_file($dpFile) ? json_decode((string)@file_get_contents($dpFile), true) : null;
        $home = is_array($dpAll) && isset($dpAll[$lang]['home']) && is_string($dpAll[$lang]['home']) ? trim($dpAll[$lang]['home']) : '';
        if ($home !== '') {
            $home = preg_replace_callback('/@+SITE_NAME@+/u', static fn() => $siteName, $home) ?? $home;
            $home = preg_replace_callback('/@+SITE_URL@+/u', static fn() => $siteUrl, $home) ?? $home;
            return $home;
        }
        return null; // 中文站保留安装程序里的完整首页说明。
    }
    $pages = cwInstallDefaultPages($siteName, $siteUrl, $lang, true);
    if ($pages) {
        return (string)reset($pages);
    }
    return null;
}

function cwInstallDefaultPages(string $siteName, string $siteUrl, string $lang = 'zh-hans', bool $includeAbout = false): array
{
    $siteName = trim(preg_replace('/[\[\]{}\r\n]+/u', '', $siteName) ?? '');
    if ($siteName === '') { $siteName = 'CodexWiki'; }
    $siteUrl = trim(preg_replace('/[\r\n]+/u', '', $siteUrl) ?? '');
    if ($siteUrl === '') { $siteUrl = '本站'; }

    $lang = preg_replace('/[^A-Za-z0-9_-]/', '', $lang) ?? 'zh-hans';
    if ($lang === '') { $lang = 'zh-hans'; }
    $packFile = CODEX_ROOT . '/Languages/packs/' . $lang . '.php';
    $L = is_file($packFile) ? (require $packFile) : [];
    if (!is_array($L)) { $L = []; }
    $pick = static function (string $key, string $fallback) use ($L): string {
        $v = trim((string)($L[$key] ?? ''));
        return $v !== '' ? $v : $fallback;
    };

    $zhScript = in_array($lang, ['zh-hans', 'zh-hant', 'zh-hk', 'zh-tw', 'yue', 'wuu', 'nan', 'hak', 'lzh', 'cdo', 'cjy', 'czh', 'cmn', 'gan', 'hsn', 'mnp'], true);

    // 按语言预置的初始页模板优先；模板缺失或损坏时回退中文/英文。
    $dpFile = CODEX_ROOT . '/Languages/default_pages.json';
    $dpAll = is_file($dpFile) ? json_decode((string)@file_get_contents($dpFile), true) : null;
    $dp = is_array($dpAll) && isset($dpAll[$lang]) && is_array($dpAll[$lang]) ? $dpAll[$lang] : null;
    if ($dp !== null) {
        $need = $includeAbout
            ? ['about', 'privacy', 'disclaimer', 'terms']
            : ['privacy', 'disclaimer', 'terms'];
        $ok = true;
        foreach ($need as $k) {
            if (!isset($dp[$k]) || !is_string($dp[$k]) || trim($dp[$k]) === '') { $ok = false; break; }
        }
        if ($ok) {
            foreach ($need as $k) {
                // NLLB 偶尔会吃掉占位符里的一个 @，这里按占位符形态统一还原，避免正文露出模板标记。
                $dp[$k] = preg_replace_callback('/@+SITE_NAME@+/u', static fn() => $siteName, $dp[$k]) ?? $dp[$k];
                $dp[$k] = preg_replace_callback('/@+SITE_URL@+/u', static fn() => $siteUrl, $dp[$k]) ?? $dp[$k];
                $dp[$k] = str_replace(
                    ['@@SITE_NAME@@', '@@SITE_URL@@', '@@SITE_NAME@@@', '@@SITE_URL@@@'],
                    [$siteName, $siteUrl, $siteName, $siteUrl],
                    $dp[$k]
                );
            }
            if ($includeAbout && stripos($dp['about'], $siteName) === false) {
                $dp['about'] = $siteName . "\n\n" . $dp['about'];
            }
            $pages = [
                $pick('footer_privacy', 'Privacy policy') => $dp['privacy'],
                $pick('footer_disclaimer', 'Disclaimer')  => $dp['disclaimer'],
                $pick('footer_terms', 'Terms of use')     => $dp['terms'],
            ];
            if ($includeAbout) {
                $pages = [$pick('footer_about', 'About CodexWiki') => $dp['about']] + $pages;
            }
            return $pages;
        }
    }

    if ($zhScript) {
        $about = <<<CWMD
本页由安装程序自动建立，是「{$siteName}」的初始页面之一，管理员可以直接改写。

* 引擎：CodexWiki
* 站点地址：{$siteUrl}
* 定位：轻量、可加密、文件优先的自研 PHP Wiki
* 开源协议：GNU GPL v3，入口在页脚「开源协议」
* 许可与字体说明：见特殊页面中的「开源协议」

站点介绍、联系方式、团队信息、致谢名单都可以放在这里。改完后记得保存，历史修订会自动保留。
CWMD;

        $privacy = <<<'CWMD'
本页是安装程序生成的通用模板，不构成针对具体站点的法律意见，站长应按实际部署情况修改。

== 默认收集的信息 ==

* 账号信息：注册时填写的用户名、邮箱，以及加密后的口令凭据。
* 访问日志：为安全审计记录的时间、请求路径、客户端地址和必要的错误信息。
* 内容信息：你主动提交的词条、讨论、图片和修订记录。
* 本地状态：语言、主题、字号等偏好，以及维持登录状态所需的 Cookie。

本站不会把账号口令以明文形式保存，也不会向第三方出售个人信息。

== Cookie 与本地存储 ==

* 登录状态 Cookie 用于识别当前会话。
* 偏好 Cookie 用于记住语言、主题和阅读设置。
* 安全 Cookie 只在 HTTPS 环境下发送，并设置 HttpOnly 与 SameSite。

== 数据保留与删除 ==

* 词条与历史修订由站点管理员按备份策略保留。
* 账号注销、内容删除和日志清理的时限，以本站管理员实际配置为准。
* 备份文件中可能包含已删除内容的旧副本，需由管理员按备份周期处理。

== 联系方式 ==

如需查询、更正或删除个人信息，请联系本站管理员。管理员应在这里补充有效联系方式与响应时限。
CWMD;

        $disclaimer = <<<'CWMD'
本页是安装程序生成的通用模板，站长应结合实际用途修改。

== 内容性质 ==

本站内容由管理员、注册用户或访客提交，仅供参考，不构成专业意见、法律意见、医疗建议或商业承诺。

== 可用性 ==

本站会尽量保持服务稳定，但不保证随时可用、不中断、无错误。维护、升级、网络故障或不可抗力都可能造成短时不可访问。

== 外部链接 ==

本站可能链接到第三方网站，外部内容由其各自运营者负责，本站不对其准确性、安全性和可用性作担保。

== 责任边界 ==

因使用或无法使用本站内容造成的间接损失，由使用者自行承担；法律强制要求承担的责任不受本条影响。
CWMD;

        $terms = <<<'CWMD'
本页是安装程序生成的通用模板，站长应按实际运营规则修改。

== 使用本站 ==

访问或使用本站即表示你同意遵守本页条款、适用法律以及站点管理员发布的补充规则。

== 账号与安全 ==

* 你应妥善保管账号口令与二次验证凭据。
* 不得冒用他人身份、共享管理员账号或绕过访问控制。
* 发现账号异常时，应及时联系站点管理员。

== 内容规则 ==

* 不得发布违法、侵权、恶意攻击、诈骗、色情或危害他人安全的内容。
* 转载内容应遵守原作品的许可条件并注明来源。
* 管理员有权对违反规则的内容进行隐藏、回退、保护或删除。

== 开源协议 ==

CodexWiki 引擎按 GNU GPL v3 发布，具体条款以仓库根目录的 LICENSE 文件为准。站点内容与引擎许可相互独立，内容许可由站长另行说明。
CWMD;
    } else {
        $about = <<<CWMD
This page was generated by the installer as one of the starting pages for {$siteName}. Administrators can edit it directly.

* Engine: CodexWiki
* Site URL: {$siteUrl}
* Positioning: a lightweight, encryptable, file-first PHP wiki
* License: GNU GPL v3; the entry point is "Open-source license" in the footer
* License and font notes: see the "Open-source license" special page

Site introduction, contact details, team information and credits can go here. Save after editing; revision history is kept automatically.
CWMD;

        $privacy = <<<'CWMD'
This page is a generic template generated by the installer. It is not legal advice for a specific site; the site owner should adapt it to the actual deployment.

== Information collected by default ==

* Account data: the username and email entered at registration, plus encrypted password credentials.
* Access logs: time, request path, client address and necessary error details recorded for security auditing.
* Content: pages, discussions, images and revisions you submit.
* Local state: language, theme, font size and cookies needed to keep you signed in.

Passwords are not stored in plain text, and personal information is not sold to third parties.

== Cookies and local storage ==

* Session cookies identify the current login session.
* Preference cookies remember language, theme and reading settings.
* Security cookies are sent only over HTTPS and use HttpOnly and SameSite.

== Retention and deletion ==

* Pages and revision history are retained by the site owner under the backup policy.
* Account closure, content deletion and log cleanup follow the configuration of this site.
* Backups may contain older copies of deleted content and are handled on the backup cycle.

== Contact ==

For access, correction or deletion requests, contact the site administrator. The administrator should add a working contact address and response time here.
CWMD;

        $disclaimer = <<<'CWMD'
This page is a generic template generated by the installer. The site owner should adapt it to the actual use.

== Nature of content ==

Content is submitted by administrators, registered users or visitors and is for reference only. It is not professional, legal or medical advice, nor a commercial commitment.

== Availability ==

The site aims to stay online, but continuous availability, freedom from errors and uninterrupted service are not guaranteed. Maintenance, upgrades, network failures or force majeure may cause short outages.

== External links ==

The site may link to third-party sites. Their operators are responsible for their content; this site does not warrant their accuracy, security or availability.

== Limitation of liability ==

Indirect losses from use or inability to use this site are borne by the user, except where law requires otherwise.
CWMD;

        $terms = <<<'CWMD'
This page is a generic template generated by the installer. The site owner should adapt it to the actual operating rules.

== Using this site ==

By accessing or using this site you agree to these terms, applicable law and any supplementary rules published by the site administrator.

== Accounts and security ==

* Keep your password and second-factor credentials safe.
* Do not impersonate others, share administrator accounts or bypass access controls.
* Contact the site administrator promptly if you notice account anomalies.

== Content rules ==

* Do not publish illegal, infringing, malicious, fraudulent, pornographic or unsafe content.
* Republished content must follow the original license and attribute the source.
* Administrators may hide, revert, protect or delete content that violates the rules.

== Open-source license ==

The CodexWiki engine is released under GNU GPL v3; the binding terms are in the LICENSE file at the repository root. Site content and the engine license are separate; the site owner states the content license separately.
CWMD;
    }

    $pages = [
        $pick('footer_privacy', 'Privacy policy') => $privacy,
        $pick('footer_disclaimer', 'Disclaimer')  => $disclaimer,
        $pick('footer_terms', 'Terms of use')     => $terms,
    ];
    if ($includeAbout) {
        $pages = [$pick('footer_about', 'About CodexWiki') => $about] + $pages;
    }
    return $pages;
}
