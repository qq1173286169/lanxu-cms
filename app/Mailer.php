<?php
/**
 * 岚序 - 极简发信（零依赖）
 *
 * 两条发信通道，按顺序尝试：
 *   1. SMTP：支持 ssl / tls / none，后台填好账号即可用；
 *   2. 主机 mail()：没有 SMTP 时走服务器自己的 sendmail / 邮件服务，
 *      这也是 WordPress 在没配置 SMTP 时仍能发通知的方式。
 *
 * 安全提醒（后台入口、站点地址变更）使用 sendCritical()，即使后台没开 SMTP、
 * 或关掉了主机兜底开关，也会尝试用主机 mail() 发出去，避免“地址被改了却没人知道”。
 */
class Mailer
{
    /** 后台是否填写了 SMTP 服务器（不判断总开关） */
    public static function smtpConfigured()
    {
        return trim((string)opt('smtp_host', '')) !== '';
    }

    /** SMTP 是否已启用且填了服务器 */
    public static function smtpReady()
    {
        return opt_bool('mail_enable', false) && self::smtpConfigured();
    }

    /** 主机 PHP mail() 是否可用（可忽略后台兜底开关，供安全提醒使用） */
    public static function hostReady($ignoreToggle = false)
    {
        if (!function_exists('mail')) {
            return false;
        }
        if (!$ignoreToggle && !opt_bool('mail_fallback', true)) {
            return false;
        }
        // Linux 下 mail() 依赖 sendmail 可执行文件；不存在时直接判定不可用，
        // 避免调用 mail() 时 shell 往页面/日志里吐「sendmail: not found」。
        if (DIRECTORY_SEPARATOR === '/') {
            $path = trim((string)ini_get('sendmail_path'));
            if ($path === '') {
                $path = '/usr/sbin/sendmail -t -i';
            }
            $parts = preg_split('/\s+/', $path);
            $bin = isset($parts[0]) ? trim((string)$parts[0]) : '';
            if ($bin === '' || $bin[0] !== '/' || !is_file($bin)) {
                return false;
            }
        }
        return true;
    }

    /** 是否至少有一条可用发信通道 */
    public static function ready()
    {
        return self::smtpReady() || self::hostReady();
    }

    /** 后台状态标签：明确当前走哪条通道 */
    public static function channelLabel()
    {
        if (self::smtpReady()) {
            return t('SMTP 已就绪');
        }
        if (self::hostReady()) {
            return t('主机 mail() 可用');
        }
        if (self::smtpConfigured()) {
            return t('SMTP 已填写但未启用');
        }
        return t('未配置发信');
    }

    /**
     * 发送一封 HTML 邮件（普通通知）
     * @return array array(bool 是否成功, string 说明)
     */
    public static function send($to, $subject, $html)
    {
        return self::deliver($to, $subject, $html, false);
    }

    /**
     * 发送安全提醒：SMTP 不可用时强制尝试主机 mail()，不受“主机兜底”开关限制。
     * 用于后台入口、站点地址这类安全敏感变更。
     */
    public static function sendCritical($to, $subject, $html)
    {
        return self::deliver($to, $subject, $html, true);
    }

    /** 统一投递：先 SMTP，再主机 mail()；所有异常都转成可读错误，不抛 500 */
    private static function deliver($to, $subject, $html, $critical)
    {
        $to = trim((string)$to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return array(false, t('收件邮箱格式不正确'));
        }
        $errors = array();
        $trySmtp = $critical ? self::smtpConfigured() : self::smtpReady();
        if ($trySmtp) {
            try {
                $res = self::smtpSend($to, $subject, $html);
            } catch (Throwable $e) {
                $res = array(false, t('SMTP 发信异常，请检查服务器配置'));
            }
            if ($res[0]) {
                return $res;
            }
            $errors[] = $res[1];
        }
        $tryHost = $critical ? self::hostReady(true) : self::hostReady();
        if ($tryHost) {
            try {
                $res = self::hostSend($to, $subject, $html);
            } catch (Throwable $e) {
                $res = array(false, t('主机 mail() 发信异常，请检查主机邮件服务'));
            }
            if ($res[0]) {
                return $res;
            }
            $errors[] = $res[1];
        }
        if (!$errors) {
            if (!self::smtpConfigured() && !self::hostReady(true)) {
                return array(false, t('没有可用的发信通道：请配置 SMTP，或在主机开启 PHP mail()'));
            }
            return array(false, t('后台未开启邮件通知，邮件未发送'));
        }
        return array(false, implode('；', array_values(array_unique($errors))));
    }

    /** 发件邮箱：优先后台“发件人邮箱”，其次 SMTP 账号，最后按站点域名生成 */
    private static function fromAddress()
    {
        $from = trim((string)opt('mail_from', ''));
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $from = trim((string)opt('smtp_user', ''));
        }
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $host = parse_url(site_url('/'), PHP_URL_HOST);
            $host = is_string($host) ? preg_replace('/^www\./i', '', $host) : '';
            $from = 'no-reply@' . ($host !== '' ? $host : 'localhost');
        }
        return $from;
    }

    /** SMTP 纯 socket 发送 */
    private static function smtpSend($to, $subject, $html)
    {
        $host = trim((string)opt('smtp_host', ''));
        if ($host === '') {
            return array(false, t('还没有填写 SMTP 服务器'));
        }
        $port = (int)opt('smtp_port', 465);
        $secure = (string)opt('smtp_secure', 'ssl');
        if (!in_array($secure, array('ssl', 'tls', 'none'), true)) {
            $secure = 'ssl';
        }
        $user = (string)opt('smtp_user', '');
        $pass = (string)opt('smtp_pass', '');
        $from = self::fromAddress();
        $siteName = (string)opt('site_name', 'Lanxu CMS');

        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create(array('ssl' => array('verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true)));
        $fp = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            return array(false, t('连接邮件服务器失败：%s', array($errstr ? $errstr : ('#' . $errno))));
        }
        stream_set_timeout($fp, 12);

        $read = function () use ($fp) {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $cmd = function ($command, $expect) use ($fp, $read) {
            if ($command !== null) {
                fwrite($fp, $command . "\r\n");
            }
            $resp = $read();
            $code = (int)substr($resp, 0, 3);
            return in_array($code, (array)$expect, true) ? $resp : false;
        };

        if ($cmd(null, 220) === false) {
            fclose($fp);
            return array(false, t('邮件服务器未正常响应'));
        }
        $ehloHost = isset($_SERVER['HTTP_HOST']) ? preg_replace('/:\d+$/', '', (string)$_SERVER['HTTP_HOST']) : 'localhost';
        $ehloHost = preg_replace('/[^A-Za-z0-9.\-]/', '', $ehloHost);
        if ($ehloHost === '') {
            $ehloHost = 'localhost';
        }
        $ehlo = $cmd('EHLO ' . $ehloHost, 250);
        if ($ehlo === false) {
            $ehlo = $cmd('HELO ' . $ehloHost, 250);
            if ($ehlo === false) {
                fclose($fp);
                return array(false, t('SMTP 握手失败（EHLO）'));
            }
        }
        if ($secure === 'tls') {
            if ($cmd('STARTTLS', 220) === false) {
                fclose($fp);
                return array(false, t('STARTTLS 升级失败，可尝试把加密方式改为 ssl'));
            }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($fp);
                return array(false, t('TLS 加密协商失败'));
            }
            $cmd('EHLO ' . $ehloHost, 250);
        }
        if ($user !== '') {
            if ($cmd('AUTH LOGIN', 334) === false) {
                fclose($fp);
                return array(false, t('服务器不支持 AUTH LOGIN，请确认账号密码或换用授权码'));
            }
            if ($cmd(base64_encode($user), 334) === false) {
                fclose($fp);
                return array(false, t('邮箱账号被拒绝'));
            }
            if ($cmd(base64_encode($pass), 235) === false) {
                fclose($fp);
                return array(false, t('邮箱密码/授权码错误（QQ、163 必须用「授权码」而不是登录密码）'));
            }
        }
        if ($cmd('MAIL FROM:<' . $from . '>', 250) === false) {
            fclose($fp);
            return array(false, t('发件人被拒绝，请检查发件邮箱是否与 SMTP 账号一致'));
        }
        if ($cmd('RCPT TO:<' . $to . '>', array(250, 251)) === false) {
            fclose($fp);
            return array(false, t('收件人被拒绝：%s', array($to)));
        }
        if ($cmd('DATA', 354) === false) {
            fclose($fp);
            return array(false, t('服务器拒绝接收邮件内容'));
        }

        $headers = array(
            'Date: ' . date('r'),
            'From: =?UTF-8?B?' . base64_encode($siteName) . '?= <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Message-ID: <' . md5(uniqid('', true)) . '@' . $ehloHost . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'X-Mailer: Lanxu CMS',
        );
        $body = chunk_split(base64_encode($html), 76, "\r\n");
        $data = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        // 行首的点要转义，否则会被当成结束符
        $data = preg_replace('/^\./m', '..', $data);
        if ($cmd($data . "\r\n.", 250) === false) {
            fclose($fp);
            return array(false, t('邮件内容被服务器拒收（可能被判定为垃圾邮件）'));
        }
        $cmd('QUIT', 221);
        fclose($fp);
        return array(true, t('已通过 SMTP 发送'));
    }

    /** 主机 mail() 发送：没有 SMTP 时的兜底，也是 WordPress 默认通知方式 */
    private static function hostSend($to, $subject, $html)
    {
        if (!function_exists('mail')) {
            return array(false, t('主机禁用了 PHP mail()，无法兜底发信'));
        }
        $from = self::fromAddress();
        $siteName = (string)opt('site_name', 'Lanxu CMS');
        $headers = array(
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'From: =?UTF-8?B?' . base64_encode($siteName) . '?= <' . $from . '>',
            'Reply-To: ' . $from,
            'X-Mailer: Lanxu CMS',
        );
        $body = chunk_split(base64_encode($html), 76, "\r\n");
        $subjectEncoded = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $params = DIRECTORY_SEPARATOR === '/' ? '-f' . $from : '';
        if (function_exists('error_clear_last')) {
            error_clear_last();
        }
        $ok = @mail($to, $subjectEncoded, $body, implode("\r\n", $headers), $params);
        if (!$ok) {
            $last = function_exists('error_get_last') ? error_get_last() : null;
            $detail = is_array($last) && !empty($last['message']) ? $last['message'] : '';
            return array(false, $detail !== ''
                ? t('主机 mail() 发送失败：%s', array($detail))
                : t('主机 mail() 发送失败，请检查主机是否开放 sendmail / 邮件服务'));
        }
        return array(true, t('已通过主机 mail() 发送'));
    }

    /**
     * 统一邮件外壳，保证各处验证码邮件样式一致
     * @param string $footerHtml 自定义底部说明；留空使用默认文案
     */
    public static function wrap($title, $bodyHtml, $footerHtml = '')
    {
        $site = e(opt('site_name', 'Lanxu CMS'));
        $url = e(site_url('/'));
        $footer = $footerHtml !== '' ? $footerHtml : t('本邮件由系统自动发送，请勿直接回复。若非本人操作，请忽略。');
        return '<div style="max-width:560px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,\'Helvetica Neue\',Arial,\'PingFang SC\',\'Microsoft YaHei\',sans-serif;color:#1f2937">'
            . '<div style="padding:22px 0;border-bottom:1px solid #eef1f6"><a href="' . $url . '" style="font-size:18px;font-weight:700;color:#2563eb;text-decoration:none">' . $site . '</a></div>'
            . '<div style="padding:26px 0"><h2 style="font-size:19px;margin:0 0 14px">' . e($title) . '</h2>' . $bodyHtml . '</div>'
            . '<div style="padding:16px 0;border-top:1px solid #eef1f6;font-size:12px;color:#9aa6b6">' . $footer . '</div></div>';
    }
}
