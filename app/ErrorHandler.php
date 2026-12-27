<?php
/**
 * 全局错误与异常处理
 * 目标：任何未预料的异常都不要再给访客返回一片空白或 Apache/Nginx 的 500 页面，
 * 而是返回一个说明页面（前台友好页 / 后台简洁页 / AJAX JSON），同时把真实原因写进 storage/logs/php-error.log。
 */
class ErrorHandler
{
    public static $registered = false;

    public static function register()
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        // 只记录，不把 PHP 提示直接打到页面上（防泄露路径与 SQL）
        @ini_set('display_errors', '0');
        @ini_set('log_errors', '1');
        @ini_set('error_log', ROOT . '/storage/logs/php-error.log');

        set_error_handler(array(__CLASS__, 'handleError'));
        set_exception_handler(array(__CLASS__, 'handleException'));
        register_shutdown_function(array(__CLASS__, 'handleShutdown'));
    }

    /** 警告类错误：写日志，但不打断页面（避免 Notice 变成 500） */
    public static function handleError($no, $str, $file = '', $line = 0)
    {
        if (!(error_reporting() & $no)) {
            return false;
        }
        if (in_array($no, array(E_NOTICE, E_USER_NOTICE, E_DEPRECATED, E_USER_DEPRECATED, E_WARNING, E_USER_WARNING), true)) {
            self::log('PHP', $str . ' @ ' . $file . ':' . $line);
            return true;
        }
        // E_ERROR 等致命错误交给 shutdown 处理，这里先记下来
        self::log('FATAL', $str . ' @ ' . $file . ':' . $line);
        return false;
    }

    public static function handleException($e)
    {
        self::log('EXCEPTION', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        self::render($e);
    }

    public static function handleShutdown()
    {
        $err = error_get_last();
        if (!$err) {
            return;
        }
        $fatal = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR);
        if (!in_array($err['type'], $fatal, true)) {
            return;
        }
        self::log('SHUTDOWN', $err['message'] . ' @ ' . $err['file'] . ':' . $err['line']);
        self::render(null, $err['message']);
    }

    public static function log($type, $msg)
    {
        $line = '[' . date('Y-m-d H:i:s') . '] ' . $type . ' ' . $msg
            . ' | ' . (isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '-')
            . ' ' . (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '-')
            . ' | ip=' . (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '-') . "\n";
        @file_put_contents(ROOT . '/storage/logs/php-error.log', $line, FILE_APPEND);
    }

    /** 判断当前请求希望拿到什么格式 */
    public static function wantsJson()
    {
        if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
            return true;
        }
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            return true;
        }
        $accept = isset($_SERVER['HTTP_ACCEPT']) ? strtolower($_SERVER['HTTP_ACCEPT']) : '';
        $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        return (strpos($accept, 'application/json') !== false) || strpos($uri, '/api/') !== false;
    }

    public static function render($e = null, $fatal = '')
    {
        if (headers_sent()) {
            return;
        }
        $msg = $e ? $e->getMessage() : $fatal;
        $isAdmin = defined('MOYU_ADMIN') || (isset($_SERVER['SCRIPT_NAME']) && strpos($_SERVER['SCRIPT_NAME'], '/admin') !== false)
            || (isset($_SERVER['REQUEST_URI']) && preg_match('#/(admin|moyu-admin)#', $_SERVER['REQUEST_URI']));

        // AJAX / API：返回 JSON，前端能给出人话提示，不会整页白屏
        if (self::wantsJson()) {
            header('Content-Type: application/json; charset=utf-8', true, 500);
            echo json_encode(array(
                'ok' => false,
                'msg' => '服务器处理这条请求时出错了，已记录日志（storage/logs/php-error.log）',
                'error' => self::publicMessage($msg),
            ), JSON_UNESCAPED_UNICODE);
            return;
        }

        header('Content-Type: text/html; charset=utf-8', true, 500);
        $title = '页面出错了';
        $detail = self::publicMessage($msg);
        $home = self::baseUrl() . '/';
        $isAdminPage = $isAdmin;
        echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>'
            . '<style>body{margin:0;font-family:-apple-system,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;background:#f5f7fb;color:#26313f;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:24px}'
            . '.box{background:#fff;border-radius:16px;box-shadow:0 12px 40px rgba(20,40,80,.08);max-width:560px;width:100%;padding:36px 32px}'
            . 'h1{font-size:22px;margin:0 0 10px}p{line-height:1.8;color:#5b6675;margin:0 0 8px;font-size:14px}'
            . 'code{background:#f1f5fb;border-radius:6px;padding:2px 6px;font-size:12px;color:#3b4a5e}'
            . 'a{display:inline-block;margin-top:18px;background:#3b7ddd;color:#fff;text-decoration:none;padding:10px 20px;border-radius:9px;font-size:14px}'
            . '.hint{margin-top:14px;font-size:12px;color:#93a0b1}</style></head><body><div class="box">'
            . '<h1>页面出错了</h1>'
            . '<p>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p>错误已经记录到 <code>storage/logs/php-error.log</code>，按时间找最后一条即可定位。</p>';
        if ($isAdminPage) {
            echo '<p>常见原因：数据库某张表缺字段（升级后未执行迁移）、上传目录不可写、PHP 版本低于 8.0。</p>';
            echo '<a href="' . htmlspecialchars(function_exists('admin_url') ? admin_url() : $home . 'admin/', ENT_QUOTES, 'UTF-8') . '">返回后台</a>';
        } else {
            echo '<p>可以先刷新重试；如果一直出现，请联系站长。</p>';
            echo '<a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8') . '">返回首页</a>';
        }
        echo '<div class="hint">Lanxu CMS · ' . htmlspecialchars(defined('APP_VERSION') ? APP_VERSION : '', ENT_QUOTES, 'UTF-8') . '</div>';
        echo '</div></body></html>';
    }

    /** 给访客看的说明：不暴露 SQL、路径、账号等敏感细节 */
    private static function publicMessage($msg)
    {
        $m = (string)$msg;
        if (stripos($m, 'Unknown column') !== false) {
            return '数据库结构与程序版本不一致（缺字段），刷新一次会自动补齐；仍不行请到后台「数据库优化」执行一次结构修复。';
        }
        if (stripos($m, 'doesn\'t exist') !== false || stripos($m, 'Unknown table') !== false) {
            return '数据库缺表，通常发生在升级后。刷新一次会自动建表；仍不行请检查数据库账号权限。';
        }
        if (stripos($m, 'Access denied') !== false) {
            return '数据库账号密码不正确或权限不足，请检查 config/config.php。';
        }
        if (stripos($m, 'Connection refused') !== false || stripos($m, 'No such host') !== false) {
            return '连不上数据库服务，请确认 MySQL 已启动、地址与端口正确。';
        }
        if (stripos($m, 'Permission denied') !== false || stripos($m, 'failed to open stream') !== false) {
            return '文件或目录没有写入权限，请把 storage、uploads、config 目录设为可写（755/775）。';
        }
        if (stripos($m, 'Allowed memory size') !== false) {
            return 'PHP 内存不足，请在 php.ini 把 memory_limit 调到 256M 以上。';
        }
        if (stripos($m, 'Maximum execution time') !== false) {
            return '执行超时，通常是数据量太大；请在后台分批执行优化或清理。';
        }
        return '服务器在处理这个请求时遇到未预料的问题，已记录详细日志。';
    }

    private static function baseUrl()
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
        return ($https ? 'https://' : 'http://') . $host;
    }
}
