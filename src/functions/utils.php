<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * @description: 生成相对于当前主题目录的资源 URL
 * @param string $path 资源路径，例如 /images/favicon/favicon.svg
 * @return string
 */
function themeResourceUrl($path = '')
{
    $themeUrl = rtrim((string) Helper::options()->themeUrl, '/');
    $path = ltrim((string) $path, '/');

    return $path === '' ? $themeUrl : $themeUrl . '/' . $path;
}

/**
 * @description: 生成带内容哈希版本号的主题静态资源 URL。
 * 后台固定地址资源不走 Vite 哈希，需按文件内容版本化以避免长期缓存旧文件；
 * 文件缺失或不可读取时返回原始 URL，避免阻断主题页面。
 * @param string $path 相对于主题根目录的资源路径
 * @return string
 */
function themeVersionedResourceUrl($path)
{
    $path = ltrim((string) $path, '/');
    $url = themeResourceUrl('/' . $path);

    if ($path === '' || str_contains($path, '..')) {
        return $url;
    }

    static $versions = array();
    if (!array_key_exists($path, $versions)) {
        $file = dirname(__DIR__) . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $hash = is_file($file) && is_readable($file)
            ? hash_file('sha256', $file)
            : false;

        $versions[$path] = is_string($hash) ? substr($hash, 0, 12) : '';
    }

    $version = $versions[$path];
    if ($version === '') {
        return $url;
    }

    $separator = str_contains($url, '?') ? '&' : '?';
    return $url . $separator . 'v=' . rawurlencode($version);
}

/**
 * @description: 转义头部模板中的动态 HTML 文本或属性值
 * @param mixed $value
 * @return string
 */
function headEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * @description: 兼容解析文章自定义字段。
 * Typecho 1.3 起 $archive->fields 为对象，旧版本为 serialize 字符串，统一转为数组返回。
 * @param {*} $fields 原始 fields 值（对象或字符串）
 * @return array
 */
function parseFields($fields)
{
    if (is_array($fields)) {
        return $fields;
    }
    if (is_object($fields)) {
        // Typecho\Config 实现了 ArrayAccess，get_object_vars() 读不到其内部数组，优先 toArray()
        if (method_exists($fields, 'toArray')) {
            return (array) $fields->toArray();
        }
        return get_object_vars($fields);
    }
    if (is_string($fields) && $fields !== '') {
        $parsed = @unserialize($fields);
        if (is_array($parsed)) {
            return $parsed;
        }
    }
    return array();
}

/**
 * @description: 应用主题设置中的 Gravatar 头像源，define __TYPECHO_GRAVATAR_PREFIX__ 常量。
 * 系统 config.inc.php 已定义时不覆盖（系统配置优先）。
 * 必须在任何模板渲染前调用（functions/index.php 顶部）。
 * @return void
 */
function applyGravatarPrefix()
{
    if (defined('__TYPECHO_GRAVATAR_PREFIX__')) {
        return;
    }
    $source = Helper::options()->gravatarSource;
    if (!is_string($source) || $source === '') {
        return;
    }
    if ($source === 'custom') {
        $custom = trim((string)Helper::options()->gravatarSourceCustom);
        if ($custom !== '') {
            define('__TYPECHO_GRAVATAR_PREFIX__', rtrim($custom, '/') . '/');
        }
        return;
    }
    define('__TYPECHO_GRAVATAR_PREFIX__', $source);
}

/**
 * @description: 获取当前生效的 Gravatar 头像源前缀（含已 define 的常量或官方默认）
 * @return string
 */
function getGravatarPrefix()
{
    if (defined('__TYPECHO_GRAVATAR_PREFIX__')) {
        return __TYPECHO_GRAVATAR_PREFIX__;
    }
    return 'https://secure.gravatar.com/avatar/';
}

/**
 * @description: 文章发布时间
 * @param {*} $time 原文章发布时间
 * @Date: 2023-03-19 16:58:25
 * @Author: mulingyuer
 */
function timeFormatting($time)
{
    if ($time == 'no') {
        return;
    }
    $chunks = array(
        array(31536000, '年'),
        array(2592000, '月'),
        array(604800, '周'),
        array(86400, '天'),
        array(3600, '小时'),
        array(60, '分钟'),
        array(1, '秒'),
    );
    $newer_date = time();
    $since = abs($newer_date - $time);

    for ($i = 0, $j = count($chunks); $i < $j; $i++) {
        $seconds = $chunks[$i][0];
        $name = $chunks[$i][1];
        if (($count = floor($since / $seconds)) != 0) {
            break;
        }
    }
    $output = $count . $name . '前';

    echo $output;
}

/**
 * @description: 获取文章缩略图
 * 优先级：自定义字段 titleImg/thumb > 正文 HTML 图片 > 正文 Markdown 图片 > 附件图片
 * 附件查询仅在前面分支均无结果时执行，避免列表页每篇文章多查一次附件表。
 * @param {*} $that
 * @Date: 2023-03-19 17:03:31
 * @Author: mulingyuer
 */
function articleThumbnail($that)
{
    static $cache = array();
    $cid = isset($that->cid) ? (int) $that->cid : 0;
    if ($cid && array_key_exists($cid, $cache)) {
        return $cache[$cid];
    }

    $thumbnail = '';
    $fields = parseFields($that->fields);

    if (!empty($fields['titleImg'])) {
        $thumbnail = $fields['titleImg'];
    } elseif (!empty($fields['thumb'])) {
        $thumbnail = $fields['thumb'];
    } elseif (preg_match('/<img.*?src="(.*?)"[^>]*>/i', $that->content, $matches) && strlen($matches[1]) > 7) {
        $thumbnail = $matches[1];
    } elseif (preg_match('/\!\[.*?\]\((.*?)\)/i', $that->content, $matches) && strlen($matches[1]) > 7) {
        $thumbnail = $matches[1];
    } else {
        $attach = $that->attachments(1)->attachment;
        if ($attach && $attach->isImage) {
            $thumbnail = $attach->url;
        }
    }

    if ($cid) {
        $cache[$cid] = $thumbnail;
    }
    return $thumbnail;
}

/**
 * @description: 文章浏览量
 * @param {*} $that 当前页面对象
 * @param {*} $format0
 * @param {*} $format1
 * @param {*} $formats
 * @param {*} $return
 * @param {*} $field
 * @Date: 2023-03-19 17:07:55
 * @Author: mulingyuer
 */
function articleViews($that, $format0 = '%d', $format1 = '%d', $formats = '%d', $return = false, $field = 'views')
{
    $fields = parseFields($that->fields);
    if (array_key_exists($field, $fields)) {
        $fieldValue = (!empty($fields[$field])) ? intval($fields[$field]) : 0;
    } else {
        $fieldValue = 0;
    }
    if ($fieldValue == 0) {
        $fieldValue = sprintf($format0, $fieldValue);
    } elseif ($fieldValue == 1) {
        $fieldValue = sprintf($format1, $fieldValue);
    } else {
        $fieldValue = sprintf($formats, $fieldValue);
    }
    if ($return) {
        return $fieldValue;
    } else {
        return $fieldValue;
    }
}

/**
 * @description: 文章点赞数
 * @param {*} $that 当前页面对象
 * @Date: 2023-03-24 23:19:56
 * @Author: mulingyuer
 */
function getLikeCount($that)
{
    $fields = parseFields($that->fields);
    $linkCount = isset($fields['likes']) ? $fields['likes'] : 0;
    if (empty($linkCount)) {
        return 0;
    }
    return intval($linkCount);
}

/**
 * @description: 把正文 HTML 清成侧栏可展示的纯文本摘要：短代码/Markdown 结构先去掉，再合并空白、按 UTF-8 截断。
 * 复用 Widget 已加载的 excerpt（官方 <!--more--> 之前的正文）或原始 text，不触发额外查询；无有效内容时返回空串，由调用方决定是否输出节点。
 * @param mixed $post 归档对象（Widget_Abstract_Contents）
 * @param int|mixed $length 最大字符数
 * @return string
 */
function getLatestPostExcerpt($post, $length = 60)
{
    $limit = max(1, intval($length));
    if (!is_object($post)) {
        return '';
    }

    // 官方 excerpt（<!--more--> 之前的正文 HTML）；列表 Widget 取不到时回落原始 text
    $html = '';
    try {
        $html = (string) @$post->excerpt;
    } catch (\Throwable $e) {
        $html = '';
    }
    if (!is_string($html) || $html === '') {
        try {
            $html = (string) @$post->text;
        } catch (\Throwable $e) {
            $html = '';
        }
    }
    if (!is_string($html) || $html === '') {
        return '';
    }

    // 脚本和样式内容不属于正文，必须连同标签一起移除
    $html = preg_replace('/<(script|style)\b[^>]*>.*?(?:<\/\1\s*>|$)/isu', ' ', $html);
    if (!is_string($html)) {
        return '';
    }
    // 主题回复可见短代码与 more 标记清成空白，避免 "[hide]…[/hide]"、"<!--more-->" 原样出现在侧栏
    $html = preg_replace('/\[hide(?:at)?\](.*?)\[\/hide\]/is', ' ', $html);
    $html = str_replace(array('[hide]', '[hideat]', '[/hide]', '<!--more-->', '<!--markdown-->'), ' ', is_string($html) ? $html : '');
    // Markdown / BBCode 结构标记在纯文本中不作为正文展示：去标记保留文字内容
    $html = preg_replace('/!\[[^\]]*\]\([^)]*\)/u', ' ', is_string($html) ? $html : '');
    $html = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', is_string($html) ? $html : '');
    // 只清理标签之外的结构标记（HTML 标签内的属性声明不能动）
    $parts = preg_split('/(<[^>]*>)/', is_string($html) ? $html : '', -1, PREG_SPLIT_DELIM_CAPTURE);
    if (is_array($parts)) {
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1 || $part === '') {
                continue;
            }
            $part = str_replace('***', ' ', $part);
            $part = preg_replace('/[*_`~|>!]/u', ' ', $part);
            $parts[$index] = $part;
        }
        $html = implode('', $parts);
    } else {
        $html = '';
    }

    if (!is_string($html)) {
        $html = '';
    }
    // 标签整体替换为空白（含其内部属性），避免相邻两段文字被无分隔拼接
    $plain = preg_replace('/<[^>]*>/u', ' ', $html);
    $plain = is_string($plain) ? $plain : '';
    $text = trim(html_entity_decode(strip_tags($plain), ENT_QUOTES, 'UTF-8'));
    $text = trim(preg_replace('/\s+/u', ' ', $text));

    if ($text === '') {
        return '';
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }
        $contentLength = max(0, $limit - 1);
        return mb_substr($text, 0, $contentLength, 'UTF-8') . '…';
    }

    $matches = array();
    if (!preg_match_all('/./us', $text, $matches)) {
        return '';
    }
    if (count($matches[0]) <= $limit) {
        return $text;
    }
    return implode('', array_slice($matches[0], 0, max(0, $limit - 1))) . '…';
}

/**
 * @description: 读取当前浏览器已点赞文章的 cid 列表（Cookie 只保留最近 100 条）
 * @return array<int>
 */
function jjLikeRecords()
{
    $records = Typecho_Cookie::get('__jj_likes');
    if (empty($records) || !is_string($records)) {
        return array();
    }

    $cids = array();
    foreach (explode(',', $records) as $cid) {
        $cid = intval($cid);
        if ($cid > 0) {
            $cids[] = $cid;
        }
    }

    return array_slice($cids, -100);
}

/**
 * @description: 当前浏览器是否已点赞过该内容
 * @param int $cid
 * @return bool
 */
function jjLikeHasLiked($cid)
{
    return in_array(intval($cid), jjLikeRecords(), true);
}

/**
 * @description: 记录本次点赞的 cid，只保留最近 100 条
 * @param int $cid
 * @return void
 */
function jjLikeRemember($cid)
{
    $cid = intval($cid);
    $cids = jjLikeRecords();
    $cids = array_filter($cids, function ($item) use ($cid) {
        return $item !== $cid;
    });
    $cids[] = $cid;

    Typecho_Cookie::set('__jj_likes', implode(',', array_slice($cids, -100)));
}

/**
 * Post Action AJAX接口 点赞接口
 *
 * 固定只执行 likes + 1，忽略客户端传入的 operate / field / value。
 * Widget_Archive 没有 setField()，写入必须走 Typecho_Db 构造器。
 *
 * @param Widget_Archive $widget
 * @return void
 * @date 2020-05-04
 */
function promo($widget)
{
    if (!($widget instanceof Widget_Archive) || empty($widget->cid) || $widget->status !== 'publish') {
        $widget->response->throwJson(array('status' => 0, 'msg' => _t('点赞失败')));
    }

    $cid = intval($widget->cid);
    $fields = parseFields($widget->fields);
    $likes = isset($fields['likes']) ? intval($fields['likes']) : 0;

    // Cookie 已记录过该内容：直接返回已点赞状态，不修改数据库
    if (jjLikeHasLiked($cid)) {
        $widget->response->throwJson(array(
            'status' => 1,
            'msg' => _t('你已经点过赞了'),
            'likes' => $likes,
            'liked' => true
        ));
    }

    $likes = $likes + 1;
    if (!jjLikeSave($cid, $likes)) {
        $widget->response->throwJson(array(
            'status' => 0,
            'msg' => _t('点赞失败')
        ));
    }
    jjLikeRemember($cid);

    $widget->response->throwJson(array(
        'status' => 1,
        'msg' => _t('点赞成功'),
        'likes' => $likes,
        'liked' => true
    ));
}

/**
 * @description: 写入字符串类型的内容自定义字段（三库通用，仅用 Typecho_Db 构造器）
 * @param int $cid 内容 ID
 * @param string $name 字段名
 * @param int|string $value 字段值
 * @return bool
 */
function jjSaveContentStrField($cid, $name, $value)
{
    $cid = intval($cid);
    $name = strval($name);

    if ($cid <= 0 || !preg_match('/^[_a-z][_a-z0-9]*$/i', $name)) {
        return false;
    }

    try {
        $db = Typecho_Db::get();
        $exists = $db->fetchRow(
            $db->select('cid')
                ->from('table.fields')
                ->where('cid = ? AND name = ?', $cid, $name)
        );

        $rows = array(
            'type' => 'str',
            'str_value' => strval($value),
            'int_value' => 0,
            'float_value' => 0
        );

        if (empty($exists)) {
            $rows['cid'] = $cid;
            $rows['name'] = $name;
            $db->query($db->insert('table.fields')->rows($rows));
        } else {
            $db->query(
                $db->update('table.fields')
                    ->rows($rows)
                    ->where('cid = ? AND name = ?', $cid, $name)
            );
        }

        return true;
    } catch (Throwable $error) {
        error_log('JJ theme content field save failed: ' . $error->getMessage());
        return false;
    }
}

/**
 * @description: 写入/更新点赞字段（复用通用字段写入助手）
 * @param int $cid
 * @param int $value
 * @return bool
 */
function jjLikeSave($cid, $value)
{
    return jjSaveContentStrField($cid, 'likes', $value);
}

/**
 * @description: 是否是ajax请求
 * @Date: 2023-03-21 00:22:09
 * @Author: mulingyuer
 */
function isAjax()
{
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        return true;
    }
    return false;
}

/**
 * @description: 获取所有独立页，包括隐藏的
 * @Date: 2023-03-21 19:43:52
 * @Author: mulingyuer
 */
function getAllPages()
{
    $db = Typecho_Db::get();
    if (class_exists('\Typecho\Widget')) {
        $widget = \Widget\Contents\Page\Rows::alloc();
        foreach (
            array(
                'stack' => array(),
                'row' => array(),
                'length' => 0,
            ) as $name => $val
        ) {
            try {
                $reflect = new ReflectionClass($widget);
                $property = $reflect->getProperty($name);
                $property->setAccessible(true);
                $property->setValue($widget, $val);
            } catch (ReflectionException $e) {
            }
        }
    } else {
        $widget = new Widget_Contents_Page_List(Typecho_Request::getInstance(), Typecho_Widget_Helper_Empty::getInstance(), null);
    }
    $db->fetchAll($db->select()
        ->from('table.contents')
        ->where('table.contents.type = ?', 'page')
        ->where('table.contents.status = ? or table.contents.status = ?', 'publish', 'hidden')
        ->where('table.contents.created < ?', Helper::options()->time), array($widget, 'push'));
    return $widget;
}

/**
 * @description: 批量获取指定独立页地址
 * @param {*} $page 当前 Typecho widget 对象
 * @param array $names 独立页 slug 列表
 * @return array
 */
function getHidePages($page, array $names)
{
    $links = array();
    $pending = array();

    foreach ($names as $name) {
        $name = trim((string) $name);
        if (
            $name === ''
            || preg_match('/^[\p{L}\p{N}_-]+(?:\.[\p{L}\p{N}_-]+)*$/u', $name) !== 1
            || isset($pending[$name])
        ) {
            continue;
        }

        $links[$name] = array(
            'title' => '',
            'href' => '',
        );
        $pending[$name] = true;
    }

    if (empty($pending)) {
        return $links;
    }

    $siteBase = (string) Helper::options()->index;
    getAllPages()->to($page);
    while ($page->next()) {
        $slug = (string) $page->slug;
        if (!isset($pending[$slug])) {
            continue;
        }

        $title = preg_replace('/\s+/u', ' ', trim((string) $page->title));
        $href = trim((string) $page->permalink);
        if ($title === '' || !isSafeSameSiteUrl($href, $siteBase)) {
            continue;
        }

        $links[$slug] = array(
            'title' => $title,
            'href' => $href,
        );
        unset($pending[$slug]);

        if (empty($pending)) {
            break;
        }
    }

    return $links;
}

/**
 * @description: 获取指定隐藏分页地址
 * @param {*} $page 分页对象
 * @param {*} $name 分页名称
 * @return array
 */
function getHidePage($page, $name)
{
    $links = getHidePages($page, array($name));

    return isset($links[$name])
        ? $links[$name]
        : array('title' => '', 'href' => '');
}

/**
 * @description: 通过 AutoSitemap 已注册路由生成站点地图地址
 * @return string
 */
function getSitemapUrl()
{
    if (
        !class_exists('Typecho_Router')
        || !method_exists('Typecho_Router', 'get')
        || !method_exists('Typecho_Router', 'url')
    ) {
        return '';
    }

    try {
        if (empty(Typecho_Router::get('maproute'))) {
            return '';
        }

        $siteBase = (string) Helper::options()->index;
        $url = Typecho_Router::url('maproute', array(), $siteBase);
        return isSafeSameSiteUrl($url, $siteBase) ? $url : '';
    } catch (Throwable $error) {
        error_log('JJ theme sitemap URL generation failed: ' . $error->getMessage());
        return '';
    }
}

/**
 * @description: 构建页脚模板所需的已校验视图数据
 * @param {*} $page 当前 Typecho archive/widget 对象
 * @return array
 */
function getFooterViewData($page)
{
    $footerLinks = getHidePages($page, array('about', 'links'));
    $navigation = array();

    foreach (array('about', 'links') as $slug) {
        $link = isset($footerLinks[$slug]) ? $footerLinks[$slug] : array();
        $title = isset($link['title']) ? trim((string) $link['title']) : '';
        $href = isset($link['href']) ? trim((string) $link['href']) : '';

        if ($title !== '' && isSafeHttpUrl($href)) {
            $navigation[] = array(
                'label' => $title,
                'title' => $title,
                'href' => $href,
                'target' => '_self',
                'rel' => '',
            );
        }
    }

    $sitemapLink = getSitemapUrl();
    if ($sitemapLink !== '') {
        $navigation[] = array(
            'label' => '站点地图',
            'title' => '站点地图',
            'href' => $sitemapLink,
            'target' => '_blank',
            'rel' => 'noopener noreferrer',
        );
    }

    $options = isset($page->options) ? $page->options : Helper::options();
    $siteTitle = isset($options->title) ? trim((string) $options->title) : '';
    $siteUrl = isset($options->siteUrl) ? trim((string) $options->siteUrl) : '';
    $address = isset($options->address) ? trim((string) $options->address) : '';

    $email = '';
    if (isset($page->author) && isset($page->author->mail)) {
        $email = trim((string) $page->author->mail);
    }

    $emailHref = filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        ? 'mailto:' . $email
        : '';

    return array(
        'navigation' => $navigation,
        'siteTitle' => $siteTitle,
        'siteHref' => isSafeHttpUrl($siteUrl) ? $siteUrl : '',
        'address' => $address,
        'email' => $email,
        'emailHref' => $emailHref,
        'copyrightYear' => date('Y'),
    );
}

/**
 * @description: 生成文章 / 独立页编辑后台主题字段专用样式的 link 元素。
 * Typecho 后台只渲染 Element 类字段，直接 addItem 的布局项会被丢弃，
 * 因此样式需挂到第一个字段容器内输出；display:none 不影响外链样式表加载。
 * @return \Typecho\Widget\Helper\Layout
 */
function themeCustomFieldStyles()
{
    $link = new \Typecho\Widget\Helper\Layout(
        'link',
        array(
            'rel' => 'stylesheet',
            'href' => headEscape(themeVersionedResourceUrl('/admin/custom-fields.css')),
            'class' => 'jj-custom-fields-css',
            'style' => 'display:none'
        )
    );
    $link->setClose(true);
    return $link;
}

/**
 * @description: 自定义关键字
 * @Date: 2023-03-22 20:28:04
 * @Author: mulingyuer
 */
if ($_SERVER['SCRIPT_NAME'] == __TYPECHO_ADMIN_DIR__ . 'write-post.php' || $_SERVER['SCRIPT_NAME'] == __TYPECHO_ADMIN_DIR__ . 'write-page.php') {
    function themeFields($layout)
    {
        global $markdownThemeMap;
        global $markdownHighlightMap;

        // 文章第一个字段挂载样式；独立页无文章专属字段，退到 markdownTheme
        $first = null;

        //文章独享关键字
        if ($_SERVER['SCRIPT_NAME'] == __TYPECHO_ADMIN_DIR__ . 'write-post.php') {

            //自定义文章缩略图
            $thumb = new Typecho_Widget_Helper_Form_Element_Text('thumb', null, null, _t('自定义缩略图'), _t('输入完整或站点可访问的缩略图地址。'));
            $thumb->input->setAttribute('class', 'text jj-cf-input');
            $first = $thumb;
            $layout->addItem($thumb);
            //文章内容标题图
            $titleImg = new Typecho_Widget_Helper_Form_Element_Text('titleImg', null, null, _t('自定义文章内容标题图'), _t('输入文章内容顶部标题图地址。'));
            $titleImg->input->setAttribute('class', 'text jj-cf-input');
            $layout->addItem($titleImg);
        }
        // 文章 / 独立页共用的 SEO 字段
        $seoTitle = new Typecho_Widget_Helper_Form_Element_Text('seo_title', null, null, _t('SEO 标题'), _t('建议 20-60 个字符；留空使用文章标题'));
        $seoTitle->input->setAttribute('class', 'text jj-cf-input');
        $layout->addItem($seoTitle);

        $seoDescription = new Typecho_Widget_Helper_Form_Element_Textarea('seo_description', null, null, _t('SEO 描述'), _t('建议 80-160 个字符；留空从摘要生成'));
        $seoDescription->input->setAttribute('class', 'text jj-cf-textarea');
        $layout->addItem($seoDescription);

        $seoKeywords = new Typecho_Widget_Helper_Form_Element_Text('seo_keywords', null, null, _t('SEO 关键词'), _t('英文逗号分隔，最多 10 个；留空使用分类与标签'));
        $seoKeywords->input->setAttribute('class', 'text jj-cf-input');
        $layout->addItem($seoKeywords);

        $seoImage = new Typecho_Widget_Helper_Form_Element_Text('seo_image', null, null, _t('SEO 分享图'), _t('需为 http(s):// 开头的绝对地址；留空使用缩略图或站点默认分享图'));
        $seoImage->input->setAttribute('class', 'text jj-cf-input');
        $layout->addItem($seoImage);

        $seoCanonical = new Typecho_Widget_Helper_Form_Element_Text('seo_canonical', null, null, _t('Canonical 覆盖'), _t('仅接受本站完整 http(s) URL，跨站或非法地址会被忽略并回退永久链接'));
        $seoCanonical->input->setAttribute('class', 'text jj-cf-input');
        $layout->addItem($seoCanonical);

        $seoNoindex = new Typecho_Widget_Helper_Form_Element_Select(
            'seo_noindex',
            array(
                '' => _t('默认（跟随页面类型规则）'),
                'noindex' => _t('强制 noindex'),
                'index' => _t('强制 index'),
            ),
            '',
            _t('索引开关'),
            _t('内容级设置优先于页面类型默认规则，仅 index / noindex 有效')
        );
        $seoNoindex->input->setAttribute('class', 'jj-cf-select');
        $layout->addItem($seoNoindex);

        $seoReferences = new Typecho_Widget_Helper_Form_Element_Textarea('seo_references', null, null, _t('参考资料'), _t('每行一条，格式「标题 | URL」或直接填写 URL；仅 http(s) 地址会输出到可见引用区和结构化数据'));
        $seoReferences->input->setAttribute('class', 'text jj-cf-textarea');
        $layout->addItem($seoReferences);
        // 文章主题
        $markdownTheme = new Typecho_Widget_Helper_Form_Element_Select('markdownTheme', $markdownThemeMap, 'juejin', _t('文章主题'), _t('默认使用掘金主题'));
        $markdownTheme->input->setAttribute('class', 'jj-cf-select');
        $layout->addItem($markdownTheme);
        // 代码高亮（由 shiki 渲染，选中值作为 data-code-theme 输出到正文容器）
        $highlightTheme = new Typecho_Widget_Helper_Form_Element_Select('highlightTheme', $markdownHighlightMap, null, _t('文章代码块主题'), _t('由 shiki 按需加载对应主题：文章主题自带配套的高亮，若有定制需求可自行选择，否则保持"无"即可。'));
        $highlightTheme->input->setAttribute('class', 'jj-cf-select');
        $layout->addItem($highlightTheme);

        $first = $first ?? $markdownTheme;
        $first->container->addItem(themeCustomFieldStyles());
    }
}

/**
 * @description: 获取文章title图片
 * @param {*} $that
 * @Date: 2023-03-22 20:28:15
 * @Author: mulingyuer
 */
function getArticleTitleImg($that)
{
    $fields = parseFields($that->fields);
    return isset($fields['titleImg']) ? $fields['titleImg'] : '';
}

/**
 * @description: 获取文章主题
 * @param {*} $that
 * @Date: 2023-03-23 00:44:46
 * @Author: mulingyuer
 */
function getArticleTheme($that)
{
    $defaultTheme = Helper::options()->defaultMarkdownTheme;
    $fields = parseFields($that->fields);
    $fieldsTheme = isset($fields['markdownTheme']) ? $fields['markdownTheme'] : '';
    if (empty($fieldsTheme)) {
        $fieldsTheme = 'juejin';
    }

    if (is_string($defaultTheme) && $defaultTheme !== '' && $defaultTheme !== 'juejin' && $fieldsTheme === 'juejin') {
        $theme = $defaultTheme;
    } else {
        $theme = $fieldsTheme;
    }

    return $theme;
}

/**
 * @description: 生成markdown主题样式link元素
 * @param {*} $that
 * @Date: 2023-12-22 23:13:27
 * @Author: mulingyuer
 */
function getMarkdownTheme($that)
{
    $themeUrl = Helper::options()->themeUrl;
    $articleTheme = getArticleTheme($that);

    // 文章主题链接（高亮主题不再由 CSS 提供，改由 getArticleHighlightTheme() 输出到 HTML 属性）
    $articleHref = $themeUrl . '/css/markdown/' . $articleTheme . '.css';
    $articleLink = '<link href="' . $articleHref . '" rel="stylesheet">';

    echo $articleLink;
}

/**
 * @description: 归一化出文章的逻辑高亮主题 key（沿用后台字段取值，无数据迁移）。
 * 优先级：文章 fields.highlightTheme（非空）→ 文章主题映射的默认高亮 → juejin。
 * @param {*} $that
 * @return string
 */
function getArticleHighlightTheme($that)
{
    global $defaultMarkdownThemeHighlightMap;
    $fields = parseFields($that->fields);
    $articleTheme = getArticleTheme($that);
    $highlightTheme = isset($fields['highlightTheme']) ? (string) $fields['highlightTheme'] : '';
    if ($highlightTheme === '') {
        $highlightTheme = array_key_exists($articleTheme, $defaultMarkdownThemeHighlightMap)
            ? $defaultMarkdownThemeHighlightMap[$articleTheme]
            : 'juejin';
    }

    return $highlightTheme;
}

/**
 * @description: 把成对的 \(...\) 与 \[...\] 公式片段替换为简短占位标记，规避 HyperDown 把前导反斜杠当转义符吞掉。
 * 这些片段之后由 markMathBlocksInHtml() 在解析后还原为真实定界符文本，KaTeX 才能识别。
 * @param string $markdown Markdown 原文
 * @param array $map 出参：占位标记 => 原始公式片段
 * @param int $seed 出参：占位序号（多次调用时保证唯一）
 * @return string 替换后的 Markdown 原文
 */
function maskMathDelimiters($markdown, &$map, &$seed)
{
    if (!is_string($markdown) || $markdown === '' || strpos($markdown, chr(92)) === false) {
        return (string) $markdown;
    }

    $back = chr(92);
    foreach (array('()', '[]') as $pair) {
        $left = substr($pair, 0, 1);
        $right = substr($pair, 1, 1);
        $open = $back . $left;
        $close = $back . $right;
        $from = 0;
        while (($start = strpos($markdown, $open, $from)) !== false) {
            $cursor = $start + strlen($open);
            $end = -1;
            while (($found = strpos($markdown, $close, $cursor)) !== false) {
                if ($found > 0 && substr($markdown, $found - 1, 1) === $back) {
                    $cursor = $found + strlen($close);
                    continue;
                }
                $end = $found;
                break;
            }
            if ($end < 0) {
                break;
            }
            $fragment = substr($markdown, $start, $end + strlen($close) - $start);
            $key = "\x01JJMATH" . ($seed++) . "\x00";
            $map[$key] = $fragment;
            $markdown = substr_replace($markdown, $key, $start, strlen($fragment));
            $from = $start + strlen($key);
        }
    }

    return $markdown;
}

/**
 * @description: 把 HTML 中的公式占位标记替换回 \left...\right 文本。
 * @param string $html 解析后的正文 HTML
 * @param array $map maskMathDelimiters() 生成的映射
 * @return string
 */
function restoreMathDelimiters($html, $map)
{
    if (!is_string($html) || empty($map)) {
        return $html;
    }

    return str_replace(array_keys($map), array_values($map), $html);
}

/**
 * @description: 记录文章渲染前的 Markdown 原文，供增强检测使用。
 * 同时把公式定界符替换成占位符写回 Typecho 内部行数据，解析后再由 renderMarkdownEnhancementAttrs() 侧统一还原。
 * 只在单页/独立页生效；列表页无需增强能力，也不做这些处理。
 * @param Widget_Abstract $archive
 * @return void
 */
function rememberMarkdownSource($archive)
{
    if (!isset($archive) || !is_object($archive)) {
        return;
    }

    // themeInit 阶段 ->content 已经是解析后的 HTML；真正的 Markdown 原文只在内部行数据里
    $raw = '';
    try {
        $rowProperty = new ReflectionProperty($archive, 'row');
        $rowProperty->setAccessible(true);
        $row = $rowProperty->getValue($archive);
        if (is_array($row) && isset($row['text']) && is_string($row['text'])) {
            $raw = (string) $row['text'];
        }
    } catch (ReflectionException $error) {
        $raw = '';
    }

    if ($raw === '' || strpos($raw, '<!--markdown-->') !== 0 || strpos($raw, chr(92)) === false) {
        return;
    }

    $seed = 0;
    $map = array();
    $masked = maskMathDelimiters($raw, $map, $seed);

    $archive->_markdownSource = restoreMathDelimiters(substr($masked, 15), $map);
    // 直接把掩码版内容转换为 HTML，再通过 __set 回填到当前对象，确保模板读到的 content 一定带占位符
    $converted = \Utils\Markdown::convert(substr($masked, 15));
    if (is_string($converted)) {
        try {
            $archive->content = $converted;
        } catch (Throwable $error) {
            // 回填失败时退化为普通渲染：\( \) / \[ \] 会显示为缺反斜杠的原文，正文仍可读
        }
    }

    global $jjMathMaskMap;
    $jjMathMaskMap = array_merge(is_array($jjMathMaskMap ?? null) ? $jjMathMaskMap : array(), $map);
}

/**
 * @description: 读取 rememberMarkdownSource() 保存的 Markdown 原文。
 * @param mixed $that 当前页面对象
 * @return string 拿不到原文时回退到 content，最终回退空串
 */
function getMarkdownSource($that)
{
    if (is_object($that)) {
        if (property_exists($that, '_markdownSource') && is_string($that->_markdownSource)) {
            return $that->_markdownSource;
        }
        if (property_exists($that, 'content') && is_string($that->content)) {
            // 兼容未调用 rememberMarkdownSource() 的场景（例如 markdown 模块被单独引入）
            return $that->content;
        }
    }
    return '';
}

/**
 * @description: 清理单个 Mermaid 代码块的原始定义文本。
 * 输入是 <code> 的 innerHTML（HighDown 保留源码并把标记转义），输出还原后的图表源码。
 * @param {string} $inner <code> 元素的 innerHTML
 * @return {string|null} 清理后的源码；空块返回 null
 */
function extractMermaidBlock($inner)
{
    // 相关比较常量全部由字符拼装，避免 PHP 把源码中的关闭标签当作语法结束
    $q = chr(63);
    $lt = chr(60);
    $gt = chr(62);
    $decoded = trim(html_entity_decode((string) $inner, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($decoded === '') {
        return null;
    }
    if (strpos($decoded, pack('H*', 'EFBBBF')) === 0) {
        $decoded = substr($decoded, 3);
    }
    $ltrimmed = ltrim($decoded);
    $head = $lt . $q . chr(120) . chr(109) . 'l';
    if (substr($ltrimmed, 0, 5) === $head) {
        $end = strpos($ltrimmed, $q . $gt);
        if ($end !== false) {
            $decoded = ltrim(substr($ltrimmed, $end + 2));
        }
    }
    $cleaned = trim((string) $decoded);
    return $cleaned === '' ? null : $cleaned;
}

/**
 * @description: 收集文章中所有 Mermaid 代码块的原始定义文本，作为 data-mermaid-source 属性输出。
 * class~="x" 语义为「空格分隔词之一」，因此一次匹配同时覆盖 language-mermaid / lang-mermaid；
 * 数组下标与前端 querySelectorAll 的顺序严格一致（原文一次给足，前端不再解析 DOM）。
 * @param {string} $html 解析后的 HTML
 * @return {string|null} JSON 数组字符串；无 Mermaid 时返回 null
 */
function collectMermaidSources($html)
{
    if (!is_string($html) || $html === '' || stripos($html, 'mermaid') === false) {
        return null;
    }

    $sources = array();
    $hasRenderableSource = false;
    $pattern = '/<pre\b[^>]*>\s*<code\b[^>]*class=(["\'])[^"\']*(?:language|lang)-mermaid[^"\']*\1[^>]*>(.*?)<\/code>\s*<\/pre>/is';
    if (preg_match_all($pattern, $html, $matches)) {
        foreach ((array) $matches[2] as $inner) {
            $source = extractMermaidBlock($inner);
            if ($source === null) {
                $sources[] = '';
                continue;
            }
            $sources[] = $source;
            $hasRenderableSource = true;
        }
    }

    return !$hasRenderableSource ? null : json_encode($sources, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * @description: 判断单行原文中是否存在成对的行内 $...$
 * 逐字符扫描：奇数位 "$" 视为起始、偶数位视为结束；被反斜杠转义的字符（含 \$ ）一律跳过，
 * 避免 "$5 and $9" 这类货币写法或孤立 "$" 造成误判；定界符之间必须是可见文本。
 * @param {string} $text 单行文本
 * @return {bool}
 */
function hasPairedInlineMath($text)
{
    $back = chr(92);
    $openAt = -1;
    $length = strlen((string) $text);
    for ($index = 0; $index < $length; $index++) {
        if (substr($text, $index, 1) === $back) {
            $index++;
            continue;
        }
        if (substr($text, $index, 1) !== '$') {
            continue;
        }
        if ($openAt === -1) {
            $openAt = $index;
            continue;
        }
        if (trim(substr($text, $openAt + 1, $index - $openAt - 1)) !== '') {
            return true;
        }
        $openAt = -1;
    }
    return false;
}

/**
 * @description: 移除 Markdown 原文中的围栏代码块与行内代码，供公式检测使用。
 * 定界符只可能出现在正文里，代码块必须保持原样交给 Shiki，避免 "$5 and $9" 之类被当成公式。
 * @param {string} $markdown Markdown 原文
 * @return {string} 仅保留正文的文本
 */
function stripMarkdownCodeForMathCheck($markdown)
{
    $markdown = (string) $markdown;
    $markdown = preg_replace('/`{3,}[^\r\n`]*\R.*?\R?`{3,}/s', ' ', $markdown);
    if (!is_string($markdown)) {
        return '';
    }

    return preg_replace('/`+[^`\r\n]*`+/', ' ', $markdown) ?? $markdown;
}

/**
 * @description: 判断原文中是否包含数学公式（行内或块级）。
 *  - 行内：$...$ 与 \\(...\\)，按行判定，防止跨段落误配
 *  - 块级：$$...$$ 与 \\[...\\] 允许跨行；单对定界符内容上限 2MB，避免恶意长文本回溯
 * 注意 HyperDown 会把 "单个反斜杠 + 标点" 的反斜杠吞掉，所以 \( \) 需写成 \\( \\)、\[ \] 需写成 \\[ \\] 才能保留到前端；
 * 因此检测只认「双反斜杠」形式，单反斜杠写法不作为增强依据，避免加载 KaTeX 后仍无公式可渲染。
 * 检测前会剔除代码块，避免代码里的 $ 触发误判。
 * 反斜杠相关常量全部由 chr(92) 拼装，源文件内不出现连续反斜杠字面。
 * @param {string} $markdown Markdown 原文
 * @return {bool}
 */
function hasMathFormula($markdown)
{
    $markdown = stripMarkdownCodeForMathCheck((string) $markdown);
    $back = chr(92);
    if ($markdown === '' || (strpos($markdown, '$') === false && strpos($markdown, $back) === false)) {
        return false;
    }

    // 行内按行判定（含代码块的正文；代码已剔除）
    $lines = preg_split('/\R/', $markdown);
    foreach (is_array($lines) ? $lines : array($markdown) as $line) {
        if (hasPairedInlineMath((string) $line)) {
            return true;
        }
    }

    // 反斜杠定界符 \( \) 与 \[ \]（解析前会被掩码保护，因此按单成员判断）
    foreach (array('[', '(') as $left) {
        $right = $left === '[' ? ']' : ')';
        $openToken = $back . $left;
        $closeToken = $back . $right;
        $from = 0;
        while (($start = strpos($markdown, $openToken, $from)) !== false) {
            $end = strpos($markdown, $closeToken, $start + 2);
            if ($end === false) {
                break;
            }
            if ($end - $start <= 2097152) {
                return true;
            }
            $from = $end + 2;
        }
    }

    // 块级 $$...$$
    if (strpos($markdown, '$$') !== false && preg_match('/\$\$\X+?\$\$/', $markdown) === 1) {
        return true;
    }

    return false;
}

/**
 * @description: 统一检测文章是否需要 Markdown 增强（数学公式 / Mermaid）。
 * 结果只用于决定是否加载对应前端模块，不落库、不做后台配置项。
 * @param string $html 解析后的正文 HTML
 * @param string $markdown Markdown 原文（可选，缺省时用 html 兜底检测 Mermaid）
 * @return array{math:bool,mermaid:bool}
 */
function detectMarkdownEnhancements($html, $markdown = '')
{
    $math = hasMathFormula(is_string($markdown) && $markdown !== '' ? $markdown : strip_tags((string) $html));
    $mermaid = collectMermaidSources($html) !== null;

    return array('math' => $math, 'mermaid' => $mermaid);
}

/**
 * @description: 渲染增强标记：把需要启用的能力写成 data-* 属性。
 * 无对应能力时不输出该属性，避免在普通文章上附加额外状态。
 * @param array{math:bool,mermaid:bool} $enhancements detectMarkdownEnhancements() 的结果
 * @param string|null $mermaidSources collectMermaidSources() 的结果
 * @return void
 */
function renderMarkdownEnhancementAttrs($enhancements, $mermaidSources = null)
{
    if (!empty($enhancements['math'])) {
        echo ' data-enhance-math="true"';
    }
    if (!empty($enhancements['mermaid'])) {
        echo ' data-enhance-mermaid="true"';
    }
    if (is_string($mermaidSources) && $mermaidSources !== '' && $mermaidSources !== 'null') {
        echo ' data-mermaid-source="' . headEscape($mermaidSources) . '"';
    }
}

/**
 * @description: 获取用户组
 * @Date: 2023-03-23 05:10:27
 * @Author: mulingyuer
 */
function getGroup($uid = 0)
{
    $db = Typecho_Db::get();
    $prow = $db->fetchRow($db->select('group')->from('table.users')->where('uid = ?', $uid));
    $group = $prow['group'];
    if (empty($group)) {
        $group = 'visitor';
    }

    return $group;
}

/**
 * @description: 中文转义用户组
 * @param {*} $uid 用户id
 * @Date: 2023-03-23 05:09:12
 * @Author: mulingyuer
 */
function chineseUserGroup($uid = null)
{
    $userGroup = getGroup($uid);
    $zhUserGroup;
    switch ($userGroup) {
        case 'administrator':
            $zhUserGroup = '博主';
            break;
        case 'editor':
            $zhUserGroup = '编辑';
            break;
        case 'contributor':
            $zhUserGroup = '贡献者';
            break;
        case 'subscriber':
            $zhUserGroup = '粉丝';
            break;
        default:
            $zhUserGroup = '访客';
    }

    if (empty($zhUserGroup)) {
        $zhUserGroup = '未知用户';
    }
    return $zhUserGroup;
}

/**
 * 增加浏览次数
 * 使用方法: 在<code>themeInit</code>函数中添加代码
 * <pre>if($archive->is('single') || $archive->is('page')){ viewsCounter($archive);}</pre>
 *
 * @param Widget_Archive $widget
 * @return boolean
 */

function viewsCounter($widget, $field = 'views')
{
    if (!($widget instanceof Widget_Archive) || empty($widget->cid)) {
        return false;
    }

    $cid = intval($widget->cid);
    $field = strval($field);
    $fieldValue = intval(articleViews(
        $widget,
        '%d',
        '%d',
        '%d',
        true,
        $field
    ));

    $rawRecords = Typecho_Cookie::get('__typecho_' . $field);
    $fieldRecords = array();

    if (is_string($rawRecords) && $rawRecords !== '') {
        foreach (explode(',', $rawRecords) as $recordCid) {
            $recordCid = intval($recordCid);
            if ($recordCid > 0) {
                $fieldRecords[] = $recordCid;
            }
        }
    }

    if (in_array($cid, $fieldRecords, true)) {
        return false;
    }

    $fieldValue++;
    if (!jjSaveContentStrField($cid, $field, $fieldValue)) {
        return false;
    }

    // Typecho 会缓存 $widget->fields；同步缓存，使当前请求直接显示递增后的值。
    $widgetFields = $widget->fields;
    if (is_object($widgetFields) && $widgetFields instanceof ArrayAccess) {
        $widgetFields[$field] = strval($fieldValue);
    }

    // 仅保留最近 100 条，避免 Cookie 无限增长。
    $fieldRecords = array_values(array_filter(
        $fieldRecords,
        function ($recordCid) use ($cid) {
            return $recordCid !== $cid;
        }
    ));
    $fieldRecords[] = $cid;
    Typecho_Cookie::set(
        '__typecho_' . $field,
        implode(',', array_slice($fieldRecords, -100))
    );

    return true;
}

/**
 * @description: 获取浏览器信息
 * @param {*} $agent 浏览器信息
 * @Date: 2023-03-24 13:33:39
 * @Author: mulingyuer
 */
function getBrowser($agent)
{
    $outputer = '';
    $version = '';

    if (preg_match('/MSIE\s([^\s|;]+)/i', $agent, $regs)) {
        $outputer = 'Internet Explore';
    } elseif (preg_match('/FireFox\/([^\s]+)/i', $agent, $regs)) {
        $outputer = 'FireFox';
    } elseif (preg_match('/Maxthon([\d]*)\/([^\s]+)/i', $agent, $regs)) {
        $outputer = 'MicroSoft Edge';
    } elseif (preg_match('#360([a-zA-Z0-9.]+)#i', $agent, $regs)) {
        $outputer = '360 Fast Browser';
    } elseif (preg_match('/Edge([\d]*)\/([^\s]+)/i', $agent, $regs)) {
        $outputer = 'MicroSoft Edge';
    } elseif (preg_match('/UC/i', $agent)) {
        $outputer = 'UC Browser';
    } elseif (preg_match('/QQ/i', $agent, $regs) || preg_match('/QQ Browser\/([^\s]+)/i', $agent, $regs)) {
        $outputer = 'QQ Browser';
    } elseif (preg_match('/UBrowser/i', $agent, $regs)) {
        $outputer = 'UC Browser';
    } elseif (preg_match('/Opera[\s|\/]([^\s]+)/i', $agent, $regs)) {
        $outputer = 'Opera';
    } elseif (preg_match('/Chrome([\d]*)\/([^\s]+)/i', $agent, $regs)) {
        $outputer = 'Google Chrome';
    } elseif (preg_match('/safari\/([^\s]+)/i', $agent, $regs)) {
        $outputer = 'Safari';
    } else {
        $outputer = 'Google Chrome';
    }
    echo $outputer;
}

/**
 * @description: 获取操作系统信息
 * @param {*} $agent 浏览器信息
 * @Date: 2023-03-24 13:34:12
 * @Author: mulingyuer
 */
function getOs($agent)
{
    $os = false;
    if (preg_match('/win/i', $agent)) {
        if (preg_match('/nt 6.0/i', $agent)) {
            $os = 'Windows Vista';
        } elseif (preg_match('/nt 6.1/i', $agent)) {
            $os = 'Windows 7';
        } elseif (preg_match('/nt 6.2/i', $agent)) {
            $os = 'Windows 8';
        } elseif (preg_match('/nt 6.3/i', $agent)) {
            $os = 'Windows 8.1';
        } elseif (preg_match('/nt 5.1/i', $agent)) {
            $os = 'Windows XP';
        } elseif (preg_match('/nt 10.0/i', $agent)) {
            $os = 'Windows 10';
        } else {
            $os = 'Windows X64';
        }
    } elseif (preg_match('/android/i', $agent)) {
        if (preg_match('/android 9/i', $agent)) {
            $os = 'Android Pie';
        } elseif (preg_match('/android 8/i', $agent)) {
            $os = 'Android Oreo';
        } else {
            $os = 'Android';
        }
    } elseif (preg_match('/ubuntu/i', $agent)) {
        $os = 'Ubuntu';
    } elseif (preg_match('/linux/i', $agent)) {
        $os = 'Linux';
    } elseif (preg_match('/iPhone/i', $agent)) {
        $os = 'iPhone';
    } elseif (preg_match('/mac/i', $agent)) {
        $os = 'MacOS';
    } elseif (preg_match('/fusion/i', $agent)) {
        $os = 'Android';
    } else {
        $os = 'Linux';
    }
    echo $os;
}

/**
 * @description: 转换千分位分隔符
 * @param {*} $val
 * @Date: 2023-07-09 15:48:57
 * @Author: mulingyuer
 */
function numFormatSeparator($val)
{
    $num = floatval($val);
    return number_format($num);
}

/**
 * @description: 单位转w
 * @param {*} $val
 * @Date: 2023-07-09 18:11:38
 * @Author: mulingyuer
 */
function numUnitConversion($val)
{
    $num = floatval($val);
    if ($num >= 10000) {
        $num = floor($num / 1000) / 10;
        if (fmod($num, 1) == 0) {
            $num = intval($num);
        }
        return $num . 'w';
    }
    return $num;
}

/**
 * 通过反射获取内部变量
 *
 * @param mixed $object
 * @param string $name
 * @return mixed
 * @throws ReflectionException
 */
function reflectGetValue($object, $name)
{
    $reflect = new ReflectionClass($object);
    $property = $reflect->getProperty($name);
    $property->setAccessible(true);
    return $property->getValue($object);
}

/** 设置置顶文章 */
function pushStickyArticles($archive)
{
    $options = Helper::options();
    $cidString = (string) $options->stickyCidList;
    $parts = preg_split('/[,，]/u', $cidString);
    $seenCidMap = array();
    $cidList = array();

    foreach ($parts ?: array() as $part) {
        $cid = trim($part);

        if ($cid === '' || !ctype_digit($cid) || (int) $cid <= 0) {
            continue;
        }

        $cid = (int) $cid;
        if (isset($seenCidMap[$cid])) {
            continue;
        }

        $seenCidMap[$cid] = true;
        $cidList[] = $cid;
    }

    if (empty($cidList)) {
        return;
    }

    $isFirstPage = (int) $archive->getCurrentPage() === 1;
    $db = Typecho_Db::get();
    $fields = $isFirstPage
        ? array(
            'table.contents.cid',
            'table.contents.title',
            'table.contents.slug',
            'table.contents.created',
            'table.contents.modified',
            'table.contents.text',
            'table.contents.order',
            'table.contents.authorId',
            'table.contents.template',
            'table.contents.type',
            'table.contents.status',
            'table.contents.password',
            'table.contents.commentsNum',
            'table.contents.allowComment',
            'table.contents.allowPing',
            'table.contents.allowFeed',
            'table.contents.parent',
        )
        : array('table.contents.cid');

    $query = $db->select(...$fields)
        ->from('table.contents')
        ->where('table.contents.cid IN ?', $cidList)
        ->where('table.contents.type = ?', 'post')
        ->where('table.contents.status = ?', 'publish')
        ->where('table.contents.created < ?', $options->time)
        ->where('table.contents.password IS NULL OR table.contents.password = ?', '');

    $rows = $db->fetchAll($query);
    $validCidMap = array();
    $articleMap = array();

    foreach ($rows as $row) {
        $cid = (int) $row['cid'];
        if (!isset($seenCidMap[$cid])) {
            continue;
        }

        $validCidMap[$cid] = true;
        if ($isFirstPage) {
            $articleMap[$cid] = $row;
        }
    }

    // 挂在 parameter 持久配置上：Widget 的普通属性写入 $row，会被后续 push() 覆盖
    $archive->parameter->stickyCidMap = $validCidMap;

    if (!$isFirstPage || empty($validCidMap)) {
        return;
    }

    $stickyCidTag = $options->stickyCidTag;
    $customTag = !empty($stickyCidTag) ? (string) $stickyCidTag : '';

    foreach ($cidList as $cid) {
        if (!isset($articleMap[$cid])) {
            continue;
        }

        $cidArticle = $articleMap[$cid];
        // 仅供文章卡片识别主动压入的置顶实例，不参与 HTML 输出
        $cidArticle['isStickyArticle'] = true;
        $cidArticle['sticky'] = $customTag !== ''
            ? $customTag
            : '<span class="article-card-sticky-tag">置顶</span>';

        $archive->push($cidArticle);
    }
}

/**
 * @description: 把后台配置的文章 cid 列表规范化为前 N 个去重正整数。
 * 兼容全角逗号、空白、前后缀杂字符；非法项与重复项直接丢弃，不创建 Widget。
 * @param {string} $cidStr 后台配置的原始 cid 字符串
 * @param {int} $limit 最多返回数量
 * @return {array<int>} 去重后的正整数 cid 列表
 */
function normalizeRecommendedArticleCids($cidStr, $limit = 3)
{
    if (!is_string($cidStr) || $cidStr === '') {
        return array();
    }

    $parts = preg_split('/[,，]/u', $cidStr);
    if (!is_array($parts)) {
        return array();
    }

    $cids = array();
    $seen = array();
    foreach ($parts as $part) {
        $cid = trim((string) $part);
        if ($cid === '' || !ctype_digit($cid)) {
            continue;
        }
        $cid = (int) $cid;
        if ($cid <= 0 || isset($seen[$cid])) {
            continue;
        }
        $seen[$cid] = true;
        $cids[] = $cid;
        if (count($cids) >= $limit) {
            break;
        }
    }

    return $cids;
}

/**
 * @description: 校验通用链接协议，只放行带有效 host 的 http/https 地址。
 * @param {mixed} $url 待校验地址
 * @return {bool}
 */
function isSafeHttpUrl($url)
{
    if (!is_string($url)) {
        return false;
    }
    $url = trim($url);
    if ($url === '') {
        return false;
    }

    // 拒绝空白字符、控制字符、引号和尖括号，避免破坏属性或注入换行
    if (preg_match('/[\x00-\x20\x7f-\x9f<>"\']/', $url) === 1) {
        return false;
    }

    $parts = parse_url($url);
    if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }

    $scheme = strtolower((string) $parts['scheme']);

    return $scheme === 'http' || $scheme === 'https';
}

/**
 * @description: 校验 HTTP(S) 地址是否与当前站点基址同源
 * @param {mixed} $url 待校验地址
 * @param {mixed} $siteBase 站点基址
 * @return {bool}
 */
function isSafeSameSiteUrl($url, $siteBase)
{
    if (!isSafeHttpUrl($url) || !isSafeHttpUrl($siteBase)) {
        return false;
    }

    $urlParts = parse_url($url);
    $baseParts = parse_url($siteBase);
    if (!is_array($urlParts) || !is_array($baseParts)) {
        return false;
    }

    $scheme = strtolower((string) $urlParts['scheme']);
    $baseScheme = strtolower((string) $baseParts['scheme']);
    $host = strtolower((string) $urlParts['host']);
    $baseHost = strtolower((string) $baseParts['host']);
    $port = isset($urlParts['port']) ? (int) $urlParts['port'] : ($scheme === 'https' ? 443 : 80);
    $basePort = isset($baseParts['port']) ? (int) $baseParts['port'] : ($baseScheme === 'https' ? 443 : 80);

    return $scheme === $baseScheme && $host === $baseHost && $port === $basePort;
}

/**
 * @description: 校验图片地址协议，复用通用链接校验，只放行 http/https。
 * @param {string} $url 图片地址
 * @return {bool}
 */
function isSafeImageUrl($url)
{
    return isSafeHttpUrl($url);
}

/** 获取首页与文章详情页共用右侧推荐文章列表 */
function getHomeRecommendedArticleList()
{
    // 请求级缓存：同一请求内多次调用不重复读取配置与文章
    static $cached = array();

    $cidStr = Helper::options()->homeRecommendedArticleCidList;
    $cacheKey = is_string($cidStr) ? $cidStr : '';
    if (array_key_exists($cacheKey, $cached)) {
        return $cached[$cacheKey];
    }

    // 文章数组
    $articles = array();

    // 是否配置了cid
    if (empty($cidStr) || is_null($cidStr)) {
        return $cached[$cacheKey] = $articles;
    }

    // 规范化：去空格、仅正整数、去重、最多 3 个
    $cidList = normalizeRecommendedArticleCids($cidStr, 3);
    if (empty($cidList)) {
        return $cached[$cacheKey] = $articles;
    }

    // 开始获取文章：无效项跳过并继续，不提前结束
    foreach ($cidList as $cid) {
        $cidArticle = Helper::widgetById('Contents', $cid);
        // widgetById 查不到内容时仍返回 Widget 对象，必须用 have() 判断是否有文章
        if (empty($cidArticle) || !$cidArticle->have()) {
            continue;
        }
        // 仅限定内容类型为文章，避免独立页进入推荐；草稿 / 私密 / 隐藏 / 回收站等状态一律不过滤
        if (isset($cidArticle->type) && $cidArticle->type !== 'post') {
            continue;
        }

        // 与首页文章卡片共用取图规则，避免 titleImg、正文首图、附件首图等来源各自维护
        $thumb = articleThumbnail($cidArticle);
        $thumb = is_string($thumb) ? trim($thumb) : '';
        if ($thumb !== '' && !isSafeImageUrl($thumb)) {
            $thumb = '';
        }

        $articles[] = array(
            'cid' => (int) $cidArticle->cid,
            'title' => (string) $cidArticle->title,
            'permalink' => (string) $cidArticle->permalink,
            'date' => (int) $cidArticle->created,
            'thumb' => $thumb,
        );
    }

    return $cached[$cacheKey] = $articles;
}

/**
 * @description: 把 class / target / rel 这类空白分隔的白名单 token 去重合并，保持首次出现顺序。
 * 值里出现引号、尖括号、反斜杠等非安全字符时整段丢弃，只接受白名单 token。
 * @param {array<string>} $parts 若干原始值片段
 * @return {string} 合并结果；没有可信内容时返回空串
 */
function mergeWhiteListTokens(array $parts)
{
    $seen = array();
    foreach ($parts as $part) {
        if (!is_string($part)) {
            continue;
        }
        $tokens = preg_split('/\s+/', trim($part));
        foreach (is_array($tokens) ? $tokens : array() as $token) {
            // 字母数字与有限符号（覆盖 _blank、noopener、task-list-item 等）
            if ($token !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $token)) {
                $seen[$token] = true;
            }
        }
    }

    return $seen === array() ? '' : implode(' ', array_keys($seen));
}

/**
 * @description: 读取HTML元素的class属性值。
 * @param {string} $tag 元素开始标签
 * @return {string} class 值（不存在时为空串）
 */
function getTagClassValue($tag)
{
    if (preg_match('/\bclass\s*=\s*"([^"]*)"/i', (string) $tag, $match)) {
        return $match[1];
    }
    if (preg_match("/\bclass\s*=\s*'([^']*)'/i", (string) $tag, $match)) {
        return $match[1];
    }

    return '';
}

/**
 * 读取元素开始标签中的双引号或单引号属性。
 * @param {string} $tag
 * @param {string} $name
 * @return {string|null} 属性不存在时返回 null
 */
function getTagAttributeValue($tag, $name)
{
    $tag = (string) $tag;
    $name = preg_quote((string) $name, '/');
    if (preg_match('/\b' . $name . '\s*=\s*"([^"]*)"/i', $tag, $match)) {
        return $match[1];
    }
    if (preg_match("/\b" . $name . "\s*=\s*'([^']*)'/i", $tag, $match)) {
        return $match[1];
    }

    return null;
}

/**
 * @description: 判断元素开始标签是否已存在某属性（不关心取值）。
 * 支持大小写不敏感、单/双引号、无引号与布尔式裸属性；属性值为空同样视为已存在。
 * @param {string} $tag 元素开始标签
 * @param {string} $name 属性名
 * @return {bool}
 */
function hasTagAttribute($tag, $name)
{
    $tag = (string) $tag;
    $name = preg_quote((string) $name, '/');
    // 属性名后必须紧跟 空白 / = / 标签结束，避免把 srcset 当成 src
    $pattern = '/\b' . $name . '\s*(?:=|\/?>|\s)/i';

    return preg_match($pattern, $tag) === 1;
}

/**
 * @description: 在元素开始标签上设置属性（存在则整段替换，不存在则插入到标签名之后）。
 * 仅写入合并后的可信值，不做富文本拼接。
 * @param {string} $tag 元素开始标签
 * @param {string} $name 属性名（小写）
 * @param {string} $value 已过滤的属性值
 * @return {string}
 */
function setTagAttributeValue($tag, $name, $value)
{
    $tag = (string) $tag;
    if ($value !== '') {
        $quotedPattern = '/\s*\b' . preg_quote($name, '/') . '\s*=\s*(?:"[^"]*"|\'[^\']*\')/i';
        $attributePattern = '/\s*\b' . preg_quote($name, '/') . '\s*(?:=|\/?>|\s)/i';
        if (preg_match($quotedPattern, $tag)) {
            $tag = preg_replace($quotedPattern, ' ' . $name . '="' . $value . '"', $tag);
        } elseif (preg_match($attributePattern, $tag)) {
            // 无引号值 / 布尔式属性：视为已设置，保留原样不重复添加
        } else {
            // 自闭合与成对标签都在标签名后插入
            $tag = preg_replace('/^(<\w+)/i', '$1 ' . $name . '="' . $value . '"', $tag);
        }
    }

    return is_string($tag) ? $tag : (string) $tag;
}

/**
 * @description: 判断 href 是否为需要按外链处理的 http(s) 链接（跨站）。
 * 站内（同 host）、锚点、相对路径、mailto:/tel: 等协议一律不算外链。
 * @param {string} $href
 * @param {string} $selfHost 站点 host（小写，可为空）
 * @return {bool}
 */
function isMarkdownExternalHref($href, $selfHost)
{
    $href = trim((string) $href);
    if ($href === '') {
        return false;
    }

    $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    // 先按 RFC 形式识别 scheme；parse_url() 会把 tel:123 误判成 host=port
    $scheme = '';
    if (preg_match('/^([A-Za-z][A-Za-z0-9+.\-]*):/', $href, $match)) {
        $scheme = strtolower($match[1]);
    }
    if ($scheme !== '' && $scheme !== 'http' && $scheme !== 'https') {
        return false;
    }

    $parts = parse_url($href);
    if (!is_array($parts)) {
        return false;
    }

    $host = isset($parts['host']) ? strtolower((string) $parts['host']) : '';
    if ($host === '') {
        return false;
    }
    if ($selfHost === '') {
        return true;
    }

    return $host !== strtolower((string) $selfHost);
}

/**
 * @description: 格式化正文中的外链：为跨站 http(s) 链接补齐 target="_blank" 与 rel="noopener noreferrer"。
 * 复用前面已经存在的 <a> 标签，只增删自己负责的两个属性；已有 rel 的其他值会保留去重合并。
 * 站内链接、锚点、相对路径、mailto:/tel: 等行为完全不变。
 * @param {string} $html 解析后的正文 HTML
 * @return {string}
 */
function formatMarkdownExternalLinks($html)
{
    $html = (string) $html;
    if (stripos($html, '<a') === false) {
        return $html;
    }

    $selfHost = '';
    $siteUrl = Helper::options()->siteUrl;
    if (is_string($siteUrl) && $siteUrl !== '') {
        $host = parse_url($siteUrl, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            $selfHost = strtolower($host);
        }
    }

    $result = preg_replace_callback(
        '/<a\b[^>]*>/i',
        function ($matches) use ($selfHost) {
            $tag = (string) $matches[0];
            $href = getTagAttributeValue($tag, 'href');
            if ($href === null || !isMarkdownExternalHref($href, $selfHost)) {
                return $tag;
            }

            $target = getTagAttributeValue($tag, 'target');
            if ($target === null) {
                $tag = setTagAttributeValue($tag, 'target', '_blank');
                $target = '_blank';
            }

            if (strtolower(trim($target)) === '_blank') {
                $rel = mergeWhiteListTokens(
                    array(
                        getTagAttributeValue($tag, 'rel') ?: '',
                        'noopener',
                        'noreferrer'
                    )
                );
                $tag = setTagAttributeValue($tag, 'rel', $rel);
            }

            return $tag;
        },
        $html
    );

    return is_string($result) ? $result : $html;
}

/**
 * @description: 为正文 <img> 补充原生懒加载与解码属性，减少视口外图片请求。
 * 首图补 loading="eager"，其后图片补 loading="lazy"，全部图片补 decoding="async"；
 * 作者已有的 loading / decoding / fetchpriority / 尺寸 / 响应式属性一律保留，不覆盖、不重复。
 * 只匹配真实 <img> 开始标签，跳过 script / style / textarea / HTML 注释中的标签文本；不修改 src、alt、title。
 * @param {string} $html 渲染后的正文 HTML
 * @return {string} 匹配或属性处理失败时返回原输入
 */
function formatMarkdownImages($html)
{
    $html = (string) $html;
    if ($html === '' || stripos($html, '<img') === false) {
        return $html;
    }

    // 先收集需要跳过的区间：HTML 注释与 script/style/textarea 原始文本，其中的 <img 只是文本
    $skipRanges = array();
    if (preg_match_all('/<!--.*?-->|<\s*(script|style|textarea)\b[^>]*>.*?<\s*\/\s*\1\s*>/is', $html, $skipMatches, PREG_OFFSET_CAPTURE)) {
        foreach ($skipMatches[0] as $skip) {
            if (is_array($skip) && isset($skip[1], $skip[0])) {
                $skipRanges[] = array((int) $skip[1], (int) $skip[1] + strlen((string) $skip[0]));
            }
        }
    }
    $isInSkipRange = function ($position) use ($skipRanges) {
        foreach ($skipRanges as $range) {
            if ($position >= $range[0] && $position < $range[1]) {
                return true;
            }
        }
        return false;
    };

    // 精确匹配 img 开始标签：引号内的 > 不算结束，标签不会被截断或跨标签误匹配
    $pattern = '/<img\s+(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>?/i';
    $output = '';
    $offset = 0;
    $imageIndex = 0;
    while (preg_match($pattern, $html, $matches, PREG_OFFSET_CAPTURE, $offset)) {
        $tag = (string) $matches[0][0];
        $position = (int) $matches[0][1];
        $output .= substr($html, $offset, $position - $offset);

        if (!$isInSkipRange($position)) {
            if (!hasTagAttribute($tag, 'loading')) {
                $tag = setTagAttributeValue($tag, 'loading', $imageIndex === 0 ? 'eager' : 'lazy');
            }
            $imageIndex++;
            if (!hasTagAttribute($tag, 'decoding')) {
                $tag = setTagAttributeValue($tag, 'decoding', 'async');
            }
        }
        if (!is_string($tag)) {
            return $html;
        }

        $output .= $tag;
        $offset = $position + strlen($matches[0][0]);
    }

    return $output . substr($html, $offset);
}

/**
 * @description: 判断当前访客是否可查看 [hide] 回复可见内容。
 * 已登录用户可见；未登录时仅当存在该文章下已通过审核、且邮箱与访客 cookie 一致的评论才可见。
 * @param Widget_Abstract $archive 当前页面对象
 * @return {bool}
 */
function canViewReplyVisibleContent($archive)
{
    if (!is_object($archive)) {
        return false;
    }
    // Typecho 中 `$user` 是 Widget 的 protected 属性：模板内 include 的全局函数里 `$archive->user`
    // 只会走 __get() 而取不到该属性（isset/null 合并都落空），因此登录态改用核心用户组件判定。
    /** @var mixed $user */
    $user = class_exists('\\Widget\\User') ? \Widget\User::alloc() : null;
    if (is_object($user) && method_exists($user, 'hasLogin') && $user->hasLogin()) {
        return true;
    }

    if (!is_object($archive)) {
        return false;
    }

    // cid 与 remember 由归档对象自身提供（模板作用域内可用）；缺失时回退请求参数 / cookie
    $cid = intval($archive->parameter->cid ?? $archive->cid ?? $archive->request->cid ?? 0);
    if ($cid <= 0) {
        return false;
    }
    /** @var mixed $mail */
    $mail = method_exists($archive, 'remember')
        ? $archive->remember('mail', true)
        : \Typecho\Cookie::get('__typecho_remember_mail');
    if (!is_string($mail) || $mail === '') {
        return false;
    }

    $db = Typecho_Db::get();
    $row = $db->fetchRow(
        $db->select()->from('table.comments')
            ->where('cid = ?', $cid)
            ->where('mail = ?', $mail)
            ->where('status = ?', 'approved')
            ->limit(1)
    );

    return !empty($row);
}

/**
 * @description: 渲染 [hide] 回复可见短代码。
 * 只处理闭合的 [hide]...[/hide]：可见时去掉标记保留内部 HTML；不可见时替换为固定提示 DOM。
 * @param {string} $html 正文 HTML
 * @param {bool} $canView 是否可见
 * @return {string}
 */
function renderReplyVisibleContent($html, $canView)
{
    $html = (string) $html;
    if ($html === '' || strpos($html, '[hide]') === false) {
        return $html;
    }
    $hidePattern = "/\[hide\](?:<br\s*\/?>)?(.*?)\[\/hide\]/is";

    if ($canView) {
        $result = preg_replace($hidePattern, '$1', $html);
    } else {
        $result = preg_replace(
            $hidePattern,
            '<div class="respond-visible">此处内容已隐藏<a  href="#comments">回复</a>后方可阅读。</div>',
            $html
        );
    }

    return is_string($result) ? $result : $html;
}

/**
 * @description: todoList 格式化：把列表项开头的 [ ] / [x] 转成只读复选框。
 * 只处理解析后 <li> 的第一个文本位置，不碰正文、代码块与属性中的同类文本；
 * 已有 class 保持不变（task-list-item / contains-task-list 追加而不覆盖）。
 * @param {*} $html
 * @Date: 2024-04-27 15:21:07
 * @Author: mulingyuer
 */
function todoListFormatted($html)
{
    $openBox = '<input type="checkbox" disabled/>';
    $checkedBox = '<input type="checkbox" checked disabled/>';
    $html = (string) $html;

    // 1) 列表项开头的 [ ] / [xX] -> 复选框，任务项加 task-list-item；标记之后紧跟的一个空白一并去掉（保持原视觉）
    $html = preg_replace_callback(
        '/(<li\b[^>]*>)\s*\[([ xX])\]\s?/',
        function ($matches) use ($checkedBox, $openBox) {
            $tag = rtrim((string) ($matches[1] ?? ''), '>');
            $box = strtolower((string) ($matches[2] ?? '')) === 'x' ? $checkedBox : $openBox;
            $class = mergeWhiteListTokens(array(getTagClassValue($tag), 'task-list-item'));
            $tag = setTagAttributeValue($tag, 'class', $class);

            return $tag . '>' . $box;
        },
        $html
    );
    if (!is_string($html)) {
        return (string) $html;
    }

    // 2) 包含任务项的 ul/ol -> contains-task-list。逐个最外层列表判定：
    //    未被处理的内部内容不再改写，避免重复扫描与嵌套列表被误标记。
    $html = (string) $html;
    $offset = 0;
    while (is_string($html) && preg_match('/<(ul|ol)\b[^>]*>|<(\/?)(ul|ol)\b[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE, $offset)) {
        $at = (int) ($m[0][1] ?? 0);
        $closing = isset($m[2][0]) && $m[2][0] === '/';
        if ($closing) {
            $offset = $at + strlen($m[0][0]);
            continue;
        }
        // 找到与之匹配的同标签结束位置（简单计数，Typecho 直出的列表结构规整）
        $depth = 1;
        $cursor = $at + strlen($m[0][0]);
        $endAt = -1;
        while ($depth > 0 && preg_match('/<\/?(?:ul|ol)\b[^>]*>/i', $html, $n, PREG_OFFSET_CAPTURE, $cursor)) {
            if (substr((string) $n[0][0], 1, 1) !== '/') {
                $depth++;
            } else {
                $depth--;
                if ($depth === 0) {
                    $endAt = (int) $n[0][1];
                }
            }
            $cursor = (int) $n[0][1] + strlen($n[0][0]);
        }
        if ($endAt < 0) {
            break;
        }
        $block = substr($html, $at, $endAt - $at);
        if (strpos($block, 'task-list-item') !== false) {
            preg_match('/<[^>]+>/i', $block, $head);
            $class = mergeWhiteListTokens(array(getTagClassValue($head[0] ?? ''), 'contains-task-list'));
            $newHead = setTagAttributeValue($head[0] ?? '', 'class', $class);
            $html = substr($html, 0, $at) . $newHead . substr($block, strlen($head[0] ?? '')) . substr($html, $endAt);
            $offset = $at + strlen($newHead);
        } else {
            $offset = $endAt;
        }
    }

    return is_string($html) ? $html : (string) $html;
}

/** 计算文章的阅读时间 */
function articleReadingTime($text)
{
    $length = mb_strlen(strip_tags($text), 'utf-8');
    // 计算阅读时间（分钟）
    $readingTime = ceil($length / 250);

    // 转换阅读时间为小时和分钟
    $hours = floor($readingTime / 60);
    $minutes = $readingTime % 60;

    if ($hours >= 24) {
        $days = floor($hours / 24);
        $hours = $hours % 24;

        if ($hours == 0) {
            return "阅读" . $days . "天";
        } else {
            return "阅读" . $days . "天" . $hours . "小时";
        }
    } else {
        if ($hours == 0) {
            return "阅读" . $minutes . "分钟";
        } elseif ($minutes == 0) {
            return "阅读" . $hours . "小时";
        } else {
            return "阅读" . $hours . "小时" . $minutes . "分钟";
        }
    }
}

// 获取后台管理页面的 URL
function getAdminUrl($page = "")
{
    // 获取 Typecho 配置选项对象
    $options = Typecho_Widget::widget('Widget_Options');
    // 获取 adminUrl 方法返回的基础 URL
    $adminUrl = $options->adminUrl;

    if (empty($page)) {
        return $adminUrl;
    }

    // 删除开头的斜线（如果有）
    if (strpos($page, '/') === 0) {
        $page = substr($page, 1);
    }
    // 删除结尾的 .php（如果有）
    if (substr($page, -4) === '.php') {
        $page = substr($page, 0, -4);
    }

    // 拼接并返回完整的 URL
    return $adminUrl . $page . ".php";
}

//主题themeInit函数
function themeInit($archive)
{
    //评论回复楼层最高999层.这个正常设置最高只有7层
    Helper::options()->commentsMaxNestingLevels = 999;
    //自动增加浏览次数
    if ($archive->is('single') || $archive->is('page')) {
        viewsCounter($archive);
    }
    // 在加工 content 之前留下 Markdown 原文，供公式 / Mermaid 检测使用
    rememberMarkdownSource($archive);
    //目录树
    if ($archive->is('single')) {
        $archive->content = addAnchorPoint($archive->content);
    }

    //点赞请求接口：文章页与独立页共用同一套逻辑
    if (($archive->is('single') || $archive->is('page')) && $archive->request->isPost() && $archive->request->is('themeAction=promo')) {
        promo($archive);
    }

    // 文章置顶：仅真正的首页文章列表（排除 Feed 与独立页作为首页）
    $isArticleIndex = $archive->is('index')
        && !$archive->is('feed')
        && in_array($archive->parameter->type, array('index', 'index_page'), true);

    if ($isArticleIndex) {
        pushStickyArticles($archive);
    }
}

/**
 * @description: 渲染通用骨架屏 DOM。
 * 布局配置说明见 src/modules/skeleton/README.md。
 * 内联 style 只承载配置传入的尺寸/间距，颜色一律走 CSS 变量。
 * @param array{selector:string, count?:int, item:array} $options
 * @return void
 */
function renderSkeleton($options)
{
    $selector = isset($options['selector']) && is_string($options['selector']) ? $options['selector'] : '';
    $count = isset($options['count']) && is_int($options['count']) && $options['count'] > 0 ? $options['count'] : 1;
    $item = isset($options['item']) && is_array($options['item']) ? $options['item'] : null;

    if ($selector === '' || $item === null) {
        return;
    }

    echo '<div class="jj-skeleton ' . htmlspecialchars($selector, ENT_QUOTES, 'UTF-8') . '">';
    for ($i = 0; $i < $count; $i++) {
        echo '<div class="jj-skeleton-item">';
        renderSkeletonBlock($item);
        echo '</div>';
    }
    echo '</div>';
}

/**
 * @description: 递归渲染单个骨架块（renderSkeleton 内部使用）
 * @param array $block 块配置
 * @return void
 */
function renderSkeletonBlock($block)
{
    if (!is_array($block) || !isset($block['type']) || !is_string($block['type'])) {
        return;
    }

    switch ($block['type']) {
        case 'avatar':
            $size = isset($block['size']) && is_numeric($block['size']) ? (int)$block['size'] : 40;
            echo '<div class="jj-skeleton-avatar" style="width:' . $size . 'px;height:' . $size . 'px"></div>';
            break;
        case 'line':
            $style = '';
            if (isset($block['width']) && is_string($block['width']) && $block['width'] !== '') {
                $style = ' style="width:' . htmlspecialchars($block['width'], ENT_QUOTES, 'UTF-8') . '"';
            }
            echo '<div class="jj-skeleton-line"' . $style . '></div>';
            break;
        case 'image':
            $width = isset($block['width']) && is_string($block['width']) ? $block['width'] : '';
            $height = isset($block['height']) && is_string($block['height']) ? $block['height'] : '';
            $style = '';
            if ($width !== '') {
                $style .= 'width:' . htmlspecialchars($width, ENT_QUOTES, 'UTF-8') . ';';
            }
            if ($height !== '') {
                $style .= 'height:' . htmlspecialchars($height, ENT_QUOTES, 'UTF-8') . ';';
            }
            echo '<div class="jj-skeleton-image"' . ($style !== '' ? ' style="' . $style . '"' : '') . '></div>';
            break;
        case 'row':
        case 'column':
            $gap = isset($block['gap']) && is_numeric($block['gap']) ? (int)$block['gap'] : ($block['type'] === 'row' ? 12 : 8);
            $children = isset($block['children']) && is_array($block['children']) ? $block['children'] : array();
            echo '<div class="jj-skeleton-' . $block['type'] . '" style="gap:' . $gap . 'px">';
            foreach ($children as $child) {
                renderSkeletonBlock($child);
            }
            echo '</div>';
            break;
    }
}

/**
 * @description: 渲染通用分页组件。
 * 使用文档见 src/modules/pagination/README.md。
 *
 * @param Widget_Archive $archive 归档对象（模板中一般为 $this）
 * @param array $options {
 *   @type string      $type       翻页模式：'infinite'（无限滚动）| 'button'（按钮翻页），默认 'infinite'
 *   @type string|null $prevText   上一页文案，传 null/false 不渲染上一页，默认 '上一页'
 *   @type string|null $nextText   下一页文案，传 null/false 不渲染下一页，默认 '下一页'
 *   @type int         $pageSize   button 模式 pageNav() 两侧页码数，默认 1
 *   @type string      $noMoreText infinite 模式"没有更多了"文案，默认 '没有更多了'
 *   @type string|null $nextUrl    手动指定下一页链接（无法走 pageLink() 的场景，如独立页 ?page=N）
 *   @type string|null $prevUrl    手动指定上一页链接（与 nextUrl 配套的手工模式）
 *   @type bool|null   $hasMore    手动指定是否有下一页（与 nextUrl 配套），null 时由 pageLink 判断
 *   @type string      $loadingImg loading 图相对主题目录路径，默认 '/images/article-loading.gif'
 *   @type bool        $hidden     是否初始隐藏（配合骨架屏），默认 true
 *   @type object|null $navWidget  button 模式（pageNav 分支）实际调用的 Widget，
 *                                 默认 $archive。评论分页必须传评论 Widget（$this->comments() 回调参数），
 *                                 因为 Archive 的 $countSql 未初始化，直接 pageNav() 会抛 Error
 * }
 * @return void
 */
function renderPagination($archive, $options = array())
{
    if (!is_array($options)) {
        $options = array();
    }
    $defaults = array(
        'type'       => 'infinite',
        'prevText'   => '上一页',
        'nextText'   => '下一页',
        'pageSize'   => 1,
        'noMoreText' => '没有更多了',
        'nextUrl'    => null,
        'prevUrl'    => null,
        'hasMore'    => null,
        'loadingImg' => '/images/article-loading.gif',
        'hidden'     => true,
        'navWidget'  => null,
    );
    $paginationOptions = array_merge($defaults, $options);
    // need() 在 Widget 方法调用栈内 include 模板，读不到本函数的局部变量，
    // 挂到 Archive 对象属性上传递（模板内 $this 与 $archive 是同一对象）
    $archive->paginationOptions = $paginationOptions;
    $archive->need('/modules/pagination/pagination.php');
}
