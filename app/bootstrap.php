<?php
/**
 * 岚序 Lanxu CMS - 启动文件
 */
define('ROOT', dirname(__DIR__));
define('APP_VERSION', '2.1.14');
define('APP_NAME', 'Lanxu CMS');

// 先挂上错误处理，后面任何文件出错都不会给访客一片空白
require ROOT . '/app/ErrorHandler.php';
ErrorHandler::register();


if (!function_exists('lx_install_url')) {
    /**
     * 安装入口的绝对路径。不能按当前脚本目录拼，后台入口会变成 /admin/install/index.php。
     * 优先用 DOCUMENT_ROOT 与项目根目录的差值，兼容站点部署在子目录的情况。
     */
    function lx_install_url()
    {
        $root = str_replace('\\', '/', realpath(ROOT) ?: ROOT);
        $doc = isset($_SERVER['DOCUMENT_ROOT']) ? (realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']) : '';
        $doc = rtrim(str_replace('\\', '/', $doc), '/');
        $base = '';
        if ($doc !== '' && ($root === $doc || strpos($root, $doc . '/') === 0)) {
            $base = substr($root, strlen($doc));
        } else {
            $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '/index.php';
            $base = preg_replace('#/(?:admin|install)(?:/.*)?$#', '', $script);
            $base = preg_replace('#/[^/]*\.php$#', '', $base);
        }
        return rtrim($base, '/') . '/install/index.php';
    }
}

if (!is_dir(ROOT . '/storage')) {
    @mkdir(ROOT . '/storage', 0755, true);
}
if (!is_dir(ROOT . '/storage/logs')) {
    @mkdir(ROOT . '/storage/logs', 0755, true);
}

require ROOT . '/app/Database.php';
require ROOT . '/app/Cache.php';
require ROOT . '/app/Captcha.php';
require ROOT . '/app/Security.php';
require ROOT . '/app/Roles.php';
require ROOT . '/app/Auth.php';
require ROOT . '/app/Seo.php';
require ROOT . '/app/Uploader.php';
require ROOT . '/app/ChunkUpload.php';
require ROOT . '/app/RemoteImage.php';
require ROOT . '/app/OAuth.php';
require ROOT . '/app/Pusher.php';
require ROOT . '/app/Image.php';
require ROOT . '/app/Mailer.php';
require ROOT . '/app/LoginAlert.php';
require ROOT . '/app/SiteAlert.php';
require ROOT . '/app/EmailCode.php';
require ROOT . '/app/Storage.php';
require ROOT . '/app/Sms.php';
require ROOT . '/app/Shop.php';
require ROOT . '/app/Pay.php';
require ROOT . '/app/Home.php';
require ROOT . '/app/DbTool.php';
require ROOT . '/app/Chat.php';
require ROOT . '/app/Social.php';
require ROOT . '/app/Review.php';
require ROOT . '/app/AttachmentLink.php';
require ROOT . '/app/Translator.php';
require ROOT . '/app/helpers.php';

$configFile = ROOT . '/config/config.php';
if (!is_file($configFile)) {
    if (strpos($_SERVER['SCRIPT_NAME'], '/install') === false) {
        header('Location: ' . lx_install_url());
        exit;
    }
    return;
}
$CONFIG = include $configFile;
if (!is_array($CONFIG)) {
    exit('配置文件损坏，请重新安装或检查 config/config.php');
}
if (empty($CONFIG['installed'])) {
    header('Location: ' . lx_install_url());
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

/**
 * 轻量升级迁移：
 * 版本号变化时，把 app/defaults.php 里新增、但数据库 options 表还没有的配置项补进去。
 * 用 INSERT IGNORE 保证并发安全、老数据不被覆盖；迁移完成后写入 db_schema / db_schema_check，后续请求不再重复检查。
 */
$__schema = isset($OPTIONS['db_schema']) ? $OPTIONS['db_schema'] : '';
// 迁移检查只在版本变化或上次未完成时执行，避免每个请求都跑十几次 SHOW COLUMNS / SHOW INDEX
$__schemaCheck = isset($OPTIONS['db_schema_check']) ? (string)$OPTIONS['db_schema_check'] : '';
$__needsMigration = ($__schema !== APP_VERSION) || $__schemaCheck !== APP_VERSION;
if (DB::pdo() && $__needsMigration) {
    try {
        $__defaults = include ROOT . '/app/defaults.php';
        $__ins = DB::pdo()->prepare('INSERT IGNORE INTO ' . DB::table('options') . ' (`k`,`v`) VALUES (?,?)');
        foreach ($__defaults as $__k => $__v) {
            if (!array_key_exists($__k, $OPTIONS)) {
                $__ins->execute(array($__k, $__v));
                $OPTIONS[$__k] = $__v;
            }
        }

        // 新增表：推送去重日志（老站升级时自动创建，已存在则跳过）
        DB::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . DB::raw('push_logs') . ' (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `url` varchar(255) NOT NULL,
            `platform` varchar(20) NOT NULL,
            `hash` varchar(32) DEFAULT \'\',
            `status` tinyint(1) NOT NULL DEFAULT 0,
            `message` varchar(255) DEFAULT \'\',
            `created_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_url_platform` (`url`(191),`platform`),
            KEY `idx_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        // attachments 增加 optimized 标记：压缩过的附件不再重复压缩
        try {
            $__col = DB::all('SHOW COLUMNS FROM ' . DB::raw('attachments') . " LIKE 'optimized'");
            if (empty($__col)) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('attachments') . " ADD `optimized` tinyint(1) NOT NULL DEFAULT 0 AFTER `height`");
            }
        } catch (Exception $e) {
            // 某些只读账号没 ALTER 权限，忽略即可，不影响使用
        }

        // attachments 增加原始大小、备份路径与原图远端地址：后台可对比，也能在对象存储下打开原图
        foreach (array(
            'orig_size' => "int(11) unsigned NOT NULL DEFAULT 0",
            'backup' => "varchar(255) DEFAULT ''",
            'backup_url' => "varchar(255) DEFAULT ''",
            'source_url' => "varchar(1000) NOT NULL DEFAULT ''",
        ) as $__c => $__def) {
            try {
                $__has = DB::all('SHOW COLUMNS FROM ' . DB::raw('attachments') . " LIKE '" . $__c . "'");
                if (empty($__has)) {
                    DB::pdo()->exec('ALTER TABLE ' . DB::raw('attachments') . ' ADD `' . $__c . '` ' . $__def);
                }
            } catch (Exception $e) {
                // 无 ALTER 权限时忽略，功能自动降级
            }
        }

        // 外链图片源地址索引：同一源 URL 只下载一次，保存文章时直接复用旧附件
        try {
            if (!has_index('attachments', 'idx_source')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('attachments') . ' ADD KEY `idx_source` (`source_url`(191))');
            }
        } catch (Exception $e) {
            // 无 ALTER 权限或索引已存在：忽略，去重仍按源地址查询
        }

        // orders 增加支付相关字段：记录支付方式、到账时间与第三方流水号
        foreach (array('pay_method' => "varchar(20) NOT NULL DEFAULT ''", 'paid_at' => "datetime DEFAULT NULL", 'transaction_id' => "varchar(64) NOT NULL DEFAULT ''") as $__c => $__def) {
            try {
                $__has = DB::all('SHOW COLUMNS FROM ' . DB::raw('orders') . " LIKE '" . $__c . "'");
                if (empty($__has)) {
                    DB::pdo()->exec('ALTER TABLE ' . DB::raw('orders') . ' ADD `' . $__c . '` ' . $__def);
                }
            } catch (Exception $e) {
                // 忽略：没有 ALTER 权限时支付功能会自动降级为线下收款
            }
        }

        // comments 增加 status 单列索引：后台「待审核」计数不再全表扫描
        try {
            $__idx = DB::all('SHOW INDEX FROM ' . DB::raw('comments') . " WHERE Key_name='idx_status'");
            if (empty($__idx)) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('comments') . ' ADD KEY `idx_status` (`status`)');
            }
        } catch (Exception $e) {
            // 无 ALTER 权限或索引已存在：忽略
        }

        // links 增加回链检测字段：站长可要求友链必须回链才在前台展示
        foreach (array('backlink' => "tinyint(1) NOT NULL DEFAULT 0", 'checked_at' => "datetime DEFAULT NULL", 'http_code' => "smallint(6) NOT NULL DEFAULT 0") as $__c => $__def) {
            try {
                $__has = DB::all('SHOW COLUMNS FROM ' . DB::raw('links') . " LIKE '" . $__c . "'");
                if (empty($__has)) {
                    DB::pdo()->exec('ALTER TABLE ' . DB::raw('links') . ' ADD `' . $__c . '` ' . $__def);
                }
            } catch (Exception $e) {
                // 无 ALTER 权限时忽略，前台自动降级为不按回链过滤
            }
        }

        // 新增表：邮箱验证码（注册 / 注销验证）
        DB::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . DB::raw('email_codes') . ' (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `email` varchar(120) NOT NULL,
            `code` varchar(10) NOT NULL,
            `purpose` varchar(20) NOT NULL DEFAULT \'register\',
            `ip` varchar(64) DEFAULT \'\',
            `used` tinyint(1) NOT NULL DEFAULT 0,
            `expires_at` datetime DEFAULT NULL,
            `created_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_email` (`email`,`purpose`),
            KEY `idx_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        // 新增表：短信验证码（v1.1.0）
        DB::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . DB::raw('sms_codes') . ' (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `phone` varchar(20) NOT NULL,
            `code` varchar(255) NOT NULL,
            `purpose` varchar(20) NOT NULL DEFAULT \'login\',
            `ip` varchar(64) DEFAULT \'\',
            `used` tinyint(1) NOT NULL DEFAULT 0,
            `expires_at` datetime DEFAULT NULL,
            `created_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_phone` (`phone`,`purpose`),
            KEY `idx_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        // 新增表：用户收货地址簿（v1.7.0，仅本人与站长可见）
        DB::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . DB::raw('addresses') . ' (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `user_id` int(11) unsigned NOT NULL DEFAULT 0,
            `contact` varchar(50) NOT NULL DEFAULT \'\',
            `phone` varchar(20) NOT NULL DEFAULT \'\',
            `region` varchar(100) NOT NULL DEFAULT \'\',
            `detail` varchar(255) NOT NULL DEFAULT \'\',
            `is_default` tinyint(1) NOT NULL DEFAULT 0,
            `created_at` datetime DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_user_default` (`user_id`,`is_default`),
            KEY `idx_user_id` (`user_id`,`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        // 新增表：订单（v1.1.0 轻量商城）
        // v1.6.0 好友 / 拉黑 / 私信
        DB::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . DB::raw('friendships') . ' (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            requester_id int(11) unsigned NOT NULL DEFAULT 0,
            addressee_id int(11) unsigned NOT NULL DEFAULT 0,
            status varchar(16) NOT NULL DEFAULT \'pending\',
            created_at datetime DEFAULT NULL,
            updated_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY pair_uniq (requester_id, addressee_id),
            KEY addressee_status (addressee_id, status),
            KEY requester_status (requester_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        DB::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . DB::raw('user_blocks') . ' (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            user_id int(11) unsigned NOT NULL DEFAULT 0,
            blocked_id int(11) unsigned NOT NULL DEFAULT 0,
            created_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY block_uniq (user_id, blocked_id),
            KEY blocked_idx (blocked_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        DB::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . DB::raw('messages') . ' (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            from_id int(11) unsigned NOT NULL DEFAULT 0,
            to_id int(11) unsigned NOT NULL DEFAULT 0,
            body text,
            kind varchar(12) NOT NULL DEFAULT \'friend\',
            is_read tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY pair_idx (from_id, to_id, id),
            KEY inbox_idx (to_id, is_read),
            KEY created_idx (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        DB::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . DB::raw('orders') . ' (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `order_no` varchar(32) NOT NULL,
            `post_id` int(11) unsigned NOT NULL DEFAULT 0,
            `user_id` int(11) unsigned NOT NULL DEFAULT 0,
            `title` varchar(200) DEFAULT \'\',
            `price` decimal(10,2) NOT NULL DEFAULT 0,
            `qty` int(11) NOT NULL DEFAULT 1,
            `amount` decimal(10,2) NOT NULL DEFAULT 0,
            `contact` varchar(50) DEFAULT \'\',
            `phone` varchar(20) DEFAULT \'\',
            `email` varchar(120) DEFAULT \'\',
            `address` varchar(255) DEFAULT \'\',
            `remark` varchar(255) DEFAULT \'\',
            `status` varchar(20) NOT NULL DEFAULT \'pending\',
            `created_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_order_no` (`order_no`),
            KEY `idx_status` (`status`),
            KEY `idx_post` (`post_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        // posts 增加库存与货号、users 增加手机号（老站升级自动补列）
        try {
            if (!has_col('posts', 'stock')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('posts') . " ADD COLUMN `stock` int(11) NOT NULL DEFAULT -1");
            }
            if (!has_col('posts', 'sku')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('posts') . " ADD COLUMN `sku` varchar(64) DEFAULT NULL");
            }
            // orders 可能是旧版本残留的残缺表，缺列就补（不删数据）
            $__orderCols = array(
                'post_id' => "int(11) unsigned NOT NULL DEFAULT 0",
                'user_id' => "int(11) unsigned NOT NULL DEFAULT 0",
                'title' => "varchar(200) DEFAULT ''",
                'price' => "decimal(10,2) NOT NULL DEFAULT 0",
                'qty' => "int(11) NOT NULL DEFAULT 1",
                'amount' => "decimal(10,2) NOT NULL DEFAULT 0",
                'contact' => "varchar(50) DEFAULT ''",
                'phone' => "varchar(20) DEFAULT ''",
                'email' => "varchar(120) DEFAULT ''",
                'address' => "varchar(255) DEFAULT ''",
                'remark' => "varchar(255) DEFAULT ''",
                'status' => "varchar(20) NOT NULL DEFAULT 'pending'",
                'shipping_company' => "varchar(50) NOT NULL DEFAULT ''",
                'tracking_no' => "varchar(64) NOT NULL DEFAULT ''",
                'shipped_at' => "datetime DEFAULT NULL",
                'created_at' => "datetime DEFAULT NULL",
            );
            foreach ($__orderCols as $__oc => $__odef) {
                if (!has_col('orders', $__oc)) {
                    try {
                        DB::pdo()->exec('ALTER TABLE ' . DB::raw('orders') . " ADD COLUMN `" . $__oc . "` " . $__odef);
                        if (DB::pdo()->inTransaction()) {
                            DB::pdo()->commit();
                        }
                    } catch (Exception $e) {
                    }
                }
            }
            if (!has_col('posts', 'password')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('posts') . " ADD COLUMN `password` varchar(255) DEFAULT NULL");
            }
            if (!has_col('users', 'phone')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('users') . " ADD COLUMN `phone` varchar(20) DEFAULT NULL");
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('users') . " ADD INDEX `idx_phone` (`phone`)");
            }
            // 草稿 / 投稿计数与后台列表的复合索引：避免 articles 变多后全表扫
            if (!has_index('posts', 'idx_user_type_status')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('posts') . " ADD INDEX `idx_user_type_status` (`user_id`,`type`,`status`)");
            }
            if (!has_index('posts', 'idx_type_top_published')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('posts') . " ADD INDEX `idx_type_top_published` (`type`,`is_top`,`published_at`)");
            }
            // v1.5.0：用户身份 / 个人站点 / 个人登录保护
            if (!has_col('users', 'website')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('users') . " ADD COLUMN `website` varchar(255) DEFAULT NULL");
            }
            if (!has_col('users', 'login_max_attempts')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('users') . " ADD COLUMN `login_max_attempts` int(11) NOT NULL DEFAULT 0");
            }
            if (!has_col('users', 'login_lock_minutes')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('users') . " ADD COLUMN `login_lock_minutes` int(11) NOT NULL DEFAULT 0");
            }
            // 站内私信提醒开关（与 App 无关）
            if (!has_col('users', 'notify_message')) {
                DB::pdo()->exec('ALTER TABLE ' . DB::raw('users') . " ADD COLUMN `notify_message` tinyint(1) NOT NULL DEFAULT 1");
            }
            DB::pdo()->exec("UPDATE " . DB::raw('users') . " SET `role`='subscriber' WHERE `role`='user' OR `role`=''");
            // v1.5.0 默认开启 HTML 极致压缩与 CSS/JS 压缩混淆（后台仍可关）
            DB::pdo()->exec("UPDATE " . DB::raw('options') . " SET `v`='1' WHERE `k` IN ('html_minify','asset_minify') AND `v`='0'");
        } catch (Exception $e) {
            // 无 ALTER 权限时忽略
        }

        // v1.9.0：安装示例文章不再用「欢迎来到岚序」当标题，避免 RSS 阅读器把示例文章误当成频道名
        try {
            DB::pdo()->prepare('UPDATE ' . DB::table('posts') . " SET `title`=?, `content`=REPLACE(`content`, ?, ?) WHERE `slug`=? AND `title`=? AND `content` LIKE ?")
                ->execute(array('岚序使用指南', '欢迎来到岚序', '欢迎使用岚序', 'welcome', '欢迎来到岚序', '%你可以在后台「文章管理」中编辑或删除本文%'));
        } catch (Exception $e) {
            // 老站没有示例文章或字段不一致时忽略
        }

        // 用 REPLACE 更新，不能只用 INSERT IGNORE，否则老站 db_schema 永远停在旧版本
        opt_set('db_schema', APP_VERSION);
        // 新增索引确实存在才标记完成；失败则下次请求继续尝试
        opt_set('db_schema_check', (has_index('posts', 'idx_user_type_status') && has_index('posts', 'idx_type_top_published')) ? APP_VERSION : '');
    } catch (Exception $e) {
        // 迁移失败不影响站点运行，下次请求会再尝试；把原因写日志，方便排查（权限不足时忽略）
        @file_put_contents(ROOT . '/storage/logs/migrate.log', '[' . date('Y-m-d H:i:s') . '] ' . $e->getMessage() . "\n", FILE_APPEND);
    }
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
