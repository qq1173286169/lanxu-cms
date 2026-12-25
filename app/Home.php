<?php
/**
 * 岚序 - 首页区块（可排序、可开关、可插入自定义 HTML）
 * 后台「首页 DIY」里拖动顺序即可改变前台排版，不需要改模板。
 */
class Home
{
    /** 支持的区块 */
    public static function known()
    {
        return array('hero', 'latest', 'products', 'cats', 'tags', 'html');
    }

    /** 读取后台配置：顺序来自 home_order，开关来自 home_<k>_on */
    public static function sections()
    {
        $order = array_filter(array_map('trim', explode(',', (string)opt('home_order', ''))));
        if (!$order) {
            $order = self::known();
        }
        $out = array();
        foreach ($order as $k) {
            if (!in_array($k, self::known(), true)) {
                continue;
            }
            $out[] = array('k' => $k, 'on' => opt_bool('home_' . $k . '_on', $k === 'hero' || $k === 'latest') ? 1 : 0);
        }
        foreach (self::known() as $k) {
            $has = false;
            foreach ($out as $row) {
                if ($row['k'] === $k) {
                    $has = true;
                }
            }
            if (!$has) {
                $out[] = array('k' => $k, 'on' => 0);
            }
        }
        return $out;
    }

    public static function label($k)
    {
        $map = array(
            'hero' => t('首屏焦点（大图 + 推荐）'),
            'latest' => t('最新文章列表'),
            'products' => t('产品推荐'),
            'cats' => t('分类导航卡片'),
            'tags' => t('标签云'),
            'html' => t('自定义 HTML 区块'),
        );
        return isset($map[$k]) ? $map[$k] : $k;
    }

    /** 渲染单个区块 */
    public static function render($k, $ctx)
    {
        $posts = isset($ctx['posts']) ? $ctx['posts'] : array();
        $top = isset($ctx['top']) ? $ctx['top'] : array();
        $total = isset($ctx['total']) ? $ctx['total'] : 0;
        $page = isset($ctx['page']) ? $ctx['page'] : 1;
        $per = isset($ctx['per']) ? $ctx['per'] : 10;
        switch ($k) {
            case 'hero':
                return self::hero($posts, $top);
            case 'latest':
                return self::latest($posts, $total, $page, $per);
            case 'products':
                return self::products();
            case 'cats':
                return self::cats();
            case 'tags':
                return self::tags();
            case 'html':
                $html = trim((string)opt('home_html_block', ''));
                return $html === '' ? '' : '<section class="home-block home-html">' . $html . '</section>';
        }
        return '';
    }

    private static function hero($posts, $top)
    {
        $hero = array();
        foreach ($top as $t2) {
            $hero[] = $t2;
        }
        foreach ($posts as $p2) {
            $dup = false;
            foreach ($hero as $h) {
                if ($h['id'] === $p2['id']) {
                    $dup = true;
                }
            }
            if (!$dup) {
                $hero[] = $p2;
            }
            if (count($hero) >= 3) {
                break;
            }
        }
        if (!$hero) {
            return '';
        }
        $main = $hero[0];
        $html = '<div class="hero">';
        $html .= '<a class="hero-main" href="' . e(post_url($main)) . '">';
        if ($main['cover'] && !lite_active()) {
            $html .= image_fallback_html('<img src="' . e(upload_url($main['cover'])) . '" alt="' . e($main['title']) . '" fetchpriority="high" decoding="async">');
        }
        $html .= '<span class="mask"><span class="tagline">' . e($main['category_name'] ? $main['category_name'] : t('推荐阅读')) . '</span>';
        $html .= '<h2>' . e($main['title']) . '</h2><p>' . e(excerpt($main, 80)) . '</p></span></a>';
        $html .= '<div class="hero-side">';
        foreach (array_slice($hero, 1, 2) as $m) {
            $html .= '<a class="hero-mini" href="' . e(post_url($m)) . '">';
            if ($m['cover'] && !lite_active()) {
                $html .= image_fallback_html('<img src="' . e(upload_url($m['cover'])) . '" alt="' . e($m['title']) . '" loading="lazy" decoding="async">');
            }
            $html .= '<span class="mask"><h3>' . e($m['title']) . '</h3></span></a>';
        }
        $html .= '</div></div>';
        return $html;
    }

    private static function latest($posts, $total, $page, $per)
    {
        $html = '<div class="section-head"><h2>' . t('最新文章') . '</h2>';
        $html .= '<a class="more" href="' . e(site_url('/archives')) . '">' . t('全部文章') . ' →</a></div>';
        $html .= '<div class="post-list">';
        if (!$posts) {
            $html .= '<div class="empty-state"><div class="big">✍</div><p>' . t('还没有文章，去后台发布第一篇吧。') . '</p></div>';
        }
        $i = 0;
        foreach ($posts as $p) {
            $i++;
            $html .= partial('post-card', array('p' => $p));
            if ($i === 3) {
                $html .= ad_slot('home_middle');
            }
        }
        $html .= '</div>';
        $html .= paginate($page, $total, $per, site_url('/'));
        return $html;
    }

    private static function products()
    {
        $rows = DB::all('SELECT p.*, c.name AS category_name FROM ' . DB::table('posts') . ' p LEFT JOIN ' . DB::table('categories') . ' c ON c.id=p.category_id WHERE p.type=? AND p.status=? ORDER BY p.is_top DESC, p.id DESC LIMIT 4', array('product', 'publish'));
        if (!$rows) {
            return '';
        }
        $html = '<div class="section-head"><h2>' . t('产品推荐') . '</h2><a class="more" href="' . e(site_url('/products')) . '">' . t('全部产品') . ' →</a></div>';
        $html .= '<div class="product-grid">';
        foreach ($rows as $p) {
            $html .= '<a class="product-card" href="' . e(post_url($p)) . '">';
            $html .= '<div class="thumb">' . (lite_active()
                ? '<span class="thumb-ph">' . e(mb_substr($p['title'], 0, 1)) . '</span>'
                : '<img src="' . e($p['cover'] ? upload_url($p['cover']) : asset('/assets/img/placeholder.png')) . '" alt="' . e($p['title']) . '" loading="lazy">') . '</div>';
            $html .= '<h3>' . e($p['title']) . '</h3>';
            $html .= '<div class="price">' . ($p['price'] !== null && $p['price'] !== '' ? '¥' . number_format((float)$p['price'], 2) : t('价格面议')) . '</div>';
            $html .= '</a>';
        }
        $html .= '</div>';
        return $html;
    }

    private static function cats()
    {
        $cats = get_categories();
        if (!$cats) {
            return '';
        }
        $html = '<div class="section-head"><h2>' . t('分类导航') . '</h2></div><div class="cat-cards">';
        foreach (array_slice($cats, 0, 8) as $c) {
            $html .= '<a class="cat-card" href="' . e(category_url($c)) . '">';
            $html .= '<strong>' . e($c['name']) . '</strong>';
            $html .= '<span>' . (int)$c['post_count'] . ' ' . t('篇') . '</span>';
            $html .= '</a>';
        }
        $html .= '</div>';
        return $html;
    }

    private static function tags()
    {
        $rows = DB::all('SELECT t.* FROM ' . DB::table('tags') . ' t ORDER BY t.id DESC LIMIT 30');
        if (!$rows) {
            return '';
        }
        $html = '<div class="section-head"><h2>' . t('热门标签') . '</h2><a class="more" href="' . e(site_url('/tags')) . '">' . t('全部标签') . ' →</a></div><div class="tag-cloud">';
        foreach ($rows as $t2) {
            $html .= '<a class="tag-item" href="' . e(site_url('/tag/' . urlencode($t2['slug']))) . '">#' . e($t2['name']) . '</a>';
        }
        $html .= '</div>';
        return $html;
    }
}
