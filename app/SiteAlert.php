<?php
/**
 * 岚序 - 站点安全提醒
 *
 * 后台入口、站点地址这类设置一旦被改，必须让站长知道。
 * 这里不依赖“后台有没有配置 SMTP”：Mailer::sendCritical() 会先试 SMTP，
 * 失败后强制走主机 PHP mail()，对应 WordPress 在未配置 SMTP 时仍能发通知的行为。
 */
class SiteAlert
{
    /**
     * 发送地址变更提醒（后台入口 / 站点地址可一次合并成一封）
     * @param array $changes 每项：array('type' => 'admin_path'|'site_url', 'old' => '', 'new' => '')
     * @return array array(bool 成功, string 说明)
     */
    public static function notifyChanges($changes)
    {
        try {
            $changes = self::normalize($changes);
            if (!$changes) {
                return array(true, t('没有需要提醒的地址变更'));
            }
            $to = self::recipient();
            if ($to === '') {
                audit('安全地址提醒', '地址已变更，但没有可用的站长邮箱，提醒邮件未发出', 'settings');
                return array(false, t('地址已修改，但没有可用的站长邮箱，提醒邮件未发出。请到「登录提醒」填写收件邮箱'));
            }

            $site = (string)opt('site_name', 'Lanxu CMS');
            $base = rtrim(site_url('/'), '/');
            $labels = array('admin_path' => t('后台入口'), 'site_url' => t('站点地址'));
            $headline = count($changes) > 1
                ? t('站点地址设置已修改')
                : (isset($labels[$changes[0]['type']]) ? $labels[$changes[0]['type']] . t('已修改') : t('站点地址设置已修改'));

            $rows = '';
            foreach ($changes as $c) {
                if ($c['type'] === 'admin_path') {
                    $name = $labels['admin_path'];
                    $oldUrl = self::entryUrl($c['old'], $base);
                    $newUrl = self::entryUrl($c['new'], $base);
                } else {
                    $name = $labels['site_url'];
                    $oldUrl = rtrim((string)$c['old'], '/');
                    $newUrl = rtrim((string)$c['new'], '/');
                }
                $rows .= '<tr>'
                    . '<td style="padding:9px 12px;background:#f7f9fc;color:#5b6675;border-bottom:1px solid #eef2f8;white-space:nowrap">' . e($name) . '</td>'
                    . '<td style="padding:9px 12px;border-bottom:1px solid #eef2f8;word-break:break-all"><code>' . e($oldUrl) . '</code></td>'
                    . '<td style="padding:9px 12px;border-bottom:1px solid #eef2f8;word-break:break-all"><code>' . e($newUrl) . '</code></td>'
                    . '</tr>';
            }

            $ip = Security::ip();
            $geo = '';
            if (opt_bool('login_geo_enable', true) && class_exists('LoginAlert')) {
                $geo = LoginAlert::geo($ip);
            }
            $u = Auth::check() ? Auth::user() : null;
            $meta = array(
                t('操作账号') => $u ? ($u['username'] . '（' . $u['role'] . '）') : t('未知'),
                t('操作时间') => date('Y-m-d H:i:s'),
                t('IP 地址') => $ip,
                t('IP 归属地') => $geo !== '' ? $geo : t('未查询'),
                t('浏览器 / 系统') => Security::ua(),
            );
            $metaRows = '';
            foreach ($meta as $k => $v) {
                $metaRows .= '<tr>'
                    . '<td style="padding:8px 12px;background:#f7f9fc;color:#5b6675;width:120px;border-bottom:1px solid #eef2f8">' . e($k) . '</td>'
                    . '<td style="padding:8px 12px;border-bottom:1px solid #eef2f8;word-break:break-all">' . e($v) . '</td>'
                    . '</tr>';
            }

            $body = '<p style="line-height:1.9;margin:0 0 14px;color:#374151">'
                . t('你的站点 %s 刚刚修改了以下地址设置：', array('<strong>' . e($site) . '</strong>'))
                . '</p>'
                . '<table style="border-collapse:collapse;width:100%;font-size:13px;margin:0 0 16px">'
                . '<thead><tr>'
                . '<th style="text-align:left;padding:8px 12px;background:#eef4ff;color:#3b5b8a;border-bottom:1px solid #dbe7fb">' . t('项目') . '</th>'
                . '<th style="text-align:left;padding:8px 12px;background:#eef4ff;color:#3b5b8a;border-bottom:1px solid #dbe7fb">' . t('旧地址') . '</th>'
                . '<th style="text-align:left;padding:8px 12px;background:#eef4ff;color:#3b5b8a;border-bottom:1px solid #dbe7fb">' . t('新地址') . '</th>'
                . '</tr></thead><tbody>' . $rows . '</tbody></table>'
                . '<p style="line-height:1.9;margin:0 0 10px;color:#5b6675">' . t('操作信息：') . '</p>'
                . '<table style="border-collapse:collapse;width:100%;font-size:13px">' . $metaRows . '</table>'
                . '<div style="margin:18px 0 0;padding:12px 14px;border-left:4px solid #f59e0b;background:#fffbeb;color:#92400e;line-height:1.9;border-radius:6px">'
                . t('如果这不是你本人的操作，说明后台可能已被他人登录。请立即修改管理员密码，并在后台「安全审计」里查看该 IP 的全部操作记录。')
                . '</div>';

            $subject = '【' . $site . '】' . $headline;
            $res = Mailer::sendCritical($to, $subject, Mailer::wrap(
                $headline,
                $body,
                '<span style="color:#9aa6b6">' . t('本邮件由 %s 自动发送；这是地址变更安全提醒，无法关闭。', array(e($site))) . '</span>'
            ));
            audit('安全地址提醒', implode('；', array_map(function ($c) {
                return ($c['type'] === 'admin_path' ? '后台入口' : '站点地址') . '：' . $c['old'] . ' → ' . $c['new'];
            }, $changes)) . '；收件：' . $to . '；结果：' . $res[1], 'settings');
            if ($res[0]) {
                return array(true, t('地址已修改，提醒邮件已发送到 %s（%s）', array($to, $res[1])));
            }
            return array(false, t('地址已修改，但提醒邮件未发出：%s', array($res[1])));
        } catch (Throwable $e) {
            // 提醒失败不能影响设置保存，更不能把后台打成 500
            audit('安全地址提醒', '发送异常，提醒未完成', 'settings');
            return array(false, t('地址已修改，但提醒邮件发送异常，请检查发信设置'));
        }
    }

    /** 清理、去重、只保留受支持的变更类型 */
    private static function normalize($changes)
    {
        if (!is_array($changes)) {
            return array();
        }
        $out = array();
        $seen = array();
        foreach ($changes as $c) {
            if (!is_array($c) || empty($c['type'])) {
                continue;
            }
            $type = (string)$c['type'];
            if (!in_array($type, array('admin_path', 'site_url'), true)) {
                continue;
            }
            $old = isset($c['old']) ? trim((string)$c['old']) : '';
            $new = isset($c['new']) ? trim((string)$c['new']) : '';
            if ($old === $new) {
                continue;
            }
            if ($type === 'admin_path') {
                $old = $old !== '' ? $old : 'admin';
                $new = $new !== '' ? $new : 'admin';
            } else {
                if ($old === '' || $new === '') {
                    continue;
                }
            }
            $key = $type . '|' . $old . '|' . $new;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = 1;
            $out[] = array('type' => $type, 'old' => $old, 'new' => $new);
        }
        return $out;
    }

    /** 后台入口完整地址 */
    private static function entryUrl($slug, $base)
    {
        $slug = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$slug));
        $base = rtrim((string)$base, '/');
        if ($base === '') {
            $base = rtrim(site_url('/'), '/');
        }
        if ($slug === '' || $slug === 'admin') {
            return $base . '/admin/index.php';
        }
        if (is_file(ROOT . '/' . $slug . '/index.php')) {
            return $base . '/' . $slug . '/index.php';
        }
        return $base . '/' . $slug . '.php';
    }

    /** 站长收件邮箱：登录提醒邮箱 → 当前管理员 → 第一个管理员 → 联系邮箱 */
    private static function recipient()
    {
        $list = array();
        $list[] = trim((string)opt('login_alert_email', ''));
        if (Auth::check()) {
            $u = Auth::user();
            if ($u && !empty($u['email'])) {
                $list[] = trim((string)$u['email']);
            }
        }
        try {
            $list[] = trim((string)DB::val('SELECT email FROM ' . DB::table('users') . " WHERE role='admin' AND status=1 AND email<>'' ORDER BY id ASC LIMIT 1"));
        } catch (Exception $e) {
            // 数据库暂不可用时继续尝试联系邮箱
        }
        $list[] = trim((string)opt('contact_email', ''));
        foreach ($list as $to) {
            if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL)) {
                return $to;
            }
        }
        return '';
    }
}
