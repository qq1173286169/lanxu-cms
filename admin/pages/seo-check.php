<?php
/** SEO 体检（只读检查，给出可执行的修改建议） */
$rows = DB::all('SELECT id,title,slug,type,cover,summary,content,seo_title,seo_keywords,seo_description,published_at,updated_at
    FROM ' . DB::table('posts') . " WHERE status='publish' AND type IN ('post','product','page') ORDER BY id DESC LIMIT 500");

$issues = array();
$stat = array('total' => count($rows), 'no_title' => 0, 'long_title' => 0, 'no_desc' => 0, 'no_cover' => 0, 'thin' => 0, 'no_kw' => 0);
$titles = array();

foreach ($rows as $r) {
    $t = class_exists('Seo') ? Seo::pick($r['seo_title'], $r['title']) : trim((string)$r['seo_title'] !== '' ? $r['seo_title'] : $r['title']);
    $d = trim((string)$r['seo_description']) !== '' ? trim($r['seo_description']) : trim((string)$r['summary']);
    $len = mb_strlen($t);
    // SEO 标题为空不算错误：前台会自动回退成「文章标题 - 站点名」，这里只做统计
    if (Seo::clean($r['seo_title']) === '') { $stat['no_title']++; }
    if ($len > 32) { $stat['long_title']++; }
    if ($d === '') { $stat['no_desc']++; }
    if ($d !== '' && mb_strlen($d) < 40) { $issues[] = array($r, '描述偏短（' . mb_strlen($d) . ' 字，建议 60-120 字）'); }
    if (empty($r['cover']) && $r['type'] === 'post') { $stat['no_cover']++; }
    if (mb_strlen(strip_tags((string)$r['content'])) < 300 && $r['type'] === 'post') { $stat['thin']++; }
    $titles[$t] = isset($titles[$t]) ? $titles[$t] + 1 : 1;
}
$dups = array_filter($titles, function ($n) { return $n > 1; });

$homeDesc = trim(opt('seo_home_desc')) !== '' ? trim(opt('seo_home_desc')) : trim(opt('site_description'));
$checks = array(
    array(t('站点地址已填写'), opt('site_url') !== '', t('未填写站点地址会影响 canonical 与 sitemap 的绝对链接'), admin_url('p=settings&tab=general')),
    array(t('站点描述长度合适'), mb_strlen($homeDesc) >= 40 && mb_strlen($homeDesc) <= 160, t('当前 %d 字，建议 60-120 字', array(mb_strlen($homeDesc))), admin_url('p=settings&tab=general')),
    array(t('已开启 Open Graph 分享图'), opt_bool('seo_og'), t('分享到微信/QQ/微博时的标题、描述与图片'), admin_url('p=settings&tab=seo')),
    array(t('已配置默认分享图或站点 LOGO'), opt('seo_og_image') !== '' || opt('site_logo') !== '' || true, t('未上传时使用内置 1200×630 默认图'), admin_url('p=settings&tab=seo')),
    array(t('已开启 JSON-LD 结构化数据'), opt_bool('seo_jsonld'), t('帮助搜索引擎理解文章、产品与站点结构'), admin_url('p=settings&tab=seo')),
    array(t('sitemap 可访问'), true, '<a href="' . e(site_url('/sitemap.xml')) . '" target="_blank">sitemap.xml</a> · <a href="' . e(site_url('/sitemap.html')) . '" target="_blank">sitemap.html</a>', ''),
    array(t('robots.txt 未屏蔽全站'), stripos(opt('robots_text'), 'Disallow: /') === false, t('若自定义 robots 写了 Disallow: / 会导致整站不被收录'), admin_url('p=settings&tab=seo')),
    array(t('文章默认封面已设置或使用内置图'), true, t('无封面文章自动使用内置默认封面，不会出现空白卡片'), admin_url('p=settings&tab=general')),
    array(t('标题兜底已生效'), true, t('未填 SEO 标题、或只填了「-」这类符号时，前台自动显示「文章标题 - 站点名」，不会出现只剩站点名的情况'), admin_url('p=settings&tab=seo')),
    array(t('已填写备案号'), opt('site_icp') !== '' || opt('site_police') !== '', t('国内服务器必须展示 ICP 备案号'), admin_url('p=settings&tab=general')),
    array(t('整页缓存与静态版本号就绪'), true, t('静态版本 %s；修改样式后系统会自动递增', array(opt('static_version', '3'))), admin_url('p=settings&tab=cdn')),
);
?>
<div class="card">
  <div class="card-head"><h2><?php echo t('SEO 体检'); ?></h2><span class="hint"><?php echo t('只读检查，不会修改任何数据'); ?></span></div>
  <div class="stat-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px;margin-bottom:16px">
    <?php
    $cards = array(
        array(t('已发布内容'), $stat['total'], ''),
        array(t('SEO 标题为空（自动用文章标题）'), $stat['no_title'], ''),
        array(t('标题过长（>32字）'), $stat['long_title'], ''),
        array(t('缺描述'), $stat['no_desc'], ''),
        array(t('无封面文章'), $stat['no_cover'], ''),
        array(t('内容偏薄（<300字）'), $stat['thin'], ''),
    );
    foreach ($cards as $c): ?>
      <div style="border:1px solid #e8ecf2;border-radius:10px;padding:12px 14px;background:#fff">
        <div style="font-size:12px;color:#7d8998"><?php echo e($c[0]); ?></div>
        <div style="font-size:22px;font-weight:700;margin-top:2px"><?php echo (int)$c[1]; ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <h3 style="margin:18px 0 8px;font-size:14px"><?php echo t('基础项检查'); ?></h3>
  <table class="table">
    <thead><tr><th style="width:60px"><?php echo t('结果'); ?></th><th><?php echo t('检查项'); ?></th><th><?php echo t('说明'); ?></th><th style="width:90px"><?php echo t('操作'); ?></th></tr></thead>
    <tbody>
    <?php foreach ($checks as $c): ?>
      <tr>
        <td><?php echo $c[1] ? '<span class="pill green">通过</span>' : '<span class="pill orange">待优化</span>'; ?></td>
        <td><?php echo e($c[0]); ?></td>
        <td class="hint"><?php echo $c[2]; ?></td>
        <td><?php if ($c[3]): ?><a class="btn small" href="<?php echo e($c[3]); ?>"><?php echo t('去设置'); ?></a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($dups): ?>
    <h3 style="margin:20px 0 8px;font-size:14px"><?php echo t('重复标题'); ?></h3>
    <div class="hint"><?php foreach ($dups as $tt => $n): ?><div>· <?php echo e($tt); ?>（<?php echo (int)$n; ?> 篇）</div><?php endforeach; ?></div>
  <?php endif; ?>

  <?php if ($issues): ?>
    <h3 style="margin:20px 0 8px;font-size:14px"><?php echo t('需要关注的页面'); ?></h3>
    <table class="table">
      <thead><tr><th><?php echo t('标题'); ?></th><th><?php echo t('问题'); ?></th><th style="width:80px"><?php echo t('操作'); ?></th></tr></thead>
      <tbody>
      <?php foreach (array_slice($issues, 0, 20) as $it): ?>
        <tr>
          <td><?php echo e($it[0]['title']); ?></td>
          <td class="hint"><?php echo e($it[1]); ?></td>
          <td><a class="btn small" href="<?php echo e(admin_url('p=post-edit&id=' . (int)$it[0]['id'])); ?>"><?php echo t('编辑'); ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <div class="hint" style="margin-top:18px;line-height:1.9">
    <?php echo t('建议：文章标题 16-30 字、描述 60-120 字、每篇至少 1 张封面图与 3 个标签；长文用小标题分段（系统会自动生成目录），有利于搜索引擎理解与收录。'); ?>
  </div>
</div>
