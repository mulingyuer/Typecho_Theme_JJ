<?php $list = getHomeRecommendedArticleList(); ?>
<?php
$currentCid = $this->is('single') ? (int) $this->cid : 0;
$visibleList = array();

foreach ($list as $item) {
    $title = isset($item['title']) ? trim((string) $item['title']) : '';
    $permalink = isset($item['permalink']) ? trim((string) $item['permalink']) : '';
    if ($title === '' || $permalink === '') {
        continue;
    }
    if ($currentCid > 0 && isset($item['cid']) && (int) $item['cid'] === $currentCid) {
        continue;
    }
    $visibleList[] = $item;
}
?>
<?php if (!empty($visibleList)): ?>
  <div class="recommended-article">
    <div class="recommended-article-content">
      <?php foreach ($visibleList as $item): ?>
        <?php
          $title = trim((string) $item['title']);
          $permalink = trim((string) $item['permalink']);
          $thumb = isset($item['thumb']) ? trim((string) $item['thumb']) : '';
          $emptyBg = themeResourceUrl('/images/home_recommended_article_empty.jpg');
        ?>
        <article class="recommended-article-item" itemscope itemtype="https://schema.org/Article">
          <a class="recommended-article-item-link" href="<?php echo headEscape($permalink); ?>" itemprop="url" target="_self" title="<?php echo headEscape($title); ?>" rel="bookmark">
            <figure class="recommended-article-item-media">
              <span
                class="recommended-article-item-media-bg"
                aria-hidden="true"
                style="background-image: url('<?php echo headEscape($emptyBg); ?>')"
              ></span>
              <img
                class="recommended-article-item-img"
                itemprop="image"
                src="<?php echo headEscape($thumb !== '' ? $thumb : $emptyBg); ?>"
                data-empty-src="<?php echo headEscape($emptyBg); ?>"
                alt="<?php echo headEscape($title); ?>"
                width="400"
                height="184"
                loading="lazy"
                decoding="async"
                referrerpolicy="no-referrer"
              >
            </figure>
            <h2 class="recommended-article-item-title" itemprop="headline"><?php echo headEscape($title); ?></h2>
            <span class="recommended-article-item-tag">
              <?php $this->options->homeRecommendedArticleTag();?>
            </span>
          </a>
        </article>
      <?php endforeach;?>
    </div>
  </div>
<?php endif;?>
