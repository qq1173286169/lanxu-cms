<?php
/** 离线页（PWA 兜底，通用） */
theme_include('header');
?>
<div class="empty-state" style="padding:64px 24px">
  <div class="big">📡</div>
  <h1 style="font-size:22px;margin:8px 0"><?php echo t('当前处于离线状态'); ?></h1>
  <p style="margin:0 0 18px"><?php echo t('网络似乎断开了。已访问过的页面仍可浏览，恢复网络后可继续阅读最新内容。'); ?></p>
  <button class="btn-primary" type="button" onclick="location.reload()"><?php echo t('重新加载'); ?></button>
  <p style="margin-top:18px"><a href="<?php echo e(site_url('/')); ?>" style="color:var(--brand)"><?php echo t('回到首页'); ?></a></p>
</div>
<?php theme_include('footer'); ?>
