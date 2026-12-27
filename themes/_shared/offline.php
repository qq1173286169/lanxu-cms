<?php
/** 离线页（PWA 兜底，通用） */
theme_include('header');
?>
<div class="empty-state" style="padding:64px 24px">
  <div class="big"><?php echo icon('wifi-off', '', 40); ?></div>
  <h1 style="font-size:22px;margin:8px 0"><?php echo t('当前处于离线状态'); ?></h1>
  <p style="margin:0 0 6px"><?php echo t('网络似乎断开了。已访问过的页面仍可浏览，恢复网络后会自动刷新最新内容。'); ?></p>
  <p id="offlineTip" style="margin:0 0 18px;font-size:13px;color:#8b95a5"><?php echo t('正在等待网络恢复…'); ?></p>
  <button class="btn-primary" type="button" id="offlineReload"><?php echo t('重新加载'); ?></button>
  <button class="btn-primary" type="button" id="offlineClear" style="background:#64748b"><?php echo t('清空缓存并刷新'); ?></button>
  <p style="margin-top:18px"><a href="<?php echo e(site_url('/')); ?>" style="color:var(--brand)"><?php echo t('回到首页'); ?></a></p>
</div>
<script>
(function () {
  var tip = document.getElementById('offlineTip');
  var reloaded = false;
  function refresh() {
    if (reloaded) return;
    reloaded = true;
    if (tip) { tip.textContent = '网络已恢复，正在刷新…'; }
    setTimeout(function () { location.reload(); }, 500);
  }
  // 直接打开 /offline.html 时 navigator.onLine 往往为 true，不能立刻 reload，否则会无限刷新。
  // 只有真正从离线恢复（online 事件）时才自动刷新；在线打开时提示手动重新加载。
  if (navigator.onLine) {
    if (tip) { tip.textContent = '网络正常，点击「重新加载」获取最新内容。'; }
  }
  window.addEventListener('online', refresh);
  var btnReload = document.getElementById('offlineReload');
  if (btnReload) { btnReload.addEventListener('click', function () { location.reload(); }); }
  var btnClear = document.getElementById('offlineClear');
  if (btnClear) {
    btnClear.addEventListener('click', function () {
      if (!navigator.serviceWorker || !navigator.serviceWorker.controller) { location.reload(); return; }
      navigator.serviceWorker.addEventListener('message', function (e) {
        if (e.data === 'CACHE_CLEARED') { location.reload(); }
      });
      navigator.serviceWorker.controller.postMessage('CLEAR_CACHE');
      setTimeout(function () { location.reload(); }, 900);
    });
  }
})();
</script>
<?php theme_include('footer'); ?>
