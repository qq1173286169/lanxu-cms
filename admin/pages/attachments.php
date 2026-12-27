<?php
/** 附件管理 */
if (is_post()) {
    if (post_val('act') === 'save_setting') {
        opt_set('keep_attachment_on_post_delete', post_val('keep') !== '' ? '1' : '0');
        opt_set('image_webp', post_val('webp') !== '' ? '1' : '0');
        opt_set('image_quality', (string)max(40, min(100, (int)post_val('quality', 82))));
        opt_set('image_max_width', (string)max(320, (int)post_val('max_width', 1600)));
        opt_set('img_keep_original', post_val('keep_original') !== '' ? '1' : '0');
        opt_set('img_optimize', post_val('optimize') !== '' ? '1' : '0');
        $exts = strtolower(preg_replace('/[^a-z0-9,]/', '', str_replace(array(' ', '，'), ',', post_val('exts'))));
        if ($exts === '') {
            $exts = 'jpg,jpeg,png,gif,webp,svg,pdf,zip,rar,7z,mp4,webm,ogv,mov,m4v,mp3,m4a,wav,ogg,doc,docx,xls,xlsx,ppt,pptx,txt,md';
        }
        opt_set('upload_exts', $exts);
        opt_set('upload_max_size', (string)max(1, min(2048, (int)post_val('max_size', 5))));
        opt_set('attachment_temp_hours', (string)max(1, min(720, (int)post_val('temp_hours', 24))));
        audit('修改附件设置', '删除文章保留附件：' . (post_val('keep') !== '' ? '是' : '否') . '；WebP：' . (post_val('webp') !== '' ? '开' : '关'), 'settings');
        flash('success', t('附件设置已保存'));
        redirect('/admin/index.php?p=attachments');
    }
    // 后台直接上传：图片、压缩包、文档、音视频都走这里（按后台「允许的后缀」校验）
    if (post_val('act') === 'upload') {
        if (!Security::csrfCheck()) {
            flash('error', t('页面已过期，请刷新后重试'));
            redirect(admin_url('p=attachments'));
        }
        if (!Auth::isAdmin()) {
            flash('error', t('当前账号没有上传权限'));
            redirect(admin_url('p=attachments'));
        }
        $files = isset($_FILES['files']) ? $_FILES['files'] : null;
        if (!$files || !isset($files['name'])) {
            flash('error', t('没有选择文件'));
            redirect(admin_url('p=attachments'));
        }
        $names = (array)$files['name'];
        $ok = 0;
        $errs = array();
        foreach ($names as $i => $nm) {
            if ($nm === '' || (int)$files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $one = array(
                'name' => $nm,
                'type' => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error' => $files['error'][$i],
                'size' => $files['size'][$i],
            );
            $res = Uploader::save($one, 0, (int)(Auth::user()['id']));
            if (!empty($res['ok'])) {
                $ok++;
            } else {
                $errs[] = $nm . '：' . (isset($res['msg']) ? $res['msg'] : t('上传失败'));
            }
        }
        audit('后台上传附件', '成功 ' . $ok . ' 个' . ($errs ? '；失败：' . implode('、', array_slice($errs, 0, 3)) : ''), 'attachment');
        if ($ok > 0) {
            flash('success', t('已上传 %d 个文件', array($ok)) . ($errs ? '；' . implode('；', array_slice($errs, 0, 3)) : ''));
        } else {
            flash('error', $errs ? implode('；', array_slice($errs, 0, 3)) : t('上传失败'));
        }
        redirect(admin_url('p=attachments'));
    }

    if (post_val('act') === 'clean_orphan') {
        $rows = DB::all('SELECT * FROM ' . DB::table('attachments') . ' WHERE post_id=0 AND created_at < ?', array(date('Y-m-d H:i:s', time() - 86400 * (int)post_val('days', 30))));
        $deleted = 0;
        $skipped = 0;
        foreach ($rows as $r) {
            // 设置项里的 LOGO、分享图、验证码背景、PWA 图标、广告图和用户头像都可能是 post_id=0，必须跳过
            if (Uploader::isUsed($r)) {
                $skipped++;
                continue;
            }
            // 统一走 Uploader::delete：当前图 + 原图 + 远端副本一起清理
            Uploader::delete((int)$r['id']);
            $deleted++;
        }
        audit('清理未关联附件', '清理 ' . $deleted . ' 个，跳过在用 ' . $skipped . ' 个', 'attachment');
        flash('success', t('已清理 %d 个未关联附件', array($deleted)) . ($skipped > 0 ? t('；跳过 %d 个仍被设置/文章/广告/头像引用的文件', array($skipped)) : ''));
        redirect('/admin/index.php?p=attachments');
    }
}


/* 压缩前后对比：原图（备份）与当前文件并排显示，附体积变化 */
if (get_val('action') === 'compare') {
    $cid = (int)get_val('id');
    $a = DB::one('SELECT * FROM ' . DB::table('attachments') . ' WHERE id=?', array($cid));
    if (!$a) {
        echo '<div class="card"><div class="toast error">' . t('附件不存在') . '</div></div>';
        return;
    }
    $curAbs = ROOT . $a['path'];
    $curSize = is_file($curAbs) ? (int)filesize($curAbs) : (int)$a['size'];
    $origSize = !empty($a['orig_size']) ? (int)$a['orig_size'] : $curSize;
    $backupUrl = Uploader::originalUrl($a);
    $diff = $origSize - $curSize;
    $pct = $origSize > 0 ? round($diff / $origSize * 100, 1) : 0;
    $isImg = in_array($a['ext'], array('jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'), true);
    ?>
    <div class="card">
      <div class="card-head">
        <h2><?php echo t('压缩前后对比'); ?> · <?php echo e($a['name']); ?></h2>
        <a class="btn" href="<?php echo e(admin_url('p=attachments')); ?>">← <?php echo t('返回附件库'); ?></a>
      </div>
      <div class="grid-cards" style="margin-bottom:14px">
        <div class="stat"><div class="bar"></div><div class="label"><?php echo t('原图体积'); ?></div><div class="num" style="font-size:20px"><?php echo Uploader::humanSize($origSize); ?></div></div>
        <div class="stat green"><div class="bar"></div><div class="label"><?php echo t('现在体积'); ?></div><div class="num" style="font-size:20px"><?php echo Uploader::humanSize($curSize); ?></div></div>
        <div class="stat <?php echo $diff > 0 ? 'orange' : ''; ?>"><div class="bar"></div><div class="label"><?php echo t('节省'); ?></div><div class="num" style="font-size:20px"><?php echo $diff > 0 ? Uploader::humanSize($diff) : '0 B'; ?></div><div class="hint"><?php echo $pct > 0 ? $pct . '%' : '—'; ?></div></div>
      </div>
      <div class="two-col" style="grid-template-columns:1fr 1fr">
        <div>
          <div class="hint" style="margin-bottom:6px"><?php echo t('原图（备份）'); ?><?php echo $backupUrl === '' ? ' · ' . t('未保留') : ''; ?></div>
          <?php if ($backupUrl !== ''): ?>
            <img src="<?php echo e($backupUrl); ?>" alt="" style="width:100%;border-radius:10px;border:1px solid #eef2f8">
          <?php else: ?>
            <div class="empty"><?php echo t('后端未保留原图（可在右侧开启「保留原图副本」后，新上传的图片才有对比）'); ?></div>
          <?php endif; ?>
        </div>
        <div>
          <div class="hint" style="margin-bottom:6px"><?php echo t('优化后（前台实际使用）'); ?></div>
          <?php if ($isImg): ?>
            <img src="<?php echo e(upload_url($a['path'])); ?>" alt="" style="width:100%;border-radius:10px;border:1px solid #eef2f8">
          <?php else: ?>
            <div class="empty"><?php echo e(strtoupper($a['ext'])); ?> · <?php echo Uploader::humanSize($curSize); ?></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="hint" style="margin-top:12px">
        <?php echo t('说明：无损压缩只剥离元数据并重新打包像素流，画面尺寸与像素不变；若开启 WebP，则当前文件是 WebP 版本。'); ?>
      </div>
    </div>
    <?php
    return;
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
    <div class="card" id="uploadCard">
      <div class="card-head">
        <h2><?php echo t('上传附件'); ?></h2>
        <span class="hint"><?php echo t('支持图片、压缩包、文档、音视频，单个不超过 %s MB', array((int)opt('upload_max_size', 5))); ?></span>
      </div>
      <form method="post" enctype="multipart/form-data" id="upForm">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="act" value="upload">
        <label id="dropZone" for="upInput" style="display:block;border:2px dashed #d7e0ee;border-radius:12px;padding:22px;text-align:center;cursor:pointer;background:#fbfcff">
          <div style="font-size:26px;line-height:1"><?php echo icon('file-text', '', 26); ?></div>
          <div style="margin-top:6px;font-weight:600"><?php echo t('点击选择文件，或把文件拖到这里'); ?></div>
          <div class="hint" style="margin-top:4px"><?php echo t('可一次选多个；压缩包 .zip/.rar/.7z 也可以'); ?></div>
          <input type="file" id="upInput" name="files[]" multiple style="display:none">
        </label>
        <div id="upList" class="hint" style="margin-top:8px"></div>
        <div style="display:flex;gap:8px;align-items:center;margin-top:10px">
          <button class="btn primary" type="submit"><?php echo t('开始上传'); ?></button>
          <span class="hint"><?php echo t('允许的后缀：'); ?><?php echo e(opt('upload_exts', 'jpg,png,zip,pdf')); ?></span>
        </div>
      </form>
    </div>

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
          <?php
          $__curUrl = !empty($a['url']) ? (string)$a['url'] : upload_url($a['path']);
          $__origUrl = Uploader::originalUrl($a);
          $__tempUrl = AttachmentLink::url((int)$a['id']);
          $__tempHours = AttachmentLink::hours();
          $__pair = strtolower((string)$a['ext']) === 'webp' && $__origUrl !== '' && !preg_match('/\.webp$/i', (string)parse_url($__origUrl, PHP_URL_PATH));
          ?>
          <div style="border:1px solid #eef2f8;border-radius:10px;overflow:hidden;background:#fbfcfe">
            <div style="display:grid;grid-template-columns:<?php echo $__pair ? '1fr 1fr' : '1fr'; ?>;gap:2px;height:110px;background:#f1f5fb">
              <a href="<?php echo e($__curUrl); ?>" target="_blank" title="<?php echo t('打开当前文件'); ?>" style="position:relative;display:block;min-width:0;background:#f1f5fb">
                <?php if (in_array($a['ext'], array('jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'), true)): ?>
                  <img src="<?php echo e($__curUrl); ?>" alt="" style="width:100%;height:100%;object-fit:contain">
                <?php else: ?>
                  <div style="display:grid;place-items:center;height:100%;color:#8b97a8;font-size:12px"><?php echo e(strtoupper($a['ext'])); ?></div>
                <?php endif; ?>
                <?php if ($__pair): ?><span style="position:absolute;left:4px;bottom:4px;padding:1px 6px;border-radius:8px;background:rgba(15,23,42,.72);color:#fff;font-size:10px">WebP</span><?php endif; ?>
              </a>
              <?php if ($__pair): ?>
                <a href="<?php echo e($__origUrl); ?>" target="_blank" title="<?php echo t('打开原图'); ?>" style="position:relative;display:block;min-width:0;background:#f1f5fb">
                  <img src="<?php echo e($__origUrl); ?>" alt="" style="width:100%;height:100%;object-fit:contain">
                  <span style="position:absolute;left:4px;bottom:4px;padding:1px 6px;border-radius:8px;background:rgba(15,23,42,.72);color:#fff;font-size:10px"><?php echo t('原图'); ?></span>
                </a>
              <?php endif; ?>
            </div>
            <div style="padding:8px 10px;font-size:11.5px;line-height:1.5">
              <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="<?php echo e($a['name']); ?>"><?php echo e($a['name']); ?></div>
              <div class="muted"><?php echo Uploader::humanSize($a['size']); ?><?php if ($a['width']): ?> · <?php echo (int)$a['width']; ?>×<?php echo (int)$a['height']; ?><?php endif; ?></div>
              <?php
              $__origSize = !empty($a['orig_size']) ? (int)$a['orig_size'] : (int)$a['size'];
              $__diff = $__origSize - (int)$a['size'];
              ?>
              <?php if ($__diff > 0): ?>
                <div style="color:#0e7d55;font-size:11px"><?php echo t('原 %s → 省 %s（%d%%）', array(Uploader::humanSize($__origSize), Uploader::humanSize($__diff), $__origSize > 0 ? round($__diff / $__origSize * 100) : 0)); ?></div>
              <?php endif; ?>
              <?php if ($__pair): ?><div class="muted" style="font-size:10.5px"><?php echo t('原图 + WebP 都已保留'); ?></div><?php endif; ?>
              <div class="muted" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo $a['title'] ? e($a['title']) : '<span style="color:#c2410c">' . t('未关联') . '</span>'; ?></div>
              <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
                <button class="btn small" type="button" onclick="navigator.clipboard.writeText('<?php echo e($__curUrl); ?>');this.textContent='已复制'"><?php echo $__pair ? t('复制 WebP') : t('复制链接'); ?></button>
                <?php if ($__pair): ?><button class="btn small" type="button" onclick="navigator.clipboard.writeText('<?php echo e($__origUrl); ?>');this.textContent='已复制'"><?php echo t('复制原图'); ?></button><?php endif; ?>
                <button class="btn small" type="button" data-copy-text="<?php echo e($__tempUrl); ?>" title="<?php echo t('有效期 %d 小时，过期后自动失效', array($__tempHours)); ?>" style="border-color:#bfdbfe;color:#1d4ed8"><?php echo t('复制临时链接'); ?></button>
                <a class="btn small" href="<?php echo e(admin_url('p=attachments&action=compare&id=' . $a['id'])); ?>"><?php echo t('对比'); ?></a>
                <a class="btn small danger" href="<?php echo e(admin_url('p=attachments&action=delete&id=' . $a['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>" title="<?php echo $__pair ? t('删除会同时删除原图和 WebP') : t('删除后文件不可恢复'); ?>" aria-label="<?php echo t('删除附件'); ?>" data-confirm="<?php echo $__pair ? t('删除会同时删除原图和 WebP，确定？') : t('删除后文件不可恢复，确定？'); ?>"><?php echo t('删除'); ?></a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (!$rows): ?><div class="empty" style="grid-column:1/-1"><?php echo t('暂无附件'); ?></div><?php endif; ?>
      </div>
      <?php echo admin_pager($page, $total, $per, admin_url('p=attachments' . ($filter ? '&filter=' . $filter : ''))); ?>
      <script>
      (function () {
        var input = document.getElementById('upInput');
        var zone = document.getElementById('dropZone');
        var list = document.getElementById('upList');
        if (!input) return;
        function show() {
          var fs = input.files || [];
          var names = [];
          for (var i = 0; i < fs.length; i++) names.push(fs[i].name);
          list.textContent = names.length ? '已选择 ' + names.length + ' 个：' + names.join('、') : '';
        }
        input.addEventListener('change', show);
        ['dragenter', 'dragover'].forEach(function (ev) {
          zone.addEventListener(ev, function (e) { e.preventDefault(); zone.style.borderColor = '#3b6cf0'; zone.style.background = '#f2f6ff'; });
        });
        ['dragleave', 'drop'].forEach(function (ev) {
          zone.addEventListener(ev, function (e) { e.preventDefault(); zone.style.borderColor = '#d7e0ee'; zone.style.background = '#fbfcff'; });
        });
        zone.addEventListener('drop', function (e) {
          if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
            input.files = e.dataTransfer.files;
            show();
          }
        });
      })();
      </script>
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
        <label class="check"><input type="checkbox" name="optimize" value="1" <?php echo opt_bool('img_optimize', true) ? 'checked' : ''; ?>><span><strong><?php echo t('无损压缩图片（推荐）'); ?></strong><div class="hint"><?php echo t('只剥元数据、重打包像素流，画面不糊；压缩过的文件会打标记，绝不会重复压第二次。'); ?></div></span></label>
        <label class="check"><input type="checkbox" name="keep_original" value="1" <?php echo opt_bool('img_keep_original', true) ? 'checked' : ''; ?>><span><strong><?php echo t('保留原图副本（可对比）'); ?></strong><div class="hint"><?php echo t('每张图额外占一份原始体积，后台可同时看到原图和当前图；删除附件时两份一起删除。开启 WebP 时即使这里不勾也会自动保留原图，供旧浏览器回退。'); ?></div></span></label>
        <label class="check"><input type="checkbox" name="webp" value="1" <?php echo opt_bool('image_webp') ? 'checked' : ''; ?>><span><strong><?php echo t('自动转换为 WebP'); ?></strong><div class="hint"><?php echo t('上传 JPG/PNG 时自动生成 WebP，并保留原图；前台用 picture 输出，新浏览器读 WebP，旧浏览器自动读 JPG/PNG。需 GD 支持。'); ?></div></span></label>
        <div class="form-row">
          <div class="field"><label class="f"><?php echo t('图片最大宽度（px）'); ?></label><input type="number" name="max_width" value="<?php echo (int)opt('image_max_width', 1600); ?>"></div>
          <div class="field"><label class="f"><?php echo t('压缩质量（40-100）'); ?></label><input type="number" name="quality" value="<?php echo (int)opt('image_quality', 82); ?>"></div>
        </div>
        <div class="field" style="margin-top:12px">
          <label class="f"><?php echo t('允许上传的后缀（英文逗号分隔）'); ?></label>
          <textarea name="exts" style="min-height:64px" placeholder="jpg,png,pdf,zip,mp4"><?php echo e(opt('upload_exts', 'jpg,jpeg,png,gif,webp,svg,pdf,zip,rar,7z,mp4,webm,ogv,mov,m4v,mp3,m4a,wav,ogg,doc,docx,xls,xlsx,ppt,pptx,txt,md')); ?></textarea>
          <div class="hint"><?php echo t('只写后缀，不要带点。留空会恢复默认列表。'); ?></div>
        </div>
        <div class="field">
          <label class="f"><?php echo t('单个文件最大体积（MB）'); ?></label>
          <input type="number" name="max_size" value="<?php echo (int)opt('upload_max_size', 5); ?>" min="1" max="2048">
        </div>
        <div class="field">
          <label class="f"><?php echo t('临时下载链接有效期（小时）'); ?></label>
          <input type="number" name="temp_hours" value="<?php echo (int)opt('attachment_temp_hours', 24); ?>" min="1" max="720">
          <div class="hint"><?php echo t('附件卡片上的「复制临时链接」会按这个时效生成签名链接，复制发给别人即可下载；过期后返回 403，需要重新生成。后台永久链接不受影响。'); ?></div>
        </div>
        <div class="hint" style="margin:6px 0 10px;line-height:1.9">
          <strong><?php echo t('永久禁止上传（后台也改不掉）：'); ?></strong><br>
          <?php echo e(implode('、', Uploader::blockedExts())); ?><br>
          <?php echo t('这些是可执行程序、安卓/iOS 安装包、脚本与镜像文件，上传会被直接拒绝，并记录到安全日志。'); ?>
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
