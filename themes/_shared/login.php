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
    <?php if (Captcha::jijianEnabled()): ?>
      <div class="auth-sep"><span><?php echo t('或微信验证手机号'); ?></span></div>
      <form method="post" action="<?php echo e(site_url('/login')); ?>" class="jijian-form">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="mode" value="jijian">
        <label><?php echo t('手机号'); ?></label>
        <input type="tel" name="phone" inputmode="numeric" maxlength="11" placeholder="13800000000" required>
        <?php echo Captcha::jijianHtml('login'); ?>
        <button class="btn-primary" type="submit"><?php echo t('验证并登录'); ?></button>
      </form>
      <p class="field-tip"><?php echo t('适合已绑定手机号的账号；没有绑定请先用密码登录，到个人中心绑定手机号。'); ?></p>
    <?php endif; ?>
    <?php if (opt_bool('sms_login_enable', false) && Sms::enabled()): ?>
      <div class="auth-sep"><span><?php echo t('或使用手机号验证码'); ?></span></div>
      <form method="post" action="<?php echo e(site_url('/login')); ?>" class="sms-form">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="mode" value="sms">
        <label><?php echo t('手机号'); ?></label>
        <input type="tel" name="phone" inputmode="numeric" maxlength="11" placeholder="13800000000" required>
        <label><?php echo t('短信验证码'); ?></label>
        <div class="code-row">
          <input type="text" name="sms_code" inputmode="numeric" maxlength="6" placeholder="<?php echo e(t('6 位数字')); ?>" required>
          <button type="button" class="btn-ghost" data-sms-send data-purpose="login" data-phone-field="phone"><?php echo t('获取验证码'); ?></button>
        </div>
        <?php echo Security::captchaHtml(); ?>
        <button class="btn-primary" type="submit"><?php echo t('验证码登录'); ?></button>
      </form>
      <p class="field-tip"><?php echo t('没注册过手机号？请先用邮箱注册并在个人中心绑定，或直接使用上面的邮箱登录。'); ?></p>
    <?php endif; ?>
    <?php
    // 只展示后台已经配置好的平台，没配置的不显示，避免用户点了报错
    $__oauth = array();
    foreach (OAuth::$providers as $__p) {
        if (OAuth::enabled($__p)) {
            $__oauth[] = $__p;
        }
    }
    ?>
    <?php if ($__oauth): ?>
      <div class="oauth-row">
        <?php foreach ($__oauth as $__p): ?>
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
