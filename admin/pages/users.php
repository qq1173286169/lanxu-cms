<?php
/** 用户管理 */
if (!Auth::isSuper()) {
    echo '<div class="card"><div class="toast error">' . t('只有超级管理员可以管理用户。') . '</div></div>';
    return;
}

echo '<div class="notice" style="margin-bottom:14px">' . t('站长（超级管理员）拥有全部权限：系统设置、数据库优化、用户与客服设置、删除客服图片、查看安全审计；编辑只能管理文章、评论、附件与客服会话。') . '</div>';

if (is_post()) {
    $uid = (int)post_val('id');
    $act = post_val('act');
    if ($act === 'create') {
        $res = Auth::register(post_val('username'), post_val('email'), post_val('password'));
        if ($res[0]) {
            DB::update('users', array('role' => post_val('role') === 'admin' ? 'admin' : (post_val('role') === 'editor' ? 'editor' : 'subscriber')), 'id=:w_id', array('w_id' => $res[1]));
            audit('新增用户', '用户名：' . post_val('username') . '；角色：' . post_val('role'), 'user#' . $res[1]);
            flash('success', t('用户已创建'));
        } else {
            flash('error', $res[1]);
        }
    } elseif ($act === 'update' && $uid) {
        $target = DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE id=?', array($uid));
        if ($target) {
            $role = in_array(post_val('role'), array('admin', 'editor', 'subscriber'), true) ? post_val('role') : 'subscriber';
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
$rows = DB::all('SELECT * FROM ' . DB::table('users') . ' ORDER BY id ASC');
?>
<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?php echo t('用户列表'); ?></h2><span class="pill"><?php echo count($rows); ?></span></div>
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
            <option value="subscriber" <?php echo $editing && $editing['role'] === 'subscriber' ? 'selected' : ''; ?>><?php echo t('订阅者（仅评论）'); ?></option>
            <option value="editor" <?php echo $editing && $editing['role'] === 'editor' ? 'selected' : ''; ?>><?php echo t('编辑（可管理内容）'); ?></option>
            <option value="admin" <?php echo $editing && $editing['role'] === 'admin' ? 'selected' : ''; ?>><?php echo t('超级管理员'); ?></option>
          </select>
        </div>
        <label class="check"><input type="checkbox" name="status" value="1" <?php echo (!$editing || $editing['status']) ? 'checked' : ''; ?>><span><?php echo t('账号正常（可登录）'); ?></span></label>
        <button class="btn primary block" type="submit"><?php echo $editing ? t('保存修改') : t('创建用户'); ?></button>
      </form>
    </div>
    <div class="card">
      <div class="card-head"><h2><?php echo t('权限说明'); ?></h2></div>
      <dl class="kv">
        <dt><?php echo t('超级管理员'); ?></dt><dd><?php echo t('全部权限，含设置、用户、数据库优化'); ?></dd>
        <dt><?php echo t('编辑'); ?></dt><dd><?php echo t('文章、分类、评论、附件、广告管理'); ?></dd>
        <dt><?php echo t('订阅者'); ?></dt><dd><?php echo t('前台登录、评论、个人中心'); ?></dd>
      </dl>
    </div>
  </div>
</div>
