<?php
$isArticleInfinite = $this->options->paginationType === 'infinite';
$ArticleTarget = $isArticleInfinite ? '_blank' : '_self';
$configuredStickyCidMap = $this->parameter->stickyCidMap ?? null;
$stickyCidMap = is_array($configuredStickyCidMap) ? $configuredStickyCidMap : array();
$hasStickyFilter = !empty($stickyCidMap);
$stickyFilteredCount = 0;
$stickyRenderedCount = 0;
ob_start();
?>
<?php while ($this->next()): ?>
<?php
$articleCid = (int) $this->cid;
$isStickyInstance = !empty($this->isStickyArticle);
// 配置为置顶但不是预先压入的实例，属于普通分页结果，跳过以避免重复
if ($hasStickyFilter && isset($stickyCidMap[$articleCid]) && !$isStickyInstance) {
  $stickyFilteredCount++;
  continue;
}
$stickyRenderedCount++;

// 首屏 SSR 条目登记，供页面底部 JSON-LD ItemList 使用
if (!isAjax()) {
  global $jjSeoItemList;
  if (!is_array($jjSeoItemList)) {
    $jjSeoItemList = array();
  }
  $jjSeoItemList[] = array(
    'title' => (string) $this->title,
    'url' => seoAbsoluteUrl($this->permalink),
  );
}
$thumbnail = articleThumbnail($this);
$thumbnailUrl = $thumbnail !== '' ? seoAbsoluteUrl($thumbnail) : '';
if ($thumbnailUrl !== '' && !isSafeImageUrl($thumbnailUrl)) {
  $thumbnailUrl = '';
}
?>
  <article class="article-card" data-link="<?php $this->permalink();?>" itemscope itemtype="https://schema.org/BlogPosting">
    <div class="article-card-head">
      <span class="article-card-user" itemprop="author">
        <span itemprop="name" rel="author"><?php $this->author();?></span>
      </span>
      <time class="article-card-time" datetime="<?php $this->date('c');?>" itemprop="datePublished"><?php timeFormatting($this->created);?></time>
      <span class="article-card-category">
        <?php $categories = array_slice(is_array($this->categories) ? $this->categories : array(), 0, 2);?>
        <?php if (!empty($categories)): ?>
          <?php foreach ($categories as $category): ?>
            <a class="article-card-category-link" target="<?php echo $ArticleTarget; ?>" href="<?php echo headEscape($category['permalink'] ?? ''); ?>" title="<?php echo headEscape($category['name'] ?? ''); ?>">
              <?php echo headEscape($category['name'] ?? ''); ?>
            </a>
          <?php endforeach;?>
        <?php else: ?>
          <span class="article-card-category-separator">·</span>
        <?php endif;?>
      </span>
    </div>
    <div class="article-card-body">
      <div class="article-card-main">
        <h2 class="article-card-title" itemprop="name headline"><?php $this->sticky();?><a class="article-card-title-link" href="<?php $this->permalink();?>" target="<?php echo $ArticleTarget; ?>" itemprop="url"><?php $this->title();?></a></h2>
        <p class="article-card-desc" itemprop="articleBody"><?php $this->excerpt(300);?></p>
        <div class="article-card-footer" >
          <div class="article-card-footer-left" itemprop="interactionCount">
            <span class="article-card-footer-item">
              <i class="jj-icon jj-icon-eye article-card-footer-item-icon"></i>
              <span><?php echo numUnitConversion(articleViews($this)); ?></span>
            </span>
            <span class="article-card-footer-item">
              <i class="jj-icon jj-icon-like article-card-footer-item-icon"></i>
              <span><?php echo numUnitConversion(getLikeCount($this)); ?></span>
            </span>
            <a class="article-card-footer-item comments" href="<?php $this->permalink()?>#comments" target="<?php echo $ArticleTarget; ?>" title="文章评论">
              <i class="jj-icon jj-icon-message article-card-footer-item-icon"></i>
              <span><?php echo numUnitConversion($this->commentsNum); ?></span>
            </a>
          </div>
          <?php $articleTags = array_slice(is_array($this->tags) ? $this->tags : array(), 0, 3);?>
          <?php if (!empty($articleTags)): ?>
          <div class="article-card-footer-right">
            <?php foreach ($articleTags as $tag): ?>
              <a class="article-card-tag" href="<?php echo headEscape($tag['permalink'] ?? ''); ?>" target="<?php echo $ArticleTarget; ?>" title="<?php echo headEscape($tag['name'] ?? ''); ?>"><?php echo headEscape($tag['name'] ?? ''); ?></a>
            <?php endforeach;?>
          </div>
          <?php endif;?>
        </div>
      </div>
      <?php if ($thumbnailUrl !== ''): ?>
      <div class="article-card-thumb">
        <img class="article-card-thumb-img" src="<?php echo headEscape($thumbnailUrl); ?>" loading="lazy" decoding="async" data-error="<?php $this->options->themeUrl('/images/loading_error.gif');?>" alt="<?php echo headEscape($this->title); ?>">
      </div>
      <?php endif;?>
    </div>
  </article>
  <?php endwhile;?>
<?php
$articleCardsHtml = ob_get_clean();
$showFilteredEmptyHint = !$isArticleInfinite && !isAjax() && $hasStickyFilter && $stickyFilteredCount > 0 && $stickyRenderedCount === 0;
$articleWrapAttributes = 'class="article-card-wrap"';
if ($hasStickyFilter) {
  $articleWrapAttributes .= ' data-sticky-filter-enabled="1" data-filtered-count="' . $stickyFilteredCount . '" data-rendered-count="' . $stickyRenderedCount . '"';
}
?>
<div <?php echo $articleWrapAttributes; ?>>
<?php echo $articleCardsHtml; ?>
<?php if ($showFilteredEmptyHint): ?>
  <div class="article-sticky-filter-empty">本页文章已在首页第 1 页置顶显示</div>
<?php endif;?>
</div>
