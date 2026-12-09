"""Turn the recovered preview pages (artifact W1cNj5QS7zdLLmGTvZHW2D, version 3) back into
upload-ready HTML: undo every preview-only change (green bar, loader-hiding style, local
.html links, relative asset paths, home.html, stripped GTM/Livewire/Flux scripts) using the
raw live page in original/ for the scripts. Writes updated/."""
import re, pathlib, json
ROOT = pathlib.Path(__file__).resolve().parents[1]
SITE = 'https://centralexecutivetransfers.co.uk'
PREV, ORIG, OUT = ROOT / 'recovered-preview', ROOT / 'original', ROOT / 'updated'
OUT.mkdir(exist_ok=True)
pages = sorted(p.stem for p in PREV.glob('*.html'))
slug_of = {p: ('index' if p == 'home' else p) for p in pages}
known = set(slug_of.values()) | {'airport-transfer-company-sheffield', 'vip-chauffeur-sheffield', 'corporate-chauffeur-sheffield'}

SCRIPT_RX = [
    ('gtm_head', re.compile(r'<!-- Google Tag Manager -->\s*<script>\s*\(function\(w,d,s,l,i\).*?</script>\s*<!-- End Google Tag Manager -->', re.S)),
    ('gtm_body', re.compile(r'<!-- Google Tag Manager \(noscript\) -->\s*<noscript><iframe[^>]*googletagmanager.*?</noscript>\s*<!-- End Google Tag Manager \(noscript\) -->', re.S)),
    ('flux', re.compile(r'<script[^>]*flux[^>]*>.*?</script>', re.S | re.I)),
    ('livewire', re.compile(r'<script[^>]*livewire[^>]*>.*?</script>', re.S | re.I)),
]

def restore(prev_html, orig_html):
    h = prev_html
    # 1. preview bar + loader style
    h = re.sub(r'<div style="position:sticky;top:0;z-index:99999;.*?</div>', '', h, count=1, flags=re.S)
    h = h.replace('<style>#navigation-loader{display:none!important}</style>', '')
    # 2. local page links -> real URLs
    def link(m):
        slug, frag = m.group(1), m.group(2) or ''
        if slug == 'home':
            return f'href="/{frag}"' if frag else 'href="/"'
        return f'href="/{slug}{frag}"' if slug in known else m.group(0)
    h = re.sub(r'href="([a-z0-9-]+)\.html(#[^"]*)?"', link, h)
    # 3. relative assets -> root
    h = re.sub(r'(src|href)="((?:assets|build)/[^"]+|favicon[^"]*|apple-touch-icon\.png|site\.webmanifest|web-app-manifest[^"]*)"', r'\1="/\2"', h)
    h = re.sub(r'(src|href)="/build/', r'\1="' + SITE + '/build/', h)
    # 4. absolute where it must be: canonical, og/twitter URLs, JSON-LD
    h = re.sub(r'(<link rel="canonical" href=")/', r'\1' + SITE + '/', h)
    h = re.sub(r'(<meta (?:property|name)="(?:og|twitter):(?:url|image)" content=")/', r'\1' + SITE + '/', h)
    def ld(m):
        return re.sub(r'":\s*"/', '": "' + SITE + '/', m.group(0))
    h = re.sub(r'<script type="application/ld\+json">.*?</script>', ld, h, flags=re.S)
    # 5. put back the scripts the preview stripped, where the live page has them
    for name, rx in SCRIPT_RX:
        m = rx.search(orig_html)
        if not m or rx.search(h):
            continue
        block = m.group(0)
        if name == 'gtm_head':
            pair = re.compile(r'<!-- Google Tag Manager -->\s*<!-- End Google Tag Manager -->')
            h = pair.sub(lambda x: block, h, count=1) if pair.search(h) else h.replace('<head>', '<head>\n' + block, 1)
        elif name == 'gtm_body':
            pair = re.compile(r'<!-- Google Tag Manager \(noscript\) -->\s*<!-- End Google Tag Manager \(noscript\) -->')
            if pair.search(h):
                h = pair.sub(lambda x: block, h, count=1)
            else:
                h = re.sub(r'(</header>)', lambda x: x.group(1) + '\n' + block, h, count=1) if '</header>' in h else h.replace('</body>', block + '\n</body>', 1)
        elif name == 'flux' and '</footer>' in h:
            h = h.replace('</footer>', '</footer>\n' + block, 1)
        else:
            h = h.replace('</body>', block + '\n</body>', 1)
    # Links the live page writes with the full domain go back to that form (less noise
    # for the web person comparing files; both work the same).
    def absolute(m):
        path = m.group(2)
        if f'{m.group(1)}="{path}"' in orig_html:
            return m.group(0)
        return f'{m.group(1)}="{SITE}{path}"' if f'{m.group(1)}="{SITE}{path}"' in orig_html else m.group(0)
    h = re.sub(r'(href|src)="(/[^"]*)"', absolute, h)
    # gtag.js loader (homepage, booking, gallery use GA4 directly, not GTM)
    m = re.search(r'<script async src="https://www\.googletagmanager\.com/gtag/js\?id=[^"]+"></script>', orig_html)
    if m and m.group(0) not in h:
        i = h.find('window.dataLayer')
        j = h.rfind('<script', 0, i) if i > 0 else -1
        h = h[:j] + m.group(0) + '\n    ' + h[j:] if j > 0 else h.replace('</head>', m.group(0) + '\n</head>', 1)
    return h

report = {}
for p in pages:
    slug = slug_of[p]
    orig = (ORIG / f'{slug}.html').read_text(encoding='utf-8')
    out = restore((PREV / f'{p}.html').read_text(encoding='utf-8'), orig)
    (OUT / f'{slug}.html').write_text(out, encoding='utf-8')
    left = re.findall(r'href="[a-z0-9-]+\.html|home\.html|position:sticky;top:0;z-index:99999|src="(?:assets|build)/', out)
    report[slug] = {'leftovers': len(left), 'gtm': ('googletagmanager' in out) == ('googletagmanager' in orig), 'livewire': 'livewire' in out}
print(json.dumps({k: v for k, v in report.items() if v['leftovers'] or not v['gtm']}, indent=1) or 'ok')
print(len(report), 'pages restored')
