<?php
/** 分类总览（/categories） */
theme_include('header');
$__tree = get_categories();
?>
<div class="page-hero">
  <h1><?php echo t('全部分类'); ?></h1>
  <p><?php echo t('按主题浏览，找到你关心的内容'); ?></p>
  <span class="count"><?php echo t('共 %d 个分类', array(count($__tree))); ?></span>
</div>
<div class="card pad" style="margin:0 auto;max-width:1100px">
  <div class="cat-grid">
    <?php foreach ($__tree as $__c): ?>
      <div class="cat-box">
        <a class="cat-name" href="<?php echo e(category_url($__c)); ?>"><?php echo e($__c['name']); ?></a>
        <?php if (!empty($__c['description'])): ?><p class="hint" style="margin:4px 0 8px"><?php echo e(mb_substr($__c['description'], 0, 80)); ?></p><?php endif; ?>
        <?php if (!empty($__c['children'])): ?>
          <div class="cat-sub">
            <?php foreach ($__c['children'] as $__s): ?>
              <a href="<?php echo e(category_url($__s)); ?>"><?php echo e($__s['name']); ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if (!$__tree): ?><p class="pmuted"><?php echo t('还没有分类，去后台建一个吧。'); ?></p><?php endif; ?>
  </div>
</div>
<style>
.cat-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px}
.cat-box{border:1px solid var(--line,#eef2f8);border-radius:12px;padding:14px;background:#fff}
.cat-name{font-weight:700;font-size:15px;text-decoration:none;color:var(--text,#111)}
.cat-name:hover{color:var(--brand,#2563eb)}
.cat-sub{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
.cat-sub a{font-size:12.5px;padding:3px 9px;border-radius:20px;background:#f1f5fb;color:#4b5563;text-decoration:none}
.cat-sub a:hover{background:rgba(37,99,235,.1);color:var(--brand,#2563eb)}
</style>
<?php theme_include('footer'); ?>
