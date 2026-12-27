<?php
/**
 * 外链图片远程本地化
 *
 * 发布文章时可选：把正文 / 封面 / 产品图集里的外链图片抓回本站附件库。
 * 抓取规则：直接访问、不发送 Referer、使用桌面版 Chrome UA，模拟正常浏览器取图。
 * 安全：只允许 http/https、只允许公网 IP、限制大小与数量、拒绝 SVG 等可执行内容。
 */
class RemoteImage
{
    /** 单次保存最多处理多少张，避免一篇文章把 PHP 进程拖死 */
    const MAX_IMAGES = 12;

    public static function chromeUa()
    {
        return 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
    }

    /** 是否站外 http(s) 图片；站内地址、data:、相对路径都返回 false */
    public static function isExternal($url)
    {
        $url = trim(html_entity_decode((string)$url, ENT_QUOTES, 'UTF-8'));
        if ($url === '' || stripos($url, 'data:') === 0) {
            return false;
        }
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }
        if (!preg_match('#^https?://#i', $url)) {
            return false;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return false;
        }
        $host = self::normalizeHost($host);
        $localHosts = array();
        foreach (array(site_url('/'), opt('cdn_domain', '')) as $localUrl) {
            $h = parse_url((string)$localUrl, PHP_URL_HOST);
            if ($h) {
                $localHosts[] = self::normalizeHost($h);
            }
        }
        if (in_array($host, $localHosts, true)) {
            return false;
        }
        return true;
    }

    /**
     * 本地化一段 HTML 里的 <img src>。
     * @return array{html:string,localized:int,failed:array,skipped:int}
     */
    public static function localizeHtml($html, $postId, $userId, $limit = self::MAX_IMAGES)
    {
        $localized = 0;
        $failed = array();
        $skipped = 0;
        $cache = array();
        $attempts = 0;
        $html = (string)$html;
        if ($html === '') {
            return array('html' => '', 'localized' => 0, 'failed' => array(), 'skipped' => 0);
        }
        $result = preg_replace_callback('#<img\b[^>]*>#i', function ($m) use (&$localized, &$failed, &$skipped, &$cache, &$attempts, $postId, $userId, $limit) {
            $tag = $m[0];
            if (!preg_match('#\bsrc\s*=\s*(["\'])(.*?)\1#i', $tag, $sm)) {
                return $tag;
            }
            $src = html_entity_decode($sm[2], ENT_QUOTES, 'UTF-8');
            if (!self::isExternal($src)) {
                return $tag;
            }
            if ($attempts >= $limit) {
                $skipped++;
                return $tag;
            }
            $attempts++;
            if (!isset($cache[$src])) {
                $one = self::localizeOne($src, $postId, $userId);
                $cache[$src] = $one;
                if (!$one['ok']) {
                    $failed[] = array('url' => $src, 'msg' => $one['msg']);
                }
            }
            $one = $cache[$src];
            if (empty($one['ok'])) {
                return $tag;
            }
            $newUrl = e($one['url']);
            $tag = preg_replace('#\bsrc\s*=\s*(["\'])(.*?)\1#i', 'src="' . $newUrl . '"', $tag, 1);
            // srcset / sizes 还指向外链，留着会绕开本地化，直接去掉
            $tag = preg_replace('#\s+(?:srcset|sizes)\s*=\s*(["\'])(.*?)\1#i', '', $tag);
            $localized++;
            return $tag;
        }, $html);
        if ($result === null) {
            return array('html' => (string)$html, 'localized' => 0, 'failed' => array(), 'skipped' => $skipped);
        }
        return array('html' => $result, 'localized' => $localized, 'failed' => $failed, 'skipped' => $skipped);
    }

    /**
     * 抓一张外链图片并写入附件库。
     * @return array{ok:bool,url?:string,path?:string,id?:int,msg:string}
     */
    public static function localizeOne($url, $postId = 0, $userId = 0)
    {
        $url = trim(html_entity_decode((string)$url, ENT_QUOTES, 'UTF-8'));
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }
        if (!preg_match('#^https?://#i', $url)) {
            return array('ok' => false, 'msg' => t('不是 http(s) 外链'));
        }
        if (!function_exists('curl_init')) {
            return array('ok' => false, 'msg' => t('服务器未启用 cURL，无法抓取外链图片'));
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['host'])) {
            return array('ok' => false, 'msg' => t('图片地址不完整'));
        }
        // 同一源 URL 已经下载过：不再请求远端。若旧附件属于别的文章，
        // 复制一份并登记到当前文章，避免“正文有图、本文章附件里却看不到”。
        $source = self::sourceKey($url);
        $existing = self::existingBySource($source);
        if ($existing) {
            $samePost = $postId <= 0 || (int)$existing['post_id'] === (int)$postId;
            if ($samePost) {
                return array(
                    'ok' => true,
                    'url' => $existing['url'] !== '' ? $existing['url'] : upload_url($existing['path']),
                    'path' => $existing['path'],
                    'id' => (int)$existing['id'],
                    'msg' => t('源图已下载过，直接复用'),
                );
            }
            $copy = self::copyExistingToPost($existing, $postId, $userId, $source);
            if (!empty($copy['ok'])) {
                return $copy;
            }
            // 复制失败（旧文件被清理等）继续走远端重新抓取
        }
        $host = $parts['host'];
        if (!self::isPublicHost($host)) {
            return array('ok' => false, 'msg' => t('出于安全考虑，不抓取内网 / 本机地址'));
        }
        $tmpDir = ROOT . '/storage/tmp';
        if (!is_dir($tmpDir) && !@mkdir($tmpDir, 0755, true)) {
            return array('ok' => false, 'msg' => t('临时目录不可写'));
        }
        $tmp = @tempnam($tmpDir, 'rimg_');
        if (!$tmp) {
            return array('ok' => false, 'msg' => t('无法创建临时文件'));
        }
        $fp = @fopen($tmp, 'wb');
        if (!$fp) {
            @unlink($tmp);
            return array('ok' => false, 'msg' => t('临时文件写入失败'));
        }
        $maxBytes = max(1, (float)opt('upload_max_size', 5)) * 1024 * 1024;
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_FILE => $fp,
            // 很多图床会 302 到 CDN 实际地址，不跟随会直接抓取失败
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => self::chromeUa(),
            // 不设置 CURLOPT_REFERER：按要求不带来路
            CURLOPT_HTTPHEADER => array(
                'Accept: image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
                'Accept-Language: zh-CN,zh;q=0.9,en;q=0.8',
                'Cache-Control: no-cache',
            ),
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_MAXFILESIZE => (int)$maxBytes,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => function ($resource, $downloadSize, $downloaded) use ($maxBytes) {
                if ($downloadSize > 0 && $downloadSize > $maxBytes) {
                    return 1;
                }
                if ($downloaded > $maxBytes) {
                    return 1;
                }
                return 0;
            },
        ));
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ctype = strtolower(trim((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE)));
        $effectiveUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $cerr = curl_error($ch);
        curl_close($ch);
        fclose($fp);
        // 跟随跳转后再校验一次最终地址，防止公网地址被重定向到内网
        if ($effectiveUrl !== '' && $effectiveUrl !== $url) {
            $final = parse_url($effectiveUrl);
            if (!$final || empty($final['host']) || !self::isPublicHost($final['host'])) {
                @unlink($tmp);
                return array('ok' => false, 'msg' => t('跳转后的地址不是公网，已拒绝抓取'));
            }
        }
        if (!$ok || $code < 200 || $code >= 300) {
            @unlink($tmp);
            $reason = $code > 0 ? 'HTTP ' . $code : ($cerr !== '' ? $cerr : t('无法连接'));
            return array('ok' => false, 'msg' => t('抓取失败（%s）', array($reason)));
        }
        $size = @filesize($tmp);
        if (!$size || $size < 16 || $size > $maxBytes) {
            @unlink($tmp);
            return array('ok' => false, 'msg' => t('图片为空或超过 %s MB', array((float)opt('upload_max_size', 5))));
        }
        $ctype = preg_replace('/;.*$/', '', $ctype);
        // 远程 SVG 可能带脚本，不进入附件库；只接受常见位图
        $mimeMap = array(
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        );
        $pathExt = strtolower(pathinfo((string)parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if (!isset($mimeMap[$ctype])) {
            if ($ctype !== '' || !in_array($pathExt, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)) {
                @unlink($tmp);
                return array('ok' => false, 'msg' => t('不是支持的图片格式（%s）', array($ctype !== '' ? $ctype : $pathExt)));
            }
            $ext = $pathExt === 'jpeg' ? 'jpg' : $pathExt;
        } else {
            $ext = $mimeMap[$ctype];
            $ctype = array_search($ext, $mimeMap) ?: $ctype;
        }
        $base = pathinfo((string)parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME);
        $base = $base !== '' ? $base : 'remote-image';
        $name = $base . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        $file = array(
            'name' => $name,
            'type' => $ctype,
            'tmp_name' => $tmp,
            'error' => UPLOAD_ERR_OK,
            'size' => $size,
        );
        $saved = Uploader::save($file, $postId, $userId);
        @unlink($tmp);
        if (empty($saved['ok'])) {
            return array('ok' => false, 'msg' => isset($saved['msg']) ? $saved['msg'] : t('保存到附件库失败'));
        }
        if (has_col('attachments', 'source_url')) {
            try {
                DB::run('UPDATE ' . DB::table('attachments') . ' SET source_url=? WHERE id=?', array(mb_substr($source, 0, 1000, 'UTF-8'), (int)$saved['id']));
            } catch (Exception $e) {
                // 去重索引写入失败不影响这张图正常使用
            }
        }
        return array('ok' => true, 'url' => $saved['url'], 'path' => $saved['path'], 'id' => (int)$saved['id'], 'msg' => t('已保存到本站'));
    }

    /**
     * 同一张源图已经被别的文章用过：复制文件并在附件库登记到当前文章。
     * 这样既不会重复访问远端，也不会把附件关联留在旧文章上。
     * @return array{ok:bool,url?:string,path?:string,id?:int,msg:string}
     */
    private static function copyExistingToPost($existing, $postId, $userId, $source)
    {
        $rel = (string)$existing['path'];
        $abs = ROOT . '/' . ltrim($rel, '/');
        if ($rel === '' || !is_file($abs)) {
            return array('ok' => false, 'msg' => t('旧附件文件不存在'));
        }
        $tmpDir = ROOT . '/storage/tmp';
        if (!is_dir($tmpDir) && !@mkdir($tmpDir, 0755, true)) {
            return array('ok' => false, 'msg' => t('临时目录不可写'));
        }
        $tmp = @tempnam($tmpDir, 'reuse_');
        if (!$tmp || !@copy($abs, $tmp)) {
            if ($tmp) {
                @unlink($tmp);
            }
            return array('ok' => false, 'msg' => t('复制附件失败'));
        }
        $name = basename($rel);
        $size = (int)@filesize($tmp);
        $mime = (string)(isset($existing['mime']) ? $existing['mime'] : '');
        $saved = Uploader::save(array(
            'name' => $name,
            'type' => $mime,
            'tmp_name' => $tmp,
            'error' => UPLOAD_ERR_OK,
            'size' => $size,
        ), $postId, $userId);
        @unlink($tmp);
        if (empty($saved['ok'])) {
            return array('ok' => false, 'msg' => isset($saved['msg']) ? $saved['msg'] : t('复制到附件库失败'));
        }
        if (has_col('attachments', 'source_url')) {
            try {
                DB::run('UPDATE ' . DB::table('attachments') . ' SET source_url=? WHERE id=?', array(mb_substr($source, 0, 1000, 'UTF-8'), (int)$saved['id']));
            } catch (Exception $e) {
                // 去重索引写入失败不影响图片使用
            }
        }
        // 复用旧图时把旧附件的原图备份也复制过来，保证本篇附件同样是「原图 + WebP」，
        // 而不是只有一个 WebP，后台看不到可回退的原图。
        if (!empty($existing['backup'])) {
            $oldBackupRel = ltrim((string)$existing['backup'], '/');
            $oldBackupAbs = ROOT . '/' . $oldBackupRel;
            if ($oldBackupRel !== '' && is_file($oldBackupAbs)) {
                $newBase = preg_replace('/\.[A-Za-z0-9]+$/', '', (string)$saved['path']);
                $oldExt = strtolower(pathinfo($oldBackupRel, PATHINFO_EXTENSION));
                $newBackupRel = $newBase . '.orig.' . ($oldExt !== '' ? $oldExt : 'png');
                $newBackupAbs = ROOT . '/' . ltrim($newBackupRel, '/');
                if (@copy($oldBackupAbs, $newBackupAbs)) {
                    try {
                        $row = DB::one('SELECT backup FROM ' . DB::table('attachments') . ' WHERE id=?', array((int)$saved['id']));
                        if (!empty($row['backup']) && $row['backup'] !== $newBackupRel) {
                            @unlink(ROOT . '/' . ltrim((string)$row['backup'], '/'));
                        }
                        DB::run('UPDATE ' . DB::table('attachments') . ' SET backup=?, backup_url=?, orig_size=? WHERE id=?', array(
                            $newBackupRel, upload_url($newBackupRel), (int)@filesize($newBackupAbs), (int)$saved['id']
                        ));
                    } catch (Exception $e) {
                        // 备份登记失败不影响图片使用
                    }
                }
            }
        }
        return array('ok' => true, 'url' => $saved['url'], 'path' => $saved['path'], 'id' => (int)$saved['id'], 'msg' => t('源图已下载过，已复制到本篇附件'));
    }

    /**
     * 本地化一篇文章的正文、封面、产品图集。
     * @return array{content:string,cover:string,gallery:string,localized:int,failed:array,skipped:int,changed:bool}
     */
    public static function localizePost($content, $cover, $gallery, $postId, $userId, $limit = self::MAX_IMAGES)
    {
        $localized = 0;
        $failed = array();
        $skipped = 0;
        $changed = false;
        $originalContent = (string)$content;
        $originalCover = (string)$cover;
        $originalGallery = (string)$gallery;
        $res = self::localizeHtml($content, $postId, $userId, $limit);
        $content = $res['html'];
        $localized += (int)$res['localized'];
        $failed = array_merge($failed, $res['failed']);
        $skipped += (int)$res['skipped'];
        if (self::isExternal($cover)) {
            $one = self::localizeOne($cover, $postId, $userId);
            if (!empty($one['ok'])) {
                $cover = $one['path'];
                $localized++;
            } else {
                $failed[] = array('url' => $cover, 'msg' => $one['msg']);
            }
        }
        $lines = preg_split('/\r\n|\r|\n/', (string)$gallery);
        $out = array();
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (self::isExternal($line)) {
                if ($localized >= $limit) {
                    $skipped++;
                    $out[] = $line;
                    continue;
                }
                $one = self::localizeOne($line, $postId, $userId);
                if (!empty($one['ok'])) {
                    $out[] = $one['path'];
                    $localized++;
                    continue;
                }
                $failed[] = array('url' => $line, 'msg' => $one['msg']);
            }
            $out[] = $line;
        }
        $newGallery = implode("\n", $out);
        return array(
            'content' => $content,
            'cover' => $cover,
            'gallery' => $newGallery,
            'localized' => $localized,
            'failed' => $failed,
            'skipped' => $skipped,
            'changed' => ($content !== $originalContent || $cover !== $originalCover || $newGallery !== $originalGallery),
        );
    }

    /** 源地址规范化：去掉 fragment；同一张源图重复引用时只下载一次 */
    private static function sourceKey($url)
    {
        $url = trim(html_entity_decode((string)$url, ENT_QUOTES, 'UTF-8'));
        $url = preg_replace('/#.*$/', '', $url);
        return mb_substr($url, 0, 1000, 'UTF-8');
    }

    private static function existingBySource($source)
    {
        if ($source === '' || !has_col('attachments', 'source_url')) {
            return null;
        }
        try {
            // 优先复用仍保留真正原图（.orig.png/.jpg）的那一条；早期复用记录可能只有 .orig.webp，
            // 不能再拿它当原图传播，否则每复用一次就离原始画质更远。
            $sql = "SELECT * FROM " . DB::table('attachments') . " WHERE source_url=? ORDER BY (CASE WHEN backup<>'' AND backup NOT LIKE '%.webp' THEN 0 ELSE 1 END), id ASC LIMIT 1";
            $row = DB::one($sql, array($source));
        } catch (Exception $e) {
            return null;
        }
        if (!$row) {
            return null;
        }
        $path = (string)$row['path'];
        $local = $path !== '' ? ROOT . '/' . ltrim($path, '/') : '';
        if (($local !== '' && is_file($local)) || !empty($row['url'])) {
            return $row;
        }
        return null;
    }

    private static function normalizeHost($host)
    {
        $host = strtolower(trim((string)$host));
        if (strpos($host, 'www.') === 0) {
            $host = substr($host, 4);
        }
        return $host;
    }

    /** 只允许公网主机；解析出的每个 IP 都必须是公网，防止 SSRF 与 DNS 混拨 */
    private static function isPublicHost($host)
    {
        $host = trim((string)$host, '[]');
        if ($host === '' || strtolower($host) === 'localhost' || substr(strtolower($host), -6) === '.local') {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPublicIp($host);
        }
        $ips = @gethostbynamel($host);
        if (!$ips) {
            $ips = array();
            $aaaa = @dns_get_record($host, DNS_AAAA);
            if (is_array($aaaa)) {
                foreach ($aaaa as $row) {
                    if (!empty($row['ipv6'])) {
                        $ips[] = $row['ipv6'];
                    }
                }
            }
        }
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return false;
            }
        }
        return true;
    }

    private static function isPublicIp($ip)
    {
        $ip = trim((string)$ip, '[]');
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
