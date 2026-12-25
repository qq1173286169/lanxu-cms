(function () {
  var html = document.documentElement;
  var mode = html.getAttribute('data-darkmode') || 'auto';
  var toggle = document.getElementById('themeToggle');

  function apply(theme) {
    html.setAttribute('data-theme', theme);
    html.classList.remove('no-theme');
    if (toggle) toggle.textContent = theme === 'dark' ? '☀' : '☾';
  }
  function systemTheme() {
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  var saved = localStorage.getItem('my_theme');
  if (saved) apply(saved);
  else if (mode === 'on') apply('dark');
  else if (mode === 'off') apply('light');
  else apply(systemTheme());

  if (toggle) {
    toggle.addEventListener('click', function () {
      var next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      apply(next);
      localStorage.setItem('my_theme', next);
    });
  }
  if (window.matchMedia) {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
      if (!localStorage.getItem('my_theme') && mode === 'auto') apply(e.matches ? 'dark' : 'light');
    });
  }

  var mt = document.getElementById('mobileToggle');
  var mn = document.getElementById('mobileNav');
  if (mt && mn) {
    mt.addEventListener('click', function () { mn.classList.toggle('open'); });
  }

  var top = document.getElementById('backTop');
  if (top) {
    window.addEventListener('scroll', function () {
      top.classList.toggle('show', window.scrollY > 600);
    });
    top.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
  }

  // 点赞
  var likeBtn = document.getElementById('likeBtn');
  if (likeBtn) {
    likeBtn.addEventListener('click', function () {
      var id = likeBtn.getAttribute('data-id');
      var fd = new FormData();
      fd.append('id', id);
      fd.append('_token', likeBtn.getAttribute('data-token'));
      likeBtn.disabled = true;
      fetch('/api/like', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d.ok) {
            likeBtn.classList.add('liked');
            var sp = likeBtn.querySelector('span');
            if (sp) sp.textContent = d.likes;
          }
          likeBtn.disabled = false;
        })
        .catch(function () { likeBtn.disabled = false; });
    });
  }

  // 评论表单：JS 令牌 + 填充计时 + 蜜罐
  var cf = document.getElementById('commentForm');
  if (cf) {
    var tok = cf.querySelector('[name=js_token]');
    if (tok) tok.value = 'jt_' + Date.now();
    var t0 = Date.now();
    var parentInput = cf.querySelector('[name=parent_id]');
    document.querySelectorAll('[data-reply]').forEach(function (el) {
      el.addEventListener('click', function (e) {
        e.preventDefault();
        if (parentInput) parentInput.value = el.getAttribute('data-reply');
        var ta = cf.querySelector('textarea[name=content]');
        if (ta) {
          ta.focus();
          ta.value = '';
          ta.placeholder = '回复 @' + el.getAttribute('data-author') + '：';
        }
        cf.scrollIntoView({ behavior: 'smooth', block: 'center' });
      });
    });
    cf.addEventListener('submit', function (e) {
      if (Date.now() - t0 < 2500) {
        e.preventDefault();
        alert('请稍候几秒再提交评论');
        return;
      }
      var ta = cf.querySelector('textarea[name=content]');
      if (ta && ta.value.trim().length < 2) {
        e.preventDefault();
        alert('请填写评论内容');
        return;
      }
      var btn = cf.querySelector('button[type=submit]');
      if (btn) { btn.disabled = true; btn.textContent = '提交中…'; }
    });
  }

  // PWA：Service Worker 由主题 footer 用正确站点路径注册，这里只做安装提示
  var installEvent = null;
  var pwaBar = document.getElementById('pwaBar');
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    installEvent = e;
    if (pwaBar && !localStorage.getItem('my_pwa_closed')) pwaBar.classList.add('show');
  });
  if (pwaBar) {
    var go = pwaBar.querySelector('[data-install]');
    var close = pwaBar.querySelector('.close');
    if (go) {
      go.addEventListener('click', function () {
        if (installEvent) { installEvent.prompt(); installEvent = null; }
        pwaBar.classList.remove('show');
      });
    }
    if (close) {
      close.addEventListener('click', function () {
        pwaBar.classList.remove('show');
        localStorage.setItem('my_pwa_closed', '1');
      });
    }
  }

  // 外链 nofollow（SEO 与安全）
  document.querySelectorAll('.article-body a[href^="http"]').forEach(function (a) {
    if (a.hostname && a.hostname !== location.hostname) {
      a.setAttribute('rel', 'nofollow noopener');
      a.setAttribute('target', '_blank');
    }
  });

  /* ================= v1.0.2 新增交互 ================= */

  // 1) 公告条：当天关闭后不再打扰（按内容 hash 记忆）
  var notice = document.getElementById('noticeBar');
  if (notice) {
    var nkey = 'my_notice_' + (notice.dataset.key || '');
    if (localStorage.getItem(nkey) === '1') {
      notice.style.display = 'none';
    } else {
      var nclose = notice.querySelector('.notice-close');
      if (nclose) nclose.addEventListener('click', function () {
        notice.style.display = 'none';
        localStorage.setItem(nkey, '1');
      });
    }
  }

  // 2) 文章目录：自动从 h2/h3 生成，滚动高亮
  var tocCard = document.getElementById('tocCard');
  var body = document.getElementById('articleBody');
  if (tocCard && body) {
    var heads = body.querySelectorAll('h2, h3');
    var list = document.getElementById('tocList');
    if (heads.length >= 2 && list) {
      var items = [];
      Array.prototype.forEach.call(heads, function (h, i) {
        if (!h.id) {
          h.id = 'sec-' + (i + 1);
        }
        var li = document.createElement('li');
        li.className = h.tagName === 'H2' ? 'lv-2' : 'lv-3';
        var a = document.createElement('a');
        a.href = '#' + h.id;
        var __clone = h.cloneNode(true);
        Array.prototype.forEach.call(__clone.querySelectorAll('.h-anchor'), function (x) { x.remove(); });
        a.textContent = __clone.textContent.replace(/^#\s*/, '').trim();
        li.appendChild(a);
        list.appendChild(li);
        items.push(a);
        a.addEventListener('click', function (ev) {
          ev.preventDefault();
          var top = h.getBoundingClientRect().top + window.pageYOffset - 80;
          window.scrollTo({ top: top, behavior: 'smooth' });
          history.replaceState(null, '', '#' + h.id);
        });
      });
      tocCard.hidden = false;
      var tocToggle = document.getElementById('tocToggle');
      if (tocToggle) tocToggle.addEventListener('click', function () {
        tocCard.classList.toggle('collapsed');
        tocToggle.textContent = tocCard.classList.contains('collapsed') ? '+' : '−';
      });
      var spy = function () {
        var pos = window.pageYOffset + 120, cur = null;
        Array.prototype.forEach.call(heads, function (h, i) {
          if (h.offsetTop <= pos) cur = i;
        });
        items.forEach(function (a, i) { a.classList.toggle('active', i === cur); });
      };
      window.addEventListener('scroll', spy, { passive: true });
      spy();
    }
  }

  // 3) 阅读进度条
  var rp = document.getElementById('readProgress');
  if (rp) {
    var rpi = rp.firstElementChild;
    var calc = function () {
      var h = document.documentElement;
      var max = h.scrollHeight - h.clientHeight;
      rpi.style.width = (max > 0 ? (h.scrollTop || document.body.scrollTop) / max * 100 : 0) + '%';
    };
    window.addEventListener('scroll', calc, { passive: true });
    window.addEventListener('resize', calc);
    calc();
  }

  // 4) 正文图片灯箱
  var lb = null;
  if (body) {
    body.addEventListener('click', function (ev) {
      var img = ev.target.closest && ev.target.closest('img');
      if (!img || img.closest('a')) return;
      if (!lb) {
        lb = document.createElement('div');
        lb.className = 'lightbox';
        lb.innerHTML = '<span class="lb-close">✕</span><img alt="">';
        lb.addEventListener('click', function () { lb.classList.remove('open'); });
        document.addEventListener('keydown', function (e) {
          if (e.key === 'Escape') lb.classList.remove('open');
        });
        document.body.appendChild(lb);
      }
      lb.querySelector('img').src = img.currentSrc || img.src;
      lb.classList.add('open');
    });
  }

  // 5) 代码块一键复制
  if (body) {
    body.querySelectorAll('pre').forEach(function (pre) {
      if (pre.parentNode.classList.contains('code-wrap')) return;
      var wrap = document.createElement('div');
      wrap.className = 'code-wrap';
      pre.parentNode.insertBefore(wrap, pre);
      wrap.appendChild(pre);
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'code-copy';
      btn.textContent = '复制';
      btn.addEventListener('click', function () {
        var code = pre.querySelector('code') || pre;
        var text = code.innerText;
        var done = function () {
          btn.textContent = '已复制';
          btn.classList.add('done');
          setTimeout(function () { btn.textContent = '复制'; btn.classList.remove('done'); }, 1600);
        };
        if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, done);
        else {
          var ta = document.createElement('textarea');
          ta.value = text; document.body.appendChild(ta); ta.select();
          try { document.execCommand('copy'); } catch (e) {}
          document.body.removeChild(ta); done();
        }
      });
      wrap.appendChild(btn);
    });
  }

  // 6) 头像加载失败兜底（外链头像被墙/失效时）
  var fallbackAvatar = document.body.getAttribute('data-avatar-fallback');
  if (fallbackAvatar) {
    document.querySelectorAll('img[data-avatar]').forEach(function (img) {
      img.addEventListener('error', function () { img.src = fallbackAvatar; }, { once: true });
    });
  }

  // 7) 验证码换一题
  var capBtn = document.getElementById('captchaRefresh');
  if (capBtn) {
    capBtn.addEventListener('click', function () {
      fetch(capBtn.dataset.url, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d && d.q) document.getElementById('captchaQ').textContent = d.q;
          var input = document.getElementById('captchaInput');
          if (input) { input.value = ''; input.focus(); }
        })
        .catch(function () { location.reload(); });
    });
  }
})();

/* v1.0.5：点击标题后的 # 复制本节链接 */
(function () {
  function toast(msg) {
    var el = document.querySelector('.toast');
    if (!el) {
      el = document.createElement('div');
      el.className = 'toast';
      document.body.appendChild(el);
    }
    el.textContent = msg;
    el.classList.add('show');
    clearTimeout(el.__t);
    el.__t = setTimeout(function () { el.classList.remove('show'); }, 1800);
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('.h-anchor');
    if (!a) return;
    e.preventDefault();
    var url = location.origin + location.pathname + a.getAttribute('href');
    var done = function () { toast('已复制本节链接'); };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(done, function () { location.hash = a.getAttribute('href'); });
    } else {
      var t = document.createElement('textarea');
      t.value = url; document.body.appendChild(t); t.select();
      try { document.execCommand('copy'); done(); } catch (err) { location.hash = a.getAttribute('href'); }
      t.remove();
    }
    history.replaceState(null, '', a.getAttribute('href'));
  });
})();

/* 邮箱验证码：注册 / 注销共用 */
(function () {
  var btns = document.querySelectorAll('[data-send-code]');
  Array.prototype.forEach.call(btns, function (btn) {
    btn.addEventListener('click', function () {
      var card = btn.closest('form') || document;
      var emailInput = card.querySelector('input[type="email"]');
      var email = emailInput ? emailInput.value.trim() : '';
      var purpose = btn.getAttribute('data-send-code') || 'register';
      if (!email && purpose === 'register') {
        if (emailInput) emailInput.focus();
        alert('请先填写邮箱');
        return;
      }
      var tokenEl = card.querySelector('input[name="_token"]');
      var body = new URLSearchParams();
      body.append('email', email);
      body.append('purpose', purpose);
      if (tokenEl) body.append('_token', tokenEl.value);
      btn.disabled = true;
      var label = btn.textContent;
      btn.textContent = '发送中…';
      var __form = btn.closest('form');
      var __action = __form ? (__form.getAttribute('action') || '') : '';
      var __base = __action.replace(/\/(register|logout)\/?$/, '');
      fetch(__base + '/api/emailcode', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString(),
        credentials: 'same-origin'
      }).then(function (r) { return r.json(); }).then(function (d) {
        alert(d.msg || (d.ok ? '验证码已发送' : '发送失败'));
        if (d.ok) {
          var left = 60;
          btn.textContent = left + 's 后重发';
          var timer = setInterval(function () {
            left--;
            if (left <= 0) {
              clearInterval(timer);
              btn.disabled = false;
              btn.textContent = label;
            } else {
              btn.textContent = left + 's 后重发';
            }
          }, 1000);
        } else {
          btn.disabled = false;
          btn.textContent = label;
        }
      }).catch(function () {
        alert('网络错误，请稍后重试');
        btn.disabled = false;
        btn.textContent = label;
      });
    });
  });
})();

/* 短信验证码：登录 / 注册 / 找回共用 */
(function () {
  var btns = document.querySelectorAll('[data-sms-send]');
  Array.prototype.forEach.call(btns, function (btn) {
    btn.addEventListener('click', function () {
      var form = btn.closest('form');
      if (!form) return;
      var field = btn.getAttribute('data-phone-field') || 'phone';
      var input = form.querySelector('input[name="' + field + '"]');
      var phone = input ? input.value.replace(/\D/g, '') : '';
      if (!/^1[3-9]\d{9}$/.test(phone)) {
        if (input) input.focus();
        alert('请输入正确的 11 位手机号');
        return;
      }
      var tokenEl = form.querySelector('input[name="_token"]');
      var body = new URLSearchParams();
      body.append('phone', phone);
      body.append('purpose', btn.getAttribute('data-purpose') || 'login');
      if (tokenEl) body.append('_token', tokenEl.value);
      var label = btn.textContent;
      btn.disabled = true;
      btn.textContent = '发送中…';
      fetch('/api/smscode', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString(),
        credentials: 'same-origin'
      }).then(function (r) { return r.json(); }).then(function (d) {
        alert(d.msg || (d.ok ? '验证码已发送' : '发送失败'));
        if (d.ok) {
          var left = 60;
          btn.textContent = left + 's 后重发';
          var timer = setInterval(function () {
            left--;
            if (left <= 0) { clearInterval(timer); btn.disabled = false; btn.textContent = label; }
            else { btn.textContent = left + 's 后重发'; }
          }, 1000);
        } else {
          btn.disabled = false;
          btn.textContent = label;
        }
      }).catch(function () {
        alert('网络错误，请稍后重试');
        btn.disabled = false;
        btn.textContent = label;
      });
    });
  });
})();

/* 滑动解锁：拖动到最右侧，结果写入隐藏域 */
(function () {
  var boxes = document.querySelectorAll('[data-slider]');
  Array.prototype.forEach.call(boxes, function (box) {
    var track = box.querySelector('.slider-track');
    var handle = box.querySelector('.slider-handle');
    var fill = box.querySelector('.slider-fill');
    var tip = box.querySelector('.slider-tip');
    var value = box.querySelector('input[name="slide_x"]');
    if (!track || !handle || !value) return;
    var dragging = false, percent = 0;
    function width() { return track.clientWidth || 1; }
    function render(p) {
      percent = Math.max(0, Math.min(100, p));
      var x = percent / 100 * (width() - handle.offsetWidth);
      handle.style.left = x + 'px';
      fill.style.width = (x + handle.offsetWidth) + 'px';
      value.value = Math.round(percent);
    }
    function start(e) {
      dragging = true;
      handle.classList.remove('done');
      track.classList.remove('ok');
      if (tip) tip.style.opacity = '0';
      e.preventDefault();
    }
    function move(e) {
      if (!dragging) return;
      var rect = track.getBoundingClientRect();
      var clientX = e.touches ? e.touches[0].clientX : e.clientX;
      render((clientX - rect.left) / width() * 100);
      e.preventDefault();
    }
    function end() {
      if (!dragging) return;
      dragging = false;
      if (percent >= 85) {
        render(100);
        handle.classList.add('done');
        track.classList.add('ok');
        if (tip) { tip.textContent = '验证通过'; tip.style.opacity = '1'; }
      } else {
        render(0);
        if (tip) { tip.textContent = '按住滑块，拖到最右侧'; tip.style.opacity = '1'; }
      }
    }
    handle.addEventListener('mousedown', start);
    handle.addEventListener('touchstart', start, { passive: false });
    document.addEventListener('mousemove', move);
    document.addEventListener('touchmove', move, { passive: false });
    document.addEventListener('mouseup', end);
    document.addEventListener('touchend', end);
    render(0);
  });
})();

/* 商品数量变化时同步合计 */
(function () {
  document.querySelectorAll('.buy-form').forEach(function (form) {
    var qty = form.querySelector('input[name="qty"]');
    var total = form.querySelector('.buy-total');
    if (!qty || !total) return;
    var price = parseFloat(total.getAttribute('data-price') || '0');
    qty.addEventListener('input', function () {
      var n = Math.max(1, Math.min(99, parseInt(qty.value || '1', 10)));
      total.textContent = '¥' + (price * n).toFixed(2);
    });
  });
})();
