<?php
/**
 * 安卓 App 一键封装。
 *
 * 设计目标：
 * - 服务器有 Android SDK 时直接产出可安装 APK；没有 SDK 时仍然产出完整 Android Studio 工程 ZIP，不空手。
 * - 使用系统原生 WebView + JobScheduler，不引入第三方统计 / 推送 SDK，权限和隐私政策可按国内 App 备案要求说明。
 * - 包名、版本、启动地址、图标、主题色、隐私政策、ICP/备案号全部后台可改。
 * - 签名文件生成后固定保存在 storage/app-keystore，后续升级 APK 签名一致，方便应用商店与备案。
 */
class AppBuilder
{
    const BUILD_DIR = '/storage/app-builds';
    const KEY_DIR = '/storage/app-keystore';
    public static $lastError = '';
    public static $probe = array();

    public static function config()
    {
        $name = trim((string)opt('app_name'));
        if ($name === '') {
            $name = trim((string)opt('site_name'));
        }
        if ($name === '') {
            $name = APP_NAME;
        }

        $start = trim((string)opt('app_start_url'));
        if ($start === '' || !preg_match('#^https?://#i', $start)) {
            $start = site_url('/');
        }
        $start = rtrim($start, '/') . '/';

        $package = self::packageName(opt('app_package'));
        $versionName = trim((string)opt('app_version_name', '1.0.0'));
        if ($versionName === '' || !preg_match('/^[0-9A-Za-z._-]{1,32}$/', $versionName)) {
            $versionName = '1.0.0';
        }
        $versionCode = (int)opt('app_version_code', 1);
        if ($versionCode < 1) {
            $versionCode = 1;
        }
        if ($versionCode > 2100000000) {
            $versionCode = 2100000000;
        }

        $privacy = trim((string)opt('app_privacy_url'));
        if ($privacy === '' || !preg_match('#^https?://#i', $privacy)) {
            $privacy = site_url('/cookie-policy');
        }

        $icon = trim((string)opt('app_icon'));
        if ($icon !== '' && !is_file(ROOT . '/' . ltrim($icon, '/'))) {
            $icon = '';
        }

        $theme = self::color(opt('app_theme_color'), '#2563eb');
        $status = self::color(opt('app_status_bar_color'), '#ffffff');
        $allowHttp = strpos($start, 'http://') === 0;

        return array(
            'name' => $name,
            'package' => $package,
            'version_name' => $versionName,
            'version_code' => $versionCode,
            'start_url' => $start,
            'privacy_url' => $privacy,
            'messages_url' => site_url('/messages'),
            'notify_url' => site_url('/api/app/notify'),
            'icon' => $icon,
            'theme_color' => $theme,
            'status_color' => $status,
            'icp' => trim((string)opt('app_icp', opt('site_icp', ''))),
            'record_no' => trim((string)opt('app_record_no', opt('app_icp', opt('site_icp', '')))),
            'company' => trim((string)opt('app_company')),
            'allow_http' => $allowHttp,
            'sdk_path' => trim((string)opt('app_sdk_path')),
            'jdk_path' => trim((string)opt('app_jdk_path')),
        );
    }

    public static function save($in)
    {
        $errors = array();
        $package = self::packageName(isset($in['app_package']) ? $in['app_package'] : '');
        if (!preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $package)) {
            $errors[] = t('包名格式不正确，应类似 com.example.blog（至少两段，只能小写字母、数字、下划线）');
        }
        $start = trim(isset($in['app_start_url']) ? (string)$in['app_start_url'] : '');
        if ($start !== '' && !preg_match('#^https?://#i', $start)) {
            $errors[] = t('启动地址必须是 http:// 或 https:// 开头的完整地址');
        }
        $privacy = trim(isset($in['app_privacy_url']) ? (string)$in['app_privacy_url'] : '');
        if ($privacy !== '' && !preg_match('#^https?://#i', $privacy)) {
            $errors[] = t('隐私政策地址必须是 http:// 或 https:// 开头的完整地址');
        }
        $versionName = trim(isset($in['app_version_name']) ? (string)$in['app_version_name'] : '1.0.0');
        if ($versionName === '' || !preg_match('/^[0-9A-Za-z._-]{1,32}$/', $versionName)) {
            $errors[] = t('版本名称只能包含数字、字母、点、下划线、短横线，最多 32 个字符');
        }
        $versionCode = (int)(isset($in['app_version_code']) ? $in['app_version_code'] : 1);
        if ($versionCode < 1) {
            $errors[] = t('版本号必须是大于 0 的整数');
        }

        foreach (array('app_theme_color' => t('主题色'), 'app_status_bar_color' => t('状态栏颜色')) as $__k => $__label) {
            $__v = trim(isset($in[$__k]) ? (string)$in[$__k] : '');
            if ($__v !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $__v)) {
                $errors[] = t('%s必须是 #RRGGBB 格式', array($__label));
            }
        }

        $map = array(
            'app_name', 'app_version_name', 'app_version_code', 'app_start_url', 'app_icon',
            'app_theme_color', 'app_status_bar_color', 'app_privacy_url', 'app_icp', 'app_record_no',
            'app_company', 'app_sdk_path', 'app_jdk_path',
        );
        foreach ($map as $k) {
            if (array_key_exists($k, $in)) {
                opt_set($k, trim((string)$in[$k]));
            }
        }
        opt_set('app_package', $package);
        opt_set('app_allow_http', !empty($in['app_allow_http']) ? '1' : '0');
        // 如果启动地址是 HTTP，必须允许明文，否则 WebView 会白屏；后台会给出明确提示
        if ($start !== '' && strpos($start, 'http://') === 0) {
            opt_set('app_allow_http', '1');
        }
        return $errors;
    }

    public static function build()
    {
        self::$lastError = '';
        @set_time_limit(300);
        @ignore_user_abort(true);

        $cfg = self::config();
        $stamp = date('Ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
        $buildDir = ROOT . self::BUILD_DIR;
        $work = ROOT . '/storage/tmp/app-' . $stamp;
        self::ensureDir($buildDir);
        self::ensureDir($work);
        $projectDir = $work . '/project';
        $warnings = array();

        try {
            $tools = self::tools($cfg);
            // 先生成固定签名，工程 ZIP 里的备案资料就能直接带上签名 MD5
            if ($tools) {
                self::keystore($tools);
            }
            self::writeProject($projectDir, $cfg);
            $zipName = 'lanxu-app-project-' . preg_replace('/[^0-9A-Za-z._-]/', '-', $cfg['package']) . '-' . $stamp . '.zip';
            $zipPath = $buildDir . '/' . $zipName;
            if (!self::zipDir($projectDir, $zipPath)) {
                throw new Exception(t('工程 ZIP 生成失败，请检查 storage 目录写入权限'));
            }

            $apk = null;
            $cert = array();
            if ($tools) {
                $res = self::compileApk($projectDir, $cfg, $buildDir, $stamp, $tools);
                if (!empty($res['ok'])) {
                    $apk = $res;
                    $cert = isset($res['cert']) ? $res['cert'] : array();
                } else {
                    $warnings[] = isset($res['msg']) ? $res['msg'] : t('APK 编译失败，已保留可导入 Android Studio 的工程 ZIP');
                }
            } else {
                $warnings[] = t('当前服务器未检测到 Android SDK / JDK，已生成完整 Android Studio 工程 ZIP；在 Android Studio 中打开后可直接编译 APK。');
            }

            if ($cfg['allow_http']) {
                $warnings[] = t('启动地址是 HTTP：安卓 9 以上默认禁止明文流量，本 APK 已允许明文以避免白屏；正式上线请改用 HTTPS。');
            }
            if (!$apk && !$tools) {
                $warnings[] = t('生成的 APK 使用自动生成的固定签名；如需上架应用商店，请在 Android Studio 里用你自己的正式签名打包。');
            }

            self::cleanup($work);
            return array(
                'ok' => true,
                'apk' => $apk,
                'project' => array('name' => $zipName, 'path' => $zipPath, 'size' => @filesize($zipPath)),
                'cert' => $cert,
                'warnings' => $warnings,
                'tools' => $tools ? array('aapt2' => $tools['aapt2'], 'android_jar' => $tools['android_jar'], 'javac' => $tools['javac']) : array(),
            );
        } catch (Exception $e) {
            self::$lastError = $e->getMessage();
            self::cleanup($work);
            return array('ok' => false, 'msg' => $e->getMessage(), 'warnings' => $warnings);
        } catch (Error $e) {
            self::$lastError = $e->getMessage();
            self::cleanup($work);
            return array('ok' => false, 'msg' => $e->getMessage(), 'warnings' => $warnings);
        }
    }

    public static function certificate()
    {
        return self::certInfo();
    }

    public static function status()
    {
        $cfg = self::config();
        $tools = self::tools($cfg);
        $jdk = self::jdk($cfg);
        $aapt2Run = ''; $javacRun = '';
        if ($tools) {
            $o = array();
            @exec(escapeshellarg($tools['aapt2']) . ' version 2>&1', $o, $c);
            $aapt2Run = trim(implode("\n", $o));
            self::$probe['aapt2_test'] = $aapt2Run;
            self::$probe['aapt2_exit'] = $c;
            $o = array();
            @exec(escapeshellarg($tools['javac']) . ' -version 2>&1', $o, $c);
            $javacRun = trim(implode("\n", $o));
            self::$probe['javac_test'] = $javacRun;
            self::$probe['javac_exit'] = $c;
        }
        $apkReady = $tools !== null && $aapt2Run !== '' && $javacRun !== '';
        return array(
            'apk_ready' => $apkReady,
            'sdk' => $cfg['sdk_path'],
            'jdk' => $jdk ? $jdk['home'] : '',
            'aapt2' => $tools ? $tools['aapt2'] : '',
            'android_jar' => $tools ? $tools['android_jar'] : '',
            'javac' => $tools ? $tools['javac'] : '',
            // 用来在后台说清楚“为什么没出 APK”，而不是一律提示未检测到 SDK
            'exec_enabled' => function_exists('exec'),
            'zip_ext' => class_exists('ZipArchive'),
            'zip_cmd' => self::hasZipCommand(),
            'keystore' => is_file(ROOT . self::KEY_DIR . '/release.jks'),
            'probe' => self::$probe,
        );
    }

    public static function builds()
    {
        $dir = ROOT . self::BUILD_DIR;
        if (!is_dir($dir)) {
            return array();
        }
        $rows = array();
        foreach ((array)glob($dir . '/*') as $f) {
            if (!is_file($f)) {
                continue;
            }
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            if (!in_array($ext, array('apk', 'zip'), true)) {
                continue;
            }
            $rows[] = array(
                'name' => basename($f),
                'type' => $ext,
                'size' => filesize($f),
                'time' => filemtime($f),
            );
        }
        usort($rows, function ($a, $b) { return $b['time'] <=> $a['time']; });
        return array_slice($rows, 0, 12);
    }

    public static function downloadPath($name)
    {
        $name = basename((string)$name);
        if (!preg_match('/^lanxu-app-[0-9A-Za-z._-]+\.(apk|zip)$/', $name)) {
            return '';
        }
        $path = ROOT . self::BUILD_DIR . '/' . $name;
        return is_file($path) ? $path : '';
    }

    public static function deleteBuild($name)
    {
        $path = self::downloadPath($name);
        if ($path === '') {
            return false;
        }
        return @unlink($path);
    }

    public static function humanSize($bytes)
    {
        $bytes = (float)$bytes;
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return (int)$bytes . ' B';
    }

    private static function packageName($value)
    {
        $value = strtolower(trim((string)$value));
        $value = preg_replace('/[^a-z0-9_.]/', '', $value);
        if (!preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $value)) {
            return 'com.lanxu.blog';
        }
        return $value;
    }

    private static function color($value, $fallback)
    {
        $value = trim((string)$value);
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return strtolower($value);
        }
        if (preg_match('/^#[0-9a-fA-F]{3}$/', $value)) {
            return '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3];
        }
        return $fallback;
    }

    private static function javaString($value)
    {
        $json = json_encode((string)$value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false ? '""' : $json;
    }

    private static function xml($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function writeProject($root, $cfg)
    {
        $pkgPath = str_replace('.', '/', $cfg['package']);
        $dirs = array(
            $root . '/app/src/main/java/' . $pkgPath,
            $root . '/app/src/main/res/values',
            $root . '/app/src/main/res/xml',
            $root . '/app/src/main/res/drawable',
            $root . '/app/src/main/res/raw',
            $root . '/app/src/main/res/mipmap-xxxhdpi',
            $root . '/gradle/wrapper',
        );
        foreach ($dirs as $d) {
            self::ensureDir($d);
        }

        $files = self::projectFiles($cfg);
        foreach ($files as $rel => $content) {
            $path = $root . '/' . $rel;
            self::ensureDir(dirname($path));
            if (file_put_contents($path, $content) === false) {
                throw new Exception(t('写入工程文件失败：%s', array($rel)));
            }
        }

        $icon = self::iconBytes($cfg);
        if (file_put_contents($root . '/app/src/main/res/mipmap-xxxhdpi/ic_launcher.png', $icon) === false) {
            throw new Exception(t('写入 App 图标失败'));
        }

        // v2.0.0：内置 3 条自研提示音，用户可在 App 内选择；不引入第三方音频或推送 SDK
        foreach (self::notificationSounds() as $soundName => $soundBytes) {
            if (file_put_contents($root . '/app/src/main/res/raw/' . $soundName, $soundBytes) === false) {
                throw new Exception(t('写入 App 提示音失败'));
            }
        }

        $javaMain = self::mainActivityJava($cfg);
        $javaNotify = self::appNotifyJava($cfg);
        $javaJob = self::jobServiceJava($cfg);
        file_put_contents($root . '/app/src/main/java/' . $pkgPath . '/MainActivity.java', $javaMain);
        file_put_contents($root . '/app/src/main/java/' . $pkgPath . '/AppNotify.java', $javaNotify);
        file_put_contents($root . '/app/src/main/java/' . $pkgPath . '/NotifyJobService.java', $javaJob);
    }

    private static function projectFiles($cfg)
    {
        $pkg = $cfg['package'];
        $pkgPath = str_replace('.', '/', $pkg);
        $name = self::xml($cfg['name']);
        $theme = $cfg['theme_color'];
        $status = $cfg['status_color'];
        $cleartext = !empty($cfg['allow_http']) ? 'true' : 'false';
        $cert = self::certInfo();
        $icp = $cfg['icp'] !== '' ? $cfg['icp'] : '未填写';
        $record = $cfg['record_no'] !== '' ? $cfg['record_no'] : '未填写';
        $company = $cfg['company'] !== '' ? $cfg['company'] : '未填写';
        $privacy = $cfg['privacy_url'];
        $start = $cfg['start_url'];
        $version = $cfg['version_name'];
        $versionCode = $cfg['version_code'];

        $manifest = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<manifest xmlns:android="http://schemas.android.com/apk/res/android">

    <uses-permission android:name="android.permission.INTERNET" />
    <uses-permission android:name="android.permission.ACCESS_NETWORK_STATE" />
    <uses-permission android:name="android.permission.POST_NOTIFICATIONS" />
    <uses-permission android:name="android.permission.RECEIVE_BOOT_COMPLETED" />
    <uses-permission android:name="android.permission.VIBRATE" />

    <queries>
        <intent>
            <action android:name="android.intent.action.VIEW" />
            <data android:scheme="https" />
        </intent>
        <intent>
            <action android:name="android.intent.action.VIEW" />
            <data android:scheme="http" />
        </intent>
    </queries>

    <application
        android:allowBackup="false"
        android:icon="@mipmap/ic_launcher"
        android:label="@string/app_name"
        android:networkSecurityConfig="@xml/network_security_config"
        android:supportsRtl="true"
        android:theme="@style/AppTheme"
        android:usesCleartextTraffic="{$cleartext}">

        <activity
            android:name=".MainActivity"
            android:configChanges="orientation|screenSize|keyboardHidden"
            android:exported="true"
            android:launchMode="singleTask"
            android:screenOrientation="unspecified">
            <intent-filter>
                <action android:name="android.intent.action.MAIN" />
                <category android:name="android.intent.category.LAUNCHER" />
            </intent-filter>
        </activity>

        <service
            android:name=".NotifyJobService"
            android:exported="false"
            android:permission="android.permission.BIND_JOB_SERVICE" />
    </application>
</manifest>
XML;

        $strings = '<resources><string name="app_name">' . $name . '</string></resources>';
        $colors = '<resources><color name="theme_color">' . $theme . '</color><color name="status_color">' . $status . '</color></resources>';
        $themes = <<<XML
<resources>
    <style name="AppTheme" parent="android:style/Theme.Material.Light.NoActionBar">
        <item name="android:fontFamily">sans</item>
        <item name="android:colorAccent">@color/theme_color</item>
        <item name="android:statusBarColor">@color/status_color</item>
        <item name="android:navigationBarColor">@color/status_color</item>
        <item name="android:windowLightStatusBar">true</item>
        <item name="android:windowBackground">@android:color/white</item>
    </style>
</resources>
XML;
        $network = '<network-security-config><base-config cleartextTrafficPermitted="' . ($cfg['allow_http'] ? 'true' : 'false') . '" /></network-security-config>';
        $notifyIcon = <<<'XML'
<vector xmlns:android="http://schemas.android.com/apk/res/android"
    android:width="24dp"
    android:height="24dp"
    android:viewportWidth="24"
    android:viewportHeight="24">
    <path android:fillColor="#FFFFFFFF" android:pathData="M12,22c1.1,0 2,-0.9 2,-2h-4c0,1.1 0.9,2 2,2zM18,16v-5c0,-3.07 -1.63,-5.64 -4.5,-6.32V4c0,-0.83 -0.67,-1.5 -1.5,-1.5S10.5,3.17 10.5,4v0.68C7.64,5.36 6,7.92 6,11v5l-2,2v1h16v-1l-2,-2z"/>
</vector>
XML;

        $appGradle = <<<GRADLE
plugins {
    id 'com.android.application'
}

android {
    namespace '{$pkg}'
    compileSdk 34

    defaultConfig {
        applicationId "{$pkg}"
        minSdk 23
        targetSdk 34
        versionCode {$versionCode}
        versionName "{$version}"
    }

    buildTypes {
        release {
            minifyEnabled false
            proguardFiles getDefaultProguardFile('proguard-android-optimize.txt'), 'proguard-rules.pro'
        }
    }

    compileOptions {
        sourceCompatibility JavaVersion.VERSION_1_8
        targetCompatibility JavaVersion.VERSION_1_8
    }
}

// 本项目不依赖任何第三方统计 / 推送 / 广告 SDK，App 备案 SDK 清单更简单。
dependencies {
}
GRADLE;

        $rootGradle = <<<'GRADLE'
plugins {
    id 'com.android.application' version '8.2.2' apply false
}
GRADLE;
        $settings = <<<'GRADLE'
pluginManagement {
    repositories {
        google()
        mavenCentral()
        gradlePluginPortal()
    }
}
dependencyResolutionManagement {
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories {
        google()
        mavenCentral()
        maven { url 'https://maven.aliyun.com/repository/public' }
        maven { url 'https://maven.aliyun.com/repository/google' }
    }
}
rootProject.name = "LanxuApp"
include ':app'
GRADLE;
        $gradleProps = "org.gradle.jvmargs=-Xmx2048m -Dfile.encoding=UTF-8\nandroid.useAndroidX=true\nandroid.nonTransitiveRClass=true\n";
        $wrapper = "distributionBase=GRADLE_USER_HOME\ndistributionPath=wrapper/dists\ndistributionUrl=https\\://services.gradle.org/distributions/gradle-8.2-bin.zip\nnetworkTimeout=10000\nvalidateDistributionUrl=true\nzipStoreBase=GRADLE_USER_HOME\nzipStorePath=wrapper/dists\n";
        $proguard = "-keep class {$pkg}.MainActivity { *; }\n-keep class {$pkg}.AppNotify { *; }\n-keep class {$pkg}.NotifyJobService { *; }\n";

        $privacyText = trim(strip_tags((string)opt('privacy_content')));
        if ($privacyText === '') {
            $privacyText = '本应用仅在你同意隐私政策后加载站点内容。我们不会读取通讯录、短信、相册或精确位置；消息通知仅用于提醒你收到的站内私信。';
        }
        $privacyText = mb_substr($privacyText, 0, 1800, 'UTF-8');
        $recordText = "App 名称：{$cfg['name']}\n包名：{$pkg}\n版本：{$version}（versionCode {$versionCode}）\n启动地址：{$start}\n隐私政策：{$privacy}\nICP备案号：{$icp}\nApp备案号：{$record}\n开发者/主体：{$company}\n签名 MD5：{$cert['md5']}\n签名 SHA-1：{$cert['sha1']}\n签名 SHA-256：{$cert['sha256']}\n\n权限清单：\n- INTERNET：加载站点内容\n- ACCESS_NETWORK_STATE：判断网络状态\n- POST_NOTIFICATIONS：站内私信通知（Android 13+ 由用户授权）\n- RECEIVE_BOOT_COMPLETED：系统重启后恢复消息检查任务\n- VIBRATE：通知震动\n\nSDK 清单：\n- Android System WebView（系统组件）\n- Android JobScheduler / Notification（系统组件）\n- 未集成第三方统计、广告、推送 SDK\n\n说明：\n1. 本工程不采集通讯录、短信、相册、精确位置、设备识别码。\n2. 用户首次启动必须同意隐私政策后才加载网页。\n3. 后台消息检查使用系统 JobScheduler，约每 15 分钟一次；前台每 60 秒一次。\n4. 上架应用商店前，请用你自己的正式签名重新打包，并在应用市场后台填写本文件中的包名与签名。";

        $readme = <<<MD
# {$cfg['name']} Android App

这是由 Lanxu CMS 后台「App 封装」生成的 Android Studio 工程。

- 包名：`{$pkg}`
- 版本：`{$version}`（versionCode `{$versionCode}`）
- 启动地址：`{$start}`
- 隐私政策：`{$privacy}`
- 最低系统：Android 6.0（API 23）
- 目标系统：Android 14（API 34）

## 直接安装 APK
后台点击「一键封装」后，如果服务器装有 Android SDK，会直接生成 APK；下载后安装即可。

## 用 Android Studio 打开
1. 安装 Android Studio（Ladybug 或更新）和 JDK 17。
2. 打开本目录，等待 Gradle 同步。
3. `Build > Build Bundle(s) / APK(s) > Build APK(s)`。
4. 正式上架请使用 `Build > Generate Signed Bundle / APK`，选择你自己的 keystore。

## 已内置
- 原生 WebView，支持文件上传、附件下载、外部链接跳转系统浏览器。
- 首次启动隐私政策确认，不同意不加载网页。
- 站内私信提醒：前台 60 秒检查一次；后台 JobScheduler 约 15 分钟检查一次，使用系统通知。
- 不使用第三方推送 / 统计 / 广告 SDK。

## App 备案
把 `APP备案资料.txt` 里的包名、签名 MD5、隐私政策地址、ICP备案号填到工信部 App 备案系统。签名以最终上架包的签名为准。
MD;

        $buildSh = <<<'SH'
#!/usr/bin/env bash
set -e
cd "$(dirname "$0")"
if ! command -v gradle >/dev/null 2>&1; then
  echo "未找到 gradle。请用 Android Studio 打开本工程，或安装 Gradle 8.2。"
  exit 1
fi
gradle assembleRelease
echo "APK 输出：app/build/outputs/apk/release/"
SH;
        $buildBat = "@echo off\r\ncd /d %~dp0\r\ngradle assembleRelease\r\necho APK 输出：app\\build\\outputs\\apk\\release\\\r\npause\r\n";
        $gitignore = "*.iml\n.gradle/\n/local.properties\n/.idea/\n.DS_Store\n/build/\n/captures/\n.externalNativeBuild/\n.cxx/\napp/build/\n";

        return array(
            'settings.gradle' => $settings,
            'build.gradle' => $rootGradle,
            'gradle.properties' => $gradleProps,
            'gradle/wrapper/gradle-wrapper.properties' => $wrapper,
            'app/build.gradle' => $appGradle,
            'app/proguard-rules.pro' => $proguard,
            'app/.gitignore' => $gitignore,
            'app/src/main/AndroidManifest.xml' => $manifest,
            'app/src/main/res/values/strings.xml' => $strings,
            'app/src/main/res/values/colors.xml' => $colors,
            'app/src/main/res/values/themes.xml' => $themes,
            'app/src/main/res/xml/network_security_config.xml' => $network,
            'app/src/main/res/drawable/ic_stat_notify.xml' => $notifyIcon,
            'README.md' => $readme,
            'APP备案资料.txt' => $recordText,
            'privacy-policy.txt' => "隐私政策\n\n完整版本：{$privacy}\n\n{$privacyText}\n",
            'build-apk.sh' => $buildSh,
            'build-apk.bat' => $buildBat,
        );
    }

    private static function mainActivityJava($cfg)
    {
        $tpl = <<<'JAVA'
package {{PACKAGE}};

import android.app.Activity;
import android.app.AlertDialog;
import android.app.DownloadManager;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.content.ActivityNotFoundException;
import android.content.Context;
import android.content.DialogInterface;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.os.Handler;
import android.os.Looper;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.DownloadListener;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.CheckBox;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.RadioButton;
import android.widget.RadioGroup;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

public class MainActivity extends Activity {
    public static final String START_URL = {{START_URL}};
    public static final String SITE_NAME = {{SITE_NAME}};
    public static final String PRIVACY_URL = {{PRIVACY_URL}};
    public static final String MESSAGES_URL = {{MESSAGES_URL}};
    public static final String NOTIFY_URL = {{NOTIFY_URL}};
    public static final String THEME_COLOR = {{THEME_COLOR}};
    public static final String STATUS_COLOR = {{STATUS_COLOR}};

    private static final int FILE_CHOOSER = 1001;
    private static final int NOTIFICATION_PERMISSION = 1002;
    private WebView webView;
    private ValueCallback<Uri[]> uploadCallback;
    private final Handler handler = new Handler(Looper.getMainLooper());
    private final Runnable poller = new Runnable() {
        @Override public void run() {
            final Context context = MainActivity.this;
            new Thread(new Runnable() {
                @Override public void run() {
                    AppNotify.checkAndNotify(context);
                }
            }).start();
            handler.postDelayed(this, 60000);
        }
    };

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        applyStatusBar();
        createNotificationChannel();
        requestNotificationPermission();
        if (!privacyAgreed()) {
            showPrivacyDialog();
        } else {
            initWebView();
        }
    }

    private void initWebView() {
        FrameLayout root = new FrameLayout(this);
        webView = new WebView(this);
        root.addView(webView, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        setContentView(root);

        WebSettings s = webView.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setDatabaseEnabled(true);
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        s.setBuiltInZoomControls(false);
        s.setDisplayZoomControls(false);
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(true);
        s.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        s.setMediaPlaybackRequiresUserGesture(false);
        s.setUserAgentString(s.getUserAgentString() + " LanxuApp/{{VERSION_NAME}}");
        CookieManager.getInstance().setAcceptCookie(true);
        if (Build.VERSION.SDK_INT >= 21) {
            CookieManager.getInstance().setAcceptThirdPartyCookies(webView, true);
        }
        // 仅暴露“打开消息提醒设置”一个方法；不暴露文件、账号或任意 URL 能力
        webView.addJavascriptInterface(new NativeBridge(), "LanxuApp");

        webView.setWebViewClient(new WebViewClient() {
            @Override
            public void onPageFinished(WebView view, String url) {
                super.onPageFinished(view, url);
                if (url == null) {
                    return;
                }
                // 只在消息/个人中心页注入一个轻量小铃铛，避免每页都出现悬浮按钮
                if (url.contains("/messages") || url.contains("/profile")) {
                    String js = "(function(){if(document.getElementById('lanxuNotifyBell'))return;"
                            + "var b=document.createElement('button');b.id='lanxuNotifyBell';b.type='button';"
                            + "b.innerHTML='🔔';b.title='消息提醒设置';"
                            + "b.style.cssText='position:fixed;right:18px;bottom:22px;z-index:99999;width:46px;height:46px;border:0;border-radius:50%;background:#2563eb;color:#fff;font-size:20px;line-height:46px;text-align:center;box-shadow:0 8px 24px rgba(37,99,235,.35);cursor:pointer';"
                            + "b.onclick=function(){try{LanxuApp.openNotificationSettings()}catch(e){}};"
                            + "document.body.appendChild(b);})();";
                    view.evaluateJavascript(js, null);
                }
            }
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                return handleUrl(request.getUrl().toString());
            }
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, String url) {
                return handleUrl(url);
            }
        });

        webView.setWebChromeClient(new WebChromeClient() {
            @Override
            public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
                if (uploadCallback != null) {
                    uploadCallback.onReceiveValue(null);
                }
                uploadCallback = callback;
                try {
                    startActivityForResult(params.createIntent(), FILE_CHOOSER);
                } catch (ActivityNotFoundException e) {
                    uploadCallback = null;
                    Toast.makeText(MainActivity.this, "没有找到文件选择器", Toast.LENGTH_SHORT).show();
                    return false;
                }
                return true;
            }
        });

        webView.setDownloadListener(new DownloadListener() {
            @Override
            public void onDownloadStart(String url, String userAgent, String contentDisposition, String mimetype, long contentLength) {
                try {
                    DownloadManager.Request req = new DownloadManager.Request(Uri.parse(url));
                    String cookie = CookieManager.getInstance().getCookie(url);
                    if (cookie != null && !cookie.isEmpty()) {
                        req.addRequestHeader("Cookie", cookie);
                    }
                    String fileName = URLUtil.guessFileName(url, contentDisposition, mimetype);
                    req.setMimeType(mimetype);
                    req.setTitle(fileName);
                    req.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
                    req.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, fileName);
                    DownloadManager dm = (DownloadManager) getSystemService(DOWNLOAD_SERVICE);
                    dm.enqueue(req);
                    Toast.makeText(MainActivity.this, "已开始下载", Toast.LENGTH_SHORT).show();
                } catch (Exception e) {
                    try {
                        startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)));
                    } catch (Exception ignored) {
                    }
                }
            }
        });

        String open = getIntent().getStringExtra("open_url");
        if (open != null && open.startsWith("http")) {
            webView.loadUrl(open);
        } else {
            webView.loadUrl(START_URL);
        }
        AppNotify.schedule(this);
        handler.postDelayed(poller, 3000);
    }

    private boolean handleUrl(String url) {
        if (url == null) {
            return true;
        }
        if (url.startsWith("http://") || url.startsWith("https://")) {
            Uri target = Uri.parse(url);
            Uri start = Uri.parse(START_URL);
            if (target.getHost() != null && start.getHost() != null
                    && target.getHost().equalsIgnoreCase(start.getHost())) {
                return false;
            }
            try {
                startActivity(new Intent(Intent.ACTION_VIEW, target));
            } catch (Exception ignored) {
            }
            return true;
        }
        if (url.startsWith("mailto:") || url.startsWith("tel:")) {
            try {
                startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)));
            } catch (Exception ignored) {
            }
            return true;
        }
        return true;
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        if (requestCode == FILE_CHOOSER) {
            if (uploadCallback != null) {
                Uri[] results = WebChromeClient.FileChooserParams.parseResult(resultCode, data);
                uploadCallback.onReceiveValue(results);
                uploadCallback = null;
            }
            return;
        }
        super.onActivityResult(requestCode, resultCode, data);
    }

    private boolean privacyAgreed() {
        SharedPreferences sp = getSharedPreferences("lanxu_app", MODE_PRIVATE);
        return sp.getBoolean("privacy_agreed", false);
    }

    private void showPrivacyDialog() {
        AlertDialog.Builder b = new AlertDialog.Builder(this);
        b.setTitle("隐私政策");
        b.setMessage(SITE_NAME + " 需要在你同意隐私政策后为你提供服务。\n\n"
                + "我们仅使用必要权限：网络访问、网络状态、消息通知、开机恢复消息检查。"
                + "不会读取通讯录、短信、相册或精确位置。\n\n"
                + "完整隐私政策：" + PRIVACY_URL);
        b.setCancelable(false);
        b.setPositiveButton("同意并继续", new DialogInterface.OnClickListener() {
            @Override public void onClick(DialogInterface dialog, int which) {
                getSharedPreferences("lanxu_app", MODE_PRIVATE).edit().putBoolean("privacy_agreed", true).apply();
                initWebView();
            }
        });
        b.setNegativeButton("不同意", new DialogInterface.OnClickListener() {
            @Override public void onClick(DialogInterface dialog, int which) {
                finish();
            }
        });
        b.setNeutralButton("查看完整政策", new DialogInterface.OnClickListener() {
            @Override public void onClick(DialogInterface dialog, int which) {
                try {
                    startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(PRIVACY_URL)));
                } catch (Exception ignored) {
                }
            }
        });
        b.show();
    }

    private void createNotificationChannel() {
        AppNotify.ensureChannel(this, AppNotify.channelKey(this));
    }

    /** 网页只可通过 LanxuApp.openNotificationSettings() 打开原生设置，不暴露其他能力 */
    public class NativeBridge {
        @android.webkit.JavascriptInterface
        public void openNotificationSettings() {
            runOnUiThread(new Runnable() {
                @Override public void run() {
                    showNotificationSettings();
                }
            });
        }
    }

    private void showNotificationSettings() {
        final SharedPreferences sp = getSharedPreferences("lanxu_app", MODE_PRIVATE);
        final boolean[] soundOn = {sp.getBoolean("notify_sound", true)};
        final String[] soundKey = {sp.getString("notify_sound_key", "default")};
        final String[] keys = AppNotify.SOUND_KEYS;
        final String[] labels = AppNotify.SOUND_LABELS;

        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        int pad = (int)(getResources().getDisplayMetrics().density * 18);
        box.setPadding(pad, pad, pad, pad);

        TextView tip = new TextView(this);
        tip.setText("声音只用于站内私信提醒；关闭后仍会收到通知，但不会响铃。\n选择声音时会自动试听。");
        tip.setTextSize(13);
        tip.setTextColor(Color.parseColor("#64748b"));
        box.addView(tip);

        final CheckBox sound = new CheckBox(this);
        sound.setText("声音提醒");
        sound.setChecked(soundOn[0]);
        LinearLayout.LayoutParams cbLp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        cbLp.topMargin = (int)(getResources().getDisplayMetrics().density * 12);
        box.addView(sound, cbLp);

        TextView label = new TextView(this);
        label.setText("提示音");
        label.setTextSize(13);
        label.setTextColor(Color.parseColor("#334155"));
        LinearLayout.LayoutParams labelLp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        labelLp.topMargin = (int)(getResources().getDisplayMetrics().density * 12);
        box.addView(label, labelLp);

        final RadioGroup group = new RadioGroup(this);
        group.setOrientation(RadioGroup.VERTICAL);
        int checked = 0;
        for (int i = 0; i < keys.length; i++) {
            RadioButton rb = new RadioButton(this);
            rb.setText(labels[i]);
            rb.setId(1000 + i);
            group.addView(rb);
            if (keys[i].equals(soundKey[0])) {
                checked = i;
            }
        }
        group.check(1000 + checked);
        group.setOnCheckedChangeListener(new RadioGroup.OnCheckedChangeListener() {
            @Override public void onCheckedChanged(RadioGroup g, int id) {
                int idx = id - 1000;
                if (idx >= 0 && idx < keys.length) {
                    soundKey[0] = keys[idx];
                    if (sound.isChecked()) {
                        AppNotify.preview(MainActivity.this, keys[idx]);
                    }
                }
            }
        });
        box.addView(group);

        ScrollView scroll = new ScrollView(this);
        scroll.addView(box);

        AlertDialog.Builder b = new AlertDialog.Builder(this);
        b.setTitle("消息提醒设置");
        b.setView(scroll);
        b.setPositiveButton("保存", new DialogInterface.OnClickListener() {
            @Override public void onClick(DialogInterface dialog, int which) {
                soundOn[0] = sound.isChecked();
                sp.edit().putBoolean("notify_sound", soundOn[0])
                        .putString("notify_sound_key", soundKey[0]).apply();
                AppNotify.ensureChannel(MainActivity.this, AppNotify.channelKey(MainActivity.this));
                Toast.makeText(MainActivity.this, "提醒设置已保存", Toast.LENGTH_SHORT).show();
            }
        });
        b.setNegativeButton("取消", null);
        b.show();
    }

    private void requestNotificationPermission() {
        if (Build.VERSION.SDK_INT >= 33
                && checkSelfPermission("android.permission.POST_NOTIFICATIONS") != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[]{"android.permission.POST_NOTIFICATIONS"}, NOTIFICATION_PERMISSION);
        }
    }

    private void applyStatusBar() {
        if (Build.VERSION.SDK_INT >= 21) {
            int color = Color.parseColor(STATUS_COLOR);
            getWindow().setStatusBarColor(color);
            getWindow().setNavigationBarColor(color);
        }
        if (Build.VERSION.SDK_INT >= 23) {
            int flags = getWindow().getDecorView().getSystemUiVisibility();
            try {
                int c = Color.parseColor(STATUS_COLOR);
                int luminance = (Color.red(c) * 299 + Color.green(c) * 587 + Color.blue(c) * 114) / 1000;
                if (luminance > 160) {
                    flags |= android.view.View.SYSTEM_UI_FLAG_LIGHT_STATUS_BAR;
                } else {
                    flags &= ~android.view.View.SYSTEM_UI_FLAG_LIGHT_STATUS_BAR;
                }
                getWindow().getDecorView().setSystemUiVisibility(flags);
            } catch (Exception ignored) {
            }
        }
    }

    @Override
    public void onBackPressed() {
        if (webView != null && webView.canGoBack()) {
            webView.goBack();
        } else {
            super.onBackPressed();
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (webView != null) {
            handler.removeCallbacks(poller);
            handler.postDelayed(poller, 3000);
        }
    }

    @Override
    protected void onPause() {
        handler.removeCallbacks(poller);
        super.onPause();
    }

    @Override
    protected void onDestroy() {
        handler.removeCallbacks(poller);
        if (webView != null) {
            webView.destroy();
        }
        super.onDestroy();
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        if (intent != null && intent.getStringExtra("open_url") != null && webView != null) {
            webView.loadUrl(intent.getStringExtra("open_url"));
        }
    }
}
JAVA;
        return strtr($tpl, array(
            '{{PACKAGE}}' => $cfg['package'],
            '{{START_URL}}' => self::javaString($cfg['start_url']),
            '{{SITE_NAME}}' => self::javaString($cfg['name']),
            '{{PRIVACY_URL}}' => self::javaString($cfg['privacy_url']),
            '{{MESSAGES_URL}}' => self::javaString($cfg['messages_url']),
            '{{NOTIFY_URL}}' => self::javaString($cfg['notify_url']),
            '{{THEME_COLOR}}' => self::javaString($cfg['theme_color']),
            '{{STATUS_COLOR}}' => self::javaString($cfg['status_color']),
            '{{VERSION_NAME}}' => str_replace(array('\\', '"'), array('\\\\', '\\"'), $cfg['version_name']),
        ));
    }

    private static function appNotifyJava($cfg)
    {
        $tpl = <<<'JAVA'
package {{PACKAGE}};

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.media.AudioAttributes;
import android.media.AudioManager;
import android.media.Ringtone;
import android.media.RingtoneManager;
import android.net.Uri;
import android.os.Build;
import android.webkit.CookieManager;

import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;

public final class AppNotify {
    public static final String[] SOUND_KEYS = {"default", "chime", "ding", "soft", "silent"};
    public static final String[] SOUND_LABELS = {"默认提示音", "清脆", "叮咚", "轻柔", "静音"};
    private static final int NOTIFY_ID = 7301;

    private AppNotify() {
    }

    public static String channelKey(Context ctx) {
        SharedPreferences sp = ctx.getSharedPreferences("lanxu_app", Context.MODE_PRIVATE);
        if (!sp.getBoolean("notify_sound", true)) {
            return "silent";
        }
        String key = sp.getString("notify_sound_key", "default");
        for (String k : SOUND_KEYS) {
            if (k.equals(key)) {
                return key;
            }
        }
        return "default";
    }

    private static String channelId(String key) {
        return "lanxu_messages_" + key;
    }

    private static String soundLabel(String key) {
        for (int i = 0; i < SOUND_KEYS.length; i++) {
            if (SOUND_KEYS[i].equals(key)) {
                return SOUND_LABELS[i];
            }
        }
        return SOUND_LABELS[0];
    }

    public static Uri soundUri(Context ctx, String key) {
        if ("silent".equals(key)) {
            return null;
        }
        if ("chime".equals(key)) {
            return Uri.parse("android.resource://" + ctx.getPackageName() + "/" + R.raw.lanxu_chime);
        }
        if ("ding".equals(key)) {
            return Uri.parse("android.resource://" + ctx.getPackageName() + "/" + R.raw.lanxu_ding);
        }
        if ("soft".equals(key)) {
            return Uri.parse("android.resource://" + ctx.getPackageName() + "/" + R.raw.lanxu_soft);
        }
        Uri def = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_NOTIFICATION);
        return def != null ? def : android.provider.Settings.System.DEFAULT_NOTIFICATION_URI;
    }

    public static void ensureChannel(Context ctx, String key) {
        if (Build.VERSION.SDK_INT < 26) {
            return;
        }
        try {
            NotificationManager nm = (NotificationManager) ctx.getSystemService(Context.NOTIFICATION_SERVICE);
            String id = channelId(key);
            if (nm.getNotificationChannel(id) != null) {
                return;
            }
            NotificationChannel ch = new NotificationChannel(
                    id, "站内消息 · " + soundLabel(key), NotificationManager.IMPORTANCE_HIGH);
            ch.setDescription("好友私信与站内留言提醒");
            if ("silent".equals(key)) {
                ch.setSound(null, null);
                ch.enableVibration(false);
            } else {
                ch.setSound(soundUri(ctx, key), new AudioAttributes.Builder()
                        .setUsage(AudioAttributes.USAGE_NOTIFICATION)
                        .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                        .build());
                ch.enableVibration(true);
            }
            nm.createNotificationChannel(ch);
        } catch (Exception ignored) {
        }
    }

    public static void preview(Context ctx, String key) {
        if ("silent".equals(key)) {
            return;
        }
        try {
            Ringtone r = RingtoneManager.getRingtone(ctx, soundUri(ctx, key));
            if (r != null) {
                r.setStreamType(AudioManager.STREAM_NOTIFICATION);
                r.play();
            }
        } catch (Exception ignored) {
        }
    }

    public static void schedule(Context ctx) {
        if (Build.VERSION.SDK_INT < 21) {
            return;
        }
        try {
            android.app.job.JobScheduler js = (android.app.job.JobScheduler) ctx.getSystemService(Context.JOB_SCHEDULER_SERVICE);
            android.app.job.JobInfo.Builder b = new android.app.job.JobInfo.Builder(
                    7301, new android.content.ComponentName(ctx, NotifyJobService.class));
            b.setPeriodic(15 * 60 * 1000L);
            b.setRequiredNetworkType(android.app.job.JobInfo.NETWORK_TYPE_ANY);
            b.setPersisted(true);
            js.schedule(b.build());
        } catch (Exception ignored) {
        }
    }

    public static void checkAndNotify(Context ctx) {
        HttpURLConnection conn = null;
        try {
            if (Build.VERSION.SDK_INT >= 33
                    && ctx.checkSelfPermission("android.permission.POST_NOTIFICATIONS") != PackageManager.PERMISSION_GRANTED) {
                return;
            }
            String cookie = CookieManager.getInstance().getCookie(MainActivity.START_URL);
            if (cookie == null || cookie.trim().isEmpty()) {
                return;
            }
            URL url = new URL(MainActivity.NOTIFY_URL);
            conn = (HttpURLConnection) url.openConnection();
            conn.setConnectTimeout(8000);
            conn.setReadTimeout(8000);
            conn.setRequestMethod("GET");
            conn.setRequestProperty("Accept", "application/json");
            conn.setRequestProperty("Cookie", cookie);
            if (conn.getResponseCode() != 200) {
                return;
            }
            StringBuilder sb = new StringBuilder();
            BufferedReader reader = new BufferedReader(new InputStreamReader(conn.getInputStream(), "UTF-8"));
            String line;
            while ((line = reader.readLine()) != null) {
                sb.append(line);
            }
            reader.close();
            JSONObject root = new JSONObject(sb.toString());
            if (!root.optBoolean("ok", false) || !root.optBoolean("notify", true)) {
                return;
            }
            JSONObject latest = root.optJSONObject("latest");
            if (latest == null) {
                return;
            }
            long id = latest.optLong("id", 0);
            SharedPreferences sp = ctx.getSharedPreferences("lanxu_app", Context.MODE_PRIVATE);
            long last = sp.getLong("last_message_id", 0);
            if (id <= last) {
                return;
            }
            sp.edit().putLong("last_message_id", id).apply();
            int unread = root.optInt("unread", 0);
            if (unread <= 0) {
                return;
            }
            String from = latest.optString("from_name", "站内用户");
            String body = latest.optString("body", "你有一条新消息");
            show(ctx, MainActivity.SITE_NAME, from + "：" + body, latest.optString("url", MainActivity.MESSAGES_URL), (int) id);
        } catch (Exception ignored) {
        } finally {
            if (conn != null) {
                conn.disconnect();
            }
        }
    }

    private static void show(Context ctx, String title, String text, String url, int id) {
        try {
            Intent intent = new Intent(ctx, MainActivity.class);
            intent.putExtra("open_url", url);
            intent.setFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);
            PendingIntent pending = PendingIntent.getActivity(ctx, id, intent,
                    PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);

            String key = channelKey(ctx);
            ensureChannel(ctx, key);
            Notification.Builder b;
            if (Build.VERSION.SDK_INT >= 26) {
                b = new Notification.Builder(ctx, channelId(key));
            } else {
                b = new Notification.Builder(ctx);
                Uri sound = soundUri(ctx, key);
                if (sound != null) {
                    b.setSound(sound);
                } else {
                    b.setSound(null);
                }
            }
            b.setSmallIcon(R.drawable.ic_stat_notify)
                    .setContentTitle(title)
                    .setContentText(text)
                    .setStyle(new Notification.BigTextStyle().bigText(text))
                    .setAutoCancel(true)
                    .setContentIntent(pending)
                    .setWhen(System.currentTimeMillis());
            try {
                b.setColor(Color.parseColor(MainActivity.THEME_COLOR));
            } catch (Exception ignored) {
            }
            NotificationManager nm = (NotificationManager) ctx.getSystemService(Context.NOTIFICATION_SERVICE);
            nm.notify(NOTIFY_ID, b.build());
        } catch (Exception ignored) {
        }
    }
}
JAVA;
        return strtr($tpl, array('{{PACKAGE}}' => $cfg['package']));
    }

    private static function jobServiceJava($cfg)
    {
        $tpl = <<<'JAVA'
package {{PACKAGE}};

import android.app.job.JobParameters;
import android.app.job.JobService;

public class NotifyJobService extends JobService {
    @Override
    public boolean onStartJob(final JobParameters params) {
        new Thread(new Runnable() {
            @Override public void run() {
                try {
                    AppNotify.checkAndNotify(NotifyJobService.this);
                } catch (Exception ignored) {
                }
                jobFinished(params, false);
            }
        }).start();
        return true;
    }

    @Override
    public boolean onStopJob(JobParameters params) {
        return true;
    }
}
JAVA;
        return strtr($tpl, array('{{PACKAGE}}' => $cfg['package']));
    }

    /**
     * 生成 3 条轻量 WAV 提示音（16-bit / 22.05kHz / 单声道），直接打进 APK 的 res/raw。
     * 不依赖外网音频、不增加第三方 SDK，安装包体积增加很小。
     */
    public static function notificationSounds()
    {
        return array(
            'lanxu_chime.wav' => self::makeToneWav(array(
                array(880.0, 0.16, 0.55),
                array(1318.5, 0.22, 0.48),
            )),
            'lanxu_ding.wav' => self::makeToneWav(array(
                array(1046.5, 0.12, 0.62),
                array(1568.0, 0.20, 0.52),
                array(1046.5, 0.10, 0.34),
            )),
            'lanxu_soft.wav' => self::makeToneWav(array(
                array(523.25, 0.32, 0.34),
                array(659.25, 0.36, 0.30),
                array(783.99, 0.42, 0.26),
            )),
        );
    }

    private static function makeToneWav($notes, $rate = 22050)
    {
        $samples = '';
        $fade = (int)($rate * 0.012);
        foreach ($notes as $note) {
            $freq = (float)$note[0];
            $seconds = (float)$note[1];
            $amp = (float)$note[2];
            $count = max(1, (int)($rate * $seconds));
            for ($i = 0; $i < $count; $i++) {
                $env = 1.0;
                if ($i < $fade) {
                    $env = $i / max(1, $fade);
                } elseif ($i > $count - $fade) {
                    $env = max(0.0, ($count - $i) / max(1, $fade));
                }
                $value = sin(2 * M_PI * $freq * $i / $rate) * $amp * $env;
                // 轻微二次谐波，听起来更饱满，但保持低音量不刺耳
                $value += sin(2 * M_PI * $freq * 2 * $i / $rate) * $amp * $env * 0.12;
                $value = max(-1.0, min(1.0, $value));
                $samples .= pack('v', (int)round($value * 32767));
            }
            // 音符之间留 18ms 静音，形成清晰的“叮—咚”分隔
            $samples .= str_repeat(pack('v', 0), (int)($rate * 0.018));
        }
        $fmt = pack('vvVVvv', 1, 1, $rate, $rate * 2, 2, 16);
        $data = 'WAVE' . 'fmt ' . pack('V', 16) . $fmt . 'data' . pack('V', strlen($samples));
        return 'RIFF' . pack('V', strlen($data) + strlen($samples)) . $data . $samples;
    }

    private static function iconBytes($cfg)
    {
        $default = ROOT . '/assets/img/icon-512.png';
        $path = $cfg['icon'] !== '' ? ROOT . '/' . ltrim($cfg['icon'], '/') : $default;
        if (!is_file($path)) {
            $path = $default;
        }
        $bytes = @file_get_contents($path);
        if ($bytes === false || $bytes === '') {
            return '';
        }
        $info = @getimagesizefromstring($bytes);
        if (!$info || empty($info['mime'])) {
            return $bytes;
        }
        if ($info['mime'] === 'image/png' && $info[0] >= 192 && $info[1] >= 192) {
            return $bytes;
        }
        if (function_exists('imagecreatefromstring')) {
            $src = @imagecreatefromstring($bytes);
            if ($src) {
                $size = 512;
                $dst = imagecreatetruecolor($size, $size);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
                imagefilledrectangle($dst, 0, 0, $size, $size, $transparent);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $size, $size, imagesx($src), imagesy($src));
                ob_start();
                imagepng($dst);
                $png = ob_get_clean();
                imagedestroy($src);
                imagedestroy($dst);
                if ($png !== false && $png !== '') {
                    return $png;
                }
            }
        }
        return $bytes;
    }

    private static function tools($cfg)
    {
        self::$probe = array(
            'exec' => function_exists('exec'), 'exec_test' => '',
            'php_sapi' => PHP_SAPI, 'open_basedir' => (string)ini_get('open_basedir'),
            'sdk_input' => $cfg['sdk_path'], 'sdk_exists' => $cfg['sdk_path'] !== '' && is_dir($cfg['sdk_path']),
            'jdk_input' => $cfg['jdk_path'], 'jdk_exists' => $cfg['jdk_path'] !== '' && is_dir($cfg['jdk_path']),
            'sdk_candidates' => array(), 'aapt2' => '', 'android_jar' => '',
            'd8' => '', 'zipalign' => '', 'apksigner' => '', 'jdk_home' => '', 'javac' => '', 'keytool' => '',
        );
        if (function_exists('exec')) {
            $o = array();
            @exec('printf lanxu-ok', $o, $c);
            self::$probe['exec_test'] = ($c === 0 ? implode('', $o) : '');
        }
        if (!function_exists('exec')) {
            return null;
        }
        $sdkCandidates = array();
        if ($cfg['sdk_path'] !== '') {
            $cfgSdk = rtrim($cfg['sdk_path'], '/');
            $sdkCandidates[] = $cfgSdk;
            // 兼容把路径填成 build-tools/版本目录 或 android-34 平台目录的情况：
            // 该目录里有 aapt2 时，把它的父目录一起纳入 android.jar 探测。
            if (is_file($cfgSdk . '/aapt2')) {
                $sdkCandidates[] = dirname($cfgSdk);
            }
        }
        foreach (array(getenv('ANDROID_HOME'), getenv('ANDROID_SDK_ROOT'), '/home/user/build/sdk', '/opt/android-sdk', '/usr/local/android-sdk', ROOT . '/storage/android-sdk') as $v) {
            if ($v) {
                $sdkCandidates[] = rtrim($v, '/');
            }
        }
        $sdkCandidates = array_values(array_unique($sdkCandidates));
        self::$probe['sdk_candidates'] = $sdkCandidates;

        $aapt2 = '';
        $androidJar = '';
        foreach ($sdkCandidates as $sdk) {
            if (!is_dir($sdk)) {
                continue;
            }
            if (is_file($sdk . '/aapt2')) {
                @chmod($sdk . '/aapt2', 0755);
                $aapt2 = $sdk . '/aapt2';
                break;
            }
            $bt = array_merge(
                (array)glob($sdk . '/build-tools/*/aapt2'),
                (array)glob($sdk . '/android-*/aapt2')
            );
            rsort($bt);
            foreach ($bt as $f) {
                if (is_file($f)) {
                    @chmod($f, 0755);
                    $aapt2 = $f;
                    break 2;
                }
            }
        }
        foreach ($sdkCandidates as $sdk) {
            if (!is_dir($sdk)) {
                continue;
            }
            $jars = array_merge(
                (array)glob($sdk . '/platforms/android-*/android.jar'),
                (array)glob($sdk . '/android-*/android.jar')
            );
            rsort($jars);
            foreach ($jars as $f) {
                if (is_file($f)) {
                    $androidJar = $f;
                    break 2;
                }
            }
        }
        self::$probe['aapt2'] = $aapt2;
        self::$probe['android_jar'] = $androidJar;
        if ($aapt2 === '' || $androidJar === '') {
            return null;
        }
        $btDir = dirname($aapt2);
        $d8 = is_file($btDir . '/d8') ? $btDir . '/d8' : '';
        $zipalign = is_file($btDir . '/zipalign') ? $btDir . '/zipalign' : '';
        $apksigner = is_file($btDir . '/apksigner') ? $btDir . '/apksigner' : '';
        foreach (array($d8, $zipalign, $apksigner) as $__bin) {
            if ($__bin !== '') {
                @chmod($__bin, 0755);
            }
        }
        self::$probe['d8'] = $d8;
        self::$probe['zipalign'] = $zipalign;
        self::$probe['apksigner'] = $apksigner;

        $jdk = self::jdk($cfg);
        if ($jdk) {
            self::$probe['jdk_home'] = $jdk['home'];
            self::$probe['javac'] = $jdk['javac'];
            self::$probe['keytool'] = $jdk['keytool'];
        }
        if (!$jdk || $d8 === '' || $zipalign === '' || $apksigner === '') {
            return null;
        }
        return array(
            'aapt2' => $aapt2,
            'android_jar' => $androidJar,
            'd8' => $d8,
            'zipalign' => $zipalign,
            'apksigner' => $apksigner,
            'javac' => $jdk['javac'],
            'keytool' => $jdk['keytool'],
            'java_home' => $jdk['home'],
            'build_tools' => $btDir,
        );
    }

    private static function jdk($cfg)
    {
        $candidates = array();
        if ($cfg['jdk_path'] !== '') {
            $candidates[] = rtrim($cfg['jdk_path'], '/');
        }
        foreach (array(getenv('JAVA_HOME'), '/home/user/build/jdk/jdk-17.0.21.1+2', '/usr/lib/jvm/java-17-openjdk-amd64', '/usr/lib/jvm/java-11-openjdk-amd64') as $v) {
            if ($v) {
                $candidates[] = rtrim($v, '/');
            }
        }
        foreach ((array)glob('/home/user/build/jdk/*') as $v) {
            $candidates[] = rtrim($v, '/');
        }
        $candidates = array_values(array_unique($candidates));
        foreach ($candidates as $home) {
            $javac = $home . '/bin/javac';
            $keytool = $home . '/bin/keytool';
            // 允许直接填 JDK 的 bin 目录
            if (!is_file($javac) && is_file($home . '/javac')) {
                $javac = $home . '/javac';
                $keytool = $home . '/keytool';
                $home = dirname($home);
            }
            if (is_file($javac) && is_file($keytool)) {
                @chmod($javac, 0755);
                @chmod($keytool, 0755);
                return array('home' => $home, 'javac' => $javac, 'keytool' => $keytool);
            }
        }
        return null;
    }

    private static function compileApk($projectDir, $cfg, $buildDir, $stamp, $tools)
    {
        $work = dirname($projectDir) . '/apk';
        self::ensureDir($work);
        self::ensureDir($work . '/gen');
        self::ensureDir($work . '/classes');
        self::ensureDir($work . '/dex');
        $res = $projectDir . '/app/src/main/res';
        $manifest = $projectDir . '/app/src/main/AndroidManifest.xml';
        // Gradle 8 / AGP 8 要求 package 只写在 build.gradle 的 namespace；
        // 手工 aapt2 构建时再临时补上 package，工程本身保持可被 Android Studio 直接打开。
        $manifestBuild = $work . '/AndroidManifest.xml';
        $manifestXml = (string)file_get_contents($manifest);
        $manifestXml = preg_replace('/<manifest\b/', '<manifest package="' . htmlspecialchars($cfg['package'], ENT_QUOTES | ENT_XML1, 'UTF-8') . '"', $manifestXml, 1);
        file_put_contents($manifestBuild, $manifestXml);
        $src = $projectDir . '/app/src/main/java';
        $resZip = $work . '/res.zip';
        $baseApk = $work . '/base.apk';
        $aligned = $work . '/aligned.apk';
        $final = $buildDir . '/lanxu-app-' . preg_replace('/[^0-9A-Za-z._-]/', '-', $cfg['package']) . '-' . $stamp . '.apk';

        $out = array();
        if (!self::run(self::q($tools['aapt2']) . ' compile --dir ' . self::q($res) . ' -o ' . self::q($resZip), $out)) {
            return array('ok' => false, 'msg' => t('aapt2 编译资源失败：%s', array(self::tail($out))));
        }
        if (!self::run(self::q($tools['aapt2']) . ' link -o ' . self::q($baseApk)
            . ' -I ' . self::q($tools['android_jar'])
            . ' --manifest ' . self::q($manifestBuild)
            . ' ' . self::q($resZip)
            . ' --java ' . self::q($work . '/gen')
            . ' --min-sdk-version 23 --target-sdk-version 34'
            . ' --version-code ' . (int)$cfg['version_code']
            . ' --version-name ' . self::q($cfg['version_name']), $out)) {
            return array('ok' => false, 'msg' => t('aapt2 链接 APK 失败：%s', array(self::tail($out))));
        }

        $sources = array_merge(self::findFiles($src, 'java'), self::findFiles($work . '/gen', 'java'));
        if (!$sources) {
            return array('ok' => false, 'msg' => t('没有找到 Java 源文件'));
        }
        $sourceList = $work . '/sources.txt';
        file_put_contents($sourceList, implode("\n", $sources));
        $javac = self::q($tools['javac']) . ' -encoding UTF-8 -source 8 -target 8'
            . ' -bootclasspath ' . self::q($tools['android_jar'])
            . ' -classpath ' . self::q($tools['android_jar'])
            . ' -d ' . self::q($work . '/classes')
            . ' @' . self::q($sourceList);
        if (!self::run($javac, $out)) {
            return array('ok' => false, 'msg' => t('Java 编译失败：%s', array(self::tail($out))));
        }

        $classes = self::findFiles($work . '/classes', 'class');
        if (!$classes) {
            return array('ok' => false, 'msg' => t('Java 编译未产出 class 文件'));
        }
        $d8 = self::q($tools['d8']) . ' --lib ' . self::q($tools['android_jar']) . ' --min-api 23 --output ' . self::q($work . '/dex');
        foreach ($classes as $f) {
            $d8 .= ' ' . self::q($f);
        }
        if (!self::run($d8, $out)) {
            return array('ok' => false, 'msg' => t('D8 转 dex 失败：%s', array(self::tail($out))));
        }
        $dex = $work . '/dex/classes.dex';
        if (!is_file($dex)) {
            return array('ok' => false, 'msg' => t('D8 未生成 classes.dex'));
        }
        // 部分虚拟主机没有 PHP zip 扩展；优先 ZipArchive，其次系统 zip，最后明确报错，
        // 不让 “Class "ZipArchive" not found” 直接冒到页面上。
        if (!self::addFileToZip($baseApk, $dex, 'classes.dex')) {
            return array('ok' => false, 'msg' => t('无法把 classes.dex 写入 APK：服务器缺少 PHP zip 扩展，也没有可用的 zip 命令。可先下载工程 ZIP 到本地 Android Studio 编译。'));
        }

        if (!self::run(self::q($tools['zipalign']) . ' -f 4 ' . self::q($baseApk) . ' ' . self::q($aligned), $out)) {
            return array('ok' => false, 'msg' => t('zipalign 失败：%s', array(self::tail($out))));
        }
        $ks = self::keystore($tools);
        if (empty($ks['ok'])) {
            return array('ok' => false, 'msg' => isset($ks['msg']) ? $ks['msg'] : t('签名文件创建失败'));
        }
        $sign = self::q($tools['apksigner']) . ' sign --ks ' . self::q($ks['path'])
            . ' --ks-key-alias ' . self::q($ks['alias'])
            . ' --ks-pass ' . self::q('pass:' . $ks['pass'])
            . ' --key-pass ' . self::q('pass:' . $ks['pass'])
            . ' --out ' . self::q($final) . ' ' . self::q($aligned);
        if (!self::run($sign, $out)) {
            return array('ok' => false, 'msg' => t('APK 签名失败：%s', array(self::tail($out))));
        }
        @chmod($final, 0644);
        $cert = self::certFingerprint($tools, $final);
        if (!self::run(self::q($tools['apksigner']) . ' verify ' . self::q($final), $out)) {
            return array('ok' => false, 'msg' => t('APK 签名校验失败：%s', array(self::tail($out))));
        }
        return array(
            'ok' => true,
            'name' => basename($final),
            'path' => $final,
            'size' => filesize($final),
            'cert' => $cert,
        );
    }

    private static function keystore($tools)
    {
        $dir = ROOT . self::KEY_DIR;
        self::ensureDir($dir);
        @chmod($dir, 0700);
        $metaFile = $dir . '/release.json';
        $ksFile = $dir . '/release.jks';
        if (is_file($metaFile) && is_file($ksFile)) {
            $meta = json_decode((string)file_get_contents($metaFile), true);
            if (is_array($meta) && !empty($meta['pass']) && !empty($meta['alias'])) {
                return array('ok' => true, 'path' => $ksFile, 'pass' => $meta['pass'], 'alias' => $meta['alias']);
            }
        }
        $pass = substr(bin2hex(random_bytes(16)), 0, 24);
        $alias = 'lanxu';
        $cmd = self::q($tools['keytool']) . ' -genkeypair -keystore ' . self::q($ksFile)
            . ' -storepass ' . self::q($pass) . ' -alias ' . self::q($alias)
            . ' -keypass ' . self::q($pass) . ' -keyalg RSA -keysize 2048 -validity 10000'
            . ' -dname ' . self::q('CN=Lanxu App, OU=Mobile, O=Lanxu, L=Beijing, ST=Beijing, C=CN');
        $out = array();
        if (!self::run($cmd, $out)) {
            return array('ok' => false, 'msg' => t('创建签名文件失败：%s', array(self::tail($out))));
        }
        @chmod($ksFile, 0600);
        @file_put_contents($metaFile, json_encode(array('pass' => $pass, 'alias' => $alias), JSON_UNESCAPED_UNICODE));
        @chmod($metaFile, 0600);
        return array('ok' => true, 'path' => $ksFile, 'pass' => $pass, 'alias' => $alias);
    }

    private static function certFingerprint($tools, $apk)
    {
        $out = array();
        self::run(self::q($tools['apksigner']) . ' verify --print-certs ' . self::q($apk), $out);
        $text = implode("\n", $out);
        $get = function ($label) use ($text) {
            if (preg_match('/' . preg_quote($label, '/') . '\s+digest:\s*([0-9a-f:]+)/i', $text, $m)) {
                return strtoupper(str_replace(':', '', $m[1]));
            }
            return '';
        };
        $md5 = $get('MD5');
        $sha1 = $get('SHA-1');
        $sha256 = $get('SHA-256');
        $md5Pretty = $md5 !== '' ? implode(':', str_split($md5, 2)) : '';
        return array('md5' => $md5Pretty !== '' ? $md5Pretty : '未获取', 'sha1' => $sha1, 'sha256' => $sha256);
    }

    private static function certInfo()
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $placeholder = array('md5' => '构建后生成', 'sha1' => '构建后生成', 'sha256' => '构建后生成');
        $metaFile = ROOT . self::KEY_DIR . '/release.json';
        $ksFile = ROOT . self::KEY_DIR . '/release.jks';
        if (!is_file($metaFile) || !is_file($ksFile)) {
            return $placeholder;
        }
        $meta = json_decode((string)@file_get_contents($metaFile), true);
        $jdk = self::jdk(self::config());
        if (!is_array($meta) || empty($meta['pass']) || empty($meta['alias']) || !$jdk) {
            return array('md5' => '构建后在后台查看', 'sha1' => '构建后在后台查看', 'sha256' => '构建后在后台查看');
        }
        $tmp = ROOT . '/storage/tmp/cert-' . bin2hex(random_bytes(6)) . '.pem';
        $out = array();
        $cmd = self::q($jdk['keytool']) . ' -exportcert -rfc -keystore ' . self::q($ksFile)
            . ' -alias ' . self::q($meta['alias']) . ' -storepass ' . self::q($meta['pass'])
            . ' -file ' . self::q($tmp);
        if (!self::run($cmd, $out) || !is_file($tmp)) {
            @unlink($tmp);
            return array('md5' => '构建后在后台查看', 'sha1' => '构建后在后台查看', 'sha256' => '构建后在后台查看');
        }
        $finger = function ($alg) use ($tmp) {
            $out = array();
            self::run('openssl x509 -in ' . self::q($tmp) . ' -noout -fingerprint -' . $alg, $out);
            foreach ($out as $line) {
                if (preg_match('/Fingerprint=([0-9A-F:]+)/i', $line, $m)) {
                    return strtoupper($m[1]);
                }
            }
            return '';
        };
        $cache = array(
            'md5' => $finger('md5') ?: '构建后在后台查看',
            'sha1' => $finger('sha1') ?: '构建后在后台查看',
            'sha256' => $finger('sha256') ?: '构建后在后台查看',
        );
        @unlink($tmp);
        return $cache;
    }

    private static function findFiles($dir, $ext)
    {
        $rows = array();
        if (!is_dir($dir)) {
            return $rows;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === $ext) {
                $rows[] = $f->getPathname();
            }
        }
        sort($rows);
        return $rows;
    }

    private static function run($cmd, &$out)
    {
        $out = array();
        if (!function_exists('exec')) {
            $out[] = 'exec 函数被禁用';
            return false;
        }
        $code = 0;
        @exec($cmd . ' 2>&1', $out, $code);
        return $code === 0;
    }

    private static function q($value)
    {
        return escapeshellarg((string)$value);
    }

    private static function tail($out)
    {
        $text = implode("\n", (array)$out);
        $text = trim($text);
        if ($text === '') {
            return t('没有返回具体错误');
        }
        return mb_substr($text, -1600, null, 'UTF-8');
    }

    private static function ensureDir($dir)
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new Exception(t('无法创建目录：%s', array($dir)));
        }
    }

    private static function hasZipCommand()
    {
        static $has = null;
        if ($has !== null) {
            return $has;
        }
        $has = false;
        if (!function_exists('exec')) {
            return $has;
        }
        $out = array();
        @exec('command -v zip 2>/dev/null', $out, $code);
        $has = ($code === 0 && !empty($out[0]) && is_file(trim($out[0])));
        return $has;
    }

    /** 把单个文件写入已有 ZIP（APK）：ZipArchive → 系统 zip 命令 */
    private static function addFileToZip($zipPath, $file, $entry)
    {
        if (class_exists('ZipArchive')) {
            try {
                $zip = new ZipArchive();
                if ($zip->open($zipPath) === true) {
                    $ok = $zip->addFile($file, $entry);
                    $zip->close();
                    if ($ok) {
                        return true;
                    }
                }
            } catch (Throwable $e) {
                // 继续尝试系统 zip
            }
        }
        if (!function_exists('exec')) {
            return false;
        }
        $out = array();
        $cmd = 'zip -q -j ' . self::q($zipPath) . ' ' . self::q($file);
        @exec($cmd, $out, $code);
        return $code === 0 && is_file($zipPath);
    }

    private static function zipDir($src, $zipPath)
    {
        // 1) PHP zip 扩展：最快，保留目录结构
        if (class_exists('ZipArchive')) {
            try {
                $zip = new ZipArchive();
                if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
                    foreach ($it as $f) {
                        if (!$f->isFile()) {
                            continue;
                        }
                        $rel = substr($f->getPathname(), strlen($src) + 1);
                        $zip->addFile($f->getPathname(), str_replace('\\', '/', $rel));
                    }
                    if ($zip->close()) {
                        return true;
                    }
                }
            } catch (Throwable $e) {
                // 继续尝试系统 zip / 纯 PHP 兜底
            }
        }

        // 2) 系统 zip 命令：很多主机装了 zip 但没装 PHP zip 扩展
        if (function_exists('exec')) {
            @unlink($zipPath);
            $out = array();
            $cmd = 'cd ' . self::q($src) . ' && zip -q -r ' . self::q($zipPath) . ' .';
            @exec($cmd, $out, $code);
            if ($code === 0 && is_file($zipPath) && filesize($zipPath) > 0) {
                return true;
            }
        }

        // 3) 纯 PHP ZIP（Store/Deflate）：没有 zip 扩展、没有 exec 也能出工程包
        return self::zipDirPure($src, $zipPath);
    }

    /** 纯 PHP 生成 ZIP，避免虚拟主机缺少 ZipArchive 时整个封装失败 */
    private static function zipDirPure($src, $zipPath)
    {
        $files = array();
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile()) {
                $files[] = $f->getPathname();
            }
        }
        sort($files);
        if (!$files) {
            return false;
        }
        $ts = time();
        $dosTime = ((int)date('H', $ts) << 11) | ((int)date('i', $ts) << 5) | ((int)date('s', $ts) >> 1);
        $dosDate = ((((int)date('Y', $ts) - 1980) & 0x7F) << 9) | (((int)date('n', $ts) & 0x0F) << 5) | ((int)date('j', $ts) & 0x1F);
        $local = '';
        $central = '';
        $offset = 0;
        $count = 0;
        foreach ($files as $file) {
            $data = @file_get_contents($file);
            if ($data === false) {
                continue;
            }
            $name = str_replace('\\', '/', substr($file, strlen($src) + 1));
            $crc = crc32($data);
            $method = 0;
            $body = $data;
            if (function_exists('gzdeflate')) {
                $deflated = @gzdeflate($data, 6);
                if ($deflated !== false && strlen($deflated) < strlen($data)) {
                    $method = 8;
                    $body = $deflated;
                }
            }
            $size = strlen($data);
            $csize = strlen($body);
            $nameLen = strlen($name);
            $localHeader = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $csize, $size, $nameLen, 0) . $name . $body;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $csize, $size, $nameLen, 0, 0, 0, 0, 0100644 << 16, $offset) . $name;
            $local .= $localHeader;
            $offset += strlen($localHeader);
            $count++;
        }
        if ($count === 0) {
            return false;
        }
        $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($local), 0);
        return @file_put_contents($zipPath, $local . $central . $eocd) !== false;
    }

    private static function cleanup($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            if ($f->isDir()) {
                @rmdir($f->getPathname());
            } else {
                @unlink($f->getPathname());
            }
        }
        @rmdir($dir);
    }
}
