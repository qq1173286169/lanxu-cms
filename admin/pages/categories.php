<?php
/** 分类管理 */
$editId = (int)get_val('edit');
$editing = $editId ? DB::one('SELECT * FROM ' . DB::table('categories') . ' WHERE id=?', array($editId)) : null;

if (is_post()) {
    $data = array(
        'name' => mb_substr(post_val('name'), 0, 60),
        'slug' => slugify(post_val('slug') !== '' ? post_val('slug') : post_val('name'), 'cat' . time()),
        'description' => mb_substr(post_val('description'), 0, 255),
        'parent_id' => (int)post_val('parent_id'),
        'sort' => (int)post_val('sort'),
        'seo_title' => mb_substr(post_val('seo_title'), 0, 200),
        'seo_keywords' => mb_substr(post_val('seo_keywords'), 0, 255),
        'seo_description' => mb_substr(post_val('seo_description'), 0, 255),
    );
    $cid = (int)post_val('id');
    if ($data['name'] === '') {
        flash('error', t('分类名称不能为空'));
    } else {
        $data['slug'] = unique_slug($data['slug'], 'categories', $cid);
        if ($cid) {
            DB::update('categories', $data, 'id=:w_id', array('w_id' => $cid));
            audit('修改分类', '分类：' . $data['name'], 'category#' . $cid);
            flash('success', t('分类已更新'));
        } else {
            $cid = DB::insert('categories', $data);
            audit('新增分类', '分类：' . $data['name'], 'category#' . $cid);
            flash('success', t('分类已创建'));
        }
        Cache::flush();
        redirect('/admin/index.php?p=categories');
    }
}

if (get_val('action') === 'delete' && isset($_GET['_token']) && hash_equals(Security::csrfToken(), $_GET['_token'])) {
    $cid = (int)get_val('id');
    DB::run('UPDATE ' . DB::table('posts') . ' SET category_id=0 WHERE category_id=?', array($cid));
    DB::delete('categories', 'id=?', array($cid));
    // 父分类被删时，子分类自动升为顶级，避免出现找不到父级的孤儿子分类
    DB::run('UPDATE ' . DB::table('categories') . ' SET parent_id=0 WHERE parent_id=?', array($cid));
    audit('删除分类', '分类 ID：' . $cid . '，其下文章转为未分类，子分类已提升为顶级', 'category#' . $cid);
    Cache::flush();
    flash('success', t('分类已删除'));
    redirect('/admin/index.php?p=categories');
}

$cats = DB::all('SELECT c.*, (SELECT COUNT(*) FROM ' . DB::table('posts') . ' p WHERE p.category_id=c.id) AS cnt FROM ' . DB::table('categories') . ' c ORDER BY c.sort ASC, c.id ASC');
?>
<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?php echo t('分类列表'); ?></h2><span class="pill"><?php echo count($cats); ?></span></div>
    <div class="hint" style="margin:-4px 0 10px"><?php echo t('只支持两级：把「父分类」选成另一个顶级分类就变成子分类；子分类会自动出现在导航菜单的下拉里。'); ?></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th><?php echo t('名称'); ?></th><th><?php echo t('别名'); ?></th><th><?php echo t('文章'); ?></th><th><?php echo t('排序'); ?></th><th><?php echo t('操作'); ?></th></tr></thead>
        <tbody>
        <?php
        // 树形排序：父分类在前，紧跟其子分类，一眼看清层级
        $tree = array();
        foreach ($cats as $c) { if ((int)$c['parent_id'] === 0) { $tree[] = $c; foreach ($cats as $k) { if ((int)$k['parent_id'] === (int)$c['id']) { $tree[] = $k; } } } }
        foreach ($cats as $c) { $orphan = (int)$c['parent_id'] !== 0; if ($orphan) { $found = false; foreach ($tree as $x) { if ((int)$x['id'] === (int)$c['id']) { $found = true; break; } } if (!$found) { $tree[] = $c; } } }
        ?>
        <?php foreach ($tree as $c): ?>
          <tr>
            <td><?php if ($c['parent_id']): ?><span class="muted" style="margin-right:6px">└─</span><?php endif; ?><strong><?php echo e($c['name']); ?></strong><?php if ($c['parent_id']): ?><span class="pill"><?php echo t('子分类'); ?></span><?php endif; ?><div class="muted"><?php echo e($c['description']); ?></div></td>
            <td><code><?php echo e(str_replace(site_url(''), '', category_url($c))); ?></code></td>
            <td><?php echo (int)$c['cnt']; ?></td>
            <td><?php echo (int)$c['sort']; ?></td>
            <td>
              <div class="row-actions">
                <a href="<?php echo e(admin_url('p=categories&edit=' . $c['id'])); ?>"><?php echo t('编辑'); ?></a>
                <a class="danger" href="<?php echo e(admin_url('p=categories&action=delete&id=' . $c['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>" data-confirm="<?php echo t('删除后该分类下的文章会变为未分类，确定？'); ?>"><?php echo t('删除'); ?></a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$cats): ?><tr><td colspan="5" class="empty"><?php echo t('暂无分类'); ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h2><?php echo $editing ? t('编辑分类') : t('新增分类'); ?></h2><?php if ($editing): ?><a class="btn small" href="<?php echo e(admin_url('p=categories')); ?>"><?php echo t('取消编辑'); ?></a><?php endif; ?></div>
    <form method="post">
      <?php echo Security::csrfField(); ?>
      <input type="hidden" name="id" value="<?php echo $editing ? (int)$editing['id'] : 0; ?>">
      <div class="field"><label class="f"><?php echo t('分类名称'); ?></label><input type="text" name="name" value="<?php echo e($editing ? $editing['name'] : ''); ?>" required></div>
      <div class="field"><label class="f"><?php echo t('别名（URL）'); ?></label><input type="text" name="slug" value="<?php echo e($editing ? $editing['slug'] : ''); ?>" placeholder="tech"></div>
      <div class="field"><label class="f"><?php echo t('分类描述'); ?></label><textarea name="description" style="min-height:70px"><?php echo e($editing ? $editing['description'] : ''); ?></textarea></div>
      <div class="form-row">
        <div class="field"><label class="f"><?php echo t('父分类'); ?></label>
          <select name="parent_id">
            <option value="0"><?php echo t('顶级分类'); ?></option>
            <?php foreach ($cats as $c): if ((int)$c['parent_id'] !== 0) continue; if ($editing && (int)$c['id'] === (int)$editing['id']) continue; ?>
              <option value="<?php echo (int)$c['id']; ?>" <?php echo $editing && (int)$editing['parent_id'] === (int)$c['id'] ? 'selected' : ''; ?>><?php echo e($c['name']); ?></option>
            <?php endforeach; ?>
            <?php if ($editing && (int)$editing['parent_id'] !== 0): ?>
              <option value="<?php echo (int)$editing['parent_id']; ?>" selected><?php echo e(($p = category_by_id((int)$editing['parent_id'])) ? $p['name'] : t('当前父分类')); ?></option>
            <?php endif; ?>
          </select>
        </div>
        <div class="field"><label class="f"><?php echo t('排序'); ?></label><input type="number" name="sort" value="<?php echo $editing ? (int)$editing['sort'] : 0; ?>"></div>
      </div>
      <div class="field"><label class="f">SEO 标题</label><input type="text" name="seo_title" value="<?php echo e($editing ? $editing['seo_title'] : ''); ?>"></div>
      <div class="field"><label class="f">SEO 关键词</label><input type="text" name="seo_keywords" value="<?php echo e($editing ? $editing['seo_keywords'] : ''); ?>"></div>
      <div class="field"><label class="f">SEO 描述</label><textarea name="seo_description" style="min-height:70px"><?php echo e($editing ? $editing['seo_description'] : ''); ?></textarea></div>
      <button class="btn primary block" type="submit"><?php echo $editing ? t('保存修改') : t('新增分类'); ?></button>
    </form>
  </div>
</div>
