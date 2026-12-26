<?php
/**
 * 岚序 - 缓存层（文件 / Redis，可后台切换）
 */
class Cache
{
    public static $enabled = false;
    public static $driver = 'file';
    public static $ttl = 3600;
    public static $prefix = 'myc_';
    public static $lastError = '';
    /** 连接 Redis 实际耗时（毫秒），未启用/失败为 null */
    public static $connectMs = null;
    public static $gets = 0;
    public static $hits = 0;
    /** @var Redis|null */
    private static $redis = null;
    private static $tried = false;

    public static function init(array $o)
    {
        self::$enabled = !empty($o['cache_enable']);
        self::$driver = isset($o['cache_driver']) && $o['cache_driver'] === 'redis' ? 'redis' : 'file';
        self::$ttl = (int)(isset($o['cache_ttl']) ? $o['cache_ttl'] : 3600);
        if (self::$ttl <= 0) {
            self::$ttl = 3600;
        }
        self::$prefix = isset($o['redis_prefix']) && $o['redis_prefix'] !== '' ? $o['redis_prefix'] : 'myc_';
        if (self::$enabled && self::$driver === 'redis') {
            self::connect($o);
        }
    }

    private static function connect(array $o)
    {
        if (self::$tried) {
            return self::$redis !== null;
        }
        self::$tried = true;
        if (!class_exists('Redis')) {
            self::$lastError = 'PHP 未安装 redis 扩展（php-redis），已自动降级为文件缓存。';
            self::$driver = 'file';
            return false;
        }
        try {
            $t0 = microtime(true);
            $r = new Redis();
            $ok = $r->connect(isset($o['redis_host']) ? $o['redis_host'] : '127.0.0.1', (int)(isset($o['redis_port']) ? $o['redis_port'] : 6379), 1.5);
            if (!$ok) {
                self::$lastError = 'Redis 连接失败，已自动降级为文件缓存。';
                self::$driver = 'file';
                return false;
            }
            if (!empty($o['redis_pass'])) {
                $r->auth($o['redis_pass']);
            }
            if (!empty($o['redis_db'])) {
                $r->select((int)$o['redis_db']);
            }
            self::$redis = $r;
            self::$connectMs = round((microtime(true) - $t0) * 1000, 2);
            return true;
        } catch (Exception $e) {
            self::$lastError = 'Redis 异常：' . $e->getMessage();
            self::$driver = 'file';
            self::$redis = null;
            return false;
        }
    }

    public static function status()
    {
        if (!self::$enabled) {
            return 'disabled';
        }
        if (self::$driver === 'redis') {
            return self::$redis ? 'redis' : 'file';
        }
        return 'file';
    }

    public static function key($k)
    {
        return self::$prefix . md5($k);
    }

    private static function path($key)
    {
        $h = self::key($key);
        $dir = ROOT . '/storage/cache/' . substr($h, 0, 2);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/' . $h . '.php';
    }

    public static function get($k)
    {
        if (!self::$enabled) {
            return null;
        }
        self::$gets++;
        if (self::$driver === 'redis' && self::$redis) {
            $v = self::$redis->get(self::key($k));
            if ($v !== false) {
                self::$hits++;
            }
            return $v === false ? null : @unserialize($v);
        }
        $f = self::path($k);
        if (!is_file($f)) {
            return null;
        }
        $row = @include $f;
        if (!is_array($row) || !isset($row['e'])) {
            @unlink($f);
            return null;
        }
        if ($row['e'] > 0 && $row['e'] < time()) {
            @unlink($f);
            return null;
        }
        self::$hits++;
        return $row['v'];
    }

    public static function set($k, $v, $ttl = null)
    {
        if (!self::$enabled) {
            return false;
        }
        $ttl = $ttl === null ? self::$ttl : (int)$ttl;
        $exp = $ttl > 0 ? time() + $ttl : 0;
        if (self::$driver === 'redis' && self::$redis) {
            return $ttl > 0 ? self::$redis->setex(self::key($k), $ttl, serialize($v)) : self::$redis->set(self::key($k), serialize($v));
        }
        $f = self::path($k);
        $data = "<?php\nreturn " . var_export(array('e' => $exp, 'v' => $v), true) . ";\n";
        return @file_put_contents($f, $data, LOCK_EX) !== false;
    }

    public static function forget($k)
    {
        if (self::$driver === 'redis' && self::$redis) {
            return self::$redis->del(self::key($k));
        }
        $f = self::path($k);
        return is_file($f) ? @unlink($f) : true;
    }

    public static function flush()
    {
        if (self::$driver === 'redis' && self::$redis) {
            try {
                $keys = self::$redis->keys(self::$prefix . '*');
                if ($keys) {
                    self::$redis->del($keys);
                }
                $pkeys = self::$redis->keys('mypage_*');
                if ($pkeys) {
                    self::$redis->del($pkeys);
                }
                return true;
            } catch (Exception $e) {
                self::$lastError = $e->getMessage();
                return false;
            }
        }
        return self::clearDir(ROOT . '/storage/cache');
    }

    public static function clearDir($dir)
    {
        if (!is_dir($dir)) {
            return true;
        }
        $items = @scandir($dir);
        foreach ((array)$items as $it) {
            // 占位文件与客服在线心跳不属于缓存，清缓存时保留，避免管理员被误判离线
            if ($it === '.' || $it === '..' || $it === '.gitignore' || $it === '.gitkeep' || $it === 'chat_admin_seen') {
                continue;
            }
            $p = $dir . '/' . $it;
            if (is_dir($p)) {
                self::clearDir($p);
                @rmdir($p);
            } else {
                @unlink($p);
            }
        }
        return true;
    }

    public static function remember($k, $ttl, $cb)
    {
        $v = self::get($k);
        if ($v !== null) {
            return $v;
        }
        $v = call_user_func($cb);
        self::set($k, $v, $ttl);
        return $v;
    }

    public static function stats()
    {
        $files = 0;
        $size = 0;
        $base = ROOT . '/storage/cache';
        if (is_dir($base)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && $f->getFilename() !== '.gitkeep') {
                    $files++;
                    $size += $f->getSize();
                }
            }
        }
        return array('files' => $files, 'size' => $size);
    }
}
