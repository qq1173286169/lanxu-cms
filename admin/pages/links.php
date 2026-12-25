<?php
/** 友情链接 */
if (is_post()) {
    $data = array(
        'name' => mb_substr(post_val('name'), 0, 100),
        'url' => post_val('url'),
        'logo' => post_val('logo'),
        'sort' => (int)post_val('sort'),
        'status' => post_val('status') !== '' ? 1 : 0,
    );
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
$rows = DB::all('SELECT * FROM ' . DB::table('links') . ' ORDER BY sort ASC, id DESC');
?>
<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?php echo t('友情链接'); ?></h2><span class="pill"><?php echo count($rows); ?></span></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th><?php echo t('名称'); ?></th><th><?php echo t('地址'); ?></th><th><?php echo t('状态'); ?></th><th><?php echo t('排序'); ?></th><th><?php echo t('操作'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $l): ?>
          <tr>
            <td><strong><?php echo e($l['name']); ?></strong><?php if ($l['logo']): ?><img class="thumb" style="width:22px;height:22px;vertical-align:middle;margin-left:6px" src="<?php echo e(upload_url($l['logo'])); ?>" alt=""><?php endif; ?></td>
            <td><a href="<?php echo e($l['url']); ?>" target="_blank" rel="nofollow noopener"><?php echo e(mb_substr($l['url'], 0, 40)); ?></a></td>
            <td><?php echo $l['status'] ? '<span class="pill green">' . t('显示') . '</span>' : '<span class="pill">' . t('隐藏') . '</span>'; ?></td>
            <td><?php echo (int)$l['sort']; ?></td>
            <td><a class="danger" href="<?php echo e(admin_url('p=links&action=delete&id=' . $l['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>" data-confirm="<?php echo t('确定删除？'); ?>"><?php echo t('删除'); ?></a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="empty"><?php echo t('暂无友情链接'); ?></td></tr><?php endif; ?>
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
