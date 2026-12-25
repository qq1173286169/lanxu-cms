<?php
/** 导航菜单管理（类似 WP 菜单，随手开关、改名、排序） */
if (!Auth::isSuper()) {
    echo '<div class="card"><div class="toast error">' . t('只有站长可以修改导航菜单。') . '</div></div>';
    return;
}

$cats = DB::all('SELECT id, name, parent_id FROM ' . DB::table('categories') . ' ORDER BY sort ASC, id ASC');
$pages = DB::all('SELECT id, title FROM ' . DB::table('posts') . ' WHERE type=\'page\' AND status=\'publish\' ORDER BY id ASC');

/** 读取提交上来的行（保持顺序） */
function nav_rows_from_post()
{
    $rows = array();
    if (!isset($_POST['rows']) || !is_array($_POST['rows'])) {
        return $rows;
    }
    foreach ($_POST['rows'] as $r) {
        if (!is_array($r) || empty($r['type'])) {
            continue;
        }
        $rows[] = array(
            'type' => (string)$r['type'],
            'ref' => isset($r['ref']) ? (string)$r['ref'] : '',
            'label' => isset($r['label']) ? mb_substr(trim((string)$r['label']), 0, 30) : '',
            'visible' => (isset($r['visible']) && (string)$r['visible'] === '1') ? 1 : 0,
        );
    }
    return $rows;
}

if (is_post()) {
    if (!Security::csrfCheck()) {
        flash('error', t('页面已过期，请刷新后重试'));
        redirect(admin_url('p=nav'));
    }
    $act = (string)post_val('act');
    $rows = nav_rows_from_post();
    if ($act === 'save' || $act === 'add' || strpos($act, 'up:') === 0 || strpos($act, 'down:') === 0 || strpos($act, 'del:') === 0) {
        if ($act === 'add') {
            $type = post_val('new_type');
            $ref = $type === 'custom' ? trim((string)post_val('new_ref_custom')) : post_val('new_ref');
            $label = mb_substr(trim((string)post_val('new_label')), 0, 30);
            $allow = array('home', 'category', 'page', 'products', 'archives', 'tags', 'links', 'custom');
            if (!in_array($type, $allow, true)) {
                flash('error', t('请选择要添加的菜单类型'));
                redirect(admin_url('p=nav'));
            }
            if ($type === 'custom' && !preg_match('#^(https?://|/)#i', $ref)) {
                flash('error', t('自定义链接要以 http(s):// 或 / 开头'));
                redirect(admin_url('p=nav'));
            }
            $rows[] = array('type' => $type, 'ref' => (string)$ref, 'label' => $label, 'visible' => 1);
        } elseif (strpos($act, 'del:') === 0) {
            $i = (int)substr($act, 4);
            unset($rows[$i]);
            $rows = array_values($rows);
        } elseif (strpos($act, 'up:') === 0 || strpos($act, 'down:') === 0) {
            $i = (int)substr($act, strpos($act, ':') + 1);
            $j = $act[0] === 'u' ? $i - 1 : $i + 1;
            if (isset($rows[$i]) && isset($rows[$j])) {
                $tmp = $rows[$i];
                $rows[$i] = $rows[$j];
                $rows[$j] = $tmp;
            }
        }
        if (!$rows) {
            flash('error', t('菜单不能为空；如需恢复默认请点「恢复默认菜单」'));
            redirect(admin_url('p=nav'));
        }
        opt_set('nav_items', json_encode($rows, JSON_UNESCAPED_UNICODE));
        Cache::flush();
        audit('修改导航菜单', '共 ' . count($rows) . ' 项：' . implode('、', array_map(function ($r) { return $r['label'] !== '' ? $r['label'] : $r['type']; }, array_slice($rows, 0, 10))), 'nav');
        flash('success', t('导航菜单已保存，前台立即生效'));
        redirect(admin_url('p=nav'));
    }
    if ($act === 'reset') {
        opt_set('nav_items', '');
        Cache::flush();
        audit('恢复默认导航菜单', '', 'nav');
        flash('success', t('已恢复默认菜单'));
        redirect(admin_url('p=nav'));
    }
}

$items = nav_items();
$isCustom = trim((string)opt('nav_items', '')) !== '';
$typeNames = array(
    'home' => t('首页'),
    'category' => t('分类'),
    'page' => t('独立页面'),
    'products' => t('产品中心'),
    'archives' => t('归档'),
    'tags' => t('标签'),
    'links' => t('友链'),
    'custom' => t('自定义链接'),
);
?>
<div class="page-head">
  <div>
    <h1><?php echo t('导航菜单'); ?></h1>
    <p class="muted"><?php echo t('这里决定前台顶部显示哪些入口、叫什么名字、什么顺序；关掉的项前台不再出现，但页面本身还能访问。'); ?><br><?php echo t('分类如果下面还有子分类，前台会自动变成下拉的二级菜单，手机端在汉堡菜单里缩进显示，不用单独设置。'); ?></p>
  </div>
  <div style="display:flex;gap:8px">
    <a class="btn" href="<?php echo e(site_url('/')); ?>" target="_blank"><?php echo t('前台看效果'); ?></a>
    <form method="post" onsubmit="return confirm('恢复成系统默认菜单？自定义的顺序与名称会丢失')">
      <?php echo Security::csrfField(); ?>
      <input type="hidden" name="act" value="reset">
      <button class="btn" type="submit"><?php echo t('恢复默认菜单'); ?></button>
    </form>
  </div>
</div>

<?php if (!$isCustom): ?>
  <div class="notice" style="margin-bottom:14px"><?php echo t('当前用的是默认菜单（按分类自动生成）。修改并保存后，就改为下面的自定义菜单。'); ?></div>
<?php endif; ?>

<form method="post" class="card">
  <?php echo Security::csrfField(); ?>
  <input type="hidden" name="act" value="save">
  <div class="card-head"><h2><?php echo t('当前菜单'); ?></h2><span class="pill"><?php echo count($items); ?> <?php echo t('项'); ?></span></div>
  <div class="table-wrap">
    <table class="data">
      <thead><tr>
        <th style="width:64px"><?php echo t('顺序'); ?></th>
        <th style="width:150px"><?php echo t('类型'); ?></th>
        <th><?php echo t('显示名称'); ?></th>
        <th style="width:150px"><?php echo t('前台显示'); ?></th>
        <th style="width:90px"><?php echo t('删除'); ?></th>
      </tr></thead>
      <tbody>
      <?php foreach ($items as $i => $it): ?>
        <?php $r = nav_item_resolve($it); ?>
        <tr>
          <td>
            <div style="display:flex;gap:4px">
              <button class="btn small" type="submit" name="act" value="up:<?php echo $i; ?>" title="<?php echo t('上移'); ?>" <?php echo $i === 0 ? 'disabled' : ''; ?>>↑</button>
              <button class="btn small" type="submit" name="act" value="down:<?php echo $i; ?>" title="<?php echo t('下移'); ?>" <?php echo $i === count($items) - 1 ? 'disabled' : ''; ?>>↓</button>
            </div>
          </td>
          <td>
            <?php echo e(isset($typeNames[$it['type']]) ? $typeNames[$it['type']] : $it['type']); ?>
            <?php if ($it['type'] === 'category' || $it['type'] === 'page' || $it['type'] === 'custom'): ?>
              <div class="muted" style="font-size:11px"><?php echo e($it['type'] === 'custom' ? $it['ref'] : ($r[1] !== '' ? $r[1] : t('目标不存在，前台会跳过'))); ?></div>
            <?php endif; ?>
            <input type="hidden" name="rows[<?php echo $i; ?>][type]" value="<?php echo e($it['type']); ?>">
            <input type="hidden" name="rows[<?php echo $i; ?>][ref]" value="<?php echo e($it['ref']); ?>">
          </td>
          <td>
            <input type="text" name="rows[<?php echo $i; ?>][label]" value="<?php echo e($it['label']); ?>" placeholder="<?php echo e($r[0]); ?>" maxlength="30" style="width:100%">
            <div class="hint"><?php echo t('留空则自动用页面/分类名称'); ?></div>
          </td>
          <td>
            <select name="rows[<?php echo $i; ?>][visible]" style="width:100%">
              <option value="1" <?php echo $it['visible'] ? 'selected' : ''; ?>><?php echo t('显示'); ?></option>
              <option value="0" <?php echo !$it['visible'] ? 'selected' : ''; ?>><?php echo t('隐藏'); ?></option>
            </select>
          </td>
          <td><button class="btn small danger" type="submit" name="act" value="del:<?php echo $i; ?>" onclick="return confirm('从菜单里移除这一项？')">×</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div style="margin-top:14px;display:flex;gap:10px;align-items:center">
    <button class="btn primary" type="submit"><?php echo t('保存菜单'); ?></button>
    <span class="hint"><?php echo t('改名、隐藏、上移下移都在这一张表里完成，保存后前台立即更新。'); ?></span>
  </div>
</form>

<div class="card" style="margin-top:16px">
  <div class="card-head"><h2><?php echo t('添加菜单项'); ?></h2></div>
  <form method="post">
    <?php echo Security::csrfField(); ?>
    <input type="hidden" name="act" value="add">
    <?php foreach ($items as $i => $it): ?>
      <input type="hidden" name="rows[<?php echo $i; ?>][type]" value="<?php echo e($it['type']); ?>">
      <input type="hidden" name="rows[<?php echo $i; ?>][ref]" value="<?php echo e($it['ref']); ?>">
      <input type="hidden" name="rows[<?php echo $i; ?>][label]" value="<?php echo e($it['label']); ?>">
      <input type="hidden" name="rows[<?php echo $i; ?>][visible]" value="<?php echo $it['visible']; ?>">
    <?php endforeach; ?>
    <div class="form-row">
      <label class="f"><?php echo t('类型'); ?>
        <select name="new_type" id="newType" style="width:100%;margin-top:5px">
          <?php foreach ($typeNames as $k => $n): ?><option value="<?php echo e($k); ?>"><?php echo e($n); ?></option><?php endforeach; ?>
        </select>
      </label>
      <label class="f" id="refWrap"><?php echo t('目标'); ?>
        <select name="new_ref" id="newRef" style="width:100%;margin-top:5px">
          <option value=""><?php echo t('（不需要选择）'); ?></option>
          <?php foreach ($cats as $c): ?>
            <option value="<?php echo (int)$c['id']; ?>" data-for="category"><?php echo e($c['name']); ?><?php echo (int)$c['parent_id'] ? ' · ' . t('子分类') : ''; ?></option>
          <?php endforeach; ?>
          <?php foreach ($pages as $pg): ?>
            <option value="<?php echo (int)$pg['id']; ?>" data-for="page"><?php echo e($pg['title']); ?></option>
          <?php endforeach; ?>
        </select>
        <input type="text" name="new_ref_custom" id="newRefCustom" placeholder="https://example.com 或 /about" style="width:100%;margin-top:6px;display:none">
      </label>
      <label class="f"><?php echo t('显示名称（选填）'); ?>
        <input type="text" name="new_label" maxlength="30" placeholder="<?php echo t('留空自动取页面/分类名'); ?>" style="width:100%;margin-top:5px">
      </label>
    </div>
    <div style="display:flex;gap:10px;align-items:center;margin-top:6px">
      <button class="btn" type="submit"><?php echo t('添加到菜单末尾'); ?></button>
      <span class="hint"><?php echo t('自定义链接可以填站内路径（/about）或外部网址。'); ?></span>
    </div>
  </form>
</div>
<script>
(function () {
  var t = document.getElementById('newType');
  var sel = document.getElementById('newRef');
  var custom = document.getElementById('newRefCustom');
  if (!t) return;
  function sync() {
    var v = t.value;
    var isCustom = v === 'custom';
    custom.style.display = isCustom ? 'block' : 'none';
    if (isCustom) { sel.style.display = 'none'; return; }
    sel.style.display = 'block';
    var show = (v === 'category' || v === 'page') ? v : '';
    var first = '';
    for (var i = 0; i < sel.options.length; i++) {
      var o = sel.options[i];
      var forType = o.getAttribute('data-for');
      var ok = (!forType && show === '') || (forType === show);
      o.hidden = !ok;
      o.disabled = !ok;
      if (ok && !first) first = o.value;
    }
    sel.value = first;
  }
  t.addEventListener('change', sync);
  sync();
})();
</script>
