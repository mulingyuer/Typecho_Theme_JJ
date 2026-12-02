<?php
$themeToolItems = array();

if ($this->user->hasLogin()) {
    $themeToolItems[] = array(
        'title' => 'FAQ主题使用指南',
        'href'  => 'https://mulingyuer.github.io/Typecho_Theme_JJ/',
        'icon'  => themeResourceUrl('/images/theme-tool/faq.png')
    );
}

$themeToolItems[] = array(
    'title' => '博客文章RSS订阅',
    'href'  => $this->options->feedUrl,
    'icon'  => themeResourceUrl('/images/theme-tool/rss_article.png')
);

$themeToolItems[] = array(
    'title' => '博客评论RSS订阅',
    'href'  => $this->options->commentsFeedUrl,
    'icon'  => themeResourceUrl('/images/theme-tool/rss_comments.png')
);

$themeToolItems = array_values(array_filter($themeToolItems, static function ($item) {
    return is_array($item)
        && isset($item['href'])
        && isSafeHttpUrl($item['href']);
}));

if (empty($themeToolItems)) {
    return;
}
?>
<nav class="theme-tool" aria-label="主题工具">
  <ul class="theme-tool-content">
    <?php foreach ($themeToolItems as $themeToolItem): ?>
    <?php
    $themeToolTitle = (string) $themeToolItem['title'];
    $themeToolHref = (string) $themeToolItem['href'];
    $themeToolIcon = is_string($themeToolItem['icon'] ?? null)
        ? trim($themeToolItem['icon'])
        : '';
    if ($themeToolIcon !== '' && !isSafeImageUrl($themeToolIcon)) {
        $themeToolIcon = '';
    }
    ?>
    <li class="theme-tool-item-wrap">
      <a
        class="theme-tool-item"
        href="<?php echo headEscape($themeToolHref); ?>"
        target="_blank"
        rel="noopener noreferrer"
        title="<?php echo headEscape($themeToolTitle); ?>"
        aria-label="<?php echo headEscape($themeToolTitle . '（在新窗口打开）'); ?>"
      >
        <span class="theme-tool-item-img-wrap" aria-hidden="true">
          <?php if ($themeToolIcon !== ''): ?>
          <img
            class="theme-tool-item-img"
            src="<?php echo headEscape($themeToolIcon); ?>"
            alt=""
            width="36"
            height="36"
            loading="lazy"
            decoding="async"
          >
          <?php endif; ?>
        </span>
        <span class="theme-tool-item-title"><?php echo headEscape($themeToolTitle); ?></span>
      </a>
    </li>
    <?php endforeach; ?>
  </ul>
</nav>