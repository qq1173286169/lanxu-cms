<?php
/**
 * 墨羽博客 - SEO 输出与站点地图
 */
class Seo
{
    public static $title = '';
    public static $desc = '';
    public static $keywords = '';
    public static $canonical = '';
    public static $type = 'website';
    public static $image = '';
    public static $published = '';
    public static $updated = '';
    public static $noindex = false;
    public static $schema = array();
    public static $prev = '';
    public static $next = '';

    /**
     * 清洗标题：去掉首尾空白、隐藏字符；如果只剩分隔符（- — | · : ： / 等）就当空
     * 目的：后台 SEO 标题里误填一个「-」时，不能把整站标题变成「- 站点名」
     */
    public static function clean($t)
    {
        $t = trim(str_replace(array("\xE2\x80\x8B", "\xC2\xA0", "\t", "\r", "\n"), ' ', (string)$t));
        $t = trim($t);
        if ($t === '') {
            return '';
        }
        // 整串没有任何文字/数字（只剩 - — | · : / 等符号）视为空标题
        if (!preg_match('/[\p{L}\p{N}]/u', $t)) {
            return '';
        }
        return $t;
    }

    /** SEO 标题优先，没填或只填了分隔符时用内容标题兜底（和 WordPress 一样） */
    public static function pick($seo, $fallback)
    {
        $seo = self::clean($seo);
        if ($seo !== '') {
            return $seo;
        }
        $fb = self::clean($fallback);
        // 内容标题也没有时，用「无标题」，保证 <title> 里永远有内容标题
        return $fb !== '' ? $fb : t('无标题');
    }

    public static function title($t)
    {
        self::$title = self::clean($t);
    }

    public static function render()
    {
        $site = opt('site_name', 'MoYu CMS');
        $__sub = trim((string)opt('site_subtitle', ''));
        $__t = self::clean(self::$title);

        // 标题模板：没有 {title} 占位符（例如只写了「- {site}」）直接回退到默认模板
        $tpl = trim((string)opt('seo_title_tpl', '{title} - {site}'));
        if ($tpl === '' || strpos($tpl, '{title}') === false) {
            $tpl = '{title} - {site}';
        }

        if ($__t === '') {
            // 没标题：首页/无标题页面用「站点名 - 副标题」
            $title = $__sub !== '' ? $site . ' - ' . $__sub : $site;
        } else {
            $title = str_replace(array('{title}', '{site}'), array($__t, $site), $tpl);
            // 清理拼接后可能出现的重复分隔符、首尾悬挂分隔符
            $title = preg_replace('/\s*([\-–—|·•:：])\s*(?:\1\s*)+/u', '$1 ', $title);
            $title = preg_replace('/^[\s\-–—|·•:：]+/u', '', $title);
            $title = preg_replace('/[\s\-–—|·•:：]+$/u', '', $title);
            $title = trim(preg_replace('/\s{2,}/u', ' ', $title));
            // 兜底：万一模板把标题弄丢，强制补「标题 - 站点名」
            if ($title === '' || mb_strpos($title, $__t) === false) {
                $title = $__t . ' - ' . $site;
            }
        }
        // 列表翻页：标题补「第 N 页」，避免第 2 页与第 1 页标题完全重复
        $__pg = (int)get_val('page', 0);
        if ($__pg < 2 && isset($_SERVER['REQUEST_URI']) && preg_match('#/page/(\d+)#', (string)$_SERVER['REQUEST_URI'], $__m)) {
            $__pg = (int)$__m[1];
        }
        if ($__pg > 1 && !self::$noindex) {
            $title .= ' - ' . t('第 %d 页', array($__pg));
        }
        $desc = self::$desc !== '' ? self::$desc : opt('site_description', '');
        $kw = self::$keywords !== '' ? self::$keywords : opt('site_keywords', '');
        $canonical = self::$canonical !== '' ? self::$canonical : current_url();
        if (function_exists('url_encode_path')) {
            $canonical = url_encode_path($canonical);
        }
        $img = self::$image !== '' ? upload_url(self::$image) : (opt('site_logo') ? upload_url(opt('site_logo')) : '');
        $out = '';
        $out .= '<title>' . e($title) . '</title>' . "\n";
        $out .= '<meta name="description" content="' . e($desc) . '">' . "\n";
        if ($kw !== '') {
            $out .= '<meta name="keywords" content="' . e($kw) . '">' . "\n";
        }
        $out .= '<link rel="canonical" href="' . e($canonical) . '">' . "\n";
        if (self::$prev !== '') {
            $out .= '<link rel="prev" href="' . e(self::$prev) . '">' . "\n";
        }
        if (self::$next !== '') {
            $out .= '<link rel="next" href="' . e(self::$next) . '">' . "\n";
        }
        if (self::$noindex) {
            $out .= '<meta name="robots" content="noindex,follow">' . "\n";
        } else {
            $out .= '<meta name="robots" content="index,follow,max-image-preview:large">' . "\n";
        }
        $out .= '<meta name="author" content="' . e($site) . '">' . "\n";
        if (opt_bool('seo_og', true)) {
            $out .= '<meta property="og:site_name" content="' . e($site) . '">' . "\n";
            $out .= '<meta property="og:locale" content="' . (locale() === 'en' ? 'en_US' : 'zh_CN') . '">' . "\n";
            $out .= '<meta property="og:type" content="' . e(self::$type) . '">' . "\n";
            $out .= '<meta property="og:title" content="' . e($title) . '">' . "\n";
            $out .= '<meta property="og:description" content="' . e($desc) . '">' . "\n";
            $out .= '<meta property="og:url" content="' . e($canonical) . '">' . "\n";
            $ogImage = $img !== '' ? $img : default_og_image_url();
            if ($ogImage !== '') {
                $out .= '<meta property="og:image" content="' . e($ogImage) . '">' . "\n";
                $out .= '<meta property="og:image:width" content="1200">' . "\n";
                $out .= '<meta property="og:image:height" content="630">' . "\n";
            }
            if (self::$published !== '') {
                $out .= '<meta property="article:published_time" content="' . e(date('c', strtotime(self::$published))) . '">' . "\n";
            }
            if (self::$updated !== '') {
                $out .= '<meta property="article:modified_time" content="' . e(date('c', strtotime(self::$updated))) . '">' . "\n";
            }
            $out .= '<meta name="twitter:card" content="' . e(opt('seo_twitter_card', 'summary_large_image')) . '">' . "\n";
            if ($ogImage !== '') {
                $out .= '<meta name="twitter:image" content="' . e($ogImage) . '">' . "\n";
            }
        }
        if (opt_bool('seo_jsonld', true) && !empty(self::$schema)) {
            $out .= '<script type="application/ld+json">' . json_encode(self::$schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
        }
        return $out;
    }
}

class Sitemap
{
    public static function entries()
    {
        $rows = array();
        $rows[] = array('loc' => site_url('/'), 'lastmod' => date('c'), 'freq' => 'daily', 'pri' => '1.0');
        $posts = DB::all('SELECT type,slug,updated_at FROM ' . DB::table('posts') . ' WHERE status=\'publish\' AND type IN (\'post\',\'page\',\'product\') ORDER BY updated_at DESC LIMIT 5000');
        foreach ($posts as $p) {
            $rows[] = array(
                'loc' => post_url($p),
                'lastmod' => $p['updated_at'] ? date('c', strtotime($p['updated_at'])) : date('c'),
                'freq' => 'weekly',
                'pri' => $p['type'] === 'post' ? '0.8' : '0.6',
            );
        }
        foreach (get_categories() as $c) {
            $rows[] = array('loc' => category_url($c), 'lastmod' => date('c'), 'freq' => 'weekly', 'pri' => '0.6');
        }
        // 有已发布文章的作者主页；空主页不进 sitemap，避免薄内容
        $authors = DB::all('SELECT u.id, MAX(p.updated_at) AS lastmod FROM ' . DB::table('users') . ' u INNER JOIN ' . DB::table('posts') . ' p ON p.user_id=u.id WHERE u.status=1 AND p.status=? AND p.type=? GROUP BY u.id ORDER BY u.id DESC LIMIT 1000', array('publish', 'post'));
        foreach ($authors as $a) {
            $rows[] = array('loc' => site_url('/author/' . (int)$a['id']), 'lastmod' => $a['lastmod'] ? date('c', strtotime($a['lastmod'])) : date('c'), 'freq' => 'weekly', 'pri' => '0.5');
        }
        $rows[] = array('loc' => site_url('/products'), 'lastmod' => date('c'), 'freq' => 'weekly', 'pri' => '0.7');
        $rows[] = array('loc' => site_url('/sitemap.html'), 'lastmod' => date('c'), 'freq' => 'weekly', 'pri' => '0.3');
        if (opt_bool('archives_enable', true)) {
            $rows[] = array('loc' => site_url('/archives'), 'lastmod' => date('c'), 'freq' => 'weekly', 'pri' => '0.5');
        }
        if (opt_bool('tags_enable', true)) {
            $rows[] = array('loc' => site_url('/tags'), 'lastmod' => date('c'), 'freq' => 'weekly', 'pri' => '0.4');
        }
        if (opt_bool('links_enable', true)) {
            $rows[] = array('loc' => site_url('/links'), 'lastmod' => date('c'), 'freq' => 'monthly', 'pri' => '0.3');
        }
        if (opt_bool('cookie_enable', true)) {
            $rows[] = array('loc' => site_url('/cookie-policy'), 'lastmod' => date('c'), 'freq' => 'yearly', 'pri' => '0.2');
        }
        return $rows;
    }

    public static function xml()
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (self::entries() as $r) {
            $__loc = function_exists('url_encode_path') ? url_encode_path($r['loc']) : $r['loc'];
            $out .= '  <url><loc>' . htmlspecialchars($__loc, ENT_XML1) . '</loc>';
            $out .= '<lastmod>' . $r['lastmod'] . '</lastmod>';
            $out .= '<changefreq>' . $r['freq'] . '</changefreq><priority>' . $r['pri'] . '</priority></url>' . "\n";
        }
        $out .= '</urlset>';
        return $out;
    }

    public static function html()
    {
        $posts = DB::all('SELECT * FROM ' . DB::table('posts') . ' WHERE status=\'publish\' AND type=\'post\' ORDER BY published_at DESC LIMIT 500');
        $products = DB::all('SELECT * FROM ' . DB::table('posts') . ' WHERE status=\'publish\' AND type=\'product\' ORDER BY id DESC LIMIT 200');
        $pages = DB::all('SELECT * FROM ' . DB::table('posts') . ' WHERE status=\'publish\' AND type=\'page\' LIMIT 100');
        $cats = get_categories();
        $html = '<h1>' . e(t('网站地图')) . '</h1>';
        $html .= '<h2>' . e(t('栏目分类')) . '</h2><ul>';
        foreach ($cats as $c) {
            $html .= '<li><a href="' . e(category_url($c)) . '">' . e($c['name']) . '</a></li>';
        }
        $html .= '</ul>';
        if ($pages) {
            $html .= '<h2>' . e(t('独立页面')) . '</h2><ul>';
            foreach ($pages as $p) {
                $html .= '<li><a href="' . e(post_url($p)) . '">' . e($p['title']) . '</a> <time>' . date_fmt($p['updated_at']) . '</time></li>';
            }
            $html .= '</ul>';
        }
        $html .= '<h2>' . e(t('最新文章')) . '</h2><ul>';
        foreach ($posts as $p) {
            $html .= '<li><a href="' . e(post_url($p)) . '">' . e($p['title']) . '</a> <time>' . date_fmt($p['published_at']) . '</time></li>';
        }
        $html .= '</ul>';
        if ($products) {
            $html .= '<h2>' . e(t('产品展示')) . '</h2><ul>';
            foreach ($products as $p) {
                $html .= '<li><a href="' . e(post_url($p)) . '">' . e($p['title']) . '</a></li>';
            }
            $html .= '</ul>';
        }
        return $html;
    }
}
