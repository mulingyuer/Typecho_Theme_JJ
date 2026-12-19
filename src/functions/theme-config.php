<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

global $markdownThemeMap;
$markdownThemeMap = array(
    'juejin' => _t('掘金'),
    'github' => _t('github'),
    'smartblue' => _t('smartblue'),
    'cyanosis' => _t('cyanosis'),
    'channing-cyan' => _t('channing-cyan'),
    'fancy' => _t('fancy'),
    'hydrogen' => _t('hydrogen'),
    'v-green' => _t('v-green'),
    'vue-pro' => _t('vue-pro'),
    'healer-readable' => _t('healer-readable'),
    'mk-cute' => _t('mk-cute'),
    'geek-black' => _t('geek-black'),
    'qklhk-chocolate' => _t('qklhk-chocolate'),
    'orange' => _t('orange'),
    'scrolls-light' => _t('scrolls-light'),
    'simplicity-green' => _t('simplicity-green'),
    'arknights' => _t('arknights'),
    'vuepress' => _t('vuepress'),
    'nico' => _t('nico'),
    'devui-blue' => _t('devui-blue'),
    'serene-rose' => _t('serene-rose'),
    'z-blue' => _t('z-blue'),
    'minimalism' => _t('minimalism'),
    'yu' => _t('yu'),
    'keepnice' => _t('keepnice'),
);

// 默认文章主题对应的代码高亮map
global $defaultMarkdownThemeHighlightMap;
$defaultMarkdownThemeHighlightMap = array(
    'juejin' => 'juejin',
    'github' => 'github',
    'smartblue' => 'juejin',
    'cyanosis' => 'atom-one-dark',
    'channing-cyan' => 'juejin',
    'fancy' => 'juejin',
    'hydrogen' => 'juejin',
    'v-green' => 'juejin',
    'vue-pro' => 'monokai',
    'healer-readable' => 'srcery',
    'mk-cute' => 'juejin',
    'geek-black' => 'monokai',
    'qklhk-chocolate' => 'juejin',
    'orange' => 'atom-one-light',
    'scrolls-light' => 'juejin',
    'simplicity-green' => 'juejin',
    'arknights' => 'atom-one-light',
    // 旧值 base16/tomorrow-night 在 public/css/highlight/ 下无对应文件（404），迁移到 shiki 后映射为 github-dark
    'vuepress' => 'github-dark',
    'nico' => 'atelier-sulphurpool-light',
    'devui-blue' => 'juejin',
    'serene-rose' => 'atom-one-dark',
    'z-blue' => 'androidstudio',
    'minimalism' => 'atom-one-dark',
    'yu' => 'atom-one-dark',
    'keepnice' => 'github',
);

// 代码高亮主题map
global $markdownHighlightMap;
$markdownHighlightMap = array(
    '' => _t('无'),
    'juejin' => _t('掘金'),
    'github' => _t('github'),
    'github-gist' => _t('github-gist'),
    'atom-one-dark' => _t('atom-one-dark'),
    'atom-one-light' => _t('atom-one-light'),
    'monokai' => _t('monokai'),
    'monokai-sublime' => _t('monokai-sublime'),
    'srcery' => _t('srcery'),
    'tomorrow-night-blue' => _t('tomorrow-night-blue'),
    'tomorrow-night-eighties' => _t('tomorrow-night-eighties'),
    'tomorrow-night' => _t('tomorrow-night'),
    'tomorrow' => _t('tomorrow'),
    'atelier-sulphurpool-light' => _t('atelier-sulphurpool-light'),
    'androidstudio' => _t('androidstudio'),
    'a11y-dark' => _t('a11y-dark'),
    'a11y-light' => _t('a11y-light'),
    'zenburn' => _t('zenburn'),
);

/**
 * @description: 主题可视化配置
 * @param {*} $form
 * @Date: 2023-03-21 23:48:01
 * @Author: mulingyuer
 */
function themeConfig($form)
{
    global $markdownThemeMap;

    // 分类化配置页标记：仅用于标记本表单，分类与布局由 public/admin/theme-config.js 处理
    $form->setAttribute('class', 'jj-theme-config');
    $form->setAttribute('data-jj-theme-config', '1');

    // 当前主题版本：以主题根 index.php 文件头的 @version 为准，供前端检查 GitHub Release
    // SemVer（含预发布/构建后缀，数字标识符禁止前导零）
    $semverPattern = '/^(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:-(?:0|[1-9]\d*|[0-9A-Za-z-]*[A-Za-z-][0-9A-Za-z-]*)(?:\.(?:0|[1-9]\d*|[0-9A-Za-z-]*[A-Za-z-][0-9A-Za-z-]*))*)?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/';
    $themeIndexFile = dirname(__DIR__) . '/index.php';
    if (!is_file($themeIndexFile) || !is_readable($themeIndexFile)) {
        error_log('[JJ Theme] 无法读取主题版本文件：' . $themeIndexFile);
    } else {
        $themeHeader = file_get_contents($themeIndexFile);
        if (!is_string($themeHeader) || $themeHeader === '') {
            error_log('[JJ Theme] 主题版本文件内容为空或读取失败：' . $themeIndexFile);
        } elseif (
            preg_match('/@version\s+([^\s*]+)/', $themeHeader, $matches)
            && preg_match($semverPattern, $matches[1])
        ) {
            $form->setAttribute('data-jj-theme-version', $matches[1]);
        } else {
            error_log('[JJ Theme] 主题版本文件缺少有效的 @version 声明：' . $themeIndexFile);
        }
    }

    // head标签底部插入代码
    $headInsertCode = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'headInsertCode',
        null,
        null,
        _t('head标签底部插入代码'),
        _t('放入自定义样式link或者脚本script')
    );
    $form->addInput($headInsertCode);

    // body标签底部插入代码
    $bodyInsertCode = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'bodyInsertCode',
        null,
        null,
        _t('body标签底部插入代码'),
        _t('放入站点统计代码或者自定义脚本')
    );
    $form->addInput($bodyInsertCode);

    // 备案信息
    $filing = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'filing',
        null,
        null,
        _t('备案信息'),
        _t('例子：&lt;div class=&quot;footer-item&quot;&gt;&lt;a href=&quot;备案跳转的链接&quot; target=&quot;_blank&quot; rel=&quot;noopener nofollow&quot;&gt;备案号&lt;/a&gt;&lt;/div&gt;')
    );
    $form->addInput($filing);

    // 文章置顶
    $stickyCidList = new \Typecho\Widget\Helper\Form\Element\Text(
        'stickyCidList',
        null,
        '',
        _t('置顶文章cid列表'),
        _t('用英文或中文逗号分隔文章 cid；重复、非法、非文章、未公开或密码保护的文章会自动忽略；按配置顺序在首页第 1 页置顶')
    );
    $form->addInput($stickyCidList);
    // 文章置顶标题高亮tag
    $stickyCidTag = new \Typecho\Widget\Helper\Form\Element\Text(
        'stickyCidTag',
        null,
        '',
        _t('置顶文章标题前面加的tag'),
        _t('请使用html标签，默认：&lt;span class=&quot;article-card-sticky-tag&quot;&gt;置顶&lt;/span&gt;')
    );
    $form->addInput($stickyCidTag);

    // 首页及文章页共用右侧推荐文章cid列表
    $homeRecommendedArticleCidList = new \Typecho\Widget\Helper\Form\Element\Text(
        'homeRecommendedArticleCidList',
        null,
        '',
        _t('首页及文章页推荐文章cid列表'),
        _t('首页与文章详情页共用该配置，用英文逗号分隔文章cid，最多取前3篇，重复或无效cid自动忽略；仅支持文章类型cid，文章页会自动过滤当前文章')
    );
    $form->addInput($homeRecommendedArticleCidList);
    // 首页及文章页共用右侧推荐文章tag
    $homeRecommendedArticleTag = new \Typecho\Widget\Helper\Form\Element\Text(
        'homeRecommendedArticleTag',
        null,
        '推荐',
        _t('首页及文章页推荐文章标签'),
        _t('首页与文章详情页共用，推荐2个文字')
    );
    $form->addInput($homeRecommendedArticleTag);

    $defaultMarkdownTheme = new \Typecho\Widget\Helper\Form\Element\Select(
        'defaultMarkdownTheme',
        $markdownThemeMap,
        'juejin', _t('默认文章和独立页主题'), _t('默认使用掘金主题，非默认选项时优先级大于文章和独立页的默认值')
    );
    $form->addInput($defaultMarkdownTheme);

    // 文章翻页类型
    $paginationType = new \Typecho\Widget\Helper\Form\Element\Select(
        'paginationType',
        array(
            'infinite' => _t('无限滚动'),
            'button' => _t('按钮翻页'),
        ),
        'infinite', _t('文章翻页类型'), _t('默认使用无限滚动')
    );
    $form->addInput($paginationType);

    // 评论管理翻页类型
    $notificationPaginationType = new \Typecho\Widget\Helper\Form\Element\Select(
        'notificationPaginationType',
        array(
            'infinite' => _t('无限滚动'),
            'button' => _t('按钮翻页'),
        ),
        'infinite', _t('评论管理翻页类型'), _t('默认使用无限滚动；评论列表固定按钮翻页，不提供配置')
    );
    $form->addInput($notificationPaginationType);

    // 头像源
    $gravatarSource = new \Typecho\Widget\Helper\Form\Element\Select(
        'gravatarSource',
        array(
            '' => _t('默认（跟随系统或官方 secure.gravatar.com）'),
            'https://cravatar.cn/avatar/' => _t('Cravatar（国内推荐）'),
            'https://weavatar.com/avatar/' => _t('WeAvatar'),
            'https://cdn.sep.cc/avatar/' => _t('极客族镜像'),
            'https://gravatar.loli.net/avatar/' => _t('loli.net 镜像'),
            'https://gravatar.com/avatar/' => _t('Gravatar 官方'),
            'custom' => _t('自定义'),
        ),
        '', _t('Gravatar 头像源'), _t('替换全站头像前缀，无需修改 config.inc.php；若系统 config.inc.php 已定义 __TYPECHO_GRAVATAR_PREFIX__ 则以系统为准')
    );
    $form->addInput($gravatarSource);

    // 自定义头像源前缀
    $gravatarSourceCustom = new \Typecho\Widget\Helper\Form\Element\Text(
        'gravatarSourceCustom',
        null,
        '',
        _t('自定义头像源前缀'),
        _t('仅当上方选择「自定义」时生效，需以 /avatar/ 结尾（如 https://example.com/avatar/），留空则回退官方源')
    );
    $form->addInput($gravatarSourceCustom);

    // 底部联系地址
    $address = new \Typecho\Widget\Helper\Form\Element\Text(
        'address',
        null,
        '东之国中远离人里的边境之地',
        _t('底部联系地址'),
        _t('默认幻想乡')
    );
    $form->addInput($address);

    // 自定义文章版权声明
    $customCopyright = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'customCopyright',
        null,
        '',
        _t('自定义文章版权声明'),
        _t('默认空')
    );
    $form->addInput($customCopyright);

    // DocSearch
    $isOpenDocSearch = new \Typecho\Widget\Helper\Form\Element\Radio(
        'isOpenDocSearch',
        array(
            'off' => _t('关闭'),
            'on' => _t('开启'),
        ),
        'off', _t('是否开启DocSearch'), _t('默认关闭')
    );
    $form->addInput($isOpenDocSearch);

    $docSearchAppId = new \Typecho\Widget\Helper\Form\Element\Text(
        'docSearchAppId',
        null,
        '',
        _t('DocSearch AppId'),
        _t('默认为空')
    );
    $form->addInput($docSearchAppId);

    $docSearchApiKey = new \Typecho\Widget\Helper\Form\Element\Text(
        'docSearchApiKey',
        null,
        '',
        _t('DocSearch ApiKey'),
        _t('默认为空')
    );
    $form->addInput($docSearchApiKey);

    $docSearchIndexName = new \Typecho\Widget\Helper\Form\Element\Text(
        'docSearchIndexName',
        null,
        '',
        _t('DocSearch IndexName'),
        _t('默认为空')
    );
    $form->addInput($docSearchIndexName);

    // 鼠标拖尾
    $isOpenCursorTrail = new \Typecho\Widget\Helper\Form\Element\Radio(
        'isOpenCursorTrail',
        array(
            'off' => _t('关闭'),
            'on' => _t('开启'),
        ),
        'off', _t('是否开启鼠标拖尾'), _t('默认关闭；开启后仅在支持鼠标指针且未启用系统减少动效时生效')
    );
    $form->addInput($isOpenCursorTrail);

    // ============ SEO ============
    $siteSubtitle = new \Typecho\Widget\Helper\Form\Element\Text(
        'siteSubtitle',
        null,
        '',
        _t('站点副标题'),
        _t('仅用于首页标题，留空则首页标题只输出站点名')
    );
    $form->addInput($siteSubtitle);

    $seoShareImage = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoShareImage',
        null,
        '',
        _t('全站默认分享图'),
        _t('OG/Twitter/结构化数据在未配置文章缩略图时使用，需以 http(s):// 开头的绝对地址')
    );
    $form->addInput($seoShareImage);

    $seoShareImageWidth = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoShareImageWidth',
        null,
        '',
        _t('默认分享图宽度'),
        _t('像素正整数，例如 1200；留空则不输出图片尺寸')
    );
    $form->addInput($seoShareImageWidth);

    $seoShareImageHeight = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoShareImageHeight',
        null,
        '',
        _t('默认分享图高度'),
        _t('像素正整数，例如 630；留空则不输出图片尺寸')
    );
    $form->addInput($seoShareImageHeight);

    $seoLanguage = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoLanguage',
        null,
        'zh-CN',
        _t('页面语言'),
        _t('用于 html lang 与结构化数据 inLanguage，例如 zh-CN、en-US；留空或格式非法时回退 zh-CN')
    );
    $form->addInput($seoLanguage);

    $seoOrgName = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoOrgName',
        null,
        '',
        _t('站点/组织名称'),
        _t('用于结构化数据的作者或发布者身份，留空则使用站点名')
    );
    $form->addInput($seoOrgName);

    $seoOrgType = new \Typecho\Widget\Helper\Form\Element\Select(
        'seoOrgType',
        array(
            'organization' => _t('组织（Organization）'),
            'person' => _t('个人（Person）'),
        ),
        'organization', _t('站点身份类型'), _t('结构化数据 publisher 的身份类型')
    );
    $form->addInput($seoOrgType);

    $seoOrgLogo = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoOrgLogo',
        null,
        '',
        _t('站点/组织 Logo'),
        _t('需为与站点同源的绝对 http(s) 地址，留空则结构化数据不输出 logo')
    );
    $form->addInput($seoOrgLogo);

    $seoOrgLogoWidth = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoOrgLogoWidth',
        null,
        '',
        _t('Logo 宽度'),
        _t('像素正整数，留空则不输出图片尺寸')
    );
    $form->addInput($seoOrgLogoWidth);

    $seoOrgLogoHeight = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoOrgLogoHeight',
        null,
        '',
        _t('Logo 高度'),
        _t('像素正整数，留空则不输出图片尺寸')
    );
    $form->addInput($seoOrgLogoHeight);

    $seoOrgSameAs = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'seoOrgSameAs',
        null,
        '',
        _t('站点/组织官方主页'),
        _t('每行一个 http(s) 地址，用于结构化数据 sameAs；非法协议地址会被忽略')
    );
    $form->addInput($seoOrgSameAs);

    $seoAuthorName = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoAuthorName',
        null,
        '',
        _t('作者公开名称'),
        _t('留空使用文章作者昵称；填写后用于作者归档页与结构化数据')
    );
    $form->addInput($seoAuthorName);

    $seoAuthorUrl = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoAuthorUrl',
        null,
        '',
        _t('作者公开主页 URL'),
        _t('需为 http(s):// 开头的绝对地址，留空则使用作者归档页地址')
    );
    $form->addInput($seoAuthorUrl);

    $seoAuthorAvatar = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoAuthorAvatar',
        null,
        '',
        _t('作者头像 URL'),
        _t('需为 http(s):// 开头的绝对地址，留空则结构化数据不输出作者头像')
    );
    $form->addInput($seoAuthorAvatar);

    $seoAuthorBio = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'seoAuthorBio',
        null,
        '',
        _t('作者简介'),
        _t('用于结构化数据 Person.description')
    );
    $form->addInput($seoAuthorBio);

    $seoAuthorSameAs = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'seoAuthorSameAs',
        null,
        '',
        _t('作者社交主页'),
        _t('每行一个 http(s) 地址，用于结构化数据 sameAs；非法协议地址会被忽略')
    );
    $form->addInput($seoAuthorSameAs);

    $seoJsonLd = new \Typecho\Widget\Helper\Form\Element\Radio(
        'seoJsonLd',
        array(
            'off' => _t('关闭'),
            'on' => _t('开启'),
        ),
        'on', _t('输出 JSON-LD 结构化数据'), _t('默认开启，关闭后不再输出 WebSite/BlogPosting 等结构化数据')
    );
    $form->addInput($seoJsonLd);

    $seoVerifyBaidu = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoVerifyBaidu',
        null,
        '',
        _t('百度站长验证'),
        _t('仅填写验证码，留空不输出')
    );
    $form->addInput($seoVerifyBaidu);

    $seoVerifyGoogle = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoVerifyGoogle',
        null,
        '',
        _t('Google 站长验证'),
        _t('仅填写验证码，留空不输出')
    );
    $form->addInput($seoVerifyGoogle);

    $seoVerifyBing = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoVerifyBing',
        null,
        '',
        _t('Bing 站长验证'),
        _t('仅填写验证码，留空不输出')
    );
    $form->addInput($seoVerifyBing);

    $seoNoindex = new \Typecho\Widget\Helper\Form\Element\Checkbox(
        'robots',
        array(
            'home' => _t('首页'),
            'post' => _t('文章页'),
            'page' => _t('独立页'),
            'category' => _t('分类页'),
            'tag' => _t('标签页'),
            'search' => _t('搜索页'),
            'author' => _t('作者页'),
            'date' => _t('日期归档页'),
        ),
        array(),
        _t('noindex 页面'),
        _t('勾选后对应页面输出 noindex,follow，默认全部可索引（不勾选）')
    );
    $form->addInput($seoNoindex);

    $seoNoindexPages = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoNoindexPages',
        null,
        '',
        _t('不索引的独立页 slug'),
        _t('英文逗号分隔，命中的独立页（如通知页）输出 noindex,follow；留空则按页面类型规则处理')
    );
    $form->addInput($seoNoindexPages);

    $seoSitemapUrl = new \Typecho\Widget\Helper\Form\Element\Text(
        'seoSitemapUrl',
        null,
        '',
        _t('自定义 sitemap 地址'),
        _t('覆盖 robots.txt 中的 Sitemap 地址，留空则使用 AutoSitemap 自动发现的地址；两者都没有时不输出 Sitemap 行')
    );
    $form->addInput($seoSitemapUrl);

    $seoLlms = new \Typecho\Widget\Helper\Form\Element\Radio(
        'seoLlms',
        array(
            'off' => _t('关闭'),
            'on' => _t('开启'),
        ),
        'on',
        _t('输出 llms.txt'),
        _t('默认开启，在站点根目录生成 llms.txt（仅收录公开、无密码、可索引内容）；关闭时会移除自动生成的文件，不影响手工维护的文件')
    );
    $form->addInput($seoLlms);

    $seoFileRefreshInterval = new \Typecho\Widget\Helper\Form\Element\Select(
        'seoFileRefreshInterval',
        array(
            '3600' => _t('1 小时'),
            '21600' => _t('6 小时（推荐）'),
            '43200' => _t('12 小时'),
            '86400' => _t('24 小时'),
        ),
        '21600',
        _t('robots.txt / llms.txt 刷新间隔'),
        _t('文件过期后由下一次普通页面访问触发刷新；人工维护的文件不会被覆盖')
    );
    $form->addInput($seoFileRefreshInterval);

    // 分类化配置页静态资源（非输入项，仅负责输出 link/script 标签）
    $cssUrl = headEscape(themeVersionedResourceUrl('/admin/theme-config.css'));
    $jsUrl = headEscape(themeVersionedResourceUrl('/admin/theme-config.js'));

    $cssLink = new \Typecho\Widget\Helper\Layout(
        'link',
        [
            'rel' => 'stylesheet',
            'href' => $cssUrl,
            'class' => 'jj-theme-config-css'
        ]
    );
    $cssLink->setClose(true);
    $form->addItem($cssLink);

    // 强制输出成对标签，避免自闭合 script 被浏览器当作外链脚本处理失败
    $jsScript = new \Typecho\Widget\Helper\Layout(
        'script',
        [
            'src' => $jsUrl,
            'defer' => 'defer',
            'class' => 'jj-theme-config-js'
        ]
    );
    $jsScript->setClose(false);
    $jsScript->html('');
    $form->addItem($jsScript);
}

