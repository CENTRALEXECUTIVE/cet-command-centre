"""Automatic checks on updated/ (run after every change). Prints problems, or NONE."""
import re, json, pathlib, html
ROOT = pathlib.Path(__file__).resolve().parents[1]
SITE = 'https://centralexecutivetransfers.co.uk'
RETIRED = ['airport-transfer-company-sheffield', 'vip-chauffeur-sheffield', 'corporate-chauffeur-sheffield']
probs, titles, descs = [], {}, {}
def txt(s): return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', '', s))).strip()
for f in sorted((ROOT / 'updated').glob('*.html')):
    p, h = f.stem, f.read_text(encoding='utf-8')
    o = (ROOT / 'original' / f.name).read_text(encoding='utf-8')
    t = re.findall(r'<title>\s*(.*?)\s*</title>', h, re.S)
    d = re.findall(r'<meta name="description" content="([^"]*)"', h)
    if len(t) != 1: probs.append(f'{p}: {len(t)} titles')
    else:
        titles.setdefault(txt(t[0]), []).append(p)
        if len(html.unescape(t[0])) > 60: probs.append(f'{p}: title {len(html.unescape(t[0]))} chars')
    if len(d) != 1: probs.append(f'{p}: {len(d)} meta descriptions')
    else:
        descs.setdefault(d[0], []).append(p)
        if not 70 <= len(html.unescape(d[0])) <= 160: probs.append(f'{p}: description {len(html.unescape(d[0]))} chars')
    can = re.findall(r'<link rel="canonical" href="([^"]+)"', h)
    want = SITE + '/' if p == 'index' else f'{SITE}/{p}'
    if can != [want] and can != [want.rstrip('/')]: probs.append(f'{p}: canonical {can}')
    h1 = re.findall(r'<h1[\s>].*?</h1>', h, re.S)
    if len(h1) != 1: probs.append(f'{p}: {len(h1)} H1s')
    elif re.search(r'[a-z]<span', h1[0]): probs.append(f'{p}: H1 words joined before <span>')
    for r in RETIRED:
        if f'/{r}"' in h: probs.append(f'{p}: links to retired /{r}')
    if re.search(r'href="[a-z0-9-]+\.html|home\.html|position:sticky;top:0;z-index:99999', h): probs.append(f'{p}: preview leftovers')
    for m in re.findall(r'<script type="application/ld\+json">(.*?)</script>', h, re.S):
        try: j = json.loads(m)
        except Exception as e: probs.append(f'{p}: invalid JSON-LD ({e})'); continue
        s = json.dumps(j)
        if 'aggregateRating' in s: probs.append(f'{p}: aggregateRating in schema')
        if '7405172435' in s: probs.append(f'{p}: mobile number in schema')
        if 'streetAddress' in s: probs.append(f'{p}: street address in schema')
        if '"telephone"' in s and '+441143998242' not in s: probs.append(f'{p}: schema phone not office')
        if j.get('@type') == 'FAQPage':
            vis = [(txt(q), txt(a)) for q, a in re.findall(r'<button class="faq-q"[^>]*>(.*?)<span class="faq-plus"[^>]*>\+</span></button><div class="faq-a">(.*?)</div>', h, re.S)]
            sch = [(txt(x['name']), txt(x['acceptedAnswer']['text'])) for x in j.get('mainEntity', [])]
            if vis != sch: probs.append(f'{p}: FAQ schema != visible FAQs ({len(sch)} vs {len(vis)})')
    if h.count('application/ld+json') and h.count('"FAQPage"') > 1: probs.append(f'{p}: more than one FAQPage block')
    for tag in ['googletagmanager', 'livewire', 'wa.me/447405172435', 'tel:+441143998242']:
        if tag in o and tag not in h: probs.append(f'{p}: lost {tag}')
    if '5.0' in txt(o) and '5.0' not in txt(h): probs.append(f'{p}: visible rating removed')
    for b in ['£100,', '£100 ', 'no surcharges, ever']:
        if b in txt(h): probs.append(f'{p}: stale text "{b.strip()}"')
for k, v in titles.items():
    if len(v) > 1: probs.append(f'duplicate title {v}')
for k, v in descs.items():
    if len(v) > 1: probs.append(f'duplicate description {v}')
print(f"pages checked: {len(list((ROOT / 'updated').glob('*.html')))}")
print('problems:', 'NONE' if not probs else '\n - ' + '\n - '.join(probs))
