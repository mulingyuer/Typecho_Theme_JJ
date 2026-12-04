<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 生成站点 robots.txt 到站点根目录（Typecho 根，即 /app/robots.txt）。
 *
 * 直接输出文件而不是走 Widget 路由：主题的类无法被 Router 的自动加载器发现，
 * 路由方式会 500；静态文件由 Web 服务器直接返回，也不占用 PHP 请求。
 * 每次主题文件加载时按需重建；内容变化（站点地址/自定义 sitemap）后自动刷新。
 *
 * @return void
 */
function jjEnsureRobotsFile()
{
    try {
        $rootDir = defined('__TYPECHO_ROOT_DIR__') ? __TYPECHO_ROOT_DIR__ : '';
        if ($rootDir === '' || !is_dir($rootDir)) {
            return;
        }

        $robotsFile = rtrim($rootDir, '/') . '/robots.txt';
        $content = jjRobotsFileContent();

        if ($content === '') {
            return;
        }

        $existing = is_file($robotsFile) ? (string) file_get_contents($robotsFile) : '';
        // 未被人工改动且内容一致时跳过写入（文件权限/只读挂载时不报错）
        if ($existing === $content) {
            return;
        }
        if (is_file($robotsFile) && strpos((string) $existing, '# 由 JJ 主题自动生成') === false) {
            // 已有手工维护的 robots.txt：不覆盖，避免破坏站点既有规则
            return;
        }

        @file_put_contents($robotsFile, $content);
    } catch (Throwable $error) {
        // robots.txt 生成失败不影响页面访问
    }
}

/**
 * 组装 robots.txt 内容。
 *
 * @return string
 */
function jjRobotsFileContent()
{
    $options = Helper::options();
    $siteUrl = rtrim((string) $options->siteUrl, '/');
    if ($siteUrl === '') {
        return '';
    }

    $lines = array(
        '# 由 JJ 主题自动生成，如需自定义请在站点根目录维护 robots.txt',
        'User-agent: *',
        'Allow: /',
    );

    // 后台、登录注册、上传与 feed 不对爬虫开放
    foreach (array('admin', 'login.php', 'register.php', 'upload', 'feed') as $path) {
        $lines[] = 'Disallow: /' . $path;
    }

    $sitemap = '';
    $custom = isset($options->seoSitemapUrl) ? trim((string) $options->seoSitemapUrl) : '';
    if ($custom !== '' && isSafeHttpUrl($custom)) {
        $sitemap = $custom;
    } else {
        $generated = getSitemapUrl();
        if ($generated !== '') {
            $sitemap = $generated;
        }
    }
    if ($sitemap === '') {
        $sitemap = $siteUrl . '/sitemap.xml';
    }

    $lines[] = 'Sitemap: ' . $sitemap;

    return implode("\n", $lines) . "\n";
}
