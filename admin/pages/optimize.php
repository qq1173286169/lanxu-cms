<?php
/** 数据库一键优化 */
if (!Auth::isSuper()) {
    echo '<div class="card"><div class="toast error">' . t('仅超级管理员可执行数据库优化。') . '</div></div>';
    return;
}

$tables = array();
$rows = DB::all('SHOW TABLE STATUS');
foreach ($rows as $r) {
    if (strpos($r['Name'], DB::$prefix) === 0) {
        $r['overhead'] = (int)$r['Data_free'];
        $tables[] = $r;
    }
}
$totalSize = 0;
$totalOverhead = 0;
$totalRows = 0;
foreach ($tables as $t) {
    $totalSize += (int)$t['Data_length'] + (int)$t['Index_length'];
    $totalOverhead += $t['overhead'];
    $totalRows += (int)$t['Rows'];
}

if (is_post() && post_val('act') !== '') {
    $act = strtoupper(post_val('act'));
    if (!in_array($act, array('OPTIMIZE', 'ANALYZE', 'CHECK', 'REPAIR'), true)) {
        flash('error', t('不支持的操作'));
        redirect('/admin/index.php?p=optimize');
    }
    $targets = array();
    foreach ($tables as $t) {
        $targets[] = '`' . $t['Name'] . '`';
    }
    if (!$targets) {
        flash('error', t('没有可操作的数据表'));
        redirect('/admin/index.php?p=optimize');
    }
    $start = microtime(true);
    $okCount = 0;
    $err = '';
    foreach ($targets as $tb) {
        try {
            DB::run($act . ' TABLE ' . $tb);
            $okCount++;
        } catch (Exception $e) {
            $err .= $tb . ': ' . $e->getMessage() . ' ';
        }
    }
    $cost = round((microtime(true) - $start) * 1000);
    audit('数据库优化', $act . ' 数据表 ' . $okCount . ' 个，耗时 ' . $cost . 'ms' . ($err ? '；异常：' . $err : ''), 'database');
    flash($err ? 'error' : 'success', $act . ' ' . t('完成，共 %d 张表，耗时 %d ms', array($okCount, $cost)) . ($err ? '；' . $err : ''));
    redirect('/admin/index.php?p=optimize');
}

/* 一键补齐缺失索引（只增不减，不动业务数据） */
if (is_post() && post_val('act') === 'FIXINDEX') {
    $added = 0;
    $failed = '';
    foreach (moyu_missing_indexes() as $idx) {
        try {
            $cols = '`' . implode('`,`', $idx['cols']) . '`';
            DB::run('ALTER TABLE `' . $idx['table'] . '` ADD INDEX `' . $idx['name'] . '` (' . $cols . ')');
            $added++;
        } catch (Exception $e) {
            $failed .= $idx['table'] . '.' . $idx['name'] . ' ';
        }
    }
    audit('补齐数据库索引', '新增索引 ' . $added . ' 个' . ($failed ? '；失败：' . $failed : ''), 'database');
    flash($failed ? 'error' : 'success', t('已新增 %d 个索引', array($added)) . ($failed ? '；失败：' . $failed : ''));
    redirect('/admin/index.php?p=optimize');
}

/* 清理冗余数据：过期登录失败记录、孤儿附件、缓存文件 */
if (is_post() && post_val('act') === 'CLEANUP') {
    $days = max(1, (int)post_val('days', 30));
    $before = date('Y-m-d H:i:s', time() - $days * 86400);
    $st = DB::run('DELETE FROM ' . DB::table('login_attempts') . ' WHERE created_at < ?', array($before));
    $n1 = $st ? $st->rowCount() : 0;
    $n2 = 0;
    $orphans = DB::all('SELECT * FROM ' . DB::table('attachments') . ' WHERE post_id=0 AND created_at < ?', array($before));
    foreach ($orphans as $a) {
        $f = ROOT . '/uploads/' . $a['path'];
        if (is_file($f)) {
            @unlink($f);
        }
        DB::delete('attachments', 'id=?', array($a['id']));
        $n2++;
    }
    Cache::flush();
    audit('清理冗余数据', '登录记录 ' . $n1 . ' 条；孤儿附件 ' . $n2 . ' 个（早于 ' . $days . ' 天）', 'database');
    flash('success', t('已清理登录失败记录 %d 条、孤儿附件 %d 个，并清空缓存', array($n1, $n2)));
    redirect('/admin/index.php?p=optimize');
}

/**
 * 期望存在的索引（按字段组合判断，不按索引名）
 * 好处：即使已有索引被改名（如 uk_slug），也不会重复创建
 */
function moyu_expected_indexes()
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

/**
 * 读取某张表已有的索引字段组合，返回 array('a,b' => true)
 */
function moyu_index_combos($realTable)
{
    $rows = DB::all('SHOW INDEX FROM `' . $realTable . '`');
    $tmp = array();
    foreach ($rows as $r) {
        $tmp[$r['Key_name']][(int)$r['Seq_in_index']] = $r['Column_name'];
    }
    $out = array();
    foreach ($tmp as $cols) {
        ksort($cols);
        $out[implode(',', $cols)] = true;
    }
    return $out;
}

/**
 * 返回缺失索引：array( array('table'=>, 'name'=>, 'cols'=>array()), ... )
 */
function moyu_missing_indexes()
{
    $missing = array();
    foreach (moyu_expected_indexes() as $tb => $list) {
        $real = DB::raw($tb);
        $combos = moyu_index_combos($real);
        foreach ($list as $item) {
            if (!isset($combos[implode(',', $item[1])])) {
                $missing[] = array('table' => $real, 'name' => $item[0], 'cols' => $item[1]);
            }
        }
    }
    return $missing;
}

/* 统计缺失索引与可清理数据量（按字段组合判断，不依赖索引名） */
$missingIdx = array();
foreach (moyu_missing_indexes() as $idx) {
    $missingIdx[] = str_replace(DB::$prefix, '', $idx['table']) . '(' . implode(',', $idx['cols']) . ')';
}
$oldAttempts = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('login_attempts') . ' WHERE created_at < ?', array(date('Y-m-d H:i:s', time() - 30 * 86400)));
$orphans = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('attachments') . ' WHERE post_id=0');

$noPk = array();
foreach ($tables as $t) {
    $idx = DB::all('SHOW INDEX FROM `' . str_replace('`','',$t['Name']) . '`');
    $has = false;
    foreach ($idx as $i) {
        if ($i['Key_name'] === 'PRIMARY') {
            $has = true;
            break;
        }
    }
    if (!$has) {
        $noPk[] = $t['Name'];
    }
}
$fragmented = array();
foreach ($tables as $t) {
    if ($t['overhead'] > 1024 * 1024) {
        $fragmented[] = $t['Name'];
    }
}
?>
<div class="grid-cards">
  <div class="stat"><div class="bar"></div><div class="label"><?php echo t('数据表数量'); ?></div><div class="num"><?php echo count($tables); ?></div><div class="hint"><?php echo t('前缀'); ?> <?php echo e(DB::$prefix); ?></div></div>
  <div class="stat green"><div class="bar"></div><div class="label"><?php echo t('数据 + 索引大小'); ?></div><div class="num"><?php echo Uploader::humanSize($totalSize); ?></div><div class="hint"><?php echo t('约 %s 行', array(number_format($totalRows))); ?></div></div>
  <div class="stat orange"><div class="bar"></div><div class="label"><?php echo t('碎片空间'); ?></div><div class="num"><?php echo Uploader::humanSize($totalOverhead); ?></div><div class="hint"><?php echo $totalOverhead > 1048576 ? t('建议执行 OPTIMIZE') : t('空间健康'); ?></div></div>
  <div class="stat purple"><div class="bar"></div><div class="label"><?php echo t('无主键表'); ?></div><div class="num"><?php echo count($noPk); ?></div><div class="hint"><?php echo t('无主键会影响主从同步性能'); ?></div></div>
</div>

<div class="card">
  <div class="card-head"><h2><?php echo t('一键优化'); ?></h2><span class="hint"><?php echo t('OPTIMIZE 会重建表并回收碎片，期间该表只读，建议低峰执行'); ?></span></div>
  <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
    <?php echo Security::csrfField(); ?>
    <button class="btn primary" name="act" value="OPTIMIZE" type="submit" data-confirm="<?php echo t('将对所有数据表执行 OPTIMIZE，大表可能需要数十秒，确定继续？'); ?>">⚡ <?php echo t('一键优化所有表'); ?></button>
    <button class="btn" name="act" value="ANALYZE" type="submit"><?php echo t('更新统计信息'); ?></button>
    <button class="btn" name="act" value="CHECK" type="submit"><?php echo t('检查表'); ?></button>
    <button class="btn" name="act" value="REPAIR" type="submit" data-confirm="<?php echo t('REPAIR 仅对 MyISAM 有效，InnoDB 会提示不支持，继续？'); ?>"><?php echo t('修复表'); ?></button>
  </form>
  <div class="hint" style="margin-top:12px">
    <?php if ($fragmented): ?>
      <?php echo t('检测到碎片超过 1MB 的表：'); ?><?php echo e(implode(', ', $fragmented)); ?>
    <?php else: ?>
      <?php echo t('当前没有明显碎片，无需频繁优化。'); ?>
    <?php endif; ?>
    <?php if ($noPk): ?><br><?php echo t('缺少主键：'); ?><?php echo e(implode(', ', $noPk)); ?><?php endif; ?>
  </div>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?php echo t('索引体检'); ?></h2><span class="pill <?php echo $missingIdx ? 'orange' : 'green'; ?>"><?php echo $missingIdx ? count($missingIdx) . ' 个缺失' : '完整'; ?></span></div>
    <p class="hint" style="margin-top:0"><?php echo t('缺索引会让列表页、后台筛选、审计查询变慢（数据量大时尤其明显）。补齐只增不改，安全可重复执行。'); ?></p>
    <?php if ($missingIdx): ?>
      <div class="hint" style="margin:8px 0;line-height:1.9"><?php echo e(implode('、', $missingIdx)); ?></div>
      <form method="post">
        <?php echo Security::csrfField(); ?>
        <button class="btn primary" name="act" value="FIXINDEX" type="submit"><?php echo t('一键补齐索引'); ?></button>
      </form>
    <?php else: ?>
      <div class="hint" style="color:#0e7d55"><?php echo t('所有关键索引都在，无需处理。'); ?></div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head"><h2><?php echo t('冗余数据清理'); ?></h2><span class="pill"><?php echo $oldAttempts + $orphans; ?> <?php echo t('项'); ?></span></div>
    <p class="hint" style="margin-top:0"><?php echo t('清理两类「只增不减」的垃圾：30 天前的登录失败记录（%d 条）、未关联任何文章的孤儿附件（%d 个，会同时删除物理文件）。', array($oldAttempts, $orphans)); ?></p>
    <form method="post" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <?php echo Security::csrfField(); ?>
      <label class="hint" style="margin:0"><?php echo t('保留近'); ?></label>
      <input type="number" name="days" value="30" min="1" max="365" style="width:78px">
      <label class="hint" style="margin:0"><?php echo t('天的数据'); ?></label>
      <button class="btn" name="act" value="CLEANUP" type="submit" data-confirm="<?php echo t('将删除孤儿附件的物理文件，且不可恢复，确定继续？'); ?>"><?php echo t('执行清理'); ?></button>
    </form>
    <div class="hint" style="margin-top:8px"><?php echo t('提示：文章被删除后附件是否保留由「⑧ 安全与上传」中的开关决定，开启保留时这些附件会以孤儿形式存在。'); ?></div>
  </div>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?php echo t('数据表状态'); ?></h2></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th><?php echo t('表名'); ?></th><th><?php echo t('引擎'); ?></th><th><?php echo t('行数'); ?></th><th><?php echo t('数据'); ?></th><th><?php echo t('索引'); ?></th><th><?php echo t('碎片'); ?></th><th><?php echo t('排序规则'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($tables as $t): ?>
          <tr>
            <td><strong><?php echo e(str_replace(DB::$prefix, '', $t['Name'])); ?></strong><div class="muted"><?php echo e($t['Name']); ?></div></td>
            <td><?php echo e($t['Engine']); ?></td>
            <td><?php echo number_format((int)$t['Rows']); ?></td>
            <td><?php echo Uploader::humanSize((int)$t['Data_length']); ?></td>
            <td><?php echo Uploader::humanSize((int)$t['Index_length']); ?></td>
            <td><?php echo $t['overhead'] > 0 ? '<span class="pill orange">' . Uploader::humanSize($t['overhead']) . '</span>' : '—'; ?></td>
            <td class="muted"><?php echo e($t['Collation']); ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h2><?php echo t('性能与安全建议'); ?></h2></div>
    <div class="hint" style="line-height:2">
      <div>· <?php echo t('InnoDB 建议 innodb_buffer_pool_size 设为物理内存的 50%-70%。'); ?></div>
      <div>· <?php echo t('开启 slow_query_log，long_query_time=1，定期分析慢查询。'); ?></div>
      <div>· <?php echo t('文章表已建立 type+status、category_id、published_at 组合索引，避免在 WHERE 中对字段做函数运算。'); ?></div>
      <div>· <?php echo t('评论表按 post_id+status 建索引，审核列表按 created_at 建索引。'); ?></div>
      <div>· <?php echo t('审计日志增长较快，建议每季度清理 90 天前数据（见「安全审计」页）。'); ?></div>
      <div>· <?php echo t('定期备份：mysqldump --single-transaction --routines --triggers。'); ?></div>
    </div>
    <div style="margin-top:14px;padding:12px;background:#f8fafc;border-radius:10px;font-size:12.5px">
      <div><?php echo t('MySQL 版本'); ?>：<strong><?php echo e(DB::val('SELECT VERSION()')); ?></strong></div>
      <div><?php echo t('字符集'); ?>：<strong><?php echo e(DB::val('SELECT @@character_set_database')); ?></strong></div>
      <div><?php echo t('当前连接数'); ?>：<strong><?php echo e(DB::val('SELECT COUNT(*) FROM information_schema.PROCESSLIST')); ?></strong></div>
      <?php $uptime = DB::one("SHOW GLOBAL STATUS LIKE 'Uptime'"); ?>
      <div><?php echo t('已运行'); ?>：<strong><?php echo $uptime ? e(round((int)$uptime['Value'] / 3600, 1)) . ' ' . t('小时') : '—'; ?></strong></div>
    </div>
  </div>
</div>
