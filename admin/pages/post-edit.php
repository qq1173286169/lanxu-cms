<?php
/** 新增 / 编辑内容 */
$id = (int)get_val('id');
$type = get_val('type');
$post = $id ? DB::one('SELECT * FROM ' . DB::table('posts') . ' WHERE id=?', array($id)) : null;
if ($id && !$post) {
    echo '<div class="card">' . t('内容不存在') . '</div>';
    return;
}
if (!$post) {
    $post = array(
        'id' => 0, 'type' => in_array($type, array('product', 'page'), true) ? $type : 'post',
        'title' => '', 'slug' => '', 'summary' => '', 'content' => '', 'cover' => '',
        'status' => 'publish', 'is_top' => 0, 'allow_comment' => 1, 'views' => 0, 'likes' => 0,
        'price' => '', 'product_url' => '', 'gallery' => '', 'stock' => -1, 'sku' => '', 'seo_title' => '', 'seo_keywords' => '',
        'seo_description' => '', 'canonical' => '', 'published_at' => date('Y-m-d H:i:s'), 'created_at' => '', 'updated_at' => '',
    );
}

if (get_val('action') === 'delatt') {
    if (isset($_GET['_token']) && hash_equals(Security::csrfToken(), $_GET['_token'])) {
        Uploader::delete((int)get_val('aid'));
        flash('success', t('附件已删除'));
    }
    redirect('/admin/index.php?p=post-edit&id=' . $id);
}

if (is_post()) {
    $data = array(
        'type' => in_array(post_val('type'), array('product', 'page'), true) ? post_val('type') : 'post',
        'title' => mb_substr(post_val('title'), 0, 200),
        'slug' => trim(post_val('slug')),
        'summary' => mb_substr(post_val('summary'), 0, 500),
        'content' => Security::cleanHtml(isset($_POST['content']) ? $_POST['content'] : ''),
        'cover' => post_val('cover'),
        'status' => in_array(post_val('status'), array('publish', 'draft', 'private'), true) ? post_val('status') : 'publish',
        'is_top' => post_val('is_top') !== '' ? 1 : 0,
        'allow_comment' => post_val('allow_comment') !== '' ? 1 : 0,
        'seo_title' => mb_substr(post_val('seo_title'), 0, 200),
        'seo_keywords' => mb_substr(post_val('seo_keywords'), 0, 255),
        'seo_description' => mb_substr(post_val('seo_description'), 0, 500),
        'canonical' => mb_substr(post_val('canonical'), 0, 255),
        'price' => post_val('price') === '' ? null : max(0, (float)post_val('price')),
        'stock' => post_val('stock') === '' ? -1 : max(-1, (int)post_val('stock')),
        'sku' => mb_substr(post_val('sku'), 0, 60),
        'product_url' => mb_substr(post_val('product_url'), 0, 255),
        'gallery' => trim(post_val('gallery')),
        // 访问密码：留空表示公开；填了就存哈希，前台输对才显示正文
        'password' => post_val('post_password') === '' ? null : Security::hash(post_val('post_password')),
        'updated_at' => date('Y-m-d H:i:s'),
    );
    $errors = array();
    if ($data['title'] === '') {
        $errors[] = t('标题不能为空');
    }
    if ($data['slug'] === '') {
        $data['slug'] = slugify($data['title'], 'p' . date('ymdHis'));
    }
    $data['slug'] = unique_slug(slugify($data['slug']), 'posts', $id);
    $published = post_val('published_at');
    if ($published === '') {
        $published = date('Y-m-d H:i:s');
    }
    $data['published_at'] = date('Y-m-d H:i:s', strtotime($published));
    if (!$errors) {
        $__oldStatus = $id ? (string)$post['status'] : '';
        if ($id) {
            if (post_val('post_password') === '' && post_val('clear_password') !== '1') {
                unset($data['password']); // 不填就不改动原密码
            }
            $data['user_id'] = (int)$post['user_id'];
            DB::update('posts', $data, 'id=:w_id', array('w_id' => $id));
            audit('更新内容', '《' . $data['title'] . '》状态：' . $data['status'], 'post#' . $id);
        } else {
            $data['user_id'] = (int)$user['id'];
            $data['views'] = 0;
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = DB::insert('posts', $data);
            audit('发布内容', '《' . $data['title'] . '》类型：' . $data['type'] . '，状态：' . $data['status'], 'post#' . $id);
        }
        save_post_tags($id, post_val('tags'));
        // 新文章在获得 ID 前上传的附件：保存时补上关联，避免永远停在“未关联”
        $__pending = array_slice(array_unique(array_filter(array_map('intval', explode(',', (string)post_val('pending_atts'))))), 0, 50);
        if ($__pending) {
            $__in = implode(',', array_fill(0, count($__pending), '?'));
            DB::run('UPDATE ' . DB::table('attachments') . ' SET post_id=? WHERE post_id=0 AND user_id=? AND id IN (' . $__in . ')',
                array_merge(array((int)$id, (int)$user['id']), $__pending));
        }
        // 外链图片本地化：默认勾选，发布 / 保存时把正文、封面、图集里的外链图抓回本站
        // 草稿先不抓外链图：草稿不对外，抓图既慢又会占附件/数据库；发布时再统一本地化。
        if (post_val('localize_remote') === '1' && $data['status'] !== 'draft') {
            $__lr = RemoteImage::localizePost($data['content'], $data['cover'], isset($data['gallery']) ? $data['gallery'] : '', $id, (int)$user['id']);
            $__upd = array();
            if ($__lr['content'] !== $data['content']) {
                $__upd['content'] = $__lr['content'];
            }
            if ($__lr['cover'] !== $data['cover']) {
                $__upd['cover'] = $__lr['cover'];
            }
            if (isset($data['gallery']) && $__lr['gallery'] !== $data['gallery']) {
                $__upd['gallery'] = $__lr['gallery'];
            }
            if ($__upd) {
                DB::update('posts', $__upd, 'id=:w_id', array('w_id' => $id));
            }
            $__parts = array();
            if ($__lr['localized'] > 0) {
                $__parts[] = t('已本地化 %d 张外链图片', array($__lr['localized']));
            }
            if ($__lr['failed']) {
                $__parts[] = t('%d 张抓取失败，已保留原链接', array(count($__lr['failed'])));
            }
            if ($__lr['skipped'] > 0) {
                $__parts[] = t('%d 张超过单次上限，可再次保存继续处理', array($__lr['skipped']));
            }
            if ($__parts) {
                flash('info', implode('；', $__parts));
            }
            if ($__lr['localized'] > 0 || $__lr['failed']) {
                audit('外链图片本地化', '《' . $data['title'] . '》成功 ' . $__lr['localized'] . ' 张，失败 ' . count($__lr['failed']) . ' 张', 'post#' . $id);
            }
        }
        // 草稿 / 私密内容不产生公开页面缓存，没必要每次保存都清空整站缓存；
        // 只有原本已发布、或这次转为发布时才刷新，避免草稿保存把缓存打穿。
        $__cacheNeedsFlush = $__oldStatus === 'publish' || $data['status'] === 'publish';
        if ($__cacheNeedsFlush) {
            Cache::flush();
        }
        // 发布/更新后立即向已配置的站长平台推送（去重由 Pusher 负责，失败不影响保存）
        if ($data['status'] === 'publish' && opt_bool('push_on_publish', true) && Pusher::enabled()) {
            $__saved = DB::one('SELECT * FROM ' . DB::table('posts') . ' WHERE id=? LIMIT 1', array($id));
            if ($__saved) {
                Pusher::pushUrl(post_url($__saved), $__saved['updated_at']);
            }
        }
        flash('success', t('内容已保存'));
        redirect('/admin/index.php?p=post-edit&id=' . $id);
    } else {
        $post = array_merge($post, $data);
        flash('error', implode('；', $errors));
    }
}

$tags = $id ? post_tags($id) : array();
$tagNames = array();
foreach ($tags as $tg) {
    $tagNames[] = $tg['name'];
}
$atts = $id ? DB::all('SELECT * FROM ' . DB::table('attachments') . ' WHERE post_id=? ORDER BY id DESC', array($id)) : array();
$isProduct = $post['type'] === 'product';
$editorContent = isset($_POST['content']) ? Security::cleanHtml($_POST['content']) : $post['content'];
$previewTitle = class_exists('Seo') ? Seo::pick($post['seo_title'], $post['title']) : ($post['seo_title'] !== '' ? $post['seo_title'] : ($post['title'] !== '' ? $post['title'] : t('文章标题')));
$previewDesc = $post['seo_description'] !== '' ? $post['seo_description'] : ($post['summary'] !== '' ? $post['summary'] : t('这里会展示文章摘要或 TDK 描述，建议 80-160 字。'));
$previewSlug = $post['slug'] !== '' ? $post['slug'] : 'your-post-slug';
?>
<?php
// 媒体库最近 60 张图片，供编辑器「媒体库」直接插入
$__mediaRows = array();
try {
    $__mediaRows = DB::all("SELECT * FROM " . DB::table('attachments') . " WHERE (mime LIKE 'image/%' OR ext IN ('jpg','jpeg','png','gif','webp','svg')) ORDER BY id DESC LIMIT 60");
} catch (Exception $e) {
    $__mediaRows = array();
}
$__mediaJson = array();
foreach ($__mediaRows as $__m) {
    $__mediaJson[] = array('name' => (string)$__m['name'], 'url' => upload_url($__m['url']));
    // WebP 附件同时把原图放进媒体库，旧浏览器 / 需要原图时可以直接选
    $__orig = (strtolower((string)$__m['ext']) === 'webp') ? Uploader::originalUrl($__m) : '';
    if ($__orig !== '') {
        $__mediaJson[] = array('name' => (string)$__m['name'] . ' · ' . t('原图'), 'url' => $__orig);
    }
}
?>
<script>window.__mediaList = <?php echo json_encode($__mediaJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;</script>
<form method="post" id="postForm">
  <?php echo Security::csrfField(); ?>
  <input type="hidden" name="type" value="<?php echo e($post['type']); ?>">
  <input type="hidden" name="post_id" value="<?php echo (int)$id; ?>">
  <input type="hidden" name="pending_atts" id="pendingAtts" value="">
  <div class="two-col">
    <div>
      <div class="card">
        <!-- 古登堡式大标题：不像表单输入框，而是文章本身的标题 -->
        <div class="ed-title-row">
          <textarea class="ed-title-input" name="title" id="postTitle" rows="1" placeholder="<?php echo t('添加标题'); ?>" maxlength="200" required><?php echo e($post['title']); ?></textarea>
          <span class="pill"><?php echo $post['type'] === 'product' ? t('产品') : ($post['type'] === 'page' ? t('页面') : t('文章')); ?></span>
        </div>
        <div class="editor" id="editorBox">
          <div class="editor-head">
            <div class="ed-tabs">
              <button type="button" class="ed-tab active" data-mode="visual">可视化编辑</button>
              <button type="button" class="ed-tab" data-mode="source">HTML 源码</button>
            </div>
            <div class="ed-head-right">
              <span id="charCount">0 字</span>
              <span id="readTime">约 0 分钟阅读</span>
              <button type="button" class="ed-ghost" data-cmd="full" title="<?php echo t('全屏编辑（Esc 退出）'); ?>"><?php echo t('全屏'); ?></button>
            </div>
          </div>

          <div class="editor-toolbar" id="editorToolbar">
            <div class="ed-primary">
              <button type="button" class="ed-plus" data-cmd="slash" title="<?php echo t('插入区块（标题、图片、表格、提示框…）'); ?>">＋</button>
              <select id="blockType" class="ed-select" title="<?php echo t('把当前这一段变成标题/引用/代码'); ?>">
                <option value="p"><?php echo t('正文'); ?></option>
                <option value="h2"><?php echo t('大标题'); ?></option>
                <option value="h3"><?php echo t('中标题'); ?></option>
                <option value="h4"><?php echo t('小标题'); ?></option>
                <option value="blockquote"><?php echo t('引用'); ?></option>
                <option value="pre"><?php echo t('代码块'); ?></option>
              </select>
              <select id="fontSize" class="ed-select" title="<?php echo t('字号'); ?>">
                <option value=""><?php echo t('字号'); ?></option>
                <option value="14px">14 px</option>
                <option value="16px">16 px</option>
                <option value="18px">18 px</option>
                <option value="20px">20 px</option>
                <option value="24px">24 px</option>
                <option value="28px">28 px</option>
                <option value="32px">32 px</option>
              </select>
              <span class="ed-divider"></span>
              <button type="button" data-cmd="bold" title="Ctrl+B"><b>B</b></button>
              <button type="button" data-cmd="italic" title="Ctrl+I"><i>I</i></button>
              <button type="button" data-cmd="link" title="Ctrl+K"><?php echo icon('link', '', 15); ?> <span class="ed-txt"><?php echo t('链接'); ?></span></button>
              <button type="button" data-cmd="image"><?php echo icon('image', '', 15); ?> <span class="ed-txt"><?php echo t('图片'); ?></span></button>
              <button type="button" data-cmd="codeblock" title="<?php echo t('插入带语法高亮的代码块'); ?>"><span class="ed-code-ico">&lt;/&gt;</span> <span class="ed-txt"><?php echo t('代码'); ?></span></button>
              <button type="button" class="ed-more-btn" data-cmd="more"><?php echo t('更多'); ?> ▾</button>
            </div>

            <div class="ed-more">
              <div class="ed-group">
                <span class="ed-label"><?php echo t('文字'); ?></span>
                <button type="button" data-cmd="underline"><u>U</u></button>
                <button type="button" data-cmd="strike"><s>S</s></button>
                <button type="button" data-cmd="highlight"><?php echo t('高亮'); ?></button>
                <button type="button" data-cmd="color" class="ed-color"><span class="ed-swatch"></span><?php echo t('颜色'); ?></button>
              </div>
              <div class="ed-group">
                <span class="ed-label"><?php echo t('字号'); ?></span>
                <button type="button" data-cmd="font-size" data-size="14px">小</button>
                <button type="button" data-cmd="font-size" data-size="16px">正文</button>
                <button type="button" data-cmd="font-size" data-size="20px">大</button>
                <button type="button" data-cmd="font-size" data-size="26px">特大</button>
              </div>
              <div class="ed-group">
                <span class="ed-label"><?php echo t('对齐'); ?></span>
                <button type="button" data-cmd="align-left"><?php echo t('左'); ?></button>
                <button type="button" data-cmd="align-center"><?php echo t('中'); ?></button>
                <button type="button" data-cmd="align-right"><?php echo t('右'); ?></button>
              </div>
              <div class="ed-group">
                <span class="ed-label"><?php echo t('列表'); ?></span>
                <button type="button" data-cmd="ul">• <?php echo t('无序'); ?></button>
                <button type="button" data-cmd="ol">1. <?php echo t('有序'); ?></button>
                <button type="button" data-cmd="outdent"><?php echo t('减缩进'); ?></button>
                <button type="button" data-cmd="indent"><?php echo t('加缩进'); ?></button>
              </div>
              <div class="ed-group">
                <span class="ed-label"><?php echo t('插入'); ?></span>
                <button type="button" data-cmd="media"><?php echo t('媒体库'); ?></button>
                <button type="button" data-cmd="file"><?php echo t('附件'); ?></button>
                <button type="button" data-cmd="video"><?php echo t('上传视频'); ?></button>
                <button type="button" data-cmd="urlimage"><?php echo t('外链图片'); ?></button>
                <button type="button" data-cmd="urlvideo"><?php echo t('外链视频'); ?></button>
                <button type="button" data-cmd="codeblock"><?php echo t('代码块'); ?></button>
                <button type="button" data-cmd="table"><?php echo t('表格'); ?></button>
                <button type="button" data-cmd="callout"><?php echo t('提示框'); ?></button>
                <button type="button" data-cmd="anchor"><?php echo t('锚点'); ?></button>
                <button type="button" data-cmd="hr"><?php echo t('分隔线'); ?></button>
              </div>
              <div class="ed-group">
                <button type="button" data-cmd="clear"><?php echo t('清除格式'); ?></button>
              </div>
            </div>

            <div class="ed-mobile-inner">
              <button type="button" data-cmd="bold"><b>B</b></button>
              <button type="button" data-cmd="italic"><i>I</i></button>
              <button type="button" data-cmd="link"><?php echo icon('link', '', 15); ?></button>
              <button type="button" data-cmd="image"><?php echo icon('image', '', 15); ?></button>
              <button type="button" data-cmd="font-size" data-size="20px">字</button>
              <button type="button" data-cmd="codeblock" title="<?php echo t('代码块'); ?>">&lt;/&gt;</button>
              <button type="button" class="ed-plus" data-cmd="slash">＋</button>
              <button type="button" data-cmd="more">⋯</button>
            </div>

            <div class="ed-palette" id="colorPalette" hidden>
              <span data-color="#111827" style="background:#111827"></span>
              <span data-color="#dc2626" style="background:#dc2626"></span>
              <span data-color="#ea580c" style="background:#ea580c"></span>
              <span data-color="#ca8a04" style="background:#ca8a04"></span>
              <span data-color="#16a34a" style="background:#16a34a"></span>
              <span data-color="#0891b2" style="background:#0891b2"></span>
              <span data-color="#2563eb" style="background:#2563eb"></span>
              <span data-color="#7c3aed" style="background:#7c3aed"></span>
              <span data-color="#db2777" style="background:#db2777"></span>
              <span data-color="#6b7280" style="background:#6b7280"></span>
            </div>
          </div>

          <div class="editor-body">
            <div class="editor-area" id="contentArea" contenteditable="true" data-placeholder="<?php echo t('直接输入正文即可。选中文字可加粗或改成标题；在空行输入 / 可插入图片、表格、提示框等区块；也可以把图片直接拖进来。'); ?>"><?php echo $editorContent; ?></div>
            <textarea class="code" id="sourceArea" spellcheck="false" style="display:none"></textarea>
            <div class="ed-slash" id="slashMenu" hidden></div>
            <div class="ed-bubble" id="bubbleBar" hidden>
              <button type="button" data-cmd="bold"><?php echo t('加粗'); ?></button>
              <button type="button" data-cmd="italic"><?php echo t('斜体'); ?></button>
              <button type="button" data-cmd="highlight"><?php echo t('高亮'); ?></button>
              <button type="button" data-cmd="link"><?php echo t('链接'); ?></button>
            </div>
            <div class="ed-drop" id="dropHint"><?php echo t('松开即可上传图片或附件'); ?></div>
          </div>

          <textarea name="content" id="contentHtml" hidden><?php echo e($editorContent); ?></textarea>
          <input type="file" id="editorImageInput" accept="image/*" style="display:none">
          <input type="file" id="editorMediaInput" style="display:none">
          <input type="file" id="editorVideoInput" accept="video/*" style="display:none">

          <div class="editor-foot">
            <span id="draftState"><?php echo t('草稿每 15 秒存本机，不写数据库；误关闭也能恢复'); ?></span>
            <span class="ed-keys">Ctrl+B <?php echo t('加粗'); ?> · Ctrl+K <?php echo t('链接'); ?> · Ctrl+S <?php echo t('保存'); ?></span>
          </div>
        </div>
        <div class="ed-table-tools" id="edTableTools" hidden>
          <span class="ed-tt-label">表格</span>
          <button type="button" data-table-act="row-above">上方插行</button>
          <button type="button" data-table-act="row-below">下方插行</button>
          <button type="button" data-table-act="col-left">左侧插列</button>
          <button type="button" data-table-act="col-right">右侧插列</button>
          <button type="button" data-table-act="row-del">删除行</button>
          <button type="button" data-table-act="col-del">删除列</button>
          <button type="button" data-table-act="head">表头</button>
          <button type="button" data-table-act="align-left">左</button>
          <button type="button" data-table-act="align-center">中</button>
          <button type="button" data-table-act="align-right">右</button>
          <button type="button" class="danger" data-table-act="table-del">删表</button>
        </div>

        <div class="ed-table-modal" id="edTableModal" hidden>
          <div class="ed-table-backdrop" data-table-close></div>
          <div class="ed-table-card" role="dialog" aria-modal="true" aria-labelledby="edTableTitle">
            <div class="ed-table-head">
              <h3 id="edTableTitle"><?php echo t('插入表格'); ?></h3>
              <button type="button" class="ed-table-x" data-table-close aria-label="<?php echo t('关闭'); ?>">×</button>
            </div>
            <div class="ed-table-body">
              <div class="ed-table-preview-wrap">
                <div class="ed-table-preview" id="edTablePreview"></div>
                <p class="hint"><?php echo t('这是插入后的效果。行列、表头和对齐方式都可以在这里先选好。'); ?></p>
              </div>
              <div class="ed-table-fields">
                <div class="ed-table-two">
                  <label><?php echo t('行数（含表头）'); ?>
                    <input type="number" id="edTableRows" min="2" max="20" value="3" inputmode="numeric">
                  </label>
                  <label><?php echo t('列数'); ?>
                    <input type="number" id="edTableCols" min="1" max="10" value="3" inputmode="numeric">
                  </label>
                </div>
                <label class="ed-table-check"><input type="checkbox" id="edTableHeader" checked> <?php echo t('第一行作为表头（加粗、浅色底）'); ?></label>
                <label><?php echo t('对齐方式'); ?>
                  <select id="edTableAlign">
                    <option value="left">左对齐（推荐）</option>
                    <option value="center">居中</option>
                    <option value="right">右对齐</option>
                  </select>
                </label>
                <label><?php echo t('表格样式'); ?>
                  <select id="edTableStyle">
                    <option value="grid">网格线（推荐）</option>
                    <option value="zebra">斑马纹</option>
                    <option value="simple">极简横向</option>
                  </select>
                </label>
                <div class="ed-table-tip"><?php echo t('插入后点击表格任意单元格，会出现浮动工具条，可继续增删行列、切换表头。手机上横向滑动可查看宽表格。'); ?></div>
              </div>
            </div>
            <div class="ed-table-foot">
              <span><?php echo t('适合参数表、对比表、价格表'); ?></span>
              <button type="button" class="btn small" data-table-close><?php echo t('取消'); ?></button>
              <button type="button" class="btn primary" id="edTableInsert"><?php echo t('插入表格'); ?></button>
            </div>
          </div>
        </div>

        <div class="ed-code-modal" id="edCodeModal" hidden>
          <div class="ed-code-backdrop" data-code-close></div>
          <div class="ed-code-card" role="dialog" aria-modal="true" aria-labelledby="edCodeTitle">
            <div class="ed-code-head">
              <h3 id="edCodeTitle"><?php echo t('插入代码块'); ?></h3>
              <button type="button" class="ed-code-x" data-code-close aria-label="<?php echo t('关闭'); ?>">×</button>
            </div>
            <div class="ed-code-row">
              <label><?php echo t('语言'); ?>
                <select id="edCodeLang">
                  <option value="php">PHP</option>
                  <option value="js">JavaScript</option>
                  <option value="html">HTML</option>
                  <option value="css">CSS</option>
                  <option value="sql">SQL</option>
                  <option value="json">JSON</option>
                  <option value="bash">Bash / Shell</option>
                  <option value="python">Python</option>
                  <option value="java">Java</option>
                  <option value="go">Go</option>
                  <option value="plain">纯文本</option>
                </select>
              </label>
              <span><?php echo t('前台会自动高亮；手机上也能直接粘贴。'); ?></span>
            </div>
            <textarea id="edCodeInput" spellcheck="false" placeholder="<?php echo t('在这里粘贴或输入代码…'); ?>"></textarea>
            <div class="ed-code-preview">
              <div class="ed-code-preview-head"><b><?php echo t('高亮预览'); ?></b><span id="edCodePreviewState"><?php echo t('输入代码后实时预览'); ?></span><button type="button" class="btn small" id="edCodeCopy" title="<?php echo t('复制输入的代码'); ?>"><?php echo t('复制代码'); ?></button></div>
              <pre id="edCodePreview"><code class="ed-code-ph"><?php echo t('输入代码后，这里会显示与前台一致的语法高亮。'); ?></code></pre>
            </div>
            <div class="ed-code-foot">
              <button type="button" class="btn small" data-code-close><?php echo t('取消'); ?></button>
              <button type="button" class="btn primary" id="edCodeInsert"><?php echo t('插入代码'); ?></button>
            </div>
          </div>
        </div>

        <div class="ed-code-modal" id="edLinkModal" hidden>
          <div class="ed-code-backdrop" data-link-close></div>
          <div class="ed-code-card ed-url-card" role="dialog" aria-modal="true" aria-labelledby="edLinkTitle">
            <div class="ed-code-head">
              <h3 id="edLinkTitle"><?php echo t('插入链接'); ?></h3>
              <button type="button" class="ed-code-x" data-link-close aria-label="<?php echo t('关闭'); ?>">×</button>
            </div>
            <div class="ed-url-body">
              <label for="edLinkInput"><?php echo t('链接地址'); ?> <span><?php echo t('站内可写 /archives，站外需以 https:// 开头'); ?></span></label>
              <input type="text" id="edLinkInput" spellcheck="false" autocomplete="off" placeholder="https://">
              <label for="edLinkText"><?php echo t('显示文字'); ?> <span><?php echo t('留空则直接显示链接地址'); ?></span></label>
              <input type="text" id="edLinkText" maxlength="160" placeholder="<?php echo t('例如：查看全部归档'); ?>">
              <label class="ed-link-new"><input type="checkbox" id="edLinkBlank" checked> <?php echo t('在新标签页打开（推荐站外链接）'); ?></label>
              <p class="ed-url-error" id="edLinkError" hidden></p>
            </div>
            <div class="ed-code-foot">
              <button type="button" class="btn small" data-link-close><?php echo t('取消'); ?></button>
              <button type="button" class="btn primary" id="edLinkInsert"><?php echo t('插入链接'); ?></button>
            </div>
          </div>
        </div>

        <div class="ed-code-modal" id="edMediaModal" hidden>
          <div class="ed-code-backdrop" data-media-close></div>
          <div class="ed-code-card ed-url-card" role="dialog" aria-modal="true" aria-labelledby="edMediaTitle">
            <div class="ed-code-head">
              <h3 id="edMediaTitle"><?php echo t('从媒体库插入'); ?></h3>
              <button type="button" class="ed-code-x" data-media-close aria-label="<?php echo t('关闭'); ?>">×</button>
            </div>
            <div class="ed-url-body">
              <div class="ed-media-grid" id="edMediaGrid"></div>
            </div>
            <div class="ed-code-foot">
              <button type="button" class="btn small" data-media-close><?php echo t('取消'); ?></button>
            </div>
          </div>
        </div>

        <div class="ed-code-modal" id="edUrlModal" hidden>
          <div class="ed-code-backdrop" data-url-close></div>
          <div class="ed-code-card ed-url-card" role="dialog" aria-modal="true" aria-labelledby="edUrlTitle">
            <div class="ed-code-head">
              <h3 id="edUrlTitle"><?php echo t('插入外链图片'); ?></h3>
              <button type="button" class="ed-code-x" data-url-close aria-label="<?php echo t('关闭'); ?>">×</button>
            </div>
            <div class="ed-url-body">
              <label for="edUrlInput"><?php echo t('外部地址'); ?> <span id="edUrlHint"><?php echo t('图片直链需以 http:// 或 https:// 开头'); ?></span></label>
              <input type="url" id="edUrlInput" spellcheck="false" autocomplete="off" placeholder="https://">
              <label for="edUrlAlt" id="edUrlAltWrap"><?php echo t('图片说明'); ?> <span><?php echo t('可选，利于 SEO 与无障碍阅读'); ?></span></label>
              <input type="text" id="edUrlAlt" maxlength="160" placeholder="<?php echo t('例如：岚序后台控制台截图'); ?>">
              <div class="ed-url-preview" id="edUrlPreview"><span class="ed-url-empty"><?php echo t('粘贴地址后，这里会显示预览'); ?></span></div>
              <p class="ed-url-note" id="edUrlNote"><?php echo t('发布保存时，系统会按「远程图片本地化」设置自动下载到本站；同域名图片不会重复下载。'); ?></p>
              <p class="ed-url-error" id="edUrlError" hidden></p>
            </div>
            <div class="ed-code-foot">
              <button type="button" class="btn small" data-url-close><?php echo t('取消'); ?></button>
              <button type="button" class="btn primary" id="edUrlInsert"><?php echo t('插入'); ?></button>
            </div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-head">
          <h2><?php echo t('SEO / TDK 设置'); ?></h2>
          <div style="display:flex;gap:8px">
            <button class="btn small" type="button" onclick="document.querySelector('[name=seo_title]').value=document.querySelector('[name=title]').value"><?php echo t('同步标题'); ?></button>
            <button class="btn small" type="button" onclick="document.querySelector('[name=seo_keywords]').value=document.querySelector('[name=tags]').value"><?php echo t('同步标签为关键词'); ?></button>
            <button class="btn small" type="button" onclick="document.querySelector('[name=seo_description]').value=document.querySelector('[name=summary]').value"><?php echo t('同步摘要'); ?></button>
          </div>
        </div>
        <div class="field">
          <label class="f"><?php echo t('SEO 标题（Title）'); ?> <span class="muted"><?php echo t('留空则使用文章标题'); ?></span></label>
          <input type="text" name="seo_title" value="<?php echo e($post['seo_title']); ?>" maxlength="200" placeholder="<?php echo t('建议 30-60 字，包含核心关键词'); ?>">
        </div>
        <div class="field">
          <label class="f"><?php echo t('关键词（Keywords）'); ?></label>
          <input type="text" name="seo_keywords" value="<?php echo e($post['seo_keywords']); ?>" maxlength="255" placeholder="<?php echo t('多个关键词用英文逗号分隔'); ?>">
        </div>
        <div class="field">
          <label class="f"><?php echo t('描述（Description）'); ?></label>
          <textarea name="seo_description" maxlength="500" style="min-height:80px" placeholder="<?php echo t('建议 80-160 字，概括文章价值，提升点击率'); ?>"><?php echo e($post['seo_description']); ?></textarea>
        </div>
        <div class="field">
          <label class="f"><?php echo t('Canonical 规范地址'); ?> <span class="muted"><?php echo t('可选，用于解决重复内容'); ?></span></label>
          <input type="url" name="canonical" value="<?php echo e($post['canonical']); ?>" placeholder="https://example.com/post/xxx">
        </div>
        <div style="border:1px solid #e8ecf2;border-radius:10px;padding:14px 16px;background:#fbfcfe">
          <div style="font-size:12px;color:#7b8797;margin-bottom:6px"><?php echo t('搜索结果预览'); ?></div>
          <div style="color:#1a0dab;font-size:16px;line-height:1.4"><?php echo e($previewTitle); ?></div>
          <div style="color:#0b7b3e;font-size:12.5px"><?php echo e(post_url(array('id' => isset($post['id']) ? $post['id'] : 0, 'slug' => $previewSlug, 'type' => 'post', 'published_at' => isset($post['published_at']) ? $post['published_at'] : ''))); ?></div>
          <div style="color:#4d5156;font-size:12.5px;line-height:1.6"><?php echo e(mb_substr($previewDesc, 0, 160)); ?></div>
        </div>
      </div>
    </div>

    <div>
      <div class="card">
        <div class="card-head"><h2><?php echo t('发布'); ?></h2><?php if ($id): ?><a class="btn small" href="<?php echo e($post['status'] === 'publish' ? post_url($post) : post_preview_url($post)); ?>" target="_blank"><?php echo $post['status'] === 'publish' ? t('预览') : t('预览（仅自己可见）'); ?> ↗</a><?php endif; ?></div>
        <div class="field">
          <label class="f"><?php echo t('状态'); ?></label>
          <select name="status">
            <option value="publish" <?php echo $post['status'] === 'publish' ? 'selected' : ''; ?>><?php echo t('已发布'); ?></option>
            <option value="draft" <?php echo $post['status'] === 'draft' ? 'selected' : ''; ?>><?php echo t('草稿'); ?></option>
            <option value="private" <?php echo $post['status'] === 'private' ? 'selected' : ''; ?>><?php echo t('私密'); ?></option>
          </select>
        </div>
        <div class="field">
          <label class="f"><?php echo t('发布时间'); ?></label>
          <input type="datetime-local" name="published_at" value="<?php echo $post['published_at'] ? date('Y-m-d\TH:i', strtotime($post['published_at'])) : ''; ?>">
        </div>
        <div class="field">
          <label class="f"><?php echo t('标签'); ?></label>
          <input type="text" name="tags" value="<?php echo e(implode(',', $tagNames)); ?>" placeholder="<?php echo t('多个标签用逗号分隔'); ?>">
        </div>
        <div class="field">
          <label class="f"><?php echo t('访问密码（可选）'); ?></label>
          <input type="text" name="post_password" value="" autocomplete="new-password" placeholder="<?php echo $post['password'] ? t('已设置密码，留空表示不修改') : t('留空 = 所有人可读'); ?>">
          <?php if ($post['password']): ?>
            <label class="check" style="margin-top:6px"><input type="checkbox" name="clear_password" value="1"><span><?php echo t('清除密码，改为公开'); ?></span></label>
          <?php endif; ?>
          <div class="hint"><?php echo t('设置后前台只显示密码框，输入正确才显示正文；搜索引擎拿不到正文（自动 noindex）。密码只存哈希，忘了只能重设。'); ?></div>
        </div>
        <label class="check"><input type="checkbox" name="is_top" value="1" <?php echo (int)$post['is_top'] === 1 ? 'checked' : ''; ?>><span><?php echo t('置顶显示'); ?></span></label>
        <label class="check"><input type="checkbox" name="allow_comment" value="1" <?php echo (int)$post['allow_comment'] === 1 ? 'checked' : ''; ?>><span><?php echo t('允许评论'); ?></span></label>
        <label class="check" style="margin-top:8px"><input type="checkbox" name="localize_remote" value="1" checked><span><?php echo t('外链图片下载到本站'); ?></span></label>
        <div class="hint" style="margin-top:2px"><?php echo t('默认勾选。保存时抓取正文、封面、产品图集里的 http(s) 图片，转存到附件库；同一源地址已经下载过会直接复用，不再重复请求远端。使用 Chrome UA 直接访问、不发送来路，失败保留原链接。每篇最多 12 张。'); ?></div>
        <button class="btn primary block" type="submit"><?php echo $id ? t('保存修改') : t('立即发布'); ?></button>
        <?php if ($id): ?><div class="hint" style="text-align:center;margin-top:8px">ID <?php echo $id; ?> · <?php echo t('浏览'); ?> <?php echo (int)$post['views']; ?> · <?php echo t('创建于'); ?> <?php echo date_fmt($post['created_at'], 'Y-m-d'); ?></div><?php endif; ?>
      </div>

      <?php if ($isProduct): ?>
      <div class="card">
        <div class="card-head"><h2><?php echo t('产品信息'); ?></h2></div>
        <div class="form-row">
          <div class="field"><label class="f"><?php echo t('售价（元）'); ?></label><input type="text" name="price" value="<?php echo e($post['price']); ?>" placeholder="9800.00"></div>
          <div class="field"><label class="f"><?php echo t('库存'); ?><span class="muted"><?php echo t('填 -1 表示不限库存'); ?></span></label><input type="number" name="stock" value="<?php echo e(isset($post['stock']) ? $post['stock'] : -1); ?>" min="-1"></div>
        </div>
        <div class="form-row">
          <div class="field"><label class="f"><?php echo t('商品编号 SKU'); ?><span class="muted"><?php echo t('可选，方便对账'); ?></span></label><input type="text" name="sku" value="<?php echo e(isset($post['sku']) ? $post['sku'] : ''); ?>" placeholder="A-001"></div>
          <div class="field"><label class="f"><?php echo t('购买 / 咨询链接'); ?><span class="muted"><?php echo t('填了前台显示按钮，留空走站内下单'); ?></span></label><input type="url" name="product_url" value="<?php echo e($post['product_url']); ?>" placeholder="https://"></div>
        </div>
        <div class="field"><label class="f"><?php echo t('产品图集'); ?><span class="muted"><?php echo t('每行一个图片地址'); ?></span></label><textarea name="gallery" style="min-height:90px"><?php echo e($post['gallery']); ?></textarea></div>
      </div>
      <?php endif; ?>

      <div class="card">
        <div class="card-head"><h2><?php echo t('封面图'); ?></h2></div>
        <img id="coverPreview" src="<?php echo e($post['cover'] ? upload_url($post['cover']) : asset('/assets/img/placeholder.svg')); ?>" alt="" style="width:100%;border-radius:10px;border:1px solid #e8ecf2;margin-bottom:10px">
        <input type="text" name="cover" id="coverInput" value="<?php echo e($post['cover']); ?>" placeholder="<?php echo t('图片地址或点击下方上传'); ?>">
        <div style="display:flex;gap:8px;margin-top:10px">
          <label class="btn small" style="cursor:pointer"><?php echo t('上传封面'); ?><input type="file" accept="image/*" data-upload-target="coverInput" data-preview="coverPreview" style="display:none"></label>
          <button class="btn small" type="button" onclick="document.getElementById('coverInput').value='';document.getElementById('coverPreview').src='<?php echo e(asset('/assets/img/placeholder.svg')); ?>'"><?php echo t('移除'); ?></button>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><h2><?php echo t('别名 URL'); ?></h2></div>
        <input type="text" name="slug" id="postSlug" value="<?php echo e($post['slug']); ?>" placeholder="my-first-post">
        <div class="hint"><?php echo t('将生成：'); ?><?php echo e(rtrim(opt('site_url'), '/')); ?>/<?php echo $post['type'] === 'product' ? 'product' : ($post['type'] === 'page' ? 'page' : 'post'); ?>/<span id="slugEcho"><?php echo e($previewSlug); ?></span></div>
      </div>

      <div class="card">
        <div class="card-head"><h2><?php echo t('本文章附件'); ?></h2><span class="pill"><?php echo count($atts); ?></span></div>
        <?php if (!$atts): ?><div class="hint"><?php echo t('暂无附件。编辑器内上传的图片会自动记录到附件库。'); ?></div><?php endif; ?>
        <?php foreach ($atts as $a): ?>
          <?php
          $__cur = !empty($a['url']) ? (string)$a['url'] : upload_url($a['path']);
          $__orig = Uploader::originalUrl($a);
          $__pair = strtolower((string)$a['ext']) === 'webp' && $__orig !== '' && !preg_match('/\.webp$/i', (string)parse_url($__orig, PHP_URL_PATH));
          ?>
          <div style="display:flex;gap:10px;align-items:flex-start;padding:9px 0;border-bottom:1px dashed #f0f3f8">
            <div style="display:flex;gap:8px;flex:0 0 auto">
              <?php if ($__pair): ?>
                <div style="text-align:center">
                  <a href="<?php echo e($__orig); ?>" target="_blank" rel="noopener" title="<?php echo t('打开原图'); ?>"><img class="thumb" src="<?php echo e($__orig); ?>" alt=""></a>
                  <div class="muted" style="font-size:10px;margin-top:2px"><?php echo t('原图'); ?><?php if (!empty($a['orig_size'])): ?> · <?php echo Uploader::humanSize($a['orig_size']); ?><?php endif; ?></div>
                </div>
                <div style="text-align:center">
                  <a href="<?php echo e($__cur); ?>" target="_blank" rel="noopener" title="<?php echo t('打开 WebP'); ?>"><img class="thumb" src="<?php echo e($__cur); ?>" alt=""></a>
                  <div class="muted" style="font-size:10px;margin-top:2px">WebP · <?php echo Uploader::humanSize($a['size']); ?></div>
                </div>
              <?php else: ?>
                <div style="text-align:center">
                  <?php if (Uploader::isImageRow($a)): ?><a href="<?php echo e($__cur); ?>" target="_blank" rel="noopener"><img class="thumb" src="<?php echo e($__cur); ?>" alt=""></a><?php else: ?><span class="thumb" style="display:grid;place-items:center"><?php echo e($a['ext']); ?></span><?php endif; ?>
                  <div class="muted" style="font-size:10px;margin-top:2px"><?php echo Uploader::humanSize($a['size']); ?></div>
                </div>
              <?php endif; ?>
            </div>
            <div style="min-width:0;flex:1">
              <div style="font-size:12.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo e($a['name']); ?></div>
              <div class="muted"><?php echo Uploader::humanSize($a['size']); ?> · <?php echo e($a['width'] . '×' . $a['height']); ?></div>
              <?php if ($__pair): ?><div class="hint" style="font-size:11px;margin-top:2px"><?php echo t('原图与 WebP 都已保留；旧浏览器自动读取原图。'); ?></div><?php endif; ?>
            </div>
            <a class="btn small danger" href="<?php echo e(admin_url('p=post-edit&id=' . $id . '&action=delatt&aid=' . $a['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>" data-confirm="<?php echo $__pair ? t('删除该附件会同时删除原图和 WebP，确定？') : t('删除该附件文件？'); ?>">×</a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</form>
<script>
document.getElementById('postSlug').addEventListener('input',function(){document.getElementById('slugEcho').textContent=this.value||'your-post-slug';});
</script>
