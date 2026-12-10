"""Second pass on updated/ after restore.py: the fixes agreed from the specialist
reviews in review/. Idempotent (safe to run twice). Run: restore.py, improve.py, check.py."""
import re, json, pathlib, html

ROOT = pathlib.Path(__file__).resolve().parents[1]
SITE = 'https://centralexecutivetransfers.co.uk'
OUT = ROOT / 'updated'
BUSINESS_ID = SITE + '/#business'
TOWNS = ['Sheffield', 'Rotherham', 'Barnsley', 'Doncaster', 'Chesterfield']
HUBS = {'airport-transfers-sheffield', 'executive-chauffeur-sheffield', 'corporate-travel-sheffield', 'open-account'}
PROVIDER = {'@type': 'LimousineService', '@id': BUSINESS_ID, 'name': 'Central Executive Transfers',
            'url': SITE + '/', 'telephone': '+441143998242'}
HOME_GRAPH = {
    '@context': 'https://schema.org',
    '@graph': [
        {
            '@type': 'LimousineService',
            '@id': BUSINESS_ID,
            'name': 'Central Executive Transfers',
            'legalName': 'Central Executive Transfers Ltd',
            'url': SITE + '/',
            'telephone': '+441143998242',
            'email': 'admin@centralexecutivetransfers.co.uk',
            'image': SITE + '/assets/images/home_page/hero-airport-night.webp',
            'logo': SITE + '/favicon-192x192.png',
            'priceRange': '££',
            'description': 'Executive chauffeur and fixed-price airport transfers from Sheffield. Enhanced DBS-checked drivers licensed by Sheffield City Council, flight tracking and one hour free waiting at the airport, 24 hours a day.',
            'address': {'@type': 'PostalAddress', 'addressLocality': 'Sheffield', 'addressRegion': 'South Yorkshire', 'addressCountry': 'GB'},
            'areaServed': [{'@type': 'City', 'name': t} for t in TOWNS],
            'contactPoint': {'@type': 'ContactPoint', 'telephone': '+441143998242', 'contactType': 'reservations', 'areaServed': 'GB', 'availableLanguage': 'English'},
            'openingHoursSpecification': {'@type': 'OpeningHoursSpecification',
                                          'dayOfWeek': ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                                          'opens': '00:00', 'closes': '23:59'},
        },
        {'@type': 'WebSite', '@id': SITE + '/#website', 'url': SITE + '/', 'name': 'Central Executive Transfers',
         'publisher': {'@id': BUSINESS_ID}, 'inLanguage': 'en-GB'},
    ],
}


def ld_blocks(h):
    return list(re.finditer(r'<script type="application/ld\+json">\s*(.*?)\s*</script>', h, re.S))


def put_ld(obj):
    return '<script type="application/ld+json">\n' + json.dumps(obj, ensure_ascii=False) + '\n</script>'


def fix_schema(page, h):
    out, last = [], 0
    have_crumb = False
    for m in ld_blocks(h):
        try:
            j = json.loads(m.group(1))
        except Exception:
            continue
        t = j.get('@type')
        if page == 'index' and (t in ('LocalBusiness', 'LimousineService') or '@graph' in j):
            sameas = j.get('sameAs') or next((n.get('sameAs') for n in j.get('@graph', []) if n.get('sameAs')), None)
            g = json.loads(json.dumps(HOME_GRAPH))
            if sameas:
                g['@graph'][0]['sameAs'] = sameas
            j = g
        elif t == 'Service':
            j['provider'] = PROVIDER
            canon = SITE + ('/' if page == 'index' else '/' + page)
            j['@id'] = canon + '#service'
            if page in HUBS:
                j['areaServed'] = [{'@type': 'City', 'name': x} for x in TOWNS]
        elif t == 'BreadcrumbList':
            have_crumb = True
            items = j.get('itemListElement', [])
            seen, clean = set(), []
            for it in items:
                url = it.get('item', '')
                if url.rstrip('/') == SITE:
                    url = SITE + '/'
                if url in seen:
                    clean[-1]['name'] = it.get('name', clean[-1]['name'])  # keep the more specific label
                    continue
                seen.add(url)
                clean.append({'@type': 'ListItem', 'name': it.get('name'), 'item': url})
            for i, it in enumerate(clean, 1):
                it['position'] = i
            j['itemListElement'] = [{'@type': 'ListItem', 'position': it['position'], 'name': it['name'], 'item': it['item']} for it in clean]
        out.append(h[last:m.start()] + put_ld(j))
        last = m.end()
    h = ''.join(out) + h[last:]
    if page == 'open-account' and not have_crumb:
        crumb = {'@context': 'https://schema.org', '@type': 'BreadcrumbList', 'itemListElement': [
            {'@type': 'ListItem', 'position': 1, 'name': 'Home', 'item': SITE + '/'},
            {'@type': 'ListItem', 'position': 2, 'name': 'Business Accounts', 'item': SITE + '/open-account'}]}
        h = h.replace('</head>', put_ld(crumb) + '\n</head>', 1)
    return h


def hero_image(h):
    m = re.search(r'<div class="hero-bg"><img src="([^"]+)"', h) or re.search(r'<img[^>]+fetchpriority="high"[^>]*src="([^"]+)"', h) \
        or re.search(r'<img src="([^"]+)"[^>]*fetchpriority="high"', h)
    src = m.group(1) if m else '/assets/images/hero-1.jpg'
    if not re.fullmatch(r'[\w:/.\-]+', src):  # an Alpine template expression, not a file
        src = '/assets/images/hero-1.jpg'
    return src if src.startswith('http') else SITE + src


def fix_head(page, h):
    # favicon.svg alongside the .ico
    if 'href="/favicon.svg"' not in h:
        h = re.sub(r'(<link rel="icon" href="/favicon\.ico"[^>]*>)', r'\1\n<link rel="icon" type="image/svg+xml" href="/favicon.svg" />', h, count=1)
    # one Google Fonts request (the Inter-only one is covered by the Sora+Inter one)
    if 'family=Sora' in h:
        h = re.sub(r'<link rel="preconnect" href="https://fonts\.googleapis\.com"/>\s*<link rel="preconnect" href="https://fonts\.gstatic\.com" crossorigin/>\s*'
                   r'<link href="https://fonts\.googleapis\.com/css2\?family=Inter:[^"]+" rel="stylesheet"/>\s*', '', h, count=1)
    title = html.unescape(re.search(r'<title>\s*(.*?)\s*</title>', h, re.S).group(1))
    desc = html.unescape(re.search(r'<meta name="description" content="([^"]*)"', h).group(1))
    if page == 'index':
        # home URL in one form everywhere (the sitemap has the trailing slash)
        h = re.sub(r'(<link rel="canonical" href="|<meta property="og:url" content=")' + re.escape(SITE) + '"', lambda m: m.group(1) + SITE + '/"', h)
    canon = re.search(r'<link rel="canonical" href="([^"]+)"', h).group(1)
    esc = lambda s: html.escape(s, quote=True)
    img = hero_image(h)
    tags = []
    if page == 'index' and 'name="robots"' not in h:
        tags.append('<meta name="robots" content="index, follow, max-image-preview:large">')
    if 'property="og:type"' not in h:
        tags.append('<meta property="og:type" content="website">')
    if 'property="og:title"' not in h:
        tags.append(f'<meta property="og:title" content="{esc(title)}">')
    if 'property="og:description"' not in h:
        tags.append(f'<meta property="og:description" content="{esc(desc)}">')
    if 'property="og:url"' not in h:
        tags.append(f'<meta property="og:url" content="{canon}">')
    if 'property="og:image"' not in h:
        tags.append(f'<meta property="og:image" content="{img}">')
    if 'property="og:site_name"' not in h:
        tags.append('<meta property="og:site_name" content="Central Executive Transfers">')
    if 'property="og:locale"' not in h:
        tags.append('<meta property="og:locale" content="en_GB">')
    if 'name="twitter:card"' not in h:
        tags.append('<meta name="twitter:card" content="summary_large_image">')
    if 'name="twitter:title"' not in h:
        tags.append(f'<meta name="twitter:title" content="{esc(title)}">')
    if 'name="twitter:image"' not in h:
        tags.append(f'<meta name="twitter:image" content="{img}">')
    if tags:
        h = h.replace('<link rel="canonical"', '\n'.join(tags) + '\n<link rel="canonical"', 1)
    h = re.sub(r'<meta property="og:title" content="[^"]*"\s*/?>', f'<meta property="og:title" content="{esc(title)}">', h)
    h = re.sub(r'<meta property="og:description" content="[^"]*"\s*/?>', f'<meta property="og:description" content="{esc(desc)}">', h)
    # twitter tags that kept the OLD wording follow the page's own og/title
    h = re.sub(r'<meta name="twitter:title" content="[^"]*">', f'<meta name="twitter:title" content="{esc(title)}">', h)
    h = re.sub(r'<meta name="twitter:description" content="[^"]*">', f'<meta name="twitter:description" content="{esc(desc)}">', h)
    # social image: a real photo, not the tiny logo
    h = h.replace(f'content="{SITE}/assets/images/logo.png"', f'content="{img}"')
    h = h.replace('<meta property="og:image:secure_url" content="/assets/images/logo.png">', f'<meta property="og:image:secure_url" content="{img}">')
    return h


def fix_body(page, h):
    if page == 'index':
        # hero is the LCP image: load it first; below-the-fold images load lazily
        h = h.replace('<div class="hero-bg"><img src="/assets/images/home_page/hero-airport-night.webp" alt="Executive chauffeur airport transfers Sheffield" width="1600" height="1066" decoding="async">',
                      '<div class="hero-bg"><img src="/assets/images/home_page/hero-airport-night.webp" alt="Executive chauffeur airport transfers Sheffield" width="1600" height="1066" decoding="async" fetchpriority="high">')
        h = re.sub(r'(<div class="fleet-img"><img [^>]*?)( decoding="async")(>)', lambda m: m.group(1) + m.group(2) + ('' if 'loading=' in m.group(1) else ' loading="lazy"') + m.group(3), h)
        h = re.sub(r'(<img src="https://centralexecutivetransfers\.co\.uk/assets/icons/WhatsApp\.svg\.webp"(?![^>]*loading=)[^>]*?)(\s*/?>)', r'\1 loading="lazy"\2', h)
    if page == 'index':
        # the page's own "Ready when you are." block sat straight above the footer's
        # "Ready to travel in comfort?" block: keep one (the footer's, shared by all pages)
        h = re.sub(r'\s*<section class="cta alt">\s*<div class="wrap">\s*<h2 class="sec-h"[^>]*>Ready when you are\.</h2>.*?</section>', '', h, count=1, flags=re.S)
    if page == 'gallery':
        h = re.sub(r'(<h1 [^>]*>Our Executive Fleet) (?:&|&amp;) Luxury Transfer Gallery</h1>', r'\1 &amp; Gallery</h1>', h)
        h = h.replace('<h3>Ready to travel in comfort?</h3>', '<h2 class="h3">Ready to travel in comfort?</h2>')
        h = re.sub(r'loading="eager"(\s+decoding="async")?\s+fetchpriority="high"', lambda m: 'loading="lazy"' + (m.group(1) or ''), h)
    # Accessibility (review/accessibility-expert.md)
    a11y_css = ('<style id="cet-a11y">.content-section p a{text-decoration:underline;text-underline-offset:3px}'
                'a:focus-visible,button:focus-visible{outline:2px solid #FBBA2A;outline-offset:2px}</style>')
    if 'id="cet-a11y"' not in h:
        h = h.replace('</head>', a11y_css + '\n</head>', 1)
    h = h.replace('<span class="faq-plus">+</span>', '<span class="faq-plus" aria-hidden="true">+</span>')
    if page == 'airport-transfers-sheffield' and '<caption' not in h:
        h = re.sub(r'<p>(Fixed fares \(Executive, from Sheffield\)[^<]*)</p>\s*(<table[^>]*>)', r'\2<caption style="text-align:left;caption-side:top;padding:0 0 .5rem;color:#e8e6e1">\1</caption>', h, count=1)
        h = re.sub(r'<tr><td style="([^"]*)"><a ', r'<tr><th scope="row" style="\1;text-align:left;font-weight:400"><a ', h)
        h = re.sub(r'(<th scope="row"[^>]*>.*?</a>)</td>', r'\1</th>', h)
    if page == 'corporate-travel-sheffield':
        h = h.replace('<h1>Corporate Travel Sheffield <span>Seamless Business Travel</span></h1>',
                      '<h1>Corporate Travel Sheffield <span>Business Travel Made Simple</span></h1>')
    import design_r2
    h = design_r2.apply(page, h)
    # Compliance (review/round2-compliance.md)
    # 1. company details in every footer (Companies Trading Disclosures Regs 2015; E-Commerce Regs 2002)
    legal = ('<br><span class="cet-legal" style="display:block;font-size:12px;line-height:1.5;margin-top:4px;color:#a9a9b3">'
             'Registered in England and Wales, company no. 15749931. Registered office: 32 Eyre Street, Sheffield S1 4QZ. VAT no. GB 527 2204 17. Private hire operator licence OP037, Sheffield City Council.'
             ' <a href="#" data-cet-cookies style="color:inherit;text-decoration:underline">Cookie settings</a></span>')
    if 'class="cet-legal"' not in h:
        h = h.replace('&copy; 2026 Central Executive Transfers Ltd. All rights reserved.', '&copy; 2026 Central Executive Transfers Ltd. All rights reserved.' + legal, 1)
    # 3. cookie consent: Google tags stay in "denied" mode until the visitor accepts (PECR reg 6)
    consent = ("<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}"
               "gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',wait_for_update:500});"
               "try{if(localStorage.getItem('cet_cookies')==='yes'){gtag('consent','update',{analytics_storage:'granted'});}}catch(e){}</script>")
    if "gtag('consent','default'" not in h:
        h = h.replace('<head>', '<head>\n' + consent, 1)
    bar = ('<div id="cet-cookie" role="region" aria-label="Cookies" hidden style="position:fixed;left:12px;right:12px;bottom:12px;z-index:9999;'
           'max-width:640px;margin:0 auto;background:#0b0f19;color:#f2f2f2;border:1px solid rgba(251,186,42,.45);border-radius:12px;'
           'padding:12px 14px;font:14px/1.5 Inter,system-ui,sans-serif;box-shadow:0 10px 30px rgba(0,0,0,.45);display:flex;flex-wrap:wrap;gap:10px;align-items:center">'
           '<span style="flex:1 1 260px;color:#f2f2f2">We use analytics cookies to see how the site is used. '
           '<a href="https://centralexecutivetransfers.co.uk/privacy-policy#cookies" style="color:#FBBA2A;text-decoration:underline">Details</a></span>'
           '<button type="button" data-c="yes" style="flex:0 0 auto;min-width:96px;min-height:40px;border-radius:8px;border:1px solid #FBBA2A;background:#FBBA2A;color:#111;font-weight:600;cursor:pointer">Accept</button>'
           '<button type="button" data-c="no" style="flex:0 0 auto;min-width:96px;min-height:40px;border-radius:8px;border:1px solid #FBBA2A;background:#FBBA2A;color:#111;font-weight:600;cursor:pointer">Reject</button></div>\n'
           "<script>(function(){var b=document.getElementById('cet-cookie'),v;if(!b)return;try{v=localStorage.getItem('cet_cookies')}catch(e){}"
           "if(!v)b.hidden=false;b.style.display=b.hidden?'none':'flex';"
           "b.addEventListener('click',function(e){var c=e.target.getAttribute('data-c');if(!c)return;try{localStorage.setItem('cet_cookies',c)}catch(x){}"
           "if(c==='yes'&&window.gtag)gtag('consent','update',{analytics_storage:'granted'});b.hidden=true;b.style.display='none';});"
           "document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('[data-cet-cookies]');if(!a)return;e.preventDefault();"
           "b.hidden=false;b.style.display='flex';});})();</script>")
    if 'id="cet-cookie"' not in h:
        h = h.replace('</body>', bar + '\n</body>', 1)
    if page == 'privacy-policy':
        h = h.replace('<h2>8. Cookies</h2>', '<h2 id="cookies">8. Cookies</h2>', 1)
    return h


def run():
    for f in sorted(OUT.glob('*.html')):
        page = f.stem
        h = f.read_text(encoding='utf-8')
        h = fix_schema(page, h)
        import content_fixes  # copy first, so the head tags below follow the new titles
        h = content_fixes.apply(page, h)
        h = fix_head(page, h)
        h = fix_body(page, h)
        import round3  # writers' structured content edits (review/round3-copy-*.json)
        h = round3.apply(page, h, content_fixes.add_faq)
        import speed  # small AVIF/WebP images (files/assets)
        h = speed.apply(page, h)
        h = content_fixes.rebuild_faq_schema(h)
        f.write_text(h, encoding='utf-8')
    print('improved', len(list(OUT.glob('*.html'))), 'pages')
    import round3
    for m in round3.MISSES:
        print('ROUND3 MISS', m)


if __name__ == '__main__':
    import sys
    sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
    run()
