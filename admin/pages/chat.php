<?php
/** 后台在线客服：左侧会话列表，右侧对话 + 回复，5 秒轮询 */
Chat::ensure();
Chat::touchAdmin();

if (is_post() && post_val('act') === 'blockip') {
    if (!Security::csrfCheck() || !Auth::isSuper()) {
        flash('error', t('没有权限或页面已过期'));
        redirect(admin_url('p=chat'));
    }
    $ip = (string)post_val('ip');
    if (Chat::blockIp($ip)) {
        audit('拉黑客服IP', $ip, 'chat');
        flash('success', t('已拉黑 %s，该 IP 将无法继续发送客服消息', array($ip)));
    } else {
        flash('error', t('IP 不合法'));
    }
    redirect(admin_url('p=chat&c=' . (int)post_val('conv_id')));
}

if (is_post() && post_val('act') === 'unblockip') {
    if (!Security::csrfCheck() || !Auth::isSuper()) {
        flash('error', t('没有权限或页面已过期'));
        redirect(admin_url('p=chat'));
    }
    $ip = (string)post_val('ip');
    if (Chat::unblockIp($ip)) {
        audit('解除拉黑客服IP', $ip, 'chat');
        flash('success', t('已解除对 %s 的限制，对方可以重新发送客服消息', array($ip)));
    } else {
        flash('error', t('IP 不合法'));
    }
    redirect(admin_url('p=chat&c=' . (int)post_val('conv_id')));
}

if (is_post() && post_val('act') === 'delimg') {
    if (!Security::csrfCheck()) {
        flash('error', t('页面已过期，请刷新后重试'));
        redirect(admin_url('p=chat'));
    }
    if (!Auth::isSuper()) {
        flash('error', t('只有站长可以删除客服图片'));
        redirect(admin_url('p=chat'));
    }
    $img = (string)post_val('img');
    // 只允许删除 uploads/chat 下的图片，防止路径穿越
    if (preg_match('#^/uploads/chat/[A-Za-z0-9_\-/\.]+\.(?:jpg|jpeg|png|gif|webp)$#i', $img)) {
        $abs = ROOT . $img;
        if (is_file($abs)) {
            @unlink($abs);
        }
        DB::run('UPDATE ' . DB::table('chat_messages') . ' SET content=? WHERE content=?', array('[图片已删除]', '[img]' . $img . '[/img]'));
        audit('删除客服图片', $img, 'chat');
        flash('success', t('图片已删除'));
    } else {
        flash('error', t('图片地址不合法'));
    }
    redirect(admin_url('p=chat&c=' . (int)post_val('conv_id')));
}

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
          <?php if (Auth::isSuper() && $cur['ip'] !== '' && !Chat::isBlocked($cur['ip'])): ?>
            <form method="post" style="display:inline;margin-left:8px" onsubmit="return confirm('拉黑这个 IP？对方将无法再发送客服消息（包括轮询）。')">
              <?php echo Security::csrfField(); ?>
              <input type="hidden" name="act" value="blockip">
              <input type="hidden" name="conv_id" value="<?php echo (int)$cid; ?>">
              <input type="hidden" name="ip" value="<?php echo e($cur['ip']); ?>">
              <button class="btn small danger" type="submit"><?php echo t('拉黑此 IP'); ?></button>
            </form>
          <?php elseif (Auth::isSuper() && Chat::isBlocked($cur['ip'])): ?>
            <span class="pill"><?php echo t('该 IP 已被拉黑'); ?></span>
            <form method="post" style="display:inline;margin-left:8px" onsubmit="return confirm('解除这个 IP 的拉黑？解除后对方可以继续发送消息。')">
              <?php echo Security::csrfField(); ?>
              <input type="hidden" name="act" value="unblockip">
              <input type="hidden" name="conv_id" value="<?php echo (int)$cid; ?>">
              <input type="hidden" name="ip" value="<?php echo e($cur['ip']); ?>">
              <button class="btn small" type="submit"><?php echo t('解除拉黑'); ?></button>
            </form>
          <?php endif; ?>
        </span>
      </div>
      <div id="chatBox" style="height:56vh;overflow:auto;padding:16px;background:#f8fafc">
        <?php foreach ($msgs as $m): ?>
          <?php $__img = Chat::imageOf($m['content']); ?>
          <div class="cmsg <?php echo $m['sender'] === 'admin' ? 'me' : 'you'; ?>" data-id="<?php echo (int)$m['id']; ?>">
            <div class="bubble">
              <?php if ($__img !== ''): ?>
                <a href="<?php echo e(upload_url($__img)); ?>" target="_blank" rel="noopener"><img src="<?php echo e(upload_url($__img)); ?>" alt="" style="max-width:220px;max-height:220px;border-radius:8px;display:block"></a>
                <?php if (Auth::isSuper()): ?>
                  <form method="post" style="margin-top:4px">
                    <?php echo Security::csrfField(); ?>
                    <input type="hidden" name="act" value="delimg">
                    <input type="hidden" name="conv_id" value="<?php echo (int)$cid; ?>">
                    <input type="hidden" name="img" value="<?php echo e($__img); ?>">
                    <button class="btn small" type="submit" onclick="return confirm('删除这张图片？消息会显示为「图片已删除」')"><?php echo t('删除图片'); ?></button>
                  </form>
                <?php endif; ?>
              <?php elseif (trim((string)$m['content']) === '[图片已删除]'): ?>
                <span class="muted">[<?php echo t('图片已删除'); ?>]</span>
              <?php else: ?>
                <?php echo nl2br(e($m['content'])); ?>
              <?php endif; ?>
            </div>
            <div class="t"><?php echo e($m['created_at']); ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="chat-quick" id="chatQuick">
        <?php foreach (array('你好，在的，请说～', '收到，我看下稍后回复你', '可以发下截图或链接吗？', '这个功能在后台「设置」里可以开关', '已处理好了，你再刷新试试') as $__q): ?>
          <button type="button" class="pill" data-q="<?php echo e($__q); ?>"><?php echo e($__q); ?></button>
        <?php endforeach; ?>
      </div>
      <form method="post" id="chatForm" style="padding:12px 16px;border-top:1px solid var(--line);display:flex;gap:8px;align-items:flex-end">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="conv_id" value="<?php echo (int)$cid; ?>">
        <textarea name="content" id="chatInput" rows="2" placeholder="<?php echo t('输入回复，Enter 发送，Shift+Enter 换行'); ?>" style="flex:1;resize:vertical" required></textarea>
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
          var mm = /^\[img\](\/uploads\/chat\/[A-Za-z0-9_\-\/\.]+\.(?:jpg|jpeg|png|gif|webp))\[\/img\]$/i.exec((m.content || '').trim());
          if (mm) {
            var im = document.createElement('img');
            im.src = mm[1];
            im.alt = '';
            im.style.cssText = 'max-width:220px;max-height:220px;border-radius:8px;display:block';
            b.appendChild(im);
          } else {
            b.textContent = m.content;
          }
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

  /* 快捷回复：点一下填入输入框，光标定位末尾 */
  var qs = document.getElementById('chatQuick');
  var input = document.getElementById('chatInput');
  if (qs && input) {
    qs.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-q]');
      if (!b) return;
      input.value = b.getAttribute('data-q');
      input.focus();
    });
  }
  /* Enter 发送，Shift+Enter 换行 */
  if (input) {
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        var f = document.getElementById('chatForm');
        if (f && input.value.trim() !== '') f.submit();
      }
    });
  }

  /* 未读提醒：数字 + 标题闪烁 + 提示音（只在有新增时响一次） */
  var baseTitle = document.title.replace(/^\(\d+\+\)\s*/, '');
  var lastUnread = 0;
  var audioCtx = null;
  function beep() {
    try {
      audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
      var o = audioCtx.createOscillator();
      var g = audioCtx.createGain();
      o.type = 'sine';
      o.frequency.value = 880;
      g.gain.value = 0.06;
      o.connect(g); g.connect(audioCtx.destination);
      o.start();
      o.stop(audioCtx.currentTime + 0.15);
    } catch (err) {}
  }
  function checkUnread() {
    fetch('<?php echo admin_url('p=chat&ajax=chat-unread'); ?>', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.ok) return;
        var n = parseInt(res.unread, 10) || 0;
        document.title = n > 0 ? '(' + n + '+) ' + baseTitle : baseTitle;
        if (n > lastUnread) beep();
        lastUnread = n;
      })
      .catch(function () {});
  }
  setInterval(checkUnread, 10000);
  checkUnread();
})();
</script>
