<article class="article-content" itemscope itemtype="https://schema.org/BlogPosting">
  <div class="article-content-card">
    <div class="article-content-card-head" itemprop="author" itemscope itemtype="https://schema.org/Person">
      <h1 class="article-content-title"><?php $this->title()?></h1>
      <div class="article-content-author">
        <a class="article-content-author-name"  href="<?php $this->author->permalink();?>" target="_self" itemprop="url" itemprop="name" rel="author"><?php $this->author();?></a>
        <time class="article-content-time" datetime="<?php $this->date('c');?>" itemprop="datePublished"><?php $this->date('Y-m-d H:i');?></time>
        <span class="article-content-views">
          <i class="jj-icon jj-icon-eye article-content-views-icon"></i><?php echo articleViews($this); ?>
        </span>
        <span class="article-content-reading-time">
        <i class="jj-icon jj-icon-time-circle article-content-reading-time-icon"></i><?php echo articleReadingTime($this->content); ?>
        </span>
        <?php if ($this->user->hasLogin()): ?>
        <?php $editPage = $this->is('post') ? 'post' : 'page'; ?>
        <a class="article-content-edit-btn" href="<?php echo $this->options->adminUrl(); ?>write-<?php echo $editPage; ?>.php?cid=<?php echo $this->cid; ?>" target="_self">编辑</a>
        <?php endif;?>
      </div>
    </div>
    <div class="article-content-card-body">
      <?php $titleImg = getArticleTitleImg($this);?>
        <?php if ($titleImg): ?>
        <img class="article-content-title-img" src="<?php echo headEscape($titleImg); ?>" alt="<?php echo headEscape($this->title); ?>" loading="eager" decoding="async" fetchpriority="high">
      <?php endif;?>
      <?php
        // 公式检测只看 Markdown 原文，Mermaid 检测看解析后的 HTML；结果只用于决定是否加载增强模块，不落库
        $markdownSource = getMarkdownSource($this);
        $mermaidSources = collectMermaidSources($this->content);
        $articleEnhancements = detectMarkdownEnhancements($this->content, $markdownSource);
      ?>
      <div class="article-content-markdown markdown-body"
           data-markdown-root
           data-enable-code-block="true"
           data-enable-image-zoom="true"
           data-code-theme="<?php echo getArticleHighlightTheme($this); ?>"<?php renderMarkdownEnhancementAttrs($articleEnhancements, $mermaidSources); ?>>
        <?php $this->need('/modules/markdown/markdown.php');?>
      </div>
      <?php $references = seoReferences($this);?>
      <?php if (!empty($references)): ?>
      <section class="article-content-references" aria-label="参考资料">
        <h2 class="article-content-references-title">参考资料</h2>
        <ol class="article-content-references-list">
          <?php foreach ($references as $reference): ?>
          <li class="article-content-references-item">
            <a class="article-content-references-link" href="<?php echo headEscape($reference['url']); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php echo headEscape($reference['title']); ?></a>
          </li>
          <?php endforeach;?>
        </ol>
      </section>
      <?php endif;?>
    </div>
  </div>
</article>
