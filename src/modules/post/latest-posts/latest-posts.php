<div class="latest-posts immersion-hide" role="complementary">
  <div class="latest-posts-content">
    <div class="latest-posts-head">
      <h3 class="latest-posts-title">最新文章</h3>
    </div>
    <div class="latest-posts-body">
      <?php
      // 主题内 Widget（带 text 列）需显式加载：只会命中本模块同目录文件，不影响其它页面
      require_once __DIR__ . '/LatestPosts.php';
      // 多取一条，排除当前文章后仍尽量展示 5 条；Widget 无排除当前文章的稳定参数
      $latestPostsPageSize = 6;
      $latestPostsLimit = 5;
      $latestPostsExcerptLength = 60;
      $this->widget('Widget_Contents_Post_LatestPosts', 'pageSize=' . $latestPostsPageSize)->to($posts);
      $latestPostsCurrentCid = isset($this->cid) ? intval($this->cid) : 0;
      $latestPostsShown = 0;
      $latestPostsTotal = 0;
      ?>
      <?php if ($posts->have()): ?>
        <?php while ($posts->next()): ?>
          <?php if ($latestPostsCurrentCid > 0 && intval($posts->cid) === $latestPostsCurrentCid) { continue; } ?>
          <?php if ($latestPostsShown >= $latestPostsLimit) { break; } ?>
          <?php
          $latestPostTitle = headEscape(trim((string) $posts->title));
          $latestPostLink = headEscape((string) $posts->permalink);
          if ($latestPostTitle === '' || $latestPostLink === '') { continue; }
          $latestPostExcerpt = trim((string) getLatestPostExcerpt($posts, $latestPostsExcerptLength));
          $latestPostLikeCount = intval(getLikeCount($posts));
          $latestPostsShown++;
          $latestPostsTotal++;
          ?>
          <a class="latest-posts-item" href="<?php echo $latestPostLink; ?>" target="_self" title="<?php echo $latestPostTitle; ?>">
            <div class="latest-posts-item-title"><?php echo $latestPostTitle; ?></div>
            <?php if ($latestPostExcerpt !== ''):
              $latestPostExcerpt = headEscape($latestPostExcerpt); ?>
              <div class="latest-posts-item-excerpt"><?php echo $latestPostExcerpt; ?></div>
            <?php endif; ?>
            <div class="latest-posts-item-other">
              <span class="latest-posts-item-other-item"><?php echo $latestPostLikeCount; ?>点赞</span>
              <span> · </span>
              <span class="latest-posts-item-other-item"><?php $posts->commentsNum(_t('0'), _t('1'), _t('%d'));?>评论</span>
            </div>
          </a>
        <?php endwhile;?>
      <?php endif;?>
      <?php if ($latestPostsTotal <= 0): ?>
        <div class="latest-posts-empty">暂无文章</div>
      <?php endif;?>
    </div>
  </div>
</div>