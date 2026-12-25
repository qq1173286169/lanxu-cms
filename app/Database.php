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

    public static function init(array $c)
    {
        self::$prefix = $c['prefix'];
        $dsn = 'mysql:host=' . $c['host'] . ';port=' . (int)$c['port'] . ';dbname=' . $c['name'] . ';charset=' . $c['charset'];
        try {
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'], array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, sql_mode='NO_ENGINE_SUBSTITUTION'",
                // 强制缓冲查询：避免「其他未缓冲查询仍活动」导致后续 SHOW/ALTER 失败（维护页、迁移常见）
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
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
        $st = self::$pdo->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function all($sql, array $params = array())
    {
        $st = self::run($sql, $params);
        return $st ? $st->fetchAll() : array();
    }

    public static function one($sql, array $params = array())
    {
        $st = self::run($sql, $params);
        return $st ? $st->fetch() : null;
    }

    public static function val($sql, array $params = array())
    {
        $st = self::run($sql, $params);
        return $st ? $st->fetchColumn() : null;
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
