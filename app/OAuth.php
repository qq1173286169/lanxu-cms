<?php
/**
 * 墨羽博客 - 第三方登录（QQ / 微信 / 微博 / Gitee / GitHub OAuth2.0）
 * 回调地址统一为：{站点地址}/oauth/{provider}/callback
 */
class OAuth
{
    public static $providers = array('qq', 'wechat', 'weibo', 'gitee', 'github');

    public static function enabled($p)
    {
        $map = array('qq' => 'oauth_qq_enable', 'wechat' => 'oauth_wechat_enable', 'weibo' => 'oauth_weibo_enable', 'gitee' => 'oauth_gitee_enable', 'github' => 'oauth_github_enable');
        return isset($map[$p]) && opt_bool($map[$p]) && self::appId($p) !== '' && self::appSecret($p) !== '';
    }

    public static function appId($p)
    {
        $map = array('qq' => 'oauth_qq_appid', 'wechat' => 'oauth_wechat_appid', 'weibo' => 'oauth_weibo_appkey', 'gitee' => 'oauth_gitee_appid', 'github' => 'oauth_github_appid');
        return trim(opt(isset($map[$p]) ? $map[$p] : ''));
    }

    public static function appSecret($p)
    {
        $map = array('qq' => 'oauth_qq_appkey', 'wechat' => 'oauth_wechat_appsecret', 'weibo' => 'oauth_weibo_appsecret', 'gitee' => 'oauth_gitee_appsecret', 'github' => 'oauth_github_appsecret');
        return trim(opt(isset($map[$p]) ? $map[$p] : ''));
    }

    public static function callbackUrl($p)
    {
        return site_url('/oauth/' . $p . '/callback');
    }

    public static function label($p)
    {
        $map = array('qq' => 'QQ', 'wechat' => '微信', 'weibo' => '微博', 'gitee' => 'Gitee', 'github' => 'GitHub');
        return isset($map[$p]) ? $map[$p] : $p;
    }

    public static function authUrl($p)
    {
        if (!self::enabled($p)) {
            return '';
        }
        $state = bin2hex(random_bytes(8));
        $_SESSION['oauth_state'][$p] = $state;
        $cb = rawurlencode(self::callbackUrl($p));
        if ($p === 'qq') {
            return 'https://graph.qq.com/oauth2.0/authorize?response_type=code&client_id=' . rawurlencode(self::appId('qq'))
                . '&redirect_uri=' . $cb . '&state=' . $state . '&scope=get_user_info';
        }
        if ($p === 'wechat') {
            return 'https://open.weixin.qq.com/connect/qrconnect?appid=' . rawurlencode(self::appId('wechat'))
                . '&redirect_uri=' . $cb . '&response_type=code&scope=snsapi_login&state=' . $state . '#wechat_redirect';
        }
        if ($p === 'github') {
            // GitHub OAuth：read:user 读资料，user:email 读邮箱
            return 'https://github.com/login/oauth/authorize?client_id=' . rawurlencode(self::appId('github'))
                . '&redirect_uri=' . $cb . '&scope=' . rawurlencode('read:user user:email') . '&state=' . $state . '&allow_signup=true';
        }
        if ($p === 'gitee') {
            // Gitee（码云）OAuth：scope=user_info 才能读昵称与头像
            return 'https://gitee.com/oauth/authorize?client_id=' . rawurlencode(self::appId('gitee'))
                . '&redirect_uri=' . $cb . '&response_type=code&scope=user_info&state=' . $state;
        }
        return 'https://api.weibo.com/oauth2/authorize?client_id=' . rawurlencode(self::appId('weibo'))
            . '&redirect_uri=' . $cb . '&response_type=code&state=' . $state;
    }

    private static function http($url, $post = null, $headers = array())
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => 'MoYuCMS/1.0',
            ));
            if ($headers) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            if ($post !== null) {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($post) ? http_build_query($post) : $post);
            }
            $res = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return $code >= 200 && $code < 400 ? $res : '';
        }
        $hdr = $headers ? implode("\r\n", $headers) . "\r\n" : '';
        $ctx = stream_context_create(array('http' => array('timeout' => 15, 'ignore_errors' => true, 'header' => $hdr)));
        if ($post !== null) {
            $ctx = stream_context_create(array('http' => array(
                'timeout' => 15, 'method' => 'POST', 'ignore_errors' => true,
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n" . $hdr,
                'content' => is_array($post) ? http_build_query($post) : $post,
            )));
        }
        return (string)@file_get_contents($url, false, $ctx);
    }

    private static function json($str)
    {
        $d = json_decode($str, true);
        if (is_array($d)) {
            return $d;
        }
        // QQ 部分接口返回 callback( {...} );
        if (preg_match('/\{.*\}/s', $str, $m)) {
            $d = json_decode($m[0], true);
            return is_array($d) ? $d : array();
        }
        parse_str($str, $d);
        return is_array($d) ? $d : array();
    }

    /**
     * 换取用户信息，返回 array(openid, nickname, avatar, unionid)
     */
    public static function fetchUser($p, $code)
    {
        $cb = self::callbackUrl($p);
        if ($p === 'qq') {
            $tokenRes = self::http('https://graph.qq.com/oauth2.0/token?grant_type=authorization_code&client_id=' . rawurlencode(self::appId('qq'))
                . '&client_secret=' . rawurlencode(self::appSecret('qq')) . '&code=' . rawurlencode($code) . '&redirect_uri=' . rawurlencode($cb) . '&fmt=json');
            $tk = self::json($tokenRes);
            if (empty($tk['access_token'])) {
                return array('ok' => false, 'msg' => 'QQ 获取 access_token 失败：' . $tokenRes);
            }
            $me = self::json(self::http('https://graph.qq.com/oauth2.0/me?access_token=' . rawurlencode($tk['access_token']) . '&fmt=json'));
            if (empty($me['openid'])) {
                return array('ok' => false, 'msg' => 'QQ 获取 openid 失败');
            }
            $ui = self::json(self::http('https://graph.qq.com/user/get_user_info?access_token=' . rawurlencode($tk['access_token'])
                . '&oauth_consumer_key=' . rawurlencode(self::appId('qq')) . '&openid=' . rawurlencode($me['openid'])));
            return array('ok' => true, 'openid' => $me['openid'], 'unionid' => '', 'nickname' => isset($ui['nickname']) ? $ui['nickname'] : 'QQ用户', 'avatar' => isset($ui['figureurl_qq_2']) ? $ui['figureurl_qq_2'] : '');
        }
        if ($p === 'wechat') {
            $tk = self::json(self::http('https://api.weixin.qq.com/sns/oauth2/access_token?appid=' . rawurlencode(self::appId('wechat'))
                . '&secret=' . rawurlencode(self::appSecret('wechat')) . '&code=' . rawurlencode($code) . '&grant_type=authorization_code'));
            if (empty($tk['access_token'])) {
                return array('ok' => false, 'msg' => '微信获取 access_token 失败：' . (isset($tk['errmsg']) ? $tk['errmsg'] : '未知错误'));
            }
            $ui = self::json(self::http('https://api.weixin.qq.com/sns/userinfo?access_token=' . rawurlencode($tk['access_token']) . '&openid=' . rawurlencode($tk['openid']) . '&lang=zh_CN'));
            return array('ok' => true, 'openid' => $tk['openid'], 'unionid' => isset($tk['unionid']) ? $tk['unionid'] : '', 'nickname' => isset($ui['nickname']) ? $ui['nickname'] : '微信用户', 'avatar' => isset($ui['headimgurl']) ? $ui['headimgurl'] : '');
        }
        if ($p === 'github') {
            $tk = self::json(self::http('https://github.com/login/oauth/access_token', array(
                'client_id' => self::appId('github'), 'client_secret' => self::appSecret('github'),
                'code' => $code, 'redirect_uri' => $cb,
            ), array('Accept: application/json')));
            if (empty($tk['access_token'])) {
                return array('ok' => false, 'msg' => 'GitHub 获取 access_token 失败：' . (isset($tk['error_description']) ? $tk['error_description'] : '未知错误'));
            }
            $h = array('Authorization: Bearer ' . $tk['access_token'], 'Accept: application/vnd.github+json', 'User-Agent: MoYuCMS');
            $ui = self::json(self::http('https://api.github.com/user', null, $h));
            if (empty($ui['id'])) {
                return array('ok' => false, 'msg' => 'GitHub 获取用户信息失败');
            }
            $mail = isset($ui['email']) ? (string)$ui['email'] : '';
            if ($mail === '') {
                $list = self::json(self::http('https://api.github.com/user/emails', null, $h));
                if (is_array($list)) {
                    foreach ($list as $one) {
                        if (!empty($one['primary']) && !empty($one['email'])) {
                            $mail = (string)$one['email'];
                            break;
                        }
                    }
                }
            }
            $nick = isset($ui['name']) && $ui['name'] !== '' ? $ui['name'] : (isset($ui['login']) ? $ui['login'] : 'GitHub 用户');
            return array('ok' => true, 'openid' => (string)$ui['id'], 'unionid' => '', 'nickname' => $nick,
                'avatar' => isset($ui['avatar_url']) ? $ui['avatar_url'] : '', 'email' => $mail);
        }
        if ($p === 'gitee') {
            $tk = self::json(self::http('https://gitee.com/oauth/token', array(
                'grant_type' => 'authorization_code', 'code' => $code,
                'client_id' => self::appId('gitee'), 'client_secret' => self::appSecret('gitee'),
                'redirect_uri' => $cb,
            )));
            if (empty($tk['access_token'])) {
                return array('ok' => false, 'msg' => 'Gitee 获取 access_token 失败：' . (isset($tk['error_description']) ? $tk['error_description'] : '未知错误'));
            }
            $ui = self::json(self::http('https://gitee.com/api/v5/user?access_token=' . rawurlencode($tk['access_token'])));
            if (empty($ui['id'])) {
                return array('ok' => false, 'msg' => 'Gitee 获取用户信息失败');
            }
            // Gitee 文档里头像字段是 avatar_url，登录名是 login
            $nick = isset($ui['name']) && $ui['name'] !== '' ? $ui['name'] : (isset($ui['login']) ? $ui['login'] : 'Gitee 用户');
            return array('ok' => true, 'openid' => (string)$ui['id'], 'unionid' => '', 'nickname' => $nick, 'avatar' => isset($ui['avatar_url']) ? $ui['avatar_url'] : '');
        }
        $tk = self::json(self::http('https://api.weibo.com/oauth2/access_token', array(
            'client_id' => self::appId('weibo'), 'client_secret' => self::appSecret('weibo'),
            'grant_type' => 'authorization_code', 'redirect_uri' => $cb, 'code' => $code,
        )));
        if (empty($tk['access_token']) || empty($tk['uid'])) {
            return array('ok' => false, 'msg' => '微博获取 access_token 失败：' . (isset($tk['error_description']) ? $tk['error_description'] : '未知错误'));
        }
        $ui = self::json(self::http('https://api.weibo.com/2/users/show.json?access_token=' . rawurlencode($tk['access_token']) . '&uid=' . rawurlencode($tk['uid'])));
        return array('ok' => true, 'openid' => (string)$tk['uid'], 'unionid' => '', 'nickname' => isset($ui['screen_name']) ? $ui['screen_name'] : '微博用户', 'avatar' => isset($ui['avatar_large']) ? $ui['avatar_large'] : '');
    }

    public static function bindOrLogin($p, array $info)
    {
        $row = DB::one('SELECT * FROM ' . DB::table('oauth_users') . ' WHERE provider=? AND openid=? LIMIT 1', array($p, $info['openid']));
        if ($row) {
            if (!Auth::check()) {
                Auth::loginById((int)$row['user_id']);
                audit('第三方登录', self::label($p) . ' 授权登录，openid：' . $info['openid'], 'user#' . $row['user_id']);
            }
            return array('ok' => true, 'user_id' => (int)$row['user_id'], 'new' => false);
        }
        if (Auth::check()) {
            $uid = (int)Auth::user()['id'];
        } else {
            if (!opt_bool('oauth_auto_register', true)) {
                return array('ok' => false, 'msg' => t('该 %s 账号尚未绑定本站账号，请先登录后在个人中心绑定', array(self::label($p))));
            }
            $username = $p . '_' . substr(md5($info['openid']), 0, 8);
            $i = 1;
            while (DB::val('SELECT id FROM ' . DB::table('users') . ' WHERE username=?', array($username))) {
                $username = $p . '_' . substr(md5($info['openid']), 0, 8) . $i++;
            }
            $avatar = $info['avatar'];
            if ($avatar && preg_match('#^https?://#i', $avatar)) {
                $avatar = $avatar;
            }
            // GitHub 会返回已验证邮箱，能拿到就用真实邮箱，方便接收通知与找回密码
            $email = $username . '@' . $p . '.local';
            if (!empty($info['email']) && filter_var($info['email'], FILTER_VALIDATE_EMAIL)) {
                $mail = strtolower($info['email']);
                $suffixOk = !class_exists('EmailCode') || EmailCode::suffixAllowed($mail);
                $used = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('users') . ' WHERE email=?', array($mail));
                if ($suffixOk && $used === 0) {
                    $email = $mail;
                }
            }
            $uid = DB::insert('users', array(
                'username' => $username,
                'email' => $email,
                'password' => Security::hash(bin2hex(random_bytes(8))),
                'nickname' => mb_substr($info['nickname'], 0, 60),
                'avatar' => $avatar,
                'role' => 'subscriber', 'status' => 1,
                'created_at' => date('Y-m-d H:i:s'),
            ));
            Auth::loginById($uid);
            audit('第三方注册', self::label($p) . ' 自动创建账号：' . $username, 'user#' . $uid);
        }
        DB::insert('oauth_users', array(
            'user_id' => $uid, 'provider' => $p, 'openid' => $info['openid'],
            'unionid' => isset($info['unionid']) ? $info['unionid'] : '',
            'nickname' => mb_substr($info['nickname'], 0, 100),
            'avatar' => mb_substr($info['avatar'], 0, 255),
            'created_at' => date('Y-m-d H:i:s'),
        ));
        return array('ok' => true, 'user_id' => $uid, 'new' => true);
    }

    public static function checkState($p)
    {
        $state = isset($_GET['state']) ? (string)$_GET['state'] : '';
        $saved = isset($_SESSION['oauth_state'][$p]) ? $_SESSION['oauth_state'][$p] : '';
        return $state !== '' && $saved !== '' && hash_equals($saved, $state);
    }
}
