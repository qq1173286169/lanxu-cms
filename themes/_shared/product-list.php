<?php
/** 产品列表（通用） */
theme_include('header');
?>
<div class="page-hero">
  <h1><?php echo t('产品中心'); ?></h1>
  <p><?php echo t('我们的产品与解决方案，点击查看详情'); ?></p>
</div>
<div class="layout">
  <div>
    <?php if (!$posts): ?>
      <div class="empty-state"><div class="big"><?php echo icon('shopping-bag', '', 40); ?></div><p><?php echo t('暂无产品，请在后台添加。'); ?></p></div>
    <?php endif; ?>
    <div class="product-grid">
      <?php foreach ($posts as $__pr): ?>
        <a class="product-card" href="<?php echo e(post_url($__pr)); ?>">
          <div class="pic"><?php echo image_fallback_html('<img src="' . e($__pr['cover'] ? upload_url($__pr['cover']) : asset('/assets/img/placeholder.svg')) . '" alt="' . e($__pr['title']) . '" loading="lazy">'); ?></div>
          <div class="body">
            <h3><?php echo e($__pr['title']); ?></h3>
            <p><?php echo e(excerpt($__pr, 60)); ?></p>
            <div class="price"><?php echo $__pr['price'] !== null && $__pr['price'] !== '' ? '¥' . number_format((float)$__pr['price'], 2) : t('面议'); ?><small><?php echo t('查看详情'); ?> →</small></div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
    <?php echo paginate($page, $total, $per, $base); ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
