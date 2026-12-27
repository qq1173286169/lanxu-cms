/* ============================================================
   Lanxu CMS 编辑器（可视化 + HTML 源码）
   - 段落样式下拉：正文 / 大标题 / 中标题 / 小标题 / 引用 / 代码块
   - 工具栏全部中文标签，选中文字还会浮出快捷条
   - 在空行输入 / 唤出「插入区块」菜单（图片、表格、提示框、视频…）
   - 支持粘贴图片、拖拽图片直接上传
   - Ctrl+B / Ctrl+I / Ctrl+U / Ctrl+K / Ctrl+S
   - 草稿每 15 秒自动存 localStorage，不写数据库，误关可恢复
   ============================================================ */
(function () {
  var box = document.getElementById('editorBox');
  var area = document.getElementById('contentArea');
  var hidden = document.getElementById('contentHtml');
  var toolbar = document.getElementById('editorToolbar');
  var source = document.getElementById('sourceArea');
  if (!box || !area || !hidden || !toolbar) return;

  var sourceMode = false;
  var savedRange = null;

  /* ---------- 基础工具 ---------- */
  function sync() {
    // 字号功能用零宽字符定位光标，提交前清掉，正文里不留隐形字符
    if (!sourceMode) hidden.value = area.innerHTML.replace(/\u200b/g, '');
  }

  function focusArea() {
    area.focus();
    if (savedRange) {
      try {
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(savedRange);
      } catch (e) {}
    }
  }

  function rememberRange() {
    var sel = window.getSelection();
    if (sel && sel.rangeCount && area.contains(sel.anchorNode)) {
      savedRange = sel.getRangeAt(0).cloneRange();
    }
  }

  function exec(cmd, val) {
    focusArea();
    document.execCommand(cmd, false, val === undefined ? null : val);
    sync();
    refreshState();
  }

  function wrapBlock(tag) {
    focusArea();
    document.execCommand('formatBlock', false, '<' + tag + '>');
    sync();
    refreshState();
  }

  function insertHtml(html) {
    focusArea();
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount || !area.contains(sel.anchorNode)) {
      area.insertAdjacentHTML('beforeend', html);
      sync();
      refreshState();
      return;
    }
    var holder = document.createElement('div');
    holder.innerHTML = html;
    // 块级内容（代码块、表格、图片、视频、提示框）不能交给 execCommand 插入：
    // Chrome 会把块内第一行甩到段落里，导致代码块只剩后半段、图片跑出 figure。
    var blockTags = /^(P|DIV|PRE|TABLE|FIGURE|BLOCKQUOTE|H[1-6]|UL|OL|VIDEO|IFRAME|HR)$/;
    var hasBlock = Array.prototype.some.call(holder.children, function (n) {
      return blockTags.test(n.tagName || '');
    });
    if (!hasBlock) {
      var range = sel.getRangeAt(0);
      range.deleteContents();
      var frag = document.createDocumentFragment();
      while (holder.firstChild) frag.appendChild(holder.firstChild);
      var last = frag.lastChild;
      range.insertNode(frag);
      if (last) {
        var after = document.createRange();
        after.setStartAfter(last);
        after.collapse(true);
        sel.removeAllRanges();
        sel.addRange(after);
      }
      sync();
      refreshState();
      return;
    }
    var block = currentBlockNode();
    var nodes = document.createDocumentFragment();
    while (holder.firstChild) nodes.appendChild(holder.firstChild);
    if (block && block.parentNode === area) {
      var empty = !(block.textContent || '').trim() && !block.querySelector('img,video,iframe,table,pre,hr');
      if (empty) {
        block.parentNode.replaceChild(nodes, block);
      } else {
        block.parentNode.insertBefore(nodes, block.nextSibling);
      }
    } else {
      area.appendChild(nodes);
    }
    sync();
    refreshState();
  }

  function esc(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function trimHtml(html) {
    var d = document.createElement('div');
    d.innerHTML = html;
    // 去掉脚本、样式、事件属性、javascript: 链接，避免后台被注入
    Array.prototype.slice.call(d.querySelectorAll('script,style,link,meta,object,embed')).forEach(function (n) {
      n.parentNode.removeChild(n);
    });
    Array.prototype.slice.call(d.querySelectorAll('*')).forEach(function (n) {
      Array.prototype.slice.call(n.attributes).forEach(function (a) {
        var name = a.name.toLowerCase();
        var val = String(a.value || '');
        if (name.indexOf('on') === 0) { n.removeAttribute(a.name); return; }
        if ((name === 'href' || name === 'src') && /^\s*javascript:/i.test(val)) { n.removeAttribute(a.name); }
      });
    });
    return d.innerHTML;
  }

  /* ---------- 代码块弹窗：语言选择 + 手机友好 ---------- */
  var codeModal = document.getElementById('edCodeModal');
  var codeInput = document.getElementById('edCodeInput');
  var codeLang = document.getElementById('edCodeLang');
  var codePreview = document.getElementById('edCodePreview');
  var codePreviewState = document.getElementById('edCodePreviewState');
  var codeCopy = document.getElementById('edCodeCopy');
  var codePreviewTimer = null;
  var codePreviewSeq = 0;
  var codeEditing = null;

  /* 复用服务端 highlight_code_text()，保证后台预览与前台文章完全一致，不引入第二套高亮规则 */
  function codePreviewUrl() {
    var base = (window.MY_ADMIN && window.MY_ADMIN.url) ? window.MY_ADMIN.url : (window.location.pathname.replace(/\/[^\/]*$/, '/') || '/');
    return base.replace(/\?.*$/, '') + '?ajax=highlight';
  }
  function codeCsrf() {
    if (window.MY_ADMIN && window.MY_ADMIN.token) return window.MY_ADMIN.token;
    var i = document.querySelector('input[name="_token"]');
    return i ? i.value : '';
  }
  function codePreviewPlaceholder(text) {
    if (!codePreview) return;
    codePreview.innerHTML = '<code class="ed-code-ph">' + esc(text) + '</code>';
  }
  function updateCodePreview() {
    if (!codePreview || !codeInput) return;
    var raw = String(codeInput.value || '');
    if (!raw.trim()) {
      codePreviewPlaceholder('输入代码后，这里会显示与前台一致的语法高亮。');
      if (codePreviewState) codePreviewState.textContent = '输入代码后实时预览';
      return;
    }
    if (raw.length > 200000) {
      codePreviewPlaceholder('代码超过 200KB，已暂停预览；保存后前台仍会正常高亮。');
      if (codePreviewState) codePreviewState.textContent = '代码过长';
      return;
    }
    var lang = codeLang ? codeLang.value : 'plain';
    var seq = ++codePreviewSeq;
    if (codePreviewState) codePreviewState.textContent = '预览中…';
    var body = new URLSearchParams();
    body.set('code', raw);
    body.set('lang', lang);
    body.set('_token', codeCsrf());
    fetch(codePreviewUrl(), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-CSRF-Token': codeCsrf()},
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (seq !== codePreviewSeq) return;
      if (j && j.ok && typeof j.html === 'string') {
        codePreview.innerHTML = '<code>' + j.html + '</code>';
        if (codePreviewState) codePreviewState.textContent = '与前台高亮一致';
      } else {
        codePreviewPlaceholder((j && j.msg) ? j.msg : '预览失败，保存后前台仍会正常高亮。');
        if (codePreviewState) codePreviewState.textContent = '预览失败';
      }
    }).catch(function () {
      if (seq !== codePreviewSeq) return;
      codePreviewPlaceholder('网络异常，预览失败；保存后前台仍会正常高亮。');
      if (codePreviewState) codePreviewState.textContent = '预览失败';
    });
  }
  function copyCodeText(text, btn) {
    var done = function () {
      if (!btn) return;
      var old = btn.getAttribute('data-old-label') || btn.textContent;
      btn.setAttribute('data-old-label', old);
      btn.textContent = '已复制';
      btn.classList.add('done');
      setTimeout(function () { btn.textContent = old; btn.classList.remove('done'); }, 1600);
    };
    if (navigator.clipboard) {
      navigator.clipboard.writeText(text).then(done, function () { fallbackCopy(text, done); });
    } else {
      fallbackCopy(text, done);
    }
  }
  function fallbackCopy(text, done) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', 'readonly');
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (err) {}
    document.body.removeChild(ta);
    done();
  }
  if (codeCopy) {
    codeCopy.addEventListener('click', function () {
      var text = codeInput ? String(codeInput.value || '') : '';
      if (!text.trim() && codePreview) text = codePreview.innerText || '';
      if (!text.trim()) {
        if (codePreviewState) codePreviewState.textContent = '还没有可复制的代码';
        return;
      }
      copyCodeText(text, codeCopy);
    });
  }

  function scheduleCodePreview() {
    if (codePreviewTimer) clearTimeout(codePreviewTimer);
    codePreviewTimer = setTimeout(updateCodePreview, 220);
  }

  function openCodeModal() {
    if (!codeModal || !codeInput) return;
    var sel = window.getSelection();
    var node = sel && sel.anchorNode ? sel.anchorNode : null;
    var pre = null;
    while (node && node !== area) {
      if (node.nodeType === 1 && node.tagName && node.tagName.toLowerCase() === 'pre') { pre = node; break; }
      node = node.parentNode;
    }
    codeEditing = pre;
    if (pre) {
      var codeEl = pre.querySelector('code');
      codeInput.value = (codeEl || pre).innerText;
      var lang = pre.getAttribute('data-lang') || '';
      if (!lang && codeEl && /language-([a-z0-9+#]+)/i.test(codeEl.className)) {
        lang = RegExp.$1;
      }
      codeLang.value = lang || 'plain';
    } else {
      var picked = sel ? String(sel).replace(/\u00a0/g, ' ') : '';
      codeInput.value = picked;
      codeLang.value = 'php';
    }
    rememberRange();
    codeModal.hidden = false;
    document.documentElement.style.overflow = 'hidden';
    updateCodePreview();
    setTimeout(function () { codeInput.focus(); }, 30);
  }

  function closeCodeModal() {
    if (!codeModal || codeModal.hidden) return;
    codeModal.hidden = true;
    document.documentElement.style.overflow = '';
    codeEditing = null;
    focusArea();
  }

  function insertCodeBlock() {
    if (!codeInput) return;
    var lang = codeLang ? codeLang.value : 'plain';
    var raw = String(codeInput.value || '').replace(/\r\n?/g, '\n');
    if (!raw.trim()) { codeInput.focus(); return; }
    var html = '<pre data-lang="' + esc(lang) + '"><code class="language-' + esc(lang) + '">' + esc(raw) + '</code></pre><p><br></p>';
    if (codeEditing && codeEditing.parentNode) {
      codeEditing.outerHTML = html;
      if (!sourceMode) hidden.value = area.innerHTML;
      refreshState();
    } else {
      insertHtml(html);
    }
    codeModal.hidden = true;
    document.documentElement.style.overflow = '';
    codeEditing = null;
    focusArea();
  }

  if (codeInput) codeInput.addEventListener('input', scheduleCodePreview);
  if (codeLang) codeLang.addEventListener('change', updateCodePreview);
  if (codeModal) {
    codeModal.addEventListener('click', function (e) {
      if (e.target.closest && e.target.closest('[data-code-close]')) closeCodeModal();
      if (e.target.closest && e.target.closest('#edCodeInsert')) insertCodeBlock();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !codeModal.hidden) closeCodeModal();
    });
  }
  if (area) {
    area.addEventListener('dblclick', function (e) {
      var pre = e.target.closest ? e.target.closest('pre') : null;
      if (!pre) return;
      e.preventDefault();
      openCodeModal();
    });
  }

  /* ---------- 字数与阅读时间 ---------- */
  var countEl = document.getElementById('charCount');
  var readEl = document.getElementById('readTime');
  function refreshState() {
    var text = (sourceMode ? source.value : area.innerText) || '';
    text = text.replace(/\s/g, '');
    if (countEl) countEl.textContent = text.length + ' 字';
    if (readEl) readEl.textContent = '约 ' + Math.max(1, Math.round(text.length / 400)) + ' 分钟阅读';
    syncBlockType();
  }

  function currentBlockTag() {
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount) return 'p';
    var node = sel.anchorNode;
    while (node && node !== area) {
      if (node.nodeType === 1) {
        var tag = node.tagName.toLowerCase();
        if (/^(p|h[1-6]|blockquote|pre|li|div)$/.test(tag)) {
          return (tag === 'div' || tag === 'li') ? 'p' : tag;
        }
      }
      node = node.parentNode;
    }
    return 'p';
  }

  var blockType = document.getElementById('blockType');
  function syncBlockType() {
    if (!blockType || sourceMode) return;
    var tag = currentBlockTag();
    var has = Array.prototype.some.call(blockType.options, function (o) { return o.value === tag; });
    blockType.value = has ? tag : 'p';
  }

  /* ---------- 工具栏事件 ---------- */
  toolbar.addEventListener('mousedown', function (e) {
    // 点工具栏不要把编辑区选区弄丢
    if (e.target.closest('button')) e.preventDefault();
    rememberRange();
  });

  toolbar.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-cmd]');
    if (!btn) return;
    e.preventDefault();
    if (sourceMode && btn.getAttribute('data-cmd') !== 'full') return;
    var cmd = btn.getAttribute('data-cmd');
    var pal = document.getElementById('colorPalette');

    switch (cmd) {
      case 'h2': case 'h3': case 'h4': wrapBlock(cmd); break;
      case 'p': wrapBlock('p'); break;
      case 'bold': exec('bold'); break;
      case 'italic': exec('italic'); break;
      case 'underline': exec('underline'); break;
      case 'strike': exec('strikeThrough'); break;
      case 'highlight': exec('hiliteColor', '#fff3a3'); break;
      case 'color':
        if (pal) {
          var r = btn.getBoundingClientRect();
          pal.hidden = false;
          pal.style.left = Math.max(8, r.left - 90) + 'px';
          pal.style.top = (r.bottom + window.scrollY + 6) + 'px';
        }
        break;
      case 'align-left': exec('justifyLeft'); break;
      case 'align-center': exec('justifyCenter'); break;
      case 'align-right': exec('justifyRight'); break;
      case 'ul': exec('insertUnorderedList'); break;
      case 'ol': exec('insertOrderedList'); break;
      case 'indent': exec('indent'); break;
      case 'outdent': exec('outdent'); break;
      case 'quote': wrapBlock('blockquote'); break;
      case 'pre': case 'codeblock': openCodeModal(); break;
      case 'link': insertLink(); break;
      case 'anchor': insertAnchor(); break;
      case 'image': var ii = document.getElementById('editorImageInput'); if (ii) ii.click(); break;
      case 'urlimage': insertImageUrl(); break;
      case 'urlvideo': insertVideo(); break;
      case 'font-size': setFontSize(btn.getAttribute('data-size') || '18px'); break;
      case 'file': var mi = document.getElementById('editorMediaInput'); if (mi) mi.click(); break;
      case 'media': pickFromLibrary(); break;
      case 'video': var vi = document.getElementById('editorVideoInput'); if (vi) vi.click(); break;
      case 'table': openTableModal(); break;
      case 'callout':
        insertHtml('<div class="callout"><strong>提示：</strong>这里写提示内容，比如「注意」「小结」「推荐」。</div><p><br></p>');
        break;
      case 'hr': exec('insertHorizontalRule'); break;
      case 'clear': exec('removeFormat'); wrapBlock('p'); break;
      case 'slash':
        focusArea();
        if (!currentBlockNode()) {
          area.insertAdjacentHTML('beforeend', '<p><br></p>');
          var last = area.lastElementChild;
          if (last) {
            var r = document.createRange();
            r.selectNodeContents(last);
            r.collapse(false);
            var sl = window.getSelection();
            sl.removeAllRanges();
            sl.addRange(r);
          }
        }
        openSlash();
        break;
      case 'more':
        box.classList.toggle('ed-expanded');
        break;
      case 'full': toggleFull(); break;
    }
    // 手机上「更多」是底部抽屉，选完一个操作就收起，避免一直挡着正文
    if (cmd !== 'more' && cmd !== 'color' && cmd !== 'slash' && cmd !== 'font-size' && cmd !== 'full') {
      box.classList.remove('ed-expanded');
    }
    refreshState();
  });

  /* ---------- 颜色面板 ---------- */
  var palette = document.getElementById('colorPalette');
  if (palette) {
    palette.addEventListener('click', function (e) {
      var s = e.target.closest('span[data-color]');
      if (!s) return;
      exec('foreColor', s.getAttribute('data-color'));
      var sw = document.querySelector('.ed-color .ed-swatch');
      if (sw) sw.style.background = s.getAttribute('data-color');
      palette.hidden = true;
    });
    document.addEventListener('click', function (e) {
      if (!palette.hidden && !e.target.closest('#colorPalette') && !e.target.closest('[data-cmd="color"]')) {
        palette.hidden = true;
      }
    });
  }

  /* ---------- 段落样式下拉 ---------- */
  if (blockType) {
    blockType.addEventListener('change', function () {
      if (blockType.value === 'pre') { blockType.value = 'p'; openCodeModal(); return; }
      wrapBlock(blockType.value);
    });
  }

  /* ---------- 字号：直接包一层 span，保留选区与光标，不再产出废弃的 font 标签 ---------- */
  function setFontSize(px) {
    if (!/^\d{2}px$/.test(px)) return;
    focusArea();
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount) return;
    var range = sel.getRangeAt(0);
    if (!area.contains(range.commonAncestorContainer)) return;
    var span = document.createElement('span');
    span.style.fontSize = px;
    if (range.collapsed) {
      // 没选中文字：插入零宽占位，光标停在里面，接着敲字就是该字号
      var zw = document.createTextNode('\u200b');
      span.appendChild(zw);
      range.insertNode(span);
      var r0 = document.createRange();
      r0.setStart(zw, 1);
      r0.collapse(true);
      sel.removeAllRanges();
      sel.addRange(r0);
    } else {
      var frag = range.extractContents();
      span.appendChild(frag);
      range.insertNode(span);
      var r1 = document.createRange();
      r1.selectNodeContents(span);
      sel.removeAllRanges();
      sel.addRange(r1);
    }
    rememberRange();
    sync();
    refreshState();
  }
  var fontSel = document.getElementById('fontSize');
  if (fontSel) {
    fontSel.addEventListener('change', function () {
      if (fontSel.value) setFontSize(fontSel.value);
      fontSel.value = '';
    });
  }

  /* ---------- 外链图片 / 视频：可视化弹窗（不再用 prompt） ---------- */
  var urlModal = document.getElementById('edUrlModal');
  var urlInput = document.getElementById('edUrlInput');
  var urlAlt = document.getElementById('edUrlAlt');
  var urlAltWrap = document.getElementById('edUrlAltWrap');
  var urlPreview = document.getElementById('edUrlPreview');
  var urlHint = document.getElementById('edUrlHint');
  var urlNote = document.getElementById('edUrlNote');
  var urlErrorBox = document.getElementById('edUrlError');
  var urlTitle = document.getElementById('edUrlTitle');
  var urlInsertBtn = document.getElementById('edUrlInsert');
  var urlMode = 'image';

  function urlError(msg) {
    if (!urlErrorBox) return;
    if (!msg) {
      urlErrorBox.hidden = true;
      urlErrorBox.textContent = '';
      return;
    }
    urlErrorBox.hidden = false;
    urlErrorBox.textContent = msg;
  }

  function videoEmbed(url) {
    var embed = url;
    var bv = url.match(/bilibili\.com\/video\/(BV[0-9A-Za-z]+)/i);
    if (bv) embed = 'https://player.bilibili.com/player.html?bvid=' + bv[1] + '&autoplay=0';
    var yt = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([0-9A-Za-z_-]{6,})/i);
    if (yt) embed = 'https://www.youtube-nocookie.com/embed/' + yt[1];
    if (/^https?:\/\/(player\.bilibili\.com|www\.youtube(?:-nocookie)?\.com|player\.vimeo\.com|v\.qq\.com|player\.youku\.com|www\.ixigua\.com)\//i.test(embed)) {
      return embed;
    }
    return '';
  }

  function renderUrlPreview() {
    if (!urlPreview) return;
    var v = (urlInput && urlInput.value || '').trim();
    urlPreview.innerHTML = '';
    if (!v || !/^https?:\/\//i.test(v)) {
      urlPreview.innerHTML = '<span class="ed-url-empty">' + (urlMode === 'video' ? '粘贴视频地址后，这里会显示预览或平台识别结果' : '粘贴图片地址后，这里会显示预览') + '</span>';
      return;
    }
    if (urlMode === 'image') {
      var img = document.createElement('img');
      img.alt = '';
      img.loading = 'eager';
      img.onerror = function () {
        urlPreview.innerHTML = '<span class="ed-url-empty bad">图片加载失败，请检查地址是否可公开访问（不要带登录态或防盗链）</span>';
      };
      img.src = v;
      urlPreview.appendChild(img);
      return;
    }
    if (/\.(mp4|webm|ogg)(\?|$)/i.test(v)) {
      var vid = document.createElement('video');
      vid.src = v; vid.controls = true; vid.preload = 'metadata'; vid.playsInline = true;
      urlPreview.appendChild(vid);
      return;
    }
    var embed = videoEmbed(v);
    if (!embed) {
      urlPreview.innerHTML = '<span class="ed-url-empty bad">暂不认识这个视频地址。请用 mp4/webm 直链，或 B 站、YouTube、腾讯视频、优酷、西瓜视频的播放页地址。</span>';
      return;
    }
    var name = /bilibili/i.test(embed) ? '哔哩哔哩' : (/youtube/i.test(embed) ? 'YouTube' : (/qq\.com/i.test(embed) ? '腾讯视频' : (/youku/i.test(embed) ? '优酷' : (/ixigua/i.test(embed) ? '西瓜视频' : 'Vimeo'))));
    var frame = document.createElement('iframe');
    frame.src = embed;
    frame.loading = 'lazy';
    frame.setAttribute('allowfullscreen', '');
    frame.setAttribute('referrerpolicy', 'no-referrer');
    frame.className = 'ed-url-frame';
    urlPreview.appendChild(frame);
    var tag = document.createElement('span');
    tag.className = 'ed-url-tag';
    tag.textContent = '已识别：' + name;
    urlPreview.appendChild(tag);
  }

  function openUrlModal(mode) {
    if (!urlModal) return;
    urlMode = mode === 'video' ? 'video' : 'image';
    urlModal.hidden = false;
    if (urlTitle) urlTitle.textContent = urlMode === 'video' ? '插入外链视频' : '插入外链图片';
    if (urlHint) urlHint.textContent = urlMode === 'video' ? '支持 mp4/webm 直链，或 B 站、YouTube、腾讯视频、优酷、西瓜视频播放页' : '图片直链需以 http:// 或 https:// 开头';
    if (urlNote) urlNote.textContent = urlMode === 'video' ? '视频不会下载到本站，前台会以嵌入播放器或直链播放；请确认来源允许外链。' : '发布保存时，系统会按「远程图片本地化」设置自动下载到本站；同域名图片不会重复下载。';
    if (urlAltWrap) urlAltWrap.hidden = urlMode === 'video';
    if (urlAlt) urlAlt.value = '';
    if (urlInput) { urlInput.value = ''; }
    urlError('');
    renderUrlPreview();
    setTimeout(function () { if (urlInput) urlInput.focus(); }, 30);
  }

  function closeUrlModal() {
    if (!urlModal) return;
    urlModal.hidden = true;
    urlError('');
    urlPreview.innerHTML = '';
  }

  function insertUrlMedia() {
    var v = (urlInput && urlInput.value || '').trim();
    if (!/^https?:\/\/[^\s]+$/i.test(v)) {
      urlError('请填写完整的 http:// 或 https:// 地址');
      return;
    }
    if (urlMode === 'image') {
      var alt = (urlAlt && urlAlt.value || '').trim();
      var cap = alt ? '<figcaption>' + esc(alt) + '</figcaption>' : '';
      insertHtml('<figure><img src="' + esc(v) + '" alt="' + esc(alt) + '" loading="lazy" decoding="async">' + cap + '</figure><p><br></p>');
      closeUrlModal();
      return;
    }
    if (/\.(mp4|webm|ogg)(\?|$)/i.test(v)) {
      insertHtml('<p><video src="' + esc(v) + '" controls preload="metadata" playsinline style="max-width:100%;border-radius:8px"></video></p><p><br></p>');
      closeUrlModal();
      return;
    }
    var embed = videoEmbed(v);
    if (!embed) {
      urlError('这个地址不是受支持的视频域名。请用 mp4/webm 直链，或 B 站 / YouTube / 腾讯视频 / 优酷 / 西瓜视频的播放页地址。');
      return;
    }
    insertHtml('<figure class="video-embed"><iframe src="' + esc(embed) + '" loading="lazy" allowfullscreen sandbox="allow-scripts allow-same-origin allow-presentation" referrerpolicy="no-referrer"></iframe></figure><p><br></p>');
    closeUrlModal();
  }

  if (urlModal) {
    Array.prototype.forEach.call(urlModal.querySelectorAll('[data-url-close]'), function (btn) {
      btn.addEventListener('click', closeUrlModal);
    });
    if (urlInput) {
      urlInput.addEventListener('input', function () { urlError(''); renderUrlPreview(); });
      urlInput.addEventListener('paste', function () { setTimeout(function () { urlError(''); renderUrlPreview(); }, 20); });
      urlInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); insertUrlMedia(); }
      });
    }
    if (urlInsertBtn) urlInsertBtn.addEventListener('click', insertUrlMedia);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !urlModal.hidden) closeUrlModal();
    });
  }

  function insertImageUrl() {
    openUrlModal('image');
  }

  /* ---------- 链接 / 锚点 ---------- */
  function insertLink() {
    var sel = window.getSelection();
    var text = sel ? sel.toString() : '';
    var range = (savedRange && area.contains(savedRange.commonAncestorContainer))
      ? savedRange.cloneRange()
      : (sel && sel.rangeCount && area.contains(sel.getRangeAt(0).commonAncestorContainer) ? sel.getRangeAt(0).cloneRange() : null);
    if (range && !range.collapsed) text = range.toString();
    linkRange = range;
    if (linkText) linkText.value = text || '';
    if (linkInput) linkInput.value = '';
    linkError('');
    if (linkModal) {
      linkModal.hidden = false;
      setTimeout(function () { if (linkInput) linkInput.focus(); }, 20);
    }
  }

  var linkModal = document.getElementById('edLinkModal');
  var linkInput = document.getElementById('edLinkInput');
  var linkText = document.getElementById('edLinkText');
  var linkBlank = document.getElementById('edLinkBlank');
  var linkErrorBox = document.getElementById('edLinkError');
  var linkRange = null;

  function linkError(msg) {
    if (!linkErrorBox) return;
    if (!msg) { linkErrorBox.hidden = true; linkErrorBox.textContent = ''; return; }
    linkErrorBox.hidden = false;
    linkErrorBox.textContent = msg;
  }

  function closeLinkModal() {
    if (linkModal) linkModal.hidden = true;
    linkRange = null;
  }

  function applyLink() {
    var url = linkInput ? linkInput.value.trim() : '';
    if (!url) { linkError('请填写链接地址'); return; }
    if (/^javascript:/i.test(url) || /^data:/i.test(url)) { linkError('这个地址不安全，已阻止插入'); return; }
    if (/^\/\//.test(url)) url = 'https:' + url;
    else if (!/^(https?:\/\/|\/|#|mailto:|tel:)/i.test(url)) {
      if (/^[\w.-]+\.[a-z]{2,}(\/|$)/i.test(url)) url = 'https://' + url;
      else { linkError('站内地址请以 / 开头，站外地址请以 https:// 开头'); return; }
    }
    var label = linkText ? linkText.value.trim() : '';
    var a = document.createElement('a');
    a.setAttribute('href', url);
    if (linkBlank && linkBlank.checked && /^https?:\/\//i.test(url)) {
      a.setAttribute('target', '_blank');
      a.setAttribute('rel', 'noopener noreferrer');
    }
    var range = linkRange;
    if (!range || !area.contains(range.commonAncestorContainer)) {
      range = document.createRange();
      range.selectNodeContents(area);
      range.collapse(false);
    }
    if (!range.collapsed) {
      var frag = range.extractContents();
      var picked = (frag.textContent || '').replace(/\u200b/g, '').trim();
      if (label && label !== picked) a.textContent = label;
      else a.appendChild(frag);
      range.insertNode(a);
    } else {
      a.textContent = label || url;
      range.insertNode(a);
    }
    var r = document.createRange();
    r.setStartAfter(a);
    r.collapse(true);
    var sel2 = window.getSelection();
    sel2.removeAllRanges();
    sel2.addRange(r);
    rememberRange();
    sync();
    refreshState();
    closeLinkModal();
    area.focus();
  }

  if (linkModal) {
    Array.prototype.forEach.call(linkModal.querySelectorAll('[data-link-close]'), function (b) {
      b.addEventListener('click', closeLinkModal);
    });
    var linkInsert = document.getElementById('edLinkInsert');
    if (linkInsert) linkInsert.addEventListener('click', applyLink);
    if (linkInput) linkInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); applyLink(); }
      if (e.key === 'Escape') closeLinkModal();
    });
    if (linkText) linkText.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); applyLink(); }
      if (e.key === 'Escape') closeLinkModal();
    });
  }

  // 与后端 add_heading_anchors() 保持一致的锚点算法
  function slugify(text) {
    var s = String(text).trim().replace(/[\s\u3000]+/g, '-');
    s = s.replace(/[^\p{L}\p{N}\-_]/gu, '');
    s = s.replace(/^-+|-+$/g, '');
    if (!s) s = 'sec';
    return s.slice(0, 40);
  }

  function headingList() {
    return Array.prototype.map.call(area.querySelectorAll('h2,h3,h4'), function (h) {
      return { el: h, text: (h.textContent || '').trim(), level: h.tagName.toLowerCase() };
    }).filter(function (x) { return x.text; });
  }

  function insertAnchor() {
    var list = headingList();
    if (!list.length) { alert('本文还没有标题。先把某段设成「大标题」或「中标题」，再加锚点就能跳到那里。'); return; }
    var names = list.map(function (h, i) { return (i + 1) + '. ' + h.text; }).join('\n');
    var pick = parseInt(prompt('要跳到哪个标题？输入序号：\n' + names, '1'), 10);
    var item = list[pick - 1];
    if (!item) return;
    var id = item.el.id || slugify(item.text);
    var label = prompt('链接显示文字', item.text) || item.text;
    insertHtml('<a href="#' + esc(id) + '">' + esc(label) + '</a>');
  }

  /* ---------- 媒体库：缩略图选择，不再弹 prompt 让人输序号 ---------- */
  var mediaModal = document.getElementById('edMediaModal');
  var mediaGrid = document.getElementById('edMediaGrid');

  function closeMediaModal() {
    if (mediaModal) mediaModal.hidden = true;
    if (mediaGrid) mediaGrid.innerHTML = '';
  }

  function pickFromLibrary() {
    var list = (window.__mediaList || []).filter(function (m) { return m && m.url; });
    if (!list.length) { alert('媒体库还没有图片，先用「图片」按钮上传一张吧。'); return; }
    if (!mediaModal || !mediaGrid) return;
    mediaGrid.innerHTML = list.slice(0, 60).map(function (m, i) {
      return '<button type="button" class="ed-media-item" data-media-index="' + i + '">'
        + '<img src="' + esc(m.url) + '" alt="" loading="lazy">'
        + '<span>' + esc(m.name || ('图片 ' + (i + 1))) + '</span></button>';
    }).join('');
    mediaModal.hidden = false;
    Array.prototype.forEach.call(mediaGrid.querySelectorAll('[data-media-index]'), function (btn) {
      btn.addEventListener('click', function () {
        var m = list[parseInt(btn.getAttribute('data-media-index'), 10)];
        if (!m) return;
        closeMediaModal();
        insertHtml('<p><img src="' + esc(m.url) + '" alt="' + esc(m.name || '') + '" loading="lazy" decoding="async"></p><p><br></p>');
      });
    });
  }

  if (mediaModal) {
    Array.prototype.forEach.call(mediaModal.querySelectorAll('[data-media-close]'), function (b) {
      b.addEventListener('click', closeMediaModal);
    });
  }

  /* ---------- 表格 / 视频 ---------- */
  var tableModal = document.getElementById('edTableModal');
  var tablePreview = document.getElementById('edTablePreview');
  var tableRows = document.getElementById('edTableRows');
  var tableCols = document.getElementById('edTableCols');
  var tableHeader = document.getElementById('edTableHeader');
  var tableAlign = document.getElementById('edTableAlign');
  var tableStyle = document.getElementById('edTableStyle');
  var tableTools = document.getElementById('edTableTools');
  var activeTableCell = null;

  function tableNumber(input, min, max, fallback) {
    var n = parseInt(input && input.value ? input.value : fallback, 10);
    if (isNaN(n)) n = fallback;
    return Math.max(min, Math.min(max, n));
  }

  function tableCellStyle(style) {
    if (style === 'simple') return 'border:0;border-bottom:1px solid #dbe3ee;padding:8px 10px';
    return 'border:1px solid #dbe3ee;padding:8px 10px';
  }

  function buildTableHtml(rows, cols, header, align, style) {
    var cellStyle = tableCellStyle(style);
    var html = '<table class="table table-' + esc(style) + '" style="width:100%;border-collapse:collapse;text-align:' + esc(align) + '">';
    if (header) {
      html += '<thead><tr>';
      for (var c = 0; c < cols; c++) html += '<th style="' + cellStyle + ';background:#f1f5f9;font-weight:700">表头 ' + (c + 1) + '</th>';
      html += '</tr></thead>';
    }
    html += '<tbody>';
    var bodyRows = header ? Math.max(0, rows - 1) : rows;
    for (var r = 0; r < bodyRows; r++) {
      var zebra = style === 'zebra' && (r % 2 === 1) ? 'background:#f8fafc;' : '';
      html += '<tr' + (zebra ? ' style="' + zebra + '"' : '') + '>';
      for (var n = 0; n < cols; n++) html += '<td style="' + cellStyle + '">&nbsp;</td>';
      html += '</tr>';
    }
    html += '</tbody></table>';
    return html;
  }

  function renderTablePreview() {
    if (!tablePreview) return;
    var rows = tableNumber(tableRows, 2, 20, 3);
    var cols = tableNumber(tableCols, 1, 10, 3);
    var header = !!(tableHeader && tableHeader.checked);
    var style = tableStyle ? tableStyle.value : 'grid';
    var html = buildTableHtml(rows, cols, header, 'left', style);
    // 预览使用固定尺寸，不把用户未确认的表格塞进正文
    tablePreview.innerHTML = html.replace('<table ', '<table style="font-size:12px" ');
  }

  function openTableModal() {
    if (!tableModal) return;
    // 弹窗里的输入框会抢走焦点，先把编辑区选区记下来，插入时才不会跑到文首/文末
    rememberRange();
    if (tableRows) tableRows.value = '3';
    if (tableCols) tableCols.value = '3';
    if (tableHeader) tableHeader.checked = true;
    if (tableAlign) tableAlign.value = 'left';
    if (tableStyle) tableStyle.value = 'grid';
    renderTablePreview();
    tableModal.hidden = false;
    document.body.classList.add('editor-lock');
  }

  function closeTableModal() {
    if (tableModal) tableModal.hidden = true;
    document.body.classList.remove('editor-lock');
  }

  function insertTable() {
    if (!tableModal) {
      // 极端情况下弹窗被主题移除，仍给一个可用的默认表格，而不是弹 prompt
      insertHtml(buildTableHtml(3, 3, true, 'left', 'grid') + '<p><br></p>');
      return;
    }
    if (tableRows) tableRows.value = String(tableNumber(tableRows, 2, 20, 3));
    if (tableCols) tableCols.value = String(tableNumber(tableCols, 1, 10, 3));
    var html = buildTableHtml(
      tableNumber(tableRows, 2, 20, 3),
      tableNumber(tableCols, 1, 10, 3),
      !!(tableHeader && tableHeader.checked),
      tableAlign ? tableAlign.value : 'left',
      tableStyle ? tableStyle.value : 'grid'
    );
    closeTableModal();
    insertHtml('<p><br></p>' + html + '<p><br></p>');
  }

  [tableRows, tableCols, tableHeader, tableAlign, tableStyle].forEach(function (el) {
    if (el) {
      el.addEventListener('input', renderTablePreview);
      el.addEventListener('change', renderTablePreview);
    }
  });
  if (tableModal) {
    tableModal.addEventListener('click', function (e) {
      if (e.target.closest('[data-table-close]')) closeTableModal();
    });
  }
  var tableInsert = document.getElementById('edTableInsert');
  if (tableInsert) tableInsert.addEventListener('click', insertTable);

  /* 点击表格单元格后出现浮动工具条：增删行列、表头、对齐、删表 */
  function cellFromNode(node) {
    if (!node) return null;
    if (node.nodeType === 3) node = node.parentNode;
    if (!node || !node.closest) return null;
    var cell = node.closest('td,th');
    return cell && area.contains(cell) ? cell : null;
  }

  function hideTableTools() {
    if (tableTools) tableTools.hidden = true;
    activeTableCell = null;
  }

  function showTableTools(cell) {
    if (!tableTools) return;
    activeTableCell = cell;
    var table = cell.closest('table');
    if (!table) return;
    tableTools.hidden = false;
    var r = table.getBoundingClientRect();
    var left = Math.max(8, r.left);
    var top = r.top - 42;
    if (top < 8) top = r.top + 8;
    tableTools.style.left = left + 'px';
    tableTools.style.top = top + 'px';
  }

  function activeTable() {
    return activeTableCell ? activeTableCell.closest('table') : null;
  }

  function tableAddRow(after) {
    var table = activeTable();
    if (!table || !activeTableCell) return;
    var row = activeTableCell.parentNode;
    var tbody = table.tBodies[0];
    if (!tbody) {
      tbody = document.createElement('tbody');
      table.appendChild(tbody);
    }
    var at = row.parentNode === tbody ? row.sectionRowIndex + (after ? 1 : 0) : 0;
    var newRow = tbody.insertRow(at);
    var cols = table.rows[0] ? table.rows[0].cells.length : 1;
    // 新行永远放进 tbody，即使当前选中的是表头也不会造出非法的 <thead><td>
    for (var i = 0; i < cols; i++) {
      var cell = document.createElement('td');
      cell.innerHTML = '&nbsp;';
      newRow.appendChild(cell);
    }
    activeTableCell = newRow.cells[0] || null;
    sync();
    refreshState();
    if (activeTableCell) showTableTools(activeTableCell);
  }

  function tableAddCol(after) {
    var table = activeTable();
    if (!table || !activeTableCell) return;
    var at = activeTableCell.cellIndex + (after ? 1 : 0);
    Array.prototype.slice.call(table.rows).forEach(function (row) {
      var tag = row.cells.length && row.cells[0].tagName === 'TH' ? 'th' : 'td';
      var cell = document.createElement(tag);
      cell.innerHTML = '&nbsp;';
      row.insertBefore(cell, row.cells[at] || null);
    });
    activeTableCell = table.rows[0] && table.rows[0].cells[at] ? table.rows[0].cells[at] : activeTableCell;
    sync();
    refreshState();
    if (activeTableCell) showTableTools(activeTableCell);
  }

  function tableToggleHead() {
    var table = activeTable();
    if (!table || !table.rows.length) return;
    var first = table.rows[0];
    var isHead = first.parentNode.tagName === 'THEAD' || (first.cells[0] && first.cells[0].tagName === 'TH');
    var tbody = table.tBodies[0];
    if (!tbody) {
      tbody = document.createElement('tbody');
      table.appendChild(tbody);
    }
    if (isHead) {
      Array.prototype.slice.call(first.cells).forEach(function (cell) {
        var td = document.createElement('td');
        td.innerHTML = cell.innerHTML;
        first.replaceChild(td, cell);
      });
      if (first.parentNode.tagName === 'THEAD') {
        var thead = first.parentNode;
        tbody.insertBefore(first, tbody.rows[0] || null);
        if (!thead.rows.length) thead.parentNode.removeChild(thead);
      }
    } else {
      var thead = table.tHead;
      if (!thead) {
        thead = document.createElement('thead');
        table.insertBefore(thead, table.firstChild);
      }
      Array.prototype.slice.call(first.cells).forEach(function (cell) {
        var th = document.createElement('th');
        th.innerHTML = cell.innerHTML;
        th.style.background = '#f1f5f9';
        th.style.fontWeight = '700';
        first.replaceChild(th, cell);
      });
      thead.appendChild(first);
    }
    activeTableCell = table.rows[0] && table.rows[0].cells[0] ? table.rows[0].cells[0] : null;
    sync();
    refreshState();
    if (activeTableCell) showTableTools(activeTableCell);
  }

  function tableDeleteRow() {
    var table = activeTable();
    if (!table || !activeTableCell) return;
    var row = activeTableCell.parentNode;
    if (table.rows.length <= 1) {
      table.parentNode.removeChild(table);
      hideTableTools();
    } else {
      row.parentNode.removeChild(row);
      activeTableCell = table.rows[0] && table.rows[0].cells[0] ? table.rows[0].cells[0] : null;
      sync();
      refreshState();
      if (activeTableCell) showTableTools(activeTableCell); else hideTableTools();
    }
    sync();
    refreshState();
  }

  function tableDeleteCol() {
    var table = activeTable();
    if (!table || !activeTableCell) return;
    var at = activeTableCell.cellIndex;
    if ((table.rows[0] ? table.rows[0].cells.length : 0) <= 1) {
      table.parentNode.removeChild(table);
      hideTableTools();
      sync();
      refreshState();
      return;
    }
    Array.prototype.slice.call(table.rows).forEach(function (row) {
      if (row.cells[at]) row.removeChild(row.cells[at]);
    });
    activeTableCell = table.rows[0] && table.rows[0].cells[Math.min(at, table.rows[0].cells.length - 1)] || null;
    sync();
    refreshState();
    if (activeTableCell) showTableTools(activeTableCell); else hideTableTools();
  }

  if (tableTools) {
    tableTools.addEventListener('mousedown', function (e) { e.preventDefault(); });
    tableTools.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-table-act]');
      if (!b) return;
      var act = b.getAttribute('data-table-act');
      if (act === 'row-above') tableAddRow(false);
      else if (act === 'row-below') tableAddRow(true);
      else if (act === 'col-left') tableAddCol(false);
      else if (act === 'col-right') tableAddCol(true);
      else if (act === 'row-del') tableDeleteRow();
      else if (act === 'col-del') tableDeleteCol();
      else if (act === 'head') tableToggleHead();
      else if (act === 'align-left' || act === 'align-center' || act === 'align-right') {
        var table = activeTable();
        if (table) {
          table.style.textAlign = act.replace('align-', '');
          sync();
          refreshState();
        }
      } else if (act === 'table-del') {
        var table2 = activeTable();
        if (table2 && table2.parentNode) {
          table2.parentNode.removeChild(table2);
          hideTableTools();
          sync();
          refreshState();
        }
      }
    });
  }

  area.addEventListener('click', function (e) {
    var cell = cellFromNode(e.target);
    if (cell) showTableTools(cell);
    else hideTableTools();
  });
  document.addEventListener('click', function (e) {
    if (!tableTools || tableTools.hidden) return;
    if (e.target.closest && (e.target.closest('#edTableTools') || e.target.closest('table'))) return;
    hideTableTools();
  });
  // 页面滚动后工具条会悬在旧位置，直接收起，下一次点单元格再出现
  window.addEventListener('scroll', function () {
    if (tableTools && !tableTools.hidden) hideTableTools();
  }, true);

  function insertVideo() {
    openUrlModal('video');
  }

  /* ---------- 图片 / 附件上传 ---------- */
  function uploadAndInsert(file, isImage) {
    if (!file) return;
    var label = document.getElementById('draftState');
    if (label) label.textContent = '正在上传 ' + file.name + ' …';
    if (typeof window.uploadFile !== 'function') {
      alert('上传组件未加载，请刷新页面重试');
      return;
    }
    window.uploadFile(file, function (res) {
      if (label) label.textContent = '草稿每 15 秒存本机，不写数据库；误关闭也能恢复';
      if (!res || !res.ok) { alert((res && res.msg) || '上传失败'); return; }
      if (isImage) {
        insertHtml('<p><img src="' + esc(res.url) + '" alt="' + esc(String(file.name).replace(/\.[^.]+$/, '')) + '" loading="lazy" decoding="async"></p><p><br></p>');
      } else {
        insertHtml('<p><a href="' + esc(res.url) + '" target="_blank" rel="noopener">附件：' + esc(file.name) + '</a></p><p><br></p>');
      }
    }, function (pct, loaded, total, text) {
      if (!label) return;
      if (pct >= 0) {
        label.textContent = '正在上传 ' + file.name + ' ' + pct + '%' + (pct < 100 ? '（断网会自动续传）' : '…');
      } else if (text) {
        label.textContent = text;
      }
    });
  }

  var imgInput = document.getElementById('editorImageInput');
  if (imgInput) {
    imgInput.addEventListener('change', function () {
      var f = imgInput.files && imgInput.files[0];
      imgInput.value = '';
      uploadAndInsert(f, true);
    });
  }
  var videoInput = document.getElementById('editorVideoInput');
  if (videoInput) {
    videoInput.addEventListener('change', function () {
      var f = videoInput.files && videoInput.files[0];
      videoInput.value = '';
      if (!f) return;
      var label = document.getElementById('draftState');
      if (label) label.textContent = '正在上传视频 ' + f.name + ' …';
      window.uploadFile(f, function (res) {
        if (label) label.textContent = '草稿每 15 秒存本机，不写数据库；误关闭也能恢复';
        if (!res || !res.ok) { alert((res && res.msg) || '上传失败'); return; }
        insertHtml('<p><video src="' + esc(res.url) + '" controls playsinline preload="metadata"></video></p><p><br></p>');
      }, function (pct, loaded, total, text) {
        if (!label) return;
        if (pct >= 0) {
          label.textContent = '正在上传视频 ' + f.name + ' ' + pct + '%' + (pct < 100 ? '（断网会自动续传）' : '…');
        } else if (text) {
          label.textContent = text;
        }
      });
    });
  }
  var mediaInput = document.getElementById('editorMediaInput');
  if (mediaInput) {
    mediaInput.addEventListener('change', function () {
      var f = mediaInput.files && mediaInput.files[0];
      mediaInput.value = '';
      if (f) uploadAndInsert(f, /^image\//.test(f.type));
    });
  }

  /* ---------- 粘贴 / 拖拽 ---------- */
  area.addEventListener('paste', function (e) {
    var dt = e.clipboardData || window.clipboardData;
    if (!dt) return;
    var files = dt.files;
    if (files && files.length) {
      var img = null;
      for (var i = 0; i < files.length; i++) {
        if (/^image\//.test(files[i].type)) { img = files[i]; break; }
      }
      if (img) {
        e.preventDefault();
        uploadAndInsert(img, true);
        return;
      }
    }
    var html = dt.getData('text/html');
    if (html) {
      // 从 Word/网页粘贴：去掉外部样式与脚本，保留基本结构
      e.preventDefault();
      insertHtml(trimHtml(html));
      return;
    }
    e.preventDefault();
    var text = dt.getData('text/plain') || '';
    text = text.replace(/\r/g, '');
    var blocks = text.split(/\n{2,}/).map(function (p) {
      return '<p>' + esc(p).replace(/\n/g, '<br>') + '</p>';
    }).join('');
    insertHtml(blocks || '<p><br></p>');
  });

  var dropHint = document.getElementById('dropHint');
  area.addEventListener('dragover', function (e) {
    if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') >= 0) {
      e.preventDefault();
      if (dropHint) dropHint.classList.add('on');
    }
  });
  area.addEventListener('dragleave', function () { if (dropHint) dropHint.classList.remove('on'); });
  area.addEventListener('drop', function (e) {
    if (!e.dataTransfer || !e.dataTransfer.files || !e.dataTransfer.files.length) return;
    e.preventDefault();
    if (dropHint) dropHint.classList.remove('on');
    var f = e.dataTransfer.files[0];
    uploadAndInsert(f, /^image\//.test(f.type));
  });

  /* ---------- 斜杠菜单（空行输入 / 插入区块） ---------- */
  var slash = document.getElementById('slashMenu');
  var slashOpen = false;
  var slashBlock = null;
  var SLASH_ITEMS = [
    { key: 'h2', label: '大标题', desc: '一级小节，保存后自动生成锚点' },
    { key: 'h3', label: '中标题', desc: '二级小节' },
    { key: 'h4', label: '小标题', desc: '更细的分段' },
    { key: 'ul', label: '无序列表', desc: '要点罗列' },
    { key: 'ol', label: '有序列表', desc: '步骤说明' },
    { key: 'quote', label: '引用', desc: '引用别人的话或重点句' },
    { key: 'pre', label: '代码块', desc: '贴命令、代码' },
    { key: 'image', label: '图片', desc: '上传一张图片' },
    { key: 'media', label: '媒体库', desc: '用已上传过的图片' },
    { key: 'video', label: '视频', desc: '插入视频地址' },
    { key: 'table', label: '表格', desc: '自选行列' },
    { key: 'callout', label: '提示框', desc: '注意事项、小结' },
    { key: 'hr', label: '分隔线', desc: '隔开两段内容' }
  ];

  function buildSlash() {
    if (!slash || slash.childNodes.length) return;
    slash.innerHTML = '<div class="ed-slash-title">插入区块</div>' + SLASH_ITEMS.map(function (it) {
      return '<button type="button" data-slash="' + it.key + '"><b>' + it.label + '</b><span>' + it.desc + '</span></button>';
    }).join('');
  }

  function currentBlockNode() {
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount) return null;
    var node = sel.anchorNode;
    while (node && node !== area && !/^(P|H1|H2|H3|H4|DIV|BLOCKQUOTE|PRE|LI)$/.test(node.nodeName)) {
      node = node.parentNode;
    }
    return (node && node !== area) ? node : null;
  }

  function openSlash() {
    buildSlash();
    var node = currentBlockNode();
    if (!node) return;
    var rect = node.getBoundingClientRect();
    slash.hidden = false;
    slash.style.left = Math.min(window.innerWidth - 300, Math.max(12, rect.left)) + 'px';
    slash.style.top = (rect.bottom + window.scrollY + 6) + 'px';
    slashBlock = node;
    slashOpen = true;
  }

  function closeSlash() {
    if (slash) slash.hidden = true;
    slashOpen = false;
    slashBlock = null;
  }

  function cleanSlashChar() {
    if (!slashBlock) return;
    if ((slashBlock.textContent || '').trim() === '/') slashBlock.innerHTML = '<br>';
  }

  function runCommand(key) {
    switch (key) {
      case 'h2': case 'h3': case 'h4': wrapBlock(key); break;
      case 'ul': exec('insertUnorderedList'); break;
      case 'ol': exec('insertOrderedList'); break;
      case 'quote': wrapBlock('blockquote'); break;
      case 'pre': openCodeModal(); break;
      case 'image': var ii = document.getElementById('editorImageInput'); if (ii) ii.click(); break;
      case 'media': pickFromLibrary(); break;
      case 'video': insertVideo(); break;
      case 'table': openTableModal(); break;
      case 'callout':
        insertHtml('<div class="callout"><strong>提示：</strong>这里写提示内容，比如「注意」「小结」「推荐」。</div><p><br></p>');
        break;
      case 'hr': exec('insertHorizontalRule'); break;
    }
  }

  area.addEventListener('input', function () {
    sync();
    refreshState();
    var node = currentBlockNode();
    var txt = node ? (node.textContent || '').trim() : '';
    if (!slashOpen && txt === '/') openSlash();
    else if (slashOpen && txt !== '/' && txt !== '') closeSlash();
  });

  if (slash) {
    slash.addEventListener('mousedown', function (e) { e.preventDefault(); });
    slash.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-slash]');
      if (!b) return;
      var key = b.getAttribute('data-slash');
      cleanSlashChar();
      closeSlash();
      runCommand(key);
    });
  }

  /* ---------- 选中文字浮出快捷条 ---------- */
  var bubble = document.getElementById('bubbleBar');
  function hideBubble() { if (bubble) bubble.hidden = true; }
  function showBubble() {
    if (!bubble || sourceMode) return;
    var sel = window.getSelection();
    if (!sel || sel.isCollapsed || !sel.rangeCount || !area.contains(sel.anchorNode)) { hideBubble(); return; }
    var rect = sel.getRangeAt(0).getBoundingClientRect();
    if (!rect || (!rect.width && !rect.height)) { hideBubble(); return; }
    bubble.hidden = false;
    bubble.style.left = Math.max(8, rect.left + rect.width / 2 - 110) + 'px';
    bubble.style.top = (rect.top + window.scrollY - 44) + 'px';
  }
  area.addEventListener('mouseup', function () { rememberRange(); showBubble(); refreshState(); });
  area.addEventListener('keyup', function () { rememberRange(); refreshState(); });
  area.addEventListener('input', function () { rememberRange(); });
  area.addEventListener('blur', function () { setTimeout(hideBubble, 120); });
  if (bubble) {
    bubble.addEventListener('mousedown', function (e) { e.preventDefault(); });
    bubble.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-cmd]');
      if (!b) return;
      e.preventDefault();
      var cmd = b.getAttribute('data-cmd');
      if (cmd === 'link') insertLink();
      else if (cmd === 'highlight') exec('hiliteColor', '#fff3a3');
      else exec(cmd);
      hideBubble();
    });
  }

  /* ---------- 全屏 ---------- */
  function toggleFull() {
    box.classList.toggle('fullscreen');
    document.body.classList.toggle('editor-lock', box.classList.contains('fullscreen'));
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      if (tableModal && !tableModal.hidden) { closeTableModal(); return; }
      if (box.classList.contains('fullscreen')) toggleFull();
    }
  });

  /* ---------- 可视化 / 源码切换 ---------- */
  Array.prototype.slice.call(document.querySelectorAll('.ed-tab')).forEach(function (tab) {
    tab.addEventListener('click', function () {
      var toSource = tab.getAttribute('data-mode') === 'source';
      if (toSource === sourceMode) return;
      sourceMode = toSource;
      box.classList.toggle('source-mode', sourceMode);
      Array.prototype.slice.call(document.querySelectorAll('.ed-tab')).forEach(function (t) {
        t.classList.toggle('active', t === tab);
      });
      if (sourceMode) {
        source.value = area.innerHTML;
        area.style.display = 'none';
        source.style.display = 'block';
        hidden.value = source.value;
        hideBubble();
        closeSlash();
      } else {
        area.innerHTML = trimHtml(source.value);
        source.style.display = 'none';
        area.style.display = 'block';
        sync();
        refreshState();
      }
    });
  });
  if (source) source.addEventListener('input', function () { hidden.value = source.value; refreshState(); });

  /* ---------- 快捷键 ---------- */
  document.addEventListener('keydown', function (e) {
    var inEditor = document.activeElement === area || area.contains(document.activeElement) || (sourceMode && document.activeElement === source);
    if (!inEditor) return;
    if (!(e.ctrlKey || e.metaKey)) return;
    var k = String(e.key).toLowerCase();
    if (k === 'b' && !sourceMode) { e.preventDefault(); exec('bold'); }
    else if (k === 'i' && !sourceMode) { e.preventDefault(); exec('italic'); }
    else if (k === 'u' && !sourceMode) { e.preventDefault(); exec('underline'); }
    else if (k === 'k' && !sourceMode) { e.preventDefault(); insertLink(); }
    else if (k === 's') {
      e.preventDefault();
      var form = document.getElementById('postForm');
      if (form) {
        if (sourceMode) hidden.value = source.value; else sync();
        if (typeof form.requestSubmit === 'function') form.requestSubmit();
        else form.submit();
      }
    }
  });

  /* ---------- 提交前清洗 ---------- */
  var form = document.getElementById('postForm');
  if (form) {
    form.addEventListener('submit', function () {
      if (sourceMode && source) hidden.value = trimHtml(source.value);
      else { sync(); hidden.value = trimHtml(area.innerHTML.replace(/\u200b/g, '').replace(/<span style="font-size:[^"]*">\s*<\/span>/g, '')); }
    });
  }

  area.addEventListener('input', sync);
  area.addEventListener('blur', function () { if (!sourceMode) sync(); });
  refreshState();
})();

/* ============================================================
   草稿自动保存（localStorage，15 秒一次）
   - 只写浏览器本机，不发请求、不碰 MySQL；正式保存仍走「保存」按钮
   - 内容没变化就不重复写，超过 2MB 暂停，避免把 localStorage 配额打满
   ============================================================ */
(function () {
  var area = document.getElementById('contentArea');
  var title = document.getElementById('postTitle');
  var hidden = document.getElementById('contentHtml');
  var state = document.getElementById('draftState');
  var pid = (new URLSearchParams(location.search)).get('id') || 'new';
  if (!area || !hidden) return;
  var key = 'moyu_draft_' + pid;
  var lastKey = '';
  var saved = null;
  try { saved = localStorage.getItem(key); } catch (e) { saved = null; }
  if (saved) {
    try {
      var obj = JSON.parse(saved);
      if (obj.html && obj.html.length > 40 && obj.html !== area.innerHTML) {
        if (confirm('检测到 ' + obj.time + ' 的本机草稿，是否恢复？')) {
          area.innerHTML = obj.html;
          if (title && obj.title) title.value = obj.title;
          hidden.value = obj.html;
        }
      }
    } catch (e) {}
  }
  function snapshot() {
    var t = title ? title.value : '';
    var h = area.innerHTML.replace(/\u200b/g, '');
    return { title: t, html: h, key: t + '\n' + h };
  }
  function persist(force) {
    var snap = snapshot();
    if (!force && snap.key === lastKey) return;
    var payload = JSON.stringify({ title: snap.title, html: snap.html, time: new Date().toLocaleString() });
    if (payload.length > 2 * 1024 * 1024) {
      if (state && state.textContent.indexOf('正在上传') < 0) {
        state.textContent = '草稿超过 2MB，已暂停本机自动保存；请先正式保存';
      }
      return;
    }
    try {
      localStorage.setItem(key, payload);
      lastKey = snap.key;
      if (state && state.textContent.indexOf('正在上传') < 0) {
        state.textContent = '草稿已存本机 ' + new Date().toLocaleTimeString() + '（不写数据库）';
      }
    } catch (e) {
      if (state && state.textContent.indexOf('正在上传') < 0) {
        state.textContent = '本机草稿空间不足，请先正式保存';
      }
    }
  }
  setInterval(persist, 15000);
  // 切到后台 / 关闭页面前再补一次，减少丢稿；仍然只写 localStorage
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') persist(true);
  });
  var form = area.closest('form');
  if (form) form.addEventListener('submit', function () { try { localStorage.removeItem(key); } catch (e) {} });
})();

/* 古登堡式标题：自动长高换行；回车直接进入正文，不提前提交表单 */
(function () {
  var t = document.getElementById('postTitle');
  if (!t) return;
  function fit() {
    t.style.height = 'auto';
    t.style.height = Math.max(42, t.scrollHeight) + 'px';
  }
  fit();
  t.addEventListener('input', fit);
  t.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      var body = document.getElementById('contentArea');
      if (body) { body.focus(); }
    }
  });
})();
