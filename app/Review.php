<?php
/**
 * 内容审查（敏感词过滤 + 机审策略）
 * 面向国内合规场景：评论、投稿、客服消息、昵称简介统一走这里。
 * 三种处置方式：
 *   replace 命中词替换为 *** 后放行（最温和）
 *   hold    先转待审，人工确认后才展示（推荐，默认）
 *   block   直接拒绝提交并提示
 */
class Review
{
    /** 内置词库：只放违法违规类词，便于站长直接可用；可在后台继续补充 */
    public static function presetWords()
    {
        return array(
            '赌博', '博彩', '六合彩', '私彩', '赌场', '洗钱', '跑分',
            '代开发票', '发票代开', '办证', '假证', '假币', '刻章',
            '枪支', '弹药', '爆炸物', '管制刀具', '仿真枪',
            '毒品', '冰毒', '大麻', '摇头丸', '麻古', '迷药', '催情',
            '代孕', '捐卵', '卖卵', '裸聊', '色情', '成人影片', '一夜情', '嫖娼', '卖淫', '小姐上门', '外围女',
            '高利贷', '裸贷', '套路贷', '暴力催收',
            '刷单', '兼职日结', '打字赚钱', '手机兼职', '点击领取', '免费领取', '稳赚不赔', '包赚',
            '虚拟币投资', '原始股', '内部消息', '荐股',
            '黑客', '破解接单', '代考', '枪手代考', '外挂', '私服', '代练',
            '传销', '诈骗', '暴恐', '邪教', '恐怖袭击', '制爆',
            '翻墙软件', '出售VPN', '出售账号', '买卖身份证', '开卡',
        );
    }

    /** 是否开启审查 */
    public static function enabled()
    {
        return opt_bool('review_enable', true);
    }

    /** 处置方式：replace / hold / block */
    public static function action()
    {
        $a = (string)opt('review_action', 'hold');
        return in_array($a, array('replace', 'hold', 'block'), true) ? $a : 'hold';
    }

    /** 词库 = 内置 + 后台自定义（每行一个，也支持逗号分隔） */
    public static function words()
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $list = self::presetWords();
        $raw = (string)opt('review_words', '');
        if (trim($raw) !== '') {
            foreach (preg_split('/[\r\n,，、]+/u', $raw) as $w) {
                $w = trim($w);
                if ($w !== '' && mb_strlen($w) <= 30) {
                    $list[] = $w;
                }
            }
        }
        $cache = array_values(array_unique($list));
        return $cache;
    }

    /** 扫描文本，返回命中的词（去重，最多 20 个） */
    public static function scan($text)
    {
        $text = (string)$text;
        if ($text === '' || !self::enabled()) {
            return array();
        }
        $hits = array();
        foreach (self::words() as $w) {
            if ($w !== '' && mb_stripos($text, $w) !== false) {
                $hits[] = $w;
                if (count($hits) >= 20) {
                    break;
                }
            }
        }
        return array_values(array_unique($hits));
    }

    /** 把命中词替换成 *** */
    public static function replace($text)
    {
        $text = (string)$text;
        if ($text === '') {
            return $text;
        }
        foreach (self::scan($text) as $w) {
            $text = str_ireplace($w, '***', $text);
        }
        return $text;
    }

    /**
     * 统一处理入口
     * 返回 array(ok, text, hits, hold, msg)
     */
    public static function check($text)
    {
        $hits = self::scan($text);
        if (!$hits) {
            return array('ok' => true, 'text' => $text, 'hits' => array(), 'hold' => false, 'msg' => '');
        }
        $act = self::action();
        $wordList = implode('、', array_slice($hits, 0, 5));
        if ($act === 'block') {
            return array('ok' => false, 'text' => $text, 'hits' => $hits, 'hold' => false,
                'msg' => t('内容包含不允许发布的词（%s），请修改后再提交', array($wordList)));
        }
        if ($act === 'replace') {
            return array('ok' => true, 'text' => self::replace($text), 'hits' => $hits, 'hold' => false,
                'msg' => t('内容已自动做敏感词处理'));
        }
        return array('ok' => true, 'text' => $text, 'hits' => $hits, 'hold' => true,
            'msg' => t('内容包含需人工复核的词（%s），已转入待审', array($wordList)));
    }
}
