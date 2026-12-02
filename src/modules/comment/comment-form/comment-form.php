<?php $this->comments()->to($comments);?>
<?php
/** 属性/文本统一 UTF-8 转义（Typecho 官方输出方法已转义的内容不再二次转义） */
$jjEscape = static function ($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
};
/** 记忆字段：remember(true) 返回原始 cookie 值用于服务端渲染 */
$jjRememberMail = $this->remember('mail', true);
$jjRememberAuthor = $this->remember('author', true);
$jjRememberUrl = $this->remember('url', true);
$jjRememberText = $this->remember('text', true);
?>
<div id="<?php $this->respondId();?>" class="comment-form-wrap" data-gravatar-prefix="<?php echo $jjEscape(getGravatarPrefix()); ?>">
  <form class="comment-form" method="post" action="<?php $this->commentUrl()?>" id="comment-form" role="form">
    <div class="comment-form-body">
      <div class="comment-form-avatar">
        <?php if ($this->user->hasLogin()): ?>
          <img loading="lazy" decoding="async" src="<?php echo $jjEscape(\Typecho\Common::gravatarUrl($this->author->mail, 40, 'X', null, $this->request->isSecure())); ?>" alt="<?php echo $jjEscape($this->author->screenName); ?>" width="40" height="40" />
        <?php else: ?>
          <?php $hasRememberMail = is_string($jjRememberMail) && trim($jjRememberMail) !== ''; ?>
          <?php if ($hasRememberMail): ?>
            <img loading="lazy" decoding="async" src="<?php echo $jjEscape(\Typecho\Common::gravatarUrl($jjRememberMail, 80)); ?>" alt="<?php echo $jjEscape(_t('评论头像')); ?>" width="40" height="40" />
          <?php else: ?>
            <img loading="lazy" decoding="async" src="<?php echo $jjEscape($this->options->themeUrl('/images/comment/default_avatar.svg'));?>" alt="<?php echo $jjEscape(_t('默认头像')); ?>" width="40" height="40" />
          <?php endif;?>
        <?php endif;?>
      </div>
      <div class="comment-form-content">
        <?php if (!$this->user->hasLogin()): ?>
        <div class="comment-form-input-group">
          <input class="comment-form-input" type="text" name="author" placeholder="<?php echo $jjEscape(_t('昵称')); ?>" value="<?php echo $jjEscape($jjRememberAuthor);?>" required pattern="\S+.*" autocomplete="nickname" />
          <input class="comment-form-input" type="email" name="mail" placeholder="<?php echo $jjEscape(_t('Email')); ?>" value="<?php echo $jjEscape($jjRememberMail);?>"<?php if ($this->options->commentsRequireMail): ?> required<?php endif;?> autocomplete="email" />
          <input class="comment-form-input" type="url" name="url" placeholder="<?php echo $jjEscape(_t('http://')); ?>" value="<?php echo $jjEscape($jjRememberUrl);?>"<?php if ($this->options->commentsRequireURL): ?> required pattern="\S+.*"<?php endif;?> autocomplete="url" />
        </div>
        <?php endif;?>
        <div class="comment-form-combination">
          <div class="comment-form-textarea-wrap">
            <textarea id="textarea" class="comment-form-textarea" name="text" placeholder="<?php echo $jjEscape(_t('写下你的评论，文明交流～')); ?>" required><?php echo $jjEscape($jjRememberText);?></textarea>
          </div>
          <div class="comment-form-footer">
            <div class="comment-form-tool">
              <?php $this->need("/modules/comment/emoji.php");?>
            </div>
            <div class="comment-form-btn-wrap">
              <?php $comments->cancelReply('<button class="comment-form-btn comment-form-cancel" type="button">' . $jjEscape(_t('放弃')) . '</button>');?>
              <button class="comment-form-btn comment-form-submit" type="submit"><?php _e('评论');?></button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </form>
</div>