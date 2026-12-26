<?php
/**
 * 岚序 - 在线客服
 *
 * 设计目标：
 *   1. 访客不用注册也能聊，右下角气泡点开即用
 *   2. 站长在后台「在线客服」页保持打开即算在线；前台据此判断显示"在线"还是"留言 + 邮件"
 *   3. 真正的留言会写库，站长离线也不丢；同时可以发一封邮件到站长邮箱
 *   4. 所有查询都走 PDO 预处理，消息内容一律去标签，避免 XSS 与注入
 */
class Chat
{
    /** 登录用户每个会话最多可发图片数（防止把客服当图床） */
    const USER_IMG_LIMIT = 2;

    private static $ready = false;

    /** 建表（懒加载，只跑一次；已存在就跳过，不影响老站） */
    public static function ensure()
    {
        if (self::$ready || !DB::pdo()) {
            return self::$ready;
        }
        if (!has_table('chat_conversations')) {
            try {
                DB::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . DB::raw('chat_conversations') . ' (
                    `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                    `visitor` varchar(64) NOT NULL,
                    `name` varchar(60) DEFAULT \'\',
                    `contact` varchar(120) DEFAULT \'\',
                    `user_id` int(11) unsigned NOT NULL DEFAULT 0,
                    `ip` varchar(64) DEFAULT \'\',
                    `ua` varchar(255) DEFAULT \'\',
                    `last_at` datetime DEFAULT NULL,
                    `created_at` datetime DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uk_visitor` (`visitor`),
                    KEY `idx_last` (`last_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
                DB::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . DB::raw('chat_messages') . ' (
                    `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                    `conv_id` int(11) unsigned NOT NULL,
                    `sender` varchar(10) NOT NULL DEFAULT \'user\',
                    `content` text,
                    `read_admin` tinyint(1) NOT NULL DEFAULT 0,
                    `read_user` tinyint(1) NOT NULL DEFAULT 0,
                    `created_at` datetime DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    KEY `idx_conv` (`conv_id`,`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            } catch (Exception $e) {
                self::log('建表失败：' . $e->getMessage());
                return false;
            }
        }
        self::$ready = true;
        return true;
    }

    /** 访客标识：优先 Cookie，退化为 session，保证同一浏览器始终是一个会话 */
    public static function visitorKey()
    {
        if (!empty($_COOKIE['moyu_cid']) && preg_match('/^[a-f0-9]{32}$/', $_COOKIE['moyu_cid'])) {
            return $_COOKIE['moyu_cid'];
        }
        $key = bin2hex(random_bytes(16));
        setcookie('moyu_cid', $key, time() + 86400 * 180, '/', '', !empty($_SERVER['HTTPS']), true);
        $_COOKIE['moyu_cid'] = $key;
        return $key;
    }

    public static function conv($create = false)
    {
        if (!self::ensure()) {
            return null;
        }
        $key = self::visitorKey();
        $row = DB::one('SELECT * FROM ' . DB::table('chat_conversations') . ' WHERE visitor=? LIMIT 1', array($key));
        if ($row) {
            return $row;
        }
        if (!$create) {
            return null;
        }
        $u = Auth::check() ? Auth::user() : null;
        $id = DB::insert('chat_conversations', array(
            'visitor' => $key,
            'name' => $u ? ($u['nickname'] !== '' ? $u['nickname'] : $u['username']) : '',
            'contact' => $u ? $u['email'] : '',
            'user_id' => $u ? (int)$u['id'] : 0,
            'ip' => Security::ip(),
            'ua' => mb_substr(Security::ua(), 0, 255),
            'last_at' => date('Y-m-d H:i:s'),
            'created_at' => date('Y-m-d H:i:s'),
        ));
        return DB::one('SELECT * FROM ' . DB::table('chat_conversations') . ' WHERE id=?', array($id));
    }

    public static function addMessage($convId, $sender, $content)
    {
        $content = trim(strip_tags((string)$content));
        $content = mb_substr($content, 0, 1000);
        if ($content === '') {
            return 0;
        }
        // 客服消息同样过内容审查：只替换不拦截，避免访客发不出去
        if (class_exists('Review')) {
            $content = Review::replace($content);
        }
        $id = DB::insert('chat_messages', array(
            'conv_id' => (int)$convId,
            'sender' => $sender === 'admin' ? 'admin' : 'user',
            'content' => $content,
            'read_admin' => $sender === 'admin' ? 1 : 0,
            'read_user' => $sender === 'admin' ? 0 : 1,
            'created_at' => date('Y-m-d H:i:s'),
        ));
        DB::run('UPDATE ' . DB::table('chat_conversations') . ' SET last_at=? WHERE id=?', array(date('Y-m-d H:i:s'), (int)$convId));
        return $id;
    }

    /** 客服图片目录（相对站点根） */
    public static function imageDir($month = '')
    {
        return '/uploads/chat/' . ($month !== '' ? $month . '/' : '');
    }

    /** 访客 / 站长在客服里发图片：只接受常见图片格式，落到 uploads/chat/年月/ */
    public static function saveImage($file)
    {
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return array(false, '', t('没有收到文件'));
        }
        if ((int)$file['error'] !== UPLOAD_ERR_OK) {
            return array(false, '', t('上传失败，错误码：%d', array((int)$file['error'])));
        }
        $maxMb = max(1, (float)opt('chat_img_max', 2));
        if ($file['size'] > $maxMb * 1024 * 1024) {
            return array(false, '', t('图片超过 %s MB，请压缩后再发', array($maxMb)));
        }
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)) {
            return array(false, '', t('只支持 jpg / png / gif / webp 图片'));
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || empty($info['mime']) || strpos((string)$info['mime'], 'image/') !== 0) {
            return array(false, '', t('这个文件不是有效的图片'));
        }
        $month = date('Ym');
        $dir = ROOT . '/uploads/chat/' . $month;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return array(false, '', t('目录不可写，请检查 uploads 权限'));
        }
        $name = date('d') . '-' . bin2hex(random_bytes(6)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            return array(false, '', t('保存失败，请稍后重试'));
        }
        @chmod($dir . '/' . $name, 0644);
        return array(true, '/uploads/chat/' . $month . '/' . $name, '');
    }

    /** 判断一条消息是否是图片消息，是则返回图片地址 */
    public static function imageOf($content)
    {
        if (preg_match('#^\[img\](/uploads/chat/[A-Za-z0-9_\-/\.]+\.(?:jpg|jpeg|png|gif|webp))\[/img\]$#i', trim((string)$content), $m)) {
            return $m[1];
        }
        return '';
    }

    /** 统计某个会话里用户已发图片数（只算 user，不把站长回复的图算进去） */
    public static function imageCount($convId)
    {
        if (!self::ensure()) {
            return 0;
        }
        return (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('chat_messages') . '
                             WHERE conv_id=? AND sender=? AND content LIKE ?', array((int)$convId, 'user', '[img]%[/img]'));
    }

    /** 当前会话还剩几张图片额度 */
    public static function imageLeft($convId)
    {
        return max(0, self::USER_IMG_LIMIT - self::imageCount($convId));
    }

    /**
     * 写入一条图片消息。锁住会话行后再数一次，避免两个请求同时上传时都以为还剩额度，
     * 最终发出第 3、4 张。失败时调用方负责删除已经落盘的文件。
     */
    public static function addImageMessage($convId, $url)
    {
        $convId = (int)$convId;
        if ($convId <= 0) {
            return array(false, t('会话创建失败，请刷新页面重试'));
        }
        $pdo = DB::pdo();
        if (!$pdo) {
            return array(false, t('客服功能暂时不可用，请稍后再试'));
        }
        try {
            $pdo->beginTransaction();
            $lock = DB::one('SELECT id FROM ' . DB::table('chat_conversations') . ' WHERE id=? FOR UPDATE', array($convId));
            if (!$lock) {
                DB::rollback();
                return array(false, t('会话创建失败，请刷新页面重试'));
            }
            if (self::imageCount($convId) >= self::USER_IMG_LIMIT) {
                DB::rollback();
                return array(false, t('每个会话最多发送 %d 张图片', array(self::USER_IMG_LIMIT)));
            }
            $id = self::addMessage($convId, 'user', '[img]' . $url . '[/img]');
            if (!$id) {
                DB::rollback();
                return array(false, t('图片发送失败，请稍后再试'));
            }
            DB::commit();
            return array(true, $id);
        } catch (Exception $e) {
            DB::rollback();
            self::log('客服图片写入失败：' . $e->getMessage());
            return array(false, t('图片发送失败，请稍后再试'));
        }
    }

    public static function messages($convId, $since = 0)
    {
        return DB::all('SELECT id, sender, content, created_at FROM ' . DB::table('chat_messages') . '
                         WHERE conv_id=? AND id>? ORDER BY id ASC LIMIT 100', array((int)$convId, (int)$since));
    }

    public static function unreadForAdmin()
    {
        if (!self::ensure()) {
            return 0;
        }
        return (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('chat_messages') . ' WHERE sender=? AND read_admin=0', array('user'));
    }

    public static function markRead($convId, $who = 'admin')
    {
        $col = $who === 'admin' ? 'read_admin' : 'read_user';
        DB::run('UPDATE ' . DB::table('chat_messages') . ' SET ' . $col . '=1 WHERE conv_id=? AND ' . $col . '=0', array((int)$convId));
    }

    /** 站长在线心跳（后台客服页轮询写入，不用数据库，避免每次轮询都写库） */
    public static function adminOnline()
    {
        $f = ROOT . '/storage/cache/chat_admin_seen';
        $t = is_file($f) ? (int)@file_get_contents($f) : 0;
        return $t > time() - 70;
    }

    public static function touchAdmin()
    {
        $f = ROOT . '/storage/cache/chat_admin_seen';
        // 20 秒内只写一次：后台每个请求都写文件会造成不必要的磁盘 IO
        $last = @filemtime($f);
        if ($last && time() - $last < 20) {
            return;
        }
        @file_put_contents($f, (string)time(), LOCK_EX);
    }

    /** IP 黑名单：支持精确 IP 与 192.168.1.* 这种前缀通配 */
    public static function blockedIps()
    {
        $raw = (string)opt('chat_blocked_ips', '');
        $out = array();
        foreach (preg_split('/[\r\n,]+/', $raw) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $out[] = $line;
            }
        }
        return $out;
    }

    public static function isBlocked($ip)
    {
        $ip = (string)$ip;
        if ($ip === '' || $ip === '0.0.0.0') {
            return false;
        }
        foreach (self::blockedIps() as $rule) {
            if ($rule === $ip) {
                return true;
            }
            if (substr($rule, -2) === '.*') {
                $prefix = substr($rule, 0, -1); // 保留末尾的点
                if (strpos($ip, $prefix) === 0) {
                    return true;
                }
            }
        }
        return false;
    }

    /** 拉黑一个 IP（去重，最多保存 2000 条，防止选项膨胀） */
    public static function blockIp($ip)
    {
        $ip = trim((string)$ip);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        $list = self::blockedIps();
        if (in_array($ip, $list, true)) {
            return true;
        }
        $list[] = $ip;
        if (count($list) > 2000) {
            $list = array_slice($list, -2000);
        }
        opt_set('chat_blocked_ips', implode("\n", $list));
        Cache::flush();
        return true;
    }

    public static function unblockIp($ip)
    {
        $ip = trim((string)$ip);
        if ($ip === '') {
            return false;
        }
        $list = array();
        foreach (self::blockedIps() as $one) {
            // 精确匹配直接移除；如果是 114.114.114.* 这种网段规则，也一并移除，
            // 否则会出现「点了解除但 isBlocked 仍然为真」的假解除。
            if ($one === $ip) {
                continue;
            }
            if (substr($one, -2) === '.*') {
                $prefix = substr($one, 0, -1);
                if (strpos($ip, $prefix) === 0) {
                    continue;
                }
            }
            $list[] = $one;
        }
        opt_set('chat_blocked_ips', implode("\n", $list));
        Cache::flush();
        return true;
    }

    /** 微信/邮件都靠 SMTP：站长离线时把留言发到指定邮箱 */
    public static function mailToAdmin($name, $contact, $content)
    {
        $to = trim((string)opt('chat_email', ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $to = trim((string)opt('mail_from', ''));
        }
        if ($to === '' || !Mailer::ready()) {
            return array(false, t('站长还没有配置收件邮箱或 SMTP'));
        }
        $body = '<p style="line-height:1.9">' . t('来自在线客服的留言：') . '</p>'
            . '<p style="line-height:1.9">' . t('称呼：') . e($name !== '' ? $name : t('访客')) . '<br>'
            . t('联系方式：') . e($contact !== '' ? $contact : t('未填写')) . '<br>'
            . t('时间：') . date('Y-m-d H:i:s') . '<br>'
            . t('IP：') . e(Security::ip()) . '</p>'
            . '<div style="padding:12px 14px;background:#f6f8fb;border-radius:10px;line-height:1.9">' . nl2br(e($content)) . '</div>';
        return Mailer::send($to, '【' . opt('site_name', 'Lanxu CMS') . '】' . t('新的客服留言'), Mailer::wrap(t('新的客服留言'), $body));
    }

    public static function log($msg)
    {
        $dir = ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/chat.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
    }
}
