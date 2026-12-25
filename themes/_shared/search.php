<?php
/** 搜索结果（通用） */
theme_include('header');
?>
<div class="page-hero">
  <h1><?php echo t('搜索'); ?></h1>
  <p><?php echo $keyword !== '' ? t('关键词：%s', array(e($keyword))) : t('输入关键词开始搜索'); ?></p>
  <form action="<?php echo e(site_url('/search')); ?>" method="get" style="margin-top:14px;display:flex;gap:8px;max-width:520px">
    <input type="search" name="q" value="<?php echo e($keyword); ?>" placeholder="<?php echo t('搜索文章…'); ?>" style="flex:1;padding:10px 14px;border:0;border-radius:10px;font-size:14px;outline:none;color:#1e2733">
    <button class="btn-primary" type="submit" style="background:#fff;color:var(--brand);box-shadow:none"><?php echo t('搜索'); ?></button>
  </form>
</div>
<div class="layout">
  <div>
    <?php if (!empty($notice)): ?><div class="notice error">⏳ <?php echo e($notice); ?></div><?php endif; ?>
    <?php if ($keyword !== '' && empty($notice)): ?>
      <div class="section-head"><h2><?php echo t('找到 %d 条结果', array($total)); ?></h2></div>
    <?php endif; ?>
    <div class="post-list">
      <?php if (!$posts && empty($notice)): ?>
        <div class="empty-state"><img src="<?php echo e(asset('/assets/img/empty.svg')); ?>" alt="" width="180" height="131"><p><?php echo $keyword !== '' ? t('没有找到相关内容，换个关键词试试。') : t('请输入关键词'); ?></p></div>
      <?php endif; ?>
      <?php foreach ($posts as $p): ?><?php partial('post-card', array('p' => $p, 'hl' => $keyword)); ?><?php endforeach; ?>
    </div>
    <?php echo paginate($page, $total, $per, $base); ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
