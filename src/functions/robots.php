<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 生成站点 robots.txt 与 llms.txt 到站点根目录（Typecho 根，即 /app/robots.txt）。
 *
 * 直接输出文件而不是走 Widget 路由：主题的类无法被 Router 的自动加载器发现，
 * 路由方式会 500；静态文件由 Web 服务器直接返回，也不占用 PHP 请求。
 * 每次主题文件加载时按需重建；内容变化（站点地址/自定义 sitemap）后自动刷新。
 *
 * @return void
 */
function jjEnsureRobotsFile()
{
    $rootDir = defined('__TYPECHO_ROOT_DIR__') ? __TYPECHO_ROOT_DIR__ : '';
    if ($rootDir === '' || !is_dir($rootDir)) {
        return;
    }

    try {
        $robotsFile = rtrim($rootDir, '/') . '/robots.txt';
        $content = jjRobotsFileContent();

        if ($content !== '') {
            jjWriteAutoSeoFile($robotsFile, $content, 'robots.txt');
        }
    } catch (Throwable $error) {
        error_log('JJ theme robots.txt generation failed: ' . $error->getMessage());
    }

    try {
        jjEnsureLlmsFile($rootDir);
    } catch (Throwable $error) {
        error_log('JJ theme llms.txt generation failed: ' . $error->getMessage());
    }
}

/**
 * 写入自动生成文件：保留人工维护文件，内容未变时跳过写入。
 *
 * @param string $file 目标文件
 * @param string $content 新内容
 * @param string $label 日志标签
 * @return void
 */
function jjWriteAutoSeoFile($file, $content, $label)
{
    $marker = jjSeoAutoFileMarker($label);
    if (is_file($file)) {
        $existing = (string) @file_get_contents($file);
        if ($existing === $content) {
            return;
        }
        if (strpos($existing, $marker) === false) {
            // 已有手工维护的文件：不覆盖，避免破坏站点既有规则
            return;
        }
    }

    $written = @file_put_contents($file, $content);
    if ($written === false) {
        error_log('JJ theme ' . $label . ' write failed: ' . $file);
    }
}

/** 自动生成文件的标记行 */
function jjSeoAutoFileMarker($label)
{
    if ($label === 'llms.txt') {
        return '<!-- 由 JJ 主题自动生成 llms.txt，如需自定义请在站点根目录维护 -->';
    }
    return '# 由 JJ 主题自动生成';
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

    // 子目录安装时路径规则与 sitemap 均需带目录前缀
    $pathPrefix = (string) parse_url($siteUrl, PHP_URL_PATH);
    $pathPrefix = '/' . trim($pathPrefix, '/');
    if ($pathPrefix === '/') {
        $pathPrefix = '';
    }
    $base = $pathPrefix === '' ? '/' : $pathPrefix . '/';

    $lines = array(
        jjSeoAutoFileMarker('robots.txt') . '，如需自定义请在站点根目录维护 robots.txt',
        'User-agent: *',
        'Allow: ' . $base,
    );

    // 后台、登录注册、上传与 feed 不对爬虫开放
    foreach (array('admin', 'login.php', 'register.php', 'upload', 'feed') as $path) {
        $lines[] = 'Disallow: ' . $base . $path;
    }

    // 只声明真实可用或管理员显式配置的 sitemap，不再回退猜测地址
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
    if ($sitemap !== '') {
        $lines[] = 'Sitemap: ' . $sitemap;
    }

    return implode("\n", $lines) . "\n";
}

/**
 * 按配置生成或清理 llms.txt。
 * 关闭时只移除带自动生成标记的文件，不触碰手工维护内容。
 *
 * @param string $rootDir 站点根目录
 * @return void
 */
function jjEnsureLlmsFile($rootDir)
{
    $llmsFile = rtrim($rootDir, '/') . '/llms.txt';
    $marker = jjSeoAutoFileMarker('llms.txt');
    $enabled = seoOption('seoLlms') !== 'off';

    if (!$enabled) {
        if (is_file($llmsFile)) {
            $existing = (string) @file_get_contents($llmsFile);
            if (strpos($existing, $marker) !== false && !@unlink($llmsFile)) {
                error_log('JJ theme llms.txt cleanup failed: ' . $llmsFile);
            }
        }
        return;
    }

    $content = jjLlmsFileContent();
    if ($content === '') {
        return;
    }
    jjWriteAutoSeoFile($llmsFile, $content, 'llms.txt');
}

/**
 * 组装 llms.txt：仅收录公开、无密码、可索引且已 canonical 化的页面与文章。
 *
 * @return string
 */
function jjLlmsFileContent()
{
    $options = Helper::options();
    $siteUrl = rtrim((string) $options->siteUrl, '/');
    if ($siteUrl === '') {
        return '';
    }

    $siteTitle = seoNormalizeText($options->title, 120);
    $siteDescription = seoNormalizeText($options->description, 300);

    $pages = array();
    $posts = array();
    try {
        $db = Typecho_Db::get();
        $rows = $db->fetchAll(
            $db->select('cid', 'title', 'slug', 'type', 'template', 'password', 'created', 'status')
                ->from('table.contents')
                ->where('table.contents.type = ? OR table.contents.type = ?', 'post', 'page')
                ->where('table.contents.status = ?', 'publish')
                ->where('table.contents.password IS NULL OR table.contents.password = ?', '')
                ->where('table.contents.created < ?', $options->time)
                ->order('table.contents.created', Typecho_Db::SORT_DESC)
                ->limit(200)
        );

        $noindexSlugs = array();
        $configuredSlugs = seoOption('seoNoindexPages');
        if (is_string($configuredSlugs) && trim($configuredSlugs) !== '') {
            $noindexSlugs = array_filter(array_map('trim', explode(',', $configuredSlugs)), function ($slug) {
                return $slug !== '';
            });
        }

        foreach (is_array($rows) ? $rows : array() as $row) {
            $type = (string) ($row['type'] ?? '');
            $slug = (string) ($row['slug'] ?? '');
            $template = strtolower(trim((string) ($row['template'] ?? '')));
            if ($type === 'page') {
                if (
                    $template === 'notification.php'
                    || strtolower($slug) === 'notification'
                    || in_array($slug, $noindexSlugs, true)
                ) {
                    continue;
                }
            }

            $cid = intval($row['cid'] ?? 0);
            if ($cid <= 0) {
                continue;
            }
            $widget = Helper::widgetById('Contents', $cid);
            if (empty($widget) || !$widget->have()) {
                continue;
            }
            // 密码内容不进入公开索引清单
            if (isset($widget->password) && trim((string) $widget->password) !== '') {
                continue;
            }
            $fields = seoContentFields($widget);
            $indexRule = isset($fields['seo_noindex']) && is_string($fields['seo_noindex'])
                ? strtolower(trim($fields['seo_noindex']))
                : '';
            if ($indexRule === 'noindex') {
                continue;
            }

            $title = seoNormalizeText($widget->title, 200);
            $url = seoAbsoluteUrl($widget->permalink);
            $canonicalOverride = isset($fields['seo_canonical']) ? trim((string) $fields['seo_canonical']) : '';
            if (
                $canonicalOverride !== ''
                && isSafeHttpUrl($canonicalOverride)
                && isSafeSameSiteUrl($canonicalOverride, (string) $options->siteUrl)
            ) {
                $url = $canonicalOverride;
            }
            if ($title === '' || !isSafeHttpUrl($url)) {
                continue;
            }
            $summarySource = '';
            try {
                $summarySource = (string) $widget->excerpt;
            } catch (Throwable $error) {
                $summarySource = '';
            }
            if (trim($summarySource) === '') {
                $summarySource = (string) $widget->text;
            }
            $summary = seoContentPlainText($summarySource, 160);
            $entry = '- [' . $title . '](' . $url . ')' . ($summary !== '' ? ': ' . $summary : '');
            if ($type === 'page') {
                $pages[] = $entry;
            } else {
                $posts[] = $entry;
            }
        }
    } catch (Throwable $error) {
        error_log('JJ theme llms.txt content build failed: ' . $error->getMessage());
        return '';
    }

    if (empty($pages) && empty($posts)) {
        return '';
    }

    $lines = array(
        jjSeoAutoFileMarker('llms.txt'),
        '# ' . ($siteTitle !== '' ? $siteTitle : $siteUrl),
    );
    if ($siteDescription !== '') {
        $lines[] = '> ' . $siteDescription;
    }
    if (!empty($pages)) {
        $lines[] = '';
        $lines[] = '## Core pages';
        $lines = array_merge($lines, $pages);
    }
    if (!empty($posts)) {
        $lines[] = '';
        $lines[] = '## Articles';
        $lines = array_merge($lines, $posts);
    }

    return implode("\n", $lines) . "\n";
}
