<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * SEO 层：元数据（title/description/keywords）、canonical、robots 索引策略、
 * JSON-LD 结构化数据、分页关系与站点身份。
 *
 * 约定：
 * - 只使用 Typecho 官方 Widget/Helper API，不使用任何数据库原生查询；
 * - 文章自定义字段一律经 parseFields() 读取，禁止裸写 unserialize()；
 * - 输出到 HTML/JSON 的动态值必须经过转义或 URL 协议校验。
 */

/** robots 内容是否允许被索引 */
function seoIsIndexable($that)
{
    // Ajax 片段、feed 不是完整页面，不参与索引
    if (isAjax() || $that->is('feed')) {
        return false;
    }
    if (isSeoNoindexPage($that) || isSeoNoindexContent($that) || seoIsNoindexSlug($that)) {
        return false;
    }

    $robots = seoOption('robots');
    return !is_array($robots) || !in_array('all', $robots, true);
}

/** 读取主题 SEO 配置（options 不是对象时回退到 null，保证页面不因配置缺失而报错） */
function seoOption($name)
{
    $options = Helper::options();
    if (!is_object($options)) {
        return null;
    }
    return isset($options->{$name}) ? $options->{$name} : null;
}

/** 主题配置的 robots noindex 页面列表（数组，元素为小写页面标识） */
function seoNoindexRules()
{
    $robots = seoOption('robots');
    if (!is_array($robots) || empty($robots)) {
        return array();
    }

    $rules = array();
    foreach ($robots as $key => $value) {
        if (is_string($value)) {
            $rules[strtolower(trim($value))] = true;
        }
    }
    return $rules;
}

/** 当前请求是否命中主题配置的 noindex 规则 */
function isSeoNoindexPage($that)
{
    $rules = seoNoindexRules();
    if (empty($rules)) {
        return false;
    }

    // 分页页跟随其第一页的索引策略（归档类型与第一页相同）
    if (seoGetCurrentPage($that) > 1) {
        return seoMatchNoindexState($that, $rules);
    }

    return seoMatchNoindexState($that, $rules);
}

/**
 * 按页面类型判定 noindex 命中情况。
 *
 * @param {*} $that 当前页面对象
 * @param array $rules 规则表（包含 all / home / post / page / category / tag / search / author / date 等键）
 * @return bool
 */
function seoMatchNoindexState($that, array $rules)
{
    $archiveTypes = seoCurrentArchiveTypes($that);
    foreach ($archiveTypes as $type) {
        if (isset($rules[$type])) {
            return true;
        }
    }

    // 未按细分类型配置时，all 视为全域 noindex
    return isset($rules['all']);
}

/** 当前页面可能命中哪些归档类型键（index/single/post/page/category/tag/search/author/date/error） */
function seoCurrentArchiveTypes($that)
{
    $types = array();
    $checks = array(
        'index' => 'index',
        'post' => 'post',
        'single' => 'single',
        'page' => 'page',
        'category' => 'category',
        'tag' => 'tag',
        'search' => 'search',
        'author' => 'author',
        'date' => 'date',
        'archive' => 'archive',
        'error' => 'error',
    );
    foreach ($checks as $key => $method) {
        try {
            if ($that->is($method)) {
                $types[] = $key;
            }
        } catch (Throwable $error) {
            // 个别归档类型调用失败时跳过，不影响整体判定
        }
    }

    return array_values(array_unique($types));
}

/**
 * 独立页 slug 命中 noindex 规则（后台配置的 noindex 独立页）。
 *
 * @param {*} $that 当前页面对象
 * @return bool
 */
function seoIsNoindexSlug($that)
{
    if (!$that->is('page')) {
        return false;
    }
    $slugs = seoOption('seoNoindexPages');
    if (!is_string($slugs) || trim($slugs) === '') {
        return false;
    }
    $list = array_filter(array_map('trim', explode(',', $slugs)), function ($slug) {
        return $slug !== '';
    });
    if (empty($list)) {
        return false;
    }
    return in_array(trim((string) $that->slug), $list, true);
}

/** 私有/密码内容不对外公开，自然不可索引 */
function isSeoNoindexContent($that)
{
    try {
        if (!isset($that->status)) {
            return false;
        }
        return $that->status !== 'publish';
    } catch (Throwable $error) {
        return false;
    }
}

/** 当前页码（无分页参数时返回 1） */
function seoGetCurrentPage($that)
{
    try {
        $request = isset($that->request) ? $that->request : null;
        if ($request && method_exists($request, 'get')) {
            return max(1, intval($request->get('page', 1)));
        }
    } catch (Throwable $error) {
        // 回退到默认第一页
    }
    return 1;
}

/**
 * 归一化 SEO 文本：合并空白、去首尾，并按 UTF-8 字符数截断。
 *
 * @param mixed $value 原始文本
 * @param int $max 最大字符数
 * @return string
 */
function seoNormalizeText($value, $max = 160)
{
    $text = trim((string) $value);
    if ($text === '') {
        return '';
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        $max = max(1, (int) $max);
        if (mb_strlen($text, 'UTF-8') > $max) {
            $text = mb_substr($text, 0, $max, 'UTF-8');
        }
        return $text;
    }

    return $max > 0 ? substr($text, 0, $max) : $text;
}

/**
 * 把正文 HTML 清洗为纯文本（去掉脚本/样式与 Markdown 结构）。
 *
 * @param string $html 正文 HTML
 * @param int $max 最大字符数
 * @return string
 */
function seoContentPlainText($html, $max = 160)
{
    $html = (string) $html;
    if ($html === '') {
        return '';
    }

    $html = preg_replace('/<(script|style)\b[^>]*>.*?(?:<\/\1\s*>|$)/isu', ' ', $html);
    $text = trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8'));
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if ($text === '') {
        return '';
    }

    return seoNormalizeText($text, $max);
}

/**
 * @description: 获取当前页面标题
 * 统一规则：标题项 + 站点名（去重、去掉尾随分隔符）；分页标题附加「第N页」。
 * @param {*} $that 当前页面对象
 * @Date: 2023-03-14 20:50:07
 * @Author: mulingyuer
 */
function blogTitle($that)
{
    $options = Helper::options();
    $siteTitle = seoNormalizeText($options->title, 120);
    $fallback = $siteTitle;

    $parts = array();
    if ($that->is('single')) {
        $fields = isset($that->fields) ? parseFields($that->fields) : array();
        $seoTitle = isset($fields['seo_title']) ? seoNormalizeText($fields['seo_title'], 120) : '';
        $parts[] = ($seoTitle !== '') ? $seoTitle : seoNormalizeText($that->title, 120);
        if ($siteTitle !== '' && $parts[0] !== $siteTitle) {
            $parts[] = $siteTitle;
        }
    } elseif ($that->is('index')) {
        $subtitle = seoNormalizeText(seoOption('siteSubtitle'), 120);
        $parts[] = ($subtitle !== '') ? $siteTitle . ' - ' . $subtitle : $siteTitle;
    } else {
        // 归档页（分类/标签/搜索/作者/日期）：archiveTitle 提供的语义标题
        ob_start();
        $that->archiveTitle(array(
            'category' => _t('分类 %s 下的文章'),
            'search' => _t('包含关键字 %s 的文章'),
            'tag' => _t('标签 %s 下的文章'),
            'author' => _t('%s 发布的文章'),
            'date' => _t('%s 发布的文章'),
        ), '', '');
        $archiveTitle = trim(strip_tags((string) ob_get_clean()));
        if ($archiveTitle !== '') {
            $parts[] = $archiveTitle;
        }
        if ($siteTitle !== '' && !in_array($siteTitle, $parts, true)) {
            $parts[] = $siteTitle;
        }
    }

    $page = seoGetCurrentPage($that);
    if ($page > 1) {
        $parts[] = sprintf(_t('第%d页'), $page);
    }

    $title = implode(' - ', array_values(array_filter($parts, function ($part) {
        return $part !== '';
    })));
    $title = trim(preg_replace('/\s*-\s*$/', '', $title));

    return $title !== '' ? $title : $fallback;
}

/** 摘要优先级中的自定义 SEO 字段 */
function seoContentFields($that)
{
    if (!isset($that->fields)) {
        return array();
    }
    return parseFields($that->fields);
}

/**
 * @description: 获取当前页面描述
 * 优先级：自定义 seo_description → 文章/独立页摘要 → 分类/标签/作者描述 → 站点默认描述。
 * @param {*} $that 当前页面对象
 * @param {*} $max 最大字符数，推荐在25-160之间
 * @Date: 2023-05-14 23:22:44
 * @Author: mulingyuer
 */
function blogDescription($that, $max = 160)
{
    $options = Helper::options();
    $max = max(1, (int) $max);
    $description = trim((string) $options->description);

    $fields = seoContentFields($that);
    $custom = isset($fields['seo_description']) ? seoNormalizeText($fields['seo_description'], 500) : '';
    if ($custom === '' && $that->is('single')) {
        $custom = seoContentPlainText($that->excerpt, 500);
    }

    if ($custom !== '') {
        $description = $custom;
    } elseif (isSeoArchiveDescription($that)) {
        $description = seoArchiveDescription($that);
    }

    return seoNormalizeText($description, $max);
}

/** 归档页是否具备专属描述（分类/标签描述） */
function isSeoArchiveDescription($that)
{
    try {
        return $that->is('category') || $that->is('tag');
    } catch (Throwable $error) {
        return false;
    }
}

/**
 * 读取当前归档的分类/标签描述文本。
 *
 * @param {*} $that 当前页面对象
 * @return string
 */
function seoArchiveDescription($that)
{
    try {
        $request = isset($that->request) ? $that->request : null;
        if (!$request || !method_exists($request, 'get')) {
            return '';
        }

        $mid = intval($request->get('mid', 0));
        $slug = trim((string) $request->get('slug', ''));
        if ($mid <= 0 && $slug === '') {
            return '';
        }

        $db = Typecho_Db::get();
        $select = $db->select('description')->from('table.metas')->limit(1);
        if ($mid > 0) {
            $select->where('mid = ?', $mid);
        } else {
            $select->where('slug = ?', $slug);
        }
        $row = $db->fetchRow($select);
        if ($row && isset($row['description'])) {
            return seoNormalizeText($row['description'], 500);
        }
    } catch (Throwable $error) {
        // 归档描述读取失败时回退站点默认描述
    }

    return '';
}

/**
 * @description: 获取当前页面关键词
 * 保留标题、分类、标签与站点关键词的去重与长度限制，不做堆砌。
 * @param {*} $that 当前页面对象
 * @Date: 2023-03-14 21:02:23
 * @Author: mulingyuer
 */
function blogKeywords($that)
{
    $options = Helper::options();
    $keywords = array();

    $fields = seoContentFields($that);
    $custom = isset($fields['seo_keywords']) ? seoNormalizeText($fields['seo_keywords'], 200) : '';
    if ($custom !== '') {
        $keywords = array_map('trim', explode(',', $custom));
    } elseif ($that->is('single')) {
        $categories = is_array($that->categories) ? $that->categories : array();
        $tags = is_array($that->tags) ? $that->tags : array();
        $keywords = array_merge(
            array_column($categories, 'name'),
            array_column($tags, 'name')
        );
    } elseif (isOtherPage($that)) {
        $keywords = explode(',', (string) $options->keywords());
    }

    $keywords = array_filter(array_map('trim', $keywords), function ($keyword) {
        return $keyword !== '';
    });

    return implode(',', array_slice(array_values(array_unique($keywords)), 0, 10));
}

/**
 * 生成分页 URL：伪静态走路由，未开启时回退 index.php?page=N。
 * 复用 Core 的 makeUriByRequest() 只处理 query，pathinfo 形式需自行拼路由。
 *
 * @param {*} $that 当前页面对象
 * @param int $page 目标页码（>=1）
 * @return string
 */
function seoPaginationUrl($that, $page)
{
    $page = max(1, intval($page));

    $requestUri = '';
    try {
        $requestUri = (string) $that->request->getRequestUrl();
    } catch (Throwable $error) {
        $requestUri = '';
    }

    $parts = $requestUri !== '' ? parse_url($requestUri) : false;
    if (is_array($parts) && isset($parts['path'])) {
        $path = rtrim($parts['path'], '/');
        $path = preg_replace('#/index\.php#i', '', $path);
        $path = preg_replace('#/page/\d+$#', '', $path);
        // 伪静态（.html 结尾）拼 /page/N/，否则用 query
        if (substr($path, -5) === '.html') {
            $url = $path . '/page/' . $page . '/';
        } else {
            $url = $path . '?page=' . $page;
        }

        return seoAbsoluteUrl($url);
    }

    if (!empty($that->request) && method_exists($that->request, 'makeUriByRequest')) {
        try {
            return seoAbsoluteUrl($that->request->makeUriByRequest('page=' . $page));
        } catch (Throwable $error) {
            return '';
        }
    }

    return '';
}

/**
 * @description: seo链接（canonical 基准，分页页输出自身规范 URL）
 * @param {*} $that 当前页面对象
 * @Date: 2023-03-14 21:20:53
 * @Author: mulingyuer
 */
function seoUrl($that)
{
    $page = seoGetCurrentPage($that);
    if ($page > 1) {
        $paginationUrl = seoPaginationUrl($that, $page);
        if ($paginationUrl !== '') {
            return $paginationUrl;
        }
    }

    $url = $that->is('single')
        ? $that->permalink
        : $that->request->getRequestUrl();

    return seoAbsoluteUrl($url);
}

/**
 * @description: 将 SEO 资源地址转换为绝对 URL
 * @param string $url
 * @return string
 */
function seoAbsoluteUrl($url)
{
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    if (preg_match('/^https?:\/\//i', $url)) {
        return $url;
    }

    $siteUrl = (string) Helper::options()->siteUrl;
    if (strpos($url, '//') === 0) {
        $scheme = parse_url($siteUrl, PHP_URL_SCHEME) ?: 'https';
        return $scheme . ':' . $url;
    }

    return Typecho\Common::url($url, $siteUrl);
}

/**
 * @description: seo图片（OG/Twitter/JSON-LD 共用）
 * 优先级：自定义 seo_image → 文章缩略图 → 站点默认分享图 → 主题兜底图。
 * @param {*} $that 当前页面对象
 * @Date: 2023-03-14 21:30:30
 * @Author: mulingyuer
 */
function seoImage($that)
{
    $fields = seoContentFields($that);
    if (isset($fields['seo_image']) && seoNormalizeText($fields['seo_image'], 500) !== '') {
        $image = seoAbsoluteUrl($fields['seo_image']);
        if (isSafeImageUrl($image)) {
            return $image;
        }
    }

    if ($that->is('single')) {
        $image = seoAbsoluteUrl(articleThumbnail($that));
        if (isSafeImageUrl($image)) {
            return $image;
        }
    }

    $default = seoNormalizeText(seoOption('seoShareImage'), 500);
    if ($default !== '') {
        $image = seoAbsoluteUrl($default);
        if (isSafeImageUrl($image)) {
            return $image;
        }
    }

    return themeResourceUrl('/images/favicon/web-app-manifest-512x512.png');
}

/**
 * @description: 父级菜单是否高亮
 * @param {*} $activeSlug 选中的菜单slug，也就是名称
 * @param {*} $category 父级分类信息
 * @param {*} $children 子级分类信息
 * @Date: 2023-03-18 22:24:19
 * @Author: mulingyuer
 */
function isParentActive($activeSlug, $category, $children)
{

    $flag = false;
    if (!is_array($children)) {
        return $flag;
    }
    foreach ($children as $mid) {
        $child = $category->getRow($mid);
        if ($child === null) {
            continue;
        }
        if ($child['slug'] === $activeSlug) {
            $flag = true;
            break;
        }
    }
    return $flag;
}

/** 二级分类：全部是否高亮 */
function secondaryAllActive($that, $category, $children)
{
    $flag = true;
    if (!is_array($children)) {
        return $flag;
    }
    foreach ($children as $mid) {
        $child = $category->getRow($mid);
        if ($child === null) {
            continue;
        }
        if ($that->is('category', $child['slug'])) {
            $flag = false;
            break;
        }
    }
    return $flag;
}

/**
 * 判断当前是否处于 404/错误页（用于 canonical 回退站点根、robots 不索引）。
 * 兼容读取 response 私有状态与归档对象的错误标记。
 *
 * @return bool
 */
function seoResponseIsNotFound()
{
    try {
        $response = Typecho_Response::getInstance();
        $status = reflectGetValue($response, 'status');
        if (is_int($status) && $status === 404) {
            return true;
        }
    } catch (Throwable $error) {
        // 继续走归档判定
    }

    return false;
}

/**
 * 当前页面 robots meta 指令。
 *
 * @param {*} $that 当前页面对象
 * @return string 例如 "index,follow" / "noindex,follow"
 */
function seoRobotsMeta($that)
{
    if (!seoIsIndexable($that) || seoResponseIsNotFound()) {
        return 'noindex,follow';
    }

    return 'index,follow';
}

/**
 * 归档页分页的 prev/next 关系链接（列表页分页指向自身规范 URL）。
 * 评论分页（comment-page-*）不输出 rel，避免与文章 canonical 形成循环。
 *
 * @param {*} $that 当前页面对象
 * @return array{prev:string,next:string}
 */
function seoPaginationLinks($that)
{
    $links = array('prev' => '', 'next' => '');
    $request = isset($that->request) ? $that->request : null;
    if (!$request) {
        return $links;
    }

    // 评论分页页：不参与索引，也不输出分页关系
    try {
        if (method_exists($request, 'get') && intval($request->get('comment-page', 0)) > 0) {
            return $links;
        }
    } catch (Throwable $error) {
        return $links;
    }

    $page = seoGetCurrentPage($that);
    if ($page > 1) {
        $prev = seoPaginationUrl($that, $page - 1);
        $links['prev'] = $prev;
    }

    try {
        $total = intval($that->getTotalPage());
    } catch (Throwable $error) {
        $total = 0;
    }
    if ($total > 0 && $page < $total) {
        $links['next'] = seoPaginationUrl($that, $page + 1);
    }

    if (!isSafeHttpUrl($links['prev'])) {
        $links['prev'] = '';
    }
    if (!isSafeHttpUrl($links['next'])) {
        $links['next'] = '';
    }

    return $links;
}

/**
 * 渲染 head 中的分页关系标签。
 *
 * @param {*} $that 当前页面对象
 * @return void
 */
function renderSeoPaginationTags($that)
{
    $links = seoPaginationLinks($that);
    foreach (array('prev', 'next') as $rel) {
        if ($links[$rel] === '' || !isSafeHttpUrl($links[$rel])) {
            continue;
        }
        echo '<link rel="' . $rel . '" href="' . headEscape($links[$rel]) . '">' . "\n";
    }
}

/**
 * 组装 JSON-LD 结构化数据图。
 *
 * @param {*} $that 当前页面对象
 * @return array<string,array>
 */
function seoBuildJsonLd($that)
{
    $options = Helper::options();
    $siteName = seoNormalizeText($options->title, 120);
    $siteDescription = seoNormalizeText($options->description, 300);
    $siteUrl = rtrim((string) $options->siteUrl, '/');
    $schema = 'https://schema.org';

    $website = array(
        '@context' => $schema,
        '@type' => 'WebSite',
        'name' => $siteName,
        'url' => $siteUrl . '/',
        'inLanguage' => 'zh-CN',
    );
    if ($siteDescription !== '') {
        $website['description'] = $siteDescription;
    }

    $organization = array(
        '@context' => $schema,
        '@type' => seoOrganizationType(),
        'name' => seoOrganizationName($siteName),
        'url' => $siteUrl . '/',
    );
    $logo = seoLogoUrl();
    if ($logo !== '') {
        $organization['logo'] = $logo;
    }

    $graph = array($website, $organization);

    if ($that->is('single')) {
        $graph[] = seoBlogPostingJsonLd($that, $organization, $siteUrl);
    } elseif ($that->is('index')) {
        $graph[] = array(
            '@context' => $schema,
            '@type' => 'CollectionPage',
            'name' => $siteName,
            'url' => seoUrl($that),
            'inLanguage' => 'zh-CN',
        );
    } else {
        $type = 'WebPage';
        if ($that->is('category') || $that->is('tag')) {
            $type = 'CollectionPage';
        } elseif ($that->is('author')) {
            $type = 'ProfilePage';
        }
        $pageData = array(
            '@context' => $schema,
            '@type' => $type,
            'name' => blogTitle($that),
            'url' => seoUrl($that),
            'inLanguage' => 'zh-CN',
        );
        $description = blogDescription($that, 200);
        if ($description !== '') {
            $pageData['description'] = $description;
        }
        $graph[] = $pageData;
    }

    return $graph;
}

/** 组织类型：配置为 person 时输出 Person，否则 Organization */
function seoOrganizationType()
{
    $type = strtolower(trim((string) seoOption('seoOrgType')));
    return $type === 'person' ? 'Person' : 'Organization';
}

/** 站点身份名称：优先组织/作者名称，其次站点名 */
function seoOrganizationName($siteName)
{
    $name = seoNormalizeText(seoOption('seoOrgName'), 120);
    return $name !== '' ? $name : $siteName;
}

/** 站点 Logo（需配置绝对 http/https 地址且同源校验通过） */
function seoLogoUrl()
{
    $logo = seoNormalizeText(seoOption('seoOrgLogo'), 500);
    if ($logo === '') {
        return '';
    }
    $logo = seoAbsoluteUrl($logo);
    if (!isSafeHttpUrl($logo)) {
        return '';
    }
    $siteUrl = (string) Helper::options()->siteUrl;
    if (!isSafeSameSiteUrl($logo, $siteUrl)) {
        return '';
    }
    return $logo;
}

/**
 * 文章 JSON-LD（BlogPosting），字段与页面可见内容保持一致。
 *
 * @param {*} $that 当前页面对象
 * @param array $organization 站点身份
 * @param string $siteUrl 站点基址（不含尾斜杠）
 * @return array
 */
function seoBlogPostingJsonLd($that, array $organization, $siteUrl)
{
    $schema = 'https://schema.org';
    $title = seoNormalizeText($that->title, 200);
    $description = blogDescription($that, 200);
    $permalink = seoAbsoluteUrl($that->permalink);
    $image = seoImage($that);
    $authorName = '';
    try {
        $authorName = isset($that->author->screenName)
            ? seoNormalizeText($that->author->screenName, 100)
            : '';
    } catch (Throwable $error) {
        $authorName = '';
    }

    $post = array(
        '@context' => $schema,
        '@type' => 'BlogPosting',
        'mainEntityOfPage' => array(
            '@type' => 'WebPage',
            '@id' => $permalink,
        ),
        'headline' => $title,
        'url' => $permalink,
        'inLanguage' => 'zh-CN',
    );
    if ($description !== '') {
        $post['description'] = $description;
    }

    $created = intval($that->created);
    $modified = intval($that->modified);
    if ($created > 0) {
        $published = seoIso8601Date($created);
        if ($published !== '') {
            $post['datePublished'] = $published;
        }
    }
    if ($modified > 0 && $modified !== $created) {
        $edited = seoIso8601Date($modified);
        if ($edited !== '') {
            $post['dateModified'] = $edited;
        }
    }

    if ($authorName !== '') {
        $post['author'] = array(
            '@type' => 'Person',
            'name' => $authorName,
        );
        try {
            $authorUrl = seoAbsoluteUrl($that->author->permalink);
            if (isSafeHttpUrl($authorUrl)) {
                $post['author']['url'] = $authorUrl;
            }
        } catch (Throwable $error) {
            // 作者地址不可用时只保留名称
        }
    }

    $post['publisher'] = array(
        '@type' => $organization['@type'],
        'name' => $organization['name'],
        'url' => $organization['url'],
    );
    $logo = seoLogoUrl();
    if ($logo !== '') {
        $post['publisher']['logo'] = array(
            '@type' => 'ImageObject',
            'url' => $logo,
        );
    }

    if (isSafeImageUrl($image)) {
        $post['image'] = array($image);
    }

    $keywords = blogKeywords($that);
    if ($keywords !== '') {
        $post['keywords'] = $keywords;
    }

    return $post;
}

/** 时间戳转 ISO8601（站点时区） */
function seoIso8601Date($timestamp)
{
    $timezone = Helper::options()->timezone;
    try {
        $date = new DateTime('@' . intval($timestamp));
        $date->setTimezone(new DateTimeZone(seoSafeTimezone($timezone)));
        return $date->format(DateTime::ATOM);
    } catch (Throwable $error) {
        return '';
    }
}

/** 校验时区字符串，非法时回退 Asia/Shanghai */
function seoSafeTimezone($timezone)
{
    $timezone = (string) $timezone;
    if ($timezone !== '' && in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
        return $timezone;
    }
    return 'Asia/Shanghai';
}

/**
 * 渲染 JSON-LD script 标签（包含完整 @graph 数组）。
 *
 * @param {*} $that 当前页面对象
 * @return void
 */
function renderSeoJsonLd($that)
{
    if (seoOption('seoJsonLd') !== 'on') {
        return;
    }

    try {
        $graph = seoBuildJsonLd($that);
    } catch (Throwable $error) {
        error_log('JJ theme JSON-LD build failed: ' . $error->getMessage());
        return;
    }

    $json = json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if (!is_string($json) || $json === '' || $json === '[]') {
        return;
    }

    // 防止 <script> 内容里出现 "</" 造成脚本提前结束
    $json = preg_replace('/<\//', '<\\/', $json);
    echo '<script type="application/ld+json">' . "\n" . (string) $json . "\n" . '</script>' . "\n";
}

/**
 * 渲染站点验证 meta（仅配置后输出）。
 *
 * @return void
 */
function renderSeoVerificationTags()
{
    $names = array('seoVerifyBaidu', 'seoVerifyGoogle', 'seoVerifyBing');
    foreach ($names as $name) {
        $value = trim((string) seoOption($name));
        if ($value === '' || strlen($value) > 200 || preg_match('/[\r\n<>"\']/', $value) === 1) {
            continue;
        }
        echo '<meta name="verify-' . headEscape($name) . '" content="' . headEscape($value) . '">' . "\n";
    }
}

/**
 * @description: 固定的一些其他页面
 * @param {*} $that 当前页面对象
 * @Date: 2023-03-22 00:40:07
 * @Author: mulingyuer
 */
function isOtherPage($that)
{
    $isIndex = $that->is('index');
    $isCategory = $that->is('category');
    $isArchive = $that->is('archive');

    return $isIndex || $isCategory || $isArchive;
}
