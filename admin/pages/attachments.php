<?php
/** 附件管理 */
if (is_post()) {
    if (post_val('act') === 'save_setting') {
        opt_set('keep_attachment_on_post_delete', post_val('keep') !== '' ? '1' : '0');
        opt_set('image_webp', post_val('webp') !== '' ? '1' : '0');
        opt_set('image_quality', (string)max(40, min(100, (int)post_val('quality', 82))));
        opt_set('image_max_width', (string)max(320, (int)post_val('max_width', 1600)));
        audit('修改附件设置', '删除文章保留附件：' . (post_val('keep') !== '' ? '是' : '否') . '；WebP：' . (post_val('webp') !== '' ? '开' : '关'), 'settings');
        flash('success', t('附件设置已保存'));
        redirect('/admin/index.php?p=attachments');
    }
    if (post_val('act') === 'clean_orphan') {
        $rows = DB::all('SELECT * FROM ' . DB::table('attachments') . ' WHERE post_id=0 AND created_at < ?', array(date('Y-m-d H:i:s', time() - 86400 * (int)post_val('days', 30))));
        foreach ($rows as $r) {
            $abs = ROOT . $r['path'];
            if (is_file($abs)) {
                @unlink($abs);
            }
            DB::delete('attachments', 'id=?', array($r['id']));
        }
        audit('清理未关联附件', '共清理 ' . count($rows) . ' 个文件', 'attachment');
        flash('success', t('已清理 %d 个未关联附件', array(count($rows))));
        redirect('/admin/index.php?p=attachments');
    }
}

if (get_val('action') === 'delete' && isset($_GET['_token']) && hash_equals(Security::csrfToken(), $_GET['_token'])) {
    Uploader::delete((int)get_val('id'));
    flash('success', t('附件已删除'));
    redirect('/admin/index.php?p=attachments');
}

$filter = get_val('filter');
$page = max(1, (int)get_val('page', 1));
$per = 24;
$where = '1=1';
$params = array();
if ($filter === 'orphan') {
    $where = 'a.post_id=0';
} elseif ($filter === 'image') {
    $where = "a.ext IN ('jpg','jpeg','png','gif','webp','svg')";
}
$total = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('attachments') . ' a WHERE ' . $where);
$rows = DB::all('SELECT a.*, p.title FROM ' . DB::table('attachments') . ' a LEFT JOIN ' . DB::table('posts') . ' p ON p.id=a.post_id WHERE ' . $where . ' ORDER BY a.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
$sum = DB::one('SELECT COUNT(*) AS c, SUM(size) AS s FROM ' . DB::table('attachments'));
$orphan = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('attachments') . ' WHERE post_id=0');
?>
<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <h2><?php echo t('附件库'); ?> <span class="pill"><?php echo (int)$sum['c']; ?> <?php echo t('个'); ?> · <?php echo Uploader::humanSize((int)$sum['s']); ?></span></h2>
        <div class="tabs" style="margin:0;border:0;padding:0">
          <a class="<?php echo $filter === '' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=attachments')); ?>"><?php echo t('全部'); ?></a>
          <a class="<?php echo $filter === 'image' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=attachments&filter=image')); ?>"><?php echo t('图片'); ?></a>
          <a class="<?php echo $filter === 'orphan' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=attachments&filter=orphan')); ?>"><?php echo t('未关联 %d', array($orphan)); ?></a>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px">
        <?php foreach ($rows as $a): ?>
          <div style="border:1px solid #eef2f8;border-radius:10px;overflow:hidden;background:#fbfcfe">
            <a href="<?php echo e(upload_url($a['path'])); ?>" target="_blank" style="display:block;height:110px;background:#f1f5fb">
              <?php if (in_array($a['ext'], array('jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'), true)): ?>
                <img src="<?php echo e(upload_url($a['path'])); ?>" alt="" style="width:100%;height:100%;object-fit:cover">
              <?php else: ?>
                <div style="display:grid;place-items:center;height:100%;color:#8b97a8;font-size:12px"><?php echo e(strtoupper($a['ext'])); ?></div>
              <?php endif; ?>
            </a>
            <div style="padding:8px 10px;font-size:11.5px;line-height:1.5">
              <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="<?php echo e($a['name']); ?>"><?php echo e($a['name']); ?></div>
              <div class="muted"><?php echo Uploader::humanSize($a['size']); ?><?php if ($a['width']): ?> · <?php echo (int)$a['width']; ?>×<?php echo (int)$a['height']; ?><?php endif; ?></div>
              <div class="muted" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo $a['title'] ? e($a['title']) : '<span style="color:#c2410c">' . t('未关联') . '</span>'; ?></div>
              <div style="display:flex;justify-content:space-between;margin-top:6px">
                <button class="btn small" type="button" onclick="navigator.clipboard.writeText('<?php echo e(upload_url($a['path'])); ?>');this.textContent='已复制'"><?php echo t('复制链接'); ?></button>
                <a class="btn small danger" href="<?php echo e(admin_url('p=attachments&action=delete&id=' . $a['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>" data-confirm="<?php echo t('删除后文件不可恢复，确定？'); ?>">×</a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (!$rows): ?><div class="empty" style="grid-column:1/-1"><?php echo t('暂无附件'); ?></div><?php endif; ?>
      </div>
      <?php echo admin_pager($page, $total, $per, admin_url('p=attachments' . ($filter ? '&filter=' . $filter : ''))); ?>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2><?php echo t('删除文章时的附件策略'); ?></h2></div>
      <p class="hint" style="margin-top:0"><?php echo t('这是你特别关注的选项：删除文章时，附件是保留还是同步删除，避免附件库无限堆积。'); ?></p>
      <form method="post">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="act" value="save_setting">
        <label class="check"><input type="checkbox" name="keep" value="1" <?php echo opt_bool('keep_attachment_on_post_delete') ? 'checked' : ''; ?>><span><strong><?php echo t('保留附件（推荐）'); ?></strong><div class="hint"><?php echo t('删除文章时附件保留在附件库，转为「未关联」，可复用到其他文章。'); ?></div></span></label>
        <label class="check"><input type="checkbox" name="webp" value="1" <?php echo opt_bool('image_webp') ? 'checked' : ''; ?>><span><strong><?php echo t('自动转换为 WebP'); ?></strong><div class="hint"><?php echo t('上传 JPG/PNG 时自动转 WebP，体积平均减少 25%-60%，显著提升图片响应速度。需 GD 支持。'); ?></div></span></label>
        <div class="form-row">
          <div class="field"><label class="f"><?php echo t('图片最大宽度（px）'); ?></label><input type="number" name="max_width" value="<?php echo (int)opt('image_max_width', 1600); ?>"></div>
          <div class="field"><label class="f"><?php echo t('压缩质量（40-100）'); ?></label><input type="number" name="quality" value="<?php echo (int)opt('image_quality', 82); ?>"></div>
        </div>
        <button class="btn primary block" type="submit"><?php echo t('保存设置'); ?></button>
      </form>
    </div>

    <div class="card">
      <div class="card-head"><h2><?php echo t('清理未关联附件'); ?></h2></div>
      <p class="hint" style="margin-top:0"><?php echo t('仅删除「未关联」且超过指定天数的文件，正在使用的附件不会被删除。'); ?></p>
      <form method="post">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="act" value="clean_orphan">
        <div class="field"><label class="f"><?php echo t('保留最近多少天'); ?></label><input type="number" name="days" value="30"></div>
        <button class="btn danger block" type="submit" data-confirm="<?php echo t('将永久删除这些文件，确定继续？'); ?>"><?php echo t('立即清理'); ?></button>
      </form>
      <div class="hint" style="margin-top:10px"><?php echo t('提示：可先导出数据库备份，再执行清理。'); ?></div>
    </div>
  </div>
</div>
