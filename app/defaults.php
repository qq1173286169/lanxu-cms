<?php
/**
 * 系统默认配置项（安装向导与后台「恢复默认」共用）
 */
return array(
    // 站点基础
    'site_name' => '墨羽博客',
    'site_subtitle' => '记录、思考与分享',
    'site_url' => '',
    'site_logo' => '',
    'site_logo_dark' => '',
    'site_favicon' => '',
    'site_description' => '一个专注于技术、产品与生活的独立博客。',
    'site_keywords' => '博客,技术,产品,生活',
    'site_icp' => '',
    'site_icp_link' => 'https://beian.miit.gov.cn/',
    'site_police' => '',
    'site_police_link' => '',
    'footer_text' => '',
    'contact_email' => '',
    'default_locale' => 'zh-cn',
    'timezone' => 'Asia/Shanghai',
    'posts_per_page' => '10',
    'excerpt_length' => '120',
    'allow_register' => '1',

    // 外观
    'theme' => 'dux',
    'theme_color' => '#3b7ddd',
    'dark_mode' => 'auto',
    // 悼念日全站灰色：off 关闭 / on 永久 / auto 按日期自动
    'grayscale_mode' => 'off',
    'grayscale_dates' => '04-04,05-12,12-13',
    'html_minify' => '1',
    'static_version' => '1',
    'maintenance' => '0',

    // SEO
    'seo_title_tpl' => '{title} - {site}',
    'seo_home_title' => '',
    'seo_home_desc' => '',
    'seo_home_keywords' => '',
    'seo_og' => '1',
    'seo_jsonld' => '1',
    'robots_text' => '',

    // 缓存
    'cache_enable' => '1',
    'cache_driver' => 'file',
    'cache_ttl' => '3600',
    'page_cache_enable' => '0',
    'page_cache_ttl' => '600',
    'redis_host' => '127.0.0.1',
    'redis_port' => '6379',
    'redis_pass' => '',
    'redis_db' => '0',
    'redis_prefix' => 'myc_',

    // 静态资源 / CDN
    'cdn_enable' => '0',
    'cdn_domain' => '',
    'cdn_uploads' => '1',

    // PWA
    'pwa_enable' => '1',
    'pwa_name' => '',
    'pwa_short_name' => '',
    'pwa_theme_color' => '#3b7ddd',
    'pwa_bg_color' => '#ffffff',
    'pwa_icon' => '',
    'pwa_offline_page' => '/offline.html',

    // 安全
    'login_max_attempts' => '5',
    'login_lock_minutes' => '15',
    'admin_ip_whitelist' => '',
    'force_https' => '0',
    'csrf_enable' => '1',
    'csp_enable' => '0',

    // 评论
    'comment_moderation' => 'guest',
    'comment_interval' => '30',
    'comment_captcha' => '1',
    'comment_keywords_blacklist' => '',

    // 上传与图片
    'upload_max_size' => '5',
    'upload_exts' => 'jpg,jpeg,png,gif,webp,svg,pdf,zip,rar,mp4,mp3,doc,docx,xls,xlsx,ppt,pptx,txt',
    'image_max_width' => '1600',
    'image_quality' => '82',
    'image_webp' => '0',
    'keep_attachment_on_post_delete' => '0',

    // 第三方登录
    'oauth_qq_enable' => '0',
    'oauth_qq_appid' => '',
    'oauth_qq_appkey' => '',
    'oauth_wechat_enable' => '0',
    'oauth_wechat_appid' => '',
    'oauth_wechat_appsecret' => '',
    'oauth_weibo_enable' => '0',
    'oauth_weibo_appkey' => '',
    'oauth_weibo_appsecret' => '',
    'oauth_auto_register' => '1',

    // 邮件
    'mail_enable' => '0',
    'smtp_host' => '',
    'smtp_port' => '465',
    'smtp_user' => '',
    'smtp_pass' => '',
    'smtp_secure' => 'ssl',
    'mail_from' => '',
    'notify_comment' => '0',
);
