<?php
/**
 * 支付网关（v1.4.0）
 * 支付宝：电脑网站支付 alipay.trade.page.pay（RSA2）
 * 微信支付：Native 下单（APIv3，商户私钥签名）+ 回调验签后再查单确认
 * 没配置参数时不影响下单：前台只显示「收款码 / 联系站长」。
 */
class Pay
{
    /* ---------------- 通道判断 ---------------- */

    public static function alipayReady()
    {
        return opt_bool('shop_pay_alipay') && opt('shop_alipay_appid', '') !== ''
            && opt('shop_alipay_private', '') !== '' && opt('shop_alipay_public', '') !== '';
    }

    public static function wechatReady()
    {
        return opt_bool('shop_pay_wechat') && opt('shop_wechat_appid', '') !== ''
            && opt('shop_wechat_mchid', '') !== '' && opt('shop_wechat_serial', '') !== ''
            && opt('shop_wechat_private', '') !== '' && opt('shop_wechat_apiv3', '') !== '';
    }

    public static function qrReady()
    {
        return opt_bool('shop_pay_qr') && opt('shop_pay_qr_img', '') !== '';
    }

    /** 前台可选的支付方式 */
    public static function channels()
    {
        $out = array();
        if (self::alipayReady()) {
            $out['alipay'] = t('支付宝');
        }
        if (self::wechatReady()) {
            $out['wechat'] = t('微信支付');
        }
        if (self::qrReady()) {
            $out['qr'] = t('收款码');
        }
        $out['manual'] = t('联系站长付款');
        return $out;
    }

    /* ---------------- 支付宝 ---------------- */

    public static function alipayUrl($order)
    {
        if (!self::alipayReady()) {
            return '';
        }
        $biz = array(
            'out_trade_no' => $order['order_no'],
            'total_amount' => number_format((float)$order['amount'], 2, '.', ''),
            'subject' => mb_substr((string)opt('site_name', 'Lanxu CMS') . ' - ' . $order['title'], 0, 100, 'UTF-8'),
            'product_code' => 'FAST_INSTANT_TRADE_PAY',
            'timeout_express' => '30m',
        );
        $params = array(
            'app_id' => opt('shop_alipay_appid', ''),
            'method' => 'alipay.trade.page.pay',
            'format' => 'JSON',
            'charset' => 'utf-8',
            'sign_type' => 'RSA2',
            'timestamp' => date('Y-m-d H:i:s'),
            'version' => '1.0',
            'notify_url' => site_url('/pay/notify/alipay'),
            'return_url' => site_url('/pay/return/alipay'),
            'biz_content' => json_encode($biz, JSON_UNESCAPED_UNICODE),
        );
        $sign = self::rsaSign(self::pem(opt('shop_alipay_private', ''), 'private'), self::signSource($params));
        if ($sign === '') {
            return '';
        }
        $params['sign'] = $sign;
        $gateway = opt('shop_alipay_gateway', 'https://openapi.alipay.com/gateway.do');
        return $gateway . '?' . http_build_query($params);
    }

    /** 支付宝异步通知：验签 + 金额核对，通过后置为已付款 */
    public static function handleAlipayNotify($post)
    {
        if (!self::alipayReady()) {
            return 'fail';
        }
        if (empty($post['sign']) || empty($post['out_trade_no'])) {
            return 'fail';
        }
        $sign = (string)$post['sign'];
        $data = $post;
        unset($data['sign'], $data['sign_type']);
        $ok = self::rsaVerify(self::pem(opt('shop_alipay_public', ''), 'public'), self::signSource($data), $sign);
        if (!$ok) {
            self::log('alipay notify 验签失败：' . $post['out_trade_no']);
            return 'fail';
        }
        if (!in_array((string)$post['trade_status'], array('TRADE_SUCCESS', 'TRADE_FINISHED'), true)) {
            return 'success'; // 其他状态只确认收到，不改订单
        }
        if ((string)$post['app_id'] !== (string)opt('shop_alipay_appid', '')) {
            self::log('alipay notify app_id 不匹配');
            return 'fail';
        }
        $order = Shop::byNo((string)$post['out_trade_no']);
        if (!$order) {
            return 'fail';
        }
        if (abs((float)$post['total_amount'] - (float)$order['amount']) > 0.01) {
            self::log('alipay notify 金额不一致：' . $order['order_no']);
            return 'fail';
        }
        Shop::markPaid($order, 'alipay', isset($post['trade_no']) ? (string)$post['trade_no'] : '');
        return 'success';
    }

    /* ---------------- 微信支付 Native ---------------- */

    public static function wechatNative($order)
    {
        if (!self::wechatReady()) {
            return array(false, '', t('微信支付未配置'));
        }
        $body = array(
            'appid' => opt('shop_wechat_appid', ''),
            'mchid' => opt('shop_wechat_mchid', ''),
            'description' => mb_substr((string)opt('site_name', 'Lanxu CMS') . ' - ' . $order['title'], 0, 120, 'UTF-8'),
            'out_trade_no' => $order['order_no'],
            'time_expire' => date('c', time() + 1800),
            'notify_url' => site_url('/pay/notify/wechat'),
            'amount' => array('total' => (int)round((float)$order['amount'] * 100), 'currency' => 'CNY'),
        );
        $res = self::wechatRequest('POST', '/v3/pay/transactions/native', $body);
        if (!$res[0]) {
            return array(false, '', $res[2]);
        }
        $json = json_decode($res[1], true);
        if (empty($json['code_url'])) {
            return array(false, '', isset($json['message']) ? $json['message'] : t('微信下单失败'));
        }
        return array(true, (string)$json['code_url'], '');
    }

    /** 微信回调：解密通知，再主动查单确认，防止伪造 */
    public static function handleWechatNotify($raw)
    {
        if (!self::wechatReady()) {
            return array(500, 'fail');
        }
        $json = json_decode($raw, true);
        if (!is_array($json) || empty($json['resource'])) {
            return array(400, 'fail');
        }
        $r = $json['resource'];
        $plain = self::aesGcmDecrypt(
            (string)opt('shop_wechat_apiv3', ''),
            isset($r['associated_data']) ? (string)$r['associated_data'] : '',
            isset($r['nonce']) ? (string)$r['nonce'] : '',
            isset($r['ciphertext']) ? (string)$r['ciphertext'] : ''
        );
        if ($plain === '') {
            self::log('wechat notify 解密失败');
            return array(400, 'fail');
        }
        $info = json_decode($plain, true);
        if (!is_array($info) || empty($info['out_trade_no'])) {
            return array(400, 'fail');
        }
        $order = Shop::byNo((string)$info['out_trade_no']);
        if (!$order) {
            return array(404, 'fail');
        }
        // 不信任通知内容：直接查单，只有 SUCCESS 才发货
        $q = self::wechatQuery((string)$info['out_trade_no']);
        if (!$q[0]) {
            return array(500, 'fail');
        }
        $qj = json_decode($q[1], true);
        if (empty($qj['trade_state']) || $qj['trade_state'] !== 'SUCCESS') {
            return array(200, 'success');
        }
        $paid = isset($qj['amount']['total']) ? (int)$qj['amount']['total'] : 0;
        if ($paid > 0 && abs($paid - (int)round((float)$order['amount'] * 100)) > 1) {
            self::log('wechat 金额不一致：' . $order['order_no']);
            return array(400, 'fail');
        }
        Shop::markPaid($order, 'wechat', isset($qj['transaction_id']) ? (string)$qj['transaction_id'] : '');
        return array(200, 'success');
    }

    public static function wechatQuery($no)
    {
        $mchid = (string)opt('shop_wechat_mchid', '');
        return self::wechatRequest('GET', '/v3/pay/transactions/out-trade-no/' . rawurlencode($no) . '?mchid=' . rawurlencode($mchid), null);
    }

    /** 统一发请求：签名头 + 超时 + 错误归一 */
    private static function wechatRequest($method, $path, $body)
    {
        $mchid = (string)opt('shop_wechat_mchid', '');
        $serial = (string)opt('shop_wechat_serial', '');
        $key = self::pem(opt('shop_wechat_private', ''), 'private');
        if ($key === '') {
            return array(false, '', t('商户私钥格式不正确'));
        }
        $ts = time();
        $nonce = bin2hex(random_bytes(16));
        $payload = $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $msg = $method . "\n" . $path . "\n" . $ts . "\n" . $nonce . "\n" . $payload . "\n";
        if (!openssl_sign($msg, $sig, $key, OPENSSL_ALGO_SHA256)) {
            return array(false, '', t('微信请求签名失败，请检查商户私钥'));
        }
        $auth = 'WECHATPAY2-SHA256-RSA2048 mchid="' . $mchid . '",nonce_str="' . $nonce . '",signature="' . base64_encode($sig) . '",timestamp="' . $ts . '",serial_no="' . $serial . '"';
        $ch = curl_init('https://api.mch.weixin.qq.com' . $path);
        $headers = array('Authorization: ' . $auth, 'Accept: application/json', 'User-Agent: LanxuCMS/1.4');
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ));
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $resp = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === '' && $err !== '') {
            return array(false, '', t('连接微信支付失败：') . $err);
        }
        if ($code < 200 || $code >= 300) {
            $j = json_decode($resp, true);
            $m = is_array($j) && isset($j['message']) ? $j['message'] : ('HTTP ' . $code);
            return array(false, $resp, t('微信支付返回错误：') . $m);
        }
        return array(true, $resp, '');
    }

    /* ---------------- 签名 / 密钥工具 ---------------- */

    /** 参数按字典序拼接（支付宝签名原文，值不做 URL 编码） */
    private static function signSource($params)
    {
        ksort($params);
        $pairs = array();
        foreach ($params as $k => $v) {
            if ($k === 'sign' || $k === 'sign_type' || $v === '' || $v === null) {
                continue;
            }
            $pairs[] = $k . '=' . $v;
        }
        return implode('&', $pairs);
    }

    private static function rsaSign($key, $data)
    {
        if ($key === '' || $data === '') {
            return '';
        }
        $sig = '';
        if (!openssl_sign($data, $sig, $key, OPENSSL_ALGO_SHA256)) {
            self::log('RSA 签名失败：' . openssl_error_string());
            return '';
        }
        return base64_encode($sig);
    }

    private static function rsaVerify($key, $data, $sign)
    {
        if ($key === '' || $data === '' || $sign === '') {
            return false;
        }
        $raw = base64_decode($sign, true);
        if ($raw === false) {
            return false;
        }
        return openssl_verify($data, $raw, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    /** 把用户粘贴的裸密钥补成 PEM；已带 -----BEGIN 的原样返回 */
    private static function pem($key, $type)
    {
        $key = trim((string)$key);
        if ($key === '') {
            return '';
        }
        if (strpos($key, '-----BEGIN') !== false) {
            return $key;
        }
        $key = preg_replace('/\s+/', '', $key);
        $label = $type === 'private' ? 'PRIVATE KEY' : 'PUBLIC KEY';
        return "-----BEGIN {$label}-----\n" . chunk_split($key, 64, "\n") . "-----END {$label}-----";
    }

    private static function aesGcmDecrypt($key, $aad, $nonce, $cipher)
    {
        if ($key === '' || $nonce === '' || $cipher === '') {
            return '';
        }
        $raw = base64_decode($cipher, true);
        if ($raw === false || strlen($raw) < 17) {
            return '';
        }
        $tag = substr($raw, -16);
        $data = substr($raw, 0, -16);
        $out = openssl_decrypt($data, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
        return $out === false ? '' : $out;
    }

    public static function log($msg)
    {
        $dir = ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/pay.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
    }
}
