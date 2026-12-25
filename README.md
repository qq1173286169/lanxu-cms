# 墨羽博客 · MoYu CMS

一个**轻量、单入口、无框架依赖**的 PHP 博客 / 内容站系统。原生 PHP + PDO 预处理，零 Composer 依赖，上传即用；面向个人博客、技术站点与小型企业官网，兼顾「写作体验」与「极致加载速度」。

- 版本：**v1.0.1**
- 运行环境：PHP 7.4 / 8.0+ 、MySQL 5.7+ / MariaDB 10.3+、Apache 或 Nginx
- 前端风格：**Dux**（卡片 · 沉浸式首页）/ **JustNews**（资讯门户 · 排行榜）两套皮肤，后台一键切换
- 许可证：MIT

> 全部界面与安装流程为中文，内置英文语言包，可通过 `?lang=en` 或页头语言链接切换中英双语（缺失词条自动回退中文）。

---

## 一、功能总览

### 1. 安装与部署
- 五步图形化安装向导：环境检测 → 数据库 → 管理员 → 站点信息 → 完成，全程中文并支持中英切换。
- 自动检测 PHP 版本、PDO/MySQL、GD、cURL、Redis、mbstring 扩展与目录写权限，缺失项标红提示。
- 自动生成 `config/config.php`（随机 `app_key`）、导入 13 张表、可选写入示例内容（1 篇文章 / 1 个页面 / 1 个产品）。
- 安装完成自动写入 `install/install.lock`，再次访问安装目录会提示删除。

### 2. 写作与内容
- 自研所见即所得编辑器：标题层级、加粗斜体、引用、代码块、有序/无序列表、链接、表格、对齐、撤销重做、HTML 源码模式、全屏写作。
- 支持**粘贴图片直接上传**、拖拽上传、粘贴自动清理 Word 样式（纯文本粘贴）。
- 每篇文章独立 **TDK**：SEO 标题、描述、关键词、Canonical，支持自定义；不填则自动取标题与摘要。
- 文章属性：分类、标签（自动创建）、封面图、摘要、置顶、允许评论、定时发布时间、浏览量、点赞数。
- 内容类型：文章 `post` / 独立页面 `page` / 产品 `product`，共用一个编辑器。
- 附件库：上传即入库，记录尺寸、大小、引用文章；支持 WebP 自动转换与质量压缩。

### 3. 附件与空间治理（避免附件堆积）
- **删除文章时的附件策略**由后台开关控制：
  - 开启「保留附件」：文章删除后附件保留在媒体库（`post_id` 置 0，变为未关联），不会误删素材；
  - 关闭「保留附件」：同时删除物理文件与数据库记录，彻底释放空间。
- 「附件管理」支持按类型/未关联筛选，并可**一键清理 N 天前的未关联附件**（默认 30 天），杜绝孤儿文件堆积。
- 单文件大小上限、允许扩展名、图片最大宽度、JPEG 质量、WebP 转换均可在后台调整。

### 4. 后台完善度
- 控制台：内容/评论/附件/用户统计、7 日趋势、最近评论、**最近登录 IP 与操作记录**、系统环境卡片、快捷入口。
- 文章管理：按类型/状态/分类筛选、关键词搜索、批量删除、置顶、状态切换、分页。
- 评论审核：待审/已通过/垃圾/已屏蔽四态，批量通过/屏蔽/删除，管理员直接回复，敏感词库与频率限制。
- 用户管理：新增/编辑/删除、角色（管理员/编辑/订阅者）、封禁、重置密码、不能删除或降权自己。
- 广告位：首页顶部、首页中部、文章顶部、文章底部、侧边栏五个位置，支持图片广告与文字/HTML 代码广告，可设起止时间与排序。
- 友情链接、分类（含 TDK 与排序）、标签云、站点设置（7 个分栏）、数据库优化、安全审计日志、个人资料。
- 全站 CSRF 令牌、权限校验、操作审计（谁、什么 IP、什么时间、做了什么）。

### 5. 安全审计：最后登录 IP 与操作追溯
- 每次登录成功/失败都会写入 `audit_logs` 与 `login_attempts`，记录 IP、User-Agent、时间、结果。
- 审计页可按**操作人、动作、IP、关键词、日期区间**筛选，字段包含操作对象与详情，实现「最后登录的 IP 到底做了什么」的完整回溯。
- IP 归属展示（IPv4/IPv6 识别）、浏览器与系统解析、失败登录统计。
- 登录失败锁定：默认 5 次/15 分钟，超限锁定；后台 IP 白名单只允许指定网段访问 `/admin/`。

### 6. 性能（写到极致的部分）
- **文件缓存 / Redis 缓存双驱动**，Redis 未装扩展或连接失败自动降级文件缓存，不会白屏。
- **整页 HTML 缓存**：游客 GET 请求命中后直接输出，`X-Cache: HIT` 头可验证；登录用户与带 `?lang=` 的请求自动跳过。
- 前端 **HTML 压缩**开关（去注释、折叠空白），配合 gzip/brotli 进一步减小体积。
- 静态资源版本号 `?v=` 长缓存，支持 **CDN 独立域名**（`assets` 与 `uploads` 可分别走 CDN），显著降低源站带宽。
- 图片优化：上传即按最大宽度等比缩放、JPEG 质量可调（默认 82）、可选 WebP（体积平均降 25%–60%），列表图 `loading="lazy"`、首屏大图 `fetchpriority="high"`。
- 数据库：全表索引覆盖常用查询（slug、status、published_at、category_id、post_id），分页用 `LIMIT/OFFSET` + 计数缓存；提供**一键优化**（OPTIMIZE TABLE / 分析表 / 修复表 / 更新统计信息），并展示表大小、碎片、引擎、行数。
- 输出缓冲 + `register_shutdown_function` 统一压缩，避免二次写盘。

### 7. SEO（现代标准）
- 每篇内容独立 TDK + Canonical，支持 `noindex`（搜索页、登录页）。
- 自动输出 Open Graph、Twitter Card、`article:published_time` / `modified_time`。
- **JSON-LD 结构化数据**：首页 `WebSite + SearchAction`，文章 `BlogPosting`，产品 `Product`。
- `sitemap.xml`（含 lastmod、优先级、分页）、`sitemap.html`（人类可读索引）、`robots.txt`（后台可编辑）、`rss.xml`。
- 语义化标签（`article` / `time` / `nav` / `main`）、图片 `alt`、标题层级规范、内链推荐、面包屑、移动端友好。
- 伪静态 URL：`/post/{slug}`、`/category/{slug}`、`/tag/{slug}`、`/product/{slug}`、`/page/{slug}`。

### 8. PWA 离线
- 后台可开关，可配置应用名、短名、图标、主题色、背景色。
- 自动生成 `manifest.webmanifest` 与 `sw.js`（导航请求网络优先、静态资源缓存优先、离线兜底页）。
- 页脚「安装到桌面」提示条，支持 `beforeinstallprompt` 一键安装。

### 9. 备案与合规展示
- 后台「备案信息」可填写**工信部 ICP 备案号 + 查询链接**、**公安网安备案号 + 查询链接**。
- 填写后页脚自动展示，并链接到 `https://beian.miit.gov.cn/` 与 `https://beian.mps.gov.cn/`（公安链接留空时按备案号自动拼接查询地址），符合中国大陆站点合规要求。

### 10. 品牌与外观
- LOGO / 深色 LOGO / favicon 后台上传即换，深色模式自动切换深色 LOGO。
- **主题色调**后台取色器设置，全站 CSS 变量联动（按钮、链接、标签、进度条）。
- 前台风格 Dux / JustNews 一键切换，无需改代码。
- 深色模式：跟随系统 / 强制浅色 / 强制深色，用户可手动切换并记忆。
- **悼念日全站灰色**：后台可选「关闭 / 永久开启 / 按日期自动」，日期支持 `04-04`（每年）与 `2026-04-04`（单日），多个逗号分隔，默认内置 04-04、05-12、12-13；前台整体灰度（含图片与背景），后台与安装向导不受影响。
- PC / 平板 / 手机全自适应：断点 1080 / 900 / 760 / 520，移动端抽屉菜单、横向滚动分类条、单列卡片。

### 11. 互动与账号
- 前台注册、登录、注销、个人中心（改昵称/邮箱/简介/密码、我的评论、第三方绑定状态）。
- 评论：嵌套回复（3 层）、楼层锚点、审核状态、频率限制、蜜罐 + JS 令牌反机器人、敏感词与链接数判定为垃圾、管理员前台直接回复。
- **第三方登录：QQ / 微信 / 微博**，支持自动创建账号与账号绑定，后台可分别开关并填写 AppID/AppSecret。
- 点赞（AJAX + CSRF）、分享到微博、复制链接。

### 12. 产品展示
- 独立「产品中心」列表页与详情页，支持封面、图集、价格（或价格面议）、卖点标签、购买/咨询按钮、产品分类。
- 产品同样支持独立 TDK 与 `Product` 结构化数据，适合企业官网做产品目录。

---

## 二、目录结构

```
moyu-cms/
├── index.php               # 前台唯一入口（路由 / 缓存 / 评论 / 点赞 / sitemap / PWA）
├── .htaccess               # Apache 伪静态、目录保护、安全头、压缩
├── app/
│   ├── bootstrap.php       # 启动：配置、选项、时区、缓存、维护模式
│   ├── Database.php        # PDO 封装（预处理 / 事务 / 表前缀）
│   ├── Cache.php           # 文件 + Redis 缓存驱动，自动降级
│   ├── Security.php        # CSRF、HTML 白名单过滤、安全头、限流、UA 解析
│   ├── Auth.php            # 登录 / 注册 / 权限 / 失败锁定 / 最后登录
│   ├── Seo.php             # TDK、OG、JSON-LD、sitemap.xml / sitemap.html
│   ├── Uploader.php        # 上传校验、GD 压缩、WebP、附件删除策略
│   ├── OAuth.php           # QQ / 微信 / 微博 授权与绑定
│   ├── helpers.php         # 全局函数（opt/t/url/asset/partial/paginate/audit…）
│   └── defaults.php        # 全部默认配置项
├── admin/
│   ├── index.php           # 后台路由、登录、AJAX（上传/清缓存/统计）
│   ├── login.php           # 后台登录页
│   ├── pages/              # 13 个功能页
│   └── assets/             # admin.css / admin.js / editor.js
├── install/
│   ├── index.php           # 五步安装向导（中英双语）
│   └── schema.sql          # 13 张表结构
├── themes/
│   ├── dux/                # Dux 风格：header / footer / index
│   ├── justnews/           # JustNews 风格：header / footer / index
│   └── _shared/            # 共享内页：single / archive / search / product-* / login / register / profile / sitemap / offline / 404 + partials
├── assets/
│   ├── css/app.css         # 前台全站样式（双主题 + 深色 + 响应式）
│   ├── js/app.js           # 交互、PWA、评论令牌、点赞、外链处理
│   └── img/                # favicon、图标、占位图、公安徽标
├── lang/
│   └── en.php              # 英文语言包（键为中文原文）
├── config/                 # 安装时生成 config.php（勿提交版本库）
├── uploads/                # 附件目录（禁止执行 PHP）
├── storage/                # cache / logs
└── docs/                   # oauth-setup.md、deploy.md
```

---

## 三、安装步骤（3 分钟）

1. **上传**：把整个目录上传到站点根目录（或子目录，如 `/blog/`），确保 `config/`、`uploads/`、`storage/` 可写（Linux 建议 `chown -R www-data:www-data config uploads storage`）。
2. **建库**：创建数据库与账号：
   ```sql
   CREATE DATABASE moyu DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'moyu'@'localhost' IDENTIFIED BY '强密码';
   GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP ON moyu.* TO 'moyu'@'localhost';
   FLUSH PRIVILEGES;
   ```
3. **访问 `/install/`**：按向导填写数据库、管理员账号（≥8 位，建议大小写+数字）、站点名称与地址，勾选示例内容即可。
4. **删除 `/install` 目录**（或改名），并确认 `config/config.php` 权限 640。
5. 登录 `/admin/`，进入「系统设置」按需开启 Redis / 整页缓存 / CDN / PWA / 备案号 / 主题色调。

> Nginx 用户请先配置伪静态，否则内页 404，示例见 `docs/deploy.md`。

---

## 四、后台入口与账号安全

| 项目 | 说明 |
| --- | --- |
| 后台地址 | `https://你的域名/admin/`（前台账号密码通用，仅管理员可进） |
| 默认权限 | 安装时创建的账号为 `admin` 角色，拥有全部权限 |
| 登录保护 | 失败 5 次锁定 15 分钟（可调）；支持 IP 白名单；强制 HTTPS 开关 |
| 审计 | 「安全审计」页可按人、按 IP、按动作、按日期查看每次登录与写操作 |
| 建议 | 上线后立即开启「后台 IP 白名单」+「强制 HTTPS」+ 修改默认后台路径别名 |

---

## 五、第三方登录配置

QQ、微信、微博的申请入口、需要填写哪些字段、回调地址怎么填、审核注意事项，见 **[docs/oauth-setup.md](docs/oauth-setup.md)**。

速查：回调地址分别是

```
{站点地址}/oauth/qq/callback
{站点地址}/oauth/wechat/callback
{站点地址}/oauth/weibo/callback
```

微信开放平台「授权回调域」只填域名（不带协议与路径），例如 `blog.example.com`。

---

## 六、性能与安全建议（上线必读）

详见 **[docs/deploy.md](docs/deploy.md)**，要点：

- PHP 8.1+ + OPcache（`opcache.memory_consumption=128`、`opcache.validate_timestamps=0` 生产环境）。
- MySQL 仅监听 `127.0.0.1`，账号最小权限，`innodb_buffer_pool_size` 设为物理内存 50%–70%。
- 开启 Redis 对象缓存 + 整页缓存，页面 TTFB 可降到 10ms 级。
- 静态资源与附件接入 CDN，回源只走 `assets/`、`uploads/`。
- 全站 HTTPS（HSTS），关闭 `display_errors`，`error_log` 指向 `storage/logs`。
- 定期备份数据库与 `uploads/`，用后台「数据库优化」每月清理碎片。

---

## 七、二次开发

- **新增页面模板**：在 `themes/_shared/` 增加 `foo.php`，路由里 `theme_view('foo', $data)`；当前主题目录同名文件优先。
- **新增后台页**：`admin/pages/foo.php` + 在 `admin/index.php` 路由白名单登记，导航加入 `nav-link`。
- **新增配置项**：`app/defaults.php` 加默认值，后台 `admin/pages/settings.php` 对应分栏加字段，前台 `opt('key')` 读取。
- **新增语言**：复制 `lang/en.php` 为 `lang/ja.php` 并翻译，`locale()` 支持扩展。
- **主题色**：全部来自 CSS 变量 `--brand` / `--brand-soft`，后台取色即全站生效。

---

## 八、常见问题

**Q：内页 404？** 未配置伪静态。Apache 确认 `mod_rewrite` 开启且 `.htaccess` 生效（`AllowOverride All`）；Nginx 用 `docs/deploy.md` 的 `location /` 段。

**Q：后台登录后一直跳登录页？** 检查 `site_url` 是否与真实访问地址（含 https、子目录）一致；Cookie 域与会话目录权限。

**Q：上传图片失败？** 检查 `uploads/` 写权限、`upload_max_filesize`/`post_max_size`、后台「上传限制」中的大小与扩展名；GD 未装则不会压缩但可上传。

**Q：Redis 显示未连接？** 需安装 `php-redis` 扩展；未安装时系统自动使用文件缓存，不影响使用。

**Q：开启缓存后发文看不到更新？** 后台「系统设置 → 缓存」点「清空缓存」，或等待 `page_cache_ttl`（默认 600 秒）过期；发布/修改文章时会自动清理相关缓存。

**Q：悼念日怎么整站变灰？** 后台「系统设置 → 主题与配色 → 悼念日 · 全站灰色」，选「永久开启」立即生效；或选「按日期自动」并填 `04-04,05-12,12-13`，每年自动触发。实现是 CSS 覆盖层，不影响布局与固定定位元素。

**Q：备案号怎么显示？** 后台「系统设置 → 常规 → 备案信息」填写工信部与公安备案号，页脚自动出现并可跳转查询网站。

---

## 九、版本

- **v1.0.1**：修复 PWA manifest 图标尺寸与 maskable 声明、修正子目录部署下 Service Worker 路径、去除 SW 重复注册；新增**悼念日全站灰色**（关闭 / 永久 / 按日期自动，内置 04-04、05-12、12-13）；整页缓存键纳入灰度状态与主题，切换即时生效；静态资源版本号 +1。
- **v1.0.0**（首个公开版本）：安装向导、双主题、后台 13 个功能页、Redis/整页缓存、独立 TDK、附件策略、审计日志、HTML 压缩、备案号、LOGO 与色调、CDN 域名、sitemap、PWA、广告位、QQ/微信/微博登录、产品展示、数据库一键优化。

## 十、许可

MIT License，可自由用于个人与企业站点，请保留版权声明。
