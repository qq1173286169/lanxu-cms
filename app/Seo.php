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

    public static function title($t)
    {
        self::$title = $t;
    }

    public static function render()
    {
        $site = opt('site_name', 'MoYu CMS');
        $tpl = opt('seo_title_tpl', '{title} - {site}');
        $title = self::$title !== '' ? str_replace(array('{title}', '{site}'), array(self::$title, $site), $tpl) : $site . ' - ' . opt('site_subtitle', '');
        $desc = self::$desc !== '' ? self::$desc : opt('site_description', '');
        $kw = self::$keywords !== '' ? self::$keywords : opt('site_keywords', '');
        $canonical = self::$canonical !== '' ? self::$canonical : current_url();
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
            if ($img !== '') {
                $out .= '<meta property="og:image" content="' . e($img) . '">' . "\n";
            }
            if (self::$published !== '') {
                $out .= '<meta property="article:published_time" content="' . e(date('c', strtotime(self::$published))) . '">' . "\n";
            }
            if (self::$updated !== '') {
                $out .= '<meta property="article:modified_time" content="' . e(date('c', strtotime(self::$updated))) . '">' . "\n";
            }
            $out .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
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
        $rows[] = array('loc' => site_url('/products'), 'lastmod' => date('c'), 'freq' => 'weekly', 'pri' => '0.7');
        $rows[] = array('loc' => site_url('/sitemap.html'), 'lastmod' => date('c'), 'freq' => 'weekly', 'pri' => '0.3');
        return $rows;
    }

    public static function xml()
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (self::entries() as $r) {
            $out .= '  <url><loc>' . htmlspecialchars($r['loc'], ENT_XML1) . '</loc>';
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
