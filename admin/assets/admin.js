(function () {
  var menuBtn = document.getElementById('menuBtn');
  var sidebar = document.getElementById('sidebar');
  if (menuBtn && sidebar) {
    menuBtn.addEventListener('click', function () { sidebar.classList.toggle('open'); });
    document.addEventListener('click', function (e) {
      if (window.innerWidth <= 960 && sidebar.classList.contains('open') && !sidebar.contains(e.target) && e.target !== menuBtn) {
        sidebar.classList.remove('open');
      }
    });
  }

  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (!el) return;
    if (!window.confirm(el.getAttribute('data-confirm'))) {
      e.preventDefault();
      e.stopPropagation();
    }
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-clear-cache]');
    if (!btn) return;
    e.preventDefault();
    btn.disabled = true;
    fetch(window.MY_ADMIN.url + '?ajax=clear-cache', { headers: { 'X-CSRF-TOKEN': window.MY_ADMIN.token } })
      .then(function (r) { return r.json(); })
      .then(function (d) { alert(d.msg); btn.disabled = false; })
      .catch(function () { alert('请求失败'); btn.disabled = false; });
  });

  // 标题 -> 别名自动生成
  var titleInput = document.getElementById('postTitle');
  var slugInput = document.getElementById('postSlug');
  if (titleInput && slugInput) {
    titleInput.addEventListener('blur', function () {
      if (slugInput.value.trim() !== '') return;
      var v = titleInput.value.trim().toLowerCase().replace(/\s+/g, '-').replace(/[^a-z0-9\-\u4e00-\u9fa5]/g, '');
      slugInput.value = v.slice(0, 80);
    });
  }

  // 字数统计
  var counter = document.getElementById('charCount');
  var contentField = document.getElementById('contentArea') || document.getElementById('contentHtml');
  if (counter && contentField) {
    var count = function () {
      var text = (contentField.innerText || contentField.value || '').replace(/\s/g, '');
      counter.textContent = text.length + ' 字';
    };
    contentField.addEventListener('input', count);
    count();
  }

  // 上传（封面 / 编辑器 / 附件）：大文件自动走分片断点续传
  window.uploadFile = function (file, cb, onProgress) {
    // 内容编辑页上传时把当前文章 ID 一起带上，否则附件会以 post_id=0 入库，
    // 保存后「本文章附件」永远是 0，附件库也只显示“未关联”。
    var postInput = document.querySelector('input[name="post_id"]');
    var postId = postInput ? (parseInt(postInput.value, 10) || 0) : 0;
    var cfg = (window.MY_ADMIN && window.MY_ADMIN.chunk) || {};
    if (!window.LanxuUpload) {
      cb({ ok: false, msg: '上传组件未加载，请刷新页面重试' });
      return;
    }
    var url = window.MY_ADMIN.url;
    var token = window.MY_ADMIN.token;
    var task = window.LanxuUpload.upload(file, {
      singleUrl: url + '?ajax=upload',
      chunkUrl: url + '?ajax=upload_chunk',
      statusUrl: url + '?ajax=upload_status',
      finishUrl: url + '?ajax=upload_finish',
      abortUrl: url + '?ajax=upload_abort',
      token: token,
      postId: postId,
      chunkEnabled: cfg.enabled,
      chunkSize: cfg.chunk_size,
      maxBytes: cfg.max_bytes,
      onProgress: onProgress || null,
      onStatus: function (text) {
        if (onProgress) onProgress(-1, 0, 0, text);
      }
    });
    task.then(function (res) {
      // 新文章还没有 ID：先记下附件 ID，保存文章时由服务端补上关联
      if (res && res.ok && postId === 0 && res.id) {
        var pending = document.getElementById('pendingAtts');
        if (pending) {
          var ids = (pending.value || '').split(',').filter(Boolean);
          if (ids.indexOf(String(res.id)) === -1) ids.push(String(res.id));
          pending.value = ids.join(',');
        }
      }
      cb(res);
    }).catch(function (err) {
      cb({ ok: false, msg: (err && err.msg) || '上传失败' });
    });
    return task;
  };

  document.querySelectorAll('[data-upload-target]').forEach(function (input) {
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file) return;
      var target = document.getElementById(input.getAttribute('data-upload-target'));
      var preview = document.getElementById(input.getAttribute('data-preview') || '');
      input.disabled = true;
      window.uploadFile(file, function (res) {
        input.disabled = false;
        if (!res.ok) { alert(res.msg || '上传失败'); return; }
        if (target) target.value = res.path;
        if (preview) { preview.src = res.url; preview.style.display = 'block'; }
      });
      input.value = '';
    });
  });

  // 设置页锚点高亮
  var hash = location.hash;
  if (hash) {
    var tab = document.querySelector('.tabs a[href="' + hash + '"]');
    if (tab) tab.classList.add('active');
  }
})();

/* 一键复制（伪静态规则等长文本） */
document.addEventListener('click', function (ev) {
  var btn = ev.target.closest ? ev.target.closest('[data-copy]') : null;
  if (!btn) return;
  var box = document.getElementById(btn.getAttribute('data-copy'));
  if (!box) return;
  var text = box.value || box.innerText;
  var done = function () {
    var old = btn.textContent;
    btn.textContent = '已复制';
    setTimeout(function () { btn.textContent = old; }, 1600);
  };
  if (navigator.clipboard) {
    navigator.clipboard.writeText(text).then(done, done);
  } else {
    box.select();
    try { document.execCommand('copy'); } catch (e) {}
    done();
  }
});

/* 一键复制任意 data-copy-text（附件临时链接等） */
document.addEventListener('click', function (ev) {
  var btn = ev.target.closest ? ev.target.closest('[data-copy-text]') : null;
  if (!btn) return;
  var text = btn.getAttribute('data-copy-text') || '';
  if (!text) return;
  var done = function () {
    var old = btn.textContent;
    btn.textContent = '已复制';
    btn.classList.add('done');
    setTimeout(function () { btn.textContent = old; btn.classList.remove('done'); }, 1600);
  };
  if (navigator.clipboard) {
    navigator.clipboard.writeText(text).then(done, done);
  } else {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', 'readonly');
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    done();
  }
});
