<?php
/** 个人中心（通用模板）：概览 / 我的文章 / 我的评论 / 收货地址 / 安全设置 / 第三方账号 */
theme_include('header');
$tab = isset($tab) ? $tab : 'overview';
$stats = isset($stats) ? $stats : array('published' => 0, 'draft' => 0, 'views' => 0, 'likes' => 0, 'comments' => 0);
$myPosts = isset($myPosts) ? $myPosts : array();
$comments = isset($comments) ? $comments : array();
$bindings = isset($bindings) ? $bindings : array();
$addresses = isset($addresses) ? $addresses : array();
$editAddress = isset($editAddress) ? $editAddress : null;
$writeEnable = isset($writeEnable) ? $writeEnable : false;
$displayName = $user['nickname'] !== '' ? $user['nickname'] : $user['username'];
$stMap = array('publish' => array('已发布', 'green'), 'draft' => array('草稿', ''), 'pending' => array('待审核', 'orange'), 'private' => array('私密', ''));
$website = isset($user['website']) ? (string)$user['website'] : '';
$roleMeta = Roles::meta($user['role']);
$roleKey = Roles::key($user['role']);
$roleLevel = (int)$roleMeta['level'];
$pmax = (int)(isset($user['login_max_attempts']) ? $user['login_max_attempts'] : 0);
$plock = (int)(isset($user['login_lock_minutes']) ? $user['login_lock_minutes'] : 0);
$protectPresets = array('loose' => array(10, 30), 'normal' => array(5, 15), 'strict' => array(3, 60), 'paranoid' => array(2, 180));
$protectMode = ($pmax === 0 && $plock === 0) ? 'default' : 'custom';
foreach ($protectPresets as $__pk => $__pv) {
    if ($pmax === $__pv[0] && $plock === $__pv[1]) { $protectMode = $__pk; }
}
?>
<div class="profile-grid">
  <aside class="profile-side">
    <div class="avatar-wrap <?php echo e(Roles::ringClass($user['role'])); ?>">
      <form method="post" action="<?php echo e(site_url('/profile?tab=' . $tab)); ?>" enctype="multipart/form-data" class="avatar-form">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="act" value="avatar">
        <label class="avatar-edit" title="<?php echo t('点击更换头像'); ?>">
          <img src="<?php echo e(avatar_url($user, 148)); ?>" alt="<?php echo e($displayName); ?>" id="avatarPreview">
          <span class="avatar-mask"><?php echo t('更换头像'); ?></span>
          <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" data-avatar-input>
        </label>
      </form>
      <?php if ((string)$user['avatar'] !== ''): ?>
        <form method="post" action="<?php echo e(site_url('/profile?tab=' . $tab)); ?>" class="avatar-remove-form">
          <?php echo Security::csrfField(); ?>
          <input type="hidden" name="act" value="avatar_remove">
          <button type="submit" class="avatar-remove" data-confirm="<?php echo t('恢复默认头像？当前头像文件会被删除。'); ?>"><?php echo t('恢复默认'); ?></button>
        </form>
      <?php endif; ?>
      <div class="avatar-hint"><?php echo t('jpg / png / webp，2MB 以内'); ?></div>
    </div>
    <h3><?php echo e($displayName); ?></h3>
    <div class="role-line"><?php echo Roles::badge($user['role'], 'lg'); ?></div>
    <?php if ($website !== ''): ?>
      <a class="role-site" href="<?php echo e($website); ?>" target="_blank" rel="nofollow noopener"><?php echo icon('globe', '', 15); ?> <?php echo e(preg_replace('#^https?://#i', '', rtrim($website, '/'))); ?></a>
    <?php endif; ?>
    <p><?php echo e($user['bio'] !== '' ? $user['bio'] : t('这个人很懒，什么都没写')); ?></p>
    <div class="pstats">
      <a href="<?php echo e(site_url('/profile?tab=posts')); ?>"><strong><?php echo (int)$stats['published']; ?></strong><span><?php echo t('文章'); ?></span></a>
      <a href="<?php echo e(site_url('/profile?tab=posts')); ?>"><strong><?php echo (int)$stats['views']; ?></strong><span><?php echo t('阅读'); ?></span></a>
      <a href="<?php echo e(site_url('/profile?tab=comments')); ?>"><strong><?php echo (int)$stats['comments']; ?></strong><span><?php echo t('评论'); ?></span></a>
    </div>
    <div class="links">
      <?php if ($writeEnable): ?><a class="btn-primary" style="display:block;text-align:center;margin-bottom:8px" href="<?php echo e(site_url('/write')); ?>"><?php echo icon('pen-line', '', 15); ?> <?php echo t('写文章'); ?></a><?php endif; ?>
      <a href="<?php echo e(site_url('/')); ?>">← <?php echo t('返回首页'); ?></a>
      <?php if (Auth::isAdmin()): ?><a href="<?php echo e(admin_url()); ?>"><?php echo t('进入后台'); ?> ↗</a><?php endif; ?>
      <a href="<?php echo e(author_url($user)); ?>"><?php echo t('我的公开主页'); ?> ↗</a>
      <a href="<?php echo e(site_url('/logout')); ?>"><?php echo t('退出登录'); ?></a>
    </div>
  </aside>

  <div>
    <nav class="ptabs">
      <?php
      $tabs = array('overview' => t('概览'), 'posts' => t('我的文章'), 'comments' => t('我的评论'), 'addresses' => t('收货地址'), 'notify' => t('消息提醒'), 'security' => t('安全设置'), 'accounts' => t('第三方账号'));
      foreach ($tabs as $k => $label):
          ?>
        <a class="<?php echo $tab === $k ? 'on' : ''; ?>" href="<?php echo e(site_url('/profile?tab=' . $k)); ?>"><?php echo e($label); ?></a>
      <?php endforeach; ?>
    </nav>

    <?php if ($tab === 'overview'): ?>
      <div class="role-hero rb-<?php echo e($roleKey); ?>">
        <div class="rh-ico"><?php echo icon($roleMeta['icon'], '', 22); ?></div>
        <div class="rh-main">
          <div class="rh-title"><?php echo e(Roles::label($user['role'])); ?> <span class="rh-lv">Lv.<?php echo $roleLevel; ?></span></div>
          <p><?php echo e(Roles::desc($user['role'])); ?></p>
        </div>
        <div class="rh-bar"><i style="width:<?php echo (int)round($roleLevel / 7 * 100); ?>%"></i></div>
      </div>
      <div class="pcard-grid">
        <a class="pc" href="<?php echo e(site_url('/profile?tab=posts')); ?>"><span><?php echo t('已发布'); ?> →</span><strong><?php echo (int)$stats['published']; ?></strong></a>
        <a class="pc" href="<?php echo e(site_url('/profile?tab=posts')); ?>"><span><?php echo t('草稿 / 待审'); ?> →</span><strong><?php echo (int)$stats['draft']; ?></strong></a>
        <a class="pc" href="<?php echo e(site_url('/profile?tab=posts')); ?>"><span><?php echo t('总阅读'); ?> →</span><strong><?php echo (int)$stats['views']; ?></strong></a>
        <a class="pc" href="<?php echo e(author_url($user)); ?>"><span><?php echo t('获赞'); ?> ↗</span><strong><?php echo (int)$stats['likes']; ?></strong></a>
      </div>

      <?php if ($myPosts): ?>
      <div class="card pad" style="margin-top:16px">
        <div class="section-head"><h2><?php echo t('最近文章'); ?></h2><a class="more" href="<?php echo e(site_url('/profile?tab=posts')); ?>"><?php echo t('全部'); ?> →</a></div>
        <?php foreach (array_slice($myPosts, 0, 4) as $p): $st = isset($stMap[$p['status']]) ? $stMap[$p['status']] : array($p['status'], ''); ?>
          <div class="pitem" style="display:flex;gap:10px;align-items:center;justify-content:space-between">
            <div style="min-width:0">
              <?php $__rv = $p['status'] === 'publish' ? post_url($p) : site_url('/write?id=' . (int)$p['id']); ?>
              <a href="<?php echo e($__rv); ?>" style="font-weight:600" <?php echo $p['status'] === 'publish' ? post_link_attrs() : ''; ?>><?php echo e($p['title']); ?></a>
              <div class="pmuted" style="font-size:12px"><?php echo e(date_fmt($p['created_at'], 'Y-m-d')); ?> · <?php echo (int)$p['views']; ?> <?php echo t('阅读'); ?></div>
            </div>
            <span class="pill <?php echo e($st[1]); ?>"><?php echo e(t($st[0])); ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="card pad" style="margin-top:16px">
        <div class="section-head"><h2><?php echo t('快速开始'); ?></h2></div>
        <div class="pquick">
          <?php if ($writeEnable): ?><a href="<?php echo e(site_url('/write')); ?>"><?php echo icon('pen-line', '', 15); ?> <?php echo t('写一篇新文章'); ?></a><?php endif; ?>
          <a href="<?php echo e(site_url('/profile?tab=posts')); ?>"><?php echo icon('file-text', '', 15); ?> <?php echo t('管理我的文章'); ?></a>
          <?php if (opt('friend_enable', '1') === '1'): ?><a href="<?php echo e(site_url('/friends')); ?>"><?php echo icon('users', '', 15); ?> <?php echo t('我的好友'); ?></a><?php endif; ?>
          <?php if (opt('message_enable', '1') === '1'): ?><a href="<?php echo e(site_url('/messages')); ?>"><?php echo icon('message-circle', '', 15); ?> <?php echo t('消息中心'); ?><?php $__um = Social::unread((int)$user['id']); if ($__um > 0): ?> <em class="pill"><?php echo (int)$__um; ?></em><?php endif; ?></a><?php endif; ?>
          <a href="<?php echo e(site_url('/profile?tab=notify')); ?>"><?php echo icon('bell', '', 15); ?> <?php echo t('消息提醒设置'); ?></a>
          <a href="<?php echo e(site_url('/profile?tab=security')); ?>"><?php echo icon('lock', '', 15); ?> <?php echo t('修改密码'); ?></a>
          <a href="<?php echo e(site_url('/profile?tab=accounts')); ?>"><?php echo icon('link', '', 15); ?> <?php echo t('绑定第三方账号'); ?></a>
        </div>
      </div>

      <div class="card pad" style="margin-top:16px">
        <div class="section-head"><h2><?php echo t('最近评论'); ?></h2><a class="more" href="<?php echo e(site_url('/profile?tab=comments')); ?>"><?php echo t('全部'); ?></a></div>
        <?php if (!$comments): ?><p class="pmuted"><?php echo t('还没有发表过评论'); ?></p><?php endif; ?>
        <?php foreach (array_slice($comments, 0, 5) as $c): ?>
          <div class="pitem">
            <div class="pmeta"><a href="<?php echo e(post_url(array('id' => $c['post_id'], 'slug' => $c['slug'], 'type' => 'post', 'published_at' => isset($c['published_at']) ? $c['published_at'] : ''))); ?>"<?php echo post_link_attrs(); ?>><?php echo e($c['title']); ?></a><span><?php echo human_time($c['created_at']); ?></span></div>
            <div><?php echo e(mb_substr($c['content'], 0, 120)); ?></div>
          </div>
        <?php endforeach; ?>
      </div>

    <?php elseif ($tab === 'posts'): ?>
      <div class="card pad">
        <div class="section-head">
          <h2><?php echo t('我的文章'); ?></h2>
          <?php if ($writeEnable): ?><a class="btn-primary" style="padding:7px 16px;font-size:13px" href="<?php echo e(site_url('/write')); ?>"><?php echo icon('pen-line', '', 15); ?> <?php echo t('写文章'); ?></a><?php endif; ?>
        </div>
        <?php if (!$myPosts): ?>
          <div class="empty-state"><div class="big"><?php echo icon('pen-line', '', 40); ?></div><p><?php echo t('还没有文章，点右上角「写文章」开始第一篇。'); ?></p></div>
        <?php else: ?>
          <div class="my-posts">
            <?php foreach ($myPosts as $p): $st = isset($stMap[$p['status']]) ? $stMap[$p['status']] : array($p['status'], ''); ?>
              <?php
              $__canView = $p['status'] === 'publish';
              $__viewUrl = $__canView ? post_url($p) : site_url('/write?id=' . (int)$p['id']);
              $__thumb = !empty($p['cover']) ? upload_url($p['cover']) : '';
              ?>
              <article class="my-post">
                <div class="my-post-thumb">
                  <?php if ($__thumb !== '' && function_exists('lite_active') && !lite_active()): ?>
                    <img src="<?php echo e($__thumb); ?>" alt="" loading="lazy" decoding="async">
                  <?php else: ?>
                    <span><?php echo e(mb_substr($p['title'], 0, 1)); ?></span>
                  <?php endif; ?>
                </div>
                <div class="my-post-main">
                  <div class="my-post-title">
                    <a href="<?php echo e($__viewUrl); ?>" <?php echo $__canView ? 'target="_blank" rel="noopener"' : ''; ?> title="<?php echo $__canView ? t('打开文章') : t('继续编辑'); ?>"><?php echo e($p['title']); ?></a>
                    <span class="pill <?php echo e($st[1]); ?>"><?php echo e(t($st[0])); ?></span>
                  </div>
                  <div class="my-post-meta">
                    <span><?php echo icon('calendar', '', 14); ?> <?php echo e(date_fmt($p['created_at'], 'Y-m-d')); ?></span>
                    <span><?php echo icon('eye', '', 14); ?> <?php echo int_compact($p['views']); ?></span>
                    <span><?php echo icon('message-circle', '', 14); ?> <?php echo (int)$p['cmt']; ?></span>
                  </div>
                </div>
                <div class="my-post-actions">
                  <?php if ($__canView): ?><a class="btn ghost" href="<?php echo e($__viewUrl); ?>" target="_blank" rel="noopener"><?php echo t('查看'); ?></a><?php endif; ?>
                  <a class="btn ghost" href="<?php echo e(site_url('/write?id=' . (int)$p['id'])); ?>"><?php echo t('编辑'); ?></a>
                  <form method="post" action="<?php echo e(site_url('/profile?tab=posts')); ?>" class="inline-form">
                    <?php echo Security::csrfField(); ?>
                    <input type="hidden" name="act" value="post_delete">
                    <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                    <button class="btn danger" type="submit" data-confirm="<?php echo t('删除后不可恢复，附件是否保留取决于后台设置。确定删除？'); ?>"><?php echo t('删除'); ?></button>
                  </form>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    <?php elseif ($tab === 'comments'): ?>
      <div class="card pad">
        <div class="section-head"><h2><?php echo t('我的评论'); ?></h2><span class="more"><?php echo count($comments); ?></span></div>
        <?php if (!$comments): ?><p class="pmuted"><?php echo t('还没有发表过评论'); ?></p><?php endif; ?>
        <?php foreach ($comments as $c): ?>
          <div class="pitem">
            <div class="pmeta">
              <a href="<?php echo e(post_url(array('id' => $c['post_id'], 'slug' => $c['slug'], 'type' => 'post', 'published_at' => isset($c['published_at']) ? $c['published_at'] : ''))); ?>"<?php echo post_link_attrs(); ?>><?php echo e($c['title']); ?></a>
              <span><?php echo human_time($c['created_at']); ?></span>
              <span><?php echo $c['status'] === 'approved' ? '<span style="color:#0e9f6e">' . t('已展示') . '</span>' : ($c['status'] === 'pending' ? '<span style="color:#d97706">' . t('审核中') . '</span>' : '<span style="color:#e02424">' . t('已屏蔽') . '</span>'); ?></span>
            </div>
            <div><?php echo e(mb_substr($c['content'], 0, 160)); ?></div>
          </div>
        <?php endforeach; ?>
      </div>

    <?php elseif ($tab === 'addresses'): ?>
      <div class="card pad">
        <div class="section-head">
          <h2><?php echo t('收货地址'); ?></h2>
          <span class="hint"><?php echo t('最多保存 %d 个，下单时默认带出；只有你自己和站长/订单管理员可见', array(Shop::addressLimit())); ?></span>
        </div>
        <p class="pmuted" style="margin-bottom:14px"><?php echo t('保存常用地址后，产品下单页会默认勾选默认地址，不用每次重新填写。'); ?></p>
        <?php if (!$addresses): ?>
          <div class="empty-state" style="padding:22px 0"><div class="big"><?php echo icon('map-pin', '', 40); ?></div><p><?php echo t('还没有保存地址，在下面添加第一个。'); ?></p></div>
        <?php else: ?>
          <div class="addr-list">
            <?php foreach ($addresses as $a): ?>
              <div class="addr-card<?php echo (int)$a['is_default'] === 1 ? ' is-default' : ''; ?>">
                <div class="addr-top">
                  <div class="addr-person">
                    <strong><?php echo e($a['contact']); ?></strong>
                    <span><?php echo e($a['phone']); ?></span>
                    <?php if ((int)$a['is_default'] === 1): ?><em class="addr-default"><?php echo t('默认'); ?></em><?php endif; ?>
                  </div>
                  <div class="addr-actions">
                    <?php if ((int)$a['is_default'] !== 1): ?>
                      <form method="post" action="<?php echo e(site_url('/profile?tab=addresses')); ?>">
                        <?php echo Security::csrfField(); ?>
                        <input type="hidden" name="act" value="address_default">
                        <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                        <button class="btn small" type="submit"><?php echo t('设为默认'); ?></button>
                      </form>
                    <?php endif; ?>
                    <a class="btn small" href="<?php echo e(site_url('/profile?tab=addresses&edit=' . (int)$a['id'])); ?>"><?php echo t('编辑'); ?></a>
                    <form method="post" action="<?php echo e(site_url('/profile?tab=addresses')); ?>">
                      <?php echo Security::csrfField(); ?>
                      <input type="hidden" name="act" value="address_delete">
                      <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                      <button class="btn small danger" type="submit" data-confirm="<?php echo t('删除这个收货地址？'); ?>"><?php echo t('删除'); ?></button>
                    </form>
                  </div>
                </div>
                <div class="addr-line"><?php echo e(Shop::addressLine($a)); ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="addr-editor">
          <div class="section-head" style="margin-top:18px">
            <h2><?php echo $editAddress ? t('编辑地址') : t('添加新地址'); ?></h2>
            <?php if ($editAddress): ?><a class="more" href="<?php echo e(site_url('/profile?tab=addresses')); ?>"><?php echo t('取消编辑'); ?></a><?php endif; ?>
          </div>
          <form method="post" action="<?php echo e(site_url('/profile?tab=addresses')); ?>">
            <?php echo Security::csrfField(); ?>
            <input type="hidden" name="act" value="address_save">
            <?php if ($editAddress): ?><input type="hidden" name="id" value="<?php echo (int)$editAddress['id']; ?>"><?php endif; ?>
            <div class="form-row">
              <label><?php echo t('收货人'); ?><input type="text" name="contact" maxlength="30" required value="<?php echo e($editAddress ? $editAddress['contact'] : ''); ?>"></label>
              <label><?php echo t('手机号'); ?><input type="tel" name="phone" inputmode="numeric" maxlength="11" required value="<?php echo e($editAddress ? $editAddress['phone'] : ''); ?>"></label>
            </div>
            <label><?php echo t('所在地区（省 / 市 / 区）'); ?><input type="text" name="region" maxlength="100" placeholder="<?php echo e(t('例如：浙江省 杭州市 西湖区')); ?>" value="<?php echo e($editAddress ? $editAddress['region'] : ''); ?>"></label>
            <label><?php echo t('详细地址'); ?><input type="text" name="detail" maxlength="255" required placeholder="<?php echo e(t('街道、门牌号、小区楼栋等')); ?>" value="<?php echo e($editAddress ? $editAddress['detail'] : ''); ?>"></label>
            <label class="checkline"><input type="checkbox" name="is_default" value="1" <?php echo (!$editAddress || (int)$editAddress['is_default'] === 1) ? 'checked' : ''; ?>> <?php echo t('设为默认收货地址'); ?></label>
            <div class="hint"><?php echo t('默认地址会在下单页自动选中；地址只用于发货，不会公开展示。'); ?></div>
            <div class="foot"><span class="hint"><?php echo t('当前已保存 %d / %d 个', array(count($addresses), Shop::addressLimit())); ?></span><button class="btn-primary" type="submit"><?php echo $editAddress ? t('保存修改') : t('添加地址'); ?></button></div>
          </form>
        </div>
      </div>

    <?php elseif ($tab === 'notify'): ?>
      <div class="card pad">
        <div class="section-head"><h2><?php echo t('消息提醒'); ?></h2></div>
        <p class="hint" style="margin-top:0"><?php echo t('这里控制别人给你发私信时，是否显示提醒。关闭后私信仍会完整保存在消息中心，不会丢失。'); ?></p>
        <form method="post" action="<?php echo e(site_url('/profile?tab=notify')); ?>">
          <?php echo Security::csrfField(); ?>
          <input type="hidden" name="act" value="notify">
          <label class="check" style="display:flex;align-items:flex-start;gap:10px;padding:14px 0;border-top:1px solid var(--line);border-bottom:1px solid var(--line)">
            <input type="checkbox" name="notify_message" value="1" <?php echo (!isset($user['notify_message']) || (int)$user['notify_message'] === 1) ? 'checked' : ''; ?> style="width:auto;margin-top:3px">
            <span><b><?php echo t('接收站内私信提醒'); ?></b><br><span class="hint"><?php echo t('关闭后不再主动提醒新的私信；消息中心里的未读消息仍然保留。'); ?></span></span>
          </label>
          <div class="foot" style="margin-top:16px"><button class="btn-primary" type="submit"><?php echo t('保存提醒设置'); ?></button></div>
        </form>
      </div>

    <?php elseif ($tab === 'security'): ?>
      <div class="card pad">
        <div class="section-head"><h2><?php echo t('基本资料'); ?></h2></div>
        <form method="post" action="<?php echo e(site_url('/profile?tab=security')); ?>" enctype="multipart/form-data">
          <?php echo Security::csrfField(); ?>
          <input type="hidden" name="act" value="profile">
          <div class="form-row">
            <label><?php echo t('昵称'); ?><input type="text" name="nickname" value="<?php echo e($user['nickname']); ?>" maxlength="60"></label>
            <label><?php echo t('用户名（登录用，不可改）'); ?><input type="text" value="<?php echo e($user['username']); ?>" disabled></label>
          </div>
          <label><?php echo t('个人简介'); ?><textarea name="bio" style="min-height:70px" maxlength="255"><?php echo e($user['bio']); ?></textarea></label>
          <label><?php echo t('个人网站 / 合作站点'); ?><input type="url" name="website" value="<?php echo e($website); ?>" placeholder="https://example.com" maxlength="255"></label>
          <div class="hint"><?php echo t('填了之后会显示在个人主页，伙伴身份还会展示「伙伴」徽章；没有就留空。'); ?></div>
          <label><?php echo t('邮箱（登录账号）'); ?><input type="email" name="email" value="<?php echo e($user['email']); ?>" id="pEmail"></label>
          <div class="inline-code">
            <input type="text" name="email_code" placeholder="<?php echo t('改邮箱需填新邮箱收到的验证码'); ?>" maxlength="6" inputmode="numeric">
            <button class="btn" type="button" id="pSendCode"><?php echo t('发送验证码'); ?></button>
          </div>
          <div class="hint"><?php echo t('不改邮箱可以留空验证码；邮箱后缀限制与注册一致：%s', array(EmailCode::suffixHint())); ?></div>
          <div class="foot"><span class="hint"><?php echo t('昵称、简介会显示在文章与评论旁'); ?></span><button class="btn-primary" type="submit"><?php echo t('保存资料'); ?></button></div>
        </form>
      </div>

      <div class="card pad" style="margin-top:16px">
        <div class="section-head"><h2><?php echo t('账号信息'); ?></h2></div>
        <div class="kv-list">
          <div><span><?php echo t('账号角色'); ?></span><strong><?php echo Roles::badge($user['role']); ?></strong></div>
          <div><span><?php echo t('注册时间'); ?></span><strong><?php echo e($user['created_at'] ? date_fmt($user['created_at'], 'Y-m-d H:i') : '—'); ?></strong></div>
          <div><span><?php echo t('上次登录'); ?></span><strong><?php echo e($user['last_login_at'] ? date_fmt($user['last_login_at'], 'Y-m-d H:i') : '—'); ?></strong></div>
          <div><span><?php echo t('上次登录 IP'); ?></span><strong><?php echo e($user['last_login_ip'] !== '' ? $user['last_login_ip'] : '—'); ?></strong></div>
          <div><span><?php echo t('已绑定第三方'); ?></span><strong><?php echo count($bindings); ?> <?php echo t('个'); ?></strong></div>
        </div>
        <div class="hint" style="margin-top:10px"><?php echo t('如果不是你本人登录，请立即修改密码，并在「第三方账号」里检查有没有陌生的绑定。'); ?></div>
      </div>

      <div class="card pad" style="margin-top:16px">
        <div class="section-head"><h2><?php echo t('修改密码'); ?></h2></div>
        <form method="post" action="<?php echo e(site_url('/profile?tab=security')); ?>">
          <?php echo Security::csrfField(); ?>
          <input type="hidden" name="act" value="password">
          <div class="form-row">
            <label><?php echo t('当前密码'); ?><input type="password" name="old_password" required autocomplete="current-password"></label>
            <label><?php echo t('新密码'); ?><input type="password" name="new_password" required minlength="6" autocomplete="new-password"></label>
          </div>
          <label><?php echo t('确认新密码'); ?><input type="password" name="new_password2" required minlength="6" autocomplete="new-password"></label>
          <div class="foot"><span class="hint"><?php echo t('改完密码建议重新登录一次'); ?></span><button class="btn-primary" type="submit"><?php echo t('更新密码'); ?></button></div>
        </form>
      </div>

      <div class="card pad" style="margin-top:16px">
        <div class="section-head"><h2><?php echo t('登录保护'); ?></h2><span class="hint"><?php echo t('自己决定失败几次锁定多久'); ?></span></div>
        <form method="post" action="<?php echo e(site_url('/profile?tab=security')); ?>" id="protectForm">
          <?php echo Security::csrfField(); ?>
          <input type="hidden" name="act" value="login_protect">
          <label><?php echo t('保护强度'); ?>
            <select name="protect_mode" id="protectMode">
              <option value="default" <?php echo $protectMode === 'default' ? 'selected' : ''; ?>><?php echo t('跟随站点默认（推荐）'); ?></option>
              <option value="loose" <?php echo $protectMode === 'loose' ? 'selected' : ''; ?>><?php echo t('宽松：10 次失败锁 30 分钟'); ?></option>
              <option value="normal" <?php echo $protectMode === 'normal' ? 'selected' : ''; ?>><?php echo t('标准：5 次失败锁 15 分钟'); ?></option>
              <option value="strict" <?php echo $protectMode === 'strict' ? 'selected' : ''; ?>><?php echo t('严格：3 次失败锁 60 分钟'); ?></option>
              <option value="paranoid" <?php echo $protectMode === 'paranoid' ? 'selected' : ''; ?>><?php echo t('偏执：2 次失败锁 3 小时'); ?></option>
              <option value="custom" <?php echo $protectMode === 'custom' ? 'selected' : ''; ?>><?php echo t('自定义次数与时长'); ?></option>
            </select>
          </label>
          <div class="form-row" id="protectCustom" style="<?php echo $protectMode === 'custom' ? '' : 'display:none'; ?>">
            <label><?php echo t('允许失败次数（1-50）'); ?><input type="number" name="login_max_attempts" min="1" max="50" value="<?php echo $pmax > 0 ? $pmax : 5; ?>"></label>
            <label><?php echo t('锁定分钟数（1-1440）'); ?><input type="number" name="login_lock_minutes" min="1" max="1440" value="<?php echo $plock > 0 ? $plock : 15; ?>"></label>
          </div>
          <div class="hint"><?php echo t('当前：%s。失败次数按「同一 IP + 同一账号」统计，锁定期间即使密码正确也会拒绝登录。', array($pmax > 0 ? t('%d 次失败锁 %d 分钟', array($pmax, $plock)) : t('跟随站点默认'))); ?></div>
          <div class="foot"><span class="hint"><?php echo t('提醒：设置得太严，自己输错也会被锁；忘了可让站长在后台重置。'); ?></span><button class="btn-primary" type="submit"><?php echo t('保存登录保护'); ?></button></div>
        </form>
      </div>

    <?php else: ?>
      <div class="card pad">
        <div class="section-head"><h2><?php echo t('第三方账号'); ?></h2></div>
        <p class="pmuted"><?php echo t('绑定后可以直接用第三方账号一键登录；解绑不影响本站密码登录。'); ?></p>
        <?php
        // 只列「已启用」或「已绑定」的平台；既没启用也没绑定的直接不显示
        $shown = 0;
        foreach (OAuth::$providers as $p):
          $bound = null;
          foreach ($bindings as $b) {
              if ($b['provider'] === $p) {
                  $bound = $b;
              }
          }
          if (!$bound && !OAuth::enabled($p)) {
              continue;
          }
          $shown++;
          ?>
          <div class="pbind">
            <div>
              <strong><?php echo e(OAuth::label($p)); ?></strong>
              <?php if ($bound): ?><span class="pill green" style="margin-left:8px"><?php echo t('已绑定'); ?> · <?php echo e($bound['nickname']); ?></span><?php endif; ?>
              <?php if ($bound && !OAuth::enabled($p)): ?><div class="hint"><?php echo t('该平台已在后台关闭，仅保留解绑'); ?></div><?php endif; ?>
            </div>
            <div>
              <?php if ($bound): ?>
                <form method="post" action="<?php echo e(site_url('/profile?tab=accounts')); ?>" style="display:inline">
                  <?php echo Security::csrfField(); ?>
                  <input type="hidden" name="act" value="unbind">
                  <input type="hidden" name="provider" value="<?php echo e($p); ?>">
                  <button class="btn ghost" type="submit" data-confirm="<?php echo t('解绑后将不能用该账号登录，确定？'); ?>"><?php echo t('解除绑定'); ?></button>
                </form>
              <?php else: ?>
                <a class="btn-primary" style="padding:6px 14px;font-size:13px" href="<?php echo e(site_url('/oauth/' . $p)); ?>"><?php echo t('去绑定'); ?></a>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if ($shown === 0): ?>
          <p class="hint"><?php echo t('站长还没有开启任何第三方登录；开启后这里会显示可绑定的平台（QQ、微信、微博、Gitee、GitHub）。'); ?></p>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
(function () {
  var pm = document.getElementById('protectMode');
  var pc = document.getElementById('protectCustom');
  if (pm && pc) {
    pm.addEventListener('change', function () { pc.style.display = pm.value === 'custom' ? '' : 'none'; });
  }
  var btn = document.getElementById('pSendCode');
  if (!btn) return;
  btn.addEventListener('click', function () {
    var mail = (document.getElementById('pEmail') || {}).value || '';
    if (!mail) { alert('<?php echo t('请先填写新邮箱'); ?>'); return; }
    btn.disabled = true;
    var old = btn.textContent;
    btn.textContent = '<?php echo t('发送中…'); ?>';
    var fd = new FormData();
    fd.append('purpose', 'email');
    fd.append('email', mail);
    fd.append('_token', '<?php echo Security::csrfToken(); ?>');
    fetch('<?php echo site_url('/api/emailcode'); ?>', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        alert(res.msg || (res.ok ? '<?php echo t('验证码已发送'); ?>' : '<?php echo t('发送失败'); ?>'));
        btn.disabled = false; btn.textContent = old;
      })
      .catch(function () { alert('<?php echo t('网络错误，请稍后再试'); ?>'); btn.disabled = false; btn.textContent = old; });
  });
})();
</script>
<?php theme_include('footer'); ?>
