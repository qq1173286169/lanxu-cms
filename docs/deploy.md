# 部署与运维手册（Nginx / Apache / MySQL / Redis / CDN）

面向生产环境的完整配置，按顺序执行即可。示例域名为 `blog.example.com`，站点目录 `/var/www/lanxu-cms`，PHP-FPM 用户 `www-data`。

---

## 一、服务器与目录权限

```bash
# 目录归属：代码归 root，可写目录归 Web 用户
chown -R root:root /var/www/lanxu-cms
chown -R www-data:www-data /var/www/lanxu-cms/{config,uploads,storage}
find /var/www/lanxu-cms -type d -exec chmod 755 {} \;
find /var/www/lanxu-cms -type f -exec chmod 644 {} \;
chmod 640 /var/www/lanxu-cms/config/config.php   # 安装后执行
chmod -R 775 /var/www/lanxu-cms/{uploads,storage}
```

原则：**除 `config/`、`uploads/`、`storage/` 外，其余目录 Web 用户只读**，这样即使被上传 webshell 也无法改写代码。

---

## 二、Nginx 配置（推荐）

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name blog.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name blog.example.com;
    root /var/www/lanxu-cms;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/blog.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/blog.example.com/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 1d;

    # ---------- 安全响应头 ----------
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    client_max_body_size 16m;

    # ---------- 压缩 ----------
    gzip on;
    gzip_comp_level 6;
    gzip_min_length 1024;
    gzip_types text/plain text/css application/json application/javascript text/xml application/xml image/svg+xml;

    # ---------- 安装入口 ----------
    location = /install/ { return 301 /install/index.php; }

    # ---------- 敏感目录直接 404 ----------
    location ~ ^/(app|config|storage|lang|docs)/ { return 404; }
    location ~ ^/install/(schema\.sql|.*\.log)$ { return 404; }
    location ~ /\.(git|env|htaccess) { return 404; }

    # ---------- 上传目录禁止执行 ----------
    location ^~ /uploads/ {
        location ~ \.(php|phtml|phar|pl|py|sh|cgi|asp|jsp)$ { deny all; }
        expires 30d;
        add_header Cache-Control "public, max-age=2592000";
        try_files $uri =404;
    }

    # ---------- 静态资源长缓存 ----------
    location ^~ /assets/ {
        expires 30d;
        add_header Cache-Control "public, max-age=2592000";
        access_log off;
    }

    # ---------- 伪静态：全部交给单入口 ----------
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param HTTPS on;
        fastcgi_read_timeout 60;
        fastcgi_buffer_size 32k;
        fastcgi_buffers 8 32k;
    }

    # ---------- SEO 文件用 PHP 输出 ----------
    location = /sitemap.xml { try_files $uri /index.php?$query_string; }
    location = /sitemap.html { try_files $uri /index.php?$query_string; }
    location = /robots.txt  { try_files $uri /index.php?$query_string; }
    location = /rss.xml     { try_files $uri /index.php?$query_string; }

    access_log /var/log/nginx/moyu.access.log;
    error_log  /var/log/nginx/moyu.error.log;
}
```

> 子目录部署：把 `location /` 改成 `location /blog/ { try_files $uri $uri/ /blog/index.php?$query_string; }`，并在后台把「站点地址」设为 `https://example.com/blog`。

---

## 三、Apache 配置

```apache
<VirtualHost *:443>
    ServerName blog.example.com
    DocumentRoot /var/www/lanxu-cms
    SSLEngine on
    SSLCertificateFile      /etc/letsencrypt/live/blog.example.com/fullchain.pem
    SSLCertificateKeyFile   /etc/letsencrypt/live/blog.example.com/privkey.pem

    <Directory /var/www/lanxu-cms>
        AllowOverride All          # 必须，否则 .htaccess 失效导致内页 404
        Require all granted
        Options -Indexes +FollowSymLinks
    </Directory>

    # 上传目录禁止执行 PHP
    <Directory /var/www/lanxu-cms/uploads>
        php_admin_flag engine off
        <FilesMatch "\.(php|phtml|phar)$">
            Require all denied
        </FilesMatch>
    </Directory>

    ErrorLog  ${APACHE_LOG_DIR}/moyu-error.log
    CustomLog ${APACHE_LOG_DIR}/moyu-access.log combined
</VirtualHost>
```

启用模块：`a2enmod rewrite headers deflate expires ssl http2`。

---

## 四、PHP 与 OPcache 调优

`/etc/php/8.2/fpm/php.ini`：

```ini
memory_limit = 256M
upload_max_filesize = 12M
post_max_size = 16M
max_execution_time = 60
expose_php = Off
display_errors = Off
log_errors = On
error_log = /var/www/lanxu-cms/storage/logs/php-error.log
date.timezone = Asia/Shanghai
session.cookie_httponly = 1
session.cookie_secure = 1
session.cookie_samesite = Lax
session.use_strict_mode = 1
```

`/etc/php/8.2/fpm/conf.d/10-opcache.ini`：

```ini
opcache.enable=1
opcache.memory_consumption=192
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=1      # 生产环境可设 0，改代码后 reload php-fpm
opcache.revalidate_freq=2
opcache.save_comments=1
opcache.jit=1255
opcache.jit_buffer_size=64M
```

PHP-FPM 进程池（`/etc/php/8.2/fpm/pool.d/www.conf`，按内存估算）：

```ini
pm = dynamic
pm.max_children = 30
pm.start_servers = 8
pm.min_spare_servers = 4
pm.max_spare_servers = 12
pm.max_requests = 1000
```

---

## 五、MySQL 加固与优化

### 5.1 最小权限账号

```sql
CREATE DATABASE moyu DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'moyu'@'127.0.0.1' IDENTIFIED BY '不少于24位的随机密码';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP ON moyu.* TO 'moyu'@'127.0.0.1';
FLUSH PRIVILEGES;
```

- 不授予 `FILE`、`PROCESS`、`SUPER`、`GRANT`，避免被拖库后直接读文件或提权。
- 禁止 `'moyu'@'%'`。

### 5.2 只监听本机

`/etc/mysql/mysql.conf.d/mysqld.cnf`：

```ini
[mysqld]
bind-address = 127.0.0.1
skip-name-resolve = 1
local_infile = 0
max_connections = 150
innodb_buffer_pool_size = 2G        # 物理内存 50%–70%
innodb_log_file_size = 512M
innodb_flush_log_at_trx_commit = 2  # 兼顾性能与安全（崩溃最多丢 1 秒）
innodb_flush_method = O_DIRECT
innodb_file_per_table = 1
table_open_cache = 2000
tmp_table_size = 64M
max_heap_table_size = 64M
slow_query_log = 1
slow_query_log_file = /var/log/mysql/slow.log
long_query_time = 1
sql_mode = STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO
```

加固清单：

```bash
mysql_secure_installation     # 删匿名用户、禁用 root 远程、删 test 库
ss -lntp | grep 3306          # 确认只监听 127.0.0.1
```

云服务器安全组：只放行 **80 / 443**，3306 与 6379 一律不对外开放。

### 5.3 一键优化（后台）

后台 →「数据库优化」：

| 操作 | 说明 |
| --- | --- |
| 一键优化所有表 | `OPTIMIZE TABLE`，回收 InnoDB 碎片、重建索引统计，建议每月低峰执行 |
| 分析表 | `ANALYZE TABLE`，更新索引基数，改善执行计划 |
| 检查表 | `CHECK TABLE`，发现损坏 |
| 修复表 | `REPAIR TABLE`（仅 MyISAM 有效） |
| 更新统计信息 | `FLUSH TABLES` 后刷新 |

页面同时展示每张表的引擎、行数、数据/索引大小、碎片大小与无主键警告。

---

## 六、Redis 缓存

```bash
apt install -y redis-server php-redis
```

`/etc/redis/redis.conf` 关键项：

```ini
bind 127.0.0.1 ::1
protected-mode yes
requirepass 一个32位随机密码
maxmemory 256mb
maxmemory-policy allkeys-lru
save ""                # 纯缓存用途可关闭持久化
```

后台 →「系统设置 → 缓存」：

| 项 | 建议 |
| --- | --- |
| 开启数据缓存 | 是 |
| 缓存驱动 | Redis（未装扩展会自动降级文件） |
| 缓存有效期 | 3600 秒 |
| 整页 HTML 缓存 | 是（内容更新不频繁时） |
| 整页缓存有效期 | 600 秒 |

验证：`redis-cli -a 密码 info stats`，或访问前台页面看响应头 `X-Cache: HIT`。

> 发布/编辑/删除文章、修改设置时系统会自动清理相关缓存；也可在后台点「清空缓存」。

---

## 七、CDN / 静态资源独立域名（省带宽的关键）

目标：让 `assets/`（CSS/JS/图片）与 `uploads/`（附件）从 CDN 域名加载，源站只承担 HTML。

1. **加一条解析**：`static.example.com` CNAME 到 CDN 服务商提供的地址（与主域名分开，避免 Cookie 污染与 HTTP/2 连接数限制）。
2. **CDN 回源**：源站填 `blog.example.com`，回源 Host 保持一致，协议 HTTPS。
3. **缓存规则**：
   - `/assets/*`：缓存 30 天，忽略参数（`?v=` 仅用于刷新）；
   - `/uploads/*`：缓存 30 天；
   - `/*.php`、`/admin/*`、`/oauth/*`：**不缓存**；
   - `/sitemap.xml`、`/rss.xml`：缓存 1 小时。
4. **后台开启**：「系统设置 → 静态资源」勾选「启用静态资源独立域名」，域名填 `https://static.example.com`，按需勾选「附件也走 CDN」。
5. **验证**：查看页面源码，CSS/JS 链接应变为 `https://static.example.com/assets/...`。

Nginx 反代方式（不用第三方 CDN 时的自建方案）：

```nginx
location /assets/ {
    proxy_pass https://static.example.com;
    proxy_set_header Host static.example.com;
    proxy_cache my_cache;
    proxy_cache_valid 200 30d;
}
```

图片响应速度优化清单：

- 上传即压缩（后台设最大宽度 1600px、质量 82、开启 WebP）。
- 列表使用 `loading="lazy"`，首屏大图 `fetchpriority="high"`，固定宽高比避免 CLS。
- CDN 开启图片处理（缩放/格式转换），或使用 `imgproxy` 自建。
- 头像走 Gravatar 镜像或本地缓存，避免跨境慢请求。

---

## 八、HTTPS 与备份

```bash
# 证书
apt install -y certbot python3-certbot-nginx
certbot --nginx -d blog.example.com
systemctl enable --now certbot.timer   # 自动续期

# 备份（每日 3:00）
cat > /etc/cron.d/moyu-backup <<'EOF'
0 3 * * * root /usr/local/bin/moyu-backup.sh >/dev/null 2>&1
EOF

cat > /usr/local/bin/moyu-backup.sh <<'EOF'
#!/bin/bash
D=$(date +%F); B=/backup/moyu
mkdir -p $B
mysqldump --single-transaction --quick -u moyu -p'密码' moyu | gzip > $B/db-$D.sql.gz
tar czf $B/uploads-$D.tar.gz -C /var/www/lanxu-cms uploads
find $B -type f -mtime +14 -delete
EOF
chmod +x /usr/local/bin/moyu-backup.sh
```

恢复：先导入 SQL，再解压 uploads，最后后台「清空缓存」。

---

## 九、上线自检清单

- [ ] 已删除 `/install` 目录，`config/config.php` 权限 640
- [ ] 后台「站点地址」为 https 正式域名，末尾无斜杠
- [ ] 内页、标签、搜索、sitemap.xml、sitemap.html、rss.xml 均可访问
- [ ] 后台开启强制 HTTPS、登录失败锁定、IP 白名单（可选）
- [ ] 上传一张图片，确认 `/uploads/` 可访问且无法执行 PHP
- [ ] 开启缓存后响应头出现 `X-Cache: HIT`，发文后自动失效
- [ ] 后台填写 ICP 与公安备案号，页脚链接可跳转查询网站
- [ ] `/manifest.webmanifest` 与 `/sw.js` 返回 200，手机可「添加到主屏幕」
- [ ] QQ/微信/微博 至少一家登录闭环成功
- [ ] `storage/logs` 无 fatal error，MySQL 慢查询日志无异常
- [ ] 备份脚本已验证可恢复

---

## 十、压力与性能参考

| 场景 | 预期 |
| --- | --- |
| 未开缓存，1 核 2G | 300–600 QPS（PHP-FPM 8 进程） |
| 开启 Redis 对象缓存 | 800–1200 QPS |
| 开启整页 HTML 缓存 | 3000+ QPS（接近静态） |
| 首页 TTFB（命中缓存） | < 15ms |
| 首屏 LCP（4G，图片走 CDN） | < 1.8s |

压测：`ab -n 2000 -c 50 https://blog.example.com/`，关注 `Requests per second` 与 `Time per request`。

---

## 十一、HTTP/3（QUIC）最佳实践

HTTP/3 跑在 UDP 上，握手更少、弱网与移动网络下丢包恢复更快。对博客这类「首屏 HTML + 若干静态资源」的站点，**HTTP/3 + Brotli + 长缓存**通常能把首屏再压 10%–25%。

### 1. 服务器要求
| 项目 | 要求 |
| --- | --- |
| nginx | ≥ 1.25.0（`listen 443 quic`），且编译了支持 QUIC 的 OpenSSL 3.x / quictls |
| 或 | OpenResty ≥ 1.21、Caddy 2（默认自动 HTTP/3）、LiteSpeed（控制台一键开 QUIC） |
| 防火墙 | **放行 UDP 443**（云服务器安全组 + 系统防火墙都要放行，这是最常见的失败原因） |
| 证书 | 有效 TLS 证书（HTTP/3 强制 TLS 1.3） |

### 2. 直接可用的配置
完整配置（含 HSTS、0-RTT、Brotli、静态资源长缓存、伪静态、PHP-FPM、敏感目录 404）见项目内 **`docs/nginx-http3.conf`**，改 4 处（域名、根目录、证书路径、PHP-FPM socket）即可。

核心三行：

```nginx
listen 443 quic reuseport;
http2 on;
add_header Alt-Svc 'h3=":443"; ma=86400; persist=1' always;
```

### 3. 本程序内的配合项
- 后台「⑤ 静态资源 / CDN」→ 勾选 **输出 HTTP/3 提示头（Alt-Svc）**：如果 nginx / CDN 已经在响应头里加了 `Alt-Svc`，这里可以关掉，避免重复。
- 同一分栏勾选 **预加载首屏样式（Link preload）**：程序会在响应头下发 `Link: </assets/css/app.css>; rel=preload; as=style`，HTTP/2 与 HTTP/3 下都能省一次串行等待。
- 静态版本号每次升级自动 +1，配合 `immutable` 长缓存，老访客不会拿到旧 CSS。
- 整页 HTML 缓存命中时响应极快，HTTP/3 的「多路复用 + 0-RTT 恢复」能让回访几乎无握手感。

### 4. 验证
```bash
curl -I --http3 https://blog.example.com          # 期望 HTTP/3 200
curl -I https://blog.example.com | grep -i alt-svc  # 期望 h3=":443"
```
Chrome DevTools → Network → Protocol 列显示 `h3`；或访问 `https://http3check.net/?host=你的域名`。

> 提示：浏览器首次访问仍走 HTTP/2，记住 `Alt-Svc` 后自动升级。用隐身窗或清缓存可重新观察首次行为。

### 5. 用 CDN 时
在 CDN 控制台开启 QUIC / HTTP3 即可，源站继续用 HTTP/2 也能享受边缘 HTTP/3；同时开启 Brotli 与「静态资源 30 天缓存」，并把 `/login`、`/admin/`、`/comment` 排除在缓存之外（否则验证码与登录态会串）。

---

## 十二、伪静态（URL 重写）

后台「② 伪静态 / URL 重写」会根据**当前站点地址**自动生成两份规则（Nginx / Apache），点「复制」粘贴即可，无需手写：

**Nginx**（贴到 `server { }` 内；宝塔：网站 → 设置 → 伪静态）

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

**Apache**（站点根目录 `.htaccess`，需 `mod_rewrite` + `AllowOverride All`）

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteBase /
    RewriteCond %{REQUEST_FILENAME} -f [OR]
    RewriteCond %{REQUEST_FILENAME} -d
    RewriteRule ^ - [L]
    RewriteRule ^ index.php [L]
</IfModule>
```

- **子目录部署**：规则会自动带上 `/blog/` 前缀，不要手动删。
- **不想配服务器**：把开关关掉，前台链接自动变成 `/index.php/post/xxx`，功能完全正常，只是地址长一点。
- **改完没变化**：清一次后台缓存，再强制刷新浏览器；`rewrite_status()` 会缓存 5 分钟，可在该分栏点「重新检测」立即重测。
