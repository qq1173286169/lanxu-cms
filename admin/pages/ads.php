<?php
/** 广告位管理 */
$positions = array(
    'home_top' => t('首页顶部横幅'), 'home_middle' => t('首页列表中间'), 'article_top' => t('文章顶部'),
    'article_bottom' => t('文章底部'), 'sidebar' => t('侧边栏'), 'footer' => t('页脚'), 'mobile_bottom' => t('移动端底部悬浮'),
);
$editId = (int)get_val('edit');
$editing = $editId ? DB::one('SELECT * FROM ' . DB::table('ads') . ' WHERE id=?', array($editId)) : null;

if (is_post()) {
    $data = array(
        'name' => mb_substr(post_val('name'), 0, 100),
        'position' => array_key_exists(post_val('position'), $positions) ? post_val('position') : 'sidebar',
        'type' => in_array(post_val('type'), array('image', 'html', 'text'), true) ? post_val('type') : 'image',
        'image' => post_val('image'),
        'link' => post_val('link'),
        'content' => isset($_POST['content']) ? (post_val('type') === 'html' ? $_POST['content'] : Security::plain($_POST['content'], 500)) : '',
        'status' => post_val('status') !== '' ? 1 : 0,
        'sort' => (int)post_val('sort'),
        'start_at' => post_val('start_at') !== '' ? date('Y-m-d H:i:s', strtotime(post_val('start_at'))) : null,
        'end_at' => post_val('end_at') !== '' ? date('Y-m-d H:i:s', strtotime(post_val('end_at'))) : null,
    );
    $aid = (int)post_val('id');
    if ($data['name'] === '') {
        flash('error', t('广告名称不能为空'));
    } else {
        if ($aid) {
            DB::update('ads', $data, 'id=:w_id', array('w_id' => $aid));
            audit('修改广告', '广告：' . $data['name'] . '；位置：' . $data['position'], 'ad#' . $aid);
            flash('success', t('广告已更新'));
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $aid = DB::insert('ads', $data);
            audit('新增广告', '广告：' . $data['name'] . '；位置：' . $data['position'], 'ad#' . $aid);
            flash('success', t('广告已创建'));
        }
        Cache::flush();
        redirect('/admin/index.php?p=ads');
    }
}

if (get_val('action') === 'delete' && isset($_GET['_token']) && hash_equals(Security::csrfToken(), $_GET['_token'])) {
    DB::delete('ads', 'id=?', array((int)get_val('id')));
    audit('删除广告', '广告 ID：' . (int)get_val('id'), 'ad#' . (int)get_val('id'));
    Cache::flush();
    flash('success', t('广告已删除'));
    redirect('/admin/index.php?p=ads');
}

$rows = DB::all('SELECT * FROM ' . DB::table('ads') . ' ORDER BY sort ASC, id DESC');
?>
<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?php echo t('广告位列表'); ?></h2><span class="pill"><?php echo count($rows); ?></span></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th><?php echo t('名称'); ?></th><th><?php echo t('位置'); ?></th><th><?php echo t('类型'); ?></th><th><?php echo t('状态'); ?></th><th><?php echo t('时间'); ?></th><th><?php echo t('操作'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $a): ?>
          <tr>
            <td><strong><?php echo e($a['name']); ?></strong>
              <?php if ($a['type'] === 'image' && $a['image']): ?><div><img src="<?php echo e(upload_url($a['image'])); ?>" alt="" style="height:34px;border-radius:6px;margin-top:6px"></div><?php endif; ?>
            </td>
            <td><span class="pill"><?php echo e(isset($positions[$a['position']]) ? $positions[$a['position']] : $a['position']); ?></span><div class="muted"><code><?php echo e($a['position']); ?></code></div></td>
            <td><?php echo e($a['type']); ?></td>
            <td><?php echo $a['status'] ? '<span class="pill green">' . t('启用') . '</span>' : '<span class="pill">' . t('停用') . '</span>'; ?></td>
            <td class="muted"><?php echo $a['start_at'] ? date_fmt($a['start_at'], 'm-d') : '—'; ?> ~ <?php echo $a['end_at'] ? date_fmt($a['end_at'], 'm-d') : '—'; ?></td>
            <td><div class="row-actions"><a href="<?php echo e(admin_url('p=ads&edit=' . $a['id'])); ?>"><?php echo t('编辑'); ?></a><a class="danger" href="<?php echo e(admin_url('p=ads&action=delete&id=' . $a['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>" data-confirm="<?php echo t('确定删除该广告？'); ?>"><?php echo t('删除'); ?></a></div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="empty"><?php echo t('暂无广告，右侧可新增'); ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="hint" style="margin-top:12px"><?php echo t('调用方式：模板中使用 ad_slot(\'位置标识\') 即可输出，例如 ad_slot(\'article_top\')。'); ?></div>
  </div>

  <div class="card">
    <div class="card-head"><h2><?php echo $editing ? t('编辑广告') : t('新增广告'); ?></h2><?php if ($editing): ?><a class="btn small" href="<?php echo e(admin_url('p=ads')); ?>"><?php echo t('取消'); ?></a><?php endif; ?></div>
    <form method="post">
      <?php echo Security::csrfField(); ?>
      <input type="hidden" name="id" value="<?php echo $editing ? (int)$editing['id'] : 0; ?>">
      <div class="field"><label class="f"><?php echo t('广告名称'); ?></label><input type="text" name="name" value="<?php echo e($editing ? $editing['name'] : ''); ?>" required></div>
      <div class="form-row">
        <div class="field"><label class="f"><?php echo t('展示位置'); ?></label>
          <select name="position">
            <?php foreach ($positions as $k => $v): ?>
              <option value="<?php echo e($k); ?>" <?php echo $editing && $editing['position'] === $k ? 'selected' : ''; ?>><?php echo e($v); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label class="f"><?php echo t('广告类型'); ?></label>
          <select name="type" id="adType">
            <option value="image" <?php echo $editing && $editing['type'] === 'image' ? 'selected' : ''; ?>><?php echo t('图片广告'); ?></option>
            <option value="text" <?php echo $editing && $editing['type'] === 'text' ? 'selected' : ''; ?>><?php echo t('文字链'); ?></option>
            <option value="html" <?php echo $editing && $editing['type'] === 'html' ? 'selected' : ''; ?>><?php echo t('自定义 HTML'); ?></option>
          </select>
        </div>
      </div>
      <div class="field"><label class="f"><?php echo t('图片'); ?></label>
        <input type="text" name="image" id="adImage" value="<?php echo e($editing ? $editing['image'] : ''); ?>" placeholder="<?php echo t('图片地址'); ?>">
        <label class="btn small" style="cursor:pointer;margin-top:8px"><?php echo t('上传图片'); ?><input type="file" accept="image/*" data-upload-target="adImage" style="display:none"></label>
      </div>
      <div class="field"><label class="f"><?php echo t('跳转链接'); ?></label><input type="url" name="link" value="<?php echo e($editing ? $editing['link'] : ''); ?>" placeholder="https://"></div>
      <div class="field"><label class="f"><?php echo t('广告内容 / HTML 代码'); ?></label><textarea name="content" style="min-height:90px"><?php echo e($editing ? $editing['content'] : ''); ?></textarea><div class="hint"><?php echo t('文字链填写文字；HTML 类型可粘贴联盟广告代码（仅管理员可编辑）。'); ?></div></div>
      <div class="form-row">
        <div class="field"><label class="f"><?php echo t('开始时间'); ?></label><input type="datetime-local" name="start_at" value="<?php echo $editing && $editing['start_at'] ? date('Y-m-d\TH:i', strtotime($editing['start_at'])) : ''; ?>"></div>
        <div class="field"><label class="f"><?php echo t('结束时间'); ?></label><input type="datetime-local" name="end_at" value="<?php echo $editing && $editing['end_at'] ? date('Y-m-d\TH:i', strtotime($editing['end_at'])) : ''; ?>"></div>
      </div>
      <div class="form-row">
        <div class="field"><label class="f"><?php echo t('排序（小的在前）'); ?></label><input type="number" name="sort" value="<?php echo $editing ? (int)$editing['sort'] : 0; ?>"></div>
        <div class="field"><label class="f"><?php echo t('状态'); ?></label><label class="check" style="margin-top:8px"><input type="checkbox" name="status" value="1" <?php echo (!$editing || $editing['status']) ? 'checked' : ''; ?>><span><?php echo t('启用'); ?></span></label></div>
      </div>
      <button class="btn primary block" type="submit"><?php echo $editing ? t('保存修改') : t('新增广告'); ?></button>
    </form>
  </div>
</div>
