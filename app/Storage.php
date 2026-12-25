<?php
/**
 * 墨羽博客 - 对象存储（本地 / S3 兼容 / 阿里云 OSS / 腾讯云 COS / WebDAV）
 *
 * 设计原则：
 *   1. 默认本地存储，不开就不改变任何既有行为
 *   2. 上传失败不让文章发布失败：记录日志、保留本地文件，前台照常访问
 *   3. 只依赖 cURL，不引入任何 SDK，虚拟主机也能用
 *   4. 支持自定义 CDN 域名，附件直链可换成加速域名
 */
class Storage
{
    public static function driver()
    {
        $d = (string)opt('storage_driver', 'local');
        return in_array($d, array('local', 's3', 'oss', 'cos', 'webdav'), true) ? $d : 'local';
    }

    public static function enabled()
    {
        return self::driver() !== 'local';
    }

    public static function label($d = null)
    {
        $d = $d === null ? self::driver() : $d;
        $map = array('local' => t('本地服务器'), 's3' => 'S3 / MinIO / R2', 'oss' => '阿里云 OSS', 'cos' => '腾讯云 COS', 'webdav' => 'WebDAV');
        return isset($map[$d]) ? $map[$d] : $d;
    }

    /** 远端 URL（优先 CDN 域名） */
    public static function publicUrl($key)
    {
        $key = ltrim($key, '/');
        $cdn = rtrim(trim((string)opt('storage_cdn', '')), '/');
        if ($cdn !== '') {
            return $cdn . '/' . $key;
        }
        $drv = self::driver();
        if ($drv === 'oss') {
            $host = trim((string)opt('oss_endpoint', ''));
            if (!preg_match('#^https?://#', $host)) {
                $host = 'https://' . $host;
            }
            return rtrim($host, '/') . '/' . $key;
        }
        if ($drv === 'cos') {
            $bucket = trim((string)opt('cos_bucket', ''));
            $region = trim((string)opt('cos_region', ''));
            return 'https://' . $bucket . '.cos.' . $region . '.myqcloud.com/' . $key;
        }
        if ($drv === 's3') {
            $endpoint = rtrim(trim((string)opt('s3_endpoint', '')), '/');
            $bucket = trim((string)opt('s3_bucket', ''));
            if (opt_bool('s3_path_style', false)) {
                return $endpoint . '/' . $bucket . '/' . $key;
            }
            $p = parse_url($endpoint);
            if (!empty($p['host'])) {
                return (isset($p['scheme']) ? $p['scheme'] : 'https') . '://' . $bucket . '.' . $p['host'] . '/' . $key;
            }
            return $endpoint . '/' . $key;
        }
        if ($drv === 'webdav') {
            return rtrim(trim((string)opt('webdav_url', '')), '/') . '/' . $key;
        }
        return site_url('/' . $key);
    }

    /**
     * 上传本地文件到远端
     * @return array array(bool 成功, string 远端URL或错误信息)
     */
    public static function put($absFile, $key, $mime = '')
    {
        if (!is_file($absFile)) {
            return array(false, t('本地文件不存在'));
        }
        if (!is_readable($absFile)) {
            return array(false, t('文件不可读，请检查目录权限'));
        }
        if ($mime === '') {
            $mime = 'application/octet-stream';
        }
        $drv = self::driver();
        switch ($drv) {
            case 's3':
                $res = self::putS3($key, $absFile, $mime);
                break;
            case 'oss':
                $res = self::putOss($key, $absFile, $mime);
                break;
            case 'cos':
                $res = self::putCos($key, $absFile, $mime);
                break;
            case 'webdav':
                $res = self::putWebdav($key, $absFile, $mime);
                break;
            default:
                return array(false, t('未启用对象存储'));
        }
        if (!$res[0]) {
            self::log('上传失败[' . $drv . '] ' . $key . '：' . $res[1]);
            return $res;
        }
        return array(true, self::publicUrl($key));
    }

    public static function delete($key)
    {
        if (!self::enabled() || trim($key) === '') {
            return false;
        }
        $drv = self::driver();
        if ($drv === 'webdav') {
            $url = rtrim(trim((string)opt('webdav_url', '')), '/') . '/' . ltrim($key, '/');
            $r = self::request('DELETE', $url, '', array(), self::basicAuth());
            return $r[0];
        }
        if ($drv === 's3') {
            $url = self::s3Url($key);
            if (!$url) {
                return false;
            }
            $r = self::request('DELETE', $url, '', self::s3Headers('DELETE', $key, ''), array());
            return $r[0];
        }
        if ($drv === 'oss') {
            $url = self::publicUrl($key); // 与上传同一域名
            $headers = self::ossHeaders('DELETE', $key, '');
            $r = self::request('DELETE', $url, '', $headers, array());
            return $r[0];
        }
        if ($drv === 'cos') {
            $url = self::publicUrl($key);
            $r = self::request('DELETE', $url, '', self::cosHeaders('delete', $key), array());
            return $r[0];
        }
        return false;
    }

    /* ---------------- S3（AWS SigV4，兼容 MinIO / R2 / 七牛 S3） ---------------- */
    private static function s3Url($key)
    {
        $endpoint = rtrim(trim((string)opt('s3_endpoint', '')), '/');
        $bucket = trim((string)opt('s3_bucket', ''));
        if ($endpoint === '' || $bucket === '') {
            return false;
        }
        $key = ltrim($key, '/');
        if (opt_bool('s3_path_style', false)) {
            return $endpoint . '/' . $bucket . '/' . $key;
        }
        $p = parse_url($endpoint);
        if (empty($p['host'])) {
            return false;
        }
        return (isset($p['scheme']) ? $p['scheme'] : 'https') . '://' . $bucket . '.' . $p['host'] . '/' . $key;
    }

    private static function s3Headers($method, $key, $body)
    {
        $ak = trim((string)opt('s3_key', ''));
        $sk = trim((string)opt('s3_secret', ''));
        $region = trim((string)opt('s3_region', 'us-east-1'));
        $bucket = trim((string)opt('s3_bucket', ''));
        if ($ak === '' || $sk === '') {
            return array();
        }
        $url = self::s3Url($key);
        if (!$url) {
            return array();
        }
        $p = parse_url($url);
        $host = $p['host'];
        $path = $p['path'];
        $amzDate = gmdate('Ymd\THis\Z');
        $date = gmdate('Ymd');
        // 大文件不读进内存：直接对文件做哈希
        $payloadHash = is_file($body) ? hash_file('sha256', $body) : hash('sha256', (string)$body);
        $canonicalHeaders = "host:" . $host . "\n" . "x-amz-content-sha256:" . $payloadHash . "\n" . "x-amz-date:" . $amzDate . "\n";
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';
        $canonicalRequest = $method . "\n" . $path . "\n\n" . $canonicalHeaders . "\n" . $signedHeaders . "\n" . $payloadHash;
        $scope = $date . '/' . $region . '/s3/aws4_request';
        $stringToSign = "AWS4-HMAC-SHA256\n" . $amzDate . "\n" . $scope . "\n" . hash('sha256', $canonicalRequest);
        $kDate = hash_hmac('sha256', $date, 'AWS4' . $sk, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);
        return array(
            'x-amz-date: ' . $amzDate,
            'x-amz-content-sha256: ' . $payloadHash,
            'Authorization: AWS4-HMAC-SHA256 Credential=' . $ak . '/' . $scope . ', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature,
        );
    }

    private static function putS3($key, $file, $mime)
    {
        $url = self::s3Url($key);
        if (!$url) {
            return array(false, t('S3 端点或存储桶未填写'));
        }
        $headers = self::s3Headers('PUT', $key, $file);
        if (!$headers) {
            return array(false, t('S3 密钥未填写'));
        }
        $headers[] = 'Content-Type: ' . $mime;
        return self::requestFile('PUT', $url, $file, $headers);
    }

    /* ---------------- 阿里云 OSS（V1 签名） ---------------- */
    private static function ossHeaders($method, $key, $body, $mime = '')
    {
        $ak = trim((string)opt('oss_key', ''));
        $sk = trim((string)opt('oss_secret', ''));
        $bucket = trim((string)opt('oss_bucket', ''));
        if ($ak === '' || $sk === '' || $bucket === '') {
            return array();
        }
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $stringToSign = $method . "\n\n" . $mime . "\n" . $date . "\n/" . $bucket . '/' . ltrim($key, '/');
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $sk, true));
        return array('Date: ' . $date, 'Authorization: OSS ' . $ak . ':' . $signature);
    }

    private static function putOss($key, $file, $mime)
    {
        $headers = self::ossHeaders('PUT', $key, '', $mime);
        if (!$headers) {
            return array(false, t('OSS 配置不完整'));
        }
        $headers[] = 'Content-Type: ' . $mime;
        return self::requestFile('PUT', self::publicUrl($key), $file, $headers);
    }

    /* ---------------- 腾讯云 COS ---------------- */
    private static function cosHeaders($method, $key, $body = '', $mime = '')
    {
        $ak = trim((string)opt('cos_key', ''));
        $sk = trim((string)opt('cos_secret', ''));
        $bucket = trim((string)opt('cos_bucket', ''));
        $region = trim((string)opt('cos_region', ''));
        if ($ak === '' || $sk === '' || $bucket === '' || $region === '') {
            return array();
        }
        $host = $bucket . '.cos.' . $region . '.myqcloud.com';
        $keyTime = time() . ';' . (time() + 3600);
        $signKey = hash_hmac('sha1', $keyTime, $sk);
        $m = strtolower($method);
        $httpString = $m . "\n/" . ltrim($key, '/') . "\n\nhost=" . $host . "\n";
        $stringToSign = "sha1\n" . $keyTime . "\n" . sha1($httpString) . "\n";
        $signature = hash_hmac('sha1', $stringToSign, $signKey);
        return array('Authorization: q-sign-algorithm=sha1&q-ak=' . $ak . '&q-sign-time=' . $keyTime . '&q-key-time=' . $keyTime . '&q-header-list=host&q-url-param-list=&q-signature=' . $signature);
    }

    private static function putCos($key, $file, $mime)
    {
        $headers = self::cosHeaders('put', $key, '', $mime);
        if (!$headers) {
            return array(false, t('COS 配置不完整'));
        }
        $headers[] = 'Content-Type: ' . $mime;
        return self::requestFile('PUT', self::publicUrl($key), $file, $headers);
    }

    /* ---------------- WebDAV ---------------- */
    private static function basicAuth()
    {
        $u = (string)opt('webdav_user', '');
        $p = (string)opt('webdav_pass', '');
        return $u === '' ? array() : array('Authorization: Basic ' . base64_encode($u . ':' . $p));
    }

    private static function putWebdav($key, $file, $mime)
    {
        $base = rtrim(trim((string)opt('webdav_url', '')), '/');
        if ($base === '') {
            return array(false, t('WebDAV 地址未填写'));
        }
        // 逐级创建目录，避免 409
        $parts = explode('/', trim($key, '/'));
        array_pop($parts);
        $cur = $base;
        foreach ($parts as $seg) {
            $cur .= '/' . rawurlencode($seg);
            self::request('MKCOL', $cur, '', array(), self::basicAuth());
        }
        return self::requestFile('PUT', $base . '/' . str_replace('%2F', '/', rawurlencode(ltrim($key, '/'))), $file, array('Content-Type: ' . $mime), self::basicAuth());
    }

    /** 流式上传：把本地文件句柄直接交给 cURL，1GB 视频也不会撑爆内存 */
    private static function requestFile($method, $url, $file, $headers = array(), $extra = array())
    {
        if (!function_exists('curl_init')) {
            return array(false, t('服务器未安装 cURL 扩展'));
        }
        $fh = @fopen($file, 'rb');
        if (!$fh) {
            return array(false, t('无法读取待上传文件'));
        }
        $size = (int)@filesize($file);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_UPLOAD, true);
        curl_setopt($ch, CURLOPT_INFILE, $fh);
        curl_setopt($ch, CURLOPT_INFILESIZE, $size);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, (int)max(60, min(1800, $size / 1024 / 1024 * 30)));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        // 关掉 Expect: 100-continue，部分对象存储与反向代理会因此卡住
        $all = array_merge($headers, array('Expect:'), $extra);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $all);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if (is_resource($fh)) {
            fclose($fh);
        }
        if ($resp === false) {
            return array(false, $err !== '' ? $err : t('网络请求失败'));
        }
        if ($code >= 200 && $code < 300) {
            return array(true, 'HTTP ' . $code);
        }
        $snippet = mb_substr(preg_replace('/\s+/', ' ', (string)$resp), 0, 160, 'UTF-8');
        return array(false, 'HTTP ' . $code . ' ' . $snippet);
    }

    /* ---------------- 统一 HTTP ---------------- */
    private static function request($method, $url, $body = '', $headers = array(), $extra = array())
    {
        if (!function_exists('curl_init')) {
            return array(false, t('服务器未安装 cURL 扩展'));
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        if ($body !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $all = array_merge($headers, $extra);
        if ($all) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $all);
        }
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            return array(false, $err ? $err : t('网络请求失败'));
        }
        if ($code >= 200 && $code < 300) {
            return array(true, 'HTTP ' . $code);
        }
        $snippet = mb_substr(preg_replace('/\s+/', ' ', (string)$resp), 0, 160, 'UTF-8');
        return array(false, 'HTTP ' . $code . ' ' . $snippet);
    }

    private static function log($msg)
    {
        $dir = ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/storage.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
    }
}
