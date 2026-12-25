<?php
/** 404（通用） */
theme_include('header');
$__latest = get_posts(array('limit' => 3));
?>
<div class="empty-state" style="padding:60px 20px;margin-bottom:22px">
  <div class="big" style="font-size:64px;font-weight:800;background:linear-gradient(135deg,var(--brand),#5fbfa8);-webkit-background-clip:text;background-clip:text;color:transparent">404</div>
  <h1 style="margin:6px 0 8px;font-size:22px"><?php echo t('页面走丢了'); ?></h1>
  <p style="margin:0 0 18px"><?php echo t('你访问的页面不存在、已被删除或正在维护。'); ?></p>
  <form action="<?php echo e(site_url('/search')); ?>" method="get" style="display:flex;gap:8px;max-width:420px;margin:0 auto">
    <input type="search" name="q" placeholder="<?php echo t('搜索你想看的内容…'); ?>" style="flex:1;padding:10px 14px;border:1px solid var(--line);border-radius:10px;background:var(--card);color:var(--text)">
    <button class="btn-primary" type="submit"><?php echo t('搜索'); ?></button>
  </form>
  <p style="margin-top:16px"><a href="<?php echo e(site_url('/')); ?>" style="color:var(--brand)">← <?php echo t('返回首页'); ?></a></p>
</div>
<?php if ($__latest): ?>
  <div class="section-head"><h2><?php echo t('随便看看'); ?></h2></div>
  <div class="post-list">
    <?php foreach ($__latest as $p): ?><?php partial('post-card', array('p' => $p)); ?><?php endforeach; ?>
  </div>
<?php endif; ?>
<?php theme_include('footer'); ?>
