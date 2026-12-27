<?php
/** 页脚附加信息（PWA 开关、在线客服、Cookie、隐私弹窗），由后台开关控制 */
?>
<?php if (!opt_bool('pwa_enable')): ?><script>document.body.setAttribute('data-pwa','0');</script><?php endif; ?>
<?php if (!opt_bool('pwa_update_tip', true)): ?><script>document.body.setAttribute('data-pwa-tip','0');</script><?php endif; ?>
<?php if (!opt_bool('pwa_pull_refresh', true)): ?><script>document.body.setAttribute('data-pull-refresh','0');</script><?php endif; ?>
<?php if (opt_bool('lite_enable', true)): ?>
<button class="lite-switch<?php echo lite_active() ? ' on' : ''; ?>" id="liteSwitch" type="button"<?php echo lite_active() ? '' : ' hidden'; ?> title="<?php echo t('省流模式：隐藏封面大图与远程头像，减少流量，弱网下更快打开'); ?>">
  <span class="dot"></span><span class="txt"><?php echo lite_active() ? t('省流模式 · 开') : t('省流模式'); ?></span>
</button>
<script>window.__MOYU_LITE__={on:<?php echo lite_active() ? 'true' : 'false'; ?>,prompt:<?php echo opt_bool('lite_prompt_enable', false) ? 'true' : 'false'; ?>,auto:<?php echo opt_bool('lite_auto', false) ? 'true' : 'false'; ?>,api:<?php echo json_encode(site_url('/api/lite'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,probe:<?php echo json_encode(asset('/assets/img/favicon.svg'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>};</script>
<div class="lite-info-layer" id="liteInfo" hidden>
  <div class="lite-info-backdrop" data-lite-close></div>
  <div class="lite-info-dialog" role="dialog" aria-modal="true" aria-labelledby="liteInfoTitle">
    <button type="button" class="lite-info-x" data-lite-close aria-label="<?php echo t('关闭'); ?>"><?php echo icon('x', '', 16); ?></button>
    <h3 id="liteInfoTitle"><?php echo t('省流模式到底省了什么'); ?></h3>
    <p><?php echo t('开启后，本站会停止加载文章封面、产品图集、外部头像和大部分装饰动画，只保留你正在读的文字与正文图片。'); ?></p>
    <ul>
      <li><b><?php echo t('会停掉'); ?></b>：<?php echo t('列表封面、详情页头图、产品图集、Gravatar 等站外头像、非必要的过渡动画。'); ?></li>
      <li><b><?php echo t('不会动'); ?></b>：<?php echo t('文章正文里的图片、代码块、评论、登录与支付等核心功能。'); ?></li>
      <li><b><?php echo t('什么时候用'); ?></b>：<?php echo t('手机流量紧张、地铁/电梯弱网、或者只想快速读文字时。'); ?></li>
    </ul>
    <p class="lite-info-foot"><?php echo t('省流模式默认不会打扰你：只有已经开启，或检测到网络确实很慢时，左下角才会出现开关。平常可以从页脚「省流模式」进入说明并手动开启或关闭。'); ?></p>
    <div class="lite-info-actions">
      <button type="button" class="btn primary" data-lite-toggle><?php echo lite_active() ? t('恢复完整模式') : t('开启省流模式'); ?></button>
      <button type="button" class="btn" data-lite-close><?php echo t('关闭'); ?></button>
    </div>
  </div>
</div>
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
    $__imgLimit = Chat::USER_IMG_LIMIT;
    $__imgLeft = 0;
    if ($__me && opt_bool('chat_img', true)) {
        $__chatConv = Chat::conv(false);
        $__imgLeft = $__chatConv ? Chat::imageLeft((int)$__chatConv['id']) : $__imgLimit;
    }
    $__imgOn = $__me && opt_bool('chat_img', true) && $__imgLeft > 0;
    if (!$__me) {
        $__imgTitle = t('登录后才能发送图片，每个会话最多 %d 张', array($__imgLimit));
        $__imgNote = t('登录后可发送图片，每个会话最多 %d 张', array($__imgLimit));
    } elseif ($__imgLeft > 0) {
        $__imgTitle = t('发送图片，每个会话最多 %d 张', array($__imgLimit));
        $__imgNote = '';
    } else {
        $__imgTitle = t('图片已发满，每个会话最多 %d 张', array($__imgLimit));
        $__imgNote = t('图片已发满（%d/%d）', array($__imgLimit, $__imgLimit));
    }
?>
<div class="chat-widget<?php echo opt_bool('chat_mobile', true) ? ' chat-mobile' : ''; ?>" id="chatWidget"
     data-online="<?php echo $__online ? '1' : '0'; ?>" data-autopopup="<?php echo opt_bool('chat_autopopup') ? '1' : '0'; ?>"
     style="--chat-color:<?php echo e(opt('chat_color', '#3b6cf0')); ?>">
  <button class="chat-fab" id="chatFab" type="button" aria-label="<?php echo t('在线客服'); ?>">
    <span class="chat-fab-icon"><?php echo icon('message-circle', '', 22); ?></span>
    <span class="chat-fab-tip"><?php echo t('在线客服'); ?></span>
  </button>
  <section class="chat-panel" id="chatPanel" hidden>
    <header class="chat-head">
      <div class="chat-id">
        <span class="chat-ava"><?php
          $__ava = trim((string)opt('chat_avatar', ''));
          if ($__ava !== '') {
              echo '<img src="' . e($__ava) . '" alt="">';
          } else {
              echo e(mb_substr((string)opt('chat_name', opt('site_name')), 0, 1));
          }
        ?></span>
        <div>
          <strong><?php echo e(opt('chat_name', '') !== '' ? opt('chat_name') : opt('site_name')); ?></strong>
          <span class="chat-state" id="chatState"><?php echo $__online ? t('在线，马上回复') : t('当前不在线，可留言'); ?></span>
        </div>
      </div>
      <button type="button" class="chat-close" id="chatClose" aria-label="<?php echo t('关闭'); ?>"><?php echo icon('x', '', 16); ?></button>
    </header>
    <div class="chat-log" id="chatLog">
      <div class="chat-msg them"><div class="chat-bubble"><?php echo e(opt('chat_welcome', t('你好，请问有什么可以帮你？'))); ?></div></div>
      <div class="chat-hint" id="chatHint"><?php echo t('服务时间：%s', array(opt('chat_worktime', ''))); ?></div>
    </div>
    <div class="chat-quick" id="chatQuickV">
      <?php
      // 兼容旧版本把「\n」存成字面量的默认值：先还原成真实换行，否则四个问题会挤成一个按钮
      $__quickRaw = str_replace(array('\\r\\n', '\\n', '\\r'), "\n", (string)opt('chat_quick', ''));
      $__quick = preg_split('/\r\n|\r|\n/', $__quickRaw);
      $__quick = array_values(array_filter(array_map('trim', $__quick), function ($v) { return $v !== ''; }));
      if (!$__quick) {
          $__quick = array(t('怎么投稿？'), t('能转载文章吗？'), t('广告合作怎么联系？'));
      }
      foreach ($__quick as $__q): ?>
        <button type="button" class="pill" data-q="<?php echo e($__q); ?>"><?php echo e($__q); ?></button>
      <?php endforeach; ?>
    </div>
    <form class="chat-form" id="chatForm" autocomplete="off">
      <div class="chat-fields" id="chatFields" <?php echo $__me ? 'hidden' : ''; ?>>
        <input type="text" name="name" maxlength="60" placeholder="<?php echo t('你的称呼（选填）'); ?>" value="<?php echo $__me ? e($__me['nickname'] !== '' ? $__me['nickname'] : $__me['username']) : ''; ?>">
        <input type="text" name="contact" maxlength="120" placeholder="<?php echo t('邮箱/微信/QQ（选填，方便回复你）'); ?>" value="<?php echo $__me ? e($__me['email']) : ''; ?>">
      </div>
      <div class="chat-input">
        <?php if (opt_bool('chat_img', true)): ?>
          <button type="button" class="chat-img-btn" id="chatImgBtn"
                  data-login="<?php echo $__me ? '1' : '0'; ?>" data-img-left="<?php echo (int)$__imgLeft; ?>"
                  <?php echo $__imgOn ? '' : 'disabled'; ?> title="<?php echo e($__imgTitle); ?>" aria-label="<?php echo e($__imgTitle); ?>">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="m4 17 4.5-4.5a2 2 0 0 1 2.8 0L20 20"/></svg>
          </button>
          <input type="file" id="chatImgFile" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
        <?php endif; ?>
        <textarea name="content" rows="1" maxlength="1000" placeholder="<?php echo $__online ? t('输入消息，回车发送') : t('留下问题与联系方式'); ?>" required></textarea>
        <button type="submit" class="chat-send" aria-label="<?php echo t('发送'); ?>">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 3 10.5 13.5"/><path d="M21 3l-6.8 18-3.7-7.5L3 9.8 21 3Z"/></svg>
        </button>
      </div>
      <?php if (opt_bool('chat_img', true)): ?>
      <div class="chat-media-note" id="chatImgNote"<?php echo $__imgOn ? ' hidden' : ''; ?>><?php echo e($__imgNote); ?></div>
      <?php endif; ?>
      <div class="chat-tip" id="chatTip"></div>
    </form>
  </section>
</div>
<script>window.MOYU_CHAT = <?php echo json_encode(array(
  'api' => site_url('/api/chat'),
  'token' => Security::csrfToken(),
  't' => array(
    'online' => t('在线，马上回复'), 'offline' => t('当前不在线，可留言'),
    'sending' => t('发送中…'), 'fail' => t('发送失败，请稍后再试'),
    'neterr' => t('网络错误，请稍后再试'), 'img' => t('图片'),
    'imgLogin' => t('登录后可发送图片，每个会话最多 %d 张', array(Chat::USER_IMG_LIMIT)),
    'imgFull' => t('图片已发满（%d/%d）', array(Chat::USER_IMG_LIMIT, Chat::USER_IMG_LIMIT)),
  ),
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;</script>
<script src="<?php echo e(asset('/assets/js/chat-widget.js')); ?>" defer></script>
<?php endif; ?>
<?php
/* ---------------- Cookie 合规提示 ---------------- */
$__ckPath = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
// 注意：不按 $_COOKIE 隐藏，否则开启整页缓存后，第一个访客的选择会被缓存给所有人。
// 这里始终输出提示条，由 app.js 读取 moyu_cookie_consent 立即隐藏已选择过的访客。
if (opt_bool('cookie_enable', true) && $__ckPath !== '/cookie-policy'):
    $__ckUrl = trim((string)opt('cookie_policy_url', '/cookie-policy'));
    if ($__ckUrl === '') { $__ckUrl = '/cookie-policy'; }
    $__ckUrl = preg_match('#^https?://#i', $__ckUrl) ? $__ckUrl : site_url($__ckUrl);
    $__ckDays = max(1, min(3650, (int)opt('cookie_expire_days', 180)));
    $__ckPos = opt('cookie_position', 'bottom') === 'center' ? ' center' : '';
?>
<div class="cookie-banner<?php echo $__ckPos; ?>" id="cookieBanner" role="dialog" aria-live="polite" aria-label="<?php echo e(opt('cookie_title', t('我们使用 Cookie'))); ?>" data-days="<?php echo $__ckDays; ?>">
  <span class="cookie-halo" aria-hidden="true"></span>
  <button type="button" class="cookie-close" data-cookie="close" aria-label="<?php echo t('关闭提示，本次访问不再显示'); ?>" title="<?php echo t('关闭'); ?>"><?php echo icon('x', '', 16); ?></button>
  <div class="cookie-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M12 3a9 9 0 1 0 9 9 4.5 4.5 0 0 1-6-6 9 9 0 0 0-3-3Z"/><circle cx="9" cy="10" r="1" fill="currentColor" stroke="none"/><circle cx="13" cy="15" r="1" fill="currentColor" stroke="none"/><circle cx="7.5" cy="15.5" r=".8" fill="currentColor" stroke="none"/></svg>
  </div>
  <div class="cookie-copy">
    <span class="cookie-eyebrow"><?php echo t('隐私偏好'); ?></span>
    <strong><?php echo e(opt('cookie_title', t('我们使用 Cookie'))); ?></strong>
    <p><?php echo nl2br(e(opt('cookie_text', t('本站使用必要的 Cookie 保持登录状态、记住语言与省流偏好，并让在线客服能连续对话。')))); ?></p>
    <?php if (opt_bool('cookie_more_enable', true)): ?>
    <a href="<?php echo e($__ckUrl); ?>"><?php echo e(opt('cookie_more', t('查看 Cookie 政策'))); ?><span aria-hidden="true">→</span></a>
    <?php endif; ?>
  </div>
  <div class="cookie-actions">
    <button type="button" class="cookie-btn ghost" data-cookie="rejected"><?php echo e(opt('cookie_reject', t('仅必要'))); ?></button>
    <button type="button" class="cookie-btn primary" data-cookie="accepted"><?php echo e(opt('cookie_accept', t('接受全部'))); ?></button>
  </div>
</div>
<?php endif; ?>

<?php theme_include('privacy-modal'); ?>
