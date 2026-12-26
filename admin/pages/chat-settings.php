<?php
/**
 * 在线客服 · 独立设置页（v1.3.0）
 * 之前客服开关散落在「系统设置 → 前台功能」里，和一堆开关混在一起，
 * 这里单独成页：总开关、外观、快捷问题、图片、离线留言、图片清理一次看全。
 */
if (!Auth::isSuper()) {
    echo '<div class="card"><div class="toast error">' . t('只有站长（超级管理员）可以修改客服设置。') . '</div></div>';
    return;
}

/* ---------------- 小工具：本页专用表单片段 ---------------- */
function cs_text($key, $label, $hint = '', $type = 'text', $ph = '')
{
    $val = (string)opt($key, '');
    echo '<label class="f" style="display:block;margin-bottom:12px">' . e($label);
    echo '<input type="' . e($type) . '" name="' . e($key) . '" value="' . e($val) . '" placeholder="' . e($ph) . '" style="width:100%;margin-top:5px"' . ($type === 'color' ? ' class="color-input"' : '') . '>';
    if ($hint !== '') {
        echo '<span class="hint" style="display:block;margin-top:4px;font-weight:400">' . e($hint) . '</span>';
    }
    echo '</label>';
}
function cs_check($key, $label, $hint = '')
{
    echo '<label class="check" style="display:flex;gap:10px;align-items:flex-start;margin-bottom:12px">';
    echo '<input type="checkbox" name="' . e($key) . '" value="1"' . (opt_bool($key) ? ' checked' : '') . ' style="margin-top:2px">';
    echo '<span><strong>' . e($label) . '</strong>';
    if ($hint !== '') {
        echo '<span class="hint" style="display:block;font-weight:400">' . e($hint) . '</span>';
    }
    echo '</span></label>';
}

/* ---------------- 解除单个 IP 拉黑 ---------------- */
if (is_post() && post_val('act') === 'unblock') {
    if (!Security::csrfCheck()) {
        flash('error', t('页面已过期，请刷新后重试'));
        redirect(admin_url('p=chat-settings'));
    }
    $ip = trim((string)post_val('ip'));
    if ($ip !== '' && Chat::unblockIp($ip)) {
        audit('解除拉黑客服IP', $ip, 'chat');
        flash('success', t('已解除对 %s 的限制', array($ip)));
    } else {
        flash('error', t('IP 不合法或已经不在黑名单里'));
    }
    redirect(admin_url('p=chat-settings'));
}

/* ---------------- 保存设置 ---------------- */
$boolKeys = array('chat_enable', 'chat_autopopup', 'chat_mobile', 'chat_img', 'chat_offline_email');
$textKeys = array('chat_name', 'chat_avatar', 'chat_color', 'chat_welcome', 'chat_worktime', 'chat_quick', 'chat_email', 'chat_img_max', 'chat_rate', 'chat_blocked_ips');

if (is_post() && post_val('act') === 'save') {
    if (!Security::csrfCheck()) {
        flash('error', t('页面已过期，请刷新后重试'));
        redirect(admin_url('p=chat-settings'));
    }
    $changed = array();
    foreach ($boolKeys as $k) {
        $old = opt($k, '');
        $new = isset($_POST[$k]) ? '1' : '0';
        if ((string)$old !== $new) {
            opt_set($k, $new);
            $changed[] = $k . '：' . ((string)$old === '' ? t('未设置') : $old) . ' → ' . $new;
        }
    }
    foreach ($textKeys as $k) {
        if (!isset($_POST[$k])) {
            continue;
        }
        $new = trim((string)$_POST[$k]);
        if ($k === 'chat_color') {
            $new = preg_match('/^#[0-9a-fA-F]{6}$/', $new) ? strtolower($new) : '#3b6cf0';
        }
        if ($k === 'chat_img_max') {
            $new = (string)max(1, min(10, (int)$new));
        }
        if ($k === 'chat_rate') {
            $new = (string)max(3, min(60, (int)$new));
        }
        if ($k === 'chat_blocked_ips') {
            $clean = array();
            foreach (preg_split('/[\r\n,]+/', $new) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (filter_var($line, FILTER_VALIDATE_IP) || preg_match('#^\d{1,3}(\.\d{1,3}){2,3}\.\*$#', $line)) {
                    $clean[] = $line;
                }
            }
            $clean = array_slice(array_values(array_unique($clean)), -2000);
            $new = implode("\n", $clean);
        }
        if ($k === 'chat_email' && $new !== '' && !filter_var($new, FILTER_VALIDATE_EMAIL)) {
            flash('error', t('接收留言的邮箱格式不正确'));
            redirect(admin_url('p=chat-settings'));
        }
        if ($k === 'chat_quick') {
            $new = mb_substr($new, 0, 500);
        }
        $old = (string)opt($k, '');
        if ($old !== $new) {
            opt_set($k, $new);
            if (!($old === '' && $new === '')) {
                $changed[] = $k . '：' . ($old === '' ? t('未设置') : mb_substr($old, 0, 20)) . ' → ' . mb_substr($new, 0, 20);
            }
        }
    }
    Cache::flush();
    audit('修改客服设置', $changed ? '变更 ' . count($changed) . ' 项：' . implode('；', array_slice($changed, 0, 10)) : '无变化', 'chat');
    flash('success', $changed ? t('客服设置已保存') : t('没有检测到修改'));
    redirect(admin_url('p=chat-settings'));
}

/* ---------------- 删除单张客服图片 ---------------- */
if (is_post() && post_val('act') === 'delimg') {
    if (!Security::csrfCheck()) {
        flash('error', t('页面已过期，请刷新后重试'));
        redirect(admin_url('p=chat-settings'));
    }
    $img = (string)post_val('img');
    if (preg_match('#^/uploads/chat/[A-Za-z0-9_\-/\.]+\.(?:jpg|jpeg|png|gif|webp)$#i', $img)) {
        $abs = ROOT . $img;
        if (is_file($abs)) {
            @unlink($abs);
        }
        DB::run('UPDATE ' . DB::table('chat_messages') . ' SET content=? WHERE content=?', array('[图片已删除]', '[img]' . $img . '[/img]'));
        audit('删除客服图片', $img, 'chat');
        flash('success', t('已删除：%s', array($img)));
    } else {
        flash('error', t('图片地址不合法'));
    }
    redirect(admin_url('p=chat-settings'));
}

/* ---------------- 批量清理过期客服图片 ---------------- */
if (is_post() && post_val('act') === 'clean') {
    if (!Security::csrfCheck()) {
        flash('error', t('页面已过期，请刷新后重试'));
        redirect(admin_url('p=chat-settings'));
    }
    $days = max(1, min(3650, (int)post_val('days', 90)));
    $cut = time() - $days * 86400;
    $n = 0;
    $bytes = 0;
    foreach ((array)glob(ROOT . '/uploads/chat/*/*') as $f) {
        if (!is_file($f)) {
            continue;
        }
        if (@filemtime($f) < $cut) {
            $bytes += (int)@filesize($f);
            if (@unlink($f)) {
                $rel = '/uploads/chat/' . basename(dirname($f)) . '/' . basename($f);
                DB::run('UPDATE ' . DB::table('chat_messages') . ' SET content=? WHERE content=?', array('[图片已删除]', '[img]' . $rel . '[/img]'));
                $n++;
            }
        }
    }
    audit('清理客服图片', '删除 ' . $n . ' 张，释放 ' . Uploader::humanSize($bytes), 'chat');
    flash('success', t('已清理 %d 张图片，释放 %s', array($n, Uploader::humanSize($bytes))));
    redirect(admin_url('p=chat-settings'));
}

/* ---------------- 列出客服图片（按时间倒序，最多 300 张） ---------------- */
$files = array();
$totalBytes = 0;
foreach ((array)glob(ROOT . '/uploads/chat/*/*') as $f) {
    if (!is_file($f)) {
        continue;
    }
    $totalBytes += (int)@filesize($f);
    $files[] = array(
        'abs' => $f,
        'rel' => '/uploads/chat/' . basename(dirname($f)) . '/' . basename($f),
        'size' => (int)@filesize($f),
        'time' => (int)@filemtime($f),
    );
}
usort($files, function ($a, $b) { return $b['time'] - $a['time']; });
$fileTotal = count($files);
$files = array_slice($files, 0, 300);
?>
<div class="page-head">
  <div>
    <h1><?php echo t('客服设置'); ?></h1>
    <p class="muted"><?php echo t('右下角气泡的开关、外观、快捷问题、图片与留言邮箱都在这里；改完立刻生效。'); ?></p>
  </div>
  <div style="display:flex;gap:8px">
    <a class="btn" href="<?php echo e(admin_url('p=chat')); ?>"><?php echo t('打开客服会话'); ?> →</a>
    <a class="btn" href="<?php echo e(site_url('/')); ?>" target="_blank"><?php echo t('前台看效果'); ?></a>
  </div>
</div>

<div class="two-col" style="align-items:flex-start">
  <form method="post" class="card">
    <?php echo Security::csrfField(); ?>
    <input type="hidden" name="act" value="save">
    <div class="card-head">
      <h2><?php echo t('基础开关'); ?></h2>
      <span class="pill <?php echo opt_bool('chat_enable') ? 'green' : ''; ?>"><?php echo opt_bool('chat_enable') ? t('已开启') : t('已关闭'); ?></span>
    </div>
    <?php
    cs_check('chat_enable', t('开启右下角在线客服'), t('总开关。关闭后前台不显示气泡，历史会话仍保留在后台。'));
    cs_check('chat_mobile', t('手机端全屏展开'), t('手机打开时客服面板从底部全屏弹出，输入框更大，适配刘海屏安全区。'));
    cs_check('chat_autopopup', t('首次访问自动展开一次'), t('同一次浏览只自动弹一次，不会反复打扰访客。'));
    ?>

    <div class="card-head" style="margin-top:6px"><h2><?php echo t('外观与文案'); ?></h2></div>
    <div class="form-row">
      <?php cs_text('chat_name', t('客服名称'), t('留空则显示站点名称'), 'text', opt('site_name')); ?>
      <?php cs_text('chat_color', t('主题色'), t('气泡、标题栏、发送按钮都用这个颜色'), 'color'); ?>
    </div>
    <?php
    cs_text('chat_avatar', t('客服头像地址'), t('填 https:// 开头的图片地址；留空则显示名称首字'), 'text', 'https://');
    cs_text('chat_welcome', t('欢迎语'), t('打开面板的第一句话'), 'text');
    cs_text('chat_worktime', t('服务时间提示'), t('例如：每天 9:00 - 22:00'), 'text');
    ?>

    <div class="card-head" style="margin-top:6px"><h2><?php echo t('快捷问题'); ?></h2></div>
    <label class="f" style="display:block"><?php echo t('一行一个，访客点一下就能直接发送'); ?>
      <textarea name="chat_quick" rows="5" style="width:100%;margin-top:5px" placeholder="怎么投稿？&#10;能转载文章吗？"><?php echo e(opt('chat_quick', '')); ?></textarea>
    </label>

    <div class="card-head" style="margin-top:6px"><h2><?php echo t('图片与离线留言'); ?></h2></div>
    <?php
    cs_check('chat_img', t('允许登录用户发图片'), t('未登录访客不能发图；登录用户每个会话最多 2 张，支持 jpg / png / gif / webp'));
    cs_text('chat_img_max', t('单张图片大小上限（MB）'), t('建议 2 MB，太大访客上传慢、也占空间'), 'number', '2');
    cs_check('chat_offline_email', t('站长离线时把留言发到邮箱'), t('需要先在「系统设置 → 邮件」里配置好 SMTP，否则只写库不发信'));
    cs_text('chat_email', t('接收留言的邮箱'), t('留空则用站点管理员邮箱'), 'email');
    ?>
    <div class="card-head" style="margin-top:6px"><h2><?php echo t('防恶意轰炸'); ?></h2></div>
    <?php
    cs_text('chat_rate', t('单个 IP 每分钟最多发几条'), t('默认 12 条。超过就提示「发得太快」，不会写库，防止有人刷爆数据库'), 'number', '12');
    ?>
    <label class="f" style="display:block"><?php echo t('IP 黑名单'); ?>
      <textarea name="chat_blocked_ips" rows="6" style="width:100%;margin-top:5px" placeholder="36.162.168.23&#10;114.114.114.*"><?php echo e(opt('chat_blocked_ips', '')); ?></textarea>
      <span class="hint" style="display:block;margin-top:4px"><?php echo t('一行一个 IP，支持 114.114.114.* 这种整段封禁；被拉黑的访客连轮询都拿不到数据。也可以直接在「客服会话」页点「拉黑此 IP」。'); ?></span>
    </label>
    <?php if (Chat::blockedIps()): ?>
      <div class="hint" style="margin-top:6px"><?php echo t('当前已拉黑 %d 个 IP。', array(count(Chat::blockedIps()))); ?></div>
    <?php endif; ?>
    <div style="display:flex;gap:10px;align-items:center;margin-top:6px">
      <button class="btn primary" type="submit"><?php echo t('保存设置'); ?></button>
      <span class="hint"><?php echo t('保存后会自动刷新缓存，前台立即生效。'); ?></span>
    </div>
  </form>

  <?php $__blocked = Chat::blockedIps(); ?>
  <?php if ($__blocked): ?>
    <div class="card" style="margin-top:16px">
      <div class="card-head"><h2><?php echo t('已拉黑的 IP'); ?></h2><span class="hint"><?php echo t('点一下即可解除，不用手动改上面的文本框'); ?></span></div>
      <div style="display:flex;flex-wrap:wrap;gap:8px">
        <?php foreach ($__blocked as $__ip): ?>
          <form method="post" style="display:inline-flex;align-items:center;gap:6px;background:#f8fafc;border:1px solid var(--line);border-radius:999px;padding:4px 6px 4px 12px">
            <?php echo Security::csrfField(); ?>
            <input type="hidden" name="act" value="unblock">
            <input type="hidden" name="ip" value="<?php echo e($__ip); ?>">
            <code style="font-size:12px"><?php echo e($__ip); ?></code>
            <button class="btn small" type="submit" onclick="return confirm('解除 <?php echo e($__ip); ?> 的拉黑？')"><?php echo t('解除'); ?></button>
          </form>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="card-head">
      <h2><?php echo t('客服图片'); ?></h2>
      <span class="hint"><?php echo t('共 %d 张 · %s', array($fileTotal, Uploader::humanSize($totalBytes))); ?></span>
    </div>
    <div class="hint" style="margin-bottom:10px">
      <?php echo t('访客与站长在客服里发的图片都存在 uploads/chat/ 下。删除后对应消息显示为「图片已删除」，不会留下裂图。'); ?>
    </div>
    <form method="post" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:12px" onsubmit="return confirm('确定清理这些旧图片？删除后不可恢复')">
      <?php echo Security::csrfField(); ?>
      <input type="hidden" name="act" value="clean">
      <span class="hint"><?php echo t('清理超过'); ?></span>
      <input type="number" name="days" value="90" min="1" max="3650" style="width:80px">
      <span class="hint"><?php echo t('天的图片'); ?></span>
      <button class="btn small" type="submit"><?php echo t('批量清理'); ?></button>
    </form>
    <?php if (!$files): ?>
      <div class="empty"><?php echo t('还没有客服图片。'); ?></div>
    <?php else: ?>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:10px;max-height:520px;overflow:auto">
        <?php foreach ($files as $f): ?>
          <div style="border:1px solid var(--line);border-radius:10px;overflow:hidden;background:#fff">
            <a href="<?php echo e(upload_url($f['rel'])); ?>" target="_blank" rel="noopener" style="display:block;height:92px;background:#f1f5fb">
              <img src="<?php echo e(upload_url($f['rel'])); ?>" alt="" loading="lazy" style="width:100%;height:100%;object-fit:cover">
            </a>
            <div style="padding:6px 8px;font-size:11.5px;color:#64748b">
              <div><?php echo e(Uploader::humanSize($f['size'])); ?> · <?php echo e(date('m-d H:i', $f['time'])); ?></div>
              <form method="post" onsubmit="return confirm('删除这张图片？')" style="margin-top:4px">
                <?php echo Security::csrfField(); ?>
                <input type="hidden" name="act" value="delimg">
                <input type="hidden" name="img" value="<?php echo e($f['rel']); ?>">
                <button class="btn small" type="submit" style="width:100%"><?php echo t('删除'); ?></button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($fileTotal > 300): ?>
        <div class="hint" style="margin-top:8px"><?php echo t('只显示最近 300 张，其余请用「批量清理」处理。'); ?></div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
