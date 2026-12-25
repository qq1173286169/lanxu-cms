<?php
/** 作者公开主页 / 用户中心（访客可见；本人显示进入个人中心） */
theme_include('header');
$__name = trim((string)$author['nickname']) !== '' ? $author['nickname'] : $author['username'];
$__role = Roles::key($author['role']);
$__joined = $author['created_at'] ? date('Y年n月', strtotime($author['created_at'])) : '';
$__avatar = avatar_url($author, 112);
$__isSelf = !empty($isSelf);
$__website = trim((string)$author['website']);
?>
<div class="crumb">
  <a href="<?php echo e(site_url('/')); ?>"><?php echo t('首页'); ?></a>
  <span>/</span>
  <span><?php echo t('用户主页'); ?></span>
  <span>/</span>
  <em><?php echo e($__name); ?></em>
</div>

<section class="author-home">
  <div class="author-home-avatar <?php echo e(Roles::ringClass($__role)); ?>">
    <img src="<?php echo e($__avatar); ?>" alt="<?php echo e($__name); ?>" width="112" height="112" fetchpriority="high" decoding="async">
  </div>
  <div class="author-home-main">
    <div class="author-home-title">
      <h1><?php echo e($__name); ?></h1>
      <?php echo Roles::badge($__role, 'lg'); ?>
    </div>
    <p class="author-home-desc"><?php echo trim((string)$author['bio']) !== '' ? e($author['bio']) : t('这个人还没有填写个人简介。'); ?></p>
    <div class="author-home-stats">
      <span><b><?php echo (int)$stats['posts']; ?></b><?php echo t('篇文章'); ?></span>
      <span><b><?php echo int_compact($stats['views']); ?></b><?php echo t('次阅读'); ?></span>
      <span><b><?php echo (int)$stats['comments']; ?></b><?php echo t('收到评论'); ?></span>
      <?php if ($__joined !== ''): ?><span><b><?php echo e($__joined); ?></b><?php echo t('加入'); ?></span><?php endif; ?>
    </div>
    <?php if (!empty($authorCats) || !empty($authorTags)): ?>
      <div class="author-tax">
        <?php if (!empty($authorCats)): ?>
          <div class="author-tax-row"><span class="label"><?php echo t('常写分类'); ?></span>
            <?php foreach ($authorCats as $__c): ?><a href="<?php echo e(category_url($__c)); ?>"><?php echo e($__c['name']); ?><em><?php echo (int)$__c['cnt']; ?></em></a><?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if (!empty($authorTags)): ?>
          <div class="author-tax-row"><span class="label"><?php echo t('常用标签'); ?></span>
            <?php foreach ($authorTags as $__tg): ?><a class="tag" href="<?php echo e(site_url('/tag/' . rawurlencode($__tg['slug']))); ?>">#<?php echo e($__tg['name']); ?></a><?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <div class="author-home-links">
      <?php if ($__website !== ''): ?>
        <a class="author-site" href="<?php echo e($__website); ?>" target="_blank" rel="nofollow noopener">🌐 <?php echo e(preg_replace('#^https?://#i', '', rtrim($__website, '/'))); ?></a>
      <?php endif; ?>
      <?php if ($__isSelf): ?>
        <a class="btn primary" href="<?php echo e(site_url('/profile')); ?>"><?php echo t('进入个人中心'); ?> →</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<div class="layout">
  <div>
    <div class="section-head author-posts-head">
      <h2><?php echo t('TA 的文章'); ?></h2>
      <span class="hint"><?php echo t('共 %d 篇', array($total)); ?></span>
    </div>
    <div class="post-list">
      <?php if (!$posts): ?>
        <div class="empty-state"><div class="big">📝</div><p><?php echo t('TA 还没有发布文章。'); ?></p></div>
      <?php endif; ?>
      <?php foreach ($posts as $p): ?><?php partial('post-card', array('p' => $p)); ?><?php endforeach; ?>
    </div>
    <?php echo paginate($page, $total, $per, author_url($author)); ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
