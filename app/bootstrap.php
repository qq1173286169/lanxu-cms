<?php
/**
 * 墨羽博客 - 启动文件
 */
define('ROOT', dirname(__DIR__));
define('APP_VERSION', '1.0.2');
define('APP_NAME', 'MoYu CMS');

if (!is_dir(ROOT . '/storage')) {
    @mkdir(ROOT . '/storage', 0755, true);
}
if (!is_dir(ROOT . '/storage/logs')) {
    @mkdir(ROOT . '/storage/logs', 0755, true);
}

require ROOT . '/app/Database.php';
require ROOT . '/app/Cache.php';
require ROOT . '/app/Security.php';
require ROOT . '/app/Auth.php';
require ROOT . '/app/Seo.php';
require ROOT . '/app/Uploader.php';
require ROOT . '/app/OAuth.php';
require ROOT . '/app/helpers.php';

$configFile = ROOT . '/config/config.php';
if (!is_file($configFile)) {
    if (strpos($_SERVER['SCRIPT_NAME'], '/install') === false) {
        header('Location: ' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/install/');
        exit;
    }
    return;
}
$CONFIG = include $configFile;
if (!is_array($CONFIG)) {
    exit('配置文件损坏，请重新安装或检查 config/config.php');
}
if (empty($CONFIG['installed'])) {
    header('Location: ' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/install/');
    exit;
}

date_default_timezone_set(isset($CONFIG['timezone']) ? $CONFIG['timezone'] : 'Asia/Shanghai');
mb_internal_encoding('UTF-8');

if (!empty($CONFIG['debug'])) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED & ~E_WARNING);
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/logs/php-error.log');

DB::init($CONFIG['db']);
if (!DB::pdo()) {
    http_response_code(500);
    exit('<h1>数据库连接失败</h1><p>请检查 config/config.php 中的数据库配置。</p>');
}

Security::boot();
Security::headers();

$OPTIONS = array();
foreach (DB::all('SELECT k,v FROM ' . DB::table('options')) as $r) {
    $OPTIONS[$r['k']] = $r['v'];
}

Security::$csrfOn = opt('csrf_enable', '1') === '1';

Cache::init(array(
    'cache_enable' => opt('cache_enable', '0'),
    'cache_driver' => opt('cache_driver', 'file'),
    'cache_ttl' => opt('cache_ttl', 3600),
    'redis_host' => opt('redis_host', '127.0.0.1'),
    'redis_port' => opt('redis_port', 6379),
    'redis_pass' => opt('redis_pass', ''),
    'redis_db' => opt('redis_db', 0),
    'redis_prefix' => opt('redis_prefix', 'myc_'),
));

date_default_timezone_set(opt('timezone', isset($CONFIG['timezone']) ? $CONFIG['timezone'] : 'Asia/Shanghai'));

/* HTTP/3（QUIC）与首屏优化：仅在满足条件时下发响应头，不产生额外开销 */
if (!headers_sent()) {
    if (opt('http3_alt_svc', '0') === '1') {
        // 告诉浏览器下次可改用 h3 访问，CDN/网关若已开启 HTTP/3，此头可省
        header('Alt-Svc: h3=":443"; ma=86400; persist=1');
    }
    if (opt('preload_css', '1') === '1' && strpos($_SERVER['SCRIPT_NAME'], '/admin') === false) {
        // 提前推送首屏样式表，HTTP/2 与 HTTP/3 下均有效
        header('Link: <' . asset('/assets/css/app.css') . '>; rel=preload; as=style', false);
    }
}

// 维护模式（管理员与后台不受影响）
if (opt('maintenance', '0') === '1' && strpos($_SERVER['SCRIPT_NAME'], '/admin') === false && !Auth::isAdmin()) {
    http_response_code(503);
    header('Retry-After: 3600');
    echo '<!doctype html><html lang="zh-CN"><meta charset="utf-8"><title>' . e(opt('site_name')) . ' - ' . e(t('维护中')) . '</title>';
    echo '<div style="font-family:system-ui;max-width:560px;margin:12vh auto;padding:32px;text-align:center">';
    echo '<h1>' . e(t('站点维护中')) . '</h1><p style="color:#666">' . e(t('我们正在进行系统升级，请稍后访问。')) . '</p></div></html>';
    exit;
}
