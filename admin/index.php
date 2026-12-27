<?php
/**
 * 岚序 - 后台入口
 */
if (!defined('MOYU_ADMIN')) {
    define('MOYU_ADMIN', 1);
}
require_once dirname(__DIR__) . '/app/bootstrap.php';
ob_start(); // 后台整页缓冲：保存表单后可干净地 302 跳转，不出现半截页面

/* 后台入口保护：自定义入口启用后，旧 /admin 直接返回 405，不跳转、不暴露新入口 */
if (!defined('MOYU_ADMIN_ENTRY')) {
    $__entry = trim((string)opt('admin_path', 'admin'));
    if ($__entry !== '' && $__entry !== 'admin') {
        // 只允许通过当前入口目录访问；旧 /admin 目录若还在，仍然 405，不跳转暴露新入口
        $__reqPath = (string)parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
        $__siteBase = rtrim((string)parse_url(site_url('/'), PHP_URL_PATH), '/');
        $__rel = $__reqPath;
        if ($__siteBase !== '' && strpos($__rel, $__siteBase . '/') === 0) {
            $__rel = substr($__rel, strlen($__siteBase));
        }
        if ($__rel !== '/' . $__entry && strpos($__rel, '/' . $__entry . '/') !== 0) {
            http_response_code(405);
            header('Content-Type: text/plain; charset=UTF-8');
            header('X-Robots-Tag: noindex, nofollow');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo "405 Method Not Allowed\n后台入口已修改，请使用修改时邮件中的新地址；也可在数据库 options 表查看 admin_path。";
            exit;
        }
    }
}

/* 从旧版 .php 入口或旧入口壳进来时，把真实后台目录自动改名为数据库里的 admin_path，平滑升级 */
if (defined('MOYU_ADMIN_ENTRY')) {
    $__migrateTarget = admin_entry_name();
    if ($__migrateTarget !== 'admin' && basename(__DIR__) !== $__migrateTarget && function_exists('lx_admin_rename_dir')) {
        if (lx_admin_rename_dir($__migrateTarget, __DIR__)) {
            $GLOBALS['__admin_entry_override'] = $__migrateTarget;
            redirect(admin_url(), 302);
        }
    }
}

$p = get_val('p', 'dashboard');
// 后台页面白名单：直接扫描 admin/pages/*.php 生成，
// 这样以后新增页面（订单管理、客服等）不会被误判为非法页面而跳回仪表盘
$pages = array();
foreach ((array)glob(__DIR__ . '/pages/*.php') as $__pf) {
    $pages[] = basename($__pf, '.php');
}
if (!in_array($p, $pages, true)) {
    $p = 'dashboard';
}

/* ---------------- 退出 ---------------- */
if ($p === 'profile' && get_val('action') === 'logout') {
    if (isset($_GET['_token']) && hash_equals(Security::csrfToken(), $_GET['_token'])) {
        Auth::logout();
    }
    redirect(admin_url());
}

/* ---------------- 登录 ---------------- */
if (!Auth::isAdmin()) {
    $error = '';
    if (is_post()) {
        if (!Security::csrfCheck()) {
            $error = t('表单已过期，请刷新后重试');
        } elseif (Security::throttle('admin_login', 30, 600) === false) {
            $error = t('尝试过于频繁，请 10 分钟后再试');
        } elseif (!Security::captchaCheck(post_val('captcha'), 'math')) {
            $error = t('安全验证未通过，请重新计算');
        } else {
            $res = Auth::login(post_val('account'), isset($_POST['password']) ? (string)$_POST['password'] : false);
            if ($res[0]) {
                if (Auth::isAdmin()) {
                    // 跳后台首页（自定义后台入口时统一落到纯路径 /入口/）
                    redirect(admin_url());
                }
                Auth::logout();
                $error = t('该账号没有后台访问权限');
            } else {
                $error = $res[1];
            }
        }
    }
    $loginView = __DIR__ . '/login.php';
    define('MOYU_ADMIN_INCLUDED', 1);
    include $loginView;
    exit;
}

/* ---------------- 全局 CSRF 校验 ---------------- */
if (is_post() && !Security::csrfCheck()) {
    // AJAX 上传等请求直接回 JSON，避免 302 后拿到一整页 HTML 导致前端只看到 500
    if (isset($_GET['ajax'])) {
        json_out(array('ok' => false, 'msg' => t('安全令牌已过期，请刷新页面后重试')), 419);
    }
    flash('error', t('安全令牌校验失败，请重试'));
    redirect(admin_url('p=' . $p));
}

/* ---------------- AJAX：编辑器代码高亮预览 ---------------- */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'highlight') {
    $__code = isset($_POST['code']) ? (string)$_POST['code'] : '';
    if (strlen($__code) > 200000) {
        json_out(array('ok' => false, 'msg' => t('代码过长，预览最多 200KB；前台保存与高亮不受影响')), 413);
    }
    $__lang = isset($_POST['lang']) ? preg_replace('/[^a-z0-9+#]/i', '', (string)$_POST['lang']) : '';
    json_out(array('ok' => true, 'html' => highlight_code_text($__code, $__lang)));
}

/* ---------------- AJAX：上传 ---------------- */
if ($p === 'upload' || isset($_GET['ajax'])) {
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'upload') {
        if (!Auth::isAdmin()) {
            json_out(array('ok' => false, 'msg' => t('未登录')), 401);
        }
        try {
            $res = Uploader::save(isset($_FILES['file']) ? $_FILES['file'] : array(), (int)(isset($_POST['post_id']) ? $_POST['post_id'] : 0), (int)Auth::user()['id']);
        } catch (Exception $e) {
            $res = array('ok' => false, 'msg' => t('上传失败：%s', array($e->getMessage())));
        } catch (Error $e) {
            $res = array('ok' => false, 'msg' => t('上传失败：%s', array($e->getMessage())));
        }
        json_out($res);
    }
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'upload_chunk') {
        if (!Auth::isAdmin()) {
            json_out(array('ok' => false, 'msg' => t('未登录')), 401);
        }
        try {
            $res = ChunkUpload::receive(isset($_FILES['file']) ? $_FILES['file'] : array(), (int)post_val('post_id'), (int)Auth::user()['id']);
        } catch (Exception $e) {
            $res = array('ok' => false, 'msg' => t('分片上传失败：%s', array($e->getMessage())));
        } catch (Error $e) {
            $res = array('ok' => false, 'msg' => t('分片上传失败：%s', array($e->getMessage())));
        }
        json_out($res);
    }
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'upload_status') {
        if (!Auth::isAdmin()) {
            json_out(array('ok' => false, 'msg' => t('未登录')), 401);
        }
        $res = ChunkUpload::status(post_val('upload_id'), (int)Auth::user()['id']);
        json_out($res, isset($res['code']) ? (int)$res['code'] : 200);
    }
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'upload_finish') {
        if (!Auth::isAdmin()) {
            json_out(array('ok' => false, 'msg' => t('未登录')), 401);
        }
        try {
            $res = ChunkUpload::finish(post_val('upload_id'), (int)Auth::user()['id'], (int)post_val('post_id'));
        } catch (Exception $e) {
            $res = array('ok' => false, 'msg' => t('合并分片失败：%s', array($e->getMessage())));
        } catch (Error $e) {
            $res = array('ok' => false, 'msg' => t('合并分片失败：%s', array($e->getMessage())));
        }
        json_out($res);
    }
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'upload_abort') {
        if (!Auth::isAdmin()) {
            json_out(array('ok' => false, 'msg' => t('未登录')), 401);
        }
        json_out(ChunkUpload::abort(post_val('upload_id'), (int)Auth::user()['id']));
    }
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'clear-cache') {
        $ok = Cache::flush();
        audit('清理缓存', '驱动：' . Cache::status() . '；结果：' . ($ok ? '成功' : '失败'), 'cache');
        json_out(array('ok' => $ok, 'msg' => $ok ? t('缓存已清理') : t('清理失败')));
    }
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'chat-poll') {
        Chat::touchAdmin();
        $cid = (int)get_val('c');
        $since = (int)get_val('since');
        $msgs = $cid ? Chat::messages($cid, $since) : array();
        if ($cid) {
            Chat::markRead($cid, 'admin');
        }
        json_out(array('ok' => true, 'messages' => $msgs, 'unread' => Chat::unreadForAdmin()));
    }
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'chat-unread') {
        Chat::touchAdmin();
        json_out(array('ok' => true, 'unread' => Chat::unreadForAdmin()));
    }
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'stats') {
        $st = Cache::stats();
        json_out(array('ok' => true, 'driver' => Cache::status(), 'files' => $st['files'], 'size' => Uploader::humanSize($st['size']), 'error' => Cache::$lastError));
    }
}

$user = Auth::user();

function badge_status($s)
{
    $roles = Roles::all();
    if (isset($roles[$s])) {
        return Roles::badge($s);
    }
    $map = array(
        'publish' => array('已发布', 'green'), 'draft' => array('草稿', 'orange'), 'private' => array('私密', ''),
        'approved' => array('已通过', 'green'), 'pending' => array('待审核', 'orange'), 'spam' => array('垃圾', 'red'),
        'admin' => array('超级管理员', 'red'), 'editor' => array('编辑', 'orange'), 'subscriber' => array('订阅者', ''),
    );
    $row = isset($map[$s]) ? $map[$s] : array($s, '');
    return '<span class="pill ' . $row[1] . '">' . e(t($row[0])) . '</span>';
}

function admin_pager($page, $total, $per, $base)
{
    $pages = max(1, (int)ceil($total / max(1, $per)));
    if ($pages <= 1) {
        return '';
    }
    $sep = strpos($base, '?') === false ? '?' : '&';
    $html = '<div class="pager">';
    for ($i = 1; $i <= $pages; $i++) {
        if ($pages > 12 && $i > 3 && $i < $pages - 2 && abs($i - $page) > 1) {
            if ($i === 4) {
                $html .= '<span>…</span>';
            }
            continue;
        }
        $html .= $i === $page ? '<span class="current">' . $i . '</span>' : '<a href="' . e($base . $sep . 'page=' . $i) . '">' . $i . '</a>';
    }
    $html .= '</div>';
    return $html;
}

// 侧栏徽标：文章/产品/待审评论/附件数量变化不频繁，缓存 60 秒，
// 避免每打开一个后台页面都跑 4 条 COUNT(*)（数据量大时这是后台「一卡一卡」的主因）。
$__navCounts = Cache::remember('admin_nav_counts', 60, function () {
    return array(
        'posts' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('posts') . ' WHERE type=\'post\''),
        'products' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('posts') . ' WHERE type=\'product\''),
        'comments_pending' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' WHERE status=\'pending\''),
        'attachments' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('attachments')),
    );
});
$counts = array(
    'posts' => isset($__navCounts['posts']) ? (int)$__navCounts['posts'] : 0,
    'products' => isset($__navCounts['products']) ? (int)$__navCounts['products'] : 0,
    'comments_pending' => isset($__navCounts['comments_pending']) ? (int)$__navCounts['comments_pending'] : 0,
    'attachments' => isset($__navCounts['attachments']) ? (int)$__navCounts['attachments'] : 0,
    'orders_pending' => 0,
    'chat_unread' => 0,
);
// 侧栏未读/待付款徽标：缓存 15 秒，客服页自身轮询仍取实时值
try {
    $counts['chat_unread'] = (int)Cache::remember('admin_chat_unread', 15, function () {
        return Chat::unreadForAdmin();
    });
} catch (Exception $e) {
    $counts['chat_unread'] = 0;
} catch (Error $e) {
    $counts['chat_unread'] = 0;
}
// 订单表可能是升级后新建的，单独取，取不到就当 0，避免后台整页 500
try {
    $counts['orders_pending'] = (int)Cache::remember('admin_orders_pending', 15, function () {
        return (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('orders') . ' WHERE status=?', array('pending'));
    });
} catch (Exception $e) {
    $counts['orders_pending'] = 0;
}
$titleMap = array(
    'dashboard' => t('控制台'), 'posts' => t('文章管理'), 'post-edit' => t('编辑内容'),
    'comments' => t('评论审核'), 'attachments' => t('附件管理'),
    'ads' => t('广告位管理'), 'links' => t('友情链接'), 'users' => t('用户管理'),
    'logs' => t('安全审计日志'), 'login-alert' => t('登录提醒'), 'settings' => t('系统设置'), 'optimize' => t('数据库优化'), 'orders' => t('订单管理'), 'chat-settings' => t('客服设置'), 'nav' => t('导航菜单'),
    'profile' => t('个人资料'), 'chat' => t('在线客服'), 'seo-check' => t('SEO 体检'),
);
$pageTitle = isset($titleMap[$p]) ? $titleMap[$p] : t('控制台');
// 当前正在编辑的内容类型：编辑页地址里没有 type 时按 ID 查一次，保证侧栏高亮和标题不串
$__navType = get_val('type');
if ($p === 'post-edit' && $__navType === '' && (int)get_val('id') > 0) {
    $__navType = (string)DB::val('SELECT type FROM ' . DB::table('posts') . ' WHERE id=?', array((int)get_val('id')));
}
if ($p === 'posts' || $p === 'post-edit') {
    $pageTitle = $__navType === 'product' ? t('产品展示') : ($__navType === 'page' ? t('独立页面') : t('文章管理'));
}
// 站长专属页面：即使手输地址，团队/编辑账号也进不去
if (in_array($p, array('settings', 'optimize', 'users', 'logs', 'login-alert', 'chat-settings', 'nav'), true) && !Auth::isSuper()) {
    $p = 'dashboard';
    $pageTitle = t('控制台');
}
// v2.0.0：分类功能已永久移除；即使手输 p=categories 也回控制台，不保留入口
if ($p === 'categories') {
    $p = 'dashboard';
    $pageTitle = t('控制台');
}
// 按身份能力再拦一层：订单/友链/广告只给网站团队，内容类给编辑及以上
$__capPages = array(
    'orders' => 'orders.manage', 'links' => 'links.manage', 'ads' => 'ads.manage',
    'chat' => 'chat.manage', 'comments' => 'comment.moderate',
    'attachments' => 'media.manage', 'posts' => 'content.manage', 'post-edit' => 'content.manage',
    'seo-check' => 'admin.access',
);
if (isset($__capPages[$p]) && !Auth::can($__capPages[$p])) {
    $p = 'dashboard';
    $pageTitle = t('控制台');
}

$pageFile = __DIR__ . '/pages/' . $p . '.php';
?>
<!doctype html>
<html lang="<?php echo locale() === 'en' ? 'en' : 'zh-CN'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo e($pageTitle); ?> - <?php echo e(opt('site_name')); ?></title>
<link rel="stylesheet" href="<?php echo e(admin_asset('/admin.css')); ?>">
<link rel="icon" href="<?php echo e(opt('site_favicon') ? upload_url(opt('site_favicon')) : asset('/assets/img/favicon.svg')); ?>">
<script>window.MY_ADMIN={url:'<?php echo e(admin_url()); ?>',token:'<?php echo e(Security::csrfToken()); ?>',chunk:<?php echo json_encode(ChunkUpload::clientConfig(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>};</script>
</head>
<body class="admin-body">
<aside class="sidebar" id="sidebar">
  <div class="side-brand">
    <a href="<?php echo e(admin_url()); ?>">
      <span class="brand-logo"><?php echo e(mb_substr(opt('site_name', 'M'), 0, 1, 'UTF-8')); ?></span>
      <span class="brand-text"><?php echo e(opt('site_name')); ?><small>Lanxu CMS v<?php echo APP_VERSION; ?></small></span>
    </a>
  </div>
  <nav class="side-nav">
    <div class="nav-group"><?php echo t('内容'); ?></div>
    <a class="nav-link <?php echo $p === 'dashboard' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=dashboard')); ?>"><?php echo t('控制台'); ?></a>
    <a class="nav-link <?php echo (in_array($p, array('posts', 'post-edit'), true) && $__navType !== 'product' && $__navType !== 'page') ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=posts')); ?>"><?php echo t('文章管理'); ?><span class="badge"><?php echo $counts['posts']; ?></span></a>
    <a class="nav-link <?php echo (in_array($p, array('posts', 'post-edit'), true) && $__navType === 'product') ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=posts&type=product')); ?>"><?php echo t('产品展示'); ?><span class="badge"><?php echo $counts['products']; ?></span></a>
    <a class="nav-link <?php echo (in_array($p, array('posts', 'post-edit'), true) && $__navType === 'page') ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=posts&type=page')); ?>"><?php echo t('独立页面'); ?></a>
    <?php if (Auth::can('orders.manage')): ?>
      <a class="nav-link <?php echo $p === 'orders' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=orders')); ?>"><?php echo t('订单管理'); ?><?php if ($counts['orders_pending']): ?><span class="badge warn"><?php echo $counts['orders_pending']; ?></span><?php endif; ?></a>
    <?php endif; ?>
    <?php if (Auth::isSuper()): ?>
      <a class="nav-link <?php echo $p === 'nav' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=nav')); ?>"><?php echo t('导航菜单'); ?></a>
    <?php endif; ?>
    <a class="nav-link <?php echo $p === 'comments' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=comments')); ?>"><?php echo t('评论审核'); ?><?php if ($counts['comments_pending']): ?><span class="badge warn"><?php echo $counts['comments_pending']; ?></span><?php endif; ?></a>
    <a class="nav-link <?php echo $p === 'attachments' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=attachments')); ?>"><?php echo t('附件管理'); ?><span class="badge"><?php echo $counts['attachments']; ?></span></a>
    <?php if (Auth::can('ads.manage')): ?>
      <a class="nav-link <?php echo $p === 'ads' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=ads')); ?>"><?php echo t('广告位'); ?></a>
    <?php endif; ?>
    <?php if (Auth::can('links.manage')): ?>
      <a class="nav-link <?php echo $p === 'links' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=links')); ?>"><?php echo t('友情链接'); ?></a>
    <?php endif; ?>
    <div class="nav-group"><?php echo t('运营'); ?></div>
    <?php if (Auth::can('chat.manage')): ?>
      <a class="nav-link <?php echo $p === 'chat' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=chat')); ?>"><?php echo t('在线客服'); ?><?php if ($counts['chat_unread']): ?><span class="badge warn"><?php echo $counts['chat_unread']; ?></span><?php endif; ?></a>
    <?php endif; ?>
    <?php if (Auth::isSuper()): ?>
      <a class="nav-link <?php echo $p === 'chat-settings' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=chat-settings')); ?>"><?php echo t('客服设置'); ?></a>
      <a class="nav-link <?php echo $p === 'settings' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=settings')); ?>"><?php echo t('系统设置'); ?></a>
      <a class="nav-link <?php echo $p === 'optimize' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=optimize')); ?>"><?php echo t('数据库优化'); ?></a>
      <a class="nav-link <?php echo $p === 'users' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=users')); ?>"><?php echo t('用户管理'); ?></a>
      <a class="nav-link <?php echo $p === 'login-alert' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=login-alert')); ?>"><?php echo t('登录提醒'); ?></a>
      <a class="nav-link <?php echo $p === 'logs' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=logs')); ?>"><?php echo t('安全审计'); ?></a>
    <?php endif; ?>
    <a class="nav-link <?php echo $p === 'seo-check' ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=seo-check')); ?>"><?php echo t('SEO 体检'); ?></a>
    <div class="side-foot">
      <a href="<?php echo e(site_url('/')); ?>" target="_blank"><?php echo t('访问站点'); ?> ↗</a>
      <a href="<?php echo e(admin_url('p=profile&action=logout&_token=' . urlencode(Security::csrfToken()))); ?>"><?php echo t('退出登录'); ?></a>
    </div>
  </nav>
</aside>
<div class="main">
  <header class="topbar">
    <button class="menu-btn" id="menuBtn" aria-label="menu"><?php echo icon('menu', 'menu-icon', 20); ?></button>
    <div class="crumb"><a href="<?php echo e(admin_url()); ?>"><?php echo t('后台'); ?></a> / <span><?php echo e($pageTitle); ?></span></div>
    <div class="top-right">
      <a class="top-link" href="<?php echo e(site_url('/')); ?>" target="_blank"><?php echo t('查看站点'); ?></a>
      <a class="top-link" href="<?php echo e(lang_switch_url()); ?>"><?php echo locale() === 'en' ? '中文' : 'English'; ?></a>
      <div class="user-chip"><img src="<?php echo e(!empty($user['avatar']) ? upload_url($user['avatar']) : asset('/assets/img/avatar-default.png')); ?>" alt="" width="64" height="64" loading="lazy" decoding="async"><span><?php echo e($user['nickname'] ? $user['nickname'] : $user['username']); ?> <?php echo Roles::badge(isset($user['role']) ? $user['role'] : 'subscriber', 'sm'); ?><small><?php echo e($user['last_login_ip']); ?></small></span></div>
    </div>
  </header>
  <div class="content">
    <?php foreach (flash_get() as $f): ?>
      <div class="toast <?php echo e($f['type']); ?>"><?php echo e($f['msg']); ?></div>
    <?php endforeach; ?>
    <?php
    if (is_file($pageFile)) {
        include $pageFile;
    } else {
        echo '<div class="card">' . t('页面不存在') . '</div>';
    }
    ?>
  </div>
  <footer class="admin-foot"><span>Lanxu CMS v<?php echo APP_VERSION; ?> · PHP <?php echo PHP_VERSION; ?> · IP <?php echo e(Security::ip()); ?></span><?php echo redis_footer_status(); ?></footer>
</div>
<script src="<?php echo e(asset('/assets/js/resumable-upload.js')); ?>"></script>
<script src="<?php echo e(admin_asset('/admin.js')); ?>"></script>
<?php if (is_file(__DIR__ . '/assets/editor.js') && in_array($p, array('post-edit'), true)): ?>
<script src="<?php echo e(admin_asset('/editor.js')); ?>"></script>
<?php endif; ?>
</body>
</html>
