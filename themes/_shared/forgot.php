<?php
/** 找回密码（邮箱验证码） */
theme_include('header');
?>
<div class="auth-wrap">
  <div class="auth-card">
    <h1><?php echo t('找回密码'); ?></h1>
    <p class="sub"><?php echo t('通过注册邮箱验证身份，重置一个新的登录密码'); ?></p>
    <?php if (!empty($error)): ?><div class="notice error"><?php echo e($error); ?></div><?php endif; ?>
    <?php if (empty($enabled)): ?>
      <div class="notice"><?php echo t('站长还没有开启邮箱找回密码（需先配置 SMTP），请直接联系站长重置。'); ?></div>
    <?php else: ?>
      <form method="post" action="<?php echo e(site_url('/forgot')); ?>">
        <?php echo Security::csrfField(); ?>
        <label><?php echo t('注册邮箱'); ?></label>
        <input type="email" name="email" required maxlength="120" value="<?php echo e(post_val('email')); ?>">
        <label><?php echo t('邮箱验证码'); ?></label>
        <div class="code-row">
          <input type="text" name="email_code" inputmode="numeric" pattern="\d{6}" maxlength="6" required placeholder="<?php echo t('6 位数字验证码'); ?>" autocomplete="one-time-code">
          <button type="button" class="btn-code" data-send-code="reset"><?php echo t('获取验证码'); ?></button>
        </div>
        <label><?php echo t('新密码'); ?></label>
        <input type="password" name="password" required minlength="6" autocomplete="new-password">
        <label><?php echo t('确认新密码'); ?></label>
        <input type="password" name="password2" required minlength="6" autocomplete="new-password">
        <div class="hint code-hint"><?php echo t('为安全起见，邮箱不存在时不会提示，验证码也不会真的发出。'); ?></div>
        <button class="btn-primary" type="submit"><?php echo t('重置密码'); ?></button>
      </form>
    <?php endif; ?>
    <p class="auth-alt" style="text-align:center;margin-top:16px">
      <a href="<?php echo e(site_url('/login')); ?>" style="color:var(--brand)"><?php echo t('返回登录'); ?></a>
      <?php if (opt_bool('allow_register')): ?> · <a href="<?php echo e(site_url('/register')); ?>"><?php echo t('注册新账号'); ?></a><?php endif; ?>
    </p>
  </div>
</div>
<?php theme_include('footer'); ?>
