<?php
if (!empty($post['cover']) && function_exists('lite_active') && !lite_active()) {
    $GLOBALS['LCP_IMAGE'] = upload_url($post['cover']);
}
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
$__content = image_fallback_html($__content);
$__content = add_heading_anchors($__content);
$__content = highlight_code_blocks($__content);
?>
<?php if (!empty($preview)): ?>
<div class="preview-banner" role="status"><b><?php echo t('草稿预览'); ?></b><span><?php echo t('仅自己可见；发布前不会出现在前台、搜索结果或 RSS 中。'); ?></span></div>
<?php endif; ?>

<div class="breadcrumb">
  <a href="<?php echo e(site_url('/')); ?>"><?php echo t('首页'); ?></a><span>/</span>
  <a href="<?php echo e(site_url('/products')); ?>"><?php echo t('产品中心'); ?></a><span>/</span>
  <span><?php echo e($post['title']); ?></span>
</div>
<div class="product-detail">
  <div class="gallery">
    <?php if (lite_active()): ?>
      <div class="lite-media-placeholder"><span>省流模式</span><small>产品图片已隐藏，关闭省流后恢复</small></div>
    <?php else: ?>
      <?php echo image_fallback_html('<img src="' . e(!empty($__gallery) ? upload_url($__gallery[0]) : asset('/assets/img/placeholder.svg')) . '" alt="' . e($post['title']) . '" fetchpriority="high" decoding="async">'); ?>
      <?php if (count($__gallery) > 1): ?>
        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:8px">
          <?php foreach (array_slice($__gallery, 1, 8) as $__gi): ?>
            <?php echo image_fallback_html('<img src="' . e(upload_url($__gi)) . '" alt="" loading="lazy" style="border-radius:8px;aspect-ratio:1;object-fit:cover">'); ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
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

    <?php if (Shop::enabled()): $__stock = Shop::stock($post['id']); ?>
      <div class="buy-box" id="buy">
        <div class="buy-head">
          <strong><?php echo t('立即购买'); ?></strong>
          <span class="buy-stock"><?php echo $__stock < 0 ? t('库存充足') : t('库存 %d 件', array($__stock)); ?></span>
        </div>
        <?php if (opt('shop_notice', '') !== ''): ?><div class="notice" style="margin:8px 0"><?php echo nl2br(e(opt('shop_notice'))); ?></div><?php endif; ?>
        <?php if ($__stock === 0): ?>
          <div class="notice warn"><?php echo t('该商品暂时缺货，可联系客服预定。'); ?></div>
        <?php else: ?>
          <form method="post" action="<?php echo e(site_url('/order')); ?>" class="buy-form">
            <?php echo Security::csrfField(); ?>
            <input type="hidden" name="post_id" value="<?php echo (int)$post['id']; ?>">
            <div class="form-row">
              <div><label><?php echo t('购买数量'); ?></label><input type="number" name="qty" value="1" min="1" max="99"></div>
              <div><label><?php echo t('收货人'); ?></label><input type="text" name="contact" maxlength="30" required></div>
            </div>
            <div class="form-row">
              <div><label><?php echo t('手机号'); ?></label><input type="tel" name="phone" inputmode="numeric" maxlength="11" required></div>
              <div><label><?php echo t('合计'); ?></label><div class="buy-total" data-price="<?php echo (float)$post['price']; ?>"><?php echo e(opt('shop_currency', '¥')); ?><?php echo number_format((float)$post['price'], 2); ?></div></div>
            </div>
            <label><?php echo t('收货地址'); ?></label>
            <input type="text" name="address" maxlength="200" placeholder="<?php echo e(t('省市区 + 详细地址')); ?>" required>
            <label><?php echo t('备注（可选）'); ?></label>
            <input type="text" name="remark" maxlength="200">
            <?php $__pay = Pay::channels(); if (count($__pay) > 1): ?>
              <label><?php echo t('支付方式'); ?></label>
              <select name="pay_method" style="width:100%;padding:10px 12px;border:1px solid #dfe5ee;border-radius:9px">
                <?php foreach ($__pay as $__k => $__n): ?>
                  <option value="<?php echo e($__k); ?>" <?php echo $__k === 'alipay' ? 'selected' : ''; ?>><?php echo e($__n); ?></option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
            <button class="btn-primary" type="submit"><?php echo t('提交订单'); ?></button>
            <p class="field-tip"><?php echo t('提交后进入订单页完成付款；没开在线支付时由站长联系收款与发货。'); ?></p>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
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
