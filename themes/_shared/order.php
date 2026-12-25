<?php
/** 订单详情（下单成功后展示） */
theme_include('header');
$cur = opt('shop_currency', '¥');
$__viewToken = isset($_GET['token']) ? (string)$_GET['token'] : '';
$__orderTitles = array(
    'pending' => t('订单已提交'), 'paid' => t('订单已付款'), 'shipped' => t('订单已发货'),
    'done' => t('订单已完成'), 'cancelled' => t('订单已取消'),
);
$__orderTitle = isset($__orderTitles[$order['status']]) ? $__orderTitles[$order['status']] : t('订单详情');
$__statusPill = $order['status'] === 'pending' ? 'orange' : ($order['status'] === 'cancelled' ? '' : 'green');
?>
<div class="auth-wrap" style="max-width:720px">
  <div class="auth-card" style="text-align:left">
    <h1 style="font-size:22px"><?php echo e($__orderTitle); ?></h1>
    <p class="sub"><?php echo t('请记下订单号，方便后续查询进度。'); ?></p>
    <div class="order-card">
      <div class="order-row"><span><?php echo t('订单号'); ?></span><strong><code><?php echo e($order['order_no']); ?></code></strong></div>
      <div class="order-row"><span><?php echo t('商品'); ?></span><span><?php echo e($order['title']); ?> × <?php echo (int)$order['qty']; ?></span></div>
      <div class="order-row"><span><?php echo t('金额'); ?></span><strong style="color:var(--brand)"><?php echo e($cur); ?><?php echo number_format((float)$order['amount'], 2); ?></strong></div>
      <div class="order-row"><span><?php echo t('收货人'); ?></span><span><?php echo e($order['contact']); ?> · <?php echo e($order['phone']); ?></span></div>
      <div class="order-row"><span><?php echo t('地址'); ?></span><span><?php echo e($order['address']); ?></span></div>
      <?php if (!empty($order['tracking_no'])): $__ship = Shop::carrierMeta($order['shipping_company']); ?>
        <div class="order-row"><span><?php echo t('物流'); ?></span><span>
          <span class="ship-line"><i class="ship-badge" style="background:<?php echo e($__ship['color']); ?>"><?php echo e($__ship['short']); ?></i><?php echo e($__ship['label']); ?> · <strong><?php echo e($order['tracking_no']); ?></strong></span>
          <button type="button" class="btn small ship-copy" data-copy-text="<?php echo e($order['tracking_no']); ?>"><?php echo t('复制单号'); ?></button>
          <?php if (!empty($order['shipped_at'])): ?><div class="hint" style="margin-top:5px"><?php echo t('发货时间：%s', array(e($order['shipped_at']))); ?></div><?php endif; ?>
        </span></div>
      <?php elseif (in_array($order['status'], array('paid', 'shipped'), true)): ?>
        <div class="order-row"><span><?php echo t('物流'); ?></span><span class="hint"><?php echo t('站长正在安排发货，发货后这里会显示物流公司和运单号。'); ?></span></div>
      <?php endif; ?>
      <div class="order-row"><span><?php echo t('状态'); ?></span><span class="pill <?php echo e($__statusPill); ?>"><?php echo e(Shop::statusLabel($order['status'])); ?></span></div>
      <div class="order-row"><span><?php echo t('下单时间'); ?></span><span><?php echo e($order['created_at']); ?></span></div>
    </div>
    <?php if ($order['status'] === 'pending' && Shop::enabled()): ?>
      <?php $__ch = Pay::channels(); ?>
      <div class="order-card" style="margin-top:14px" id="payBox">
        <div class="order-row"><span><?php echo t('支付方式'); ?></span><strong><?php echo e(Shop::payLabel($order['pay_method'] !== '' ? $order['pay_method'] : 'manual')); ?></strong></div>
        <div style="padding:14px">
          <?php if (!empty($__ch['alipay'])): ?>
            <a class="btn-primary" style="display:block;text-align:center;margin-bottom:10px" href="<?php echo e(site_url('/pay/alipay?no=' . urlencode($order['order_no']) . ($__viewToken !== '' ? '&token=' . urlencode($__viewToken) : ''))); ?>"><?php echo t('用支付宝支付'); ?> <?php echo e($cur); ?><?php echo number_format((float)$order['amount'], 2); ?></a>
          <?php endif; ?>
          <?php if (!empty($__ch['wechat'])): ?>
            <button class="btn-ghost" type="button" id="wxPayBtn" style="width:100%;margin-bottom:10px" data-no="<?php echo e($order['order_no']); ?>" data-token="<?php echo e($__viewToken); ?>"><?php echo t('用微信扫码支付'); ?></button>
            <div id="wxPayBox" style="display:none;text-align:center;padding:10px 0">
              <div id="wxQr" style="display:inline-block;padding:10px;background:#fff;border:1px solid #e8ecf2;border-radius:12px"></div>
              <p class="field-tip"><?php echo t('打开微信「扫一扫」，付款后本页刷新即可看到状态。'); ?></p>
            </div>
          <?php endif; ?>
          <?php if (!empty($__ch['qr']) && opt('shop_pay_qr_img', '') !== ''): ?>
            <div style="text-align:center;margin:6px 0 10px">
              <img src="<?php echo e(upload_url(opt('shop_pay_qr_img'))); ?>" alt="<?php echo t('收款码'); ?>" style="max-width:220px;width:100%;border-radius:12px;border:1px solid #e8ecf2">
              <?php if (opt('shop_pay_note', '') !== ''): ?><p class="field-tip"><?php echo nl2br(e(opt('shop_pay_note'))); ?></p><?php endif; ?>
            </div>
          <?php endif; ?>
          <p class="field-tip"><?php echo t('付款时请备注订单号；到账后站长会在后台把订单改为「已付款」。'); ?></p>
        </div>
      </div>
      <script src="<?php echo e(asset('/assets/js/qrcode.min.js')); ?>" defer></script>
      <script>
      (function () {
        var btn = document.getElementById('wxPayBtn');
        if (!btn) return;
        btn.addEventListener('click', function () {
          btn.disabled = true;
          btn.textContent = '<?php echo t('正在生成二维码…'); ?>';
          fetch('<?php echo e(site_url('/pay/wechat')); ?>?no=' + encodeURIComponent(btn.getAttribute('data-no')) + '&token=' + encodeURIComponent(btn.getAttribute('data-token') || ''), {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (j) {
              if (!j.ok) { alert(j.msg || '生成失败'); btn.disabled = false; btn.textContent = '<?php echo t('用微信扫码支付'); ?>'; return; }
              document.getElementById('wxPayBox').style.display = 'block';
              var box = document.getElementById('wxQr');
              box.innerHTML = '';
              var wait = setInterval(function () {
                if (window.QRCode) {
                  clearInterval(wait);
                  new QRCode(box, {text: j.code_url, width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M});
                }
              }, 60);
              btn.style.display = 'none';
            })
            .catch(function () { alert('<?php echo t('网络异常，请稍后再试'); ?>'); btn.disabled = false; });
        });
      })();
      </script>
    <?php endif; ?>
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
