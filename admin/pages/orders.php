<?php
/** 订单管理（轻量商城） */
$status = get_val('status', '');
$allowed = array('', 'pending', 'paid', 'shipped', 'done', 'cancelled');
if (!in_array($status, $allowed, true)) {
    $status = '';
}
if (is_post() && post_val('act') === 'orderstatus') {
    if (!Security::csrfCheck()) {
        flash('error', t('表单已过期，请刷新重试'));
    } else {
        $ok = Shop::setStatus((int)post_val('id'), post_val('status'));
        flash($ok ? 'success' : 'error', $ok ? t('订单状态已更新') : t('更新失败，订单不存在'));
    }
    redirect('/admin/index.php?p=orders&status=' . $status);
}
if (is_post() && post_val('act') === 'ordershipping') {
    if (!Security::csrfCheck()) {
        flash('error', t('表单已过期，请刷新重试'));
    } else {
        $company = post_val('shipping_company');
        if ($company === 'other') {
            $company = post_val('shipping_company_other');
        }
        $r = Shop::setShipping((int)post_val('id'), $company, post_val('tracking_no'), post_val('send_mail') === '1');
        $msg = isset($r[1]) ? $r[1] : t('保存失败');
        if (!empty($r[2])) {
            $msg .= ' · ' . $r[2];
        }
        flash(!empty($r[0]) ? 'success' : 'error', $msg);
    }
    redirect('/admin/index.php?p=orders&status=' . $status);
}
$per = 20;
$page = max(1, (int)get_val('page', 1));
$stats = Shop::stats();
$total = $status === '' ? $stats['all'] : $stats[$status];
$rows = Shop::listOrders($status, $per, ($page - 1) * $per);
?>
<div class="card">
  <div class="card-head">
    <h2><?php echo t('订单管理'); ?></h2>
    <span class="hint"><?php echo t('共 %d 条', array($total)); ?></span>
  </div>
  <div class="notice" style="margin:0 0 14px;line-height:1.9">
    <?php echo t('这里显示的是「产品展示」里商品被访客下单后生成的订单：访客在产品页填收货信息、选支付方式提交，就会出现在这里。文章不会产生订单。'); ?>
    <br><?php echo t('状态含义：待付款 → 已付款（钱到账/线下收款）→ 已发货（填了快递单号）→ 已完成；取消订单会自动把库存加回去。'); ?>
  </div>
  <div class="grid-cards" style="margin-bottom:14px">
    <div class="stat"><div class="bar"></div><div class="label"><?php echo t('全部订单'); ?></div><div class="num"><?php echo (int)$stats['all']; ?></div><div class="hint"><?php echo t('含已取消'); ?></div></div>
    <div class="stat orange"><div class="bar"></div><div class="label"><?php echo t('待付款'); ?></div><div class="num"><?php echo (int)$stats['pending']; ?></div><div class="hint">¥<?php echo number_format($stats['pending_amount'], 2); ?></div></div>
    <div class="stat"><div class="bar"></div><div class="label"><?php echo t('待发货'); ?></div><div class="num"><?php echo (int)$stats['paid']; ?></div><div class="hint"><?php echo t('已付款、还没发'); ?></div></div>
    <div class="stat green"><div class="bar"></div><div class="label"><?php echo t('累计成交'); ?></div><div class="num">¥<?php echo number_format($stats['revenue'], 2); ?></div><div class="hint"><?php echo t('已付款+已发货+已完成'); ?></div></div>
  </div>
  <?php if (!Shop::enabled()): ?>
    <div class="notice warn" style="margin:0 0 12px">
      <?php echo t('商城当前处于关闭状态，前台不会出现购买按钮；已有订单仍可在这里处理。'); ?>
      <a href="<?php echo e(admin_url('p=settings&tab=shop')); ?>"><?php echo t('去开启'); ?> →</a>
    </div>
  <?php endif; ?>
  <div class="tabs-line" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
    <?php
    $labels = array('' => t('全部'), 'pending' => t('待付款'), 'paid' => t('已付款'), 'shipped' => t('已发货'), 'done' => t('已完成'), 'cancelled' => t('已取消'));
    foreach ($labels as $k => $n):
        $cnt = $k === '' ? $stats['all'] : $stats[$k];
    ?>
      <a class="btn small <?php echo $status === $k ? 'primary' : ''; ?>" href="<?php echo e(admin_url('p=orders&status=' . $k)); ?>"><?php echo e($n); ?>（<?php echo (int)$cnt; ?>）</a>
    <?php endforeach; ?>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state"><div class="big"><?php echo icon('file-text', '', 34); ?></div><p><?php echo t('还没有订单。前台产品页被下单后会出现在这里。'); ?></p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th><?php echo t('订单号'); ?></th>
            <th><?php echo t('商品'); ?></th>
            <th><?php echo t('金额'); ?></th>
            <th><?php echo t('买家'); ?></th>
            <th><?php echo t('收货信息'); ?></th>
            <th><?php echo t('物流'); ?></th>
            <th><?php echo t('状态'); ?></th>
            <th><?php echo t('下单时间'); ?></th>
            <th><?php echo t('操作'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $o): ?>
            <tr>
              <td><code><?php echo e($o['order_no']); ?></code></td>
              <td>
                <?php if ((int)$o['post_id'] > 0): ?>
                  <a href="<?php echo e(post_url(array('id' => $o['post_id'], 'slug' => isset($o['post_slug']) ? $o['post_slug'] : '', 'type' => isset($o['post_type']) && $o['post_type'] ? $o['post_type'] : 'product'))); ?>" target="_blank"><?php echo e($o['title']); ?></a>
                <?php else: ?><?php echo e($o['title']); ?><?php endif; ?>
                <div class="hint">× <?php echo (int)$o['qty']; ?></div>
              </td>
              <td><strong>¥<?php echo number_format((float)$o['amount'], 2); ?></strong></td>
              <td>
                <?php echo e($o['contact']); ?>
                <div class="hint"><?php echo e($o['phone']); ?></div>
                <?php if (!empty($o['email'])): ?><div class="hint" style="word-break:break-all"><?php echo e($o['email']); ?></div><?php endif; ?>
              </td>
              <td style="max-width:240px">
                <?php echo e($o['address']); ?>
                <?php if ($o['remark'] !== ''): ?><div class="hint"><?php echo t('备注：'); ?><?php echo e($o['remark']); ?></div><?php endif; ?>
              </td>
              <td style="min-width:150px">
                <?php if (!empty($o['tracking_no'])): $__sm = Shop::carrierMeta($o['shipping_company']); ?>
                  <span class="ship-line"><i class="ship-badge" style="background:<?php echo e($__sm['color']); ?>"><?php echo e($__sm['short']); ?></i><strong><?php echo e($__sm['label']); ?></strong></span>
                  <div class="hint" style="margin-top:3px"><code><?php echo e($o['tracking_no']); ?></code></div>
                  <?php if (!empty($o['shipped_at'])): ?><div class="hint"><?php echo e(date('m-d H:i', strtotime($o['shipped_at']))); ?></div><?php endif; ?>
                <?php else: ?>
                  <span class="hint"><?php echo t('未填写'); ?></span>
                <?php endif; ?>
              </td>
              <td>
                <span class="pill <?php echo $o['status'] === 'pending' ? 'orange' : ($o['status'] === 'cancelled' ? '' : 'green'); ?>"><?php echo e(Shop::statusLabel($o['status'])); ?></span>
                <?php if (isset($o['pay_method']) && $o['pay_method'] !== ''): ?>
                  <div class="hint" style="font-size:11px"><?php echo e(Shop::payLabel($o['pay_method'])); ?><?php echo !empty($o['paid_at']) ? ' · ' . e(date('m-d H:i', strtotime($o['paid_at']))) : ''; ?></div>
                <?php endif; ?>
              </td>
              <td class="hint"><?php echo e($o['created_at']); ?></td>
              <td style="min-width:220px">
                <form method="post" action="<?php echo e(admin_url('p=orders&status=' . $status)); ?>" style="display:flex;gap:6px">
                  <?php echo Security::csrfField(); ?>
                  <input type="hidden" name="act" value="orderstatus">
                  <input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
                  <select name="status" style="padding:5px 8px;border-radius:7px;border:1px solid #dde3ec">
                    <?php foreach (array('pending', 'paid', 'shipped', 'done', 'cancelled') as $st): ?>
                      <option value="<?php echo $st; ?>" <?php echo $o['status'] === $st ? 'selected' : ''; ?>><?php echo e(Shop::statusLabel($st)); ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button class="btn small primary" type="submit"><?php echo t('保存'); ?></button>
                </form>
                <?php
                $__carriers = Shop::carriers();
                $__known = isset($__carriers[$o['shipping_company']]);
                $__other = (!$__known && $o['shipping_company'] !== '') ? $o['shipping_company'] : '';
                ?>
                <details class="ship-editor">
                  <summary><?php echo icon('truck', '', 15); ?> <?php echo !empty($o['tracking_no']) ? t('修改物流') : t('填写发货信息'); ?></summary>
                  <form method="post" action="<?php echo e(admin_url('p=orders&status=' . $status)); ?>" class="ship-form">
                    <?php echo Security::csrfField(); ?>
                    <input type="hidden" name="act" value="ordershipping">
                    <input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
                    <select name="shipping_company" required>
                      <option value=""><?php echo t('物流公司'); ?></option>
                      <?php foreach ($__carriers as $__ck => $__cv): ?>
                        <option value="<?php echo e($__ck); ?>" <?php echo $o['shipping_company'] === $__ck ? 'selected' : ''; ?>><?php echo e($__cv['label']); ?></option>
                      <?php endforeach; ?>
                      <option value="other" <?php echo (!$__known && $o['shipping_company'] !== '') ? 'selected' : ''; ?>><?php echo t('其他物流（手填）'); ?></option>
                    </select>
                    <input type="text" name="shipping_company_other" maxlength="50" placeholder="<?php echo t('物流公司名称'); ?>" value="<?php echo e($__other); ?>">
                    <input type="text" name="tracking_no" maxlength="40" placeholder="<?php echo t('运单号'); ?>" value="<?php echo e($o['tracking_no']); ?>" required>
                    <label class="ship-mail"><input type="checkbox" name="send_mail" value="1" checked> <?php echo t('邮件通知买家'); ?></label>
                    <button class="btn small primary" type="submit"><?php echo t('保存并发货'); ?></button>
                    <div class="hint"><?php echo t('保存后订单自动变为「已发货」；如果买家留了邮箱，会收到物流公司和运单号。'); ?></div>
                  </form>
                </details>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo paginate($page, $total, $per, admin_url('p=orders&status=' . $status)); ?>
  <?php endif; ?>
</div>
<div class="card" style="box-shadow:none">
  <div class="card-head"><h2><?php echo t('发货与售后提示'); ?></h2></div>
  <div class="hint" style="line-height:2">
    <div>1. <?php echo t('收到买家付款后，把状态改为「已付款」，点「填写发货信息」选择物流公司、填运单号，保存后会自动变成「已发货」并给买家发邮件。'); ?></div>
    <div>2. <?php echo t('取消订单会自动把库存加回去，所以请用状态里的「已取消」，不要直接删数据。'); ?></div>
    <div>3. <?php echo t('订单里的手机号和地址属于个人信息，仅用于发货，请勿导出外传。'); ?></div>
  </div>
</div>
