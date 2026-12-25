<?php
/**
 * 岚序 - 极简 SMTP 发信（零依赖，纯 socket 实现）
 *
 * 支持三种加密方式：
 *   ssl  —— 465 端口，连上就是 TLS（QQ / 163 / 阿里云企业邮常用）
 *   tls  —— 587 端口，先明文连接再 STARTTLS 升级（Gmail / Outlook 常用）
 *   none —— 25 端口，内网中继或本机 sendmail 中转
 */
class Mailer
{
    /** 是否具备发信条件（后台开启 + 填了服务器） */
    public static function ready()
    {
        return opt_bool('mail_enable', false) && trim((string)opt('smtp_host', '')) !== '';
    }

    /**
     * 发送一封 HTML 邮件
     * @return array array(bool 是否成功, string 说明)
     */
    public static function send($to, $subject, $html)
    {
        if (!self::ready()) {
            return array(false, t('后台未开启 SMTP 发信，无法发送邮件'));
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return array(false, t('收件邮箱格式不正确'));
        }
        $host = trim((string)opt('smtp_host', ''));
        $port = (int)opt('smtp_port', 465);
        $secure = (string)opt('smtp_secure', 'ssl');
        $user = (string)opt('smtp_user', '');
        $pass = (string)opt('smtp_pass', '');
        $from = trim((string)opt('mail_from', '')) !== '' ? trim((string)opt('mail_from', '')) : $user;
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
        $ehloHost = isset($_SERVER['HTTP_HOST']) ? preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']) : 'localhost';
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
        return array(true, t('已发送'));
    }

    /** 统一邮件外壳，保证各处验证码邮件样式一致 */
    public static function wrap($title, $bodyHtml)
    {
        $site = e(opt('site_name', 'Lanxu CMS'));
        $url = e(site_url('/'));
        return '<div style="max-width:560px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,\'Helvetica Neue\',Arial,\'PingFang SC\',\'Microsoft YaHei\',sans-serif;color:#1f2937">'
            . '<div style="padding:22px 0;border-bottom:1px solid #eef1f6"><a href="' . $url . '" style="font-size:18px;font-weight:700;color:#2563eb;text-decoration:none">' . $site . '</a></div>'
            . '<div style="padding:26px 0"><h2 style="font-size:19px;margin:0 0 14px">' . e($title) . '</h2>' . $bodyHtml . '</div>'
            . '<div style="padding:16px 0;border-top:1px solid #eef1f6;font-size:12px;color:#9aa6b6">本邮件由系统自动发送，请勿直接回复。若非本人操作，请忽略。</div></div>';
    }
}
