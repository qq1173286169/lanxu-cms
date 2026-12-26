/*! 在线客服前端 | Lanxu CMS | 未经授权禁止复制 */
(function () {
  var root = document.getElementById('chatWidget');
  if (!root) return;
  var fab = document.getElementById('chatFab');
  var panel = document.getElementById('chatPanel');
  var close = document.getElementById('chatClose');
  var form = document.getElementById('chatForm');
  var log = document.getElementById('chatLog');
  var tip = document.getElementById('chatTip');
  var state = document.getElementById('chatState');
  var online = root.getAttribute('data-online') === '1';
  var C = window.MOYU_CHAT || {};
  var api = C.api || '';
  var token = C.token || '';
  var lastId = 0;
  var polling = null;
  var T = C.t || {};

  function scroll() { log.scrollTop = log.scrollHeight; }
  function bubble(sender, text, id) {
    id = parseInt(id, 10) || 0;
    // 打开面板会返回全部历史，轮询也会把刚发的消息再带回一次；按消息 ID 去重
    if (id && id <= lastId) return;
    var wrap = document.createElement('div');
    wrap.className = 'chat-msg ' + (sender === 'admin' ? 'them' : 'me');
    var b = document.createElement('div');
    b.className = 'chat-bubble';
    var mm = /^\[img\](\/uploads\/chat\/[A-Za-z0-9_\-\/\.]+\.(?:jpg|jpeg|png|gif|webp))\[\/img\]$/i.exec((text || '').trim());
    if (mm) {
      b.className += ' chat-bubble-img';
      var im = document.createElement('img');
      im.src = mm[1];
      im.alt = T.img || '';
      im.loading = 'lazy';
      im.addEventListener('load', scroll);
      b.appendChild(im);
    } else {
      b.textContent = text;
    }
    wrap.appendChild(b);
    log.appendChild(wrap);
    if (id) lastId = Math.max(lastId, id);
    scroll();
  }
  function setTip(msg, bad) {
    tip.textContent = msg || '';
    tip.className = 'chat-tip' + (bad ? ' bad' : '');
  }
  function poll() {
    fetch(api + '?act=poll&since=' + lastId, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.ok) return;
        online = !!res.online;
        state.textContent = online ? T.online : T.offline;
        if (typeof res.img_left !== 'undefined') setImgLeft(res.img_left);
        (res.messages || []).forEach(function (m) {
          bubble(m.sender, m.content, m.id);
        });
      })
      .catch(function () {});
  }
  function open() {
    panel.hidden = false;
    root.classList.add('open');
    fetch(api + '?act=open', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res && res.ok) {
          online = !!res.online;
          state.textContent = online ? T.online : T.offline;
          if (typeof res.img_left !== 'undefined') setImgLeft(res.img_left);
          (res.messages || []).forEach(function (m) {
            bubble(m.sender, m.content, m.id);
          });
        }
      })
      .catch(function () {});
    if (polling) clearInterval(polling);
    polling = setInterval(poll, 6000);
    setTimeout(function () { form.content.focus(); }, 120);
  }
  function closePanel() {
    panel.hidden = true;
    root.classList.remove('open');
    if (polling) { clearInterval(polling); polling = null; }
  }
  fab.addEventListener('click', function () { if (panel.hidden) { open(); } else { closePanel(); } });
  close.addEventListener('click', closePanel);

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var text = (form.content.value || '').trim();
    if (!text) return;
    var fd = new FormData();
    fd.append('act', online ? 'send' : 'mail');
    fd.append('content', text);
    fd.append('_token', token);
    if (form.name) fd.append('name', form.name.value || '');
    if (form.contact) fd.append('contact', form.contact.value || '');
    setTip(T.sending);
    form.content.disabled = true;
    fetch(api, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        form.content.disabled = false;
        if (!res || !res.ok) { setTip((res && res.msg) || T.fail, true); return; }
        bubble('user', text, res.id);
        form.content.value = '';
        form.content.style.height = 'auto';
        setTip(res.msg || '');
        if (online) poll();
        else setTimeout(function () { setTip(''); }, 4000);
      })
      .catch(function () { form.content.disabled = false; setTip(T.neterr, true); });
  });
  form.content.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.dispatchEvent(new Event('submit', { cancelable: true })); }
  });
  var quickV = document.getElementById('chatQuickV');
  if (quickV) {
    quickV.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-q]');
      if (!b) return;
      form.content.value = b.getAttribute('data-q');
      form.content.focus();
      form.content.dispatchEvent(new Event('input'));
    });
  }
  // 发图片：先上传，再以图片消息写入会话
  var imgBtn = document.getElementById('chatImgBtn');
  var imgFile = document.getElementById('chatImgFile');
  var imgNote = document.getElementById('chatImgNote');
  var imgLogin = imgBtn ? imgBtn.getAttribute('data-login') === '1' : false;
  function setImgLeft(left) {
    if (!imgBtn) return;
    var n = parseInt(left, 10);
    if (isNaN(n)) return;
    imgBtn.setAttribute('data-img-left', String(n));
    var can = imgLogin && n > 0;
    imgBtn.disabled = !can;
    if (imgNote) {
      if (!imgLogin) {
        imgNote.hidden = false;
        imgNote.textContent = T.imgLogin || '';
      } else if (n <= 0) {
        imgNote.hidden = false;
        imgNote.textContent = T.imgFull || '';
      } else {
        imgNote.hidden = true;
        imgNote.textContent = '';
      }
    }
  }
  if (imgBtn && imgFile) {
    imgBtn.addEventListener('click', function () { if (!imgBtn.disabled) imgFile.click(); });
    imgFile.addEventListener('change', function () {
      var f = imgFile.files && imgFile.files[0];
      if (!f) return;
      var fd = new FormData();
      fd.append('act', 'upload');
      fd.append('_token', token);
      fd.append('file', f);
      imgBtn.disabled = true;
      setTip(T.sending);
      fetch(api, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          imgFile.value = '';
          if (!res || !res.ok) {
            if (res && typeof res.img_left !== 'undefined') setImgLeft(res.img_left);
            else setImgLeft(imgBtn.getAttribute('data-img-left'));
            setTip((res && res.msg) || T.fail, true);
            return;
          }
          setImgLeft(res.img_left);
          bubble('user', '[img]' + res.url + '[/img]', res.id);
          setTip('');
          if (online) poll();
        })
        .catch(function () {
          imgFile.value = '';
          setImgLeft(imgBtn.getAttribute('data-img-left'));
          setTip(T.neterr, true);
        });
    });
  }

  // 首次进入自动展开一次（后台可关）
  if (root.getAttribute('data-autopopup') === '1' && !sessionStorage.getItem('moyu_chat_auto')) {
    sessionStorage.setItem('moyu_chat_auto', '1');
    setTimeout(open, 2500);
  }

  form.content.addEventListener('input', function () {
    this.style.height = 'auto';
    this.style.height = Math.min(110, this.scrollHeight) + 'px';
  });
})();
