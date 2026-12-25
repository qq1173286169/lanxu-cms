<?php
/** 订单详情（下单成功后展示） */
theme_include('header');
$cur = opt('shop_currency', '¥');
?>
<div class="auth-wrap" style="max-width:720px">
  <div class="auth-card" style="text-align:left">
    <h1 style="font-size:22px"><?php echo t('订单已提交'); ?></h1>
    <p class="sub"><?php echo t('请记下订单号，方便后续查询进度。'); ?></p>
    <div class="order-card">
      <div class="order-row"><span><?php echo t('订单号'); ?></span><strong><code><?php echo e($order['order_no']); ?></code></strong></div>
      <div class="order-row"><span><?php echo t('商品'); ?></span><span><?php echo e($order['title']); ?> × <?php echo (int)$order['qty']; ?></span></div>
      <div class="order-row"><span><?php echo t('金额'); ?></span><strong style="color:var(--brand)"><?php echo e($cur); ?><?php echo number_format((float)$order['amount'], 2); ?></strong></div>
      <div class="order-row"><span><?php echo t('收货人'); ?></span><span><?php echo e($order['contact']); ?> · <?php echo e($order['phone']); ?></span></div>
      <div class="order-row"><span><?php echo t('地址'); ?></span><span><?php echo e($order['address']); ?></span></div>
      <div class="order-row"><span><?php echo t('状态'); ?></span><span class="pill orange"><?php echo e(Shop::statusLabel($order['status'])); ?></span></div>
      <div class="order-row"><span><?php echo t('下单时间'); ?></span><span><?php echo e($order['created_at']); ?></span></div>
    </div>
    <?php if (opt('shop_contact', '') !== ''): ?>
      <div class="notice" style="margin-top:12px"><?php echo t('客服联系方式：'); ?><?php echo e(opt('shop_contact')); ?></div>
    <?php endif; ?>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
      <a class="btn-primary" href="<?php echo e(site_url('/products')); ?>"><?php echo t('继续逛逛'); ?></a>
      <a class="btn-ghost" href="<?php echo e(site_url('/')); ?>"><?php echo t('返回首页'); ?></a>
    </div>
  </div>
</div>
<?php theme_include('footer'); ?>
