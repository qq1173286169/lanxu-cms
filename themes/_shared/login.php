<?php
/** 登录（通用） */
theme_include('header');
?>
<div class="auth-wrap">
  <div class="auth-card">
    <h1><?php echo t('登录'); ?></h1>
    <p class="sub"><?php echo t('欢迎回到 %s', array(e(opt('site_name')))); ?></p>
    <?php if (!empty($error)): ?><div class="notice error"><?php echo e($error); ?></div><?php endif; ?>
    <form method="post" action="<?php echo e(site_url('/login')); ?>">
      <?php echo Security::csrfField(); ?>
      <label><?php echo t('账号或邮箱'); ?></label>
      <input type="text" name="account" required autofocus value="<?php echo e(get_val('account')); ?>">
      <label><?php echo t('密码'); ?></label>
      <input type="password" name="password" required>
      <?php echo Security::captchaHtml(); ?>
      <label style="display:flex;gap:8px;align-items:center;font-weight:400;margin-top:12px">
        <input type="checkbox" name="remember" value="1" style="width:auto"> <?php echo t('记住我 30 天'); ?>
      </label>
      <button class="btn-primary" type="submit"><?php echo t('登录'); ?></button>
    </form>
    <?php if (OAuth::enabled('qq') || OAuth::enabled('wechat') || OAuth::enabled('weibo')): ?>
      <div class="oauth-row">
        <?php foreach (array('qq', 'wechat', 'weibo') as $__p): if (!OAuth::enabled($__p)) continue; ?>
          <a class="<?php echo e($__p); ?>" href="<?php echo e(site_url('/oauth/' . $__p)); ?>"><?php echo e(OAuth::label($__p)); ?><?php echo t('登录'); ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p class="auth-alt">
      <?php if (opt_bool('allow_register')): ?><a href="<?php echo e(site_url('/register')); ?>" style="color:var(--brand)"><?php echo t('注册新账号'); ?></a> · <?php endif; ?>
      <?php if (opt_bool('email_verify_reset', true) && Mailer::ready()): ?><a href="<?php echo e(site_url('/forgot')); ?>" style="color:var(--brand)"><?php echo t('忘记密码？'); ?></a> · <?php endif; ?>
      <a href="<?php echo e(site_url('/')); ?>"><?php echo t('返回首页'); ?></a>
    </p>
  </div>
</div>
<?php theme_include('footer'); ?>
