<?php
/** 登录提醒设置（站长专属） */
if (!Auth::isSuper()) {
    echo '<div class="card">' . t('只有站长可以修改登录提醒') . '</div>';
    return;
}

if (is_post()) {
    $act = post_val('act');
    if ($act === 'save') {
        foreach (array('login_alert_enable', 'login_alert_ip_change', 'login_alert_daily', 'login_geo_enable') as $k) {
            opt_set($k, isset($_POST[$k]) ? '1' : '0');
        }
        $email = trim((string)post_val('login_alert_email'));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', t('提醒邮箱格式不正确'));
            redirect('/admin/index.php?p=login-alert');
        }
        opt_set('login_alert_email', $email);
        opt_set('login_alert_daily_limit', (string)max(1, min(500, (int)post_val('login_alert_daily_limit'))));
        audit('修改登录提醒', '开关：' . (isset($_POST['login_alert_enable']) ? '开' : '关') . '；邮箱：' . ($email === '' ? '默认站长邮箱' : $email), 'settings');
        flash('success', t('登录提醒设置已保存'));
        redirect('/admin/index.php?p=login-alert');
    }
    if ($act === 'test') {
        $to = trim((string)opt('login_alert_email', ''));
        if ($to === '') {
            $to = trim((string)DB::val('SELECT email FROM ' . DB::table('users') . " WHERE role='admin' AND status=1 AND email<>'' ORDER BY id ASC LIMIT 1"));
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            flash('error', t('还没有可用的收件邮箱，请先填写提醒邮箱'));
            redirect('/admin/index.php?p=login-alert');
        }
        $html = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto"><h2 style="font-size:17px">登录提醒测试</h2><p>这是一封测试邮件。收到它说明当前发信通道（SMTP 或主机 mail()）与收件地址都正常，之后管理员换 IP 登录或当天登录次数超限时会自动提醒。</p><p style="color:#98a2b3;font-size:12px">' . e(opt('site_name')) . ' · ' . date('Y-m-d H:i:s') . '</p></div>';
        $res = Mailer::send($to, '【' . opt('site_name') . '】登录提醒测试', $html);
        audit('测试登录提醒', ($res[0] ? '成功' : '失败') . '：' . $res[1] . '；收件：' . $to, 'settings');
        flash($res[0] ? 'success' : 'error', $res[0] ? t('测试邮件已发送到 %s，请查收', array($to)) : $res[1]);
        redirect('/admin/index.php?p=login-alert');
    }
}

$user = Auth::user();
$todayCount = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('login_attempts') . ' WHERE username=? AND success=1 AND created_at>=?', array($user['username'], date('Y-m-d 00:00:00')));
$recent = DB::all('SELECT * FROM ' . DB::table('audit_logs') . " WHERE action='登录成功' ORDER BY id DESC LIMIT 8");
$alerts = DB::all('SELECT * FROM ' . DB::table('audit_logs') . " WHERE action='登录提醒' ORDER BY id DESC LIMIT 5");
$to = trim((string)opt('login_alert_email', ''));
if ($to === '') {
    $to = (string)DB::val('SELECT email FROM ' . DB::table('users') . " WHERE role='admin' AND status=1 AND email<>'' ORDER BY id ASC LIMIT 1");
}
?>
<div class="two-col" style="align-items:start">
  <div>
    <div class="card">
      <div class="card-head">
        <h2><?php echo t('登录提醒'); ?></h2>
        <span class="pill <?php echo Mailer::ready() ? 'green' : 'orange'; ?>"><?php echo e(Mailer::channelLabel()); ?></span>
      </div>
      <div class="hint" style="margin-bottom:14px"><?php echo t('管理员账号登录时，系统会记录 IP 与归属地；换 IP 登录、或当天登录次数达到阈值时，自动往站长邮箱发一封提醒。后台入口 / 站点地址变更也会强制发安全提醒，且不受这里的开关限制。提醒失败不会影响登录。'); ?></div>
      <?php if (!Mailer::ready()): ?>
        <div class="notice" style="margin-bottom:14px"><?php echo t('当前没有可用的发信通道，登录提醒和地址变更提醒都可能发不出去。'); ?> <a href="<?php echo e(admin_url('p=settings&tab=mail')); ?>"><?php echo t('去配置 SMTP / 主机 mail()'); ?></a></div>
      <?php endif; ?>
      <form method="post" autocomplete="off">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="act" value="save">
        <label class="check"><input type="checkbox" name="login_alert_enable" value="1" <?php echo opt_bool('login_alert_enable', true) ? 'checked' : ''; ?>><span><strong><?php echo t('开启登录提醒邮件'); ?></strong><div class="hint"><?php echo t('邮件总开关；关掉后仍然记录登录与 IP，只是不再给你发邮件'); ?></div></span></label>
        <label class="check"><input type="checkbox" name="login_alert_ip_change" value="1" <?php echo opt_bool('login_alert_ip_change', true) ? 'checked' : ''; ?>><span><strong><?php echo t('换 IP 登录时提醒'); ?></strong><div class="hint"><?php echo t('与这个账号上次登录 IP 不同就发邮件，并附上上次 IP'); ?></div></span></label>
        <label class="check"><input type="checkbox" name="login_alert_daily" value="1" <?php echo opt_bool('login_alert_daily', true) ? 'checked' : ''; ?>><span><strong><?php echo t('当天登录次数超限时提醒'); ?></strong><div class="hint"><?php echo t('同一账号一天内登录达到阈值发一次警告，每天最多一封'); ?></div></span></label>
        <label class="check"><input type="checkbox" name="login_geo_enable" value="1" <?php echo opt_bool('login_geo_enable', true) ? 'checked' : ''; ?>><span><strong><?php echo t('查询 IP 归属地'); ?></strong><div class="hint"><?php echo t('使用公共 IP 库（百度 / 太平洋等）解析省市，结果缓存 7 天；查询超时 1 秒自动跳过，不影响登录速度'); ?></div></span></label>

        <div class="form-row" style="margin-top:12px">
          <div class="field">
            <label class="f"><?php echo t('提醒收件邮箱'); ?></label>
            <input type="email" name="login_alert_email" value="<?php echo e($to); ?>" placeholder="admin@example.com">
            <div class="hint"><?php echo t('留空则自动使用站长账号的注册邮箱；多个邮箱请只填一个。'); ?></div>
          </div>
          <div class="field">
            <label class="f"><?php echo t('每日登录次数阈值'); ?></label>
            <input type="number" name="login_alert_daily_limit" min="1" max="500" value="<?php echo (int)opt('login_alert_daily_limit', 20); ?>">
            <div class="hint"><?php echo t('例如填 20：当天第 20 次登录时发警告邮件。'); ?></div>
          </div>
        </div>
        <div class="toolbar" style="margin-top:6px">
          <button class="btn primary" type="submit"><?php echo t('保存设置'); ?></button>
        </div>
      </form>
      <form method="post" style="margin-top:10px" onsubmit="return confirm('给收件邮箱发一封测试邮件？')">
        <?php echo Security::csrfField(); ?>
        <input type="hidden" name="act" value="test">
        <button class="btn" type="submit"><?php echo t('发送测试邮件'); ?></button>
        <span class="hint"><?php echo t('收件：%s', array($to !== '' ? $to : t('未设置'))); ?></span>
      </form>
    </div>

    <div class="card">
      <div class="card-head"><h2><?php echo t('今日概况'); ?></h2></div>
      <div class="kv-list">
        <div><span><?php echo t('当前账号'); ?></span><strong><?php echo e($user['username']); ?> · <?php echo e($user['role']); ?></strong></div>
        <div><span><?php echo t('今日登录次数'); ?></span><strong><?php echo $todayCount; ?> <?php echo t('次'); ?></strong></div>
        <div><span><?php echo t('最近一次登录 IP'); ?></span><strong><code><?php echo e($user['last_login_ip']); ?></code></strong></div>
        <div><span><?php echo t('最近一次登录时间'); ?></span><strong><?php echo $user['last_login_at'] ? date_fmt($user['last_login_at'], 'Y-m-d H:i:s') : '—'; ?></strong></div>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2><?php echo t('最近登录记录'); ?></h2><span class="hint"><?php echo t('IP 归属地在登录时写入'); ?></span></div>
      <div class="table-wrap">
        <table class="data">
          <thead><tr><th><?php echo t('时间'); ?></th><th><?php echo t('账号 / IP'); ?></th><th><?php echo t('归属地 / 设备'); ?></th></tr></thead>
          <tbody>
          <?php if (!$recent): ?><tr><td colspan="3" class="empty"><?php echo t('暂无记录'); ?></td></tr><?php endif; ?>
          <?php foreach ($recent as $r): ?>
            <tr>
              <td class="muted"><?php echo date_fmt($r['created_at'], 'm-d H:i'); ?></td>
              <td><strong><?php echo e($r['username']); ?></strong><div class="muted"><code><?php echo e($r['ip']); ?></code></div></td>
              <td><div><?php echo e($r['location'] !== '' ? $r['location'] : '—'); ?></div><div class="muted" style="font-size:11.5px"><?php echo e(Security::ua($r['ua'])); ?></div></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="hint" style="margin-top:10px"><?php echo t('升级前产生的旧记录没有归属地，属于正常；之后的登录会自动补上。'); ?></div>
    </div>

    <div class="card">
      <div class="card-head"><h2><?php echo t('最近发出的提醒'); ?></h2></div>
      <div class="table-wrap">
        <table class="data">
          <thead><tr><th><?php echo t('时间'); ?></th><th><?php echo t('内容'); ?></th></tr></thead>
          <tbody>
          <?php if (!$alerts): ?><tr><td colspan="2" class="empty"><?php echo t('还没有发出过提醒'); ?></td></tr><?php endif; ?>
          <?php foreach ($alerts as $a): ?>
            <tr><td class="muted"><?php echo date_fmt($a['created_at'], 'm-d H:i'); ?></td><td class="logdetail"><?php echo e($a['detail']); ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
