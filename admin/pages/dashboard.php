<?php
/** 控制台 */
$stats = array(
    'posts' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('posts') . ' WHERE type=\'post\''),
    'published' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('posts') . ' WHERE type=\'post\' AND status=\'publish\''),
    'comments' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments')),
    'pending' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' WHERE status=\'pending\''),
    'views' => (int)DB::val('SELECT SUM(views) FROM ' . DB::table('posts')),
    'attachments' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('attachments')),
    'att_size' => (int)DB::val('SELECT SUM(size) FROM ' . DB::table('attachments')),
    'users' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('users')),
);
$recentLogs = DB::all('SELECT * FROM ' . DB::table('audit_logs') . ' ORDER BY id DESC LIMIT 12');
$recentComments = DB::all('SELECT c.*, p.title FROM ' . DB::table('comments') . ' c LEFT JOIN ' . DB::table('posts') . ' p ON p.id=c.post_id ORDER BY c.id DESC LIMIT 6');
$cacheStats = Cache::stats();
$orderStats = Shop::enabled() ? Shop::stats() : null;
$mysqlVer = DB::val('SELECT VERSION()');
$lastLogin = DB::one('SELECT * FROM ' . DB::table('audit_logs') . ' WHERE user_id=? AND action=\'登录成功\' ORDER BY id DESC LIMIT 1', array($user['id']));

$checks = array();
$checks[] = array('已启用 HTTPS', !empty($_SERVER['HTTPS']) || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https'), '在「安全设置」中开启强制 HTTPS，避免 Cookie 明文传输');
$checks[] = array('安装目录已删除', !is_dir(ROOT . '/install'), '安装完成后请删除 install 目录，否则他人可重装覆盖数据');
$checks[] = array('调试模式已关闭', empty($CONFIG['debug']), '生产环境必须关闭 debug，避免泄漏路径与 SQL 结构');
$checks[] = array('登录失败锁定已开启', (int)opt('login_max_attempts', 5) > 0, '建议设置为 5 次 / 15 分钟');
$checks[] = array('CSRF 防护已开启', opt_bool('csrf_enable'), '所有表单提交需校验令牌');
$checks[] = array('后台 IP 白名单', trim(opt('admin_ip_whitelist')) !== '', '如使用固定 IP 办公，建议开启白名单');
$checks[] = array('配置文件权限收紧', (function () { $f = ROOT . '/config/config.php'; return is_file($f) && (fileperms($f) & 0777) <= 0640; })(), '建议 chmod 640 config/config.php');
$checks[] = array('评论审核策略', opt('comment_moderation', 'guest') !== 'none', '建议至少对游客首条评论进行审核');
// 运行环境检查（性能与扩展）
$envChecks = array();
$envChecks[] = array('PHP 版本 ≥ 8.1', version_compare(PHP_VERSION, '8.1.0', '>='), '当前 ' . PHP_VERSION . '，建议 8.2 / 8.3 以获得更好性能');
$envChecks[] = array('PDO MySQL 扩展', extension_loaded('pdo_mysql'), '必需，缺失将无法连接数据库');
$envChecks[] = array('mbstring 扩展', extension_loaded('mbstring'), '必需，处理中文截取与编码');
$envChecks[] = array('GD 或 Imagick（图片处理）', extension_loaded('gd') || extension_loaded('imagick'), '用于封面裁剪、缩放与 WebP 转换');
$envChecks[] = array('cURL 扩展（第三方登录）', extension_loaded('curl'), 'QQ / 微信 / 微博登录与部分外链抓取依赖');
$envChecks[] = array('OpenSSL 扩展', extension_loaded('openssl'), 'HTTPS 与 OAuth 签名依赖');
$envChecks[] = array('OPcache 已开启', function_exists('opcache_get_status') && @opcache_get_status(false) !== false, '开启后 PHP 执行速度可提升 2-3 倍，强烈建议生产环境开启');
$envChecks[] = array('Redis 扩展（可选）', extension_loaded('redis'), '安装 phpredis 后可切换 Redis 缓存，高并发场景更快');
$envChecks[] = array('storage 目录可写', is_writable(ROOT . '/storage'), '缓存与日志写入目录，权限建议 755 且属主为 Web 用户');
$envChecks[] = array('uploads 目录可写', is_writable(ROOT . '/uploads'), '附件上传目录，需允许写但禁止执行 PHP');
$envChecks[] = array('伪静态已生效', (function () {
    $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    return strpos($uri, 'index.php') === false && strpos($uri, '.php') === false;
})(), '若前台文章链接带 index.php，说明伪静态未配置，会影响 SEO 与 sitemap 一致性');
$envChecks[] = array('HTTP/3 提示头已开启', opt_bool('http3_alt_svc'), '服务器支持 QUIC 时在「静态资源 / CDN」中勾选，可再减少一个 RTT');
$envChecks[] = array('首屏样式预加载', opt_bool('preload_css', true), 'Link preload 提前加载 CSS，HTTP/2、HTTP/3 下收益明显');
$envPass = 0;
foreach ($envChecks as $c) { if ($c[1]) { $envPass++; } }

$passCount = 0;
foreach ($checks as $c) {
    if ($c[1]) {
        $passCount++;
    }
}
?>
<div class="grid-cards">
  <a class="stat" href="<?php echo e(admin_url('p=posts')); ?>" style="text-decoration:none;color:inherit"><div class="bar"></div><div class="label"><?php echo t('文章总数'); ?></div><div class="num"><?php echo $stats['posts']; ?></div><div class="hint"><?php echo t('已发布 %d 篇', array($stats['published'])); ?></div></a>
  <a class="stat orange" href="<?php echo e(admin_url('p=comments&status=pending')); ?>" style="text-decoration:none;color:inherit"><div class="bar"></div><div class="label"><?php echo t('待审评论'); ?></div><div class="num"><?php echo $stats['pending']; ?></div><div class="hint"><?php echo t('共 %d 条评论', array($stats['comments'])); ?></div></a>
  <a class="stat green" href="<?php echo e(admin_url('p=posts')); ?>" style="text-decoration:none;color:inherit"><div class="bar"></div><div class="label"><?php echo t('累计浏览'); ?></div><div class="num"><?php echo int_compact($stats['views']); ?></div><div class="hint"><?php echo t('注册用户 %d 人', array($stats['users'])); ?></div></a>
  <a class="stat purple" href="<?php echo e(admin_url('p=attachments')); ?>" style="text-decoration:none;color:inherit"><div class="bar"></div><div class="label"><?php echo t('附件占用'); ?></div><div class="num"><?php echo Uploader::humanSize($stats['att_size']); ?></div><div class="hint"><?php echo t('共 %d 个文件', array($stats['attachments'])); ?></div></a>
  <?php if ($orderStats): ?>
  <a class="stat green" href="<?php echo e(admin_url('p=orders')); ?>" style="text-decoration:none;color:inherit">
    <div class="bar"></div><div class="label"><?php echo t('产品订单'); ?></div>
    <div class="num"><?php echo (int)$orderStats['all']; ?></div>
    <div class="hint"><?php echo t('待付款 %d · 待发货 %d', array($orderStats['pending'], $orderStats['paid'])); ?></div>
  </a>
  <?php endif; ?>
</div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <h2><?php echo t('最近操作记录'); ?></h2>
        <a class="btn small" href="<?php echo e(admin_url('p=logs')); ?>"><?php echo t('查看全部'); ?> →</a>
      </div>
      <div class="table-wrap">
        <table class="data">
          <thead><tr><th><?php echo t('时间'); ?></th><th><?php echo t('操作人'); ?></th><th><?php echo t('操作内容'); ?></th><th><?php echo t('IP 地址'); ?></th></tr></thead>
          <tbody>
          <?php if (!$recentLogs): ?>
            <tr><td colspan="4" class="empty"><?php echo t('暂无操作记录'); ?></td></tr>
          <?php endif; ?>
          <?php foreach ($recentLogs as $lg): ?>
            <tr>
              <td><span class="muted"><?php echo date_fmt($lg['created_at'], 'm-d H:i'); ?></span></td>
              <td><?php echo e($lg['username']); ?><br><small class="muted"><?php echo e($lg['location'] !== '' ? $lg['location'] : ''); ?></small></td>
              <td><strong><?php echo e($lg['action']); ?></strong><?php if ($lg['target']): ?> <span class="muted">· <?php echo e($lg['target']); ?></span><?php endif; ?><div class="logdetail"><?php echo e(mb_substr($lg['detail'], 0, 140)); ?></div></td>
              <td><a href="<?php echo e(admin_url('p=logs&ip=' . urlencode($lg['ip']))); ?>" title="<?php echo t('查看该 IP 的全部操作'); ?>"><code><?php echo e($lg['ip']); ?></code></a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($lastLogin): ?>
        <div class="hint" style="margin-top:12px"><?php echo t('本次登录来源：'); ?><strong><?php echo e($lastLogin['ip']); ?></strong> · <?php echo e(Security::ua($lastLogin['ua'])); ?> · <?php echo e(date_fmt($lastLogin['created_at'], 'Y-m-d H:i:s')); ?>
          <a href="<?php echo e(admin_url('p=logs&ip=' . urlencode($lastLogin['ip']))); ?>" style="margin-left:6px;color:var(--brand)"><?php echo t('查看该 IP 的全部操作'); ?> →</a>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-head"><h2><?php echo t('最新评论'); ?></h2><a class="btn small" href="<?php echo e(admin_url('p=comments')); ?>"><?php echo t('评论审核'); ?></a></div>
      <div class="table-wrap">
        <table class="data">
          <tbody>
          <?php foreach ($recentComments as $cm): ?>
            <tr>
              <td style="width:140px"><strong><?php echo e($cm['author']); ?></strong><div class="muted"><?php echo e($cm['ip']); ?></div></td>
              <td><?php echo e(mb_substr($cm['content'], 0, 90)); ?><div class="muted"><?php echo e($cm['title']); ?></div></td>
              <td style="width:90px"><?php echo badge_status($cm['status']); ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$recentComments): ?><tr><td class="empty"><?php echo t('还没有评论'); ?></td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2><?php echo t('安全体检'); ?></h2><span class="pill <?php echo $passCount === count($checks) ? 'green' : 'orange'; ?>"><?php echo $passCount . '/' . count($checks); ?></span></div>
      <div class="progress" style="margin-bottom:14px"><i style="width:<?php echo round($passCount / max(1, count($checks)) * 100); ?>%"></i></div>
      <?php foreach ($checks as $c): ?>
        <div style="display:flex;gap:9px;padding:7px 0;border-bottom:1px dashed #f0f3f8;font-size:12.5px">
          <span style="color:<?php echo $c[1] ? '#0e9f6e' : '#e02424'; ?>;font-weight:700"><?php echo $c[1] ? '✓' : '!'; ?></span>
          <div><strong><?php echo e(t($c[0])); ?></strong><?php if (!$c[1]): ?><div class="hint"><?php echo e(t($c[2])); ?></div><?php endif; ?></div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="card">
      <div class="card-head"><h2><?php echo t('运行环境体检'); ?></h2><span class="pill <?php echo $envPass === count($envChecks) ? 'green' : 'orange'; ?>"><?php echo $envPass . '/' . count($envChecks); ?></span></div>
      <div class="progress" style="margin-bottom:14px"><i style="width:<?php echo round($envPass / max(1, count($envChecks)) * 100); ?>%"></i></div>
      <?php foreach ($envChecks as $c): ?>
        <div style="display:flex;gap:9px;padding:7px 0;border-bottom:1px dashed #f0f3f8;font-size:12.5px">
          <span style="color:<?php echo $c[1] ? '#0e9f6e' : '#e02424'; ?>;font-weight:700"><?php echo $c[1] ? '✓' : '!'; ?></span>
          <div><strong><?php echo e(t($c[0])); ?></strong><?php if (!$c[1]): ?><div class="hint"><?php echo e(t($c[2])); ?></div><?php endif; ?></div>
        </div>
      <?php endforeach; ?>
      <div class="hint" style="margin-top:10px"><?php echo t('带「!」的项目不影响使用，但补齐后性能与安全性更好。'); ?></div>
    </div>

    <div class="card">
      <div class="card-head"><h2><?php echo t('系统信息'); ?></h2><button class="btn small" data-clear-cache><?php echo t('清理缓存'); ?></button></div>
      <dl class="kv">
        <dt>Lanxu CMS</dt><dd>v<?php echo APP_VERSION; ?></dd>
        <dt>PHP</dt><dd><?php echo PHP_VERSION; ?></dd>
        <dt>MySQL</dt><dd><?php echo e($mysqlVer); ?></dd>
        <dt><?php echo t('缓存驱动'); ?></dt><dd><?php echo e(Cache::status()); ?>（<?php echo $cacheStats['files']; ?> <?php echo t('个文件'); ?> / <?php echo Uploader::humanSize($cacheStats['size']); ?>）</dd>
        <dt><?php echo t('页面缓存'); ?></dt><dd><?php echo opt_bool('page_cache_enable') ? t('已开启') : t('未开启'); ?></dd>
        <dt><?php echo t('当前主题'); ?></dt><dd><?php echo e(opt('theme')); ?></dd>
        <dt><?php echo t('站点地址'); ?></dt><dd><?php echo e(site_url('/')); ?></dd>
        <dt><?php echo t('服务器'); ?></dt><dd><?php echo e(isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : ''); ?></dd>
        <dt><?php echo t('上传限制'); ?></dt><dd><?php echo e(ini_get('upload_max_filesize')); ?> / <?php echo e(ini_get('post_max_size')); ?></dd>
        <dt>HTTP/3</dt><dd><?php echo opt_bool('http3_alt_svc') ? t('已输出 Alt-Svc 提示') : t('未开启（服务器支持时建议开启）'); ?></dd>
        <dt>OPcache</dt><dd><?php echo (function_exists('opcache_get_status') && @opcache_get_status(false)) ? t('已开启') : t('未开启'); ?></dd>
      </dl>
      <div class="hint" style="margin-top:10px"><?php echo t('建议：静态资源交给 CDN 并开启 Brotli + HTTP/3；数据库与本机分离时把 MySQL 连接改为内网地址。'); ?></div>
      <?php if (Cache::$lastError): ?><div class="toast error" style="margin-top:12px"><?php echo e(Cache::$lastError); ?></div><?php endif; ?>
    </div>

    <div class="card">
      <div class="card-head"><h2><?php echo t('快捷操作'); ?></h2></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn primary" href="<?php echo e(admin_url('p=post-edit')); ?>">+ <?php echo t('写文章'); ?></a>
        <a class="btn" href="<?php echo e(admin_url('p=post-edit&type=product')); ?>">+ <?php echo t('添加产品'); ?></a>
        <a class="btn" href="<?php echo e(admin_url('p=settings')); ?>"><?php echo t('系统设置'); ?></a>
        <a class="btn" href="<?php echo e(admin_url('p=optimize')); ?>"><?php echo t('优化数据库'); ?></a>
        <a class="btn" href="<?php echo e(admin_url('p=seo-check')); ?>"><?php echo t('SEO 体检'); ?></a>
      </div>
    </div>
  </div>
</div>
