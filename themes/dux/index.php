<?php
/** 首页 - Dux 风格 */
include __DIR__ . '/header.php';
$__hero = array();
foreach ($top as $__t) {
    $__hero[] = $__t;
}
if (count($__hero) < 3) {
    foreach ($posts as $__p2) {
        $__exists = false;
        foreach ($__hero as $__h) {
            if ($__h['id'] === $__p2['id']) {
                $__exists = true;
            }
        }
        if (!$__exists) {
            $__hero[] = $__p2;
        }
        if (count($__hero) >= 3) {
            break;
        }
    }
}
?>
<?php if (!empty($__hero)): ?>
<div class="hero">
  <?php $__main = $__hero[0]; ?>
  <a class="hero-main" href="<?php echo e(post_url($__main)); ?>">
    <?php if ($__main['cover']): ?><img src="<?php echo e(upload_url($__main['cover'])); ?>" alt="<?php echo e($__main['title']); ?>" fetchpriority="high"><?php endif; ?>
    <span class="mask">
      <span class="tagline"><?php echo e($__main['category_name'] ? $__main['category_name'] : t('推荐阅读')); ?></span>
      <h2><?php echo e($__main['title']); ?></h2>
      <p><?php echo e(excerpt($__main, 80)); ?></p>
    </span>
  </a>
  <div class="hero-side">
    <?php foreach (array_slice($__hero, 1, 2) as $__m): ?>
      <a class="hero-mini" href="<?php echo e(post_url($__m)); ?>">
        <?php if ($__m['cover']): ?><img src="<?php echo e(upload_url($__m['cover'])); ?>" alt="<?php echo e($__m['title']); ?>" loading="lazy"><?php endif; ?>
        <span class="mask"><h3><?php echo e($__m['title']); ?></h3></span>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php echo ad_slot('home_top'); ?>

<div class="layout">
  <div>
    <div class="section-head">
      <h2><?php echo t('最新文章'); ?></h2>
      <a class="more" href="<?php echo e(site_url('/sitemap.html')); ?>"><?php echo t('全部文章'); ?> →</a>
    </div>
    <div class="post-list">
      <?php if (!$posts): ?>
        <div class="empty-state"><div class="big">✍</div><p><?php echo t('还没有文章，去后台发布第一篇吧。'); ?></p></div>
      <?php endif; ?>
      <?php $__i = 0; foreach ($posts as $p): $__i++; ?>
        <?php partial('post-card', array('p' => $p)); ?>
        <?php if ($__i === 3): ?><?php echo ad_slot('home_middle'); ?><?php endif; ?>
      <?php endforeach; ?>
    </div>
    <?php echo paginate($page, $total, $per, site_url('/')); ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
