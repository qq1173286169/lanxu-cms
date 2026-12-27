<?php
/**
 * 岚序 - 附件上传（MIME + 扩展名双重校验、图片压缩 / WebP）
 */
class Uploader
{
    public static function allowedExts()
    {
        $raw = opt('upload_exts', 'jpg,jpeg,png,gif,webp,svg,pdf,zip,rar,7z,mp4,webm,ogv,mov,m4v,mp3,m4a,wav,ogg,doc,docx,xls,xlsx,ppt,pptx,txt,md');
        $list = array_filter(array_map('trim', explode(',', strtolower($raw))));
        // 危险后缀即使后台误填也永远不放行
        $list = array_values(array_diff($list, self::blockedExts()));
        return $list ? $list : array('jpg', 'png', 'gif', 'webp');
    }

    /** 永久黑名单：可执行程序、安装包、脚本一律不允许上传 */
    public static function blockedExts()
    {
        return array(
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'inc',
            'htaccess', 'htpasswd', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'zsh', 'bat', 'cmd', 'ps1', 'vbs', 'vbe',
            'exe', 'com', 'scr', 'pif', 'msi', 'msp', 'dll', 'sys', 'drv', 'cpl', 'ocx',
            'apk', 'aab', 'ipa', 'dex', 'jar', 'class', 'so', 'dylib',
            'asp', 'aspx', 'ashx', 'asmx', 'jsp', 'jspx', 'war', 'do', 'action',
            'deb', 'rpm', 'dmg', 'pkg', 'iso', 'img', 'vhd', 'vhdx',
            'lnk', 'url', 'reg', 'inf', 'hta',
        );
    }

    /** 判断是否危险后缀（含 a.php.jpg 这类双后缀） */
    public static function isBlockedExt($ext)
    {
        $ext = strtolower(trim($ext));
        return $ext === '' || in_array($ext, self::blockedExts(), true);
    }

    /**
     * 保存分片合并后的临时文件。
     * 复用 save() 的扩展名、MIME、图片压缩、WebP、对象存储与附件入库逻辑；
     * 临时文件不是 PHP 的 upload 文件，save() 会走 rename 分支移动到 uploads。
     */
    public static function saveChunked($path, $name, $size, $postId = 0, $userId = 0)
    {
        if (!is_file($path)) {
            return array('ok' => false, 'msg' => t('分片合并文件不存在，请重新上传'));
        }
        clearstatcache(true, $path);
        $realSize = (int)@filesize($path);
        if ($size > 0 && $realSize !== (int)$size) {
            return array('ok' => false, 'msg' => t('分片合并后的文件大小不一致（%d / %d 字节），请重新上传', array($realSize, (int)$size)));
        }
        return self::save(array(
            'name' => $name,
            'type' => '',
            'tmp_name' => $path,
            'error' => UPLOAD_ERR_OK,
            'size' => $realSize,
        ), $postId, $userId, -1);
    }

    /**
     * 保存一个上传文件。
     * $maxMb 传 -1 表示跳过“普通上传”的大小限制，由分片上传层单独校验总大小。
     */
    public static function save($file, $postId = 0, $userId = 0, $maxMb = null)
    {
        if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
            return array('ok' => false, 'msg' => t('上传失败，错误码：%d', array(isset($file['error']) ? $file['error'] : -1)));
        }
        $maxMb = $maxMb === null ? (float)opt('upload_max_size', 5) : (float)$maxMb;
        if ($maxMb > 0 && $file['size'] > $maxMb * 1024 * 1024) {
            return array('ok' => false, 'msg' => t('文件超过大小限制（%s MB）', array($maxMb)));
        }
        $name = isset($file['name']) ? $file['name'] : 'file';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (self::isBlockedExt($ext)) {
            return array('ok' => false, 'msg' => t('出于安全考虑，%s 这类可执行文件 / 安装包不允许上传', array($ext === '' ? t('无后缀文件') : '.' . $ext)));
        }
        if (preg_match('/\.(php\d?|phtml|phar|apk|exe|dll|jar|sh)$/i', $name)) {
            return array('ok' => false, 'msg' => t('文件名里包含危险后缀，已被拦截'));
        }
        if (!in_array($ext, self::allowedExts(), true)) {
            return array('ok' => false, 'msg' => t('不允许的文件类型：%s', array($ext)));
        }
        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : (isset($file['type']) ? $file['type'] : '');
        if ($finfo) {
            finfo_close($finfo);
        }
        $deny = array(
            'text/x-php', 'application/x-php', 'application/x-httpd-php', 'text/html', 'application/x-sh',
            'application/vnd.android.package-archive', 'application/x-msdownload', 'application/x-dosexec',
            'application/java-archive', 'application/x-sharedlib', 'application/x-executable',
            'application/x-msi', 'application/x-apple-diskimage', 'application/x-rpm', 'application/vnd.debian.binary-package',
        );
        if (in_array($mime, $deny, true)) {
            return array('ok' => false, 'msg' => t('文件内容类型不被允许'));
        }
        $dir = '/uploads/' . date('Y/m');
        $absDir = ROOT . $dir;
        if (!is_dir($absDir) && !@mkdir($absDir, 0755, true)) {
            return array('ok' => false, 'msg' => t('无法创建上传目录，请检查 uploads 目录权限'));
        }
        $base = slugify(pathinfo($name, PATHINFO_FILENAME), 'file');
        $base = mb_substr($base, 0, 60, 'UTF-8');
        $filename = $base . '-' . substr(md5(uniqid('', true)), 0, 8) . '.' . $ext;
        $target = $absDir . '/' . $filename;
        if (!@move_uploaded_file($file['tmp_name'], $target)) {
            if (!@rename($file['tmp_name'], $target)) {
                return array('ok' => false, 'msg' => t('文件写入失败，请检查目录权限'));
            }
        }
        @chmod($target, 0644);
        $width = 0;
        $height = 0;
        $origSize = (int)@filesize($target);
        $originalMime = $mime;
        $backupRel = '';
        $backupUrl = '';
        $isImage = in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true);
        // 只要可能转 WebP，就必须留一份原图：新浏览器用 WebP，旧浏览器 / 不支持 WebP 的客户端回退原图
        $willWebp = $isImage && $ext !== 'gif' && $ext !== 'webp' && opt_bool('image_webp');
        $keepOriginal = opt_bool('img_keep_original', true) || $willWebp;
        if ($isImage) {
            // 保留原图副本：压缩后可能缩小或转 WebP，后台要能对比原图，也方便回滚与旧浏览器回退
            if ($keepOriginal && in_array($ext, array('jpg', 'jpeg', 'png', 'webp'), true) && $origSize > 0) {
                $backupAbs = $absDir . '/' . pathinfo($filename, PATHINFO_FILENAME) . '.orig.' . $ext;
                if (@copy($target, $backupAbs)) {
                    $backupRel = $dir . '/' . pathinfo($backupAbs, PATHINFO_BASENAME);
                    $backupUrl = upload_url($backupRel);
                }
            }
            $info = @getimagesize($target);
            if (!$info) {
                @unlink($target);
                return array('ok' => false, 'msg' => t('不是有效的图片文件'));
            }
            $width = (int)$info[0];
            $height = (int)$info[1];
            $maxW = (int)opt('image_max_width', 1600);
            $quality = (int)opt('image_quality', 82);
            $optimized = 0;
            if ($ext !== 'gif') {
                // 只有超过最大宽度才缩放；没超就原样保存，不做任何有损重编码
                if ($maxW > 0 && $width > $maxW) {
                    $target = self::resize($target, $ext, $maxW, $quality);
                    $info2 = @getimagesize($target);
                    if ($info2) {
                        $width = (int)$info2[0];
                        $height = (int)$info2[1];
                    }
                }
                if ($willWebp) {
                    $webp = self::toWebp($target, $quality);
                    if ($webp) {
                        @unlink($target);
                        $target = $webp;
                        $ext = 'webp';
                        $mime = 'image/webp';
                        $filename = pathinfo($target, PATHINFO_BASENAME);
                    }
                }
                // 无损压缩：后台开关控制；处理过就记标记，同一张图绝不压第二次
                if (opt_bool('img_optimize', true)) {
                    $res = Image::optimizeFile($target);
                    if ($res !== null && (int)$res['saved'] > 0) {
                        $optimized = 1;
                    }
                }
                // 压完发现文件异常（不存在 / 0 字节 / 打不开）→ 用备份原图恢复，宁可不压也不能弄丢图
                clearstatcache(true, $target);
                if (!is_file($target) || filesize($target) < 16 || @getimagesize($target) === false) {
                    if ($backupRel !== '' && is_file(ROOT . $backupRel)) {
                        @copy(ROOT . $backupRel, $target);
                        $optimized = 0;
                    }
                }
            }
        }
        $rel = $dir . '/' . $filename;
        clearstatcache(true, $target);
        $finalSize = is_file($target) ? (int)filesize($target) : 0;
        // 原图也同步到对象存储，保证后台无论看本地还是远端都能打开“原图”
        if ($backupRel !== '' && Storage::enabled()) {
            $backupAbs = ROOT . $backupRel;
            if (is_file($backupAbs)) {
                $bUp = Storage::put($backupAbs, ltrim($backupRel, '/'), $originalMime !== '' ? $originalMime : 'application/octet-stream');
                if ($bUp[0]) {
                    $backupUrl = $bUp[1];
                } else {
                    $backupUrl = site_url($backupRel);
                    audit('原图远端备份失败', $backupRel . '：' . $bUp[1], 'attachment');
                }
            }
        }
        // 对象存储：上传到远端后按设置决定是否删除本地副本
        $publicUrl = site_url($rel);
        $remoteUsed = 0;
        if (Storage::enabled()) {
            $up = Storage::put($target, ltrim($rel, '/'), $mime);
            if ($up[0]) {
                $publicUrl = $up[1];
                $remoteUsed = 1;
                if (!opt_bool('storage_keep_local', false)) {
                    @unlink($target);
                }
            } else {
                // 远端失败不阻断发布：保留本地文件，前台照常访问
                audit('对象存储上传失败', $rel . '：' . $up[1], 'attachment');
            }
        }
        $data = array(
            'post_id' => (int)$postId, 'user_id' => (int)$userId, 'path' => $rel, 'url' => $publicUrl,
            'name' => mb_substr($name, 0, 200), 'mime' => $mime, 'ext' => $ext,
            'size' => $finalSize, 'width' => $width, 'height' => $height,
            'created_at' => date('Y-m-d H:i:s'),
        );
        if (has_col('attachments', 'optimized')) {
            $data['optimized'] = isset($optimized) ? (int)$optimized : 0;
        }
        // 原始大小与备份路径（用于后台"压缩对比"）
        if (has_col('attachments', 'orig_size')) {
            $data['orig_size'] = (int)$origSize;
        }
        if (has_col('attachments', 'backup')) {
            $data['backup'] = $backupRel;
        }
        if (has_col('attachments', 'backup_url')) {
            $data['backup_url'] = $backupUrl;
        }
        if (has_col('attachments', 'driver')) {
            $data['driver'] = $remoteUsed ? Storage::driver() : 'local';
        }
        $id = DB::insert('attachments', $data);
        $sizeKb = round($finalSize / 1024, 1);
        audit('上传附件', '文件：' . $name . '（' . $sizeKb . ' KB，' . ($remoteUsed ? Storage::label() : t('本地服务器')) . '）', 'attachment#' . $id);
        return array('ok' => true, 'id' => $id, 'path' => $rel, 'url' => $publicUrl, 'orig_url' => $backupUrl, 'msg' => t('上传成功'));
    }

    /** 仅等比缩小到指定宽度（不做无损处理，无损走 Image::optimizeFile） */
    private static function resize($path, $ext, $maxW, $quality)
    {
        if (!function_exists('imagecreatetruecolor')) {
            return $path;
        }
        $info = @getimagesize($path);
        if (!$info) {
            return $path;
        }
        $w = $info[0];
        $h = $info[1];
        switch ($ext) {
            case 'jpg':
            case 'jpeg':
                $src = @imagecreatefromjpeg($path);
                break;
            case 'png':
                $src = @imagecreatefrompng($path);
                break;
            case 'webp':
                $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null;
                break;
            default:
                $src = null;
        }
        if (!$src) {
            return $path;
        }
        if ($maxW <= 0 || $w <= $maxW) {
            imagedestroy($src);
            return $path;
        }
        {
            $nh = (int)round($h * $maxW / $w);
            $dst = imagecreatetruecolor($maxW, $nh);
            if ($ext === 'png') {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
            }
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $maxW, $nh, $w, $h);
            imagedestroy($src);
            $src = $dst;
        }
        if ($ext === 'png') {
            @imagepng($src, $path, 8);
        } elseif ($ext === 'webp' && function_exists('imagewebp')) {
            @imagewebp($src, $path, $quality);
        } else {
            @imagejpeg($src, $path, $quality);
        }
        imagedestroy($src);
        return $path;
    }

    private static function toWebp($path, $quality)
    {
        $info = @getimagesize($path);
        if (!$info) {
            return null;
        }
        $quality = max(1, min(100, (int)$quality));
        $new = preg_replace('/\.[a-z0-9]+$/i', '.webp', $path);
        // 优先用 GD；部分主机的 GD 没编译 WebP，或缺少 JPEG 支持，此时退回 ImageMagick
        if (function_exists('imagewebp')) {
            $src = null;
            switch ($info[2]) {
                case IMAGETYPE_JPEG:
                    $src = function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : null;
                    break;
                case IMAGETYPE_PNG:
                    $src = @imagecreatefrompng($path);
                    break;
            }
            if ($src) {
                $ok = @imagewebp($src, $new, $quality);
                imagedestroy($src);
                if ($ok && is_file($new) && filesize($new) > 0) {
                    return $new;
                }
                @unlink($new);
            }
        }
        if (function_exists('exec')) {
            $out = array();
            $code = 0;
            @exec('convert ' . escapeshellarg($path) . ' -quality ' . $quality . ' ' . escapeshellarg($new) . ' 2>&1', $out, $code);
            if ($code === 0 && is_file($new) && filesize($new) > 0) {
                return $new;
            }
            @unlink($new);
        }
        return null;
    }

    /** 附件是否是可预览图片 */
    public static function isImageRow($a)
    {
        $ext = isset($a['ext']) ? strtolower((string)$a['ext']) : '';
        return in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'), true);
    }

    /** 原图可访问 URL：优先数据库里的远端地址，其次本地备份 */
    public static function originalUrl($a)
    {
        if (!is_array($a)) {
            return '';
        }
        if (!empty($a['backup_url'])) {
            return (string)$a['backup_url'];
        }
        if (!empty($a['backup']) && is_file(ROOT . $a['backup'])) {
            return upload_url($a['backup']);
        }
        return '';
    }

    /** 附件是否有“原图 + 当前图”两套文件 */
    public static function hasOriginal($a)
    {
        return self::originalUrl($a) !== '';
    }

    /**
     * 附件是否仍被设置项、文章、广告或用户头像引用。
     * 用于「清理未关联附件」时保护 LOGO、分享图、验证码背景、PWA 图标等 post_id=0 的在用文件。
     */
    public static function isUsed($row)
    {
        if (!$row || empty($row['path'])) {
            return false;
        }
        $needles = array();
        foreach (array('path', 'backup') as $k) {
            $v = isset($row[$k]) ? ltrim((string)$row[$k], '/') : '';
            if ($v !== '') {
                $needles[] = $v;
            }
        }
        $needles = array_values(array_unique($needles));
        if (!$needles) {
            return false;
        }
        foreach ($needles as $needle) {
            $like = '%' . $needle . '%';
            try {
                if ((int)DB::val('SELECT COUNT(*) FROM ' . DB::table('options') . ' WHERE v LIKE ?', array($like)) > 0) {
                    return true;
                }
                if (has_table('posts') && (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('posts') . ' WHERE cover LIKE ? OR content LIKE ?', array($like, $like)) > 0) {
                    return true;
                }
                if (has_table('ads') && (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('ads') . ' WHERE image LIKE ?', array($like)) > 0) {
                    return true;
                }
                if (has_table('users') && (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('users') . ' WHERE avatar LIKE ?', array($like)) > 0) {
                    return true;
                }
                if (has_table('comments') && (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('comments') . ' WHERE content LIKE ?', array($like)) > 0) {
                    return true;
                }
                if (has_table('chat_messages') && (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('chat_messages') . ' WHERE content LIKE ?', array($like)) > 0) {
                    return true;
                }
            } catch (Exception $e) {
                return true; // 查不到时宁可保留，避免误删正在使用的文件
            }
        }
        return false;
    }

    public static function delete($id, $removeFile = true)
    {
        $row = DB::one('SELECT * FROM ' . DB::table('attachments') . ' WHERE id=?', array($id));
        if (!$row) {
            return false;
        }
        if ($removeFile) {
            $abs = ROOT . $row['path'];
            if (is_file($abs)) {
                @unlink($abs);
            }
            // 原图备份也一起删，不占额外空间
            if (!empty($row['backup']) && is_file(ROOT . $row['backup'])) {
                @unlink(ROOT . $row['backup']);
            }
            // 本地已删的远端副本也要清理，避免对象存储里越堆越多
            if (Storage::enabled()) {
                Storage::delete(ltrim($row['path'], '/'));
                // 原图副本在远端也有一份时同步删除，避免只删 WebP 留下孤儿原图
                if (!empty($row['backup'])) {
                    Storage::delete(ltrim($row['backup'], '/'));
                }
            }
        }
        DB::delete('attachments', 'id=?', array($id));
        audit('删除附件', '文件：' . $row['name'] . '（' . $row['path'] . '）', 'attachment#' . $id);
        return true;
    }

    /**
     * 删除文章时按设置决定是否保留附件
     */
    public static function handlePostDelete($postId)
    {
        $keep = opt_bool('keep_attachment_on_post_delete');
        $rows = DB::all('SELECT * FROM ' . DB::table('attachments') . ' WHERE post_id=?', array($postId));
        if ($keep) {
            DB::update('attachments', array('post_id' => 0), 'post_id=:w_pid', array('w_pid' => $postId));
            audit('保留附件', '文章 #' . $postId . ' 删除，按设置保留 ' . count($rows) . ' 个附件（转为未关联）', 'post#' . $postId);
            return;
        }
        foreach ($rows as $r) {
            $abs = ROOT . $r['path'];
            if (is_file($abs)) {
                @unlink($abs);
            }
            if (!empty($r['backup']) && is_file(ROOT . $r['backup'])) {
                @unlink(ROOT . $r['backup']);
            }
            if (Storage::enabled()) {
                Storage::delete(ltrim($r['path'], '/'));
                if (!empty($r['backup'])) {
                    Storage::delete(ltrim($r['backup'], '/'));
                }
            }
        }
        DB::delete('attachments', 'post_id=?', array($postId));
        audit('清理附件', '文章 #' . $postId . ' 删除，同时删除 ' . count($rows) . ' 个附件', 'post#' . $postId);
    }

    /**
     * 头像专用上传：只收 jpg/png/webp/gif，校验真实图片，居中裁成 320×320 的 jpg。
     * 不走通用附件库，避免产生附件记录，也避免 SVG 之类带脚本的文件变成头像。
     */
    public static function saveAvatar($file, $userId = 0)
    {
        if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
            return array('ok' => false, 'msg' => t('上传失败，请重试（错误码 %d）', array(isset($file['error']) ? (int)$file['error'] : -1)));
        }
        if ((int)$file['size'] <= 0 || (int)$file['size'] > 2 * 1024 * 1024) {
            return array('ok' => false, 'msg' => t('头像不能超过 2 MB'));
        }
        $name = isset($file['name']) ? (string)$file['name'] : 'avatar';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, array('jpg', 'jpeg', 'png', 'webp', 'gif'), true)) {
            return array('ok' => false, 'msg' => t('头像只支持 jpg / png / webp / gif'));
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return array('ok' => false, 'msg' => t('这不是有效的图片文件'));
        }
        if ($info[0] > 8000 || $info[1] > 8000) {
            return array('ok' => false, 'msg' => t('图片尺寸过大，请先压缩后再上传'));
        }
        $dir = '/uploads/avatar/' . date('Y');
        $absDir = ROOT . $dir;
        if (!is_dir($absDir) && !@mkdir($absDir, 0755, true)) {
            return array('ok' => false, 'msg' => t('无法创建头像目录，请检查 uploads 权限'));
        }
        $filename = 'u' . (int)$userId . '-' . bin2hex(random_bytes(6)) . '.jpg';
        $target = $absDir . '/' . $filename;

        $ok = false;
        if (function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor') && function_exists('imagejpeg')) {
            $src = @imagecreatefromstring(file_get_contents($file['tmp_name']));
            if ($src) {
                $w = imagesx($src);
                $h = imagesy($src);
                $side = min($w, $h);
                $sx = (int)(($w - $side) / 2);
                $sy = (int)(($h - $side) / 2);
                $dst = imagecreatetruecolor(320, 320);
                // 透明 PNG 铺白底，避免头像边缘发黑
                $white = imagecolorallocate($dst, 255, 255, 255);
                imagefill($dst, 0, 0, $white);
                imagecopyresampled($dst, $src, 0, 0, $sx, $sy, 320, 320, $side, $side);
                $ok = imagejpeg($dst, $target, 88);
                imagedestroy($dst);
                imagedestroy($src);
            }
        }
        if (!$ok) {
            // 没有 GD 或解码失败：保留原文件，但仍然只允许已验证的图片类型
            $safeExt = $ext === 'jpeg' ? 'jpg' : $ext;
            $filename = 'u' . (int)$userId . '-' . bin2hex(random_bytes(6)) . '.' . $safeExt;
            $target = $absDir . '/' . $filename;
            $ok = @move_uploaded_file($file['tmp_name'], $target);
        }
        if (!$ok) {
            return array('ok' => false, 'msg' => t('头像保存失败，请检查目录权限'));
        }
        @chmod($target, 0644);
        return array('ok' => true, 'url' => $dir . '/' . $filename);
    }

    /** 删除旧头像：只允许删 uploads/avatar/ 下的文件，防止被拿来删别的附件 */
    public static function deleteAvatar($url)
    {
        $url = (string)$url;
        if (!preg_match('#^/uploads/avatar/[0-9]{4}/[A-Za-z0-9_\-\.]+\.(?:jpg|jpeg|png|gif|webp)$#i', $url)) {
            return false;
        }
        $abs = ROOT . $url;
        return is_file($abs) ? @unlink($abs) : false;
    }

    public static function humanSize($bytes)
    {
        $bytes = (int)$bytes;
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}
