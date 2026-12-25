<?php
/** 文章卡片（通用） */
if (!isset($p) || !$p) {
    return;
}
$__cover = $p['cover'] ? upload_url($p['cover']) : default_cover_url();
$__hl = isset($hl) ? $hl : '';
?>
<article class="post-card">
  <a class="thumb" href="<?php echo e(post_url($p)); ?>" aria-hidden="true" tabindex="-1">
    <?php if (lite_active()): ?>
      <span class="thumb-ph" aria-hidden="true"><?php echo e(mb_substr($p['title'], 0, 1)); ?></span>
    <?php else: ?>
      <?php echo image_fallback_html('<img src="' . e($__cover) . '" alt="' . e($p['title']) . '" loading="lazy" decoding="async">'); ?>
    <?php endif; ?>
  </a>
  <div class="body">
    <h3>
      <?php if (!empty($p['is_top'])): ?><span class="badge-top"><?php echo t('置顶'); ?></span><?php endif; ?>
      <a href="<?php echo e(post_url($p)); ?>"><?php echo $__hl !== '' ? highlight($p['title'], $__hl) : e($p['title']); ?></a>
    </h3>
    <p class="excerpt"><?php echo $__hl !== '' ? highlight(excerpt($p, 110), $__hl) : e(excerpt($p, 110)); ?></p>
    <div class="meta">
      <?php if (!empty($p['category_name'])): ?><a class="cat" href="<?php echo e(category_url(array('slug' => $p['category_slug']))); ?>"><?php echo e($p['category_name']); ?></a><?php endif; ?>
      <span><?php echo date_fmt($p['published_at']); ?></span>
      <span><?php echo t('%s 阅读', array(reading_time($p['content']))); ?></span>
      <span>👁 <?php echo int_compact($p['views']); ?></span>
      <?php if ((int)$p['likes'] > 0): ?><span>♥ <?php echo (int)$p['likes']; ?></span><?php endif; ?>
    </div>
  </div>
</article>
