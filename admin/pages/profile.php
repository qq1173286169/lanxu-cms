<?php
/** 个人资料 */
if (is_post()) {
    if (post_val('act') === 'profile') {
        $data = array(
            'nickname' => mb_substr(post_val('nickname'), 0, 60),
            'email' => post_val('email'),
            'bio' => mb_substr(post_val('bio'), 0, 255),
        );
        if (post_val('newpass') !== '') {
            if (!Security::verify(post_val('oldpass'), $user['password'])) {
                flash('error', t('原密码不正确'));
                redirect('/admin/index.php?p=profile');
            }
            if (mb_strlen(post_val('newpass')) < 8) {
                flash('error', t('新密码至少 8 位'));
                redirect('/admin/index.php?p=profile');
            }
            $data['password'] = Security::hash(post_val('newpass'));
        }
        if (post_val('avatar') !== '') {
            $data['avatar'] = post_val('avatar');
        }
        DB::update('users', $data, 'id=:w_id', array('w_id' => $user['id']));
        audit('修改个人资料', '昵称：' . $data['nickname'] . (isset($data['password']) ? '；修改了密码' : ''), 'user#' . $user['id']);
        flash('success', t('资料已更新'));
        redirect('/admin/index.php?p=profile');
    }
    if (post_val('act') === 'unbind') {
        DB::delete('oauth_users', 'id=? AND user_id=?', array((int)post_val('oid'), (int)$user['id']));
        audit('解绑第三方账号', 'provider：' . post_val('provider'), 'user#' . $user['id']);
        flash('success', t('已解绑'));
        redirect('/admin/index.php?p=profile');
    }
}

$bindings = DB::all('SELECT * FROM ' . DB::table('oauth_users') . ' WHERE user_id=?', array($user['id']));
$logs = DB::all('SELECT * FROM ' . DB::table('audit_logs') . ' WHERE user_id=? ORDER BY id DESC LIMIT 30', array($user['id']));
$logins = DB::all('SELECT * FROM ' . DB::table('audit_logs') . ' WHERE user_id=? AND action=\'登录成功\' ORDER BY id DESC LIMIT 8', array($user['id']));
?>
<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head"><h2><?php echo t('基本资料'); ?></h2><span class="pill"><?php echo badge_status($user['role']); ?></span></div>
      <form method="post">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="act" value="profile">
        <div style="display:flex;gap:16px;align-items:center;margin-bottom:18px">
          <img src="<?php echo e(avatar_url($user, 96)); ?>" alt="" style="width:64px;height:64px;border-radius:50%;object-fit:cover;border:1px solid #e8ecf2">
          <div style="flex:1">
            <label class="f"><?php echo t('头像地址'); ?></label>
            <input type="text" name="avatar" value="<?php echo e($user['avatar']); ?>" placeholder="<?php echo t('留空使用 Gravatar / Cravatar 头像'); ?>">
          </div>
        </div>
        <div class="form-row">
          <div class="field"><label class="f"><?php echo t('昵称'); ?></label><input type="text" name="nickname" value="<?php echo e($user['nickname']); ?>"></div>
          <div class="field"><label class="f"><?php echo t('邮箱'); ?></label><input type="email" name="email" value="<?php echo e($user['email']); ?>"></div>
        </div>
        <div class="field"><label class="f"><?php echo t('个人简介'); ?></label><textarea name="bio" style="min-height:80px"><?php echo e($user['bio']); ?></textarea></div>
        <div class="form-row">
          <div class="field"><label class="f"><?php echo t('原密码（修改密码时必填）'); ?></label><input type="password" name="oldpass" autocomplete="current-password"></div>
          <div class="field"><label class="f"><?php echo t('新密码'); ?></label><input type="password" name="newpass" autocomplete="new-password" placeholder="<?php echo t('至少 8 位'); ?>"></div>
        </div>
        <button class="btn primary" type="submit"><?php echo t('保存资料'); ?></button>
      </form>
    </div>

    <div class="card">
      <div class="card-head"><h2><?php echo t('我的操作记录'); ?></h2><a class="btn small" href="<?php echo e(admin_url('p=logs&user=' . $user['id'])); ?>"><?php echo t('查看全部'); ?></a></div>
      <div class="table-wrap">
        <table class="data">
          <thead><tr><th><?php echo t('时间'); ?></th><th><?php echo t('操作'); ?></th><th><?php echo t('详情'); ?></th><th><?php echo t('IP'); ?></th></tr></thead>
          <tbody>
          <?php foreach ($logs as $l): ?>
            <tr><td class="muted"><?php echo date_fmt($l['created_at'], 'm-d H:i'); ?></td><td><span class="pill"><?php echo e($l['action']); ?></span></td><td class="logdetail"><?php echo e(mb_substr($l['detail'], 0, 90)); ?></td><td><code><?php echo e($l['ip']); ?></code></td></tr>
          <?php endforeach; ?>
          <?php if (!$logs): ?><tr><td colspan="4" class="empty"><?php echo t('暂无记录'); ?></td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2><?php echo t('账号信息'); ?></h2></div>
      <dl class="kv">
        <dt><?php echo t('用户名'); ?></dt><dd><?php echo e($user['username']); ?></dd>
        <dt><?php echo t('角色'); ?></dt><dd><?php echo badge_status($user['role']); ?></dd>
        <dt><?php echo t('注册时间'); ?></dt><dd><?php echo date_fmt($user['created_at'], 'Y-m-d H:i'); ?></dd>
        <dt><?php echo t('最后登录 IP'); ?></dt><dd><code><?php echo e($user['last_login_ip']); ?></code></dd>
        <dt><?php echo t('登录设备'); ?></dt><dd><?php echo e(Security::ua($user['last_login_ua'])); ?></dd>
      </dl>
    </div>

    <div class="card">
      <div class="card-head"><h2><?php echo t('第三方账号绑定'); ?></h2></div>
      <?php foreach (array('qq', 'wechat', 'weibo') as $pv): ?>
        <?php
        $bound = null;
        foreach ($bindings as $b) {
            if ($b['provider'] === $pv) {
                $bound = $b;
            }
        }
        ?>
        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px dashed #f0f3f8">
          <div><strong><?php echo e(OAuth::label($pv)); ?></strong><div class="muted"><?php echo $bound ? e($bound['nickname']) : t('未绑定'); ?></div></div>
          <?php if ($bound): ?>
            <form method="post"><?php echo Security::csrfField(); ?><input type="hidden" name="act" value="unbind"><input type="hidden" name="oid" value="<?php echo (int)$bound['id']; ?>"><input type="hidden" name="provider" value="<?php echo e($pv); ?>"><button class="btn small danger" type="submit"><?php echo t('解绑'); ?></button></form>
          <?php elseif (OAuth::enabled($pv)): ?>
            <a class="btn small" href="<?php echo e(site_url('/oauth/' . $pv)); ?>"><?php echo t('去绑定'); ?></a>
          <?php else: ?>
            <span class="hint"><?php echo t('后台未启用'); ?></span>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="card">
      <div class="card-head"><h2><?php echo t('最近登录'); ?></h2></div>
      <?php foreach ($logins as $l): ?>
        <div style="padding:8px 0;border-bottom:1px dashed #f0f3f8;font-size:12.5px">
          <div><code><?php echo e($l['ip']); ?></code> · <?php echo date_fmt($l['created_at'], 'm-d H:i'); ?></div>
          <div class="muted"><?php echo e($l['ua']); ?></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$logins): ?><div class="hint"><?php echo t('暂无登录记录'); ?></div><?php endif; ?>
      <div class="hint" style="margin-top:10px"><?php echo t('如发现陌生 IP 登录，请立即修改密码并检查「安全审计」。'); ?></div>
    </div>
  </div>
</div>
