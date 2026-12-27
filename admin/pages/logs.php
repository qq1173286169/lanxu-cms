<?php
/** 安全审计日志 */
/* 一键清空：只允许站长，POST + CSRF，避免误点或外链 GET 删除 */
if (is_post() && Auth::isSuper()) {
    $act = post_val('clear_act');
    if ($act === 'all_logs') {
        DB::run('DELETE FROM ' . DB::table('audit_logs'));
        audit('清空审计日志', '手动清空全部审计日志', 'logs');
        flash('success', t('审计日志已全部清空'));
    } elseif ($act === 'attempts') {
        DB::run('DELETE FROM ' . DB::table('login_attempts'));
        audit('清空登录尝试', '手动清空登录失败/成功尝试记录', 'logs');
        flash('success', t('登录尝试记录已清空'));
    }
    redirect('/admin/index.php?p=logs');
}

if (get_val('action') === 'clear' && Auth::isSuper()) {
    if (isset($_GET['_token']) && hash_equals(Security::csrfToken(), $_GET['_token'])) {
        $before = get_val('before');
        if ($before !== '') {
            DB::delete('audit_logs', 'created_at < ?', array(date('Y-m-d H:i:s', strtotime($before))));
            audit('清理审计日志', '清理 ' . $before . ' 之前的日志', 'logs');
            flash('success', t('历史日志已清理'));
        }
    }
    redirect('/admin/index.php?p=logs');
}

$page = max(1, (int)get_val('page', 1));
$per = 30;
$where = array('1=1');
$params = array();
$uid = (int)get_val('user');
if ($uid) {
    $where[] = 'user_id=?';
    $params[] = $uid;
}
$action = get_val('actionf');
if ($action !== '') {
    $where[] = 'action=?';
    $params[] = $action;
}
$ip = get_val('ip');
if ($ip !== '') {
    $where[] = 'ip LIKE ?';
    $params[] = '%' . $ip . '%';
}
$kw = get_val('keyword');
if ($kw !== '') {
    $where[] = '(detail LIKE ? OR target LIKE ? OR username LIKE ?)';
    $params[] = '%' . $kw . '%';
    $params[] = '%' . $kw . '%';
    $params[] = '%' . $kw . '%';
}
$from = get_val('from');
$to = get_val('to');
if ($from !== '') {
    $where[] = 'created_at >= ?';
    $params[] = date('Y-m-d 00:00:00', strtotime($from));
}
if ($to !== '') {
    $where[] = 'created_at <= ?';
    $params[] = date('Y-m-d 23:59:59', strtotime($to));
}
$w = implode(' AND ', $where);

/* 导出 CSV（按当前筛选条件，最多 5000 条） */
if (get_val('export') === 'csv') {
    $csvRows = DB::all('SELECT created_at,username,role,action,target,detail,ip,ua FROM ' . DB::table('audit_logs')
        . ' WHERE ' . $w . ' ORDER BY id DESC LIMIT 5000', $params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="moyu-audit-' . date('Ymd-His') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, array('时间', '操作人', '角色', '操作', '对象', '详情', 'IP', 'User-Agent'));
    foreach ($csvRows as $r) {
        fputcsv($out, array($r['created_at'], $r['username'], $r['role'], $r['action'], $r['target'], $r['detail'], $r['ip'], $r['ua']));
    }
    fclose($out);
    audit('导出审计日志', '按筛选条件导出 ' . count($csvRows) . ' 条记录', 'logs');
    exit;
}
$total = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('audit_logs') . ' WHERE ' . $w, $params);
$rows = DB::all('SELECT * FROM ' . DB::table('audit_logs') . ' WHERE ' . $w . ' ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $params);
$actions = DB::all('SELECT action, COUNT(*) AS c FROM ' . DB::table('audit_logs') . ' GROUP BY action ORDER BY c DESC LIMIT 30');
$users = DB::all('SELECT id, username, nickname, last_login_ip, last_login_at, role FROM ' . DB::table('users') . ' ORDER BY id ASC');
$fails = DB::all('SELECT * FROM ' . DB::table('login_attempts') . ' WHERE success=0 ORDER BY id DESC LIMIT 15');
$base = admin_url('p=logs' . ($uid ? '&user=' . $uid : '') . ($action ? '&actionf=' . urlencode($action) : '') . ($ip ? '&ip=' . urlencode($ip) : '') . ($kw ? '&keyword=' . urlencode($kw) : '') . ($from ? '&from=' . $from : '') . ($to ? '&to=' . $to : ''));
?>
<div class="card">
  <div class="card-head">
    <h2><?php echo t('操作审计'); ?> <span class="pill"><?php echo $total; ?> <?php echo t('条'); ?></span></h2>
    <div class="hint"><?php echo t('记录每次登录的 IP、设备与后续全部操作，可按 IP 追溯某个来源做过的所有动作。'); ?></div>
  </div>

  <div class="toolbar">
    <form method="get" action="<?php echo e(site_url('/admin/index.php')); ?>">
      <input type="hidden" name="p" value="logs">
      <select name="user">
        <option value="0"><?php echo t('全部用户'); ?></option>
        <?php foreach ($users as $u): ?>
          <option value="<?php echo (int)$u['id']; ?>" <?php echo $uid === (int)$u['id'] ? 'selected' : ''; ?>><?php echo e($u['username']); ?></option>
        <?php endforeach; ?>
      </select>
      <select name="actionf">
        <option value=""><?php echo t('全部操作'); ?></option>
        <?php foreach ($actions as $a): ?>
          <option value="<?php echo e($a['action']); ?>" <?php echo $action === $a['action'] ? 'selected' : ''; ?>><?php echo e($a['action']); ?> (<?php echo (int)$a['c']; ?>)</option>
        <?php endforeach; ?>
      </select>
      <input type="text" name="ip" value="<?php echo e($ip); ?>" placeholder="<?php echo t('IP 地址'); ?>" style="min-width:120px">
      <input type="text" name="keyword" value="<?php echo e($kw); ?>" placeholder="<?php echo t('关键词 / 目标'); ?>">
      <input type="date" name="from" value="<?php echo e($from); ?>">
      <input type="date" name="to" value="<?php echo e($to); ?>">
      <button class="btn" type="submit"><?php echo t('筛选'); ?></button>
      <a class="btn" href="<?php echo e(admin_url('p=logs')); ?>"><?php echo t('重置'); ?></a>
      <a class="btn" href="<?php echo e($base . '&export=csv'); ?>"><?php echo t('导出 CSV'); ?></a>
    </form>
  </div>

  <?php if (Auth::isSuper()): ?>
  <form method="post" style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;margin:0 0 12px" >
    <?php echo Security::csrfField(); ?>
    <button class="btn small" type="submit" name="clear_act" value="attempts" onclick="return confirm('清空全部登录成功/失败尝试记录？审计日志不受影响')"><?php echo t('清空登录尝试'); ?></button>
    <button class="btn small danger" type="submit" name="clear_act" value="all_logs" onclick="return confirm('清空全部审计日志？包括所有登录与操作记录，删除后不可恢复')"><?php echo t('清空全部日志'); ?></button>
  </form>
  <?php endif; ?>

  <div class="table-wrap">
    <table class="data">
      <thead><tr><th style="width:130px"><?php echo t('时间'); ?></th><th style="width:130px"><?php echo t('操作人 / IP'); ?></th><th style="width:160px"><?php echo t('操作'); ?></th><th><?php echo t('详细内容'); ?></th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="4" class="empty"><?php echo t('没有匹配的日志'); ?></td></tr><?php endif; ?>
      <?php foreach ($rows as $l): ?>
        <tr>
          <td class="muted"><?php echo date_fmt($l['created_at'], 'Y-m-d H:i:s'); ?></td>
          <td>
            <strong><?php echo e($l['username']); ?></strong>
            <div class="muted"><code><?php echo e($l['ip'] !== '' ? $l['ip'] : '—'); ?></code>
              <?php if ($l['ip'] !== ''): ?>
                <a href="<?php echo e(admin_url('p=logs&ip=' . urlencode($l['ip']))); ?>" style="font-size:11px;margin-left:4px"><?php echo t('筛选'); ?></a>
              <?php endif; ?>
            </div>
            <?php if (!empty($l['location'])): ?><div class="muted" style="font-size:11.5px"><?php echo icon('map-pin', '', 12); ?> <?php echo e($l['location']); ?></div><?php endif; ?>
          </td>
          <td><span class="pill"><?php echo e($l['action']); ?></span><?php if ($l['target']): ?><div class="muted"><?php echo e($l['target']); ?></div><?php endif; ?></td>
          <td>
            <div class="logdetail"><?php echo e($l['detail']); ?></div>
            <details><summary class="muted" style="cursor:pointer;font-size:11.5px"><?php echo t('设备信息'); ?></summary><div class="hint"><?php echo e($l['ua']); ?></div></details>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php echo admin_pager($page, $total, $per, $base); ?>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?php echo t('最近登录失败'); ?></h2><span class="pill orange"><?php echo t('安全监控'); ?></span></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th><?php echo t('时间'); ?></th><th><?php echo t('账号'); ?></th><th><?php echo t('IP'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($fails as $f): ?>
          <tr><td class="muted"><?php echo date_fmt($f['created_at'], 'm-d H:i:s'); ?></td><td><?php echo e($f['username']); ?></td><td><code><?php echo e($f['ip']); ?></code></td></tr>
        <?php endforeach; ?>
        <?php if (!$fails): ?><tr><td colspan="3" class="empty"><?php echo t('暂无失败记录'); ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <div class="card-head"><h2><?php echo t('账号最后登录'); ?></h2></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th><?php echo t('账号'); ?></th><th><?php echo t('最后登录 IP'); ?></th><th><?php echo t('时间'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><strong><?php echo e($u['username']); ?></strong> <?php echo badge_status($u['role']); ?></td>
            <td><code><?php echo e($u['last_login_ip']); ?></code></td>
            <td class="muted"><?php echo $u['last_login_at'] ? date_fmt($u['last_login_at'], 'm-d H:i') : '—'; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="hint" style="margin-top:10px"><?php echo t('提示：点击上方筛选中的用户即可查看该账号的全部操作轨迹。'); ?></div>
  </div>
</div>
