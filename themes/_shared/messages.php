<?php theme_include('header'); ?>
<?php
$__me = Auth::user();
$__title = $withUser ? (trim((string)$withUser['nickname']) !== '' ? $withUser['nickname'] : $withUser['username']) : '';
$__limit = (int)$guestLimit;
$__left = max(0, $__limit - (int)$guestUsed);
?>
<div class="crumb">
  <a href="<?php echo e(site_url('/')); ?>"><?php echo t('首页'); ?></a><span>/</span>
  <a href="<?php echo e(site_url('/profile')); ?>"><?php echo t('个人中心'); ?></a><span>/</span>
  <em><?php echo t('消息'); ?></em>
</div>

<div class="social-page">
  <?php $__flash = flash_get(); foreach ($__flash as $__f): ?>
    <div class="notice <?php echo e($__f['type'] === 'error' ? 'notice error' : 'notice success'); ?>"><?php echo e($__f['msg']); ?></div>
  <?php endforeach; ?>

  <div class="msg-layout <?php echo $withUser ? 'has-thread' : 'no-thread'; ?>">
    <aside class="msg-side">
      <div class="msg-side-head">
        <h1><?php echo t('消息'); ?></h1>
        <a class="btn" href="<?php echo e(site_url('/friends')); ?>"><?php echo t('好友'); ?></a>
      </div>
      <?php if (!$conversations): ?>
        <p class="hint" style="padding:16px"><?php echo t('还没有对话。去作者主页点「发消息」开始吧。'); ?></p>
      <?php endif; ?>
      <div class="msg-convs">
        <?php foreach ($conversations as $c): $u = $c['user']; $__n = trim((string)$u['nickname']) !== '' ? $u['nickname'] : $u['username']; ?>
          <a class="msg-conv <?php echo $withUser && (int)$withUser['id'] === (int)$u['id'] ? 'on' : ''; ?>" href="<?php echo e(site_url('/messages?u=' . (int)$u['id'])); ?>">
            <img src="<?php echo e(avatar_url($u, 56)); ?>" alt="" loading="lazy">
            <span class="msg-conv-main"><b><?php echo e($__n); ?></b><small><?php echo e(mb_substr(str_replace("\n", ' ', $c['last']['body']), 0, 26)); ?></small></span>
            <?php if ($c['unread'] > 0): ?><em class="msg-unread"><?php echo (int)$c['unread']; ?></em><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    </aside>

    <section class="msg-main">
      <?php if (!$withUser): ?>
        <div class="empty-state msg-empty"><div class="big"><?php echo icon('message-circle', '', 40); ?></div><p><?php echo t('选择左侧的对话，或者去用户主页发起聊天。'); ?></p></div>
      <?php else: ?>
        <header class="msg-head">
          <a class="msg-back" href="<?php echo e(site_url('/messages')); ?>">← <?php echo t('消息'); ?></a>
          <a class="msg-head-user" href="<?php echo e(author_url($withUser)); ?>">
            <img src="<?php echo e(avatar_url($withUser, 64)); ?>" alt="" loading="lazy">
            <span><b><?php echo e($__title); ?></b><small><?php echo $status === 'friends' ? t('好友 · 可无限聊天') : t('非好友 · 留言 %d 条', array($__limit)); ?></small></span>
          </a>
          <div class="social-actions">
            <?php if ($status === 'none' && opt('friend_enable', '1') === '1'): ?>
              <form method="post" action="<?php echo e(site_url('/friend/request')); ?>"><?php echo csrf_field(); ?><input type="hidden" name="user_id" value="<?php echo (int)$withUser['id']; ?>"><input type="hidden" name="back" value="/messages?u=<?php echo (int)$withUser['id']; ?>"><button class="btn primary" type="submit"><?php echo t('加为好友'); ?></button></form>
            <?php elseif ($status === 'pending_out'): ?>
              <span class="pill"><?php echo t('好友申请已发送'); ?></span>
            <?php elseif ($status === 'pending_in'): ?>
              <form method="post" action="<?php echo e(site_url('/friend/accept')); ?>"><?php echo csrf_field(); ?><input type="hidden" name="user_id" value="<?php echo (int)$withUser['id']; ?>"><input type="hidden" name="back" value="/messages?u=<?php echo (int)$withUser['id']; ?>"><button class="btn primary" type="submit"><?php echo t('通过好友申请'); ?></button></form>
            <?php endif; ?>
            <?php if ($status === 'friends'): ?>
              <form method="post" action="<?php echo e(site_url('/friend/block')); ?>" onsubmit="return confirm('<?php echo t('拉黑后对方无法再给你发消息，确定？'); ?>')"><?php echo csrf_field(); ?><input type="hidden" name="user_id" value="<?php echo (int)$withUser['id']; ?>"><input type="hidden" name="back" value="/messages?u=<?php echo (int)$withUser['id']; ?>"><button class="btn" type="submit"><?php echo t('拉黑'); ?></button></form>
            <?php endif; ?>
          </div>
        </header>

        <?php if ($status !== 'friends' && $__limit > 0): ?>
          <div class="msg-notice"><?php echo t('你们还不是好友，还可以留言 %d 条；加为好友后不限条数。', array($__left)); ?></div>
        <?php endif; ?>

        <div class="msg-thread" id="msgThread">
          <?php if (!$thread): ?><div class="empty-state"><div class="big"><?php echo icon('message-circle', '', 40); ?></div><p><?php echo t('还没有消息，打个招呼吧。'); ?></p></div><?php endif; ?>
          <?php foreach ($thread as $msg): $mine = (int)$msg['from_id'] === (int)$__me['id']; ?>
            <div class="msg-bubble-row <?php echo $mine ? 'mine' : 'their'; ?>">
              <?php if (!$mine): ?><img class="msg-avatar" src="<?php echo e(avatar_url($withUser, 48)); ?>" alt="" loading="lazy"><?php endif; ?>
              <div class="msg-bubble <?php echo $mine ? 'b-mine' : 'b-their'; ?>">
                <div class="msg-text"><?php echo nl2br(e($msg['body'])); ?></div>
                <time><?php echo e(date('m-d H:i', strtotime($msg['created_at']))); ?></time>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <?php if ($status === 'friends' || $__left > 0): ?>
          <form class="msg-form" method="post" action="<?php echo e(site_url('/message/send')); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="to_id" value="<?php echo (int)$withUser['id']; ?>">
            <textarea name="body" rows="1" maxlength="<?php echo (int)opt('message_max_length', 1000); ?>" placeholder="<?php echo t('写点什么…'); ?>" required></textarea>
            <button class="btn primary" type="submit"><?php echo t('发送'); ?></button>
          </form>
        <?php else: ?>
          <div class="msg-notice msg-notice-warn"><?php echo t('非好友留言额度已用完。加为好友后可以继续聊天。'); ?></div>
        <?php endif; ?>
      <?php endif; ?>
    </section>
  </div>
</div>
<script>var t=document.getElementById('msgThread');if(t)t.scrollTop=t.scrollHeight;</script>
<?php theme_include('footer'); ?>
