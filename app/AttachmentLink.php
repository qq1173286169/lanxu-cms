<?php
/**
 * 附件临时下载链接
 *
 * 后台可为附件生成带过期时间的签名链接，复制发给别人即可下载；
 * 链接只对指定附件有效，过期后返回 403，不会暴露后台或原始路径。
 */
class AttachmentLink
{
    /** 默认有效期（小时），后台可改 */
    public static function hours()
    {
        return max(1, min(720, (int)opt('attachment_temp_hours', 24)));
    }

    /** 签名密钥：首次使用时生成并写进 options，之后保持稳定 */
    private static function secret()
    {
        $s = (string)opt('attachment_temp_secret', '');
        if (strlen($s) >= 32) {
            return $s;
        }
        // 优先复用安装时生成的 app_key，不额外写库
        $appKey = (string)config('app_key');
        if (strlen($appKey) >= 16) {
            return hash('sha256', $appKey . '|attachment-temp');
        }
        try {
            $s = bin2hex(random_bytes(32));
            opt_set('attachment_temp_secret', $s);
        } catch (Exception $e) {
            // 极端情况下（数据库只读）退化为站点级稳定密钥，不生成可预测的短密钥
            $s = hash('sha256', ROOT . '|' . opt('site_url', '') . '|' . opt('site_name', ''));
        }
        return $s;
    }

    public static function sign($id, $expires)
    {
        return hash_hmac('sha256', 'attachment:' . (int)$id . ':' . (int)$expires, self::secret());
    }

    /** 生成临时链接；$hours 不传时使用后台设置 */
    public static function url($id, $hours = null)
    {
        $hours = $hours === null ? self::hours() : max(1, min(720, (int)$hours));
        $expires = time() + $hours * 3600;
        return site_url('/download/' . (int)$id . '?expires=' . $expires . '&sig=' . self::sign($id, $expires));
    }

    public static function verify($id, $expires, $sig)
    {
        $id = (int)$id;
        $expires = (int)$expires;
        if ($id <= 0 || $expires <= time() || !is_string($sig) || !preg_match('/^[a-f0-9]{64}$/i', $sig)) {
            return false;
        }
        return hash_equals(self::sign($id, $expires), strtolower($sig));
    }

    /** 前台 /download/{id} 入口：校验签名后以附件形式输出 */
    public static function serve($id)
    {
        $id = (int)$id;
        $expires = (int)get_val('expires');
        $sig = (string)get_val('sig');
        if (!self::verify($id, $expires, $sig)) {
            self::fail(403, t('链接已过期或签名无效，请让站长重新生成。'));
        }
        $a = DB::one('SELECT * FROM ' . DB::table('attachments') . ' WHERE id=? LIMIT 1', array($id));
        if (!$a) {
            self::fail(404, t('附件不存在或已被删除。'));
        }
        $path = ROOT . '/' . ltrim((string)$a['path'], '/');
        $real = realpath($path);
        $base = realpath(ROOT . '/uploads');
        if ($real && $base && strpos($real, $base . DIRECTORY_SEPARATOR) === 0 && is_file($real) && is_readable($real)) {
            self::headers($a, (int)filesize($real));
            readfile($real);
            exit;
        }
        // 对象存储且本地副本已删除：由本站代理读取，保证临时链接仍然受过期时间控制
        if (!empty($a['url']) && preg_match('#^https?://#i', (string)$a['url'])) {
            self::proxyRemote($a);
        }
        self::fail(404, t('文件不在本地，且无法从对象存储读取，请检查存储设置。'));
    }

    private static function headers($a, $size = 0)
    {
        $name = trim((string)(isset($a['name']) ? $a['name'] : ''));
        if ($name === '' || preg_match('/[\r\n"\\\\]/', $name)) {
            $name = 'attachment-' . (int)$a['id'] . '.' . preg_replace('/[^a-z0-9]/i', '', (string)$a['ext']);
        }
        $mime = trim((string)(isset($a['mime']) ? $a['mime'] : ''));
        if ($mime === '' || !preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', $mime)) {
            $mime = 'application/octet-stream';
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        if ($size > 0) {
            header('Content-Length: ' . $size);
        }
        // filename 只放 ASCII 兜底名，中文等非 ASCII 文件名交给 filename*，避免旧客户端看到乱码
        $ascii = preg_match('/^[\x20-\x7e]+$/', $name) ? $name : ('attachment-' . (int)$a['id'] . '.' . preg_replace('/[^a-z0-9]/i', '', (string)$a['ext']));
        header('Content-Disposition: attachment; filename="' . addcslashes($ascii, "\"\\") . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
    }

    private static function proxyRemote($a)
    {
        $ch = curl_init((string)$a['url']);
        if (!$ch) {
            self::fail(502, t('无法连接对象存储。'));
        }
        curl_setopt_array($ch, array(
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_USERAGENT => 'Lanxu CMS attachment proxy',
            CURLOPT_HTTPHEADER => array('Accept: */*'),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_RETURNTRANSFER => true,
        ));
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($body === false || $code < 200 || $code >= 300) {
            self::fail(502, t('对象存储读取失败（HTTP %d）。', array($code)));
        }
        // 成功拿到内容后再发下载响应头，失败时还能正常返回错误页
        self::headers($a, strlen($body));
        echo $body;
        exit;
    }

    private static function fail($code, $msg)
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        http_response_code((int)$code);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo '<!doctype html><html lang="zh-CN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . (int)$code . '</title><body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#f5f7fb;color:#1f2937;font:16px/1.7 -apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif"><div style="max-width:420px;padding:28px 30px;background:#fff;border:1px solid #e5eaf3;border-radius:16px;box-shadow:0 12px 40px rgba(31,41,55,.08)"><div style="font-size:36px;line-height:1">' . icon('lock', '', 36) . '</div><h1 style="font-size:19px;margin:12px 0 6px">' . (int)$code . '</h1><p style="margin:0;color:#64748b">' . e($msg) . '</p></div></body></html>';
        exit;
    }
}
