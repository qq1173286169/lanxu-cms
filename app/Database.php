<?php
/**
 * 墨羽博客 - 数据库层（PDO 预处理，防注入）
 */
class DB
{
    /** @var PDO|null */
    private static $pdo = null;
    public static $prefix = '';
    public static $error = '';
    /** 最近一次连接参数，断线重连时复用 */
    public static $config = array();

    public static function init(array $c)
    {
        self::$prefix = $c['prefix'];
        self::$config = $c;
        $dsn = 'mysql:host=' . $c['host'] . ';port=' . (int)$c['port'] . ';dbname=' . $c['name'] . ';charset=' . $c['charset'];
        try {
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'], array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, sql_mode='NO_ENGINE_SUBSTITUTION'",
                // 强制缓冲查询：避免「其他未缓冲查询仍活动」导致后续 SHOW/ALTER 失败（维护页、迁移常见）
                // 老版本 PDO 没有该常量时自动跳过，不影响连接
                (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY') ? PDO::MYSQL_ATTR_USE_BUFFERED_QUERY : 1000) => true,
            ));
        } catch (PDOException $e) {
            self::$error = $e->getMessage();
            self::$pdo = null;
        }
    }

    public static function pdo()
    {
        return self::$pdo;
    }

    public static function table($name)
    {
        return '`' . self::$prefix . $name . '`';
    }

    /** 不带反引号的表名，用于 DDL（CREATE / ALTER）拼接，避免出现双反引号 */
    public static function raw($name)
    {
        return self::$prefix . $name;
    }

    public static function run($sql, array $params = array())
    {
        if (!self::$pdo) {
            return null;
        }
        $__t0 = microtime(true);
        try {
            $st = self::$pdo->prepare($sql);
            $st->execute($params);
            self::slowLog($sql, (microtime(true) - $__t0) * 1000);
            return $st;
        } catch (PDOException $e) {
            // 连接被服务端断开（wait_timeout / 数据库重启）：自动重连并重试一次
            $m = $e->getMessage();
            if (strpos($m, '2006') !== false || strpos($m, '2013') !== false || stripos($m, 'gone away') !== false) {
                if (self::reconnect()) {
                    $st = self::$pdo->prepare($sql);
                    $st->execute($params);
                    self::slowLog($sql, (microtime(true) - $__t0) * 1000);
                    return $st;
                }
            }
            throw $e;
        }
    }

    /** 慢查询日志：超过 300ms 才记，同一 SQL 每小时只记一次，避免拖慢和刷屏 */
    private static function slowLog($sql, $ms)
    {
        if ($ms < 300) {
            return;
        }
        $dir = ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $flag = $dir . '/.slow_' . substr(md5($sql), 0, 10);
        if (is_file($flag) && time() - (int)@filemtime($flag) < 3600) {
            return;
        }
        @touch($flag);
        @file_put_contents($dir . '/slow-query.log', '[' . date('Y-m-d H:i:s') . '] ' . round($ms, 1) . 'ms ' . preg_replace('/\s+/', ' ', mb_substr($sql, 0, 300)) . "\n", FILE_APPEND);
    }

    public static function all($sql, array $params = array())
    {
        $st = self::run($sql, $params);
        if (!$st) {
            return array();
        }
        $rows = $st->fetchAll();
        $st->closeCursor(); // 及时释放结果集，避免「unbuffered queries are active」
        return $rows;
    }

    public static function one($sql, array $params = array())
    {
        $st = self::run($sql, $params);
        if (!$st) {
            return null;
        }
        $row = $st->fetch();
        $st->closeCursor();
        return $row;
    }

    public static function val($sql, array $params = array())
    {
        $st = self::run($sql, $params);
        if (!$st) {
            return null;
        }
        $v = $st->fetchColumn();
        $st->closeCursor();
        return $v;
    }

    /** 新建一条独立连接（维护页 CHECK / OPTIMIZE 专用，彻底避开主连接上残留的结果集） */
    public static function fresh()
    {
        $c = self::$config;
        if (!$c) {
            return null;
        }
        $dsn = 'mysql:host=' . $c['host'] . ';port=' . (int)$c['port'] . ';dbname=' . $c['name'] . ';charset=' . $c['charset'];
        try {
            return new PDO($dsn, $c['user'], $c['pass'], array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4",
                (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY') ? PDO::MYSQL_ATTR_USE_BUFFERED_QUERY : 1000) => true,
            ));
        } catch (Exception $e) {
            self::$error = $e->getMessage();
            return null;
        }
    }

    /**
     * 断线/结果集卡住时重连
     * 维护页执行 CHECK / OPTIMIZE 时，某些 MySQL 版本会报 2014（unbuffered queries），重连一次即可继续
     */
    public static function reconnect()
    {
        if (!self::$config) {
            return false;
        }
        self::$pdo = null;
        self::init(self::$config);
        return self::$pdo !== null;
    }

    public static function insert($table, array $data)
    {
        $cols = array();
        $marks = array();
        foreach ($data as $k => $v) {
            $cols[] = '`' . $k . '`';
            $marks[] = ':' . $k;
        }
        $sql = 'INSERT INTO ' . self::table($table) . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', $marks) . ')';
        self::run($sql, $data);
        return self::$pdo ? (int)self::$pdo->lastInsertId() : 0;
    }

    public static function update($table, array $data, $where = '1=1', array $wp = array())
    {
        $sets = array();
        $params = array();
        foreach ($data as $k => $v) {
            $sets[] = '`' . $k . '`=:s_' . $k;
            $params['s_' . $k] = $v;
        }
        foreach ($wp as $k => $v) {
            // 兼容两种写法：array('id'=>1) 或 array('w_id'=>1)，避免出现 :w_id 绑不上 w_w_id 的 HY093
            $key = (strpos($k, 'w_') === 0) ? $k : 'w_' . $k;
            $params[$key] = $v;
        }
        $sql = 'UPDATE ' . self::table($table) . ' SET ' . implode(',', $sets) . ' WHERE ' . $where;
        self::run($sql, $params);
        return self::affected();
    }

    public static function delete($table, $where = '1=0', array $params = array())
    {
        return self::run('DELETE FROM ' . self::table($table) . ' WHERE ' . $where, $params);
    }

    public static function affected()
    {
        $st = self::run('SELECT ROW_COUNT()');
        return $st ? (int)$st->fetchColumn() : 0;
    }

    public static function begin()
    {
        if (self::$pdo) {
            self::$pdo->beginTransaction();
        }
    }

    public static function commit()
    {
        if (self::$pdo && self::$pdo->inTransaction()) {
            self::$pdo->commit();
        }
    }

    public static function rollback()
    {
        if (self::$pdo && self::$pdo->inTransaction()) {
            self::$pdo->rollBack();
        }
    }
}
