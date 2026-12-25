<?php
/** 后台在线客服：左侧会话列表，右侧对话 + 回复，5 秒轮询 */
Chat::ensure();
Chat::touchAdmin();

if (is_post()) {
    if (!Security::csrfCheck()) {
        flash('error', t('页面已过期，请刷新后重试'));
        redirect(admin_url('p=chat'));
    }
    $cid = (int)post_val('conv_id');
    $conv = $cid ? DB::one('SELECT * FROM ' . DB::table('chat_conversations') . ' WHERE id=?', array($cid)) : null;
    if (!$conv) {
        flash('error', t('会话不存在'));
        redirect(admin_url('p=chat'));
    }
    $content = post_val('content');
    if (trim($content) === '') {
        flash('error', t('回复内容不能为空'));
    } else {
        Chat::addMessage($cid, 'admin', $content);
        Chat::markRead($cid, 'admin');
        audit('回复客服消息', mb_substr($content, 0, 80), 'chat#' . $cid);
        flash('success', t('已回复'));
    }
    redirect(admin_url('p=chat&c=' . $cid));
}

$convs = DB::all('SELECT c.*,
        (SELECT COUNT(*) FROM ' . DB::table('chat_messages') . ' m WHERE m.conv_id=c.id AND m.sender=\'user\' AND m.read_admin=0) AS unread,
        (SELECT COUNT(*) FROM ' . DB::table('chat_messages') . ' m2 WHERE m2.conv_id=c.id) AS total,
        (SELECT content FROM ' . DB::table('chat_messages') . ' m3 WHERE m3.conv_id=c.id ORDER BY m3.id DESC LIMIT 1) AS last_msg
    FROM ' . DB::table('chat_conversations') . ' c
    ORDER BY c.last_at DESC LIMIT 200');

$cid = (int)get_val('c');
if (!$cid && $convs) {
    $cid = (int)$convs[0]['id'];
}
$cur = null;
foreach ($convs as $c) {
    if ((int)$c['id'] === $cid) {
        $cur = $c;
    }
}
$msgs = $cur ? DB::all('SELECT * FROM ' . DB::table('chat_messages') . ' WHERE conv_id=? ORDER BY id ASC LIMIT 500', array($cid)) : array();
if ($cur) {
    Chat::markRead($cid, 'admin');
}
$online = Chat::adminOnline();
?>
<div class="two-col" style="grid-template-columns:320px 1fr;align-items:start">
  <div class="card" style="padding:0;overflow:hidden">
    <div class="card-head" style="padding:14px 16px;margin:0">
      <h2><?php echo t('会话列表'); ?></h2>
      <span class="pill <?php echo $online ? 'green' : ''; ?>"><?php echo $online ? t('在线') : t('离线'); ?></span>
    </div>
    <div style="max-height:70vh;overflow:auto">
      <?php if (!$convs): ?>
        <div class="hint" style="padding:16px"><?php echo t('还没有访客留言。右下角气泡就是访客入口，把这个页面保持打开即视为在线。'); ?></div>
      <?php endif; ?>
      <?php foreach ($convs as $c): ?>
        <a href="<?php echo e(admin_url('p=chat&c=' . $c['id'])); ?>"
           style="display:block;padding:11px 14px;border-bottom:1px solid var(--line);text-decoration:none;background:<?php echo (int)$c['id'] === $cid ? 'rgba(37,99,235,.07)' : 'transparent'; ?>">
          <div style="display:flex;justify-content:space-between;gap:8px;align-items:center">
            <strong style="font-size:13.5px"><?php echo e($c['name'] !== '' ? $c['name'] : t('访客')); ?><?php echo $c['user_id'] ? ' · ' . t('会员') : ''; ?></strong>
            <?php if ((int)$c['unread'] > 0): ?><span class="pill orange"><?php echo (int)$c['unread']; ?></span><?php endif; ?>
          </div>
          <div class="muted" style="font-size:12px;margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo e(mb_substr((string)$c['last_msg'], 0, 40)); ?></div>
          <div class="muted" style="font-size:11.5px;margin-top:3px"><?php echo e($c['last_at']); ?> · <?php echo (int)$c['total']; ?> <?php echo t('条'); ?></div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card" style="padding:0;overflow:hidden">
    <?php if (!$cur): ?>
      <div class="hint" style="padding:24px"><?php echo t('选择左侧会话开始回复。'); ?></div>
    <?php else: ?>
      <div class="card-head" style="padding:14px 16px;margin:0">
        <h2><?php echo e($cur['name'] !== '' ? $cur['name'] : t('访客')); ?></h2>
        <span class="hint">
          <?php if ($cur['contact'] !== ''): ?><?php echo e($cur['contact']); ?> · <?php endif; ?>
          <?php echo e($cur['ip']); ?> · <?php echo e($cur['created_at']); ?>
        </span>
      </div>
      <div id="chatBox" style="height:56vh;overflow:auto;padding:16px;background:#f8fafc">
        <?php foreach ($msgs as $m): ?>
          <div class="cmsg <?php echo $m['sender'] === 'admin' ? 'me' : 'you'; ?>" data-id="<?php echo (int)$m['id']; ?>">
            <div class="bubble"><?php echo nl2br(e($m['content'])); ?></div>
            <div class="t"><?php echo e($m['created_at']); ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <form method="post" style="padding:12px 16px;border-top:1px solid var(--line);display:flex;gap:8px">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="conv_id" value="<?php echo (int)$cid; ?>">
        <input type="text" name="content" placeholder="<?php echo t('输入回复，回车发送'); ?>" autocomplete="off" style="flex:1" required>
        <button class="btn primary" type="submit"><?php echo t('发送'); ?></button>
      </form>
    <?php endif; ?>
  </div>
</div>

<script>
(function () {
  var box = document.getElementById('chatBox');
  if (!box) return;
  var cid = <?php echo (int)$cid; ?>;
  var last = 0;
  Array.prototype.forEach.call(box.querySelectorAll('.cmsg'), function (el) {
    last = Math.max(last, parseInt(el.getAttribute('data-id'), 10) || 0);
  });
  function scrollBottom() { box.scrollTop = box.scrollHeight; }
  scrollBottom();
  function poll() {
    fetch('<?php echo admin_url('p=chat&ajax=chat-poll&c=' . (int)$cid); ?>&since=' + last, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.ok) return;
        (res.messages || []).forEach(function (m) {
          var d = document.createElement('div');
          d.className = 'cmsg ' + (m.sender === 'admin' ? 'me' : 'you');
          d.setAttribute('data-id', m.id);
          var b = document.createElement('div');
          b.className = 'bubble';
          b.textContent = m.content;
          var t = document.createElement('div');
          t.className = 't';
          t.textContent = m.created_at;
          d.appendChild(b); d.appendChild(t);
          box.appendChild(d);
          last = Math.max(last, parseInt(m.id, 10) || 0);
          scrollBottom();
        });
      })
      .catch(function () {});
  }
  setInterval(poll, 5000);
})();
</script>
