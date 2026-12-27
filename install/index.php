<?php
/**
 * 岚序 - 安装向导（中英双语，5 步）
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
// 先开缓冲：PHP 8.4+ 的弃用提示、BOM、空白都不会再破坏 header() 跳转
ob_start();
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
$sessionBroken = (session_status() !== PHP_SESSION_ACTIVE || session_id() === '');

$root = dirname(__DIR__);
$cfgFile = $root . '/config/config.php';
// 安装页版本跟随程序，不在页脚写死
$appVersion = '2.1.0';
if (is_file($root . '/app/bootstrap.php')) {
    $__bs = (string)@file_get_contents($root . '/app/bootstrap.php');
    if (preg_match("/APP_VERSION',\s*'([^']+)'/", $__bs, $__m)) {
        $appVersion = $__m[1];
    }
}
$installed = false;
if (is_file($cfgFile)) {
    $raw = (string)@file_get_contents($cfgFile);
    $installed = strpos($raw, "'installed' => true") !== false;
}

// 已安装时按数据库里的 admin_path 给出后台地址：站长改过入口后，这里的「进入后台」仍能直达新入口
$__adminHref = '../admin/index.php';
if ($installed && is_file($cfgFile)) {
    $__cfg = @include $cfgFile;
    if (is_array($__cfg) && !empty($__cfg['db']['name'])) {
        try {
            $__d = $__cfg['db'];
            $__pdo = new PDO('mysql:host=' . $__d['host'] . ';port=' . (int)$__d['port'] . ';dbname=' . $__d['name'] . ';charset=utf8mb4',
                $__d['user'], $__d['pass'], array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3));
            $__st = $__pdo->query('SELECT v FROM `' . $__d['prefix'] . "options` WHERE k='admin_path' LIMIT 1");
            $__slug = $__st ? (string)$__st->fetchColumn() : '';
            if ($__slug !== '' && $__slug !== 'admin' && preg_match('/^[a-z0-9_\-]{3,30}$/', $__slug)) {
                $__entryDir = dirname(__DIR__) . '/' . $__slug;
                $__adminHref = is_file($__entryDir . '/index.php') ? '../' . $__slug . '/index.php' : '../' . $__slug . '.php';
            }
        } catch (Exception $e) {
            // 读不到就保持默认 /admin
        }
    }
}

$lang = isset($_GET['lang']) ? $_GET['lang'] : (isset($_SESSION['install_lang']) ? $_SESSION['install_lang'] : 'zh-cn');
$lang = $lang === 'en' ? 'en' : 'zh-cn';
$_SESSION['install_lang'] = $lang;

function L($zh, $en)
{
    global $lang;
    return $lang === 'en' ? $en : $zh;
}
function h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function step_url($n)
{
    global $lang;
    return '?step=' . $n . '&lang=' . $lang;
}
function guess_url()
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $base = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
    return $scheme . '://' . $_SERVER['HTTP_HOST'] . $base;
}
function dir_writable($path)
{
    if (!is_dir($path)) {
        @mkdir($path, 0755, true);
    }
    return is_dir($path) && is_writable($path);
}
function token()
{
    if (empty($_SESSION['install_token'])) {
        $_SESSION['install_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['install_token'];
}
function check_token()
{
    return isset($_POST['_token']) && isset($_SESSION['install_token']) && hash_equals($_SESSION['install_token'], $_POST['_token']);
}

$data = isset($_SESSION['install']) ? $_SESSION['install'] : array();
$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
if ($step < 1 || $step > 5) {
    $step = 1;
}
$errors = array();
$needWipe = false;
$oldDb = isset($data['db']) ? $data['db'] : array();
$oldAdmin = isset($data['admin']) ? $data['admin'] : array();

$requirements = array(
    array('PHP >= 7.4', PHP_VERSION, version_compare(PHP_VERSION, '7.4.0', '>='), true),
    array('PDO MySQL 扩展', extension_loaded('pdo_mysql') ? 'OK' : '未安装', extension_loaded('pdo_mysql'), true),
    array('mbstring 扩展', extension_loaded('mbstring') ? 'OK' : '未安装', extension_loaded('mbstring'), true),
    array('fileinfo 扩展', extension_loaded('fileinfo') ? 'OK' : '未安装', extension_loaded('fileinfo'), true),
    array('GD 图像库（图片压缩）', extension_loaded('gd') ? 'OK' : '未安装', extension_loaded('gd'), false),
    array('Redis 扩展（可选缓存）', extension_loaded('redis') ? 'OK' : '未安装', extension_loaded('redis'), false),
    array('cURL 扩展（第三方登录）', extension_loaded('curl') ? 'OK' : '未安装', extension_loaded('curl'), false),
    array('PHP 会话 session', $sessionBroken ? '不可用' : 'OK', !$sessionBroken, true),
    array('config/ 可写', is_dir($root . '/config') ? (is_writable($root . '/config') ? 'OK' : '不可写') : '目录不存在', dir_writable($root . '/config'), true),
    array('uploads/ 可写', dir_writable($root . '/uploads') ? 'OK' : '不可写', dir_writable($root . '/uploads'), true),
    array('storage/ 可写', dir_writable($root . '/storage') ? 'OK' : '不可写', dir_writable($root . '/storage'), true),
    array('storage/cache/ 可写', dir_writable($root . '/storage/cache') ? 'OK' : '不可写', dir_writable($root . '/storage/cache'), true),
);

$requirementOk = true;
foreach ($requirements as $r) {
    if ($r[3] && !$r[2]) {
        $requirementOk = false;
    }
}

if ($step === 2 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_token()) {
        $errors[] = L('会话校验失败，请刷新页面重试。', 'Session token mismatch, please refresh.');
    } else {
        $db = array(
            'host' => trim(isset($_POST['db_host']) ? $_POST['db_host'] : '127.0.0.1'),
            'port' => (int)(isset($_POST['db_port']) ? $_POST['db_port'] : 3306),
            'name' => trim(isset($_POST['db_name']) ? $_POST['db_name'] : ''),
            'user' => trim(isset($_POST['db_user']) ? $_POST['db_user'] : ''),
            'pass' => (string)(isset($_POST['db_pass']) ? $_POST['db_pass'] : ''),
            'prefix' => trim(isset($_POST['db_prefix']) ? $_POST['db_prefix'] : 'my_'),
            'create' => !empty($_POST['db_create']),
        );
        if ($db['name'] === '' || $db['user'] === '') {
            $errors[] = L('数据库名与用户名不能为空。', 'Database name and username are required.');
        }
        if (!preg_match('/^[A-Za-z0-9_]{1,15}$/', $db['prefix'])) {
            $errors[] = L('表前缀只能包含字母、数字、下划线，长度 1-15。', 'Table prefix must be 1-15 chars of letters, numbers or underscore.');
        }
        if (!$errors) {
            try {
                $dsn = 'mysql:host=' . $db['host'] . ';port=' . $db['port'] . ';charset=utf8mb4';
                $pdo = new PDO($dsn, $db['user'], $db['pass'], array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5));
                if ($db['create']) {
                    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $db['name']) . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                }
                $pdo->exec('USE `' . str_replace('`', '', $db['name']) . '`');
                $data['db'] = $db;
                $_SESSION['install'] = $data;
                header('Location: ' . step_url(3));
                exit;
            } catch (PDOException $e) {
                $errors[] = L('数据库连接失败：', 'Database connection failed: ') . $e->getMessage();
            }
        }
        // 连接失败时只回填表单，不写入会话，避免带着坏配置进入下一步
        $oldDb = $db;
    }
}

if ($step === 2 && $_SERVER['REQUEST_METHOD'] === 'GET' && !empty($data['db'])) {
    $oldDb = $data['db'];
}

if ($step === 3 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($data['db'])) {
        header('Location: ' . step_url(2));
        exit;
    }
    if (!check_token()) {
        $errors[] = L('会话校验失败，请刷新页面重试。', 'Session token mismatch, please refresh.');
    }
    $admin = array(
        'username' => trim(isset($_POST['admin_user']) ? $_POST['admin_user'] : ''),
        'email' => trim(isset($_POST['admin_email']) ? $_POST['admin_email'] : ''),
        'password' => (string)(isset($_POST['admin_pass']) ? $_POST['admin_pass'] : ''),
        'confirm' => (string)(isset($_POST['admin_pass2']) ? $_POST['admin_pass2'] : ''),
    );
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $admin['username'])) {
        $errors[] = L('管理员账号需为 3-20 位字母、数字或下划线。', 'Admin username must be 3-20 letters, numbers or underscore.');
    }
    if (!filter_var($admin['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = L('请填写有效的管理员邮箱。', 'Please enter a valid admin email.');
    }
    if (strlen($admin['password']) < 8) {
        $errors[] = L('管理员密码至少 8 位，建议包含大小写字母与数字。', 'Admin password must be at least 8 characters.');
    }
    if ($admin['password'] !== $admin['confirm']) {
        $errors[] = L('两次输入的密码不一致。', 'Passwords do not match.');
    }
    if (!$errors) {
        $data['admin'] = $admin;
        $_SESSION['install'] = $data;
        header('Location: ' . step_url(4));
        exit;
    }
    // 校验失败只回填，不能写进会话（否则密码错误也能往下走）
    $oldAdmin = $admin;
}

if ($step === 3 && $_SERVER['REQUEST_METHOD'] === 'GET' && !empty($data['admin'])) {
    $oldAdmin = $data['admin'];
}

if ($step === 4 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($data['db'])) {
        header('Location: ' . step_url(1));
        exit;
    }
    if (empty($data['admin'])) {
        header('Location: ' . step_url(3));
        exit;
    }
    if (!check_token()) {
        $errors[] = L('会话校验失败，请刷新页面重试。', 'Session token mismatch, please refresh.');
    }
    $site = array(
        'name' => trim(isset($_POST['site_name']) ? $_POST['site_name'] : '岚序'),
        'url' => trim(isset($_POST['site_url']) ? $_POST['site_url'] : guess_url()),
        'subtitle' => trim(isset($_POST['site_subtitle']) ? $_POST['site_subtitle'] : ''),
        'desc' => trim(isset($_POST['site_desc']) ? $_POST['site_desc'] : ''),
        'locale' => (isset($_POST['locale']) && $_POST['locale'] === 'en') ? 'en' : 'zh-cn',
        'theme' => (isset($_POST['theme']) && $_POST['theme'] === 'justnews') ? 'justnews' : 'dux',
        'demo' => !empty($_POST['demo']),
    );
    if ($site['name'] === '') {
        $errors[] = L('站点名称不能为空。', 'Site name is required.');
    }
    if (!preg_match('#^https?://#i', $site['url'])) {
        $errors[] = L('站点地址需以 http:// 或 https:// 开头。', 'Site URL must start with http:// or https://.');
    }
    if (!$errors) {
        try {
            $db = $data['db'];
            $dsn = 'mysql:host=' . $db['host'] . ';port=' . $db['port'] . ';dbname=' . $db['name'] . ';charset=utf8mb4';
            $pdo = new PDO($dsn, $db['user'], $db['pass'], array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));

            $sqlFile = __DIR__ . '/schema.sql';
            $rawSql = (string)file_get_contents($sqlFile);
            $prefixedSql = str_replace('{{p}}', $db['prefix'], $rawSql);

            // 0. 旧数据检测：上次装到一半（或已经装过）时，直接写会撞 uk_username 之类的唯一键
            $hasOld = false;
            foreach (array('users', 'categories', 'options') as $__t) {
                try {
                    if ((int)$pdo->query('SELECT COUNT(*) FROM `' . $db['prefix'] . $__t . '`')->fetchColumn() > 0) {
                        $hasOld = true;
                        break;
                    }
                } catch (Exception $e) {
                    // 表还不存在，说明是全新库
                }
            }
            if ($hasOld && empty($_POST['force_wipe'])) {
                $errors[] = L('表前缀「' . $db['prefix'] . '」下已经有一份安装数据（很可能是上次装到一半留下的），直接安装会撞用户名/分类唯一键。请勾选页面下方「清空旧数据后重装」，或回上一步换一个表前缀（例如 my2_）。', 'Existing data found under prefix "' . $db['prefix'] . '". Tick "Wipe existing data" below or change the table prefix.');
                $needWipe = true;
            } else {
            if ($hasOld) {
                // 只删当前前缀下、且是 schema 里定义过的表，不碰同库其他程序的数据
                @unlink(__DIR__ . '/install.lock');
                if (preg_match_all('/CREATE TABLE IF NOT EXISTS `([^`]+)`/', $prefixedSql, $__m)) {
                    foreach ($__m[1] as $__tb) {
                        $pdo->exec('DROP TABLE IF EXISTS `' . $__tb . '`');
                    }
                }
            }

            // 1. 建表
            $sql = $prefixedSql;
            $statements = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql)));
            foreach ($statements as $stmt) {
                if ($stmt !== '' && strtoupper(substr($stmt, 0, 2)) !== '--') {
                    $pdo->exec($stmt);
                }
            }

            // 建表是 DDL，会隐式提交，所以事务从这里开始：数据写入要么全成、要么全回滚
            // 某些环境（如 Dolt、部分云数据库代理）默认已开启事务，beginTransaction 会抛异常，这里要容错
            try {
                if (!$pdo->inTransaction()) {
                    $pdo->beginTransaction();
                }
            } catch (Exception $e) {
                // 不支持显式事务就退化为逐条提交，不影响安装结果
            }

            $defaults = include $root . '/app/defaults.php';
            $defaults['site_name'] = $site['name'];
            $defaults['site_url'] = rtrim($site['url'], '/');
            // 副标题与站点描述是两个设置：
            // 副标题只用于首页 <title>（站点名 - 副标题），站点描述用于 SEO description 和页脚介绍。
            // 安装时副标题留空则自动沿用站点描述，避免新站继续显示程序自带默认副标题。
            $defaults['site_subtitle'] = $site['subtitle'] !== '' ? $site['subtitle'] : ($site['desc'] !== '' ? $site['desc'] : $defaults['site_subtitle']);
            $defaults['site_description'] = $site['desc'] !== '' ? $site['desc'] : $defaults['site_subtitle'];
            $defaults['site_keywords'] = $site['name'] !== '' ? $site['name'] : $defaults['site_keywords'];
            $defaults['default_locale'] = $site['locale'];
            $defaults['theme'] = $site['theme'];
            $defaults['pwa_name'] = $site['name'];
            $defaults['pwa_short_name'] = mb_substr($site['name'], 0, 12);
            $defaults['site_icp_link'] = 'https://beian.miit.gov.cn/';

            $st = $pdo->prepare('REPLACE INTO `' . $db['prefix'] . 'options` (`k`,`v`) VALUES (?,?)');
            foreach ($defaults as $k => $v) {
                $st->execute(array($k, (string)$v));
            }

            // 2. 管理员
            $hash = password_hash($data['admin']['password'], PASSWORD_DEFAULT);
            $st = $pdo->prepare('INSERT INTO `' . $db['prefix'] . 'users` (`username`,`email`,`password`,`nickname`,`role`,`status`,`created_at`) VALUES (?,?,?,?,?,1,?)');
            $st->execute(array($data['admin']['username'], $data['admin']['email'], $hash, $data['admin']['username'], 'admin', date('Y-m-d H:i:s')));
            $uid = (int)$pdo->lastInsertId();

            // 3. v2.0.0 起分类功能永久移除，不再创建默认分类
            $catId = 0;

            // 4. 示例数据
            if ($site['demo']) {
                $now = date('Y-m-d H:i:s');
                // 注意：文章插入必须用独立变量，别复用 $st；下面 tags 语句只有 2 个占位符，
                // 复用会在插入 page/product 时抛出 HY093（参数数量不匹配）
                $pst = $pdo->prepare('INSERT INTO `' . $db['prefix'] . 'posts` (`type`,`title`,`slug`,`summary`,`content`,`category_id`,`user_id`,`status`,`views`,`allow_comment`,`published_at`,`created_at`,`updated_at`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $pst->execute(array('post', L('岚序使用指南', 'Lanxu Quick Start'), 'welcome',
                    L('这是一篇示例文章，向你展示本站的写作与排版能力。', 'This is a demo post showing the writing experience.'),
                    '<p>' . L('欢迎使用岚序。你可以在后台「文章管理」中编辑或删除本文。', 'Welcome to Lanxu CMS. You can edit or delete this post in the admin panel.') . '</p><h2>' . L('主要特性', 'Features') . '</h2><ul><li>' . L('安装向导 + 中英双语', 'Installer + bilingual') . '</li><li>' . L('文章独立 TDK、Redis 缓存、PWA 离线', 'Per-post TDK, Redis cache, PWA offline') . '</li><li>' . L('评论审核、第三方登录、广告位', 'Comment moderation, social login, ad slots') . '</li></ul><p>' . L('祝你写作愉快。', 'Happy writing.') . '</p>',
                    $catId, $uid, 'publish', 128, 1, $now, $now, $now));
                $postId = (int)$pdo->lastInsertId();
                $tst = $pdo->prepare('INSERT INTO `' . $db['prefix'] . 'tags` (`name`,`slug`) VALUES (?,?)');
                $tst->execute(array(L('入门', 'Getting Started'), 'getting-started'));
                $tid = (int)$pdo->lastInsertId();
                $pdo->exec('INSERT IGNORE INTO `' . $db['prefix'] . 'post_tags` (`post_id`,`tag_id`) VALUES (' . $postId . ',' . $tid . ')');

                $pst->execute(array('page', L('关于本站', 'About'), 'about',
                    L('简单介绍一下这个站点。', 'A short introduction.'),
                    '<p>' . L('这里是「关于本站」页面，可在后台编辑为你的个人介绍、联系方式或建站说明。', 'This is the About page. Edit it in the admin panel.') . '</p>',
                    0, $uid, 'publish', 32, 0, $now, $now, $now));

                $pst->execute(array('product', L('示例产品：企业官网建设', 'Demo Product: Corporate Website'), 'demo-product',
                    L('响应式企业官网设计与开发服务。', 'Responsive corporate website design and development.'),
                    '<p>' . L('产品详情描述，支持图文混排、价格与购买链接。', 'Product details with rich text, price and purchase link.') . '</p>',
                    0, $uid, 'publish', 56, 0, $now, $now, $now));
                $pdo->exec('UPDATE `' . $db['prefix'] . 'posts` SET `price`=9800.00 WHERE `slug`=\'demo-product\'');
            }

            try {
                if ($pdo->inTransaction()) {
                    $pdo->commit();
                }
            } catch (Exception $e) {
                // 忽略：数据已逐条写入
            }
            } // end if (!$hasOld || force_wipe)

            // 5. 写配置
            $config = array(
                'installed' => true,
                'app_key' => bin2hex(random_bytes(20)),
                'debug' => false,
                'timezone' => 'Asia/Shanghai',
                // 验证码应急覆盖：服务商故障时把 captcha_provider 改成 local，不改数据库也能恢复前台登录
                'captcha_provider' => '',
                'db' => array(
                    'host' => $db['host'], 'port' => $db['port'], 'name' => $db['name'],
                    'user' => $db['user'], 'pass' => $db['pass'], 'charset' => 'utf8mb4',
                    'prefix' => $db['prefix'],
                ),
            );
            $php = "<?php\n// 岚序配置文件（安装向导自动生成）\nreturn " . var_export($config, true) . ";\n";
            if (@file_put_contents($cfgFile, $php) === false) {
                $errors[] = L('无法写入 config/config.php，请检查目录权限。', 'Cannot write config/config.php, check permissions.');
            } else {
                @chmod($cfgFile, 0640);
                @file_put_contents(__DIR__ . '/install.lock', 'Installed at ' . date('c'));
                $_SESSION['install_done'] = array('site' => $site, 'admin' => $data['admin']['username']);
                unset($_SESSION['install']);
                header('Location: ' . step_url(5));
                exit;
            }
        } catch (Exception $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $msg = $e->getMessage();
            $errors[] = L('安装过程出错：', 'Installation error: ') . $msg;
            // 把常见原因翻译成人话，免得只甩一串 SQLSTATE
            if (strpos($msg, 'HY093') !== false) {
                $errors[] = L('提示：参数与占位符数量不匹配，请确认使用的是 v1.0.9 及以上的安装包（旧版示例数据插入有缺陷）。', 'Hint: parameter/placeholder mismatch. Please use installer v1.0.9 or later.');
            } elseif (stripos($msg, 'Duplicate entry') !== false) {
                $errors[] = L('提示：数据已存在。若之前装到一半，请清空该数据库（或换一个库名/表前缀）后重试。', 'Hint: data already exists. Empty the database or use another name/prefix.');
            } elseif (stripos($msg, 'Access denied') !== false) {
                $errors[] = L('提示：数据库账号权限不足。建表需要 CREATE，写数据需要 INSERT/UPDATE；建议临时给该库全部权限，装完再收回。', 'Hint: the DB user lacks privileges (CREATE/INSERT/UPDATE).');
            } elseif (stripos($msg, 'Unknown column') !== false || stripos($msg, 'doesn\'t exist') !== false) {
                $errors[] = L('提示：表结构或表名不匹配，通常是表前缀冲突。请换一个表前缀（如 my2_）或清空旧表后重试。', 'Hint: table/prefix conflict. Try another prefix.');
            }
        }
    }
}

if ($step === 5 && empty($_SESSION['install_done'])) {
    header('Location: ' . step_url(1));
    exit;
}
// 注意：第 2 步（填数据库）之前还没有任何数据，不能被拦回去 —— 这里是旧版"点下一步原地打转"的根因
if ($step >= 3 && $step !== 5 && empty($data['db'])) {
    header('Location: ' . step_url(2));
    exit;
}
if ($step >= 4 && $step !== 5 && empty($data['admin'])) {
    header('Location: ' . step_url(3));
    exit;
}
$done = isset($_SESSION['install_done']) ? $_SESSION['install_done'] : array();
?>
<!doctype html>
<html lang="<?php echo $lang === 'en' ? 'en' : 'zh-CN'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo L('安装向导', 'Installation'); ?> - Lanxu CMS</title>
<style>
*{box-sizing:border-box}
body{margin:0;font:15px/1.7 -apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;background:linear-gradient(135deg,#eef4ff,#f7f9fc 45%,#eefaf5);color:#1f2937;min-height:100vh;padding:40px 16px}
.wrap{max-width:880px;margin:0 auto;background:#fff;border-radius:18px;box-shadow:0 18px 60px rgba(31,41,55,.10);overflow:hidden}
.head{display:flex;align-items:center;justify-content:space-between;padding:26px 34px;border-bottom:1px solid #eef1f5;background:linear-gradient(120deg,#fff,#f4f8ff)}
.brand{display:flex;align-items:center;gap:12px;font-weight:700;font-size:19px}
.logo{width:38px;height:38px;border-radius:11px;background:linear-gradient(135deg,#3b7ddd,#5fbfa8);color:#fff;display:grid;place-items:center;font-size:18px}
.lang a{color:#3b7ddd;text-decoration:none;font-size:13px;border:1px solid #dbe7ff;padding:5px 12px;border-radius:20px}
.body{padding:30px 34px 36px}
h1{font-size:22px;margin:0 0 6px}
.sub{color:#6b7280;margin:0 0 24px;font-size:14px}
.steps{display:flex;gap:8px;margin:0 0 26px;flex-wrap:wrap}
.steps span{flex:1;min-width:120px;font-size:12px;color:#9aa3af;padding:8px 10px;border-radius:9px;background:#f6f8fb;text-align:center}
.steps span.on{background:#eaf2ff;color:#2563eb;font-weight:600}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{text-align:left;padding:10px 8px;border-bottom:1px solid #f0f2f5}
th{color:#6b7280;font-weight:500;font-size:12px;text-transform:uppercase;letter-spacing:.04em}
.ok{color:#059669;font-weight:600}.bad{color:#dc2626;font-weight:600}.opt{color:#9ca3af;font-weight:400}
label{display:block;font-size:13px;color:#374151;margin:14px 0 6px;font-weight:600}
input[type=text],input[type=password],input[type=email],input[type=url],select{width:100%;padding:11px 13px;border:1px solid #dfe3ea;border-radius:10px;font-size:14px;background:#fbfcfe;outline:none}
input:focus,select:focus{border-color:#3b7ddd;box-shadow:0 0 0 3px rgba(59,125,221,.12);background:#fff}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.hint{font-size:12px;color:#8b95a5;margin-top:6px}
.alert{padding:12px 14px;border-radius:10px;background:#fff1f2;color:#b91c1c;font-size:13px;margin:0 0 16px;border:1px solid #fecdd3}
.alert.info{background:#eff6ff;border-color:#dbeafe;color:#1d4ed8}
.btn{display:inline-block;border:0;cursor:pointer;background:linear-gradient(135deg,#3b7ddd,#2f66b8);color:#fff;padding:12px 26px;border-radius:11px;font-size:14px;font-weight:600;text-decoration:none}
.btn.ghost{background:#fff;color:#374151;border:1px solid #dfe3ea}
.btn[disabled]{opacity:.5;cursor:not-allowed}
.actions{display:flex;gap:10px;justify-content:space-between;margin-top:26px;align-items:center}
.check{display:flex;gap:9px;align-items:flex-start;font-size:13px;color:#4b5563;margin-top:14px}
.check input{margin-top:3px}
code{background:#f3f5f9;padding:2px 6px;border-radius:5px;font-size:12px;color:#334155}
.done{text-align:center;padding:10px 0 0}
.done .icon{width:64px;height:64px;border-radius:50%;background:#ecfdf5;color:#059669;display:grid;place-items:center;font-size:30px;margin:0 auto 14px}
.done h1{font-size:24px}
.done p{color:#6b7280}
.done .links{display:flex;gap:12px;justify-content:center;margin-top:18px;flex-wrap:wrap}
.foot{padding:16px 34px;background:#fafbfd;color:#9aa3af;font-size:12px;border-top:1px solid #eef1f5;display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px}
@media(max-width:640px){.grid{grid-template-columns:1fr}.body,.head{padding:22px 20px}.foot{padding:14px 20px}}
</style>
</head>
<body>
<div class="wrap">
  <div class="head">
    <div class="brand"><span class="logo">岚</span><span>Lanxu CMS<small style="display:block;font-weight:400;color:#9aa3af;font-size:11px"><?php echo L('轻量 · 安全 · 高效', 'Light · Secure · Fast'); ?></small></span></div>
    <div class="lang"><a href="?step=<?php echo $step; ?>&lang=<?php echo $lang === 'en' ? 'zh-cn' : 'en'; ?>"><?php echo $lang === 'en' ? '中文' : 'English'; ?></a></div>
  </div>
  <div class="body">
  <?php if ($installed): ?>
    <div class="done">
      <div class="icon">✓</div>
      <h1><?php echo L('系统已安装', 'Already installed'); ?></h1>
      <p><?php echo L('检测到 config/config.php 已存在。为了安全，请删除整个 install 目录后再访问后台。', 'config/config.php exists. For security, delete the install folder.'); ?></p>
      <div class="links"><a class="btn" href="<?php echo h($__adminHref); ?>"><?php echo L('进入后台', 'Admin Panel'); ?></a><a class="btn ghost" href="../"><?php echo L('访问首页', 'Visit Site'); ?></a></div>
    </div>
  <?php else: ?>
    <div class="steps">
      <?php
      $stepNames = array(
        L('1. 环境检测', '1. Requirements'), L('2. 数据库', '2. Database'), L('3. 管理员', '3. Admin'),
        L('4. 站点信息', '4. Site'), L('5. 完成', '5. Done'),
      );
      foreach ($stepNames as $i => $nm) {
          echo '<span class="' . (($i + 1) === $step ? 'on' : '') . '">' . h($nm) . '</span>';
      }
      ?>
    </div>

    <?php if (!empty($sessionBroken)): ?>
      <div class="alert">
        <div><?php echo L('检测到 PHP 会话（session）不可用，安装过程无法保存步骤数据。', 'PHP session is not available, the installer cannot keep step data.'); ?></div>
        <div style="margin-top:6px;font-size:13px"><?php echo L('常见原因：session.save_path 目录不存在或不可写、session 被 php.ini 禁用、或用 curl/接口方式访问。请把 session.save_path 指向可写目录（如 /tmp）后重试。', 'Common causes: session.save_path missing/unwritable, sessions disabled in php.ini. Point session.save_path to a writable dir (e.g. /tmp) and retry.'); ?></div>
      </div>
    <?php endif; ?>

    <?php if ($errors): ?>
      <div class="alert"><?php foreach ($errors as $er) { echo '<div>' . h($er) . '</div>'; } ?></div>
    <?php endif; ?>

    <?php if ($step === 1): ?>
      <h1><?php echo L('环境检测', 'Server Requirements'); ?></h1>
      <p class="sub"><?php echo L('以下为运行岚序所需的环境与目录权限，标红项需要先解决。', 'The following requirements must be met before installation.'); ?></p>
      <table>
        <thead><tr><th><?php echo L('检测项', 'Item'); ?></th><th><?php echo L('当前值', 'Current'); ?></th><th><?php echo L('结果', 'Result'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($requirements as $r): ?>
          <tr>
            <td><?php echo h($r[0]); ?></td>
            <td><?php echo h($r[1]); ?></td>
            <td><?php if ($r[2]) { echo '<span class="ok">' . L('通过', 'OK') . '</span>'; } elseif ($r[3]) { echo '<span class="bad">' . L('不通过', 'Failed') . '</span>'; } else { echo '<span class="opt">' . L('可选', 'Optional') . '</span>'; } ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="alert info" style="margin-top:18px"><?php echo L('提示：Redis、GD、cURL 为可选扩展。图片压缩需要 GD，第三方登录需要 cURL，Redis 缓存需要 redis 扩展。', 'Note: Redis, GD and cURL are optional. GD for image compression, cURL for social login, redis extension for Redis cache.'); ?></div>
      <?php if (is_file(__DIR__ . '/install.lock') && !$installed): ?>
        <div class="alert" style="margin-top:12px"><?php echo L('检测到 install/install.lock 残留（上次安装可能未完成）。确认要重装的话，先删掉该文件再继续。', 'Found leftover install/install.lock. Delete it before reinstalling.'); ?></div>
      <?php endif; ?>
      <div class="hint" style="margin-top:12px;font-size:12.5px;color:#6b7280;line-height:1.9">
        PHP <?php echo h(PHP_VERSION); ?>（<?php echo h(PHP_SAPI); ?>） ·
        session.save_path: <code><?php echo h((string)ini_get('session.save_path') !== '' ? ini_get('session.save_path') : '系统默认'); ?></code> ·
        upload_max_filesize: <code><?php echo h(ini_get('upload_max_filesize')); ?></code> ·
        post_max_size: <code><?php echo h(ini_get('post_max_size')); ?></code> ·
        memory_limit: <code><?php echo h(ini_get('memory_limit')); ?></code>
      </div>
      <div class="actions">
        <span></span>
        <?php if ($requirementOk): ?>
          <a class="btn" href="<?php echo step_url(2); ?>"><?php echo L('下一步', 'Next'); ?> →</a>
        <?php else: ?>
          <a class="btn" href="<?php echo step_url(1); ?>"><?php echo L('重新检测', 'Re-check'); ?></a>
        <?php endif; ?>
      </div>

    <?php elseif ($step === 2): ?>
      <h1><?php echo L('数据库配置', 'Database'); ?></h1>
      <p class="sub"><?php echo L('请填写 MySQL 数据库信息。建议为博客创建独立数据库与独立账号，仅授予该库的增删改查权限。', 'Fill in your MySQL credentials. A dedicated database and least-privilege user is recommended.'); ?></p>
      <form method="post" action="<?php echo step_url(2); ?>">
        <input type="hidden" name="_token" value="<?php echo h(token()); ?>">
        <div class="grid">
          <div><label><?php echo L('数据库主机', 'DB Host'); ?></label><input type="text" name="db_host" value="<?php echo h(isset($oldDb['host']) ? $oldDb['host'] : '127.0.0.1'); ?>" required></div>
          <div><label><?php echo L('端口', 'Port'); ?></label><input type="text" name="db_port" value="<?php echo h(isset($oldDb['port']) ? $oldDb['port'] : '3306'); ?>" required></div>
          <div><label><?php echo L('数据库名', 'Database Name'); ?></label><input type="text" name="db_name" value="<?php echo h(isset($oldDb['name']) ? $oldDb['name'] : ''); ?>" required></div>
          <div><label><?php echo L('表前缀', 'Table Prefix'); ?></label><input type="text" name="db_prefix" value="<?php echo h(isset($oldDb['prefix']) ? $oldDb['prefix'] : 'my_'); ?>" required><div class="hint"><?php echo L('同一数据库安装多个站点时请使用不同前缀。', 'Use a different prefix for multiple sites.'); ?></div></div>
          <div><label><?php echo L('数据库用户名', 'DB User'); ?></label><input type="text" name="db_user" value="<?php echo h(isset($oldDb['user']) ? $oldDb['user'] : ''); ?>" required></div>
          <div><label><?php echo L('数据库密码', 'DB Password'); ?></label><input type="password" name="db_pass" value="<?php echo h(isset($oldDb['pass']) ? $oldDb['pass'] : ''); ?>"></div>
        </div>
        <label class="check"><input type="checkbox" name="db_create" value="1" <?php echo !empty($oldDb['create']) ? 'checked' : ''; ?>><span><?php echo L('若数据库不存在则自动创建（需要账号具备 CREATE 权限）', 'Create database if not exists (requires CREATE privilege)'); ?></span></label>
        <div class="actions"><a class="btn ghost" href="<?php echo step_url(1); ?>">← <?php echo L('上一步', 'Back'); ?></a><button class="btn" type="submit"><?php echo L('测试连接并继续', 'Test & Continue'); ?> →</button></div>
      </form>

    <?php elseif ($step === 3): ?>
      <h1><?php echo L('管理员账号', 'Administrator'); ?></h1>
      <p class="sub"><?php echo L('该账号拥有全部权限，请使用强密码并妥善保管。', 'This account has full privileges. Use a strong password.'); ?></p>
      <form method="post" action="<?php echo step_url(3); ?>">
        <input type="hidden" name="_token" value="<?php echo h(token()); ?>">
        <div class="grid">
          <div><label><?php echo L('管理员账号', 'Username'); ?></label><input type="text" name="admin_user" value="<?php echo h(isset($oldAdmin['username']) ? $oldAdmin['username'] : 'admin'); ?>" required></div>
          <div><label><?php echo L('管理员邮箱', 'Email'); ?></label><input type="email" name="admin_email" value="<?php echo h(isset($oldAdmin['email']) ? $oldAdmin['email'] : ''); ?>" required></div>
          <div><label><?php echo L('登录密码', 'Password'); ?></label><input type="password" name="admin_pass" required><div class="hint"><?php echo L('至少 8 位，建议 12 位以上并包含大小写与数字。', 'At least 8 characters, 12+ recommended.'); ?></div></div>
          <div><label><?php echo L('确认密码', 'Confirm Password'); ?></label><input type="password" name="admin_pass2" required></div>
        </div>
        <div class="actions"><a class="btn ghost" href="<?php echo step_url(2); ?>">← <?php echo L('上一步', 'Back'); ?></a><button class="btn" type="submit"><?php echo L('下一步', 'Next'); ?> →</button></div>
      </form>

    <?php elseif ($step === 4): ?>
      <h1><?php echo L('站点信息', 'Site Settings'); ?></h1>
      <p class="sub"><?php echo L('这些信息稍后都可以在后台「系统设置」中修改。', 'All of these can be changed later in Settings.'); ?></p>
      <form method="post" action="<?php echo step_url(4); ?>">
        <input type="hidden" name="_token" value="<?php echo h(token()); ?>">
        <div class="grid">
          <div><label><?php echo L('站点名称', 'Site Name'); ?></label><input type="text" name="site_name" value="<?php echo h(isset($_POST['site_name']) ? $_POST['site_name'] : (isset($data['site']['name']) ? $data['site']['name'] : '岚序')); ?>" required></div>
          <div><label><?php echo L('站点地址', 'Site URL'); ?></label><input type="url" name="site_url" value="<?php echo h(isset($_POST['site_url']) ? $_POST['site_url'] : guess_url()); ?>" required><div class="hint"><?php echo L('例如 https://blog.example.com，末尾不要加斜杠。', 'e.g. https://blog.example.com, no trailing slash.'); ?></div></div>
        </div>
        <div class="grid">
          <div>
            <label><?php echo L('副标题 / Slogan', 'Subtitle / Slogan'); ?></label>
            <input type="text" name="site_subtitle" value="<?php echo h(isset($_POST['site_subtitle']) ? $_POST['site_subtitle'] : ''); ?>" placeholder="<?php echo L('留空则使用站点描述', 'Leave blank to use the description'); ?>">
            <div class="hint"><?php echo L('显示在首页浏览器标题，格式为「站点名 - 副标题」。留空会自动使用下面的站点描述；它不是 SEO 描述。', 'Shown in the homepage browser title as “Site Name - Subtitle”. Leave blank to reuse the description below; it is not the SEO description.'); ?></div>
          </div>
          <div>
            <label><?php echo L('站点描述', 'Description'); ?></label>
            <input type="text" name="site_desc" value="<?php echo h(isset($_POST['site_desc']) ? $_POST['site_desc'] : '记录技术实践、产品思考与生活随笔。'); ?>">
            <div class="hint"><?php echo L('用于搜索引擎摘要和页脚介绍，不会自动改上面的副标题。', 'Used for search snippets and the footer intro; it does not change the subtitle above.'); ?></div>
          </div>
        </div>
        <div class="grid">
          <div><label><?php echo L('默认语言', 'Default Language'); ?></label>
            <select name="locale"><option value="zh-cn" <?php echo (isset($_POST['locale']) && $_POST['locale'] === 'en') ? '' : 'selected'; ?>>简体中文</option><option value="en" <?php echo (isset($_POST['locale']) && $_POST['locale'] === 'en') ? 'selected' : ''; ?>>English</option></select></div>
          <div><label><?php echo L('前端主题风格', 'Theme Style'); ?></label>
            <select name="theme"><option value="dux" <?php echo (isset($_POST['theme']) && $_POST['theme'] === 'justnews') ? '' : 'selected'; ?>>Dux 风格（卡片 · 沉浸）</option><option value="justnews" <?php echo (isset($_POST['theme']) && $_POST['theme'] === 'justnews') ? 'selected' : ''; ?>>JustNews 风格（资讯 · 门户）</option></select></div>
        </div>
        <label class="check"><input type="checkbox" name="demo" value="1" checked><span><?php echo L('安装示例内容（1 篇文章、1 个页面、1 个产品），便于快速了解后台。', 'Install demo content (1 post, 1 page, 1 product).'); ?></span></label>
        <?php if (!empty($needWipe)): ?>
          <div class="alert" style="margin-top:14px">
            <div><strong><?php echo L('检测到该表前缀下已有旧数据', 'Existing data detected under this prefix'); ?></strong></div>
            <div style="margin-top:6px;font-size:13px"><?php echo L('勾选下面的选项会把该前缀下的 15 张表全部删除后重建（同库其他程序的数据不受影响）。若不想删数据，请回第 2 步换一个表前缀。', 'Tick below to drop and recreate the 15 tables under this prefix. Or go back to step 2 and use another prefix.'); ?></div>
            <label class="check" style="margin-top:10px"><input type="checkbox" name="force_wipe" value="1" <?php echo !empty($_POST['force_wipe']) ? 'checked' : ''; ?>><span style="color:#b42318;font-weight:600"><?php echo L('我已确认：清空旧数据后重装（不可恢复）', 'Yes, wipe existing data and reinstall (irreversible)'); ?></span></label>
          </div>
        <?php endif; ?>
        <div class="actions"><a class="btn ghost" href="<?php echo step_url(3); ?>">← <?php echo L('上一步', 'Back'); ?></a><button class="btn" type="submit"><?php echo L('开始安装', 'Install Now'); ?> →</button></div>
      </form>

    <?php elseif ($step === 5): ?>
      <div class="done">
        <div class="icon">✓</div>
        <h1><?php echo L('安装完成', 'Installation Complete'); ?></h1>
        <p><?php echo L('站点已就绪，管理员账号：', 'Your site is ready. Admin account: ') . '<code>' . h(isset($done['admin']) ? $done['admin'] : '') . '</code>'; ?></p>
        <div class="alert info" style="text-align:left;margin-top:20px">
          <strong><?php echo L('安全提醒（务必执行）', 'Security checklist'); ?></strong>
          <div>1. <?php echo L('删除 install 目录（或重命名为不可访问的名称）。', 'Delete the install directory.'); ?></div>
          <div>2. <?php echo L('确认 config/config.php 权限为 640，属主为 Web 运行用户。', 'Set config/config.php permission to 640.'); ?></div>
          <div>3. <?php echo L('在后台「安全设置」中配置登录失败锁定、IP 白名单与 HTTPS。', 'Configure login lockout, IP whitelist and HTTPS.'); ?></div>
          <div>4. <?php echo L('在后台「系统设置 → 缓存」中按需开启 Redis 与页面缓存。', 'Enable Redis / page cache if needed.'); ?></div>
        </div>
        <div class="links">
          <a class="btn" href="<?php echo h($__adminHref); ?>"><?php echo L('进入后台', 'Admin Panel'); ?></a>
          <a class="btn ghost" href="../"><?php echo L('访问首页', 'Visit Site'); ?></a>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
  </div>
  <div class="foot"><span>Lanxu CMS v<?php echo h($appVersion); ?></span><span><?php echo L('安装完成后请删除 install 目录', 'Remove /install after installation'); ?></span></div>
</div>
</body>
</html>
