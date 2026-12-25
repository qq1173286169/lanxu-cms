<?php
/** 评论审核 */
/* 一键清空某类评论：只允许站长，只清「待审核」或「垃圾评论」，需二次确认 */
if (is_post() && Auth::isSuper() && post_val('clear_status') !== '') {
    $cs = post_val('clear_status');
    if (in_array($cs, array('pending', 'spam'), true)) {
        $n = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' WHERE status=?', array($cs));
        if ($n > 0) {
            DB::run('DELETE FROM ' . DB::table('comments') . ' WHERE status=?', array($cs));
            audit('清空评论', '清空「' . ($cs === 'pending' ? '待审核' : '垃圾评论') . '」共 ' . $n . ' 条', 'comment');
            flash('success', t('已清空 %d 条评论', array($n)));
        }
    }
    redirect('/admin/index.php?p=comments' . ($cs !== '' ? '&status=' . urlencode($cs) : ''));
}
if (is_post()) {
    $ids = array();
    foreach ((array)(isset($_POST['ids']) ? $_POST['ids'] : array()) as $i) {
        $ids[] = (int)$i;
    }
    $bulk = post_val('bulk');
    if ($ids && in_array($bulk, array('approved', 'pending', 'spam', 'delete'), true)) {
        foreach ($ids as $cid) {
            if ($bulk === 'delete') {
                DB::delete('comments', 'id=?', array($cid));
            } else {
                DB::update('comments', array('status' => $bulk), 'id=:w_id', array('w_id' => $cid));
            }
        }
        audit('批量审核评论', 'IDs：' . implode(',', $ids) . ' → ' . $bulk, 'comment');
        flash('success', t('操作完成，共 %d 条', array(count($ids))));
    }
    if (post_val('reply_to') !== '' && post_val('reply_content') !== '') {
        $parent = DB::one('SELECT * FROM ' . DB::table('comments') . ' WHERE id=?', array((int)post_val('reply_to')));
        if ($parent) {
            $rid = DB::insert('comments', array(
                'post_id' => (int)$parent['post_id'], 'user_id' => (int)$user['id'], 'parent_id' => (int)$parent['id'],
                'author' => $user['nickname'] ? $user['nickname'] : $user['username'],
                'email' => $user['email'], 'content' => Security::cleanHtml(post_val('reply_content'), 'comment'),
                'ip' => Security::ip(), 'ua' => 'admin', 'status' => 'approved', 'created_at' => date('Y-m-d H:i:s'),
            ));
            audit('回复评论', '回复评论 #' . $parent['id'] . '：' . mb_substr(post_val('reply_content'), 0, 80), 'comment#' . $rid);
            flash('success', t('回复已发布'));
        }
    }
    redirect('/admin/index.php?p=comments' . (get_val('status') ? '&status=' . get_val('status') : ''));
}

$status = get_val('status', 'pending');
$kw = get_val('keyword');
$page = max(1, (int)get_val('page', 1));
$per = 20;
$where = array('1=1');
$params = array();
if (in_array($status, array('pending', 'approved', 'spam'), true)) {
    $where[] = 'c.status=?';
    $params[] = $status;
}
if ($kw !== '') {
    $where[] = '(c.content LIKE ? OR c.author LIKE ? OR c.email LIKE ? OR c.ip LIKE ?)';
    for ($i = 0; $i < 4; $i++) {
        $params[] = '%' . $kw . '%';
    }
}
$w = implode(' AND ', $where);
$total = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' c WHERE ' . $w, $params);
$rows = DB::all('SELECT c.*, p.title, p.slug, p.type FROM ' . DB::table('comments') . ' c LEFT JOIN ' . DB::table('posts') . ' p ON p.id=c.post_id WHERE ' . $w . ' ORDER BY c.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $params);
$counts = array(
    'all' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments')),
    'pending' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' WHERE status=\'pending\''),
    'approved' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' WHERE status=\'approved\''),
    'spam' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' WHERE status=\'spam\''),
);
?>
<div class="card">
  <div class="card-head">
    <h2><?php echo t('评论审核'); ?></h2>
    <div class="tabs" style="margin:0;border:0;padding:0">
      <a class="<?php echo $status === 'pending' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=comments&status=pending')); ?>"><?php echo t('待审核'); ?> (<?php echo $counts['pending']; ?>)</a>
      <a class="<?php echo $status === 'approved' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=comments&status=approved')); ?>"><?php echo t('已通过'); ?> (<?php echo $counts['approved']; ?>)</a>
      <a class="<?php echo $status === 'spam' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=comments&status=spam')); ?>"><?php echo t('垃圾评论'); ?> (<?php echo $counts['spam']; ?>)</a>
      <a class="<?php echo $status === 'all' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=comments&status=all')); ?>"><?php echo t('全部'); ?> (<?php echo $counts['all']; ?>)</a>
    </div>
  </div>

  <div class="toolbar">
    <form method="get" action="<?php echo e(site_url('/admin/index.php')); ?>">
      <input type="hidden" name="p" value="comments">
      <input type="hidden" name="status" value="<?php echo e($status); ?>">
      <input type="text" name="keyword" value="<?php echo e($kw); ?>" placeholder="<?php echo t('搜索内容 / 昵称 / 邮箱 / IP'); ?>">
      <button class="btn" type="submit"><?php echo t('搜索'); ?></button>
    </form>
    <div class="hint"><?php echo t('审核策略：'); ?><?php echo e(opt('comment_moderation', 'guest') === 'all' ? t('全部评论需审核') : (opt('comment_moderation') === 'none' ? t('无需审核') : t('游客评论需审核'))); ?> · <a href="<?php echo e(admin_url('p=settings&tab=comment')); ?>"><?php echo t('修改'); ?></a></div>
  </div>

  <?php if (Auth::isSuper() && in_array($status, array('pending', 'spam'), true) && $counts[$status] > 0): ?>
  <form method="post" style="display:flex;justify-content:flex-end;margin:0 0 12px" onsubmit="return confirm('确定清空当前列表的 <?php echo (int)$counts[$status]; ?> 条评论？删除后不可恢复')">
    <?php echo Security::csrfField(); ?>
    <input type="hidden" name="clear_status" value="<?php echo e($status); ?>">
    <button class="btn small danger" type="submit"><?php echo t('一键清空'); ?><?php echo $status === 'pending' ? t('待审核') : t('垃圾评论'); ?>（<?php echo (int)$counts[$status]; ?>）</button>
  </form>
  <?php endif; ?>

  <form method="post" id="bulkForm">
    <?php echo Security::csrfField(); ?>
    <div class="toolbar">
      <select name="bulk" style="min-width:140px">
        <option value=""><?php echo t('批量操作'); ?></option>
        <option value="approved"><?php echo t('通过审核'); ?></option>
        <option value="pending"><?php echo t('转为待审'); ?></option>
        <option value="spam"><?php echo t('标记垃圾'); ?></option>
        <option value="delete"><?php echo t('删除'); ?></option>
      </select>
      <button class="btn" type="submit" data-confirm="<?php echo t('确定执行批量操作？'); ?>"><?php echo t('执行'); ?></button>
    </div>
  </form>
  <div class="table-wrap">
      <table class="data">
        <thead><tr><th style="width:30px"><input type="checkbox" onclick="document.querySelectorAll('.ck').forEach(c=>c.checked=this.checked)"></th><th><?php echo t('评论内容'); ?></th><th><?php echo t('评论者'); ?></th><th><?php echo t('所属内容'); ?></th><th><?php echo t('状态'); ?></th><th><?php echo t('时间'); ?></th><th><?php echo t('操作'); ?></th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="7" class="empty"><?php echo t('没有符合条件的评论'); ?></td></tr><?php endif; ?>
        <?php foreach ($rows as $c): ?>
          <tr>
            <td><input class="ck" form="bulkForm" type="checkbox" name="ids[]" value="<?php echo (int)$c['id']; ?>"></td>
            <td style="max-width:420px">
              <div style="font-size:13px;line-height:1.65"><?php echo e(mb_substr($c['content'], 0, 220)); ?></div>
              <details style="margin-top:6px"><summary class="muted" style="cursor:pointer"><?php echo t('查看详情 / 回复'); ?></summary>
                <div class="logdetail" style="margin:8px 0"><?php echo $c['content']; ?></div>
                <div class="hint">IP：<?php echo e($c['ip']); ?> · UA：<?php echo e($c['ua']); ?></div>
                <form method="post" style="margin-top:8px">
                  <?php echo Security::csrfField(); ?>
                  <input type="hidden" name="reply_to" value="<?php echo (int)$c['id']; ?>">
                  <textarea name="reply_content" placeholder="<?php echo t('以管理员身份回复…'); ?>" style="min-height:70px"></textarea>
                  <button class="btn small primary" style="margin-top:6px" type="submit"><?php echo t('发布回复'); ?></button>
                </form>
              </details>
            </td>
            <td><strong><?php echo e($c['author']); ?></strong><div class="muted"><?php echo e($c['email']); ?></div><div class="muted"><?php echo e($c['ip']); ?></div></td>
            <td><?php if ($c['title']): ?><a href="<?php echo e(post_url(array('slug' => $c['slug'], 'type' => $c['type']))); ?>" target="_blank"><?php echo e(mb_substr($c['title'], 0, 24)); ?></a><?php endif; ?></td>
            <td><?php echo badge_status($c['status']); ?></td>
            <td><span class="muted"><?php echo date_fmt($c['created_at'], 'm-d H:i'); ?></span></td>
            <td>
              <div class="row-actions">
                <?php if ($c['status'] !== 'approved'): ?>
                  <form method="post" style="display:inline"><?php echo Security::csrfField(); ?><input type="hidden" name="ids[]" value="<?php echo (int)$c['id']; ?>"><input type="hidden" name="bulk" value="approved"><button class="btn small" type="submit"><?php echo t('通过'); ?></button></form>
                <?php endif; ?>
                <?php if ($c['status'] !== 'spam'): ?>
                  <form method="post" style="display:inline"><?php echo Security::csrfField(); ?><input type="hidden" name="ids[]" value="<?php echo (int)$c['id']; ?>"><input type="hidden" name="bulk" value="spam"><button class="btn small" type="submit"><?php echo t('垃圾'); ?></button></form>
                <?php endif; ?>
                <form method="post" style="display:inline"><?php echo Security::csrfField(); ?><input type="hidden" name="ids[]" value="<?php echo (int)$c['id']; ?>"><input type="hidden" name="bulk" value="delete"><button class="btn small danger" type="submit" data-confirm="<?php echo t('确定删除？'); ?>"><?php echo t('删除'); ?></button></form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
  </div>
  <?php echo admin_pager($page, $total, $per, admin_url('p=comments&status=' . $status . ($kw ? '&keyword=' . urlencode($kw) : ''))); ?>
</div>
