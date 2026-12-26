<?php
/**
 * 数据库体检与维护（后台「数据库优化」使用）
 * 所有方法都做异常兜底：权限不足、表不存在、Dolt/云数据库不支持某种语法时，
 * 只返回失败原因，绝不把异常抛到页面上变成 500。
 */
class DbTool
{
    /** 当前前缀下的基础表（不含视图、不含其他程序表） */
    public static function tables()
    {
        $prefix = DB::$prefix;
        $dbName = (string)DB::val('SELECT DATABASE()');
        $out = array();

        // 首选 information_schema：能拿到精确行数、大小、引擎、排序规则
        try {
            $rows = DB::all(
                'SELECT TABLE_NAME AS name, ENGINE AS engine, TABLE_ROWS AS rows_count,'
                . ' DATA_LENGTH AS data_length, INDEX_LENGTH AS index_length, DATA_FREE AS data_free,'
                . ' TABLE_COLLATION AS collation, TABLE_TYPE AS table_type'
                . ' FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME LIKE ?',
                array($dbName, $prefix . '%')
            );
            foreach ($rows as $r) {
                if (isset($r['table_type']) && strtoupper($r['table_type']) !== 'BASE TABLE') {
                    continue;
                }
                $out[] = array(
                    'name' => $r['name'],
                    'short' => substr($r['name'], strlen($prefix)),
                    'engine' => (string)$r['engine'],
                    'rows' => (int)$r['rows_count'],
                    'data' => (int)$r['data_length'],
                    'index' => (int)$r['index_length'],
                    'overhead' => (int)$r['data_free'],
                    'collation' => (string)$r['collation'],
                );
            }
        } catch (Exception $e) {
            self::log('DbTool::tables information_schema', $e->getMessage());
        }

        // 兜底：information_schema 被限制时用 SHOW TABLE STATUS
        if (!$out) {
            try {
                $rows = DB::all('SHOW TABLE STATUS');
                foreach ($rows as $r) {
                    if (strpos($r['Name'], $prefix) !== 0) {
                        continue;
                    }
                    $out[] = array(
                        'name' => $r['Name'],
                        'short' => substr($r['Name'], strlen($prefix)),
                        'engine' => isset($r['Engine']) ? (string)$r['Engine'] : '',
                        'rows' => isset($r['Rows']) ? (int)$r['Rows'] : 0,
                        'data' => isset($r['Data_length']) ? (int)$r['Data_length'] : 0,
                        'index' => isset($r['Index_length']) ? (int)$r['Index_length'] : 0,
                        'overhead' => isset($r['Data_free']) ? (int)$r['Data_free'] : 0,
                        'collation' => isset($r['Collation']) ? (string)$r['Collation'] : '',
                    );
                }
            } catch (Exception $e) {
                self::log('DbTool::tables show status', $e->getMessage());
            }
        }

        usort($out, function ($a, $b) {
            return ($b['data'] + $b['index']) - ($a['data'] + $a['index']);
        });
        return $out;
    }

    public static function summary(array $tables)
    {
        $s = array('count' => count($tables), 'size' => 0, 'overhead' => 0, 'rows' => 0, 'no_pk' => array(), 'fragmented' => array(), 'myisam' => array());
        foreach ($tables as $t) {
            $s['size'] += $t['data'] + $t['index'];
            $s['overhead'] += $t['overhead'];
            $s['rows'] += $t['rows'];
            if ($t['overhead'] > 1024 * 1024) {
                $s['fragmented'][] = $t['short'];
            }
            if (strcasecmp($t['engine'], 'MyISAM') === 0) {
                $s['myisam'][] = $t['short'];
            }
            if (!self::hasPrimary($t['name'])) {
                $s['no_pk'][] = $t['short'];
            }
        }
        return $s;
    }

    public static function hasPrimary($table)
    {
        try {
            $rows = DB::all('SHOW INDEX FROM `' . str_replace('`', '', $table) . '`');
            foreach ($rows as $r) {
                if (isset($r['Key_name']) && $r['Key_name'] === 'PRIMARY') {
                    return true;
                }
            }
        } catch (Exception $e) {
            return true; // 查不到时不误报
        }
        return false;
    }

    /**
     * 逐表执行维护命令。返回每张表的结果，单表失败不影响其他表。
     */
    public static function maintain($action, $onlyFragmented = false, array $tables = null)
    {
        $action = strtoupper($action);
        if (!in_array($action, array('OPTIMIZE', 'ANALYZE', 'CHECK', 'REPAIR'), true)) {
            return array('ok' => 0, 'fail' => 0, 'skip' => 0, 'ms' => 0, 'results' => array(), 'error' => '不支持的操作');
        }
        $tables = $tables === null ? self::tables() : $tables;
        $results = array();
        $ok = 0;
        $fail = 0;
        $skip = 0;
        $total = 0;
        // 独立连接：维护动作与页面上的其他查询完全隔离，避免「unbuffered queries are active」
        $pdo = DB::fresh();
        if (!$pdo) {
            $pdo = DB::pdo();
        }
        $skippedNoFrag = 0;
        foreach ($tables as $t) {
            if ($onlyFragmented && $action === 'OPTIMIZE' && $t['overhead'] < 1024 * 64) {
                $skippedNoFrag++;
                continue;
            }
            if ($action === 'REPAIR' && strcasecmp($t['engine'], 'MyISAM') !== 0) {
                $results[] = array('table' => $t['short'], 'ok' => false, 'ms' => 0, 'msg' => 'InnoDB 表无需 REPAIR');
                continue;
            }
            $start = microtime(true);
            $sql = $action . ' TABLE `' . str_replace('`', '', $t['name']) . '`';
            $res = self::queryMaintenance($sql, $pdo);
            $ms = (int)round((microtime(true) - $start) * 1000);
            if ($res['ok']) {
                $results[] = array('table' => $t['short'], 'ok' => true, 'ms' => $ms, 'msg' => $res['msg'] !== '' ? $res['msg'] : '完成');
                $ok++;
                $total += $ms;
            } else {
                $friendly = self::friendly($res['msg']);
                $unsupported = strpos($friendly, '不支持该语法') !== false;
                if ($unsupported) {
                    $skip++;
                } else {
                    $fail++;
                }
                self::log('DbTool::maintain ' . $action . ' ' . $t['name'], $res['msg']);
                $results[] = array('table' => $t['short'], 'ok' => false, 'skip' => $unsupported, 'ms' => 0, 'msg' => $friendly);
            }
        }
        // 勾了“只优化有碎片的表”但确实没有碎片表：返回说明，后台提示“未检测到需要优化的表”
        $note = '';
        if ($onlyFragmented && $action === 'OPTIMIZE' && $ok === 0 && $fail === 0 && $skippedNoFrag > 0) {
            $note = '未检测到需要优化的碎片表（共跳过 ' . $skippedNoFrag . ' 张），无需执行';
        }
        return array('ok' => $ok, 'fail' => $fail, 'skip' => $skip, 'ms' => $total, 'results' => $results, 'error' => '', 'note' => $note);
    }

    /**
     * 执行 CHECK / OPTIMIZE / ANALYZE / REPAIR
     * - 用 query() 取回结果并 closeCursor()，不用 exec()，避免留下未消费的结果集
     * - 遇到 2014（unbuffered queries are active）自动重连一次再试
     * - 解析 MySQL 返回的 Msg_type / Msg_text，把「表已是最新」这类 note 当成成功
     * 返回 array(ok => bool, msg => string)
     */
    private static function queryMaintenance($sql, &$pdo = null)
    {
        for ($try = 0; $try < 2; $try++) {
            try {
                if (!$pdo) {
                    $pdo = DB::fresh();
                }
                if (!$pdo) {
                    return array('ok' => false, 'msg' => '数据库未连接');
                }
                $st = $pdo->query($sql);
                $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : array();
                if ($st) {
                    $st->closeCursor();
                }
                $msg = '';
                $bad = '';
                foreach ($rows as $r) {
                    $type = isset($r['Msg_type']) ? strtolower((string)$r['Msg_type']) : '';
                    $text = isset($r['Msg_text']) ? (string)$r['Msg_text'] : '';
                    if ($type === 'error') {
                        $bad = $text !== '' ? $text : '执行失败';
                    } elseif ($text !== '' && stripos($text, 'OK') === false) {
                        $msg = $text;
                    }
                }
                if ($bad !== '') {
                    return array('ok' => false, 'msg' => $bad);
                }
                return array('ok' => true, 'msg' => $msg);
            } catch (Exception $e) {
                $m = $e->getMessage();
                if ($try === 0 && (strpos($m, '2014') !== false || stripos($m, 'unbuffered') !== false)) {
                    // 结果集卡住的经典场景：换一条全新连接再试一次
                    $pdo = DB::fresh();
                    continue;
                }
                return array('ok' => false, 'msg' => $m);
            }
        }
        return array('ok' => false, 'msg' => '执行失败（已重试）');
    }

    /* ---------------- 索引体检 ---------------- */

    public static function expectedIndexes()
    {
        return array(
            'posts' => array(
                array('idx_type_status', array('type', 'status')),
                array('idx_category', array('category_id')),
                array('idx_published', array('published_at')),
            ),
            'comments' => array(array('idx_post_status', array('post_id', 'status'))),
            'post_tags' => array(
                array('idx_post', array('post_id')),
                array('idx_tag', array('tag_id')),
            ),
            'attachments' => array(array('idx_post', array('post_id'))),
            'audit_logs' => array(
                array('idx_created', array('created_at')),
                array('idx_ip', array('ip')),
            ),
            'login_attempts' => array(array('idx_ip_time', array('ip', 'created_at'))),
            'tags' => array(array('idx_slug', array('slug'))),
            'categories' => array(array('idx_slug', array('slug'))),
        );
    }

    /** 已有索引：array('a,b' => 索引名) */
    public static function indexCombos($realTable)
    {
        $out = array();
        try {
            $rows = DB::all('SHOW INDEX FROM `' . str_replace('`', '', $realTable) . '`');
        } catch (Exception $e) {
            return $out;
        }
        $tmp = array();
        foreach ($rows as $r) {
            $tmp[$r['Key_name']][(int)$r['Seq_in_index']] = $r['Column_name'];
        }
        foreach ($tmp as $name => $cols) {
            ksort($cols);
            $out[implode(',', $cols)] = $name;
        }
        return $out;
    }

    public static function missingIndexes()
    {
        $missing = array();
        foreach (self::expectedIndexes() as $tb => $list) {
            $real = DB::raw($tb);
            $combos = self::indexCombos($real);
            foreach ($list as $item) {
                if (!isset($combos[implode(',', $item[1])])) {
                    $missing[] = array('table' => $real, 'short' => $tb, 'name' => $item[0], 'cols' => $item[1]);
                }
            }
        }
        return $missing;
    }

    /** 冗余索引：某个索引的字段是另一个索引的前缀（如 (a) 被 (a,b) 覆盖） */
    public static function redundantIndexes()
    {
        $out = array();
        foreach (self::tables() as $t) {
            try {
                $rows = DB::all('SHOW INDEX FROM `' . str_replace('`', '', $t['name']) . '`');
            } catch (Exception $e) {
                continue;
            }
            $idx = array();
            foreach ($rows as $r) {
                if ($r['Key_name'] === 'PRIMARY' || (isset($r['Non_unique']) && (int)$r['Non_unique'] === 0)) {
                    continue; // 唯一索引不参与冗余判断
                }
                $idx[$r['Key_name']][(int)$r['Seq_in_index']] = $r['Column_name'];
            }
            foreach ($idx as $name => $cols) {
                if (count($cols) < 1) {
                    continue;
                }
                ksort($cols);
                $mine = array_values($cols);
                foreach ($idx as $otherName => $otherCols) {
                    if ($otherName === $name) {
                        continue;
                    }
                    ksort($otherCols);
                    $other = array_values($otherCols);
                    if (count($other) <= count($mine)) {
                        continue;
                    }
                    if (array_slice($other, 0, count($mine)) === $mine) {
                        $out[] = array('table' => $t['short'], 'name' => $name, 'cols' => implode(',', $mine), 'covered_by' => $otherName);
                        break;
                    }
                }
            }
        }
        return $out;
    }

    public static function addIndexes(array $list)
    {
        $ok = 0;
        $errors = array();
        foreach ($list as $idx) {
            try {
                $cols = '`' . implode('`,`', $idx['cols']) . '`';
                DB::pdo()->exec('ALTER TABLE `' . str_replace('`', '', $idx['table']) . '` ADD INDEX `' . $idx['name'] . '` (' . $cols . ')');
                $ok++;
            } catch (Exception $e) {
                self::log('DbTool::addIndexes ' . $idx['table'], $e->getMessage());
                $errors[] = $idx['short'] . '(' . implode(',', $idx['cols']) . ')';
            }
        }
        return array('ok' => $ok, 'errors' => $errors);
    }

    /* ---------------- 清理 ---------------- */

    /** 草稿清单：数据库优化页展示，删除前让人看清到底清哪些草稿 */
    public static function draftList($limit = 100)
    {
        $limit = max(1, min(500, (int)$limit));
        try {
            return DB::all(
                'SELECT p.id,p.title,p.slug,p.updated_at,p.created_at,LENGTH(p.content) AS content_size,u.username'
                . ' FROM ' . DB::table('posts') . ' p LEFT JOIN ' . DB::table('users') . ' u ON u.id=p.user_id'
                . " WHERE p.type='post' AND p.status='draft'"
                . ' ORDER BY p.updated_at DESC,p.id DESC LIMIT ' . $limit
            );
        } catch (Exception $e) {
            return array();
        }
    }

    /** 可清理项：键 => 说明 */
    public static function cleanOptions()
    {
        return array(
            'login_attempts' => '登录失败记录',
            'email_codes' => '过期邮箱验证码',
            'sms_codes' => '过期短信验证码',
            'push_logs' => '旧收录推送日志',
            'audit_logs' => '旧操作审计日志',
            'post_tags' => '无主文章标签关联',
            'drafts' => '草稿文章（未发布，含正文）',
            'attachments' => '文章已删除的残留附件（含文件）',
            'cache' => '页面 / 数据缓存文件',
        );
    }

    /** 统计待清理数量（dry run） */
    public static function cleanCounts($days = 30)
    {
        $before = date('Y-m-d H:i:s', time() - max(1, (int)$days) * 86400);
        $out = array();
        $map = array(
            'login_attempts' => array('login_attempts', 'created_at < ?', array($before)),
            'email_codes' => array('email_codes', 'expires_at < ?', array(date('Y-m-d H:i:s'))),
            'sms_codes' => array('sms_codes', 'expires_at < ?', array(date('Y-m-d H:i:s'))),
            'push_logs' => array('push_logs', 'created_at < ?', array($before)),
            'audit_logs' => array('audit_logs', 'created_at < ?', array($before)),
        );
        foreach ($map as $key => $conf) {
            $out[$key] = self::safeCount($conf[0], $conf[1], $conf[2]);
        }
        $out['post_tags'] = self::safeCountSql(
            'SELECT COUNT(*) FROM ' . DB::table('post_tags') . ' pt LEFT JOIN ' . DB::table('posts') . ' p ON p.id=pt.post_id WHERE p.id IS NULL'
        );
        $out['drafts'] = self::safeCount('posts', "type='post' AND status='draft'", array());
        $out['attachments'] = self::safeCountSql(
            'SELECT COUNT(*) FROM ' . DB::table('attachments') . ' a LEFT JOIN ' . DB::table('posts') . ' p ON p.id=a.post_id WHERE p.id IS NULL AND a.post_id>0 AND a.created_at < ?',
            array($before)
        );
        $out['cache'] = self::cacheFileCount();
        return $out;
    }

    /**
     * 执行清理。$keys 传空数组表示清理全部；返回各项实际删除数量。
     */
    public static function clean($days = 30, array $keys = array())
    {
        $before = date('Y-m-d H:i:s', time() - max(1, (int)$days) * 86400);
        $all = array_keys(self::cleanOptions());
        $keys = $keys ? array_intersect($keys, $all) : $all;
        $done = array();

        foreach ($keys as $k) {
            switch ($k) {
                case 'login_attempts':
                case 'push_logs':
                case 'audit_logs':
                    $done[$k] = self::safeDelete($k, 'created_at < ?', array($before));
                    break;
                case 'email_codes':
                case 'sms_codes':
                    $done[$k] = self::safeDelete($k, 'expires_at < ?', array(date('Y-m-d H:i:s')));
                    break;
                case 'post_tags':
                    $done[$k] = self::safeExec(
                        'DELETE pt FROM ' . DB::table('post_tags') . ' pt LEFT JOIN ' . DB::table('posts') . ' p ON p.id=pt.post_id WHERE p.id IS NULL'
                    );
                    break;
                case 'drafts':
                    $done[$k] = self::deleteDrafts();
                    break;
                case 'attachments':
                    $done[$k] = self::deleteOrphanAttachments($before);
                    break;
                case 'cache':
                    $done[$k] = self::flushCacheFiles();
                    break;
            }
        }
        return $done;
    }

    /** 删除所有未发布草稿，并先清掉标签与评论关联；已发布文章不受影响 */
    private static function deleteDrafts()
    {
        try {
            $ids = DB::all('SELECT id FROM ' . DB::table('posts') . " WHERE type='post' AND status='draft'");
        } catch (Exception $e) {
            return 0;
        }
        $ids = array_values(array_filter(array_map('intval', array_column($ids, 'id'))));
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', $chunk);
            try {
                DB::run('DELETE FROM ' . DB::table('post_tags') . ' WHERE post_id IN (' . $in . ')');
            } catch (Exception $e) {
            }
            try {
                DB::run('DELETE FROM ' . DB::table('comments') . ' WHERE post_id IN (' . $in . ')');
            } catch (Exception $e) {
            }
        }
        try {
            $st = DB::run('DELETE FROM ' . DB::table('posts') . " WHERE type='post' AND status='draft'");
            return $st ? $st->rowCount() : 0;
        } catch (Exception $e) {
            return 0;
        }
    }

    private static function deleteOrphanAttachments($before)
    {
        $n = 0;
        try {
            $rows = DB::all(
                'SELECT a.* FROM ' . DB::table('attachments') . ' a LEFT JOIN ' . DB::table('posts') . ' p ON p.id=a.post_id'
                 . ' WHERE p.id IS NULL AND a.post_id>0 AND a.created_at < ? LIMIT 500',
                array($before)
            );
        } catch (Exception $e) {
            return 0;
        }
        foreach ($rows as $a) {
            try {
                $abs = ROOT . '/' . ltrim($a['path'], '/');
                if (is_file($abs)) {
                    @unlink($abs);
                }
                if (class_exists('Storage') && Storage::enabled()) {
                    Storage::delete(ltrim($a['path'], '/'));
                    if (!empty($a['backup'])) {
                        Storage::delete(ltrim($a['backup'], '/'));
                    }
                }
                if (!empty($a['backup'])) {
                    $backupAbs = ROOT . '/' . ltrim($a['backup'], '/');
                    if (is_file($backupAbs)) {
                        @unlink($backupAbs);
                    }
                }
                DB::delete('attachments', 'id=?', array($a['id']));
                $n++;
            } catch (Exception $e) {
                self::log('DbTool::deleteOrphanAttachments', $e->getMessage());
            }
        }
        return $n;
    }

    private static function cacheFileCount()
    {
        $dir = ROOT . '/storage/cache';
        if (!is_dir($dir)) {
            return 0;
        }
        $n = 0;
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($it as $f) {
                if ($f->isFile() && $f->getFilename() !== '.gitkeep') {
                    $n++;
                }
            }
        } catch (Exception $e) {
            return 0;
        }
        return $n;
    }

    private static function flushCacheFiles()
    {
        $dir = ROOT . '/storage/cache';
        // 先统计真实文件数（缓存按哈希分目录，不能只 glob 根目录）
        $n = self::cacheFileCount();
        if (class_exists('Cache')) {
            Cache::flush();
        }
        // Redis 模式下 Cache::flush 不会碰本地文件；这里再兜底清一次文件缓存
        if (class_exists('Cache')) {
            Cache::clearDir($dir);
        }
        return $n;
    }

    private static function safeCount($table, $where, array $params)
    {
        return self::safeCountSql('SELECT COUNT(*) FROM ' . DB::table($table) . ' WHERE ' . $where, $params);
    }

    private static function safeCountSql($sql, array $params = array())
    {
        try {
            return (int)DB::val($sql, $params);
        } catch (Exception $e) {
            return 0;
        }
    }

    private static function safeDelete($table, $where, array $params)
    {
        try {
            $st = DB::run('DELETE FROM ' . DB::table($table) . ' WHERE ' . $where, $params);
            return $st ? $st->rowCount() : 0;
        } catch (Exception $e) {
            return 0;
        }
    }

    private static function safeExec($sql)
    {
        try {
            $st = DB::pdo()->exec($sql);
            return (int)$st;
        } catch (Exception $e) {
            return 0;
        }
    }

    /* ---------------- 服务器状态 ---------------- */

    public static function serverInfo()
    {
        $info = array(
            'version' => '—', 'charset' => '—', 'connections' => '—', 'uptime' => '—',
            'slow_query' => '—', 'long_query_time' => '—', 'buffer_pool' => '—',
            'buffer_used' => '—', 'max_connections' => '—', 'data_dir' => '—',
        );
        try {
            $info['version'] = (string)DB::val('SELECT VERSION()');
            $info['charset'] = (string)DB::val('SELECT @@character_set_database');
            $info['connections'] = (string)DB::val('SELECT COUNT(*) FROM information_schema.PROCESSLIST');
        } catch (Exception $e) {
        }
        $status = array();
        try {
            foreach (DB::all("SHOW GLOBAL STATUS LIKE 'Uptime'") as $r) {
                $status['Uptime'] = $r['Value'];
            }
            foreach (DB::all("SHOW GLOBAL STATUS LIKE 'Innodb_buffer_pool_pages_%'") as $r) {
                $status[$r['Variable_name']] = $r['Value'];
            }
        } catch (Exception $e) {
        }
        if (isset($status['Uptime'])) {
            $info['uptime'] = round((int)$status['Uptime'] / 3600, 1) . ' 小时';
        }
        try {
            foreach (DB::all("SHOW VARIABLES LIKE 'slow_query_log'") as $r) {
                $info['slow_query'] = strtolower((string)$r['Value']) === 'on' ? '已开启' : '未开启';
            }
            foreach (DB::all("SHOW VARIABLES LIKE 'long_query_time'") as $r) {
                $info['long_query_time'] = $r['Value'] . ' 秒';
            }
            foreach (DB::all("SHOW VARIABLES LIKE 'max_connections'") as $r) {
                $info['max_connections'] = $r['Value'];
            }
            foreach (DB::all("SHOW VARIABLES LIKE 'innodb_buffer_pool_size'") as $r) {
                $info['buffer_pool'] = Uploader::humanSize((int)$r['Value']);
            }
            foreach (DB::all("SHOW VARIABLES LIKE 'datadir'") as $r) {
                $info['data_dir'] = $r['Value'];
            }
        } catch (Exception $e) {
        }
        if (isset($status['Innodb_buffer_pool_pages_total']) && (int)$status['Innodb_buffer_pool_pages_total'] > 0) {
            $used = (int)$status['Innodb_buffer_pool_pages_total'] - (int)(isset($status['Innodb_buffer_pool_pages_free']) ? $status['Innodb_buffer_pool_pages_free'] : 0);
            $info['buffer_used'] = round($used / (int)$status['Innodb_buffer_pool_pages_total'] * 100, 1) . '%';
        }
        return $info;
    }

    public static function suggestions(array $sum, array $server, $missing, $redundant)
    {
        $tips = array();
        if ($missing) {
            $tips[] = '有 ' . count($missing) . ' 个常用索引缺失，列表页与后台筛选会变慢，点「一键补齐索引」即可。';
        }
        if ($redundant) {
            $tips[] = '发现 ' . count($redundant) . ' 个被更长索引覆盖的冗余索引，可手工删除以加快写入（删除前请先备份）。';
        }
        if ($sum['overhead'] > 1024 * 1024) {
            $tips[] = '碎片合计 ' . Uploader::humanSize($sum['overhead']) . '，执行 OPTIMIZE 可以回收空间、提升扫描速度。';
        }
        if ($sum['no_pk']) {
            $tips[] = '这些表没有主键：' . implode('、', $sum['no_pk']) . '，会影响主从复制与行定位，建议加自增主键。';
        }
        if ($sum['myisam']) {
            $tips[] = '仍有 MyISAM 表（' . implode('、', $sum['myisam']) . '），建议转 InnoDB 以获得事务与行锁。';
        }
        if ($server['slow_query'] === '未开启') {
            $tips[] = '慢查询日志未开启，建议 my.cnf 设置 slow_query_log=1、long_query_time=1，便于找出拖慢页面的 SQL。';
        }
        if ($server['buffer_pool'] !== '—') {
            $tips[] = '当前 innodb_buffer_pool_size = ' . $server['buffer_pool'] . '，建议设为物理内存的 50%–70%；使用率 ' . $server['buffer_used'] . '。';
        }
        $tips[] = '定期备份：mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4。';
        $tips[] = '清理类操作只删「过期 / 无主」数据，附件会同时删除本地文件与对象存储副本，执行前建议先备份数据库。';
        return $tips;
    }

    /** 把数据库报错翻译成一句能看懂的话 */
    /** 写数据库维护日志（不抛异常） */
    public static function log($where, $msg)
    {
        if (class_exists('ErrorHandler')) {
            ErrorHandler::log('DB', $where . ' | ' . $msg);
        } else {
            @file_put_contents(ROOT . '/storage/logs/php-error.log', '[' . date('Y-m-d H:i:s') . '] DB ' . $where . ' | ' . $msg . "\n", FILE_APPEND);
        }
    }

    public static function friendly($msg)
    {
        $m = (string)$msg;
        if (stripos($m, 'Access denied') !== false) {
            return '数据库账号权限不足';
        }
        if (stripos($m, 'doesn\'t exist') !== false) {
            return '表不存在';
        }
        if (stripos($m, 'Duplicate key name') !== false) {
            return '索引已存在';
        }
        if (stripos($m, 'is not BASE TABLE') !== false || stripos($m, 'not supported') !== false) {
            return '该引擎不支持此操作';
        }
        if (stripos($m, 'Lock wait timeout') !== false) {
            return '表被锁住，稍后再试';
        }
        if (strpos($m, '2014') !== false || stripos($m, 'unbuffered') !== false) {
            return '连接上有未释放的结果集，已自动换连接重试';
        }
        if (stripos($m, 'syntax error') !== false) {
            return '当前数据库不支持该语法（部分云数据库/兼容库会这样），不影响数据';
        }
        if (stripos($m, 'already up to date') !== false || stripos($m, 'status ok') !== false) {
            return '表状态正常，无需处理';
        }
        // 去掉冗长的 SQLSTATE 前缀，只保留人话
        $m = preg_replace('/^SQLSTATE\[\w+\]:\s*(General error:\s*)?(\d+\s*)?/i', '', $m);
        return mb_substr(trim($m), 0, 120, 'UTF-8');
    }
}
