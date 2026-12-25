<?php
/**
 * 站长平台收录推送（百度 / IndexNow 家族 / Google Indexing API）
 *
 * 设计要点：
 * 1. 每个 URL + 平台只推一次，用 push_logs 表去重；文章内容更新（updated_at 变化）后才允许再推。
 * 2. 推送失败不抛异常、不阻塞页面：全部走 2-3 秒超时的 cURL，失败只记日志。
 * 3. 每日推送条数有上限，避免小站被平台判定为滥用。
 */
class Pusher
{
    /** 当前已配置且启用的平台：baidu / indexnow / google */
    public static function platforms()
    {
        $list = array();
        if (trim(opt('push_baidu_token')) !== '' && trim(opt('push_baidu_site')) !== '') {
            $list[] = 'baidu';
        }
        if (trim(opt('push_indexnow_key')) !== '') {
            $list[] = 'indexnow';
        }
        if (trim(opt('push_google_json')) !== '') {
            $list[] = 'google';
        }
        return $list;
    }

    public static function enabled()
    {
        return opt_bool('push_enable', false) && self::platforms();
    }

    /**
     * 推送单个 URL
     * @param string $url   完整文章地址
     * @param string $hash  内容指纹（一般传 updated_at），变化后才会重推
     * @param string $only  只推某个平台（测试用）
     * @return array 每个平台的结果 array('baidu'=>array('ok'=>bool,'msg'=>...), ...)
     */
    public static function pushUrl($url, $hash = '', $only = '')
    {
        $result = array();
        if (!opt_bool('push_enable', false) || $url === '') {
            return $result;
        }
        $limit = (int)opt('push_daily_limit', 200);
        if ($limit > 0 && self::todayCount() >= $limit) {
            return array('skip' => array('ok' => false, 'msg' => t('已达每日推送上限')));
        }
        $hash = $hash !== '' ? md5((string)$hash) : md5($url);
        foreach (self::platforms() as $p) {
            if ($only !== '' && $only !== $p) {
                continue;
            }
            // 去重：同 URL 同平台、内容指纹没变 → 直接跳过，不发任何请求
            if (self::isPushed($url, $p, $hash)) {
                $result[$p] = array('ok' => true, 'msg' => t('已推送过，跳过'));
                continue;
            }
            $res = self::send($p, $url);
            self::record($url, $p, $hash, $res[0], $res[1]);
            $result[$p] = array('ok' => $res[0], 'msg' => $res[1]);
        }
        return $result;
    }

    /** 批量推送已发布内容（后台「一键推送历史文章」用） */
    public static function pushAll($limit = 50, $type = 'post')
    {
        $rows = DB::all('SELECT id, slug, type, updated_at FROM ' . DB::table('posts') . "
            WHERE status='publish' AND type=? ORDER BY id DESC LIMIT " . (int)$limit, array($type));
        $ok = 0;
        $skip = 0;
        foreach ($rows as $r) {
            $res = self::pushUrl(post_url($r), $r['updated_at']);
            $done = true;
            foreach ($res as $one) {
                if (!$one['ok']) {
                    $done = false;
                }
                if ($one['msg'] === t('已推送过，跳过')) {
                    $skip++;
                }
            }
            if ($done) {
                $ok++;
            }
        }
        return array(count($rows), $ok, $skip);
    }

    /** 今日已推送条数 */
    public static function todayCount()
    {
        return (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('push_logs') . ' WHERE created_at>=?', array(date('Y-m-d 00:00:00')));
    }

    /** 最近推送记录 */
    public static function logs($limit = 20)
    {
        return DB::all('SELECT * FROM ' . DB::table('push_logs') . ' ORDER BY id DESC LIMIT ' . (int)$limit);
    }

    /* ---------------- 内部实现 ---------------- */

    private static function isPushed($url, $platform, $hash)
    {
        $row = DB::one('SELECT hash, status FROM ' . DB::table('push_logs') . ' WHERE url=? AND platform=? LIMIT 1', array($url, $platform));
        if (!$row) {
            return false;
        }
        // 成功过且内容未变 → 跳过；上次失败则允许重试
        return (int)$row['status'] === 1 && $row['hash'] === $hash;
    }

    private static function record($url, $platform, $hash, $ok, $msg)
    {
        $now = date('Y-m-d H:i:s');
        $exists = DB::one('SELECT id FROM ' . DB::table('push_logs') . ' WHERE url=? AND platform=? LIMIT 1', array($url, $platform));
        $data = array(
            'url' => mb_substr($url, 0, 255),
            'platform' => $platform,
            'hash' => $hash,
            'status' => $ok ? 1 : 0,
            'message' => mb_substr((string)$msg, 0, 250),
            'created_at' => $now,
        );
        if ($exists) {
            DB::update('push_logs', $data, 'id=:w_id', array('w_id' => $exists['id']));
        } else {
            DB::insert('push_logs', $data);
        }
    }

    private static function send($platform, $url)
    {
        switch ($platform) {
            case 'baidu':
                return self::sendBaidu($url);
            case 'indexnow':
                return self::sendIndexNow($url);
            case 'google':
                return self::sendGoogle($url);
        }
        return array(false, t('未知平台'));
    }

    /** 百度普通收录 API：POST urls 接口，一行一个 URL */
    private static function sendBaidu($url)
    {
        $site = trim(opt('push_baidu_site'));
        $token = trim(opt('push_baidu_token'));
        $api = 'https://data.zz.baidu.com/urls?site=' . urlencode($site) . '&token=' . urlencode($token);
        $res = self::http($api, array(
            'method' => 'POST',
            'body' => $url,
            'headers' => array('Content-Type: text/plain'),
        ));
        if (!$res['ok']) {
            return array(false, t('网络错误：%s', array($res['error'])));
        }
        $json = json_decode($res['body'], true);
        if (is_array($json) && isset($json['success'])) {
            return array(true, t('成功，今日剩余 %s 条', array(isset($json['remain']) ? $json['remain'] : '-')));
        }
        $msg = is_array($json) && isset($json['message']) ? $json['message'] : mb_substr(strip_tags($res['body']), 0, 120);
        return array(false, '百度：' . $msg);
    }

    /** IndexNow：Bing / Yandex / Seznam / Naver 共用一套协议，一次提交多引擎同步 */
    private static function sendIndexNow($url)
    {
        $key = trim(opt('push_indexnow_key'));
        $api = 'https://api.indexnow.org/indexnow?url=' . urlencode($url) . '&key=' . urlencode($key);
        $res = self::http($api, array('method' => 'GET'));
        if (!$res['ok']) {
            return array(false, t('网络错误：%s', array($res['error'])));
        }
        if ($res['code'] >= 200 && $res['code'] < 300) {
            return array(true, t('成功（HTTP %s）', array($res['code'])));
        }
        return array(false, 'IndexNow：HTTP ' . $res['code'] . ' ' . mb_substr(strip_tags($res['body']), 0, 100));
    }

    /**
     * Google Indexing API
     * 用服务账号私钥签 JWT 换 access_token，再调 publish 接口。
     * 注意：Google 官方仅对招聘、直播类页面开放，普通文章多半返回 403，属平台限制。
     */
    private static function sendGoogle($url)
    {
        $token = self::googleToken();
        if (!$token[0]) {
            return array(false, 'Google：' . $token[1]);
        }
        $res = self::http('https://indexing.googleapis.com/v3/urlNotifications:publish', array(
            'method' => 'POST',
            'headers' => array('Content-Type: application/json', 'Authorization: Bearer ' . $token[1]),
            'body' => json_encode(array('url' => $url, 'type' => 'URL_UPDATED')),
        ));
        if (!$res['ok']) {
            return array(false, t('网络错误：%s', array($res['error'])));
        }
        $json = json_decode($res['body'], true);
        if ($res['code'] >= 200 && $res['code'] < 300) {
            return array(true, t('成功（HTTP %s）', array($res['code'])));
        }
        $err = is_array($json) && isset($json['error']['message']) ? $json['error']['message'] : 'HTTP ' . $res['code'];
        return array(false, 'Google：' . mb_substr($err, 0, 140));
    }

    /** 取 Google access_token（缓存 50 分钟，避免每次都换） */
    private static function googleToken()
    {
        $cached = Cache::get('google_push_token');
        if (is_string($cached) && $cached !== '') {
            return array(true, $cached);
        }
        $raw = trim(opt('push_google_json'));
        $json = json_decode($raw, true);
        if (!is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            return array(false, t('服务账号 JSON 格式不正确，需包含 client_email 与 private_key'));
        }
        $b64 = function ($data) {
            return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        };
        $header = $b64(json_encode(array('alg' => 'RS256', 'typ' => 'JWT')));
        $now = time();
        $claims = $b64(json_encode(array(
            'iss' => $json['client_email'],
            'scope' => 'https://www.googleapis.com/auth/indexing',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        )));
        $signInput = $header . '.' . $claims;
        $sig = '';
        if (!openssl_sign($signInput, $sig, $json['private_key'], OPENSSL_ALGO_SHA256)) {
            return array(false, t('私钥签名失败，请确认 private_key 完整'));
        }
        $jwt = $signInput . '.' . $b64($sig);
        $res = self::http('https://oauth2.googleapis.com/token', array(
            'method' => 'POST',
            'headers' => array('Content-Type: application/x-www-form-urlencoded'),
            'body' => http_build_query(array(
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            )),
        ));
        if (!$res['ok']) {
            return array(false, t('换 token 网络错误：%s', array($res['error'])));
        }
        $data = json_decode($res['body'], true);
        if (isset($data['access_token'])) {
            Cache::set('google_push_token', $data['access_token'], 3000);
            return array(true, $data['access_token']);
        }
        $msg = isset($data['error_description']) ? $data['error_description'] : mb_substr(strip_tags($res['body']), 0, 120);
        return array(false, t('换 token 失败：%s', array($msg)));
    }

    /** 统一 HTTP 请求（带超时，失败不抛异常） */
    private static function http($url, $opt = array())
    {
        if (!function_exists('curl_init')) {
            return array('ok' => false, 'code' => 0, 'body' => '', 'error' => t('未安装 cURL 扩展'));
        }
        $ch = curl_init($url);
        $method = isset($opt['method']) ? $opt['method'] : 'GET';
        $headers = isset($opt['headers']) ? $opt['headers'] : array();
        $headers[] = 'User-Agent: LanxuCMS/' . APP_VERSION . ' (+' . site_url('/') . ')';
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_HTTPHEADER => $headers,
        ));
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, isset($opt['body']) ? $opt['body'] : '');
        }
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            return array('ok' => false, 'code' => 0, 'body' => '', 'error' => $err ? $err : t('请求失败'));
        }
        return array('ok' => true, 'code' => $code, 'body' => (string)$body, 'error' => '');
    }
}
