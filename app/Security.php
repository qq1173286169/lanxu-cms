<?php
/**
 * 墨羽博客 - 安全组件：CSRF / XSS 过滤 / 安全响应头 / 频率限制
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
        if (opt('force_https', '0') === '1' && empty($_SERVER['HTTPS']) && (empty($_SERVER['HTTP_X_FORWARDED_PROTO']) || $_SERVER['HTTP_X_FORWARDED_PROTO'] !== 'https')) {
            $url = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
            header('Location: ' . $url, true, 301);
            exit;
        }
        if (opt('csp_enable', '0') === '1') {
            header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' https:; script-src 'self' 'unsafe-inline' 'unsafe-eval' https:; font-src 'self' data: https:; frame-ancestors 'self'; base-uri 'self'");
        }
        header('X-Powered-By: MoYuCMS');
    }

    /**
     * 富文本过滤：白名单标签 + 去除事件属性与 javascript: 协议
     */
    public static function cleanHtml($html, $mode = 'post')
    {
        $html = (string)$html;
        $html = preg_replace('#<\s*(script|style|iframe|object|embed|form|input|link|meta)[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
        $html = preg_replace('#<\s*(script|style|iframe|object|embed|form|input|link|meta)[^>]*/?>#is', '', $html);
        $allow = $mode === 'comment'
            ? '<p><br><a><strong><b><em><i><code><pre><blockquote><ul><ol><li><img>'
            : '<p><br><a><strong><b><em><i><u><s><code><pre><blockquote><ul><ol><li><img><h2><h3><h4><h5><h6><table><thead><tbody><tr><th><td><hr><figure><figcaption><video><source><span><div><del><ins>';
        $html = strip_tags($html, $allow);
        $html = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
        $html = preg_replace('#(href|src)\s*=\s*(["\']?)\s*javascript:[^"\'>\s]*#i', '$1=$2#', $html);
        $html = preg_replace('#(href|src)\s*=\s*(["\']?)\s*data:text/html[^"\'>\s]*#i', '$1=$2#', $html);
        return $html;
    }

    public static function plain($text, $len = 0)
    {
        $text = strip_tags((string)$text);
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
        $keys = array('HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR');
        foreach ($keys as $k) {
            if (!empty($_SERVER[$k])) {
                $parts = explode(',', $_SERVER[$k]);
                $ip = trim($parts[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return '0.0.0.0';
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

    /** 输出验证码表单片段（未启用时返回空串） */
    public static function captchaHtml()
    {
        if (!opt_bool('login_captcha', true)) {
            return '';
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

    /** 校验验证码（一次性，10 分钟内有效） */
    public static function captchaCheck($input)
    {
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
