<?php
$headTitle = blogTitle($this);
$headDescription = blogDescription($this);
$headUrl = seoUrl($this);
$headImage = seoImage($this);
$headRobots = seoRobotsMeta($this);
// 404/错误页：canonical 指回站点根，避免把错误路径写进索引
if (seoResponseIsNotFound()) {
    $headUrl = rtrim((string) $this->options->siteUrl, '/') . '/';
}
?>
<meta charset="<?php echo headEscape($this->options->charset); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="renderer" content="webkit">
<meta name="Author" content="<?php echo headEscape($this->author->screenName); ?>">
<meta name="robots" content="<?php echo headEscape($headRobots); ?>">
<?php if ($headDescription !== ''): ?>
<meta name="description" content="<?php echo headEscape($headDescription); ?>">
<?php endif;?>
<?php $headKeywords = blogKeywords($this); ?>
<?php if ($headKeywords !== ''): ?>
<meta name="keywords" content="<?php echo headEscape($headKeywords); ?>">
<?php endif;?>
<meta name="path" content="<?php echo headEscape(themeResourceUrl()); ?>">
<!-- RSS 订阅 -->
<?php
ob_start();
$this->header('keywords=&description=&generator=&template=&pingback=&xmlrpc=&wlw=&social=');
$typechoHeader = ob_get_clean();
echo preg_replace('/^\s*<link\s+rel=["\']canonical["\'][^>]*>\s*/i', '', $typechoHeader, 1);
?>

<title><?php echo headEscape($headTitle); ?></title>

<!-- favicon -->
<link rel="icon" type="image/png" href="<?php echo headEscape(themeResourceUrl('/images/favicon/favicon-96x96.png')); ?>" sizes="96x96" />
<link rel="icon" type="image/svg+xml" href="<?php echo headEscape(themeResourceUrl('/images/favicon/favicon.svg')); ?>" />
<link rel="shortcut icon" href="<?php echo headEscape(themeResourceUrl('/images/favicon/favicon.ico')); ?>" />
<link rel="apple-touch-icon" sizes="180x180" href="<?php echo headEscape(themeResourceUrl('/images/favicon/apple-touch-icon.png')); ?>" />
<meta name="apple-mobile-web-app-title" content="<?php echo headEscape($this->options->title); ?>" />
<link rel="manifest" href="<?php echo headEscape(themeResourceUrl('/images/favicon/site.webmanifest')); ?>" />
<meta name="theme-color" content="#ffffff">

<link rel="canonical" href="<?php echo headEscape($headUrl); ?>">

<?php // 分页关系（prev/next），404 页不输出 ?>
<?php renderSeoPaginationTags($this); ?>

<!-- Open Graph / Facebook -->
<?php $ogImage = $headImage; ?>
<meta property="og:type" content="<?php echo $this->is('post') ? 'article' : 'website'; ?>">
<meta property="og:site_name" content="<?php echo headEscape($this->options->title); ?>">
<meta property="og:locale" content="<?php echo headEscape(str_replace('-', '_', seoLanguage())); ?>">
<meta property="og:title" content="<?php echo headEscape($headTitle); ?>">
<?php if ($headDescription !== ''): ?>
<meta property="og:description" content="<?php echo headEscape($headDescription); ?>">
<?php endif;?>
<meta property="og:image" content="<?php echo headEscape($ogImage); ?>">
<?php
// 仅在图片来自站点默认分享图且配置了尺寸时输出尺寸，避免猜测任意缩略图维度
$defaultShareImage = seoDefaultShareImage();
if ($defaultShareImage !== '' && $defaultShareImage === $ogImage):
    $shareWidth = seoImageDimension('seoShareImageWidth');
    $shareHeight = seoImageDimension('seoShareImageHeight');
    if ($shareWidth > 0):
?>
<meta property="og:image:width" content="<?php echo $shareWidth; ?>">
<?php endif;?>
<?php if ($shareHeight > 0): ?>
<meta property="og:image:height" content="<?php echo $shareHeight; ?>">
<?php endif;?>
<?php endif;?>
<meta property="og:url" content="<?php echo headEscape($headUrl); ?>">
<?php if ($this->is('post')): ?>
<?php if (intval($this->created) > 0): ?>
<meta property="article:published_time" content="<?php echo headEscape(seoIso8601Date($this->created)); ?>">
<?php endif;?>
<?php if (intval($this->modified) > 0): ?>
<meta property="article:modified_time" content="<?php echo headEscape(seoIso8601Date($this->modified)); ?>">
<?php endif;?>
<?php
$articleSections = is_array($this->categories) ? $this->categories : array();
foreach (array_slice($articleSections, 0, 5) as $section):
    $sectionName = isset($section['name']) ? trim((string) $section['name']) : '';
    if ($sectionName === '') {
        continue;
    }
?>
<meta property="article:section" content="<?php echo headEscape($sectionName); ?>">
<?php endforeach;?>
<?php
$articleTags = is_array($this->tags) ? $this->tags : array();
foreach (array_slice($articleTags, 0, 10) as $articleTag):
    $tagName = isset($articleTag['name']) ? trim((string) $articleTag['name']) : '';
    if ($tagName === '') {
        continue;
    }
?>
<meta property="article:tag" content="<?php echo headEscape($tagName); ?>">
<?php endforeach;?>
<?php endif;?>

<!-- Twitter -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?php echo headEscape($headTitle); ?>">
<?php if ($headDescription !== ''): ?>
<meta name="twitter:description" content="<?php echo headEscape($headDescription); ?>">
<?php endif;?>
<meta name="twitter:image" content="<?php echo headEscape($ogImage); ?>">
<meta name="twitter:url" content="<?php echo headEscape($headUrl); ?>">

<?php // 站长平台验证（仅主题配置后输出；JSON-LD 在页面内容渲染完成后由模板输出） ?>
<?php renderSeoVerificationTags(); ?>

<?php
// 头像源预连接：只取 scheme + host，不拼接 /avatar/ 路径。
// 图片请求是 no-cors，不能加 crossorigin，否则连接无法被普通 <img> 复用。
$gravatarPrefix = getGravatarPrefix();
$gravatarScheme = parse_url($gravatarPrefix, PHP_URL_SCHEME);
$gravatarHost = parse_url($gravatarPrefix, PHP_URL_HOST);
if (
    is_string($gravatarScheme) && is_string($gravatarHost) && $gravatarHost !== '' &&
    in_array(strtolower($gravatarScheme), ['http', 'https'], true)
):
    $gravatarOrigin = strtolower($gravatarScheme) . '://' . $gravatarHost;
?>
<!-- 头像源预连接 -->
<link rel="preconnect" href="<?php echo headEscape($gravatarOrigin); ?>" />
<link rel="dns-prefetch" href="<?php echo headEscape($gravatarOrigin); ?>" />
<?php endif; ?>

<?php // 分页锚点：无 JavaScript 时仍可点击进入下一页 ?>
<noscript><style>.jj-pagination--infinite.hidden{display:block !important}.jj-pagination-content>a{display:inline-block !important}</style></noscript>

<!-- config -->
<?php $cursorTrail = $this->options->isOpenCursorTrail === 'on' ? 'on' : 'off'; ?>
    <meta name="theme-config" data-pagination-type="<?php echo headEscape($this->options->paginationType); ?>" data-notification-pagination-type="<?php echo headEscape($this->options->notificationPaginationType); ?>" data-theme-path="<?php echo headEscape(themeResourceUrl()); ?>" data-cursor-trail="<?php echo headEscape($cursorTrail); ?>">

<!-- iconfont -->
<link href="<?php echo headEscape(themeResourceUrl('/fonts/iconfont.css')); ?>" rel="stylesheet" type="text/css">

<!-- globalError -->
<script src="<?php echo headEscape(themeResourceUrl('/scripts/globalError.js')); ?>"></script>

<!-- DocSearch  -->
<?php if ($this->options->isOpenDocSearch === 'on'): ?>
  <?php $docSearchAppId = trim((string) $this->options->docSearchAppId); ?>
  <?php if ($docSearchAppId !== '' && preg_match('/^[a-z0-9]+$/i', $docSearchAppId)): ?>
    <link rel="preconnect" href="https://<?php echo headEscape(strtolower($docSearchAppId)); ?>-dsn.algolia.net" crossorigin />
  <?php endif; ?>
<?php endif; ?>



<!-- dist -->