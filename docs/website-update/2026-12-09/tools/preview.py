"""Build a browsable preview (new vs live) of updated/ into a folder for publishing.
Usage: python3 tools/preview.py OUTDIR
Each page gets a thin bar (switch page / flip to live). Links become local, assets come
from the pushed website backup, GTM/Livewire/Flux are stripped (they need the real site)."""
import re, sys, shutil, pathlib, json

ROOT = pathlib.Path(__file__).resolve().parents[1]
BK = ROOT.parents[1] / 'website-backup/2026-12-07/centralexecutivetransfers.co.uk'
OUT = pathlib.Path(sys.argv[1])
OUT.mkdir(parents=True, exist_ok=True)
pages = sorted(p.stem for p in (ROOT / 'updated').glob('*.html'))
for d in ['assets', 'build']:
    shutil.copytree(BK / d, OUT / d, dirs_exist_ok=True)
shutil.copytree(ROOT / 'files' / 'assets', OUT / 'assets', dirs_exist_ok=True)  # new small images
for f in (ROOT / 'files').iterdir():
    if f.suffix in ('.png', '.ico', '.svg'):
        shutil.copy(f, OUT / f.name)
# Livewire (with Alpine) and Flux, served locally so x-show/x-data work as on the real site
(OUT / 'vendor/livewire').mkdir(parents=True, exist_ok=True); (OUT / 'flux').mkdir(exist_ok=True)
shutil.copy(BK / 'vendor/livewire/livewire.min.js?id=a9012fca', OUT / 'vendor/livewire/livewire.min.js')
shutil.copy(BK / 'flux/flux.min.js?id=a81ab97b', OUT / 'flux/flux.min.js')
js = OUT / 'build/assets/app-kBlbfp2O.js'
if js.exists():
    js.write_text(js.read_text(encoding='utf-8').replace('�', '\\uFFFD'), encoding='utf-8')
name = lambda p: 'Home' if p == 'index' else p.replace('-', ' ').title()
fn = lambda p, live: ('live-' if live else '') + ('home' if p == 'index' else p) + '.html'


def bar(page, live):
    opts = ''.join(f'<option value="{fn(p, live)}"{" selected" if p == page else ""}>{name(p)}</option>' for p in pages)
    other = (fn(page, False), 'See the NEW page') if live else (fn(page, True), 'See the current live page')
    col = '#8a4b00' if live else '#1f7a44'
    label = 'CURRENT live version' if live else 'NEW version (not live yet)'
    return (f'<div id="cet-preview-bar" style="position:sticky;top:0;z-index:99999;display:flex;gap:10px;align-items:center;flex-wrap:wrap;'
            f'padding:8px 12px;background:{col};color:#fff;font:600 14px/1.3 system-ui,sans-serif"><a href="start.html" style="color:#fff">&#8592; All pages</a>'
            f'<span>{label}</span><select onchange="location.href=this.value" style="font:inherit;padding:3px 6px;border-radius:6px;max-width:55vw">{opts}</select>'
            f'<a href="{other[0]}" style="color:#fff;text-decoration:underline;margin-left:auto">{other[1]}</a></div>')


def localise(h, page, live):
    h = h.replace('https://centralexecutivetransfers.co.uk/', '/')
    h = re.sub(r'<script[^>]*googletagmanager[^>]*>.*?</script>', '', h, flags=re.S | re.I)
    h = re.sub(r'src="/vendor/livewire/livewire\.min\.js\?id=[^"]*"', 'src="vendor/livewire/livewire.min.js"', h)
    h = re.sub(r'src="/flux/flux\.min\.js\?id=[^"]*"', 'src="flux/flux.min.js"', h)
    h = re.sub(r'<script>\s*\(function\(w,d,s,l,i\).*?</script>', '', h, flags=re.S)
    h = re.sub(r'<noscript><iframe[^>]*googletagmanager.*?</noscript>', '', h, flags=re.S)
    h = h.replace('https://centralexecutivetransfers.co.uk/assets/icons/', '/assets/icons/')
    h = re.sub(r'(?<=[" ,])/assets/(images|icons)/', r'assets/\1/', h)  # srcset paths too
    h = re.sub(r'(src|href)="/((?:assets|build)/[^"]+|favicon[^"]*|apple-touch-icon\.png|web-app-manifest[^"]*)"', r'\1="\2"', h)

    def link(m):
        slug, frag = (m.group(1) or 'index'), (m.group(2) or '')
        return f'href="{fn(slug, live)}{frag}"' if slug in pages else m.group(0)
    h = re.sub(r'href="/([a-z0-9-]*)(#[^"]*)?"', link, h)
    h = h.replace('</head>', '<style>#navigation-loader{display:none!important}</style></head>', 1)
    return re.sub(r'(<body[^>]*>)', lambda m: m.group(1) + bar(page, live), h, count=1)


for p in pages:
    (OUT / fn(p, False)).write_text(localise((ROOT / 'updated' / f'{p}.html').read_text(encoding='utf-8'), p, False), encoding='utf-8')
    (OUT / fn(p, True)).write_text(localise((ROOT / 'original' / f'{p}.html').read_text(encoding='utf-8'), p, True), encoding='utf-8')

changes = json.loads((ROOT / 'changes.json').read_text()) if (ROOT / 'changes.json').exists() else {}
rows = ''.join(
    f'<li><span class="nm">{name(p)}</span><span class="note">{changes.get(p, "")}</span>'
    f'<span class="act"><a class="new" href="{fn(p, False)}">New</a><a href="{fn(p, True)}">Live now</a></span></li>' for p in
    ['index', 'airport-transfers-sheffield', 'rotherham-airport-transfers', 'doncaster-airport-transfers', 'barnsley-airport-transfers',
     'chesterfield-airport-transfers'] + [x for x in pages if x not in ('index', 'airport-transfers-sheffield') and not x.endswith('-airport-transfers') or x.startswith('sheffield-to-')]
    if p in pages)
(OUT / 'start.html').write_text(f'''<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Website Update Preview</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
<style>
:root{{--bg:#f6f5f2;--ink:#141414;--mute:#5d5a52;--line:#e2ded4;--card:#fff;--gold:#FBBA2A;--goldink:#7a5600}}
@media (prefers-color-scheme:dark){{:root:not([data-theme="light"]){{--bg:#0f0f0f;--ink:#f3f1ec;--mute:#a7a296;--line:#2a2824;--card:#181715;--goldink:#FBBA2A}}}}
:root[data-theme="dark"]{{--bg:#0f0f0f;--ink:#f3f1ec;--mute:#a7a296;--line:#2a2824;--card:#181715;--goldink:#FBBA2A}}
:root[data-theme="light"]{{--bg:#f6f5f2;--ink:#141414;--mute:#5d5a52;--line:#e2ded4;--card:#fff;--goldink:#7a5600}}
*{{box-sizing:border-box}}body{{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 Inter,system-ui,sans-serif}}
main{{max-width:780px;margin:0 auto;padding:28px 16px 60px}}h1{{font-size:26px;margin:0 0 6px;text-wrap:balance}}h1 b{{color:var(--goldink)}}
p{{color:var(--mute);margin:0 0 18px;max-width:64ch}}
ul{{list-style:none;padding:0;margin:0;background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden}}
li{{display:grid;grid-template-columns:1fr auto;gap:2px 10px;align-items:center;padding:11px 14px;border-top:1px solid var(--line)}}li:first-child{{border-top:0}}
.nm{{font-weight:600}}.note{{grid-column:1;font-size:13px;color:var(--mute)}}.act{{grid-row:1/span 2;grid-column:2;display:flex;gap:6px}}
.act a{{font-size:14px;font-weight:600;padding:5px 12px;border-radius:8px;border:1px solid var(--line);color:var(--ink);text-decoration:none}}
.act a.new{{background:var(--gold);border-color:var(--gold);color:#141414}}a:focus-visible{{outline:2px solid var(--gold);outline-offset:2px}}
</style></head><body><main>
<h1>Website update: <b>check before upload</b></h1>
<p>Version 6 (9 Dec): every page reworked to meet SEO standards. Airport pages get an at-a-glance table (distance, drive time, terminals, fares for each vehicle) with wrong facts fixed; town pages get their own fares and pickup areas; service pages get fares and vehicle guides. Still short and skimmable. Plus everything from version 5: design, readability, compliance and the cookie bar. Use the bar at the top of each page to switch page or flip to the live version.</p>
<ul>{rows}</ul>
<p style="font-size:14px;margin-top:16px">The booking form inside the pages isn't shown in this preview. The green bar at the top is only part of this preview. Three retired pages (airport transfer company, VIP chauffeur, corporate chauffeur) redirect to their replacements.</p>
</main></body></html>''', encoding='utf-8')
print('preview built:', OUT)
