<?php
/** 归档 / 标签 / 作者（通用） */
theme_include('header');
?>
<div class="page-hero">
  <h1><?php echo e($title); ?></h1>
  <?php if (!empty($author)): ?>
    <div class="author-badge-line">
      <?php echo Roles::badge($author['role'], 'lg'); ?>
      <?php if (!empty($author['website'])): ?><a class="role-site" href="<?php echo e($author['website']); ?>" target="_blank" rel="nofollow noopener"><?php echo icon('globe', '', 15); ?> <?php echo e(preg_replace('#^https?://#i', '', rtrim($author['website'], '/'))); ?></a><?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if (!empty($desc)): ?><p><?php echo e($desc); ?></p><?php endif; ?>
  <span class="count"><?php echo t('共 %d 篇内容', array($total)); ?></span>
</div>
<div class="layout">
  <div>
    <div class="post-list">
      <?php if (!$posts): ?>
        <div class="empty-state"><div class="big"><?php echo icon('folder-open', '', 40); ?></div><p><?php echo t('这里暂时还没有内容'); ?></p></div>
      <?php endif; ?>
      <?php foreach ($posts as $p): ?><?php partial('post-card', array('p' => $p)); ?><?php endforeach; ?>
    </div>
    <?php echo paginate($page, $total, $per, $base); ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
