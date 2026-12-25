<?php
/** 友情链接（通用） */
theme_include('header');
?>
<div class="page-hero">
  <h1><?php echo t('友情链接'); ?></h1>
  <p><?php echo t('欢迎交换友链，请在留言中附上站点名称、地址与简介'); ?></p>
</div>
<div class="layout">
  <div>
    <?php if (!$links): ?>
      <div class="empty-state">
        <img src="<?php echo e(asset('/assets/img/empty.svg')); ?>" alt="" width="180" height="131">
        <p><?php echo t('暂时还没有友链，欢迎成为第一个'); ?></p>
      </div>
    <?php else: ?>
      <div class="links-grid">
        <?php foreach ($links as $__l): ?>
          <a class="link-card" href="<?php echo e($__l['url']); ?>" target="_blank" rel="noopener nofollow">
            <img src="<?php echo e($__l['logo'] ? upload_url($__l['logo']) : asset('/assets/img/icon-192.png')); ?>" alt="<?php echo e($__l['name']); ?>" loading="lazy" width="40" height="40">
            <span>
              <span class="lc-name"><?php echo e($__l['name']); ?></span>
              <span class="lc-desc"><?php echo e(parse_url($__l['url'], PHP_URL_HOST)); ?></span>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if (opt('contact_email')): ?>
      <div class="notice" style="margin-top:20px"><?php echo t('申请友链请联系：%s', array('<a href="mailto:' . e(opt('contact_email')) . '">' . e(opt('contact_email')) . '</a>')); ?></div>
    <?php endif; ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
