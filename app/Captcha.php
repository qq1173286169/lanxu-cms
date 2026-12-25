<?php
/**
 * 岚序 - 外部验证码 / 手机号真实性验证
 *
 * 设计原则：
 * 1. 本地验证码永远可用，第三方只作为可选增强；凭据缺失或服务异常时自动回退本地。
 * 2. 后台登录固定使用本地算术题（Security::captchaHtml('math')），不依赖任何前端脚本，
 *    因此腾讯云 / 极简验证故障不会把管理员锁在后台外。
 * 3. 腾讯云负责「人机验证」；极简验证负责「手机号真实性」，两者用途不同，不混用。
 */
class Captcha
{
    public static $lastError = '';
    private static $tencentScriptPrinted = false;
    private static $jijianScriptPrinted = false;

    /** 读取 config/config.php 中的覆盖项；空字符串表示不覆盖 */
    public static function config($key)
    {
        global $CONFIG;
        if (isset($CONFIG) && is_array($CONFIG) && array_key_exists($key, $CONFIG)) {
            $v = trim((string)$CONFIG[$key]);
            if ($v !== '') {
                return $v;
            }
        }
        return '';
    }

    /**
     * 后台选择的原始服务商（不检查凭据）。
     * config/config.php 中的同名键优先级最高，便于服务商故障时直接改文件应急。
     */
    public static function selected($scope = 'front')
    {
        $v = self::config('captcha_provider');
        if ($v === '') {
            $v = (string)opt('captcha_provider', 'local');
        }
        $v = strtolower(trim($v));
        return in_array($v, array('local', 'tencent'), true) ? $v : 'local';
    }

    /** 实际生效的服务商；腾讯云凭据不完整时自动回退本地 */
    public static function provider($scope = 'front')
    {
        $v = self::selected($scope);
        if ($v === 'tencent' && !self::tencentReady()) {
            return 'local';
        }
        return $v;
    }

    public static function label($provider)
    {
        $map = array(
            'local' => t('本地验证码'),
            'tencent' => t('腾讯云验证码'),
        );
        return isset($map[$provider]) ? $map[$provider] : $provider;
    }

    /* ---------------- 腾讯云验证码 ---------------- */

    public static function tencentReady()
    {
        $appid = trim((string)opt('captcha_tc_appid', ''));
        return $appid !== ''
            && ctype_digit($appid)
            && trim((string)opt('captcha_tc_app_secret', '')) !== ''
            && trim((string)opt('captcha_tc_secret_id', '')) !== ''
            && trim((string)opt('captcha_tc_secret_key', '')) !== '';
    }

    /** 输出腾讯云验证码组件（同一页面只加载一次 SDK） */
    public static function tencentHtml()
    {
        $appid = e(trim((string)opt('captcha_tc_appid', '')));
        $html = '<div class="captcha-row captcha-tencent" data-tencent-captcha data-appid="' . $appid . '">'
            . '<label>' . t('安全验证') . '</label>'
            . '<div class="tc-box">'
            . '<button type="button" class="tc-btn" data-tc-show>' . t('点击完成人机验证') . '</button>'
            . '<span class="tc-status" data-tc-status>' . t('未验证') . '</span>'
            . '</div>'
            . '<input type="hidden" name="captcha_ticket" value="" autocomplete="off">'
            . '<input type="hidden" name="captcha_randstr" value="" autocomplete="off">'
            . '<p class="field-tip">' . t('由腾讯云验证码提供人机校验，验证通过后才能提交。') . '</p>'
            . '</div>';

        if (!self::$tencentScriptPrinted) {
            self::$tencentScriptPrinted = true;
            $jsText = array(
                'ready' => t('已验证，可提交'),
                'wait' => t('未验证'),
                'loading' => t('组件加载中，请稍候…'),
                'fail' => t('验证组件加载失败，请刷新页面或改用其他验证方式'),
                'cancel' => t('已取消验证，请重新完成'),
                'error' => t('验证未通过，请重试'),
                'retry' => t('重新验证'),
            );
            $html .= '<script>(function(){'
                . 'if(window.__lxTcBoot){return}window.__lxTcBoot=1;'
                . 'var L=' . json_encode($jsText, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';'
                . 'function setStatus(box,text,ok){var s=box.querySelector("[data-tc-status]");if(!s)return;s.textContent=text;s.className="tc-status"+(ok?" is-ok":"")}'
                . 'function init(){var list=document.querySelectorAll("[data-tencent-captcha]");for(var i=0;i<list.length;i++){(function(box){'
                . 'if(box.getAttribute("data-tc-init"))return;box.setAttribute("data-tc-init","1");'
                . 'var btn=box.querySelector("[data-tc-show]"),t=box.querySelector("input[name=captcha_ticket]"),r=box.querySelector("input[name=captcha_randstr]");'
                . 'if(!btn||!t||!r)return;'
                . 'btn.addEventListener("click",function(){'
                . 'if(!window.TencentCaptcha){setStatus(box,L.loading,false);return}'
                . 'btn.disabled=true;setStatus(box,L.loading,false);'
                . 'try{var cap=new window.TencentCaptcha(box.getAttribute("data-appid"),function(res){'
                . 'btn.disabled=false;'
                . 'if(res&&res.ret===0&&res.ticket&&res.randstr){t.value=res.ticket;r.value=res.randstr;setStatus(box,L.ready,true);btn.textContent=L.retry}'
                . 'else if(res&&res.ret===2){t.value="";r.value="";setStatus(box,L.cancel,false)}'
                . 'else{t.value="";r.value="";setStatus(box,L.error,false)}'
                . '},{userLanguage:"zh-cn"});cap.show();'
                . '}catch(e){btn.disabled=false;setStatus(box,L.fail,false)}'
                . '});'
                . '})(list[i])}}'
                . 'function load(){if(window.TencentCaptcha){init();return}'
                . 'var s=document.createElement("script");s.src="https://turing.captcha.qcloud.com/TJCaptcha.js";s.async=true;'
                . 's.onload=function(){var n=0;(function wait(){if(window.TencentCaptcha){init();return}if(++n<20){setTimeout(wait,100)}else{failAll()}})()};'
                . 's.onerror=failAll;document.head.appendChild(s)}'
                . 'function failAll(){var list=document.querySelectorAll("[data-tencent-captcha]");for(var i=0;i<list.length;i++){setStatus(list[i],L.fail,false)}}'
                . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",load)}else{load()}'
                . '})();</script>';
        }
        return $html;
    }

    /** 服务端二次校验腾讯云票据；true 表示验证码有效 */
    public static function tencentVerify($ticket, $randstr)
    {
        self::$lastError = '';
        $ticket = trim((string)$ticket);
        $randstr = trim((string)$randstr);
        if ($ticket === '' || $randstr === '' || strlen($ticket) > 8000 || strlen($randstr) > 200) {
            self::$lastError = t('缺少验证票据，请重新完成验证');
            return false;
        }
        if (!self::tencentReady()) {
            self::$lastError = t('腾讯云验证码凭据未填写完整');
            return false;
        }
        $appid = (int)trim((string)opt('captcha_tc_appid', ''));
        $appSecret = trim((string)opt('captcha_tc_app_secret', ''));
        $secretId = trim((string)opt('captcha_tc_secret_id', ''));
        $secretKey = trim((string)opt('captcha_tc_secret_key', ''));

        $payload = json_encode(array(
            'CaptchaType' => 9,
            'Ticket' => $ticket,
            'UserIp' => Security::ip(),
            'Randstr' => $randstr,
            'CaptchaAppId' => $appid,
            'AppSecretKey' => $appSecret,
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            self::$lastError = t('验证请求生成失败');
            return false;
        }
        $headers = self::tencentHeaders($payload, $secretId, $secretKey);
        $res = self::http('https://captcha.tencentcloudapi.com', $payload, $headers, 8);
        if (!$res[0]) {
            self::$lastError = t('腾讯云验证码服务暂时不可用：%s', array($res[1]));
            error_log('Lanxu captcha tencent http: ' . $res[1]);
            return false;
        }
        $j = json_decode($res[1], true);
        if (!is_array($j)) {
            self::$lastError = t('腾讯云验证码返回格式异常');
            error_log('Lanxu captcha tencent bad json: ' . mb_substr((string)$res[1], 0, 300));
            return false;
        }
        if (isset($j['Response']['Error']['Code'])) {
            $code = (string)$j['Response']['Error']['Code'];
            self::$lastError = t('腾讯云验证码校验失败（%s）', array($code));
            error_log('Lanxu captcha tencent api error: ' . $code);
            return false;
        }
        $code = isset($j['Response']['CaptchaCode']) ? (int)$j['Response']['CaptchaCode'] : 0;
        if ($code === 1) {
            return true;
        }
        $msg = isset($j['Response']['CaptchaMsg']) ? (string)$j['Response']['CaptchaMsg'] : '';
        self::$lastError = t('腾讯云验证码校验未通过（%s）', array($code . ($msg !== '' ? '：' . $msg : '')));
        return false;
    }

    /** 生成腾讯云 TC3-HMAC-SHA256 请求头 */
    private static function tencentHeaders($payload, $secretId, $secretKey)
    {
        $host = 'captcha.tencentcloudapi.com';
        $service = 'captcha';
        $action = 'DescribeCaptchaResult';
        $version = '2019-07-22';
        $ts = time();
        $date = gmdate('Y-m-d', $ts);
        $contentType = 'application/json; charset=utf-8';
        $canonicalRequest = "POST\n/\n\ncontent-type:" . $contentType . "\nhost:" . $host . "\n\ncontent-type;host\n" . hash('sha256', $payload);
        $scope = $date . '/' . $service . '/tc3_request';
        $stringToSign = "TC3-HMAC-SHA256\n" . $ts . "\n" . $scope . "\n" . hash('sha256', $canonicalRequest);
        $kDate = hash_hmac('sha256', $date, 'TC3' . $secretKey, true);
        $kService = hash_hmac('sha256', $service, $kDate, true);
        $kSigning = hash_hmac('sha256', 'tc3_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);
        $authorization = 'TC3-HMAC-SHA256 Credential=' . $secretId . '/' . $scope
            . ', SignedHeaders=content-type;host, Signature=' . $signature;
        return array(
            'Content-Type: ' . $contentType,
            'Host: ' . $host,
            'X-TC-Action: ' . $action,
            'X-TC-Version: ' . $version,
            'X-TC-Timestamp: ' . $ts,
            'Authorization: ' . $authorization,
        );
    }

    /* ---------------- 极简验证（手机号真实性） ---------------- */

    public static function jijianEnabled()
    {
        return opt_bool('jijian_enable', false)
            && trim((string)opt('jijian_app_id', '')) !== ''
            && trim((string)opt('jijian_token', '')) !== '';
    }

    /**
     * 输出极简验证按钮。它不是图形验证码，而是用微信确认「这个手机号确实属于你」。
     * 只放在手机号登录 / 手机号注册表单里，不替代密码登录的人机验证码。
     */
    public static function jijianHtml($purpose = 'login')
    {
        if (!self::jijianEnabled()) {
            return '';
        }
        $appid = e(trim((string)opt('jijian_app_id', '')));
        $purpose = $purpose === 'register' ? 'register' : 'login';
        $html = '<div class="jijian-row" data-jijian-verify data-appid="' . $appid . '" data-purpose="' . $purpose . '">'
            . '<button type="button" class="btn-code jijian-btn" data-jijian-show>' . t('微信验证手机号') . '</button>'
            . '<span class="jijian-status" data-jijian-status>' . t('未验证') . '</span>'
            . '<input type="hidden" name="jijian_mobile" value="" autocomplete="off">'
            . '<input type="hidden" name="jijian_token" value="" autocomplete="off">'
            . '<p class="field-tip">' . t('点击后按提示用微信扫码，确认手机号真实有效；验证成功后这里的手机号才能提交。') . '</p>'
            . '</div>';

        if (!self::$jijianScriptPrinted) {
            self::$jijianScriptPrinted = true;
            $jsText = array(
                'ready' => t('已验证，可提交'),
                'wait' => t('未验证'),
                'loading' => t('组件加载中，请稍候…'),
                'fail' => t('极简验证组件加载失败，请刷新页面后重试'),
                'phone' => t('请先填写正确的 11 位手机号'),
                'cancel' => t('已取消验证'),
                'error' => t('验证失败，请重试'),
                'need' => t('请先完成手机号验证'),
            );
            $html .= '<script>(function(){'
                . 'if(window.__lxJjBoot){return}window.__lxJjBoot=1;'
                . 'var L=' . json_encode($jsText, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';'
                . 'function setStatus(box,text,ok){var s=box.querySelector("[data-jijian-status]");if(!s)return;s.textContent=text;s.className="jijian-status"+(ok?" is-ok":"")}'
                . 'function init(){var list=document.querySelectorAll("[data-jijian-verify]");for(var i=0;i<list.length;i++){(function(box){'
                . 'if(box.getAttribute("data-jj-init"))return;box.setAttribute("data-jj-init","1");'
                . 'var btn=box.querySelector("[data-jijian-show]"),m=box.querySelector("input[name=jijian_mobile]"),t=box.querySelector("input[name=jijian_token]");'
                . 'if(!btn||!m||!t)return;'
                . 'btn.addEventListener("click",function(){'
                . 'var form=box.closest("form"),phone=form?form.querySelector("input[name=phone]"):null;'
                . 'var v=phone?String(phone.value||"").replace(/\\D/g,""):"";'
                . 'if(!/^1[3-9]\\d{9}$/.test(v)){setStatus(box,L.phone,false);if(phone)phone.focus();return}'
                . 'if(!window.Jijian){setStatus(box,L.loading,false);return}'
                . 'btn.disabled=true;setStatus(box,L.loading,false);'
                . 'try{window.Jijian.verify({appId:box.getAttribute("data-appid"),show:"dialog",option:null,mobile:v,'
                . 'success:function(mobile,token){btn.disabled=false;if(!token){setStatus(box,L.error,false);return}'
                . 'm.value=String(mobile||v);t.value=String(token);setStatus(box,L.ready,true);btn.textContent=L.ready},'
                . 'cancel:function(){btn.disabled=false;setStatus(box,L.cancel,false)},'
                . 'fail:function(msg){btn.disabled=false;setStatus(box,L.error,false)}});'
                . '}catch(e){btn.disabled=false;setStatus(box,L.fail,false)}'
                . '});'
                . '})(list[i])}}'
                . 'function load(){if(window.Jijian){init();return}'
                . 'var s=document.createElement("script");s.src="https://cdn.jijiancode.com/jijian-sdk.min.js";s.async=true;'
                . 's.onload=function(){var n=0;(function wait(){if(window.Jijian){init();return}if(++n<20){setTimeout(wait,100)}})()};'
                . 's.onerror=function(){var list=document.querySelectorAll("[data-jijian-verify]");for(var i=0;i<list.length;i++){setStatus(list[i],L.fail,false)}};'
                . 'document.head.appendChild(s)}'
                . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",load)}else{load()}'
                . '})();</script>';
        }
        return $html;
    }

    /**
     * 服务端二次校验极简验证结果。
     * @return array array(bool 成功, string 提示, string 规范化手机号)
     */
    public static function jijianVerify($mobile, $token)
    {
        self::$lastError = '';
        $mobile = self::normalizePhone($mobile);
        $token = trim((string)$token);
        if (!self::jijianEnabled()) {
            return array(false, t('本站未启用极简验证'), '');
        }
        if ($mobile === '') {
            return array(false, t('请输入正确的手机号'), '');
        }
        if ($token === '' || strlen($token) > 2000) {
            return array(false, t('请先完成手机号验证'), '');
        }
        $appid = trim((string)opt('jijian_app_id', ''));
        $secret = trim((string)opt('jijian_token', ''));
        $params = array(
            'app_id' => $appid,
            'id' => $token,
            'mobile' => $mobile,
            'country_code' => trim((string)opt('jijian_country_code', '86')) !== '' ? trim((string)opt('jijian_country_code', '86')) : '86',
            'r' => bin2hex(random_bytes(8)),
        );
        $params['key'] = self::jijianSign($params, $secret);
        $res = self::http(
            'https://api.jijiancode.com/api/s/third/verify_id',
            http_build_query($params),
            array('Content-Type: application/x-www-form-urlencoded'),
            8
        );
        if (!$res[0]) {
            self::$lastError = t('极简验证服务暂时不可用：%s', array($res[1]));
            error_log('Lanxu captcha jijian http: ' . $res[1]);
            return array(false, self::$lastError, $mobile);
        }
        $j = json_decode($res[1], true);
        if (!is_array($j)) {
            self::$lastError = t('极简验证返回格式异常');
            error_log('Lanxu captcha jijian bad json: ' . mb_substr((string)$res[1], 0, 300));
            return array(false, self::$lastError, $mobile);
        }
        $code = isset($j['code']) ? (int)$j['code'] : 0;
        $status = isset($j['data']['status']) ? (int)$j['data']['status'] : 0;
        if ($code === 200 && $status === 1) {
            return array(true, 'OK', $mobile);
        }
        $msg = isset($j['msg']) ? (string)$j['msg'] : '';
        if (isset($j['data']['msg']) && $j['data']['msg'] !== '') {
            $msg = (string)$j['data']['msg'];
        }
        self::$lastError = t('手机号验证未通过：%s', array($msg !== '' ? $msg : ('code=' . $code . ', status=' . $status)));
        return array(false, self::$lastError, $mobile);
    }

    /** 极简验签：参数按键名排序，非空值拼 k=v&，末尾拼 token=密钥Token，MD5 小写 */
    public static function jijianSign($params, $token)
    {
        ksort($params);
        $s = '';
        foreach ((array)$params as $k => $v) {
            if ($k === 'token' || $k === 'key' || $v === null || (string)$v === '') {
                continue;
            }
            $s .= $k . '=' . $v . '&';
        }
        return strtolower(md5($s . 'token=' . $token));
    }

    public static function normalizePhone($phone)
    {
        $phone = preg_replace('/[^0-9]/', '', (string)$phone);
        if (strpos($phone, '86') === 0 && strlen($phone) === 13) {
            $phone = substr($phone, 2);
        }
        return preg_match('/^1[3-9]\d{9}$/', $phone) ? $phone : '';
    }

    /* ---------------- HTTP ---------------- */

    /** @return array array(bool 成功, string 响应体或错误) */
    private static function http($url, $body, $headers = array(), $timeout = 8)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, max(3, (int)$timeout));
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
            curl_setopt($ch, CURLOPT_ENCODING, '');
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            $out = curl_exec($ch);
            $err = curl_error($ch);
            curl_close($ch);
            if ($out === false || $out === '') {
                return array(false, $err !== '' ? $err : t('空响应'));
            }
            return array(true, (string)$out);
        }
        $ctx = stream_context_create(array(
            'http' => array(
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => max(3, (int)$timeout),
                'ignore_errors' => true,
            ),
            'ssl' => array('verify_peer' => true, 'verify_peer_name' => true),
        ));
        $out = @file_get_contents($url, false, $ctx);
        if ($out === false || $out === '') {
            $err = error_get_last();
            return array(false, isset($err['message']) ? $err['message'] : t('请求失败'));
        }
        return array(true, (string)$out);
    }
}
