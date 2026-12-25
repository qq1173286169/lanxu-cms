(function () {
  var area = document.getElementById('contentArea');
  var hidden = document.getElementById('contentHtml');
  var toolbar = document.getElementById('editorToolbar');
  if (!area || !hidden || !toolbar) return;
  var sourceMode = false;
  var source = document.getElementById('sourceArea');

  function sync() { hidden.value = area.innerHTML; }
  function exec(cmd, val) {
    area.focus();
    document.execCommand(cmd, false, val || null);
    sync();
  }
  function wrapBlock(tag) {
    area.focus();
    document.execCommand('formatBlock', false, tag);
    sync();
  }

  toolbar.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-cmd]');
    if (!btn) return;
    e.preventDefault();
    var cmd = btn.getAttribute('data-cmd');
    var val = btn.getAttribute('data-val') || '';
    if (sourceMode) return;
    switch (cmd) {
      case 'h2': wrapBlock('h2'); break;
      case 'h3': wrapBlock('h3'); break;
      case 'h4': wrapBlock('h4'); break;
      case 'align-left': exec('justifyLeft'); break;
      case 'align-center': exec('justifyCenter'); break;
      case 'align-right': exec('justifyRight'); break;
      case 'highlight': exec('hiliteColor', '#fff3a3'); break;
      case 'color':
        var c = prompt('输入颜色值，例如 #2d6cdf、red', '#2d6cdf');
        if (c) exec('foreColor', c);
        break;
      case 'media':
        var list = window.__mediaList || [];
        if (!list.length) { alert('媒体库还没有图片，先上传一张吧'); break; }
        var names = list.map(function (m, i) { return (i + 1) + '. ' + m.name; }).join('\n');
        var pick = parseInt(prompt('输入要插入的图片序号：\n' + names, '1'), 10);
        if (pick > 0 && list[pick - 1]) {
          exec('insertHTML', '<img src="' + list[pick - 1].url + '" alt="' + (list[pick - 1].name || '') + '" loading="lazy" decoding="async">');
        }
        break;
      case 'p': wrapBlock('p'); break;
      case 'quote': wrapBlock('blockquote'); break;
      case 'pre': wrapBlock('pre'); break;
      case 'bold': exec('bold'); break;
      case 'italic': exec('italic'); break;
      case 'underline': exec('underline'); break;
      case 'strike': exec('strikeThrough'); break;
      case 'ul': exec('insertUnorderedList'); break;
      case 'ol': exec('insertOrderedList'); break;
      case 'link':
        var url = prompt('请输入链接地址（含 https://）', 'https://');
        if (url) exec('createLink', url);
        break;
      case 'anchor':
        var target = prompt('输入要跳转的标题名或锚点 ID（如「安装步骤」或 install）', '');
        if (!target) break;
        var label = prompt('链接显示文字', target) || target;
        exec('insertHTML', '<a href="#' + target.replace(/^#/, '') + '">' + label + '</a>');
        break;
      case 'image':
        document.getElementById('editorImageInput').click();
        break;
      case 'hr': exec('insertHorizontalRule'); break;
      case 'table':
        exec('insertHTML', '<table><tbody><tr><td>单元格</td><td>单元格</td></tr><tr><td>单元格</td><td>单元格</td></tr></tbody></table>');
        break;
      case 'clear': exec('removeFormat'); wrapBlock('p'); break;
      case 'source':
        sourceMode = !sourceMode;
        if (sourceMode) {
          source.value = area.innerHTML;
          area.style.display = 'none';
          source.style.display = 'block';
          hidden.value = source.value;
        } else {
          area.innerHTML = source.value;
          source.style.display = 'none';
          area.style.display = 'block';
          sync();
        }
        btn.classList.toggle('on', sourceMode);
        break;
      case 'full':
        document.getElementById('editorBox').classList.toggle('fullscreen');
        break;
    }
  });

  if (source) {
    source.addEventListener('input', function () { hidden.value = source.value; });
  }
  area.addEventListener('input', sync);
  area.addEventListener('blur', sync);

  var imgInput = document.getElementById('editorImageInput');
  if (imgInput) {
    imgInput.addEventListener('change', function () {
      var f = imgInput.files && imgInput.files[0];
      if (!f) return;
      var btn = toolbar.querySelector('[data-cmd="image"]');
      if (btn) btn.textContent = '上传中…';
      window.uploadFile(f, function (res) {
        if (btn) btn.textContent = '图片';
        if (!res.ok) { alert(res.msg || '上传失败'); return; }
        area.focus();
        document.execCommand('insertHTML', false, '<p><img src="' + res.url + '" alt=""></p>');
        sync();
      });
      imgInput.value = '';
    });
  }

  // 粘贴时降级为纯文本，避免带入外部样式与脚本
  area.addEventListener('paste', function (e) {
    e.preventDefault();
    var text = (e.clipboardData || window.clipboardData).getData('text/plain');
    text = text.replace(/\r/g, '');
    var html = text.split(/\n{2,}/).map(function (p) {
      return '<p>' + p.replace(/\n/g, '<br>').replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</p>';
    }).join('');
    document.execCommand('insertHTML', false, html);
    sync();
  });

  var form = document.getElementById('postForm');
  if (form) {
    form.addEventListener('submit', function () {
      if (sourceMode && source) hidden.value = source.value;
      else sync();
    });
  }
})();


/* 草稿自动保存：每 20 秒把标题与正文存进 localStorage，误关页面可恢复 */
(function () {
  var area = document.getElementById('contentArea');
  var title = document.getElementById('postTitle');
  var hidden = document.getElementById('contentHtml');
  var state = document.getElementById('draftState');
  var pid = (new URLSearchParams(location.search)).get('id') || 'new';
  if (!area || !hidden) return;
  var key = 'moyu_draft_' + pid;
  var saved = null;
  try { saved = localStorage.getItem(key); } catch (e) { saved = null; }
  if (saved && state) {
    try {
      var obj = JSON.parse(saved);
      if (obj.html && obj.html.length > 40 && obj.html !== area.innerHTML) {
        if (confirm('检测到 ' + obj.time + ' 的未保存草稿，是否恢复？')) {
          area.innerHTML = obj.html;
          if (title && obj.title) title.value = obj.title;
          hidden.value = obj.html;
        }
      }
    } catch (e) {}
  }
  setInterval(function () {
    try {
      localStorage.setItem(key, JSON.stringify({
        title: title ? title.value : '', html: area.innerHTML, time: new Date().toLocaleString()
      }));
      if (state) state.textContent = '草稿已自动保存 ' + new Date().toLocaleTimeString();
    } catch (e) {}
  }, 20000);
  var form = area.closest('form');
  if (form) form.addEventListener('submit', function () { try { localStorage.removeItem(key); } catch (e) {} });
})();
