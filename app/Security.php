<?php
/**
 * 岚序 - 安全组件：CSRF / XSS 过滤 / 安全响应头 / 频率限制
 */
class Security
{
    public static $csrfOn = true;

    public static function boot()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
            session_set_cookie_params(array(
                'lifetime' => 0,
                'path' => '/',
                'httponly' => true,
                'secure' => $secure,
                'samesite' => 'Lax',
            ));
            session_name('MYSSID');
            @session_start();
        }
        if (empty($_SESSION['csrf_seed'])) {
            $_SESSION['csrf_seed'] = bin2hex(random_bytes(16));
        }
    }

    public static function csrfToken()
    {
        // 正常情况 bootstrap 已经 boot；安装页 / 异常入口若提前调用，也不会因 $_SESSION 未初始化而报错
        if (empty($_SESSION['csrf_seed'])) {
            self::boot();
        }
        return hash_hmac('sha256', 'csrf', $_SESSION['csrf_seed'] . date('Ymd'));
    }

    public static function csrfField()
    {
        return '<input type="hidden" name="_token" value="' . self::csrfToken() . '">';
    }

    public static function csrfCheck()
    {
        if (!self::$csrfOn) {
            return true;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return true;
        }
        $t = isset($_POST['_token']) ? (string)$_POST['_token'] : (isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? (string)$_SERVER['HTTP_X_CSRF_TOKEN'] : '');
        return $t !== '' && hash_equals(self::csrfToken(), $t);
    }

    public static function headers()
    {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-XSS-Protection: 1; mode=block');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        // HTTPS 下告诉浏览器一年内只走 HTTPS，避免被降级劫持（不加 includeSubDomains，防止误伤子域）
        $https = !empty($_SERVER['HTTPS']) || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        if ($https) {
            header('Strict-Transport-Security: max-age=31536000');
        }
        if (opt('force_https', '0') === '1' && empty($_SERVER['HTTPS']) && (empty($_SERVER['HTTP_X_FORWARDED_PROTO']) || $_SERVER['HTTP_X_FORWARDED_PROTO'] !== 'https')) {
            $url = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
            header('Location: ' . $url, true, 301);
            exit;
        }
        if (opt('csp_enable', '0') === '1') {
            header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' https:; script-src 'self' 'unsafe-inline' 'unsafe-eval' https:; font-src 'self' data: https:; connect-src 'self' https:; frame-src 'self' https:; frame-ancestors 'self'; base-uri 'self'");
        }
    }

    /**
     * 富文本过滤：白名单标签 + 去除事件属性与 javascript: 协议
     */
    public static function cleanHtml($html, $mode = 'post')
    {
        $html = (string)$html;
        $html = preg_replace('#<\s*(script|style|object|embed|form|input|link|meta)[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
        $html = preg_replace('#<\s*(script|style|object|embed|form|input|link|meta)[^>]*/?>#is', '', $html);
        $allow = $mode === 'comment'
            ? '<p><br><a><strong><b><em><i><code><pre><blockquote><ul><ol><li><img>'
            : '<p><br><a><strong><b><em><i><u><s><code><pre><blockquote><ul><ol><li><img><h2><h3><h4><h5><h6><table><thead><tbody><tr><th><td><hr><figure><figcaption><video><source><span><div><del><ins><iframe>';
        $html = strip_tags($html, $allow);
        // 只保留可信视频站的 iframe，重建为固定安全属性，避免后台被塞入任意页面
        $html = preg_replace_callback('#<iframe\b[^>]*>.*?</iframe>#is', function ($m) {
            if (!preg_match('#\bsrc\s*=\s*(["\'])(.*?)\1#is', $m[0], $sm)) {
                return '';
            }
            $src = html_entity_decode(trim($sm[2]), ENT_QUOTES, 'UTF-8');
            if (!preg_match('#^https://#i', $src)) {
                return '';
            }
            $host = strtolower((string)parse_url($src, PHP_URL_HOST));
            $allowHosts = array('player.bilibili.com', 'www.youtube.com', 'www.youtube-nocookie.com', 'youtube.com', 'player.vimeo.com', 'v.qq.com', 'player.youku.com', 'www.ixigua.com');
            $ok = false;
            foreach ($allowHosts as $h) {
                if ($host === $h || substr($host, -strlen('.' . $h)) === '.' . $h) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok) {
                return '';
            }
            return '<iframe src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" loading="lazy" allowfullscreen sandbox="allow-scripts allow-same-origin allow-presentation" referrerpolicy="no-referrer"></iframe>';
        }, $html);
        $html = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
        $html = preg_replace('#(href|src)\s*=\s*(["\']?)\s*javascript:[^"\'>\s]*#i', '$1=$2#', $html);
        $html = preg_replace('#(href|src)\s*=\s*(["\']?)\s*data:text/html[^"\'>\s]*#i', '$1=$2#', $html);
        return $html;
    }

    public static function plain($text, $len = 0)
    {
        $text = (string)$text;
        // 摘要里不展示代码块与表格内容，否则列表会出现整段 <?php / 表头 1 这类噪音
        $text = preg_replace('~<(script|style|pre|table)\b[^>]*>.*?</\1>~is', ' ', $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text);
        $text = trim($text);
        if ($len > 0 && mb_strlen($text, 'UTF-8') > $len) {
            $text = mb_substr($text, 0, $len, 'UTF-8') . '…';
        }
        return $text;
    }

    public static function ip()
    {
        // CDN / 反向代理后面，REMOTE_ADDR 往往是节点 IP。优先读 CDN 传来的真实客户端 IP。
        // 可在后台「安全」里指定具体请求头；留空 / auto 时按常见 CDN 头自动识别。
        $manual = function_exists('opt') ? trim((string)opt('real_ip_header', 'auto')) : 'auto';
        if ($manual !== '' && strtolower($manual) !== 'auto' && strtolower($manual) !== 'off') {
            $key = strtoupper(str_replace('-', '_', $manual));
            if (strpos($key, 'HTTP_') !== 0) {
                $key = 'HTTP_' . $key;
            }
            $ip = self::parseIpValue(isset($_SERVER[$key]) ? $_SERVER[$key] : '');
            if ($ip !== '') {
                return $ip;
            }
        }
        // 顺序很重要：CF / True-Client 是单值；XFF 常见为「客户端, 代理1, 代理2」
        $keys = array(
            'HTTP_CF_CONNECTING_IP',
            'HTTP_TRUE_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_X_CLIENT_IP',
            'HTTP_FORWARDED',
        );
        foreach ($keys as $k) {
            if (!empty($_SERVER[$k])) {
                $ip = self::parseIpValue($_SERVER[$k]);
                if ($ip !== '') {
                    return $ip;
                }
            }
        }
        $remote = isset($_SERVER['REMOTE_ADDR']) ? trim((string)$_SERVER['REMOTE_ADDR']) : '';
        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
    }

    /** 从 XFF / Forwarded / 单值头里取出第一个公网 IP；全是内网时退回第一个合法 IP */
    private static function parseIpValue($raw)
    {
        $raw = trim((string)$raw);
        if ($raw === '') {
            return '';
        }
        if (stripos($raw, 'for=') !== false) {
            if (preg_match_all('/for=(?:"?\[?)([0-9a-fA-F:.]+)/i', $raw, $m)) {
                $raw = implode(',', $m[1]);
            }
        }
        $parts = preg_split('/[,\s]+/', $raw);
        $first = '';
        $remote = isset($_SERVER['REMOTE_ADDR']) ? trim((string)$_SERVER['REMOTE_ADDR']) : '';
        $public = array();
        foreach ($parts as $part) {
            $ip = trim($part, " \t\"'[]");
            // IPv4 带端口：1.2.3.4:5678
            if (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $pm)) {
                $ip = $pm[1];
            }
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                continue;
            }
            if ($first === '') {
                $first = $ip;
            }
            $isPublic = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
            if ($isPublic) {
                $public[] = $ip;
            }
        }
        if ($public) {
            // 有些 CDN 会把节点 IP 放在最前面，跳过和 REMOTE_ADDR 相同的值
            foreach ($public as $ip) {
                if ($ip !== $remote) {
                    return $ip;
                }
            }
            return $public[0];
        }
        return $first;
    }

    /**
     * 简易频率限制（文件存储，跨进程安全写入）
     */
    public static function throttle($key, $max = 5, $window = 300)
    {
        $dir = ROOT . '/storage/cache/throttle';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $file = $dir . '/' . md5($key . '|' . self::ip()) . '.json';
        $now = time();
        $data = array();
        if (is_file($file)) {
            $data = json_decode((string)@file_get_contents($file), true);
            if (!is_array($data)) {
                $data = array();
            }
        }
        $hits = array();
        foreach ($data as $t) {
            if ($t > $now - $window) {
                $hits[] = $t;
            }
        }
        if (count($hits) >= $max) {
            return false;
        }
        $hits[] = $now;
        @file_put_contents($file, json_encode($hits), LOCK_EX);
        return true;
    }

    /** 频率限制还剩多少秒（用于友好提示，不改变 throttle 返回值） */
    public static function throttleWait($key, $window = 300)
    {
        $file = ROOT . '/storage/cache/throttle/' . md5($key . '|' . self::ip()) . '.json';
        if (!is_file($file)) {
            return 0;
        }
        $data = json_decode((string)@file_get_contents($file), true);
        if (!is_array($data) || !$data) {
            return 0;
        }
        $now = time();
        $oldest = 0;
        foreach ($data as $t) {
            $t = (int)$t;
            if ($t > $now - $window && ($oldest === 0 || $t < $oldest)) {
                $oldest = $t;
            }
        }
        if ($oldest === 0) {
            return 0;
        }
        return max(0, $window - ($now - $oldest));
    }

    public static function ua($ua = null)
    {
        $ua = $ua === null ? (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '') : $ua;
        $os = 'Unknown OS';
        $map = array(
            'Windows NT 10' => 'Windows 10/11', 'Windows NT 6.3' => 'Windows 8.1', 'Windows NT 6.1' => 'Windows 7',
            'Mac OS X' => 'macOS', 'Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iPadOS', 'Linux' => 'Linux',
        );
        foreach ($map as $k => $v) {
            if (stripos($ua, $k) !== false) {
                $os = $v;
                break;
            }
        }
        $browser = 'Unknown';
        $bmap = array('Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari', 'MicroMessenger' => 'WeChat', 'QQBrowser' => 'QQBrowser', 'Baiduspider' => 'Baiduspider', 'Googlebot' => 'Googlebot');
        foreach ($bmap as $k => $v) {
            if (stripos($ua, $k) !== false) {
                $browser = $v;
                break;
            }
        }
        return $browser . ' / ' . $os;
    }

    public static function rand($len = 16)
    {
        $s = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= $s[random_int(0, strlen($s) - 1)];
        }
        return $out;
    }

    public static function hash($password)
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public static function verify($password, $hash)
    {
        return password_verify($password, $hash);
    }

    public static function isBot()
    {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower($_SERVER['HTTP_USER_AGENT']) : '';
        foreach (array('bot', 'spider', 'crawl', 'slurp', 'baidu', 'google', 'bing') as $w) {
            if (strpos($ua, $w) !== false) {
                return true;
            }
        }
        return false;
    }

    /* ---------------- 登录验证码（算术题，无需 GD） ---------------- */

    /** 生成新题并把答案存入 session，返回题面，如 "3 + 8" */
    public static function captchaNew()
    {
        $a = random_int(2, 9);
        $b = random_int(2, 9);
        $_SESSION['_cap'] = array('v' => $a + $b, 't' => time());
        return $a . ' + ' . $b;
    }

    /** 当前验证码形式：math / slider / image / tencent / off；$forComment 时不受登录验证码总开关影响 */
    public static function captchaType($forComment = false)
    {
        if (!$forComment && !opt_bool('login_captcha', true)) {
            return 'off';
        }
        // 选择了腾讯云且凭据完整：人机验证交给腾讯云；凭据不完整时 Captcha::provider 已自动回退本地
        if (Captcha::provider('front') === 'tencent') {
            return 'tencent';
        }
        $t2 = (string)opt('captcha_type', 'slider');
        if (!in_array($t2, array('math', 'slider', 'image', 'off'), true)) {
            $t2 = 'slider';
        }
        // 评论验证码与登录验证码分开配置：登录侧选了 off 时，评论仍要有可用的本地校验
        if ($forComment && $t2 === 'off') {
            $t2 = 'math';
        }
        // 服务器没装 GD 时，图形验证码自动降级为算术题，不让访客卡在登录页
        if ($t2 === 'image' && !function_exists('imagecreatetruecolor')) {
            $t2 = 'math';
        }
        return $t2;
    }

    /** 滑动解锁：生成目标位置并写入 session */
    public static function sliderNew()
    {
        $x = random_int(42, 78); // 目标百分比位置
        $_SESSION['_slide'] = array('x' => $x, 't' => time());
        return $x;
    }

    /** 输出滑动解锁片段 */
    public static function sliderHtml()
    {
        $x = self::sliderNew();
        // 图库里的自定义图随机一张；一张都没传时用内置的 5 张插画背景
        $bgList = array();
        foreach (captcha_bg_paths() as $__bp) {
            $bgList[] = upload_url($__bp);
        }
        if (!$bgList) {
            $bgList = captcha_default_bgs();
        }
        $bgUrl = $bgList[array_rand($bgList)];
        $html = '<div class="slider-row' . ($bgUrl !== '' ? ' slider-has-bg' : '') . '" data-slider data-target="' . (int)$x . '">'
            . '<label>' . t('安全验证') . '</label>'
            . '<div class="slider-track" id="sliderTrack"' . ($bgUrl !== '' ? ' style="background-image:url(' . e($bgUrl) . ');background-size:cover;background-position:center"' : '') . '>'
            . ($bgUrl !== '' ? '<span class="slider-bg-mask"></span>' : '')
            . '<div class="slider-fill"></div>'
            . '<div class="slider-handle" id="sliderHandle" tabindex="0" role="slider" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">→</div>'
            . '<span class="slider-tip">' . t('按住滑块，拖到最右侧') . '</span>'
            . '</div>'
            . '<input type="hidden" name="slide_x" id="sliderValue" value="">'
            . '<p class="field-tip">' . t('拖到最右边即可，比算术题更适合手机操作。') . '</p>'
            . '</div>';
        return $html;
    }

    /** 校验滑动解锁 */
    public static function sliderCheck($input)
    {
        $s = isset($_SESSION['_slide']) ? $_SESSION['_slide'] : null;
        unset($_SESSION['_slide']);
        if (!$s) {
            return false;
        }
        if (time() - (int)$s['t'] > 600) {
            return false;
        }
        $v = (int)$input;
        // 允许 3% 误差，防止手抖；拖动不足说明是脚本
        return $v >= 90 && $v <= 105;
    }

    /* ---------------- 图形字符验证码（需要 GD） ---------------- */

    /** 生成 4 位字符并存入 session，返回字符（仅服务端用，不输出给前端） */
    public static function imageNew()
    {
        $pool = 'ABCDEFGHJKLMNPQRSTUVWXY3456789';
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= $pool[random_int(0, strlen($pool) - 1)];
        }
        $_SESSION['_capimg'] = array('v' => strtolower($code), 't' => time());
        return $code;
    }

    /** 直接输出 PNG（供 /api/captcha 调用） */
    public static function imagePng()
    {
        $code = self::imageNew();
        $w = 132;
        $h = 46;
        $im = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($im, 246, 249, 253);
        imagefilledrectangle($im, 0, 0, $w, $h, $bg);
        // 干扰线
        for ($i = 0; $i < 5; $i++) {
            $c = imagecolorallocate($im, random_int(180, 220), random_int(190, 225), random_int(200, 235));
            imageline($im, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $c);
        }
        // 噪点
        for ($i = 0; $i < 120; $i++) {
            $c = imagecolorallocate($im, random_int(170, 225), random_int(180, 230), random_int(190, 240));
            imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), $c);
        }
        $chars = str_split($code);
        $font = self::captchaFont();
        foreach ($chars as $i => $ch) {
            $c = imagecolorallocate($im, random_int(20, 90), random_int(60, 120), random_int(90, 160));
            $x = 14 + $i * 28 + random_int(-2, 2);
            if ($font !== '') {
                imagettftext($im, random_int(20, 26), random_int(-18, 18), $x, random_int(31, 39), $c, $font, $ch);
            } else {
                // 没有字体文件时用 GD 内置字体，保证任何环境都能出图
                imagestring($im, 5, $x, random_int(12, 20), $ch, $c);
            }
        }
        header('Content-Type: image/png');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        imagepng($im);
        imagedestroy($im);
    }

    /** 找一个可用的 TTF 字体，找不到就用内置字体 */
    private static function captchaFont()
    {
        // GD 没编译 FreeType 时 imagettftext 不存在，直接用内置字体画字
        if (!function_exists('imagettftext')) {
            return '';
        }
        $cands = array(
            ROOT . '/assets/fonts/captcha.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        );
        foreach ($cands as $f) {
            if (is_file($f)) {
                return $f;
            }
        }
        return '';
    }

    /** 输出验证码表单片段（未启用时返回空串）；$forceType='math' 用于后台登录，不依赖前端脚本 */
    public static function captchaHtml($forceType = '', $forComment = false)
    {
        $type = self::captchaType($forComment);
        if ($forceType === 'math') {
            // 后台登录固定算术题：不受前台验证码总开关影响，第三方故障也不会锁死后台
            $type = 'math';
        }
        if ($type === 'off') {
            return '';
        }
        if ($type === 'tencent') {
            return Captcha::tencentHtml();
        }
        if ($type === 'slider') {
            return self::sliderHtml();
        }
        if ($type === 'image') {
            return '<div class="captcha-row">'
                . '<label>' . t('安全验证') . '</label>'
                . '<div class="captcha-box">'
                . '<img class="captcha-img" id="captchaImg" src="' . e(site_url('/api/captcha?img=1&r=' . random_int(1000, 9999))) . '" alt="' . e(t('验证码')) . '" width="132" height="46">'
                . '<input type="text" name="captcha" id="captchaInput" maxlength="6" autocomplete="off" required placeholder="' . e(t('输入图中字符')) . '" style="width:120px">'
                . '<button type="button" class="captcha-refresh" id="captchaRefresh" data-url="' . e(site_url('/api/captcha')) . '">' . t('换一张') . '</button>'
                . '</div>'
                . '<p class="field-tip">' . t('看不清可以点「换一张」，不区分大小写。') . '</p>'
                . '</div>';
        }
        $q = self::captchaNew();
        return '<div class="captcha-row">'
            . '<label>' . t('安全验证') . '</label>'
            . '<div class="captcha-box">'
            . '<span class="captcha-q" id="captchaQ">' . e($q) . ' = ?</span>'
            . '<input type="text" name="captcha" id="captchaInput" inputmode="numeric" pattern="[0-9]*" maxlength="3" autocomplete="off" required placeholder="' . e(t('请输入计算结果')) . '">'
            . '<button type="button" class="captcha-refresh" id="captchaRefresh" data-url="' . e(site_url('/api/captcha')) . '">' . t('换一题') . '</button>'
            . '</div>'
            . '<p class="field-tip">' . t('为防止机器人暴力尝试，请先算出左侧结果再登录。') . '</p>'
            . '</div>';
    }

    /** 校验验证码（一次性，10 分钟内有效）；$forceType='math' 用于后台登录 */
    public static function captchaCheck($input, $forceType = '', $forComment = false)
    {
        $type = self::captchaType($forComment);
        if ($forceType === 'math') {
            // 后台登录固定校验算术题，即使前台验证码总开关关闭也不放行
            $type = 'math';
        } elseif ($type === 'off') {
            return true;
        }
        if ($type === 'tencent') {
            return Captcha::tencentVerify(
                isset($_POST['captcha_ticket']) ? $_POST['captcha_ticket'] : '',
                isset($_POST['captcha_randstr']) ? $_POST['captcha_randstr'] : ''
            );
        }
        if ($type === 'slider') {
            return self::sliderCheck(isset($_POST['slide_x']) ? $_POST['slide_x'] : 0);
        }
        if ($type === 'image') {
            $c = isset($_SESSION['_capimg']) ? $_SESSION['_capimg'] : null;
            unset($_SESSION['_capimg']);
            if (!$c || time() - (int)$c['t'] > 600) {
                return false;
            }
            return strtolower(trim((string)$input)) === (string)$c['v'];
        }
        $c = isset($_SESSION['_cap']) ? $_SESSION['_cap'] : null;
        unset($_SESSION['_cap']);
        if (!$c) {
            return false;
        }
        if (time() - (int)$c['t'] > 600) {
            return false;
        }
        return trim((string)$input) !== '' && (int)trim((string)$input) === (int)$c['v'];
    }
}
