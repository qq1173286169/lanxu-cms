<?php
/** 首页 - JustNews 资讯门户风格 */
include __DIR__ . '/header.php';
$__lead = !empty($top) ? $top[0] : (!empty($posts) ? $posts[0] : null);
$__side = array_slice($posts, 0, 5);
$__grid = array_slice($posts, 1, 4);
?>
<?php echo ad_slot('home_top'); ?>

<?php if ($__lead): ?>
<div class="news-hero">
  <a class="news-lead" href="<?php echo e(post_url($__lead)); ?>">
    <?php if ($__lead['cover']): ?><img src="<?php echo e(upload_url($__lead['cover'])); ?>" alt="<?php echo e($__lead['title']); ?>" fetchpriority="high"><?php endif; ?>
    <span class="mask">
      <span class="tagline" style="color:#9fd7c6;font-size:11.5px;letter-spacing:.1em;margin-bottom:8px"><?php echo e($__lead['category_name'] ? $__lead['category_name'] : t('头条')); ?></span>
      <h2><?php echo e($__lead['title']); ?></h2>
      <span class="meta"><?php echo date_fmt($__lead['published_at']); ?> · <?php echo t('%s 阅读', array(reading_time($__lead['content']))); ?> · 👁 <?php echo int_compact($__lead['views']); ?></span>
    </span>
  </a>
  <div class="news-side">
    <div style="display:flex;justify-content:space-between;align-items:center;padding-bottom:10px;border-bottom:2px solid var(--brand)">
      <strong style="font-size:14px"><?php echo t('热读榜'); ?></strong>
      <span style="font-size:11.5px;color:var(--muted)"><?php echo t('实时更新'); ?></span>
    </div>
    <?php foreach ($__side as $__i => $__sp): ?>
      <a class="item" href="<?php echo e(post_url($__sp)); ?>">
        <span class="n"><?php echo $__i + 1; ?></span>
        <h4><?php echo e($__sp['title']); ?></h4>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($__grid): ?>
<div class="news-grid">
  <?php foreach ($__grid as $__gp): ?>
    <a class="news-card" href="<?php echo e(post_url($__gp)); ?>">
      <span class="pic"><img src="<?php echo e($__gp['cover'] ? upload_url($__gp['cover']) : asset('/assets/img/placeholder.svg')); ?>" alt="<?php echo e($__gp['title']); ?>" loading="lazy"></span>
      <span class="txt">
        <h3><?php echo e($__gp['title']); ?></h3>
        <span class="meta"><?php echo date_fmt($__gp['published_at']); ?> · <?php echo int_compact($__gp['views']); ?> <?php echo t('阅读'); ?></span>
      </span>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="layout">
  <div>
    <?php
    $__blocks = array_slice(get_categories(true), 0, 2);
    foreach ($__blocks as $__cat):
        $__cposts = get_posts(array('category' => $__cat['id'], 'limit' => 6));
        if (!$__cposts) {
            continue;
        }
    ?>
      <div class="cat-block">
        <div class="cat-head">
          <h2><span><?php echo e($__cat['name']); ?></span></h2>
          <a class="more" href="<?php echo e(category_url($__cat)); ?>" style="font-size:12.5px;color:var(--muted)"><?php echo t('更多'); ?> →</a>
        </div>
        <ul class="cat-list">
          <?php foreach ($__cposts as $__cp): ?>
            <li><a href="<?php echo e(post_url($__cp)); ?>"><?php echo e($__cp['title']); ?></a><time><?php echo date_fmt($__cp['published_at'], 'm-d'); ?></time></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>

    <div class="section-head" style="margin-top:6px"><h2><?php echo t('最新发布'); ?></h2><a class="more" href="<?php echo e(site_url('/sitemap.html')); ?>"><?php echo t('全部'); ?> →</a></div>
    <div class="post-list">
      <?php if (!$posts): ?><div class="empty-state"><div class="big">📰</div><p><?php echo t('还没有内容'); ?></p></div><?php endif; ?>
      <?php foreach ($posts as $p): ?><?php partial('post-card', array('p' => $p)); ?><?php endforeach; ?>
    </div>
    <?php echo paginate($page, $total, $per, site_url('/')); ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
