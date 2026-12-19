<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 生成站点 robots.txt 与 llms.txt 到站点根目录（Typecho 根，即 /app/robots.txt）。
 *
 * 直接输出文件而不是走 Widget 路由：主题的类无法被 Router 的自动加载器发现，
 * 路由方式会 500；静态文件由 Web 服务器直接返回，也不占用 PHP 请求。
 * 每次主题加载只读取文件首部与配置签名：未过期时不查询完整内容；
 * 过期或签名变化时在同一目录原子替换，并用锁避免并发写坏文件。
 *
 * @return void
 */
function jjEnsureRobotsFile()
{
    $rootDir = defined('__TYPECHO_ROOT_DIR__') ? __TYPECHO_ROOT_DIR__ : '';
    if ($rootDir === '' || !is_dir($rootDir)) {
        return;
    }
    $rootDir = rtrim($rootDir, '/\\');
    $interval = jjSeoFileRefreshInterval();

    try {
        $signature = jjSeoRobotsSignature();
        if ($signature !== '') {
            jjEnsureAutoSeoFile(
                $rootDir . '/robots.txt',
                'robots.txt',
                $signature,
                $interval,
                function () use ($signature) {
                    return jjRobotsFileContent($signature);
                }
            );
        }
    } catch (Throwable $error) {
        error_log('JJ theme robots.txt generation failed: ' . $error->getMessage());
    }

    try {
        jjEnsureLlmsFile($rootDir, $interval);
    } catch (Throwable $error) {
        error_log('JJ theme llms.txt generation failed: ' . $error->getMessage());
    }
}

/** 刷新间隔白名单（秒），非法值或旧配置缺项回退 6 小时 */
function jjSeoFileRefreshInterval()
{
    $configured = (int) seoOption('seoFileRefreshInterval');
    $allowed = array(3600, 21600, 43200, 86400);
    return in_array($configured, $allowed, true) ? $configured : 21600;
}

/** 自动生成文件的标记行 */
function jjSeoAutoFileMarker($label)
{
    if ($label === 'llms.txt') {
        return '<!-- 由 JJ 主题自动生成 llms.txt，如需自定义请在站点根目录维护 -->';
    }
    return '# 由 JJ 主题自动生成';
}

/** 自动生成文件的签名行（位于文件首部，用于全局配置变化时立即失效） */
function jjSeoSignatureLine($label, $signature)
{
    if ($label === 'llms.txt') {
        return '<!-- JJ-SEO-SIGNATURE: ' . $signature . ' -->';
    }
    return '# JJ-SEO-SIGNATURE: ' . $signature;
}

/**
 * 判断托管文件是否需要重建：缺失 / 签名变化 / 超过刷新间隔。
 * 未到期请求只读取首部与 filemtime，不读取完整文件；人工维护文件返回 false。
 *
 * @param string $file 目标文件
 * @param string $marker 自动生成标记
 * @param string $expectedSignature 期望签名
 * @param int $interval 刷新间隔（秒）
 * @return bool
 */
function jjAutoSeoFileNeedsRefresh($file, $marker, $expectedSignature, $interval)
{
    if (!is_file($file)) {
        return true;
    }

    // 只读取首部，避免大 llms.txt 在每个请求中被完整读入内存
    $header = @file_get_contents($file, false, null, 0, 512);
    if ($header === false) {
        error_log('JJ theme managed file header read failed: ' . $file);
        return false;
    }

    // 没有自动生成标记，视为人工维护文件
    if (strpos($header, $marker) === false) {
        return false;
    }

    if (strpos($header, 'JJ-SEO-SIGNATURE: ' . $expectedSignature) === false) {
        return true;
    }

    $modified = @filemtime($file);
    if ($modified === false) {
        error_log('JJ theme managed file mtime read failed: ' . $file);
        return true;
    }

    return time() >= $modified + $interval;
}

/** 目标文件是否人工维护（不存在返回 false；读取失败按人工文件保守处理） */
function jjIsManualSeoFile($file, $marker)
{
    if (!is_file($file)) {
        return false;
    }
    $header = @file_get_contents($file, false, null, 0, 512);
    if ($header === false) {
        error_log('JJ theme managed file header read failed: ' . $file);
        return true;
    }
    return strpos($header, $marker) === false;
}

/**
 * 获取目标文件旁的非阻塞排他锁，失败时当前请求直接跳过。
 * 锁文件保留为稳定同步对象，不在解锁后删除，避免并发进程锁到不同 inode。
 *
 * @param string $file 目标文件
 * @param string $label 日志标签
 * @return resource|null
 */
function jjAcquireSeoFileLock($file, $label)
{
    $lockFile = $file . '.lock';
    $lock = @fopen($lockFile, 'c');
    if ($lock === false) {
        error_log('JJ theme ' . $label . ' lock open failed: ' . $lockFile);
        return null;
    }
    if (!@flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return null;
    }
    return $lock;
}

/**
 * 同目录临时文件 + rename 原子替换，避免对外返回半截内容。
 *
 * @param string $file 目标文件
 * @param string $content 新内容
 * @param string $label 日志标签
 * @return bool
 */
function jjAtomicWriteSeoFile($file, $content, $label)
{
    $temporary = $file . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
    $written = @file_put_contents($temporary, $content);
    if ($written === false || $written !== strlen($content)) {
        @unlink($temporary);
        error_log('JJ theme ' . $label . ' write failed: ' . $file);
        return false;
    }
    if (!@rename($temporary, $file)) {
        @unlink($temporary);
        error_log('JJ theme ' . $label . ' replace failed: ' . $file);
        return false;
    }
    return true;
}

/**
 * 托管文件的统一调度：未到期直接返回；到期后加锁、二次判断、原子写入。
 * 内容与现有文件完全一致时只更新 mtime，避免每个后续请求重复重建。
 *
 * @param string $file 目标文件
 * @param string $label 日志标签（robots.txt / llms.txt）
 * @param string $signature 配置签名
 * @param int $interval 刷新间隔（秒）
 * @param callable $builder 内容生成回调，返回 string；失败返回 null
 * @return void
 */
function jjEnsureAutoSeoFile($file, $label, $signature, $interval, $builder)
{
    $marker = jjSeoAutoFileMarker($label);
    if (!jjAutoSeoFileNeedsRefresh($file, $marker, $signature, $interval)) {
        return;
    }

    $lock = jjAcquireSeoFileLock($file, $label);
    if ($lock === null) {
        return;
    }

    try {
        // 拿到锁后重新判断，避免并发请求重复生成
        if (!jjAutoSeoFileNeedsRefresh($file, $marker, $signature, $interval)) {
            return;
        }
        // 人工维护文件始终跳过，不参与生成与覆盖
        if (jjIsManualSeoFile($file, $marker)) {
            return;
        }

        $content = call_user_func($builder);
        if (!is_string($content) || $content === '') {
            return;
        }

        // 生成期间管理员可能替换为人工文件，写入前再次确认
        if (jjIsManualSeoFile($file, $marker)) {
            return;
        }

        $existing = is_file($file) ? @file_get_contents($file) : false;
        if ($existing === $content) {
            if (!@touch($file)) {
                error_log('JJ theme ' . $label . ' mtime update failed: ' . $file);
            }
            return;
        }

        jjAtomicWriteSeoFile($file, $content, $label);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * robots.txt 内容签名：站点地址、自定义/自动发现的 sitemap 与格式版本。
 *
 * @return string 站点地址为空时返回空字符串
 */
function jjSeoRobotsSignature()
{
    $options = Helper::options();
    $siteUrl = rtrim((string) $options->siteUrl, '/');
    if ($siteUrl === '') {
        return '';
    }
    return hash('sha256', implode('|', array(
        'jj-robots-v2',
        $siteUrl,
        jjRobotsSitemapUrl($options),
    )));
}

/** 解析 robots.txt 中声明的 sitemap 地址（只使用真实可用或管理员显式配置的来源） */
function jjRobotsSitemapUrl($options)
{
    $custom = isset($options->seoSitemapUrl) ? trim((string) $options->seoSitemapUrl) : '';
    if ($custom !== '' && isSafeHttpUrl($custom)) {
        return $custom;
    }
    return getSitemapUrl();
}

/**
 * 组装 robots.txt 内容。
 *
 * @param string $signature 配置签名
 * @return string
 */
function jjRobotsFileContent($signature = '')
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
    );
    if ($signature !== '') {
        $lines[] = jjSeoSignatureLine('robots.txt', $signature);
    }
    $lines[] = 'User-agent: *';
    $lines[] = 'Allow: ' . $base;

    // 后台、登录注册、上传与 feed 不对爬虫开放
    foreach (array('admin', 'login.php', 'register.php', 'upload', 'feed') as $path) {
        $lines[] = 'Disallow: ' . $base . $path;
    }

    // 只声明真实可用或管理员显式配置的 sitemap，不再回退猜测地址
    $sitemap = jjRobotsSitemapUrl($options);
    if ($sitemap !== '') {
        $lines[] = 'Sitemap: ' . $sitemap;
    }

    return implode("\n", $lines) . "\n";
}

/**
 * llms.txt 内容签名：站点地址、标题、描述与 noindex 配置。
 * 新发布/编辑内容不进入签名，仍按刷新间隔重建。
 *
 * @return string 站点地址为空时返回空字符串
 */
function jjSeoLlmsSignature()
{
    $options = Helper::options();
    $siteUrl = rtrim((string) $options->siteUrl, '/');
    if ($siteUrl === '') {
        return '';
    }
    $rules = seoNoindexRules();
    ksort($rules);
    $noindexPages = seoOption('seoNoindexPages');
    return hash('sha256', implode('|', array(
        'jj-llms-v2',
        $siteUrl,
        (string) $options->title,
        (string) $options->description,
        serialize($rules),
        is_string($noindexPages) ? trim($noindexPages) : '',
    )));
}

/**
 * 按配置生成或清理 llms.txt。
 * 关闭时只移除带自动生成标记的文件，不触碰手工维护内容。
 *
 * @param string $rootDir 站点根目录
 * @param int|null $interval 刷新间隔（秒），为空时读取配置
 * @return void
 */
function jjEnsureLlmsFile($rootDir, $interval = null)
{
    $llmsFile = rtrim($rootDir, '/\\') . '/llms.txt';
    $marker = jjSeoAutoFileMarker('llms.txt');
    if ($interval === null) {
        $interval = jjSeoFileRefreshInterval();
    }

    if (seoOption('seoLlms') === 'off') {
        jjRemoveAutoLlmsFile($llmsFile, $marker);
        return;
    }

    $signature = jjSeoLlmsSignature();
    if ($signature === '') {
        return;
    }

    jjEnsureAutoSeoFile(
        $llmsFile,
        'llms.txt',
        $signature,
        $interval,
        function () use ($signature) {
            return jjLlmsFileContent($signature);
        }
    );
}

/** 关闭 llms.txt 时清理自动生成文件（加锁，人工维护文件保持不变） */
function jjRemoveAutoLlmsFile($file, $marker)
{
    if (!is_file($file)) {
        return;
    }
    $lock = jjAcquireSeoFileLock($file, 'llms.txt');
    if ($lock === null) {
        return;
    }
    try {
        if (!is_file($file)) {
            return;
        }
        if (jjIsManualSeoFile($file, $marker)) {
            return;
        }
        if (!@unlink($file)) {
            error_log('JJ theme llms.txt cleanup failed: ' . $file);
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** 折叠空白并截断为单行文本（用于标题、站点描述等 Markdown 行内文本） */
function jjLlmsPlainText($value, $max)
{
    $text = preg_replace('/\s+/u', ' ', (string) $value);
    if (!is_string($text)) {
        $text = (string) $value;
    }
    return seoNormalizeText(trim($text), $max);
}

/** 转义 Markdown 行内文本（反斜杠、方括号），避免破坏链接结构 */
function jjLlmsMarkdownText($value, $max)
{
    $text = jjLlmsPlainText($value, $max);
    return str_replace(array('\\', '[', ']'), array('\\\\', '\\[', '\\]'), $text);
}

/** 编码 Markdown 链接 destination 中会截断语法的字符 */
function jjLlmsMarkdownUrl($url)
{
    return str_replace(array('(', ')', ' '), array('%28', '%29', '%20'), trim((string) $url));
}

/**
 * 组装 llms.txt：仅收录公开、无密码、可索引且已 canonical 化的页面与文章。
 * 使用 (created, cid) 倒序游标分批读取全部内容，不设总量上限。
 * 查询成功但结果为空时返回只含站点标题与说明的有效文件；查询异常返回 null 保留旧文件。
 *
 * @param string $signature 配置签名
 * @return string|null
 */
function jjLlmsFileContent($signature = '')
{
    $options = Helper::options();
    $siteUrl = rtrim((string) $options->siteUrl, '/');
    if ($siteUrl === '') {
        return null;
    }

    $siteTitle = jjLlmsPlainText($options->title, 120);
    $siteDescription = jjLlmsPlainText($options->description, 300);
    $cutoff = (int) $options->time;
    $batchSize = 100;
    $pages = array();
    $posts = array();
    $seenUrls = array();

    try {
        $db = Typecho_Db::get();
        $lastCreated = null;
        $lastCid = null;

        while (true) {
            $select = $db->select('cid', 'title', 'slug', 'type', 'template', 'password', 'created', 'status')
                ->from('table.contents')
                ->where('table.contents.type = ? OR table.contents.type = ?', 'post', 'page')
                ->where('table.contents.status = ?', 'publish')
                ->where('table.contents.password IS NULL OR table.contents.password = ?', '')
                ->where('table.contents.created < ?', $cutoff);

            if ($lastCreated !== null && $lastCid !== null) {
                $select->where(
                    '(table.contents.created < ? OR (table.contents.created = ? AND table.contents.cid < ?))',
                    $lastCreated,
                    $lastCreated,
                    $lastCid
                );
            }

            $rows = $db->fetchAll(
                $select
                    ->order('table.contents.created', Typecho_Db::SORT_DESC)
                    ->order('table.contents.cid', Typecho_Db::SORT_DESC)
                    ->limit($batchSize)
            );
            if (!is_array($rows)) {
                $rows = array();
            }

            foreach ($rows as $row) {
                $type = isset($row['type']) ? (string) $row['type'] : '';
                $slug = isset($row['slug']) ? (string) $row['slug'] : '';
                $template = isset($row['template']) ? (string) $row['template'] : '';
                if (!seoIsPublicContentRow($row, $cutoff)) {
                    continue;
                }

                $cid = isset($row['cid']) ? (int) $row['cid'] : 0;
                if ($cid <= 0) {
                    continue;
                }
                $widget = Helper::widgetById('Contents', $cid);
                if (empty($widget) || !$widget->have()) {
                    continue;
                }
                // Widget 元数据二次校验：密码/状态异常内容不进入公开索引清单
                if (
                    (isset($widget->status) && (string) $widget->status !== 'publish')
                    || (isset($widget->password) && trim((string) $widget->password) !== '')
                ) {
                    continue;
                }

                $fields = seoContentFields($widget);
                $override = seoContentIndexOverride($widget);
                if ($override === 'noindex') {
                    continue;
                }
                if ($override !== 'index' && seoContentTypeIsNoindex($type, $slug, $template)) {
                    continue;
                }

                $url = seoAbsoluteUrl($widget->permalink);
                $canonicalOverride = isset($fields['seo_canonical']) ? trim((string) $fields['seo_canonical']) : '';
                if (
                    $canonicalOverride !== ''
                    && isSafeHttpUrl($canonicalOverride)
                    && isSafeSameSiteUrl($canonicalOverride, (string) $options->siteUrl)
                ) {
                    $url = $canonicalOverride;
                }
                $title = jjLlmsMarkdownText($widget->title, 200);
                if ($title === '' || !isSafeHttpUrl($url)) {
                    continue;
                }
                if (isset($seenUrls[$url])) {
                    continue;
                }
                $seenUrls[$url] = true;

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
                if ($summary !== '') {
                    $summary = str_replace(array('\\', '[', ']'), array('\\\\', '\\[', '\\]'), $summary);
                }
                $entry = '- [' . $title . '](' . jjLlmsMarkdownUrl($url) . ')'
                    . ($summary !== '' ? ': ' . $summary : '');
                if ($type === 'page') {
                    $pages[] = $entry;
                } else {
                    $posts[] = $entry;
                }
            }

            if (count($rows) < $batchSize) {
                break;
            }
            $lastRow = end($rows);
            $lastCreated = isset($lastRow['created']) ? (int) $lastRow['created'] : 0;
            $lastCid = isset($lastRow['cid']) ? (int) $lastRow['cid'] : 0;
            // 防御异常游标导致死循环：无法继续推进时停止
            if ($lastCid <= 0) {
                break;
            }
        }
    } catch (Throwable $error) {
        error_log('JJ theme llms.txt content build failed: ' . $error->getMessage());
        return null;
    }

    $lines = array(
        jjSeoAutoFileMarker('llms.txt'),
    );
    if ($signature !== '') {
        $lines[] = jjSeoSignatureLine('llms.txt', $signature);
    }
    $lines[] = '# ' . ($siteTitle !== '' ? $siteTitle : $siteUrl);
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
