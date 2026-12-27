(function () {
  // 前端统一 SVG 图标（Lucide / MIT，icons.svg 精灵）
  function lxIcon(name, size) {
    var sprite = document.body ? document.body.getAttribute('data-icon-sprite') : '';
    if (!sprite) sprite = '/assets/img/icons.svg';
    size = size || 18;
    return '<svg class="lx-icon" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" aria-hidden="true"><use href="' + sprite.replace(/&/g, '&amp;') + '#' + name + '"></use></svg>';
  }
  window.lxIcon = lxIcon;

  var html = document.documentElement;
  var mode = html.getAttribute('data-darkmode') || 'auto';
  var toggle = document.getElementById('themeToggle');

  function apply(theme) {
    html.setAttribute('data-theme', theme);
    html.classList.remove('no-theme');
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
        lb.innerHTML = '<span class="lb-close">' + lxIcon('x', 20) + '</span><img alt="">';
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
      // 服务端已经渲染好的 .code-block 自带语言头和复制按钮，不再重复包一层
      if (pre.closest('.code-block') || pre.parentNode.classList.contains('code-wrap')) return;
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

  // 5.1) 服务端代码块的语言头复制按钮
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-copy-code]') : null;
    if (!btn) return;
    var box = btn.closest('.code-block');
    var code = box ? box.querySelector('code') : null;
    if (!code) return;
    var text = code.innerText;
    var done = function () {
      var old = btn.textContent;
      btn.textContent = '已复制';
      btn.classList.add('done');
      setTimeout(function () { btn.textContent = old; btn.classList.remove('done'); }, 1600);
    };
    if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, done);
    else {
      var ta = document.createElement('textarea');
      ta.value = text; document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); } catch (err) {}
      document.body.removeChild(ta); done();
    }
  });

  // 5.2) 通用文本复制（订单运单号等）
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-copy-text]') : null;
    if (!btn) return;
    var text = btn.getAttribute('data-copy-text') || '';
    if (!text) return;
    var old = btn.textContent;
    var done = function () {
      btn.textContent = '已复制';
      btn.classList.add('done');
      setTimeout(function () { btn.textContent = old; btn.classList.remove('done'); }, 1600);
    };
    if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, done);
    else {
      var ta = document.createElement('textarea');
      ta.value = text; document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); } catch (err) {}
      document.body.removeChild(ta); done();
    }
  });

  // 5.3) 文章分享：微信/复制链接统一复制当前地址
  function shareToast(msg) {
    var el = document.querySelector('.toast');
    if (!el) {
      el = document.createElement('div');
      el.className = 'toast';
      document.body.appendChild(el);
    }
    el.textContent = msg;
    el.classList.add('show');
    clearTimeout(el.__shareT);
    el.__shareT = setTimeout(function () { el.classList.remove('show'); }, 2200);
  }
  function copyShareUrl(msg) {
    var url = location.href;
    var done = function () { shareToast(msg || '链接已复制'); };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(done, function () { fallback(); });
    } else {
      fallback();
    }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = url;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); } catch (err) {}
      document.body.removeChild(ta);
      done();
    }
  }
  document.addEventListener('click', function (e) {
    var wechat = e.target.closest ? e.target.closest('[data-share-wechat]') : null;
    if (wechat) {
      copyShareUrl('链接已复制，打开微信粘贴给好友或群');
      return;
    }
    var copy = e.target.closest ? e.target.closest('[data-share-copy]') : null;
    if (copy) {
      copyShareUrl();
    }
  });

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

/* 滑动解锁：鼠标 / 触屏 / 键盘都能用；拖到最右或点轨道右侧即完成 */
(function () {
  var boxes = document.querySelectorAll('[data-slider]');
  Array.prototype.forEach.call(boxes, function (box) {
    var track = box.querySelector('.slider-track');
    var handle = box.querySelector('.slider-handle');
    var fill = box.querySelector('.slider-fill');
    var tip = box.querySelector('.slider-tip');
    var value = box.querySelector('input[name="slide_x"]');
    if (!track || !handle || !value) return;
    var dragging = false, percent = 0, pid = null;

    function width() { return Math.max(1, track.clientWidth); }
    function render(p) {
      percent = Math.max(0, Math.min(100, p));
      var max = Math.max(1, width() - handle.offsetWidth);
      var x = percent / 100 * max;
      handle.style.left = x + 'px';
      fill.style.width = (x + handle.offsetWidth) + 'px';
      value.value = String(Math.round(percent));
    }
    function complete() {
      render(100);
      handle.classList.add('done');
      track.classList.add('ok');
      if (tip) { tip.textContent = '验证通过'; tip.style.opacity = '1'; }
    }
    function reset() {
      render(0);
      handle.classList.remove('done');
      track.classList.remove('ok');
      if (tip) { tip.textContent = '按住滑块，拖到最右侧'; tip.style.opacity = '1'; }
    }
    function pointAt(clientX) {
      var rect = track.getBoundingClientRect();
      render((clientX - rect.left) / width() * 100);
    }
    function down(e) {
      if (e.button !== undefined && e.button !== 0) return;
      dragging = true;
      pid = e.pointerId;
      handle.classList.remove('done');
      track.classList.remove('ok');
      if (tip) tip.style.opacity = '0';
      if (handle.setPointerCapture && e.pointerId !== undefined) {
        try { handle.setPointerCapture(e.pointerId); } catch (err) {}
      }
      e.preventDefault();
    }
    function move(e) {
      if (!dragging) return;
      pointAt(e.clientX);
      e.preventDefault();
    }
    function up() {
      if (!dragging) return;
      dragging = false;
      pid = null;
      if (percent >= 85) complete(); else reset();
    }

    if (window.PointerEvent) {
      handle.addEventListener('pointerdown', down);
      handle.addEventListener('pointermove', move);
      handle.addEventListener('pointerup', up);
      handle.addEventListener('pointercancel', up);
      track.addEventListener('pointerdown', function (e) {
        if (e.target === handle) return;
        pointAt(e.clientX);
        if (percent >= 85) complete(); else reset();
      });
    } else {
      handle.addEventListener('mousedown', down);
      document.addEventListener('mousemove', move);
      document.addEventListener('mouseup', up);
      handle.addEventListener('touchstart', down, { passive: false });
      document.addEventListener('touchmove', move, { passive: false });
      document.addEventListener('touchend', up);
    }

    handle.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight' || e.key === 'ArrowUp') {
        e.preventDefault(); render(percent + 10); if (percent >= 100) complete();
      } else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') {
        e.preventDefault(); render(percent - 10); if (percent < 85) reset();
      } else if (e.key === 'End' || e.key === 'Enter' || e.key === ' ') {
        e.preventDefault(); complete();
      }
    });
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

/* ============================================================
   内置视频播放器（无依赖，替代浏览器默认控件）
   - 播放/暂停、拖拽进度、缓冲条、时间、倍速、音量、画中画、全屏
   - 键盘：空格播放/暂停、←→ 5 秒、↑↓ 音量、M 静音、F 全屏
   - 进入视野才预加载元数据，避免拖慢首屏；音量/倍速记忆在本机
   ============================================================ */
(function () {
  var videos = document.querySelectorAll('video');
  if (!videos.length) return;

  var SPEEDS = [0.5, 0.75, 1, 1.25, 1.5, 2];
  function fmt(t) {
    if (!isFinite(t) || t < 0) t = 0;
    var m = Math.floor(t / 60), s = Math.floor(t % 60);
    return m + ':' + (s < 10 ? '0' : '') + s;
  }
  function pref(k, v) {
    try {
      if (v === undefined) return localStorage.getItem('moyu_' + k);
      localStorage.setItem('moyu_' + k, v);
    } catch (e) {}
    return null;
  }

  Array.prototype.forEach.call(videos, function (video, idx) {
    if (video.closest('.mp')) return;
    // 外链 iframe 不管，只处理真正的 <video>
    var wrap = document.createElement('div');
    wrap.className = 'mp';
    video.parentNode.insertBefore(wrap, video);
    wrap.appendChild(video);

    video.removeAttribute('autoplay');
    video.setAttribute('playsinline', '');
    video.setAttribute('webkit-playsinline', '');
    if (!video.getAttribute('preload')) video.setAttribute('preload', 'none');
    if (video.hasAttribute('controls')) video.dataset.hadControls = '1';
    video.controls = false;

    var ui = document.createElement('div');
    ui.className = 'mp-ui';
    ui.innerHTML =
      '<button type="button" class="mp-big" aria-label="播放">' + lxIcon('play', 28) + '</button>' +
      '<div class="mp-bar-wrap">' +
        '<div class="mp-bar" role="slider" tabindex="0" aria-label="播放进度">' +
          '<span class="mp-buf"></span><span class="mp-done"></span><i class="mp-knob"></i>' +
        '</div>' +
      '</div>' +
      '<div class="mp-ctrl">' +
        '<button type="button" class="mp-play" aria-label="播放/暂停">' + lxIcon('play', 20) + '</button>' +
        '<span class="mp-time">0:00 / 0:00</span>' +
        '<span class="mp-flex"></span>' +
        '<button type="button" class="mp-speed" title="播放速度">1.0x</button>' +
        '<div class="mp-menu" hidden></div>' +
        '<button type="button" class="mp-mute" title="静音">' + lxIcon('volume-2', 16) + '</button>' +
        '<div class="mp-vol"><span class="mp-vol-done"></span></div>' +
        '<button type="button" class="mp-pip" title="画中画">' + lxIcon('picture-in-picture-2', 16) + '</button>' +
        '<button type="button" class="mp-full" title="全屏">' + lxIcon('maximize', 16) + '</button>' +
      '</div>';
    wrap.appendChild(ui);

    var big = ui.querySelector('.mp-big');
    var play = ui.querySelector('.mp-play');
    var bar = ui.querySelector('.mp-bar');
    var buf = ui.querySelector('.mp-buf');
    var done = ui.querySelector('.mp-done');
    var knob = ui.querySelector('.mp-knob');
    var time = ui.querySelector('.mp-time');
    var speedBtn = ui.querySelector('.mp-speed');
    var menu = ui.querySelector('.mp-menu');
    var mute = ui.querySelector('.mp-mute');
    var vol = ui.querySelector('.mp-vol');
    var volDone = ui.querySelector('.mp-vol-done');
    var pip = ui.querySelector('.mp-pip');
    var full = ui.querySelector('.mp-full');

    // 恢复上次的音量与倍速
    var savedVol = parseFloat(pref('vol'));
    video.volume = isFinite(savedVol) ? Math.min(1, Math.max(0, savedVol)) : 1;
    var savedRate = parseFloat(pref('rate'));
    if (SPEEDS.indexOf(savedRate) >= 0) video.playbackRate = savedRate;
    speedBtn.textContent = video.playbackRate.toFixed(1) + 'x';
    if (video.volume === 0) { video.muted = true; mute.innerHTML = lxIcon('volume-x', 16); }
    volDone.style.width = (video.muted ? 0 : video.volume * 100) + '%';

    function toggle() {
      if (video.paused) {
        var p = video.play();
        if (p && p.catch) p.catch(function () {});
      } else {
        video.pause();
      }
    }
    function syncBtn() {
      var playing = !video.paused && !video.ended;
      play.innerHTML = playing ? lxIcon('pause', 20) : lxIcon('play', 20);
      big.innerHTML = playing ? '' : lxIcon('play', 28);
      big.classList.toggle('on', !playing);
      wrap.classList.toggle('playing', playing);
    }
    function syncProgress() {
      var d = video.duration || 0;
      var pct = d ? (video.currentTime / d) * 100 : 0;
      done.style.width = pct + '%';
      knob.style.left = pct + '%';
      if (video.buffered && video.buffered.length && d) {
        buf.style.width = (video.buffered.end(video.buffered.length - 1) / d) * 100 + '%';
      }
      time.textContent = fmt(video.currentTime) + ' / ' + fmt(d);
      bar.setAttribute('aria-valuenow', Math.round(pct));
    }
    function seekByRatio(clientX) {
      var r = bar.getBoundingClientRect();
      var ratio = Math.min(1, Math.max(0, (clientX - r.left) / r.width));
      if (isFinite(video.duration)) video.currentTime = ratio * video.duration;
      syncProgress();
    }
    function loadMeta() {
      if (video.getAttribute('preload') === 'none') {
        video.setAttribute('preload', 'metadata');
        try { video.load(); } catch (e) {}
      }
    }

    big.addEventListener('click', function (e) { e.stopPropagation(); loadMeta(); toggle(); });
    play.addEventListener('click', function (e) { e.stopPropagation(); loadMeta(); toggle(); });
    video.addEventListener('click', function () { loadMeta(); toggle(); });
    video.addEventListener('dblclick', function () { toggleFull(); });

    // 进度条拖动
    var dragging = false;
    bar.addEventListener('mousedown', function (e) { dragging = true; seekByRatio(e.clientX); e.preventDefault(); });
    document.addEventListener('mousemove', function (e) { if (dragging) seekByRatio(e.clientX); });
    document.addEventListener('mouseup', function () { dragging = false; });
    bar.addEventListener('touchstart', function (e) { seekByRatio(e.touches[0].clientX); }, { passive: true });
    bar.addEventListener('touchmove', function (e) { seekByRatio(e.touches[0].clientX); e.preventDefault(); }, { passive: false });
    bar.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight') { video.currentTime = Math.min(video.duration || 0, video.currentTime + 5); e.preventDefault(); }
      if (e.key === 'ArrowLeft') { video.currentTime = Math.max(0, video.currentTime - 5); e.preventDefault(); }
    });

    // 倍速菜单
    menu.innerHTML = SPEEDS.map(function (s) {
      return '<button type="button" data-rate="' + s + '" class="' + (Math.abs(s - video.playbackRate) < 0.01 ? 'on' : '') + '">' + s.toFixed(2).replace(/0$/, '') + 'x</button>';
    }).join('');
    speedBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      menu.hidden = !menu.hidden;
    });
    menu.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-rate]');
      if (!b) return;
      var r = parseFloat(b.getAttribute('data-rate'));
      video.playbackRate = r;
      pref('rate', r);
      speedBtn.textContent = r.toFixed(1) + 'x';
      Array.prototype.forEach.call(menu.children, function (c) { c.classList.toggle('on', c === b); });
      menu.hidden = true;
    });
    document.addEventListener('click', function () { menu.hidden = true; });

    // 音量
    function setVolume(v) {
      video.volume = Math.min(1, Math.max(0, v));
      video.muted = video.volume === 0;
      mute.innerHTML = video.muted ? lxIcon('volume-x', 16) : (video.volume < 0.5 ? lxIcon('volume-1', 16) : lxIcon('volume-2', 16));
      volDone.style.width = video.volume * 100 + '%';
      pref('vol', video.volume.toFixed(2));
    }
    mute.addEventListener('click', function (e) {
      e.stopPropagation();
      video.muted = !video.muted;
      if (!video.muted && video.volume === 0) video.volume = 0.6;
      mute.innerHTML = video.muted ? lxIcon('volume-x', 16) : (video.volume < 0.5 ? lxIcon('volume-1', 16) : lxIcon('volume-2', 16));
      volDone.style.width = (video.muted ? 0 : video.volume * 100) + '%';
      pref('vol', (video.muted ? 0 : video.volume).toFixed(2));
    });
    vol.addEventListener('click', function (e) {
      e.stopPropagation();
      var r = vol.getBoundingClientRect();
      setVolume((e.clientX - r.left) / r.width);
    });

    // 画中画
    pip.addEventListener('click', function (e) {
      e.stopPropagation();
      if (document.pictureInPictureElement) { document.exitPictureInPicture(); return; }
      if (video.requestPictureInPicture) video.requestPictureInPicture().catch(function () {});
    });
    if (!document.pictureInPictureEnabled) pip.style.display = 'none';

    // 全屏
    function toggleFull() {
      if (document.fullscreenElement) { document.exitFullscreen(); return; }
      if (wrap.requestFullscreen) wrap.requestFullscreen().catch(function () {});
      else if (video.webkitEnterFullscreen) video.webkitEnterFullscreen();
    }
    full.addEventListener('click', function (e) { e.stopPropagation(); toggleFull(); });

    video.addEventListener('play', function () { loadMeta(); syncBtn(); });
    video.addEventListener('pause', syncBtn);
    video.addEventListener('ended', syncBtn);
    video.addEventListener('timeupdate', syncProgress);
    video.addEventListener('progress', syncProgress);
    video.addEventListener('loadedmetadata', syncProgress);
    video.addEventListener('volumechange', syncProgress);

    // 键盘（聚焦播放器时）
    wrap.tabIndex = -1;
    wrap.addEventListener('keydown', function (e) {
      var k = e.key;
      if (k === ' ' || k === 'k') { toggle(); e.preventDefault(); }
      else if (k === 'ArrowRight') { video.currentTime = Math.min(video.duration || 0, video.currentTime + 5); e.preventDefault(); }
      else if (k === 'ArrowLeft') { video.currentTime = Math.max(0, video.currentTime - 5); e.preventDefault(); }
      else if (k === 'ArrowUp') { setVolume(video.volume + 0.1); e.preventDefault(); }
      else if (k === 'ArrowDown') { setVolume(video.volume - 0.1); e.preventDefault(); }
      else if (k === 'm') { mute.click(); e.preventDefault(); }
      else if (k === 'f') { toggleFull(); e.preventDefault(); }
    });

    // 进入视野附近才预加载元数据（首屏更快）
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (en.isIntersecting) { loadMeta(); io.disconnect(); }
        });
      }, { rootMargin: '300px' });
      io.observe(wrap);
    }
    syncBtn();
    syncProgress();
  });
})();

/* ============================================================
   PWA：注册 / 新版本刷新 / 下拉刷新 / 在线离线提示
   ============================================================ */
(function () {
  if (document.body.getAttribute('data-pwa') === '0') return;
  var manifest = document.querySelector('link[rel="manifest"]');
  if (!manifest) return;
  var tipOn = document.body.getAttribute('data-pwa-tip') !== '0';
  var swUrl = manifest.getAttribute('href').replace(/manifest\.webmanifest.*$/, 'sw.js');
  var canSw = 'serviceWorker' in navigator;

  function bar(text, btnText, onClick, keep) {
    var el = document.getElementById('pwaUpdateBar');
    if (!el) {
      el = document.createElement('div');
      el.id = 'pwaUpdateBar';
      el.className = 'pwa-update';
      document.body.appendChild(el);
    }
    el.innerHTML = '<span>' + text + '</span>';
    if (btnText) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = btnText;
      b.addEventListener('click', onClick);
      el.appendChild(b);
    }
    var close = document.createElement('button');
    close.type = 'button';
    close.className = 'close';
    close.setAttribute('aria-label', '关闭');
    close.innerHTML = lxIcon('x', 16);
    close.addEventListener('click', function () { el.remove(); });
    el.appendChild(close);
    el.hidden = false;
    if (!keep) { setTimeout(function () { if (el.parentNode) el.remove(); }, 8000); }
  }

  if (canSw) {
    var reloading = false;
    navigator.serviceWorker.addEventListener('controllerchange', function () {
      if (reloading) return;
      // 新版本接管后自动刷新一次，保证看到的是最新页面
      if (sessionStorage.getItem('moyu_sw_reloaded') === '1') {
        sessionStorage.removeItem('moyu_sw_reloaded');
        return;
      }
      reloading = true;
      sessionStorage.setItem('moyu_sw_reloaded', '1');
      location.reload();
    });

    window.addEventListener('load', function () {
      navigator.serviceWorker.register(swUrl, { scope: swUrl.replace(/sw\.js.*$/, '') }).then(function (reg) {
        // 每次打开检查一次更新；页面重新可见时也检查
        reg.update().catch(function () {});
        document.addEventListener('visibilitychange', function () {
          if (!document.hidden) reg.update().catch(function () {});
        });
        setInterval(function () { reg.update().catch(function () {}); }, 60 * 60 * 1000);

        reg.addEventListener('updatefound', function () {
          var nw = reg.installing;
          if (!nw) return;
          nw.addEventListener('statechange', function () {
            if (nw.state === 'installed' && navigator.serviceWorker.controller) {
              if (!tipOn) { nw.postMessage('SKIP_WAITING'); return; }
              bar('发现新版本，刷新后生效', '立即刷新', function () {
                sessionStorage.removeItem('moyu_sw_reloaded');
                nw.postMessage('SKIP_WAITING');
                setTimeout(function () { location.reload(); }, 600);
              }, true);
            }
          });
        });
      }).catch(function () {});
    });
  }

  // 在线 / 离线提示
  function netBar(online) {
    if (online) {
      var old = document.getElementById('pwaNetBar');
      if (old) old.remove();
      return;
    }
    var el = document.createElement('div');
    el.id = 'pwaNetBar';
    el.className = 'pwa-net';
    el.textContent = '当前没有网络，显示的是缓存内容';
    document.body.appendChild(el);
  }
  window.addEventListener('offline', function () { netBar(false); });
  window.addEventListener('online', function () { netBar(true); bar('网络已恢复', '刷新', function () { location.reload(); }); });
  if (!navigator.onLine) netBar(false);

  // 移动端下拉刷新（在页面顶部往下拉）
  (function () {
    if (!('ontouchstart' in window)) return;
    if (document.body.getAttribute('data-pull-refresh') === '0') return;
    var startY = 0, pulling = false, el = null;
    function indicator(on, text) {
      if (!el) {
        el = document.createElement('div');
        el.className = 'pwa-pull';
        document.body.appendChild(el);
      }
      el.textContent = text || '下拉刷新';
      el.classList.toggle('on', !!on);
    }
    document.addEventListener('touchstart', function (e) {
      if (window.scrollY > 4 || e.touches.length !== 1) { pulling = false; return; }
      startY = e.touches[0].clientY;
      pulling = true;
    }, { passive: true });
    document.addEventListener('touchmove', function (e) {
      if (!pulling) return;
      var dy = e.touches[0].clientY - startY;
      if (dy > 12) { indicator(true, dy > 70 ? '松开刷新' : '下拉刷新'); }
    }, { passive: true });
    document.addEventListener('touchend', function (e) {
      if (!pulling) return;
      pulling = false;
      var dy = (e.changedTouches[0].clientY - startY);
      if (dy > 70) {
        indicator(true, '正在刷新…');
        setTimeout(function () { location.reload(); }, 150);
      } else {
        if (el) el.classList.remove('on');
      }
    }, { passive: true });
  })();
})();

/* ================= 省流模式：平时不打扰，弱网才出现 ================= */
(function () {
  var cfg = window.__MOYU_LITE__;
  if (!cfg) return;
  var sw = document.getElementById('liteSwitch');
  var liteInfo = document.getElementById('liteInfo');
  var liteInfoOpen = document.getElementById('liteInfoOpen');
  var liteToggle = liteInfo ? liteInfo.querySelector('[data-lite-toggle]') : null;

  function showSwitch() {
    if (sw) sw.hidden = false;
  }
  function hideSwitch() {
    if (sw) sw.hidden = true;
  }

  // 只有已经开启省流时才常驻；平常保持隐藏，页面打开不会先冒出一个“省流模式”
  if (cfg.on) showSwitch(); else hideSwitch();

  // 切换后刷新会丢提示，用 sessionStorage 带一条一次性说明，避免“点了没感觉”
  try {
    var liteToast = sessionStorage.getItem('moyu_lite_toast');
    if (liteToast) {
      sessionStorage.removeItem('moyu_lite_toast');
      var tEl = document.createElement('div');
      tEl.className = 'toast show';
      tEl.textContent = liteToast;
      document.body.appendChild(tEl);
      setTimeout(function () { tEl.classList.remove('show'); }, 2600);
    }
  } catch (err) {}

  function setLite(on, thenReload) {
    fetch(cfg.api + '?on=' + (on ? '1' : '0'), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.ok) {
          if (thenReload) location.reload();
          return;
        }
        try {
          sessionStorage.setItem('moyu_lite_toast', on
            ? '已开启省流模式：封面大图和远程头像不再加载'
            : '已恢复完整模式：封面大图和头像恢复加载');
        } catch (err) {}
        if (thenReload) location.reload();
      })
      .catch(function () { if (thenReload) location.reload(); });
  }

  if (sw) {
    sw.addEventListener('click', function () {
      setLite(!cfg.on, true);
    });
  }

  // 省流说明：告诉访客到底省了什么、什么不受影响，避免“点了没感觉”
  if (liteInfo && liteInfoOpen) {
    var openInfo = function () {
      if (liteToggle) {
        liteToggle.textContent = cfg.on ? '恢复完整模式' : '开启省流模式';
      }
      liteInfo.hidden = false;
      document.documentElement.style.overflow = 'hidden';
    };
    var closeInfo = function () {
      if (liteInfo.hidden) return;
      liteInfo.hidden = true;
      document.documentElement.style.overflow = '';
    };
    liteInfoOpen.addEventListener('click', openInfo);
    if (liteToggle) {
      liteToggle.addEventListener('click', function () {
        setLite(!cfg.on, true);
      });
    }
    liteInfo.addEventListener('click', function (e) {
      if (e.target.closest && e.target.closest('[data-lite-close]')) closeInfo();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeInfo();
    });
  }

  // 用户已经手动选过就永不再打扰；已开启省流的页面由上面的开关负责关闭
  var decided = false;
  try { decided = localStorage.getItem('moyu_lite_decided') === '1'; } catch (err) {}
  if (decided || cfg.on) return;

  // 1) 浏览器网络信息：只有确实弱网才显示入口，4G/宽带默认完全不出现
  var c = navigator.connection || navigator.mozConnection || navigator.webkitConnection || null;
  var saveData = !!(c && c.saveData === true);
  var et = (c && c.effectiveType) ? String(c.effectiveType) : '';
  var rtt = (c && typeof c.rtt === 'number') ? c.rtt : null;
  var downlink = (c && typeof c.downlink === 'number') ? c.downlink : null;
  var slow = false;

  if (saveData) slow = true;
  if (/^(slow-2g|2g)$/.test(et)) slow = true;
  if (et === '3g' && ((rtt !== null && rtt >= 400) || (downlink !== null && downlink > 0 && downlink < 1))) slow = true;
  if (rtt !== null && rtt >= 800) slow = true;
  if (downlink !== null && downlink > 0 && downlink < 0.5) slow = true;

  // 4G 且速率/延迟正常：直接当作快网，不探测、不显示任何省流 UI
  var knownFast = !saveData && et === '4g'
    && (downlink === null || downlink >= 1.5)
    && (rtt === null || rtt < 300);
  if (knownFast) {
    hideSwitch();
    return;
  }

  function showBar() {
    if (document.getElementById('weaknetBar')) return;
    var bar = document.createElement('div');
    bar.className = 'weaknet-bar';
    bar.id = 'weaknetBar';
    bar.innerHTML = '<span class="wn-txt">当前网络较慢，可切换到<b>省流副本</b>：不加载封面大图与远程头像，打开更快。</span>' +
      '<button type="button" class="wn-yes">开启省流模式</button>' +
      '<button type="button" class="wn-no">完整模式</button>';
    document.body.appendChild(bar);
    bar.querySelector('.wn-yes').addEventListener('click', function () {
      try { localStorage.setItem('moyu_lite_decided', '1'); } catch (err) {}
      setLite(true, true);
    });
    bar.querySelector('.wn-no').addEventListener('click', function () {
      try { localStorage.setItem('moyu_lite_decided', '1'); } catch (err) {}
      bar.remove();
    });
  }

  function reactSlow() {
    if (cfg.on || !slow) return;
    if (cfg.prompt && cfg.auto) {
      setLite(true, true);
      return;
    }
    if (cfg.prompt) {
      showBar();
      return;
    }
    // 没开弱网提示时，只在确实弱网时露出一个小开关，不弹窗
    showSwitch();
  }

  if (slow) {
    setTimeout(reactSlow, 500);
    return;
  }

  // 2) 浏览器不提供网络信息时才做一次静默探测；有 4G/速率数据就不探测，避免快网误判
  if (c && (et || rtt !== null || downlink !== null)) return;

  var probed = false;
  function probe() {
    if (probed || !cfg.probe) return;
    probed = true;
    var t0 = (window.performance && performance.now) ? performance.now() : Date.now();
    fetch(cfg.probe + '?probe=' + Date.now(), { cache: 'no-store', credentials: 'same-origin' })
      .then(function () {
        var ms = ((window.performance && performance.now) ? performance.now() : Date.now()) - t0;
        // 2.2 秒才认定弱网；一次普通抖动不打扰用户
        if (ms > 2200) {
          slow = true;
          reactSlow();
        }
      })
      .catch(function () { /* 探测失败不打扰用户 */ });
  }
  if (document.readyState === 'complete') {
    setTimeout(probe, 900);
  } else {
    window.addEventListener('load', function () { setTimeout(probe, 900); }, { once: true });
  }
})();

/* 个人中心：选头像后本地预览并自动提交，2MB / 类型前端先拦一道 */
(function () {
  var input = document.querySelector('[data-avatar-input]');
  if (!input) return;
  input.addEventListener('change', function () {
    var f = input.files && input.files[0];
    if (!f) return;
    if (!/^image\/(jpeg|png|webp|gif)$/.test(f.type)) {
      alert('头像只支持 jpg / png / webp / gif');
      input.value = '';
      return;
    }
    if (f.size > 2 * 1024 * 1024) {
      alert('头像不能超过 2 MB，请先压缩');
      input.value = '';
      return;
    }
    var img = document.getElementById('avatarPreview');
    if (img && window.FileReader) {
      var r = new FileReader();
      r.onload = function (e) { img.src = e.target.result; };
      r.readAsDataURL(f);
    }
    var form = input.closest('form');
    if (form) form.submit();
  });
})();

/* Cookie 合规提示：接受 / 仅必要 / 撤回选择 */
(function () {
  function getCookie(name) {
    var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([.*+?^${}()|[\]\\])/g, '\\$1') + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : '';
  }
  var closedThisVisit = false;
  try { closedThisVisit = sessionStorage.getItem('moyu_cookie_closed') === '1'; } catch (err) {}
  var savedConsent = getCookie('moyu_cookie_consent');
  if (savedConsent === 'accepted' || savedConsent === 'rejected') {
    document.documentElement.setAttribute('data-cookie-consent', savedConsent);
    var savedBanner = document.getElementById('cookieBanner');
    if (savedBanner) savedBanner.parentNode.removeChild(savedBanner);
  } else if (closedThisVisit) {
    var closedBanner = document.getElementById('cookieBanner');
    if (closedBanner) closedBanner.parentNode.removeChild(closedBanner);
  }
  // 政策页可能被整页缓存，当前选择以浏览器 Cookie 为准，每次都用 JS 校正
  var savedCurrent = document.getElementById('cookieCurrent');
  if (savedCurrent) {
    savedCurrent.textContent = savedConsent === 'accepted' ? '当前选择：接受全部'
      : (savedConsent === 'rejected' ? '当前选择：仅必要 Cookie' : '当前还没有选择');
  }
  function setCookie(name, value, days) {
    var d = new Date();
    d.setTime(d.getTime() + days * 864e5);
    var secure = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = name + '=' + encodeURIComponent(value) + '; expires=' + d.toUTCString() + '; path=/; SameSite=Lax' + secure;
  }
  function delCookie(name) {
    document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/; SameSite=Lax';
  }
  function applyChoice(value, days) {
    setCookie('moyu_cookie_consent', value, days || 180);
    document.documentElement.setAttribute('data-cookie-consent', value);
    window.MOYU_COOKIE_CONSENT = value;
    var banner = document.getElementById('cookieBanner');
    if (banner) banner.remove();
    var cur = document.getElementById('cookieCurrent');
    if (cur) cur.textContent = value === 'accepted' ? '当前选择：接受全部' : '当前选择：仅必要 Cookie';
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-cookie]') : null;
    if (!btn) return;
    var value = btn.getAttribute('data-cookie');
    var box = btn.closest('[data-cookie-days]') || document.getElementById('cookieBanner');
    var days = box ? parseInt(box.getAttribute('data-days'), 10) || 180 : 180;
    if (value === 'reset') {
      delCookie('moyu_cookie_consent');
      try { sessionStorage.removeItem('moyu_cookie_closed'); } catch (err) {}
      location.reload();
      return;
    }
    // 右上角 ×：本次访问先不选，会话内不再弹；不写入同意 Cookie，政策页仍显示「还没有选择」
    if (value === 'close') {
      try { sessionStorage.setItem('moyu_cookie_closed', '1'); } catch (err) {}
      var closeBanner = document.getElementById('cookieBanner');
      if (closeBanner) closeBanner.remove();
      return;
    }
    if (value !== 'accepted' && value !== 'rejected') return;
    applyChoice(value, days);
  });
})();

/* 隐私政策弹窗：页脚入口打开，ESC / 背景 / 按钮关闭；打开时锁滚动 */
(function () {
  var layer = document.getElementById('privacyLayer');
  if (!layer) return;
  var dialog = layer.querySelector('.privacy-dialog');
  var lastFocus = null;
  function open() {
    lastFocus = document.activeElement;
    layer.hidden = false;
    document.documentElement.style.overflow = 'hidden';
    var close = layer.querySelector('.privacy-close');
    if (close) close.focus();
  }
  function close() {
    if (layer.hidden) return;
    layer.hidden = true;
    document.documentElement.style.overflow = '';
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  function persistConsent() {
    try {
      var m = document.cookie.match(/(?:^|; )moyu_cookie_consent=([^;]*)/);
      if (m && m[1]) return; // 已经选过「仅必要」就不覆盖
      var days = parseInt(layer.getAttribute('data-days'), 10) || 180;
      var d = new Date();
      d.setTime(d.getTime() + days * 864e5);
      var secure = location.protocol === 'https:' ? '; Secure' : '';
      document.cookie = 'moyu_cookie_consent=accepted; expires=' + d.toUTCString() + '; path=/; SameSite=Lax' + secure;
      document.documentElement.setAttribute('data-cookie-consent', 'accepted');
      var banner = document.getElementById('cookieBanner');
      if (banner) banner.remove();
    } catch (err) {}
  }
  document.addEventListener('click', function (e) {
    var trigger = e.target.closest ? e.target.closest('[data-privacy-open]') : null;
    if (trigger) { e.preventDefault(); open(); return; }
    if (e.target.closest && e.target.closest('[data-privacy-accept]')) {
      e.preventDefault(); persistConsent(); close(); return;
    }
    if (e.target.closest && e.target.closest('[data-privacy-close]')) { e.preventDefault(); close(); }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape' || layer.hidden) return;
    close();
  });
  // 焦点留在弹窗内，避免键盘/Tab 跑到背后的页面
  layer.addEventListener('keydown', function (e) {
    if (e.key !== 'Tab' || !dialog) return;
    var nodes = dialog.querySelectorAll('button,[href],input,select,textarea,[tabindex]:not([tabindex="-1"])');
    if (!nodes.length) return;
    var first = nodes[0], last = nodes[nodes.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  });
})();
