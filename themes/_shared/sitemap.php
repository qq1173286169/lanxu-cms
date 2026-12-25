<?php
/** HTML 站点地图（通用） */
theme_include('header');
?>
<div class="page-hero">
  <h1><?php echo e(footer_sitemap_label()); ?></h1>
  <p><?php echo t('本站全部页面索引，方便访客浏览与搜索引擎抓取'); ?></p>
</div>
<div class="layout">
  <div>
    <div class="card pad article-body" style="font-size:14px;line-height:1.9">
      <?php echo $content; ?>
    </div>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php theme_include('footer'); ?>
