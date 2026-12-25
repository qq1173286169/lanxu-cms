<?php
/**
 * 墨羽博客 - 短信验证码（阿里云 / 腾讯云 / 自定义 HTTP 接口）
 * 与邮件验证码同样的三重限流：同一手机号 60 秒一次、每日上限、单 IP 上限。
 */
class Sms
{
    public static function provider()
    {
        return (string)opt('sms_provider', 'off');
    }

    public static function enabled()
    {
        return in_array(self::provider(), array('aliyun', 'tencent', 'custom'), true);
    }

    public static function label()
    {
        $map = array('off' => t('未启用'), 'aliyun' => '阿里云短信', 'tencent' => '腾讯云短信', 'custom' => t('自定义接口'));
        return isset($map[self::provider()]) ? $map[self::provider()] : self::provider();
    }

    /** 中国大陆手机号规范化 */
    public static function normalize($phone)
    {
        $phone = preg_replace('/[^0-9]/', '', (string)$phone);
        if (strpos($phone, '86') === 0 && strlen($phone) === 13) {
            $phone = substr($phone, 2);
        }
        return preg_match('/^1[3-9]\d{9}$/', $phone) ? $phone : '';
    }

    public static function mask($phone)
    {
        return strlen($phone) === 11 ? substr($phone, 0, 3) . '****' . substr($phone, 7) : $phone;
    }

    /**
     * 发送验证码
     * @return array array(bool 成功, string 提示)
     */
    public static function issue($phone, $purpose = 'login')
    {
        $phone = self::normalize($phone);
        if ($phone === '') {
            return array(false, t('请输入正确的手机号'));
        }
        if (!self::enabled()) {
            return array(false, t('短信服务未配置，请到后台「安全与登录」里填写'));
        }
        $ttl = max(60, (int)opt('sms_code_ttl', 300));
        $last = DB::one('SELECT created_at FROM ' . DB::table('sms_codes') . ' WHERE phone=? ORDER BY id DESC LIMIT 1', array($phone));
        if ($last) {
            $gap = time() - strtotime($last['created_at']);
            if ($gap < 60) {
                return array(false, t('%d 秒后才能再次发送', array(60 - $gap)));
            }
        }
        $dayLimit = max(1, (int)opt('sms_daily_limit', 10));
        $today = DB::val('SELECT COUNT(*) FROM ' . DB::table('sms_codes') . ' WHERE phone=? AND created_at>=?', array($phone, date('Y-m-d 00:00:00')));
        if ((int)$today >= $dayLimit) {
            return array(false, t('该手机号今日发送次数已达上限（%d 次）', array($dayLimit)));
        }
        $ipLimit = max(1, (int)opt('sms_ip_limit', 20));
        $ipToday = DB::val('SELECT COUNT(*) FROM ' . DB::table('sms_codes') . ' WHERE ip=? AND created_at>=?', array(Security::ip(), date('Y-m-d 00:00:00')));
        if ((int)$ipToday >= $ipLimit) {
            return array(false, t('当前网络发送次数过多，请明天再试'));
        }
        $code = (string)random_int(100000, 999999);
        $res = self::send($phone, $code);
        if (!$res[0]) {
            audit('短信发送失败', $phone . '：' . $res[1], 'sms');
            return array(false, t('短信发送失败：%s', array($res[1])));
        }
        DB::insert('sms_codes', array(
            'phone' => $phone, 'code' => password_hash($code, PASSWORD_DEFAULT),
            'purpose' => $purpose, 'ip' => Security::ip(), 'used' => 0,
            'expires_at' => date('Y-m-d H:i:s', time() + $ttl),
            'created_at' => date('Y-m-d H:i:s'),
        ));
        audit('发送短信验证码', $phone . '，用途：' . $purpose, 'sms');
        return array(true, t('验证码已发送，%d 分钟内有效', array((int)round($ttl / 60))));
    }

    /** 校验并作废 */
    public static function consume($phone, $code, $purpose = 'login')
    {
        $phone = self::normalize($phone);
        $code = preg_replace('/\D/', '', (string)$code);
        if ($phone === '' || strlen($code) !== 6) {
            return false;
        }
        $row = DB::one('SELECT * FROM ' . DB::table('sms_codes') . ' WHERE phone=? AND purpose=? AND used=0 ORDER BY id DESC LIMIT 1', array($phone, $purpose));
        if (!$row) {
            return false;
        }
        if (strtotime($row['expires_at']) < time()) {
            return false;
        }
        if (!password_verify($code, $row['code'])) {
            return false;
        }
        DB::update('sms_codes', array('used' => 1), 'id=:w_id', array('w_id' => $row['id']));
        return true;
    }

    /* ---------------- 各服务商发送 ---------------- */

    private static function send($phone, $code)
    {
        $tpl = trim((string)opt('sms_tpl_code', ''));
        if ($tpl === '') {
            return array(false, t('未填写短信模板 ID'));
        }
        switch (self::provider()) {
            case 'aliyun':
                return self::sendAliyun($phone, $code, $tpl);
            case 'tencent':
                return self::sendTencent($phone, $code, $tpl);
            case 'custom':
                return self::sendCustom($phone, $code);
        }
        return array(false, t('未知的短信服务商'));
    }

    /** 阿里云 Dysmsapi（RPC 风格 + HMAC-SHA1 签名） */
    private static function sendAliyun($phone, $code, $tpl)
    {
        $ak = trim((string)opt('sms_key', ''));
        $sk = trim((string)opt('sms_secret', ''));
        $sign = trim((string)opt('sms_sign', ''));
        if ($ak === '' || $sk === '' || $sign === '') {
            return array(false, t('阿里云 AccessKey 或签名未填写'));
        }
        $params = array(
            'AccessKeyId' => $ak,
            'Action' => 'SendSms',
            'Format' => 'JSON',
            'PhoneNumbers' => $phone,
            'RegionId' => 'cn-hangzhou',
            'SignName' => $sign,
            'SignatureMethod' => 'HMAC-SHA1',
            'SignatureNonce' => bin2hex(random_bytes(8)),
            'SignatureVersion' => '1.0',
            'TemplateCode' => $tpl,
            'TemplateParam' => json_encode(array('code' => $code), JSON_UNESCAPED_UNICODE),
            'Timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'Version' => '2017-05-25',
        );
        ksort($params);
        $qs = array();
        foreach ($params as $k => $v) {
            $qs[] = rawurlencode($k) . '=' . rawurlencode($v);
        }
        $canonical = implode('&', $qs);
        $stringToSign = 'GET&%2F&' . rawurlencode($canonical);
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $sk . '&', true));
        $url = 'https://dysmsapi.aliyuncs.com/?Signature=' . rawurlencode($signature) . '&' . $canonical;
        $r = self::http($url, '');
        if (!$r[0]) {
            return $r;
        }
        $j = json_decode($r[1], true);
        if (isset($j['Code']) && $j['Code'] === 'OK') {
            return array(true, 'OK');
        }
        return array(false, isset($j['Message']) ? $j['Message'] : mb_substr($r[1], 0, 120));
    }

    /** 腾讯云 SMS（TC3-HMAC-SHA256） */
    private static function sendTencent($phone, $code, $tpl)
    {
        $sid = trim((string)opt('sms_key', ''));
        $skey = trim((string)opt('sms_secret', ''));
        $appid = trim((string)opt('sms_appid', ''));
        $sign = trim((string)opt('sms_sign', ''));
        if ($sid === '' || $skey === '' || $appid === '' || $sign === '') {
            return array(false, t('腾讯云 SecretId/AppId/签名未填写'));
        }
        $host = 'sms.tencentcloudapi.com';
        $service = 'sms';
        $action = 'SendSms';
        $version = '2021-01-11';
        $region = (string)opt('sms_region', 'ap-guangzhou');
        $payload = json_encode(array(
            'PhoneNumberSet' => array('+86' . $phone),
            'SmsSdkAppId' => $appid,
            'SignName' => $sign,
            'TemplateId' => $tpl,
            'TemplateParamSet' => array($code),
        ), JSON_UNESCAPED_UNICODE);
        $ts = time();
        $date = gmdate('Y-m-d', $ts);
        $canonicalRequest = "POST\n/\n\ncontent-type:application/json; charset=utf-8\nhost:" . $host . "\n\ncontent-type;host\n" . hash('sha256', $payload);
        $scope = $date . '/' . $service . '/tc3_request';
        $stringToSign = "TC3-HMAC-SHA256\n" . $ts . "\n" . $scope . "\n" . hash('sha256', $canonicalRequest);
        $kDate = hash_hmac('sha256', $date, 'TC3' . $skey, true);
        $kService = hash_hmac('sha256', $service, $kDate, true);
        $kSigning = hash_hmac('sha256', 'tc3_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);
        $auth = 'TC3-HMAC-SHA256 Credential=' . $sid . '/' . $scope . ', SignedHeaders=content-type;host, Signature=' . $signature;
        $r = self::http('https://' . $host . '/', $payload, array(
            'Authorization: ' . $auth,
            'Content-Type: application/json; charset=utf-8',
            'Host: ' . $host,
            'X-TC-Action: ' . $action,
            'X-TC-Version: ' . $version,
            'X-TC-Timestamp: ' . $ts,
            'X-TC-Region: ' . $region,
        ));
        if (!$r[0]) {
            return $r;
        }
        $j = json_decode($r[1], true);
        $resp = isset($j['Response']) ? $j['Response'] : array();
        if (isset($resp['SendStatusSet'][0]['Code']) && $resp['SendStatusSet'][0]['Code'] === 'Ok') {
            return array(true, 'OK');
        }
        $msg = isset($resp['Error']['Message']) ? $resp['Error']['Message'] : mb_substr($r[1], 0, 120);
        return array(false, $msg);
    }

    /** 自定义接口：URL 里可用 {phone} 与 {code} 占位符 */
    private static function sendCustom($phone, $code)
    {
        $url = trim((string)opt('sms_url', ''));
        if ($url === '') {
            return array(false, t('自定义短信接口地址未填写'));
        }
        $url = str_replace(array('{phone}', '{code}'), array(rawurlencode($phone), $code), $url);
        $r = self::http($url, '');
        if (!$r[0]) {
            return $r;
        }
        if (stripos($r[1], 'error') !== false) {
            return array(false, mb_substr($r[1], 0, 120));
        }
        return array(true, 'OK');
    }

    private static function http($url, $body = '', $headers = array())
    {
        if (!function_exists('curl_init')) {
            return array(false, t('服务器未安装 cURL 扩展'));
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        if ($body !== '') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        if ($headers) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            return array(false, $err);
        }
        if ($code < 200 || $code >= 300) {
            return array(false, 'HTTP ' . $code . ' ' . mb_substr((string)$resp, 0, 120));
        }
        return array(true, (string)$resp);
    }
}
