<?php
/**
 * 岚序 - 用户认证
 */
class Auth
{
    private static $user = null;
    private static $loaded = false;

    public static function user()
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $uid = isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : 0;
        if ($uid > 0) {
            self::$user = DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE id=? AND status=1 LIMIT 1', array($uid));
            if (!self::$user) {
                unset($_SESSION['uid']);
            }
        }
        return self::$user;
    }

    public static function check()
    {
        return self::user() !== null;
    }

    public static function isAdmin()
    {
        return self::can('admin.access');
    }

    /** 当前登录用户的身份（旧 user 归一为 subscriber） */
    public static function role()
    {
        $u = self::user();
        return $u ? Roles::key($u['role']) : '';
    }

    /** 能力判断：所有页面、导航、投稿都走这里，避免各处散落 role === 'editor' */
    public static function can($cap)
    {
        $u = self::user();
        return $u && Roles::canRole($u['role'], $cap);
    }

    public static function isSuper()
    {
        $u = self::user();
        return $u && $u['role'] === 'admin';
    }

    public static function requireLogin($to = '/login')
    {
        if (!self::check()) {
            redirect($to . '?redirect=' . urlencode(current_path()));
        }
    }

    public static function requireAdmin()
    {
        if (!self::isAdmin()) {
            if (!self::check()) {
                redirect('/admin/login?redirect=' . urlencode(current_path()));
            }
            http_response_code(403);
            exit('<h1>403</h1><p>' . e(t('没有权限访问该页面')) . '</p>');
        }
        $white = trim(opt('admin_ip_whitelist', ''));
        if ($white !== '') {
            $allowed = array_filter(array_map('trim', preg_split('/[\s,]+/', $white)));
            if (!in_array(Security::ip(), $allowed, true)) {
                http_response_code(403);
                audit('后台访问被拒绝', 'IP 不在白名单内', 'admin');
                exit('<h1>403</h1><p>' . e(t('当前 IP 不在后台白名单中')) . '</p>');
            }
        }
    }

    /** 按手机号查用户（短信登录 / 找回密码用） */
    public static function findByPhone($phone)
    {
        if (!has_col('users', 'phone')) {
            return null;
        }
        return DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE phone=? LIMIT 1', array($phone));
    }

    /**
     * 直接以某个用户身份建立会话（短信验证通过后调用，跳过密码）
     * @return array array(bool, string)
     */
    public static function loginAs($u, $remember = false)
    {
        if (!$u || (int)$u['status'] !== 1) {
            return array(false, t('账号不存在或被禁用'));
        }
        $oldIp = isset($u['last_login_ip']) ? (string)$u['last_login_ip'] : '';
        $oldAt = isset($u['last_login_at']) ? (string)$u['last_login_at'] : '';
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        self::$user = $u;
        self::$loaded = true;
        DB::update('users', array(
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => Security::ip(),
            'last_login_ua' => mb_substr(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 0, 255),
        ), 'id=:w_id', array('w_id' => $u['id']));
        if ($remember) {
            setcookie('my_remember', base64_encode($u['id'] . '|' . substr(hash_hmac('sha256', $u['username'] . $u['password'], config('app_key')), 0, 32)), time() + 86400 * 30, '/', '', false, true);
        }
        audit('验证码登录', '用户 ' . $u['username'] . ' 通过短信验证码登录；IP：' . Security::ip(), 'login');
        return array(true, t('登录成功'));
    }

    public static function login($account, $password, $remember = false)
    {
        $account = trim($account);
        $u = DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE username=? OR email=? LIMIT 1', array($account, $account));
        // 登录保护：用户可在个人中心设置自己的失败次数与锁定时长；0 表示跟随站点默认
        $globalMax = (int)opt('login_max_attempts', 5);
        $globalLock = (int)opt('login_lock_minutes', 15);
        $max = $u && (int)$u['login_max_attempts'] > 0 ? (int)$u['login_max_attempts'] : $globalMax;
        $lock = $u && (int)$u['login_lock_minutes'] > 0 ? (int)$u['login_lock_minutes'] : $globalLock;
        $__attemptName = $u ? (string)$u['username'] : $account;
        if ($max > 0) {
            $since = date('Y-m-d H:i:s', time() - max(1, $lock) * 60);
            $fails = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('login_attempts') . ' WHERE ip=? AND username=? AND success=0 AND created_at>?', array(Security::ip(), mb_substr($__attemptName, 0, 50), $since));
            if ($fails >= $max) {
                return array(false, t('尝试次数过多，请 %d 分钟后再试', array(max(1, $lock))));
            }
        }
        $ok = $u && (int)$u['status'] === 1 && Security::verify($password, $u['password']);
        DB::insert('login_attempts', array(
            'ip' => Security::ip(), 'username' => mb_substr($__attemptName, 0, 50), 'success' => $ok ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s'),
        ));
        if (!$ok) {
            audit('登录失败', '账号：' . $account . '；密码错误或账号被禁用', 'login');
            return array(false, t('账号或密码错误'));
        }
        if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
            DB::update('users', array('password' => Security::hash($password)), 'id=:w_id', array('w_id' => $u['id']));
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        self::$user = $u;
        self::$loaded = true;
        DB::update('users', array(
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => Security::ip(),
            'last_login_ua' => mb_substr(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 0, 255),
        ), 'id=:w_id', array('w_id' => $u['id']));
        if ($remember) {
            setcookie('my_remember', base64_encode($u['id'] . '|' . substr(hash_hmac('sha256', $u['username'] . $u['password'], config('app_key')), 0, 32)), time() + 86400 * 30, '/', '', false, true);
        }
        $logId = audit('登录成功', '角色：' . $u['role'] . '；IP：' . Security::ip() . '；UA：' . Security::ua(), 'login');
        // 换 IP / 当天登录次数超限时给站长发邮件；内部有超时与兜底，不影响登录
        LoginAlert::handle($u, $oldIp, $oldAt, $logId);
        return array(true, t('登录成功'));
    }

    public static function logout()
    {
        if (self::check()) {
            audit('退出登录', '用户 ' . self::user()['username'] . ' 主动退出', 'login');
        }
        $_SESSION = array();
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        @session_destroy();
        setcookie('my_remember', '', time() - 3600, '/');
    }

    public static function register($username, $email, $password, $adminCreate = false)
    {
        // 后台「用户管理 → 新增用户」必须在关闭前台注册时仍然可用，否则站长没法补建账号
        if (!$adminCreate && opt('allow_register', '1') !== '1') {
            return array(false, t('当前未开放注册'));
        }
        $username = trim($username);
        $email = trim($email);
        if (!preg_match('/^[a-zA-Z0-9_\x{4e00}-\x{9fa5}]{2,20}$/u', $username)) {
            return array(false, t('用户名需为 2-20 位字母、数字、下划线或中文'));
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return array(false, t('邮箱格式不正确'));
        }
        if (!EmailCode::suffixAllowed($email)) {
            return array(false, t('本站只接受这些邮箱后缀：%s', array(EmailCode::suffixHint())));
        }
        if (mb_strlen($password) < 6) {
            return array(false, t('密码至少 6 位'));
        }
        if (DB::val('SELECT COUNT(*) FROM ' . DB::table('users') . ' WHERE username=? OR email=?', array($username, $email)) > 0) {
            return array(false, t('用户名或邮箱已被占用'));
        }
        $id = DB::insert('users', array(
            'username' => $username, 'email' => $email, 'password' => Security::hash($password),
            'nickname' => $username, 'role' => 'subscriber', 'status' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ));
        audit('用户注册', '新用户：' . $username . ' / ' . $email, 'user#' . $id);
        return array(true, $id);
    }

    public static function loginById($id)
    {
        $u = DB::one('SELECT * FROM ' . DB::table('users') . ' WHERE id=? LIMIT 1', array($id));
        if (!$u || (int)$u['status'] !== 1) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        self::$user = $u;
        self::$loaded = true;
        return true;
    }
}
