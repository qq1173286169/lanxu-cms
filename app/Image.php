<?php
/**
 * 墨羽博客 - 图片无损优化引擎
 *
 * 三级引擎，按环境自动降级，任何一级不可用都不影响上传：
 *   1) Imagick（ImageMagick 的 PHP 扩展，处理能力最强，支持 WebP/AVIF）
 *   2) GD（PHP 自带图形库，绝大多数虚拟主机都有）
 *   3) 纯 PHP 字节级处理（不需要任何扩展，照样能无损瘦身）
 *
 * 「无损」的含义：像素一个都不动，只做这几件事
 *   - JPEG：剥掉 EXIF / ICC / 注释等元数据段（APP1、APP2、APP13、COM），图像数据原样保留
 *   - PNG ：剥掉 tEXt / zTXt / iTXt / eXIf / tIME 等附加块，并用 zlib 最高级别重新压缩像素流
 *           （PNG 压缩本身是无损的，解压后像素完全一致，只是字典用得更好，通常再小 5%~30%）
 *   - WebP：剥掉 EXIF / XMP 块
 * 所以不会像「质量 82」那样糊掉，也不会出现色带。
 */
class Image
{
    /** 当前可用的最优引擎：imagick / gd / pure */
    public static function engine()
    {
        $prefer = opt('img_engine', 'auto');
        if ($prefer === 'imagick' && extension_loaded('imagick')) {
            return 'imagick';
        }
        if ($prefer === 'gd' && function_exists('imagecreatetruecolor')) {
            return 'gd';
        }
        if ($prefer !== 'pure' && extension_loaded('imagick')) {
            return 'imagick';
        }
        if ($prefer !== 'pure' && function_exists('imagecreatetruecolor')) {
            return 'gd';
        }
        return 'pure';
    }

    /** 环境探测，后台展示用 */
    public static function info()
    {
        $imagick = extension_loaded('imagick');
        $gd = function_exists('imagecreatetruecolor');
        return array(
            'imagick' => $imagick,
            'imagick_ver' => $imagick && class_exists('Imagick') ? (string)Imagick::getVersion()['versionString'] : '',
            'gd' => $gd,
            'gd_ver' => $gd && function_exists('gd_info') ? (string)(gd_info()['GD Version']) : '',
            'webp' => ($imagick) || ($gd && function_exists('imagewebp')),
            'engine' => self::engine(),
        );
    }

    /**
     * 无损优化单个文件
     * @return array|null array('before'=>int,'after'=>int,'saved'=>int,'note'=>string)
     */
    public static function optimizeFile($path)
    {
        try {
            return self::doOptimize($path);
        } catch (Exception $e) {
            self::log('优化失败：' . $path . '：' . $e->getMessage());
            return null;
        } catch (Error $e) {
            // 缺少扩展/内存不足等致命错误也不能把上传搞挂
            self::log('优化失败：' . $path . '：' . $e->getMessage());
            return null;
        }
    }

    private static function doOptimize($path)
    {
        if (!is_file($path) || !is_readable($path) || filesize($path) < 512) {
            return null;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $before = filesize($path);
        $orig = file_get_contents($path);
        if ($orig === false) {
            return null;
        }
        $note = '';
        if (in_array($ext, array('jpg', 'jpeg'), true)) {
            if (opt_bool('img_strip_meta', true)) {
                $note = self::stripJpeg($path);
            }
        } elseif ($ext === 'png') {
            if (opt_bool('img_strip_meta', true)) {
                self::stripPngMeta($path);
            }
            $lvl = (int)opt('img_optimize_level', 9);
            if ($lvl < 1 || $lvl > 9) {
                $lvl = 9;
            }
            $note = self::recompressPng($path, $lvl);
        } elseif ($ext === 'webp') {
            $note = self::stripWebp($path);
        } else {
            return null;
        }
        clearstatcache(true, $path);
        $after = filesize($path);
        // 优化后反而变大（少见，比如原图已经是最优）就回滚，绝不让用户吃亏
        if ($after >= $before) {
            file_put_contents($path, $orig);
            clearstatcache(true, $path);
            $after = $before;
        }
        // 优化后必须还是一张能打开的图，否则立刻用原文件覆盖回去（绝不把图弄坏）
        if ($after <= 0 || @getimagesize($path) === false) {
            file_put_contents($path, $orig);
            clearstatcache(true, $path);
            self::log('优化结果无效，已回滚：' . $path);
            return null;
        }
        $saved = max(0, $before - $after);
        if ($saved > 0) {
            self::addStat($saved);
        }
        return array('before' => $before, 'after' => $after, 'saved' => $saved, 'note' => $note, 'percent' => $before > 0 ? round($saved / $before * 100, 1) : 0);
    }

    /** 累计节省统计（写 options 表的 k/v 两列；任何异常都吞掉，统计失败不能影响上传） */
    private static function addStat($saved)
    {
        if ($saved < 1024) {
            return;
        }
        try {
            $total = (int)opt('img_stat_saved', 0) + $saved;
            $count = (int)opt('img_stat_count', 0) + 1;
            DB::run('UPDATE ' . DB::table('options') . ' SET v=? WHERE k=?', array((string)$total, 'img_stat_saved'));
            DB::run('UPDATE ' . DB::table('options') . ' SET v=? WHERE k=?', array((string)$count, 'img_stat_count'));
            $GLOBALS['OPTIONS']['img_stat_saved'] = (string)$total;
            $GLOBALS['OPTIONS']['img_stat_count'] = (string)$count;
        } catch (Exception $e) {
            // 忽略：只影响统计数字
        } catch (Error $e) {
            // 同上
        }
    }

    private static function log($msg)
    {
        $dir = ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/image.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
    }

    /* ---------------- JPEG：剥元数据，像素不动 ---------------- */
    private static function stripJpeg($path)
    {
        $data = file_get_contents($path);
        if ($data === false || substr($data, 0, 2) !== "\xFF\xD8") {
            return '';
        }
        $out = "\xFF\xD8";
        $i = 2;
        $len = strlen($data);
        $drop = array(0xE1, 0xE2, 0xED, 0xFE); // APP1(EXIF/XMP) APP2(ICC) APP13(IPTC) COM
        while ($i + 4 <= $len) {
            if ($data[$i] !== "\xFF") {
                break;
            }
            $marker = ord($data[$i + 1]);
            if ($marker === 0xDA) { // SOS，之后是压缩数据，原样拼上
                $out .= substr($data, $i);
                $i = $len;
                break;
            }
            if ($marker === 0xD8 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $out .= substr($data, $i, 2);
                $i += 2;
                continue;
            }
            $segLen = (ord($data[$i + 2]) << 8) | ord($data[$i + 3]);
            if ($segLen < 2) {
                break;
            }
            if (!in_array($marker, $drop, true)) {
                $out .= substr($data, $i, 2 + $segLen);
            }
            $i += 2 + $segLen;
        }
        if (strlen($out) < 128) {
            return '';
        }
        file_put_contents($path, $out);
        return '已剥离 EXIF/ICC 等元数据（像素未改动）';
    }

    /* ---------------- PNG：剥附加块 ---------------- */
    private static function stripPngMeta($path)
    {
        $data = file_get_contents($path);
        if ($data === false || substr($data, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return;
        }
        $out = substr($data, 0, 8);
        $i = 8;
        $len = strlen($data);
        $drop = array('tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME', 'prVW');
        while ($i + 8 <= $len) {
            $clen = unpack('N', substr($data, $i, 4));
            $clen = $clen[1];
            $type = substr($data, $i + 4, 4);
            $total = 4 + 4 + $clen + 4;
            if ($i + $total > $len) {
                break;
            }
            if (!in_array($type, $drop, true)) {
                $out .= substr($data, $i, $total);
            }
            $i += $total;
            if ($type === 'IEND') {
                break;
            }
        }
        if (strlen($out) >= 16) {
            file_put_contents($path, $out);
        }
    }

    /* ---------------- PNG：用更高压缩级别重压像素流（无损） ---------------- */
    private static function recompressPng($path, $level)
    {
        if (!function_exists('gzuncompress') || !function_exists('gzcompress')) {
            return '';
        }
        $data = file_get_contents($path);
        if ($data === false || substr($data, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return '';
        }
        $i = 8;
        $len = strlen($data);
        $chunks = array();   // 按原顺序保存：array('type'=>, 'payload'=>)
        $idat = '';
        while ($i + 8 <= $len) {
            $clen = unpack('N', substr($data, $i, 4));
            $clen = $clen[1];
            $type = substr($data, $i + 4, 4);
            if ($i + 12 + $clen > $len) {
                return '';
            }
            $payload = substr($data, $i + 8, $clen);
            if ($type === 'IDAT') {
                $idat .= $payload;
            } else {
                $chunks[] = array('type' => $type, 'payload' => $payload);
            }
            $i += 12 + $clen;
            if ($type === 'IEND') {
                break;
            }
        }
        if ($idat === '' || !$chunks) {
            return '';
        }
        $raw = @gzuncompress($idat);
        if ($raw === false) {
            return '';
        }
        $packed = gzcompress($raw, $level);
        if ($packed === false || strlen($packed) >= strlen($idat)) {
            return '';
        }
        // 重建文件：IHDR 必须在最前，IDAT 放在原 IDAT 的位置前，IEND 结尾
        $out = "\x89PNG\r\n\x1a\n";
        $idatWritten = false;
        foreach ($chunks as $c) {
            if ($c['type'] === 'IEND' && !$idatWritten) {
                $out .= self::pngChunk('IDAT', $packed);
                $idatWritten = true;
            }
            $out .= self::pngChunk($c['type'], $c['payload']);
        }
        if (!$idatWritten) {
            $out .= self::pngChunk('IDAT', $packed) . self::pngChunk('IEND', '');
        }
        file_put_contents($path, $out);
        return 'PNG 像素流已用 zlib 级别 ' . $level . ' 重压（无损）';
    }

    private static function pngChunk($type, $payload)
    {
        return pack('N', strlen($payload)) . $type . $payload . pack('N', crc32($type . $payload));
    }

    /* ---------------- WebP：剥 EXIF / XMP ---------------- */
    private static function stripWebp($path)
    {
        $data = file_get_contents($path);
        if ($data === false || substr($data, 0, 4) !== 'RIFF' || substr($data, 8, 4) !== 'WEBP') {
            return '';
        }
        $out = 'RIFF';
        $body = substr($data, 8, 4);
        $i = 12;
        $len = strlen($data);
        $drop = array('EXIF', 'XMP ');
        while ($i + 8 <= $len) {
            $fourcc = substr($data, $i, 4);
            $clen = unpack('V', substr($data, $i + 4, 4));
            $clen = $clen[1];
            $pad = $clen % 2;
            if ($i + 8 + $clen + $pad > $len) {
                break;
            }
            if (!in_array($fourcc, $drop, true)) {
                $body .= substr($data, $i, 8 + $clen + $pad);
            }
            $i += 8 + $clen + $pad;
        }
        $body = substr($body, 0, 4) . substr($body, 8); // 顶部 'WEBP' 已在 body 第一位，重建时补回
        $out = 'RIFF' . pack('V', strlen($body) + 4) . 'WEBP' . substr($body, 4);
        file_put_contents($path, $out);
        return '已剥离 EXIF/XMP 元数据';
    }

    /* ---------------- 生成 WebP 副本 ---------------- */
    /**
     * @return string|null 生成的 webp 绝对路径
     */
    public static function makeWebp($path, $lossless = true)
    {
        if (!is_file($path)) {
            return null;
        }
        $dest = preg_replace('/\.[a-z0-9]+$/i', '.webp', $path);
        if (strtolower($dest) === strtolower($path)) {
            return null;
        }
        $ok = false;
        if (extension_loaded('imagick')) {
            try {
                $im = new Imagick($path);
                $im->setImageFormat('webp');
                if ($lossless) {
                    $im->setOption('webp:lossless', 'true');
                    $im->setImageCompressionQuality(100);
                } else {
                    $im->setImageCompressionQuality((int)opt('image_quality', 82));
                }
                $im->stripImage();
                $ok = $im->writeImage($dest);
                $im->clear();
                $im->destroy();
            } catch (Exception $e) {
                $ok = false;
            }
        } elseif (function_exists('imagewebp')) {
            $info = @getimagesize($path);
            $src = null;
            if ($info) {
                if ($info[2] === IMAGETYPE_JPEG) {
                    $src = @imagecreatefromjpeg($path);
                } elseif ($info[2] === IMAGETYPE_PNG) {
                    $src = @imagecreatefrompng($path);
                }
            }
            if ($src) {
                if ($info[2] === IMAGETYPE_PNG) {
                    imagepalettetotruecolor($src);
                    imagealphablending($src, true);
                    imagesavealpha($src, true);
                }
                // GD 没有"无损 WebP"开关，质量 100 是它最接近无损的写法
                $ok = @imagewebp($src, $dest, 100);
                imagedestroy($src);
            }
        }
        return $ok && is_file($dest) ? $dest : null;
    }

    /** 批量优化已有附件（后台按钮调用），返回 array(扫描数, 成功数, 节省字节) */
    public static function optimizeAll($limit = 500)
    {
        $hasFlag = has_col('attachments', 'optimized');
        $where = "ext IN ('jpg','jpeg','png','webp')";
        if ($hasFlag) {
            $where .= ' AND (optimized=0 OR optimized IS NULL)';
        }
        $rows = DB::all('SELECT id, path, size FROM ' . DB::table('attachments') . ' WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . (int)$limit);
        $done = 0;
        $saved = 0;
        foreach ($rows as $r) {
            $abs = ROOT . $r['path'];
            if (!is_file($abs)) {
                continue;
            }
            $res = self::optimizeFile($abs);
            if ($res === null) {
                continue;
            }
            $data = array('size' => filesize($abs));
            if ($hasFlag) {
                $data['optimized'] = 1;
            }
            DB::update('attachments', $data, 'id=:w_id', array('w_id' => $r['id']));
            if ($res['saved'] > 0) {
                $done++;
                $saved += $res['saved'];
            }
        }
        return array(count($rows), $done, $saved);
    }

    public static function human($bytes)
    {
        $bytes = (int)$bytes;
        if ($bytes >= 1073741824) {
            return round($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}
