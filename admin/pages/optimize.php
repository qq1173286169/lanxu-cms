<?php
/** 数据库一键优化（依赖 app/DbTool.php，所有操作都有异常兜底，不会 500） */
if (!Auth::isSuper()) {
    echo '<div class="card"><div class="toast error">' . t('仅超级管理员可执行数据库优化。') . '</div></div>';
    return;
}

$tables = DbTool::tables();
$sum = DbTool::summary($tables);
$missing = DbTool::missingIndexes();
$redundant = DbTool::redundantIndexes();
$server = DbTool::serverInfo();
$cleanDays = (int)post_val('days', 30);
if ($cleanDays < 1) {
    $cleanDays = 30;
}
$cleanCounts = DbTool::cleanCounts($cleanDays);
$cleanTotal = 0;
foreach ($cleanCounts as $c) {
    $cleanTotal += (int)$c;
}
$draftRows = DbTool::draftList(100);
$draftTotal = isset($cleanCounts['drafts']) ? (int)$cleanCounts['drafts'] : 0;

/* ---------------- 提交处理：所有动作都在渲染前分发 ---------------- */
if (is_post() && post_val('act') !== '') {
    $act = strtoupper(post_val('act'));
    $allowed = array('OPTIMIZE', 'ANALYZE', 'CHECK', 'REPAIR', 'FIXINDEX', 'CLEANUP', 'CLEANUP_ALL');
    if (!in_array($act, $allowed, true)) {
        flash('error', t('不支持的操作'));
        redirect('/admin/index.php?p=optimize');
    }

    if (in_array($act, array('OPTIMIZE', 'ANALYZE', 'CHECK', 'REPAIR'), true)) {
        $onlyFrag = $act === 'OPTIMIZE' && post_val('only_fragmented') === '1';
        $res = DbTool::maintain($act, $onlyFrag, $tables);
        $skip = isset($res['skip']) ? (int)$res['skip'] : 0;
        $msg = t('%s 完成：成功 %d 张，失败 %d 张', array($act, $res['ok'], $res['fail'])) . ($skip > 0 ? t('，另有 %d 张当前数据库不支持该语法（已跳过，不影响数据）', array($skip)) : '') . t('，耗时 %d ms', array($res['ms']));
        if (!empty($res['note'])) {
            $msg = $res['note'];
        }
        $failDetail = array();
        foreach ($res['results'] as $r) {
            if (!$r['ok'] && empty($r['skip'])) {
                $failDetail[] = $r['table'] . '：' . $r['msg'];
            }
        }
        audit('数据库维护', $act . ' 成功 ' . $res['ok'] . ' 张、失败 ' . $res['fail'] . ' 张' . ($skip > 0 ? '、跳过 ' . $skip . ' 张（库不支持）' : ''), 'database');
        // 完整结果留在页面上，方便逐张看哪张失败、为什么失败
        $_SESSION['db_maint'] = array('act' => $act, 'time' => date('Y-m-d H:i:s'), 'results' => $res['results']);
        flash(($res['fail'] > 0) ? 'error' : 'success', $msg . ($failDetail ? '；' . implode('；', array_slice($failDetail, 0, 3)) . (count($failDetail) > 3 ? ' 等 ' . count($failDetail) . ' 张，明细见下方' : '') : ''));
        redirect(admin_url('p=optimize'));
    }

    if ($act === 'FIXINDEX') {
        $res = DbTool::addIndexes($missing);
        audit('补齐数据库索引', '新增 ' . $res['ok'] . ' 个' . ($res['errors'] ? '；失败：' . implode('、', $res['errors']) : ''), 'database');
        flash($res['errors'] ? 'error' : 'success', t('已新增 %d 个索引', array($res['ok'])) . ($res['errors'] ? '；失败：' . implode('、', $res['errors']) : ''));
        redirect(admin_url('p=optimize'));
    }

    if ($act === 'CLEANUP' || $act === 'CLEANUP_ALL') {
        // 草稿属于正文内容，不能混进“一键清理全部”里被静默删掉；必须单独勾选
        $__allCleanKeys = array_keys(DbTool::cleanOptions());
        $keys = $act === 'CLEANUP_ALL'
            ? array_values(array_diff($__allCleanKeys, array('drafts')))
            : (isset($_POST['clean']) && is_array($_POST['clean']) ? array_map('strval', $_POST['clean']) : array());
        if ($act === 'CLEANUP' && !$keys) {
            flash('error', t('请至少勾选一项要清理的内容'));
            redirect(admin_url('p=optimize'));
        }
        // 删除前抓一份清单，清理完成页和审计日志都能看到“到底清了哪些草稿”
        $__draftPreview = in_array('drafts', $keys, true) ? DbTool::draftList(200) : array();
        $done = DbTool::clean($cleanDays, $keys);
        $labels = DbTool::cleanOptions();
        $parts = array();
        $total = 0;
        foreach ($done as $k => $n) {
            $total += (int)$n;
            if ($k === 'drafts') {
                continue; // 草稿在下面单独列出标题
            }
            $parts[] = (isset($labels[$k]) ? $labels[$k] : $k) . ' ' . (int)$n;
        }
        if (!empty($done['drafts'])) {
            $__draftNames = array();
            foreach ($__draftPreview as $__d) {
                $__draftNames[] = '#' . (int)$__d['id'] . '《' . (string)$__d['title'] . '》';
            }
            $parts[] = '草稿文章 ' . (int)$done['drafts'] . ($__draftNames ? '（' . implode('、', array_slice($__draftNames, 0, 10)) . (count($__draftNames) > 10 ? ' 等' : '') . '）' : '');
            $_SESSION['db_clean_drafts'] = array(
                'time' => date('Y-m-d H:i:s'),
                'total' => (int)$done['drafts'],
                'items' => $__draftPreview,
            );
            // 草稿删除后个人中心计数等缓存可能还留着旧数字，维护动作直接清一次
            try { Cache::flush(); } catch (Exception $e) {}
        }
        audit('清理冗余数据', ($act === 'CLEANUP_ALL' ? '一键清理全部；' : '') . '保留近 ' . $cleanDays . ' 天；' . implode('，', $parts), 'database');
        flash('success', t('清理完成，共处理 %d 项：', array($total)) . implode('，', $parts));
        redirect(admin_url('p=optimize'));
    }
}
?>
<?php
$cleanedDrafts = isset($_SESSION['db_clean_drafts']) && is_array($_SESSION['db_clean_drafts']) ? $_SESSION['db_clean_drafts'] : null;
if ($cleanedDrafts) {
    unset($_SESSION['db_clean_drafts']);
}
$maint = isset($_SESSION['db_maint']) && is_array($_SESSION['db_maint']) ? $_SESSION['db_maint'] : null;
if ($maint && !empty($maint['results'])):
?>
<div class="card" style="box-shadow:none;margin-bottom:14px">
  <div class="card-head">
    <h2><?php echo t('最近一次维护结果'); ?> · <?php echo e($maint['act']); ?></h2>
    <span class="hint"><?php echo e($maint['time']); ?></span>
  </div>
  <div style="max-height:320px;overflow:auto">
    <table class="table">
      <thead><tr><th style="width:56px"><?php echo t('结果'); ?></th><th style="width:200px"><?php echo t('数据表'); ?></th><th style="width:80px"><?php echo t('耗时'); ?></th><th><?php echo t('说明'); ?></th></tr></thead>
      <tbody>
      <?php foreach ($maint['results'] as $r): ?>
        <tr>
          <td><?php echo $r['ok'] ? '<span class="pill green">' . t('成功') . '</span>' : '<span class="pill red">' . t('失败') . '</span>'; ?></td>
          <td><code><?php echo e($r['table']); ?></code></td>
          <td><?php echo (int)$r['ms']; ?> ms</td>
          <td style="font-size:12.5px;color:<?php echo $r['ok'] ? '#475569' : '#b42318'; ?>"><?php echo e($r['msg']); ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="hint" style="margin-top:8px"><?php echo t('提示：InnoDB 的 OPTIMIZE / CHECK 在部分云数据库（如兼容 MySQL 的分布式库）会提示语法不支持，属服务端限制，不影响数据安全。'); ?></div>
</div>
<?php endif; ?>

<?php if ($cleanedDrafts): ?>
<div class="card" style="border:1px solid #fecaca;box-shadow:none;margin-bottom:14px">
  <div class="card-head">
    <h2 style="color:#b42318"><?php echo t('本次清理的草稿'); ?></h2>
    <span class="hint"><?php echo e($cleanedDrafts['time']); ?> · <?php echo t('共 %d 篇', array((int)$cleanedDrafts['total'])); ?></span>
  </div>
  <p class="hint" style="margin-top:0;color:#b42318"><?php echo t('这些草稿已经从数据库删除，正文不可恢复。下面是删除前的记录，方便核对到底清了什么。'); ?></p>
  <?php if (!empty($cleanedDrafts['items'])): ?>
    <div class="table-wrap" style="max-height:320px;overflow:auto">
      <table class="data">
        <thead><tr><th style="width:64px">ID</th><th><?php echo t('草稿标题'); ?></th><th style="width:150px"><?php echo t('作者'); ?></th><th style="width:170px"><?php echo t('最后修改'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($cleanedDrafts['items'] as $d): $__t = trim((string)$d['title']); ?>
          <tr>
            <td>#<?php echo (int)$d['id']; ?></td>
            <td><strong><?php echo e($__t !== '' ? $__t : t('（无标题草稿）')); ?></strong></td>
            <td><?php echo e($d['username'] ? $d['username'] : '—'); ?></td>
            <td><?php echo e($d['updated_at'] ? $d['updated_at'] : ($d['created_at'] ? $d['created_at'] : '—')); ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ((int)$cleanedDrafts['total'] > count($cleanedDrafts['items'])): ?>
      <div class="hint" style="margin-top:6px"><?php echo t('共 %d 篇，这里只显示前 %d 篇。', array((int)$cleanedDrafts['total'], count($cleanedDrafts['items']))); ?></div>
    <?php endif; ?>
  <?php else: ?>
    <div class="hint"><?php echo t('没有拿到删除前的草稿清单，请以操作审计日志为准。'); ?></div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="notice" style="margin-bottom:14px">
  <?php echo t('这里的操作都安全：OPTIMIZE 只重建表回收碎片、不删数据；清理只删过期与无主数据。执行前仍建议先备份数据库。'); ?>
</div>

<div class="grid-cards">
  <div class="stat"><div class="bar"></div><div class="label"><?php echo t('数据表数量'); ?></div><div class="num"><?php echo (int)$sum['count']; ?></div><div class="hint"><?php echo t('前缀'); ?> <?php echo e(DB::$prefix); ?></div></div>
  <div class="stat green"><div class="bar"></div><div class="label"><?php echo t('数据 + 索引大小'); ?></div><div class="num"><?php echo Uploader::humanSize($sum['size']); ?></div><div class="hint"><?php echo t('约 %s 行', array(number_format($sum['rows']))); ?></div></div>
  <div class="stat orange"><div class="bar"></div><div class="label"><?php echo t('碎片空间'); ?></div><div class="num"><?php echo Uploader::humanSize($sum['overhead']); ?></div><div class="hint"><?php echo $sum['overhead'] > 1048576 ? t('建议执行 OPTIMIZE') : t('空间健康'); ?></div></div>
  <div class="stat purple"><div class="bar"></div><div class="label"><?php echo t('可清理项'); ?></div><div class="num"><?php echo (int)$cleanTotal; ?></div><div class="hint"><?php echo t('过期 / 无主数据'); ?></div></div>
</div>

<div class="card">
  <div class="card-head"><h2><?php echo t('一键优化'); ?></h2><span class="hint"><?php echo t('逐表执行，单表失败不影响其他表'); ?></span></div>
  <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
    <?php echo Security::csrfField(); ?>
    <label class="check" style="margin:0"><input type="checkbox" name="only_fragmented" value="1" checked><span><?php echo t('只优化有碎片的表（更快）'); ?></span></label>
    <button class="btn primary" name="act" value="OPTIMIZE" type="submit" data-confirm="<?php echo t('将执行 OPTIMIZE 重建表并回收碎片，期间该表只读，建议低峰执行。继续？'); ?>"><?php echo icon('activity', '', 15); ?> <?php echo t('开始优化'); ?></button>
    <button class="btn" name="act" value="ANALYZE" type="submit"><?php echo t('更新统计信息'); ?></button>
    <button class="btn" name="act" value="CHECK" type="submit"><?php echo t('检查表'); ?></button>
    <button class="btn" name="act" value="REPAIR" type="submit" data-confirm="<?php echo t('REPAIR 只对 MyISAM 表有效，InnoDB 会被自动跳过。继续？'); ?>"><?php echo t('修复表'); ?></button>
  </form>
  <div class="hint" style="margin-top:12px;line-height:1.9">
    <?php if ($sum['fragmented']): ?>
      <?php echo t('碎片超过 1MB 的表：'); ?><?php echo e(implode('、', $sum['fragmented'])); ?><br>
    <?php else: ?>
      <?php echo t('当前没有明显碎片，无需频繁优化；每月一次足够。'); ?><br>
    <?php endif; ?>
    <?php echo t('OPTIMIZE 按表逐个执行并记录耗时，几十万行的大表可能各需数秒到数十秒。'); ?>
  </div>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?php echo t('索引体检'); ?></h2><span class="pill <?php echo $missing ? 'orange' : 'green'; ?>"><?php echo $missing ? count($missing) . ' 个缺失' : '完整'; ?></span></div>
    <p class="hint" style="margin-top:0"><?php echo t('按「字段组合」判断而不是按索引名，改过名的索引不会重复创建；补齐只增不改，可重复执行。'); ?></p>
    <?php if ($missing): ?>
      <div class="hint" style="margin:8px 0;line-height:1.9">
        <?php foreach ($missing as $m): ?>
          <div>· <?php echo e($m['short']); ?>（<?php echo e(implode(', ', $m['cols'])); ?>）</div>
        <?php endforeach; ?>
      </div>
      <form method="post">
        <?php echo Security::csrfField(); ?>
        <button class="btn primary" name="act" value="FIXINDEX" type="submit"><?php echo t('一键补齐索引'); ?></button>
      </form>
    <?php else: ?>
      <div class="hint" style="color:#0e7d55"><?php echo t('所有关键索引都在，无需处理。'); ?></div>
    <?php endif; ?>

    <?php if ($redundant): ?>
      <div style="margin-top:14px;padding-top:12px;border-top:1px dashed var(--line)">
        <div class="hint" style="margin:0 0 6px"><strong><?php echo t('冗余索引（可手工删除）'); ?></strong></div>
        <div class="hint" style="line-height:1.9">
          <?php foreach (array_slice($redundant, 0, 8) as $r): ?>
            <div>· <?php echo e($r['table']); ?>：<?php echo e($r['name']); ?>（<?php echo e($r['cols']); ?>）已被 <?php echo e($r['covered_by']); ?> 覆盖</div>
          <?php endforeach; ?>
        </div>
        <div class="hint" style="margin-top:6px"><?php echo t('删除示例：ALTER TABLE 表名 DROP INDEX 索引名；冗余索引只浪费写入性能，不影响数据。'); ?></div>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head"><h2><?php echo t('草稿清单'); ?></h2><span class="pill"><?php echo (int)$draftTotal; ?> <?php echo t('篇'); ?></span></div>
    <p class="hint" style="margin-top:0"><?php echo t('这里列出所有未发布草稿。删除入口在下方「数据清理」：勾选「草稿文章」后执行，已发布文章不会受影响。'); ?></p>
    <?php if (!$draftRows): ?>
      <div class="hint" style="padding:10px 12px;background:#f8fafc;border:1px dashed var(--line);border-radius:10px"><?php echo t('当前没有草稿。'); ?></div>
    <?php else: ?>
      <div class="table-wrap" style="max-height:300px;overflow:auto">
        <table class="data">
          <thead><tr><th style="width:64px">ID</th><th><?php echo t('草稿标题'); ?></th><th style="width:130px"><?php echo t('作者'); ?></th><th style="width:160px"><?php echo t('最后修改'); ?></th><th style="width:92px"><?php echo t('正文大小'); ?></th><th style="width:64px"><?php echo t('操作'); ?></th></tr></thead>
          <tbody>
          <?php foreach ($draftRows as $d): $__t = trim((string)$d['title']); $__b = (int)$d['content_size']; $__size = $__b >= 1048576 ? round($__b / 1048576, 1) . ' MB' : ($__b >= 1024 ? round($__b / 1024, 1) . ' KB' : $__b . ' B'); ?>
            <tr>
              <td>#<?php echo (int)$d['id']; ?></td>
              <td><strong><?php echo e($__t !== '' ? $__t : t('（无标题草稿）')); ?></strong></td>
              <td><?php echo e($d['username'] ? $d['username'] : '—'); ?></td>
              <td><?php echo e($d['updated_at'] ? $d['updated_at'] : ($d['created_at'] ? $d['created_at'] : '—')); ?></td>
              <td><?php echo e($__size); ?></td>
              <td><a class="btn small" href="<?php echo e(admin_url('p=post-edit&id=' . (int)$d['id'])); ?>" target="_blank" rel="noopener"><?php echo t('编辑'); ?></a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($draftTotal > count($draftRows)): ?>
        <div class="hint" style="margin-top:6px"><?php echo t('共 %d 篇，这里只显示最近修改的前 %d 篇。', array((int)$draftTotal, count($draftRows))); ?></div>
      <?php endif; ?>
      <div class="hint" style="margin-top:6px;color:#b45309"><?php echo t('草稿清理不受保留天数影响，勾选后会删除所有未发布草稿；同时删除正文、标签关联和评论。草稿里用过的图片文件仍保留在附件库，可在「残留附件」中按保留天数清理。'); ?></div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head"><h2><?php echo t('数据清理'); ?></h2><span class="pill"><?php echo (int)$cleanTotal; ?> <?php echo t('项'); ?></span></div>
    <p class="hint" style="margin-top:0"><?php echo t('只删「过期 / 无主」数据与手动勾选的草稿；正常文章、评论与附件不动。附件会同时删除本地文件与对象存储副本。'); ?></p>
    <form method="post">
      <?php echo Security::csrfField(); ?>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:10px 12px;margin-bottom:10px;background:#fff7ed;border:1px solid #fed7aa;border-radius:10px">
        <button class="btn danger" name="act" value="CLEANUP_ALL" type="submit" data-confirm="将一键清理全部过期日志、验证码、无主标签、无主附件和缓存文件，其中文件删除后不可恢复；草稿文章不会在一键清理中删除。确定继续？"><?php echo icon('trash-2', '', 15); ?> <?php echo t('一键清理全部冗余数据'); ?></button>
        <span class="hint" style="margin:0"><?php echo t('不用逐项勾选；下方保留天数仍然生效。草稿属于正文，需在下面单独勾选，不会被一键清理。'); ?></span>
      </div>
      <div class="form-row" style="grid-template-columns:1fr 1fr;gap:4px 14px;margin-bottom:8px">
        <?php foreach (DbTool::cleanOptions() as $k => $label): $n = isset($cleanCounts[$k]) ? (int)$cleanCounts[$k] : 0; $__auto = $n > 0 && $k !== 'drafts'; ?>
          <label class="check"><input type="checkbox" name="clean[]" value="<?php echo e($k); ?>" <?php echo $__auto ? 'checked' : ''; ?>><span><?php echo e($label); ?> <em style="color:#93a0b1"><?php echo (int)$n; ?></em><?php if ($k === 'drafts'): ?> <em style="color:#b45309"><?php echo t('需手动勾选'); ?></em><?php endif; ?></span></label>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <label class="hint" style="margin:0"><?php echo t('保留近'); ?></label>
        <input type="number" name="days" value="<?php echo (int)$cleanDays; ?>" min="1" max="3650" style="width:82px">
        <label class="hint" style="margin:0"><?php echo t('天的记录'); ?></label>
        <button class="btn" name="act" value="CLEANUP" type="submit" data-confirm="<?php echo t('将删除勾选的数据；如果勾选了草稿文章，草稿正文会永久删除且不可恢复。孤儿附件会同时删除文件。确定继续？'); ?>"><?php echo t('执行清理'); ?></button>
      </div>
    </form>
    <div class="hint" style="margin-top:8px"><?php echo t('验证码按「已过期」判断，与保留天数无关；审计日志与推送日志按上面的天数处理。草稿必须手动勾选、不受保留天数影响，删除后会保留一份清单。'); ?></div>
  </div>
</div>

<div class="card">
  <div class="card-head"><h2><?php echo t('数据表状态'); ?></h2><span class="hint"><?php echo t('按占用空间从大到小'); ?></span></div>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th><?php echo t('表名'); ?></th><th><?php echo t('引擎'); ?></th><th><?php echo t('行数'); ?></th><th><?php echo t('数据'); ?></th><th><?php echo t('索引'); ?></th><th><?php echo t('碎片'); ?></th><th><?php echo t('主键'); ?></th><th><?php echo t('排序规则'); ?></th></tr></thead>
      <tbody>
      <?php foreach ($tables as $t): ?>
        <tr>
          <td><strong><?php echo e($t['short']); ?></strong><div class="muted"><?php echo e($t['name']); ?></div></td>
          <td><?php echo e($t['engine'] !== '' ? $t['engine'] : '—'); ?></td>
          <td><?php echo number_format((int)$t['rows']); ?></td>
          <td><?php echo Uploader::humanSize($t['data']); ?></td>
          <td><?php echo Uploader::humanSize($t['index']); ?></td>
          <td><?php echo $t['overhead'] > 0 ? '<span class="pill orange">' . Uploader::humanSize($t['overhead']) . '</span>' : '—'; ?></td>
          <td><?php echo in_array($t['short'], $sum['no_pk'], true) ? '<span class="pill orange">' . t('缺失') . '</span>' : '✓'; ?></td>
          <td class="muted"><?php echo e($t['collation'] !== '' ? $t['collation'] : '—'); ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?php echo t('服务器状态'); ?></h2></div>
    <div class="hint" style="line-height:2">
      <div><?php echo t('MySQL 版本'); ?>：<strong><?php echo e($server['version']); ?></strong></div>
      <div><?php echo t('字符集'); ?>：<strong><?php echo e($server['charset']); ?></strong></div>
      <div><?php echo t('当前连接数'); ?>：<strong><?php echo e($server['connections']); ?></strong>（max <?php echo e($server['max_connections']); ?>）</div>
      <div><?php echo t('已运行'); ?>：<strong><?php echo e($server['uptime']); ?></strong></div>
      <div><?php echo t('慢查询日志'); ?>：<strong><?php echo e($server['slow_query']); ?></strong>（long_query_time <?php echo e($server['long_query_time']); ?>）</div>
      <div>innodb_buffer_pool_size：<strong><?php echo e($server['buffer_pool']); ?></strong>，使用率 <?php echo e($server['buffer_used']); ?></div>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h2><?php echo t('优化建议'); ?></h2></div>
    <div class="hint" style="line-height:2">
      <?php foreach (DbTool::suggestions($sum, $server, $missing, $redundant) as $tip): ?>
        <div>· <?php echo e($tip); ?></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
