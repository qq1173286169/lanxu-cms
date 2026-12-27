<?php
/**
 * 岚序 - 分片上传 / 断点续传
 *
 * 设计目标：
 *   1. 大图片、视频、附件切成小块上传，网络断了只补没传完的块；
 *   2. 分片先落在 storage/chunks（Web 不可访问），全部到齐后才合并进 uploads；
 *   3. 合并后复用 Uploader::saveChunked()，扩展名、MIME、图片压缩、WebP、对象存储和附件入库逻辑完全一致；
 *   4. 未完成的分片两天后自动清理，不占着磁盘不放。
 */
class ChunkUpload
{
    /** 未完成分片保留 2 天，给断网/关页面后重新续传留时间 */
    const TTL = 172800;
    /** 最多 2 万个分片，防止有人用极小分片刷目录 */
    const MAX_CHUNKS = 20000;

    public static function enabled()
    {
        return opt_bool('upload_chunk_enable', true);
    }

    /** 单个分片大小（字节），默认 1MB；限制在 256KB - 8MB，避免超过 PHP 默认上传限制 */
    public static function chunkSize()
    {
        $mb = (float)opt('upload_chunk_size', 1);
        if ($mb < 0.25) {
            $mb = 0.25;
        }
        if ($mb > 8) {
            $mb = 8;
        }
        return (int)round($mb * 1024 * 1024);
    }

    /** 分片上传允许的单文件总大小（字节），默认 512MB */
    public static function maxBytes()
    {
        $mb = (float)opt('upload_chunk_max', 512);
        if ($mb <= 0) {
            $mb = 512;
        }
        if ($mb > 4096) {
            $mb = 4096;
        }
        return (int)round($mb * 1024 * 1024);
    }

    /** 前端初始化配置 */
    public static function clientConfig()
    {
        return array(
            'enabled' => self::enabled() ? 1 : 0,
            'chunk_size' => self::chunkSize(),
            'max_bytes' => self::maxBytes(),
        );
    }

    private static function root()
    {
        return ROOT . '/storage/chunks';
    }

    private static function idOk($id)
    {
        return is_string($id) && preg_match('/^[a-f0-9]{32}$/', $id) === 1;
    }

    private static function dir($id)
    {
        return self::root() . '/' . $id;
    }

    private static function metaPath($id)
    {
        return self::dir($id) . '/meta.json';
    }

    private static function partPath($id, $index)
    {
        return self::dir($id) . '/part-' . sprintf('%06d', (int)$index) . '.bin';
    }

    private static function ensureRoot()
    {
        $root = self::root();
        if (!is_dir($root) && !@mkdir($root, 0755, true)) {
            return false;
        }
        // storage/.htaccess 已经整体拒绝访问；这里再放一份，防止有人只把 chunks 目录单独迁出去
        $ht = $root . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Require all denied\nDeny from all\n");
        }
        return true;
    }

    private static function readMeta($id)
    {
        $file = self::metaPath($id);
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') {
            return null;
        }
        $meta = json_decode($raw, true);
        if (!is_array($meta) || !isset($meta['id'], $meta['name'], $meta['size'], $meta['total'], $meta['chunk_size'], $meta['user_id'], $meta['post_id'])) {
            return null;
        }
        if ((string)$meta['id'] !== (string)$id) {
            return null;
        }
        return $meta;
    }

    private static function writeMeta($id, array $meta)
    {
        $file = self::metaPath($id);
        $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
        $json = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || @file_put_contents($tmp, $json) === false) {
            @unlink($tmp);
            return false;
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
        @chmod($file, 0644);
        return true;
    }

    /** 当前已完整落盘的分片 */
    private static function scan($id, array $meta)
    {
        $uploaded = array();
        $received = 0;
        $chunkSize = (int)$meta['chunk_size'];
        $size = (int)$meta['size'];
        $total = (int)$meta['total'];
        for ($i = 0; $i < $total; $i++) {
            $expect = ($i === $total - 1) ? ($size - $i * $chunkSize) : $chunkSize;
            $part = self::partPath($id, $i);
            if (!is_file($part)) {
                continue;
            }
            clearstatcache(true, $part);
            $actual = (int)@filesize($part);
            if ($actual === $expect) {
                $uploaded[] = $i;
                $received += $actual;
            }
        }
        return array($uploaded, $received);
    }

    /**
     * 接收一个分片。
     * 第一次请求会创建会话；后续请求必须带同一个 upload_id。
     */
    public static function receive($file, $postId = 0, $userId = 0)
    {
        if (!self::enabled()) {
            return array('ok' => false, 'msg' => t('分片上传未开启，请在后台上传设置中打开'));
        }
        $id = isset($_POST['upload_id']) ? strtolower(trim((string)$_POST['upload_id'])) : '';
        if (!self::idOk($id)) {
            return array('ok' => false, 'msg' => t('上传会话标识无效，请刷新页面后重试'));
        }
        $name = isset($_POST['name']) ? basename(str_replace('\\', '/', (string)$_POST['name'])) : '';
        $size = isset($_POST['size']) ? (int)$_POST['size'] : 0;
        $index = isset($_POST['index']) ? (int)$_POST['index'] : -1;
        $chunkSize = isset($_POST['chunk_size']) ? (int)$_POST['chunk_size'] : 0;
        $serverChunk = self::chunkSize();
        $maxBytes = self::maxBytes();

        if ($name === '') {
            return array('ok' => false, 'msg' => t('文件名不能为空'));
        }
        if ($size <= 0) {
            return array('ok' => false, 'msg' => t('文件大小无效'));
        }
        if ($maxBytes > 0 && $size > $maxBytes) {
            return array('ok' => false, 'msg' => t('文件超过分片上传上限（%s MB）', array(round($maxBytes / 1048576, 1))));
        }
        if ($chunkSize !== $serverChunk) {
            return array('ok' => false, 'msg' => t('分片大小已变更，请重新选择文件上传'), 'restart' => true, 'chunk_size' => $serverChunk);
        }
        $total = (int)ceil($size / $chunkSize);
        if ($total < 1 || $total > self::MAX_CHUNKS) {
            return array('ok' => false, 'msg' => t('文件分片数量异常，请把分片大小调大一些'));
        }
        if ($index < 0 || $index >= $total) {
            return array('ok' => false, 'msg' => t('分片序号超出范围'));
        }
        $expect = ($index === $total - 1) ? ($size - $index * $chunkSize) : $chunkSize;
        if (!isset($file['tmp_name']) || !isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            return array('ok' => false, 'msg' => t('分片上传失败，错误码：%d', array(isset($file['error']) ? $file['error'] : -1)));
        }
        if ((int)$file['size'] !== $expect) {
            return array('ok' => false, 'msg' => t('分片大小不一致（收到 %d 字节，应为 %d 字节）', array((int)$file['size'], $expect)), 'restart' => true);
        }

        if (!self::ensureRoot()) {
            return array('ok' => false, 'msg' => t('无法创建分片目录，请检查 storage 目录权限'));
        }
        if (mt_rand(1, 20) === 1) {
            self::gc();
        }

        $dir = self::dir($id);
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return array('ok' => false, 'msg' => t('无法创建上传会话目录，请检查 storage 目录权限'));
            }
        }
        $lock = @fopen($dir . '/.lock', 'c');
        if ($lock) {
            @flock($lock, LOCK_EX);
        }
        try {
            $meta = self::readMeta($id);
            if (!$meta) {
                // 目录存在但 meta 丢失（上次中断 / 并发首次创建）：清掉半截分片，直接复用目录重新写 meta。
                // 不再 rmdir 后重建，避免 .lock 还开着时删目录失败，把正常上传卡在“无法创建目录”。
                foreach ((array)glob($dir . '/part-*.bin') as $stale) {
                    @unlink($stale);
                }
                foreach ((array)glob($dir . '/.part-*') as $stale) {
                    @unlink($stale);
                }
                @unlink($dir . '/meta.json');
                $meta = array(
                    'id' => $id,
                    'name' => $name,
                    'size' => $size,
                    'total' => $total,
                    'chunk_size' => $chunkSize,
                    'post_id' => (int)$postId,
                    'user_id' => (int)$userId,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                );
                if (!self::writeMeta($id, $meta)) {
                    return array('ok' => false, 'msg' => t('无法写入上传会话，请检查 storage 目录权限'));
                }
            } else {
                if ((int)$meta['user_id'] !== (int)$userId) {
                    return array('ok' => false, 'msg' => t('这个上传会话不属于当前账号'));
                }
                if ((string)$meta['name'] !== $name || (int)$meta['size'] !== $size || (int)$meta['chunk_size'] !== $chunkSize || (int)$meta['total'] !== $total) {
                    return array('ok' => false, 'msg' => t('上传会话与当前文件不一致，请重新上传'), 'restart' => true);
                }
                if ((int)$meta['post_id'] !== (int)$postId) {
                    return array('ok' => false, 'msg' => t('上传会话关联的文章已变化，请重新上传'), 'restart' => true);
                }
            }

            $part = self::partPath($id, $index);
            clearstatcache(true, $part);
            if (is_file($part) && (int)@filesize($part) === $expect) {
                // 断点续传重发同一块：已经完整了，直接跳过，不重复写盘
                $uploaded = self::scan($id, $meta);
                return array(
                    'ok' => true,
                    'upload_id' => $id,
                    'index' => $index,
                    'uploaded' => $uploaded[0],
                    'received' => $uploaded[1],
                    'total' => $total,
                    'chunk_size' => $chunkSize,
                    'skipped' => true,
                    'msg' => t('这一片已经上传过，已跳过'),
                );
            }

            $tmp = $dir . '/.part-' . sprintf('%06d', $index) . '-' . bin2hex(random_bytes(4)) . '.tmp';
            if (!@move_uploaded_file($file['tmp_name'], $tmp)) {
                if (!@rename($file['tmp_name'], $tmp)) {
                    return array('ok' => false, 'msg' => t('分片写入失败，请检查 storage 目录权限'));
                }
            }
            clearstatcache(true, $tmp);
            if ((int)@filesize($tmp) !== $expect) {
                @unlink($tmp);
                return array('ok' => false, 'msg' => t('分片写入不完整，请重试'), 'restart' => false);
            }
            if (!@rename($tmp, $part)) {
                // Windows 下目标已存在时 rename 会失败，先删旧片再试一次
                @unlink($part);
                if (!@rename($tmp, $part)) {
                    @unlink($tmp);
                    return array('ok' => false, 'msg' => t('分片保存失败，请重试'));
                }
            }
            @chmod($part, 0644);
            $meta['updated_at'] = date('Y-m-d H:i:s');
            self::writeMeta($id, $meta);
            $uploaded = self::scan($id, $meta);
            return array(
                'ok' => true,
                'upload_id' => $id,
                'index' => $index,
                'uploaded' => $uploaded[0],
                'received' => $uploaded[1],
                'total' => $total,
                'chunk_size' => $chunkSize,
                'msg' => t('分片已保存'),
            );
        } finally {
            if ($lock) {
                @flock($lock, LOCK_UN);
                @fclose($lock);
            }
        }
    }

    /** 查询已上传分片，用于页面刷新/重新选文件后续传 */
    public static function status($id, $userId = 0)
    {
        $id = strtolower(trim((string)$id));
        if (!self::idOk($id)) {
            return array('ok' => false, 'msg' => t('上传会话标识无效'), 'expired' => true, 'code' => 404);
        }
        $meta = self::readMeta($id);
        if (!$meta) {
            return array('ok' => false, 'msg' => t('上传会话不存在或已过期'), 'expired' => true, 'code' => 404);
        }
        if ((int)$meta['user_id'] !== (int)$userId) {
            return array('ok' => false, 'msg' => t('这个上传会话不属于当前账号'), 'code' => 403);
        }
        $scan = self::scan($id, $meta);
        return array(
            'ok' => true,
            'upload_id' => $id,
            'name' => $meta['name'],
            'size' => (int)$meta['size'],
            'total' => (int)$meta['total'],
            'chunk_size' => (int)$meta['chunk_size'],
            'uploaded' => $scan[0],
            'received' => $scan[1],
            'complete' => count($scan[0]) === (int)$meta['total'],
            'post_id' => (int)$meta['post_id'],
        );
    }

    /** 合并全部分片并入库 */
    public static function finish($id, $userId = 0, $postId = 0)
    {
        $id = strtolower(trim((string)$id));
        if (!self::idOk($id)) {
            return array('ok' => false, 'msg' => t('上传会话标识无效'));
        }
        $meta = self::readMeta($id);
        if (!$meta) {
            return array('ok' => false, 'msg' => t('上传会话不存在或已过期'), 'expired' => true);
        }
        if ((int)$meta['user_id'] !== (int)$userId) {
            return array('ok' => false, 'msg' => t('这个上传会话不属于当前账号'));
        }
        if ((int)$meta['post_id'] !== (int)$postId) {
            return array('ok' => false, 'msg' => t('上传会话关联的文章已变化，请重新上传'), 'restart' => true);
        }
        $lock = @fopen(self::dir($id) . '/.lock', 'c');
        if (!$lock || !@flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock) {
                @fclose($lock);
            }
            return array('ok' => false, 'msg' => t('这个文件正在合并，请稍候'));
        }
        try {
            $scan = self::scan($id, $meta);
            if (count($scan[0]) !== (int)$meta['total']) {
                $missing = array_values(array_diff(range(0, (int)$meta['total'] - 1), $scan[0]));
                return array(
                    'ok' => false,
                    'msg' => t('还有 %d 个分片没传完，请继续上传', array(count($missing))),
                    'missing' => array_slice($missing, 0, 100),
                    'uploaded' => $scan[0],
                    'total' => (int)$meta['total'],
                );
            }
            @set_time_limit(300);
            $tmpDir = ROOT . '/storage/tmp';
            if (!is_dir($tmpDir) && !@mkdir($tmpDir, 0755, true)) {
                return array('ok' => false, 'msg' => t('临时目录不可写，无法合并分片'));
            }
            $assembled = $tmpDir . '/lanxu-chunk-' . $id . '-' . bin2hex(random_bytes(4)) . '.tmp';
            $out = @fopen($assembled, 'wb');
            if (!$out) {
                return array('ok' => false, 'msg' => t('无法创建合并文件，请检查 storage/tmp 权限'));
            }
            $ok = true;
            $written = 0;
            for ($i = 0; $i < (int)$meta['total']; $i++) {
                $part = self::partPath($id, $i);
                $in = @fopen($part, 'rb');
                if (!$in) {
                    $ok = false;
                    break;
                }
                $copied = @stream_copy_to_stream($in, $out);
                @fclose($in);
                if ($copied === false) {
                    $ok = false;
                    break;
                }
                $written += (int)$copied;
            }
            @fclose($out);
            if (!$ok || $written !== (int)$meta['size']) {
                @unlink($assembled);
                return array('ok' => false, 'msg' => t('分片合并失败，请重试'));
            }

            $res = Uploader::saveChunked($assembled, $meta['name'], (int)$meta['size'], (int)$meta['post_id'], (int)$userId);
            @unlink($assembled);
            if (empty($res['ok'])) {
                return $res;
            }
            self::deleteDir(self::dir($id));
            return $res;
        } finally {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    }

    /** 取消上传并清掉已传分片 */
    public static function abort($id, $userId = 0)
    {
        $id = strtolower(trim((string)$id));
        if (!self::idOk($id)) {
            return array('ok' => true, 'msg' => t('已取消'));
        }
        $meta = self::readMeta($id);
        if ($meta && (int)$meta['user_id'] !== (int)$userId) {
            return array('ok' => false, 'msg' => t('这个上传会话不属于当前账号'));
        }
        self::deleteDir(self::dir($id));
        return array('ok' => true, 'msg' => t('已取消上传'));
    }

    /** 清理超过 TTL 的未完成分片 */
    public static function gc($force = false)
    {
        $root = self::root();
        if (!is_dir($root)) {
            return 0;
        }
        $n = 0;
        $expire = time() - self::TTL;
        $items = @scandir($root);
        if (!is_array($items)) {
            return 0;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || $item === '.htaccess' || $item === '.gitkeep') {
                continue;
            }
            $dir = $root . '/' . $item;
            if (!is_dir($dir)) {
                continue;
            }
            $mtime = @filemtime($dir);
            if ($force || $mtime === false || $mtime < $expire) {
                self::deleteDir($dir);
                $n++;
            }
        }
        return $n;
    }

    private static function deleteDir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $f) {
                if ($f->isDir()) {
                    @rmdir($f->getPathname());
                } else {
                    @unlink($f->getPathname());
                }
            }
        } catch (Exception $e) {
            // 清理失败不影响上传；下次 GC 再试
        }
        @rmdir($dir);
    }
}
