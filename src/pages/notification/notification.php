<?php

/**
 * notification
 *
 * @package custom
 */
if (! defined('__TYPECHO_ROOT_DIR__')) {
  exit;
}
?>
<?php if (! isAjax()): ?>
  <!DOCTYPE html>
  <html lang="<?php echo headEscape(seoLanguage()); ?>">
  <?php $this->need('/modules/notes/notes.php'); ?>

  <head>
    <?php $this->need('/modules/default-head/default-head.php'); ?>
    <!--VITE_HEAD_TAGS-->
    <?php //head标签底部插入代码
    ?>
    <?php $this->options->headInsertCode(); ?>
  </head>

  <body>
    <?php $this->need('/modules/header/header.php'); ?>
    <main class="main no-nav" role="main">
      <div class="container">
        <div class="main-content notification-content">
          <div class="main-left">
          <?php endif; ?>
          <?php $this->need('pages/notification/components/list.php'); ?>
          <?php $this->need('pages/notification/components/pagination.php'); ?>
          <?php if (! isAjax()): ?>
          </div>
        </div>
      </div>
    </main>
    <?php $this->need('/modules/fixed-tool/fixed-tool.php'); ?>
    <?php //body标签底部插入代码
    ?>
    <?php $this->options->bodyInsertCode(); ?>
    <?php renderSeoJsonLd($this); ?>
    <?php //typecho 插件挂接点
    ?>
    <?php $this->footer(); ?>
  </body>

  </html>
<?php endif; ?>