<?php
/**
 * 墨羽博客 - 邮箱验证码（注册 / 注销 / 改邮箱 共用）
 *
 * 设计要点：
 *   - 验证码只存库、不落 session，换浏览器、换设备都能校验
 *   - 6 位数字，默认 10 分钟过期，用一次立即作废
 *   - 三重频率限制：同邮箱 60 秒一封、同邮箱每小时 5 封、同 IP 每小时 20 封
 *   - 邮箱后缀白名单：后台填了才限制，留空表示任何邮箱都允许
 */
class EmailCode
{
    /** 清理过期验证码（低频触发，不为发信单独加一次删除） */
    private static function gc()
    {
        if (mt_rand(1, 20) === 1) {
            DB::run('DELETE FROM ' . DB::table('email_codes') . ' WHERE created_at < ?', array(date('Y-m-d H:i:s', time() - 172800)));
        }
    }

    /** 邮箱后缀是否被允许（后台白名单，逗号分隔，留空不限） */
    public static function suffixAllowed($email)
    {
        $raw = strtolower(trim((string)opt('email_allow_suffix', '')));
        if ($raw === '') {
            return true;
        }
        $list = array_filter(array_map(function ($x) {
            $x = trim($x);
            $x = ltrim($x, '@');
            return strtolower($x);
        }, preg_split('/[,，\s]+/u', $raw)));
        if (!$list) {
            return true;
        }
        $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));
        foreach ($list as $suffix) {
            if ($domain === $suffix || substr($domain, -strlen('.' . $suffix)) === '.' . $suffix) {
                return true;
            }
        }
        return false;
    }

    /** 后台提示用：允许的后缀清单文案 */
    public static function suffixHint()
    {
        $raw = trim((string)opt('email_allow_suffix', ''));
        return $raw === '' ? t('不限制（任何邮箱都能注册）') : $raw;
    }

    /**
     * 生成并发送验证码
     * @param string $purpose register / logout
     * @return array array(bool 成功, string 提示)
     */
    public static function issue($email, $purpose = 'register')
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return array(false, t('邮箱格式不正确'));
        }
        if (!self::suffixAllowed($email)) {
            return array(false, t('本站只接受这些邮箱后缀：%s', array(self::suffixHint())));
        }
        if (!Mailer::ready()) {
            return array(false, t('后台还没有配置 SMTP 发信，暂时无法发送验证码，请联系站长'));
        }
        // 同邮箱 60 秒内不重复发
        $last = DB::one('SELECT created_at FROM ' . DB::table('email_codes') . ' WHERE email=? AND purpose=? ORDER BY id DESC LIMIT 1', array($email, $purpose));
        if ($last && strtotime($last['created_at']) > time() - 60) {
            return array(false, t('验证码刚发过，请 60 秒后再试'));
        }
        // 同邮箱每小时最多 5 封
        $hourAgo = date('Y-m-d H:i:s', time() - 3600);
        $cnt = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('email_codes') . ' WHERE email=? AND created_at>?', array($email, $hourAgo));
        if ($cnt >= 5) {
            return array(false, t('该邮箱一小时内申请次数过多，请稍后再试'));
        }
        if (Security::throttle('emailcode', 20, 3600) === false) {
            return array(false, t('操作过于频繁，请稍后再试'));
        }

        self::gc();
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttl = max(1, (int)opt('email_code_ttl', 10));
        $id = DB::insert('email_codes', array(
            'email' => $email, 'code' => $code, 'purpose' => $purpose,
            'ip' => Security::ip(), 'used' => 0,
            'expires_at' => date('Y-m-d H:i:s', time() + $ttl * 60),
            'created_at' => date('Y-m-d H:i:s'),
        ));

        $titles = array('logout' => t('注销账号验证'), 'reset' => t('找回密码验证'), 'register' => t('注册验证'), 'email' => t('更换邮箱验证'));
        $actions = array('logout' => t('申请注销账号'), 'reset' => t('重置登录密码'), 'register' => t('注册新账号'), 'email' => t('更换绑定邮箱'));
        $title = isset($titles[$purpose]) ? $titles[$purpose] : $titles['register'];
        $body = '<p style="line-height:1.9;margin:0 0 16px">' . t('你正在%1$s，本次验证码是：', array(isset($actions[$purpose]) ? $actions[$purpose] : $actions['register'])) . '</p>'
            . '<p style="font-size:30px;letter-spacing:8px;font-weight:700;color:#2563eb;margin:0 0 16px">' . $code . '</p>'
            . '<p style="line-height:1.9;margin:0;color:#6b7280;font-size:13px">' . t('%d 分钟内有效，仅可使用一次。', array($ttl)) . '</p>';
        $res = Mailer::send($email, '【' . opt('site_name', 'MoYu CMS') . '】' . $title . '：' . $code, Mailer::wrap($title, $body));
        if (!$res[0]) {
            DB::delete('email_codes', 'id=?', array($id));
            return array(false, $res[1]);
        }
        return array(true, t('验证码已发送，请查看收件箱（含垃圾箱）'));
    }

    /** 校验验证码，成功返回记录 ID（不消费），失败返回 false */
    public static function check($email, $code, $purpose = 'register')
    {
        $email = strtolower(trim($email));
        $code = preg_replace('/\D/', '', (string)$code);
        if ($email === '' || strlen($code) !== 6) {
            return false;
        }
        $row = DB::one('SELECT * FROM ' . DB::table('email_codes') . '
                        WHERE email=? AND purpose=? AND code=? AND used=0 AND expires_at>?
                        ORDER BY id DESC LIMIT 1', array($email, $purpose, $code, date('Y-m-d H:i:s')));
        return $row ? (int)$row['id'] : false;
    }

    /** 标记验证码已使用 */
    public static function consume($id)
    {
        DB::run('UPDATE ' . DB::table('email_codes') . ' SET used=1 WHERE id=?', array((int)$id));
    }

    /** 一步到位：校验并立即消费（注销等一次性动作） */
    public static function verify($email, $code, $purpose = 'logout')
    {
        $id = self::check($email, $code, $purpose);
        if (!$id) {
            return false;
        }
        self::consume($id);
        return true;
    }
}
