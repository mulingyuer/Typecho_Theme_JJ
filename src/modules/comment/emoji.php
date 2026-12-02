<?php
/** 表情面板唯一 id，供 aria-controls / aria-haspopup 关联 */
$jjEmojiPickerId = 'emoji-picker-' . md5(uniqid((string) mt_rand(), true));
?>
<div class="emoji">
  <div class="emoji-content">
    <button type="button" class="emoji-btn" aria-label="<?php echo htmlspecialchars(_t('表情'), ENT_QUOTES, 'UTF-8'); ?>" aria-haspopup="true" aria-expanded="false" aria-controls="<?php echo htmlspecialchars($jjEmojiPickerId, ENT_QUOTES, 'UTF-8'); ?>">
      <i class="jj-icon jj-icon-smile emoji-btn-icon"></i>
      <!-- <span class="emoji-btn-text">表情</span> -->
    </button>
    <div class="emoji-picker" id="<?php echo htmlspecialchars($jjEmojiPickerId, ENT_QUOTES, 'UTF-8'); ?>" role="dialog" aria-label="<?php echo htmlspecialchars(_t('选择表情'), ENT_QUOTES, 'UTF-8'); ?>">
      <div class="emoji-picker-arrow"></div>
      <div class="emoji-picker-content">
        <div class="emoji-picker-head" role="group">

        </div>
        <div class="emoji-picker-body">
          <div class="emoji-picker-slide">

          </div>
        </div>
      </div>
    </div>
  </div>
</div>