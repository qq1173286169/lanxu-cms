<?php
/** 独立页面（通用） */
theme_include('header');
$__content = preg_replace('/<img(?![^>]*loading=)/i', '<img loading="lazy" decoding="async"', $post['content']);
$__content = add_heading_anchors($__content);
$__content = highlight_code_blocks($__content);
?>
<div class="layout">
  <div>
    <article class="article">
      <header class="article-header">
        <h1><?php echo e($post['title']); ?></h1>
        <div class="article-meta">
          <span>📅 <?php echo date_fmt($post['updated_at'] ? $post['updated_at'] : $post['created_at'], 'Y-m-d'); ?></span>
          <span>👁 <?php echo int_compact($post['views']); ?></span>
        </div>
      </header>
      <div class="article-body"><?php echo $__content; ?></div>
    </article>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
