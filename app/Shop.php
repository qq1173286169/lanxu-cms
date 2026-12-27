<?php
/**
 * 岚序 - 轻量商城（产品下单 / 库存 / 订单管理）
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

    /** 每个账号最多保存的收货地址数（类似淘宝的地址簿） */
    const ADDRESS_LIMIT = 5;

    public static function addressLimit()
    {
        return self::ADDRESS_LIMIT;
    }

    /** 只返回指定用户自己的地址；调用方必须传当前登录用户 id，禁止公共查询 */
    public static function addresses($userId)
    {
        $userId = (int)$userId;
        if ($userId <= 0) {
            return array();
        }
        return DB::all('SELECT * FROM ' . DB::table('addresses') . ' WHERE user_id=? ORDER BY is_default DESC, id DESC', array($userId));
    }

    public static function address($id, $userId)
    {
        $id = (int)$id;
        $userId = (int)$userId;
        if ($id <= 0 || $userId <= 0) {
            return null;
        }
        return DB::one('SELECT * FROM ' . DB::table('addresses') . ' WHERE id=? AND user_id=?', array($id, $userId));
    }

    public static function defaultAddress($userId)
    {
        $userId = (int)$userId;
        if ($userId <= 0) {
            return null;
        }
        $row = DB::one('SELECT * FROM ' . DB::table('addresses') . ' WHERE user_id=? AND is_default=1 ORDER BY id DESC LIMIT 1', array($userId));
        if (!$row) {
            $row = DB::one('SELECT * FROM ' . DB::table('addresses') . ' WHERE user_id=? ORDER BY id DESC LIMIT 1', array($userId));
        }
        return $row;
    }

    /** 前端展示与订单快照使用的完整地址文本 */
    public static function addressLine($row)
    {
        $region = trim(isset($row['region']) ? (string)$row['region'] : '');
        $detail = trim(isset($row['detail']) ? (string)$row['detail'] : '');
        if ($region === '') {
            return $detail;
        }
        return trim($region . ($detail === '' ? '' : ' ' . $detail));
    }

    /**
     * 新增或修改地址。
     * @return array array(bool, 地址 id 或错误提示)
     */
    public static function saveAddress($userId, $input, $id = 0)
    {
        $userId = (int)$userId;
        $id = (int)$id;
        if ($userId <= 0) {
            return array(false, t('请先登录后再保存收货地址'));
        }
        $contact = trim(strip_tags(isset($input['contact']) ? (string)$input['contact'] : ''));
        $phone = trim(isset($input['phone']) ? (string)$input['phone'] : '');
        $region = trim(strip_tags(isset($input['region']) ? (string)$input['region'] : ''));
        $detail = trim(strip_tags(isset($input['detail']) ? (string)$input['detail'] : ''));
        if ($contact === '' || mb_strlen($contact, 'UTF-8') > 30) {
            return array(false, t('请填写收货人姓名（30 字以内）'));
        }
        if (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return array(false, t('请填写正确的手机号'));
        }
        if (mb_strlen($region, 'UTF-8') > 100) {
            return array(false, t('所在地区不能超过 100 个字符'));
        }
        if (mb_strlen($detail, 'UTF-8') < 5 || mb_strlen($detail, 'UTF-8') > 255) {
            return array(false, t('详细地址需在 5 - 255 个字符之间'));
        }

        $old = null;
        if ($id > 0) {
            $old = self::address($id, $userId);
            if (!$old) {
                return array(false, t('地址不存在，或不属于当前账号'));
            }
        } else {
            $count = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('addresses') . ' WHERE user_id=?', array($userId));
            if ($count >= self::ADDRESS_LIMIT) {
                return array(false, t('最多保存 %d 个收货地址，请先删除不用的地址', array(self::ADDRESS_LIMIT)));
            }
        }

        $isDefault = !empty($input['is_default']) ? 1 : 0;
        if ($id <= 0 && (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('addresses') . ' WHERE user_id=?', array($userId)) === 0) {
            $isDefault = 1; // 第一个地址自动成为默认地址
        }
        $data = array(
            'contact' => mb_substr($contact, 0, 50, 'UTF-8'),
            'phone' => mb_substr($phone, 0, 20, 'UTF-8'),
            'region' => mb_substr($region, 0, 100, 'UTF-8'),
            'detail' => mb_substr($detail, 0, 255, 'UTF-8'),
            'is_default' => $isDefault,
            'updated_at' => date('Y-m-d H:i:s'),
        );
        if ($id > 0) {
            DB::update('addresses', $data, 'id=:w_id AND user_id=:w_user', array('w_id' => $id, 'w_user' => $userId));
        } else {
            $data['user_id'] = $userId;
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = (int)DB::insert('addresses', $data);
        }
        if ($isDefault === 1) {
            DB::run('UPDATE ' . DB::table('addresses') . ' SET is_default=0 WHERE user_id=? AND id<>?', array($userId, $id));
        }
        self::ensureDefaultAddress($userId);
        return array(true, $id);
    }

    public static function deleteAddress($userId, $id)
    {
        $userId = (int)$userId;
        $id = (int)$id;
        if ($id <= 0 || !self::address($id, $userId)) {
            return false;
        }
        DB::delete('addresses', 'id=? AND user_id=?', array($id, $userId));
        self::ensureDefaultAddress($userId);
        return true;
    }

    public static function setDefaultAddress($userId, $id)
    {
        $userId = (int)$userId;
        $id = (int)$id;
        if ($id <= 0 || !self::address($id, $userId)) {
            return false;
        }
        DB::run('UPDATE ' . DB::table('addresses') . ' SET is_default=0 WHERE user_id=?', array($userId));
        DB::update('addresses', array('is_default' => 1), 'id=:w_id AND user_id=:w_user', array('w_id' => $id, 'w_user' => $userId));
        return true;
    }

    /** 保证一个账号始终有且只有一个默认地址（删除默认地址后自动补位） */
    private static function ensureDefaultAddress($userId)
    {
        $userId = (int)$userId;
        if ($userId <= 0) {
            return;
        }
        $has = (int)DB::val('SELECT COUNT(*) FROM ' . DB::table('addresses') . ' WHERE user_id=? AND is_default=1', array($userId));
        if ($has > 0) {
            return;
        }
        $last = (int)DB::val('SELECT id FROM ' . DB::table('addresses') . ' WHERE user_id=? ORDER BY id DESC LIMIT 1', array($userId));
        if ($last > 0) {
            DB::update('addresses', array('is_default' => 1), 'id=:w_id AND user_id=:w_user', array('w_id' => $last, 'w_user' => $userId));
        }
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
        $user = Auth::user();
        $userId = $user ? (int)$user['id'] : 0;
        $addressId = isset($input['address_id']) ? (int)$input['address_id'] : 0;
        if ($addressId > 0) {
            // 只能用当前登录账号自己的地址，防止篡改 address_id 读取他人地址
            if ($userId <= 0) {
                return array(false, t('请先登录后再选择收货地址'));
            }
            $addr = self::address($addressId, $userId);
            if (!$addr) {
                return array(false, t('收货地址不存在，请重新选择'));
            }
            $name = (string)$addr['contact'];
            $phone = (string)$addr['phone'];
            $address = self::addressLine($addr);
        } else {
            $name = trim(isset($input['contact']) ? $input['contact'] : '');
            $phone = trim(isset($input['phone']) ? $input['phone'] : '');
            $address = trim(isset($input['address']) ? $input['address'] : '');
        }
        $email = '';
        $emailInput = isset($input['email']) ? trim((string)$input['email']) : '';
        if ($emailInput !== '' && !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
            return array(false, t('邮箱格式不正确，请检查后再下单（也可以留空）'));
        }
        if ($user && !empty($user['email']) && filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
            $email = (string)$user['email'];
        } elseif ($emailInput !== '') {
            $email = $emailInput;
        }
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
        if (mb_strlen($address, 'UTF-8') > 255) {
            return array(false, t('收货地址太长了，请精简到 255 字以内'));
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
            'user_id' => $userId,
            'title' => mb_substr($post['title'], 0, 200, 'UTF-8'),
            'price' => $price,
            'qty' => $qty,
            'amount' => $amount,
            'contact' => $name,
            'phone' => $phone,
            'email' => mb_substr($email, 0, 120, 'UTF-8'),
            'address' => mb_substr($address, 0, 255, 'UTF-8'),
            'remark' => mb_substr($remark, 0, 255, 'UTF-8'),
            'status' => 'pending',
            'pay_method' => $payMethod,
            'created_at' => date('Y-m-d H:i:s'),
        ));
        audit('提交订单', '订单号：' . $no . '，商品：' . $post['title'] . '，金额：' . $amount . ' 元', 'order#' . $id);
        return array(true, $no);
    }

    /** 常用物流公司与图标（使用首字 / emoji 作为轻量图标，不依赖外部图片） */
    public static function carriers()
    {
        return array(
            'sf' => array('label' => t('顺丰速运'), 'short' => '顺', 'color' => '#c8102e'),
            'zto' => array('label' => t('中通快递'), 'short' => '中', 'color' => '#1e5aa8'),
            'yto' => array('label' => t('圆通速递'), 'short' => '圆', 'color' => '#e2231a'),
            'sto' => array('label' => t('申通快递'), 'short' => '申', 'color' => '#1a4f9c'),
            'yunda' => array('label' => t('韵达快递'), 'short' => '韵', 'color' => '#d97706'),
            'jd' => array('label' => t('京东物流'), 'short' => '京', 'color' => '#c8102e'),
            'ems' => array('label' => t('邮政 EMS'), 'short' => '邮', 'color' => '#007a33'),
            'jitu' => array('label' => t('极兔速递'), 'short' => '兔', 'color' => '#f04e23'),
            'debang' => array('label' => t('德邦快递'), 'short' => '德', 'color' => '#004b8d'),
            'baishi' => array('label' => t('百世快递'), 'short' => '百', 'color' => '#ff6b00'),
        );
    }

    public static function carrierMeta($company)
    {
        $company = trim((string)$company);
        $map = self::carriers();
        if (isset($map[$company])) {
            $m = $map[$company];
            $m['code'] = $company;
            return $m;
        }
        return array('code' => '', 'label' => $company !== '' ? $company : t('物流'), 'short' => '物流', 'color' => '#64748b');
    }

    public static function carrierLabel($company)
    {
        $m = self::carrierMeta($company);
        return $m['label'];
    }

    /**
     * 保存发货信息，并可选给买家发邮件。
     * @return array array(bool, 提示, 邮件结果说明)
     */
    public static function setShipping($id, $company, $trackingNo, $sendMail = true)
    {
        $id = (int)$id;
        $company = trim(strip_tags((string)$company));
        $trackingNo = strtoupper(preg_replace('/\s+/', '', (string)$trackingNo));
        if ($company === '' || mb_strlen($company, 'UTF-8') > 50) {
            return array(false, t('请选择或填写物流公司（50 字以内）'), '');
        }
        if (!preg_match('/^[A-Za-z0-9-]{4,40}$/', $trackingNo)) {
            return array(false, t('运单号需为 4 - 40 位字母、数字或短横线'), '');
        }
        $order = DB::one('SELECT * FROM ' . DB::table('orders') . ' WHERE id=?', array($id));
        if (!$order) {
            return array(false, t('订单不存在'), '');
        }
        if ($order['status'] === 'cancelled') {
            return array(false, t('已取消的订单不能发货'), '');
        }
        $data = array(
            'shipping_company' => mb_substr($company, 0, 50, 'UTF-8'),
            'tracking_no' => mb_substr($trackingNo, 0, 64, 'UTF-8'),
            'shipped_at' => date('Y-m-d H:i:s'),
        );
        if (in_array($order['status'], array('pending', 'paid'), true)) {
            $data['status'] = 'shipped';
        }
        DB::update('orders', $data, 'id=:w_id', array('w_id' => $id));
        audit('保存发货信息', $order['order_no'] . '：' . self::carrierLabel($company) . ' / ' . $trackingNo, 'order#' . $id);

        $email = trim(isset($order['email']) ? (string)$order['email'] : '');
        if ($email === '' && (int)$order['user_id'] > 0) {
            $email = trim((string)DB::val('SELECT email FROM ' . DB::table('users') . ' WHERE id=?', array((int)$order['user_id'])));
        }
        if (!$sendMail) {
            return array(true, t('发货信息已保存'), t('未勾选发送通知'));
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return array(true, t('发货信息已保存'), t('订单没有可用的通知邮箱'));
        }
        if (!Mailer::ready()) {
            return array(true, t('发货信息已保存'), t('邮件通道未配置，未发送通知'));
        }
        $site = opt('site_name', 'Lanxu CMS');
        $carrier = self::carrierLabel($company);
        $body = '<p style="line-height:1.9">' . e(t('你的订单已经发货，物流信息如下：')) . '</p>'
            . '<table style="border-collapse:collapse;width:100%;font-size:14px">'
            . '<tr><td style="padding:8px 12px;background:#f7f9fc;color:#5b6675;width:110px;border-bottom:1px solid #eef2f8">' . e(t('订单号')) . '</td><td style="padding:8px 12px;border-bottom:1px solid #eef2f8"><code>' . e($order['order_no']) . '</code></td></tr>'
            . '<tr><td style="padding:8px 12px;background:#f7f9fc;color:#5b6675;border-bottom:1px solid #eef2f8">' . e(t('商品')) . '</td><td style="padding:8px 12px;border-bottom:1px solid #eef2f8">' . e($order['title']) . ' × ' . (int)$order['qty'] . '</td></tr>'
            . '<tr><td style="padding:8px 12px;background:#f7f9fc;color:#5b6675;border-bottom:1px solid #eef2f8">' . e(t('物流公司')) . '</td><td style="padding:8px 12px;border-bottom:1px solid #eef2f8">' . e($carrier) . '</td></tr>'
            . '<tr><td style="padding:8px 12px;background:#f7f9fc;color:#5b6675;border-bottom:1px solid #eef2f8">' . e(t('运单号')) . '</td><td style="padding:8px 12px;border-bottom:1px solid #eef2f8"><strong>' . e($trackingNo) . '</strong></td></tr>'
            . '</table>'
            . '<p style="line-height:1.9;color:#5b6675;margin-top:16px">' . e(t('你可以复制运单号到物流公司官网查询进度。')) . '</p>'
            . '<p style="margin-top:18px"><a href="' . e(site_url('/order/' . $order['order_no'] . '?token=' . urlencode(self::orderToken($order['order_no'])))) . '" style="display:inline-block;padding:10px 18px;background:#2563eb;color:#fff;text-decoration:none;border-radius:8px">' . e(t('查看订单')) . '</a></p>';
        $res = Mailer::send($email, '【' . $site . '】' . t('订单已发货：%s', array($order['order_no'])), Mailer::wrap(t('订单已发货'), $body));
        $mailMsg = $res[0] ? t('发货通知已发送至 %s', array($email)) : t('发货信息已保存，但通知邮件发送失败：%s', array($res[1]));
        if ($res[0]) {
            audit('发送发货通知', $order['order_no'] . ' → ' . $email, 'order#' . $id);
        }
        return array(true, t('发货信息已保存'), $mailMsg);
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
        DB::update('orders', $data, 'id=:w_id', array('w_id' => $id));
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

    /**
     * 订单只允许：下单本人、有订单管理权限的站长/团队、或刚下单的当前会话查看。
     * 这样即使拿到订单号，也不能直接看到别人的收货地址。
     */
    /** 邮件里的订单查看签名，避免陌生人拿到订单号就能看收货地址 */
    public static function orderToken($orderNo)
    {
        global $CONFIG;
        $key = isset($CONFIG['app_key']) ? (string)$CONFIG['app_key'] : 'lanxu-cms';
        return hash_hmac('sha256', 'order-view|' . (string)$orderNo, $key);
    }

    public static function canView($order)
    {
        if (!$order) {
            return false;
        }
        $u = Auth::user();
        if ($u) {
            if ((int)$order['user_id'] === (int)$u['id']) {
                return true;
            }
            if (Auth::can('orders.manage')) {
                return true;
            }
        }
        $sessionNo = isset($_SESSION['_order']) ? (string)$_SESSION['_order'] : '';
        if ($sessionNo !== '' && hash_equals((string)$order['order_no'], $sessionNo)) {
            return true;
        }
        $token = isset($_GET['token']) ? (string)$_GET['token'] : '';
        return $token !== '' && hash_equals(self::orderToken($order['order_no']), $token);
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
        $__oldStatus = (string)$row['status'];
        // 库存只在「取消 / 恢复」这条边界上变化一次：
        // 1) 从任何未取消状态改为已取消 → 回补库存；
        // 2) 已取消的订单重新改成待付款 / 已付款 / 已发货 / 已完成 → 重新扣回库存，
        //    否则反复取消会无限加库存（真实 bug：5 件库存取消再恢复再取消会变成 6 件）。
        if (has_col('posts', 'stock')) {
            if ($status === 'cancelled' && $__oldStatus !== 'cancelled') {
                DB::pdo()->prepare('UPDATE ' . DB::table('posts') . ' SET stock=stock+? WHERE id=?')
                    ->execute(array((int)$row['qty'], (int)$row['post_id']));
            } elseif ($status !== 'cancelled' && $__oldStatus === 'cancelled') {
                $st = DB::pdo()->prepare('UPDATE ' . DB::table('posts') . ' SET stock=stock-? WHERE id=? AND stock>=?');
                $st->execute(array((int)$row['qty'], (int)$row['post_id'], (int)$row['qty']));
                if ($st->rowCount() < 1) {
                    return false; // 库存已被别的订单占用，拒绝复活，避免超卖
                }
            }
        }
        DB::update('orders', array('status' => $status), 'id=:w_id', array('w_id' => $id));
        audit('订单状态变更', $row['order_no'] . '：' . self::statusLabel($row['status']) . ' → ' . self::statusLabel($status), 'order#' . $id);
        return true;
    }
}
