<?php
/** 侧边栏（通用） */
$__hot = Cache::remember('sidebar_hot_' . locale(), 600, function () {
    return DB::all('SELECT id,title,slug,views,cover,published_at FROM ' . DB::table('posts') . ' WHERE type=\'post\' AND status=\'publish\' ORDER BY views DESC, id DESC LIMIT 5');
});
$__cats = get_categories(true);
$__tags = get_tags(24);
$__lw = 'status=1';
if (opt_bool('links_require_backlink') && has_col('links', 'backlink')) {
    $__lw .= ' AND backlink=1';
}
$__links = DB::all('SELECT * FROM ' . DB::table('links') . ' WHERE ' . $__lw . ' ORDER BY sort ASC, id DESC LIMIT 12');
$__stats = array(
    'posts' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('posts') . ' WHERE type=\'post\' AND status=\'publish\''),
    'comments' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' WHERE status=\'approved\''),
    'views' => (int)DB::val('SELECT SUM(views) FROM ' . DB::table('posts')),
);
?>
<aside class="sidebar">
  <div class="widget">
    <div class="about-widget">
      <img class="avatar" src="<?php echo e(opt('site_logo') ? upload_url(opt('site_logo')) : asset('/assets/img/avatar.svg')); ?>" alt="<?php echo e(opt('site_name')); ?>">
      <h4><?php echo e(opt('site_name')); ?></h4>
      <p><?php echo e(opt('site_description')); ?></p>
      <div class="about-stats">
        <div><strong><?php echo $__stats['posts']; ?></strong><?php echo t('文章'); ?></div>
        <div><strong><?php echo $__stats['comments']; ?></strong><?php echo t('评论'); ?></div>
        <div><strong><?php echo int_compact($__stats['views']); ?></strong><?php echo t('浏览'); ?></div>
      </div>
    </div>
  </div>

  <?php echo ad_slot('sidebar'); ?>

  <div class="widget">
    <h3><?php echo t('热门文章'); ?></h3>
    <div class="body">
      <ul class="hot-list">
        <?php if (!$__hot): ?><li class="muted"><?php echo t('暂无内容'); ?></li><?php endif; ?>
        <?php foreach ($__hot as $__i => $__hp): ?>
          <li>
            <span class="i"><?php echo $__i + 1; ?></span>
            <a href="<?php echo e(post_url($__hp)); ?>"><?php echo e($__hp['title']); ?></a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>

  <div class="widget">
    <h3><?php echo t('分类目录'); ?></h3>
    <div class="body">
      <ul class="cat-list-simple">
        <?php foreach ($__cats as $__c): ?>
          <li><a href="<?php echo e(category_url($__c)); ?>"><?php echo e($__c['name']); ?><span><?php echo (int)$__c['post_count']; ?></span></a></li>
        <?php endforeach; ?>
        <?php if (!$__cats): ?><li class="muted"><?php echo t('暂无分类'); ?></li><?php endif; ?>
      </ul>
    </div>
  </div>

  <div class="widget">
    <h3><?php echo t('标签云'); ?></h3>
    <div class="body">
      <div class="tag-cloud">
        <?php foreach ($__tags as $__tg): ?>
          <a href="<?php echo e(tag_url($__tg)); ?>">#<?php echo e($__tg['name']); ?></a>
        <?php endforeach; ?>
        <?php if (!$__tags): ?><span class="muted"><?php echo t('暂无标签'); ?></span><?php endif; ?>
      </div>
    </div>
  </div>

  <?php if ($__links && opt_bool('links_sidebar_enable', true)): ?>
  <div class="widget">
    <h3><?php echo t('友情链接'); ?></h3>
    <div class="body">
      <div class="tag-cloud">
        <?php foreach ($__links as $__l): ?>
          <a href="<?php echo e($__l['url']); ?>" target="_blank" rel="nofollow noopener"><?php echo e($__l['name']); ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="widget">
    <h3><?php echo t('站点信息'); ?></h3>
    <div class="body" style="font-size:12.5px;color:var(--muted);line-height:2">
      <?php if (opt_bool('footer_show_sitemap', true)): ?><div><?php echo e(footer_sitemap_label()); ?>：<a href="<?php echo e(site_url('/sitemap.html')); ?>" target="_blank" rel="noopener">HTML</a> · <a href="<?php echo e(site_url('/sitemap.xml')); ?>" target="_blank" rel="noopener">XML</a></div><?php endif; ?>
      <?php if (opt_bool('rss_enable', true) && opt_bool('footer_show_rss', true)): ?><div><?php echo e(footer_rss_label()); ?>：<a href="<?php echo e(site_url('/rss.xml')); ?>" target="_blank" rel="noopener">rss.xml</a></div><?php endif; ?>
      <?php if (opt('site_icp')): ?><div><?php echo t('备案号'); ?>：<?php echo icp_link(); ?></div><?php endif; ?>
    </div>
  </div>
</aside>
