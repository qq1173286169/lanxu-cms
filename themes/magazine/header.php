<?php
/** 公共头部 - Dux 风格 */
$__logo = opt('site_logo') ? upload_url(opt('site_logo')) : '';
$__darkLogo = opt('site_logo_dark') ? upload_url(opt('site_logo_dark')) : $__logo;
$__favicon = opt('site_favicon') ? upload_url(opt('site_favicon')) : asset('/assets/img/favicon.svg');
?>
<!doctype html>
<html lang="<?php echo locale() === 'en' ? 'en' : 'zh-CN'; ?>" data-darkmode="<?php echo e(opt('dark_mode', 'auto')); ?>" class="no-theme<?php echo grayscale_active() ? ' is-grayscale' : ''; ?><?php echo lite_active() ? ' lite-mode' : ''; ?>">
<head>
<meta charset="utf-8">
<?php
// 资源预连接：提前握手，静态资源与图片能快 100~300ms（HTTP/2、HTTP/3 同样受益）
$__cdn = opt_bool('cdn_enable') ? rtrim(trim((string)opt('cdn_domain')), '/') : '';
$__avHost = function_exists('avatar_host') ? avatar_host() : '';
$__hintHosts = array_unique(array_filter(array($__cdn, site_url('/'), $__avHost ? 'https://' . $__avHost : '')));
foreach ($__hintHosts as $__h):
    $__hh = parse_url($__h, PHP_URL_HOST);
    if (!$__hh) { continue; }
?>
<link rel="preconnect" href="<?php echo e((strpos($__h, 'http') === 0 ? $__h : 'https://' . $__h)); ?>" crossorigin>
<link rel="dns-prefetch" href="//<?php echo e($__hh); ?>">
<?php endforeach; ?>
<?php
// 首屏 LCP 封面预加载：只预加载真正会出现在首屏的那一张，避免浪费带宽
$__lcp = isset($GLOBALS['LCP_IMAGE']) ? (string)$GLOBALS['LCP_IMAGE'] : '';
$__isHome = isset($GLOBALS['PAGE']['type']) && $GLOBALS['PAGE']['type'] === 'home';
if ($__lcp === '' && $__isHome && function_exists('lite_active') && !lite_active()) {
    if (isset($top) && is_array($top) && !empty($top[0]['cover'])) {
        $__lcp = upload_url($top[0]['cover']);
    } elseif ((!isset($top) || !$top) && isset($posts) && is_array($posts) && !empty($posts[0]['cover'])) {
        $__lcp = upload_url($posts[0]['cover']);
    }
}
if ($__lcp !== '') {
    echo '<link rel="preload" as="image" href="' . e($__lcp) . '" fetchpriority="high">';
}
?>
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<?php echo Seo::render(); ?>
<meta name="theme-color" content="<?php echo e(theme_color()); ?>">
<meta name="format-detection" content="telephone=no">
<meta name="pwa-enabled" content="<?php echo opt_bool('pwa_enable') ? '1' : '0'; ?>">
<?php if (opt_bool('pwa_enable')): ?>
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?php echo e(opt('pwa_short_name', opt('site_name'))); ?>">
<?php endif; ?>
<link rel="icon" href="<?php echo e($__favicon); ?>">
<link rel="apple-touch-icon" href="<?php echo e(opt('pwa_icon') ? upload_url(opt('pwa_icon')) : asset('/assets/img/icon-192.png')); ?>">
<?php if (opt_bool('pwa_enable')): ?>
<link rel="manifest" href="<?php echo e(site_url('/manifest.webmanifest')); ?>">
<?php endif; ?>
<?php if (opt_bool('rss_enable', true)): ?><link rel="alternate" type="application/rss+xml" title="<?php echo e(opt('site_name')); ?>" href="<?php echo e(site_url('/rss.xml')); ?>"><?php endif; ?>
<link rel="stylesheet" href="<?php echo e(asset('/assets/css/app.css')); ?>">
<link rel="stylesheet" href="<?php echo e(theme_asset('style.css')); ?>">
<?php theme_include('ui-vars'); ?>
<?php if (!opt('site_favicon')): ?><link rel="alternate icon" href="<?php echo e(asset('/assets/img/favicon.ico')); ?>"><?php endif; ?>
<?php if (trim(opt('custom_css')) !== ''): ?>
<style id="customCss"><?php echo opt('custom_css'); ?></style>
<?php endif; ?>
<style>:root{--brand:<?php echo e(theme_color()); ?>;--brand-2:<?php echo e(theme_color()); ?>}</style>
<?php if (opt_bool('csp_enable')): ?>
<?php endif; ?>
<?php if (trim(opt('header_html')) !== ''): ?>
<?php echo opt('header_html'); ?>
<?php endif; ?>
</head>
<body data-icon-sprite="<?php echo e(site_url('/assets/img/icons.svg?v=' . rawurlencode(APP_VERSION))); ?>" data-avatar-fallback="<?php echo e(asset('/assets/img/avatar-default.png')); ?>" class="<?php echo e(body_class()); ?>">
<?php echo cookie_consent_boot(); ?>
<a class="sr-only" href="#main"><?php echo t('跳到主要内容'); ?></a>
<header class="site-header">
  <div class="container header-inner">
    <a class="logo" href="<?php echo e(site_url('/')); ?>">
      <?php if ($__logo): ?>
        <img src="<?php echo e($__logo); ?>" alt="<?php echo e(opt('site_name')); ?>" class="logo-light">
        <?php if ($__darkLogo !== $__logo): ?><img src="<?php echo e($__darkLogo); ?>" alt="<?php echo e(opt('site_name')); ?>" class="logo-dark"><?php endif; ?>
      <?php else: ?>
        <span class="logo-mark"><?php echo e(mb_substr((string)opt('site_name', '岚序'), 0, 1, 'UTF-8')); ?></span>
      <?php endif; ?>
      <span><?php echo e(opt('site_name')); ?></span>
    </a>
    <nav class="main-nav" aria-label="<?php echo t('主导航'); ?>">
      <ul><?php echo render_menu(); ?></ul>
    </nav>
    <div class="header-tools">
      <form class="header-search" action="<?php echo e(site_url('/search')); ?>" method="get" role="search">
        <input type="search" name="q" value="<?php echo e(get_val('q')); ?>" placeholder="<?php echo t('搜索…'); ?>" aria-label="<?php echo t('搜索'); ?>">
        <button type="submit" aria-label="<?php echo t('搜索'); ?>"><?php echo icon('search', '', 18); ?></button>
      </form>
      <?php echo header_account_html(); ?>
      <button class="icon-btn" id="themeToggle" type="button" aria-label="<?php echo t('切换暗色模式'); ?>"><span class="theme-ico theme-ico-moon"><?php echo icon('moon', '', 18); ?></span><span class="theme-ico theme-ico-sun"><?php echo icon('sun', '', 18); ?></span></button>
      <button class="icon-btn mobile-toggle" id="mobileToggle" type="button" aria-label="<?php echo t('菜单'); ?>"><?php echo icon('menu', '', 20); ?></button>
    </div>
  </div>
  <div class="mobile-nav" id="mobileNav">
    <ul style="list-style:none;margin:0;padding:0">
      <?php echo render_menu_mobile(); ?>
      <?php echo header_account_mobile_html(); ?>
      <li><a href="<?php echo e(lang_switch_url()); ?>"><?php echo locale() === 'en' ? '中文' : 'English'; ?></a></li>
    </ul>
    <form action="<?php echo e(site_url('/search')); ?>" method="get" style="padding:12px 20px 16px;display:flex;gap:8px">
      <input type="search" name="q" placeholder="<?php echo t('搜索…'); ?>" style="flex:1;padding:9px 12px;border:1px solid var(--line);border-radius:9px;background:var(--bg);color:var(--text)">
      <button class="btn-primary" type="submit"><?php echo t('搜索'); ?></button>
    </form>
  </div>
</header>
<?php echo notice_bar(); ?>
<main id="main" class="page-main">
  <div class="container">
    <?php foreach (flash_get() as $__f): ?>
      <div class="notice <?php echo e($__f['type']); ?>"><?php echo e($__f['msg']); ?></div>
    <?php endforeach; ?>
