<?php
/** 文章归档（通用） */
theme_include('header');
$__years = 0;
foreach ($groups as $__m) { $__years++; }
?>
<div class="page-hero">
  <h1><?php echo t('文章归档'); ?></h1>
  <p><?php echo t('共 %d 篇 · 按年份与月份整理', array((int)$total)); ?></p>
</div>
<div class="layout">
  <div>
    <?php if (!$groups): ?>
      <div class="empty-state">
        <img src="<?php echo e(asset('/assets/img/empty.svg')); ?>" alt="" width="180" height="131">
        <p><?php echo t('还没有发布文章'); ?></p>
      </div>
    <?php else: ?>
      <div class="archive-list">
        <?php foreach ($groups as $__y => $__months): ?>
          <section class="archive-group" id="y<?php echo (int)$__y; ?>">
            <h3 class="archive-year"><?php echo (int)$__y; ?> <span style="font-weight:400;font-size:12px">· <?php echo t('%d 篇', array(array_sum(array_map('count', $__months)))); ?></span></h3>
            <?php foreach ($__months as $__m => $__posts): ?>
              <div class="archive-month">
                <h4><?php echo (int)$__m; ?> <?php echo t('月'); ?> <span style="color:var(--muted);font-weight:400;font-size:12px">(<?php echo count($__posts); ?>)</span></h4>
                <?php foreach ($__posts as $__a): ?>
                  <div class="archive-item">
                    <time datetime="<?php echo e(date('Y-m-d', strtotime($__a['published_at']))); ?>"><?php echo date('m-d', strtotime($__a['published_at'])); ?></time>
                    <a href="<?php echo e(post_url($__a)); ?>"<?php echo post_link_attrs(); ?>><?php echo e($__a['title']); ?></a>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endforeach; ?>
          </section>
        <?php endforeach; ?>
      </div>
      <?php if ((int)$total >= 500): ?>
        <p class="field-tip" style="margin-top:18px"><?php echo t('仅展示最近 500 篇，更多请使用搜索或标签浏览。'); ?></p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
