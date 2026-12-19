<?php if ( ! defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}
?>
<!DOCTYPE html>
<html lang="<?php echo headEscape(seoLanguage()); ?>">
  <?php $this->need('/modules/notes/notes.php');?>
<head>
  <?php $this->need('/modules/default-head/default-head.php');?>
  <?php $this->need('/modules/head/markdown_theme.php');?>
  <!--VITE_HEAD_TAGS-->
  <?php //head标签底部插入代码 ?>
  <?php $this->options->headInsertCode();?>
</head>
<body>
  <?php $this->need('/modules/header/header.php');?>
  <main class="main no-nav" role="main">
    <div class="container">
      <div class="main-content page-content">
        <div class="main-left">
          <?php $this->need('/modules/article-tool/article-tool.php');?>
          <div class="article-content-wrapper">
            <?php $this->need('/modules/article-content/article-content.php');?>
            <?php $this->need('/modules/copyright/copyright.php');?>
          </div>
          <?php $this->need('/modules/comment/comment.php');?>
        </div>
        <div class="main-right">
          <?php $this->need('/modules/article-author/article-author.php');?>
          <?php $this->need('/modules/post/directory-tree/directory-tree.php');?>
        </div>
      </div>
    </div>
  </main>
  <?php $this->need('/modules/fixed-tool/fixed-tool.php');?>
  <?php $this->need('/modules/post/mobile-directory-tree/mobile-directory-tree.php');?>
  <?php renderSeoJsonLd($this); ?>
  <?php //body标签底部插入代码 ?>
  <?php $this->options->bodyInsertCode();?>
  <?php //typecho 插件挂接点 ?>
  <?php $this->footer();?>
</body>
</html>
