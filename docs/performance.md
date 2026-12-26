# 后台与整站提速说明（v1.4.2）

## 这版做了什么

- **后台侧栏徽标缓存**：文章数、产品数、待审评论、附件数缓存 60 秒；客服未读与待付款订单缓存 15 秒。以前每打开一个后台页面都要跑 6 条 `COUNT(*)`，数据一多就明显卡顿。
- **后台头像本地化**：没上传自定义头像时，后台顶栏直接用本地默认头像，不再向 Gravatar / Cravatar 发请求，弱网下不会出现“头像转半天、页面像卡住”。
- **客服心跳降频**：站长在线状态从“每个请求都写文件”改为 20 秒最多写一次，减少磁盘 IO。
- **评论状态索引**：`comments.status` 增加单列索引，后台「待审核」计数不再全表扫描（升级时自动创建，失败不影响使用）。
- **静态资源缓存头**：Apache 的 `.htaccess` 里给 css/js/图片/字体加了 30 天 `Cache-Control` 与 `mod_expires`，并开启 `mod_deflate` 压缩 HTML/CSS/JS/JSON/SVG。Nginx 用户用 `docs/deploy.md` 里现成的 `gzip` 与长缓存段。
- **慢查询日志**：任何 SQL 超过 300ms 会写入 `storage/logs/slow-query.log`（同一 SQL 每小时只记一次），定位卡顿不用猜。

## 还能再快的手段（按收益排序）

1. **开页面缓存**：系统设置 → 缓存与 Redis → 开启「整页缓存」，TTL 300-600 秒；登录用户与后台自动跳过。
2. **上 Redis**：装了 redis 扩展后在缓存页选 Redis，键值缓存和页面缓存都比文件快一个量级。
3. **静态资源走 CDN**：系统设置 → 静态资源 / CDN 填加速域名；后台默认不走 CDN，避免登录页样式取不到（可单独勾选后台也走）。
4. **对象存储 + 附件加速域名**：图片不再占服务器带宽，前台直接命中云存储/CDN。
5. **关掉不用的前台模块**：归档、标签、友链、产品中心、PWA 动画等按需关闭，少一次查询就少一点 TTFB。
6. **PHP 8.1+ 与 OPcache**：生产环境务必开 OPcache（`opcache.enable=1`、`opcache.validate_timestamps=0`），比任何代码优化都直接。

## 怎么确认瓶颈

- 打开 `storage/logs/slow-query.log`：有记录就是数据库慢，看 SQL 涉及哪张表、是否缺索引。
- 浏览器 DevTools → Network：看 TTFB（服务器慢）还是资源加载慢（带宽/CDN 问题）。
- 后台「系统设置 → 缓存与 Redis」会显示当前缓存类型与 Redis 连接状态；前台页脚只给登录管理员显示一行 Redis 状态，不再展示生成耗时。


## v1.5.1 Core Web Vitals 补充

- 首页首屏封面自动 `<link rel=preload as=image fetchpriority=high>`，只预加载真正首屏的那张，不浪费带宽。
- 头像来源域名自动 `preconnect` + `dns-prefetch`；头像可切 Cravatar、自定义镜像或本地文字头像，并支持首次抓取后本地缓存。
- 首屏图 `decoding=async`，首屏外卡片 `content-visibility:auto`，减少首屏渲染与主线程工作。
- `.htaccess` 静态资源统一 30 天 `Cache-Control: immutable`，升级时通过 `?v=static_version-APP_VERSION` 自动换缓存。

CSS / JS 压缩混淆已拆成两个独立开关：系统设置 → 资源 / CDN，可只压 CSS 或只压 JS，关掉立即回退源文件。
