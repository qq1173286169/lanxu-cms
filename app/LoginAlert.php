<?php
/**
 * 管理员登录提醒
 * - 记录登录 IP 归属地（公共 IP 库，结果缓存 7 天，查询超时不影响登录）
 * - 换 IP 登录、或当天登录次数达到阈值时，给站长邮箱发提醒
 * - 所有网络请求都有超时与兜底，绝不因为提醒失败让登录报 500
 */
class LoginAlert
{
    /** 登录成功后调用；$logId 为本次审计日志 ID，用来回填归属地 */
    public static function handle($user, $oldIp = '', $oldAt = '', $logId = 0)
    {
        try {
            $ip = Security::ip();
            $alertOn = opt_bool('login_alert_enable', true);
            $geoOn = opt_bool('login_geo_enable', true);
            if (!$alertOn && !$geoOn) {
                return;
            }
            $geo = $geoOn ? self::geo($ip) : '';
            if ($logId > 0 && $geo !== '') {
                DB::update('audit_logs', array('location' => mb_substr($geo, 0, 120)), 'id=:w_id', array('w_id' => (int)$logId));
            }
            if (!$alertOn) {
                return;
            }
            $role = isset($user['role']) ? (string)$user['role'] : '';
            if (!in_array($role, array('admin', 'editor'), true)) {
                return;
            }
            $to = trim((string)opt('login_alert_email', ''));
            if ($to === '') {
                $to = trim((string)DB::val('SELECT email FROM ' . DB::table('users') . " WHERE role='admin' AND status=1 AND email<>'' ORDER BY id ASC LIMIT 1"));
            }
            if ($to === '') {
                $to = trim((string)opt('contact_email', ''));
            }
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            $reasons = array();
            if (opt_bool('login_alert_ip_change', true) && $oldIp !== '' && $oldIp !== $ip) {
                $reasons[] = '登录 IP 发生变化（上次：' . $oldIp . '）';
            }
            $todayCount = 0;
            $dailyHit = false;
            if (opt_bool('login_alert_daily', true)) {
                $limit = max(1, (int)opt('login_alert_daily_limit', 20));
                $todayCount = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('login_attempts') . ' WHERE username=? AND success=1 AND created_at>=?', array((string)$user['username'], date('Y-m-d 00:00:00')));
                $flag = 'login_alert_daily_' . (int)$user['id'] . '_' . date('Ymd');
                if ($todayCount >= $limit && !Cache::get($flag)) {
                    $reasons[] = '今日登录次数已达 ' . $todayCount . ' 次（提醒阈值 ' . $limit . ' 次）';
                    $dailyHit = true;
                }
            }
            if (!$reasons) {
                return;
            }

            $site = (string)opt('site_name', 'Lanxu CMS');
            $subject = '【' . $site . '】管理员登录提醒';
            $rows = array(
                '账号' => (string)$user['username'] . '（' . $role . '）',
                '时间' => date('Y-m-d H:i:s'),
                'IP 地址' => $ip,
                'IP 归属地' => $geo !== '' ? $geo : '未查询',
                '浏览器 / 系统' => Security::ua(),
                '上次登录' => $oldAt !== '' ? $oldAt . ' · ' . ($oldIp !== '' ? $oldIp : '未知 IP') : '首次记录',
                '今日登录次数' => $todayCount > 0 ? $todayCount . ' 次' : '—',
            );
            $tr = '';
            foreach ($rows as $k => $v) {
                $tr .= '<tr><td style="padding:8px 12px;background:#f7f9fc;color:#5b6675;width:120px;border-bottom:1px solid #eef2f8">' . e($k) . '</td><td style="padding:8px 12px;border-bottom:1px solid #eef2f8">' . e($v) . '</td></tr>';
            }
            $why = '';
            foreach ($reasons as $r) {
                $why .= '<li>' . e($r) . '</li>';
            }
            $html = '<div style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,sans-serif;max-width:620px;margin:0 auto;color:#1f2733">'
                . '<h2 style="font-size:18px;margin:0 0 12px">管理员登录提醒</h2>'
                . '<p style="color:#5b6675;line-height:1.8;margin:0 0 14px">你的站点 <strong>' . e($site) . '</strong> 刚刚有一次管理员登录，触发原因：</p>'
                . '<ul style="color:#b45309;line-height:1.9;margin:0 0 16px">' . $why . '</ul>'
                . '<table style="border-collapse:collapse;width:100%;font-size:13px">' . $tr . '</table>'
                . '<p style="color:#5b6675;line-height:1.8;margin:16px 0 0">如果这不是你本人的操作，请立即修改密码，并在后台「安全审计」里查看该 IP 的全部操作记录。</p>'
                . '<p style="color:#98a2b3;font-size:12px;margin-top:20px">本邮件由 ' . e($site) . ' 自动发送，不需要回复。</p></div>';
            $res = Mailer::send($to, $subject, $html);
            if ($dailyHit) {
                Cache::set('login_alert_daily_' . (int)$user['id'] . '_' . date('Ymd'), 1, 86400);
            }
            if ($res[0]) {
                audit('登录提醒', '已发送到 ' . $to . '；原因：' . implode('；', $reasons), 'login');
            }
        } catch (Exception $e) {
            // 提醒失败不能影响登录
        } catch (Throwable $e) {
            // PHP 7+ 错误同样吞掉
        }
    }

    /** IP 归属地：优先国内公共库，失败换备用；结果缓存，私网直接返回 */
    public static function geo($ip)
    {
        $ip = trim((string)$ip);
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return '';
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return '内网 / 本机';
        }
        $key = 'ipgeo_' . md5($ip);
        $cached = Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $addr = '';
        // 国内站点优先用太平洋的接口：响应快（约 0.4s），返回省 + 市 + 运营商
        $json = self::http('https://whois.pconline.com.cn/ipJson.jsp?json=true&ip=' . urlencode($ip));
        if ($json !== '') {
            if (!mb_check_encoding($json, 'UTF-8') && function_exists('iconv')) {
                $json = @iconv('GBK', 'UTF-8//IGNORE', $json);
            }
            $j = json_decode($json, true);
            if (is_array($j)) {
                $addr = isset($j['addr']) ? trim((string)$j['addr']) : '';
                if ($addr === '' && !empty($j['pro'])) {
                    $addr = trim((string)$j['pro'] . ' ' . (string)(isset($j['city']) ? $j['city'] : ''));
                }
            }
        }
        // 备用 1：百度企服
        if ($addr === '') {
            $json = self::http('https://qifu-api.baidubce.com/ip/local/geo/v1/district?ip=' . urlencode($ip));
            if ($json !== '') {
                $j = json_decode($json, true);
                if (is_array($j) && isset($j['data']) && is_array($j['data'])) {
                    $d = $j['data'];
                    $parts = array();
                    foreach (array('prov', 'city', 'district') as $k) {
                        if (!empty($d[$k]) && !in_array($d[$k], $parts, true)) {
                            $parts[] = $d[$k];
                        }
                    }
                    $addr = implode(' ', $parts);
                    if ($addr === '' && !empty($d['country'])) {
                        $addr = (string)$d['country'];
                    }
                }
            }
        }
        // 备用 2：useragentinfo
        if ($addr === '') {
            $json = self::http('https://ip.useragentinfo.com/json?ip=' . urlencode($ip));
            if ($json !== '') {
                $j = json_decode($json, true);
                if (is_array($j)) {
                    $parts = array();
                    foreach (array('country', 'province', 'city') as $k) {
                        if (!empty($j[$k]) && !in_array($j[$k], $parts, true)) {
                            $parts[] = $j[$k];
                        }
                    }
                    $addr = implode(' ', $parts);
                }
            }
        }
        $addr = trim((string)preg_replace('/\s+/u', ' ', (string)$addr));
        if (mb_strlen($addr, 'UTF-8') > 60) {
            $addr = mb_substr($addr, 0, 60, 'UTF-8');
        }
        if ($addr === '') {
            $addr = '未知地区';
            Cache::set($key, $addr, 86400);
        } else {
            Cache::set($key, $addr, 604800);
        }
        return $addr;
    }

    /** 带超时的 GET，任何异常都返回空字符串 */
    private static function http($url)
    {
        try {
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, array(
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT_MS => 450,
                    CURLOPT_TIMEOUT_MS => 900,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 2,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => 0,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; LanxuCMS/' . APP_VERSION . ')',
                ));
                $out = curl_exec($ch);
                curl_close($ch);
                return is_string($out) ? $out : '';
            }
            $ctx = stream_context_create(array(
                'http' => array('timeout' => 0.9, 'header' => "User-Agent: Mozilla/5.0 (compatible; LanxuCMS/" . APP_VERSION . ")\r\n"),
                'ssl' => array('verify_peer' => false, 'verify_peer_name' => false),
            ));
            $out = @file_get_contents($url, false, $ctx);
            return is_string($out) ? $out : '';
        } catch (Exception $e) {
            return '';
        } catch (Throwable $e) {
            return '';
        }
    }
}
