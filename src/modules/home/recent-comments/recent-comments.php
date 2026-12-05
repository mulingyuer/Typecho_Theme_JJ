<?php
/** 属性/文本统一 UTF-8 转义 */
$jjEscape = static function ($value): string {
	return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
};
?>
<div class="recent-comments">
  <div class="recent-comments-content">
    <div class="recent-comments-head">
      <i class="jj-icon jj-icon-comment recent-comments-head-icon"></i>
      <h3 class="recent-comments-title">最近评论</h3>
    </div>
    <div class="recent-comments-body">
      <?php renderSkeleton([
      	'selector' => 'recent-comments-skeleton',
      	'count'    => 3,
      	'item'     => ['type' => 'row', 'gap' => 10, 'children' => [
      		['type' => 'avatar', 'size' => 36],
      		['type' => 'column', 'gap' => 4, 'children' => [
      			['type' => 'line', 'width' => '40%'],
      			['type' => 'line'],
      		]],
      	]],
      ]);?>
      <div class="recent-comments-list hidden">
        <?php $this->widget('Widget_Comments_Recent', 'pageSize=6')->to($comments);?>
        <?php if (!$comments->have()): ?>
          <div class="recent-comments-list-placeholder">暂无评论</div>
        <?php else: ?>
          <?php while ($comments->next()): ?>
          <?php
          // 作者：author(false) 只负责输出且返回 null，这里直接取 Widget 过滤后的 author 属性值再转义
          $author = $jjEscape($comments->author);
          // 摘要：官方 excerpt() 先 strip_tags 再截断，内部为纯文本；此处统一收集后转义输出
          ob_start();
          $comments->excerpt(120);
          $excerpt = (string) ob_get_clean();
          ?>
          <a class="recent-comments-list-item" href="<?php $comments->permalink();?>" target="_self" title="<?php echo $author; ?>">
            <div class="recent-comments-list-item-avatar">
              <?php $comments->gravatar(40);?>
            </div>
            <div class="recent-comments-list-item-content">
              <div class="recent-comments-list-item-title"><?php echo $author; ?></div>
              <div class="recent-comments-list-item-msg"><?php echo $jjEscape($excerpt); ?></div>
            </div>
          </a>
          <?php endwhile;?>
        <?php endif;?>
      </div>
    </div>
    <?php if ($this->user->hasLogin()): ?>
    <div class="recent-comments-footer">
      <a class="recent-comments-management-btn" href="<?php echo $jjEscape(getAdminUrl('manage-comments')); ?>" target="_self">
        <span>管理评论</span>
        <i class="jj-icon jj-icon-right recent-comments-management-btn-icon"></i>
      </a>
    </div>
    <?php endif;?>
  </div>
</div>