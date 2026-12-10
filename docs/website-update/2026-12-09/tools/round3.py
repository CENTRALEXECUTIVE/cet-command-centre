"""Round 3 content: apply review/round3-copy-*.json (writers' structured edits)."""
import glob, json, os, re

HERE = os.path.dirname(os.path.abspath(__file__))
COPY = {}
for f in sorted(glob.glob(os.path.join(HERE, '..', 'review', 'round3-copy-*.json'))):
    for page, spec in json.load(open(f)).items():
        COPY.setdefault(page, {}).update(spec)
MISSES = []

CSS = ('<style id="cet-r3">.info-table{width:100%;border-collapse:collapse;margin:.5rem 0 1rem;font-size:.95rem}'
       '.info-table th,.info-table td{padding:.6rem .75rem;border-bottom:1px solid rgba(255,255,255,.1);text-align:left;vertical-align:top}'
       '.info-table th{font-weight:600;color:#fff;width:38%}.info-table td{color:#e8e6e1}'
       '.content-section ul{list-style:disc;padding-left:1.2rem;margin:.25rem 0 1rem}.content-section li{margin:.3rem 0}'
       '.content-section li::marker{color:#FBBA2A}'
       '.content-section,.content-section p,.content-section li,.content-section strong{color:#e8e6e1}'
       '.content-section h2{color:#fff;font-family:Sora,sans-serif;font-weight:800;line-height:1.15}'
       '.content-section a,.faq-a a,.faq-section p a{color:#FBBA2A;text-decoration:underline;text-underline-offset:3px}'
       '.faq-section p,.faq-section p strong{color:#e8e6e1}'
       '.info-table th a{color:#FBBA2A}'
       '.cet-copy p,.cet-copy li,.cet-copy strong,.cet-copy td{color:#cfcfd6 !important}.cet-copy th,.cet-copy h2{color:#fff !important}'
       '.cet-copy a{color:#FBBA2A !important;text-decoration:underline}.cet-copy ul{list-style:disc;padding-left:1.2rem}</style>')


def _section(h2, inner, alt=False):
    return (f'<section class="content-section{" alt" if alt else ""}">\n  <div class="container">\n'
            f'    <h2 class="sec">{h2}</h2>\n    {inner}\n  </div>\n</section>\n')


def _find_section(h, h2):
    m = re.search(r'<section class="[^"]*">\s*<div class="container">\s*<h2 class="sec">' + re.escape(h2) + r'</h2>.*?</section>\n?', h, re.S)
    return m


def apply(page, h, add_faq):
    spec = COPY.get(page)
    if not spec:
        return h
    if 'id="cet-r3"' not in h:
        h = h.replace('</head>', CSS + '\n</head>', 1)
    for old, new in spec.get('replace', []):
        if h.count(old) == 1:
            h = h.replace(old, new, 1)
        else:
            MISSES.append((page, 'replace', old[:70], h.count(old)))
    for h2 in spec.get('remove_sections', []):
        m = _find_section(h, h2)
        if m:
            h = h[:m.start()] + h[m.end():]
        else:
            MISSES.append((page, 'remove', h2, 0))
    for sec in spec.get('add_sections', []):
        target = sec.get('before_h2')
        m = _find_section(h, target) if target else None
        if target in ('FAQ', 'faq') or (m is None and target):
            fm = re.search(r'<section class="faq-section"', h)
            if fm is None:
                MISSES.append((page, 'add', target, 0)); continue
            pos = fm.start()
        else:
            pos = m.start()
        h = h[:pos] + _section(sec['h2'], sec['html']) + h[pos:]
    for q in spec.get('faq_remove', []):
        m = re.search(r'<div class="faq-item"><button class="faq-q"[^>]*>' + re.escape(q) + r'<span class="faq-plus".*?</div></div>', h, re.S)
        if m:
            h = h[:m.start()] + h[m.end():]
        else:
            MISSES.append((page, 'faq_remove', q, 0))
    for q, a in spec.get('faq_add', []):
        h = add_faq(h, q, a)
    return h
