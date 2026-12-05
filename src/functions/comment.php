<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * @description: 子评论关联回复（请求级批量映射，消除逐条查询的 N+1）
 * @param int $parent 父评论 coid（模板直接传 $comments->parent，不再按当前 coid 回查）
 * @param int $cid 文章 id，用于批量构建映射
 * @Date: 2023-03-24 13:36:10
 * @LastEditors: mulingyuer
 */
function get_comment_at($parent, $cid)
{
    $parent = intval($parent);
    $cid = intval($cid);
    if ($parent <= 0 || $cid <= 0) return;

    static $authorMapCache = [];
    if (!isset($authorMapCache[$cid])) {
        $authorMapCache[$cid] = get_comment_author_map($cid);
    }

    if (!isset($authorMapCache[$cid][$parent])) return;

    $author = (string) $authorMapCache[$cid][$parent];
    if ($author === '') return;

    echo '<a class="comment-list-item-relation" href="#comment-' . $parent . '">@' . htmlspecialchars($author, ENT_QUOTES, 'UTF-8') . '</a>';
}

/**
 * @description: 按文章 cid 一次读取已审核评论的 coid -> author 映射
 * @param int $cid 文章 id
 * @return array<int, string>
 */
function get_comment_author_map($cid)
{
    $map = [];
    $cid = intval($cid);
    if ($cid <= 0) return $map;

    $db = Typecho_Db::get();
    $rows = $db->fetchAll(
        $db->select('coid', 'author')->from('table.comments')
            ->where('cid = ?', $cid)
            ->where('status = ?', 'approved')
    );

    if (!empty($rows)) {
        foreach ($rows as $row) {
            $key = intval($row['coid']);
            if ($key > 0 && !isset($map[$key])) {
                $map[$key] = (string) $row['author'];
            }
        }
    }

    return $map;
}

/**
 * @description: 去除评论内容的p容器标签（仅单层 p 包裹时移除首尾，保留内部段落/换行）
 * @param string $content 评论内容
 * @Date: 2023-04-08 09:06:16
 * @LastEditors: mulingyuer
 */
function remove_comment_p($content)
{
    if (!is_string($content) || $content === '') return $content;

    $replaced = preg_replace('/\A\s*<p\b[^>]*>((?:(?!<\/?p\b)[\s\S])*)<\/p>\s*\z/iu', '$1', $content);
    return $replaced ?? $content;
}

/**
 * @description:  获取文章摘要
 * @param {*} $that 文章对象
 * @param {*} $maxLength 最大长度
 * @Date: 2023-03-25 00:12:20
 * @Author: mulingyuer
 */
function getArticleSummary($that, $maxLength = 80)
{
    $content = $that->excerpt;
    $abstract = Typecho_Common::fixHtml(Typecho_Common::subStr($content, 0, $maxLength, '...'));
    if (empty($abstract)) {
        $abstract = _t('暂无简介');
    }
    return urlencode(strip_tags($abstract));
}

/**
 * @description: 获取评论所属文章标题及链接（兼容单条入口，内部复用批量接口）
 * @param mixed $id 文章 id（支持逗号分隔字符串，兼容旧调用）
 * @Date: 2023-03-26 08:30:14
 * @LastEditors: mulingyuer
 */
function getIdPosts($id)
{
    $cids = [];
    if (is_array($id)) {
        $cids = array_map('intval', $id);
    } elseif (is_string($id)) {
        $cids = array_map('intval', explode(',', $id));
    } else {
        $cids = [intval($id)];
    }
    $cids = array_values(array_filter($cids, static fn ($v) => $v > 0));
    if (empty($cids)) {
        return array('title' => '', 'permalink' => '', 'path' => '');
    }

    $map = getPostsByCids($cids);
    $first = reset($cids);
    $item = $map[$first] ?? array('title' => '', 'permalink' => '', 'path' => '');

    return array(
        'title' => $item['title'],
        'permalink' => $item['permalink'],
        'path' => $item['path'],
    );
}

/**
 * @description: 一次查询多个 CID 的文章/独立页信息，返回 cid => 文章信息映射
 * 文章与页面用一次 IN 查询读取后在 PHP 中按 CID 决定优先级（post 优先于 page），
 * 内容 Widget 计算 permalink/path 依赖完整内容记录，因此不能只查 cid/title。
 * @param array<int> $cids 正整数 CID 列表
 * @return array<int, array{title: string, permalink: string, path: string}>
 */
function getPostsByCids(array $cids)
{
    $map = [];
    if (empty($cids)) return $map;

    $cids = array_values(array_unique(array_map('intval', $cids)));
    $cids = array_values(array_filter($cids, static fn ($v) => $v > 0));
    if (empty($cids)) return $map;

    $db = Typecho_Db::get();
    $rows = $db->fetchAll(
        $db->select()->from('table.contents')
            ->where('status = ?', 'publish')
            ->where('type IN ?', array('post', 'page'))
            ->where('cid IN ?', $cids)
            ->order('cid', Typecho_Db::SORT_DESC)
    );

    // 同 CID 文章的 post/page 重复时，明确 post 优先，不依赖查询顺序
    $priority = ['post' => 1, 'page' => 2];

    /** @var array<int, array<string, mixed>> $candidates */
    $candidates = [];

    if (!empty($rows)) {
        foreach ($rows as $row) {
            $cid = intval($row['cid']);
            $type = isset($row['type']) ? (string) $row['type'] : 'post';
            if (!isset($candidates[$cid])) {
                $candidates[$cid] = $row;
                continue;
            }
            $oldType = isset($candidates[$cid]['type']) ? (string) $candidates[$cid]['type'] : 'post';
            if (($priority[$type] ?? 9) < ($priority[$oldType] ?? 9)) {
                $candidates[$cid] = $row;
            }
        }
    }

    $contentWidget = Typecho_Widget::widget('Widget_Abstract_Contents');
    foreach ($candidates as $cid => $row) {
        $pushedRow = $contentWidget->push($row);
        $title = isset($pushedRow['title']) ? (string) $pushedRow['title'] : '';
        $permalink = (string) $contentWidget->permalink;
        $path = (string) $contentWidget->path;
        $map[$cid] = array(
            'title' => $title,
            'permalink' => $permalink,
            'path' => $path,
        );
    }

    return $map;
}

/**
 * @description: 计算评论在文章评论列表中的所在页码（复刻 Widget\Comments\Archive 分页规则）
 * @param {*} $cid 文章id
 * @param {*} $coid 评论id
 * @Date: 2026-10-10 22:20:00
 * @Author: mulingyuer
 */
function getCommentPageNum($cid, $coid)
{
    $options = Typecho_Widget::widget('Widget_Options');

    // 未开启评论分页，固定第 1 页
    if (empty($options->commentsPageBreak)) {
        return 1;
    }

    $db = Typecho_Db::get();
    $select = $db->select('coid', 'parent')->from('table.comments')
        ->where('cid = ?', $cid)
        ->where('status = ?', 'approved')
        ->order('coid', Typecho_Db::SORT_ASC);

    // 与官方评论组件保持一致：仅评论、排除 trackback/pingback
    if (!empty($options->commentsShowCommentOnly)) {
        $select->where('type = ?', 'comment');
    }

    $rows = $db->fetchAll($select);

    // 官方分页规则：楼中楼回复挂在父评论下，只有顶层评论参与分页
    $topLevelCoids = array();
    foreach ($rows as $row) {
        if (empty($row['parent'])) {
            $topLevelCoids[] = intval($row['coid']);
        }
    }

    // 评论列表倒序显示时，新评论在第 1 页
    if ('DESC' === $options->commentsOrder) {
        $topLevelCoids = array_reverse($topLevelCoids);
    }

    // 定位评论：回复评论跟随其顶层父评论定位
    $coid = intval($coid);
    $position = array_search($coid, $topLevelCoids, true);
    if (false === $position) {
        $topMap = array();
        foreach ($rows as $row) {
            $topMap[intval($row['coid'])] = intval($row['parent']);
        }
        while (!empty($topMap[$coid])) {
            $coid = $topMap[$coid];
        }
        $position = array_search($coid, $topLevelCoids, true);
    }

    // 找不到（评论已删除/未过审）时兜底第 1 页
    if (false === $position) {
        return 1;
    }

    $pageSize = max(1, intval($options->commentsPageSize));
    return intval(floor($position / $pageSize)) + 1;
}

/**
 * @description: 评论所在页是否为文章默认页（无 comment-page 分段时显示的页）
 * 复刻 Widget\Comments\Archive 规则：commentsPageDisplay=last 时默认显示最后一页，否则第 1 页
 * @param {*} $pageNum 评论所在页码
 * @param {*} $cid 文章id
 * @Date: 2026-10-10 23:10:00
 * @Author: mulingyuer
 */
function isCommentDefaultPage($pageNum, $cid)
{
    $options = Typecho_Widget::widget('Widget_Options');

    if ('last' !== $options->commentsPageDisplay) {
        return 1 === $pageNum;
    }

    // 默认显示最后一页：总页数 = ceil(顶层评论数 / 每页条数)
    $db = Typecho_Db::get();
    $select = $db->select(array('COUNT(coid)' => 'num'))->from('table.comments')
        ->where('cid = ?', $cid)
        ->where('status = ?', 'approved')
        ->where('parent = ?', 0);
    if (!empty($options->commentsShowCommentOnly)) {
        $select->where('type = ?', 'comment');
    }
    $topCount = intval($db->fetchObject($select)->num);

    $pageSize = max(1, intval($options->commentsPageSize));
    $lastPage = max(1, intval(ceil($topCount / $pageSize)));
    return $pageNum === $lastPage;
}

/**
 * @description: 生成跳转评论的完整链接（含评论分页段），如 .../archives/1116/comment-page-2#comment-6130
 * @param {*} $permalink 文章链接
 * @param {*} $path 文章路径（不含域名，如 /index.php/archives/1116/）
 * @param {*} $cid 文章id
 * @param {*} $coid 评论id
 * @Date: 2026-10-10 22:20:00
 * @Author: mulingyuer
 */
function getCommentReplyUrl($permalink, $path, $cid, $coid)
{
    if (empty($permalink)) {
        return '#comment-' . intval($coid);
    }

    $options = Typecho_Widget::widget('Widget_Options');
    $pageNum = getCommentPageNum($cid, $coid);
    $base = $permalink;

    // 评论不在默认页时，才需要拼 comment-page-N 分段
    if (!empty($path) && !isCommentDefaultPage($pageNum, $cid)) {
        // 与官方评论分页一致，走 comment_page 路由生成 .../comment-page-N
        $base = Typecho_Router::url('comment_page', array(
            'permalink' => $path,
            'commentPage' => $pageNum,
        ), $options->index);
    }

    return $base . '#comment-' . intval($coid);
}

