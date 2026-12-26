<?php
/** 注册（通用） */
theme_include('header');
?>
<div class="auth-wrap">
  <div class="auth-card">
    <h1><?php echo t('创建账号'); ?></h1>
    <p class="sub"><?php echo t('注册后可以评论、收藏与接收回复通知'); ?></p>
    <?php if (!empty($error)): ?><div class="notice error"><?php echo e($error); ?></div><?php endif; ?>
    <?php if (!opt_bool('allow_register')): ?>
      <div class="notice"><?php echo t('本站暂未开放注册，欢迎使用第三方账号登录。'); ?></div>
    <?php else: ?>
      <?php if (Captcha::jijianEnabled()): ?>
      <div class="auth-sep"><span><?php echo t('微信验证手机号快速注册'); ?></span></div>
      <form method="post" action="<?php echo e(site_url('/register')); ?>">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="mode" value="jijian">
        <label><?php echo t('手机号'); ?></label>
        <input type="tel" name="phone" inputmode="numeric" maxlength="11" placeholder="13800000000" required>
        <?php echo Captcha::jijianHtml('register'); ?>
        <label><?php echo t('设置密码'); ?></label>
        <input type="password" name="password" minlength="6" required>
        <button class="btn-primary" type="submit"><?php echo t('验证并注册'); ?></button>
      </form>
      <?php if (opt_bool('sms_register_enable', false) && Sms::enabled()): ?>
      <div class="auth-sep"><span><?php echo t('或使用手机号 + 短信验证码注册'); ?></span></div>
      <?php endif; ?>
      <?php endif; ?>
      <?php if (opt_bool('sms_register_enable', false) && Sms::enabled()): ?>
      <div class="auth-sep"><span><?php echo t('手机号快速注册'); ?></span></div>
      <form method="post" action="<?php echo e(site_url('/register')); ?>">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="mode" value="phone">
        <label><?php echo t('手机号'); ?></label>
        <input type="tel" name="phone" inputmode="numeric" maxlength="11" placeholder="13800000000" required>
        <label><?php echo t('短信验证码'); ?></label>
        <div class="code-row">
          <input type="text" name="sms_code" inputmode="numeric" maxlength="6" required>
          <button type="button" class="btn-ghost" data-sms-send data-purpose="register" data-phone-field="phone"><?php echo t('获取验证码'); ?></button>
        </div>
        <label><?php echo t('设置密码'); ?></label>
        <input type="password" name="password" minlength="6" required>
        <?php echo Security::captchaHtml(); ?>
        <button class="btn-primary" type="submit"><?php echo t('注册'); ?></button>
      </form>
      <div class="auth-sep"><span><?php echo t('或使用邮箱注册'); ?></span></div>
    <?php endif; ?>
    <form method="post" action="<?php echo e(site_url('/register')); ?>">
        <?php echo Security::csrfField(); ?>
        <label><?php echo t('用户名'); ?></label>
        <input type="text" name="username" required maxlength="20" value="<?php echo e(post_val('username')); ?>">
        <label><?php echo t('邮箱'); ?></label>
        <input type="email" name="email" required maxlength="120" value="<?php echo e(post_val('email')); ?>">
        <?php if (opt_bool('email_verify_register', true) && Mailer::ready()): ?>
        <label><?php echo t('邮箱验证码'); ?></label>
        <div class="code-row">
          <input type="text" name="email_code" inputmode="numeric" pattern="\d{6}" maxlength="6" required placeholder="<?php echo t('6 位数字验证码'); ?>" autocomplete="one-time-code">
          <button type="button" class="btn-code" data-send-code="register"><?php echo t('获取验证码'); ?></button>
        </div>
        <div class="hint code-hint"><?php echo t('验证码 10 分钟内有效，收不到请查看垃圾邮件箱。'); ?><?php if (trim(opt('email_allow_suffix', '')) !== ''): ?> <?php echo t('本站仅接受：%s', array(EmailCode::suffixHint())); ?><?php endif; ?></div>
        <?php elseif (trim(opt('email_allow_suffix', '')) !== ''): ?>
        <div class="hint code-hint"><?php echo t('本站仅接受这些邮箱后缀：%s', array(EmailCode::suffixHint())); ?></div>
        <?php endif; ?>
        <label><?php echo t('密码'); ?></label>
        <input type="password" name="password" required minlength="6">
        <?php echo Security::captchaHtml(); ?>
        <div class="hint" style="font-size:11.5px;color:var(--muted);margin-top:8px"><?php echo t('注册即表示同意本站用户协议与隐私政策，请勿发布违规内容。'); ?></div>
        <button class="btn-primary" type="submit"><?php echo t('注册'); ?></button>
      </form>
    <?php endif; ?>
    <?php if (OAuth::enabled('qq') || OAuth::enabled('wechat') || OAuth::enabled('weibo')): ?>
      <div class="oauth-row">
        <?php foreach (array('qq', 'wechat', 'weibo') as $__p): if (!OAuth::enabled($__p)) continue; ?>
          <a class="<?php echo e($__p); ?>" href="<?php echo e(site_url('/oauth/' . $__p)); ?>"><?php echo e(OAuth::label($__p)); ?><?php echo t('一键注册'); ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p class="auth-alt"><?php echo t('已有账号？'); ?><a href="<?php echo e(site_url('/login')); ?>" style="color:var(--brand)"><?php echo t('去登录'); ?></a></p>
  </div>
</div>
<?php theme_include('footer'); ?>
