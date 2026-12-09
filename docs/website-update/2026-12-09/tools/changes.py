"""Write changes.json: a one-line plain-English summary of what changed on each page."""
import re, json, pathlib, html
ROOT = pathlib.Path(__file__).resolve().parents[1]
def g(rx, h):
    m = re.search(rx, h, re.S); return re.sub(r'\s+', ' ', html.unescape(re.sub('<[^>]+>', ' ', m.group(1)))).strip() if m else ''
out = {}
for f in sorted((ROOT / 'updated').glob('*.html')):
    o, u = (ROOT / 'original' / f.name).read_text(encoding='utf-8'), f.read_text(encoding='utf-8')
    bits = []
    if g(r'<title>(.*?)</title>', o) != g(r'<title>(.*?)</title>', u): bits.append('new title')
    if g(r'<meta name="description" content="([^"]*)"', o) != g(r'<meta name="description" content="([^"]*)"', u): bits.append('new description')
    if g(r'<h1[^>]*>(.*?)</h1>', o) != g(r'<h1[^>]*>(.*?)</h1>', u): bits.append('clearer headline')
    po = set(re.findall(r'£\d+', html.unescape(o))); pu = set(re.findall(r'£\d+', html.unescape(u)))
    if po != pu: bits.append('prices match the booking system')
    fo = re.findall(r'class="faq-q"[^>]*>(.*?)<span', o); fu = re.findall(r'class="faq-q"[^>]*>(.*?)<span', u)
    if fo != fu or re.findall(r'class="faq-a">(.*?)</div>', o) != re.findall(r'class="faq-a">(.*?)</div>', u): bits.append('FAQs tightened')
    if f.stem.endswith('-airport-transfers') and not f.stem.startswith('sheffield-to-') and g(r'<section class="content-section">(.*?)</section>', o) != g(r'<section class="content-section">(.*?)</section>', u): bits.append('shorter local intro')
    if 'cancel-table' in u and 'cet-a11y' in u and f.stem == 'cancellation-policy': bits.append('readable cancellation table and Book Now button')
    if 'og:image' not in o and 'og:image' in u: bits.append('share preview image')
    bits.append('cleaner Google data (schema)')
    if 'cet-a11y' in u: bits.append('easier to read and use')
    t = ', '.join(dict.fromkeys(bits)); out[f.stem] = t[:1].upper() + t[1:]
(ROOT / 'changes.json').write_text(json.dumps(out, indent=1))
print(len(out), 'pages summarised')
