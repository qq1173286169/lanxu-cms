<?php /** 公共底部 - Dux 风格 */ ?>
  </div><!-- /.container -->
</main>
<footer class="site-footer">
  <div class="container">
    <div class="footer-grid">
      <div>
        <h4><?php echo e(opt('site_name')); ?></h4>
        <p><?php echo e(opt('site_description')); ?></p>
        <?php $__st = site_stats(); ?>
        <p style="font-size:12px;color:#7f90a8"><?php echo t('文章 %d 篇 · 评论 %d 条 · 访问 %s', array($__st['posts'], $__st['comments'], int_compact($__st['views']))); ?></p>
      </div>
      <div>
        <h4><?php echo t('快速导航'); ?></h4>
        <ul class="footer-links">
          <li><a href="<?php echo e(site_url('/')); ?>"><?php echo t('首页'); ?></a></li>
          <li><a href="<?php echo e(site_url('/products')); ?>"><?php echo t('产品中心'); ?></a></li>
          <?php if (opt_bool('footer_show_sitemap', true)): ?><li><a href="<?php echo e(site_url('/sitemap.html')); ?>"><?php echo e(footer_sitemap_label()); ?></a></li><?php endif; ?>
          <?php if (opt_bool('rss_enable', true) && opt_bool('footer_show_rss', true)): ?><li><a href="<?php echo e(site_url('/rss.xml')); ?>"><?php echo e(footer_rss_label()); ?></a></li><?php endif; ?>
          <li><a href="<?php echo e(site_url('/login')); ?>"><?php echo t('登录 / 注册'); ?></a></li>
        </ul>
      </div>
      <div>
        <h4><?php echo t('分类'); ?></h4>
        <ul class="footer-links">
          <?php foreach (array_slice(get_categories(), 0, 5) as $__fc): ?>
            <li><a href="<?php echo e(category_url($__fc)); ?>"><?php echo e($__fc['name']); ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <div>© <?php echo date('Y'); ?> <?php echo e(opt('site_name')); ?>. <?php echo e(opt('footer_text') !== '' ? opt('footer_text') : t('保留所有权利')); ?></div>
      <div class="beian">
        <?php echo icp_link(); ?>
        <?php echo police_link(); ?>
        <?php if (opt_bool('footer_show_sitemap', true)): ?>
          <a href="<?php echo e(site_url('/sitemap.html')); ?>" target="_blank"><?php echo e(footer_sitemap_label()); ?></a>
          <a href="<?php echo e(site_url('/sitemap.xml')); ?>" target="_blank">XML</a>
        <?php endif; ?>
        <?php if (opt_bool('rss_enable', true) && opt_bool('footer_show_rss', true)): ?><a href="<?php echo e(site_url('/rss.xml')); ?>" target="_blank"><?php echo e(footer_rss_label()); ?></a><?php endif; ?>
        <a href="<?php echo e(lang_switch_url()); ?>"><?php echo locale() === 'en' ? '中文' : 'English'; ?></a>
      </div>
    </div>
  </div>
  <div class="container"><?php theme_include('footer-meta'); ?></div>
</footer>
<button class="back-top" id="backTop" type="button" aria-label="<?php echo t('返回顶部'); ?>">↑</button>
<div class="pwa-bar" id="pwaBar">
  <div class="txt"><strong><?php echo t('安装到桌面'); ?></strong><?php echo t('离线也能阅读，启动更快'); ?></div>
  <button type="button" data-install><?php echo t('安装'); ?></button>
  <button type="button" class="close" aria-label="close">✕</button>
</div>
<?php if (opt_bool('progress_enable', true)): ?><div class="read-progress" id="readProgress" aria-hidden="true"><i></i></div><?php endif; ?>
<script src="<?php echo e(asset('/assets/js/app.js')); ?>" defer></script>
<?php if (trim(opt('custom_js')) !== ''): ?>
<script id="customJs"><?php echo opt('custom_js'); ?></script>
<?php endif; ?>
</body>
</html>
