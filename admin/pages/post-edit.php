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
        'title' => '', 'slug' => '', 'summary' => '', 'content' => '', 'cover' => '', 'category_id' => 0,
        'status' => 'publish', 'is_top' => 0, 'allow_comment' => 1, 'views' => 0, 'likes' => 0,
        'price' => '', 'product_url' => '', 'gallery' => '', 'seo_title' => '', 'seo_keywords' => '',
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
        'category_id' => (int)post_val('category_id'),
        'status' => in_array(post_val('status'), array('publish', 'draft', 'private'), true) ? post_val('status') : 'publish',
        'is_top' => post_val('is_top') !== '' ? 1 : 0,
        'allow_comment' => post_val('allow_comment') !== '' ? 1 : 0,
        'seo_title' => mb_substr(post_val('seo_title'), 0, 200),
        'seo_keywords' => mb_substr(post_val('seo_keywords'), 0, 255),
        'seo_description' => mb_substr(post_val('seo_description'), 0, 500),
        'canonical' => mb_substr(post_val('canonical'), 0, 255),
        'price' => post_val('price') === '' ? null : (float)post_val('price'),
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
        if ($data['category_id'] > 0) {
            DB::run('UPDATE ' . DB::table('posts') . ' SET category_id=? WHERE id=?', array($data['category_id'], $id));
        }
        save_post_tags($id, post_val('tags'));
        Cache::flush();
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

$cats = get_categories();
$tags = $id ? post_tags($id) : array();
$tagNames = array();
foreach ($tags as $tg) {
    $tagNames[] = $tg['name'];
}
$atts = $id ? DB::all('SELECT * FROM ' . DB::table('attachments') . ' WHERE post_id=? ORDER BY id DESC', array($id)) : array();
$isProduct = $post['type'] === 'product';
$editorContent = isset($_POST['content']) ? Security::cleanHtml($_POST['content']) : $post['content'];
$previewTitle = $post['seo_title'] !== '' ? $post['seo_title'] : ($post['title'] !== '' ? $post['title'] : t('文章标题'));
$previewDesc = $post['seo_description'] !== '' ? $post['seo_description'] : ($post['summary'] !== '' ? $post['summary'] : t('这里会展示文章摘要或 TDK 描述，建议 80-160 字。'));
$previewSlug = $post['slug'] !== '' ? $post['slug'] : 'your-post-slug';
?>
<form method="post" id="postForm">
  <?php echo Security::csrfField(); ?>
  <input type="hidden" name="type" value="<?php echo e($post['type']); ?>">
  <input type="hidden" name="post_id" value="<?php echo (int)$id; ?>">
  <div class="two-col">
    <div>
      <div class="card">
        <div class="toolbar" style="margin-bottom:12px">
          <input type="text" name="title" id="postTitle" value="<?php echo e($post['title']); ?>" placeholder="<?php echo t('请输入标题，好的标题是成功的一半'); ?>" style="font-size:17px;font-weight:600;max-width:640px" required>
          <span class="pill"><?php echo $post['type'] === 'product' ? t('产品') : ($post['type'] === 'page' ? t('页面') : t('文章')); ?></span>
        </div>
        <div class="editor" id="editorBox">
          <div class="editor-toolbar" id="editorToolbar">
            <button type="button" data-cmd="h2">H2</button>
            <button type="button" data-cmd="h3">H3</button>
            <button type="button" data-cmd="h4" title="<?php echo t('四级标题，适合细分小节；保存后自动生成锚点'); ?>">H4</button>
            <button type="button" data-cmd="p">正文</button>
            <span class="sep"></span>
            <button type="button" data-cmd="bold" style="font-weight:700">B</button>
            <button type="button" data-cmd="italic" style="font-style:italic">I</button>
            <button type="button" data-cmd="underline" style="text-decoration:underline">U</button>
            <button type="button" data-cmd="strike" style="text-decoration:line-through">S</button>
            <span class="sep"></span>
            <button type="button" data-cmd="align-left" title="<?php echo t('左对齐'); ?>">⇤</button>
            <button type="button" data-cmd="align-center" title="<?php echo t('居中'); ?>">↔</button>
            <button type="button" data-cmd="align-right" title="<?php echo t('右对齐'); ?>">⇥</button>
            <button type="button" data-cmd="highlight" title="<?php echo t('文字高亮'); ?>">🖍</button>
            <button type="button" data-cmd="color" title="<?php echo t('文字颜色'); ?>">A</button>
            <span class="sep"></span>
            <button type="button" data-cmd="ul">• <?php echo t('列表'); ?></button>
            <button type="button" data-cmd="ol">1. <?php echo t('列表'); ?></button>
            <button type="button" data-cmd="quote">“ ”</button>
            <button type="button" data-cmd="pre">&lt;/&gt;</button>
            <button type="button" data-cmd="link">🔗</button>
            <button type="button" data-cmd="anchor" title="<?php echo t('插入页内锚点链接：可跳到本文任意 H2/H3 标题'); ?>">#↗</button>
            <button type="button" data-cmd="image"><?php echo t('图片'); ?></button>
            <button type="button" data-cmd="media" title="<?php echo t('从媒体库插入已有图片，不用重复上传'); ?>"><?php echo t('媒体库'); ?></button>
            <button type="button" data-cmd="table"><?php echo t('表格'); ?></button>
            <button type="button" data-cmd="hr">—</button>
            <span class="sep"></span>
            <button type="button" data-cmd="clear"><?php echo t('清除格式'); ?></button>
            <button type="button" data-cmd="source">HTML</button>
            <button type="button" data-cmd="full">⛶</button>
            <span style="margin-left:auto;font-size:12px;color:#9aa6b6;padding:6px" id="draftState"><?php echo t('支持粘贴图片、拖拽上传'); ?><?php echo t('；草稿自动保存'); ?></span>
          </div>
          <div class="editor-area" id="contentArea" contenteditable="true" data-placeholder="<?php echo t('开始写作… 支持标题、列表、引用、代码、图片与表格'); ?>"><?php echo $editorContent; ?></div>
          <textarea class="code" id="sourceArea" style="display:none;border:0;border-radius:0;width:100%;padding:18px" spellcheck="false"></textarea>
          <textarea name="content" id="contentHtml" hidden><?php echo e($editorContent); ?></textarea>
          <input type="file" id="editorImageInput" accept="image/*" style="display:none">
          <div class="editor-foot">
            <span id="charCount">0 字</span>
            <span><?php echo t('图片将自动压缩并生成 WebP（如已开启）'); ?></span>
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
          <div style="color:#0b7b3e;font-size:12.5px"><?php echo e(rtrim(opt('site_url'), '/') . '/post/' . $previewSlug); ?></div>
          <div style="color:#4d5156;font-size:12.5px;line-height:1.6"><?php echo e(mb_substr($previewDesc, 0, 160)); ?></div>
        </div>
      </div>
    </div>

    <div>
      <div class="card">
        <div class="card-head"><h2><?php echo t('发布'); ?></h2><?php if ($id): ?><a class="btn small" href="<?php echo e(post_url($post)); ?>" target="_blank"><?php echo t('预览'); ?> ↗</a><?php endif; ?></div>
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
          <label class="f"><?php echo t('分类'); ?></label>
          <select name="category_id">
            <option value="0"><?php echo t('未分类'); ?></option>
            <?php
            // 二级分类缩进显示，父分类加粗，选起来不会搞混
            foreach ($cats as $c) { if ((int)$c['parent_id'] !== 0) continue;
                $kids = category_children($c['id']); ?>
              <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$post['category_id'] === (int)$c['id'] ? 'selected' : ''; ?>>▸ <?php echo e($c['name']); ?></option>
              <?php foreach ($kids as $k): ?>
                <option value="<?php echo (int)$k['id']; ?>" <?php echo (int)$post['category_id'] === (int)$k['id'] ? 'selected' : ''; ?>>　　└ <?php echo e($k['name']); ?></option>
              <?php endforeach; ?>
            <?php } ?>
          </select>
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
        <button class="btn primary block" type="submit"><?php echo $id ? t('保存修改') : t('立即发布'); ?></button>
        <?php if ($id): ?><div class="hint" style="text-align:center;margin-top:8px">ID <?php echo $id; ?> · <?php echo t('浏览'); ?> <?php echo (int)$post['views']; ?> · <?php echo t('创建于'); ?> <?php echo date_fmt($post['created_at'], 'Y-m-d'); ?></div><?php endif; ?>
      </div>

      <?php if ($isProduct): ?>
      <div class="card">
        <div class="card-head"><h2><?php echo t('产品信息'); ?></h2></div>
        <div class="field"><label class="f"><?php echo t('售价（元）'); ?></label><input type="text" name="price" value="<?php echo e($post['price']); ?>" placeholder="9800.00"></div>
        <div class="field"><label class="f"><?php echo t('购买 / 咨询链接'); ?></label><input type="url" name="product_url" value="<?php echo e($post['product_url']); ?>" placeholder="https://"></div>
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
        <div class="hint"><?php echo t('将生成：'); ?><?php echo e(rtrim(opt('site_url'), '/')); ?>/post/<span id="slugEcho"><?php echo e($previewSlug); ?></span></div>
      </div>

      <div class="card">
        <div class="card-head"><h2><?php echo t('本文章附件'); ?></h2><span class="pill"><?php echo count($atts); ?></span></div>
        <?php if (!$atts): ?><div class="hint"><?php echo t('暂无附件。编辑器内上传的图片会自动记录到附件库。'); ?></div><?php endif; ?>
        <?php foreach ($atts as $a): ?>
          <div style="display:flex;gap:10px;align-items:center;padding:8px 0;border-bottom:1px dashed #f0f3f8">
            <?php if (in_array($a['ext'], array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)): ?><img class="thumb" src="<?php echo e(upload_url($a['path'])); ?>" alt=""><?php else: ?><span class="thumb" style="display:grid;place-items:center"><?php echo e($a['ext']); ?></span><?php endif; ?>
            <div style="min-width:0;flex:1">
              <div style="font-size:12.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo e($a['name']); ?></div>
              <div class="muted"><?php echo Uploader::humanSize($a['size']); ?> · <?php echo e($a['width'] . '×' . $a['height']); ?></div>
            </div>
            <a class="btn small danger" href="<?php echo e(admin_url('p=post-edit&id=' . $id . '&action=delatt&aid=' . $a['id'] . '&_token=' . urlencode(Security::csrfToken()))); ?>" data-confirm="<?php echo t('删除该附件文件？'); ?>">×</a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</form>
<script>
document.getElementById('postSlug').addEventListener('input',function(){document.getElementById('slugEcho').textContent=this.value||'your-post-slug';});
</script>
