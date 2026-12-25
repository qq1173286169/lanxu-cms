<?php
/** 产品详情（通用） */
theme_include('header');
$__gallery = array();
if ($post['cover']) {
    $__gallery[] = $post['cover'];
}
foreach (preg_split('/[\r\n]+/', (string)$post['gallery']) as $__g) {
    $__g = trim($__g);
    if ($__g !== '') {
        $__gallery[] = $__g;
    }
}
$__content = preg_replace('/<img(?![^>]*loading=)/i', '<img loading="lazy" decoding="async"', $post['content']);
$__content = add_heading_anchors($__content);
?>
<div class="breadcrumb">
  <a href="<?php echo e(site_url('/')); ?>"><?php echo t('首页'); ?></a><span>/</span>
  <a href="<?php echo e(site_url('/products')); ?>"><?php echo t('产品中心'); ?></a><span>/</span>
  <span><?php echo e($post['title']); ?></span>
</div>
<div class="product-detail">
  <div class="gallery">
    <img src="<?php echo e(!empty($__gallery) ? upload_url($__gallery[0]) : asset('/assets/img/placeholder.svg')); ?>" alt="<?php echo e($post['title']); ?>">
    <?php if (count($__gallery) > 1): ?>
      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:8px">
        <?php foreach (array_slice($__gallery, 1, 8) as $__gi): ?>
          <img src="<?php echo e(upload_url($__gi)); ?>" alt="" loading="lazy" style="border-radius:8px;aspect-ratio:1;object-fit:cover">
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <div>
    <h1><?php echo e($post['title']); ?></h1>
    <div class="article-meta" style="border:0;padding:0 0 8px">
      <span>👁 <?php echo int_compact($post['views']); ?></span>
      <span>📅 <?php echo date_fmt($post['published_at']); ?></span>
      <?php if ($post['category_name']): ?><span class="pill" style="background:var(--brand-soft);color:var(--brand);padding:2px 9px;border-radius:20px"><?php echo e($post['category_name']); ?></span><?php endif; ?>
    </div>
    <div class="price"><?php echo $post['price'] !== null && $post['price'] !== '' ? '¥' . number_format((float)$post['price'], 2) : t('价格面议'); ?><small> <?php echo t('含税 / 支持定制'); ?></small></div>
    <div class="desc"><?php echo e(excerpt($post, 160)); ?></div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <?php if ($post['product_url']): ?>
        <a class="btn-primary" href="<?php echo e($post['product_url']); ?>" target="_blank" rel="noopener"><?php echo t('立即咨询 / 购买'); ?></a>
      <?php endif; ?>
      <a class="btn-ghost" href="<?php echo e(site_url('/')); ?>#contact"><?php echo t('联系我们'); ?></a>
    </div>
    <?php echo ad_slot('article_top'); ?>
  </div>
</div>

<div class="layout" style="margin-top:22px">
  <div>
    <article class="article">
      <div class="article-body"><?php echo $__content; ?></div>
    </article>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
