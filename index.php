<?php
/**
 * 岚序 - 前台入口
 */
require __DIR__ . '/app/bootstrap.php';

$__rawUri = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
$__rawPath = rawurldecode((string)$__rawUri);
$uri = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
$uri = '/' . trim(rawurldecode($uri), '/');
$base = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/index.php')), '/');
if ($base !== '' && strpos($uri, $base) === 0) {
    $uri = substr($uri, strlen($base));
}
// 伪静态未开启时，链接形如 /index.php/post/xxx；这里统一剥掉前缀后按正常路由处理
if (strpos($uri, '/index.php') === 0) {
    $uri = substr($uri, strlen('/index.php'));
    if ($uri === '' || $uri === false) {
        $uri = '/';
    }
}
if ($uri === '') {
    $uri = '/';
}
$page = max(1, (int)get_val('page', 1));

/* 纯路径后台入口：/入口/ 或 /入口 交给后台入口处理，地址栏不出现 index.php/.php */
if (!defined('MOYU_ADMIN_ENTRY')) {
    $__adminEntryFront = trim((string)opt('admin_path', 'admin'));
    if ($__adminEntryFront !== '' && $__adminEntryFront !== 'admin') {
        $__siteBaseFront = rtrim((string)parse_url(site_url('/'), PHP_URL_PATH), '/');
        $__entryRel = $__rawPath;
        if ($__siteBaseFront !== '' && strpos($__entryRel, $__siteBaseFront . '/') === 0) {
            $__entryRel = substr($__entryRel, strlen($__siteBaseFront));
        }
        if (rtrim($__entryRel, '/') === '/' . $__adminEntryFront && is_file(admin_dir() . '/index.php')) {
            $_SERVER['SCRIPT_NAME'] = admin_base_path('index.php');
            $_SERVER['PHP_SELF'] = admin_base_path('index.php');
            define('MOYU_ADMIN_ENTRY', 1);
            require admin_dir() . '/index.php';
            exit;
        }
        /* 从旧版升级：数据库入口已改，真实后台目录还在 /admin；管理员点前台入口时自动把目录改过去 */
        if (rtrim($__entryRel, '/') === '/' . $__adminEntryFront
            && !is_dir(admin_dir())
            && is_dir(ROOT . '/admin')
            && class_exists('Auth') && Auth::isAdmin()
            && function_exists('lx_admin_rename_dir')
            && lx_admin_rename_dir($__adminEntryFront, ROOT . '/admin')) {
            redirect(admin_url(), 302);
        }
    }
}

/* 自定义后台入口启用后，旧 /admin 地址直接 405；不跳转、不缓存，避免暴露新入口 */
if (!defined('MOYU_ADMIN_ENTRY')) {
    $__adminEntry = trim((string)opt('admin_path', 'admin'));
    $__sitePath = rtrim((string)parse_url(site_url('/'), PHP_URL_PATH), '/');
    $__relPath = $__rawPath;
    if ($__sitePath !== '' && strpos($__relPath, $__sitePath . '/') === 0) {
        $__relPath = substr($__relPath, strlen($__sitePath));
    }
    if ($__adminEntry !== '' && $__adminEntry !== 'admin' && ($__relPath === '/admin' || strpos($__relPath, '/admin/') === 0)) {
        http_response_code(405);
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo "405 Method Not Allowed\n后台入口已修改，请使用修改时邮件中的新地址；也可在数据库 options 表查看 admin_path。";
        exit;
    }
}

/* ---------------- 附件临时下载（签名 + 过期时间） ---------------- */
if (preg_match('#^/download/(\d+)$#', $uri, $__dl)) {
    AttachmentLink::serve((int)$__dl[1]);
    exit;
}

/* ---------------- 页面缓存 ---------------- */
$authPaths = array('/login', '/register', '/logout', '/forgot', '/profile', '/comment', '/write', '/api/upload',
    '/api/upload/chunk', '/api/upload/status', '/api/upload/finish', '/api/upload/abort', '/friends', '/messages');
$cacheable = opt_bool('page_cache_enable') && !Auth::check() && $_SERVER['REQUEST_METHOD'] === 'GET'
    && !in_array($uri, $authPaths, true)
    // 文章详情页要即时累加浏览量，不能整页缓存，否则浏览量会一直停在旧值
    && !preg_match('#^/post/#', $uri)
    && !isset($_GET['preview']) && !isset($_GET['lang']) && !isset($_SESSION['flash']);
// 缓存键包含灰度状态与主题：悼念日切换、换主题后立即生效，不会命中旧 HTML
$pageKey = 'page_' . md5($uri . '?' . (isset($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '') . '|' . locale()
    . '|g' . (grayscale_active() ? '1' : '0') . '|t' . opt('theme', 'dux')
    // 省流模式会改变封面、头像、页脚入口与 HTML class，必须进缓存键，否则切换后一直命中旧页面
    . '|l' . (lite_active() ? '1' : '0')
    . '|le' . (opt_bool('lite_enable', true) ? '1' : '0')
    . '|lp' . (opt_bool('lite_prompt_enable', false) ? '1' : '0')
    . '|la' . (opt_bool('lite_auto', false) ? '1' : '0')
    . '|d' . date('Ymd') . '|v' . opt('static_version', '3') . '|a' . APP_VERSION);
if ($cacheable) {
    $cached = Cache::get($pageKey);
    if ($cached !== null) {
        header('X-Cache: HIT');
        echo $cached;
        exit;
    }
}
ob_start();
register_shutdown_function(function () use ($cacheable, $pageKey) {
    if (ob_get_level() < 1) {
        return;
    }
    $html = ob_get_clean();
    if ($html === false) {
        return;
    }
    $code = http_response_code();
    if ($cacheable && ($code === 200 || $code === false)) {
        Cache::set($pageKey, $html, (int)opt('page_cache_ttl', 600));
    }
    echo sanitize_output($html);
});

$GLOBALS['PAGE'] = array('type' => 'home', 'title' => '', 'data' => array());

/* ---------------- 站点地图 / SEO 文件 ---------------- */
if ($uri === '/sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    echo Sitemap::xml();
    exit;
}
if ($uri === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    $txt = trim(opt('robots_text', ''));
    if ($txt === '') {
        $txt = "User-agent: *\nDisallow: " . admin_base_path() . "\nDisallow: /install/\nAllow: /\n\nSitemap: " . site_url('/sitemap.xml');
    }
    echo $txt;
    exit;
}
if ($uri === '/rss.xml' || $uri === '/feed') {
    if (!opt_bool('rss_enable', true)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'RSS disabled';
        exit;
    }
    header('Content-Type: application/rss+xml; charset=utf-8');
    header('Cache-Control: no-cache, no-store, max-age=0, must-revalidate');
    $posts = get_posts(array('limit' => 20));
    // RSS 频道标题必须使用站点名称；站点描述为空时也不要把示例文章标题当成频道名
    $rssName = trim((string)opt('site_name'));
    if ($rssName === '') {
        $rssName = APP_NAME;
    }
    $rssDesc = trim((string)opt('site_description'));
    if ($rssDesc === '') {
        $rssDesc = $rssName . (locale() === 'en' ? ' articles' : ' 的文章订阅');
    } else {
        $rssDesc = $rssName . ' · ' . $rssDesc;
    }
    $rssIcon = opt('pwa_icon') ? upload_url(opt('pwa_icon')) : asset('/assets/img/icon-512.png');
    echo '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel>';
    echo '<title>' . htmlspecialchars($rssName, ENT_XML1) . '</title>';
    echo '<link>' . htmlspecialchars(site_url('/'), ENT_XML1) . '</link>';
    echo '<description>' . htmlspecialchars($rssDesc, ENT_XML1) . '</description>';
    echo '<language>' . (locale() === 'en' ? 'en-us' : 'zh-cn') . '</language>';
    echo '<lastBuildDate>' . date('r') . '</lastBuildDate>';
    echo '<generator>Lanxu CMS ' . APP_VERSION . '</generator>';
    echo '<image><url>' . htmlspecialchars($rssIcon, ENT_XML1) . '</url><title>' . htmlspecialchars($rssName, ENT_XML1) . '</title><link>' . htmlspecialchars(site_url('/'), ENT_XML1) . '</link></image>';
    foreach ($posts as $p) {
        echo '<item><title>' . htmlspecialchars($p['title'], ENT_XML1) . '</title>';
        echo '<link>' . post_url($p) . '</link><guid>' . post_url($p) . '</guid>';
        echo '<pubDate>' . date('r', strtotime($p['published_at'] ? $p['published_at'] : $p['created_at'])) . '</pubDate>';
        echo '<description><![CDATA[' . excerpt($p, 300) . ']]></description></item>';
    }
    echo '</channel></rss>';
    exit;
}
if ($uri === '/manifest.webmanifest') {
    header('Content-Type: application/manifest+json; charset=utf-8');
    $icon512 = opt('pwa_icon') ? upload_url(opt('pwa_icon')) : asset('/assets/img/icon-512.png');
    $icon192 = opt('pwa_icon') ? $icon512 : asset('/assets/img/icon-192.png');
    echo json_encode(array(
        'name' => opt('pwa_name', opt('site_name')),
        'short_name' => opt('pwa_short_name', opt('site_name')),
        'description' => opt('site_description'),
        'id' => site_url('/'),
        'scope' => site_url('/'),
        'display' => 'standalone',
        'orientation' => 'portrait-primary',
        'background_color' => opt('pwa_bg_color', '#ffffff'),
        'theme_color' => opt('pwa_theme_color', theme_color()),
        'lang' => locale(),
        'icons' => array(
            array('src' => $icon192, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'),
            array('src' => $icon512, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'),
            array('src' => opt('pwa_icon') ? $icon192 : asset('/assets/img/pwa-maskable-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'),
            array('src' => opt('pwa_icon') ? $icon512 : asset('/assets/img/pwa-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'),
        ),
        'start_url' => site_url('/?utm_source=pwa'),
        'display_override' => array('window-controls-overlay', 'standalone', 'minimal-ui'),
        'prefer_related_applications' => false,
        'launch_handler' => array('client_mode' => 'navigate-existing'),
        'shortcuts' => array(
            array('name' => t('文章归档'), 'short_name' => t('归档'), 'url' => site_url('/archives'), 'icons' => array(array('src' => $icon192, 'sizes' => '192x192'))),
            array('name' => t('标签云'), 'short_name' => t('标签'), 'url' => site_url('/tags'), 'icons' => array(array('src' => $icon192, 'sizes' => '192x192'))),
            array('name' => t('产品中心'), 'short_name' => t('产品'), 'url' => site_url('/products'), 'icons' => array(array('src' => $icon192, 'sizes' => '192x192'))),
            array('name' => t('站内搜索'), 'short_name' => t('搜索'), 'url' => site_url('/search'), 'icons' => array(array('src' => $icon192, 'sizes' => '192x192'))),
        ),
        'categories' => array('blog', 'news'),
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if ($uri === '/sw.js') {
    header('Content-Type: application/javascript; charset=utf-8');
    header('Service-Worker-Allowed: /');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    $ver = opt('static_version', '1') . '-' . APP_VERSION;
    $offline = opt('pwa_offline_page', '/offline.html');
    $offline = preg_match('#^https?://#i', $offline) ? $offline : site_url($offline);
    $basePath = rtrim((string)parse_url(site_url('/'), PHP_URL_PATH), '/');
    echo "const CACHE = 'moyu-cache-" . $ver . "';\n";
    echo "const IMG_CACHE = 'moyu-img-" . $ver . "';\n";
    echo "const OFFLINE = '" . $offline . "';\n";
    echo "const BASE = '" . $basePath . "';\n";
    echo "const ADMIN_BASE = '" . admin_base_path() . "';\n";
    echo "const MAX_IMG = 200;\n";
    echo "const PRECACHE = [\n"
        . "  '" . site_url('/') . "',\n"
        . "  '" . asset('/assets/css/app.css') . "',\n"
        . "  '" . asset('/assets/js/app.js') . "',\n"
        . "  '" . asset('/assets/img/avatar-default.png') . "',\n"
        . "  '" . $offline . "'\n"
        . "];\n";
    echo <<<'JS'
/* Lanxu CMS Service Worker
   - 导航请求：先走网络，5 秒超时才用缓存，再不行给离线页（保证刷新总能出东西）
   - 静态资源：stale-while-revalidate（先用缓存秒开，后台更新）
   - 图片：cache-first，最多留 MAX_IMG 张
   - 视频/音频与大文件：直接走网络（支持拖动进度、Range 请求）
   - 后台 / 安装 / API / OAuth：完全不拦截 */
self.addEventListener('install', function (e) {
  self.skipWaiting();
  e.waitUntil(caches.open(CACHE).then(function (c) {
    return Promise.all(PRECACHE.map(function (u) {
      return c.add(new Request(u, { cache: 'reload' })).catch(function () {});
    }));
  }));
});

self.addEventListener('activate', function (e) {
  e.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.map(function (k) {
        if (k !== CACHE && k !== IMG_CACHE) { return caches.delete(k); }
      }));
    }).then(function () { return self.clients.claim(); })
  );
});

self.addEventListener('message', function (e) {
  if (e.data === 'SKIP_WAITING') { self.skipWaiting(); }
  if (e.data === 'CLEAR_CACHE') {
    caches.keys().then(function (keys) {
      keys.forEach(function (k) { caches.delete(k); });
    }).then(function () {
      if (e.source) { e.source.postMessage('CACHE_CLEARED'); }
    });
  }
});

function isAdmin(url) {
  return url.pathname.indexOf(ADMIN_BASE) === 0
    || url.pathname === BASE + '/sw.js'
    || url.pathname === BASE + '/manifest.webmanifest'
    || url.pathname.indexOf(BASE + '/install') === 0
    || url.pathname.indexOf(BASE + '/api/') === 0
    || url.pathname.indexOf(BASE + '/oauth') === 0
    || url.pathname.indexOf(BASE + '/login') === 0
    || url.pathname.indexOf(BASE + '/register') === 0;
}

function isMedia(url) {
  return /\.(mp4|webm|ogv|mov|m4v|mp3|m4a|wav|ogg|zip|rar|7z|pdf|docx?|xlsx?|pptx?)$/i.test(url.pathname);
}

function trimCache(name, max) {
  caches.open(name).then(function (c) {
    c.keys().then(function (keys) {
      if (keys.length <= max) { return; }
      keys.slice(0, keys.length - max).forEach(function (k) { c.delete(k); });
    });
  });
}

function timeout(ms) {
  return new Promise(function (_, reject) {
    setTimeout(reject, ms);
  });
}

self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET') { return; }
  var url = new URL(req.url);
  if (url.origin !== self.location.origin || isAdmin(url) || isMedia(url)) { return; }
  // 视频/音频拖动进度会产生 Range 请求，必须交给浏览器
  if (req.headers.get('range')) { return; }

  // 页面：网络优先 + 超时兜底缓存 + 离线页
  if (req.mode === 'navigate') {
    e.respondWith(
      Promise.race([fetch(req), timeout(5000)]).then(function (res) {
        if (res && res.ok && res.type === 'basic' && res.status !== 206) {
          var cp = res.clone();
          caches.open(CACHE).then(function (c) { c.put(req, cp); });
        }
        return res;
      }).catch(function () {
        return caches.match(req, { ignoreSearch: true })
          .then(function (hit) { return hit || caches.match(OFFLINE) || caches.match(BASE + '/'); })
          .then(function (hit) {
            if (hit) { return hit; }
            return new Response('<h1>当前离线</h1><p>网络恢复后刷新即可。</p>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
          });
      })
    );
    return;
  }

  // 图片：缓存优先
  if (/\.(png|jpg|jpeg|webp|gif|svg|ico|avif)$/i.test(url.pathname)) {
    e.respondWith(caches.match(req).then(function (hit) {
      if (hit) { return hit; }
      return fetch(req).then(function (res) {
        if (res.ok) {
          var cp = res.clone();
          caches.open(IMG_CACHE).then(function (c) {
            c.put(req, cp).then(function () { trimCache(IMG_CACHE, MAX_IMG); });
          });
        }
        return res;
      }).catch(function () { return hit; });
    }));
    return;
  }

  // CSS/JS/字体：先用缓存，再后台更新
  if (/\.(css|js|woff2?|ttf|otf)$/i.test(url.pathname)) {
    e.respondWith(caches.match(req).then(function (hit) {
      var net = fetch(req).then(function (res) {
        if (res.ok) {
          var cp = res.clone();
          caches.open(CACHE).then(function (c) { c.put(req, cp); });
        }
        return res;
      }).catch(function () { return hit; });
      return hit || net;
    }));
  }
});
JS;
    exit;
}
if ($uri === '/sitemap.html') {
    Seo::title(footer_sitemap_label());
    Seo::$desc = t('站点全部内容索引，便于搜索引擎抓取与访客浏览。');
    theme_view('sitemap', array('content' => Sitemap::html()));
    exit;
}
if ($uri === '/offline.html') {
    Seo::title(t('离线模式'));
    theme_view('offline', array());
    exit;
}

/* ---------------- 用户中心 ---------------- */
if ($uri === '/login') {
    if (Auth::check()) {
        redirect('/');
    }
    $error = '';
    if (is_post()) {
        $__loginMode = post_val('mode');
        if (!Security::csrfCheck()) {
            $error = t('表单已过期，请刷新后重试');
        } elseif (Security::throttle('login', 30, 600) === false) {
            $error = t('操作过于频繁，请稍后再试');
        } elseif ($__loginMode !== 'jijian' && opt_bool('login_captcha', true) && !Security::captchaCheck(post_val('captcha'))) {
            // 极简验证本身就是手机号真实性证明，不再叠加图形验证码；密码 / 短信登录仍走验证码
            $error = t('安全验证未通过，请重新完成验证');
        } elseif ($__loginMode === 'jijian') {
            if (!Captcha::jijianEnabled()) {
                $error = t('本站未启用极简验证登录');
            } else {
                $__jj = Captcha::jijianVerify(post_val('phone') !== '' ? post_val('phone') : post_val('jijian_mobile'), post_val('jijian_token'));
                if (!$__jj[0]) {
                    $error = $__jj[1];
                } else {
                    $u = Auth::findByPhone($__jj[2]);
                    if (!$u) {
                        $error = t('该手机号还没有注册，请先注册或使用密码登录');
                    } else {
                        list($ok, $msg) = Auth::loginAs($u);
                        if ($ok) {
                            $to = get_val('redirect', '/');
                            redirect(strpos($to, '//') === false ? $to : '/');
                        }
                        $error = $msg;
                    }
                }
            }
        } elseif ($__loginMode === 'sms') {
            // 短信验证码登录：不比对密码，验证码一次性
            if (!opt_bool('sms_login_enable', false) || !Sms::enabled()) {
                $error = t('本站未开启短信登录');
            } elseif (!Sms::consume(post_val('phone'), post_val('sms_code'), 'login')) {
                $error = t('验证码不正确或已过期');
            } else {
                $u = Auth::findByPhone(Sms::normalize(post_val('phone')));
                if (!$u) {
                    $error = t('该手机号还没有注册，请先用手机号注册或使用邮箱登录');
                } else {
                    list($ok, $msg) = Auth::loginAs($u, isset($_POST['remember']));
                    if ($ok) {
                        $to = get_val('redirect', '/');
                        redirect(strpos($to, '//') === false ? $to : '/');
                    }
                    $error = $msg;
                }
            }
        } else {
            list($ok, $msg) = Auth::login(post_val('account'), isset($_POST['password']) ? (string)$_POST['password'] : '', isset($_POST['remember']));
            if ($ok) {
                $to = get_val('redirect', '/');
                redirect(strpos($to, '//') === false ? $to : '/');
            }
            $error = $msg;
        }
    }
    Seo::title(t('登录'));
    Seo::$noindex = true;
    theme_view('login', array('error' => $error));
    exit;
}
if ($uri === '/forgot') {
    if (Auth::check()) {
        redirect('/');
    }
    $forgotOn = opt_bool('email_verify_reset', true) && Mailer::ready();
    $error = '';
    if (!$forgotOn) {
        $error = t('本站暂未开启邮箱找回密码，请联系站长重置。');
    } elseif (is_post()) {
        if (!Security::csrfCheck()) {
            $error = t('表单已过期，请刷新后重试');
        } elseif (Security::throttle('forgot', 8, 600) === false) {
            $error = t('操作过于频繁，请稍后再试');
        } else {
            $email = strtolower(trim(post_val('email')));
            $pwd = (string)post_val('password');
            $pwd2 = (string)post_val('password2');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = t('邮箱格式不正确');
            } elseif (mb_strlen($pwd) < 6) {
                $error = t('新密码至少 6 位');
            } elseif ($pwd !== $pwd2) {
                $error = t('两次输入的密码不一致');
            } else {
                $codeId = EmailCode::check($email, post_val('email_code'), 'reset');
                $u = DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE email=? LIMIT 1', array($email));
                if (!$codeId) {
                    $error = t('验证码不正确或已过期，请重新获取');
                } elseif (!$u) {
                    $error = t('该邮箱未注册，请检查是否输错');
                } else {
                    DB::update('users', array('password' => Security::hash($pwd)), 'id=:w_id', array('w_id' => $u['id']));
                    EmailCode::consume($codeId);
                    // 顺手清掉本机之前的失败记录，免得刚改完密码还被锁着
                    DB::run('DELETE FROM ' . DB::table('login_attempts') . ' WHERE ip=? AND success=0', array(Security::ip()));
                    audit('找回密码', '用户 ' . $u['username'] . ' 通过邮箱验证码重置密码', 'user#' . $u['id']);
                    flash('success', t('密码已重置，请用新密码登录'));
                    redirect('/login');
                }
            }
        }
    }
    Seo::title(t('找回密码'));
    Seo::$noindex = true;
    theme_view('forgot', array('error' => $error, 'enabled' => $forgotOn));
    exit;
}

if ($uri === '/register') {
    if (Auth::check()) {
        redirect('/');
    }
    $error = '';
    if (is_post()) {
        if (!Security::csrfCheck()) {
            $error = t('表单已过期，请刷新后重试');
        } elseif (Security::throttle('register', 5, 600) === false) {
            $error = t('注册过于频繁，请稍后再试');
        } elseif (post_val('mode') !== 'jijian' && opt_bool('login_captcha', true) && !Security::captchaCheck(post_val('captcha'))) {
            // 极简验证已证明手机号真实有效，不再叠加图形验证码；邮箱 / 短信注册仍必须通过验证码
            $error = t('安全验证未通过，请重新完成验证');
        } elseif (post_val('mode') === 'jijian') {
            if (!Captcha::jijianEnabled()) {
                $error = t('本站未启用极简验证手机号注册');
            } elseif (!opt_bool('allow_register', true)) {
                $error = t('本站已关闭注册');
            } else {
                $pwd = (string)post_val('password');
                $__jj = Captcha::jijianVerify(post_val('phone') !== '' ? post_val('phone') : post_val('jijian_mobile'), post_val('jijian_token'));
                if (!$__jj[0]) {
                    $error = $__jj[1];
                } elseif (mb_strlen($pwd) < 6) {
                    $error = t('密码至少 6 位');
                } elseif (Auth::findByPhone($__jj[2])) {
                    $error = t('该手机号已注册，请直接登录');
                } else {
                    $phone = $__jj[2];
                    $base = 'u' . substr($phone, -6);
                    $name = $base;
                    $i = 1;
                    while (DB::val('SELECT COUNT(*) FROM ' . DB::table('users') . ' WHERE username=?', array($name)) > 0) {
                        $name = $base . $i++;
                    }
                    $uid = DB::insert('users', array(
                        'username' => $name, 'email' => null, 'password' => Security::hash($pwd),
                        'nickname' => '用户' . substr($phone, -4), 'phone' => $phone,
                        'role' => 'subscriber', 'status' => 1, 'created_at' => date('Y-m-d H:i:s'),
                    ));
                    audit('用户注册', '极简验证手机号注册：' . Sms::mask($phone) . '，用户名 ' . $name, 'user#' . $uid);
                    Auth::loginAs(DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE id=?', array($uid)));
                    flash('success', t('注册成功，欢迎加入'));
                    redirect('/');
                }
            }
        } elseif (post_val('mode') === 'phone') {
            // 手机号注册：手机号 + 短信验证码 + 密码
            if (!opt_bool('sms_register_enable', false) || !Sms::enabled()) {
                $error = t('本站未开启手机号注册');
            } elseif (!opt_bool('allow_register', true)) {
                $error = t('本站已关闭注册');
            } else {
                $phone = Sms::normalize(post_val('phone'));
                $pwd = (string)post_val('password');
                if ($phone === '') {
                    $error = t('请输入正确的手机号');
                } elseif (mb_strlen($pwd) < 6) {
                    $error = t('密码至少 6 位');
                } elseif (!Sms::consume($phone, post_val('sms_code'), 'register')) {
                    $error = t('验证码不正确或已过期');
                } elseif (Auth::findByPhone($phone)) {
                    $error = t('该手机号已注册，请直接登录');
                } else {
                    // 自动生成不重复的用户名：u + 手机号后 6 位
                    $base = 'u' . substr($phone, -6);
                    $name = $base;
                    $i = 1;
                    while (DB::val('SELECT COUNT(*) FROM ' . DB::table('users') . ' WHERE username=?', array($name)) > 0) {
                        $name = $base . $i++;
                    }
                    $uid = DB::insert('users', array(
                        'username' => $name, 'email' => null, 'password' => Security::hash($pwd),
                        'nickname' => '用户' . substr($phone, -4), 'phone' => $phone,
                        'role' => 'subscriber', 'status' => 1, 'created_at' => date('Y-m-d H:i:s'),
                    ));
                    audit('用户注册', '手机号注册：' . Sms::mask($phone) . '，用户名 ' . $name, 'user#' . $uid);
                    Auth::loginAs(DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE id=?', array($uid)));
                    flash('success', t('注册成功，欢迎加入'));
                    redirect('/');
                }
            }
        } else {
            // 邮箱验证码：后台开启且 SMTP 可用时强制校验，验证通过才允许注册
            $codeId = 0;
            if (opt_bool('email_verify_register', true) && Mailer::ready()) {
                if (!EmailCode::suffixAllowed(post_val('email'))) {
                    $error = t('本站只接受这些邮箱后缀：%s', array(EmailCode::suffixHint()));
                } else {
                    $codeId = EmailCode::check(post_val('email'), post_val('email_code'), 'register');
                    if (!$codeId) {
                        $error = t('邮箱验证码不正确或已过期，请重新获取');
                    }
                }
            }
            if ($error === '') {
                // 用户名也过一遍审查，避免注册违规昵称
                $rvName = Review::check(post_val('username'));
                if ($rvName['hits']) {
                    $error = t('用户名包含不允许的词，请换一个');
                }
            }
            if ($error === '') {
                $res = Auth::register(post_val('username'), post_val('email'), isset($_POST['password']) ? (string)$_POST['password'] : '');
                if ($res[0]) {
                    if ($codeId) {
                        EmailCode::consume($codeId);
                    }
                    Auth::login(post_val('username'), isset($_POST['password']) ? (string)$_POST['password'] : '');
                    audit('用户注册', '注册成功：' . post_val('username'), 'user#' . $res[1]);
                    flash('success', t('注册成功，欢迎加入'));
                    redirect('/');
                }
                $error = $res[1];
            }
        }
    }
    Seo::title(t('注册'));
    Seo::$noindex = true;
    theme_view('register', array('error' => $error));
    exit;
}
if ($uri === '/logout') {
    if (!Auth::check()) {
        redirect('/');
    }
    // 没开验证或邮件不可用时，保留「点一下就退出」的老行为
    if (!opt_bool('email_verify_logout', true) || !Mailer::ready()) {
        Auth::logout();
        redirect('/');
    }
    $error = '';
    if (is_post()) {
        if (!Security::csrfCheck()) {
            $error = t('表单已过期，请刷新后重试');
        } else {
            $u = Auth::user();
            if (!EmailCode::suffixAllowed($u['email'])) {
                $error = t('当前账号邮箱不在允许的后缀范围内，请先在个人中心更换邮箱');
            } elseif (EmailCode::verify($u['email'], post_val('email_code'), 'logout')) {
                audit('退出登录', '用户 ' . $u['username'] . ' 通过邮箱验证码验证后退出', 'user#' . $u['id']);
                Auth::logout();
                flash('success', t('已安全退出登录'));
                redirect('/');
            } else {
                $error = t('验证码不正确或已过期，请重新获取');
            }
        }
    }
    Seo::title(t('退出登录'));
    Seo::$noindex = true;
    theme_view('logout', array('error' => $error));
    exit;
}
/* ---------------- 省流模式开关（极速副本） ---------------- */
if ($uri === '/api/lite') {
    if (!opt_bool('lite_enable', true)) {
        json_out(array('ok' => false, 'msg' => t('本站未开启省流模式')));
    }
    $on = get_val('on') === '1';
    setcookie('moyu_lite', $on ? '1' : '0', time() + 86400 * 30, '/', '', !empty($_SERVER['HTTPS']), false);
    $_COOKIE['moyu_lite'] = $on ? '1' : '0';
    json_out(array('ok' => true, 'lite' => $on, 'msg' => $on ? t('已开启省流模式') : t('已恢复完整模式')));
}

/* ---------------- 在线客服（访客端接口） ---------------- */
if ($uri === '/api/chat') {
    if (!opt_bool('chat_enable', true)) {
        json_out(array('ok' => false, 'msg' => t('本站暂未开启在线客服')));
    }
    $act = is_post() ? post_val('act', 'send') : get_val('act', 'poll');
    if (!in_array($act, array('poll', 'send', 'mail', 'open', 'upload'), true)) {
        json_out(array('ok' => false, 'msg' => t('未知操作')));
    }
    if ($act !== 'poll' && !Security::csrfCheck()) {
        json_out(array('ok' => false, 'msg' => t('页面已过期，请刷新后重试')), 419);
    }
    // IP 黑名单：被拉黑的访客连轮询都拿不到数据，防止持续轰炸数据库
    if (Chat::isBlocked(Security::ip())) {
        json_out(array('ok' => false, 'msg' => t('当前网络已被限制使用在线客服，如有疑问请发邮件联系站长')), 403);
    }
    // 发言单独限流：比轮询更严，默认每分钟 12 条
    if (in_array($act, array('send', 'upload', 'mail'), true)) {
        $maxSend = max(3, min(60, (int)opt('chat_rate', 12)));
        if (Security::throttle('chat_send', $maxSend, 60) === false) {
            json_out(array('ok' => false, 'msg' => t('消息发得太快了，请等一分钟再试')));
        }
    }
    if (Security::throttle('chat', 40, 60) === false) {
        json_out(array('ok' => false, 'msg' => t('发送太频繁了，请稍后再试')));
    }
    if (!Chat::ensure()) {
        json_out(array('ok' => false, 'msg' => t('客服功能暂时不可用，请稍后再试')));
    }

    $online = Chat::adminOnline();

    if ($act === 'open' || $act === 'poll') {
        $conv = Chat::conv($act === 'open');
        if (!$conv) {
            json_out(array('ok' => true, 'online' => $online, 'messages' => array(), 'id' => 0, 'img_left' => Auth::check() ? Chat::USER_IMG_LIMIT : 0));
        }
        $since = (int)get_val('since', 0);
        $msgs = Chat::messages((int)$conv['id'], $since);
        Chat::markRead((int)$conv['id'], 'user');
        json_out(array('ok' => true, 'online' => $online, 'id' => (int)$conv['id'], 'messages' => $msgs, 'img_left' => Chat::imageLeft((int)$conv['id'])));
    }

    // 客服里发图片：未登录不能发；登录用户每个会话最多 2 张
    if ($act === 'upload') {
        if (!opt_bool('chat_img', true)) {
            json_out(array('ok' => false, 'msg' => t('本站未开启图片发送')));
        }
        if (!Auth::check()) {
            json_out(array('ok' => false, 'msg' => t('登录后才能发送图片，每个会话最多 %d 张', array(Chat::USER_IMG_LIMIT)), 'img_left' => 0), 401);
        }
        if (empty($_FILES['file'])) {
            json_out(array('ok' => false, 'msg' => t('没有收到文件')));
        }
        $conv = Chat::conv(true);
        if (!$conv) {
            json_out(array('ok' => false, 'msg' => t('会话创建失败，请刷新页面重试')));
        }
        if (Chat::imageLeft((int)$conv['id']) <= 0) {
            json_out(array('ok' => false, 'msg' => t('每个会话最多发送 %d 张图片', array(Chat::USER_IMG_LIMIT)), 'img_left' => 0));
        }
        $up = Chat::saveImage($_FILES['file']);
        if (!$up[0]) {
            json_out(array('ok' => false, 'msg' => $up[2], 'img_left' => Chat::imageLeft((int)$conv['id'])));
        }
        $__imgRes = Chat::addImageMessage((int)$conv['id'], $up[1]);
        if (empty($__imgRes[0])) {
            // 并发上传时可能刚被别人占满额度，落盘的文件要删掉，避免留下孤儿图
            @unlink(ROOT . $up[1]);
            json_out(array('ok' => false, 'msg' => $__imgRes[1], 'img_left' => Chat::imageLeft((int)$conv['id'])));
        }
        json_out(array('ok' => true, 'url' => $up[1], 'id' => (int)$__imgRes[1], 'img_left' => Chat::imageLeft((int)$conv['id'])));
    }

    if ($act === 'send') {
        $content = trim((string)post_val('content'));
        if (mb_strlen($content) < 1) {
            json_out(array('ok' => false, 'msg' => t('说点什么吧')));
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            json_out(array('ok' => false, 'msg' => t('内容编码异常，请重新输入')));
        }
        if (Chat::imageOf($content) !== '') {
            json_out(array('ok' => false, 'msg' => t('请使用图片按钮发送图片')));
        }
        if (!Auth::check() && trim((string)opt('chat_captcha', '')) === '') {
            // 访客无需验证码，但有频率限制与长度限制，避免被刷
        }
        $conv = Chat::conv(true);
        if (!$conv) {
            json_out(array('ok' => false, 'msg' => t('会话创建失败，请刷新页面重试')));
        }
        $name = mb_substr(trim((string)post_val('name')), 0, 60);
        $contact = mb_substr(trim((string)post_val('contact')), 0, 120);
        if ($name !== '' || $contact !== '') {
            $upd = array();
            if ($name !== '') {
                $upd['name'] = $name;
            }
            if ($contact !== '') {
                $upd['contact'] = $contact;
            }
            DB::update('chat_conversations', $upd, 'id=:w_id', array('w_id' => $conv['id']));
        }
        $__msgId = Chat::addMessage((int)$conv['id'], 'user', $content);
        $uid = (int)$conv['user_id'];
        if ($uid > 0) {
            audit('客服留言', mb_substr($content, 0, 80), 'chat#' . $conv['id']);
        }
        json_out(array('ok' => true, 'online' => $online, 'id' => (int)$__msgId, 'msg' => $online ? t('已发送，站长马上回复') : t('已留言，站长上线后会看到')));
    }

    // 离线留言：写库 + 发邮件给站长
    $name = mb_substr(trim((string)post_val('name')), 0, 60);
    $contact = mb_substr(trim((string)post_val('contact')), 0, 120);
    $content = trim((string)post_val('content'));
    if ($content === '') {
        json_out(array('ok' => false, 'msg' => t('请填写留言内容')));
    }
    if (Chat::imageOf($content) !== '') {
        json_out(array('ok' => false, 'msg' => t('登录后才能发送图片，请使用图片按钮')));
    }
    $conv = Chat::conv(true);
    $__mailMsgId = 0;
    if ($conv) {
        $__mailMsgId = (int)Chat::addMessage((int)$conv['id'], 'user', $content);
    }
    $mailOk = false;
    if (opt_bool('chat_offline_email', true)) {
        $m = Chat::mailToAdmin($name, $contact, $content);
        $mailOk = !empty($m[0]);
    }
    audit('客服离线留言', mb_substr($content, 0, 80), 'chat');
    json_out(array('ok' => true, 'mail' => $mailOk, 'id' => $__mailMsgId, 'msg' => $mailOk ? t('留言已发送到站长邮箱，我们会尽快回复') : t('留言已记录，站长上线后会看到')));
}

/* ---------------- 前台上传接口：分片 / 断点续传 ---------------- */
function front_upload_guard($pid)
{
    if (!Auth::check()) {
        return array(false, t('请先登录'), 401);
    }
    if (!Auth::can('upload') || (!opt_bool('user_upload_enable', true) && !Auth::isAdmin())) {
        return array(false, t('你的身份暂时不能上传附件，请联系站长'), 403);
    }
    if ((int)$pid > 0) {
        $owner = DB::val('SELECT user_id FROM ' . DB::table('posts') . ' WHERE id=?', array((int)$pid));
        if ((int)$owner !== (int)Auth::user()['id'] && !Auth::isAdmin()) {
            return array(false, t('无权向该文章上传附件'), 403);
        }
    }
    return array(true, '', 200);
}

if (preg_match('#^/api/upload/(chunk|status|finish|abort)$#', $uri, $__um) && is_post()) {
    if (!Security::csrfCheck()) {
        json_out(array('ok' => false, 'msg' => t('页面已过期，请刷新后重试')), 419);
    }
    $__pid = (int)post_val('post_id');
    $__guard = front_upload_guard($__pid);
    if (!$__guard[0]) {
        json_out(array('ok' => false, 'msg' => $__guard[1]), $__guard[2]);
    }
    $__uid = (int)Auth::user()['id'];
    try {
        if ($__um[1] === 'chunk') {
            if (Security::throttle('upload_chunk', 1200, 300) === false) {
                json_out(array('ok' => false, 'msg' => t('上传太频繁，请稍后再试')), 429);
            }
            $__res = ChunkUpload::receive(isset($_FILES['file']) ? $_FILES['file'] : array(), $__pid, $__uid);
        } elseif ($__um[1] === 'status') {
            $__res = ChunkUpload::status(post_val('upload_id'), $__uid);
        } elseif ($__um[1] === 'finish') {
            $__res = ChunkUpload::finish(post_val('upload_id'), $__uid, $__pid);
        } else {
            $__res = ChunkUpload::abort(post_val('upload_id'), $__uid);
        }
    } catch (Exception $e) {
        $__res = array('ok' => false, 'msg' => t('上传失败：%s', array($e->getMessage())));
    } catch (Error $e) {
        $__res = array('ok' => false, 'msg' => t('上传失败：%s', array($e->getMessage())));
    }
    json_out($__res, isset($__res['code']) ? (int)$__res['code'] : 200);
}

/* ---------------- 前台上传接口（编辑器 / 头像共用） ---------------- */
if ($uri === '/api/upload' && is_post()) {
    if (!Auth::check()) {
        json_out(array('ok' => false, 'msg' => t('请先登录')), 401);
    }
    $token = isset($_POST['_token']) ? (string)$_POST['_token'] : (isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? (string)$_SERVER['HTTP_X_CSRF_TOKEN'] : '');
    if ($token === '' || !hash_equals(Security::csrfToken(), $token)) {
        json_out(array('ok' => false, 'msg' => t('页面已过期，请刷新后重试')), 419);
    }
    if (!Auth::can('upload') || (!opt_bool('user_upload_enable', true) && !Auth::isAdmin())) {
        json_out(array('ok' => false, 'msg' => t('你的身份暂时不能上传附件，请联系站长')));
    }
    $pid = (int)post_val('post_id');
    if ($pid > 0) {
        $owner = DB::val('SELECT user_id FROM ' . DB::table('posts') . ' WHERE id=?', array($pid));
        if ((int)$owner !== (int)Auth::user()['id'] && !Auth::isAdmin()) {
            json_out(array('ok' => false, 'msg' => t('无权向该文章上传附件')));
        }
    }
    try {
        $res = Uploader::save(isset($_FILES['file']) ? $_FILES['file'] : array(), $pid, (int)Auth::user()['id']);
    } catch (Exception $e) {
        $res = array('ok' => false, 'msg' => t('上传失败：%s', array($e->getMessage())));
    } catch (Error $e) {
        $res = array('ok' => false, 'msg' => t('上传失败：%s', array($e->getMessage())));
    }
    json_out($res);
}

/* ---------------- 前台投稿（个人中心写文章） ---------------- */
if ($uri === '/write') {
    Auth::requireLogin();
    $u = Auth::user();
    if (!Auth::can('write')) {
        flash('error', t('你的身份是「%s」，暂时不能投稿；可先申请成为投稿者或作者。', array(Roles::label($u['role']))));
        redirect('/profile');
    }
    if (!opt_bool('user_write_enable', true) && !Auth::isAdmin()) {
        flash('error', t('本站暂未开放用户投稿，如需开通请联系站长'));
        redirect('/profile');
    }
    $id = (int)get_val('id');
    $post = $id ? DB::one('SELECT * FROM ' . DB::table('posts') . ' WHERE id=?', array($id)) : null;
    if ($id && (!$post || ((int)$post['user_id'] !== (int)$u['id'] && !Auth::isAdmin()) || $post['type'] !== 'post')) {
        flash('error', t('无权编辑这篇文章'));
        redirect('/profile?tab=posts');
    }
    if (is_post()) {
        if (!Security::csrfCheck()) {
            flash('error', t('页面已过期，请刷新后重试'));
            redirect('/write' . ($id ? '?id=' . $id : ''));
        }
        $title = mb_substr(trim(post_val('title')), 0, 200);
        $content = Security::cleanHtml(isset($_POST['content']) ? (string)$_POST['content'] : '');
        $status = post_val('status') === 'publish' ? 'publish' : 'draft';
        // 投稿者只能进待审；作者及以上可直接发布（身份权限优先于全站投稿审核开关）
        if ($status === 'publish' && !Auth::can('publish')) {
            $status = 'pending';
        }
        $err = '';
        if ($title === '') {
            $err = t('标题不能为空');
        } elseif (trim(strip_tags($content)) === '') {
            $err = t('正文不能为空');
        }
        if ($err === '') {
            // 内容审查：标题 + 正文 + 摘要统一过一遍
            $rv = Review::check($title . "\n" . strip_tags($content) . "\n" . post_val('summary'));
            if (!$rv['ok']) {
                $err = $rv['msg'];
            } elseif ($rv['hits']) {
                if (Review::action() === 'replace') {
                    $title = Review::replace($title);
                    $content = Review::replace($content);
                } else {
                    $status = 'pending';
                }
                audit('投稿命中审查', '《' . $title . '》命中：' . implode('、', $rv['hits']) . '；状态：' . $status, 'post#' . ($id ? $id : 0));
            }
        }
        if ($err !== '') {
            flash('error', $err);
        } else {
            $slug = trim(post_val('slug'));
            if ($slug === '') {
                $slug = slugify($title, 'p' . date('ymdHis'));
            }
            $slug = unique_slug(slugify($slug), 'posts', $id);
            $data = array(
                'type' => 'post',
                'title' => $title,
                'slug' => $slug,
                'summary' => mb_substr(trim(post_val('summary')), 0, 500),
                'content' => $content,
                'cover' => trim(post_val('cover')),
                'status' => $status,
                'updated_at' => date('Y-m-d H:i:s'),
            );
            if ($id) {
                DB::update('posts', $data, 'id=:w_id', array('w_id' => $id));
                audit('投稿更新', '《' . $title . '》状态：' . $status, 'post#' . $id);
            } else {
                $data['user_id'] = (int)$u['id'];
                $data['views'] = 0;
                $data['likes'] = 0;
                $data['allow_comment'] = 1;
                $data['created_at'] = date('Y-m-d H:i:s');
                $data['published_at'] = date('Y-m-d H:i:s');
                $id = DB::insert('posts', $data);
                audit('用户投稿', '《' . $title . '》状态：' . $status, 'post#' . $id);
            }
            save_post_tags($id, post_val('tags'));
            // 投稿也可选择把外链图片抓回本站；默认勾选，失败保留原链接
            if (post_val('localize_remote') === '1') {
                $__lr = RemoteImage::localizePost($data['content'], $data['cover'], '', $id, (int)$u['id']);
                $__upd = array();
                if ($__lr['content'] !== $data['content']) {
                    $__upd['content'] = $__lr['content'];
                }
                if ($__lr['cover'] !== $data['cover']) {
                    $__upd['cover'] = $__lr['cover'];
                }
                if ($__upd) {
                    DB::update('posts', $__upd, 'id=:w_id', array('w_id' => $id));
                }
                $__parts = array();
                if ($__lr['localized'] > 0) {
                    $__parts[] = t('已本地化 %d 张外链图片', array($__lr['localized']));
                }
                if ($__lr['failed']) {
                    $__parts[] = t('%d 张抓取失败，已保留原链接', array(count($__lr['failed'])));
                }
                if ($__lr['skipped'] > 0) {
                    $__parts[] = t('%d 张超过单次上限，可再次保存继续处理', array($__lr['skipped']));
                }
                if ($__parts) {
                    flash('info', implode('；', $__parts));
                }
                if ($__lr['localized'] > 0 || $__lr['failed']) {
                    audit('外链图片本地化', '《' . $title . '》成功 ' . $__lr['localized'] . ' 张，失败 ' . count($__lr['failed']) . ' 张', 'post#' . $id);
                }
            }
            Cache::flush();
            flash('success', $status === 'pending' ? t('已提交，等待管理员审核后展示') : t('文章已保存'));
            redirect('/profile?tab=posts');
        }
        // 校验失败：回填到表单
        $post = array(
            'id' => $id, 'title' => $title, 'slug' => post_val('slug'), 'summary' => post_val('summary'),
            'content' => $content, 'cover' => post_val('cover'),
            'status' => $status,
        );
    }
    $tagNames = array();
    if (!empty($post['id'])) {
        foreach (post_tags((int)$post['id']) as $tg) {
            $tagNames[] = $tg['name'];
        }
    }
    Seo::title(!empty($post['id']) ? t('编辑文章') : t('写文章'));
    Seo::$noindex = true;
    theme_view('write', array(
        'post' => $post, 'tagNames' => $tagNames,
        'audit' => opt_bool('user_write_audit', true) && !Auth::can('publish'),
    ));
    exit;
}

/* ---------------- 个人中心 ---------------- */
/* ---------------- v1.6.0 好友 / 私信 ---------------- */
if (preg_match('#^/friend/(request|accept|reject|remove|block|unblock)$#', $uri, $m)) {
    Auth::requireLogin();
    $back = (string)post_val('back');
    if (!preg_match('#^/(friends|messages|author/\d+)#', $back)) {
        $back = '/friends';
    }
    if (!is_post() || !Security::csrfCheck()) {
        flash('error', t('请求已过期，请重试'));
        redirect($back);
    }
    if (opt('friend_enable', '1') !== '1') {
        flash('error', t('好友功能暂未开启'));
        redirect($back);
    }
    $me = (int)Auth::user()['id'];
    $other = (int)post_val('user_id');
    $act = $m[1];
    if ($act === 'request') {
        $r = Social::request($me, $other);
    } elseif ($act === 'accept') {
        $r = Social::accept($me, $other);
    } elseif ($act === 'reject') {
        $r = Social::reject($me, $other);
    } elseif ($act === 'remove') {
        $r = Social::remove($me, $other);
    } elseif ($act === 'block') {
        $r = Social::block($me, $other);
    } else {
        $r = Social::unblock($me, $other);
    }
    flash($r[0] ? 'success' : 'error', $r[1]);
    redirect($back);
}

if ($uri === '/message/send') {
    Auth::requireLogin();
    $to = (int)post_val('to_id');
    $back = '/messages' . ($to > 0 ? '?u=' . $to : '');
    if (!is_post() || !Security::csrfCheck()) {
        flash('error', t('请求已过期，请重试'));
        redirect($back);
    }
    if (opt('message_enable', '1') !== '1') {
        flash('error', t('私信功能暂未开启'));
        redirect($back);
    }
    $r = Social::send((int)Auth::user()['id'], $to, post_val('body'));
    flash($r[0] ? 'success' : 'error', $r[1]);
    redirect($back);
}

if ($uri === '/friends') {
    Auth::requireLogin();
    if (opt('friend_enable', '1') !== '1') {
        flash('error', t('好友功能暂未开启'));
        redirect('/');
    }
    $me = (int)Auth::user()['id'];
    $tab = get_val('tab') === 'requests' ? 'requests' : 'all';
    Seo::title(t('好友'));
    Seo::$noindex = true;
    theme_view('friends', array(
        'tab' => $tab,
        'friends' => Social::friends($me),
        'pendingIn' => Social::pendingIn($me),
        'pendingOut' => Social::pendingOut($me),
        'friendCount' => Social::friendCount($me),
    ));
    exit;
}

if ($uri === '/messages') {
    Auth::requireLogin();
    if (opt('message_enable', '1') !== '1') {
        flash('error', t('私信功能暂未开启'));
        redirect('/');
    }
    $me = (int)Auth::user()['id'];
    $with = (int)get_val('u');
    $target = $with > 0 ? Social::user($with) : null;
    $thread = array();
    if ($target) {
        if (Social::isBlocked($me, $with)) {
            flash('error', t('你与对方之间存在拉黑关系，无法查看或发送消息'));
            redirect('/messages');
        }
        $thread = Social::thread($me, $with);
    }
    Seo::title($target ? t('与 %s 的对话', array($target['nickname'] ? $target['nickname'] : $target['username'])) : t('消息中心'));
    Seo::$noindex = true;
    theme_view('messages', array(
        'withUser' => $target,
        'thread' => $thread,
        'conversations' => Social::conversations($me),
        'status' => $target ? Social::status($me, $with) : '',
        'guestUsed' => $target ? Social::guestUsed($me, $with) : 0,
        'guestLimit' => Social::guestLimit(),
    ));
    exit;
}

if ($uri === '/profile') {
    Auth::requireLogin();
    $u = Auth::user();
    $tab = in_array(get_val('tab'), array('overview', 'posts', 'comments', 'addresses', 'security', 'accounts', 'notify'), true) ? get_val('tab') : 'overview';

    if (is_post()) {
        if (!Security::csrfCheck()) {
            flash('error', t('页面已过期，请刷新后重试'));
            redirect('/profile');
        }
        // 个人中心所有写操作统一限流，防止脚本刷资料 / 验证码 / 删文章
        if (!Security::throttle('profile_post', 20, 300)) {
            flash('error', t('操作太频繁，请稍后再试'));
            redirect('/profile');
        }
        $act = post_val('act') === '' ? 'profile' : post_val('act');
        $err = '';
        $okMsg = '';

        if ($act === 'avatar') {
            // 头像单独入口：限流 + 专用校验，避免通用上传被绕成任意文件
            if (!Security::throttle('avatar_upload', 6, 300)) {
                $err = t('换头像太频繁了，请过几分钟再试');
            } elseif (empty($_FILES['avatar']['name'])) {
                $err = t('请选择一张图片');
            } else {
                $r = Uploader::saveAvatar($_FILES['avatar'], (int)$u['id']);
                if (!empty($r['ok'])) {
                    $oldAvatar = (string)$u['avatar'];
                    DB::update('users', array('avatar' => $r['url']), 'id=:w_id', array('w_id' => $u['id']));
                    if ($oldAvatar !== '' && $oldAvatar !== $r['url']) {
                        Uploader::deleteAvatar($oldAvatar);
                    }
                    audit('更换头像', '用户 ' . $u['username'] . ' 更新了头像', 'user#' . $u['id']);
                    $okMsg = t('头像已更新');
                } else {
                    $err = t('头像上传失败：%s', array(isset($r['msg']) ? $r['msg'] : t('未知错误')));
                }
            }
        } elseif ($act === 'avatar_remove') {
            $oldAvatar = (string)$u['avatar'];
            DB::update('users', array('avatar' => ''), 'id=:w_id', array('w_id' => $u['id']));
            Uploader::deleteAvatar($oldAvatar);
            audit('移除头像', '用户 ' . $u['username'] . ' 移除了头像', 'user#' . $u['id']);
            $okMsg = t('已恢复默认头像');
        } elseif ($act === 'address_save') {
            // 地址簿只允许操作当前登录账号自己的记录；id 会被再校验归属
            $r = Shop::saveAddress((int)$u['id'], $_POST, (int)post_val('id'));
            if (!empty($r[0])) {
                audit('保存收货地址', '地址簿 #' . (int)$r[1], 'user#' . $u['id']);
                $okMsg = t('收货地址已保存');
            } else {
                $err = isset($r[1]) ? $r[1] : t('保存失败');
            }
        } elseif ($act === 'address_delete') {
            $aid = (int)post_val('id');
            if (Shop::deleteAddress((int)$u['id'], $aid)) {
                audit('删除收货地址', '地址簿 #' . $aid, 'user#' . $u['id']);
                $okMsg = t('收货地址已删除');
            } else {
                $err = t('地址不存在，或不属于当前账号');
            }
        } elseif ($act === 'address_default') {
            $aid = (int)post_val('id');
            if (Shop::setDefaultAddress((int)$u['id'], $aid)) {
                audit('设置默认收货地址', '地址簿 #' . $aid, 'user#' . $u['id']);
                $okMsg = t('默认收货地址已更新');
            } else {
                $err = t('地址不存在，或不属于当前账号');
            }
        } elseif ($act === 'notify') {
            // 站内私信提醒开关：只影响提醒，不影响消息本身
            $on = post_val('notify_message') === '1' ? 1 : 0;
            DB::update('users', array('notify_message' => $on), 'id=:w_id', array('w_id' => $u['id']));
            audit($on ? '开启消息提醒' : '关闭消息提醒', '用户 ' . $u['username'] . ' ' . ($on ? '开启' : '关闭') . '了站内私信提醒', 'user#' . $u['id']);
            $okMsg = $on ? t('已开启站内私信提醒') : t('已关闭站内私信提醒，消息仍会保留在消息中心');
        } elseif ($act === 'profile') {
            $website = trim((string)post_val('website'));
            if ($website !== '' && (!preg_match('#^https?://#i', $website) || !filter_var($website, FILTER_VALIDATE_URL))) {
                $err = t('个人网站要以 http:// 或 https:// 开头');
            }
            $data = array(
                'nickname' => mb_substr(Review::replace(trim(post_val('nickname'))), 0, 60),
                'bio' => mb_substr(Review::replace(trim(post_val('bio'))), 0, 255),
                'website' => $website === '' ? '' : mb_substr($website, 0, 255),
            );
            if ($data['nickname'] === '') {
                $data['nickname'] = $u['username'];
            }
            // 头像改成独立入口（act=avatar），资料保存不再顺带上传文件
            $email = strtolower(trim(post_val('email')));
            if ($err === '' && $email !== strtolower(trim((string)$u['email']))) {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $err = t('邮箱格式不正确');
                } elseif (!EmailCode::suffixAllowed($email)) {
                    $err = t('本站只接受这些邮箱后缀：%s', array(EmailCode::suffixHint()));
                } elseif ((int)DB::val('SELECT COUNT(*) FROM ' . DB::table('users') . ' WHERE email=? AND id<>?', array($email, $u['id'])) > 0) {
                    $err = t('该邮箱已被其他账号使用');
                } elseif (!EmailCode::verify($email, post_val('email_code'), 'email')) {
                    $err = t('新邮箱验证码不正确或已过期');
                } else {
                    $data['email'] = $email;
                }
            }
            if ($err === '') {
                DB::update('users', $data, 'id=:w_id', array('w_id' => $u['id']));
                audit('修改个人资料', '昵称：' . $data['nickname'], 'user#' . $u['id']);
                $okMsg = t('资料已更新');
            }
        } elseif ($act === 'login_protect') {
            // 用户自己决定登录保护的频率：失败几次锁多久，0 表示跟随站点默认
            $presets = array(
                'default' => array(0, 0), 'loose' => array(10, 30), 'normal' => array(5, 15),
                'strict' => array(3, 60), 'paranoid' => array(2, 180),
            );
            $mode = (string)post_val('protect_mode');
            if ($mode === 'custom') {
                $pmax = max(1, min(50, (int)post_val('login_max_attempts')));
                $plock = max(1, min(1440, (int)post_val('login_lock_minutes')));
            } elseif (isset($presets[$mode])) {
                $pmax = $presets[$mode][0];
                $plock = $presets[$mode][1];
            } else {
                $pmax = 0;
                $plock = 0;
            }
            DB::update('users', array('login_max_attempts' => $pmax, 'login_lock_minutes' => $plock), 'id=:w_id', array('w_id' => $u['id']));
            audit('修改登录保护', '失败次数：' . ($pmax > 0 ? $pmax : '跟随默认') . '；锁定时长：' . ($plock > 0 ? $plock . ' 分钟' : '跟随默认'), 'user#' . $u['id']);
            $okMsg = t('登录保护已更新');
        } elseif ($act === 'password') {
            $old = (string)post_val('old_password');
            $new = (string)post_val('new_password');
            if ((string)$u['password'] === '') {
                $err = t('当前账号是第三方登录创建的，还没有本站密码；请先用「忘记密码」设置一个');
            } elseif (!Security::verify($old, $u['password'])) {
                $err = t('当前密码不正确');
            } elseif (mb_strlen($new) < 6) {
                $err = t('新密码至少 6 位');
            } elseif ($new !== (string)post_val('new_password2')) {
                $err = t('两次输入的新密码不一致');
            } else {
                DB::update('users', array('password' => Security::hash($new)), 'id=:w_id', array('w_id' => $u['id']));
                audit('修改密码', '用户 ' . $u['username'] . ' 修改了登录密码', 'user#' . $u['id']);
                $okMsg = t('密码已更新，下次请用新密码登录');
            }
        } elseif ($act === 'unbind') {
            $p = post_val('provider');
            if (!in_array($p, OAuth::$providers, true)) {
                $err = t('不支持的平台');
            } else {
                DB::delete('oauth_users', 'user_id=? AND provider=?', array($u['id'], $p));
                audit('解绑第三方', OAuth::label($p), 'user#' . $u['id']);
                $okMsg = t('已解绑 %s', array(OAuth::label($p)));
            }
        } elseif ($act === 'post_delete') {
            $pid = (int)post_val('id');
            $row = DB::one('SELECT * FROM ' . DB::table('posts') . ' WHERE id=? AND user_id=?', array($pid, $u['id']));
            if (!$row) {
                $err = t('只能删除自己的文章');
            } else {
                Uploader::handlePostDelete($pid);
                DB::delete('comments', 'post_id=?', array($pid));
                DB::delete('post_tags', 'post_id=?', array($pid));
                DB::delete('posts', 'id=?', array($pid));
                audit('删除自己的文章', '《' . $row['title'] . '》', 'post#' . $pid);
                Cache::flush();
                $okMsg = t('文章已删除');
            }
        } else {
            $err = t('未知操作');
        }
        flash($err !== '' ? 'error' : 'success', $err !== '' ? $err : $okMsg);
        redirect('/profile?tab=' . $tab);
    }

    $stats = array(
        'published' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('posts') . ' WHERE user_id=? AND type=? AND status=?', array($u['id'], 'post', 'publish')),
        'draft' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('posts') . ' WHERE user_id=? AND type=? AND status IN (?,?)', array($u['id'], 'post', 'draft', 'pending')),
        'views' => (int)DB::val('SELECT COALESCE(SUM(views),0) FROM ' . DB::table('posts') . ' WHERE user_id=? AND type=?', array($u['id'], 'post')),
        'likes' => (int)DB::val('SELECT COALESCE(SUM(likes),0) FROM ' . DB::table('posts') . ' WHERE user_id=? AND type=?', array($u['id'], 'post')),
        'comments' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' WHERE user_id=?', array($u['id'])),
    );
    $myPosts = DB::all('SELECT p.*, (SELECT COUNT(*) FROM ' . DB::table('comments') . ' cm WHERE cm.post_id=p.id) AS cmt
                        FROM ' . DB::table('posts') . ' p
                        WHERE p.user_id=? AND p.type=? ORDER BY p.id DESC LIMIT 100', array($u['id'], 'post'));
    $comments = DB::all('SELECT c.*, p.title, p.slug FROM ' . DB::table('comments') . ' c LEFT JOIN ' . DB::table('posts') . ' p ON p.id=c.post_id WHERE c.user_id=? ORDER BY c.id DESC LIMIT 50', array($u['id']));
    $bindings = DB::all('SELECT * FROM ' . DB::table('oauth_users') . ' WHERE user_id=?', array($u['id']));
    $addresses = Shop::addresses((int)$u['id']);
    $editAddress = null;
    if ($tab === 'addresses' && (int)get_val('edit') > 0) {
        $editAddress = Shop::address((int)get_val('edit'), (int)$u['id']);
    }
    Seo::title(t('个人中心'));
    Seo::$noindex = true;
    theme_view('profile', array(
        'user' => $u, 'tab' => $tab, 'stats' => $stats, 'myPosts' => $myPosts,
        'comments' => $comments, 'bindings' => $bindings, 'addresses' => $addresses, 'editAddress' => $editAddress,
        'writeEnable' => Auth::can('write') && (opt_bool('user_write_enable', true) || Auth::isAdmin()),
    ));
    exit;
}

/* ---------------- 第三方登录 ---------------- */
if (preg_match('#^/oauth/(qq|wechat|weibo)(/callback)?$#', $uri, $m)) {
    $p = $m[1];
    if (!OAuth::enabled($p)) {
        flash('error', t('%s 登录尚未配置', array(OAuth::label($p))));
        redirect('/login');
    }
    if (empty($m[2])) {
        header('Location: ' . OAuth::authUrl($p));
        exit;
    }
    if (!OAuth::checkState($p)) {
        flash('error', t('授权状态校验失败，请重新发起登录'));
        redirect('/login');
    }
    $code = get_val('code');
    if ($code === '') {
        flash('error', t('未获取到授权码，可能已取消授权'));
        redirect('/login');
    }
    $info = OAuth::fetchUser($p, $code);
    if (empty($info['ok'])) {
        flash('error', $info['msg']);
        redirect('/login');
    }
    $res = OAuth::bindOrLogin($p, $info);
    if (empty($res['ok'])) {
        flash('error', $res['msg']);
        redirect('/login');
    }
    flash('success', t('登录成功'));
    redirect('/');
}

/* ---------------- 评论提交 ---------------- */
if ($uri === '/comment' && is_post()) {
    $back = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : site_url('/');
    if (!Security::csrfCheck()) {
        flash('error', t('表单已过期，请刷新后重试'));
        redirect($back);
    }
    if (opt('comment_moderation', 'guest') === 'closed') {
        flash('error', t('本站已关闭评论'));
        redirect($back);
    }
    $postId = (int)post_val('post_id');
    $post = DB::one('SELECT * FROM ' . DB::table('posts') . ' WHERE id=? AND status=\'publish\' LIMIT 1', array($postId));
    if (!$post) {
        flash('error', t('文章不存在或已下线'));
        redirect($back);
    }
    if ((int)$post['allow_comment'] !== 1) {
        flash('error', t('该文章已关闭评论'));
        redirect($back);
    }
    if (post_val('hp') !== '' || post_val('js_token') === '') {
        flash('error', t('评论被识别为垃圾内容'));
        redirect($back);
    }
    // 游客评论验证码：与登录验证码分开配置；登录用户不重复验证
    if (!Auth::check() && opt_bool('comment_captcha', true) && !Security::captchaCheck(post_val('captcha'), '', true)) {
        flash('error', t('验证码错误或已过期，请重试'));
        redirect($back);
    }
    $interval = (int)opt('comment_interval', 30);
    if ($interval > 0 && Security::throttle('comment', 1, $interval) === false) {
        flash('error', t('评论太频繁，请 %d 秒后再试', array($interval)));
        redirect($back);
    }
    $content = Security::cleanHtml(post_val('content'), 'comment');
    $text = Security::plain($content);
    if (mb_strlen($text) < 2) {
        flash('error', t('评论内容太短'));
        redirect($back);
    }
    if (mb_strlen($text) > 2000) {
        flash('error', t('评论内容过长'));
        redirect($back);
    }
    $u = Auth::user();
    $author = $u ? ($u['nickname'] ? $u['nickname'] : $u['username']) : post_val('author');
    $email = $u ? $u['email'] : post_val('email');
    $author = Review::replace((string)$author);
    if (!$u && (mb_strlen($author) < 1 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
        flash('error', t('请填写昵称和有效邮箱'));
        redirect($back);
    }
    $status = 'approved';
    $mod = opt('comment_moderation', 'guest');
    if ($mod === 'all') {
        $status = 'pending';
    } elseif ($mod === 'guest' && !$u) {
        $status = 'pending';
    }
    $black = trim(opt('comment_keywords_blacklist', ''));
    if ($black !== '') {
        foreach (preg_split('/[\r\n,，]+/', $black) as $kw) {
            $kw = trim($kw);
            if ($kw !== '' && mb_stripos($text, $kw) !== false) {
                $status = 'spam';
                break;
            }
        }
    }
    if (mb_substr_count(strtolower($text), 'http') > 2) {
        $status = 'spam';
    }
    // 内容审查：命中敏感词按后台策略处理（替换 / 转待审 / 拒绝）
    $rv = Review::check($text);
    if (!$rv['ok']) {
        audit('评论被拦截', '文章《' . $post['title'] . '》；命中：' . implode('、', $rv['hits']), 'comment#0');
        flash('error', $rv['msg']);
        redirect($back);
    }
    if ($rv['hits']) {
        if (Review::action() === 'replace') {
            $content = Review::replace($content);
            $text = Security::plain($content);
        } else {
            $status = 'pending'; // 命中词一律进待审，人工确认后再展示
        }
        audit('评论待审', '命中敏感词：' . implode('、', $rv['hits']), 'comment#0');
    }
    $id = DB::insert('comments', array(
        'post_id' => $postId, 'user_id' => $u ? (int)$u['id'] : 0, 'parent_id' => (int)post_val('parent_id'),
        'author' => mb_substr($author, 0, 60), 'email' => mb_substr($email, 0, 120),
        'website' => mb_substr(post_val('website'), 0, 255), 'content' => $content,
        'ip' => Security::ip(), 'ua' => mb_substr(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 0, 255),
        'status' => $status, 'created_at' => date('Y-m-d H:i:s'),
    ));
    audit('提交评论', '文章《' . $post['title'] . '》；状态：' . $status . '；内容：' . mb_substr($text, 0, 100), 'comment#' . $id);
    flash($status === 'approved' ? 'success' : 'info', $status === 'approved' ? t('评论发布成功') : t('评论已提交，审核通过后展示'));
    redirect(post_url($post) . '#comments');
}

/* ---------------- 点赞接口 ---------------- */
if ($uri === '/api/captcha') {
    if (!opt_bool('login_captcha', true) && !opt_bool('comment_captcha', true)) {
        json_out(array('ok' => false, 'msg' => 'disabled'));
    }
    // 图形验证码：直接输出 PNG；算术题：返回新的题面 JSON。math=1 供后台登录强制取算术题
    if (get_val('math') !== '1' && (get_val('img') === '1' || Security::captchaType() === 'image')) {
        // 图片是二进制，必须丢掉页面缓冲，否则会被 sanitize_output 当成 HTML 处理导致图片损坏
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        Security::imagePng();
        exit;
    }
    json_out(array('ok' => true, 'q' => Security::captchaNew() . ' = ?'));
}

if ($uri === '/api/emailcode' && is_post()) {
    if (!Security::csrfCheck()) {
        json_out(array('ok' => false, 'msg' => t('页面已过期，请刷新后重试')), 403);
    }
    $purpose = in_array(post_val('purpose'), array('logout', 'reset', 'email'), true) ? post_val('purpose') : 'register';
    if ($purpose === 'email') {
        if (!Auth::check()) {
            json_out(array('ok' => false, 'msg' => t('请先登录')), 403);
        }
        $res = EmailCode::issue(post_val('email'), 'email');
        json_out(array('ok' => $res[0], 'msg' => $res[1]));
    }
    if ($purpose === 'logout' && !Auth::check()) {
        json_out(array('ok' => false, 'msg' => t('请先登录')), 403);
    }
    // 找回密码：不暴露邮箱是否注册过，统一返回"已发送"，未注册的静默丢弃
    if ($purpose === 'reset') {
        if (!opt_bool('email_verify_reset', true) || !Mailer::ready()) {
            json_out(array('ok' => false, 'msg' => t('本站暂未开启邮箱找回密码，请联系站长')));
        }
        $mail = strtolower(trim(post_val('email')));
        $exists = filter_var($mail, FILTER_VALIDATE_EMAIL)
            && DB::val('SELECT COUNT(*) FROM ' . DB::table('users') . ' WHERE email=?', array($mail)) > 0;
        if ($exists) {
            $res = EmailCode::issue($mail, 'reset');
            if (!$res[0] && strpos($res[1], '60 秒') === false) {
                json_out(array('ok' => false, 'msg' => $res[1]));
            }
        }
        json_out(array('ok' => true, 'msg' => t('如果该邮箱已注册，验证码已发送，请查收（含垃圾箱）')));
    }
    $res = EmailCode::issue(post_val('email'), $purpose);
    json_out(array('ok' => $res[0], 'msg' => $res[1]));
}

if ($uri === '/api/smscode' && is_post()) {
    if (!Security::csrfCheck()) {
        json_out(array('ok' => false, 'msg' => t('页面已过期，请刷新后重试')), 403);
    }
    $purpose = in_array(post_val('purpose'), array('login', 'register', 'reset'), true) ? post_val('purpose') : 'login';
    if ($purpose === 'login' && !opt_bool('sms_login_enable', false)) {
        json_out(array('ok' => false, 'msg' => t('本站未开启短信登录')));
    }
    if ($purpose === 'register' && !opt_bool('sms_register_enable', false)) {
        json_out(array('ok' => false, 'msg' => t('本站未开启手机号注册')));
    }
    if ($purpose === 'reset' && !opt_bool('sms_reset_enable', false)) {
        json_out(array('ok' => false, 'msg' => t('本站未开启手机号找回密码')));
    }
    $phone = Sms::normalize(post_val('phone'));
    if ($phone === '') {
        json_out(array('ok' => false, 'msg' => t('请输入正确的手机号')));
    }
    // 找回密码不暴露号码是否注册：未注册也返回「已发送」
    if ($purpose === 'reset') {
        if (Auth::findByPhone($phone)) {
            Sms::issue($phone, 'reset');
        }
        json_out(array('ok' => true, 'msg' => t('如果该手机号已注册，验证码已发送')));
    }
    $res = Sms::issue($phone, $purpose);
    json_out(array('ok' => $res[0], 'msg' => $res[1]));
}

if ($uri === '/api/like' && is_post()) {
    if (!Security::csrfCheck()) {
        json_out(array('ok' => false, 'msg' => t('校验失败')), 403);
    }
    $id = (int)post_val('id');
    DB::run('UPDATE ' . DB::table('posts') . ' SET likes=likes+1 WHERE id=?', array($id));
    json_out(array('ok' => true, 'likes' => (int)DB::val('SELECT likes FROM ' . DB::table('posts') . ' WHERE id=?', array($id))));
}

/* ---------------- 支付：发起、回调、返回 ---------------- */
if ($uri === '/pay/alipay') {
    $order = Shop::byNo((string)get_val('no'));
    if (!$order || !Pay::alipayReady() || !Shop::canView($order)) {
        http_response_code(404);
        exit(t('订单不存在或支付宝未启用'));
    }
    if ($order['status'] !== 'pending') {
        redirect('/order/' . $order['order_no']);
    }
    $url = Pay::alipayUrl($order);
    if ($url === '') {
        flash('error', t('支付宝下单失败，请检查密钥格式或联系站长'));
        redirect('/order/' . $order['order_no']);
    }
    header('Location: ' . $url);
    exit;
}

if ($uri === '/pay/wechat') {
    $order = Shop::byNo((string)get_val('no'));
    if (!$order || !Pay::wechatReady() || !Shop::canView($order)) {
        json_out(array('ok' => false, 'msg' => t('订单不存在或微信支付未启用')));
    }
    if ($order['status'] !== 'pending') {
        json_out(array('ok' => false, 'msg' => t('该订单已处理，无需重复支付')));
    }
    if (Security::throttle('pay_qr', 10, 60) === false) {
        json_out(array('ok' => false, 'msg' => t('请求太频繁，请稍后再试')));
    }
    $res = Pay::wechatNative($order);
    if (!$res[0]) {
        json_out(array('ok' => false, 'msg' => $res[2]));
    }
    json_out(array('ok' => true, 'code_url' => $res[1], 'amount' => number_format((float)$order['amount'], 2, '.', '')));
}

if ($uri === '/pay/return/alipay') {
    $no = preg_replace('/[^A-Za-z0-9]/', '', (string)get_val('out_trade_no'));
    if ($no !== '') {
        redirect('/order/' . $no);
    }
    redirect('/');
}

if ($uri === '/pay/notify/alipay' && is_post()) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $r = Pay::handleAlipayNotify($_POST);
    header('Content-Type: text/plain; charset=utf-8');
    echo $r;
    exit;
}

if ($uri === '/pay/notify/wechat' && is_post()) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $raw = file_get_contents('php://input');
    $r = Pay::handleWechatNotify((string)$raw);
    http_response_code($r[0]);
    header('Content-Type: text/plain; charset=utf-8');
    echo $r[1];
    exit;
}

/* ---------------- 下单与订单详情（轻量商城） ---------------- */
if ($uri === '/order' && is_post()) {
    if (!Shop::enabled()) {
        http_response_code(404);
        exit(t('商城未开启'));
    }
    if (!Security::csrfCheck()) {
        flash('error', t('表单已过期，请刷新重试'));
        redirect('/products');
    }
    if (Security::throttle('order', 8, 300) === false) {
        flash('error', t('下单过于频繁，请稍后再试'));
        redirect('/products');
    }
    $post = DB::one('SELECT * FROM ' . DB::table('posts') . ' WHERE id=? AND type=? AND status=?', array((int)post_val('post_id'), 'product', 'publish'));
    if (!$post) {
        flash('error', t('商品不存在或已下架'));
        redirect('/products');
    }
    $res = Shop::create($post, post_val('qty', 1), $_POST);
    if (!$res[0]) {
        flash('error', $res[1]);
        redirect(post_url($post) . '#buy');
    }
    // 登录用户勾选「保存到地址簿」且这次填的是新地址时，顺手存一份；保存失败不影响订单
    $__buyer = Auth::user();
    if ($__buyer && post_val('save_address') === '1' && (int)post_val('address_id') === 0) {
        // 下单表单只有一个完整地址字段，地址簿按「详细地址」保存
        $__addrInput = $_POST;
        $__addrInput['detail'] = isset($_POST['address']) ? (string)$_POST['address'] : '';
        $__addrInput['region'] = '';
        $__saved = Shop::saveAddress((int)$__buyer['id'], $__addrInput);
        if (empty($__saved[0])) {
            flash('info', t('订单已提交；地址未保存：%s', array(isset($__saved[1]) ? $__saved[1] : t('未知原因'))));
        }
    }
    $_SESSION['_order'] = $res[1];
    redirect('/order/' . $res[1]);
}

if (preg_match('#^/order/([A-Za-z0-9]+)$#', $uri, $m)) {
    $order = Shop::byNo($m[1]);
    // 订单含收货地址与手机号：不是本人 / 订单管理员 / 刚下单的会话，一律 404，不泄露存在性
    if (!$order || !Shop::canView($order)) {
        http_response_code(404);
        Seo::title(t('订单不存在'));
        theme_view('404', array());
        exit;
    }
    Seo::title(t('订单详情'));
    Seo::$noindex = true;
    // 订单含手机号与收货地址：禁止浏览器 / CDN 缓存，避免后退或共享设备泄露
    header('Cache-Control: no-store, private, max-age=0');
    header('X-Robots-Tag: noindex, nofollow', true);
    theme_view('order', array('order' => $order));
    exit;
}

/* ---------------- 文章详情 ---------------- */
$__perm = strip_permalink_suffix($uri);
$__permMatched = false;
$post = null;
if (preg_match('#^/post/(\d{4})/(\d{1,2})/([^/]+)$#', $__perm, $m)) {
    // 日期结构：/post/2026/12/hello
    $__permMatched = true;
    $post = find_post($m[3], 'post');
    if ($post && substr((string)$post['published_at'], 0, 7) !== sprintf('%04d-%02d', (int)$m[1], (int)$m[2])) {
        $post = null;
    }
} elseif (preg_match('#^/post/(\d+)-([^/]+)$#', $__perm, $m)) {
    // ID-别名结构：/post/12-hello
    $__permMatched = true;
    $post = find_post_by_id((int)$m[1]);
    if ($post && ($post['type'] !== 'post' || $post['slug'] !== $m[2])) {
        $post = null;
    }
} elseif (preg_match('#^/post/(\d+)$#', $__perm, $m)) {
    // 纯数字结构：/post/12
    $__permMatched = true;
    $post = find_post_by_id((int)$m[1]);
    if ($post && $post['type'] !== 'post') {
        $post = null;
    }
} elseif (preg_match('#^/post/([^/]+)$#', $__perm, $m)) {
    // 别名结构：/post/hello（换成其他结构后老链接依然能访问）
    $__permMatched = true;
    $post = find_post($m[1], 'post');
} elseif (preg_match('#^/page/([^/]+)$#', $__perm, $m)) {
    $__permMatched = true;
    $post = find_post($m[1], 'page');
} elseif (preg_match('#^/product/([^/]+)$#', $__perm, $m)) {
    $__permMatched = true;
    $post = find_post($m[1], 'product');
}

if ($__permMatched) {
    // 草稿 / 私密内容默认 404；只有作者本人或管理员带 ?preview=1 才能预览，避免预览链接被公开访问
    $__previewReq = isset($_GET['preview']) && (string)$_GET['preview'] === '1';
    $__previewOk = $__previewReq && $post && Auth::check()
        && (Auth::isAdmin() || (int)$post['user_id'] === (int)Auth::user()['id']);
    if (!$post || ($post['status'] !== 'publish' && !$__previewOk)) {
        $post = null;
    } elseif ($post) {
        if ($__previewOk && $post['status'] !== 'publish') {
            header('X-Robots-Tag: noindex, nofollow', true);
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            Seo::$noindex = true;
        }
        // 固定链接规范化：结构/后缀/别名有变化时 301 到唯一地址；预览不跳转，避免丢掉 ?preview=1
        $__canon = post_permalink_path($post);
        if (!$__previewOk && $uri !== $__canon) {
            header('Location: ' . site_url($__canon), true, 301);
            exit;
        }
    }
    if (!$post) {
        http_response_code(404);
        Seo::title(t('页面不存在'));
        Seo::$noindex = true;
        theme_view('404', array());
        exit;
    }
    // 文章加密：没解锁就只给密码框，正文一个字都不输出
    if (!empty($post['password'])) {
        $unlocked = !empty($_SESSION['_post_ok'][$post['id']]);
        if (!$unlocked) {
            $err = '';
            if (is_post()) {
                if (!Security::csrfCheck()) {
                    $err = t('表单已过期，请刷新重试');
                } elseif (Security::throttle('postpass', 10, 600) === false) {
                    $err = t('尝试过于频繁，请稍后再试');
                } elseif (Security::verify((string)post_val('post_pass'), $post['password'])) {
                    $_SESSION['_post_ok'][$post['id']] = 1;
                    audit('解锁加密文章', '《' . $post['title'] . '》', 'post#' . $post['id']);
                    redirect(post_url($post));
                } else {
                    $err = t('密码不正确');
                    audit('加密文章密码错误', '《' . $post['title'] . '》IP：' . Security::ip(), 'post#' . $post['id']);
                }
            }
            Seo::title($post['title']);
            Seo::$noindex = true;
            theme_view('password', array('post' => $post, 'error' => $err));
            exit;
        }
    }
    if ($post['type'] === 'post' && !$__previewOk) {
        // 浏览量即时写库，保证安装后第一篇文章的浏览数就会增长
        bump_views($post['id']);
        // 收录推送兜底：访客首次访问该文时补推一次；先 flush 输出再推送，不拖慢页面
        if (opt_bool('push_on_view', false) && opt_bool('push_enable', false)) {
            $__push = post_url($post);
            $__hash = $post['updated_at'];
            register_shutdown_function(function () use ($__push, $__hash) {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                Pusher::pushUrl($__push, $__hash);
            });
        }
    }
    Seo::title(Seo::pick($post['seo_title'], $post['title']));
    Seo::$desc = (string)$post['seo_description'] !== '' ? $post['seo_description'] : excerpt($post, 160);
    $tags = post_tags($post['id']);
    $kw = array();
    foreach ($tags as $tg) {
        $kw[] = $tg['name'];
    }
    Seo::$keywords = (string)$post['seo_keywords'] !== '' ? $post['seo_keywords'] : implode(',', $kw);
    Seo::$canonical = (string)$post['canonical'] !== '' ? $post['canonical'] : post_url($post);
    Seo::$type = $post['type'] === 'post' ? 'article' : 'website';
    Seo::$image = $post['cover'];
    Seo::$published = $post['published_at'];
    Seo::$updated = $post['updated_at'];
    if (opt_bool('seo_jsonld')) {
        Seo::$schema = array(
            '@context' => 'https://schema.org',
            '@type' => $post['type'] === 'product' ? 'Product' : 'BlogPosting',
            'headline' => $post['title'],
            'description' => Seo::$desc,
            'image' => $post['cover'] ? upload_url($post['cover']) : '',
            'datePublished' => $post['published_at'] ? date('c', strtotime($post['published_at'])) : '',
            'dateModified' => $post['updated_at'] ? date('c', strtotime($post['updated_at'])) : '',
            'author' => array_filter(array(
                '@type' => 'Person',
                'name' => $post['nickname'] ? $post['nickname'] : $post['username'],
                'url' => !empty($post['user_id']) ? author_url((int)$post['user_id']) : '',
            )),
            'publisher' => array('@type' => 'Organization', 'name' => opt('site_name')),
            'mainEntityOfPage' => array('@type' => 'WebPage', '@id' => Seo::$canonical),
        );
    }
    if ($post['type'] === 'page') {
        theme_view('page', array('post' => $post, 'preview' => $__previewOk && $post['status'] !== 'publish'));
        exit;
    }
    if ($post['type'] === 'product') {
        // 登录用户的下单表单会带出自己的地址簿，不能进公共缓存 / 浏览器缓存
        if (Auth::check()) {
            header('Cache-Control: no-store, private, max-age=0');
        }
        theme_view('product-single', array('post' => $post, 'preview' => $__previewOk && $post['status'] !== 'publish'));
        exit;
    }
    $prev = DB::one('SELECT * FROM ' . DB::table('posts') . ' WHERE type=\'post\' AND status=\'publish\' AND published_at<? ORDER BY published_at DESC LIMIT 1', array($post['published_at']));
    $next = DB::one('SELECT * FROM ' . DB::table('posts') . ' WHERE type=\'post\' AND status=\'publish\' AND published_at>? ORDER BY published_at ASC LIMIT 1', array($post['published_at']));
    $comments = DB::all('SELECT c.*, u.role AS user_role FROM ' . DB::table('comments') . ' c LEFT JOIN ' . DB::table('users') . ' u ON u.id=c.user_id WHERE c.post_id=? AND c.status=\'approved\' ORDER BY c.id ASC LIMIT 500', array($post['id']));
    theme_view('single', array(
        'post' => $post, 'tags' => $tags, 'prev' => $prev, 'next' => $next,
        'comments' => $comments, 'related' => related_posts($post, 4),
        'preview' => $__previewOk && $post['status'] !== 'publish',
    ));
    exit;
}

/* ---------------- 归档 / 标签 / 搜索 / 产品 ---------------- */
/* ---------------- 归档 / 标签 / 友链 ---------------- */
if ($uri === '/archives' && opt_bool('archives_enable', true)) {
    $rows = DB::all('SELECT id, title, slug, type, published_at FROM ' . DB::table('posts') . "
        WHERE status='publish' AND type='post' AND published_at IS NOT NULL ORDER BY published_at DESC LIMIT 500");
    $groups = array();
    foreach ($rows as $r) {
        $y = date('Y', strtotime($r['published_at']));
        $m = date('n', strtotime($r['published_at']));
        $groups[$y][$m][] = $r;
    }
    Seo::title(t('文章归档'));
    Seo::$desc = t('%s 的全部文章归档，按年月整理', array(opt('site_name')));
    theme_view('archives', array('groups' => $groups, 'total' => count($rows)));
    exit;
}

if ($uri === '/tags' && opt_bool('tags_enable', true)) {
    $tags = get_tags(200);
    Seo::title(t('标签云'));
    Seo::$desc = t('%s 的全部标签，按文章数量排序', array(opt('site_name')));
    theme_view('tags', array('tags' => $tags));
    exit;
}

if ($uri === '/links' && opt_bool('links_enable', true)) {
    $__lw = 'status=1';
    if (opt_bool('links_require_backlink') && has_col('links', 'backlink')) {
        $__lw .= ' AND backlink=1';
    }
    $links = DB::all('SELECT * FROM ' . DB::table('links') . ' WHERE ' . $__lw . ' ORDER BY sort ASC, id ASC');
    Seo::title(t('友情链接'));
    Seo::$desc = t('与 %s 交换友链的站点', array(opt('site_name')));
    theme_view('links', array('links' => $links));
    exit;
}

if ($uri === '/cookie-policy') {
    Seo::title(t('Cookie 政策'));
    Seo::$desc = t('%s 的 Cookie 使用说明、必要 Cookie 清单与撤回方式', array(opt('site_name')));
    theme_view('cookie-policy');
    exit;
}

if ($uri === '/products') {
    $total = count_posts(array('type' => 'product'));
    $per = (int)opt('posts_per_page', 10);
    $list = get_posts(array('type' => 'product', 'limit' => $per, 'offset' => ($page - 1) * $per, 'orderby' => 'p.is_top DESC, p.id DESC'));
    Seo::title(t('产品中心'));
    Seo::$desc = opt('site_name') . ' ' . t('产品展示与解决方案');
    theme_view('product-list', array('posts' => $list, 'total' => $total, 'page' => $page, 'per' => $per, 'base' => site_url('/products')));
    exit;
}
if (preg_match('#^/tag/([^/]+)$#', $uri, $m)) {
    $tag = DB::one('SELECT * FROM ' . DB::table('tags') . ' WHERE slug=? LIMIT 1', array($m[1]));
    if (!$tag) {
        http_response_code(404);
        Seo::title(t('标签不存在'));
        Seo::$noindex = true;
        theme_view('404', array());
        exit;
    }
    $per = (int)opt('posts_per_page', 10);
    $total = count_posts(array('tag' => $tag['slug']));
    $list = get_posts(array('tag' => $tag['slug'], 'limit' => $per, 'offset' => ($page - 1) * $per));
    Seo::title(t('标签：%s', array($tag['name'])));
    Seo::$desc = t('关于 %s 的全部文章', array($tag['name']));
    theme_view('archive', array('posts' => $list, 'title' => '#' . $tag['name'], 'desc' => '', 'total' => $total, 'page' => $page, 'per' => $per, 'base' => tag_url($tag), 'kind' => 'tag'));
    exit;
}
if ($uri === '/search') {
    $kw = get_val('q');
    $per = (int)opt('posts_per_page', 10);
    $searchNotice = '';
    $searchMax = max(1, min(60, (int)opt('search_rate_max', 10)));
    $searchWindow = max(10, min(3600, (int)opt('search_rate_window', 60)));
    // 只限制真正提交了关键词的第一页搜索；分页不重复计数，避免正常翻页被误伤
    if ($kw !== '' && $page <= 1 && Security::throttle('search', $searchMax, $searchWindow) === false) {
        $wait = Security::throttleWait('search', $searchWindow);
        $searchNotice = t('搜索有点频繁，请 %d 秒后再试。', array(max(1, $wait)));
        $total = 0;
        $list = array();
    } else {
        $total = $kw === '' ? 0 : count_posts(array('keyword' => $kw));
        $list = $kw === '' ? array() : get_posts(array('keyword' => $kw, 'limit' => $per, 'offset' => ($page - 1) * $per));
    }
    Seo::title(t('搜索：%s', array($kw)));
    Seo::$noindex = true;
    theme_view('search', array('posts' => $list, 'keyword' => $kw, 'total' => $total, 'page' => $page, 'per' => $per, 'notice' => $searchNotice, 'base' => site_url('/search?q=' . urlencode($kw))));
    exit;
}
if (preg_match('#^/(?:author|user|u)/(\d+)$#', $uri, $m)) {
    $author = DB::one('SELECT id,username,nickname,avatar,email,bio,website,role,created_at FROM ' . DB::table('users') . ' WHERE id=? AND status=1 LIMIT 1', array((int)$m[1]));
    if (!$author) {
        http_response_code(404);
        Seo::title(t('用户不存在'));
        Seo::$noindex = true;
        theme_view('404', array());
        exit;
    }
    $per = (int)opt('posts_per_page', 10);
    $total = count_posts(array('author' => $author['id']));
    $list = get_posts(array('author' => $author['id'], 'limit' => $per, 'offset' => ($page - 1) * $per));
    $stats = array(
        'posts' => $total,
        'views' => (int)DB::val('SELECT COALESCE(SUM(views),0) FROM ' . DB::table('posts') . ' WHERE user_id=? AND type=? AND status=?', array($author['id'], 'post', 'publish')),
        'comments' => (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' c INNER JOIN ' . DB::table('posts') . ' p ON p.id=c.post_id WHERE p.user_id=? AND c.status=?', array($author['id'], 'approved')),
    );
    $authorTags = DB::all('SELECT t.id,t.name,t.slug,COUNT(*) AS cnt FROM ' . DB::table('post_tags') . ' pt INNER JOIN ' . DB::table('tags') . ' t ON t.id=pt.tag_id INNER JOIN ' . DB::table('posts') . ' p ON p.id=pt.post_id WHERE p.user_id=? AND p.type=? AND p.status=? GROUP BY t.id,t.name,t.slug ORDER BY cnt DESC,t.id ASC LIMIT 12', array($author['id'], 'post', 'publish'));
    Seo::title(t('%s 的个人主页', array($author['nickname'] ? $author['nickname'] : $author['username'])));
    Seo::$desc = trim((string)$author['bio']) !== '' ? $author['bio'] : t('%s 在 %s 发布的文章、阅读与评论数据', array($author['nickname'] ? $author['nickname'] : $author['username'], opt('site_name')));
    Seo::$canonical = author_url($author);
    Seo::$type = 'profile';
    theme_view('author', array(
        'posts' => $list, 'author' => $author, 'stats' => $stats, 'total' => $total,
        'page' => $page, 'per' => $per, 'kind' => 'author',
        'authorTags' => $authorTags,
        'isSelf' => Auth::check() && (int)Auth::user()['id'] === (int)$author['id'],
    ));
    exit;
}

/* ---------------- 首页 ---------------- */
if ($uri === '/' || $uri === '/index.php') {
    $per = (int)opt('posts_per_page', 10);
    $total = count_posts();
    $list = get_posts(array('limit' => $per, 'offset' => ($page - 1) * $per));
    $top = get_posts(array('limit' => 3, 'orderby' => 'p.is_top DESC, p.views DESC'));
    Seo::title(Seo::clean(opt('seo_home_title', '')));
    Seo::$desc = opt('seo_home_desc', '') !== '' ? opt('seo_home_desc') : opt('site_description');
    Seo::$keywords = opt('seo_home_keywords', '');
    Seo::$canonical = $page > 1 ? site_url('/?page=' . $page) : site_url('/');
    if (opt_bool('seo_jsonld')) {
        Seo::$schema = array(
            '@context' => 'https://schema.org', '@type' => 'WebSite',
            'name' => opt('site_name'), 'url' => site_url('/'),
            'potentialAction' => array(
                '@type' => 'SearchAction',
                'target' => site_url('/search?q={q}'),
                'query-input' => 'required name=q',
            ),
        );
    }
    theme_view('index', array('posts' => $list, 'top' => $top, 'total' => $total, 'page' => $page, 'per' => $per));
    exit;
}

http_response_code(404);
Seo::title(t('页面不存在'));
Seo::$noindex = true;
theme_view('404', array());
