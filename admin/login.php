<?php
/** 后台登录页（由 admin/index.php 引入，禁止直接访问） */
if (!defined('MOYU_ADMIN_INCLUDED')) {
    http_response_code(405);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Robots-Tag: noindex, nofollow');
    echo '405 Method Not Allowed';
    exit;
}
$logo = opt('site_logo') ? upload_url(opt('site_logo')) : '';
?>
<!doctype html>
<html lang="<?php echo locale() === 'en' ? 'en' : 'zh-CN'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo t('登录后台'); ?> - <?php echo e(opt('site_name')); ?></title>
<link rel="stylesheet" href="<?php echo e(asset('/admin/assets/admin.css')); ?>">
</head>
<body class="login-body">
<div class="login-wrap">
  <div class="login-card">
    <div class="login-brand">
      <?php if ($logo): ?><img src="<?php echo e($logo); ?>" alt=""><?php else: ?><span class="brand-logo big"><?php echo e(mb_substr((string)opt('site_name', '岚序'), 0, 1, 'UTF-8')); ?></span><?php endif; ?>
      <h1><?php echo t('欢迎回来'); ?></h1>
      <p><?php echo e(opt('site_name')); ?> · <?php echo t('管理后台'); ?></p>
    </div>
    <?php if (!empty($error)): ?><div class="toast error"><?php echo e($error); ?></div><?php endif; ?>
    <form method="post" action="<?php echo e(site_url('/admin/index.php')); ?>" autocomplete="off">
      <?php echo Security::csrfField(); ?>
      <label><?php echo t('账号或邮箱'); ?></label>
      <input type="text" name="account" required autofocus placeholder="<?php echo t('请输入管理员账号'); ?>">
      <label><?php echo t('登录密码'); ?></label>
      <input type="password" name="password" required placeholder="<?php echo t('请输入密码'); ?>">
      <?php echo Security::captchaHtml('math'); ?>
      <button class="btn primary block" type="submit"><?php echo t('登录'); ?></button>
    </form>
    <?php if (OAuth::enabled('qq') || OAuth::enabled('wechat') || OAuth::enabled('weibo')): ?>
    <div class="login-oauth">
      <span><?php echo t('第三方账号登录'); ?></span>
      <?php foreach (array('qq', 'wechat', 'weibo') as $pv): if (!OAuth::enabled($pv)) continue; ?>
        <a class="oauth-btn <?php echo $pv; ?>" href="<?php echo e(site_url('/oauth/' . $pv)); ?>"><?php echo e(OAuth::label($pv)); ?></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="login-foot">
      <a href="<?php echo e(site_url('/')); ?>">← <?php echo t('返回站点'); ?></a>
      <span><?php echo t('登录行为将被记录 IP 与操作日志'); ?></span>
    </div>
  </div>
</div>
<script>
(function () {
  var b = document.getElementById('captchaRefresh');
  if (!b) return;
  b.addEventListener('click', function () {
    fetch(b.getAttribute('data-url') + '?math=1', {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
      var q = document.getElementById('captchaQ');
      var i = document.getElementById('captchaInput');
      if (q && d && d.q) q.textContent = d.q;
      if (i) { i.value = ''; i.focus(); }
    }).catch(function () { location.reload(); });
  });
})();
</script>
</body>
</html>
