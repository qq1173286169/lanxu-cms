<?php
if (!empty($post['cover']) && function_exists('lite_active') && !lite_active()) {
    $GLOBALS['LCP_IMAGE'] = upload_url($post['cover']);
}
/** 文章详情（通用） */
theme_include('header');

$__content = $post['content'];
$__content = preg_replace('/<img(?![^>]*loading=)/i', '<img loading="lazy" decoding="async"', $__content);
$__content = image_fallback_html($__content);
$__content = add_heading_anchors($__content);
$__content = highlight_code_blocks($__content);
$__cat = $post['category_name'] ? array('name' => $post['category_name'], 'slug' => $post['category_slug']) : null;
$__commentCount = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' WHERE post_id=? AND status=\'approved\'', array($post['id']));
?>
<?php if (!empty($preview)): ?>
<div class="preview-banner" role="status"><b><?php echo t('草稿预览'); ?></b><span><?php echo t('仅自己可见；发布前不会出现在前台、搜索结果或 RSS 中。'); ?></span></div>
<?php endif; ?>

<div class="breadcrumb">
  <a href="<?php echo e(site_url('/')); ?>"><?php echo t('首页'); ?></a>
  <span>/</span>
  <?php if ($__cat): ?><a href="<?php echo e(category_url($__cat)); ?>"><?php echo e($__cat['name']); ?></a><span>/</span><?php endif; ?>
  <span><?php echo e($post['title']); ?></span>
</div>

<?php echo ad_slot('article_top'); ?>

<div class="layout">
  <div>
    <article class="article">
      <header class="article-header">
        <h1><?php echo e($post['title']); ?></h1>
        <div class="article-meta">
          <?php
          $__authorName = $post['nickname'] ? $post['nickname'] : $post['username'];
          $__authorHref = user_home_url(isset($post['user_id']) ? (int)$post['user_id'] : 0);
          $__authorAvatar = avatar_url(array('email' => isset($post['email']) ? $post['email'] : '', 'avatar' => isset($post['avatar']) ? $post['avatar'] : ''), 56);
          ?>
          <?php if ($__authorHref !== ''): ?>
            <a class="author" href="<?php echo e($__authorHref); ?>" rel="author" title="<?php echo e(t('查看 %s 的主页', array($__authorName))); ?>">
              <img src="<?php echo e($__authorAvatar); ?>" alt="" data-avatar>
              <span><?php echo e($__authorName); ?></span>
              <?php if (!empty($post['author_role'])): ?><?php echo Roles::badge($post['author_role'], 'sm'); ?><?php endif; ?>
            </a>
          <?php else: ?>
            <span class="author">
              <img src="<?php echo e($__authorAvatar); ?>" alt="" data-avatar>
              <span><?php echo e($__authorName); ?></span>
              <?php if (!empty($post['author_role'])): ?><?php echo Roles::badge($post['author_role'], 'sm'); ?><?php endif; ?>
            </span>
          <?php endif; ?>
          <span>📅 <time datetime="<?php echo e(date('c', strtotime($post['published_at']))); ?>"><?php echo date_fmt($post['published_at'], 'Y-m-d'); ?></time></span>
          <span>👁 <?php echo int_compact($post['views']); ?></span>
          <span>⏱ <?php echo reading_time($post['content']); ?></span>
          <span>💬 <?php echo $__commentCount; ?></span>
        </div>
        <?php if ($post['cover'] && !lite_active()): ?>
          <figure class="article-cover"><?php echo image_fallback_html('<img src="' . e(upload_url($post['cover'])) . '" alt="' . e($post['title']) . '" fetchpriority="high" decoding="async">'); ?></figure>
        <?php endif; ?>
      </header>

      <?php if (opt_bool('toc_enable', true)): ?>
      <nav class="toc-card" id="tocCard" hidden aria-label="<?php echo t('文章目录'); ?>">
        <div class="toc-head"><strong><?php echo t('文章目录'); ?></strong><button type="button" class="toc-toggle" id="tocToggle" aria-label="<?php echo t('折叠目录'); ?>">−</button></div>
        <ol class="toc-list" id="tocList"></ol>
      </nav>
      <?php endif; ?>

      <div class="article-body" id="articleBody">
        <?php echo $__content; ?>
      </div>

      <footer class="article-footer">
        <?php if ($tags): ?>
          <div class="article-tags">
            <?php foreach ($tags as $__tg): ?>
              <a href="<?php echo e(tag_url($__tg)); ?>">#<?php echo e($__tg['name']); ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <div class="article-actions">
          <button class="action-btn <?php echo (int)$post['likes'] > 0 ? '' : ''; ?>" id="likeBtn" type="button" data-id="<?php echo (int)$post['id']; ?>" data-token="<?php echo e(Security::csrfToken()); ?>">♥ <span><?php echo (int)$post['likes']; ?></span></button>
          <button class="action-btn" type="button" onclick="navigator.clipboard.writeText(location.href);this.textContent='<?php echo t('链接已复制'); ?>'">🔗 <?php echo t('复制链接'); ?></button>
          <a class="action-btn" href="https://service.weibo.com/share/share.php?url=<?php echo urlencode(current_url()); ?>&title=<?php echo urlencode($post['title']); ?>" target="_blank" rel="nofollow noopener"><?php echo t('分享到微博'); ?></a>
          <a class="action-btn" href="https://connect.qq.com/widget/shareqq/index.html?url=<?php echo urlencode(current_url()); ?>&title=<?php echo urlencode($post['title']); ?>" target="_blank" rel="nofollow noopener">QQ</a>
          <?php if (opt('site_icp')): ?><span style="margin-left:auto;font-size:11.5px;color:var(--muted)"><?php echo icp_link(); ?></span><?php endif; ?>
        </div>
      </footer>
    </article>

    <div class="post-nav">
      <?php if ($prev): ?>
        <a href="<?php echo e(post_url($prev)); ?>"><span>← <?php echo t('上一篇'); ?></span><?php echo e($prev['title']); ?></a>
      <?php else: ?><span></span><?php endif; ?>
      <?php if ($next): ?>
        <a class="next" href="<?php echo e(post_url($next)); ?>"><span><?php echo t('下一篇'); ?> →</span><?php echo e($next['title']); ?></a>
      <?php endif; ?>
    </div>

    <?php echo ad_slot('article_bottom'); ?>

    <?php if ($related): ?>
      <div class="related">
        <div class="section-head"><h2><?php echo t('相关推荐'); ?></h2></div>
        <div class="related-grid">
          <?php foreach ($related as $__rp): ?>
            <a href="<?php echo e(post_url($__rp)); ?>"><?php echo e($__rp['title']); ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <?php partial('comments', array('post' => $post, 'comments' => $comments)); ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
