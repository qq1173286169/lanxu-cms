<?php
/** 用户管理 */
if (!Auth::isSuper()) {
    echo '<div class="card"><div class="toast error">' . t('只有超级管理员可以管理用户。') . '</div></div>';
    return;
}

echo '<div class="notice" style="margin-bottom:14px">' . t('身份从低到高：订阅者 → 投稿者 → 作者 → 伙伴 → 网站编辑 → 网站团队 → 网站长。站长拥有全部权限；团队可管订单/友链/广告；编辑只管内容与评论；作者、投稿者在前台投稿；订阅者只能评论。') . '</div>';

if (is_post()) {
    $uid = (int)post_val('id');
    $act = post_val('act');
    if ($act === 'create') {
        $res = Auth::register(post_val('username'), post_val('email'), post_val('password'), true);
        if ($res[0]) {
            $__role = array_key_exists(post_val('role'), Roles::all()) ? post_val('role') : 'subscriber';
            DB::update('users', array('role' => $__role), 'id=:w_id', array('w_id' => $res[1]));
            audit('新增用户', '用户名：' . post_val('username') . '；角色：' . post_val('role'), 'user#' . $res[1]);
            flash('success', t('用户已创建'));
        } else {
            flash('error', $res[1]);
        }
    } elseif ($act === 'update' && $uid) {
        $target = DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE id=?', array($uid));
        if ($target) {
            $role = array_key_exists(post_val('role'), Roles::all()) ? post_val('role') : 'subscriber';
            if ((int)$target['id'] === (int)$user['id'] && $role !== 'admin') {
                flash('error', t('不能降低自己的权限'));
            } else {
                $data = array('role' => $role, 'status' => post_val('status') !== '' ? 1 : 0, 'nickname' => mb_substr(post_val('nickname'), 0, 60), 'email' => post_val('email'));
                if (post_val('newpass') !== '') {
                    $data['password'] = Security::hash(post_val('newpass'));
                }
                DB::update('users', $data, 'id=:w_id', array('w_id' => $uid));
                audit('修改用户', '用户：' . $target['username'] . '；角色：' . $role . '；状态：' . $data['status'] . (isset($data['password']) ? '；已重置密码' : ''), 'user#' . $uid);
                flash('success', t('用户已更新'));
            }
        }
    } elseif ($act === 'delete' && $uid) {
        if ($uid === (int)$user['id']) {
            flash('error', t('不能删除当前登录账号'));
        } else {
            $target = DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE id=?', array($uid));
            DB::delete('users', 'id=?', array($uid));
            DB::delete('oauth_users', 'user_id=?', array($uid));
            audit('删除用户', '用户：' . ($target ? $target['username'] : $uid), 'user#' . $uid);
            flash('success', t('用户已删除'));
        }
    }
    redirect('/admin/index.php?p=users');
}

$editId = (int)get_val('edit');
$editing = $editId ? DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE id=?', array($editId)) : null;
$roleFilter = (string)get_val('role');
if ($roleFilter !== '' && !array_key_exists($roleFilter, Roles::all())) {
    $roleFilter = '';
}
$rows = $roleFilter !== ''
    ? DB::all('SELECT * FROM ' . DB::table('users') . ' WHERE role=? ORDER BY id ASC', array($roleFilter))
    : DB::all('SELECT * FROM ' . DB::table('users') . ' ORDER BY id ASC');
$roleCounts = array('' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('users')));
foreach (Roles::all() as $__rk => $__rm) {
    $roleCounts[$__rk] = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('users') . ' WHERE role=?', array($__rk));
}
?>
<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?php echo t('用户列表'); ?></h2><span class="pill"><?php echo count($rows); ?></span></div>
    <div class="tabs" style="margin:0 0 12px;border:0;padding:0">
      <a class="<?php echo $roleFilter === '' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=users')); ?>"><?php echo t('全部'); ?> (<?php echo $roleCounts['']; ?>)</a>
      <?php foreach (Roles::all() as $__rk => $__rm): ?>
        <a class="<?php echo $roleFilter === $__rk ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=users&role=' . $__rk)); ?>"><?php echo icon($__rm['icon'], '', 15); ?> <?php echo e(t($__rm['label'])); ?> (<?php echo $roleCounts[$__rk]; ?>)</a>
      <?php endforeach; ?>
    </div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th><?php echo t('用户'); ?></th><th><?php echo t('角色'); ?></th><th><?php echo t('状态'); ?></th><th><?php echo t('最后登录'); ?></th><th><?php echo t('操作'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $u): ?>
          <tr>
            <td>
              <div style="display:flex;gap:9px;align-items:center">
                <img src="<?php echo e(avatar_url($u, 48)); ?>" alt="" style="width:32px;height:32px;border-radius:50%">
                <div><strong><?php echo e($u['nickname'] ? $u['nickname'] : $u['username']); ?></strong><div class="muted">@<?php echo e($u['username']); ?> · <?php echo e($u['email']); ?></div></div>
              </div>
            </td>
            <td><?php echo badge_status($u['role']); ?></td>
            <td><?php echo $u['status'] ? '<span class="pill green">' . t('正常') . '</span>' : '<span class="pill red">' . t('禁用') . '</span>'; ?></td>
            <td><span class="muted"><?php echo e($u['last_login_ip']); ?><br><?php echo $u['last_login_at'] ? date_fmt($u['last_login_at'], 'm-d H:i') : '—'; ?></span></td>
            <td><div class="row-actions">
              <a href="<?php echo e(admin_url('p=users&edit=' . $u['id'])); ?>"><?php echo t('编辑'); ?></a>
              <a href="<?php echo e(admin_url('p=logs&user=' . $u['id'])); ?>"><?php echo t('操作记录'); ?></a>
              <form method="post" style="display:inline"><?php echo Security::csrfField(); ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>"><button class="btn small danger" type="submit" data-confirm="<?php echo t('删除用户不可恢复，确定？'); ?>"><?php echo t('删除'); ?></button></form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2><?php echo $editing ? t('编辑用户') : t('新增用户'); ?></h2><?php if ($editing): ?><a class="btn small" href="<?php echo e(admin_url('p=users')); ?>"><?php echo t('取消'); ?></a><?php endif; ?></div>
      <form method="post">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="act" value="<?php echo $editing ? 'update' : 'create'; ?>">
        <input type="hidden" name="id" value="<?php echo $editing ? (int)$editing['id'] : 0; ?>">
        <?php if (!$editing): ?>
          <div class="field"><label class="f"><?php echo t('用户名'); ?></label><input type="text" name="username" required></div>
          <div class="field"><label class="f"><?php echo t('邮箱'); ?></label><input type="email" name="email" required></div>
          <div class="field"><label class="f"><?php echo t('初始密码'); ?></label><input type="password" name="password" required></div>
        <?php else: ?>
          <div class="field"><label class="f"><?php echo t('昵称'); ?></label><input type="text" name="nickname" value="<?php echo e($editing['nickname']); ?>"></div>
          <div class="field"><label class="f"><?php echo t('邮箱'); ?></label><input type="email" name="email" value="<?php echo e($editing['email']); ?>"></div>
          <div class="field"><label class="f"><?php echo t('重置密码（留空不改）'); ?></label><input type="password" name="newpass" placeholder="至少 6 位"></div>
        <?php endif; ?>
        <div class="field"><label class="f"><?php echo t('角色'); ?></label>
          <select name="role">
            <?php foreach (Roles::all() as $__rk => $__rm): ?>
              <option value="<?php echo e($__rk); ?>" <?php echo $editing && Roles::key($editing['role']) === $__rk ? 'selected' : ''; ?>><?php echo icon($__rm['icon'], '', 15); ?> <?php echo e(t($__rm['label'])); ?>（<?php echo e(t($__rm['desc'])); ?>）</option>
            <?php endforeach; ?>
          </select>
          <div class="hint"><?php echo t('类似 WordPress：改完身份立即生效，对方下次刷新后台/前台就会按新权限显示。'); ?></div>
        </div>
        <label class="check"><input type="checkbox" name="status" value="1" <?php echo (!$editing || $editing['status']) ? 'checked' : ''; ?>><span><?php echo t('账号正常（可登录）'); ?></span></label>
        <button class="btn primary block" type="submit"><?php echo $editing ? t('保存修改') : t('创建用户'); ?></button>
      </form>
    </div>
    <div class="card">
      <div class="card-head"><h2><?php echo t('权限说明'); ?></h2></div>
      <dl class="kv">
        <?php foreach (array_reverse(Roles::all(), true) as $__rk => $__rm): ?>
          <dt><?php echo icon($__rm['icon'], '', 15); ?> <?php echo e(t($__rm['label'])); ?></dt><dd><?php echo e(t($__rm['desc'])); ?></dd>
        <?php endforeach; ?>
      </dl>
    </div>
  </div>
</div>
