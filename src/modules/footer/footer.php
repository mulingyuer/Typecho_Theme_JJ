<?php
$footer = getFooterViewData($this);
?>
<footer class="footer">
  <div class="footer-content">
    <?php if (!empty($footer['navigation'])): ?>
      <nav class="footer-item footer-links" aria-label="站点链接">
        <?php foreach ($footer['navigation'] as $item): ?>
          <a
            href="<?php echo headEscape($item['href']); ?>"
            target="<?php echo headEscape($item['target']); ?>"
            <?php if ($item['rel'] !== ''): ?>rel="<?php echo headEscape($item['rel']); ?>"<?php endif;?>
            title="<?php echo headEscape($item['title']); ?>"
          ><?php echo headEscape($item['label']); ?></a>
        <?php endforeach;?>
      </nav>
    <?php endif;?>
    <div class="footer-item">
      版权所有：<?php echo headEscape($footer['siteTitle']);?>
    </div>
    <div class="footer-item">
      联系地址：<?php echo headEscape($footer['address']);?>
    </div>
    <div class="footer-item">
      <span>联系邮箱：</span>
      <?php if ($footer['emailHref'] !== ''): ?>
        <a href="<?php echo headEscape($footer['emailHref']);?>" target="_self"><?php echo headEscape($footer['email']);?></a>
      <?php else: ?>
        <?php echo headEscape($footer['email']);?>
      <?php endif;?>
    </div>
    <div class="footer-item">
      <?php if ($footer['siteHref'] !== ''): ?>
        <a href="<?php echo headEscape($footer['siteHref']);?>" target="_self" title="<?php echo headEscape($footer['siteTitle']);?>">&copy;<?php echo $footer['copyrightYear']; ?> <?php echo headEscape($footer['siteTitle']);?></a>
      <?php else: ?>
        &copy;<?php echo $footer['copyrightYear']; ?> <?php echo headEscape($footer['siteTitle']);?>
      <?php endif;?>
    </div>
    <?php $this->options->filing();?>
    <div class="footer-item">
      Blog By <a href="https://typecho.org" target="_blank" rel="noopener noreferrer" title="Typecho">Typecho</a>
    </div>
  </div>
</footer>
