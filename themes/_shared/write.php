<?php
/** 前台投稿 / 编辑文章（通用模板） */
theme_include('header');
$isEdit = !empty($post['id']);
$val = function ($k, $d = '') use ($post) {
    return isset($post[$k]) && $post[$k] !== null ? $post[$k] : $d;
};
?>
<div class="write-wrap">
  <div class="section-head" style="margin-bottom:14px">
    <h2><?php echo $isEdit ? t('编辑文章') : t('写文章'); ?></h2>
    <a class="btn ghost" href="<?php echo e(site_url('/profile?tab=posts')); ?>">← <?php echo t('返回我的文章'); ?></a>
  </div>
  <?php if (!empty($audit)): ?>
    <div class="notice" style="margin-bottom:12px"><?php echo t('本站开启了投稿审核：点「发布」后先进入待审队列，管理员通过后才在前台展示，你可以随时在草稿里继续修改。'); ?></div>
  <?php endif; ?>

  <form method="post" action="<?php echo e(site_url('/write' . ($isEdit ? '?id=' . (int)$post['id'] : ''))); ?>" id="writeForm">
    <?php echo Security::csrfField(); ?>
    <div class="write-main">
      <input class="write-title" type="text" name="title" value="<?php echo e($val('title')); ?>" placeholder="<?php echo t('标题'); ?>" maxlength="200" required>

      <div class="editor-toolbar write-toolbar" id="wToolbar">
        <button type="button" data-cmd="formatBlock" data-val="h2" title="大标题">H2</button>
        <button type="button" data-cmd="formatBlock" data-val="h3" title="小标题">H3</button>
        <button type="button" data-cmd="formatBlock" data-val="p" title="正文">P</button>
        <span class="sep"></span>
        <button type="button" data-cmd="bold" title="加粗"><b>B</b></button>
        <button type="button" data-cmd="italic" title="斜体"><i>I</i></button>
        <button type="button" data-cmd="formatBlock" data-val="blockquote" title="引用">❝</button>
        <button type="button" data-cmd="insertUnorderedList" title="列表">≡</button>
        <span class="sep"></span>
        <button type="button" id="wLink" title="链接">🔗</button>
        <button type="button" id="wImage" title="插入图片">🖼</button>
        <button type="button" data-cmd="formatBlock" data-val="pre" title="代码">代码</button>
        <span class="sep"></span>
        <button type="button" id="wQuote" title="提示框">提示</button>
        <span class="w-count" id="wCount"></span>
      </div>

      <div class="editor-area write-area" id="wEditor" contenteditable="true" data-placeholder="<?php echo t('开始写正文…… 支持直接粘贴或拖入图片，选中文字可加粗、改标题。'); ?>"><?php echo $val('content'); ?></div>
      <textarea name="content" id="wContent" hidden><?php echo e($val('content')); ?></textarea>
      <input type="file" id="wFile" accept="image/*,video/*" style="display:none">
    </div>

    <aside class="write-side">
      <div class="card pad">
        <div class="section-head"><h3><?php echo t('发布'); ?></h3></div>
        <label><?php echo t('状态'); ?></label>
        <select name="status">
          <option value="publish" <?php echo $val('status', 'draft') === 'publish' ? 'selected' : ''; ?>><?php echo !empty($audit) ? t('提交审核') : t('直接发布'); ?></option>
          <option value="draft" <?php echo $val('status', 'draft') === 'draft' ? 'selected' : ''; ?>><?php echo t('存为草稿'); ?></option>
        </select>
        <div class="hint" id="wStat" style="margin-top:8px"></div>
        <button class="btn-primary" type="submit" style="width:100%;margin-top:10px"><?php echo t('保存文章'); ?></button>
      </div>

      <div class="card pad" style="margin-top:14px">
        <div class="section-head"><h3><?php echo t('分类与标签'); ?></h3></div>
        <label><?php echo t('分类'); ?></label>
        <select name="category_id">
          <option value="0"><?php echo t('未分类'); ?></option>
          <?php foreach ($cats as $c): ?>
            <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$val('category_id') === (int)$c['id'] ? 'selected' : ''; ?>><?php echo e($c['name']); ?></option>
            <?php if (!empty($c['children'])): foreach ($c['children'] as $sc): ?>
              <option value="<?php echo (int)$sc['id']; ?>" <?php echo (int)$val('category_id') === (int)$sc['id'] ? 'selected' : ''; ?>>&nbsp;&nbsp;└ <?php echo e($sc['name']); ?></option>
            <?php endforeach; endif; ?>
          <?php endforeach; ?>
        </select>
        <label style="margin-top:10px"><?php echo t('标签（英文逗号分隔）'); ?></label>
        <input type="text" name="tags" value="<?php echo e(implode(',', $tagNames)); ?>" placeholder="PHP, 博客, 建站">
      </div>

      <div class="card pad" style="margin-top:14px">
        <div class="section-head"><h3><?php echo t('摘要与封面'); ?></h3></div>
        <label><?php echo t('摘要（不填自动截取正文）'); ?></label>
        <textarea name="summary" style="min-height:70px" maxlength="500"><?php echo e($val('summary')); ?></textarea>
        <label style="margin-top:10px"><?php echo t('封面图地址'); ?></label>
        <input type="text" name="cover" id="wCover" value="<?php echo e($val('cover')); ?>" placeholder="https://…">
        <button class="btn" type="button" id="wCoverBtn" style="margin-top:8px;width:100%"><?php echo t('上传封面'); ?></button>
      </div>

      <div class="card pad" style="margin-top:14px">
        <div class="section-head"><h3><?php echo t('链接别名'); ?></h3></div>
        <input type="text" name="slug" value="<?php echo e($val('slug')); ?>" placeholder="my-first-post">
        <div class="hint"><?php echo t('留空自动按标题生成；只能英文、数字与短横线。'); ?></div>
      </div>
    </aside>
  </form>
</div>

<script>
(function () {
  var form = document.getElementById('writeForm');
  var ed = document.getElementById('wEditor');
  var hidden = document.getElementById('wContent');
  var file = document.getElementById('wFile');
  var uploadUrl = '<?php echo site_url('/api/upload'); ?>';
  var token = '<?php echo Security::csrfToken(); ?>';
  var postId = <?php echo $isEdit ? (int)$post['id'] : 0; ?>;
  var coverMode = false;

  function sync() { hidden.value = ed.innerHTML; }
  function count() {
    var text = (ed.innerText || '').replace(/\s+/g, '');
    var n = text.length;
    var min = Math.max(1, Math.round(n / 400));
    var box = document.getElementById('wCount');
    if (box) box.textContent = n + ' 字 · 约 ' + min + ' 分钟';
  }
  ed.addEventListener('input', count);
  count();

  var tb = document.getElementById('wToolbar');
  tb.addEventListener('click', function (e) {
    var b = e.target.closest('button');
    if (!b) return;
    if (b.id === 'wLink') {
      var url = prompt('<?php echo t('请输入链接地址'); ?>', 'https://');
      if (url) document.execCommand('createLink', false, url);
    } else if (b.id === 'wImage') {
      coverMode = false; file.accept = 'image/*'; file.click();
    } else if (b.id === 'wQuote') {
      document.execCommand('insertHTML', false, '<blockquote>提示：在这里写一句提醒。</blockquote><p><br></p>');
    } else if (b.dataset.cmd) {
      document.execCommand(b.dataset.cmd, false, b.dataset.val || null);
    }
    ed.focus();
    sync();
  });

  document.getElementById('wCoverBtn').addEventListener('click', function () {
    coverMode = true; file.accept = 'image/*'; file.click();
  });

  file.addEventListener('change', function () {
    var f = file.files && file.files[0];
    if (!f) return;
    var fd = new FormData();
    fd.append('file', f);
    fd.append('_token', token);
    fd.append('post_id', postId);
    var hint = document.getElementById('wStat');
    if (hint) hint.textContent = '<?php echo t('上传中…'); ?>';
    fetch(uploadUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (hint) hint.textContent = res.msg || '';
        if (!res.ok) { alert(res.msg || '<?php echo t('上传失败'); ?>'); return; }
        if (coverMode) {
          document.getElementById('wCover').value = res.url;
        } else if (/^video\//.test(f.type)) {
          document.execCommand('insertHTML', false, '<p><video src="' + res.url + '" controls playsinline preload="metadata"></video></p><p><br></p>');
        } else {
          document.execCommand('insertHTML', false, '<p><img src="' + res.url + '" alt=""></p><p><br></p>');
        }
        sync();
      })
      .catch(function () {
        if (hint) hint.textContent = '';
        alert('<?php echo t('上传失败，请稍后再试'); ?>');
      });
    file.value = '';
    coverMode = false;
    file.accept = 'image/*,video/*';
  });

  // 直接粘贴图片上传
  ed.addEventListener('paste', function (e) {
    var items = (e.clipboardData || {}).items || [];
    for (var i = 0; i < items.length; i++) {
      if (items[i].type.indexOf('image/') === 0) {
        e.preventDefault();
        var blob = items[i].getAsFile();
        var fd = new FormData();
        fd.append('file', blob, 'paste.png');
        fd.append('_token', token);
        fd.append('post_id', postId);
        fetch(uploadUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (res.ok) {
              document.execCommand('insertHTML', false, '<p><img src="' + res.url + '" alt=""></p><p><br></p>');
              sync();
            } else {
              alert(res.msg || '<?php echo t('上传失败'); ?>');
            }
          });
        return;
      }
    }
  });

  form.addEventListener('submit', function () {
    sync();
    if (!hidden.value.replace(/<[^>]+>/g, '').trim()) {
      alert('<?php echo t('正文不能为空'); ?>');
      return false;
    }
  });

  // Ctrl/Cmd + S 保存
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      form.submit();
    }
  });
})();
</script>
<?php theme_include('footer'); ?>
