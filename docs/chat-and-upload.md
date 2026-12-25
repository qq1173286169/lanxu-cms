# 在线客服与上传安全

## 一、在线客服

### 怎么算「在线」
站长在后台打开「在线客服」页面，页面每 5 秒向服务器写一次心跳（`storage/cache/chat_admin_seen`）。70 秒内有心跳即视为在线，前台气泡显示「在线，马上回复」；否则显示「当前不在线，可留言」。

> 不需要常驻浏览器标签页以外的任何服务，也不用 WebSocket，虚拟主机就能跑。

### 访客侧
- 右下角气泡，点开即聊，不用注册；已登录用户自动带昵称与邮箱。
- 在线：消息直接进库，后台 5 秒内出现，可实时回复。
- 离线：表单变成留言，内容同样入库；开启「站长离线时允许邮件留言」并且配好 SMTP 后，还会发一封邮件到 `接收留言的邮箱`。
- 频率限制：同一 IP 每分钟最多 40 次请求，单条 1000 字以内，全部去标签防 XSS。

### 后台侧
- 菜单「在线客服」，左侧会话列表按最后消息时间排序，未读有橙色角标。
- 右侧对话框，输入回车发送；页面保持打开即为在线。
- 会话记录保存在 `chat_conversations` / `chat_messages` 两张表，升级时自动创建。

### 开关与文案
系统设置 → 前台功能 → 在线客服：
- 开启右下角在线客服
- 站长离线时允许邮件留言
- 接收留言的邮箱（留空则用「发件人邮箱」）
- 显示的服务时间、欢迎语

## 二、上传安全

### 永久黑名单（后台也改不掉）
`php / phtml / phar / exe / dll / com / scr / msi / apk / aab / ipa / dex / jar / class / so / sh / bat / cmd / ps1 / asp / aspx / jsp / deb / rpm / dmg / iso / vhd …`

判定三层：
1. 后缀在黑名单 → 直接拒绝（含 `a.php.jpg` 这类双后缀）
2. 后缀不在「允许上传的后缀」里 → 拒绝
3. `finfo` 读取真实 MIME，命中 `application/x-dosexec`、`application/vnd.android.package-archive`、`text/x-php` 等 → 拒绝

任何一层拒绝都返回中文提示，不会 500，并写入 `storage/logs/php-error.log`。

### 后台可配置
附件管理 → 右侧设置卡：
- 允许上传的后缀（英文逗号分隔，留空恢复默认）
- 单个文件最大体积（MB）
- 无损压缩 / 保留原图副本 / 自动 WebP / 最大宽度 / 压缩质量

### 服务器侧兜底
`uploads/.htaccess` 已关闭 PHP 执行（Apache）。Nginx 请加：

```nginx
location ~* ^/uploads/.*\.(php|phtml|phar|jsp|asp|aspx|sh|cgi)$ { deny all; }
location ^~ /uploads/ { add_header X-Content-Type-Options nosniff; }
```

## 三、图片压缩、原图与 WebP 回退
- 上传时若开启「保留原图副本」，原图存为 `xxx.orig.jpg`，数据库记录 `orig_size` 与 `backup`；原图同步到对象存储时再记录 `backup_url`。
- 只要开启「自动转换为 WebP」，即使没勾「保留原图副本」也会强制保留原图：附件库与文章编辑页同时显示「原图」「WebP」两张缩略图，都可点开、复制链接。
- 前台正文、封面、产品图与文章卡片输出 `<picture>`：支持 WebP 的浏览器读 WebP，旧浏览器或不支持 WebP 的客户端自动读原图 JPG/PNG。
- 附件管理卡片显示「原 1.2 MB → 省 860 KB（70%）」，点「对比」并排看原图与优化后。
- 删除附件、删除文章清理附件、清理未关联附件、数据库优化清理孤儿附件，都会同时删除本地 / 远端的当前图与原图。
- 压缩后如果文件异常（0 字节 / 打不开），自动用备份覆盖回去；压缩后反而变大也会回滚。
- 同一张图只压一次（`attachments.optimized = 1`）。

## 四、弱网检测与省流模式

- 后台开关：系统设置 → 前台功能 → 弱网检测与省流模式，三项独立控制。
- 判定依据：`navigator.connection`（effectiveType / rtt / downlink / saveData）+ 一次真实首字节探测（>1.2s 判弱网）。
- 用户选择：提示条「开启省流模式 / 完整模式」，选择记在 `localStorage`，之后不再打扰。
- 省流效果：文章卡片与首页大图不再请求封面图，改用渐变色占位块；动画与过渡关闭；其余内容（文字、评论、播放器）不变。
- 手动切换：页面左下角「省流模式」按钮，写入 Cookie `moyu_lite`（30 天）。
- 服务器识别：`lite_active()` 同时识别 Cookie 与 `Save-Data: on` 请求头。
