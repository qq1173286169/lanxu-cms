#!/usr/bin/env python3
# 生成 assets/css/app.min.css 与 assets/js/app.min.js
# 依赖：Python 3；压缩 JS 需要 Node.js（npx 会自动下载 terser）
import re, subprocess, pathlib, sys
root = pathlib.Path(__file__).resolve().parent.parent
ver = re.search(r"APP_VERSION', '([^']+)'", (root/'app/bootstrap.php').read_text(encoding='utf-8')).group(1)
css = (root/'assets/css/app.css').read_text(encoding='utf-8')
css = re.sub(r'/\*(?!\!)[\s\S]*?\*/', '', css)
out, buf, quote = [], '', None
i = 0
while i < len(css):
    ch = css[i]
    if quote:
        buf += ch
        if ch == '\\' and i+1 < len(css):
            buf += css[i+1]; i += 2; continue
        if ch == quote: quote = None
    else:
        if ch in "'\"": quote = ch; buf += ch
        elif ch in '{}:;,>~':
            out.append(buf.rstrip()); buf = ''; out.append(ch)
        else: buf += ch
    i += 1
out.append(buf)
css = ''.join(out)
css = re.sub(r'\s+', ' ', css)
css = re.sub(r'\s*([{}:;,>~])\s*', r'\1', css)
css = re.sub(r';}', '}', css)
banner = '/*! Lanxu CMS v' + ver + ' | (c) 2026 陈雄博客 cxle.cn | 未经授权禁止复制、镜像或二次分发 */\n'
(root/'assets/css/app.min.css').write_text(banner + css.strip() + '\n', encoding='utf-8')
print('css', len(css))
for name in ('app.js', 'chat-widget.js'):
    src = root/'assets/js'/name
    minjs = src.with_name(src.stem + '.min.js')
    cmd = ['npx','--yes','terser',str(src),'--compress','--mangle','--comments','/^!/','-o',str(minjs)]
    try:
        subprocess.run(cmd, check=True)
    except Exception as e:
        print('terser failed:', e); sys.exit(1)
    text = minjs.read_text(encoding='utf-8')
    minjs.write_text('/*! Lanxu CMS v' + ver + ' | (c) 2026 陈雄博客 cxle.cn | 未经授权禁止复制、镜像或二次分发 */\n' + text, encoding='utf-8')
    print(name, len(text))
