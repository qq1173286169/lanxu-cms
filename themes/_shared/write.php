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

  <form method="post" action="<?php echo e(site_url('/write' . ($isEdit ? '?id=' . (int)$post['id'] : ''))); ?>" id="writeForm" class="write-form">
    <?php echo Security::csrfField(); ?>
    <div class="write-main">
      <textarea class="write-title" name="title" id="writeTitle" rows="1" placeholder="<?php echo t('添加标题'); ?>" maxlength="200" required><?php echo e($val('title')); ?></textarea>

      <div class="editor-toolbar write-toolbar" id="wToolbar">
        <button type="button" data-cmd="formatBlock" data-val="h2" title="大标题">H2</button>
        <button type="button" data-cmd="formatBlock" data-val="h3" title="小标题">H3</button>
        <button type="button" data-cmd="formatBlock" data-val="p" title="正文">P</button>
        <span class="sep"></span>
        <button type="button" data-cmd="bold" title="加粗"><b>B</b></button>
        <button type="button" data-cmd="italic" title="斜体"><i>I</i></button>
        <button type="button" data-cmd="formatBlock" data-val="blockquote" title="引用"><?php echo icon('quote', '', 16); ?></button>
        <button type="button" data-cmd="insertUnorderedList" title="列表">≡</button>
        <span class="sep"></span>
        <select id="wFontSize" class="w-select" title="<?php echo t('字号'); ?>">
          <option value=""><?php echo t('字号'); ?></option>
          <option value="14px">14 px</option>
          <option value="16px">16 px</option>
          <option value="18px">18 px</option>
          <option value="20px">20 px</option>
          <option value="24px">24 px</option>
          <option value="28px">28 px</option>
          <option value="32px">32 px</option>
        </select>
        <button type="button" id="wLink" title="链接">链接</button>
        <button type="button" id="wImage" title="上传图片">图片</button>
        <button type="button" id="wVideoFile" title="上传视频">视频</button>
        <button type="button" id="wUrlImage" title="插入外部图片 URL">外链图</button>
        <button type="button" id="wUrlVideo" title="插入外部视频 URL">外链视频</button>
        <select id="wCodeLang" title="代码语言" style="max-width:104px">
          <option value="php">PHP</option>
          <option value="js">JS</option>
          <option value="html">HTML</option>
          <option value="css">CSS</option>
          <option value="sql">SQL</option>
          <option value="bash">Shell</option>
          <option value="plain">纯文本</option>
        </select>
        <button type="button" id="wCode" title="插入代码块">代码</button>
        <button type="button" id="wTable" title="插入表格">表格</button>
        <span class="sep"></span>
        <button type="button" id="wQuote" title="提示框">提示</button>
        <span class="w-count" id="wCount"></span>
      </div>

      <div class="editor-area write-area" id="wEditor" contenteditable="true" data-placeholder="<?php echo t('开始写正文…… 支持直接粘贴或拖入图片，选中文字可加粗、改标题。'); ?>"><?php echo $val('content'); ?></div>
      <textarea name="content" id="wContent" hidden><?php echo e($val('content')); ?></textarea>

      <div id="wTableModal" style="display:none;position:fixed;inset:0;z-index:10020;background:rgba(15,23,42,.48);align-items:center;justify-content:center;padding:14px">
        <div style="width:min(520px,100%);background:#fff;border-radius:14px;box-shadow:0 24px 70px rgba(2,6,23,.35);overflow:hidden">
          <div style="display:flex;align-items:center;justify-content:space-between;padding:13px 16px;border-bottom:1px solid #eef2f8">
            <b style="font-size:14px">插入表格</b><button type="button" id="wTableClose" style="border:0;background:transparent;font-size:22px;color:#94a3b8;cursor:pointer">×</button>
          </div>
          <div style="padding:15px 16px">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
              <label style="font-size:12px;color:#475569;font-weight:600">行数（含表头）<input id="wTableRows" type="number" min="2" max="20" value="3" style="width:100%;height:36px;margin-top:5px;padding:0 9px;border:1px solid #dbe3ee;border-radius:8px"></label>
              <label style="font-size:12px;color:#475569;font-weight:600">列数<input id="wTableCols" type="number" min="1" max="10" value="3" style="width:100%;height:36px;margin-top:5px;padding:0 9px;border:1px solid #dbe3ee;border-radius:8px"></label>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px">
              <label style="font-size:12px;color:#475569;font-weight:600">对齐<select id="wTableAlign" style="width:100%;height:34px;margin-top:5px;padding:0 8px;border:1px solid #dbe3ee;border-radius:8px"><option value="left">左对齐</option><option value="center">居中</option><option value="right">右对齐</option></select></label>
              <label style="font-size:12px;color:#475569;font-weight:600">样式<select id="wTableStyle" style="width:100%;height:34px;margin-top:5px;padding:0 8px;border:1px solid #dbe3ee;border-radius:8px"><option value="grid">网格线</option><option value="zebra">斑马纹</option><option value="simple">极简横向</option></select></label>
            </div>
            <label style="display:flex;align-items:center;gap:7px;margin-top:12px;font-size:12.5px;color:#475569"><input id="wTableHead" type="checkbox" checked> 第一行作为表头（自动加粗）</label>
            <div style="margin-top:12px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;padding:8px;max-height:34vh;overflow:auto"><div id="wTablePreview"></div></div>
            <p style="margin:8px 0 0;font-size:11.5px;color:#94a3b8;line-height:1.6">插入后可直接点击单元格修改；手机上左右滑动查看宽表格。</p>
          </div>
          <div style="display:flex;justify-content:flex-end;gap:8px;padding:0 16px 15px"><button type="button" id="wTableCancel" style="height:34px;padding:0 14px;border:1px solid #dbe3ee;background:#fff;border-radius:8px;cursor:pointer">取消</button><button type="button" id="wTableInsert" style="height:34px;padding:0 16px;border:0;background:#2563eb;color:#fff;border-radius:8px;cursor:pointer">插入表格</button></div>
        </div>
      </div>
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
        <label class="check" style="margin-top:10px"><input type="checkbox" name="localize_remote" value="1" checked><span><?php echo t('外链图片下载到本站'); ?></span></label>
        <div class="hint"><?php echo t('默认勾选；同一源地址已经下载过会直接复用，不再重复请求远端。Chrome UA 直接访问、不带来路，失败会保留原链接。每篇最多 12 张。'); ?></div>
        <button class="btn-primary" type="submit" style="width:100%;margin-top:10px"><?php echo t('保存文章'); ?></button>
      </div>

      <div class="card pad" style="margin-top:14px">
        <div class="section-head"><h3><?php echo t('标签'); ?></h3></div>
        <label><?php echo t('标签（英文逗号分隔）'); ?></label>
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

<script src="<?php echo e(asset('/assets/js/resumable-upload.js')); ?>"></script>
<script>
(function () {
  var form = document.getElementById('writeForm');
  var ed = document.getElementById('wEditor');
  var hidden = document.getElementById('wContent');
  var file = document.getElementById('wFile');
  var uploadUrl = '<?php echo site_url('/api/upload'); ?>';
  var token = '<?php echo Security::csrfToken(); ?>';
  var postId = <?php echo $isEdit ? (int)$post['id'] : 0; ?>;
  var uploadMode = 'body';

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

  function setFontSize(px) {
    if (!/^\d{2}px$/.test(px)) return;
    ed.focus();
    document.execCommand('fontSize', false, '7');
    Array.prototype.slice.call(ed.querySelectorAll('font[size="7"]')).forEach(function (f) {
      var span = document.createElement('span');
      span.style.fontSize = px;
      while (f.firstChild) span.appendChild(f.firstChild);
      f.parentNode.replaceChild(span, f);
    });
    sync(); count();
  }
  var fontSel = document.getElementById('wFontSize');
  if (fontSel) fontSel.addEventListener('change', function () {
    if (fontSel.value) setFontSize(fontSel.value);
    fontSel.value = '';
  });

  /* 投稿编辑器表格：先预览再插入，避免 prompt 让人看不懂 */
  var wTableModal = document.getElementById('wTableModal');
  var wTableRows = document.getElementById('wTableRows');
  var wTableCols = document.getElementById('wTableCols');
  var wTableHead = document.getElementById('wTableHead');
  var wTableAlign = document.getElementById('wTableAlign');
  var wTableStyle = document.getElementById('wTableStyle');
  var wTablePreview = document.getElementById('wTablePreview');
  var wSavedRange = null;
  function wRemember() {
    var sel = window.getSelection();
    if (sel && sel.rangeCount && ed.contains(sel.anchorNode)) wSavedRange = sel.getRangeAt(0).cloneRange();
  }
  function wRestore() {
    ed.focus();
    if (wSavedRange) {
      try {
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(wSavedRange);
      } catch (e) {}
    }
  }
  function wTableNum(el, min, max, fallback) {
    var n = parseInt(el && el.value ? el.value : fallback, 10);
    if (isNaN(n)) n = fallback;
    return Math.max(min, Math.min(max, n));
  }
  function wTableHtml(rows, cols, head, align, style) {
    align = align || 'left';
    style = style || 'grid';
    var cell = 'border:1px solid #dbe3ee;padding:7px 9px;text-align:' + align;
    if (style === 'simple') cell = 'border:0;border-bottom:1px solid #dbe3ee;padding:8px 9px;text-align:' + align;
    var html = '<table class="table table-' + style + '" style="width:100%;border-collapse:collapse;font-size:13px;text-align:' + align + '">';
    var start = 0;
    if (head) {
      html += '<thead><tr>';
      for (var c = 0; c < cols; c++) html += '<th style="' + cell + ';background:#f1f5f9;font-weight:700">表头 ' + (c + 1) + '</th>';
      html += '</tr></thead>';
      start = 1;
    }
    html += '<tbody>';
    for (var r = start; r < rows; r++) {
      var zebra = style === 'zebra' && (r % 2 === 1) ? 'background:#f8fafc;' : '';
      html += '<tr' + (zebra ? ' style="' + zebra + '"' : '') + '>';
      for (var n = 0; n < cols; n++) html += '<td style="' + cell + '">&nbsp;</td>';
      html += '</tr>';
    }
    return html + '</tbody></table>';
  }
  function wTableRender() {
    if (!wTablePreview) return;
    wTablePreview.innerHTML = wTableHtml(wTableNum(wTableRows, 2, 20, 3), wTableNum(wTableCols, 1, 10, 3), !!(wTableHead && wTableHead.checked), wTableAlign ? wTableAlign.value : 'left', wTableStyle ? wTableStyle.value : 'grid');
  }
  function wTableOpen() {
    if (!wTableModal) return;
    wRemember();
    if (wTableRows) wTableRows.value = '3';
    if (wTableCols) wTableCols.value = '3';
    if (wTableHead) wTableHead.checked = true;
    if (wTableAlign) wTableAlign.value = 'left';
    if (wTableStyle) wTableStyle.value = 'grid';
    wTableRender();
    wTableModal.style.display = 'flex';
  }
  function wTableClose() {
    if (wTableModal) wTableModal.style.display = 'none';
    wRestore();
  }
  [wTableRows, wTableCols, wTableHead, wTableAlign, wTableStyle].forEach(function (el) {
    if (el) { el.addEventListener('input', wTableRender); el.addEventListener('change', wTableRender); }
  });
  if (wTableModal) {
    wTableModal.addEventListener('click', function (e) {
      if (e.target === wTableModal || e.target.id === 'wTableClose' || e.target.id === 'wTableCancel') wTableClose();
    });
  }
  var wTableInsert = document.getElementById('wTableInsert');
  if (wTableInsert) wTableInsert.addEventListener('click', function () {
    var rows = wTableNum(wTableRows, 2, 20, 3);
    var cols = wTableNum(wTableCols, 1, 10, 3);
    var html = '<p><br></p>' + wTableHtml(rows, cols, !!(wTableHead && wTableHead.checked), wTableAlign ? wTableAlign.value : 'left', wTableStyle ? wTableStyle.value : 'grid') + '<p><br></p>';
    wTableModal.style.display = 'none';
    wRestore();
    document.execCommand('insertHTML', false, html);
    sync();
    count();
  });

  function insertImageUrl() {
    var url = prompt('<?php echo t('外部图片地址（https:// 开头）'); ?>', 'https://');
    if (!url || !/^https?:\/\//i.test(url)) return;
    var alt = prompt('<?php echo t('图片说明（可选）'); ?>', '') || '';
    document.execCommand('insertHTML', false, '<figure><img src="' + url + '" alt="' + alt.replace(/"/g, '&quot;') + '" loading="lazy" decoding="async"></figure><p><br></p>');
    sync(); count();
  }
  function insertVideoUrl() {
    var url = prompt('<?php echo t('视频地址：mp4/webm 直链，或 B 站 / YouTube 等播放页'); ?>', 'https://');
    if (!url || !/^https?:\/\//i.test(url)) return;
    if (/\.(mp4|webm|ogg)(\?|$)/i.test(url)) {
      document.execCommand('insertHTML', false, '<p><video src="' + url + '" controls playsinline preload="metadata"></video></p><p><br></p>');
    } else {
      var embed = url;
      var bv = url.match(/bilibili\.com\/video\/(BV[0-9A-Za-z]+)/i);
      if (bv) embed = 'https://player.bilibili.com/player.html?bvid=' + bv[1] + '&autoplay=0';
      var yt = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([0-9A-Za-z_-]{6,})/i);
      if (yt) embed = 'https://www.youtube-nocookie.com/embed/' + yt[1];
      if (!/^https?:\/\/(player\.bilibili\.com|www\.youtube(?:-nocookie)?\.com|player\.vimeo\.com|v\.qq\.com|player\.youku\.com|www\.ixigua\.com)\//i.test(embed)) {
        alert('<?php echo t('这个视频地址不受支持，请用 mp4/webm 直链或 B 站 / YouTube / 腾讯视频 / 优酷地址'); ?>');
        return;
      }
      document.execCommand('insertHTML', false, '<figure class="video-embed"><iframe src="' + embed + '" loading="lazy" allowfullscreen sandbox="allow-scripts allow-same-origin allow-presentation" referrerpolicy="no-referrer"></iframe></figure><p><br></p>');
    }
    sync(); count();
  }

  var tb = document.getElementById('wToolbar');
  tb.addEventListener('mousedown', function (e) {
    if (e.target.closest('button')) { e.preventDefault(); wRemember(); }
  });
  tb.addEventListener('click', function (e) {
    var b = e.target.closest('button');
    if (!b) return;
    if (b.id === 'wLink') {
      var url = prompt('<?php echo t('请输入链接地址'); ?>', 'https://');
      if (url) document.execCommand('createLink', false, url);
    } else if (b.id === 'wImage') {
      uploadMode = 'body'; file.accept = 'image/*'; file.click();
    } else if (b.id === 'wVideoFile') {
      uploadMode = 'body'; file.accept = 'video/*'; file.click();
    } else if (b.id === 'wUrlImage') {
      insertImageUrl();
    } else if (b.id === 'wUrlVideo') {
      insertVideoUrl();
    } else if (b.id === 'wCode') {
      var langSel = document.getElementById('wCodeLang');
      var lang = langSel ? langSel.value : 'plain';
      document.execCommand('insertHTML', false, '<pre data-lang="' + lang + '"><code class="language-' + lang + '">在这里粘贴代码</code></pre><p><br></p>');
    } else if (b.id === 'wTable') {
      wTableOpen();
      return;
    } else if (b.id === 'wQuote') {
      document.execCommand('insertHTML', false, '<blockquote>提示：在这里写一句提醒。</blockquote><p><br></p>');
    } else if (b.dataset.cmd) {
      document.execCommand(b.dataset.cmd, false, b.dataset.val || null);
    }
    ed.focus();
    sync();
  });

  document.getElementById('wCoverBtn').addEventListener('click', function () {
    uploadMode = 'cover'; file.accept = 'image/*'; file.click();
  });

  var lanxuCfg = <?php echo json_encode(ChunkUpload::clientConfig(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
  var uploadHint = document.getElementById('wStat');

  function lanxuUpload(file, mode) {
    if (!window.LanxuUpload) {
      return Promise.resolve({ ok: false, msg: '<?php echo t('上传组件未加载，请刷新页面重试'); ?>' });
    }
    return window.LanxuUpload.upload(file, {
      singleUrl: uploadUrl,
      chunkUrl: uploadUrl + '/chunk',
      statusUrl: uploadUrl + '/status',
      finishUrl: uploadUrl + '/finish',
      abortUrl: uploadUrl + '/abort',
      token: token,
      postId: postId,
      chunkEnabled: lanxuCfg.enabled,
      chunkSize: lanxuCfg.chunk_size,
      maxBytes: lanxuCfg.max_bytes,
      onProgress: function (pct, loaded, total, text) {
        if (!uploadHint) return;
        if (pct >= 0) {
          uploadHint.textContent = '<?php echo t('上传中'); ?> ' + pct + '%' + (pct < 100 ? '<?php echo t('（断网会自动续传）'); ?>' : '');
        } else if (text) {
          uploadHint.textContent = text;
        }
      },
      onStatus: function (text) {
        if (uploadHint && text) uploadHint.textContent = text;
      }
    });
  }

  file.addEventListener('change', function () {
    var f = file.files && file.files[0];
    if (!f) return;
    var mode = uploadMode;
    file.value = '';
    uploadMode = 'body';
    file.accept = 'image/*,video/*';
    lanxuUpload(f, mode).then(function (res) {
      if (uploadHint) uploadHint.textContent = res.msg || '';
      if (!res.ok) { alert(res.msg || '<?php echo t('上传失败'); ?>'); return; }
      if (mode === 'cover') {
        document.getElementById('wCover').value = res.url;
      } else if (/^video\//.test(f.type)) {
        document.execCommand('insertHTML', false, '<p><video src="' + res.url + '" controls playsinline preload="metadata"></video></p><p><br></p>');
      } else {
        document.execCommand('insertHTML', false, '<p><img src="' + res.url + '" alt=""></p><p><br></p>');
      }
      sync();
    }).catch(function () {
      if (uploadHint) uploadHint.textContent = '';
      alert('<?php echo t('上传失败，请稍后再试'); ?>');
    });
  });

  // 直接粘贴图片上传
  ed.addEventListener('paste', function (e) {
    var items = (e.clipboardData || {}).items || [];
    for (var i = 0; i < items.length; i++) {
      if (items[i].type.indexOf('image/') === 0) {
        e.preventDefault();
        var blob = items[i].getAsFile();
        lanxuUpload(blob, 'body').then(function (res) {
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

  var title = document.getElementById('writeTitle');
  if (title) {
    var fitTitle = function () { title.style.height = 'auto'; title.style.height = Math.max(46, title.scrollHeight) + 'px'; };
    fitTitle(); title.addEventListener('input', fitTitle);
    title.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); ed.focus(); } });
  }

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
