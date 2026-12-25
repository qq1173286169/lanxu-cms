<?php
/**
 * 墨羽博客 - 轻量商城（产品下单 / 库存 / 订单管理）
 * 不接支付网关：下单后进入「待付款」，由站长线下收款或在后台改状态，避免个人站点接支付被卡。
 */
class Shop
{
    public static function enabled()
    {
        return opt_bool('shop_enable', false);
    }

    public static function price($post)
    {
        return isset($post['price']) && $post['price'] !== null && $post['price'] !== '' ? (float)$post['price'] : 0;
    }

    public static function stock($postId)
    {
        if (!has_col('posts', 'stock')) {
            return -1; // 未启用库存字段：视为不限量
        }
        $v = DB::val('SELECT stock FROM ' . DB::table('posts') . ' WHERE id=?', array($postId));
        return $v === null ? -1 : (int)$v;
    }

    public static function statusLabel($s)
    {
        $map = array(
            'pending' => t('待付款'), 'paid' => t('已付款'), 'shipped' => t('已发货'),
            'done' => t('已完成'), 'cancelled' => t('已取消'),
        );
        return isset($map[$s]) ? $map[$s] : $s;
    }

    /**
     * 创建订单
     * @return array array(bool, 订单号或错误提示)
     */
    public static function create($post, $qty, $input)
    {
        if (!self::enabled()) {
            return array(false, t('商城功能未开启'));
        }
        $qty = (int)$qty;
        if ($qty < 1 || $qty > 99) {
            return array(false, t('购买数量需在 1 - 99 之间'));
        }
        $name = trim(isset($input['contact']) ? $input['contact'] : '');
        $phone = trim(isset($input['phone']) ? $input['phone'] : '');
        $address = trim(isset($input['address']) ? $input['address'] : '');
        $remark = trim(isset($input['remark']) ? $input['remark'] : '');
        if ($name === '' || mb_strlen($name, 'UTF-8') > 30) {
            return array(false, t('请填写收货人姓名'));
        }
        if (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return array(false, t('请填写正确的手机号'));
        }
        if (mb_strlen($address, 'UTF-8') < 5) {
            return array(false, t('请填写详细收货地址'));
        }
        $stock = self::stock($post['id']);
        if ($stock >= 0 && $stock < $qty) {
            return array(false, t('库存不足，当前仅剩 %d 件', array(max(0, $stock))));
        }
        $price = self::price($post);
        $amount = round($price * $qty, 2);
        $no = date('YmdHis') . random_int(1000, 9999);
        if (has_col('posts', 'stock') && $stock >= 0) {
            // 用带条件的 UPDATE 扣库存，避免并发超卖
            $st = DB::pdo()->prepare('UPDATE ' . DB::table('posts') . ' SET stock=stock-? WHERE id=? AND stock>=?');
            $st->execute(array($qty, $post['id'], $qty));
            if ($st->rowCount() < 1) {
                return array(false, t('库存不足，下单失败'));
            }
        }
        $payMethod = isset($input['pay_method']) ? (string)$input['pay_method'] : 'manual';
        if (!array_key_exists($payMethod, Pay::channels())) {
            $payMethod = 'manual';
        }
        $id = DB::insert('orders', array(
            'order_no' => $no,
            'post_id' => (int)$post['id'],
            'user_id' => (int)Auth::user() ? (int)Auth::user()['id'] : 0,
            'title' => mb_substr($post['title'], 0, 200, 'UTF-8'),
            'price' => $price,
            'qty' => $qty,
            'amount' => $amount,
            'contact' => $name,
            'phone' => $phone,
            'address' => mb_substr($address, 0, 255, 'UTF-8'),
            'remark' => mb_substr($remark, 0, 255, 'UTF-8'),
            'status' => 'pending',
            'pay_method' => $payMethod,
            'created_at' => date('Y-m-d H:i:s'),
        ));
        audit('提交订单', '订单号：' . $no . '，商品：' . $post['title'] . '，金额：' . $amount . ' 元', 'order#' . $id);
        return array(true, $no);
    }

    /** 支付成功：只允许 pending → paid，重复回调不会重复改状态 */
    public static function markPaid($order, $channel, $tradeNo = '')
    {
        $id = (int)$order['id'];
        $row = DB::one('SELECT * FROM ' . DB::table('orders') . ' WHERE id=?', array($id));
        if (!$row) {
            return false;
        }
        if ($row['status'] !== 'pending') {
            return true;
        }
        $data = array('status' => 'paid', 'paid_at' => date('Y-m-d H:i:s'));
        if (has_col('orders', 'pay_method')) {
            $data['pay_method'] = mb_substr((string)$channel, 0, 20);
        }
        if (has_col('orders', 'transaction_id')) {
            $data['transaction_id'] = mb_substr((string)$tradeNo, 0, 64);
        }
        DB::update('orders', $data, 'id=?', array($id));
        audit('订单支付成功', $row['order_no'] . '：' . self::payLabel($channel) . '，金额 ' . $row['amount'] . ' 元', 'order#' . $id);
        return true;
    }

    public static function payLabel($m)
    {
        $map = array('alipay' => t('支付宝'), 'wechat' => t('微信支付'), 'qr' => t('收款码'), 'manual' => t('联系站长'));
        return isset($map[$m]) ? $map[$m] : $m;
    }

    public static function byNo($no)
    {
        return DB::one('SELECT * FROM ' . DB::table('orders') . ' WHERE order_no=?', array($no));
    }

    public static function listOrders($status = '', $limit = 20, $offset = 0)
    {
        // 带上商品的 slug/type，后台点订单里的商品名才能跳到正确地址（产品是 /product/xxx，不是 /post/xxx）
        $sql = 'SELECT o.*, p.slug AS post_slug, p.type AS post_type, p.cover AS post_cover'
            . ' FROM ' . DB::table('orders') . ' o LEFT JOIN ' . DB::table('posts') . ' p ON p.id=o.post_id';
        if ($status !== '') {
            $sql .= ' WHERE o.status=?';
        }
        $sql .= ' ORDER BY o.id DESC LIMIT ' . (int)$offset . ',' . (int)$limit;
        return $status === '' ? DB::all($sql) : DB::all($sql, array($status));
    }

    /** 订单概览：一次 GROUP BY 拿到各状态数量与金额，避免状态标签逐个 COUNT */
    public static function stats()
    {
        $out = array(
            'all' => 0, 'pending' => 0, 'paid' => 0, 'shipped' => 0, 'done' => 0, 'cancelled' => 0,
            'revenue' => 0.0, 'pending_amount' => 0.0,
        );
        $rows = DB::all('SELECT status, COUNT(*) AS c, SUM(amount) AS s FROM ' . DB::table('orders') . ' GROUP BY status');
        foreach ($rows as $r) {
            $k = (string)$r['status'];
            if (!isset($out[$k])) {
                continue;
            }
            $out[$k] = (int)$r['c'];
            $out['all'] += (int)$r['c'];
            if (in_array($k, array('paid', 'shipped', 'done'), true)) {
                $out['revenue'] += (float)$r['s'];
            } elseif ($k === 'pending') {
                $out['pending_amount'] = (float)$r['s'];
            }
        }
        return $out;
    }

    public static function countOrders($status = '')
    {
        if ($status === '') {
            return (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('orders'));
        }
        return (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('orders') . ' WHERE status=?', array($status));
    }

    public static function setStatus($id, $status)
    {
        $ok = array('pending', 'paid', 'shipped', 'done', 'cancelled');
        if (!in_array($status, $ok, true)) {
            return false;
        }
        $row = DB::one('SELECT * FROM ' . DB::table('orders') . ' WHERE id=?', array($id));
        if (!$row) {
            return false;
        }
        // 取消订单自动回补库存
        if ($status === 'cancelled' && $row['status'] !== 'cancelled' && has_col('posts', 'stock')) {
            DB::pdo()->prepare('UPDATE ' . DB::table('posts') . ' SET stock=stock+? WHERE id=?')->execute(array((int)$row['qty'], (int)$row['post_id']));
        }
        DB::update('orders', array('status' => $status), 'id=:w_id', array('w_id' => $id));
        audit('订单状态变更', $row['order_no'] . '：' . self::statusLabel($row['status']) . ' → ' . self::statusLabel($status), 'order#' . $id);
        return true;
    }
}
