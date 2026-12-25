<?php
/** 归档 / 分类 / 标签 / 作者（通用） */
theme_include('header');
?>
<?php if (!empty($cat)): ?>
<div class="crumb">
  <a href="<?php echo e(site_url('/')); ?>"><?php echo t('首页'); ?></a>
  <?php if (!empty($parent)): ?>
    <span>/</span><a href="<?php echo e(category_url($parent)); ?>"><?php echo e($parent['name']); ?></a>
  <?php endif; ?>
  <span>/</span><em><?php echo e($cat['name']); ?></em>
</div>
<?php endif; ?>
<div class="page-hero">
  <h1><?php echo e($title); ?></h1>
  <?php if (!empty($author)): ?>
    <div class="author-badge-line">
      <?php echo Roles::badge($author['role'], 'lg'); ?>
      <?php if (!empty($author['website'])): ?><a class="role-site" href="<?php echo e($author['website']); ?>" target="_blank" rel="nofollow noopener">🌐 <?php echo e(preg_replace('#^https?://#i', '', rtrim($author['website'], '/'))); ?></a><?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if (!empty($desc)): ?><p><?php echo e($desc); ?></p><?php endif; ?>
  <span class="count"><?php echo t('共 %d 篇内容', array($total)); ?></span>
  <?php if (!empty($children)): ?>
  <div class="sub-cats">
    <?php foreach ($children as $kid): ?>
      <a class="sub-cat" href="<?php echo e(category_url($kid)); ?>"><?php echo e($kid['name']); ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<div class="layout">
  <div>
    <div class="post-list">
      <?php if (!$posts): ?>
        <div class="empty-state"><div class="big">🗂</div><p><?php echo t('该分类下暂时没有内容'); ?></p></div>
      <?php endif; ?>
      <?php foreach ($posts as $p): ?><?php partial('post-card', array('p' => $p)); ?><?php endforeach; ?>
    </div>
    <?php echo paginate($page, $total, $per, $base); ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
