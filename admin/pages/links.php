<?php
/** 友情链接 */
if (is_post() && post_val('act') !== 'require') {
    $data = array(
        'name' => mb_substr(post_val('name'), 0, 100),
        'url' => post_val('url'),
        'logo' => post_val('logo'),
        'sort' => (int)post_val('sort'),
        'status' => post_val('status') !== '' ? 1 : 0,
    );
    if (function_exists('has_col') && has_col('links', 'backlink')) {
        $data['backlink'] = 1; // 新加的链接先放行，点「检测回链」后再按结果校正
    }
    if ($data['name'] === '' || !preg_match('#^https?://#i', $data['url'])) {
        flash('error', t('请填写名称与合法的链接地址'));
    } else {
        DB::insert('links', $data);
        audit('新增友情链接', $data['name'] . ' → ' . $data['url'], 'link');
        flash('success', t('链接已添加'));
    }
    redirect('/admin/index.php?p=links');
}
if (get_val('action') === 'delete' && isset($_GET['_token']) && hash_equals(Security::csrfToken(), $_GET['_token'])) {
    DB::delete('links', 'id=?', array((int)get_val('id')));
    audit('删除友情链接', 'ID：' . (int)get_val('id'), 'link');
    flash('success', t('已删除'));
    redirect('/admin/index.php?p=links');
}
if (get_val('action') === 'toggle' && isset($_GET['_token']) && hash_equals(Security::csrfToken(), $_GET['_token'])) {
    $id = (int)get_val('id');
    $row = DB::one('SELECT id,name,status FROM ' . DB::table('links') . ' WHERE id=?', array($id));
    if ($row) {
        $new = (int)$row['status'] === 1 ? 0 : 1;
        DB::update('links', array('status' => $new), 'id=:w_id', array('w_id' => $id));
        audit('切换友链显示', $row['name'] . ' → ' . ($new ? '显示' : '隐藏'), 'link');
        flash('success', $new ? t('已在前台显示') : t('已从前台隐藏（后台仍保留）'));
    }
    redirect(admin_url('p=links'));
}
if (get_val('action') === 'check' && isset($_GET['_token']) && hash_equals(Security::csrfToken(), $_GET['_token'])) {
    $id = (int)get_val('id');
    $list = $id > 0
        ? DB::all('SELECT * FROM ' . DB::table('links') . ' WHERE id=?', array($id))
        : DB::all('SELECT * FROM ' . DB::table('links') . ' ORDER BY id ASC LIMIT 30');
    $okCount = 0;
    $failCount = 0;
    foreach ($list as $l) {
        list($hit, $code, $msg) = link_backlink_check($l['url']);
        $data = array(
            'checked_at' => date('Y-m-d H:i:s'),
            'http_code' => (int)$code,
        );
        // 只有真正抓到页面才改「是否回链」；超时/打不开时保留上次结果，避免一次网络抖动把友链全隐藏
        if ((int)$code > 0) {
            $data['backlink'] = $hit === true ? 1 : 0;
        }
        DB::update('links', $data, 'id=:w_id', array('w_id' => (int)$l['id']));
        if ($hit === true) { $okCount++; } elseif ((int)$code === 0) { $failCount++; $msg .= '（连接失败）'; } else { $failCount++; }
        audit('友链回链检测', $l['name'] . ' → ' . $msg . '（HTTP ' . (int)$code . '）', 'link');
    }
    flash($failCount > 0 ? 'warning' : 'success', sprintf(t('回链检测完成：%d 个已回链，%d 个未检测到回链'), $okCount, $failCount));
    redirect(admin_url('p=links'));
}
if (is_post() && post_val('act') === 'require') {
    if (!Security::csrfCheck()) {
        flash('error', t('页面已过期，请刷新后重试'));
    } else {
        $on = post_val('links_require_backlink') === '1' ? '1' : '0';
        opt_set('links_require_backlink', $on);
        Cache::flush();
        audit('修改友链策略', '要求回链：' . ($on === '1' ? '开启' : '关闭'), 'link');
        flash('success', t('友链策略已保存'));
    }
    redirect(admin_url('p=links'));
}
$rows = DB::all('SELECT * FROM ' . DB::table('links') . ' ORDER BY sort ASC, id DESC');
?>
<div class="two-col">
  <div class="card">
    <div class="card-head">
      <h2><?php echo t('友情链接'); ?></h2><span class="pill"><?php echo count($rows); ?></span>
      <div style="margin-left:auto;display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn small" href="<?php echo e(admin_url('p=links&action=check&_token=' . urlencode(Security::csrfToken()))); ?>"><?php echo t('一键检测回链'); ?></a>
      </div>
    </div>
    <form method="post" class="inline-form" style="margin-bottom:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
      <?php echo Security::csrfField(); ?>
      <input type="hidden" name="act" value="require">
      <label class="check"><input type="checkbox" name="links_require_backlink" value="1" <?php echo opt_bool('links_require_backlink') ? 'checked' : ''; ?>><span><?php echo t('友链页 / 侧栏只展示已回链的友链'); ?></span></label>
      <button class="btn small" type="submit"><?php echo t('保存策略'); ?></button>
      <span class="hint"><?php echo t('开启后，未检测到本站链接的友链会从 /links 页面和侧栏隐藏（后台仍保留，可随时重新检测）；页脚友链是站长手动展示位，不受此限制。'); ?></span>
    </form>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th><?php echo t('名称'); ?></th><th><?php echo t('地址'); ?></th><th><?php echo t('回链'); ?></th><th><?php echo t('状态'); ?></th><th><?php echo t('排序'); ?></th><th><?php echo t('操作'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $l): ?>
          <tr>
            <td><strong><?php echo e($l['name']); ?></strong><?php if ($l['logo']): ?><img class="thumb" style="width:22px;height:22px;vertical-align:middle;margin-left:6px" src="<?php echo e(upload_url($l['logo'])); ?>" alt=""><?php endif; ?></td>
            <td><a href="<?php echo e($l['url']); ?>" target="_blank" rel="nofollow noopener"><?php echo e(mb_substr($l['url'], 0, 40)); ?></a></td>
            <td>
              <?php
              $bl = isset($l['backlink']) ? (int)$l['backlink'] : 0;
              if ($bl === 1) {
                  echo '<span class="pill green">' . t('已回链') . '</span>';
              } elseif (!empty($l['checked_at']) && (int)$l['http_code'] === 0) {
                  echo '<span class="pill orange">' . t('访问失败') . '</span>';
              } elseif (!empty($l['checked_at'])) {
                  echo '<span class="pill">' . t('无回链') . '</span>';
              } else {
                  echo '<span class="pill">' . t('未检测') . '</span>';
              }
              if (!empty($l['checked_at'])) {
                  $codeTxt = (int)$l['http_code'] > 0 ? 'HTTP ' . (int)$l['http_code'] : t('无法连接');
                  echo '<div class="hint" style="font-size:11px">' . e($codeTxt) . ' · ' . e(date('m-d H:i', strtotime($l['checked_at']))) . '</div>';
              }
              ?>
            </td>
            <td><?php echo $l['status'] ? '<span class="pill green">' . t('显示') . '</span>' : '<span class="pill">' . t('隐藏') . '</span>'; ?></td>
            <td><?php echo (int)$l['sort']; ?></td>
            <td style="white-space:nowrap">
              <a href="<?php echo e(admin_url('p=links&action=check&id=' . $l['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>"><?php echo t('检测'); ?></a>
              · <a href="<?php echo e(admin_url('p=links&action=toggle&id=' . $l['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>"><?php echo (int)$l['status'] === 1 ? t('隐藏') : t('显示'); ?></a>
              <a class="danger" style="margin-left:8px" href="<?php echo e(admin_url('p=links&action=delete&id=' . $l['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>" data-confirm="<?php echo t('确定删除？'); ?>"><?php echo t('删除'); ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="empty"><?php echo t('暂无友情链接'); ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <div class="card-head"><h2><?php echo t('添加链接'); ?></h2></div>
    <form method="post">
      <?php echo Security::csrfField(); ?>
      <div class="field"><label class="f"><?php echo t('站点名称'); ?></label><input type="text" name="name" required></div>
      <div class="field"><label class="f"><?php echo t('链接地址'); ?></label><input type="url" name="url" placeholder="https://" required></div>
      <div class="field"><label class="f"><?php echo t('LOGO 地址（可选）'); ?></label><input type="text" name="logo"></div>
      <div class="form-row">
        <div class="field"><label class="f"><?php echo t('排序'); ?></label><input type="number" name="sort" value="0"></div>
        <div class="field"><label class="f"><?php echo t('状态'); ?></label><label class="check" style="margin-top:8px"><input type="checkbox" name="status" value="1" checked><span><?php echo t('显示'); ?></span></label></div>
      </div>
      <button class="btn primary block" type="submit"><?php echo t('添加'); ?></button>
    </form>
  </div>
</div>
