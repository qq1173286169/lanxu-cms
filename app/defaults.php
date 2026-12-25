<?php
/**
 * 系统默认配置项（安装向导与后台「恢复默认」共用）
 */
return array(
    // 站点基础
    'site_name' => '陈雄博客',
    'site_subtitle' => '记录技术、产品与生活',
    'site_url' => '',
    'site_logo' => '',
    'site_logo_dark' => '',
    'site_favicon' => '',
    'site_description' => '陈雄的个人博客，记录技术实践、产品思考与生活随笔。',
    'site_keywords' => '陈雄,个人博客,技术,产品,生活',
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
    // 伪静态（URL 重写）：关闭后前台链接自动带 index.php，保证未配置服务器也能访问
    'url_rewrite' => '1',
    'static_version' => '8',
    // HTTP/3（QUIC）优化：由 PHP 输出 Alt-Svc 提示头，并预加载首屏 CSS
    'http3_alt_svc' => '0',
    'preload_css' => '1',
    // 自定义外观（仅管理员可见，谨慎填写）
    'custom_css' => '',
    'custom_js' => '',
    'maintenance' => '0',

    // SEO
    'seo_title_tpl' => '{title} - {site}',
    'seo_home_title' => '',
    'seo_home_desc' => '',
    'seo_home_keywords' => '',
    'seo_og' => '1',
    'seo_og_image' => '',
    'seo_twitter_card' => 'summary_large_image',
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
    'pwa_bar' => '1',

    // 安全
    'login_max_attempts' => '5',
    'login_lock_minutes' => '15',
    'admin_ip_whitelist' => '',
    'force_https' => '0',
    'csrf_enable' => '1',
    'csp_enable' => '0',
    // 登录图形验证码（防暴力破解）
    'login_captcha' => '1',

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
    // 图片无损压缩：开了才处理，处理过的记标记，绝不再压缩第二次
    'img_optimize' => '1',
    'img_strip_meta' => '1',
    'img_optimize_level' => '9',
    'img_engine' => 'auto',
    'img_stat_saved' => '0',
    'img_stat_count' => '0',
    'keep_attachment_on_post_delete' => '0',
    // 文章未设置封面时使用的默认图，留空使用内置 assets/img/cover-default.png
    'default_cover' => '',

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

    // 前台功能开关
    'toc_enable' => '1',
    'progress_enable' => '1',
    'lightbox_enable' => '1',
    'code_copy_enable' => '1',
    'likes_enable' => '1',
    'share_enable' => '1',
    'related_enable' => '1',
    'notice_enable' => '0',
    'notice_text' => '',
    'notice_link' => '',
    'notice_start' => '',
    'notice_end' => '',
    'archives_enable' => '1',
    'tags_enable' => '1',
    'links_enable' => '1',

    // 站长平台收录推送（百度 / IndexNow / Google）
    'push_enable' => '0',
    'push_on_publish' => '1',
    'push_on_view' => '0',
    'push_daily_limit' => '200',
    'push_baidu_site' => '',
    'push_baidu_token' => '',
    'push_indexnow_key' => '',
    'push_google_json' => '',

    // 邮件
    'mail_enable' => '0',
    // 注册 / 注销邮箱验证与邮箱后缀限制
    'email_verify_register' => '1',
    'email_verify_logout' => '1',
    'email_verify_reset' => '1',
    'email_code_ttl' => '10',
    'email_allow_suffix' => '',
    'smtp_host' => '',
    'smtp_port' => '465',
    'smtp_user' => '',
    'smtp_pass' => '',
    'smtp_secure' => 'ssl',
    'mail_from' => '',
    'notify_comment' => '0',
);
