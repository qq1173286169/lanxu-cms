<?php
/**
 * 站内社交：好友、拉黑、私信 / 留言。
 * 设计原则：好友之间可无限私信；非好友只能留言有限条数（后台可设），拉黑后双向禁止。
 */
class Social
{
    public static function pair($a, $b)
    {
        $a = (int)$a;
        $b = (int)$b;
        return $a < $b ? array($a, $b) : array($b, $a);
    }

    public static function isBlocked($a, $b)
    {
        $a = (int)$a; $b = (int)$b;
        if ($a <= 0 || $b <= 0) return false;
        return (bool)DB::val(
            'SELECT id FROM ' . DB::table('user_blocks') . ' WHERE (user_id=? AND blocked_id=?) OR (user_id=? AND blocked_id=?) LIMIT 1',
            array($a, $b, $b, $a)
        );
    }

    public static function blockedByMe($me, $other)
    {
        return (bool)DB::val('SELECT id FROM ' . DB::table('user_blocks') . ' WHERE user_id=? AND blocked_id=? LIMIT 1', array((int)$me, (int)$other));
    }

    /** none / friends / pending_out / pending_in / blocked / self */
    public static function status($me, $other)
    {
        $me = (int)$me; $other = (int)$other;
        if ($me <= 0 || $other <= 0) return 'none';
        if ($me === $other) return 'self';
        if (self::isBlocked($me, $other)) return 'blocked';
        $row = DB::one('SELECT * FROM ' . DB::table('friendships') . ' WHERE (requester_id=? AND addressee_id=?) OR (requester_id=? AND addressee_id=?) ORDER BY id DESC LIMIT 1', array($me, $other, $other, $me));
        if (!$row) return 'none';
        if ($row['status'] === 'accepted') return 'friends';
        if ($row['status'] === 'pending') {
            return ((int)$row['requester_id'] === $me) ? 'pending_out' : 'pending_in';
        }
        return 'none';
    }

    public static function request($me, $other)
    {
        $me = (int)$me; $other = (int)$other;
        if ($me <= 0 || $other <= 0 || $me === $other) return array(false, '不能添加自己为好友');
        if (!DB::val('SELECT id FROM ' . DB::table('users') . ' WHERE id=? AND status=1', array($other))) return array(false, '用户不存在');
        if (self::isBlocked($me, $other)) return array(false, '当前无法添加对方为好友');
        $st = self::status($me, $other);
        if ($st === 'friends') return array(true, '你们已经是好友了');
        if ($st === 'pending_out') return array(true, '好友申请已发送，等待对方通过');
        if ($st === 'pending_in') {
            return self::accept($me, $other);
        }
        try {
            DB::insert('friendships', array(
                'requester_id' => $me, 'addressee_id' => $other,
                'status' => 'pending', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
            ));
        } catch (Exception $e) {
            // 并发下唯一键冲突，按已发送处理
        }
        return array(true, '好友申请已发送');
    }

    public static function accept($me, $requester)
    {
        $me = (int)$me; $requester = (int)$requester;
        $row = DB::one('SELECT * FROM ' . DB::table('friendships') . ' WHERE requester_id=? AND addressee_id=? AND status=? LIMIT 1', array($requester, $me, 'pending'));
        if (!$row) return array(false, '这条好友申请已失效');
        DB::run('UPDATE ' . DB::table('friendships') . ' SET status=?, updated_at=? WHERE id=?', array('accepted', date('Y-m-d H:i:s'), (int)$row['id']));
        return array(true, '已通过好友申请');
    }

    public static function reject($me, $requester)
    {
        DB::run('DELETE FROM ' . DB::table('friendships') . ' WHERE requester_id=? AND addressee_id=? AND status=?', array((int)$requester, (int)$me, 'pending'));
        return array(true, '已忽略这条申请');
    }

    public static function remove($me, $other)
    {
        DB::run('DELETE FROM ' . DB::table('friendships') . ' WHERE (requester_id=? AND addressee_id=?) OR (requester_id=? AND addressee_id=?)', array((int)$me, (int)$other, (int)$other, (int)$me));
        return array(true, '已解除好友关系');
    }

    public static function block($me, $other)
    {
        $me = (int)$me; $other = (int)$other;
        if ($me === $other) return array(false, '不能拉黑自己');
        try {
            DB::insert('user_blocks', array('user_id' => $me, 'blocked_id' => $other, 'created_at' => date('Y-m-d H:i:s')));
        } catch (Exception $e) {}
        DB::run('DELETE FROM ' . DB::table('friendships') . ' WHERE (requester_id=? AND addressee_id=?) OR (requester_id=? AND addressee_id=?)', array($me, $other, $other, $me));
        return array(true, '已拉黑，对方无法再给你发消息');
    }

    public static function unblock($me, $other)
    {
        DB::run('DELETE FROM ' . DB::table('user_blocks') . ' WHERE user_id=? AND blocked_id=?', array((int)$me, (int)$other));
        return array(true, '已取消拉黑');
    }

    public static function friends($me)
    {
        return DB::all(
            'SELECT u.id,u.username,u.nickname,u.avatar,u.email,u.bio,u.role FROM ' . DB::table('users') . ' u
             INNER JOIN ' . DB::table('friendships') . ' f
               ON f.status=? AND ((f.requester_id=? AND f.addressee_id=u.id) OR (f.addressee_id=? AND f.requester_id=u.id))
             WHERE u.status=1 ORDER BY u.id DESC',
            array('accepted', (int)$me, (int)$me)
        );
    }

    public static function pendingIn($me)
    {
        return DB::all(
            'SELECT u.id,u.username,u.nickname,u.avatar,u.email,u.bio,f.created_at FROM ' . DB::table('users') . ' u
             INNER JOIN ' . DB::table('friendships') . ' f ON f.requester_id=u.id
             WHERE f.addressee_id=? AND f.status=? AND u.status=1 ORDER BY f.id DESC',
            array((int)$me, 'pending')
        );
    }

    public static function pendingOut($me)
    {
        return DB::all(
            'SELECT u.id,u.username,u.nickname,u.avatar,u.email,u.bio,f.created_at FROM ' . DB::table('users') . ' u
             INNER JOIN ' . DB::table('friendships') . ' f ON f.addressee_id=u.id
             WHERE f.requester_id=? AND f.status=? AND u.status=1 ORDER BY f.id DESC',
            array((int)$me, 'pending')
        );
    }

    public static function friendCount($me)
    {
        return (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('friendships') . ' WHERE status=? AND (requester_id=? OR addressee_id=?)', array('accepted', (int)$me, (int)$me));
    }

    public static function guestLimit()
    {
        return max(0, min(50, (int)opt('guest_message_limit', 3)));
    }

    public static function guestUsed($from, $to)
    {
        return (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('messages') . ' WHERE from_id=? AND to_id=? AND kind=?', array((int)$from, (int)$to, 'guest'));
    }

    public static function send($from, $to, $body)
    {
        $from = (int)$from; $to = (int)$to;
        $body = trim(strip_tags((string)$body));
        $body = preg_replace('/[ \t]+/u', ' ', $body);
        $body = preg_replace("/\n{3,}/u", "\n\n", $body);
        $max = max(50, min(5000, (int)opt('message_max_length', 1000)));
        if ($from <= 0) return array(false, '请先登录');
        if ($to <= 0 || $from === $to) return array(false, '收件人无效');
        if ($body === '') return array(false, '消息不能为空');
        if (mb_strlen($body, 'UTF-8') > $max) return array(false, '消息过长，最多 ' . $max . ' 字');
        if (!DB::val('SELECT id FROM ' . DB::table('users') . ' WHERE id=? AND status=1', array($to))) return array(false, '用户不存在');
        if (self::isBlocked($from, $to)) return array(false, '你与对方之间存在拉黑关系，无法发送');
        $isFriend = self::status($from, $to) === 'friends';
        if (!$isFriend) {
            $limit = self::guestLimit();
            if ($limit <= 0) return array(false, '对方只接收好友消息，先加个好友吧');
            if (self::guestUsed($from, $to) >= $limit) {
                return array(false, '你们还不是好友，最多只能留言 ' . $limit . ' 条。加为好友后可以继续聊。');
            }
        }
        $window = max(10, min(3600, (int)opt('message_rate_window', 60)));
        $maxRate = max(1, min(200, (int)opt('message_rate_max', 20)));
        $recent = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('messages') . ' WHERE from_id=? AND created_at>=?', array($from, date('Y-m-d H:i:s', time() - $window)));
        if ($recent >= $maxRate) return array(false, '发送太频繁，请稍后再试');
        DB::insert('messages', array(
            'from_id' => $from, 'to_id' => $to, 'body' => $body,
            'kind' => $isFriend ? 'friend' : 'guest', 'is_read' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ));
        return array(true, $isFriend ? '已发送' : '留言已发送');
    }

    /** 会话列表：每个联系人取最后一条，附未读数 */
    public static function conversations($me)
    {
        $me = (int)$me;
        $rows = DB::all('SELECT * FROM ' . DB::table('messages') . ' WHERE from_id=? OR to_id=? ORDER BY id DESC LIMIT 500', array($me, $me));
        $map = array();
        foreach ($rows as $r) {
            $other = ((int)$r['from_id'] === $me) ? (int)$r['to_id'] : (int)$r['from_id'];
            if ($other <= 0 || isset($map[$other])) continue;
            if (self::isBlocked($me, $other)) continue;
            $map[$other] = array('last' => $r, 'unread' => 0);
        }
        if (!$map) return array();
        $ids = array_keys($map);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $users = DB::all('SELECT id,username,nickname,avatar,email,role FROM ' . DB::table('users') . ' WHERE id IN (' . $ph . ') AND status=1', $ids);
        $byId = array();
        foreach ($users as $u) $byId[(int)$u['id']] = $u;
        $unread = DB::all('SELECT from_id,COUNT(*) AS c FROM ' . DB::table('messages') . ' WHERE to_id=? AND is_read=0 GROUP BY from_id', array($me));
        $un = array();
        foreach ($unread as $u) $un[(int)$u['from_id']] = (int)$u['c'];
        $out = array();
        foreach ($map as $id => $item) {
            if (!isset($byId[$id])) continue;
            $item['user'] = $byId[$id];
            $item['unread'] = isset($un[$id]) ? $un[$id] : 0;
            $out[] = $item;
        }
        usort($out, function ($a, $b) { return (int)$b['last']['id'] - (int)$a['last']['id']; });
        return $out;
    }

    public static function thread($me, $other, $limit = 100)
    {
        $me = (int)$me; $other = (int)$other;
        if ($me <= 0 || $other <= 0 || self::isBlocked($me, $other)) return array();
        $rows = DB::all('SELECT * FROM ' . DB::table('messages') . ' WHERE (from_id=? AND to_id=?) OR (from_id=? AND to_id=?) ORDER BY id DESC LIMIT ' . max(1, min(200, (int)$limit)), array($me, $other, $other, $me));
        DB::run('UPDATE ' . DB::table('messages') . ' SET is_read=1 WHERE from_id=? AND to_id=? AND is_read=0', array($other, $me));
        return array_reverse($rows);
    }

    public static function unread($me)
    {
        return (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('messages') . ' WHERE to_id=? AND is_read=0', array((int)$me));
    }

    public static function user($id)
    {
        return DB::one('SELECT id,username,nickname,avatar,email,bio,website,role,created_at FROM ' . DB::table('users') . ' WHERE id=? AND status=1 LIMIT 1', array((int)$id));
    }
}
