<?php
/** 独立页面（通用） */
theme_include('header');

$__content = preg_replace('/<img(?![^>]*loading=)/i', '<img loading="lazy" decoding="async"', $post['content']);
$__content = image_fallback_html($__content);
$__content = add_heading_anchors($__content);
$__content = highlight_code_blocks($__content);
$__content = wrap_content_tables($__content);
?>
<?php if (!empty($preview)): ?>
<div class="preview-banner" role="status"><b><?php echo t('草稿预览'); ?></b><span><?php echo t('仅自己可见；发布前不会出现在前台、搜索结果或 RSS 中。'); ?></span></div>
<?php endif; ?>

<div class="layout">
  <div>
    <article class="article">
      <header class="article-header">
        <h1><?php echo e($post['title']); ?></h1>
        <div class="article-meta">
          <span><?php echo icon('calendar', '', 15); ?> <?php echo date_fmt($post['updated_at'] ? $post['updated_at'] : $post['created_at'], 'Y-m-d'); ?></span>
          <span><?php echo icon('eye', '', 15); ?> <?php echo int_compact($post['views']); ?></span>
        </div>
      </header>
      <div class="article-body"><?php echo $__content; ?></div>
    </article>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
