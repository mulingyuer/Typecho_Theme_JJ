<?php
// 分页查询当前页评论（页码由 request 的 ?page=N 解析）
// 挂到 $this 上：need() 引入的各文件运行在独立方法调用栈，
// 局部变量无法跨文件共享，挂到 Archive 对象供 pagination.php 读取
$this->pagedComments = getPagedComments($this->currentPage, NOTIFICATION_PAGE_SIZE, true);
$pagedComments = $this->pagedComments;
$commentList = $pagedComments['list'];

/** 属性/文本统一 UTF-8 转义 */
$jjEscape = static function ($value): string {
	return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
};

/** 一次读取当前页所有 CID 的文章/独立页信息，循环内不再逐条查询 */
$postMap = getPostsByCids(array_column($commentList, 'cid'));
?>
<div class="notification-list">
  <?php renderSkeleton([
  	'selector' => 'list-skeleton',
  	'count'    => 3,
  	'item'     => ['type' => 'row', 'gap' => 24, 'children' => [
  		['type' => 'avatar', 'size' => 45],
  		['type' => 'column', 'gap' => 10, 'children' => [
  			['type' => 'line', 'width' => '10%'],
  			['type' => 'line', 'width' => '10%'],
  			['type' => 'line', 'width' => '100%'],
  		]],
  	]],
  ]);?>
  <div class="notification-list-content hidden">
    <?php if (!empty($commentList)): ?>
      <?php foreach ($commentList as $comment): ?>
        <?php
        $cid = intval($comment['cid']);
        $other = $postMap[$cid] ?? array('title' => '', 'permalink' => '', 'path' => '');
        // 摘要：先 strip_tags，再截断，最后统一转义，禁止输出评论格式化 HTML
        $summary = Typecho_Common::subStr(strip_tags((string) ($comment['text'] ?? '')), 0, 120, '...');
        $author = $jjEscape($comment['author'] ?? '');
        $permalink = (string) ($other['permalink'] ?? '');
        $title = (string) ($other['title'] ?? '');
        ?>
        <div class="notification-list-item">
          <div class="notification-list-item-avatar">
            <img loading="lazy" decoding="async" src="<?php echo $jjEscape(\Typecho\Common::gravatarUrl($comment['mail'] ?? '', 40)); ?>" alt="<?php echo $author; ?>">
          </div>
          <div class="notification-list-item-content">
            <div class="notification-list-item-title"><strong><?php echo $author; ?></strong> 回复了你的 <?php if ($permalink !== ''): ?><a class="notification-list-item-link" href="<?php echo $jjEscape($permalink); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo $jjEscape($title !== '' ? $title : $permalink); ?>"><?php echo $jjEscape($title); ?></a><?php endif;?></div>
            <div class="notification-list-item-msg"><?php echo $jjEscape($summary); ?></div>
            <div class="notification-list-item-footer">
              <div class="notification-list-item-footer-left">
                <time class="notification-list-item-time" datetime="<?php echo $jjEscape(date('c', intval($comment['created']))); ?>" itemprop="datePublished">
                  <?php timeFormatting(intval($comment['created']));?>
                </time>
              </div>
              <div class="notification-list-item-footer-right">
                <?php if ($this->user->pass('contributor', true)): ?>
                  <a class="notification-list-item-manage" href="<?php echo $jjEscape(getAdminUrl('manage-comments')); ?>?cid=<?php echo intval($comment['cid']); ?>">
                  <i class="jj-icon jj-icon-setting notification-list-item-manage-icon"></i>
                  <span>管理</span>
                </a>
                <?php endif;?>
                <?php if ($permalink !== ''): ?>
                  <a class="notification-list-item-comment" href="<?php echo $jjEscape(getCommentReplyUrl($permalink, (string) ($other['path'] ?? ''), $cid, intval($comment['coid']))); ?>" target="_self" title="<?php echo $jjEscape(_t('回复')); ?>">
                    <i class="jj-icon jj-icon-message notification-list-item-comment-icon"></i>
                    <span>回复</span>
                  </a>
                <?php endif;?>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach;?>
    <?php else: ?>
      <div class="notification-list-empty">暂无消息</div>
    <?php endif;?>
  </div>
</div>