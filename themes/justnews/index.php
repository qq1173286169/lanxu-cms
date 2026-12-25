<?php
/** 首页 - JustNews 资讯门户风格（区块顺序由后台「首页 DIY」控制） */
include __DIR__ . '/header.php';
$__ctx = array('posts' => $posts, 'top' => $top, 'total' => $total, 'page' => $page, 'per' => $per);
$__sections = Home::sections();
foreach ($__sections as $__s) {
    if ($__s['k'] === 'hero' && $__s['on']) {
        echo Home::render('hero', $__ctx);
    }
}
echo ad_slot('home_top');
?>
<div class="layout">
  <div>
    <?php foreach ($__sections as $__s): if (!$__s['on'] || $__s['k'] === 'hero') continue; ?>
      <?php echo Home::render($__s['k'], $__ctx); ?>
    <?php endforeach; ?>
  </div>
  <?php partial('sidebar'); ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
