<?php
/**
 * 岚序 - 公共函数库
 */
function config($key = null, $default = null)
{
    global $CONFIG;
    if ($key === null) {
        return $CONFIG;
    }
    $parts = explode('.', $key);
    $v = $CONFIG;
    foreach ($parts as $p) {
        if (!is_array($v) || !array_key_exists($p, $v)) {
            return $default;
        }
        $v = $v[$p];
    }
    return $v;
}

function e($str)
{
    return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function opt($key, $default = '')
{
    global $OPTIONS;
    if (!isset($OPTIONS)) {
        $OPTIONS = array();
        if (DB::pdo()) {
            try {
                foreach (DB::all('SELECT k,v FROM ' . DB::table('options')) as $r) {
                    $OPTIONS[$r['k']] = $r['v'];
                }
            } catch (Exception $e) {
                $OPTIONS = array();
            }
        }
    }
    return array_key_exists($key, $OPTIONS) && $OPTIONS[$key] !== null ? $OPTIONS[$key] : $default;
}

function opt_set($key, $value)
{
    global $OPTIONS;
    $OPTIONS[$key] = $value;
    DB::run('REPLACE INTO ' . DB::table('options') . ' (`k`,`v`) VALUES (?,?)', array($key, $value));
}

function opt_bool($key, $default = false)
{
    $v = opt($key, $default ? '1' : '0');
    return $v === '1' || $v === 1 || $v === true;
}

function t($str, $args = array())
{
    static $dict = null;
    if ($dict === null) {
        $dict = array();
        $file = ROOT . '/lang/' . locale() . '.php';
        if (locale() !== 'zh-cn' && is_file($file)) {
            $dict = include $file;
            if (!is_array($dict)) {
                $dict = array();
            }
        }
    }
    $out = isset($dict[$str]) ? $dict[$str] : null;
    if ($out === null || trim((string)$out) === '') {
        try {
            $out = class_exists('Translator') ? Translator::fallback($str) : $str;
        } catch (Throwable $e) {
            // 翻译服务、缓存或数据库异常都不能影响页面本身
            $out = $str;
        }
    }
    if (!empty($args)) {
        $out = vsprintf($out, $args);
    }
    return $out;
}

/** Cookie 政策默认正文：后台留空时使用，也可在后台直接改写 */
function cookie_policy_default_text()
{
    $parts = array();
    $parts[] = t('欢迎阅读本站的 Cookie 政策。本站是一个以文章阅读为主的个人站点，只使用维持网站正常运行所必需的 Cookie 和少量偏好设置，不用它们做广告画像，也不会把数据出售给第三方。');
    $parts[] = t('必要 Cookie 用于保持登录状态、防止表单被伪造、记住你选择的中文 / English，以及让在线客服在同一次咨询中保持连续。没有这些 Cookie，登录、评论、投稿和客服留言都无法正常工作。');
    $parts[] = t('偏好设置（例如暗色模式、省流模式）保存在浏览器本地存储中，不会随每次请求发送到服务器。你可以随时在浏览器设置里清除，不会影响文章阅读。');
    $parts[] = t('本站可能通过 Cravatar / Gravatar 等头像服务加载评论头像，请求时你的 IP 与浏览器信息会发送给对应服务商；如果你在后台关闭了头像，或只使用本地默认头像，就不会产生这类请求。本站目前没有接入广告画像或第三方统计脚本。');
    $parts[] = t('你可以点击下方按钮接受全部或仅必要 Cookie，也可以随时撤回选择。撤回后不会影响继续阅读，只会重置语言、主题、客服会话等偏好。若对本政策有疑问，可通过页脚邮箱或右下角在线客服联系站长。');
    return implode("\n\n", $parts);
}

/** 页脚站点地图入口文字（后台可改） */
function footer_sitemap_label()
{
    $v = trim((string)opt('footer_sitemap_label', '网站地图'));
    return $v !== '' ? $v : t('网站地图');
}

/** 页脚 RSS 入口文字（后台可改） */
function footer_rss_label()
{
    $v = trim((string)opt('footer_rss_label', 'RSS 订阅'));
    return $v !== '' ? $v : t('RSS 订阅');
}

/** 页脚版权文案：支持 {year} / {site} 占位符，留空则显示基本版权 */
function footer_copyright_text()
{
    $v = trim((string)opt('footer_copyright', '© {year} {site}. 保留所有权利'));
    if ($v === '') {
        $v = '© {year} {site}. 保留所有权利';
    }
    return str_replace(array('{year}', '{site}'), array(date('Y'), (string)opt('site_name')), $v);
}

/** 隐私政策默认正文（后台可编辑；纯文本，前台按段落渲染） */
function privacy_policy_default_text()
{
    return "一、这份政策管什么\n"
        . "本政策适用于本站的页面浏览、账号注册与登录、评论、投稿、私信、在线客服、附件上传和商城下单等全部功能。我们按「最少够用」的原则收集信息：能匿名浏览就不要求登录，能不收集就不收集。\n\n"
        . "二、我们会收集哪些信息\n"
        . "账号信息：用户名、昵称、邮箱、加密后的密码、头像、个人简介、个人主页地址，以及你主动绑定的第三方账号标识。密码只保存不可逆的哈希值，任何人（包括站长）都无法看到明文。\n"
        . "内容信息：你发布的文章、页面、产品、评论、私信、客服留言、上传的图片与附件，以及发布时间、修改时间、审核状态。\n"
        . "互动与安全信息：登录时间、最后登录 IP、浏览器与设备类型、失败登录记录、评论与私信的发送频率、你拉黑或举报的对象。这些信息用于防撞库、防刷屏、处理纠纷和追溯异常操作。\n"
        . "支付与订单信息：下单时保存订单号、商品、金额、收货信息与你填写的联系方式。支付由支付宝或微信支付完成，本站不保存你的银行卡号、支付密码或完整支付凭证。\n\n"
        . "三、我们如何使用这些信息\n"
        . "用于完成登录、评论、投稿、私信、客服回复、订单履约等你要用的功能；用于内容审核、反垃圾、防攻击和故障排查；用于在你同意的前提下发送评论回复、登录异常等必要通知。我们不会把你的邮箱、手机号或浏览记录卖给第三方，也不会用站内数据做跨站广告画像。\n\n"
        . "四、Cookie 与本地存储\n"
        . "必要的 Cookie 用于保持登录状态、记住语言与省流偏好、保存客服会话、防止 CSRF 攻击。选择「仅必要」后，非必要统计脚本不会启动；关闭必要 Cookie 可能导致无法登录或评论。你随时可以在浏览器设置里清除本站 Cookie，也可以在 Cookie 政策页撤回选择。\n\n"
        . "五、第三方登录与外部服务\n"
        . "如果你选择 QQ、微信、微博、GitHub、Gitee 等第三方登录，对应平台会按其隐私政策处理你的授权信息，本站只接收用于识别账号的必要字段（如平台用户标识、昵称、头像）。使用对象存储、短信、邮件、地图或支付服务时，相关服务商也会处理完成该功能所必需的信息。\n\n"
        . "六、保存多久、存在哪里\n"
        . "账号信息在账号存续期间保存；登录日志与安全审计按后台配置的期限保存；评论、私信与订单在内容或交易存续期间保存。注销账号后，我们会在合理期限内删除或匿名化处理个人信息，法律法规要求继续留存的（如交易记录、网络安全日志）除外。本站服务器与数据库部署在中国大陆境内。若后台启用 Gravatar 等境外头像源，你的浏览器会直接向该服务请求头像图片，这不涉及账号密码；站长可以在后台切换为本地头像或国内镜像源。\n\n"
        . "七、我们会不会共享或公开\n"
        . "除以下情况外，我们不会向第三方提供你的个人信息：取得你的明确同意；为完成你主动使用的功能而必须交给服务商；依据法律法规、司法机关或监管部门的强制要求；为保护本站、其他用户或公众的人身财产安全所必需。你的公开文章、昵称、头像、个人主页会被其他访客看到，这是博客功能本身的一部分。\n\n"
        . "八、你的权利\n"
        . "你可以随时在个人中心查看和修改昵称、简介、头像、邮箱，删除自己的文章、评论与私信，解除第三方账号绑定，或申请注销账号。你也可以要求我们更正错误信息、导出你的账号资料、限制或拒绝某些信息处理。我们会在收到请求并核实身份后尽快处理；涉及他人权益、法律义务或正在处理的纠纷时，可能无法立即删除。\n\n"
        . "九、我们怎么保护信息\n"
        . "本站使用 HTTPS、密码哈希、CSRF 防护、登录失败锁定、滑动验证、敏感词与频率限制、最小权限后台等措施保护数据。但互联网没有绝对安全，若发生可能影响你权益的数据泄露，我们会尽快通过站内公告或邮件告知影响范围、已采取的措施和你可做的防护。\n\n"
        . "十、未成年人\n"
        . "本站不面向 14 周岁以下儿童提供注册服务。若你是未成年人，请在监护人同意和指导下使用；监护人发现未成年人未经同意提交了个人信息，可以联系我们删除。\n\n"
        . "十一、政策更新\n"
        . "功能或法规变化时，我们可能更新本政策，并在本页标注更新时间。涉及收集范围、使用目的或共享对象的重大变化，我们会用显著方式提示；继续使用前你可以重新阅读并选择。\n\n"
        . "十二、联系我们\n"
        . "如对本政策有疑问、想行使上述权利或投诉个人信息处理问题，请通过页脚「关于本站」中的联系邮箱与站长联系。我们会在 15 个工作日内答复；对答复不满意，你可以向当地网信、市场监管等监管部门反映。";
}

function footer_quick_links()
{
    $raw = trim((string)opt('footer_quick_links', ''));
    if ($raw === '') {
        return array();
    }
    $out = array();
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '|') === false) {
            continue;
        }
        list($name, $url) = array_map('trim', explode('|', $line, 2));
        if ($name === '' || $url === '') {
            continue;
        }
        $out[] = array('name' => $name, 'url' => preg_match('#^(https?:)?//#i', $url) ? $url : site_url($url));
    }
    return $out;
}

/** 页脚友链：取已启用站点（手动展示位，不参与回链过滤），最多显示 limit 条 */
function footer_friend_links($limit = 16)
{
    static $memo = array();
    $limit = max(1, min(50, (int)$limit));
    if (isset($memo[$limit])) {
        return $memo[$limit];
    }
    if (!has_table('links')) {
        return $memo[$limit] = array();
    }
    // 页脚友链是站长手动挑选的展示位，不受「回链检测」影响；关闭状态仍会隐藏
    $where = 'status=1';
    try {
        $memo[$limit] = DB::all('SELECT id,name,url,logo FROM ' . DB::table('links') . ' WHERE ' . $where . ' ORDER BY sort ASC, id DESC LIMIT ' . $limit);
    } catch (Exception $e) {
        $memo[$limit] = array();
    }
    return $memo[$limit];
}

/** 分享平台可选项（后台勾选、前台按顺序显示） */
function share_platform_options()
{
    return array(
        'weibo' => t('微博'),
        'qq' => t('QQ'),
        'wechat' => t('微信'),
        'qzone' => t('QQ空间'),
        'douban' => t('豆瓣'),
        'copy' => t('复制链接'),
    );
}

/** 当前启用的分享平台；显式留空表示一个都不显示 */
function share_platforms()
{
    $allow = array_keys(share_platform_options());
    $raw = trim((string)opt('share_platforms', 'weibo,qq,wechat,qzone,copy'));
    if ($raw === '') {
        return array();
    }
    $out = array();
    foreach (explode(',', $raw) as $p) {
        $p = trim($p);
        if ($p !== '' && in_array($p, $allow, true) && !in_array($p, $out, true)) {
            $out[] = $p;
        }
    }
    return $out;
}

function share_url($platform, $url, $title = '')
{
    $u = rawurlencode($url);
    $t = rawurlencode($title);
    switch ($platform) {
        case 'weibo':
            return 'https://service.weibo.com/share/share.php?url=' . $u . '&title=' . $t;
        case 'qq':
            return 'https://connect.qq.com/widget/shareqq/index.html?url=' . $u . '&title=' . $t;
        case 'qzone':
            return 'https://sns.qzone.qq.com/cgi-bin/qzshare/cgi_qzshare_onekey?url=' . $u . '&title=' . $t;
        case 'douban':
            return 'https://sharet.douban.com/share?url=' . $u . '&title=' . $t;
    }
    return '';
}

/** 分享图标：内联 SVG，不依赖外部图标库或字体 */
function share_icon($platform)
{
    $open = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false">';
    switch ($platform) {
        case 'weibo':
            return $open . '<path fill="currentColor" d="M12 5c-4.7 0-8.4 2.7-8.4 6 0 2.9 3.2 5.2 7.3 5.8l-1.1 2.3 2.8-1.3c1.6.4 3.4.2 5-.4 2.9-1 4.8-3.3 4.8-5.9C22.4 8 17.8 5 12 5Zm-3.4 9.2c-2 0-3.6-.9-3.6-2.4 0-1.6 1.9-3.2 4.2-3.2 2 0 3.4 1 3.4 2.4 0 1.6-1.8 3.2-4 3.2Z"/><circle cx="10.2" cy="11.8" r="1.1" fill="#fff"/><path stroke="currentColor" stroke-width="1.7" stroke-linecap="round" d="M17.6 9.3a4.7 4.7 0 0 0-3.2-1.6M18.7 6.6a7.5 7.5 0 0 0-5.2-2.3"/>' . '</svg>';
        case 'qq':
            return $open . '<path fill="currentColor" d="M12 3.8c-2.4 0-4.2 1.9-4.2 4.4 0 .8.1 1.5.4 2.1-1.5 1.8-2.6 3.7-2.6 5.2 0 1.4 1.3 1.8 2.3 1.8.5 0 1.1-.1 1.6-.3.7.7 1.5 1.1 2.5 1.1s1.8-.4 2.5-1.1c.5.2 1 .3 1.6.3 1 0 2.3-.4 2.3-1.8 0-1.5-1.1-3.4-2.6-5.2.3-.6.4-1.3.4-2.1 0-2.5-1.8-4.4-4.2-4.4Z"/><circle cx="10.2" cy="8.2" r=".9" fill="#fff"/><circle cx="13.8" cy="8.2" r=".9" fill="#fff"/><path d="M10.4 10.4c.9.6 2.3.6 3.2 0" fill="none" stroke="#fff" stroke-width="1.1" stroke-linecap="round"/>' . '</svg>';
        case 'wechat':
            return $open . '<path fill="currentColor" d="M10.4 4.3c-3.8 0-6.8 2.4-6.8 5.4 0 1.7 1 3.2 2.6 4.2l-.7 2.1 2.5-1.2c.7.2 1.5.3 2.4.3.2 0 .4 0 .7-.1-.2-.5-.3-1.1-.3-1.7 0-2.8 2.6-5 5.9-5 .3 0 .6 0 .9.1-.8-2.4-3.5-4.1-6.7-4.1Z"/><path fill="currentColor" d="M20.4 10.7c0-2.4-2.2-4.3-4.9-4.3s-4.9 1.9-4.9 4.3 2.2 4.3 4.9 4.3c.6 0 1.2-.1 1.8-.3l1.9.9-.5-1.6c1.1-.8 1.7-2 1.7-3.3Z"/><circle cx="8.3" cy="8.3" r=".8" fill="#fff"/><circle cx="12.3" cy="8.3" r=".8" fill="#fff"/><circle cx="14.1" cy="10.3" r=".6" fill="#fff"/><circle cx="18.1" cy="10.3" r=".6" fill="#fff"/>' . '</svg>';
        case 'qzone':
            return $open . '<path fill="currentColor" d="m12 2.8 2.8 5.8 6.4.9-4.6 4.5 1.1 6.4L12 17.4l-5.7 3 1.1-6.4-4.6-4.5 6.4-.9L12 2.8Z"/>' . '</svg>';
        case 'douban':
            return $open . '<rect x="4" y="4" width="16" height="4" rx="1" fill="currentColor"/><rect x="4" y="10" width="16" height="4" rx="1" fill="currentColor"/><rect x="4" y="16" width="16" height="4" rx="1" fill="currentColor"/>' . '</svg>';
        case 'copy':
            return $open . '<path d="M9.5 8.5h7a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2h-7a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2Z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M15.5 8.5V7a2 2 0 0 0-2-2h-6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h1" fill="none" stroke="currentColor" stroke-width="1.8"/>' . '</svg>';
    }
    return '';
}

/** 侧栏模块可选项 */
function sidebar_widget_options()
{
    return array(
        'about' => t('站点介绍 / 作者卡'),
        'ad' => t('侧栏广告位'),
        'hot' => t('热门文章'),
        'tags' => t('标签云'),
        'links' => t('友情链接'),
        'siteinfo' => t('站点信息'),
        'custom' => t('自定义 HTML'),
    );
}

/** 当前页面类型：blog（首页/列表/归档）或 detail（文章、独立页面、产品详情） */
function view_context()
{
    $ctx = isset($GLOBALS['__view_context']) ? (string)$GLOBALS['__view_context'] : '';
    if ($ctx === 'detail' || $ctx === 'blog') {
        return $ctx;
    }
    return isset($GLOBALS['post']['type']) && in_array($GLOBALS['post']['type'], array('post', 'page', 'product'), true)
        ? 'detail' : 'blog';
}

/** 当前启用的侧栏模块；留空表示整个侧栏不输出 */
function sidebar_widgets($context = null)
{
    if ($context === null) {
        $context = view_context();
    }
    $key = $context === 'detail' ? 'sidebar_widgets_post' : 'sidebar_widgets';
    $fallback = 'about,ad,hot,tags,links,siteinfo';
    $raw = trim((string)opt($key, $context === 'detail' ? (string)opt('sidebar_widgets', $fallback) : $fallback));
    if ($raw === '') {
        return array();
    }
    $allow = array_keys(sidebar_widget_options());
    $out = array();
    foreach (explode(',', $raw) as $k) {
        $k = trim($k);
        if ($k === '' || !in_array($k, $allow, true) || in_array($k, $out, true)) {
            continue;
        }
        // 没有实际内容的模块不进入侧栏，避免出现空卡片和空侧栏占位
        if ($k === 'links' && !opt_bool('links_sidebar_enable', true)) {
            continue;
        }
        if ($k === 'siteinfo' && !(
            opt_bool('footer_show_sitemap', true)
            || (opt_bool('rss_enable', true) && opt_bool('footer_show_rss', true))
            || trim((string)opt('site_icp', '')) !== ''
        )) {
            continue;
        }
        if ($k === 'custom' && trim((string)opt($context === 'detail' ? 'sidebar_post_custom_html' : 'sidebar_custom_html', '')) === '') {
            continue;
        }
        $out[] = $k;
    }
    return $out;
}

function sidebar_widget_on($key, $context = null)
{
    return in_array($key, sidebar_widgets($context), true);
}

/** 已上传的滑动验证背景路径（新图库优先，兼容旧 5 个槽位；自动去重） */
function captcha_bg_paths()
{
    $paths = array();
    $raw = trim((string)opt('captcha_bgs', ''));
    if ($raw !== '') {
        $list = json_decode($raw, true);
        if (is_array($list)) {
            foreach ($list as $p) {
                $p = ltrim(trim((string)$p), '/');
                if ($p !== '' && !preg_match('#(^|/)\.\.(/|$)#', $p)) {
                    $paths[] = $p;
                }
            }
        }
    }
    foreach (array('captcha_bg', 'captcha_bg_2', 'captcha_bg_3', 'captcha_bg_4', 'captcha_bg_5') as $k) {
        $p = ltrim(trim((string)opt($k, '')), '/');
        if ($p !== '' && !preg_match('#(^|/)\.\.(/|$)#', $p)) {
            $paths[] = $p;
        }
    }
    return array_values(array_unique($paths));
}

/** 滑动验证内置背景（未上传自定义图时随机使用） */
function captcha_default_bgs()
{
    return array(
        asset('/assets/img/captcha/bg-1.svg'),
        asset('/assets/img/captcha/bg-2.svg'),
        asset('/assets/img/captcha/bg-3.svg'),
        asset('/assets/img/captcha/bg-4.svg'),
        asset('/assets/img/captcha/bg-5.svg'),
    );
}

function locale()
{
    static $locale = null;
    if ($locale !== null) {
        return $locale;
    }
    $allow = array('zh-cn', 'en');
    if (isset($_GET['lang']) && in_array($_GET['lang'], $allow, true)) {
        $locale = $_GET['lang'];
        setcookie('my_lang', $locale, time() + 86400 * 180, '/');
    } elseif (isset($_COOKIE['my_lang']) && in_array($_COOKIE['my_lang'], $allow, true)) {
        $locale = $_COOKIE['my_lang'];
    } else {
        $locale = opt('default_locale', 'zh-cn') === 'en' ? 'en' : 'zh-cn';
    }
    return $locale;
}

function site_url($path = '')
{
    $base = rtrim(opt('site_url', ''), '/');
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $base = $scheme . '://' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost');
    }
    if ($path === '' || $path === '/') {
        return $base . '/';
    }
    $p = '/' . ltrim($path, '/');
    // 伪静态关闭时，前台内容链接自动带上 index.php，保证「没配置 rewrite 也能正常访问」
    if (opt('url_rewrite', '1') !== '1' && preg_match('#^/(post|page|product|products|tag|search|archives|tags|links|author|download|sitemap\.(?:xml|html)|rss\.xml|robots\.txt|manifest\.webmanifest|offline\.html)(/|$|\?)#', $p)) {
        $p = '/index.php' . $p;
    }
    return $base . $p;
}

function url($path = '')
{
    return site_url($path);
}

/**
 * 是否处于省流模式（极速副本）
 * 三个来源：后台总开关、浏览器 Save-Data 头、用户手动选择的 Cookie
 */
function lite_active()
{
    if (!opt_bool('lite_enable', true)) {
        return false;
    }
    if (isset($_COOKIE['moyu_lite']) && $_COOKIE['moyu_lite'] === '1') {
        return true;
    }
    // 手机开了「省流量」时浏览器会带 Save-Data: on，直接尊重用户的选择
    if (isset($_SERVER['HTTP_SAVE_DATA']) && strtolower((string)$_SERVER['HTTP_SAVE_DATA']) === 'on') {
        return true;
    }
    return false;
}

function asset($path)
{
    $path = '/' . ltrim($path, '/');
    // 前端 CSS/JS 自动切到压缩混淆版（存在 .min 文件时），CSS 与 JS 可分别开关
    if (preg_match('/\.(css|js)$/i', $path) && strpos($path, '.min.') === false) {
        $__ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $__master = opt_bool('asset_minify', true);
        $__on = $__ext === 'css'
            ? opt_bool('asset_minify_css', $__master)
            : opt_bool('asset_minify_js', $__master);
        if ($__on) {
            $__min = preg_replace('/\.(css|js)$/i', '.min.$1', $path);
            if (is_file(ROOT . $__min)) {
                $path = $__min;
            }
        }
    }
    // 版本号 + 程序版本一起参与，升级后浏览器一定拿到新文件
    $ver = opt('static_version', '1') . '-' . APP_VERSION;
    $url = $path . (strpos($path, '?') === false ? '?' : '&') . 'v=' . rawurlencode($ver);
    if (opt_bool('cdn_enable') && trim(opt('cdn_domain')) !== '') {
        // 后台默认不走 CDN：否则登录页样式/脚本取不到，直接白屏或 500，这是最常见的坑
        $isAdmin = defined('MOYU_ADMIN') || strpos(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '', '/admin') !== false;
        if (!$isAdmin || opt_bool('cdn_apply_admin', false)) {
            $cdn = rtrim(trim(opt('cdn_domain')), '/');
            return $cdn . $url;
        }
    }
    return site_url($url);
}

/**
 * 输出一个本地 SVG 图标（Lucide / MIT，已内嵌为 icons.svg 精灵）
 * 用法：icon('moon', 'header-icon', 18)
 */
function icon($name, $class = '', $size = 18)
{
    $name = strtolower(preg_replace('/[^a-z0-9-]/i', '', (string)$name));
    if ($name === '') {
        return '';
    }
    $size = max(10, min(64, (int)$size));
    $class = trim('lx-icon ' . (string)$class);
    $href = site_url('/assets/img/icons.svg') . '?v=' . rawurlencode(APP_VERSION) . '#' . $name;
    return '<svg class="' . e($class) . '" width="' . $size . '" height="' . $size
        . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="'
        . e($href) . '"></use></svg>';
}

function upload_url($path)
{
    if (!$path) {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $path = '/' . ltrim($path, '/');
    if (opt_bool('cdn_enable') && opt_bool('cdn_uploads') && trim(opt('cdn_domain')) !== '') {
        return rtrim(trim(opt('cdn_domain')), '/') . $path;
    }
    return site_url($path);
}

/**
 * 给正文 / 封面里的 WebP 图片补上原图回退：
 * 新浏览器读取 <source type="image/webp">，旧浏览器或不支持 WebP 的客户端直接读取 <img> 原图。
 * 只处理附件表里确实保留过原图的图片，外部图片和普通 JPG/PNG 原样返回。
 */
function image_fallback_html($html)
{
    $html = (string)$html;
    if ($html === '' || stripos($html, '<img') === false) {
        return $html;
    }
    static $map = null;
    if ($map === null) {
        $map = array();
        try {
            $cols = 'path,url,backup,ext';
            if (has_col('attachments', 'backup_url')) {
                $cols .= ',backup_url';
            }
            $rows = DB::all('SELECT ' . $cols . ' FROM ' . DB::table('attachments') . " WHERE ext='webp' AND backup<>''");
            foreach ((array)$rows as $r) {
                $orig = '';
                if (!empty($r['backup_url'])) {
                    $orig = (string)$r['backup_url'];
                } elseif (!empty($r['backup']) && is_file(ROOT . $r['backup'])) {
                    $orig = upload_url($r['backup']);
                }
                if ($orig === '') {
                    continue;
                }
                $origPath = parse_url($orig, PHP_URL_PATH);
                if (is_string($origPath) && strtolower(pathinfo($origPath, PATHINFO_EXTENSION)) === 'webp') {
                    continue;
                }
                $webp = !empty($r['url']) ? (string)$r['url'] : upload_url($r['path']);
                $item = array('webp' => $webp, 'orig' => $orig);
                $path = '/' . ltrim((string)$r['path'], '/');
                $map[$path] = $item;
                $map['b:' . basename($path)] = $item;
            }
        } catch (Throwable $e) {
            $map = array();
        }
    }
    if (!$map) {
        return $html;
    }
    return preg_replace_callback('#<img\b[^>]*>#i', function ($m) use ($map) {
        $tag = $m[0];
        if (!preg_match('#\bsrc\s*=\s*(["\'])(.*?)\1#i', $tag, $sm)) {
            return $tag;
        }
        $src = html_entity_decode(trim($sm[2]), ENT_QUOTES, 'UTF-8');
        if ($src === '' || stripos($src, 'data:') === 0) {
            return $tag;
        }
        $path = parse_url($src, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = $src;
        }
        $path = '/' . ltrim($path, '/');
        $item = isset($map[$path]) ? $map[$path] : (isset($map['b:' . basename($path)]) ? $map['b:' . basename($path)] : null);
        if (!$item || empty($item['webp']) || empty($item['orig'])) {
            return $tag;
        }
        // 保留 alt / class / width / height / loading 等属性，只替换图片地址
        $attrs = preg_replace('#\s+(src|srcset|sizes)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $tag);
        $attrs = preg_replace('#^<img\b#i', '', $attrs);
        $attrs = preg_replace('#\s*/?>$#', '', $attrs);
        return '<picture><source srcset="' . e($item['webp']) . '" type="image/webp"><img src="' . e($item['orig']) . '"' . $attrs . '></picture>';
    }, $html);
}

if (!function_exists('lx_admin_remove_stub')) {
    /** 清理旧版生成的入口壳（.php 文件或只含 index.php 的入口目录），不碰真正的后台目录 */
    function lx_admin_remove_stub($name)
    {
        $name = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$name));
        if ($name === '' || $name === 'admin') {
            return;
        }
        $file = ROOT . '/' . $name . '.php';
        if (is_file($file)) {
            $body = (string)@file_get_contents($file);
            if (strpos($body, 'MOYU_ADMIN_ENTRY') !== false || strpos($body, '自定义后台入口') !== false) {
                @unlink($file);
            }
        }
        $dir = ROOT . '/' . $name;
        if (!is_dir($dir) || is_dir($dir . '/pages')) {
            return; // 真正的后台目录有 pages，不能当入口壳删
        }
        foreach (array('index.php', 'index.html', '.htaccess') as $item) {
            $path = $dir . '/' . $item;
            if (!is_file($path)) {
                continue;
            }
            $body = (string)@file_get_contents($path);
            if (strpos($body, 'MOYU_ADMIN_ENTRY') !== false || strpos($body, '自定义后台入口') !== false || strpos($body, 'url=index.php') !== false) {
                @unlink($path);
            }
        }
        clearstatcache(true, $dir);
        @rmdir($dir);
    }
}
if (!function_exists('lx_admin_rename_dir')) {
    /**
     * 把当前后台目录整体改名为 ROOT/<slug>。
     * 当前目录由调用方传入（后台页面传 dirname(__DIR__)），不能依赖数据库旧值，避免数据库与磁盘不一致时搬错。
     */
    function lx_admin_rename_dir($slug, $current = null)
    {
        $slug = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$slug));
        if ($slug === '' || strlen($slug) < 3 || strlen($slug) > 30) {
            return false;
        }
        if ($current === null) {
            $current = dirname(__DIR__);
        }
        $target = ROOT . '/' . $slug;
        if (!is_dir($current) || !is_file($current . '/index.php')) {
            return false;
        }
        if (realpath($current) === realpath($target)) {
            return true;
        }
        if (is_dir($target)) {
            if (is_dir($target . '/pages')) {
                return false; // 目标已经是另一套后台目录，绝不覆盖
            }
            $items = array_diff((array)@scandir($target), array('.', '..'));
            if ($items) {
                $index = $target . '/index.php';
                $body = is_file($index) ? (string)@file_get_contents($index) : '';
                if (strpos($body, 'MOYU_ADMIN_ENTRY') === false) {
                    return false; // 目标目录有别人的文件，不能覆盖
                }
                lx_admin_remove_stub($slug);
            } else {
                @rmdir($target); // 空目录可以先删掉
            }
            clearstatcache(true, $target);
            if (is_dir($target)) {
                return false;
            }
        }
        if (!@rename($current, $target)) {
            return false;
        }
        $oldName = basename($current);
        lx_admin_remove_stub($oldName);
        lx_admin_remove_stub($slug);
        clearstatcache(true, $target);
        return is_dir($target) && is_file($target . '/index.php');
    }
}

function admin_entry_name()
{
    // 后台入口就是网站根目录下的真实目录名；本次请求刚改过入口时优先用新值
    $entry = !empty($GLOBALS['__admin_entry_override'])
        ? (string)$GLOBALS['__admin_entry_override']
        : trim((string)opt('admin_path', 'admin'));
    $entry = preg_replace('/[^a-z0-9_\-]/', '', strtolower($entry));
    return $entry === '' ? 'admin' : $entry;
}

function admin_base_path($p = '')
{
    $base = '/' . admin_entry_name() . '/';
    return $p === '' ? $base : $base . ltrim((string)$p, '/');
}

function admin_dir()
{
    return ROOT . '/' . admin_entry_name();
}

function admin_asset($p)
{
    return asset(admin_base_path('assets/' . ltrim((string)$p, '/')));
}

function admin_url($p = '')
{
    // 后台入口统一用纯路径访问，不把 index.php / .php 暴露在地址栏
    $path = admin_base_path();
    return site_url($path . ($p ? (strpos($p, '?') === false ? '?' . $p : $p) : ''));
}

function current_path()
{
    $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
    return $uri;
}

function current_url()
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '') . current_path();
}

function redirect($to, $code = 302)
{
    if (!preg_match('#^https?://#i', $to)) {
        $to = site_url($to);
    }
    // 后台是先输出框架再 include 页面，保存表单时可能已经有部分 HTML 进了缓冲区。
    // 这里清掉缓冲再发 Location，避免「保存成功却停在半截页面 / 跳转失效」。
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (!headers_sent()) {
        header('Location: ' . $to, true, $code);
        exit;
    }
    // 极端情况下头已发出：用前端跳转兜底，保证用户仍能回到目标页
    echo '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="refresh" content="0;url=' . e($to) . '">'
        . '<script>location.replace(' . json_encode($to) . ');</script></head>'
        . '<body style="font-family:system-ui;padding:40px;text-align:center">正在跳转… <a href="' . e($to) . '">点这里</a></body></html>';
    exit;
}

function json_out($data, $code = 200)
{
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function flash($type, $msg)
{
    $_SESSION['flash'][] = array('type' => $type, 'msg' => $msg);
}

function flash_get()
{
    $list = isset($_SESSION['flash']) ? $_SESSION['flash'] : array();
    unset($_SESSION['flash']);
    return $list;
}

function is_post()
{
    return isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST';
}

function post_val($key, $default = '')
{
    $v = isset($_POST[$key]) ? $_POST[$key] : $default;
    if (is_array($v)) {
        return $v;
    }
    return trim((string)$v);
}

function get_val($key, $default = '')
{
    $v = isset($_GET[$key]) ? $_GET[$key] : $default;
    return is_array($v) ? $v : trim((string)$v);
}

function int_val($v, $default = 0)
{
    return (int)$v > 0 ? (int)$v : $default;
}

/**
 * 审计日志：记录“谁、在什么 IP、做了什么、细节”
 */
function audit($action, $detail = '', $target = '')
{
    if (!DB::pdo()) {
        return;
    }
    try {
        $u = Auth::user();
        $__logId = DB::insert('audit_logs', array(
            'user_id' => $u ? (int)$u['id'] : 0,
            'username' => $u ? $u['username'] : '(游客)',
            'action' => mb_substr($action, 0, 60),
            'target' => mb_substr($target, 0, 100),
            'detail' => mb_substr($detail, 0, 4000),
            'ip' => Security::ip(),
            'location' => '',
            'ua' => mb_substr(Security::ua(), 0, 255),
            'created_at' => date('Y-m-d H:i:s'),
        ));
        return (int)$__logId;
    } catch (Exception $e) {
        // 日志失败不能影响主流程
    }
    return 0;
}

function date_fmt($date, $format = null)
{
    if (!$date) {
        return '';
    }
    $ts = is_numeric($date) ? (int)$date : strtotime($date);
    $format = $format ? $format : (locale() === 'en' ? 'M j, Y' : 'Y-m-d');
    return date($format, $ts);
}

function human_time($date)
{
    $ts = is_numeric($date) ? (int)$date : strtotime($date);
    $diff = time() - $ts;
    if ($diff < 60) {
        return t('刚刚');
    }
    if ($diff < 3600) {
        return t('%d 分钟前', array(floor($diff / 60)));
    }
    if ($diff < 86400) {
        return t('%d 小时前', array(floor($diff / 3600)));
    }
    if ($diff < 86400 * 30) {
        return t('%d 天前', array(floor($diff / 86400)));
    }
    return date_fmt($date);
}

function excerpt($post, $len = null)
{
    $len = $len === null ? (int)opt('excerpt_length', 120) : (int)$len;
    $s = isset($post['summary']) && $post['summary'] !== '' ? $post['summary'] : Security::plain($post['content']);
    if (mb_strlen($s, 'UTF-8') > $len) {
        $s = mb_substr($s, 0, $len, 'UTF-8') . '…';
    }
    return $s;
}

function reading_time($content)
{
    $len = mb_strlen(Security::plain($content), 'UTF-8');
    $min = max(1, (int)ceil($len / 400));
    return t('%d 分钟阅读', array($min));
}

function slugify($title, $fallback = '')
{
    $s = trim(strip_tags((string)$title));
    $s = preg_replace('/[\s_]+/u', '-', $s);
    $s = preg_replace('/[^\p{L}\p{N}\-]+/u', '', $s);
    $s = trim($s, '-');
    if ($s === '' || preg_match('/^\-+$/', $s)) {
        $s = $fallback !== '' ? $fallback : 'p' . date('ymdHis');
    }
    return mb_substr($s, 0, 120, 'UTF-8');
}

function unique_slug($slug, $table = 'posts', $id = 0)
{
    $base = $slug;
    $i = 1;
    while (true) {
        $exists = DB::val('SELECT id FROM ' . DB::table($table) . ' WHERE slug=? AND id<>? LIMIT 1', array($slug, $id));
        if (!$exists) {
            return $slug;
        }
        $slug = $base . '-' . (++$i);
    }
}

/* ---------------- 固定链接（伪静态地址） ---------------- */

/** 文章链接结构：postname（文章名）/ numeric（纯数字ID）/ id_slug（ID-文章名）/ date（年月/文章名） */
function permalink_structure()
{
    $s = (string)opt('permalink_structure', 'postname');
    return in_array($s, array('postname', 'numeric', 'id_slug', 'date'), true) ? $s : 'postname';
}

/** 链接后缀：空 / .html / .htm */
function permalink_suffix()
{
    $s = (string)opt('permalink_suffix', '');
    return in_array($s, array('', '.html', '.htm'), true) ? $s : '';
}

/** 去掉链接后缀（.html / .htm），路由解析用 */
function strip_permalink_suffix($path)
{
    return preg_replace('#\.(html|htm)$#i', '', (string)$path);
}

/**
 * 文章相对链接（不含域名），数字ID、ID-别名、日期等结构都在这里统一生成
 * $post 可以是数组（需要 id / slug / type / published_at）或仅 slug 字符串
 */
function post_permalink_path($post)
{
    $slug = is_array($post) ? (string)$post['slug'] : (string)$post;
    $type = is_array($post) ? (string)$post['type'] : 'post';
    $id = is_array($post) && isset($post['id']) ? (int)$post['id'] : 0;
    $suffix = permalink_suffix();
    if ($slug === '') {
        // 别名为空的历史文章：用 ID 兜底，避免生成 /post/6- 这种坏链接
        $slug = $id > 0 ? 'post-' . $id : 'post';
    }

    if ($type === 'page') {
        return '/page/' . $slug . $suffix;
    }
    if ($type === 'product') {
        return '/product/' . $slug . $suffix;
    }

    $s = permalink_structure();
    if ($s === 'numeric' && $id > 0) {
        $path = '/post/' . $id;
    } elseif ($s === 'id_slug' && $id > 0) {
        $path = '/post/' . $id . '-' . $slug;
    } elseif ($s === 'date') {
        $ts = is_array($post) && !empty($post['published_at']) ? strtotime($post['published_at']) : time();
        $path = '/post/' . date('Y', $ts) . '/' . date('m', $ts) . '/' . $slug;
    } else {
        $path = '/post/' . $slug;
    }
    return $path . $suffix;
}

function post_url($post)
{
    return site_url(post_permalink_path($post));
}

/** 文章链接打开方式：后台可选当前页 / 新标签页 */
function post_link_target()
{
    return opt('post_link_target', 'self') === 'blank' ? 'blank' : 'self';
}

/** 输出到 <a> 属性里的目标，当前页返回空字符串 */
function post_link_attrs()
{
    return post_link_target() === 'blank' ? ' target="_blank" rel="noopener"' : '';
}

/** 草稿 / 私密内容的预览地址：带 ?preview=1，仅作者本人或管理员能打开，不进入公开缓存与收录 */
function post_preview_url($post)
{
    $id = is_array($post) && isset($post['id']) ? (int)$post['id'] : 0;
    $type = is_array($post) && isset($post['type']) ? (string)$post['type'] : 'post';
    $slug = is_array($post) && isset($post['slug']) ? (string)$post['slug'] : '';
    if ($type === 'page' && $slug !== '') {
        return site_url('/page/' . rawurlencode($slug) . '?preview=1');
    }
    if ($type === 'product' && $slug !== '') {
        return site_url('/product/' . rawurlencode($slug) . '?preview=1');
    }
    return site_url('/post/' . $id . '?preview=1');
}

/** 把 URL 路径里的中文等字符做百分号编码（sitemap / canonical 用，兼容性更好） */
function url_encode_path($url)
{
    $parts = parse_url((string)$url);
    if (!$parts) {
        return (string)$url;
    }
    $path = isset($parts['path']) ? $parts['path'] : '/';
    $segs = array_map('rawurlencode', explode('/', $path));
    $path = implode('/', $segs);
    $out = (isset($parts['scheme']) ? $parts['scheme'] . '://' : '')
        . (isset($parts['host']) ? $parts['host'] : '')
        . (isset($parts['port']) ? ':' . $parts['port'] : '')
        . $path;
    if (isset($parts['query'])) {
        $out .= '?' . $parts['query'];
    }
    return $out;
}

/** 按 ID 取文章（固定链接用数字 ID 时） */
function find_post_by_id($id)
{
    return DB::one('SELECT p.*, u.username, u.nickname, u.avatar, u.role AS author_role
        FROM ' . DB::table('posts') . ' p
        LEFT JOIN ' . DB::table('users') . ' u ON u.id=p.user_id
        WHERE p.id=? LIMIT 1', array((int)$id));
}

function tag_url($tag)
{
    $slug = is_array($tag) ? $tag['slug'] : $tag;
    return site_url('/tag/' . $slug);
}

/** 作者公开主页（用户中心）地址 */
function author_url($user)
{
    $id = is_array($user) ? (isset($user['id']) ? (int)$user['id'] : 0) : (int)$user;
    return $id > 0 ? site_url('/author/' . $id) : '';
}

/** 点用户名时的落地页：自己进个人中心，别人进公开主页 */
function user_home_url($user)
{
    $id = is_array($user) ? (isset($user['id']) ? (int)$user['id'] : 0) : (int)$user;
    if ($id <= 0) {
        return '';
    }
    if (Auth::check()) {
        $me = Auth::user();
        if ($me && (int)$me['id'] === $id) {
            return site_url('/profile');
        }
    }
    return author_url($id);
}

/**
 * 前台页头账户区：未登录显示登录 / 注册，登录后显示头像与昵称。
 * 不再用单个通用头像图标代替注册入口，避免访客找不到注册。
 */
function header_account_html()
{
    if (!Auth::check()) {
        $html = '<span class="account-actions">';
        $html .= '<a class="auth-link auth-login" href="' . e(site_url('/login')) . '">' . e(t('登录')) . '</a>';
        if (opt_bool('allow_register')) {
            $html .= '<a class="auth-link auth-register" href="' . e(site_url('/register')) . '">' . e(t('注册')) . '</a>';
        }
        return $html . '</span>';
    }
    $u = Auth::user();
    $name = trim((string)(isset($u['nickname']) ? $u['nickname'] : '')) !== ''
        ? $u['nickname'] : (string)(isset($u['username']) ? $u['username'] : t('用户'));
    $html = '<span class="account-actions">';
    $html .= '<a class="user-chip" href="' . e(site_url('/profile')) . '" title="' . e(t('个人中心')) . '">';
    $html .= '<img src="' . e(avatar_url($u, 72)) . '" alt="' . e($name) . '" width="28" height="28" data-avatar>';
    $html .= '<span>' . e($name) . '</span></a>';
    $html .= social_message_entry();
    return $html . '</span>';
}

/** 移动端菜单里的账户入口（<li> 列表，直接放进 mobile-nav 的 <ul>） */
function header_account_mobile_html()
{
    if (!Auth::check()) {
        $html = '<li><a class="mobile-auth-login" href="' . e(site_url('/login')) . '">' . e(t('登录')) . '</a></li>';
        if (opt_bool('allow_register')) {
            $html .= '<li><a class="mobile-auth-register" href="' . e(site_url('/register')) . '">' . e(t('注册')) . '</a></li>';
        }
        return $html;
    }
    $u = Auth::user();
    $name = trim((string)(isset($u['nickname']) ? $u['nickname'] : '')) !== ''
        ? $u['nickname'] : (string)(isset($u['username']) ? $u['username'] : t('用户'));
    $html = '<li><a class="mobile-user" href="' . e(site_url('/profile')) . '"><img src="' . e(avatar_url($u, 72)) . '" alt="" width="24" height="24" data-avatar>' . e($name) . ' · ' . e(t('个人中心')) . '</a></li>';
    if (opt('message_enable', '1') === '1') {
        $html .= '<li><a href="' . e(site_url('/messages')) . '">' . e(t('消息中心')) . '</a></li>';
    }
    $html .= '<li><a href="' . e(site_url('/logout')) . '">' . e(t('退出登录')) . '</a></li>';
    return $html;
}

/** 顶部消息入口（登录用户且私信开启时输出，带未读数） */
function social_message_entry()
{
    if (!Auth::check() || opt('message_enable', '1') !== '1') {
        return '';
    }
    static $count = null;
    if ($count === null) {
        $count = class_exists('Social') ? Social::unread((int)Auth::user()['id']) : 0;
    }
    $html = '<a class="icon-btn social-msg-btn" href="' . e(site_url('/messages')) . '" title="' . e(t('消息')) . '" aria-label="' . e(t('消息')) . '">';
    $html .= '<svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9 9 0 0 1-3.2-.6L3 21l1.7-5.1A8.4 8.4 0 1 1 21 11.5Z"/></svg>';
    if ($count > 0) {
        $html .= '<em class="social-msg-dot">' . ($count > 99 ? '99+' : (int)$count) . '</em>';
    }
    return $html . '</a>';
}

function avatar_url($user, $size = 80)
{
    $size = (int)$size;
    if (is_array($user) && !empty($user['avatar'])) {
        return upload_url($user['avatar']);
    }
    // 后台可关闭头像，纯文字更省流量
    if (!opt_bool('avatar_show', true)) {
        return asset('/assets/img/avatar-default.png');
    }
    // 省流模式下不再请求 Gravatar / Cravatar 等外部头像；上传到本站的头像不受影响
    if (function_exists('lite_active') && lite_active() && (!is_array($user) || empty($user['avatar']))) {
        return asset('/assets/img/avatar-default.png');
    }
    $email = is_array($user) && !empty($user['email']) ? $user['email'] : 'guest@example.com';
    $hash = md5(strtolower(trim($email)));
    $source = (string)opt('avatar_source', 'cravatar');

    // 本地缓存：第一次访问抓回来存到 uploads/avatars，之后直接走本站/加速域名，避免每次请求都出国
    if (opt_bool('avatar_local_cache', false) && $source !== 'letter') {
        $cacheFile = ROOT . '/uploads/avatars/' . $hash . '-' . $size . '.png';
        $cacheDays = max(1, min(3650, (int)opt('avatar_cache_days', 30)));
        $fresh = is_file($cacheFile) && (time() - (int)@filemtime($cacheFile) < $cacheDays * 86400);
        if ($fresh) {
            return upload_url('/uploads/avatars/' . $hash . '-' . $size . '.png');
        }
        $dir = ROOT . '/uploads/avatars';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $remote = _avatar_remote($hash, $email, $size, $source);
        if ($remote !== '' && function_exists('curl_init')) {
            $ch = curl_init($remote);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            $bin = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($bin !== false && $code === 200 && strlen($bin) > 200) {
                @file_put_contents($cacheFile, $bin);
                return upload_url('/uploads/avatars/' . $hash . '-' . $size . '.png');
            }
        }
        // 抓取失败但本地有旧图：继续用旧图，不把访客头像变成空白
        if (is_file($cacheFile)) {
            return upload_url('/uploads/avatars/' . $hash . '-' . $size . '.png');
        }
        return asset('/assets/img/avatar-default.png');
    }

    if ($source === 'letter') {
        return asset('/assets/img/avatar-default.png');
    }
    $remote = _avatar_remote($hash, $email, $size, $source);
    return $remote !== '' ? $remote : asset('/assets/img/avatar-default.png');
}

/** 组装头像远端地址：cravatar / gravatar / 自定义镜像（加速域名） */
function _avatar_remote($hash, $email, $size, $source)
{
    $size = (int)$size;
    if ($source === 'mirror') {
        $base = rtrim(trim((string)opt('gravatar_mirror', '')), '/');
        if ($base === '') {
            $base = 'https://cravatar.cn/avatar';
        }
        // 允许只填域名，自动补 /avatar
        if (!preg_match('#/avatar$#', $base)) {
            $base .= '/avatar';
        }
        return $base . '/' . $hash . '?d=mp&s=' . $size;
    }
    if ($source === 'gravatar') {
        return 'https://gravatar.com/avatar/' . $hash . '?d=mp&s=' . $size;
    }
    return 'https://cravatar.cn/avatar/' . $hash . '?d=mp&s=' . $size;
}

/** 头像远端域名（用于 preconnect / dns-prefetch，避免头像拖慢首屏） */
function avatar_host()
{
    if (!opt_bool('avatar_show', true)) {
        return '';
    }
    $source = (string)opt('avatar_source', 'cravatar');
    if ($source === 'letter') {
        return '';
    }
    if ($source === 'mirror') {
        $base = trim((string)opt('gravatar_mirror', ''));
        if ($base === '') {
            $base = 'https://cravatar.cn';
        }
        $host = parse_url($base, PHP_URL_HOST);
        return $host ? $host : 'cravatar.cn';
    }
    return $source === 'gravatar' ? 'gravatar.com' : 'cravatar.cn';
}

function paginate($page, $total, $per, $baseUrl)
{
    $pages = max(1, (int)ceil($total / max(1, $per)));
    if ($pages <= 1) {
        return '';
    }
    $page = max(1, min($page, $pages));
    $html = '<nav class="pagination" aria-label="' . e(t('分页导航')) . '">';
    $sep = strpos($baseUrl, '?') === false ? '?' : '&';
    if ($page > 1) {
        $html .= '<a class="page-btn" rel="prev" href="' . e($baseUrl . $sep . 'page=' . ($page - 1)) . '">' . t('上一页') . '</a>';
    }
    $start = max(1, $page - 2);
    $end = min($pages, $page + 2);
    if ($start > 1) {
        $html .= '<a class="page-btn" href="' . e($baseUrl . $sep . 'page=1') . '">1</a>';
        if ($start > 2) {
            $html .= '<span class="page-dots">…</span>';
        }
    }
    for ($i = $start; $i <= $end; $i++) {
        $html .= $i === $page
            ? '<span class="page-btn current">' . $i . '</span>'
            : '<a class="page-btn" href="' . e($baseUrl . $sep . 'page=' . $i) . '">' . $i . '</a>';
    }
    if ($end < $pages) {
        if ($end < $pages - 1) {
            $html .= '<span class="page-dots">…</span>';
        }
        $html .= '<a class="page-btn" href="' . e($baseUrl . $sep . 'page=' . $pages) . '">' . $pages . '</a>';
    }
    if ($page < $pages) {
        $html .= '<a class="page-btn" rel="next" href="' . e($baseUrl . $sep . 'page=' . ($page + 1)) . '">' . t('下一页') . '</a>';
    }
    $html .= '</nav>';
    return $html;
}

/* ---------------- 内容查询 ---------------- */

function find_post($slug, $type = null)
{
    $sql = 'SELECT p.*, u.username, u.nickname, u.avatar, u.role AS author_role
            FROM ' . DB::table('posts') . ' p
            LEFT JOIN ' . DB::table('users') . ' u ON u.id=p.user_id
            WHERE p.slug=?';
    $params = array($slug);
    if ($type) {
        $sql .= ' AND p.type=?';
        $params[] = $type;
    }
    $sql .= ' LIMIT 1';
    return DB::one($sql, $params);
}

function get_posts($args = array())
{
    $a = array_merge(array(
        'type' => 'post', 'status' => 'publish', 'category' => '', 'tag' => '', 'keyword' => '',
        'limit' => 10, 'offset' => 0, 'orderby' => 'p.published_at DESC', 'include' => '', 'author' => '',
    ), $args);
    $where = array('p.type=?');
    $params = array($a['type']);
    if ($a['status'] !== 'any') {
        $where[] = 'p.status=?';
        $params[] = $a['status'];
    }
    if ($a['category'] !== '') {
        if (is_array($a['category'])) {
            $in = array_map('intval', $a['category']);
            $where[] = 'p.category_id IN (' . implode(',', array_fill(0, count($in), '?')) . ')';
            $params = array_merge($params, $in);
        } else {
            $where[] = 'p.category_id=?';
            $params[] = (int)$a['category'];
        }
    }
    if ($a['tag'] !== '') {
        $where[] = 'p.id IN (SELECT pt.post_id FROM ' . DB::table('post_tags') . ' pt LEFT JOIN ' . DB::table('tags') . ' t ON t.id=pt.tag_id WHERE t.slug=?)';
        $params[] = $a['tag'];
    }
    if ($a['author'] !== '') {
        $where[] = 'p.user_id=?';
        $params[] = (int)$a['author'];
    }
    if ($a['keyword'] !== '') {
        $where[] = '(p.title LIKE ? OR p.summary LIKE ? OR p.content LIKE ?)';
        $kw = '%' . $a['keyword'] . '%';
        $params[] = $kw;
        $params[] = $kw;
        $params[] = $kw;
    }
    $sql = 'SELECT p.*, u.nickname, u.username, u.role AS author_role
            FROM ' . DB::table('posts') . ' p
            LEFT JOIN ' . DB::table('users') . ' u ON u.id=p.user_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY ' . $a['orderby'] . '
            LIMIT ' . (int)$a['limit'] . ' OFFSET ' . (int)$a['offset'];
    return DB::all($sql, $params);
}

function count_posts($args = array())
{
    $a = array_merge(array('type' => 'post', 'status' => 'publish', 'category' => '', 'tag' => '', 'keyword' => ''), $args);
    $where = array('p.type=?');
    $params = array($a['type']);
    if ($a['status'] !== 'any') {
        $where[] = 'p.status=?';
        $params[] = $a['status'];
    }
    if ($a['category'] !== '') {
        if (is_array($a['category'])) {
            $in = array_map('intval', $a['category']);
            $where[] = 'p.category_id IN (' . implode(',', array_fill(0, count($in), '?')) . ')';
            $params = array_merge($params, $in);
        } else {
            $where[] = 'p.category_id=?';
            $params[] = (int)$a['category'];
        }
    }
    if ($a['tag'] !== '') {
        $where[] = 'p.id IN (SELECT pt.post_id FROM ' . DB::table('post_tags') . ' pt LEFT JOIN ' . DB::table('tags') . ' t ON t.id=pt.tag_id WHERE t.slug=?)';
        $params[] = $a['tag'];
    }
    if ($a['keyword'] !== '') {
        $where[] = '(p.title LIKE ? OR p.summary LIKE ? OR p.content LIKE ?)';
        $kw = '%' . $a['keyword'] . '%';
        $params[] = $kw;
        $params[] = $kw;
        $params[] = $kw;
    }
    return (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('posts') . ' p WHERE ' . implode(' AND ', $where), $params);
}

function get_tags($limit = 30)
{
    return DB::all('SELECT t.*, (SELECT COUNT(*) FROM ' . DB::table('post_tags') . ' pt WHERE pt.tag_id=t.id) AS post_count FROM ' . DB::table('tags') . ' t ORDER BY post_count DESC, t.id DESC LIMIT ' . (int)$limit);
}

function post_tags($postId)
{
    return DB::all('SELECT t.* FROM ' . DB::table('tags') . ' t INNER JOIN ' . DB::table('post_tags') . ' pt ON pt.tag_id=t.id WHERE pt.post_id=? ORDER BY t.id ASC', array($postId));
}

function save_post_tags($postId, $tags)
{
    DB::delete('post_tags', 'post_id=?', array($postId));
    if (is_string($tags)) {
        $tags = preg_split('/[,，\s]+/u', $tags, -1, PREG_SPLIT_NO_EMPTY);
    }
    foreach ((array)$tags as $name) {
        $name = trim($name);
        if ($name === '') {
            continue;
        }
        $slug = slugify($name);
        $row = DB::one('SELECT id FROM ' . DB::table('tags') . ' WHERE name=? OR slug=? LIMIT 1', array($name, $slug));
        if ($row) {
            $tid = (int)$row['id'];
        } else {
            $tid = DB::insert('tags', array('name' => mb_substr($name, 0, 60), 'slug' => unique_slug($slug, 'tags')));
        }
        DB::run('INSERT IGNORE INTO ' . DB::table('post_tags') . ' (post_id,tag_id) VALUES (?,?)', array($postId, $tid));
    }
    DB::run('UPDATE ' . DB::table('tags') . ' t SET t.count=(SELECT COUNT(*) FROM ' . DB::table('post_tags') . ' pt WHERE pt.tag_id=t.id)');
}

function related_posts($post, $limit = 4)
{
    // 先取标签 ID，再取同标签文章 ID，最后一次性查文章：
    // 拆分后没有嵌套子查询，MySQL 执行计划更稳，也避开了部分数据库对嵌套 IN 的兼容问题
    $tagIds = array();
    foreach (DB::all('SELECT tag_id FROM ' . DB::table('post_tags') . ' WHERE post_id=?', array((int)$post['id'])) as $r) {
        $tagIds[] = (int)$r['tag_id'];
    }
    $tagPostIds = array();
    if ($tagIds) {
        $in = implode(',', array_fill(0, count($tagIds), '?'));
        foreach (DB::all('SELECT DISTINCT post_id FROM ' . DB::table('post_tags') . ' WHERE tag_id IN (' . $in . ') AND post_id<>? LIMIT 200', array_merge($tagIds, array((int)$post['id']))) as $r) {
            $tagPostIds[] = (int)$r['post_id'];
        }
    }
    $where = 'p.status=\'publish\' AND p.type=\'post\' AND p.id<>?';
    $params = array((int)$post['id']);
    if ($tagPostIds) {
        $where .= ' AND p.id IN (' . implode(',', array_fill(0, count($tagPostIds), '?')) . ')';
        $params = array_merge($params, $tagPostIds);
    } else {
        $where .= ' AND 1=0';
    }
    $rows = DB::all('SELECT p.* FROM ' . DB::table('posts') . ' p
        WHERE ' . $where . ' ORDER BY p.published_at DESC LIMIT ' . (int)$limit, $params);
    if (count($rows) < $limit) {
        $rows = get_posts(array('limit' => $limit, 'orderby' => 'p.views DESC'));
    }
    return $rows;
}

function ad_slot($position, $class = '')
{
    $key = 'ads_' . $position . '_' . locale();
    $ads = Cache::get($key);
    if ($ads === null) {
        $now = date('Y-m-d H:i:s');
        $ads = DB::all('SELECT * FROM ' . DB::table('ads') . ' WHERE position=? AND status=1 AND (start_at IS NULL OR start_at=\'0000-00-00 00:00:00\' OR start_at<=?) AND (end_at IS NULL OR end_at=\'0000-00-00 00:00:00\' OR end_at>=?) ORDER BY sort ASC, id DESC', array($position, $now, $now));
        Cache::set($key, $ads, 300);
    }
    if (!$ads) {
        return '';
    }
    $html = '<div class="ad-slot ad-' . e($position) . ' ' . e($class) . '">';
    foreach ($ads as $ad) {
        if ($ad['type'] === 'image') {
            $html .= '<a href="' . e($ad['link'] ? $ad['link'] : '#') . '" target="_blank" rel="noopener nofollow sponsored" aria-label="' . e($ad['name']) . '"><img src="' . e(upload_url($ad['image'])) . '" alt="' . e($ad['name']) . '" loading="lazy"></a>';
        } elseif ($ad['type'] === 'html') {
            $html .= $ad['content'];
        } else {
            $html .= '<a class="ad-text" href="' . e($ad['link'] ? $ad['link'] : '#') . '" target="_blank" rel="noopener nofollow sponsored">' . e($ad['content'] ? $ad['content'] : $ad['name']) . '</a>';
        }
    }
    $html .= '</div>';
    return $html;
}

/**
 * 渲染主题模板
 */
function theme_name()
{
    $t = opt('theme', 'dux');
    return in_array($t, array('dux', 'justnews', 'magazine', 'minimal'), true) ? $t : 'dux';
}

function theme_include($file)
{
    $p = ROOT . '/themes/' . theme_name() . '/' . $file . '.php';
    if (!is_file($p)) {
        $p = ROOT . '/themes/_shared/' . $file . '.php';
    }
    if (is_file($p)) {
        include $p;
    }
}

function theme_view($tpl, $data = array())
{
    $theme = opt('theme', 'dux');
    if (!in_array($theme, array('dux', 'justnews', 'magazine', 'minimal'), true)) {
        $theme = 'dux';
    }
    $file = ROOT . '/themes/' . $theme . '/' . $tpl . '.php';
    if (!is_file($file)) {
        $file = ROOT . '/themes/_shared/' . $tpl . '.php';
    }
    if (!is_file($file)) {
        $file = ROOT . '/themes/dux/' . $tpl . '.php';
    }
    global $VIEW;
    $VIEW = $data;
    $GLOBALS['__view_context'] = in_array($tpl, array('single', 'page', 'product-single'), true) ? 'detail' : 'blog';
    extract($data, EXTR_SKIP);
    include $file;
}

function partial($name, $data = array())
{
    $theme = opt('theme', 'dux');
    if (!in_array($theme, array('dux', 'justnews'), true)) {
        $theme = 'dux';
    }
    $file = ROOT . '/themes/' . $theme . '/partial-' . $name . '.php';
    if (!is_file($file)) {
        $file = ROOT . '/themes/_shared/partial-' . $name . '.php';
    }
    if (!is_file($file)) {
        return;
    }
    extract($data, EXTR_SKIP);
    include $file;
}

function theme_asset($path)
{
    $theme = theme_name();
    $file = ROOT . '/themes/' . $theme . '/' . $path;
    if (!is_file($file)) {
        $file = ROOT . '/themes/_shared/' . $path;
    }
    if (!is_file($file)) {
        return asset('/assets/img/placeholder.svg');
    }
    return asset('/themes/' . (is_file(ROOT . '/themes/' . $theme . '/' . $path) ? $theme : '_shared') . '/' . $path);
}

function theme_color()
{
    $c = trim(opt('theme_color', '#3b7ddd'));
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $c) ? $c : '#3b7ddd';
}

function body_class($extra = '')
{
    $style = opt('theme', 'dux');
    $dark = opt('dark_mode', 'auto');
    $gray = grayscale_active() ? ' is-grayscale' : '';
    $noSidebar = (opt('ui_sidebar', 'right') === 'none' || !sidebar_widgets(view_context())) ? ' no-sidebar' : '';
    return trim('theme-' . $style . ' dark-' . $dark . ' locale-' . locale() . $gray . $noSidebar . ' ' . $extra);
}

/**
 * 是否处于「全站灰色」状态（悼念日）
 *  grayscale_mode: off 关闭 / on 永久开启 / auto 按 grayscale_dates 自动
 *  grayscale_dates: 逗号或空格分隔，支持 04-04（每年）与 2026-04-04（单日）
 */
function grayscale_active()
{
    static $active = null;
    if ($active !== null) {
        return $active;
    }
    $mode = opt('grayscale_mode', 'off');
    if ($mode === 'on') {
        return $active = true;
    }
    if ($mode !== 'auto') {
        return $active = false;
    }
    $today = date('Y-m-d');
    $md = date('m-d');
    $list = preg_split('/[\s,，]+/', trim((string)opt('grayscale_dates', '')));
    foreach ($list as $d) {
        $d = trim($d);
        if ($d === '') {
            continue;
        }
        // 兼容 2026-4-4 / 04-04 / 4-4 写法
        $norm = preg_replace_callback('/\d+/', function ($m) {
            return strlen($m[0]) === 1 ? '0' . $m[0] : $m[0];
        }, $d);
        if ($norm === $today || $norm === $md) {
            return $active = true;
        }
    }
    return $active = false;
}

function lang_switch_url()
{
    $to = locale() === 'en' ? 'zh-cn' : 'en';
    $q = $_GET;
    $q['lang'] = $to;
    $path = strtok(current_path(), '?');
    return $path . '?' . http_build_query($q);
}

function csrf_field()
{
    return Security::csrfField();
}

function int_compact($n)
{
    $n = (int)$n;
    if ($n >= 10000) {
        return round($n / 10000, 1) . 'w';
    }
    if ($n >= 1000) {
        return round($n / 1000, 1) . 'k';
    }
    return (string)$n;
}

function icp_link()
{
    $no = trim(opt('site_icp', ''));
    if ($no === '') {
        return '';
    }
    $link = trim(opt('site_icp_link', ''));
    if ($link === '') {
        $link = 'https://beian.miit.gov.cn/';
    }
    return '<a href="' . e($link) . '" target="_blank" rel="noopener nofollow">' . e($no) . '</a>';
}

function police_link()
{
    $no = trim(opt('site_police', ''));
    if ($no === '') {
        return '';
    }
    $link = trim(opt('site_police_link', ''));
    if ($link === '') {
        $link = 'https://beian.mps.gov.cn/#/query/webSearch?code=' . rawurlencode(preg_replace('/[^0-9]/', '', $no));
    }
    return '<a href="' . e($link) . '" target="_blank" rel="noopener nofollow"><img src="' . asset('/assets/img/police.png') . '" alt="' . e(t('公安备案')) . '" class="police-icon" width="16" height="16">' . e($no) . '</a>';
}

/**
 * 导航菜单：默认项（后台没保存自定义菜单时使用）
 * 顺序：首页 → 产品中心 → 归档 → 标签 → 第一个独立页面
 * 友情链接统一显示在页脚，不再默认占用导航；需要时可后台手动添加
 */
function nav_default_items()
{
    $items = array();
    $items[] = array('type' => 'home', 'ref' => '', 'label' => t('首页'), 'visible' => 1);
    $items[] = array('type' => 'products', 'ref' => '', 'label' => t('产品中心'), 'visible' => 1);
    $items[] = array('type' => 'archives', 'ref' => '', 'label' => t('归档'), 'visible' => opt_bool('archives_enable', true) ? 1 : 0);
    $items[] = array('type' => 'tags', 'ref' => '', 'label' => t('标签'), 'visible' => opt_bool('tags_enable', true) ? 1 : 0);
    $page = DB::one('SELECT id, title, slug FROM ' . DB::table('posts') . ' WHERE type=\'page\' AND status=\'publish\' ORDER BY id ASC LIMIT 1');
    if ($page) {
        $items[] = array('type' => 'page', 'ref' => (string)$page['id'], 'label' => $page['title'], 'visible' => 1);
    }
    return $items;
}

/** 读取后台保存的导航菜单（JSON），坏数据自动回退默认 */
function nav_items()
{
    $raw = trim((string)opt('nav_items', ''));
    if ($raw === '') {
        return nav_default_items();
    }
    $arr = json_decode($raw, true);
    if (!is_array($arr) || !$arr) {
        return nav_default_items();
    }
    $allow = array('home', 'page', 'products', 'archives', 'tags', 'links', 'custom');
    $out = array();
    foreach ($arr as $it) {
        if (!is_array($it) || !isset($it['type']) || !in_array($it['type'], $allow, true)) {
            continue;
        }
        $out[] = array(
            'type' => $it['type'],
            'ref' => isset($it['ref']) ? (string)$it['ref'] : '',
            'label' => isset($it['label']) ? (string)$it['label'] : '',
            'visible' => !empty($it['visible']) ? 1 : 0,
        );
    }
    return $out ? $out : nav_default_items();
}

/** 单个菜单项的地址与显示名 */
function nav_item_resolve($it)
{
    $name = $it['label'];
    switch ($it['type']) {
        case 'home':
            return array($name !== '' ? $name : t('首页'), site_url('/'));
        case 'products':
            return array($name !== '' ? $name : t('产品中心'), site_url('/products'));
        case 'archives':
            if (!opt_bool('archives_enable', true)) { return array('', ''); }
            return array($name !== '' ? $name : t('归档'), site_url('/archives'));
        case 'tags':
            if (!opt_bool('tags_enable', true)) { return array('', ''); }
            return array($name !== '' ? $name : t('标签'), site_url('/tags'));
        case 'links':
            if (!opt_bool('links_enable', true)) { return array('', ''); }
            return array($name !== '' ? $name : t('友链'), site_url('/links'));
        case 'page':
            $p = DB::one('SELECT id, title, slug, type, status, published_at, created_at FROM ' . DB::table('posts') . ' WHERE id=? LIMIT 1', array((int)$it['ref']));
            if (!$p || $p['type'] !== 'page' || $p['status'] !== 'publish') {
                return array('', '');
            }
            return array($name !== '' ? $name : $p['title'], post_url($p));
        case 'custom':
            if (!preg_match('#^(https?://|/)#i', (string)$it['ref'])) {
                return array('', '');
            }
            return array($name !== '' ? $name : $it['ref'], (strpos($it['ref'], 'http') === 0) ? $it['ref'] : site_url($it['ref']));
    }
    return array('', '');
}

function render_menu()
{
    $html = '';
    $path = current_path();
    foreach (nav_items() as $it) {
        if (empty($it['visible'])) {
            continue;
        }
        $r = nav_item_resolve($it);
        if ($r[1] === '') {
            continue;
        }
        list($name, $url) = $r;
        $p = parse_url($url, PHP_URL_PATH);
        $active = ($p && $p !== '/' && strpos($path, $p) === 0) ? ' active' : ($p === '/' && $path === '/' ? ' active' : '');
        $sub = '';
        $html .= '<li class="nav-item' . $active . '"><a href="' . e($url) . '">' . e($name) . '</a>' . $sub . '</li>';
    }
    return $html;
}

/** 手机端底部/抽屉菜单：与主菜单同源，扁平输出 */
function render_menu_mobile()
{
    $html = '';
    foreach (nav_items() as $it) {
        if (empty($it['visible'])) {
            continue;
        }
        $r = nav_item_resolve($it);
        if ($r[1] === '') {
            continue;
        }
        $html .= '<li><a href="' . e($r[1]) . '">' . e($r[0]) . '</a>';
        $html .= '</li>';
    }
    return $html;
}

/** 判断表是否存在（老库升级时用来兜底，失败不抛异常） */
function has_table($table)
{
    static $memo = array();
    if (!isset($memo[$table])) {
        try {
            // DB::table() 会带反引号，SHOW TABLES LIKE 里不能带，先剥掉
            $plain = str_replace('`', '', DB::table($table));
            $rows = DB::all('SHOW TABLES LIKE ' . "'" . addslashes($plain) . "'");
            $memo[$table] = !empty($rows);
        } catch (Exception $e) {
            $memo[$table] = false;
        }
    }
    return $memo[$table];
}

/** 给正文标题加锚点 id 与可复制的 # 链接（TOC 与分享定位都依赖它） */
function has_col($table, $col)
{
    static $memo = array();
    $key = $table . '.' . $col;
    if (!isset($memo[$key])) {
        try {
            $rows = DB::all('SHOW COLUMNS FROM ' . DB::raw($table) . " LIKE '" . addslashes($col) . "'");
            $memo[$key] = !empty($rows);
        } catch (Exception $e) {
            $memo[$key] = false;
        }
    }
    return $memo[$key];
}

function has_index($table, $name)
{
    static $memo = array();
    $key = $table . '.' . $name;
    if (!isset($memo[$key])) {
        $memo[$key] = false;
        try {
            foreach (DB::all('SHOW INDEX FROM ' . DB::raw($table)) as $row) {
                if (isset($row['Key_name']) && $row['Key_name'] === $name) {
                    $memo[$key] = true;
                    break;
                }
            }
        } catch (Exception $e) {
            $memo[$key] = false;
        }
    }
    return $memo[$key];
}

function add_heading_anchors($html)
{
    if ($html === '' || strpos($html, '<h') === false) {
        return $html;
    }
    $used = array();
    $out = preg_replace_callback('#<h([234])([^>]*)>(.*?)</h\1>#is', function ($m) use (&$used) {
        $level = $m[1];
        $attrs = $m[2];
        $inner = $m[3];
        // 已有 id 就沿用，避免二次渲染改变锚点
        if (preg_match("~id=([\"'])([^\"']+)\1~i", $attrs, $im)) {
            return $m[0];
        }
        $text = trim(preg_replace('/<[^>]+>/', '', $inner));
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $slug = preg_replace('/[\x{3000}\s]+/u', '-', $text);
        $slug = preg_replace('/[^\p{Han}\p{L}\p{N}\-_]/u', '', $slug);
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = 'sec';
        }
        $slug = mb_substr($slug, 0, 40, 'UTF-8');
        $base = $slug;
        $i = 2;
        while (isset($used[$slug])) {
            $slug = $base . '-' . $i++;
        }
        $used[$slug] = true;
        return '<h' . $level . $attrs . ' id="' . $slug . '">' . $inner
            . '<a class="h-anchor" href="#' . $slug . '" aria-label="' . e(t('本节链接')) . '" title="' . e(t('复制本节链接')) . '">#</a></h' . $level . '>';
    }, $html);
    return $out === null ? $html : $out;
}

/**
 * 代码块语法高亮（服务端渲染，零 JS 依赖）
 * 支持 php / js / ts / html / css / sql / json / bash / python / java / go / c / cpp / csharp / ruby / yaml
 * 输出仅含 span.tok-*，不改变原文，复制代码仍是干净文本。
 */
function code_lang_label($lang)
{
    $map = array(
        'js' => 'JavaScript', 'javascript' => 'JavaScript', 'ts' => 'TypeScript', 'typescript' => 'TypeScript',
        'php' => 'PHP', 'html' => 'HTML', 'xml' => 'HTML', 'css' => 'CSS', 'scss' => 'SCSS',
        'sql' => 'SQL', 'json' => 'JSON', 'bash' => 'Bash', 'shell' => 'Shell', 'sh' => 'Shell',
        'python' => 'Python', 'py' => 'Python', 'java' => 'Java', 'go' => 'Go', 'golang' => 'Go',
        'c' => 'C', 'cpp' => 'C++', 'c++' => 'C++', 'csharp' => 'C#', 'cs' => 'C#',
        'ruby' => 'Ruby', 'rb' => 'Ruby', 'yaml' => 'YAML', 'yml' => 'YAML', 'nginx' => 'Nginx',
        'apache' => 'Apache', 'ini' => 'INI', 'text' => 'Text', 'plain' => 'Text',
    );
    $lang = strtolower(trim((string)$lang));
    return isset($map[$lang]) ? $map[$lang] : strtoupper($lang);
}

function highlight_code_text($code, $lang = '')
{
    $code = (string)$code;
    if ($code === '') {
        return '';
    }
    $lang = strtolower(trim((string)$lang));
    $esc = e($code);
    $tokens = array();
    $save = function ($html) use (&$tokens) {
        // 占位符不能含数字或括号，否则会被后面的“数字/函数”正则再次切开
        $key = "\x1A" . str_repeat('z', count($tokens) + 1) . "\x1A";
        $tokens[$key] = $html;
        return $key;
    };

    $htmlLike = in_array($lang, array('html', 'xml', 'vue', 'svelte'), true);
    $hashComment = in_array($lang, array('php', 'python', 'py', 'bash', 'shell', 'sh', 'ruby', 'rb', 'yaml', 'yml', 'nginx', 'apache', 'ini'), true);

    // 1) 注释：块注释、行注释、HTML 注释。先挖出来，避免里面的关键词/引号被二次着色。
    $esc = preg_replace_callback('#/\*.*?\*/#s', function ($m) use ($save) {
        return $save('<span class="tok-com">' . $m[0] . '</span>');
    }, $esc);
    if ($htmlLike) {
        $esc = preg_replace_callback('#&lt;!--.*?--&gt;#s', function ($m) use ($save) {
            return $save('<span class="tok-com">' . $m[0] . '</span>');
        }, $esc);
    }
    if ($hashComment) {
        $esc = preg_replace_callback('/(?<!&)#[^\n]*/', function ($m) use ($save) {
            return $save('<span class="tok-com">' . $m[0] . '</span>');
        }, $esc);
    }
    $esc = preg_replace_callback('#(?<!:)//[^\n]*#', function ($m) use ($save) {
        return $save('<span class="tok-com">' . $m[0] . '</span>');
    }, $esc);

    // 2) 字符串：双引号、单引号、反引号。转义后的引号是 &quot; 与 &#039;。
    $esc = preg_replace_callback('~&quot;(?:[^&]|&(?!quot;))*?&quot;|&#039;(?:[^&]|&(?!#039;))*?&#039;|`(?:[^`\\\\]|\\\\.)*`~s', function ($m) use ($save) {
        return $save('<span class="tok-str">' . $m[0] . '</span>');
    }, $esc);

    // 3) HTML 标签名与属性名（字符串已经是占位符，不会冲突）
    if ($htmlLike) {
        $esc = preg_replace_callback('#(&lt;/?)([a-zA-Z][\w:-]*)#', function ($m) use ($save) {
            return $m[1] . $save('<span class="tok-tag">' . $m[2] . '</span>');
        }, $esc);
        $esc = preg_replace_callback('#\s([a-zA-Z_:][\w:.-]*)(?==)#', function ($m) use ($save) {
            return ' ' . $save('<span class="tok-attr">' . $m[1] . '</span>');
        }, $esc);
    }

    // 4) 关键字
    $kw = array(
        'php' => 'abstract and array as break callable case catch class clone const continue declare default die do echo else elseif empty enddeclare endfor endforeach endif endswitch endwhile eval exit extends final finally fn for foreach function global goto if implements include include_once instanceof insteadof interface isset list match namespace new or print private protected public readonly require require_once return static switch throw trait try unset use var while xor yield true false null',
        'js' => 'async await break case catch class const continue debugger default delete do else export extends finally for from function get if import in instanceof let new of return set static super switch this throw try typeof var void while with yield true false null undefined',
        'ts' => 'abstract any as async await boolean break case catch class const constructor continue declare default delete do else enum export extends finally for from function get if implements import in instanceof interface keyof let module namespace never new number of private protected public readonly return set static string super switch symbol this throw try type typeof undefined union unknown var void while yield true false null',
        'sql' => 'select from where and or not insert into values update set delete create table drop alter add column primary key foreign references index unique join left right inner outer full on as group by order having limit offset union all distinct case when then else end null is like in exists between count sum avg min max varchar int bigint text datetime timestamp default engine charset',
        'python' => 'and as assert async await break class continue def del elif else except finally for from global if import in is lambda nonlocal not or pass raise return try while with yield True False None self',
        'java' => 'abstract assert boolean break byte case catch char class const continue default do double else enum extends final finally float for if implements import instanceof int interface long native new package private protected public return short static strictfp super switch synchronized this throw throws transient try void volatile while true false null',
        'go' => 'break case chan const continue default defer else fallthrough for func go goto if import interface map package range return select struct switch type var true false nil',
        'c' => 'auto break case char const continue default do double else enum extern float for goto if inline int long register restrict return short signed sizeof static struct switch typedef union unsigned void volatile while true false null',
        'cpp' => 'auto break case char class const constexpr continue default delete do double else enum explicit extern float for friend goto if inline int long namespace new operator private protected public register return short signed sizeof static struct switch template this throw try typedef union unsigned using virtual void volatile while true false null nullptr',
        'csharp' => 'abstract as base bool break byte case catch char checked class const continue decimal default delegate do double else enum event explicit extern false finally fixed float for foreach goto if implicit in int interface internal is lock long namespace new null object operator out override params private protected public readonly ref return sbyte sealed short sizeof stackalloc static string struct switch this throw true try typeof uint ulong unchecked unsafe ushort using virtual void volatile while var async await',
        'ruby' => 'alias and begin break case class def defined do else elsif end ensure false for if in module next nil not or redo rescue retry return self super then true undef unless until when while yield',
        'css' => '',
    );
    $group = isset($kw[$lang]) ? $kw[$lang] : '';
    if ($group !== '') {
        $esc = preg_replace_callback('/\b(?:' . str_replace(' ', '|', $group) . ')\b/i', function ($m) use ($save) {
            return $save('<span class="tok-key">' . $m[0] . '</span>');
        }, $esc);
    }

    // 5) 变量、函数、数字
    $esc = preg_replace_callback('/\$[A-Za-z_]\w*/', function ($m) use ($save) {
        return $save('<span class="tok-var">' . $m[0] . '</span>');
    }, $esc);
    if (in_array($lang, array('css', 'scss'), true)) {
        $esc = preg_replace_callback('/--[A-Za-z_][\w-]*/', function ($m) use ($save) {
            return $save('<span class="tok-var">' . $m[0] . '</span>');
        }, $esc);
        $esc = preg_replace_callback('/\b([a-z-]+)(?=\s*:)/i', function ($m) use ($save) {
            return $save('<span class="tok-attr">' . $m[1] . '</span>');
        }, $esc);
    }
    $esc = preg_replace_callback('/\b(?!(?:if|for|foreach|while|switch|catch|function|return|echo|print|new|else|elseif|isset|empty|array|list|typeof|sizeof)\b)([A-Za-z_]\w*)(?=\s*\()/i', function ($m) use ($save) {
        return $save('<span class="tok-fn">' . $m[1] . '</span>');
    }, $esc);
    $esc = preg_replace_callback('/\b(?:0x[0-9a-f]+|\d+(?:\.\d+)?)\b/i', function ($m) use ($save) {
        return $save('<span class="tok-num">' . $m[0] . '</span>');
    }, $esc);

    // 6) 还原占位符
    if ($tokens) {
        $esc = strtr($esc, $tokens);
    }
    return $esc;
}

/** 给正文表格套一层横向滚动容器：桌面铺满，手机可左右滑动，不把页面撑开 */
function wrap_content_tables($html)
{
    if ($html === '' || stripos($html, '<table') === false) {
        return $html;
    }
    return preg_replace_callback('#<table\b[^>]*>.*?</table>#is', function ($m) {
        return '<div class="table-wrap">' . $m[0] . '</div>';
    }, $html);
}

/** 把正文里的 <pre><code> 统一渲染成带语言标识与高亮的代码块 */
function highlight_code_blocks($html)
{
    if ($html === '' || stripos($html, '<pre') === false || stripos($html, 'class="code-block"') !== false) {
        return $html;
    }
    $out = preg_replace_callback('#<pre\b([^>]*)>(.*?)</pre>#is', function ($m) {
        $attrs = $m[1];
        $inner = $m[2];
        $lang = '';
        $code = $inner;
        if (preg_match('#<code\b([^>]*)>(.*?)</code>#is', $inner, $cm)) {
            $code = $cm[2];
            if (preg_match('#class=(["\'])([^"\']*)\1#i', $cm[1], $lm)) {
                if (preg_match('~(?:language|lang)-([a-z0-9+#]+)~i', $lm[2], $gm)) {
                    $lang = strtolower($gm[1]);
                }
            }
        }
        if ($lang === '' && preg_match('~data-lang=(["\'])([a-z0-9+#]+)\1~i', $attrs, $dm)) {
            $lang = strtolower($dm[2]);
        }
        $plain = html_entity_decode(strip_tags($code), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $plain = rtrim($plain, "\r\n");
        $label = code_lang_label($lang !== '' ? $lang : 'text');
        $cls = $lang !== '' ? ' class="language-' . e($lang) . '"' : '';
        return '<div class="code-block" data-lang="' . e($lang) . '">'
            . '<div class="code-head"><span class="code-dots"><i></i><i></i><i></i></span>'
            . '<span class="code-lang">' . e($label) . '</span>'
            . '<button type="button" class="code-copy" data-copy-code>' . e(t('复制')) . '</button></div>'
            . '<pre><code' . $cls . '>' . highlight_code_text($plain, $lang) . '</code></pre></div>';
    }, $html);
    return $out === null ? $html : $out;
}

/**
 * 在 <body> 后第一时间读取 Cookie 同意状态，避免整页缓存里的提示条先闪一下再被 JS 移除。
 * 只读浏览器 Cookie，不依赖服务端缓存，因此不会把 A 的选择带给 B。
 */
function cookie_consent_boot()
{
    return '<script>(function(){try{var m=document.cookie.match(/(?:^|; )moyu_cookie_consent=([^;]*)/);if(m&&m[1]){document.documentElement.setAttribute("data-cookie-consent",decodeURIComponent(m[1]));}else if(sessionStorage.getItem("moyu_cookie_closed")==="1"){document.documentElement.setAttribute("data-cookie-consent","closed");}}catch(e){}})();</script>';
}

function sanitize_output($buffer)
{
    if (!opt_bool('html_minify') || $buffer === '') {
        return $buffer;
    }
    // 1) 先把 pre / textarea / script / style 挖出来，避免破坏代码块与脚本内容
    $blocks = array();
    $buffer = preg_replace_callback('#<(pre|textarea|script|style)\b[^>]*>.*?</\1>#is', function ($m) use (&$blocks) {
        $key = "\x01BLOCK" . count($blocks) . "\x01";
        $blocks[$key] = $m[0];
        return $key;
    }, $buffer);

    // 2) 去 HTML 注释（保留条件注释）
    $buffer = preg_replace('/<!--(?!\[if)[\s\S]*?-->/', '', $buffer);
    // 3) 折叠空白
    $buffer = preg_replace('/[ \t\r\n]+/', ' ', $buffer);
    // 4) 仅在块级标签两侧去掉空白，行内元素之间的空格保留，避免文字粘连
    $blockTags = 'div|section|article|header|footer|nav|ul|ol|li|dl|dt|dd|table|thead|tbody|tfoot|tr|td|th|h[1-6]|p|form|main|aside|figure|figcaption|blockquote|hr|br';
    $buffer = preg_replace('#\s+(</?(?:' . $blockTags . ')\b)#i', '$1', $buffer);
    $buffer = preg_replace('#(</?(?:' . $blockTags . ')\b[^>]*>)\s+#i', '$1', $buffer);

    // 5) 还原受保护区块；内联 <style> 里的换行一并压掉（CSS 不受影响）
    if ($blocks) {
        foreach ($blocks as $__k => $__html) {
            if (stripos($__html, '<style') === 0) {
                $blocks[$__k] = preg_replace('/\r?\n\s*/', ' ', $__html);
            }
        }
        $buffer = strtr($buffer, $blocks);
    }
    return trim($buffer);
}

/**
 * 文章默认封面（未设置封面时使用）
 */
function default_cover_url()
{
    $c = opt('default_cover');
    if ($c) {
        return upload_url($c);
    }
    return asset('/assets/img/cover-default.png');
}

/**
 * 站点默认社交分享图（OG image 兜底）
 */
function default_og_image_url()
{
    $c = opt('seo_og_image');
    if ($c) {
        return upload_url($c);
    }
    return asset('/assets/img/og-default.png');
}

/**
 * 顶部公告条（可关闭、可设起止日期）
 * 返回 HTML 字符串，未启用或不在有效期内返回空串
 */
function notice_bar()
{
    if (!opt_bool('notice_enable', false)) {
        return '';
    }
    $text = trim(opt('notice_text'));
    if ($text === '') {
        return '';
    }
    $today = date('Y-m-d');
    $start = trim(opt('notice_start'));
    $end = trim(opt('notice_end'));
    if ($start !== '' && $today < $start) {
        return '';
    }
    if ($end !== '' && $today > $end) {
        return '';
    }
    $key = 'n' . substr(md5($text), 0, 8);
    $link = trim(opt('notice_link'));
    $inner = $link !== ''
        ? '<a href="' . e($link) . '" target="_blank" rel="noopener nofollow">' . e($text) . '</a>'
        : '<span>' . e($text) . '</span>';
    return '<div class="notice-bar" id="noticeBar" data-key="' . $key . '" role="status">'
        . '<span class="notice-icon">' . icon('bell', '', 16) . '</span>' . $inner
        . '<button type="button" class="notice-close" aria-label="' . e(t('关闭提示')) . '">' . icon('x', '', 14) . '</button>'
        . '</div>';
}

/**
 * 搜索关键词高亮（输出已转义的 HTML）
 */
function highlight($text, $keyword)
{
    $text = e($text);
    $keyword = trim($keyword);
    if ($keyword === '') {
        return $text;
    }
    $safe = e($keyword);
    return str_ireplace($safe, '<mark class="hl">' . $safe . '</mark>', $text);
}

/**
 * 归档统计：按年月返回文章数量
 */
function archive_counts()
{
    $rows = DB::all('SELECT YEAR(published_at) AS y, MONTH(published_at) AS m, COUNT(*) AS c
        FROM ' . DB::table('posts') . " WHERE type='post' AND status='publish' AND published_at IS NOT NULL
        GROUP BY y, m ORDER BY y DESC, m DESC");
    return $rows ? $rows : array();
}


/**
 * 站点统计（页脚用）：文章数、评论数、总浏览
 * 三条 COUNT 合并成一次查询，并缓存 5 分钟，避免每次访问都扫表
 */
function site_stats($ttl = 300)
{
    $cached = Cache::get('site_stats');
    if (is_array($cached) && isset($cached['t']) && $cached['t'] > time()) {
        return $cached['d'];
    }
    $row = DB::one('SELECT
        (SELECT COUNT(*) FROM ' . DB::table('posts') . " WHERE type='post' AND status='publish') AS posts,
        (SELECT COUNT(*) FROM " . DB::table('comments') . " WHERE status='approved') AS comments,
        (SELECT COALESCE(SUM(views),0) FROM " . DB::table('posts') . ') AS views');
    $data = array(
        'posts' => (int)$row['posts'],
        'comments' => (int)$row['comments'],
        'views' => (int)$row['views'],
    );
    Cache::set('site_stats', array('t' => time() + (int)$ttl, 'd' => $data), (int)$ttl + 60);
    return $data;
}

/**
 * 伪静态状态检测
 * 返回 array('ok' => bool, 'msg' => 中文说明)
 * 检测方式：先看当前请求，再对本机 sitemap.xml 发一次 HEAD（2 秒超时），结果缓存 5 分钟
 */
function rewrite_status($force = false)
{
    if (opt('url_rewrite', '1') !== '1') {
        return array('ok' => false, 'msg' => t('已关闭：链接会带 index.php，功能可用但不利于 SEO'));
    }
    $ck = 'rewrite_state';
    if (!$force) {
        $cached = Cache::get($ck);
        if (is_array($cached) && isset($cached['t']) && $cached['t'] > time()) {
            return $cached['d'];
        }
    }
    // 当前请求本身就带 index.php，说明重写没生效（后台地址除外）
    $req = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    $__adminReqBase = function_exists('admin_base_path') ? admin_base_path() : '/admin/';
    if (strpos($req, $__adminReqBase) === false && strpos($req, 'index.php') !== false) {
        $res = array('ok' => false, 'msg' => t('未生效：地址里仍出现 index.php，请按下方规则配置服务器'));
    } elseif (!function_exists('curl_init')) {
        $res = array('ok' => true, 'msg' => t('未安装 cURL，无法自动探测，请人工访问 /sitemap.xml 确认'));
    } else {
        $ch = curl_init(site_url('/sitemap.xml'));
        curl_setopt_array($ch, array(
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 2,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ));
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $finalUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        if ($code >= 200 && $code < 300 && strpos($finalUrl, 'index.php') === false) {
            $res = array('ok' => true, 'msg' => t('已生效：/post/xxx 这类地址可直接访问'));
        } elseif ($code === 0) {
            $res = array('ok' => true, 'msg' => t('服务器禁止回环请求，无法自动探测，请人工访问 /sitemap.xml 确认'));
        } else {
            $res = array('ok' => false, 'msg' => t('未生效：/sitemap.xml 返回 %s，请检查重写规则', array($code)));
        }
    }
    Cache::set($ck, array('t' => time() + 300, 'd' => $res), 330);
    return $res;
}

/**
 * 生成伪静态规则文本（按当前站点地址自动判断是否需要子目录前缀）
 */
function rewrite_rules($server = 'nginx')
{
    $host = parse_url(site_url('/'), PHP_URL_HOST);
    $path = trim((string)parse_url(site_url('/'), PHP_URL_PATH), '/'); // 子目录，如 blog
    $sub = $path !== '' ? '/' . $path : '';

    $siteName = trim((string)opt('site_name', '岚序'));
    if ($siteName === '') { $siteName = '岚序'; }
    if ($server === 'apache') {
        $base = $path !== '' ? '/' . $path . '/' : '/';
        return "# ===== {$siteName} · Apache 伪静态（保存为站点根目录 .htaccess，或粘贴到现有 .htaccess 内）=====\n"
            . "<IfModule mod_rewrite.c>\n"
            . "    RewriteEngine On\n"
            . "    RewriteBase {$base}\n\n"
            . "    # 已存在的文件/目录直接返回（静态资源、上传图片不受影响）\n"
            . "    RewriteCond %{REQUEST_FILENAME} -f [OR]\n"
            . "    RewriteCond %{REQUEST_FILENAME} -d\n"
            . "    RewriteRule ^ - [L]\n\n"
            . "    # 其余请求全部交给单入口 index.php\n"
            . "    RewriteRule ^ index.php [L]\n"
            . "</IfModule>\n";
    }

    $loc = $sub !== '' ? $sub . '/' : '/';
    $idx = $sub . '/index.php?$query_string';
    return "# ===== {$siteName} · Nginx 伪静态（粘到 server { } 内，域名 {$host}）=====\n"
        . "location {$loc} {\n"
        . "    try_files \$uri \$uri/ {$idx};\n"
        . "}\n\n"
        . "# 静态资源长缓存（可选，提升二次访问速度）\n"
        . "location ~* ^/assets/.*\\.(css|js|png|jpg|jpeg|gif|webp|svg|woff2?|ico)$ {\n"
        . "    expires 30d;\n"
        . "    add_header Cache-Control \"public, max-age=2592000, immutable\";\n"
        . "    access_log off;\n"
        . "}\n\n"
        . "# 禁止访问敏感目录（安全必加）\n"
        . "location ~ ^/(config|storage|app|install|lang|docs)/ { return 404; }\n";
}


/**
 * 浏览量累加（即时写库）
 * 每次文章访问执行一条 UPDATE；浏览量变化后清掉站点统计和侧栏热门缓存。
 */
function bump_views($postId, $flushEvery = 1)
{
    // 浏览量按访问即时写库，不再等满 10 次才 flush；否则新站会一直停在初始值
    DB::run('UPDATE ' . DB::table('posts') . ' SET views=views+1 WHERE id=?', array((int)$postId));
    Cache::forget('site_stats');
    Cache::forget('sidebar_hot_' . locale());
}

/**
 * Redis 页脚状态（替代原性能条，仅显示连接耗时与命中次数）
 * 由前端 JS 补齐客户端指标（见 assets/js/app.js 的 perf 模块）
 */
function redis_footer_status()
{
    if (!opt_bool('redis_footer_enable', true)) {
        return '';
    }
    if (opt_bool('redis_footer_admin_only', true) && !Auth::isAdmin()) {
        return '';
    }
    $driver = (string)opt('cache_driver', 'file');
    $enabled = opt_bool('cache_enable', true);
    $status = Cache::status();
    if (!$enabled) {
        $state = t('Redis 未启用');
        $cls = 'off';
        $detail = t('缓存已关闭，所有查询直接访问数据库');
    } elseif ($driver !== 'redis') {
        $state = t('Redis 未启用 · 文件缓存');
        $cls = 'file';
        $detail = t('当前用文件缓存；启用 Redis 后命中直接读内存，省去重复 SQL');
    } elseif ($status === 'redis') {
        $state = t('Redis 已启用');
        $cls = 'ok';
        $ms = Cache::$connectMs === null ? '—' : number_format((float)Cache::$connectMs, 2) . ' ms';
        $detail = t('连接建立 %s · 本次命中 %d/%d 次', array($ms, (int)Cache::$hits, (int)Cache::$gets));
    } else {
        $state = t('Redis 连接失败 · 已回退');
        $cls = 'bad';
        $detail = Cache::$lastError !== '' ? Cache::$lastError : t('请检查 Redis 服务与扩展');
    }
    $tip = t('Redis 命中时直接读内存，省去重复 SQL；具体提速取决于页面查询量。');
    return '<div class="redis-status redis-' . e($cls) . '" title="' . e($tip) . '">'
        . '<span class="rs-dot"></span><b>' . e($state) . '</b>'
        . '<span class="rs-detail">' . e($detail) . '</span>'
        . '</div>';
}

/**
 * 检测对方网站是否放了本站链接（回链）
 * @return array [bool|null 是否回链, int HTTP 状态码, string 说明]
 */
function link_backlink_check($url)
{
    $ourHost = strtolower((string)parse_url(site_url('/'), PHP_URL_HOST));
    if ($ourHost === '' || !preg_match('#^https?://#i', $url)) {
        return array(null, 0, t('地址不合法'));
    }
    $body = '';
    $code = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; LanxuCMS-LinkCheck/1.0; +' . site_url('/') . ')',
        ));
        $body = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === '' && $err !== '') {
            return array(null, $code, t('访问失败：') . $err);
        }
    } else {
        $ctx = stream_context_create(array('http' => array('timeout' => 10, 'follow_location' => 1, 'user_agent' => 'LanxuCMS-LinkCheck/1.0'), 'ssl' => array('verify_peer' => false, 'verify_peer_name' => false)));
        $body = (string)@file_get_contents($url, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
            $code = (int)$m[1];
        }
    }
    if ($body === '') {
        return array(null, $code, t('对方页面打不开或返回空内容'));
    }
    if ($code >= 400) {
        return array(null, $code, t('对方返回 HTTP ') . $code);
    }
    $plain = strtolower($body);
    $hit = (strpos($plain, $ourHost) !== false);
    return array($hit, $code, $hit ? t('已检测到本站链接') : t('页面中没有找到本站域名 ') . $ourHost);
}
