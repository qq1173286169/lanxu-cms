<?php
/** 加密文章：输入密码后阅读 */
theme_include('header');
?>
<div class="auth-wrap">
  <div class="auth-card">
    <div class="lock-ico" aria-hidden="true"><?php echo icon('lock', '', 34); ?></div>
    <h1 style="font-size:20px"><?php echo t('这篇文章已加密'); ?></h1>
    <p class="sub"><?php echo e($post['title']); ?></p>
    <?php if (!empty($error)): ?><div class="notice error"><?php echo e($error); ?></div><?php endif; ?>
    <form method="post" action="<?php echo e(post_url($post)); ?>">
      <?php echo Security::csrfField(); ?>
      <label><?php echo t('访问密码'); ?></label>
      <input type="password" name="post_pass" autocomplete="off" required autofocus placeholder="<?php echo e(t('请输入作者设置的密码')); ?>">
      <button class="btn-primary" type="submit"><?php echo t('解锁阅读'); ?></button>
    </form>
    <p class="auth-alt"><a href="<?php echo e(site_url('/')); ?>"><?php echo t('返回首页'); ?></a></p>
  </div>
</div>
<?php theme_include('footer'); ?>
