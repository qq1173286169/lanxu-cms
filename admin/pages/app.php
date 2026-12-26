<?php
/** 安卓 App 一键封装（仅超级管理员） */
if (!Auth::isSuper()) {
    echo '<div class="card"><div class="toast error">' . t('仅超级管理员可以使用 App 封装。') . '</div></div>';
    return;
}

/* ---------------- 下载：先清掉后台布局缓冲，避免 APK 文件尾部被塞 HTML ---------------- */
if (get_val('download') !== '') {
    $__name = (string)get_val('download');
    $__path = AppBuilder::downloadPath($__name);
    $__token = isset($_GET['_token']) ? (string)$_GET['_token'] : '';
    if ($__path === '' || !hash_equals(Security::csrfToken(), $__token)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo '404 Not Found';
        exit;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $__ext = strtolower(pathinfo($__path, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($__ext === 'apk' ? 'application/vnd.android.package-archive' : 'application/zip'));
    header('Content-Disposition: attachment; filename="' . basename($__path) . '"');
    header('Content-Length: ' . filesize($__path));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    readfile($__path);
    exit;
}

/* ---------------- 删除历史构建 ---------------- */
if (get_val('delete') !== '') {
    $__token = isset($_GET['_token']) ? (string)$_GET['_token'] : '';
    if (hash_equals(Security::csrfToken(), $__token) && AppBuilder::deleteBuild(get_val('delete'))) {
        audit('删除 App 安装包', (string)get_val('delete'), 'app');
        flash('success', t('已删除该构建文件'));
    } else {
        flash('error', t('删除失败：文件不存在或安全令牌已过期'));
    }
    redirect(admin_url('p=app'));
}

$__buildResult = null;
if (isset($_SESSION['app_build_result'])) {
    $__buildResult = $_SESSION['app_build_result'];
    unset($_SESSION['app_build_result']);
}

/* ---------------- 保存 / 一键封装 ---------------- */
if (is_post() && post_val('act') !== '') {
    $__act = strtoupper(post_val('act'));
    if (!in_array($__act, array('SAVE', 'BUILD'), true)) {
        flash('error', t('不支持的操作'));
        redirect(admin_url('p=app'));
    }
    $__errors = AppBuilder::save($_POST);
    if ($__errors) {
        flash('error', implode('；', $__errors));
        redirect(admin_url('p=app'));
    }
    if ($__act === 'SAVE') {
        audit('保存 App 封装设置', '包名：' . opt('app_package') . '；版本：' . opt('app_version_name'), 'app');
        flash('success', t('App 设置已保存'));
        redirect(admin_url('p=app'));
    }

    $__res = AppBuilder::build();
    $_SESSION['app_build_result'] = $__res;
    if (!empty($__res['ok'])) {
        $__apk = !empty($__res['apk']['name']) ? $__res['apk']['name'] : '';
        $__zip = !empty($__res['project']['name']) ? $__res['project']['name'] : '';
        audit('一键封装 App', 'APK：' . ($__apk ?: '未生成') . '；工程：' . $__zip, 'app');
        flash('success', $__apk ? t('封装完成：已生成可安装 APK') : t('封装完成：已生成 Android Studio 工程 ZIP'));
    } else {
        audit('App 封装失败', isset($__res['msg']) ? $__res['msg'] : '未知错误', 'app');
        flash('error', t('封装失败：%s', array(isset($__res['msg']) ? $__res['msg'] : t('未知错误'))));
    }
    redirect(admin_url('p=app'));
}

$cfg = AppBuilder::config();
$status = AppBuilder::status();
$builds = AppBuilder::builds();
$iconUrl = $cfg['icon'] !== '' ? upload_url($cfg['icon']) : asset('/assets/img/icon-512.png');
$__cert = AppBuilder::certificate();
$certMd5 = !empty($__buildResult['cert']['md5']) ? $__buildResult['cert']['md5'] : (isset($__cert['md5']) ? $__cert['md5'] : t('构建后生成'));
$certSha1 = !empty($__buildResult['cert']['sha1']) ? $__buildResult['cert']['sha1'] : (isset($__cert['sha1']) ? $__cert['sha1'] : '');
$certSha256 = !empty($__buildResult['cert']['sha256']) ? $__buildResult['cert']['sha256'] : (isset($__cert['sha256']) ? $__cert['sha256'] : '');
?>

<style>
.app-hero{display:flex;gap:18px;align-items:center;padding:22px;border-radius:16px;background:linear-gradient(135deg,#172554,#1d4ed8 55%,#3b82f6);color:#fff;box-shadow:0 14px 34px rgba(29,78,216,.22);margin-bottom:18px;position:relative;overflow:hidden}
.app-hero:after{content:"";position:absolute;width:260px;height:260px;border-radius:50%;background:rgba(255,255,255,.10);right:-90px;top:-110px}
.app-hero img{width:78px;height:78px;border-radius:19px;background:#fff;object-fit:cover;box-shadow:0 8px 22px rgba(0,0,0,.22);position:relative;z-index:1}
.app-hero .meta{position:relative;z-index:1;min-width:0}
.app-hero h2{margin:0 0 5px;font-size:22px;letter-spacing:-.02em}
.app-hero .pkg{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12.5px;opacity:.82;word-break:break-all}
.app-hero .tags{display:flex;gap:7px;flex-wrap:wrap;margin-top:10px}
.app-hero .tags span{font-size:11.5px;padding:3px 9px;border-radius:999px;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.18)}
.app-status{display:flex;gap:10px;align-items:flex-start;padding:13px 15px;border-radius:10px;margin-bottom:16px;font-size:13px;line-height:1.7}
.app-status.ok{background:#ecfdf5;border:1px solid #bbf7d0;color:#065f46}
.app-status.warn{background:#fffbeb;border:1px solid #fde68a;color:#92400e}
.app-grid{display:grid;grid-template-columns:1.25fr .75fr;gap:18px;align-items:start}
.app-side .card{padding:17px}
.app-list{display:flex;flex-direction:column;gap:9px}
.app-file{display:flex;align-items:center;gap:10px;padding:10px 11px;border:1px solid #e8edf5;border-radius:10px;background:#fbfdff}
.app-file .ico{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;background:#eaf2ff;color:#2563eb;font-weight:700;font-size:12px;flex:0 0 auto}
.app-file .nm{min-width:0;flex:1}
.app-file .nm b{display:block;font-size:12.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.app-file .nm small{display:block;color:#94a3b8;font-size:11px;margin-top:2px}
.app-file .acts{display:flex;gap:5px;flex:0 0 auto}
.app-code{background:#0f172a;color:#dbeafe;border-radius:10px;padding:12px;font-size:11.5px;line-height:1.7;word-break:break-all;font-family:ui-monospace,SFMono-Regular,Menlo,monospace}
.app-tip{font-size:12px;color:#64748b;line-height:1.8}
.app-upload{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.app-upload img{width:62px;height:62px;border-radius:14px;border:1px solid #e5eaf2;background:#fff;object-fit:cover}
.app-upload input[type=text]{flex:1;min-width:180px}
.app-actions{display:flex;gap:10px;flex-wrap:wrap;padding-top:4px}
.app-result{border:1px solid #dbeafe;background:#f8fbff;border-radius:12px;padding:14px;margin-bottom:16px}
.app-result h3{margin:0 0 8px;font-size:14px}
.app-result ul{margin:7px 0 0;padding-left:18px;color:#475569;font-size:12.5px;line-height:1.8}
.app-result .warn-item{color:#b45309}
@media(max-width:900px){.app-grid{grid-template-columns:1fr}.app-hero{align-items:flex-start}.app-hero h2{font-size:19px}}
</style>

<div class="app-hero">
  <img src="<?php echo e($iconUrl); ?>" alt="">
  <div class="meta">
    <h2><?php echo e($cfg['name']); ?></h2>
    <div class="pkg"><?php echo e($cfg['package']); ?> · v<?php echo e($cfg['version_name']); ?> (<?php echo (int)$cfg['version_code']; ?>)</div>
    <div class="tags">
      <span>Android 6.0+</span>
      <span>原生 WebView</span>
      <span>无第三方 SDK</span>
      <span>消息通知</span>
      <span>3 条可换提示音</span>
      <span>隐私政策首启确认</span>
    </div>
  </div>
</div>

<?php if ($__buildResult): ?>
  <div class="app-result">
    <h3><?php echo !empty($__buildResult['ok']) ? t('本次封装结果') : t('封装未完成'); ?></h3>
    <?php if (!empty($__buildResult['ok'])): ?>
      <div class="app-tip">
        <?php if (!empty($__buildResult['apk']['name'])): ?>
          APK：<b><?php echo e($__buildResult['apk']['name']); ?></b>（<?php echo e(AppBuilder::humanSize($__buildResult['apk']['size'])); ?>）<br>
        <?php endif; ?>
        工程：<b><?php echo e($__buildResult['project']['name']); ?></b>（<?php echo e(AppBuilder::humanSize($__buildResult['project']['size'])); ?>）
        <?php if ($certMd5 !== t('构建后生成')): ?><br>签名 MD5：<span class="app-code" style="display:inline-block;padding:2px 6px"><?php echo e($certMd5); ?></span><?php endif; ?>
      </div>
      <?php if (!empty($__buildResult['warnings'])): ?>
        <ul>
          <?php foreach ($__buildResult['warnings'] as $w): ?><li class="warn-item"><?php echo e($w); ?></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php else: ?>
      <div class="toast error" style="margin:0"><?php echo e(isset($__buildResult['msg']) ? $__buildResult['msg'] : t('未知错误')); ?></div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if (!empty($status['apk_ready'])): ?>
  <div class="app-status ok">
    <span>✅</span>
    <div><b><?php echo t('服务器已就绪，可以直接生成 APK。'); ?></b><br>
      <span class="muted">aapt2：<?php echo e($status['aapt2']); ?><br>JDK：<?php echo e($status['jdk']); ?></span>
    </div>
  </div>
<?php else: ?>
  <?php
  $__p = isset($status['probe']) && is_array($status['probe']) ? $status['probe'] : array();
  $__got = function ($k) use ($__p) { return !empty($__p[$k]) ? (string)$__p[$k] : ''; };
  $__appWhy = '';
  if (empty($status['exec_enabled'])) {
      $__appWhy = t('PHP 已禁用 exec 函数，网页端无法调用 Android SDK 编译 APK；工程 ZIP 仍会正常生成。');
  } elseif ($__got('exec_test') === '') {
      $__appWhy = t('exec 函数存在，但实际执行命令失败（常见原因：open_basedir 限制、shell 被主机拦截、www 用户无执行权限）。');
  } elseif (trim((string)$__p['sdk_input']) !== '' && empty($__p['sdk_exists'])) {
      $__appWhy = t('填写的 Android SDK 路径不存在或 PHP 无权读取：%s', array($__p['sdk_input']));
  } elseif (trim((string)$__p['jdk_input']) !== '' && empty($__p['jdk_exists'])) {
      $__appWhy = t('填写的 JDK 路径不存在或 PHP 无权读取：%s', array($__p['jdk_input']));
  } elseif ($__got('aapt2') === '') {
      $__appWhy = t('没有找到 aapt2。请填写 SDK 根目录（里面应有 build-tools 和 platforms），或直接填包含 aapt2 的 build-tools 版本目录。');
  } elseif ($__got('android_jar') === '') {
      $__appWhy = t('没有找到 android.jar。请确认 SDK 的 platforms/android-*/android.jar 存在。');
  } elseif ($__got('d8') === '' || $__got('zipalign') === '' || $__got('apksigner') === '') {
      $__appWhy = t('aapt2 所在目录缺少 d8 / zipalign / apksigner，请换用完整的 build-tools 版本目录。');
  } elseif ($__got('jdk_home') === '') {
      $__appWhy = t('没有找到可用的 JDK。请填 JDK 根目录或它的 bin 目录，且其中要有 javac 与 keytool。');
  } elseif ($__got('aapt2') !== '' && ($__got('aapt2_test') === '' || (int)(isset($__p['aapt2_exit']) ? $__p['aapt2_exit'] : 0) !== 0)) {
      $__appWhy = t('aapt2 找到了但无法运行，常见原因是服务器 CPU 架构不匹配（如 ARM 服务器放了 x86_64 SDK）、缺少运行库或没有执行权限。');
  } elseif ($__got('javac') !== '' && ($__got('javac_test') === '' || (int)(isset($__p['javac_exit']) ? $__p['javac_exit'] : 0) !== 0)) {
      $__appWhy = t('javac 找到了但无法运行，请换用与服务器架构匹配的 JDK 17。');
  } else {
      $__appWhy = t('检测到路径，但仍未满足编译条件，请查看下方检测明细。');
  }
  ?>
  <div class="app-status warn">
    <span>⚠️</span>
    <div><b><?php echo t('当前服务器不能直接编译 APK，点击封装会生成完整 Android Studio 工程 ZIP。'); ?></b><br>
      <?php echo e($__appWhy); ?><br>
      <?php echo t('工程 ZIP 可以在本地 Android Studio 直接编译 APK，不影响使用。'); ?>
      <?php if (empty($status['zip_ext']) && !$status['zip_cmd']): ?><br><?php echo t('另外服务器没有 PHP zip 扩展和 zip 命令，工程 ZIP 将使用内置纯 PHP 打包，速度稍慢但可用。'); ?><?php endif; ?>
      <details class="app-probe"><summary><?php echo t('查看环境检测明细'); ?></summary>
        <div class="muted" style="line-height:1.9;margin-top:6px">
          exec 函数：<?php echo !empty($status['exec_enabled']) ? '存在' : '已禁用'; ?>；
          实际执行：<?php echo $__got('exec_test') === 'lanxu-ok' ? '成功' : '失败'; ?>；
          PHP 模式：<?php echo e(isset($__p['php_sapi']) ? $__p['php_sapi'] : ''); ?><br>
          open_basedir：<?php echo !empty($__p['open_basedir']) ? e($__p['open_basedir']) : '未限制'; ?><br>
          SDK 填写：<?php echo $__p['sdk_input'] !== '' ? e($__p['sdk_input']) . (empty($__p['sdk_exists']) ? '（不存在/不可读）' : '（存在）') : '未填写'; ?><br>
          JDK 填写：<?php echo $__p['jdk_input'] !== '' ? e($__p['jdk_input']) . (empty($__p['jdk_exists']) ? '（不存在/不可读）' : '（存在）') : '未填写'; ?><br>
          aapt2：<?php echo $__got('aapt2') !== '' ? e($__got('aapt2')) : '未找到'; ?><br>
          android.jar：<?php echo $__got('android_jar') !== '' ? e($__got('android_jar')) : '未找到'; ?><br>
          d8 / zipalign / apksigner：<?php echo ($__got('d8') !== '' && $__got('zipalign') !== '' && $__got('apksigner') !== '') ? '齐全' : '缺失'; ?><br>
          JDK：<?php echo $__got('jdk_home') !== '' ? e($__got('jdk_home')) : '未找到'; ?><br>
          aapt2 实际运行：<?php echo $__got('aapt2_test') !== '' ? e(mb_substr($__got('aapt2_test'), 0, 120)) : '失败'; ?><br>
          javac 实际运行：<?php echo $__got('javac_test') !== '' ? e(mb_substr($__got('javac_test'), 0, 120)) : '失败'; ?>
        </div>
      </details>
    </div>
  </div>
<?php endif; ?>

<form method="post" autocomplete="off">
  <?php echo Security::csrfField(); ?>
  <div class="app-grid">
    <div>
      <div class="card">
        <div class="card-head"><h2><?php echo t('① App 基本信息'); ?></h2><span class="hint"><?php echo t('显示在桌面图标下方与应用信息里'); ?></span></div>
        <div class="form-row">
          <div class="field">
            <label class="f"><?php echo t('App 名称'); ?></label>
            <input type="text" name="app_name" value="<?php echo e($cfg['name']); ?>" placeholder="<?php echo e(opt('site_name')); ?>" maxlength="40">
            <div class="hint"><?php echo t('留空则自动使用站点名称；建议 4～10 个字，避免应用商店重名。'); ?></div>
          </div>
          <div class="field">
            <label class="f"><?php echo t('包名（applicationId）'); ?></label>
            <input type="text" name="app_package" value="<?php echo e($cfg['package']); ?>" placeholder="com.example.blog" maxlength="80">
            <div class="hint"><?php echo t('一经上架不要随意改；格式如 com.lanxu.blog，至少两段。'); ?></div>
          </div>
        </div>
        <div class="form-row three">
          <div class="field">
            <label class="f"><?php echo t('版本名称'); ?></label>
            <input type="text" name="app_version_name" value="<?php echo e($cfg['version_name']); ?>" placeholder="1.0.0" maxlength="32">
          </div>
          <div class="field">
            <label class="f"><?php echo t('版本号（整数）'); ?></label>
            <input type="number" name="app_version_code" value="<?php echo (int)$cfg['version_code']; ?>" min="1" max="2100000000">
            <div class="hint"><?php echo t('每次发版必须比上一版大，应用商店靠它判断升级。'); ?></div>
          </div>
          <div class="field">
            <label class="f"><?php echo t('启动地址'); ?></label>
            <input type="url" name="app_start_url" value="<?php echo e($cfg['start_url']); ?>" placeholder="https://example.com/">
            <div class="hint"><?php echo t('必须是完整 URL；建议 HTTPS，正式包不要用 localhost。'); ?></div>
          </div>
        </div>

        <div class="field">
          <label class="f"><?php echo t('App 图标'); ?></label>
          <div class="app-upload">
            <img id="pv_app_icon" src="<?php echo e($iconUrl); ?>" alt="">
            <input type="text" name="app_icon" id="in_app_icon" value="<?php echo e(opt('app_icon')); ?>" placeholder="<?php echo t('上传 PNG / JPG 后自动写入附件路径'); ?>">
            <label class="btn small" style="cursor:pointer"><?php echo t('上传图标'); ?><input type="file" accept="image/*" data-upload-target="in_app_icon" data-preview="pv_app_icon" style="display:none"></label>
          </div>
          <div class="hint"><?php echo t('建议 512×512 以上正方形 PNG；会自动裁成 512×512。留空使用站点默认图标。'); ?></div>
        </div>

        <div class="form-row">
          <div class="field">
            <label class="f"><?php echo t('主题色'); ?></label>
            <div style="display:flex;gap:8px;align-items:center"><input type="color" name="app_theme_color" value="<?php echo e($cfg['theme_color']); ?>" style="width:52px;padding:3px;height:38px"><input type="text" value="<?php echo e($cfg['theme_color']); ?>" readonly style="flex:1;background:#f8fafc"></div>
            <div class="hint"><?php echo t('通知图标着色与链接强调色。'); ?></div>
          </div>
          <div class="field">
            <label class="f"><?php echo t('状态栏颜色'); ?></label>
            <div style="display:flex;gap:8px;align-items:center"><input type="color" name="app_status_bar_color" value="<?php echo e($cfg['status_color']); ?>" style="width:52px;padding:3px;height:38px"><input type="text" value="<?php echo e($cfg['status_color']); ?>" readonly style="flex:1;background:#f8fafc"></div>
            <div class="hint"><?php echo t('建议白色或与站点顶栏一致。'); ?></div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><h2><?php echo t('② 备案与隐私资料'); ?></h2><span class="hint"><?php echo t('会写入 APP备案资料.txt，不填也能生成'); ?></span></div>
        <div class="field">
          <label class="f"><?php echo t('隐私政策地址'); ?></label>
          <input type="url" name="app_privacy_url" value="<?php echo e($cfg['privacy_url']); ?>" placeholder="<?php echo e(site_url('/cookie-policy')); ?>">
          <div class="hint"><?php echo t('首次启动弹窗与「查看完整政策」都会打开这个地址；建议使用站点已发布的 Cookie / 隐私政策页。'); ?></div>
        </div>
        <div class="form-row three">
          <div class="field">
            <label class="f"><?php echo t('ICP 备案号'); ?></label>
            <input type="text" name="app_icp" value="<?php echo e(opt('app_icp')); ?>" placeholder="<?php echo e(opt('site_icp')); ?>">
          </div>
          <div class="field">
            <label class="f"><?php echo t('App 备案号'); ?></label>
            <input type="text" name="app_record_no" value="<?php echo e(opt('app_record_no')); ?>" placeholder="<?php echo t('例如 京ICP备xxxx号-2A'); ?>">
          </div>
          <div class="field">
            <label class="f"><?php echo t('开发者 / 主体名称'); ?></label>
            <input type="text" name="app_company" value="<?php echo e(opt('app_company')); ?>" placeholder="<?php echo t('个人姓名或公司全称'); ?>">
          </div>
        </div>
        <div class="app-tip"><?php echo t('App 备案系统通常要求：App 名称、包名、签名 MD5、隐私政策地址、ICP 备案号、主体信息。封装完成后在下方「签名 MD5」复制。'); ?></div>
      </div>

      <div class="card">
        <div class="card-head"><h2><?php echo t('③ 构建环境'); ?></h2><span class="hint"><?php echo t('可选；留空自动检测'); ?></span></div>
        <div class="form-row">
          <div class="field">
            <label class="f"><?php echo t('Android SDK 路径'); ?></label>
            <input type="text" name="app_sdk_path" value="<?php echo e(opt('app_sdk_path')); ?>" placeholder="/home/user/build/sdk">
            <div class="hint"><?php echo t('包含 aapt2 / d8 / zipalign / apksigner 的 SDK 根目录；服务器没有就留空，生成工程 ZIP。'); ?></div>
          </div>
          <div class="field">
            <label class="f"><?php echo t('JDK 路径'); ?></label>
            <input type="text" name="app_jdk_path" value="<?php echo e(opt('app_jdk_path')); ?>" placeholder="/usr/lib/jvm/java-17-openjdk-amd64">
            <div class="hint"><?php echo t('需要 JDK 17（或 11）的 javac 与 keytool。'); ?></div>
          </div>
        </div>
        <label class="check"><input type="checkbox" name="app_allow_http" value="1" <?php echo (opt_bool('app_allow_http') || $cfg['allow_http']) ? 'checked' : ''; ?>><span><strong><?php echo t('允许 HTTP 明文访问'); ?></strong><div class="hint"><?php echo t('仅用于还没有 HTTPS 的测试站；正式包请关闭。启动地址是 http:// 时会自动开启，否则 WebView 会白屏。'); ?></div></span></label>
      </div>
    </div>

    <div class="app-side">
      <div class="card">
        <div class="card-head"><h2><?php echo t('一键封装'); ?></h2></div>
        <div class="app-tip" style="margin-bottom:12px">
          <?php echo t('会生成：可安装 APK（服务器有 SDK 时）+ Android Studio 工程 ZIP + APP备案资料.txt + 隐私政策文本。'); ?>
        </div>
        <div class="app-actions">
          <button class="btn primary block" type="submit" name="act" value="BUILD"><?php echo !empty($status['apk_ready']) ? t('一键封装 APK') : t('生成工程 ZIP'); ?></button>
          <button class="btn block" type="submit" name="act" value="SAVE"><?php echo t('只保存设置'); ?></button>
        </div>
        <div class="app-tip" style="margin-top:10px"><?php echo t('首次构建会生成固定签名文件；以后升级保持同一签名，应用商店才能覆盖安装。'); ?></div>
      </div>

      <div class="card">
        <div class="card-head"><h2><?php echo t('签名信息'); ?></h2></div>
        <div class="app-tip"><?php echo t('备案 / 应用商店要填的签名指纹。以最终上架包为准。'); ?></div>
        <div class="app-code" style="margin-top:10px">MD5：<?php echo e($certMd5); ?><?php if ($certSha1 !== ''): ?><br>SHA-1：<?php echo e($certSha1); ?><?php endif; ?><?php if ($certSha256 !== ''): ?><br>SHA-256：<?php echo e($certSha256); ?><?php endif; ?></div>
      </div>

      <div class="card">
        <div class="card-head"><h2><?php echo t('最近构建'); ?></h2></div>
        <?php if (!$builds): ?>
          <div class="app-tip"><?php echo t('还没有构建记录。'); ?></div>
        <?php else: ?>
          <div class="app-list">
            <?php foreach ($builds as $b): ?>
              <?php $dl = admin_url('p=app&download=' . urlencode($b['name']) . '&_token=' . urlencode(Security::csrfToken())); ?>
              <div class="app-file">
                <div class="ico"><?php echo $b['type'] === 'apk' ? 'APK' : 'ZIP'; ?></div>
                <div class="nm"><b title="<?php echo e($b['name']); ?>"><?php echo e($b['name']); ?></b><small><?php echo e(date('m-d H:i', $b['time'])); ?> · <?php echo e(AppBuilder::humanSize($b['size'])); ?></small></div>
                <div class="acts">
                  <a class="btn small" href="<?php echo e($dl); ?>"><?php echo t('下载'); ?></a>
                  <a class="btn small danger" href="<?php echo e(admin_url('p=app&delete=' . urlencode($b['name']) . '&_token=' . urlencode(Security::csrfToken()))); ?>" data-confirm="<?php echo t('确定删除这个构建文件？'); ?>">×</a>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="card">
        <div class="card-head"><h2><?php echo t('App 里有什么'); ?></h2></div>
        <div class="app-tip">
          · 首次启动隐私政策，同意后才加载网页<br>
          · 站内私信通知：前台 60 秒、后台约 15 分钟检查一次<br>
          · 消息页 / 个人中心右下角小铃铛：声音开关 + 默认 / 清脆 / 叮咚 / 轻柔 / 静音<br>
          · 用户在个人中心「消息提醒」里关闭后，App 与网站都不再弹私信通知<br>
          · 手机上传图片、附件下载、外部链接跳系统浏览器<br>
          · 不接入第三方统计 / 广告 / 推送 SDK<br>
          · 系统返回键优先网页后退
        </div>
      </div>
    </div>
  </div>
</form>
