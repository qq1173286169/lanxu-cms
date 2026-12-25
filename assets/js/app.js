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

  // PWA
  if ('serviceWorker' in navigator) {
    var pwaEnabled = document.querySelector('meta[name="pwa-enabled"]');
    if (pwaEnabled && pwaEnabled.getAttribute('content') === '1') {
      window.addEventListener('load', function () {
        navigator.serviceWorker.register('/sw.js').catch(function () {});
      });
    }
  }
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
})();
