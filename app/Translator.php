<?php
/**
 * 多语言缺失词条补全。
 *
 * 只处理语言包里没有的界面短词，不翻译文章正文。
 * 使用 Google Cloud Translation API 官方 HTTPS 接口；不提供自定义 IP、
 * hosts、代理或镜像地址，避免把服务器网络配置暴露成可被改写的入口。
 */
class Translator
{
    /** @var array<string,string>|null */
    private static $cache = null;
    private static $cacheFile = '';
    private static $cacheDirty = false;
    private static $calls = 0;
    private static $failed = false;

    /**
     * 返回某个中文词条在当前语言下的译文；没有可用译文时原样返回中文。
     */
    public static function fallback($text)
    {
        $text = (string)$text;
        $locale = locale();
        if ($locale === '' || $locale === 'zh-cn' || trim($text) === '') {
            return $text;
        }
        // 带 printf 占位符的文案交给语言包维护，避免翻译服务改动占位符顺序。
        if (preg_match('/%[bcdeEfFgGosuxX]/', $text)) {
            return $text;
        }
        if (opt('translate_google_enable', '0') !== '1') {
            return $text;
        }
        $key = trim((string)opt('translate_google_key', ''));
        if ($key === '') {
            return $text;
        }

        self::loadCache();
        $id = md5($locale . "\0" . $text);
        if (isset(self::$cache[$id])) {
            return self::$cache[$id];
        }

        if (self::$failed || self::$calls >= 3) {
            return $text;
        }
        self::$calls++;
        $translated = self::request($text, $locale, $key);
        if ($translated === null || $translated === '') {
            // 一次请求失败后，本次页面渲染不再反复等超时；下次请求会重新尝试。
            self::$failed = true;
            return $text;
        }
        self::$cache[$id] = $translated;
        self::$cacheDirty = true;
        self::saveCache();
        return $translated;
    }

    private static function cachePath()
    {
        $dir = ROOT . '/storage/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/i18n-' . preg_replace('/[^a-z0-9_-]/i', '', locale()) . '.json';
    }

    private static function loadCache()
    {
        if (self::$cache !== null) {
            return;
        }
        self::$cache = array();
        self::$cacheFile = self::cachePath();
        if (!is_file(self::$cacheFile)) {
            return;
        }
        $raw = @file_get_contents(self::$cacheFile);
        if ($raw === false || $raw === '') {
            return;
        }
        $data = json_decode($raw, true);
        if (is_array($data)) {
            // 只接受短字符串，避免缓存文件被塞入异常内容。
            foreach ($data as $k => $v) {
                if (is_string($k) && is_string($v) && strlen($v) <= 4000) {
                    self::$cache[$k] = $v;
                }
            }
        }
        if (count(self::$cache) > 5000) {
            self::$cache = array_slice(self::$cache, -5000, null, true);
        }
    }

    private static function saveCache()
    {
        if (!self::$cacheDirty || self::$cache === null || self::$cacheFile === '') {
            return;
        }
        $json = json_encode(self::$cache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return;
        }
        $tmp = self::$cacheFile . '.tmp.' . getmypid();
        if (@file_put_contents($tmp, $json, LOCK_EX) !== false) {
            @rename($tmp, self::$cacheFile);
        } else {
            @unlink($tmp);
        }
        self::$cacheDirty = false;
    }

    /**
     * 调用官方翻译接口，任何异常都返回 null，不影响页面。
     */
    private static function request($text, $target, $key)
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $url = 'https://translation.googleapis.com/language/translate/v2?key=' . rawurlencode($key);
        $ch = curl_init($url);
        if (!$ch) {
            return null;
        }
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(array(
                'q' => $text,
                'source' => 'zh-CN',
                'target' => $target,
                'format' => 'text',
            )),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Lanxu-CMS/' . APP_VERSION,
            CURLOPT_HTTPHEADER => array('Accept: application/json'),
        ));
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code < 200 || $code >= 300) {
            return null;
        }
        $data = json_decode($body, true);
        if (!is_array($data) || empty($data['data']['translations'][0]['translatedText'])) {
            return null;
        }
        $out = html_entity_decode((string)$data['data']['translations'][0]['translatedText'], ENT_QUOTES, 'UTF-8');
        $out = trim($out);
        return $out === '' ? null : $out;
    }
}
