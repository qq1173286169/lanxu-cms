<?php
/** 系统设置（分标签） */
$tabs = array(
    'general' => t('① 站点与外观'),
    'rewrite' => t('② 伪静态 / URL'),
    'features' => t('③ 前台功能'),
    'seo' => t('④ SEO'),
    'cache' => t('⑤ 缓存 / Redis'),
    'cdn' => t('⑥ 资源 / CDN'),
    'pwa' => t('⑦ PWA'),
    'security' => t('⑧ 安全与上传'),
    'comment' => t('⑨ 评论审核'),
    'oauth' => t('⑩ 第三方登录'),
    'mail' => t('⑪ 邮件通知'),
    'code' => t('⑫ 自定义代码'),
    'push' => t('⑬ 收录推送'),
    'storage' => t('⑭ 对象存储'),
    'home' => t('⑮ 首页 DIY'),
    'login' => t('⑯ 短信 / 验证'),
    'shop' => t('⑰ 商城订单'),
    'review' => t('⑱ 审查举报'),
    'cookie' => t('⑲ Cookie 合规'),
);
$tab = get_val('tab', 'general');
if (!isset($tabs[$tab])) {
    $tab = 'general';
}
// 升级场景：旧库没有新增选项时，用 defaults.php 兜底展示，避免开关默认未勾选、保存后被误关
$__defs = require ROOT . '/app/defaults.php';
foreach ($__defs as $__k => $__v) {
    if (!array_key_exists($__k, $GLOBALS['OPTIONS'])) {
        $GLOBALS['OPTIONS'][$__k] = $__v;
    }
}
unset($__defs, $__k, $__v);

$fieldsMap = array(
    'general' => array('site_name', 'site_subtitle', 'site_url', 'site_description', 'site_keywords', 'site_logo', 'site_logo_dark', 'site_favicon',
        'site_icp', 'site_icp_link', 'site_police', 'site_police_link', 'footer_text', 'contact_email', 'default_locale', 'timezone',
        'footer_show_brand', 'footer_brand_title', 'footer_show_brand_text', 'footer_brand_text',
        'footer_show_copyright', 'footer_copyright', 'footer_html', 'footer_compact', 'footer_show_links', 'footer_links_title', 'footer_links_limit',
        'footer_show_quicknav', 'footer_quicknav_title', 'footer_quick_links',
        'footer_show_language', 'footer_show_privacy', 'footer_show_cookie',
        'posts_per_page', 'excerpt_length', 'theme', 'theme_color', 'dark_mode', 'html_minify', 'maintenance', 'allow_register', 'admin_path',
        'ui_width', 'ui_radius', 'ui_font_size', 'ui_font', 'ui_sidebar', 'ui_sticky_header',
        'grayscale_mode', 'grayscale_dates', 'default_cover',
        'footer_show_sitemap', 'footer_show_rss', 'rss_enable', 'footer_sitemap_label', 'footer_rss_label',
        'avatar_show', 'avatar_local_cache', 'avatar_cache_days', 'avatar_source', 'gravatar_mirror',
        'translate_google_enable', 'translate_google_key', 'translate_google_ips'),
    'cookie' => array('cookie_enable', 'cookie_title', 'cookie_text', 'cookie_accept', 'cookie_reject',
        'cookie_more', 'cookie_more_enable', 'cookie_policy_url', 'cookie_expire_days', 'cookie_position', 'cookie_policy_content',
        'privacy_enable', 'privacy_title', 'privacy_footer_label', 'privacy_content'),
    'rewrite' => array('url_rewrite', 'permalink_structure', 'permalink_suffix'),
    'features' => array('toc_enable', 'progress_enable', 'lightbox_enable', 'code_copy_enable', 'likes_enable', 'share_enable', 'share_platforms',
        'sidebar_widgets', 'sidebar_custom_title', 'sidebar_custom_html',
        'related_enable', 'pwa_bar', 'archives_enable', 'tags_enable', 'links_enable', 'links_sidebar_enable',
        'notice_enable', 'notice_text', 'notice_link', 'notice_start', 'notice_end',
        'pwa_update_tip', 'pwa_pull_refresh',
    'user_write_enable', 'user_write_audit', 'user_upload_enable',
        'chat_enable', 'chat_offline_email', 'lite_prompt_enable', 'lite_enable', 'lite_auto',
        'redis_footer_enable', 'redis_footer_admin_only',
    'search_rate_max', 'search_rate_window',
    'friend_enable', 'message_enable', 'guest_message_limit', 'message_max_length', 'message_rate_max', 'message_rate_window'),
    'seo' => array('seo_title_tpl', 'seo_home_title', 'seo_home_desc', 'seo_home_keywords', 'seo_og', 'seo_og_image', 'seo_twitter_card', 'seo_jsonld', 'robots_text'),
    'cache' => array('cache_enable', 'cache_driver', 'cache_ttl', 'page_cache_enable', 'page_cache_ttl', 'redis_host', 'redis_port', 'redis_pass', 'redis_db', 'redis_prefix'),
    'cdn' => array('cdn_enable', 'cdn_domain', 'cdn_uploads', 'cdn_apply_admin', 'static_version', 'http3_alt_svc', 'preload_css', 'asset_minify_css', 'asset_minify_js'),
    'pwa' => array('pwa_enable', 'pwa_name', 'pwa_short_name', 'pwa_theme_color', 'pwa_bg_color', 'pwa_icon', 'pwa_offline_page'),
    'security' => array('login_max_attempts', 'login_lock_minutes', 'admin_ip_whitelist', 'real_ip_header', 'force_https', 'csrf_enable', 'csp_enable',
        'upload_max_size', 'upload_exts', 'upload_chunk_enable', 'upload_chunk_size', 'upload_chunk_max',
        'image_max_width', 'image_quality', 'image_webp',
        'img_optimize', 'img_strip_meta', 'img_optimize_level', 'img_engine',
        'email_verify_register', 'email_verify_logout', 'email_verify_reset', 'email_code_ttl', 'email_allow_suffix'),
    'comment' => array('comment_moderation', 'comment_interval', 'comment_keywords_blacklist', 'comment_placeholder'),
    'oauth' => array('oauth_qq_enable', 'oauth_qq_appid', 'oauth_qq_appkey', 'oauth_wechat_enable', 'oauth_wechat_appid', 'oauth_wechat_appsecret',
        'oauth_weibo_enable', 'oauth_weibo_appkey', 'oauth_weibo_appsecret',
        'oauth_gitee_enable', 'oauth_gitee_appid', 'oauth_gitee_appsecret',
        'oauth_github_enable', 'oauth_github_appid', 'oauth_github_appsecret', 'oauth_auto_register'),
    'mail' => array('mail_enable', 'mail_fallback', 'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_secure', 'mail_from', 'notify_comment'),
    'code' => array('custom_css', 'custom_js', 'header_html', 'footer_html'),
    'push' => array('push_enable', 'push_on_publish', 'push_on_view', 'push_daily_limit',
        'push_baidu_site', 'push_baidu_token', 'push_indexnow_key', 'push_google_json'),
    'storage' => array('storage_driver', 'storage_keep_local', 'storage_cdn',
        's3_endpoint', 's3_region', 's3_bucket', 's3_key', 's3_secret', 's3_path_style',
        'oss_endpoint', 'oss_bucket', 'oss_key', 'oss_secret',
        'cos_region', 'cos_bucket', 'cos_key', 'cos_secret',
        'webdav_url', 'webdav_user', 'webdav_pass'),
    'login' => array('login_captcha', 'captcha_provider', 'captcha_tc_appid', 'captcha_tc_app_secret', 'captcha_tc_secret_id', 'captcha_tc_secret_key',
        'captcha_bgs', 'captcha_bg', 'captcha_bg_2', 'captcha_bg_3', 'captcha_bg_4', 'captcha_bg_5', 'sms_provider', 'sms_key', 'sms_secret', 'sms_appid', 'sms_sign', 'sms_tpl_code', 'sms_region', 'sms_url',
        'sms_code_ttl', 'sms_daily_limit', 'sms_ip_limit', 'sms_login_enable', 'sms_register_enable', 'sms_reset_enable', 'captcha_type',
        'jijian_enable', 'jijian_app_id', 'jijian_token', 'jijian_country_code'),
    'shop' => array('shop_enable', 'shop_currency', 'shop_notice', 'shop_contact',
        'shop_pay_alipay', 'shop_alipay_appid', 'shop_alipay_private', 'shop_alipay_public', 'shop_alipay_gateway',
        'shop_pay_wechat', 'shop_wechat_appid', 'shop_wechat_mchid', 'shop_wechat_serial', 'shop_wechat_private', 'shop_wechat_apiv3',
        'shop_pay_qr', 'shop_pay_qr_img', 'shop_pay_note'),
    'review' => array('review_enable', 'review_action', 'review_words', 'report_enable', 'report_email'),
    'home' => array('home_order', 'home_hero_on', 'home_latest_on', 'home_products_on', 'home_tags_on', 'home_html_on', 'home_html_block'),
);
$boolFields = array('html_minify', 'maintenance', 'allow_register', 'seo_og', 'seo_jsonld', 'cache_enable', 'page_cache_enable',
    'cdn_enable', 'cdn_uploads', 'cdn_apply_admin', 'asset_minify', 'pwa_enable', 'force_https', 'csrf_enable', 'csp_enable', 'image_webp', 'img_optimize', 'img_strip_meta', 'email_verify_register', 'email_verify_logout', 'email_verify_reset',
    'oauth_qq_enable', 'oauth_wechat_enable', 'oauth_weibo_enable', 'oauth_gitee_enable', 'oauth_github_enable', 'oauth_auto_register',
    'review_enable', 'report_enable', 'mail_enable', 'mail_fallback', 'notify_comment',
    'toc_enable', 'progress_enable', 'lightbox_enable', 'code_copy_enable', 'likes_enable', 'share_enable', 'related_enable', 'pwa_bar',
    'redis_footer_enable', 'redis_footer_admin_only', 'privacy_enable', 'footer_show_brand', 'footer_show_brand_text', 'footer_show_copyright', 'footer_show_quicknav', 'footer_show_language', 'footer_show_privacy', 'footer_show_cookie', 'footer_compact', 'footer_show_links',
    'pwa_update_tip', 'pwa_pull_refresh',
    'archives_enable', 'tags_enable', 'links_enable', 'links_sidebar_enable', 'notice_enable', 'login_captcha', 'http3_alt_svc', 'preload_css', 'url_rewrite', 'push_enable', 'push_on_publish', 'push_on_view',
    'storage_keep_local', 's3_path_style', 'avatar_show', 'avatar_local_cache', 'cookie_enable', 'cookie_more_enable', 'asset_minify_css', 'asset_minify_js',
    'jijian_enable',
    'sms_login_enable', 'sms_register_enable', 'sms_reset_enable', 'shop_enable',
    'shop_pay_alipay', 'shop_pay_wechat', 'shop_pay_qr',
    'home_hero_on', 'home_latest_on', 'home_products_on', 'home_tags_on', 'home_html_on',
    'footer_show_sitemap', 'footer_show_rss', 'rss_enable',
    'chat_enable', 'lite_prompt_enable', 'lite_enable', 'lite_auto',
    'ui_sticky_header', 'user_write_enable', 'user_write_audit', 'user_upload_enable', 'translate_google_enable');


/* 自定义后台入口：根目录 .php 兜底 + 独立目录 /入口/index.php，目录不可用时自动退回 .php */
if (!function_exists('lx_admin_entry_cleanup')) {
    function lx_admin_entry_cleanup($slug)
    {
        $slug = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$slug));
        if ($slug === '' || $slug === 'admin') {
            return;
        }
        $dir = ROOT . '/' . $slug;
        foreach (array('index.php', 'index.html') as $name) {
            $file = $dir . '/' . $name;
            if (!is_file($file)) {
                continue;
            }
            $body = (string)@file_get_contents($file);
            if ($name === 'index.html' || strpos($body, 'MOYU_ADMIN_ENTRY') !== false) {
                @unlink($file);
            }
        }
        clearstatcache(true, $dir);
        if (!@rmdir($dir)) {
            // 请求内文件句柄/目录缓存偶尔会挡住 rmdir，响应结束后再清一次
            register_shutdown_function(function () use ($dir) {
                clearstatcache(true, $dir);
                @rmdir($dir);
            });
        }
        $file = ROOT . '/' . $slug . '.php';
        if (is_file($file)) {
            $body = (string)@file_get_contents($file);
            if (strpos($body, 'MOYU_ADMIN_ENTRY') !== false) {
                @unlink($file);
            }
        }
    }
}
if (!function_exists('lx_admin_entry_write')) {
    /** @return array{ok:bool,dir:bool} */
    function lx_admin_entry_write($slug)
    {
        $slug = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$slug));
        if ($slug === '' || $slug === 'admin') {
            return array('ok' => true, 'dir' => false);
        }
        $code = "<?php\n// 自定义后台入口（由系统生成，删除本文件后台将不可用）\n\$_SERVER['SCRIPT_NAME'] = '/admin/index.php';\ndefine('MOYU_ADMIN_ENTRY', 1);\nrequire __DIR__ . '/admin/index.php';\n";
        $file = ROOT . '/' . $slug . '.php';
        $written = @file_put_contents($file, $code);
        if ($written === false || !is_file($file)) {
            return array('ok' => false, 'dir' => false);
        }
        @chmod($file, 0644);

        // 独立目录入口：/slug/index.php + index.html（部分服务器只认 index.html）
        $dir = ROOT . '/' . $slug;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (!is_dir($dir)) {
            return array('ok' => true, 'dir' => false);
        }
        // 目录里已有非本程序生成的文件时，不覆盖，退回根目录 .php
        foreach ((array)@scandir($dir) as $item) {
            if ($item === '.' || $item === '..' || $item === 'index.php' || $item === 'index.html') {
                continue;
            }
            return array('ok' => true, 'dir' => false);
        }
        $index = $dir . '/index.php';
        $existing = is_file($index) ? (string)@file_get_contents($index) : '';
        if ($existing !== '' && strpos($existing, 'MOYU_ADMIN_ENTRY') === false) {
            // 目录里已有别人的 index.php，不能覆盖；继续用根目录 .php 兜底
            return array('ok' => true, 'dir' => false);
        }
        $dirCode = "<?php\n// 自定义后台入口目录（由系统生成，删除本目录后台仍可用根目录同名 .php 兜底）\n\$_SERVER['SCRIPT_NAME'] = '/admin/index.php';\ndefine('MOYU_ADMIN_ENTRY', 1);\nrequire dirname(__DIR__) . '/admin/index.php';\n";
        $dirWritten = @file_put_contents($index, $dirCode);
        if ($dirWritten === false) {
            return array('ok' => true, 'dir' => false);
        }
        @chmod($index, 0644);
        $html = '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><meta http-equiv="refresh" content="0;url=index.php"><title>后台入口</title></head><body><p><a href="index.php">进入后台</a></p></body></html>';
        @file_put_contents($dir . '/index.html', $html);
        return array('ok' => true, 'dir' => is_file($index));
    }
}

if (get_val('test') === 'redis') {
    if (!class_exists('Redis')) {
        flash('error', t('PHP 未安装 redis 扩展，无法使用 Redis 缓存'));
    } else {
        try {
            $r = new Redis();
            $ok = $r->connect(opt('redis_host', '127.0.0.1'), (int)opt('redis_port', 6379), 2);
            if ($ok && opt('redis_pass') !== '') {
                $r->auth(opt('redis_pass'));
            }
            if ($ok) {
                $r->set('moyu_test', 'ok', 5);
                $val = $r->get('moyu_test');
                flash($val === 'ok' ? 'success' : 'error', $val === 'ok' ? t('Redis 连接成功，读写正常') : t('Redis 连接成功但读写异常'));
            } else {
                flash('error', t('Redis 连接失败，请检查地址与端口'));
            }
        } catch (Exception $e) {
            flash('error', t('Redis 连接异常：') . $e->getMessage());
        }
    }
    redirect(admin_url('p=settings&tab=cache'));
}

/* 发送测试邮件：验证 SMTP 配置是否正确 */
if (is_post() && post_val('act') === 'mailtest') {
    $to = trim(post_val('test_to'));
    if ($to === '') {
        $me = Auth::user();
        $to = $me ? $me['email'] : '';
    }
    $res = Mailer::send($to, '【' . opt('site_name') . '】' . t('发信测试'), Mailer::wrap(t('发信测试'), '<p style="line-height:1.9">' . t('如果你收到这封邮件，说明当前发信通道可用（SMTP 优先，主机 mail() 兜底）。发送时间：%s', array(date('Y-m-d H:i:s'))) . '</p>'));
    audit('测试发信', '收件人：' . $to . '，结果：' . $res[1], 'mail');
    flash($res[0] ? 'success' : 'error', $res[1]);
    redirect(admin_url('p=settings&tab=mail'));
}

/* 批量无损压缩历史附件：只处理"没压过"的，压过的直接跳过 */
if (is_post() && post_val('act') === 'imgbatch') {
    $r = Image::optimizeAll(500);
    audit('批量图片压缩', '扫描 ' . $r[0] . ' 张，压缩 ' . $r[1] . ' 张，节省 ' . Image::human($r[2]), 'image');
    flash('success', t('扫描 %d 张：压缩 %d 张，共节省 %s（已压缩过的会自动跳过）', array($r[0], $r[1], Image::human($r[2]))));
    redirect(admin_url('p=settings&tab=security'));
}

/* 测试推送：把首页推一次，验证 token / key 是否正确 */
if (is_post() && post_val('act') === 'pushtest') {
    $res = Pusher::pushUrl(site_url('/'), 'test-' . date('YmdHi'));
    $lines = array();
    foreach ($res as $p => $r) {
        $lines[] = strtoupper($p) . '：' . ($r['ok'] ? '✓ ' : '✗ ') . $r['msg'];
    }
    audit('测试收录推送', implode('；', $lines), 'push');
    flash(empty($lines) ? 'error' : 'success', empty($lines) ? t('没有可用的平台配置，请先填写 token / key') : implode('；', $lines));
    redirect(admin_url('p=settings&tab=push'));
}

/* 批量推送历史文章（每批 50 篇，已推过的会自动跳过） */
if (is_post() && post_val('act') === 'pushall') {
    $r = Pusher::pushAll(50);
    audit('批量收录推送', '扫描 ' . $r[0] . ' 篇，成功 ' . $r[1] . ' 篇，跳过 ' . $r[2] . ' 次', 'push');
    flash('success', t('已扫描 %d 篇：成功 %d 篇，跳过（已推送过）%d 次', array($r[0], $r[1], $r[2])));
    redirect(admin_url('p=settings&tab=push'));
}

if (is_post() && post_val('act') === 'save') {
    $postTab = post_val('tab');
    if (!isset($fieldsMap[$postTab])) {
        $postTab = 'general';
    }
    $changed = array();
    $__securityChanges = array();
    $__adminEntryAfterSave = '';
    $__adminEntryDir = false;
    $__captchaRemoved = array();
    // 验证码图库：只接受 uploads 下的图片路径，最多 12 张；删除的图片在保存后清理文件
    if ($postTab === 'login' && isset($_POST['captcha_bgs'])) {
        $__oldBgs = captcha_bg_paths();
        $__rawBgs = json_decode((string)$_POST['captcha_bgs'], true);
        $__newBgs = array();
        if (is_array($__rawBgs)) {
            foreach ($__rawBgs as $__bp) {
                $__bp = ltrim(trim((string)$__bp), '/');
                if ($__bp === '' || strpos($__bp, '..') !== false || !preg_match('#^uploads/[A-Za-z0-9_./-]+\.(?:jpe?g|png|gif|webp)$#i', $__bp)) {
                    continue;
                }
                if (!is_file(ROOT . '/' . $__bp)) {
                    continue;
                }
                if (!in_array($__bp, $__newBgs, true)) {
                    $__newBgs[] = $__bp;
                }
                if (count($__newBgs) >= 12) {
                    break;
                }
            }
        }
        $_POST['captcha_bgs'] = json_encode($__newBgs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach (array('captcha_bg', 'captcha_bg_2', 'captcha_bg_3', 'captcha_bg_4', 'captcha_bg_5') as $__lk) {
            $_POST[$__lk] = '';
        }
        $__captchaRemoved = array_values(array_diff($__oldBgs, $__newBgs));
    }
    // 多选字段（分享平台 / 侧栏模块）统一转成逗号分隔，并按白名单去重
    $__multiAllowed = array(
        'share_platforms' => array_keys(share_platform_options()),
        'sidebar_widgets' => array_keys(sidebar_widget_options()),
    );
    foreach ($__multiAllowed as $__mk => $__allow) {
        if (!array_key_exists($__mk, $_POST)) {
            continue;
        }
        $__vals = is_array($_POST[$__mk]) ? $_POST[$__mk] : explode(',', (string)$_POST[$__mk]);
        $__clean = array();
        foreach ($__allow as $__av) {
            if (in_array($__av, $__vals, true)) {
                $__clean[] = $__av;
            }
        }
        $_POST[$__mk] = implode(',', $__clean);
    }
    unset($__multiAllowed, $__mk, $__allow, $__vals, $__clean, $__av);

    foreach ($fieldsMap[$postTab] as $k) {
        $old = opt($k, '');
        // 非开关字段如果本次表单里根本没提交（控件被隐藏/禁用），保持原值不动，
        // 避免把已有设置（如 user_write_enable=1）误清空成空字符串
        if (!in_array($k, $boolFields, true) && !isset($_POST[$k]) && (string)$old !== '') {
            continue;
        }
        if (in_array($k, $boolFields, true)) {
            $new = isset($_POST[$k]) ? '1' : '0';
        } else {
            $new = isset($_POST[$k]) ? trim((string)$_POST[$k]) : '';
            if ($k === 'site_url' || $k === 'cdn_domain') {
                $new = rtrim($new, '/');
            }
            if ($k === 'theme' && !in_array($new, array('dux', 'justnews', 'magazine', 'minimal'), true)) {
                $new = 'dux';
            }
            if ($k === 'grayscale_mode' && !in_array($new, array('off', 'on', 'auto'), true)) {
                $new = 'off';
            }
            if ($k === 'permalink_structure' && !in_array($new, array('postname', 'numeric', 'id_slug', 'date'), true)) {
                $new = 'postname';
            }
            if ($k === 'permalink_suffix' && !in_array($new, array('', '.html', '.htm'), true)) {
                $new = '';
            }
            if ($k === 'review_action' && !in_array($new, array('replace', 'hold', 'block'), true)) {
                $new = 'hold';
            }
            if ($k === 'review_words') {
                $new = mb_substr($new, 0, 20000);
            }
            if ($k === 'cookie_expire_days') {
                $new = (string)max(1, min(3650, (int)$new));
            }
            if ($k === 'footer_links_limit') {
                $new = (string)max(1, min(30, (int)$new));
            }
            if ($k === 'footer_links_title') {
                $new = mb_substr($new, 0, 30);
            }
            if ($k === 'sidebar_custom_title') {
                $new = mb_substr($new, 0, 40);
            }
            if ($k === 'sidebar_custom_html') {
                $new = mb_substr($new, 0, 20000);
            }
            if ($k === 'cookie_position' && !in_array($new, array('bottom', 'center'), true)) {
                $new = 'bottom';
            }
            if ($k === 'captcha_provider' && !in_array($new, array('local', 'tencent'), true)) {
                $new = 'local';
            }
            if ($k === 'captcha_tc_appid') {
                $new = preg_replace('/\D/', '', $new);
                $new = mb_substr($new, 0, 30);
            }
            if (in_array($k, array('captcha_tc_app_secret', 'captcha_tc_secret_id', 'captcha_tc_secret_key', 'jijian_app_id', 'jijian_token'), true)) {
                $new = mb_substr($new, 0, 300);
            }
            if ($k === 'jijian_country_code') {
                $new = preg_replace('/\D/', '', $new);
                $new = $new === '' ? '86' : mb_substr($new, 0, 6);
            }
            if ($k === 'avatar_cache_days') {
                $new = (string)max(1, min(3650, (int)$new));
            }
            if ($k === 'search_rate_max') {
                $new = (string)max(1, min(60, (int)$new));
            }
            if ($k === 'search_rate_window') {
                $new = (string)max(10, min(3600, (int)$new));
            }
            if ($k === 'footer_sitemap_label' || $k === 'footer_rss_label') {
                $new = mb_substr($new, 0, 30);
            }
            if ($k === 'translate_google_ips') {
                $ips = array();
                foreach (preg_split('/[\s,;]+/', $new) as $ip) {
                    $ip = trim($ip);
                    if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !in_array($ip, $ips, true)) {
                        $ips[] = $ip;
                    }
                    if (count($ips) >= 3) {
                        break;
                    }
                }
                $new = implode("\n", $ips);
            }
        }
        // 新功能首次写入时旧值为空，与 '0'/空 比较属于噪音，不计入“变更”，但照常落库
        $noise = ((string)$old === '' && ((string)$new === '0' || (string)$new === ''));
        if ((string)$old !== (string)$new && !$noise) {
            $oldShow = (string)$old === '' ? t('未设置') : (string)$old;
            $changed[] = $k . '：' . mb_substr($oldShow, 0, 30) . ' → ' . mb_substr((string)$new, 0, 30);
        }
        if ((string)$old !== (string)$new) {
            opt_set($k, $new);
            if ($k === 'site_url' && $old !== '' && $new !== '' && rtrim((string)$old, '/') !== rtrim((string)$new, '/')) {
                $__securityChanges[] = array('type' => 'site_url', 'old' => (string)$old, 'new' => (string)$new);
            }
        }
        // 后台入口变更时，先生成新入口文件，确认写入成功后再删除旧入口，避免写失败把站长锁在门外
        if ($k === 'admin_path') {
            $slug = preg_replace('/[^a-z0-9_\-]/', '', strtolower($new));
            if (strlen($slug) < 3 || strlen($slug) > 30 || $slug === 'admin') {
                $slug = 'admin';
            }
            $oldSlug = preg_replace('/[^a-z0-9_\-]/', '', strtolower($old !== '' ? (string)$old : 'admin'));
            if ($oldSlug === '') {
                $oldSlug = 'admin';
            }
            $entryOk = true;
            $dirOk = false;
            if ($slug !== 'admin') {
                $made = lx_admin_entry_write($slug);
                $entryOk = !empty($made['ok']);
                $dirOk = !empty($made['dir']);
                if (!$entryOk) {
                    $slug = $oldSlug;
                    $dirOk = $slug !== 'admin' && is_file(ROOT . '/' . $slug . '/index.php');
                    flash('error', t('新后台入口文件写入失败，已保留原来的后台入口。请检查网站根目录是否可写'));
                }
            }
            opt_set('admin_path', $slug);
            opt_set('admin_entry_dir', $dirOk ? '1' : '0');
            $__adminEntryAfterSave = $slug;
            $__adminEntryDir = $dirOk;
            // 本次请求后续的 admin_url 一律用新入口，避免旧值残留导致保存后跳回 /admin 被 405
            $GLOBALS['__admin_entry_override'] = $slug;
            $GLOBALS['__admin_entry_dir_override'] = $dirOk ? '1' : '0';
            // 只有新入口确认可用时才删旧自定义入口；/admin 目录永远不会被删除
            if ($entryOk && $oldSlug !== $slug) {
                lx_admin_entry_cleanup($oldSlug);
            }
            if ($entryOk && $oldSlug !== $slug) {
                $__securityChanges[] = array('type' => 'admin_path', 'old' => $oldSlug, 'new' => $slug);
            }
        }
    }
    foreach ($__captchaRemoved as $__rp) {
        $__rp = ltrim((string)$__rp, '/');
        // 图库图片也是通过附件库上传的：删除图库时必须一起删掉附件记录，
        // 否则附件管理里会留下一条指向已删除文件的坏记录（缩略图 404）。
        $__att = DB::one('SELECT * FROM ' . DB::table('attachments') . ' WHERE path IN (?,?) OR backup IN (?,?) LIMIT 1', array($__rp, '/' . $__rp, $__rp, '/' . $__rp));
        if ($__att && (int)$__att['post_id'] === 0) {
            Uploader::delete((int)$__att['id']);
            continue;
        }
        $__full = realpath(ROOT . '/' . $__rp);
        $__up = realpath(ROOT . '/uploads');
        if ($__full && $__up && strpos($__full, $__up . DIRECTORY_SEPARATOR) === 0 && is_file($__full)) {
            @unlink($__full);
        }
    }
    Cache::flush();
    // 地址类设置一旦变化，必须让站长收到邮件；SMTP 不可用时由 SiteAlert 强制走主机 mail()
    if ($__securityChanges) {
        $__alert = SiteAlert::notifyChanges($__securityChanges);
        flash($__alert[0] ? 'success' : 'error', $__alert[1]);
    }
    audit('修改系统设置', '标签：' . $postTab . '；变更 ' . count($changed) . ' 项' . ($changed ? '：' . implode('；', array_slice($changed, 0, 12)) : ''), 'settings');
    flash('success', t('设置已保存，缓存已刷新'));
    if ($__adminEntryAfterSave !== '') {
        // 后台入口变更后必须直接落到新入口；不能再用可能残留旧值的 admin_url()
        $__adminTarget = $__adminEntryAfterSave === 'admin'
            ? '/admin/index.php'
            : ($__adminEntryDir ? '/' . $__adminEntryAfterSave . '/index.php' : '/' . $__adminEntryAfterSave . '.php');
        redirect(site_url($__adminTarget . '?p=settings&tab=' . $postTab), 303);
    }
    redirect(admin_url('p=settings&tab=' . $postTab));
}

function sf_text($key, $label, $hint = '', $type = 'text', $ph = '')
{
    echo '<div class="field"><label class="f">' . e($label) . '</label><input type="' . e($type) . '" name="' . e($key) . '" value="' . e(opt($key)) . '" placeholder="' . e($ph) . '">';
    if ($hint !== '') {
        echo '<div class="hint">' . $hint . '</div>';
    }
    echo '</div>';
}
function sf_area($key, $label, $hint = '', $rows = 3)
{
    echo '<div class="field"><label class="f">' . e($label) . '</label><textarea name="' . e($key) . '" style="min-height:' . ((int)$rows * 22) . 'px">' . e(opt($key)) . '</textarea>';
    if ($hint !== '') {
        echo '<div class="hint">' . $hint . '</div>';
    }
    echo '</div>';
}
function sf_check($key, $label, $hint = '')
{
    echo '<label class="check"><input type="checkbox" name="' . e($key) . '" value="1" ' . (opt_bool($key) ? 'checked' : '') . '><span><strong>' . e($label) . '</strong>';
    if ($hint !== '') {
        echo '<div class="hint">' . $hint . '</div>';
    }
    echo '</span></label>';
}
function sf_checks($key, $label, $options, $hint = '')
{
    $selected = array_filter(array_map('trim', explode(',', (string)opt($key))));
    echo '<div class="field"><label class="f">' . e($label) . '</label>';
    echo '<input type="hidden" name="' . e($key) . '[]" value="">';
    echo '<div class="form-row" style="gap:8px 18px">';
    foreach ($options as $v => $n) {
        echo '<label class="check" style="margin:0"><input type="checkbox" name="' . e($key) . '[]" value="' . e($v) . '" ' . (in_array((string)$v, $selected, true) ? 'checked' : '') . '><span>' . e($n) . '</span></label>';
    }
    echo '</div>';
    if ($hint !== '') {
        echo '<div class="hint">' . $hint . '</div>';
    }
    echo '</div>';
}
function sf_select($key, $label, $options, $hint = '', $cls = '', $attrs = '')
{
    echo '<div class="field"><label class="f">' . e($label) . '</label><select name="' . e($key) . '"' . ($cls !== '' ? ' class="' . e($cls) . '"' : '') . ($attrs !== '' ? ' ' . $attrs : '') . '>';
    foreach ($options as $v => $n) {
        echo '<option value="' . e($v) . '" ' . (opt($key) === (string)$v ? 'selected' : '') . '>' . e($n) . '</option>';
    }
    echo '</select>';
    if ($hint !== '') {
        echo '<div class="hint">' . $hint . '</div>';
    }
    echo '</div>';
}
function sf_upload($key, $label, $hint = '')
{
    $v = opt($key);
    echo '<div class="field"><label class="f">' . e($label) . '</label>';
    echo '<div style="display:flex;gap:10px;align-items:center">';
    echo '<img src="' . e($v ? upload_url($v) : asset('/assets/img/placeholder.svg')) . '" id="pv_' . e($key) . '" alt="" style="width:52px;height:52px;object-fit:contain;border:1px solid #e8ecf2;border-radius:9px;background:#fff">';
    echo '<input type="text" name="' . e($key) . '" id="in_' . e($key) . '" value="' . e($v) . '" style="flex:1">';
    echo '<label class="btn small" style="cursor:pointer">' . t('上传') . '<input type="file" accept="image/*" data-upload-target="in_' . e($key) . '" data-preview="pv_' . e($key) . '" style="display:none"></label>';
    echo '</div>';
    if ($hint !== '') {
        echo '<div class="hint">' . $hint . '</div>';
    }
    echo '</div>';
}
?>
<div class="card">
  <div class="card-head"><h2><?php echo t('系统设置'); ?></h2><span class="hint"><?php echo t('修改后立即生效，并记录到审计日志'); ?></span></div>
  <div class="notice" style="margin:0 0 12px">
    <?php echo t('按左侧编号顺序配置最省事：①填站点信息与备案号 → ②确认伪静态规则已配置 → ③按需开关前台功能 → ④填首页 TDK → ⑤缓存选 Redis（有扩展时）→ ⑥填 CDN 域名 → ⑦PWA 图标 → ⑧安全 → ⑨评论策略 → ⑩第三方登录 → ⑪邮件 → ⑫自定义代码 → ⑬收录推送 → ⑭对象存储 → ⑮首页 DIY → ⑯短信 / 验证 → ⑰商城订单 → ⑱审查举报 → ⑲Cookie 合规。每改完一个标签都要点右侧「保存设置」。'); ?>
  </div>
  <div class="tabs">
    <?php foreach ($tabs as $k => $v): ?>
      <a class="<?php echo $tab === $k ? 'active' : ''; ?>" href="<?php echo e(admin_url('p=settings&tab=' . $k)); ?>"><?php echo e($v); ?></a>
    <?php endforeach; ?>
  </div>

  <form method="post" autocomplete="off" data-form="settings">
    <?php echo Security::csrfField(); ?>
    <input type="hidden" name="act" value="save">
    <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
    <div class="two-col" style="align-items:start">
      <div>

      <?php if ($tab === 'general'): ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('站点信息'); ?></h2></div>
          <div class="form-row">
            <?php sf_text('site_name', t('站点名称'), '', 'text', '岚序'); ?>
            <?php sf_text('site_subtitle', t('副标题 / Slogan'), t('显示在首页浏览器标题，格式为「站点名 - 副标题」；与下面的站点描述是两回事'), 'text', '记录、思考与分享'); ?>
          </div>
          <?php sf_text('site_url', t('站点地址'), t('必须带协议，例如 https://blog.example.com，末尾不加斜杠。切换域名后务必同步修改；保存时会给站长邮箱发安全提醒（SMTP 不可用时走主机 mail()）。'), 'url'); ?>
          <?php sf_text('admin_path', t('后台入口目录名'), t('默认 admin（即 /admin）。想防扫描可改成 mypanel-8f3k 这类别人猜不到的，保存后后台地址会变成 /mypanel-8f3k/index.php（/mypanel-8f3k/ 也会尝试进入）。当前地址：%s。每次修改都会给站长邮箱发提醒；即使没配 SMTP，也会自动尝试主机 mail()。旧的自定义入口会立即失效，/admin 也会直接返回 405，不再跳转暴露新入口。只能用字母、数字、-、_，3-30 位', array('<code>' . e(admin_url()) . '</code>')), 'text', 'admin'); ?>
          <?php sf_text('site_description', t('站点描述'), t('用于首页 SEO 描述与页脚介绍，不会自动改上面的副标题')); ?>
          <?php sf_text('site_keywords', t('站点关键词'), t('多个关键词用英文逗号分隔')); ?>
          <div class="form-row">
            <?php sf_text('contact_email', t('联系邮箱'), '', 'email'); ?>
            <?php sf_select('default_locale', t('默认语言'), array('zh-cn' => '简体中文', 'en' => 'English')); ?>
          </div>
          <div class="form-row">
            <?php sf_text('posts_per_page', t('每页文章数'), '', 'number'); ?>
            <?php sf_text('excerpt_length', t('摘要长度（字）'), '', 'number'); ?>
          </div>
          <?php sf_text('footer_brand_title', t('页脚品牌标题'), t('留空使用站点名称；例如「岚序」「我的博客」'), 'text', '留空使用站点名称'); ?>
          <?php sf_text('footer_brand_text', t('页脚品牌简介'), t('留空使用站点描述；这就是原来副标题下面那一行，可单独改或直接关掉')); ?>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('页脚显示项'); ?><span class="hint"><?php echo t('每一项都能单独开关，不再硬编码'); ?></span></div>
          <div class="form-row">
            <?php sf_check('footer_show_brand', t('显示品牌区'), t('页脚左侧的站点名与简介')); ?>
            <?php sf_check('footer_show_brand_text', t('显示品牌简介'), t('关掉后只留标题，不显示副标题')); ?>
          </div>
          <?php sf_check('footer_show_copyright', t('显示版权行'), t('页脚底部的 © 版权信息，可单独改文案')); ?>
          <?php sf_text('footer_copyright', t('版权文案'), t('支持 {year} 年份、{site} 站点名占位符；例如 © {year} {site}. 保留所有权利'), 'text', '© {year} {site}. 保留所有权利'); ?>
          <?php sf_area('footer_html', t('页脚自定义 HTML（可选）'), t('填写后会整段替代上面的版权行，适合放站长平台验证、开源徽章、腾讯博客等自定义代码；留空则使用版权文案。ICP / 公安备案仍会自动保留在右侧。'), 4); ?>
          <hr style="border:0;border-top:1px dashed #e5eaf2;margin:14px 0">
          <?php sf_check('footer_compact', t('页脚精简模式'), t('推荐开启：隐藏快速导航、品牌介绍、语言切换和 RSS，保留品牌、友情链接、版权/自定义 HTML、备案、站点地图、隐私与 Cookie、违法举报，避免页脚太长')); ?>
          <div class="form-row">
            <?php sf_check('footer_show_links', t('页脚显示友情链接'), t('从「友链管理」读取已启用站点，手动展示位，不受回链检测影响；关闭状态仍会隐藏')); ?>
            <?php sf_text('footer_links_limit', t('页脚友链最多显示'), t('建议 8-20 条，最多 30 条'), 'number', '16'); ?>
          </div>
          <?php sf_text('footer_links_title', t('页脚友链标题'), t('例如「友情链接」「伙伴站点」'), 'text', '友情链接'); ?>
          <div class="hint"><?php echo t('友情链接页面 /links 的总开关在「③ 前台功能」；导航里是否出现友链入口在「导航菜单」单独控制。违法和不良信息举报入口在「⑱ 审查举报」里开关。'); ?></div>
          <hr style="border:0;border-top:1px dashed #e5eaf2;margin:14px 0">
          <?php sf_check('footer_show_quicknav', t('显示快速导航栏'), t('默认关闭。开启后在下方填写自己的链接；留空则不显示，不会自动塞「首页 / 产品中心」')); ?>
          <?php sf_text('footer_quicknav_title', t('快速导航标题'), t('例如「快速导航」「站内入口」'), 'text', '快速导航'); ?>
          <?php sf_area('footer_quick_links', t('快速导航链接'), t('每行一条，格式：名称|链接。例如：关于本站|/about；站内链接可只写 /about，站外写完整 https://'), 4); ?>
          <hr style="border:0;border-top:1px dashed #e5eaf2;margin:14px 0">
          <div class="form-row">
            <?php sf_check('footer_show_sitemap', t('显示网站地图入口'), t('页脚与侧栏的 sitemap.xml / sitemap.html 链接')); ?>
            <?php sf_check('footer_show_rss', t('显示 RSS 订阅入口'), t('页脚与侧栏的 rss.xml 链接')); ?>
          </div>
          <div class="form-row">
            <?php sf_check('rss_enable', t('启用 RSS 订阅源'), t('总开关。关闭后 /rss.xml 返回 404，页脚入口自动隐藏')); ?>
            <?php sf_check('footer_show_language', t('显示语言切换'), t('中英文切换入口')); ?>
          </div>
          <?php sf_check('footer_show_privacy', t('显示隐私政策入口'), t('点开后是大气弹窗；关闭后页脚不显示入口，页面仍可访问')); ?>
          <?php sf_check('footer_show_cookie', t('显示 Cookie 政策入口'), t('页脚底部的 Cookie 政策链接；关闭后只保留弹窗里的「查看 Cookie 政策」，页面本身仍可访问')); ?>
          <div class="form-row">
            <?php sf_text('footer_sitemap_label', t('站点地图入口名称'), t('前台页脚显示的文字，例如「站点导航」「网站地图」'), 'text', '站点导航'); ?>
            <?php sf_text('footer_rss_label', t('RSS 入口名称'), t('前台页脚显示的文字，例如「RSS 订阅」「订阅本站」'), 'text', 'RSS 订阅'); ?>
          </div>
          <div class="hint"><?php echo t('文章数、评论数、访问量已彻底从页脚移除，不再自动显示。'); ?></div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('缺失翻译自动补全'); ?><span class="hint"><?php echo t('仅补语言包没有的界面短词'); ?></span></div>
          <?php sf_check('translate_google_enable', t('启用 Google 翻译补全'), t('英文界面遇到语言包没有的词条时，把中文原文发给 Google Cloud Translation API；已有译文优先，不会覆盖人工翻译')); ?>
          <?php sf_text('translate_google_key', t('Google Cloud Translation API Key'), t('只保存在本站数据库，前台不会输出。需要启用 Cloud Translation API；服务器访问不了 Google 时会自动回退中文，不会报 500。'), 'password', 'AIza...'); ?>
          <?php sf_area('translate_google_ips', t('翻译接口指定 IP（可选）'), t('因为国内网络环境，可把 translation.googleapis.com 固定到你这里能访问的 IP：每行一个 IPv4，按顺序尝试，建议只填 1-3 个。只对这个官方翻译域名生效，不改系统 hosts、不影响其他域名；HTTPS 证书和域名 SNI 仍按 translation.googleapis.com 校验。留空则使用系统 DNS。'), 3); ?>
          <div class="hint"><?php echo t('译文会缓存在 storage/cache，清一次缓存后才会重新请求；带 %s / %d 占位符的文案不送翻译，避免占位符被改坏。'); ?></div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('备案信息'); ?></h2><span class="hint"><?php echo t('填写后前台页脚自动展示并可跳转查询'); ?></span></div>
          <div class="form-row">
            <?php sf_text('site_icp', t('ICP 备案号'), t('例如 京ICP备12345678号-1'), 'text', '京ICP备12345678号-1'); ?>
            <?php sf_text('site_icp_link', t('工信部查询链接'), t('默认 https://beian.miit.gov.cn/，可保留默认'), 'url'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('site_police', t('公安备案号'), t('例如 京公网安备 11010502030123号'), 'text', '京公网安备 11010502030123号'); ?>
            <?php sf_text('site_police_link', t('公安备案查询链接'), t('留空则自动拼接 beian.mps.gov.cn 查询地址'), 'url'); ?>
          </div>
          <div class="hint"><?php echo t('提示：备案号必须与工信部 / 公安备案系统登记信息完全一致，否则可能被抽查整改。'); ?></div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('LOGO 与图标'); ?></h2></div>
          <?php sf_upload('site_logo', t('站点 LOGO（浅色）'), t('建议 PNG 透明底，高度 40-60px')); ?>
          <?php sf_upload('site_logo_dark', t('站点 LOGO（深色 / 暗色模式）'), t('留空则暗色模式复用浅色 LOGO')); ?>
          <?php sf_upload('site_favicon', t('浏览器图标 favicon'), t('建议 32×32 或 64×64 PNG / ICO；未上传时使用内置 assets/img/favicon.ico')); ?>
          <?php sf_upload('default_cover', t('文章默认封面'), t('文章未单独设置封面时使用。建议 1200×675（16:9），留空使用内置默认封面')); ?>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('头像策略（国内加速）'); ?></h2><span class="hint"><?php echo t('避免 Gravatar 在国内加载慢、拖累首屏'); ?></span></div>
          <?php sf_check('avatar_show', t('显示访客头像'), t('关闭后评论、文章作者、导航头像统一使用本地默认图，不再请求任何头像站')); ?>
          <?php sf_select('avatar_source', t('头像来源'), array(
              'cravatar' => t('Cravatar 国内源（推荐，默认）'),
              'mirror' => t('自定义镜像域名（自己指定）'),
              'gravatar' => t('Gravatar 官方（国内可能慢）'),
              'letter' => t('只用本地默认图 / 文字头像'),
          ), t('国内访问优先 Cravatar；有自己的对象存储或 CDN 时选「自定义镜像」，填自己的域名'), 'avatar-source', 'id="avatarSource"'); ?>
          <div id="avatarMirrorWrap">
            <?php sf_text('gravatar_mirror', t('自定义头像域名'), t('例如 https://cdn.example.com 或 https://cravatar.cn；只填域名会自动补 /avatar。建议开启下面的本地缓存，第一次抓取后直接走本站'), 'url', 'https://cdn.example.com'); ?>
          </div>
          <?php sf_check('avatar_local_cache', t('头像本地缓存'), t('第一次访问时抓回头像存到 uploads/avatars，之后直接走本站 / CDN；抓取失败自动回退默认图，不会卡住页面。需要 PHP cURL 扩展与 uploads 写权限')); ?>
          <?php sf_text('avatar_cache_days', t('头像缓存有效期（天）'), t('默认 30 天；到期后下次访问自动重新抓取并覆盖。只有开启「头像本地缓存」时生效；旧头像抓取失败会继续用缓存，不会变空白'), 'number', '30'); ?>
          <div class="hint"><?php echo t('建议组合：Cravatar 国内源 + 本地缓存；或自定义镜像域名 + 本地缓存。这样评论多、头像多时也不会被外部域名拖慢。'); ?></div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('主题与配色'); ?></h2></div>
          <div class="form-row">
            <?php sf_select('theme', t('前端风格'), array(
                'dux' => 'Dux 风格（卡片 · 沉浸阅读）',
                'justnews' => 'JustNews 风格（资讯 · 门户）',
                'magazine' => 'Magazine 风格（杂志 · 三栏卡片）',
                'minimal' => 'Minimal 风格（极简 · 窄栏长文）',
            ), t('保存后前台立即切换，四套风格均自适应 PC / 移动端，共享同一套数据与后台设置')); ?>
            <div class="field"><label class="f"><?php echo t('主题色调'); ?></label><input type="color" name="theme_color" value="<?php echo e(theme_color()); ?>" style="height:38px;padding:3px"><div class="hint"><?php echo t('用于按钮、链接、导航高亮；同时写入 PWA 主题色。'); ?></div></div>
          </div>
          <?php sf_select('dark_mode', t('暗色模式'), array('auto' => '跟随系统', 'on' => '默认开启', 'off' => '关闭'), t('跟随系统时访客可手动切换')); ?>
          <?php sf_check('html_minify', t('前端 HTML 压缩'), t('注释、缩进、换行全部去掉，整页输出压成一行；<pre> 代码块与多行输入框保持原样（不影响后台与 XML）')); ?>
          <?php sf_check('maintenance', t('维护模式'), t('开启后前台显示维护页，管理员不受影响')); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('界面 DIY（不用改代码）'); ?></h2><span class="hint"><?php echo t('改完保存，前台立即生效'); ?></span></div>
          <div class="form-row">
            <?php sf_text('ui_width', t('内容最大宽度（px）'), t('默认 1180；窄屏阅读站可设 900，资讯站可设 1280'), 'number', '1180'); ?>
            <?php sf_text('ui_radius', t('圆角大小（px）'), t('默认 14；填 0 变直角硬朗风，填 20 更柔和'), 'number', '14'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('ui_font_size', t('正文字号（px）'), t('默认 16；中文长文建议 16-18'), 'number', '16'); ?>
            <?php sf_select('ui_font', t('正文字体'), array(
                'system' => t('系统默认（最快，零下载）'),
                'serif' => t('宋体 / 衬线（适合长文阅读）'),
                'sans' => t('黑体 / 无衬线（适合资讯）'),
            ), t('不加载外部字体，避免拖慢首屏；只是切换本机字体族')); ?>
          </div>
          <div class="form-row">
            <?php sf_select('ui_sidebar', t('侧边栏位置'), array('right' => t('右侧（默认）'), 'left' => t('左侧'), 'none' => t('不显示')), t('手机上侧边栏始终自动收到底部')); ?>
            <?php sf_check('ui_sticky_header', t('顶部导航吸顶'), t('滚动时导航固定在顶部，方便随时跳转栏目')); ?>
          </div>
          <div class="hint"><?php echo t('想加自定义 CSS/JS，到「⑫ 自定义代码」里填，会覆盖这里的基础变量。'); ?></div>
          <?php sf_check('allow_register', t('开放前台注册'), t('关闭后仅保留第三方登录与后台创建账号')); ?>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('悼念日 · 全站灰色'); ?></h2><span class="hint"><?php echo t('仅影响前台，后台与安装向导不受影响'); ?></span></div>
          <div class="form-row">
            <?php sf_select('grayscale_mode', t('灰色模式'), array(
                'off' => t('关闭（正常彩色）'),
                'on' => t('永久开启（整站灰度）'),
                'auto' => t('按日期自动开启'),
            ), t('开启后整站（含图片、图标、背景）变为灰度，常用国家公祭日与重大悼念日')); ?>
            <?php sf_text('grayscale_dates', t('悼念日期'), t('仅「按日期自动」时生效。支持 04-04（每年重复）或 2026-04-04（仅当天），多个用逗号分隔'), 'text', '04-04,05-12,12-13'); ?>
          </div>
          <div class="hint">
            <?php echo t('当前状态：'); ?>
            <strong><?php echo grayscale_active() ? t('灰度中') : t('正常彩色'); ?></strong>
            · <?php echo t('今天'); ?> <?php echo date('Y-m-d'); ?>
            · <?php echo t('基于 CSS 覆盖层实现，无需改模板，刷新即生效'); ?>
          </div>
        </div>

      <?php elseif ($tab === 'seo'): ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('标题与首页 TDK'); ?></h2></div>
          <?php sf_text('seo_title_tpl', t('标题模板'), t('可用变量：{title} 内容标题，{site} 站点名称；默认「{title} - {site}」。模板里必须保留 {title}，否则系统自动回退到默认模板'), 'text', '{title} - {site}'); ?>
          <div class="hint"><?php echo t('举例：文章《播放器测试》+ 模板「{title} - {site}」→「播放器测试 - 站点名称」。没填 SEO 标题、或只填了一个「-」时，会自动用文章标题兜底，不会只剩站点名。列表第 2 页起自动追加「- 第 N 页」。'); ?></div>
          <?php sf_text('seo_home_title', t('首页 SEO 标题'), t('留空则使用「站点名称 + 副标题」')); ?>
          <?php sf_area('seo_home_desc', t('首页描述 Description'), t('建议 80-160 字，包含核心业务关键词'), 3); ?>
          <?php sf_text('seo_home_keywords', t('首页关键词')); ?>
          <div class="hint"><?php echo t('每篇文章可在编辑页单独设置 TDK。'); ?></div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('结构化与索引'); ?></h2></div>
          <?php sf_check('seo_og', t('输出 Open Graph / Twitter 卡片'), t('分享到微信、QQ、微博、Twitter 时展示标题、描述与封面图')); ?>
          <?php sf_upload('seo_og_image', t('站点默认分享图（OG Image）'), t('文章没有封面时使用，建议 1200×630。留空使用内置 assets/img/og-default.png')); ?>
          <?php sf_select('seo_twitter_card', t('Twitter 卡片类型'), array(
              'summary_large_image' => '大图卡片 summary_large_image（推荐）',
              'summary' => '小图卡片 summary',
          ), t('影响 X / Twitter 分享时的展示样式')); ?>
          <?php sf_check('seo_jsonld', t('输出 JSON-LD 结构化数据'), t('文章 BlogPosting、产品 Product、首页 WebSite + 搜索框，符合现代搜索引擎标准')); ?>
          <?php sf_area('robots_text', t('robots.txt 内容'), t('留空自动生成：允许抓取、屏蔽 /admin 与 /install、声明 sitemap 地址'), 6); ?>
          <div class="hint">
            <?php echo t('站点地图：'); ?><a href="<?php echo e(site_url('/sitemap.xml')); ?>" target="_blank">sitemap.xml</a> ·
            <a href="<?php echo e(site_url('/sitemap.html')); ?>" target="_blank">sitemap.html</a> ·
            <a href="<?php echo e(site_url('/rss.xml')); ?>" target="_blank">RSS</a>
          </div>
        </div>

      <?php elseif ($tab === 'cache'): ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('缓存开关'); ?></h2><span class="pill"><?php echo e(Cache::status()); ?></span></div>
          <?php sf_check('cache_enable', t('开启数据缓存'), t('缓存数据库查询结果、导航、广告等片段')); ?>
          <?php sf_select('cache_driver', t('缓存驱动'), array('file' => '文件缓存（默认，无需扩展）', 'redis' => 'Redis（推荐高并发站点）'), t('切换 Redis 前请先在下方测试连接')); ?>
          <div class="form-row">
            <?php sf_text('cache_ttl', t('缓存有效期（秒）'), '', 'number'); ?>
            <?php sf_text('page_cache_ttl', t('页面缓存有效期（秒）'), '', 'number'); ?>
          </div>
          <?php sf_check('page_cache_enable', t('开启整页 HTML 缓存'), t('游客访问直接输出静态 HTML，QPS 提升显著；登录用户与 POST 请求不缓存')); ?>
          <div style="display:flex;gap:10px;margin-top:8px;flex-wrap:wrap">
            <button class="btn" type="button" data-clear-cache><?php echo t('立即清理缓存'); ?></button>
            <a class="btn" href="<?php echo e(admin_url('p=settings&tab=cache&test=redis')); ?>"><?php echo t('测试 Redis 连接'); ?></a>
            <span class="hint" style="margin-top:8px"><?php echo t('当前文件缓存：'); ?><?php $cs = Cache::stats(); ?><?php echo $cs['files']; ?> <?php echo t('个文件'); ?> / <?php echo Uploader::humanSize($cs['size']); ?></span>
          </div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('Redis 连接参数'); ?></h2><span class="hint"><?php echo t('服务器需安装 redis 扩展（php-redis）'); ?></span></div>
          <div class="form-row">
            <?php sf_text('redis_host', t('Redis 主机'), '', 'text', '127.0.0.1'); ?>
            <?php sf_text('redis_port', t('端口'), '', 'number', '6379'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('redis_pass', t('密码'), t('无密码留空'), 'password'); ?>
            <?php sf_text('redis_db', t('数据库序号'), t('0-15，建议独立库避免与其他应用冲突'), 'number'); ?>
          </div>
          <?php sf_text('redis_prefix', t('键前缀'), t('多站点共用同一 Redis 时必须不同'), 'text', 'myc_'); ?>
          <div class="hint"><?php echo t('推荐配置：maxmemory 256mb，maxmemory-policy allkeys-lru，并设置 requirepass。'); ?></div>
        </div>

      <?php elseif ($tab === 'cdn'): ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('静态资源域名'); ?></h2></div>
          <?php sf_check('cdn_enable', t('启用静态资源独立域名'), t('将 CSS / JS / 图片指向 CDN 或对象存储域名，减轻源站带宽')); ?>
          <?php sf_text('cdn_domain', t('资源域名'), t('例如 https://cdn.example.com（不带末尾斜杠）；需配置 CORS 允许主站跨域'), 'url'); ?>
          <?php sf_check('cdn_uploads', t('附件 / 上传图片同时走资源域名'), t('需将 uploads 目录同步到 CDN 源站或回源到本站')); ?>
          <?php sf_text('static_version', t('静态资源版本号'), t('修改 CSS/JS 后递增，强制浏览器刷新缓存；系统升级会自动 +1'), 'text', '3'); ?>
          <?php sf_check('http3_alt_svc', t('输出 HTTP/3 提示头（Alt-Svc）'), t('服务器已开启 HTTP/3 时勾选：浏览器首次用 HTTP/2 访问后会记住，后续自动走 QUIC/HTTP3')); ?>
          <?php sf_check('preload_css', t('预加载首屏样式（Link preload）'), t('提前加载 app.css，HTTP/2、HTTP/3 下可减少首屏等待（约 30-80ms）')); ?>
          <div class="form-row">
            <?php sf_check('asset_minify_css', t('CSS 压缩混淆'), t('使用 app.min.css：去注释、压缩空白与体积，保留版权头；关掉立即回退 app.css')); ?>
            <?php sf_check('asset_minify_js', t('JS 压缩混淆'), t('使用 app.min.js / chat-widget.min.js：压缩体积、混淆变量名，保留版权头；关掉立即回退源文件')); ?>
          </div>
          <div class="hint"><?php echo t('两项都可以单独开关。浏览器里运行的代码无法真正加密，这里做的是压缩 + 混淆 + 版权头，能挡住直接复制源码的人，但不能阻止有能力的逆向。'); ?></div>
          <div class="hint"><?php echo t('Nginx 回源示例：location /assets/ { proxy_pass https://cdn.example.com; } 或在 CDN 控制台把 /assets/ 与 /uploads/ 作为回源路径。'); ?></div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('图片与传输加速建议'); ?></h2></div>
          <ul class="hint" style="line-height:1.9;padding-left:18px">
            <li><?php echo t('在「安全与上传」中开启 WebP 自动转换，平均减少 30% 体积'); ?></li>
            <li><?php echo t('为 CDN 开启 Brotli / Gzip 压缩与 HTTP/2、HTTP/3（QUIC）'); ?></li>
            <li><?php echo t('HTTP/3 需要 nginx 1.25+ 或 OpenResty，并放行 UDP 443；完整配置见 docs/nginx-http3.conf'); ?></li>
            <li><?php echo t('设置图片缓存 30 天，HTML 缓存 5-10 分钟'); ?></li>
            <li><?php echo t('文章图片使用 loading="lazy" 延迟加载（主题已内置）'); ?></li>
          </ul>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('后台是否也走 CDN'); ?></h2></div>
          <?php sf_check('cdn_apply_admin', t('后台静态资源也使用加速域名'), t('默认关闭。关闭后，后台的 CSS/JS 仍从本站加载，即使 CDN 配置错了也能正常登录、改设置；只有确认 CDN 已把 /assets 与 /admin/assets 都回源正确，才建议打开')); ?>
          <div class="hint" style="line-height:1.9">
            <?php echo t('常见故障：开启 CDN 后后台样式丢失或 500，基本都是回源没覆盖 /admin/assets 目录。此时先把本开关关掉，再检查 CDN 的回源路径与缓存规则。'); ?>
          </div>
        </div>

      <?php elseif ($tab === 'pwa'): ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('PWA 设置'); ?></h2></div>
          <?php sf_check('pwa_enable', t('启用 PWA（可安装 + 离线访问）'), t('安卓 Chrome / 桌面 Chrome / Edge 可添加到桌面，iOS Safari 可添加到主屏幕')); ?>
          <div class="form-row">
            <?php sf_text('pwa_name', t('应用名称'), '', 'text', opt('site_name')); ?>
            <?php sf_text('pwa_short_name', t('短名称'), t('桌面图标下显示，建议 12 字以内')); ?>
          </div>
          <div class="form-row">
            <div class="field"><label class="f"><?php echo t('主题色'); ?></label><input type="color" name="pwa_theme_color" value="<?php echo e(opt('pwa_theme_color', '#3b7ddd')); ?>" style="height:38px;padding:3px"></div>
            <div class="field"><label class="f"><?php echo t('背景色'); ?></label><input type="color" name="pwa_bg_color" value="<?php echo e(opt('pwa_bg_color', '#ffffff')); ?>" style="height:38px;padding:3px"></div>
          </div>
          <?php sf_upload('pwa_icon', t('应用图标'), t('建议 512×512 PNG，留白 10% 以适应圆形遮罩')); ?>
          <?php sf_text('pwa_offline_page', t('离线兜底页面'), t('默认 /offline.html，可自定义为独立页面'), 'text', '/offline.html'); ?>
          <?php sf_check('pwa_update_tip', t('有新版本时提示刷新'), t('站点更新后，已安装的访客会看到「发现新版本，点此刷新」，点一下即切到新版；关闭则后台静默更新，下次打开生效')); ?>
          <?php sf_check('pwa_pull_refresh', t('手机下拉刷新'), t('在页面顶部往下拉出现「松开刷新」，松手重新加载当前页；只想用浏览器自带刷新可关掉')); ?>

          <div class="hint" style="margin-top:14px">
            <?php echo t('生成文件：'); ?><a href="<?php echo e(site_url('/manifest.webmanifest')); ?>" target="_blank">manifest.webmanifest</a> ·
            <a href="<?php echo e(site_url('/sw.js')); ?>" target="_blank">sw.js</a> ·
            <a href="<?php echo e(site_url('/offline.html')); ?>" target="_blank">offline.html</a>
          </div>
        </div>

      <?php elseif ($tab === 'security'): ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('登录与访问防护'); ?></h2></div>
          <div class="form-row">
            <?php sf_text('login_max_attempts', t('登录失败上限（次）'), t('超过后按 IP 锁定，0 表示不限制（不建议）'), 'number'); ?>
            <?php sf_text('login_lock_minutes', t('锁定时长（分钟）'), '', 'number'); ?>
          </div>
          <div class="hint" style="margin-bottom:8px"><?php echo t('验证码总开关、服务商与形式已统一移到「⑯ 短信 / 验证」，这里不再重复设置，避免两处开关互相覆盖。后台登录始终使用本地算术题兜底。'); ?></div>
          <?php sf_area('admin_ip_whitelist', t('后台 IP 白名单'), t('每行一个 IP，留空表示不限制；启用前请确认自己出口 IP 固定，否则会被锁在后台外'), 3); ?>
          <?php sf_select('real_ip_header', t('真实 IP 请求头'), array(
              'auto' => t('自动识别（推荐）'),
              'CF-Connecting-IP' => 'Cloudflare · CF-Connecting-IP',
              'X-Forwarded-For' => 'X-Forwarded-For',
              'X-Real-IP' => 'X-Real-IP',
              'True-Client-IP' => 'True-Client-IP',
              'X-Client-IP' => 'X-Client-IP',
          ), t('操作记录 / 登录提醒里如果还是 CDN 节点 IP，选 CDN 实际传给源站的那个头；保存后只影响新记录。Cloudflare 选 CF-Connecting-IP，国内 CDN 多数选 X-Forwarded-For。')); ?>
          <?php sf_check('force_https', t('强制 HTTPS'), t('所有 HTTP 请求 301 跳转到 HTTPS，请先配置好 SSL 证书')); ?>
          <?php sf_check('csrf_enable', t('CSRF 令牌校验'), t('所有 POST 表单校验，强烈建议保持开启')); ?>
          <?php sf_check('csp_enable', t('启用内容安全策略 CSP'), t('限制脚本来源，可显著降低 XSS 风险；如使用了外部统计/广告脚本可能需要放行域名')); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('上传与图片'); ?></h2></div>
          <div class="form-row">
            <?php sf_text('upload_max_size', t('单文件大小上限（MB）'), t('普通一次上传的上限；开启分片上传后，大文件走下面的分片通道'), 'number'); ?>
            <?php sf_text('image_max_width', t('图片最大宽度（px）'), t('超过自动等比缩放'), 'number'); ?>
          </div>
          <?php sf_check('upload_chunk_enable', t('启用分片上传 / 断点续传'), t('大图片、视频、附件自动切成小块上传；网络中断后只补传没完成的块。关闭后恢复原来一次性上传。')); ?>
          <div class="form-row">
            <?php sf_text('upload_chunk_size', t('单个分片大小（MB）'), t('默认 1MB；建议不超过服务器 PHP 的 upload_max_filesize。可填 0.25 - 8'), 'number'); ?>
            <?php sf_text('upload_chunk_max', t('分片上传单文件上限（MB）'), t('默认 512MB；视频等大文件的总大小上限，受服务器磁盘和 PHP 超时影响'), 'number'); ?>
          </div>
          <div class="notice" style="margin:0 0 14px;line-height:1.8">
            <b><?php echo t('断点续传怎么用'); ?></b><br>
            <?php echo t('上传中断后，页面会显示“等待网络恢复”，恢复后自动从断点继续；如果关掉了页面，重新选择同一个文件，也会从已上传的分片继续。'); ?><br>
            <?php echo t('未完成的分片保存在 storage/chunks，两天后自动清理；上传成功后会自动删除临时分片。'); ?><br>
            <?php echo t('服务器还需要允许分片请求：PHP 的 upload_max_filesize / post_max_size 至少大于一个分片，Nginx 的 client_max_body_size 也要放行。'); ?>
          </div>
          <?php sf_text('upload_exts', t('允许的扩展名'), t('英文逗号分隔；php、phtml 等危险类型始终被拦截'), 'text'); ?>
          <div class="form-row">
            <?php sf_text('image_quality', t('图片压缩质量'), t('40-100，建议 80-85'), 'number'); ?>
            <div class="field"><label class="f"><?php echo t('WebP 转换'); ?></label><label class="check" style="margin-top:8px"><input type="checkbox" name="image_webp" value="1" <?php echo opt_bool('image_webp') ? 'checked' : ''; ?>><span><?php echo t('上传时自动转 WebP'); ?></span></label><div class="hint"><?php echo t('开启后自动保留原图，前台用 picture 输出：新浏览器读 WebP，旧浏览器读 JPG/PNG；附件库里原图和 WebP 都能看到。优先用 GD，服务器 GD 未编译 WebP 时自动尝试 ImageMagick，两者都不可用时会保留原图并在上传结果里提示。'); ?></div></div>
          <?php $__img = Image::info(); ?>
          <div class="notice" style="margin-top:16px">
            <strong><?php echo t('无损压缩引擎'); ?>：</strong>
            <?php
            $__map = array('imagick' => 'Imagick（ImageMagick 扩展）', 'gd' => 'GD 扩展', 'pure' => t('纯 PHP（无扩展也能用）'));
            echo e($__map[$__img['engine']]);
            ?>
            <span class="muted" style="margin-left:8px">
              Imagick：<?php echo $__img['imagick'] ? '✓ ' . e($__img['imagick_ver']) : '✗ 未安装'; ?>　
              GD：<?php echo $__img['gd'] ? '✓ ' . e($__img['gd_ver']) : '✗ 未安装'; ?>　
              WebP 输出：<?php echo $__img['webp'] ? '✓ 支持' : '✗ 不支持'; ?>
            </span>
          </div>
          <div class="field" style="margin-top:12px">
            <label class="check"><input type="checkbox" name="img_optimize" value="1" <?php echo opt_bool('img_optimize', true) ? 'checked' : ''; ?>><span><?php echo t('上传时做无损压缩（推荐开启）'); ?></span></label>
            <div class="hint"><?php echo t('开：新上传的图片自动剥掉 EXIF 等无用数据、PNG 用最高级别重压，像素完全不变；关：原图照存，一点不动。每张图只处理一次，已压缩的不会重复压。'); ?></div>
          </div>
          <div class="form-row">
            <div class="field">
              <label class="f"><?php echo t('PNG 压缩级别'); ?></label>
              <select name="img_optimize_level">
                <?php foreach (array(1 => '1（最快）', 6 => '6（平衡）', 9 => '9（最小体积，推荐）') as $__lv => $__txt): ?>
                  <option value="<?php echo $__lv; ?>" <?php echo (int)opt('img_optimize_level', 9) === $__lv ? 'selected' : ''; ?>><?php echo e($__txt); ?></option>
                <?php endforeach; ?>
              </select>
              <div class="hint"><?php echo t('只影响服务器 CPU 与体积，都不影响画质。'); ?></div>
            </div>
            <div class="field">
              <label class="f"><?php echo t('处理引擎'); ?></label>
              <select name="img_engine">
                <?php foreach (array('auto' => t('自动（有 Imagick 用 Imagick，否则 GD / 纯 PHP）'), 'imagick' => 'Imagick', 'gd' => 'GD', 'pure' => t('纯 PHP')) as $__k => $__v): ?>
                  <option value="<?php echo $__k; ?>" <?php echo opt('img_engine', 'auto') === $__k ? 'selected' : ''; ?>><?php echo e($__v); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="field">
            <label class="check"><input type="checkbox" name="img_strip_meta" value="1" <?php echo opt_bool('img_strip_meta', true) ? 'checked' : ''; ?>><span><?php echo t('剥离图片元数据（EXIF / 拍摄信息 / 版权块）'); ?></span></label>
            <div class="hint"><?php echo t('能去掉几十到几百 KB，同时隐去相机型号与拍摄地点，更安全。注意：去 EXIF 后照片方向可能变化，手机竖拍图建议保持开启（现代浏览器都按 EXIF 方向自动纠正，一般无碍）。'); ?></div>
          </div>
          <div class="notice" style="margin-top:8px">
            <?php echo t('已累计压缩 %d 张，节省 %s。', array((int)opt('img_stat_count', 0), Image::human((int)opt('img_stat_saved', 0)))); ?>
          </div>
          <div style="margin-top:12px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <button class="btn" name="act" value="imgbatch" type="submit" data-confirm="<?php echo t('将对历史附件中尚未压缩的图片做无损压缩，最多一次处理 500 张，确定继续？'); ?>"><?php echo t('批量压缩历史图片'); ?></button>
            <span class="hint" style="margin:0"><?php echo t('只处理没压过的，压过的会跳过，不会越压越糊。'); ?></span>
          </div>
          <details style="margin-top:14px">
            <summary style="cursor:pointer;font-weight:600;color:var(--brand)"><?php echo t('怎么装 Imagick 扩展？（可选，装了 WebP/大图处理更强）'); ?></summary>
            <div class="hint" style="line-height:2;margin-top:8px">
              <strong>宝塔面板：</strong>软件商店 → 你的 PHP 版本 → 设置 → 安装扩展 → 勾选 <code>imagick</code> → 安装，然后重载 PHP。<br>
              <strong>Debian / Ubuntu：</strong><code>apt install -y php-imagick</code> 然后 <code>systemctl reload php8.2-fpm</code>（版本号按实际改）。<br>
              <strong>CentOS / Alma：</strong><code>yum install -y php-pecl-imagick</code> 或 <code>pecl install imagick</code>，再在 php.ini 里加 <code>extension=imagick.so</code>。<br>
              <strong>虚拟主机：</strong>大多不让装扩展，此时程序自动走 GD 或纯 PHP，功能一样能用，不需要折腾。
            </div>
          </details>
          </div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('注册与注销验证（邮箱验证码）'); ?></h2>
            <span class="pill <?php echo Mailer::ready() ? 'green' : 'orange'; ?>"><?php echo e(Mailer::channelLabel()); ?></span>
          </div>
          <?php if (!Mailer::ready()): ?>
            <div class="notice warn"><?php echo t('当前没有可用的发信通道，验证码发不出去，所以程序会自动跳过验证（不会把用户挡在门外）。请到「⑪ 邮件通知」配置 SMTP，或确认主机开放 PHP mail()，然后发送测试邮件。'); ?></div>
          <?php endif; ?>
          <?php sf_check('email_verify_register', t('注册必须通过邮箱验证码'), t('开启后，注册页会出现「获取验证码」，6 位码校验通过才允许创建账号')); ?>
          <?php sf_check('email_verify_logout', t('注销必须通过邮箱验证码'), t('开启后，点「退出登录」不会直接退出，而是进入确认页，向账号邮箱发送验证码，验证通过才真正登出')); ?>
          <?php sf_check('email_verify_reset', t('开启邮箱找回密码'), t('开启后登录页出现「忘记密码？」，用户可用注册邮箱验证码重置密码；关闭则只能由你在后台手动改')); ?>
          <?php sf_text('email_code_ttl', t('验证码有效期（分钟）'), t('默认 10 分钟，过期需重新获取；每个码只能使用一次'), 'number'); ?>
          <?php sf_text('email_allow_suffix', t('允许注册的邮箱后缀'), t('留空 = 不限制。多个用英文逗号分隔，例如：qq.com,163.com,gmail.com,outlook.com。支持子域匹配：填 qq.com 时 vips.qq.com 也会通过'), 'text', 'qq.com,163.com,gmail.com'); ?>
          <div class="hint" style="line-height:1.9">
            <?php echo t('当前允许的后缀：'); ?><strong><?php echo e(EmailCode::suffixHint()); ?></strong>
            <br><?php echo t('防刷机制：同一邮箱 60 秒只能发一封、每小时最多 5 封；同一 IP 每小时最多 20 封；验证码 6 位数字，随机生成、一次性使用。'); ?>
          </div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('MySQL 防护建议'); ?></h2></div>
          <div class="hint" style="line-height:1.9">
            <div>1. <?php echo t('为站点创建独立数据库账号，只授予该库 SELECT/INSERT/UPDATE/DELETE 权限，禁止 DROP / FILE / GRANT：'); ?></div>
            <pre style="background:#0f172a;color:#cbd5e1;padding:12px;border-radius:8px;overflow:auto;font-size:12px">CREATE USER 'moyu'@'127.0.0.1' IDENTIFIED BY '强密码';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,INDEX,ALTER ON `moyu_db`.* TO 'moyu'@'127.0.0.1';
FLUSH PRIVILEGES;</pre>
            <div>2. <?php echo t('MySQL 仅监听 127.0.0.1 或内网，禁止 3306 暴露公网；云服务器安全组只放行 80/443。'); ?></div>
            <div>3. <?php echo t('程序全程使用 PDO 预处理，禁止拼接 SQL；新增功能请沿用 DB::run/all/one 方法。'); ?></div>
            <div>4. <?php echo t('定期备份（mysqldump + 异地存储），并开启 binlog 便于恢复。'); ?></div>
            <div>5. <?php echo t('建议随机密码示例：'); ?><code><?php echo e(Security::rand(20)); ?></code></div>
          </div>
        </div>

      <?php elseif ($tab === 'comment'): ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('评论审核策略'); ?></h2></div>
          <?php sf_select('comment_moderation', t('审核模式'), array('guest' => '游客首条需审核，登录用户直接通过（推荐）', 'all' => '所有评论都需审核', 'none' => '全部直接通过'), t('审核中的评论仅管理员可见')); ?>
          <?php sf_text('comment_interval', t('评论间隔（秒）'), t('同一 IP 两次评论的最小间隔，防止刷屏'), 'number'); ?>
          <?php sf_text('comment_placeholder', t('评论框提示文字'), t('默认「说点什么…」，可以改成「欢迎交流，请保持友善」等你自己的话；不要写「继续浏览即同意」这类默认授权的表述')); ?>
          <?php sf_area('comment_keywords_blacklist', t('敏感词 / 垃圾词库'), t('每行一个词，命中后自动标记为垃圾评论，不进审核队列'), 5); ?>
          <div class="hint"><?php echo t('系统内置防护：JS 令牌校验、蜜罐字段、链接数量检测、IP 频率限制、HTML 标签白名单过滤。'); ?></div>
        </div>

      <?php elseif ($tab === 'oauth'): ?>
        <?php
        $oauthPick = 'qq';
        foreach (array('qq', 'wechat', 'weibo', 'gitee', 'github') as $__p) {
            if (OAuth::enabled($__p)) { $oauthPick = $__p; break; }
        }
        ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('要配置哪个登录平台'); ?></h2></div>
          <div class="field">
            <select class="prov-select" data-group="oauth">
              <option value="all" <?php echo $oauthPick === 'all' ? 'selected' : ''; ?>><?php echo t('显示全部平台（排查时用）'); ?></option>
              <option value="qq" <?php echo $oauthPick === 'qq' ? 'selected' : ''; ?>>QQ</option>
              <option value="wechat" <?php echo $oauthPick === 'wechat' ? 'selected' : ''; ?>><?php echo t('微信'); ?></option>
              <option value="weibo" <?php echo $oauthPick === 'weibo' ? 'selected' : ''; ?>><?php echo t('微博'); ?></option>
              <option value="gitee" <?php echo $oauthPick === 'gitee' ? 'selected' : ''; ?>>Gitee</option>
              <option value="github" <?php echo $oauthPick === 'github' ? 'selected' : ''; ?>>GitHub</option>
            </select>
            <div class="hint"><?php echo t('这里只控制后台显示哪一组，前台出现哪些登录按钮由各平台的「启用」开关决定；没填参数的平台不会显示。'); ?></div>
          </div>
        </div>
        <div class="card prov-panel" data-group="oauth" data-prov="qq" style="box-shadow:none">
          <div class="card-head"><h2>QQ 登录</h2><span class="pill <?php echo OAuth::enabled('qq') ? 'green' : ''; ?>"><?php echo OAuth::enabled('qq') ? t('已启用') : t('未启用'); ?></span></div>
          <?php sf_check('oauth_qq_enable', t('启用 QQ 登录')); ?>
          <div class="form-row">
            <?php sf_text('oauth_qq_appid', 'APP ID'); ?>
            <?php sf_text('oauth_qq_appkey', 'APP Key', '', 'password'); ?>
          </div>
          <div class="hint"><?php echo t('回调地址（必须一字不差填入 QQ 互联后台）：'); ?><br><code><?php echo e(OAuth::callbackUrl('qq')); ?></code></div>
        </div>
        <div class="card prov-panel" data-group="oauth" data-prov="wechat" style="box-shadow:none">
          <div class="card-head"><h2>微信登录</h2><span class="pill <?php echo OAuth::enabled('wechat') ? 'green' : ''; ?>"><?php echo OAuth::enabled('wechat') ? t('已启用') : t('未启用'); ?></span></div>
          <?php sf_check('oauth_wechat_enable', t('启用微信扫码登录')); ?>
          <div class="form-row">
            <?php sf_text('oauth_wechat_appid', 'AppID'); ?>
            <?php sf_text('oauth_wechat_appsecret', 'AppSecret', '', 'password'); ?>
          </div>
          <div class="hint"><?php echo t('授权回调域（微信开放平台只填域名，不带协议与路径）：'); ?><br><code><?php echo e(parse_url(site_url('/'), PHP_URL_HOST)); ?></code></div>
        </div>
        <div class="card prov-panel" data-group="oauth" data-prov="weibo" style="box-shadow:none">
          <div class="card-head"><h2>微博登录</h2><span class="pill <?php echo OAuth::enabled('weibo') ? 'green' : ''; ?>"><?php echo OAuth::enabled('weibo') ? t('已启用') : t('未启用'); ?></span></div>
          <?php sf_check('oauth_weibo_enable', t('启用微博登录')); ?>
          <div class="form-row">
            <?php sf_text('oauth_weibo_appkey', 'App Key'); ?>
            <?php sf_text('oauth_weibo_appsecret', 'App Secret', '', 'password'); ?>
          </div>
          <div class="hint"><?php echo t('授权回调页：'); ?><br><code><?php echo e(OAuth::callbackUrl('weibo')); ?></code></div>
        </div>
        <div class="card prov-panel" data-group="oauth" data-prov="gitee" style="box-shadow:none">
          <div class="card-head"><h2>Gitee（码云）</h2></div>
          <?php sf_check('oauth_gitee_enable', t('启用 Gitee 登录')); ?>
          <div class="form-row">
            <?php sf_text('oauth_gitee_appid', 'Client ID'); ?>
            <?php sf_text('oauth_gitee_appsecret', 'Client Secret', '', 'password'); ?>
          </div>
          <div class="hint">
            <?php echo t('申请地址：'); ?><a href="https://gitee.com/oauth/applications" target="_blank" rel="noopener">gitee.com/oauth/applications</a><br>
            <?php echo t('回调地址填：'); ?><code><?php echo e(OAuth::callbackUrl('gitee')); ?></code><br>
            <?php echo t('权限勾选 user_info（只读用户信息）；Client ID/Secret 分别对应上面两个输入框。'); ?>
          </div>
        </div>
        <div class="card prov-panel" data-group="oauth" data-prov="github" style="box-shadow:none">
          <div class="card-head"><h2>GitHub</h2><span class="pill <?php echo OAuth::enabled('github') ? 'green' : ''; ?>"><?php echo OAuth::enabled('github') ? t('已启用') : t('未启用'); ?></span></div>
          <?php sf_check('oauth_github_enable', t('启用 GitHub 登录')); ?>
          <div class="form-row">
            <?php sf_text('oauth_github_appid', 'Client ID'); ?>
            <?php sf_text('oauth_github_appsecret', 'Client Secret', '', 'password'); ?>
          </div>
          <div class="hint">
            <?php echo t('申请地址：'); ?><a href="https://github.com/settings/developers" target="_blank" rel="noopener">github.com/settings/developers</a>
            → New OAuth App<br>
            <?php echo t('Homepage URL 填：'); ?><code><?php echo e(site_url('/')); ?></code><br>
            <?php echo t('Authorization callback URL 填：'); ?><code><?php echo e(OAuth::callbackUrl('github')); ?></code><br>
            <?php echo t('创建后把 Client ID 和 Client secrets（点 Generate a new client secret）复制到上面两栏。'); ?>
          </div>
        </div>
        <div class="card prov-panel" data-group="oauth" data-prov="common" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('通用'); ?></h2></div>
          <?php sf_check('oauth_auto_register', t('第三方首次登录自动注册账号'), t('关闭后需用户先登录本站再绑定第三方账号')); ?>
          <div class="hint"><?php echo t('详细申请步骤与每个字段的填写方法见项目文档 docs/oauth-setup.md。'); ?></div>
        </div>

      <?php elseif ($tab === 'mail'): ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('SMTP / 主机发信'); ?></h2><span class="pill <?php echo Mailer::ready() ? 'green' : 'orange'; ?>"><?php echo e(Mailer::channelLabel()); ?></span></div>
          <?php sf_check('mail_enable', t('启用 SMTP 发信'), t('开启后优先走 SMTP；关闭后普通通知不再走 SMTP，但后台入口 / 站点地址变更的安全提醒仍会尝试主机 mail()')); ?>
          <?php sf_check('mail_fallback', t('没有 SMTP 时用主机 mail() 兜底'), t('适合虚拟主机 / 宝塔：主机开放 sendmail 时，不填 SMTP 也能发注册验证码、评论通知。关掉后普通通知不再走主机 mail()，但安全提醒仍会强制尝试。')); ?>
          <div class="form-row">
            <?php sf_text('smtp_host', t('SMTP 服务器'), '', 'text', 'smtp.qq.com'); ?>
            <?php sf_text('smtp_port', t('端口'), '', 'number', '465'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('smtp_user', t('账号'), '', 'text', 'you@qq.com'); ?>
            <?php sf_text('smtp_pass', t('授权码 / 密码'), t('QQ 邮箱需使用「授权码」而非登录密码'), 'password'); ?>
          </div>
          <div class="form-row">
            <?php sf_select('smtp_secure', t('加密方式'), array('ssl' => 'SSL（465）', 'tls' => 'STARTTLS（587）', 'none' => '不加密')); ?>
            <?php sf_text('mail_from', t('发件人邮箱'), '', 'email'); ?>
          </div>
          <?php sf_check('notify_comment', t('新评论邮件提醒管理员'), t('需服务器允许外发 25/465/587 端口，或开放主机 mail()')); ?>
          <div class="hint"><?php echo t('程序内置纯 socket 实现的 SMTP 客户端，填好即可直接发信，无需装任何扩展。SMTP 连不上时会自动尝试主机 mail()；两条通道都不可用才提示失败，不会 500。'); ?></div>
          <div style="margin-top:14px;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
            <div class="field" style="flex:1;min-width:220px;margin:0">
              <label class="f"><?php echo t('收件邮箱（测试用）'); ?></label>
              <input type="email" name="test_to" placeholder="<?php echo t('留空则发到当前管理员邮箱'); ?>">
            </div>
            <button class="btn" name="act" value="mailtest" type="submit"><?php echo t('发送测试邮件（SMTP / 主机 mail()）'); ?></button>
          </div>
          <div class="hint" style="margin-top:10px;line-height:1.9">
            <strong><?php echo t('各邮箱怎么填：'); ?></strong><br>
            QQ 邮箱：服务器 <code>smtp.qq.com</code>、端口 <code>465</code>、加密 <code>ssl</code>，密码填「授权码」（QQ 邮箱设置 → 账号 → 开启 SMTP 服务后生成），<strong>不是 QQ 密码</strong>。<br>
            163 邮箱：<code>smtp.163.com</code>、<code>465</code>、<code>ssl</code>，同样用授权码。<br>
            Gmail：<code>smtp.gmail.com</code>、<code>587</code>、加密 <code>tls</code>，密码填应用专用密码。<br>
            企业邮 / 阿里云：<code>smtp.mxhichina.com</code>、<code>465</code>、<code>ssl</code>。<br>
            发件邮箱必须与 SMTP 账号一致，否则会被拒。
          </div>
        </div>
<?php elseif ($tab === 'rewrite'): ?>
        <?php
        // 手动点「重新检测」时强制刷新探测结果
        if (get_val('check') === '1') {
            Cache::forget('rewrite_state');
        }
        $rw = rewrite_status(get_val('check') === '1');
        $nginxRules = rewrite_rules('nginx');
        $apacheRules = rewrite_rules('apache');
        $subDir = trim((string)parse_url(site_url('/'), PHP_URL_PATH), '/');
        ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head">
            <h2><?php echo t('伪静态开关与状态'); ?></h2>
            <span class="pill <?php echo $rw['ok'] ? 'green' : 'orange'; ?>"><?php echo $rw['ok'] ? t('已生效') : t('未生效'); ?></span>
          </div>
          <?php sf_check('url_rewrite', t('开启伪静态（推荐）'), t('开启后文章地址形如 /post/hello；关闭后自动变成 /index.php/post/hello，功能不受影响，但地址较长、不利于 SEO')); ?>
          <div class="hint" style="margin-top:6px">
            <strong><?php echo t('当前状态：'); ?></strong><?php echo e($rw['msg']); ?> ·
            <a href="<?php echo e(admin_url('p=settings&tab=rewrite&check=1')); ?>"><?php echo t('重新检测'); ?></a> ·
            <a href="<?php echo e(site_url('/sitemap.xml')); ?>" target="_blank"><?php echo t('打开 sitemap.xml 自测'); ?></a>
          </div>
          <?php if ($subDir !== ''): ?>
            <div class="notice warn" style="margin-top:12px"><?php echo t('检测到站点部署在子目录 /%s，下方规则已自动带上该前缀，请勿手动删除。', array(e($subDir))); ?></div>
          <?php endif; ?>
          <div class="hint" style="margin-top:10px;line-height:1.9">
            <?php echo t('关闭开关只是让链接带上 index.php，并不会修改数据库，可随时再打开。若开启后前台出现 404，说明服务器还没配置下面的规则。'); ?>
          </div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('固定链接结构（文章地址）'); ?></h2>
            <span class="pill green"><?php echo t('当前：'); ?><?php echo e(post_permalink_path(array('id' => 42, 'slug' => 'hello-world', 'type' => 'post', 'published_at' => date('Y-m-d H:i:s')))); ?></span>
          </div>
          <?php sf_select('permalink_structure', t('文章链接结构'), array(
              'postname' => '文章名：/post/hello-world（推荐，SEO 友好）',
              'numeric' => '纯数字 ID：/post/42（最短，改标题不变链接）',
              'id_slug' => 'ID + 文章名：/post/42-hello-world（兼顾稳定与可读）',
              'date' => '日期 + 文章名：/post/2026/12/hello-world（老博客风格）',
          ), t('对应 WordPress 的「固定链接」设置。切换后前台链接立即变化，老地址会自动 301 跳转到新地址，不会掉收录。')); ?>
          <?php sf_select('permalink_suffix', t('链接后缀'), array(
              '' => '无后缀：/post/hello-world（默认）',
              '.html' => '.html：/post/hello-world.html（伪静态更像静态页）',
              '.htm' => '.htm：/post/hello-world.htm',
          ), t('页面、产品页也会一起使用该后缀；标签、归档地址不受影响。')); ?>
          <div class="hint" style="line-height:1.9;margin-top:6px">
            <strong><?php echo t('实时预览：'); ?></strong><code id="permPreview"><?php echo e(post_permalink_path(array('id' => 42, 'slug' => 'hello-world', 'type' => 'post', 'published_at' => date('Y-m-d H:i:s')))); ?></code>
            <br><?php echo t('下方 Nginx / Apache 规则是「全部交给 index.php」的通用写法，切换结构或后缀都不需要改服务器配置。'); ?>
            <br><?php echo t('文章、页面、产品、sitemap、RSS 会同步使用新地址；已收录的旧地址收到访问时自动 301 到新地址。'); ?>
          </div>
          <script>
          (function () {
            var sel = document.querySelector('[name=permalink_structure]');
            var suf = document.querySelector('[name=permalink_suffix]');
            var out = document.getElementById('permPreview');
            if (!sel || !suf || !out) return;
            function calc() {
              var d = new Date();
              var ym = d.getFullYear() + '/' + ('0' + (d.getMonth() + 1)).slice(-2);
              var p;
              if (sel.value === 'numeric') p = '/post/42';
              else if (sel.value === 'id_slug') p = '/post/42-hello-world';
              else if (sel.value === 'date') p = '/post/' + ym + '/hello-world';
              else p = '/post/hello-world';
              out.textContent = p + (suf.value || '');
            }
            sel.addEventListener('change', calc);
            suf.addEventListener('change', calc);
            calc();
          })();
          </script>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2>Nginx <?php echo t('伪静态规则'); ?></h2><button type="button" class="btn small" data-copy="rwNginx"><?php echo t('复制'); ?></button></div>
          <textarea id="rwNginx" readonly style="width:100%;min-height:190px;font:12.5px/1.7 Menlo,Consolas,monospace;background:#0f172a;color:#d6e2f0;border-radius:9px;padding:12px;border:0"><?php echo e($nginxRules); ?></textarea>
          <div class="hint" style="margin-top:8px;line-height:1.9">
            <?php echo t('粘贴位置：站点配置文件 server { } 内（宝塔面板 → 网站 → 设置 → 伪静态，直接粘贴即可）。改完执行 nginx -t 再 reload。'); ?>
          </div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2>Apache <?php echo t('伪静态规则'); ?></h2><button type="button" class="btn small" data-copy="rwApache"><?php echo t('复制'); ?></button></div>
          <textarea id="rwApache" readonly style="width:100%;min-height:150px;font:12.5px/1.7 Menlo,Consolas,monospace;background:#0f172a;color:#d6e2f0;border-radius:9px;padding:12px;border:0"><?php echo e($apacheRules); ?></textarea>
          <div class="hint" style="margin-top:8px;line-height:1.9">
            <?php echo t('前提：已启用 mod_rewrite，且站点配置里 AllowOverride All。程序自带 .htaccess，通常无需再改；若被主机面板覆盖，把上面内容贴回站点根目录 .htaccess。'); ?>
          </div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('常见问题排查'); ?></h2></div>
          <div class="hint" style="line-height:2">
            <div>1. <strong>首页正常、文章页 404</strong>：规则没生效或粘贴位置不对（Nginx 必须在 server 块内，不能贴到 http 块外）。</div>
            <div>2. <strong>后台能进、前台 404</strong>：宝塔「伪静态」被其他框架规则覆盖，清空后只贴本页 Nginx 规则。</div>
            <div>3. <strong>图片/样式 404</strong>：站点地址里带了多余子路径，检查「① 站点信息」里的站点地址是否与实际访问地址一致。</div>
            <div>4. <strong>改完仍是旧地址</strong>：清一次后台缓存（⑤ 缓存与 Redis → 立即清理缓存），并强制刷新浏览器。</div>
            <div>5. <strong>用了 CDN</strong>：CDN 回源地址要指向源站域名，且不要开启「缓存 HTML」以外的路径改写。</div>
          </div>
        </div>

      <?php elseif ($tab === 'features'): ?>
        <div class="notice" style="margin-bottom:14px">
          <?php echo t('这里的开关直接影响访客体验，改完记得点右侧「保存设置」。不确定就先保持默认，全部可随时关闭。'); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('阅读体验'); ?></h2><span class="hint"><?php echo t('作用范围：文章详情页'); ?></span></div>
          <?php sf_check('toc_enable', t('自动生成文章目录'), t('正文里有两个以上小标题（H2/H3）时，自动生成可点击目录，滚动时高亮当前章节；手机上可折叠')); ?>
          <?php sf_check('progress_enable', t('顶部阅读进度条'), t('页面最上方一条细进度条，显示当前阅读到文章的百分比')); ?>
          <?php sf_check('lightbox_enable', t('图片点击放大（灯箱）'), t('访客点击正文图片可全屏查看，按 ESC 或点空白处关闭')); ?>
          <?php sf_check('code_copy_enable', t('代码块一键复制'), t('鼠标移到代码块上出现「复制」按钮，方便读者取用命令与代码')); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('互动与推荐'); ?></h2></div>
          <?php sf_check('likes_enable', t('点赞按钮'), t('访客可对文章点赞，同一浏览器 24 小时内只计一次')); ?>
          <?php sf_check('share_enable', t('分享按钮'), t('总开关。具体显示哪些平台在下方「文章分享按钮」里勾选')); ?>
          <?php sf_check('related_enable', t('文末相关推荐'), t('按标签自动推荐 4 篇相关文章，提升站内停留时长')); ?>
          <?php sf_check('pwa_bar', t('底部「安装到桌面」提示条'), t('支持安装的浏览器首次访问时提示安装，访客关闭后不再弹出')); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('文章分享按钮'); ?><span class="hint"><?php echo t('勾选后按顺序显示在文章底部'); ?></span></div>
          <?php sf_checks('share_platforms', t('分享平台'), share_platform_options(), t('微博 / QQ / QQ空间 / 豆瓣为跳转分享；微信和复制链接会复制当前文章地址，微信需粘贴到聊天里发送。全部取消则不显示分享按钮（总开关仍然保留）。')); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('侧栏模块'); ?><span class="hint"><?php echo t('文章页 / 首页右侧栏'); ?></span></div>
          <?php sf_checks('sidebar_widgets', t('显示的侧栏模块'), sidebar_widget_options(), t('按固定顺序输出。全部取消后整个侧栏不输出，正文会自动占满宽度；站点介绍和热门文章会查询数据库，不需要时可关掉。')); ?>
          <?php sf_text('sidebar_custom_title', t('自定义模块标题'), t('只有勾选「自定义 HTML」时才显示，例如「腾讯博客」'), 'text', '自定义模块'); ?>
          <?php sf_area('sidebar_custom_html', t('自定义侧栏 HTML'), t('可粘贴腾讯博客、统计、徽章等第三方代码；只允许管理员在这里保存，前台原样输出。留空则不显示该模块。'), 5); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('独立页面'); ?></h2><span class="hint"><?php echo t('关闭后前台入口与页面同时隐藏'); ?></span></div>
          <?php sf_check('archives_enable', t('文章归档页 /archives'), t('按年份、月份整理全部文章，方便老读者翻旧文，也有利于搜索引擎抓取')); ?>
          <?php sf_check('tags_enable', t('标签云页 /tags'), t('展示全部标签与文章数量，点击进入标签列表')); ?>
          <?php sf_check('links_enable', t('友情链接页 /links'), t('展示后台「友链管理」中的站点，可用于交换友链')); ?>
          <?php sf_check('links_sidebar_enable', t('侧栏显示友情链接'), t('关闭后文章页 / 首页侧栏不再出现友链模块，/links 页面仍可单独控制；页脚友链在「① 站点与外观」里单独开关')); ?>
          <div class="hint"><?php echo t('这里的归档 / 标签 / 友链是页面总开关；导航栏是否显示对应入口，请到'); ?> <a href="<?php echo e(admin_url('p=nav')); ?>"><?php echo t('导航菜单'); ?></a> <?php echo t('里逐项设置。页脚友链不再自动占用导航。'); ?></div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('搜索防刷'); ?></h2><span class="hint"><?php echo t('按访客 IP 统计，超限只暂停搜索，不影响阅读'); ?></span></div>
          <div class="form-row">
            <?php sf_text('search_rate_max', t('窗口内最多搜索次数'), t('默认 10 次；可填 5 次更严格。达到上限后显示「搜索太频繁」提示，不会消耗数据库查询'), 'number', '10'); ?>
            <?php sf_text('search_rate_window', t('统计窗口（秒）'), t('默认 60 秒；可填 60 表示 1 分钟。允许 10-3600 秒'), 'number', '60'); ?>
          </div>
          <div class="hint"><?php echo t('例：窗口 60 秒 + 最多 10 次 = 1 分钟内最多搜 10 次。超过后访客会看到还剩多少秒的友好提示，不会出现 500 或空白页。'); ?></div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('全站公告条'); ?></h2><span class="hint"><?php echo t('显示在页面最顶部，高度约 36px'); ?></span></div>
          <?php sf_check('notice_enable', t('启用公告条'), t('适合发布停机维护、活动通知、重要公告')); ?>
          <?php sf_area('notice_text', t('公告内容'), t('一句话说清，建议 40 字以内；过长在手机上会换行'), 2); ?>
          <?php sf_text('notice_link', t('公告跳转链接（可选）'), t('填写后整条公告可点击，例如 https://blog.example.com/notice；留空则只显示文字'), 'url'); ?>
          <div class="form-row">
            <?php sf_text('notice_start', t('开始日期（可选）'), t('格式 2026-01-01，留空表示立即生效'), 'date'); ?>
            <?php sf_text('notice_end', t('结束日期（可选）'), t('格式 2026-01-07，到期自动隐藏'), 'date'); ?>
          </div>
          <div class="hint"><?php echo t('访客点击右侧「×」关闭后，本机当天不再显示同一条公告（更换文案会重新出现）。'); ?></div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('Redis 页脚状态'); ?><span class="hint"><?php echo t('只给管理员看，访客看不到'); ?></span></div>
          <?php sf_check('redis_footer_enable', t('显示 Redis 状态'), t('页脚显示是否启用、建立连接耗时、本次缓存命中次数；不再显示无意义的生成耗时/链路/HTTP 协议')); ?>
          <?php sf_check('redis_footer_admin_only', t('仅登录管理员可见'), t('建议保持开启；关闭后所有访客都能看到这一行')); ?>
          <div class="hint"><?php echo t('提速说明：Redis 命中时直接读内存，省去重复 SQL；实际快多少取决于页面查询量，不虚构固定百分比。'); ?></div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('个人中心与用户投稿'); ?></h2><span class="hint"><?php echo t('控制注册用户在前台能做什么'); ?></span></div>
          <?php sf_check('user_write_enable', t('允许注册用户在前台写文章'), t('关闭后只有管理员能在后台发布，个人中心不再显示「写文章」')); ?>
          <?php sf_check('user_write_audit', t('用户投稿需要审核'), t('开启：用户点发布后进入待审队列（后台文章状态为待审核），审核通过才在前台可见')); ?>
          <?php sf_check('user_upload_enable', t('允许注册用户上传附件'), t('关闭后前台投稿编辑器与头像上传都不可用，仅管理员可上传')); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('好友、私信与拉黑'); ?><span class="hint"><?php echo t('用户之间最基本的社交机制'); ?></span></div>
          <?php sf_check('friend_enable', t('启用好友系统'), t('用户主页可加好友、通过申请、删除好友；关闭后不显示全部好友入口')); ?>
          <?php sf_check('message_enable', t('启用私信 / 留言'), t('好友之间可无限私信；非好友默认只能留 2-3 条，达到上限后提示先加好友')); ?>
          <div class="form-row">
            <?php sf_text('guest_message_limit', t('非好友可留言条数'), t('按「发送者 → 接收者」计算，默认 3 条；填 0 表示非好友完全不能发'), 'number', '3'); ?>
            <?php sf_text('message_max_length', t('单条私信最大字数'), t('默认 1000 字，防止超长内容拖慢页面'), 'number', '1000'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('message_rate_max', t('发信频率上限（条）'), t('同一用户在时间窗口内最多发几条，默认 20'), 'number', '20'); ?>
            <?php sf_text('message_rate_window', t('频率窗口（秒）'), t('默认 60 秒；和上一项组合成防刷规则'), 'number', '60'); ?>
          </div>
          <div class="hint"><?php echo t('拉黑是双向静默：被拉黑的人不能给你发私信、加好友或留言；对方不会收到“被拉黑”的提示。'); ?></div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('弱网检测与省流模式'); ?></h2><span class="hint"><?php echo t('弱网下自动给出极速副本，访客自己选'); ?></span></div>
          <?php sf_check('lite_enable', t('启用省流模式（极速副本）'), t('开启后：前台左下角出现「省流模式」开关。访客打开后，页面停止加载列表封面、详情页头图、产品图集、Gravatar 等站外头像和非必要动画；正文图片、代码块、评论、登录与支付保持不变。手机浏览器开启「省流量」时也会自动生效。')); ?>
          <div class="notice" style="margin:0 0 14px;line-height:1.8">
            <b><?php echo t('省流模式实际效果（写清楚，避免访客误会）'); ?></b><br>
            <?php echo t('会停掉：列表卡片封面、文章/产品详情头图、产品图集、站外头像、过渡动画。'); ?><br>
            <?php echo t('不会动：正文里的图片、代码块、评论、私信、登录、下单与支付。'); ?><br>
            <?php echo t('前端「省流说明」按钮会向访客解释这些差异；关闭开关后，前台入口和说明一起消失。'); ?>
          </div>
          <?php sf_check('lite_prompt_enable', t('显示弱网提示（默认关闭）'), t('开启后才会检测 2G / 高延迟（首字节超过 1.2 秒）并弹提示。默认关闭，避免网速正常时因一次抖动误弹；访客仍可手动点左下角「省流模式」。')); ?>
          <?php sf_check('lite_auto', t('弱网时自动进入省流模式'), t('仅在上面的弱网提示开启时生效；勾选后不再询问，检测到弱网直接切到极速副本。建议保持关闭，把选择权交给访客。')); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('在线客服'); ?></h2></div>
          <div class="notice" style="margin:0 0 8px">
            <?php echo t('客服的开关、名称、主题色、快捷问题、图片与留言邮箱，已独立到「客服设置」页面，避免和其它开关混在一起。'); ?>
            <a href="<?php echo e(admin_url('p=chat-settings')); ?>"><?php echo t('打开客服设置'); ?> →</a>
          </div>
          <?php sf_check('chat_enable', t('开启右下角在线客服'), t('这是总开关；关掉后前台不出现气泡，后台仍可查看历史会话')); ?>
        </div>
      <?php elseif ($tab === 'push'): ?>
        <?php
        $pushReady = Pusher::platforms();
        $pushToday = Pusher::todayCount();
        $pushLogs = Pusher::logs(15);
        ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('推送总开关与策略'); ?></h2><span class="pill <?php echo $pushReady ? 'green' : ''; ?>"><?php echo $pushReady ? t('%d 个平台已配置', array(count($pushReady))) : t('未配置'); ?></span></div>
          <?php sf_check('push_enable', t('启用收录推送'), t('开启后，文章发布/更新（或首次被访问）时自动向已配置的平台提交 URL，让搜索引擎更快收录')); ?>
          <div class="form-row">
            <?php sf_check('push_on_publish', t('发布 / 更新文章时推送'), t('在后台保存文章的瞬间推送，最及时')); ?>
            <?php sf_check('push_on_view', t('文章被访问时推送'), t('作为兜底：访客首次打开文章时补推一次，不阻塞页面（先返回 HTML 再推送）')); ?>
          </div>
          <?php sf_text('push_daily_limit', t('每日推送上限（条）'), t('统计所有平台合计条数，默认 200；百度普通收录每日配额通常为 10-100 条，按你的权限调整'), 'number', '200'); ?>
          <div class="hint" style="margin-top:8px">
            <?php echo t('去重规则：同一 URL 在同一平台只推一次；文章内容更新（修改时间变化）后才允许重推。今日已推送：'); ?><strong><?php echo $pushToday; ?></strong> <?php echo t('条'); ?>
          </div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2>百度普通收录 API</h2><span class="pill <?php echo trim(opt('push_baidu_token')) !== '' ? 'green' : ''; ?>"><?php echo trim(opt('push_baidu_token')) !== '' ? t('已填写') : t('未填写'); ?></span></div>
          <div class="form-row">
            <?php sf_text('push_baidu_site', t('站点域名'), t('必须与百度搜索资源平台里验证过的站点完全一致，例如 https://blog.example.com（带协议，不带末尾斜杠）'), 'text', 'https://blog.example.com'); ?>
            <?php sf_text('push_baidu_token', t('准入 token'), t('在百度搜索资源平台 → 普通收录 → API 提交 页面复制，形如 abcDEF123456'), 'password'); ?>
          </div>
          <div class="hint" style="line-height:1.9">
            <strong><?php echo t('申请步骤：'); ?></strong>
            1. 打开 <a href="https://ziyuan.baidu.com/site/" target="_blank" rel="noopener">ziyuan.baidu.com</a> 登录 → 「用户中心 → 站点管理 → 添加网站」，填你的域名并完成验证（推荐 CNAME 或 HTML 文件验证）；
            2. 站点验证通过后进「普通收录」→「API 提交」，页面会给出 `site` 与 `token` 两个值，分别填到上面两栏；
            3. 回到本页点「保存设置」，再点下方「测试推送」看返回结果（成功会显示今日剩余配额）。
          </div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2>IndexNow（必应 / Yandex / Seznam / Naver 通用）</h2><span class="pill <?php echo trim(opt('push_indexnow_key')) !== '' ? 'green' : ''; ?>"><?php echo trim(opt('push_indexnow_key')) !== '' ? t('已填写') : t('未填写'); ?></span></div>
          <?php sf_text('push_indexnow_key', t('IndexNow Key'), t('8-128 位，字母数字或短横线。任意自定字符串即可，例如 chenxiong2026key；本程序用 key 参数方式提交，无需在服务器放验证文件'), 'text', 'chenxiong2026key'); ?>
          <div class="hint" style="line-height:1.9">
            <strong><?php echo t('怎么拿 Key：'); ?></strong>
            1. 微软官方入口 <a href="https://www.bing.com/indexnow/getstarted" target="_blank" rel="noopener">bing.com/indexnow/getstarted</a>，或用生成器 <a href="https://www.bing.com/indexnow/getstarted#implementation" target="_blank" rel="noopener">Generate API key</a>；
            2. 必应站长后台 <a href="https://www.bing.com/webmasters" target="_blank" rel="noopener">bing.com/webmasters</a> 添加并验证站点（也可从 Google Search Console 一键导入）；
            3. 把 Key 填到上面，保存后点「测试推送」。一次提交会同时通知必应、Yandex、Seznam、Naver，不需要重复配置。
          </div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2>Google Indexing API</h2><span class="pill <?php echo trim(opt('push_google_json')) !== '' ? 'green' : ''; ?>"><?php echo trim(opt('push_google_json')) !== '' ? t('已填写') : t('未填写'); ?></span></div>
          <?php sf_area('push_google_json', t('服务账号 JSON'), t('把服务账号密钥文件的完整内容（{ ... }）粘贴到这里，不要换行截断'), 5); ?>
          <div class="hint" style="line-height:1.9">
            <strong><?php echo t('申请步骤：'); ?></strong>
            1. 打开 <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud Console</a> 新建项目；
            2. 「API 和服务 → 库」搜索 <em>Indexing API</em> 并启用；
            3. 「IAM 和管理 → 服务账号 → 创建服务账号」，角色任意（不需要权限），创建后在「密钥 → 添加密钥 → JSON」下载；
            4. 打开 <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Search Console</a> → 设置 → 用户和权限 → 添加用户，把服务账号邮箱（JSON 里的 client_email）加为「所有者」；
            5. 把 JSON 全文粘贴到上面保存。
          </div>
          <div class="notice warn" style="margin-top:10px">
            <?php echo t('官方限制：Google Indexing API 目前只对招聘（JobPosting）与直播（BroadcastEvent）类页面开放，普通文章提交会返回 403，属于平台策略，不是配置错误。普通博客建议依赖 sitemap.xml + Search Console 自动抓取，本项可留空不填。'); ?>
          </div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('测试与批量推送'); ?></h2></div>
          <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <button class="btn primary" name="act" value="pushtest" type="submit"><?php echo t('测试推送（提交首页）'); ?></button>
            <button class="btn" name="act" value="pushall" type="submit" data-confirm="<?php echo t('将推送最近 50 篇已发布文章，已推过的会自动跳过，确定继续？'); ?>"><?php echo t('批量推送最近 50 篇'); ?></button>
            <span class="hint" style="margin:0"><?php echo t('建议先保存上方配置，再测试；批量推送后可在下表查看每个平台的结果。'); ?></span>
          </div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('最近推送记录'); ?></h2><span class="hint"><?php echo t('只保留最近 15 条，失败可重试'); ?></span></div>
          <div class="table-wrap">
            <table class="data">
              <thead><tr><th style="width:120px"><?php echo t('时间'); ?></th><th style="width:90px"><?php echo t('平台'); ?></th><th><?php echo t('URL'); ?></th><th style="width:70px"><?php echo t('结果'); ?></th><th><?php echo t('返回信息'); ?></th></tr></thead>
              <tbody>
              <?php if (!$pushLogs): ?>
                <tr><td colspan="5" class="empty"><?php echo t('还没有推送记录'); ?></td></tr>
              <?php endif; ?>
              <?php foreach ($pushLogs as $lg): ?>
                <tr>
                  <td class="muted"><?php echo date_fmt($lg['created_at'], 'm-d H:i'); ?></td>
                  <td><?php echo e(strtoupper($lg['platform'])); ?></td>
                  <td style="word-break:break-all"><a href="<?php echo e($lg['url']); ?>" target="_blank" rel="noopener"><?php echo e($lg['url']); ?></a></td>
                  <td><?php echo (int)$lg['status'] === 1 ? '<span class="pill green">成功</span>' : '<span class="pill orange">失败</span>'; ?></td>
                  <td class="muted"><?php echo e($lg['message']); ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>


      <?php elseif ($tab === 'storage'): ?>
        <?php $curDrv = Storage::driver(); ?>
        <div class="notice" style="margin-bottom:14px">
          <?php echo t('附件默认存本机。站点带宽小、图片多时，把附件放对象存储，前台直接走云存储或 CDN 域名，能省掉大半流量。填错了也不影响发布：上传失败会自动回退到本地保存。'); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('存储方式'); ?></h2><span class="pill <?php echo $curDrv === 'local' ? '' : 'green'; ?>"><?php echo e(Storage::label()); ?></span></div>
          <?php sf_select('storage_driver', t('附件存储位置'), array(
              'local' => t('本地服务器（默认，uploads 目录）'),
              's3' => t('S3 兼容（AWS / MinIO / Cloudflare R2 / 七牛 Kodo）'),
              'oss' => t('阿里云 OSS'),
              'cos' => t('腾讯云 COS'),
              'webdav' => t('WebDAV（坚果云 / Nextcloud / 自建）'),
          ), t('选好后填下方对应的一组参数，保存即生效；切回本地不会删除已上传的云端文件。'), 'prov-select', 'data-group="storage"'); ?>
          <?php sf_check('storage_keep_local', t('上传后保留本地副本'), t('开启：本机与云端各存一份（更安全，占双倍磁盘）；关闭：上传成功即删除本地文件（省空间，推荐）')); ?>
          <?php sf_text('storage_cdn', t('附件加速域名（可选）'), t('例如 https://img.example.com。填写后所有附件链接都换成这个域名，需在 CDN 把回源指向你的存储桶；留空则用存储商默认域名'), 'text', 'https://img.example.com'); ?>
          <div class="hint" style="line-height:1.9">
            <?php echo t('提示：域名必须先在 CDN 服务商添加并完成 CNAME 解析，且存储桶权限设为「公共读」，否则图片会 403。'); ?>
          </div>
        </div>

        <div class="card prov-panel" data-group="storage" data-prov="s3" style="box-shadow:none">
          <div class="card-head"><h2>S3 / MinIO / R2</h2></div>
          <div class="form-row">
            <?php sf_text('s3_endpoint', t('端点 Endpoint'), t('AWS 例：https://s3.us-east-1.amazonaws.com；Cloudflare R2 例：https://<账户ID>.r2.cloudflarestorage.com；MinIO 例：https://minio.your.com'), 'text', 'https://s3.us-east-1.amazonaws.com'); ?>
            <?php sf_text('s3_region', t('区域 Region'), t('AWS 填 us-east-1 等；R2 填 auto；MinIO 一般填 us-east-1'), 'text', 'us-east-1'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('s3_bucket', t('存储桶 Bucket'), t('提前在控制台创建，例如 moyu-uploads'), 'text', 'moyu-uploads'); ?>
            <?php sf_check('s3_path_style', t('使用 Path-Style 访问'), t('MinIO、部分自建网关必须开启；AWS / R2 一般关闭')); ?>
          </div>
          <div class="form-row">
            <?php sf_text('s3_key', t('Access Key'), t('在存储商控制台创建 API 密钥后复制'), 'text'); ?>
            <?php sf_text('s3_secret', t('Secret Key'), t('只显示一次，请妥善保存'), 'password'); ?>
          </div>
        </div>

        <div class="card prov-panel" data-group="storage" data-prov="oss" style="box-shadow:none">
          <div class="card-head"><h2>阿里云 OSS</h2></div>
          <div class="form-row">
            <?php sf_text('oss_endpoint', t('Endpoint'), t('OSS 控制台 → Bucket → 概览里的「访问域名」，例如 https://moyu.oss-cn-hangzhou.aliyuncs.com'), 'text', 'https://xxx.oss-cn-hangzhou.aliyuncs.com'); ?>
            <?php sf_text('oss_bucket', t('Bucket 名称'), t('例如 moyu-uploads'), 'text'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('oss_key', t('AccessKeyId'), t('建议用 RAM 子账号，只授权该 Bucket 的读写'), 'text'); ?>
            <?php sf_text('oss_secret', t('AccessKeySecret'), t('与 AccessKeyId 成对出现'), 'password'); ?>
          </div>
        </div>

        <div class="card prov-panel" data-group="storage" data-prov="cos" style="box-shadow:none">
          <div class="card-head"><h2>腾讯云 COS</h2></div>
          <div class="form-row">
            <?php sf_text('cos_bucket', t('存储桶名称'), t('只填桶名，不含 .cos.ap-xxx.myqcloud.com'), 'text', 'moyu-1250000000'); ?>
            <?php sf_text('cos_region', t('地域 Region'), t('例如 ap-guangzhou、ap-shanghai，在桶的概览页可看到'), 'text', 'ap-guangzhou'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('cos_key', t('SecretId'), t('访问管理 → API 密钥管理 里创建'), 'text'); ?>
            <?php sf_text('cos_secret', t('SecretKey'), t('与 SecretId 成对出现'), 'password'); ?>
          </div>
        </div>

        <div class="card prov-panel" data-group="storage" data-prov="webdav" style="box-shadow:none">
          <div class="card-head"><h2>WebDAV</h2></div>
          <?php sf_text('webdav_url', t('WebDAV 目录地址'), t('要精确到存放附件的目录，例如 https://dav.jianguoyun.com/dav/blog/uploads；程序会在其中按年月建子目录'), 'text'); ?>
          <div class="form-row">
            <?php sf_text('webdav_user', t('用户名'), '', 'text'); ?>
            <?php sf_text('webdav_pass', t('密码 / 应用密码'), t('坚果云必须使用「应用密码」，不能用登录密码'), 'password'); ?>
          </div>
          <div class="hint"><?php echo t('WebDAV 没有公开直链，适合做备份存储；若前台要直接显示图片，请同时填写上面的「附件加速域名」并自行做反向代理。'); ?></div>
        </div>

      <?php elseif ($tab === 'home'): ?>
        <div class="notice" style="margin-bottom:14px">
          <?php echo t('首页由若干区块拼成：勾选显示、用下方「区块顺序」调整上下位置。改完保存，前台立即变化，不需要动模板。'); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('区块开关'); ?></h2></div>
          <?php sf_check('home_hero_on', t('首屏焦点'), t('顶部大图 + 两篇推荐，视觉冲击最强，建议保留')); ?>
          <?php sf_check('home_latest_on', t('最新文章列表'), t('按发布时间倒序，带分页，首页主体')); ?>
          <?php sf_check('home_products_on', t('产品推荐'), t('取 4 个产品展示，适合有产品展示/销售的站点')); ?>
          <?php sf_check('home_tags_on', t('标签云'), t('展示最近 30 个标签，利于站内互链和收录')); ?>
          <?php sf_check('home_html_on', t('自定义 HTML 区块'), t('可放公告、活动、广告代码、备案信息等任意 HTML')); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('区块顺序'); ?></h2></div>
          <?php sf_text('home_order', t('顺序（英文逗号分隔）'), t('可选值：hero=首屏焦点、latest=最新文章、products=产品、tags=标签、html=自定义。例：hero,latest,products,tags,html；写错的值会被自动忽略'), 'text', 'hero,latest,products,tags,html'); ?>
          <?php sf_area('home_html_block', t('自定义 HTML 内容'), t('支持任意 HTML（含广告联盟代码、视频 iframe）。为安全起见不要粘贴来源不明的脚本'), 6); ?>
        </div>

      <?php elseif ($tab === 'login'): ?>
        <div class="card" style="box-shadow:none" id="captchaSettingsCard">
          <?php
          $__capSel = Captcha::selected('front');
          $__capActive = Captcha::provider('front');
          $__capCfg = Captcha::config('captcha_provider');
          ?>
          <div class="card-head"><h2><?php echo t('登录验证码'); ?></h2><span class="pill <?php echo $__capActive === 'tencent' ? 'green' : ''; ?>"><?php echo t('实际生效：'); ?><?php echo e(Captcha::label($__capActive)); ?></span></div>
          <?php sf_check('login_captcha', t('启用前台登录 / 注册 / 找回密码验证码'), t('总开关。关闭后前台不再要求验证码，容易被撞库，不建议关闭；后台登录不受这里影响，始终保留本地算术题兜底。')); ?>
          <?php sf_select('captcha_provider', t('验证码服务商'), array(
              'local' => t('本地验证码（零依赖，推荐日常使用）'),
              'tencent' => t('腾讯云验证码（人机验证更强，需腾讯云账号）'),
          ), t('本地验证码包含滑动、图形字符、算术题三种形式；腾讯云验证码需要下面 4 个凭据。凭据缺失或服务异常时，前台会自动回退本地，不会白屏。'), 'prov-select', 'data-group="cap"'); ?>
          <?php if ($__capCfg !== ''): ?>
            <div class="notice" style="margin:10px 0 0"><?php echo t('config/config.php 已强制指定 captcha_provider=%s，后台下拉框仅作记录；改配置文件后刷新即可生效。', array($__capCfg)); ?></div>
          <?php elseif ($__capSel === 'tencent' && $__capActive === 'local'): ?>
            <div class="notice" style="margin:10px 0 0"><?php echo t('已选择腾讯云，但凭据不完整，当前实际回退为本地验证码。填完下面 4 项并保存后才会切换。'); ?></div>
          <?php endif; ?>

          <div class="prov-panel" data-group="cap" data-prov="local">
            <?php sf_select('captcha_type', t('本地验证码形式'), array(
                'slider' => t('滑动解锁（默认，手机友好）'),
                'image' => t('图形字符（4 位字母数字，需 GD）'),
                'math' => t('算术题（零依赖，最省资源）'),
                'off' => t('关闭（不推荐，易被撞库）'),
            ), t('滑动 / 图形 / 算术都自带服务端校验与 10 分钟有效期；服务器缺 GD 时图形会自动退回算术题。')); ?>
            <div class="hint"><?php echo t('这里只影响本地验证码的外观。若服务商选择腾讯云，本段设置会保留但暂不生效。'); ?></div>
          </div>

          <div class="prov-panel" data-group="cap" data-prov="tencent">
            <div class="form-row">
              <?php sf_text('captcha_tc_appid', t('CaptchaAppId'), t('腾讯云控制台 → 验证码 → 验证管理 → 验证列表「密钥」列，纯数字'), 'text'); ?>
              <?php sf_text('captcha_tc_app_secret', t('AppSecretKey'), t('同一行的服务端校验密钥，只保存在服务器，不会输出到前端'), 'password'); ?>
            </div>
            <div class="form-row">
              <?php sf_text('captcha_tc_secret_id', t('CAM SecretId'), t('访问管理 CAM → API 密钥管理；建议用子账号并只授予验证码接口权限'), 'text'); ?>
              <?php sf_text('captcha_tc_secret_key', t('CAM SecretKey'), t('与 SecretId 成对；泄露后请立即在 CAM 禁用并重建'), 'password'); ?>
            </div>
            <details class="provider-guide" open>
              <summary><?php echo t('腾讯云验证码接入步骤（点开 / 收起）'); ?></summary>
              <ol>
                <li><?php echo t('登录腾讯云控制台，进入「验证码」→「验证管理」→「创建验证码」，客户端类型选 Web / H5，验证方式按需选择。'); ?></li>
                <li><?php echo t('在验证列表的「密钥」列复制 CaptchaAppId 与 AppSecretKey，填到上面两行。'); ?></li>
                <li><?php echo t('进入「访问管理 CAM」→「API 密钥管理」创建密钥，给对应子账号授予验证码接口权限，把 SecretId / SecretKey 填到下面两行。'); ?></li>
                <li><?php echo t('保存设置后，前台登录、注册、找回密码会自动加载腾讯云组件；用户完成验证后，服务端会调用 DescribeCaptchaResult 二次核验票据，前端无法伪造。'); ?></li>
                <li><?php echo t('腾讯云验证码通常有免费体验包，后续按控制台套餐计费；具体额度与价格以腾讯云控制台为准。'); ?></li>
              </ol>
              <p class="hint" style="margin:8px 0 0">
                <a href="https://cloud.tencent.com/document/product/1110/36841" target="_blank" rel="noopener"><?php echo t('Web 客户端接入文档'); ?> ↗</a> ·
                <a href="https://cloud.tencent.com/document/api/1110/36926" target="_blank" rel="noopener"><?php echo t('票据校验 API 文档'); ?> ↗</a> ·
                <a href="https://console.cloud.tencent.com/captcha" target="_blank" rel="noopener"><?php echo t('验证码控制台'); ?> ↗</a>
              </p>
            </details>
          </div>

          <div class="hint" style="line-height:1.9;margin-top:12px">
            <?php echo t('后台登录固定使用本地算术题，不加载腾讯云 / 极简验证脚本，所以任何第三方服务故障都不会把管理员锁在后台外。'); ?><br>
            <?php echo t('应急办法：把 config/config.php 增加一行 \'captcha_provider\' => \'local\'，或在数据库 options 表把 captcha_provider 改为 local；两者都不需要进后台。'); ?>
          </div>
        </div>

        <div class="card" style="box-shadow:none" id="captchaGalleryCard">
          <div class="card-head"><h2><?php echo t('滑动验证背景图库'); ?><span class="hint"><?php echo t('可一次传多张，每一张都能删'); ?></span></div>
          <?php $__bgs = captcha_bg_paths(); ?>
          <div class="captcha-gallery" id="captchaGallery">
            <?php foreach ($__bgs as $__bg): ?>
              <figure class="captcha-shot" data-path="<?php echo e($__bg); ?>">
                <img src="<?php echo e(upload_url($__bg)); ?>" alt="">
                <button type="button" class="captcha-del" data-captcha-del aria-label="<?php echo t('删除这张'); ?>" title="<?php echo t('删除这张'); ?>">×</button>
              </figure>
            <?php endforeach; ?>
            <div class="captcha-empty" id="captchaEmpty" <?php echo $__bgs ? 'hidden' : ''; ?>>
              <strong><?php echo t('还没有自定义背景'); ?></strong>
              <span><?php echo t('不上传也可以正常用，系统会用 5 张内置插画随机轮换。'); ?></span>
            </div>
          </div>
          <input type="hidden" name="captcha_bgs" id="captchaBgsValue" value="<?php echo e(json_encode($__bgs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
          <div class="captcha-add-row">
            <label class="btn small"><?php echo t('添加图片（可多选）'); ?>
              <input type="file" id="captchaBgsFile" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden>
            </label>
            <span class="hint" style="margin:0"><?php echo t('支持 JPG / PNG / GIF / WebP；非图片、超过大小或损坏的文件会被拒绝并提示，不会留在图库里。建议横图 640×160。'); ?></span>
          </div>
          <div class="hint"><?php echo t('删除后点右侧「保存设置」才会真正移除；保存时也会删掉对应文件。图片只是外观，访客仍需拖到最右侧才通过。'); ?></div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('极简验证（手机号真实性）'); ?><span class="pill <?php echo Captcha::jijianEnabled() ? 'green' : ''; ?>"><?php echo Captcha::jijianEnabled() ? t('已启用') : t('未启用'); ?></span></div>
          <?php sf_check('jijian_enable', t('启用极简验证手机号验证'), t('启用后，手机号登录 / 手机号注册表单会出现「微信验证手机号」按钮；它证明手机号真实属于用户，不替代密码登录的验证码。')); ?>
          <div class="form-row">
            <?php sf_text('jijian_app_id', t('极简验证 AppID'), t('极简验证用户中心 → 应用管理里的应用 ID'), 'text'); ?>
            <?php sf_text('jijian_token', t('极简验证密钥 Token'), t('用户中心查看；只保存在服务器，用于服务端验签，不要泄露'), 'password'); ?>
          </div>
          <?php sf_text('jijian_country_code', t('手机号国家区号'), t('中国大陆填 86；留空按 86 处理'), 'text', '86'); ?>
          <details class="provider-guide">
            <summary><?php echo t('极简验证接入步骤（点开 / 收起）'); ?></summary>
            <ol>
              <li><?php echo t('注册并登录极简验证用户中心，创建应用，拿到 AppID 与密钥 Token。'); ?></li>
              <li><?php echo t('把 AppID、Token 填到上面，勾选「启用极简验证手机号验证」并保存。'); ?></li>
              <li><?php echo t('前台手机号登录 / 注册页会出现「微信验证手机号」按钮；用户输入手机号后点击，按弹窗提示用微信扫码。'); ?></li>
              <li><?php echo t('扫码成功后，前端只拿到一次性 token；服务端会再调用极简验证 verify_id 接口核对手机号与 token，前端无法伪造。'); ?></li>
              <li><?php echo t('它只负责手机号真实性，不是图形 / 滑块验证码；后台登录仍固定本地算术题，不受影响。额度、计费与可用性以极简验证官网为准。'); ?></li>
            </ol>
            <p class="hint" style="margin:8px 0 0">
              <a href="https://www.jijiancode.com/doc/guide/web.html" target="_blank" rel="noopener"><?php echo t('Web 集成文档'); ?> ↗</a> ·
              <a href="https://www.jijiancode.com/doc/guide/end.html" target="_blank" rel="noopener"><?php echo t('服务端校验文档'); ?> ↗</a> ·
              <a href="https://jijiancode.com/" target="_blank" rel="noopener"><?php echo t('极简验证官网'); ?> ↗</a>
            </p>
          </details>
          <div class="hint"><?php echo t('未启用或配置不完整时，前台不会显示这个入口，原有密码 / 短信登录不受影响。'); ?></div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('短信服务'); ?></h2><span class="pill <?php echo Sms::enabled() ? 'green' : ''; ?>"><?php echo e(Sms::label()); ?></span></div>
          <?php sf_select('sms_provider', t('服务商'), array(
              'off' => t('不启用'),
              'aliyun' => '阿里云短信',
              'tencent' => '腾讯云短信',
              'custom' => t('自定义 HTTP 接口'),
          ), t('短信要能发出去，必须先在服务商完成「签名」和「模板」审核，模板变量名必须是 code（本程序只传这一个变量）。'), 'prov-select', 'data-group="sms"'); ?>
          <div class="form-row">
            <?php sf_text('sms_sign', t('短信签名'), t('审核通过的签名内容，例如「岚序博客」；不是签名 ID'), 'text'); ?>
            <?php sf_text('sms_tpl_code', t('模板 CODE / ID'), t('阿里云形如 SMS_123456789；腾讯云形如 1234567。模板内容示例：您的验证码为{code}，5 分钟内有效。'), 'text'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('sms_key', t('AccessKey / SecretId'), t('阿里云填 AccessKeyId，腾讯云填 SecretId'), 'text'); ?>
            <?php sf_text('sms_secret', t('AccessKeySecret / SecretKey'), t('成对的密钥，注意不要泄露'), 'password'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('sms_appid', t('腾讯云 SmsSdkAppId（仅腾讯云）'), t('短信控制台 → 应用管理 里的 AppID，形如 1400000000'), 'text'); ?>
            <?php sf_text('sms_region', t('地域（仅腾讯云）'), t('默认 ap-guangzhou，按你购买的地域填'), 'text', 'ap-guangzhou'); ?>
          </div>
          <?php sf_text('sms_url', t('自定义接口地址'), t('仅「自定义接口」时使用，支持占位符：{phone} 与 {code}，例如 https://api.example.com/sms?mobile={phone}&code={code}；接口返回内容里含 error 视为失败'), 'text'); ?>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('短信使用场景与限流'); ?></h2></div>
          <?php sf_check('sms_login_enable', t('允许手机号 + 短信验证码登录'), t('前台登录页出现「短信登录」入口，没设密码的用户也能登录')); ?>
          <?php sf_check('sms_register_enable', t('允许手机号注册'), t('注册时可选手机号方式；仍需通过上面选的验证码')); ?>
          <?php sf_check('sms_reset_enable', t('允许手机号找回密码'), t('忘记密码页多一个「手机号找回」入口，适合没绑定邮箱的用户')); ?>
          <div class="form-row">
            <?php sf_text('sms_code_ttl', t('验证码有效期（秒）'), t('默认 300 秒，建议 180-600'), 'number', '300'); ?>
            <?php sf_text('sms_daily_limit', t('单手机号每日上限'), t('默认 10 条，防止被人刷短信费'), 'number', '10'); ?>
          </div>
          <?php sf_text('sms_ip_limit', t('单 IP 每日上限'), t('默认 20 条，机房 IP 建议调低'), 'number', '20'); ?>
          <div class="hint" style="line-height:1.9">
            <?php echo t('费用提醒：国内短信约 0.03-0.05 元/条，务必设置好每日上限；接口失败不会扣费但会记录到审计日志。'); ?>
          </div>
        </div>

      <?php elseif ($tab === 'review'): ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('内容审查（评论 / 投稿 / 客服 / 昵称）'); ?></h2></div>
          <?php sf_check('review_enable', t('启用内容审查'), t('开启后，评论、用户投稿、客服消息、昵称与简介都会先过一次敏感词检测。建议保持开启。')); ?>
          <?php sf_select('review_action', t('命中敏感词后的处置'), array(
              'hold' => '转人工审核（推荐）：先不展示，后台审核通过后再放出',
              'replace' => '自动替换为 *** 后正常展示（最温和）',
              'block' => '直接拒绝提交，并提示用户修改',
          ), t('内置词库覆盖赌博、毒品、枪支、代孕、色情、刷单、诈骗、假证等违法违规类词。')); ?>
          <?php sf_area('review_words', t('自定义敏感词'), t('每行一个（也支持逗号分隔）。命中逻辑为「包含即命中」，不要填过于宽泛的单字，例如「的」「是」。'), 8); ?>
          <div class="hint">
            <?php echo t('当前内置词条 %d 个，自定义词条会追加在内置词库之后；修改后立即生效，无需清缓存。', array(count(Review::presetWords()))); ?><br>
            <?php echo t('审核入口：内容管理 → 评论（状态选「待审核」）/ 文章（状态选「待审核」），通过后前台才可见。'); ?>
          </div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('违法和不良信息举报入口'); ?></h2></div>
          <?php sf_check('report_enable', t('在页脚显示「违法和不良信息举报」入口'), t('工信部 / 网信办检查时通常要求站点提供举报渠道，建议开启。')); ?>
          <?php sf_text('report_email', t('举报受理邮箱'), t('留空则使用「站点信息」里的联系邮箱；访客点击举报会打开邮件并自动带上页面地址。'), 'email'); ?>
          <div class="hint">
            <?php echo t('建议同时保留：ICP 备案号、公安备案号（站点信息里填写），并在收到举报后 24 小时内处理。'); ?><br>
            <?php echo t('国家举报中心：'); ?><a href="https://www.12377.cn" target="_blank" rel="noopener nofollow">www.12377.cn</a>
          </div>
        </div>

      <?php elseif ($tab === 'shop'): ?>
        <?php $orderCount = Shop::enabled() ? Shop::countOrders() : 0; ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('商城开关'); ?></h2><span class="pill <?php echo Shop::enabled() ? 'green' : ''; ?>"><?php echo Shop::enabled() ? t('已开启') : t('已关闭'); ?></span></div>
          <?php sf_check('shop_enable', t('启用产品销售 / 下单'), t('开启后产品详情页出现「立即购买」表单，订单进入后台「订单管理」，由你线下收款后改状态；关闭则只做产品展示')); ?>
          <div class="form-row">
            <?php sf_text('shop_currency', t('货币符号'), t('默认 ¥，海外站可填 $ 或 €'), 'text', '¥'); ?>
            <?php sf_text('shop_contact', t('客服联系方式'), t('显示在下单成功页，例如微信 / QQ / 邮箱'), 'text'); ?>
          </div>
          <?php sf_area('shop_notice', t('下单须知'), t('显示在下单表单上方，写清发货时间、退换规则，能减少纠纷'), 4); ?>
          <div class="hint" style="margin-top:8px">
            <?php echo t('当前订单数：'); ?><strong><?php echo $orderCount; ?></strong> ·
            <a href="<?php echo e(admin_url('p=orders')); ?>"><?php echo t('前往订单管理'); ?> →</a>
          </div>
        </div>
        <?php
        $payPick = Pay::alipayReady() ? 'alipay' : (Pay::wechatReady() ? 'wechat' : (Pay::qrReady() ? 'qr' : 'alipay'));
        ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('在线支付'); ?><span class="hint"><?php echo t('都需要企业资质，按需开启'); ?></span></div>
          <div class="field">
            <label class="f"><?php echo t('要配置哪种收款方式'); ?></label>
            <select class="prov-select" data-group="pay">
              <option value="all" <?php echo $payPick === 'all' ? 'selected' : ''; ?>><?php echo t('显示全部'); ?></option>
              <option value="alipay" <?php echo $payPick === 'alipay' ? 'selected' : ''; ?>><?php echo t('支付宝（电脑网站支付）'); ?></option>
              <option value="wechat" <?php echo $payPick === 'wechat' ? 'selected' : ''; ?>><?php echo t('微信支付（Native 扫码）'); ?></option>
              <option value="qr" <?php echo $payPick === 'qr' ? 'selected' : ''; ?>><?php echo t('固定收款码'); ?></option>
            </select>
            <div class="hint"><?php echo t('只显示选中的一组，切换不会丢掉其他配置；前台出现哪些方式由各卡片的「启用」开关决定。'); ?></div>
          </div>
        </div>

        <div class="card prov-panel" data-group="pay" data-prov="alipay" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('支付宝'); ?><span class="pill <?php echo Pay::alipayReady() ? 'green' : ''; ?>"><?php echo Pay::alipayReady() ? t('可用') : t('未配置'); ?></span></div>
          <?php sf_check('shop_pay_alipay', t('启用支付宝支付'), t('前台订单页出现「支付宝」按钮，跳转到支付宝收银台')); ?>
          <?php sf_text('shop_alipay_appid', 'APPID', t('支付宝开放平台 → 应用详情里的 APPID（16 位数字）'), 'text'); ?>
          <?php sf_area('shop_alipay_private', t('应用私钥'), t('开放平台「开发设置 → 接口加签方式 → 密钥」里生成的应用私钥，PKCS8 格式；粘贴裸 base64 或完整 PEM 都行'), 4); ?>
          <?php sf_area('shop_alipay_public', t('支付宝公钥'), t('同页面的「支付宝公钥」，不是应用公钥；用于校验异步通知，填错会一直不到账'), 4); ?>
          <?php sf_text('shop_alipay_gateway', t('网关地址'), t('默认正式环境；联调沙箱可改为 https://openapi-sandbox.dl.alipaydev.com/gateway.do'), 'text'); ?>
          <div class="hint" style="line-height:1.9">
            <?php echo t('签约产品：电脑网站支付（FAST_INSTANT_TRADE_PAY）。'); ?><br>
            <?php echo t('异步通知地址（填到开放平台或不用填，代码已带）：'); ?><code><?php echo e(site_url('/pay/notify/alipay')); ?></code><br>
            <?php echo t('同步跳回地址：'); ?><code><?php echo e(site_url('/pay/return/alipay')); ?></code><br>
            <?php echo t('要求：应用已上线、已签约支付、服务器能出网访问支付宝；金额、订单号会与本地订单核对后才标记已付款。'); ?>
          </div>
        </div>

        <div class="card prov-panel" data-group="pay" data-prov="wechat" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('微信支付'); ?><span class="pill <?php echo Pay::wechatReady() ? 'green' : ''; ?>"><?php echo Pay::wechatReady() ? t('可用') : t('未配置'); ?></span></div>
          <?php sf_check('shop_pay_wechat', t('启用微信支付'), t('前台订单页出现「微信支付」，展示二维码给用户扫码')); ?>
          <div class="form-row">
            <?php sf_text('shop_wechat_appid', t('AppID'), t('公众号 / 开放平台应用的 AppID，需与商户号绑定'), 'text'); ?>
            <?php sf_text('shop_wechat_mchid', t('商户号 MchID'), t('微信支付商户平台的商户号，10 位数字'), 'text'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('shop_wechat_serial', t('证书序列号'), t('商户 API 证书的序列号（不是证书内容）'), 'text'); ?>
            <?php sf_text('shop_wechat_apiv3', t('APIv3 密钥'), t('商户平台 → 账户中心 → API安全 里设置的 32 位密钥，用于解密回调'), 'password'); ?>
          </div>
          <?php sf_area('shop_wechat_private', t('商户私钥 apiclient_key.pem'), t('下载证书时得到的 apiclient_key.pem 内容，整段粘贴（含 BEGIN/END）'), 4); ?>
          <div class="hint" style="line-height:1.9">
            <?php echo t('产品：Native 支付（扫码）。回调地址：'); ?><code><?php echo e(site_url('/pay/notify/wechat')); ?></code><br>
            <?php echo t('回调只当提示：收到通知后会用商户私钥再查一次微信订单，确认 SUCCESS 且金额一致才标记已付款，避免伪造通知。'); ?><br>
            <?php echo t('要求：服务器时间准确（误差 &lt; 5 分钟）、能出网访问 api.mch.weixin.qq.com，PHP 带 openssl 扩展。'); ?>
          </div>
        </div>

        <div class="card prov-panel" data-group="pay" data-prov="qr" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('固定收款码'); ?></h2></div>
          <?php sf_check('shop_pay_qr', t('启用收款码'), t('个人站没有支付资质时最实用：下单后展示你的微信 / 支付宝收款码，用户付款后你手动改订单状态')); ?>
          <?php sf_upload('shop_pay_qr_img', t('收款码图片'), t('建议正方形、清晰可扫；微信和支付宝可以拼成一张图，或只放常用的一个')); ?>
          <?php sf_area('shop_pay_note', t('付款说明'), t('显示在收款码下方，例如「付款后请把订单号发到微信 xxx，我会尽快发货」'), 3); ?>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('怎么用'); ?></h2></div>
          <div class="hint" style="line-height:2">
            <div>1. <?php echo t('后台「内容管理 → 新建」，类型选「产品」，填写价格与库存（库存填 -1 表示不限量）。'); ?></div>
            <div>2. <?php echo t('产品详情页会自动出现购买表单；登录用户可直接选已保存的收货地址，游客手填后也能勾选保存到地址簿。'); ?></div>
            <div>3. <?php echo t('后台「订单管理」里把状态从「待付款」改为「已付款」，再点「填写发货信息」选物流、填运单号，保存后自动变「已发货」并邮件通知买家。'); ?></div>
            <div>4. <?php echo t('有企业资质可在上面接入支付宝 / 微信支付，到账后订单自动变为「已付款」；没有资质就用收款码 + 手动改状态，同样能用。'); ?></div>
            <div>5. <?php echo t('支付回调地址必须能被公网访问（https 最佳），本地调试收不到异步通知属于正常现象。'); ?></div>
          </div>
        </div>
      <?php elseif ($tab === 'code'): ?>
        <div class="notice warn" style="margin-bottom:14px">
          <?php echo t('注意：自定义代码会原样输出到前台，仅管理员可见。写错可能导致页面错乱甚至白屏，修改前请先备份，必要时删掉内容即可恢复。'); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('自定义 CSS'); ?></h2><span class="hint"><?php echo t('追加到 &lt;head&gt; 内，可覆盖主题样式'); ?></span></div>
          <?php sf_area('custom_css', t('CSS 代码'), t('示例：.post-card{border-radius:6px} 想改主色请到「站点信息与外观 → 主题色调」'), 8); ?>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('自定义 JS'); ?></h2><span class="hint"><?php echo t('插入到页面底部，app.js 之后执行'); ?></span></div>
          <?php sf_area('custom_js', t('JavaScript 代码'), t('示例：统计代码、客服悬浮窗。不要写 &lt;script&gt; 标签，直接写 JS 内容即可'), 8); ?>
          <div class="hint"><?php echo t('如需在 &lt;head&gt; 中放置统计脚本（如百度统计、CNZZ），推荐使用支持异步加载的官方代码片段放入此处。'); ?></div>
        </div>

        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('页头 HTML（&lt;head&gt; 末尾）'); ?></h2><span class="hint"><?php echo t('原样输出，适合站长平台校验'); ?></span></div>
          <?php sf_area('header_html', t('页头自定义 HTML'), t('整段原样插入 &lt;/head&gt; 之前。百度/必应/谷歌站长平台的 HTML 标签验证、统计脚本、字体预加载都可以放这里；会长期保留，不会因为换主题丢失'), 8); ?>
          <div class="hint"><?php echo t('示例：&lt;meta name="baidu-site-verification" content="你的验证码"&gt; 或 &lt;script&gt;...&lt;/script&gt;。只允许管理员修改，保存前请确认标签闭合。'); ?></div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('页脚 HTML'); ?></h2><span class="hint"><?php echo t('填写后替代默认版权行'); ?></span></div>
          <?php sf_area('footer_html', t('页脚自定义 HTML'), t('留空则显示下面的版权文字；填写后原样输出，可用自己的版权、备案、赞助商或站长平台验证代码。备案号与站点地图入口仍会保留，可在「页脚显示项」里单独关闭'), 8); ?>
          <div class="hint"><?php echo t('示例：&lt;div&gt;© 2026 我的站点 · &lt;a href="/about"&gt;关于我们&lt;/a&gt;&lt;/div&gt;'); ?></div>
        </div>

      <?php elseif ($tab === 'cookie'): ?>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('Cookie 提示条'); ?></h2><span class="hint"><?php echo t('首次访问显示，选择后记住'); ?></span></div>
          <?php sf_check('cookie_enable', t('启用 Cookie 合规提示'), t('关闭后前台不再显示提示条，但 /cookie-policy 页面仍可访问。开启后会记录访客选择，不记录任何广告画像')); ?>
          <?php sf_check('cookie_more_enable', t('显示「查看 Cookie 政策」入口'), t('关闭后 Cookie 弹窗里的政策链接不显示；页脚入口请用「显示 Cookie 政策入口」单独控制。/cookie-policy 页面本身仍可访问，已有链接不会失效。')); ?>
          <?php sf_text('cookie_title', t('提示标题'), t('建议一句话说明用途，例如「我们使用 Cookie」')); ?>
          <?php sf_area('cookie_text', t('提示正文'), t('说明必要 Cookie 的用途；不要写「继续浏览即同意」这类被监管点名的方式，给访客明确的选择按钮'), 4); ?>
          <div class="form-row">
            <?php sf_text('cookie_accept', t('接受按钮文字'), t('默认「接受全部」')); ?>
            <?php sf_text('cookie_reject', t('仅必要按钮文字'), t('默认「仅必要」，必须保留一个拒绝/最小化选项')); ?>
          </div>
          <div class="form-row">
            <?php sf_text('cookie_more', t('政策链接文字'), t('默认「查看 Cookie 政策」')); ?>
            <?php sf_text('cookie_policy_url', t('政策页面地址'), t('默认 /cookie-policy；可改成自己写的隐私政策页面'), 'text', '/cookie-policy'); ?>
          </div>
          <div class="form-row">
            <?php sf_text('cookie_expire_days', t('记住选择天数'), t('默认 180 天；到期后再次提示'), 'number', '180'); ?>
            <?php sf_select('cookie_position', t('提示条位置'), array(
                'bottom' => t('底部横向（推荐，不挡内容）'),
                'center' => t('页面中央（更醒目，适合合规严格场景）'),
            ), t('手机端都会自动变成底部卡片，不会遮住整屏')); ?>
          </div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('Cookie 政策页面'); ?></h2><span class="hint"><?php echo t('默认正文已写好，可直接改'); ?></span></div>
          <?php
          $__cookiePolicyValue = (string)opt('cookie_policy_content', '');
          if (trim($__cookiePolicyValue) === '') {
              $__cookiePolicyValue = cookie_policy_default_text();
          }
          ?>
          <div class="field"><label class="f"><?php echo t('政策正文'); ?></label><textarea name="cookie_policy_content" style="min-height:280px"><?php echo e($__cookiePolicyValue); ?></textarea><div class="hint"><?php echo t('支持换行，不支持 HTML。下面会自动追加本站实际 Cookie 清单、用途、保存时长和撤回按钮；这段正文只写政策说明即可'); ?></div></div>
          <div class="hint" style="line-height:1.9">
            <?php echo t('自动清单包含：登录会话 MYSSID、记住登录 my_remember、语言 my_lang、省流/主题偏好 localStorage、客服会话 moyu_cid、Cookie 选择 moyu_cookie_consent。本站不接入广告画像或第三方统计。'); ?><br>
            <a href="<?php echo e(site_url('/cookie-policy')); ?>" target="_blank"><?php echo t('预览 Cookie 政策页面'); ?> →</a>
          </div>
        </div>
        <div class="card" style="box-shadow:none">
          <div class="card-head"><h2><?php echo t('隐私政策弹窗'); ?></h2><span class="hint"><?php echo t('访客点页脚入口时全屏弹出，不用跳走'); ?></span></div>
          <?php sf_check('privacy_enable', t('启用隐私政策'), t('关闭后页脚入口与弹窗都不显示，但不会删除已写内容')); ?>
          <div class="form-row">
            <?php sf_text('privacy_title', t('弹窗标题'), t('默认「隐私政策」'), 'text', '隐私政策'); ?>
            <?php sf_text('privacy_footer_label', t('页脚入口名称'), t('默认「隐私政策」'), 'text', '隐私政策'); ?>
          </div>
          <?php
          $__privacyValue = (string)opt('privacy_content', '');
          if (trim($__privacyValue) === '') {
              $__privacyValue = privacy_policy_default_text();
          }
          ?>
          <div class="field"><label class="f"><?php echo t('隐私政策正文'); ?></label><textarea name="privacy_content" style="min-height:300px"><?php echo e($__privacyValue); ?></textarea><div class="hint"><?php echo t('纯文本，空行分段；建议保留「收集什么 / 如何使用 / Cookie / 保存多久 / 你的权利 / 联系方式」六段，合规更稳。'); ?></div></div>
        </div>

      <?php endif; ?>

      </div>
      <div>
        <div class="card" style="box-shadow:none;position:sticky;top:76px">
          <div class="card-head"><h2><?php echo t('保存设置'); ?></h2></div>
          <p class="hint" style="margin-top:0"><?php echo t('当前标签：'); ?><?php echo e($tabs[$tab]); ?></p>
          <button class="btn primary block" type="submit"><?php echo t('保存设置'); ?></button>
          <div class="hint" style="margin-top:10px"><?php echo t('所有修改都会记录操作人、IP 与变更内容，可在「安全审计」中回溯。'); ?></div>
        </div>
      </div>
    </div>
  </form>
</div>

<script>
(function () {
  var SMS_FIELDS = ['sms_key', 'sms_secret', 'sms_sign', 'sms_tpl_code', 'sms_appid', 'sms_region', 'sms_url'];
  var CAPTCHA_FIELDS = ['captcha_bg', 'captcha_bg_2', 'captcha_bg_3', 'captcha_bg_4', 'captcha_bg_5'];
  var smsMap = {
    aliyun: ['sms_key', 'sms_secret', 'sms_sign', 'sms_tpl_code'],
    tencent: ['sms_key', 'sms_secret', 'sms_sign', 'sms_tpl_code', 'sms_appid', 'sms_region'],
    custom: ['sms_url'],
    off: []
  };
  var captchaMap = {
    slider: ['captcha_bg', 'captcha_bg_2', 'captcha_bg_3', 'captcha_bg_4', 'captcha_bg_5'],
    image: [],
    math: [],
    off: []
  };

  function fieldOf(name) {
    var el = document.querySelector('[name="' + name + '"]');
    return el ? el.closest('.field') : null;
  }
  function setFields(names, showList) {
    names.forEach(function (n) {
      var f = fieldOf(n);
      if (!f) return;
      f.style.display = showList.indexOf(n) >= 0 ? '' : 'none';
    });
  }
  function setPanels(group, prov) {
    document.querySelectorAll('.prov-panel[data-group="' + group + '"]').forEach(function (p) {
      var v = p.getAttribute('data-prov');
      var on = (prov === 'all') || (v === prov) || (v === 'common' && prov !== 'off');
      p.style.display = on ? '' : 'none';
    });
  }

  var storageSel = document.querySelector('select[name="storage_driver"]');
  if (storageSel) {
    var syncStorage = function () { setPanels('storage', storageSel.value); };
    storageSel.addEventListener('change', syncStorage);
    syncStorage();
  }

  var smsSel = document.querySelector('select[name="sms_provider"]');
  if (smsSel) {
    var syncSms = function () {
      setFields(SMS_FIELDS, smsMap[smsSel.value] || []);
    };
    smsSel.addEventListener('change', syncSms);
    syncSms();
  }

  var capSel = document.querySelector('select[name="captcha_type"]');
  var capProvider = document.querySelector('select[name="captcha_provider"]');
  var syncCap = function () {
    var local = !capProvider || capProvider.value === 'local';
    if (capSel) setFields(CAPTCHA_FIELDS, captchaMap[capSel.value] || []);
    var gal = document.getElementById('captchaGalleryCard');
    if (gal) gal.style.display = (local && capSel && capSel.value === 'slider') ? '' : 'none';
  };
  if (capSel) capSel.addEventListener('change', syncCap);
  if (capProvider) {
    var syncCapProvider = function () {
      setPanels('cap', capProvider.value);
      syncCap();
    };
    capProvider.addEventListener('change', syncCapProvider);
    syncCapProvider();
  } else {
    syncCap();
  }

  var oauthSel = document.querySelector('.prov-select[data-group="oauth"]');
  if (oauthSel) {
    var syncOauth = function () { setPanels('oauth', oauthSel.value); };
    oauthSel.addEventListener('change', syncOauth);
    syncOauth();
  }

  var paySel = document.querySelector('.prov-select[data-group="pay"]');
  if (paySel) {
    var syncPay = function () { setPanels('pay', paySel.value); };
    paySel.addEventListener('change', syncPay);
    syncPay();
  }

  // 头像来源：选哪个只显示对应设置，避免一长串都堆着
  var avatarSel = document.getElementById('avatarSource');
  if (avatarSel) {
    var avatarShow = document.querySelector('input[name="avatar_show"]');
    var mirrorWrap = document.getElementById('avatarMirrorWrap');
    var cacheField = fieldOf('avatar_local_cache');
    var cacheDaysField = fieldOf('avatar_cache_days');
    var cacheBox = document.querySelector('input[name="avatar_local_cache"]');
    var syncAvatar = function () {
      var off = avatarShow && !avatarShow.checked;
      var cacheOn = cacheBox && cacheBox.checked;
      if (mirrorWrap) mirrorWrap.style.display = (off || avatarSel.value !== 'mirror') ? 'none' : '';
      if (cacheField) cacheField.style.display = off ? 'none' : '';
      if (cacheDaysField) cacheDaysField.style.display = (off || !cacheOn) ? 'none' : '';
      var srcField = avatarSel.closest('.field');
      if (srcField) srcField.style.display = off ? 'none' : '';
    };
    avatarSel.addEventListener('change', syncAvatar);
    if (avatarShow) avatarShow.addEventListener('change', syncAvatar);
    if (cacheBox) cacheBox.addEventListener('change', syncAvatar);
    syncAvatar();
  }

  // 阻止 Chrome / 密码管理器把站长账号自动填进第三方密钥输入框
  var form = document.querySelector('form[data-form="settings"]');
  if (form) {
    form.setAttribute('autocomplete', 'off');
    form.querySelectorAll('input[type="password"]').forEach(function (i) {
      i.setAttribute('autocomplete', 'new-password');
      i.setAttribute('data-lpignore', 'true');
      i.setAttribute('data-1p-ignore', 'true');
    });
  }
})();
</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var gallery = document.getElementById('captchaGallery');
  var input = document.getElementById('captchaBgsFile');
  var value = document.getElementById('captchaBgsValue');
  var empty = document.getElementById('captchaEmpty');
  if (!gallery || !input || !value) return;
  var maxMB = <?php echo max(1, (int)opt('upload_max_size', 5)); ?>;

  function paths() {
    try { var v = JSON.parse(value.value || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; }
  }
  function sync() {
    var list = [];
    gallery.querySelectorAll('.captcha-shot').forEach(function (fig) {
      var p = fig.getAttribute('data-path');
      if (p && list.indexOf(p) < 0) list.push(p);
    });
    value.value = JSON.stringify(list);
    if (empty) empty.hidden = list.length > 0;
  }
  function add(path, url) {
    if (!path || paths().indexOf(path) >= 0) return;
    var fig = document.createElement('figure');
    fig.className = 'captcha-shot';
    fig.setAttribute('data-path', path);
    var img = document.createElement('img');
    img.src = url; img.alt = '';
    var btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'captcha-del'; btn.setAttribute('data-captcha-del', '');
    btn.setAttribute('aria-label', '删除这张'); btn.title = '删除这张'; btn.textContent = '×';
    fig.appendChild(img); fig.appendChild(btn);
    gallery.insertBefore(fig, empty || null);
    sync();
  }
  gallery.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-captcha-del]');
    if (!btn) return;
    var fig = btn.closest('.captcha-shot');
    if (fig) fig.remove();
    sync();
  });
  input.addEventListener('change', function () {
    var files = Array.prototype.slice.call(input.files || []);
    input.value = '';
    if (!files.length) return;
    var i = 0;
    function next() {
      if (i >= files.length) { sync(); return; }
      var f = files[i++];
      if (!/^image\/(jpeg|png|gif|webp)$/i.test(f.type)) {
        alert('已跳过「' + f.name + '」：不是 JPG / PNG / GIF / WebP 图片，未保存到图库。');
        next(); return;
      }
      if (f.size > maxMB * 1024 * 1024) {
        alert('已跳过「' + f.name + '」：超过 ' + maxMB + ' MB，未保存到图库。');
        next(); return;
      }
      if (typeof window.uploadFile !== 'function') {
        alert('上传组件还没加载，请刷新页面重试。');
        return;
      }
      window.uploadFile(f, function (res) {
        if (!res.ok) {
          alert('「' + f.name + '」上传失败：' + (res.msg || '格式或大小不符合要求') + '，已从本次上传中移除。');
        } else {
          add(res.path, res.url);
        }
        next();
      });
    }
    next();
  });
  sync();
});
</script>
