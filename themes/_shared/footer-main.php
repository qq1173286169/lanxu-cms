<?php
/** 全站统一页脚：每一项都由后台「站点与外观 → 页脚显示项」控制；精简模式只收起快速导航、品牌介绍、语言和 RSS */
$__quick = footer_quick_links();
$__compact = opt_bool('footer_compact');
$__links = opt_bool('footer_show_links', true) ? footer_friend_links((int)opt('footer_links_limit', 16)) : array();
$__showBrand = opt_bool('footer_show_brand', true);
$__showQuick = !$__compact && opt_bool('footer_show_quicknav', false) && $__quick;
$__cols = ($__showBrand ? 1 : 0) + ($__showQuick ? 1 : 0);
?>
<footer class="site-footer">
  <div class="container">
    <?php if ($__cols > 0): ?>
    <div class="footer-grid footer-cols-<?php echo (int)$__cols; ?>">
      <?php if ($__showBrand): ?>
      <div class="footer-brand">
        <h4><?php echo e(trim((string)opt('footer_brand_title', '')) !== '' ? opt('footer_brand_title') : opt('site_name')); ?></h4>
        <?php if (!$__compact && opt_bool('footer_show_brand_text', true)): ?>
          <p><?php echo e(trim((string)opt('footer_brand_text', '')) !== '' ? opt('footer_brand_text') : opt('site_description')); ?></p>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if ($__showQuick): ?>
      <div>
        <h4><?php echo e(trim((string)opt('footer_quicknav_title', '')) !== '' ? opt('footer_quicknav_title') : t('快速导航')); ?></h4>
        <ul class="footer-links">
          <?php foreach ($__quick as $__l): ?>
            <li><a href="<?php echo e($__l['url']); ?>"><?php echo e($__l['name']); ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>

    </div>
    <?php endif; ?>

    <?php if ($__links): ?>
    <div class="footer-friend-links">
      <span class="footer-friend-title"><?php echo e(trim((string)opt('footer_links_title', '')) !== '' ? opt('footer_links_title') : t('友情链接')); ?></span>
      <div class="footer-friend-list">
        <?php foreach ($__links as $__l): ?>
          <a href="<?php echo e($__l['url']); ?>" target="_blank" rel="nofollow noopener" title="<?php echo e($__l['name']); ?>">
            <?php if (!empty($__l['logo'])): ?><img src="<?php echo e(upload_url($__l['logo'])); ?>" alt="" loading="lazy" width="16" height="16"><?php endif; ?>
            <?php echo e($__l['name']); ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php echo ad_slot('footer'); ?>

    <div class="footer-bottom">
      <?php if (trim((string)opt('footer_html', '')) !== ''): ?>
        <div class="footer-copy footer-custom"><?php echo opt('footer_html'); ?></div>
      <?php elseif (opt_bool('footer_show_copyright', true)): ?>
        <div class="footer-copy"><?php echo e(footer_copyright_text()); ?></div>
      <?php endif; ?>
      <div class="beian">
        <?php echo icp_link(); ?>
        <?php echo police_link(); ?>
        <?php if (opt_bool('footer_show_sitemap', true)): ?>
          <a href="<?php echo e(site_url('/sitemap.html')); ?>" target="_blank" rel="noopener"><?php echo e(footer_sitemap_label()); ?></a>
          <a href="<?php echo e(site_url('/sitemap.xml')); ?>" target="_blank" rel="noopener">XML</a>
        <?php endif; ?>
        <?php if (!$__compact && opt_bool('rss_enable', true) && opt_bool('footer_show_rss', true)): ?>
          <a href="<?php echo e(site_url('/rss.xml')); ?>" target="_blank" rel="noopener"><?php echo e(footer_rss_label()); ?></a>
        <?php endif; ?>
        <?php if (opt_bool('privacy_enable', true) && opt_bool('footer_show_privacy', true)): ?>
          <button type="button" class="footer-privacy-link" data-privacy-open><?php echo e(opt('privacy_footer_label', t('隐私政策'))); ?></button>
        <?php endif; ?>
        <?php if (opt_bool('cookie_more_enable', true) && opt_bool('footer_show_cookie', true)):
            $__ckFooterUrl = trim((string)opt('cookie_policy_url', '/cookie-policy'));
            if ($__ckFooterUrl === '') { $__ckFooterUrl = '/cookie-policy'; }
            $__ckFooterUrl = preg_match('#^https?://#i', $__ckFooterUrl) ? $__ckFooterUrl : site_url($__ckFooterUrl);
        ?>
          <a href="<?php echo e($__ckFooterUrl); ?>"><?php echo e(opt('cookie_more', t('Cookie 政策'))); ?></a>
        <?php endif; ?>
        <?php if (opt_bool('lite_enable', true)): ?>
          <button type="button" class="footer-lite-link" id="liteInfoOpen" aria-haspopup="dialog" title="<?php echo e(t('省流模式说明')); ?>"><?php echo e(t('省流模式')); ?></button>
        <?php endif; ?>
        <?php if (!$__compact && opt_bool('footer_show_language', true)): ?>
          <a href="<?php echo e(lang_switch_url()); ?>"><?php echo locale() === 'en' ? '中文' : 'English'; ?></a>
        <?php endif; ?>
      </div>
    </div>
    <?php if (!$__compact) { echo redis_footer_status(); } ?>
  </div>
  <div class="container"><?php theme_include('footer-meta'); ?></div>
</footer>
<button class="back-top" id="backTop" type="button" aria-label="<?php echo t('返回顶部'); ?>"><?php echo icon('arrow-up', '', 18); ?></button>
<div class="pwa-bar" id="pwaBar">
  <div class="txt"><strong><?php echo t('安装到桌面'); ?></strong><?php echo t('离线也能阅读，启动更快'); ?></div>
  <button type="button" data-install><?php echo t('安装'); ?></button>
  <button type="button" class="close" aria-label="close"><?php echo icon('x', '', 16); ?></button>
</div>
<?php if (opt_bool('progress_enable', true)): ?><div class="read-progress" id="readProgress" aria-hidden="true"><i></i></div><?php endif; ?>
<?php echo ad_slot('mobile_bottom'); ?>
<script src="<?php echo e(asset('/assets/js/app.js')); ?>" defer></script>
<?php if (trim(opt('custom_js')) !== ''): ?>
<script id="customJs"><?php echo opt('custom_js'); ?></script>
<?php endif; ?>
</body>
</html>
