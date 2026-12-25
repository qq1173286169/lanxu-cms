<?php
/** 隐私政策弹窗：全屏毛玻璃 + 大卡片，不跳页；内容后台可编辑 */
if (!opt_bool('privacy_enable', true)) {
    return;
}
$__pTitle = trim((string)opt('privacy_title', '隐私政策')) !== '' ? opt('privacy_title') : t('隐私政策');
$__pText = trim((string)opt('privacy_content', ''));
if ($__pText === '') {
    $__pText = privacy_policy_default_text();
}
$__pParas = preg_split('/\n\s*\n/', str_replace("\r\n", "\n", $__pText));
$__lead = array();
$__sections = array();
foreach ($__pParas as $__p) {
    $__p = trim((string)$__p);
    if ($__p === '') { continue; }
    if (preg_match('/^([一二三四五六七八九十]+、[^\n]{1,40})\n(.+)$/s', $__p, $__m)) {
        $__sections[] = array('title' => preg_replace('/^[一二三四五六七八九十]+、\s*/u', '', trim($__m[1])), 'text' => trim($__m[2]));
    } elseif ($__sections) {
        $__sections[count($__sections) - 1]['text'] .= "\n\n" . $__p;
    } else {
        $__lead[] = $__p;
    }
}
?>
<div class="privacy-layer" id="privacyLayer" data-days="<?php echo max(1, min(3650, (int)opt('cookie_expire_days', 180))); ?>" hidden>
  <div class="privacy-backdrop" data-privacy-close></div>
  <section class="privacy-dialog" role="dialog" aria-modal="true" aria-labelledby="privacyTitle">
    <div class="privacy-glow" aria-hidden="true"></div>
    <header class="privacy-head">
      <div class="privacy-badge"><span></span><?php echo t('合规与隐私'); ?></div>
      <button type="button" class="privacy-close" data-privacy-close aria-label="<?php echo t('关闭'); ?>">×</button>
      <h2 id="privacyTitle"><?php echo e($__pTitle); ?></h2>
      <p class="privacy-meta"><?php echo t('最后更新：%s · 适用于本站全部页面与账号体系', array(date('Y年n月'))); ?></p>
      <svg class="privacy-seal" viewBox="0 0 120 140" aria-hidden="true"><path d="M60 6 108 24v38c0 33-20 58-48 72C32 120 12 95 12 62V24L60 6Z" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M60 20 95 33v29c0 26-14 46-35 58-21-12-35-32-35-58V33l35-13Z" fill="none" stroke="currentColor" stroke-width="1" opacity=".55"/><path d="m43 67 12 12 24-26" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </header>
    <div class="privacy-content">
      <?php if ($__sections): ?>
      <aside class="privacy-toc">
        <span><?php echo t('本政策包含'); ?></span>
        <nav>
          <?php $__i = 0; foreach ($__sections as $__sec): $__i++; ?>
            <a href="#privacy-s<?php echo $__i; ?>"><i><?php echo sprintf('%02d', $__i); ?></i><?php echo e($__sec['title']); ?></a>
          <?php endforeach; ?>
        </nav>
        <p><?php echo t('我们只收集运行所必需的信息，并尽量缩短保存时间。'); ?></p>
      </aside>
      <?php endif; ?>
      <div class="privacy-body">
        <?php foreach ($__lead as $__p): ?>
          <p class="privacy-lead"><?php echo nl2br(e($__p)); ?></p>
        <?php endforeach; ?>
        <?php $__i = 0; foreach ($__sections as $__sec): $__i++; ?>
          <section class="privacy-section" id="privacy-s<?php echo $__i; ?>">
            <h3><i><?php echo sprintf('%02d', $__i); ?></i><span><?php echo e($__sec['title']); ?></span></h3>
            <p><?php echo nl2br(e($__sec['text'])); ?></p>
          </section>
        <?php endforeach; ?>
      </div>
    </div>
    <footer class="privacy-foot">
      <div>
        <strong><?php echo t('不想现在阅读？'); ?></strong>
        <span><?php echo t('你仍然可以继续浏览；登录、评论与私信会按本政策处理必要信息。'); ?></span>
      </div>
      <button type="button" class="btn primary" data-privacy-accept><?php echo t('我知道了'); ?></button>
    </footer>
  </section>
</div>
