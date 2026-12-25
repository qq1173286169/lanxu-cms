# 固定链接（文章地址）设置

后台 → 系统设置 → ② 伪静态 / URL 重写 → 固定链接结构。

## 一、四种结构，随便选
| 结构 | 示例 | 适合 |
|---|---|---|
| 文章名 `postname`（默认） | `/post/hello-world` | 一般博客，关键词在 URL 里，SEO 最友好 |
| 纯数字 `numeric` | `/post/42` | 最短；改标题/改别名都不会导致链接失效 |
| ID + 文章名 `id_slug` | `/post/42-hello-world` | 兼顾稳定与可读 |
| 日期 + 文章名 `date` | `/post/2026/12/hello-world` | 老博客/新闻站风格 |

## 二、后缀
- 无后缀（默认）：`/post/hello-world`
- `.html`：`/post/hello-world.html`
- `.htm`：`/post/hello-world.htm`

页面、产品页也会用同一个后缀；分类、标签、归档、搜索地址不受影响。

## 三、要不要改服务器规则？
**不用。** 后台给出的 Nginx / Apache 规则是「凡是文件不存在就交给 index.php」，属于通用写法，切换结构或后缀都不需要重新粘贴。

Nginx 关键一行：
```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

## 四、老链接怎么办
系统自动 301：比如从「文章名」切到「纯数字」，访问 `/post/hello-world` 会 301 到 `/post/42`；`/post/42` 访问 `.htm` 会自动跳到 `.html`。搜索引擎会把权重合并到新地址，不会掉收录。

## 五、注意
- 切换后建议在后台点一次「清空缓存」，让列表页链接立即刷新。
- sitemap.xml / sitemap.html / RSS 会自动使用新地址。
- 文章别名为空的历史文章会用 `post-{ID}` 兜底，不会生成 `/post/6-` 这类坏链接。
- 中文别名会被自动百分号编码，canonical 与 sitemap 里都是编码后的标准地址。
