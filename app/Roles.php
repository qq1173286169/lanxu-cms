<?php
/**
 * 用户身份与权限（类似 WordPress 角色，但更适合本站）
 *
 * subscriber 订阅者  → 阅读、评论、个人中心
 * contributor 投稿者 → 写草稿 / 投稿，必须审核，不能直接发布
 * author 作者        → 发布、编辑自己的文章，可上传图片
 * partner 伙伴       → 合作站点站长，作者权限 + 伙伴徽章 / 站点链接
 * editor 网站编辑    → 管理全部文章、分类、评论、附件
 * team 网站团队      → 编辑权限 + 订单、友链、广告、客服
 * admin 网站长       → 全部权限，含设置、用户、数据库、审计
 */
class Roles
{
    public static function map()
    {
        return array(
            'subscriber' => array('label' => '订阅者', 'icon' => '👤', 'level' => 1, 'color' => 'gray', 'desc' => '阅读文章、发表评论、管理个人资料'),
            'contributor' => array('label' => '投稿者', 'icon' => '✍️', 'level' => 2, 'color' => 'blue', 'desc' => '可以写文章投稿，发布前需要站长审核'),
            'author' => array('label' => '作者', 'icon' => '🖋️', 'level' => 3, 'color' => 'teal', 'desc' => '可以直接发布、编辑自己的文章，上传图片'),
            'partner' => array('label' => '伙伴', 'icon' => '🤝', 'level' => 4, 'color' => 'purple', 'desc' => '合作站点站长，可发布文章，主页展示伙伴徽章与站点'),
            'editor' => array('label' => '网站编辑', 'icon' => '🛡️', 'level' => 5, 'color' => 'orange', 'desc' => '管理全部文章、分类、评论与附件'),
            'team' => array('label' => '网站团队', 'icon' => '🚀', 'level' => 6, 'color' => 'indigo', 'desc' => '编辑权限 + 订单、友链、广告、客服管理'),
            'admin' => array('label' => '网站长', 'icon' => '👑', 'level' => 7, 'color' => 'gold', 'desc' => '全部权限：设置、用户、数据库、安全审计'),
        );
    }

    /** 旧数据里的 user 统一视为订阅者 */
    public static function key($role)
    {
        $role = (string)$role;
        if ($role === 'user' || $role === '') {
            return 'subscriber';
        }
        $map = self::map();
        return isset($map[$role]) ? $role : 'subscriber';
    }

    public static function meta($role)
    {
        $map = self::map();
        return $map[self::key($role)];
    }

    public static function label($role)
    {
        $m = self::meta($role);
        return t($m['label']);
    }

    public static function desc($role)
    {
        $m = self::meta($role);
        return t($m['desc']);
    }

    public static function level($role)
    {
        $m = self::meta($role);
        return (int)$m['level'];
    }

    public static function all()
    {
        return self::map();
    }

    /** 权限表：键为能力，值为允许的角色 */
    public static function caps()
    {
        return array(
            'admin.access' => array('editor', 'team', 'admin'),
            'write' => array('contributor', 'author', 'partner', 'editor', 'team', 'admin'),
            'publish' => array('author', 'partner', 'editor', 'team', 'admin'),
            'upload' => array('contributor', 'author', 'partner', 'editor', 'team', 'admin'),
            'content.manage' => array('editor', 'team', 'admin'),
            'comment.moderate' => array('editor', 'team', 'admin'),
            'category.manage' => array('editor', 'team', 'admin'),
            'media.manage' => array('editor', 'team', 'admin'),
            'chat.manage' => array('team', 'admin'),
            'orders.manage' => array('team', 'admin'),
            'links.manage' => array('team', 'admin'),
            'ads.manage' => array('team', 'admin'),
            'nav.manage' => array('admin'),
            'users.manage' => array('admin'),
            'settings.manage' => array('admin'),
            'logs.view' => array('admin'),
            'login_alert.manage' => array('admin'),
        );
    }

    public static function canRole($role, $cap)
    {
        $caps = self::caps();
        if (!isset($caps[$cap])) {
            return false;
        }
        return in_array(self::key($role), $caps[$cap], true);
    }

    /** 输出身份徽章；级别越高样式越重（CSS 在 assets/css/app.css） */
    public static function badge($role, $size = '')
    {
        $k = self::key($role);
        $m = self::meta($k);
        $cls = 'role-badge rb-' . $k . ($size !== '' ? ' rb-' . preg_replace('/[^a-z]/', '', $size) : '');
        return '<span class="' . $cls . '" title="' . e(self::desc($k)) . '"><span class="rb-ico">' . $m['icon'] . '</span>' . e(self::label($k)) . '</span>';
    }

    /** 头像光环等级：网站长金色、团队蓝紫、编辑橙色… */
    public static function ringClass($role)
    {
        return 'ring-' . self::key($role);
    }
}
