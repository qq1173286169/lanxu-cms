<?php
/** 评论区（通用） */
$__list = isset($comments) ? $comments : array();
$__tree = array();
foreach ($__list as $__cm) {
    $__tree[(int)$__cm['parent_id']][] = $__cm;
}
$__renderComments = function ($parentId, $depth) use (&$__renderComments, &$__tree) {
    if (empty($__tree[$parentId])) {
        return;
    }
    echo '<ul class="' . ($depth === 0 ? 'comment-list' : 'comment-children') . '">';
    foreach ($__tree[$parentId] as $__c) {
        $__ua = Security::ua($__c['ua']);
        echo '<li class="comment-item" id="comment-' . (int)$__c['id'] . '">';
        echo '<img class="avatar" data-avatar src="' . e(avatar_url(array('email' => $__c['email'], 'avatar' => ''), 76)) . '" alt="" loading="lazy">';
        echo '<div class="comment-body">';
        $__cUid = isset($__c['user_id']) ? (int)$__c['user_id'] : 0;
        $__cHref = $__cUid > 0 ? user_home_url($__cUid) : '';
        echo '<div class="comment-head"><strong>';
        if ($__cHref !== '') {
            echo '<a class="comment-author" href="' . e($__cHref) . '" rel="author" title="' . e(t('查看 %s 的主页', array($__c['author']))) . '">' . e($__c['author']) . '</a>';
        } else {
            echo e($__c['author']);
        }
        echo '</strong>';
        if (!empty($__c['user_role'])) {
            echo ' ' . Roles::badge($__c['user_role'], 'sm');
        }
        if ($__c['website']) {
            echo '<a href="' . e($__c['website']) . '" target="_blank" rel="nofollow noopener" style="color:var(--brand);font-size:11.5px">' . t('网站') . '</a>';
        }
        echo '<time>' . human_time($__c['created_at']) . '</time>';
        echo '<a class="reply-link" href="#commentForm" data-reply="' . (int)$__c['id'] . '" data-author="' . e($__c['author']) . '">' . t('回复') . '</a>';
        echo '</div>';
        echo '<div class="comment-text">' . $__c['content'] . '</div>';
        if ($depth < 3) {
            $__renderComments((int)$__c['id'], $depth + 1);
        }
        echo '</div></li>';
    }
    echo '</ul>';
};
$__logged = Auth::check();
$__user = $__logged ? Auth::user() : null;
?>
<section class="comments" id="comments">
  <h2><?php echo t('评论'); ?> <span>(<?php echo count($__list); ?>)</span></h2>
  <?php if (!(int)$post['allow_comment']): ?>
    <div class="notice"><?php echo t('本文已关闭评论'); ?></div>
  <?php else: ?>
    <?php if ($__list): ?>
      <?php $__renderComments(0, 0); ?>
    <?php else: ?>
      <div class="empty-state" style="padding:26px;margin-bottom:20px"><div class="big"><?php echo icon('message-circle', '', 40); ?></div><p><?php echo t('还没有评论，来说两句吧。'); ?></p></div>
    <?php endif; ?>

    <form class="comment-form" id="commentForm" method="post" action="<?php echo e(site_url('/comment')); ?>">
      <?php echo Security::csrfField(); ?>
      <input type="hidden" name="post_id" value="<?php echo (int)$post['id']; ?>">
      <input type="hidden" name="parent_id" value="0">
      <input type="hidden" name="js_token" value="">
      <div style="display:none" aria-hidden="true"><input type="text" name="hp" tabindex="-1" autocomplete="off"></div>
      <?php if ($__logged): ?>
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
          <img src="<?php echo e(avatar_url($__user, 56)); ?>" alt="" data-avatar style="width:32px;height:32px;border-radius:50%">
          <span style="font-size:13px;color:var(--muted)"><?php echo t('以 %s 的身份评论', array(e($__user['nickname'] ? $__user['nickname'] : $__user['username']))); ?></span>
        </div>
      <?php else: ?>
        <div class="row">
          <div><label><?php echo t('昵称'); ?> *</label><input type="text" name="author" required maxlength="60" placeholder="<?php echo t('你的昵称'); ?>"></div>
          <div><label><?php echo t('邮箱'); ?> *</label><input type="email" name="email" required maxlength="120" placeholder="<?php echo t('用于接收回复通知'); ?>"></div>
          <div><label><?php echo t('网站（可选）'); ?></label><input type="url" name="website" maxlength="255" placeholder="https://"></div>
        </div>
      <?php endif; ?>
      <?php if (!$__logged && opt_bool('comment_captcha', true)) { echo Security::captchaHtml('', true); } ?>
      <label for="commentContent"><?php echo t('评论内容'); ?></label>
      <textarea id="commentContent" name="content" required maxlength="2000" placeholder="<?php echo e(opt('comment_placeholder', t('说点什么…（支持部分 HTML 标签）'))); ?>"></textarea>
      <div class="foot">
        <span class="hint">
          <?php
          $__mod = opt('comment_moderation', 'guest');
          echo $__mod === 'all' ? t('所有评论需审核后展示') : ($__mod === 'none' ? t('评论将立即展示') : t('游客评论审核后展示，登录用户直接展示'));
          ?>
        </span>
        <button class="btn-primary" type="submit"><?php echo t('发表评论'); ?></button>
      </div>
    </form>
  <?php endif; ?>
</section>
