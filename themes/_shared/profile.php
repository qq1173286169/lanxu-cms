<?php
/** 个人中心（通用） */
theme_include('header');
?>
<div class="profile-grid">
  <div class="profile-side">
    <img src="<?php echo e(avatar_url($user, 148)); ?>" alt="">
    <h3><?php echo e($user['nickname'] ? $user['nickname'] : $user['username']); ?></h3>
    <p><?php echo e($user['bio'] !== '' ? $user['bio'] : t('这个人很懒，什么都没写')); ?></p>
    <div style="font-size:12px;color:var(--muted)"><?php echo t('加入于 %s', array(date_fmt($user['created_at'], 'Y-m-d'))); ?></div>
    <div class="links">
      <a href="<?php echo e(site_url('/')); ?>">← <?php echo t('返回首页'); ?></a>
      <?php if (Auth::isAdmin()): ?><a href="<?php echo e(site_url('/admin/')); ?>"><?php echo t('进入后台'); ?> ↗</a><?php endif; ?>
      <a href="<?php echo e(site_url('/profile')); ?>"><?php echo t('账号设置'); ?></a>
      <a href="<?php echo e(site_url('/logout')); ?>"><?php echo t('退出登录'); ?></a>
    </div>
  </div>

  <div>
    <div class="card pad">
      <div class="section-head"><h2><?php echo t('账号设置'); ?></h2></div>
      <form method="post" action="<?php echo e(site_url('/profile')); ?>">
        <?php echo Security::csrfField(); ?>
        <div class="comment-form">
          <div class="row" style="grid-template-columns:1fr 1fr">
            <div><label><?php echo t('昵称'); ?></label><input type="text" name="nickname" value="<?php echo e($user['nickname']); ?>"></div>
            <div><label><?php echo t('邮箱'); ?></label><input type="email" name="email" value="<?php echo e($user['email']); ?>"></div>
          </div>
          <label><?php echo t('个人简介'); ?></label>
          <textarea name="bio" style="min-height:70px"><?php echo e($user['bio']); ?></textarea>
          <label style="margin-top:12px"><?php echo t('新密码（留空不修改）'); ?></label>
          <input type="password" name="password" placeholder="<?php echo t('至少 6 位'); ?>">
          <div class="foot"><span class="hint"><?php echo t('修改邮箱后请使用新邮箱登录'); ?></span><button class="btn-primary" type="submit"><?php echo t('保存'); ?></button></div>
        </div>
      </form>
    </div>

    <div class="card pad" style="margin-top:18px">
      <div class="section-head"><h2><?php echo t('我的评论'); ?></h2><span class="more"><?php echo count($comments); ?></span></div>
      <?php if (!$comments): ?><p style="color:var(--muted);font-size:13px"><?php echo t('还没有发表过评论'); ?></p><?php endif; ?>
      <?php foreach ($comments as $__c): ?>
        <div style="padding:12px 0;border-bottom:1px dashed var(--line)">
          <div style="font-size:12.5px;color:var(--muted);display:flex;gap:10px;flex-wrap:wrap">
            <a href="<?php echo e(site_url('/post/' . $__c['slug'])); ?>" style="color:var(--brand)"><?php echo e($__c['title']); ?></a>
            <span><?php echo human_time($__c['created_at']); ?></span>
            <span><?php echo $__c['status'] === 'approved' ? '<span style="color:#0e9f6e">' . t('已展示') . '</span>' : ($__c['status'] === 'pending' ? '<span style="color:#d97706">' . t('审核中') . '</span>' : '<span style="color:#e02424">' . t('已屏蔽') . '</span>'); ?></span>
          </div>
          <div style="font-size:13.5px;margin-top:4px"><?php echo e(mb_substr($__c['content'], 0, 160)); ?></div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="card pad" style="margin-top:18px">
      <div class="section-head"><h2><?php echo t('第三方账号'); ?></h2></div>
      <?php foreach (array('qq', 'wechat', 'weibo') as $__p): ?>
        <?php
        $__bound = null;
        foreach ($bindings as $__b) {
            if ($__b['provider'] === $__p) {
                $__bound = $__b;
            }
        }
        ?>
        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px dashed var(--line);font-size:13.5px">
          <span><?php echo e(OAuth::label($__p)); ?> <?php if ($__bound): ?><span style="color:#0e9f6e;font-size:12px">· <?php echo t('已绑定'); ?> <?php echo e($__bound['nickname']); ?></span><?php endif; ?></span>
          <?php if (!$__bound && OAuth::enabled($__p)): ?><a class="btn-ghost" style="padding:5px 12px;font-size:12px" href="<?php echo e(site_url('/oauth/' . $__p)); ?>"><?php echo t('去绑定'); ?></a><?php elseif (!$__bound): ?><span style="color:var(--muted);font-size:12px"><?php echo t('未启用'); ?></span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php theme_include('footer'); ?>
