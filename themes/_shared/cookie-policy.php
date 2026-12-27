<?php
/** Cookie 政策（自动列出本站真实使用的 Cookie，支持后台自定义正文） */
theme_include('header');
$__ckBody = trim((string)opt('cookie_policy_content', ''));
if ($__ckBody === '') {
    $__ckBody = cookie_policy_default_text();
}
$__ckChoice = isset($_COOKIE['moyu_cookie_consent']) ? (string)$_COOKIE['moyu_cookie_consent'] : '';
$__ckDays = max(1, min(3650, (int)opt('cookie_expire_days', 180)));
?>
<div class="layout">
  <div>
    <article class="article cookie-policy">
      <header class="article-header">
        <h1><?php echo t('Cookie 政策'); ?></h1>
        <div class="article-meta">
          <span><?php echo icon('calendar', '', 14); ?> <?php echo t('最后更新：%s', array(date('Y年n月'))); ?></span>
        </div>
      </header>
      <div class="article-body">
        <?php if ($__ckBody !== ''): ?>
          <div class="cookie-custom"><?php echo nl2br(e($__ckBody)); ?></div>
        <?php else: ?>
          <p><?php echo t('本站使用少量必要的 Cookie 和浏览器本地存储，用来保持登录、记住你的语言 / 主题 / 省流偏好，以及让在线客服能连续对话。我们不会用 Cookie 做广告画像，也没有接入第三方广告追踪。'); ?></p>
          <p><?php echo t('首次访问时你可以选择「接受全部」或「仅必要」。选择会保存在本机，%d 天后再次询问；你可以随时在本页底部撤回选择。', array($__ckDays)); ?></p>
        <?php endif; ?>

        <h2><?php echo t('本站实际使用的 Cookie'); ?></h2>
        <div class="table-wrap">
          <table class="table cookie-table">
            <thead><tr><th><?php echo t('名称'); ?></th><th><?php echo t('用途'); ?></th><th><?php echo t('类型'); ?></th><th><?php echo t('保存时间'); ?></th></tr></thead>
            <tbody>
              <tr><td><code>MYSSID</code></td><td><?php echo t('登录会话，保持登录状态与表单安全校验'); ?></td><td><?php echo t('必要'); ?></td><td><?php echo t('浏览器会话'); ?></td></tr>
              <tr><td><code>my_remember</code></td><td><?php echo t('勾选「记住我」后免登录'); ?></td><td><?php echo t('功能'); ?></td><td><?php echo t('30 天'); ?></td></tr>
              <tr><td><code>my_lang</code></td><td><?php echo t('记住你选择的中文 / English'); ?></td><td><?php echo t('偏好'); ?></td><td><?php echo t('180 天'); ?></td></tr>
              <tr><td><code>moyu_cid</code></td><td><?php echo t('在线客服访客标识，保证同一次咨询连续'); ?></td><td><?php echo t('功能'); ?></td><td><?php echo t('180 天'); ?></td></tr>
              <tr><td><code>moyu_cookie_consent</code></td><td><?php echo t('记住你在本页做出的 Cookie 选择'); ?></td><td><?php echo t('必要'); ?></td><td><?php echo $__ckDays; ?> <?php echo t('天'); ?></td></tr>
              <tr><td><code>moyu_lite_decided</code> / <code>my_theme</code></td><td><?php echo t('省流模式与暗色模式偏好，保存在浏览器 localStorage，不是 Cookie'); ?></td><td><?php echo t('偏好'); ?></td><td><?php echo t('长期，直到清除浏览器数据'); ?></td></tr>
            </tbody>
          </table>
        </div>

        <h2><?php echo t('如何撤回或清除'); ?></h2>
        <p><?php echo t('点击下方按钮可重新选择；也可以在浏览器设置里清除本站数据。撤回后不影响继续阅读文章，只会重置语言、主题、客服会话等偏好。'); ?></p>
        <div class="cookie-policy-actions" data-cookie-days="<?php echo $__ckDays; ?>" data-days="<?php echo $__ckDays; ?>" id="cookiePolicyActions">
          <button type="button" class="btn-primary" data-cookie="accepted"><?php echo e(opt('cookie_accept', t('接受全部'))); ?></button>
          <button type="button" class="btn ghost" data-cookie="rejected"><?php echo e(opt('cookie_reject', t('仅必要'))); ?></button>
          <button type="button" class="btn ghost" data-cookie="reset"><?php echo t('清除我的选择'); ?></button>
        </div>
        <p class="cookie-current" id="cookieCurrent">
          <?php echo $__ckChoice === 'accepted' ? t('当前选择：接受全部') : ($__ckChoice === 'rejected' ? t('当前选择：仅必要 Cookie') : t('当前还没有选择')); ?>
        </p>

        <h2><?php echo t('联系我们'); ?></h2>
        <p><?php echo t('如对 Cookie 或隐私有疑问，可发邮件到'); ?>
          <?php $__mail = trim((string)opt('contact_email', '')); ?>
          <?php if ($__mail !== ''): ?><a href="mailto:<?php echo e($__mail); ?>"><?php echo e($__mail); ?></a><?php else: ?><?php echo t('站长邮箱（后台「站点信息」里填写）'); ?><?php endif; ?>
          <?php echo t('，或通过右下角在线客服留言。'); ?>
        </p>
      </div>
    </article>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
