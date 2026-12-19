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

/** 读取主题 SEO 配置（options 不是对象时回退到 null，保证页面不因配置缺失而报错） */
function seoOption($name)
{
    $options = Helper::options();
    if (!is_object($options)) {
        return null;
    }
    return isset($options->{$name}) ? $options->{$name} : null;
}

/** robots 内容是否允许被索引 */
function seoIsIndexable($that)
{
    // Ajax 片段、feed、404 不是完整可索引页面
    if (isAjax() || $that->is('feed') || seoResponseIsNotFound()) {
        return false;
    }

    // 内容级 seo_noindex 优先于页面类型规则，只接受 index / noindex
    $contentRule = seoContentIndexOverride($that);
    if ($contentRule === 'noindex') {
        return false;
    }
    if ($contentRule === 'index') {
        return true;
    }

    // 低价值页面默认不索引
    if ($that->is('search') || seoIsNotificationPage($that)) {
        return false;
    }
    if (isSeoNoindexPage($that) || isSeoNoindexContent($that) || seoIsNoindexSlug($that)) {
        return false;
    }
    if (seoIsArchiveEmpty($that)) {
        return false;
    }

    $robots = seoOption('robots');
    return !is_array($robots) || !in_array('all', $robots, true);
}

/** 内容级 seo_noindex 覆盖值：'index' / 'noindex' / ''（未配置或非法值） */
function seoContentIndexOverride($that)
{
    $fields = seoContentFields($that);
    if (!isset($fields['seo_noindex']) || !is_string($fields['seo_noindex'])) {
        return '';
    }
    $value = strtolower(trim($fields['seo_noindex']));
    return in_array($value, array('index', 'noindex'), true) ? $value : '';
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
    // 兼容后台现有 home 选项，同时允许后续统一使用 index
    $archiveTypes = seoCurrentArchiveTypes($that);
    foreach ($archiveTypes as $type) {
        if ($type === 'index') {
            if (isset($rules['home']) || isset($rules['index'])) {
                return true;
            }
            continue;
        }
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

/** 后台配置的 noindex 独立页 slug 列表 */
function seoNoindexSlugList()
{
    $slugs = seoOption('seoNoindexPages');
    if (!is_string($slugs) || trim($slugs) === '') {
        return array();
    }
    return array_values(array_filter(array_map('trim', explode(',', $slugs)), function ($slug) {
        return $slug !== '';
    }));
}

/** 独立页 slug 是否命中 noindex 列表 */
function seoIsNoindexSlugValue($slug)
{
    $slug = trim((string) $slug);
    if ($slug === '') {
        return false;
    }
    return in_array($slug, seoNoindexSlugList(), true);
}

/** 独立页 slug 命中 noindex 规则（后台配置的 noindex 独立页） */
function seoIsNoindexSlug($that)
{
    if (!$that->is('page')) {
        return false;
    }
    return seoIsNoindexSlugValue(isset($that->slug) ? $that->slug : '');
}

/**
 * 通知类独立页判定（基于类型/slug/template，供当前请求与文件生成共用）。
 *
 * @param mixed $type 内容类型 post/page
 * @param mixed $slug 内容 slug
 * @param mixed $template 模板文件名
 * @return bool
 */
function seoIsNotificationTemplate($type, $slug, $template)
{
    if (strtolower(trim((string) $type)) !== 'page') {
        return false;
    }
    $template = strtolower(trim((string) $template));
    $slug = strtolower(trim((string) $slug));
    return $template === 'notification.php' || $slug === 'notification';
}

/** 通知类页面默认不索引 */
function seoIsNotificationPage($that)
{
    try {
        if (!$that->is('page')) {
            return false;
        }
        return seoIsNotificationTemplate(
            'page',
            isset($that->slug) ? $that->slug : '',
            isset($that->template) ? $that->template : ''
        );
    } catch (Throwable $error) {
        return false;
    }
}

/**
 * 内容类型规则是否 noindex（robots 页面类型规则、通知页、noindex 独立页 slug）。
 * 内容级 seo_noindex 覆盖由调用方先行判断；草稿/密码/未来时间由 seoIsPublicContentRow 负责。
 *
 * @param mixed $type 内容类型 post/page
 * @param mixed $slug 内容 slug
 * @param mixed $template 模板文件名
 * @return bool
 */
function seoContentTypeIsNoindex($type, $slug, $template)
{
    $type = strtolower(trim((string) $type));
    if ($type !== 'post' && $type !== 'page') {
        return false;
    }
    if (seoIsNotificationTemplate($type, $slug, $template)) {
        return true;
    }
    if ($type === 'page' && seoIsNoindexSlugValue($slug)) {
        return true;
    }

    $rules = seoNoindexRules();
    if (empty($rules)) {
        return false;
    }
    return isset($rules[$type]) || isset($rules['single']) || isset($rules['all']);
}

/**
 * 内容行是否公开可收录：类型合规、已发布、无密码、非未来时间。
 * 供 llms.txt 文件生成时校验查询行与 Widget 元数据。
 *
 * @param array $row 内容行（至少包含 type/status/password/created）
 * @param int $cutoff 当前时间戳（含等号视为未来内容）
 * @return bool
 */
function seoIsPublicContentRow(array $row, $cutoff)
{
    $type = isset($row['type']) ? (string) $row['type'] : '';
    if ($type !== 'post' && $type !== 'page') {
        return false;
    }
    $status = isset($row['status']) ? (string) $row['status'] : '';
    if ($status !== 'publish') {
        return false;
    }
    $password = isset($row['password']) ? trim((string) $row['password']) : '';
    if ($password !== '') {
        return false;
    }
    $created = isset($row['created']) ? (int) $row['created'] : 0;
    if ($created <= 0 || $created >= (int) $cutoff) {
        return false;
    }
    return true;
}

/** 私有/密码内容不对外公开，自然不可索引 */
function isSeoNoindexContent($that)
{
    try {
        if (isset($that->status) && $that->status !== 'publish') {
            return true;
        }
        if (isset($that->password) && trim((string) $that->password) !== '') {
            return true;
        }
    } catch (Throwable $error) {
        return false;
    }
    return false;
}

/** 空结果归档页不索引 */
function seoIsArchiveEmpty($that)
{
    try {
        if ($that->is('single') || $that->is('index')) {
            return false;
        }
        if (!$that->is('archive')) {
            return false;
        }
        if (method_exists($that, 'getTotal')) {
            return intval($that->getTotal()) <= 0;
        }
    } catch (Throwable $error) {
        return false;
    }
    return false;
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
 * 把正文 HTML 清洗为纯文本（去掉脚本/样式、[hide] 私有内容与 Markdown 结构）。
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

    // [hide] 私密内容不进入摘要/描述/llms 等公开输出
    $html = preg_replace('/\[hide(?:at)?\].*?\[\/hide\]/is', ' ', (string) $html);
    $html = preg_replace('/<(script|style)\b[^>]*>.*?(?:<\/\1\s*>|$)/isu', ' ', (string) $html);
    $text = trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8'));
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    if ($text === '') {
        return '';
    }

    return seoNormalizeText($text, $max);
}

/**
 * @description: 获取当前页面标题
 * 统一规则：标题项 + 站点名（去重、去掉尾随分隔符）；分页标题附加「第N页」。
 * @param {*} $that 当前页面对象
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
        $archiveTitle = seoArchiveLabel($that, true);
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
    $title = trim((string) preg_replace('/\s*-\s*$/', '', $title));

    return $title !== '' ? $title : $fallback;
}

/**
 * 归档页语义标题（分类/标签/作者/日期/搜索）。
 *
 * @param {*} $that
 * @param bool $sentence 是否使用完整句式，false 时只返回主体名称
 * @return string
 */
function seoArchiveLabel($that, $sentence = false)
{
    try {
        ob_start();
        if ($sentence) {
            $that->archiveTitle(array(
                'category' => _t('分类 %s 下的文章'),
                'search' => _t('包含关键字 %s 的文章'),
                'tag' => _t('标签 %s 下的文章'),
                'author' => _t('%s 发布的文章'),
                'date' => _t('%s 发布的文章'),
            ), '', '');
        } else {
            $that->archiveTitle(array(
                'category' => '%s',
                'search' => '%s',
                'tag' => '%s',
                'author' => '%s',
                'date' => '%s',
            ), '', '');
        }
        return trim(strip_tags((string) ob_get_clean()));
    } catch (Throwable $error) {
        return '';
    }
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

/** 读取当前归档的分类/标签描述文本 */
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
        $keywords = explode(',', trim((string) $options->keywords));
    }

    $keywords = array_filter(array_map('trim', $keywords), function ($keyword) {
        return $keyword !== '';
    });

    return implode(',', array_slice(array_values(array_unique($keywords)), 0, 10));
}

/**
 * 生成分页 URL：伪静态走路由，未开启时回退 index.php?page=N。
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
 * 文章/独立页支持同站绝对 URL 的 seo_canonical 覆盖，跨站或非法值被忽略。
 */
function seoUrl($that)
{
    if ($that->is('single')) {
        $fields = seoContentFields($that);
        $canonical = isset($fields['seo_canonical']) ? trim((string) $fields['seo_canonical']) : '';
        if ($canonical !== '') {
            $siteUrl = (string) Helper::options()->siteUrl;
            if (isSafeHttpUrl($canonical) && isSafeSameSiteUrl($canonical, $siteUrl)) {
                return $canonical;
            }
        }
    }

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

    $default = seoDefaultShareImage();
    if ($default !== '') {
        return $default;
    }

    return themeResourceUrl('/images/favicon/web-app-manifest-512x512.png');
}

/** 站点默认分享图（已校验安全协议） */
function seoDefaultShareImage()
{
    $default = seoNormalizeText(seoOption('seoShareImage'), 500);
    if ($default === '') {
        return '';
    }
    $image = seoAbsoluteUrl($default);
    return isSafeImageUrl($image) ? $image : '';
}

/** 读取配置的图片尺寸（正整数，未配置或非法返回 0） */
function seoImageDimension($option)
{
    $value = intval(seoOption($option));
    return ($value > 0 && $value <= 20000) ? $value : 0;
}

/**
 * @description: 父级菜单是否高亮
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

    try {
        $archive = Typecho_Widget::widget('Widget_Archive');
        if (is_object($archive) && $archive->is('error')) {
            return true;
        }
    } catch (Throwable $error) {
        // 忽略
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

/** 渲染 head 中的分页关系标签 */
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

/** 站点内容语言（主题配置缺失或非法时回退 zh-CN） */
function seoLanguage()
{
    $language = trim((string) seoOption('seoLanguage'));
    if ($language !== '' && preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $language) === 1) {
        return $language;
    }
    return 'zh-CN';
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

/** 读取多行/逗号分隔的 sameAs 地址，只保留安全 http(s) URL */
function seoSameAsList($value)
{
    if (!is_string($value) || trim($value) === '') {
        return array();
    }
    $parts = preg_split('/[\r\n,]+/', $value);
    $urls = array();
    foreach (is_array($parts) ? $parts : array() as $part) {
        $url = trim((string) $part);
        if ($url !== '' && isSafeHttpUrl($url) && !in_array($url, $urls, true)) {
            $urls[] = $url;
        }
        if (count($urls) >= 20) {
            break;
        }
    }
    return $urls;
}

/** 作者公开资料配置（后台主题设置） */
function seoAuthorProfile()
{
    $profile = array(
        'name' => seoNormalizeText(seoOption('seoAuthorName'), 120),
        'url' => '',
        'avatar' => '',
        'bio' => seoNormalizeText(seoOption('seoAuthorBio'), 300),
        'sameAs' => seoSameAsList(seoOption('seoAuthorSameAs')),
    );
    $url = trim((string) seoOption('seoAuthorUrl'));
    if ($url !== '') {
        $absolute = seoAbsoluteUrl($url);
        if (isSafeHttpUrl($absolute)) {
            $profile['url'] = $absolute;
        }
    }
    $avatar = trim((string) seoOption('seoAuthorAvatar'));
    if ($avatar !== '') {
        $absolute = seoAbsoluteUrl($avatar);
        if (isSafeImageUrl($absolute)) {
            $profile['avatar'] = $absolute;
        }
    }
    return $profile;
}

/** 当前文章/页面的作者实体数据（与可见页面作者一致） */
function seoContentAuthor($that)
{
    $profile = seoAuthorProfile();
    $author = array(
        'name' => $profile['name'],
        'url' => $profile['url'],
        'avatar' => $profile['avatar'],
        'bio' => $profile['bio'],
        'sameAs' => $profile['sameAs'],
    );
    try {
        if (isset($that->author->screenName)) {
            $name = seoNormalizeText($that->author->screenName, 100);
            if ($name !== '') {
                $author['name'] = $name;
            }
        }
        $permalink = seoAbsoluteUrl($that->author->permalink);
        if (isSafeHttpUrl($permalink)) {
            $author['url'] = $permalink;
        }
    } catch (Throwable $error) {
        // 使用配置回退
    }
    return $author;
}

/** 作者实体 @id（有作者页 URL 时指向作者页，否则使用站点 Person 身份） */
function seoAuthorId(array $author, $siteUrl)
{
    $url = isset($author['url']) ? trim((string) $author['url']) : '';
    if ($url !== '' && isSafeHttpUrl($url)) {
        return $url . '#person';
    }
    return $siteUrl . '/#person';
}

/** 组装 JSON-LD 作者 Person 实体 */
function seoPersonEntity(array $author, $id)
{
    $entity = array(
        '@type' => 'Person',
        '@id' => $id,
        'name' => $author['name'] !== '' ? $author['name'] : Helper::options()->title,
    );
    if (!empty($author['url']) && isSafeHttpUrl($author['url'])) {
        $entity['url'] = $author['url'];
    }
    if (!empty($author['bio'])) {
        $entity['description'] = $author['bio'];
    }
    if (!empty($author['avatar']) && isSafeImageUrl($author['avatar'])) {
        $entity['image'] = array('@type' => 'ImageObject', 'url' => $author['avatar']);
    }
    if (!empty($author['sameAs'])) {
        $entity['sameAs'] = array_values($author['sameAs']);
    }
    return $entity;
}

/**
 * 组装 JSON-LD 结构化数据图（统一 @context + @graph）。
 * 需在文章列表渲染完成后调用，以便 ItemList 收集到首屏 SSR 条目。
 *
 * @param {*} $that 当前页面对象
 * @return array<string,mixed>
 */
function seoBuildJsonLd($that)
{
    $options = Helper::options();
    $siteName = seoNormalizeText($options->title, 120);
    $siteDescription = seoNormalizeText($options->description, 300);
    $siteUrl = rtrim((string) $options->siteUrl, '/');
    $pageUrl = seoUrl($that);
    $language = seoLanguage();
    $orgType = seoOrganizationType();
    $identityId = $siteUrl . '/#' . ($orgType === 'Person' ? 'person' : 'organization');
    $websiteId = $siteUrl . '/#website';
    $pageId = $pageUrl . '#webpage';

    $identity = array(
        '@type' => $orgType,
        '@id' => $identityId,
        'name' => seoOrganizationName($siteName),
        'url' => $siteUrl . '/',
    );
    $logo = seoLogoUrl();
    if ($logo !== '') {
        $logoImage = array('@type' => 'ImageObject', 'url' => $logo);
        $logoWidth = seoImageDimension('seoOrgLogoWidth');
        $logoHeight = seoImageDimension('seoOrgLogoHeight');
        if ($logoWidth > 0) {
            $logoImage['width'] = $logoWidth;
        }
        if ($logoHeight > 0) {
            $logoImage['height'] = $logoHeight;
        }
        $identity['logo'] = $logoImage;
    }
    $orgSameAs = seoSameAsList(seoOption('seoOrgSameAs'));
    if (!empty($orgSameAs)) {
        $identity['sameAs'] = $orgSameAs;
    }
    if ($orgType === 'Person') {
        $profile = seoAuthorProfile();
        if ($profile['bio'] !== '') {
            $identity['description'] = $profile['bio'];
        }
        if ($profile['avatar'] !== '') {
            $identity['image'] = array('@type' => 'ImageObject', 'url' => $profile['avatar']);
        }
    }

    $website = array(
        '@type' => 'WebSite',
        '@id' => $websiteId,
        'url' => $siteUrl . '/',
        'name' => $siteName,
        'inLanguage' => $language,
        'publisher' => array('@id' => $identityId),
    );
    if ($siteDescription !== '') {
        $website['description'] = $siteDescription;
    }
    // 站点搜索可用时声明 SearchAction，目标与 Typecho 搜索路由一致
    $searchIndex = rtrim((string) $options->index, '/');
    if ($searchIndex === '') {
        $searchIndex = $siteUrl;
    }
    $website['potentialAction'] = array(
        '@type' => 'SearchAction',
        'target' => array(
            '@type' => 'EntryPoint',
            'urlTemplate' => $searchIndex . '/search/{search_term_string}/',
        ),
        'query-input' => 'required name=search_term_string',
    );

    $graph = array($identity, $website);
    $isNotFound = seoResponseIsNotFound();
    $isPost = !$isNotFound && $that->is('post');
    $isPage = !$isNotFound && $that->is('page');
    $isIndex = !$isNotFound && $that->is('index') && !$that->is('feed');
    $isSearch = !$isNotFound && $that->is('search');
    $isArchive = !$isNotFound && !$isPost && !$isPage && !$isIndex && $that->is('archive');

    if ($isPost) {
        $pageType = 'WebPage';
    } elseif ($isPage) {
        $slug = isset($that->slug) ? strtolower((string) $that->slug) : '';
        if (strpos($slug, 'about') !== false) {
            $pageType = 'AboutPage';
        } elseif (strpos($slug, 'contact') !== false) {
            $pageType = 'ContactPage';
        } else {
            $pageType = 'WebPage';
        }
    } elseif ($isIndex) {
        $pageType = 'CollectionPage';
    } elseif ($isArchive) {
        if ($that->is('author')) {
            $pageType = 'ProfilePage';
        } elseif ($that->is('category') || $that->is('tag')) {
            $pageType = 'CollectionPage';
        } elseif ($isSearch) {
            $pageType = 'WebPage';
        } else {
            $pageType = 'CollectionPage';
        }
    } else {
        $pageType = 'WebPage';
    }

    $pageEntity = array(
        '@type' => $pageType,
        '@id' => $pageId,
        'url' => $pageUrl,
        'name' => $isNotFound ? seoNormalizeText(_t('页面未找到'), 120) : blogTitle($that),
        'inLanguage' => $language,
        'isPartOf' => array('@id' => $websiteId),
    );
    $description = $isNotFound ? '' : blogDescription($that, 200);
    if ($description !== '') {
        $pageEntity['description'] = $description;
    }

    // 面包屑
    $breadcrumb = seoBuildBreadcrumb($that, $siteUrl, $pageUrl, $isNotFound);
    if ($breadcrumb !== null) {
        $pageEntity['breadcrumb'] = array('@id' => $breadcrumb['@id']);
    }

    $graph[] = $pageEntity;

    // 文章实体
    if ($isPost) {
        $author = seoContentAuthor($that);
        $authorId = seoAuthorId($author, $siteUrl);
        $graph[] = seoPersonEntity($author, $authorId);

        $post = seoBlogPostingJsonLd($that, $identityId, $authorId, $siteUrl, $pageId, $language);
        $graph[] = $post;
        $pageEntity['mainEntity'] = array('@id' => $post['@id']);
        if (isset($post['image'])) {
            $pageEntity['primaryImageOfPage'] = $post['image'];
        }
    } elseif ($isPage) {
        $pageEntity['mainEntity'] = array('@id' => $pageId);
    }

    // 作者归档 ProfilePage 的主体
    if ($isArchive && $that->is('author')) {
        $profile = seoAuthorProfile();
        $label = seoArchiveLabel($that, false);
        if ($profile['name'] === '' && $label !== '') {
            $profile['name'] = $label;
        }
        $personId = $pageUrl . '#person';
        $graph[] = seoPersonEntity($profile, $personId);
        $pageEntity['mainEntity'] = array('@id' => $personId);
    }

    // 列表页 ItemList：仅包含当前 SSR 首屏已公开文章
    if (($isIndex || ($isArchive && !$isSearch)) && !seoIsArchiveEmpty($that)) {
        $items = seoCollectItemList();
        if (!empty($items)) {
            $itemList = seoBuildItemList($items, $pageUrl);
            if ($itemList !== null) {
                $graph[] = $itemList;
                $pageEntity['mainEntity'] = array('@id' => $itemList['@id']);
            }
        }
    }

    if ($breadcrumb !== null) {
        $graph[] = $breadcrumb;
    }

    return array(
        '@context' => 'https://schema.org',
        '@graph' => $graph,
    );
}

/**
 * 收集 article-card.php 在 SSR 时登记的首屏文章条目。
 * @return array<int,array{title:string,url:string}>
 */
function seoCollectItemList()
{
    global $jjSeoItemList;
    if (!is_array($jjSeoItemList)) {
        return array();
    }
    $items = array();
    foreach ($jjSeoItemList as $item) {
        $title = isset($item['title']) ? seoNormalizeText($item['title'], 200) : '';
        $url = isset($item['url']) ? trim((string) $item['url']) : '';
        if ($title === '' || !isSafeHttpUrl($url)) {
            continue;
        }
        $items[] = array('title' => $title, 'url' => $url);
    }
    return $items;
}

/** 组装 ItemList 实体 */
function seoBuildItemList(array $items, $pageUrl)
{
    if (empty($items)) {
        return null;
    }
    $elements = array();
    $position = 0;
    foreach ($items as $item) {
        $position++;
        $elements[] = array(
            '@type' => 'ListItem',
            'position' => $position,
            'url' => $item['url'],
            'name' => $item['title'],
        );
    }
    return array(
        '@type' => 'ItemList',
        '@id' => $pageUrl . '#itemlist',
        'itemListElement' => $elements,
        'numberOfItems' => count($elements),
    );
}

/**
 * 组装 BreadcrumbList 实体；首页/搜索/404 不输出面包屑。
 *
 * @return array|null
 */
function seoBuildBreadcrumb($that, $siteUrl, $pageUrl, $isNotFound)
{
    if ($isNotFound || $that->is('index') || $that->is('search')) {
        return null;
    }

    $crumbs = array(
        array('name' => seoNormalizeText(_t('首页'), 60), 'url' => $siteUrl . '/'),
    );

    if ($that->is('post')) {
        $categories = isset($that->categories) && is_array($that->categories) ? $that->categories : array();
        if (!empty($categories[0])) {
            $category = $categories[0];
            $name = seoNormalizeText($category['name'] ?? '', 120);
            $url = isset($category['permalink']) ? seoAbsoluteUrl($category['permalink']) : '';
            if ($name !== '' && isSafeHttpUrl($url)) {
                $crumbs[] = array('name' => $name, 'url' => $url);
            }
        }
        $crumbs[] = array('name' => seoNormalizeText($that->title, 200), 'url' => $pageUrl);
    } elseif ($that->is('page')) {
        $crumbs[] = array('name' => seoNormalizeText($that->title, 200), 'url' => $pageUrl);
    } elseif ($that->is('category') || $that->is('tag') || $that->is('author') || $that->is('date')) {
        $label = seoArchiveLabel($that, false);
        if ($label !== '') {
            $crumbs[] = array('name' => seoNormalizeText($label, 200), 'url' => $pageUrl);
        }
    } else {
        return null;
    }

    $elements = array();
    foreach ($crumbs as $crumb) {
        if (!isSafeHttpUrl($crumb['url']) || $crumb['name'] === '') {
            continue;
        }
        $elements[] = array(
            '@type' => 'ListItem',
            'position' => count($elements) + 1,
            'name' => $crumb['name'],
            'item' => $crumb['url'],
        );
    }
    if (count($elements) <= 1) {
        return null;
    }

    return array(
        '@type' => 'BreadcrumbList',
        '@id' => $pageUrl . '#breadcrumb',
        'itemListElement' => $elements,
    );
}

/**
 * 文章 JSON-LD（BlogPosting），字段与页面可见内容保持一致。
 */
function seoBlogPostingJsonLd($that, $identityId, $authorId, $siteUrl, $pageId, $language)
{
    $title = seoNormalizeText($that->title, 200);
    $description = blogDescription($that, 200);
    $permalink = seoAbsoluteUrl($that->permalink);
    $image = seoImage($that);

    $post = array(
        '@type' => 'BlogPosting',
        '@id' => $permalink . '#article',
        'mainEntityOfPage' => array('@id' => $pageId),
        'isPartOf' => array('@id' => $siteUrl . '/#website'),
        'headline' => $title,
        'url' => $permalink,
        'inLanguage' => $language,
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
    if ($modified > 0) {
        $edited = seoIso8601Date($modified);
        if ($edited !== '') {
            $post['dateModified'] = $edited;
        }
    }

    $post['author'] = array('@id' => $authorId);
    $post['publisher'] = array('@id' => $identityId);

    if (isSafeImageUrl($image)) {
        $imageObject = array('@type' => 'ImageObject', 'url' => $image);
        $defaultImage = seoDefaultShareImage();
        if ($defaultImage !== '' && $defaultImage === $image) {
            $width = seoImageDimension('seoShareImageWidth');
            $height = seoImageDimension('seoShareImageHeight');
            if ($width > 0) {
                $imageObject['width'] = $width;
            }
            if ($height > 0) {
                $imageObject['height'] = $height;
            }
        }
        $post['image'] = $imageObject;
    }

    $categories = isset($that->categories) && is_array($that->categories) ? $that->categories : array();
    $categoryNames = array_values(array_filter(array_map(function ($category) {
        return seoNormalizeText($category['name'] ?? '', 100);
    }, $categories), function ($name) {
        return $name !== '';
    }));
    if (!empty($categoryNames)) {
        $post['articleSection'] = array_slice($categoryNames, 0, 5);
    }

    $keywords = blogKeywords($that);
    if ($keywords !== '') {
        $post['keywords'] = $keywords;
    }

    // 正文字数 / 阅读时长 / 评论数（仅基于可见公开信息）
    $plain = seoContentPlainText($that->content, 1000000);
    if ($plain !== '') {
        $plainLength = function_exists('mb_strlen') ? mb_strlen($plain, 'UTF-8') : strlen($plain);
        $post['wordCount'] = max(1, $plainLength);
        $minutes = max(1, (int) ceil($plainLength / 250));
        $post['timeRequired'] = 'PT' . $minutes . 'M';
    }
    $commentsNum = isset($that->commentsNum) ? intval($that->commentsNum) : 0;
    if ($commentsNum > 0) {
        $post['interactionStatistic'] = array(
            '@type' => 'InteractionCounter',
            'interactionType' => array('@type' => 'CommentAction'),
            'userInteractionCount' => $commentsNum,
        );
    }

    $citations = seoReferences($that);
    if (!empty($citations)) {
        $post['citation'] = array_map(function ($reference) {
            return $reference['url'];
        }, $citations);
    }

    return $post;
}

/** 读取 seo_references 自定义字段，只保留合法的 http(s) 引用 */
function seoReferences($that)
{
    $fields = seoContentFields($that);
    if (!isset($fields['seo_references']) || !is_string($fields['seo_references'])) {
        return array();
    }
    $references = array();
    foreach (preg_split('/\r?\n/', $fields['seo_references']) ?: array() as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $title = '';
        $url = $line;
        $separator = strpos($line, '|');
        if ($separator !== false) {
            $title = trim(substr($line, 0, $separator));
            $url = trim(substr($line, $separator + 1));
        }
        if (!isSafeHttpUrl($url)) {
            continue;
        }
        $references[] = array(
            'title' => $title !== '' ? seoNormalizeText($title, 160) : $url,
            'url' => $url,
        );
        if (count($references) >= 20) {
            break;
        }
    }
    return $references;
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
 * 渲染 JSON-LD script 标签（统一 @context + @graph）。
 * 由页面模板在正文/列表渲染完成后调用一次。
 */
function renderSeoJsonLd($that)
{
    static $rendered = false;
    if ($rendered) {
        return;
    }
    if (seoOption('seoJsonLd') === 'off') {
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
    $rendered = true;
}

/**
 * 渲染站点验证 meta（仅配置后输出，名称遵循各平台约定）。
 */
function renderSeoVerificationTags()
{
    $verifications = array(
        'seoVerifyBaidu' => array('name' => 'baidu-site-verification', 'max' => 200),
        'seoVerifyGoogle' => array('name' => 'google-site-verification', 'max' => 200),
        'seoVerifyBing' => array('name' => 'msvalidate.01', 'max' => 200),
    );

    foreach ($verifications as $option => $rule) {
        $value = trim((string) seoOption($option));
        if (
            $value === ''
            || strlen($value) > $rule['max']
            || preg_match('/[\r\n<>"\']/', $value) === 1
        ) {
            continue;
        }
        echo '<meta name="' . $rule['name'] . '" content="' . headEscape($value) . '">' . "\n";
    }
}

/**
 * @description: 固定的一些其他页面
 */
function isOtherPage($that)
{
    $isIndex = $that->is('index');
    $isCategory = $that->is('category');
    $isArchive = $that->is('archive');

    return $isIndex || $isCategory || $isArchive;
}
