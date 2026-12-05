<div class="fixed-tool">
  <div class="fixed-tool-content">
    <div class="fixed-tool-item back-to-top">
      <i class="jj-icon jj-icon-arrow_up_fill fixed-tool-item-icon"></i>
    </div>
    <?php if ($this->options->isOpenDocSearch === 'on'): ?>
    <?php
    $docSearchAppId = trim((string) $this->options->docSearchAppId);
    $docSearchApiKey = trim((string) $this->options->docSearchApiKey);
    $docSearchIndexName = trim((string) $this->options->docSearchIndexName);
    // 三项配置齐全才输出 data-*，前端据此初始化；缺失时不渲染搜索按钮
    $docSearchReady = $docSearchAppId !== '' && $docSearchApiKey !== '' && $docSearchIndexName !== '';
    ?>
    <?php if ($docSearchReady): ?>
    <div class="fixed-tool-item docsearch-wrapper" data-app-id="<?php echo headEscape($docSearchAppId); ?>" data-api-key="<?php echo headEscape($docSearchApiKey); ?>" data-index-name="<?php echo headEscape($docSearchIndexName); ?>"></div>
    <?php endif;?>
    <?php endif;?>
    <?php if ($this->is('post') || $this->is('page')): ?>
    <div class="fixed-tool-item mobile-directory-tree-toggle">
      <i class="jj-icon jj-icon-unorderedlist fixed-tool-item-icon"></i>
    </div>
    <?php endif;?>
  </div>
</div>