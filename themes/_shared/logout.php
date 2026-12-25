<?php
/** 退出登录（需邮箱验证码确认） */
theme_include('header');
$__u = Auth::user();
$__mail = '';
if ($__u && !empty($__u['email'])) {
    $__parts = explode('@', $__u['email']);
    $__name = $__parts[0];
    $__mail = mb_substr($__name, 0, 2, 'UTF-8') . str_repeat('*', max(1, mb_strlen($__name, 'UTF-8') - 2)) . '@' . (isset($__parts[1]) ? $__parts[1] : '');
}
?>
<div class="auth-wrap">
  <div class="auth-card">
    <h1><?php echo t('退出登录'); ?></h1>
    <p class="sub"><?php echo t('为确认是本人操作，需要先验证绑定邮箱'); ?></p>
    <?php if (!empty($error)): ?><div class="notice error"><?php echo e($error); ?></div><?php endif; ?>
    <?php if (!Mailer::ready()): ?>
      <div class="notice"><?php echo t('站点尚未配置发信服务，暂时无法通过邮箱验证退出，请联系站长。'); ?></div>
    <?php else: ?>
      <form method="post" action="<?php echo e(site_url('/logout')); ?>">
        <?php echo Security::csrfField(); ?>
        <label><?php echo t('账号邮箱'); ?></label>
        <input type="text" value="<?php echo e($__mail); ?>" readonly>
        <label><?php echo t('邮箱验证码'); ?></label>
        <div class="code-row">
          <input type="text" name="email_code" inputmode="numeric" pattern="\d{6}" maxlength="6" required placeholder="<?php echo t('6 位数字验证码'); ?>" autocomplete="one-time-code">
          <button type="button" class="btn-code" data-send-code="logout"><?php echo t('发送验证码'); ?></button>
        </div>
        <div class="hint code-hint"><?php echo t('验证码发送到 %s，10 分钟内有效。', array($__mail)); ?></div>
        <button class="btn-primary" type="submit" style="background:#d9534f"><?php echo t('验证并退出登录'); ?></button>
        <p class="auth-alt" style="text-align:center;margin-top:14px"><a href="<?php echo e(site_url('/')); ?>" style="color:var(--brand)"><?php echo t('取消，继续留在本站'); ?></a></p>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php theme_include('footer'); ?>
