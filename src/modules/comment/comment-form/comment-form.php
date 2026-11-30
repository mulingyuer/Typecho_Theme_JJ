<?php $this->comments()->to($comments);?>
<div id="<?php $this->respondId();?>" class="comment-form-wrap" data-gravatar-prefix="<?php echo getGravatarPrefix(); ?>">
  <form class="comment-form" method="post" action="<?php $this->commentUrl()?>" id="comment-form" role="form">
    <div class="comment-form-body">
      <div class="comment-form-avatar">
        <?php if ($this->user->hasLogin()): ?>
          <img loading="lazy" decoding="async" src="<?php echo \Typecho\Common::gravatarUrl($this->author->mail, 40, 'X', null, $this->request->isSecure()); ?>" alt="<?php echo htmlspecialchars($this->author->screenName); ?>" width="40" height="40" />
        <?php else: ?>
          <?php $email = $this->remember('mail', true); if (!empty($email)): ?>
            <img loading="lazy" decoding="async" src="<?php echo \Typecho\Common::gravatarUrl($email, 80); ?>" alt="评论头像" width="80" height="80" />
          <?php else: ?>
            <img loading="lazy" decoding="async" src="<?php $this->options->themeUrl('/images/comment/default_avatar.svg');?>" alt="默认头像" width="40" height="40" />
          <?php endif;?>
        <?php endif;?>
      </div>
      <div class="comment-form-content">
        <?php if (!$this->user->hasLogin()): ?>
        <div class="comment-form-input-group">
          <input class="comment-form-input" type="text" name="author" placeholder="昵称" value="<?php $this->remember('author');?>" required pattern="\S+.*"/>
          <input class="comment-form-input" type="email" name="mail" placeholder="Email" value="<?php $this->remember('mail');?>"<?php if ($this->options->commentsRequireMail): ?> required<?php endif;?> />
          <input class="comment-form-input" type="url" name="url"  placeholder="<?php _e('http://');?>" value="<?php $this->remember('url');?>"<?php if ($this->options->commentsRequireURL): ?> required pattern="\S+.*"<?php endif;?> />
        </div>
        <?php endif;?>
        <div class="comment-form-combination">
          <div class="comment-form-textarea-wrap">
            <textarea id="textarea" class="comment-form-textarea" name="text" placeholder="请填写真实邮箱方便站长联系，并回复有效的内容！回复有效的内容！有效的内容！" required><?php $this->remember('text');?></textarea>
          </div>
          <div class="comment-form-footer">
            <div class="comment-form-tool">
              <?php $this->need("/modules/comment/emoji.php");?>
            </div>
            <div class="comment-form-btn-wrap">
              <?php $comments->cancelReply('<button class="comment-form-btn comment-form-cancel">放弃</button>');?>
              <button class="comment-form-btn comment-form-submit" type="submit"><?php _e('评论');?></button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </form>
</div>