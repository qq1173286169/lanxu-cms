<?php
/** 页脚附加信息（性能条、PWA 开关、在线客服），由后台开关控制 */
echo perf_footer();
?>
<?php if (!opt_bool('pwa_enable')): ?><script>document.body.setAttribute('data-pwa','0');</script><?php endif; ?>
<?php if (!opt_bool('pwa_update_tip', true)): ?><script>document.body.setAttribute('data-pwa-tip','0');</script><?php endif; ?>
<?php if (!opt_bool('pwa_pull_refresh', true)): ?><script>document.body.setAttribute('data-pull-refresh','0');</script><?php endif; ?>
<?php if (opt_bool('lite_enable', true)): ?>
<button class="lite-switch<?php echo lite_active() ? ' on' : ''; ?>" id="liteSwitch" type="button" title="<?php echo t('省流模式：不加载封面大图，弱网下更快打开'); ?>">
  <span class="dot"></span><span class="txt"><?php echo lite_active() ? t('省流模式 · 开') : t('省流模式'); ?></span>
</button>
<script>
window.__MOYU_LITE__ = {
  on: <?php echo lite_active() ? 'true' : 'false'; ?>,
  weaknet: <?php echo opt_bool('weaknet_enable', true) ? 'true' : 'false'; ?>,
  auto: <?php echo opt_bool('lite_auto', false) ? 'true' : 'false'; ?>,
  api: <?php echo json_encode(site_url('/api/lite'), JSON_UNESCAPED_UNICODE); ?>,
  probe: <?php echo json_encode(asset('/assets/img/favicon.svg'), JSON_UNESCAPED_UNICODE); ?>
};
</script>
<?php endif; ?>
<?php
/* ---------------- 违法和不良信息举报入口（合规） ---------------- */
if (opt_bool('report_enable', true)):
    $__rm = trim((string)opt('report_email'));
    if ($__rm === '') {
        $__rm = trim((string)opt('contact_email'));
    }
    if ($__rm === '') {
        $__rm = 'report@' . (parse_url(site_url('/'), PHP_URL_HOST) ?: 'example.com');
    }
    $__url = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/';
?>
<div class="report-link">
  <a href="mailto:<?php echo e($__rm); ?>?subject=<?php echo rawurlencode(t('违法和不良信息举报')); ?>&body=<?php echo rawurlencode(t('举报页面：') . site_url($__url) . "\n" . t('请描述问题：')); ?>"><?php echo t('违法和不良信息举报'); ?></a>
  <span>·</span>
  <a href="https://www.12377.cn" target="_blank" rel="noopener nofollow">12377</a>
</div>
<?php endif; ?>
<?php
/* ---------------- 在线客服（访客端） ---------------- */
if (opt_bool('chat_enable', true)):
    $__online = class_exists('Chat') ? Chat::adminOnline() : false;
    $__me = Auth::check() ? Auth::user() : null;
?>
<div class="chat-widget" id="chatWidget" data-online="<?php echo $__online ? '1' : '0'; ?>">
  <button class="chat-fab" id="chatFab" type="button" aria-label="<?php echo t('在线客服'); ?>">
    <span class="chat-fab-icon">💬</span>
    <span class="chat-fab-tip"><?php echo t('在线客服'); ?></span>
  </button>
  <section class="chat-panel" id="chatPanel" hidden>
    <header class="chat-head">
      <div>
        <strong><?php echo e(opt('site_name')); ?></strong>
        <span class="chat-state" id="chatState"><?php echo $__online ? t('在线，马上回复') : t('当前不在线，可留言'); ?></span>
      </div>
      <button type="button" class="chat-close" id="chatClose" aria-label="<?php echo t('关闭'); ?>">×</button>
    </header>
    <div class="chat-log" id="chatLog">
      <div class="chat-msg them"><div class="chat-bubble"><?php echo e(opt('chat_welcome', t('你好，请问有什么可以帮你？'))); ?></div></div>
      <div class="chat-hint" id="chatHint"><?php echo t('服务时间：%s', array(opt('chat_worktime', ''))); ?></div>
    </div>
    <div class="chat-quick" id="chatQuickV">
      <?php foreach (array(t('怎么投稿？'), t('能转载文章吗？'), t('广告合作怎么联系？'), t('网站打不开怎么办？')) as $__q): ?>
        <button type="button" class="pill" data-q="<?php echo e($__q); ?>"><?php echo e($__q); ?></button>
      <?php endforeach; ?>
    </div>
    <form class="chat-form" id="chatForm" autocomplete="off">
      <div class="chat-fields" id="chatFields" <?php echo $__me ? 'hidden' : ''; ?>>
        <input type="text" name="name" maxlength="60" placeholder="<?php echo t('你的称呼（选填）'); ?>" value="<?php echo $__me ? e($__me['nickname'] !== '' ? $__me['nickname'] : $__me['username']) : ''; ?>">
        <input type="text" name="contact" maxlength="120" placeholder="<?php echo t('邮箱/微信/QQ（选填，方便回复你）'); ?>" value="<?php echo $__me ? e($__me['email']) : ''; ?>">
      </div>
      <div class="chat-input">
        <textarea name="content" rows="1" maxlength="1000" placeholder="<?php echo $__online ? t('输入消息，回车发送') : t('留下你的问题与联系方式，站长看到会回复'); ?>" required></textarea>
        <button type="submit" class="chat-send" aria-label="<?php echo t('发送'); ?>">➤</button>
      </div>
      <div class="chat-tip" id="chatTip"></div>
    </form>
  </section>
</div>
<script>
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
  var api = <?php echo json_encode(site_url('/api/chat'), JSON_UNESCAPED_UNICODE); ?>;
  var token = <?php echo json_encode(Security::csrfToken()); ?>;
  var lastId = 0;
  var polling = null;
  var T = {
    online: <?php echo json_encode(t('在线，马上回复'), JSON_UNESCAPED_UNICODE); ?>,
    offline: <?php echo json_encode(t('当前不在线，可留言'), JSON_UNESCAPED_UNICODE); ?>,
    sending: <?php echo json_encode(t('发送中…'), JSON_UNESCAPED_UNICODE); ?>,
    fail: <?php echo json_encode(t('发送失败，请稍后再试'), JSON_UNESCAPED_UNICODE); ?>,
    neterr: <?php echo json_encode(t('网络错误，请稍后再试'), JSON_UNESCAPED_UNICODE); ?>
  };

  function scroll() { log.scrollTop = log.scrollHeight; }
  function bubble(sender, text) {
    var wrap = document.createElement('div');
    wrap.className = 'chat-msg ' + (sender === 'admin' ? 'them' : 'me');
    var b = document.createElement('div');
    b.className = 'chat-bubble';
    b.textContent = text;
    wrap.appendChild(b);
    log.appendChild(wrap);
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
        (res.messages || []).forEach(function (m) {
          bubble(m.sender, m.content);
          lastId = Math.max(lastId, parseInt(m.id, 10) || 0);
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
          (res.messages || []).forEach(function (m) {
            bubble(m.sender, m.content);
            lastId = Math.max(lastId, parseInt(m.id, 10) || 0);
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
        bubble('user', text);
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
  form.content.addEventListener('input', function () {
    this.style.height = 'auto';
    this.style.height = Math.min(110, this.scrollHeight) + 'px';
  });
})();
</script>
<?php endif; ?>
