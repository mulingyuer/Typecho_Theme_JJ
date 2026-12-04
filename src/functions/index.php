<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

require_once __DIR__ . '/theme-config.php';
require_once __DIR__ . '/seo.php';
require_once __DIR__ . '/directory-tree.php';
require_once __DIR__ . '/comment.php';
require_once __DIR__ . '/utils.php';
require_once __DIR__ . '/api.php';

// 在任何模板渲染前应用头像源常量（系统 config.inc.php 已定义时自动跳过）
applyGravatarPrefix();

// SEO 爬虫入口：把 robots.txt 生成到站点根目录（静态文件，不占用 PHP 请求）。
require_once __DIR__ . '/robots.php';
jjEnsureRobotsFile();
