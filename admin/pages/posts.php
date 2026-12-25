<?php
/** 文章 / 产品列表 */
$type = get_val('type') === 'product' ? 'product' : (get_val('type') === 'page' ? 'page' : 'post');

function delete_post_full($id)
{
    $id = (int)$id;
    $post = DB::one('SELECT * FROM ' . DB::table('posts') . ' WHERE id=?', array($id));
    if (!$post) {
        return false;
    }
    Uploader::handlePostDelete($id);
    DB::delete('comments', 'post_id=?', array($id));
    DB::delete('post_tags', 'post_id=?', array($id));
    DB::delete('posts', 'id=?', array($id));
    audit('删除内容', '《' . $post['title'] . '》类型：' . $post['type'] . '，ID：' . $id, 'post#' . $id);
    return true;
}

if (is_post()) {
    $ids = array();
    foreach ((array)(isset($_POST['ids']) ? $_POST['ids'] : array()) as $i) {
        $ids[] = (int)$i;
    }
    $bulk = post_val('bulk');
    if ($ids && $bulk !== '') {
        if ($bulk === 'delete') {
            foreach ($ids as $id) {
                delete_post_full($id);
            }
            flash('success', t('已删除 %d 项内容', array(count($ids))));
        } elseif ($bulk === 'publish' || $bulk === 'draft') {
            foreach ($ids as $id) {
                DB::update('posts', array('status' => $bulk, 'updated_at' => date('Y-m-d H:i:s')), 'id=:w_id', array('w_id' => $id));
            }
            audit('批量修改状态', 'IDs：' . implode(',', $ids) . ' → ' . $bulk, 'post');
            flash('success', t('状态已更新'));
        } elseif ($bulk === 'top' || $bulk === 'untop') {
            foreach ($ids as $id) {
                DB::run('UPDATE ' . DB::table('posts') . ' SET is_top=? WHERE id=?', array($bulk === 'top' ? 1 : 0, $id));
            }
            flash('success', t('置顶状态已更新'));
        }
    }
    redirect('/admin/index.php?p=posts&type=' . $type);
}

if (get_val('action') === 'delete') {
    if (!isset($_GET['_token']) || !hash_equals(Security::csrfToken(), $_GET['_token'])) {
        flash('error', t('安全令牌校验失败'));
    } else {
        delete_post_full((int)get_val('id'));
        flash('success', t('已删除'));
    }
    redirect('/admin/index.php?p=posts&type=' . $type);
}

$kw = get_val('keyword');
$status = get_val('status');
$cat = (int)get_val('cat');
$page = max(1, (int)get_val('page', 1));
$per = 20;
$where = array('p.type=?');
$params = array($type);
if ($kw !== '') {
    $where[] = '(p.title LIKE ? OR p.slug LIKE ?)';
    $params[] = '%' . $kw . '%';
    $params[] = '%' . $kw . '%';
}
if ($status !== '') {
    $where[] = 'p.status=?';
    $params[] = $status;
}
if ($cat > 0) {
    $where[] = 'p.category_id=?';
    $params[] = $cat;
}
$w = implode(' AND ', $where);
$total = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('posts') . ' p WHERE ' . $w, $params);
$rows = DB::all('SELECT p.*, c.name AS category_name FROM ' . DB::table('posts') . ' p LEFT JOIN ' . DB::table('categories') . ' c ON c.id=p.category_id WHERE ' . $w . ' ORDER BY p.is_top DESC, p.published_at DESC, p.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $params);
$cats = get_categories();
// 产品列表额外显示价格、库存、已售（一次分组查询，不按行查）
$sales = array();
if ($type === 'product' && $rows) {
    $ids = array();
    foreach ($rows as $r) { $ids[] = (int)$r['id']; }
    $in = implode(',', $ids);
    $rs = DB::all('SELECT post_id, SUM(qty) AS q FROM ' . DB::table('orders') . " WHERE post_id IN (" . $in . ") AND status IN ('paid','shipped','done') GROUP BY post_id");
    foreach ($rs as $x) { $sales[(int)$x['post_id']] = (int)$x['q']; }
}
$baseUrl = admin_url('p=posts&type=' . $type . ($kw ? '&keyword=' . urlencode($kw) : '') . ($status ? '&status=' . $status : '') . ($cat ? '&cat=' . $cat : ''));
$typeLabel = $type === 'product' ? t('产品') : ($type === 'page' ? t('页面') : t('文章'));
?>
<div class="card">
  <div class="card-head">
    <h2><?php echo t('内容管理'); ?> <span class="pill"><?php echo $typeLabel; ?> · <?php echo $total; ?></span></h2>
    <div style="display:flex;gap:8px">
      <a class="btn" href="<?php echo e(admin_url('p=posts&type=post')); ?>"><?php echo t('文章'); ?></a>
      <a class="btn" href="<?php echo e(admin_url('p=posts&type=product')); ?>"><?php echo t('产品'); ?></a>
      <a class="btn" href="<?php echo e(admin_url('p=posts&type=page')); ?>"><?php echo t('页面'); ?></a>
      <a class="btn primary" href="<?php echo e(admin_url('p=post-edit&type=' . $type)); ?>">+ <?php echo t('新增'); ?></a>
    </div>
  </div>

  <div class="toolbar">
    <form method="get" action="<?php echo e(site_url('/admin/index.php')); ?>">
      <input type="hidden" name="p" value="posts">
      <input type="hidden" name="type" value="<?php echo e($type); ?>">
      <input type="text" name="keyword" value="<?php echo e($kw); ?>" placeholder="<?php echo t('搜索标题 / 别名'); ?>">
      <select name="status">
        <option value=""><?php echo t('全部状态'); ?></option>
        <option value="publish" <?php echo $status === 'publish' ? 'selected' : ''; ?>><?php echo t('已发布'); ?></option>
        <option value="draft" <?php echo $status === 'draft' ? 'selected' : ''; ?>><?php echo t('草稿'); ?></option>
        <option value="private" <?php echo $status === 'private' ? 'selected' : ''; ?>><?php echo t('私密'); ?></option>
      </select>
      <select name="cat">
        <option value="0"><?php echo t('全部分类'); ?></option>
        <?php foreach ($cats as $c): ?>
          <option value="<?php echo (int)$c['id']; ?>" <?php echo $cat === (int)$c['id'] ? 'selected' : ''; ?>><?php echo e($c['name']); ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn" type="submit"><?php echo t('筛选'); ?></button>
      <?php if ($kw || $status || $cat): ?><a class="btn" href="<?php echo e(admin_url('p=posts&type=' . $type)); ?>"><?php echo t('重置'); ?></a><?php endif; ?>
    </form>
  </div>

  <form method="post" id="bulkForm">
    <?php echo Security::csrfField(); ?>
    <div class="toolbar">
      <select name="bulk" style="min-width:130px">
        <option value=""><?php echo t('批量操作'); ?></option>
        <option value="publish"><?php echo t('设为已发布'); ?></option>
        <option value="draft"><?php echo t('设为草稿'); ?></option>
        <option value="top"><?php echo t('设为置顶'); ?></option>
        <option value="untop"><?php echo t('取消置顶'); ?></option>
        <option value="delete"><?php echo t('删除（含附件按设置处理）'); ?></option>
      </select>
      <button class="btn" type="submit" data-confirm="<?php echo t('确定执行批量操作？删除不可恢复。'); ?>"><?php echo t('执行'); ?></button>
      <span class="hint"><?php echo t('勾选左侧复选框后执行批量操作'); ?></span>
    </div>

    <div class="table-wrap">
      <table class="data">
        <thead>
          <tr>
            <th style="width:32px"><input type="checkbox" onclick="document.querySelectorAll('.rowck').forEach(c=>c.checked=this.checked)"></th>
            <th><?php echo t('标题'); ?></th>
            <th><?php echo t('分类'); ?></th>
            <?php if ($type === 'product'): ?><th><?php echo t('价格 / 库存 / 已售'); ?></th><?php endif; ?>
            <th><?php echo t('状态'); ?></th>
            <th><?php echo t('浏览'); ?></th>
            <th><?php echo t('发布时间'); ?></th>
            <th style="width:150px"><?php echo t('操作'); ?></th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="<?php echo $type === 'product' ? 8 : 7; ?>" class="empty"><?php echo t('暂无内容，点击右上角新增。'); ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><input class="rowck" type="checkbox" name="ids[]" value="<?php echo (int)$r['id']; ?>"></td>
            <td>
              <div style="display:flex;gap:10px;align-items:center">
                <?php if ($r['cover']): ?><img class="thumb" src="<?php echo e(upload_url($r['cover'])); ?>" alt=""><?php endif; ?>
                <div>
                  <a class="title" href="<?php echo e(admin_url('p=post-edit&id=' . $r['id'])); ?>"><?php echo $r['is_top'] ? '<span class="pill red">' . t('置顶') . '</span> ' : ''; ?><?php echo e($r['title']); ?></a>
                  <div class="muted">/<?php echo e($r['slug']); ?> · ID <?php echo (int)$r['id']; ?><?php if ($r['seo_title'] !== ''): ?> · <span class="pill green">TDK</span><?php endif; ?></div>
                </div>
              </div>
            </td>
            <td><?php echo e($r['category_name'] ? $r['category_name'] : '—'); ?></td>
            <?php if ($type === 'product'): ?>
            <td>
              <strong>¥<?php echo number_format((float)(isset($r['price']) ? $r['price'] : 0), 2); ?></strong>
              <div class="muted" style="font-size:11.5px"><?php echo t('库存'); ?> <?php echo (int)(isset($r['stock']) ? $r['stock'] : 0); ?> · <?php echo t('已售'); ?> <?php echo isset($sales[(int)$r['id']]) ? (int)$sales[(int)$r['id']] : 0; ?></div>
            </td>
            <?php endif; ?>
            <td><?php echo badge_status($r['status']); ?></td>
            <td><?php echo int_compact($r['views']); ?></td>
            <td><span class="muted"><?php echo date_fmt($r['published_at'], 'Y-m-d H:i'); ?></span></td>
            <td>
              <div class="row-actions">
                <a href="<?php echo e($r['status'] === 'publish' ? post_url($r) : post_preview_url($r)); ?>" target="_blank"><?php echo $r['status'] === 'publish' ? t('查看') : t('预览'); ?></a>
                <a href="<?php echo e(admin_url('p=post-edit&id=' . $r['id'])); ?>"><?php echo t('编辑'); ?></a>
                <a class="danger" href="<?php echo e(admin_url('p=posts&type=' . $type . '&action=delete&id=' . $r['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>" data-confirm="<?php echo t('确定删除这篇内容？相关评论会一并删除，附件按「删除文章是否保留附件」设置处理。'); ?>"><?php echo t('删除'); ?></a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </form>
  <?php echo admin_pager($page, $total, $per, $baseUrl); ?>
</div>
