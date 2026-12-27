<?php theme_include('header'); ?>
<div class="crumb">
  <a href="<?php echo e(site_url('/')); ?>"><?php echo t('首页'); ?></a><span>/</span>
  <a href="<?php echo e(site_url('/profile')); ?>"><?php echo t('个人中心'); ?></a><span>/</span>
  <em><?php echo t('好友'); ?></em>
</div>

<div class="social-page">
  <div class="social-hero">
    <div>
      <span class="social-eyebrow"><?php echo t('我的社交'); ?></span>
      <h1><?php echo t('好友'); ?></h1>
      <p><?php echo t('互相通过后可以无限私信；还不是好友时，最多留言 %d 条。', array((int)opt('guest_message_limit', 3))); ?></p>
    </div>
    <div class="social-hero-actions">
      <a class="btn" href="<?php echo e(site_url('/messages')); ?>"><?php echo t('消息中心'); ?></a>
      <a class="btn primary" href="<?php echo e(site_url('/')); ?>"><?php echo t('去发现作者'); ?></a>
    </div>
  </div>

  <div class="social-tabs">
    <a class="<?php echo $tab === 'all' ? 'on' : ''; ?>" href="<?php echo e(site_url('/friends')); ?>"><?php echo t('全部好友'); ?><em><?php echo (int)$friendCount; ?></em></a>
    <a class="<?php echo $tab === 'requests' ? 'on' : ''; ?>" href="<?php echo e(site_url('/friends?tab=requests')); ?>"><?php echo t('好友申请'); ?><?php if ($pendingIn): ?><em class="dot"><?php echo count($pendingIn); ?></em><?php endif; ?></a>
  </div>

  <?php $__flash = flash_get(); foreach ($__flash as $__f): ?>
    <div class="notice <?php echo e($__f['type'] === 'error' ? 'notice error' : 'notice success'); ?>"><?php echo e($__f['msg']); ?></div>
  <?php endforeach; ?>

  <?php if ($tab === 'requests'): ?>
    <section class="social-panel">
      <div class="section-head"><h2><?php echo t('收到的好友申请'); ?></h2><span class="hint"><?php echo t('通过后即可互相发消息'); ?></span></div>
      <?php if (!$pendingIn): ?>
        <div class="empty-state"><div class="big"><?php echo icon('users', '', 40); ?></div><p><?php echo t('暂时没有新的好友申请。'); ?></p></div>
      <?php endif; ?>
      <div class="people-list">
        <?php foreach ($pendingIn as $u): $__n = trim((string)$u['nickname']) !== '' ? $u['nickname'] : $u['username']; ?>
          <article class="people-row">
            <a class="people-avatar" href="<?php echo e(author_url($u)); ?>"><img src="<?php echo e(avatar_url($u, 72)); ?>" alt="<?php echo e($__n); ?>" loading="lazy"></a>
            <div class="people-main">
              <a class="people-name" href="<?php echo e(author_url($u)); ?>"><?php echo e($__n); ?> <?php echo Roles::badge(Roles::key($u['role']), 'sm'); ?></a>
              <p><?php echo trim((string)$u['bio']) !== '' ? e($u['bio']) : t('想和你成为好友'); ?></p>
            </div>
            <div class="social-actions">
              <form method="post" action="<?php echo e(site_url('/friend/accept')); ?>"><?php echo csrf_field(); ?><input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>"><input type="hidden" name="back" value="/friends?tab=requests"><button class="btn primary" type="submit"><?php echo t('通过'); ?></button></form>
              <form method="post" action="<?php echo e(site_url('/friend/reject')); ?>"><?php echo csrf_field(); ?><input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>"><input type="hidden" name="back" value="/friends?tab=requests"><button class="btn" type="submit"><?php echo t('忽略'); ?></button></form>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="social-panel">
      <div class="section-head"><h2><?php echo t('我发出的申请'); ?></h2></div>
      <?php if (!$pendingOut): ?><p class="hint"><?php echo t('没有等待中的申请。'); ?></p><?php endif; ?>
      <div class="people-list">
        <?php foreach ($pendingOut as $u): $__n = trim((string)$u['nickname']) !== '' ? $u['nickname'] : $u['username']; ?>
          <article class="people-row">
            <a class="people-avatar" href="<?php echo e(author_url($u)); ?>"><img src="<?php echo e(avatar_url($u, 72)); ?>" alt="<?php echo e($__n); ?>" loading="lazy"></a>
            <div class="people-main"><a class="people-name" href="<?php echo e(author_url($u)); ?>"><?php echo e($__n); ?></a><p><?php echo t('等待对方通过…'); ?></p></div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php else: ?>
    <section class="social-panel">
      <div class="section-head"><h2><?php echo t('我的好友'); ?></h2><span class="hint"><?php echo t('共 %d 位', array((int)$friendCount)); ?></span></div>
      <?php if (!$friends): ?>
        <div class="empty-state"><div class="big"><?php echo icon('users', '', 40); ?></div><p><?php echo t('还没有好友。去文章页点作者头像，或者在用户主页加个好友吧。'); ?></p></div>
      <?php endif; ?>
      <div class="people-list">
        <?php foreach ($friends as $u): $__n = trim((string)$u['nickname']) !== '' ? $u['nickname'] : $u['username']; ?>
          <article class="people-row">
            <a class="people-avatar" href="<?php echo e(author_url($u)); ?>"><img src="<?php echo e(avatar_url($u, 72)); ?>" alt="<?php echo e($__n); ?>" loading="lazy"></a>
            <div class="people-main">
              <a class="people-name" href="<?php echo e(author_url($u)); ?>"><?php echo e($__n); ?> <?php echo Roles::badge(Roles::key($u['role']), 'sm'); ?></a>
              <p><?php echo trim((string)$u['bio']) !== '' ? e($u['bio']) : t('好友'); ?></p>
            </div>
            <div class="social-actions">
              <?php if (opt('message_enable', '1') === '1'): ?><a class="btn primary" href="<?php echo e(site_url('/messages?u=' . (int)$u['id'])); ?>"><?php echo t('发消息'); ?></a><?php endif; ?>
              <form method="post" action="<?php echo e(site_url('/friend/remove')); ?>" onsubmit="return confirm('<?php echo t('确定解除好友关系？'); ?>')"><?php echo csrf_field(); ?><input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>"><input type="hidden" name="back" value="/friends"><button class="btn" type="submit"><?php echo t('解除'); ?></button></form>
              <form method="post" action="<?php echo e(site_url('/friend/block')); ?>" onsubmit="return confirm('<?php echo t('拉黑后对方无法再给你发消息，确定？'); ?>')"><?php echo csrf_field(); ?><input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>"><input type="hidden" name="back" value="/friends"><button class="btn btn-danger-ghost" type="submit"><?php echo t('拉黑'); ?></button></form>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>
<?php theme_include('footer'); ?>
