<?php
/** 界面 DIY 变量：由后台「站点信息与外观」控制，不加载任何外部字体 */
$w = max(720, (int)opt('ui_width', 1180));
$r = max(0, (int)opt('ui_radius', 14));
$fs = max(12, (int)opt('ui_font_size', 16));
$f = opt('ui_font', 'system');
$family = '';
if ($f === 'serif') {
    $family = '"Songti SC","SimSun",Georgia,"Noto Serif SC",serif';
} elseif ($f === 'sans') {
    $family = '"PingFang SC","Microsoft YaHei","Hiragino Sans GB",system-ui,sans-serif';
}
?>
<style id="uiVars">:root{
  --ui-width:<?php echo $w; ?>px;
  --radius:<?php echo $r; ?>px;
  --font-size:<?php echo $fs; ?>px;
  <?php if ($family !== ''): ?>--font-body:<?php echo $family; ?>;
  <?php endif; ?>
}
.container{max-width:var(--ui-width)}
body{font-size:var(--font-size)}
<?php if ($family !== ''): ?>body,.article-body{font-family:var(--font-body)}
<?php endif; ?>
<?php if (opt('ui_sidebar', 'right') === 'none'): ?>.sidebar{display:none!important}.layout{grid-template-columns:1fr!important}
<?php elseif (opt('ui_sidebar', 'right') === 'left'): ?>@media(min-width:981px){.layout{direction:rtl}.layout>*{direction:ltr}}
<?php endif; ?>
<?php if (opt_bool('ui_sticky_header', true)): ?>.site-header{position:sticky;top:0;z-index:60}
<?php endif; ?>
</style>
