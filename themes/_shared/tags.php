<?php
/** 标签云（通用） */
theme_include('header');
?>
<div class="page-hero">
  <h1><?php echo t('标签云'); ?></h1>
  <p><?php echo t('共 %d 个标签，点击查看相关文章', array(count($tags))); ?></p>
</div>
<div class="layout">
  <div>
    <?php if (!$tags): ?>
      <div class="empty-state">
        <img src="<?php echo e(asset('/assets/img/empty.svg')); ?>" alt="" width="180" height="131">
        <p><?php echo t('还没有标签'); ?></p>
      </div>
    <?php else: ?>
      <div class="tag-cloud">
        <?php foreach ($tags as $__t): ?>
          <a href="<?php echo e(tag_url($__t)); ?>">#<?php echo e($__t['name']); ?><span><?php echo (int)$__t['post_count']; ?></span></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
