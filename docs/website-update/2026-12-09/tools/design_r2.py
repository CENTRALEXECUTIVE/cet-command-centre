"""Round 2 design fixes (review/round2-ui-designer.md). Called from improve.fix_body."""
import re

ICONS = {
    '&#128737;': '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6l8-3z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
    '&#128176;': '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
    '&#128336;': '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    '&#128664;': '<path d="M4 16l1.6-5.2A2 2 0 0 1 7.5 9.4h9a2 2 0 0 1 1.9 1.4L20 16v3h-2.5v-1.5h-11V19H4z"/><path d="M4 16h16"/>',
    '&#128747;': '<path d="M10.5 21l1.5-1 1.5 1v-5.5l7.5 2v-2.2l-7.5-4.8V4.5a1.5 1.5 0 0 0-3 0v6l-7.5 4.8v2.2l7.5-2z"/>',
    '&#129534;': '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"/><path d="M9 8h6M9 12h6"/>',
    '&#128197;': '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    '&#9889;': '<path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/>',
    '&#129309;': '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
}

CSS = '''<style id="cet-r2">
.hero-content.container{padding:3.25rem 1.25rem !important}
#cet-home .hero-in{padding:4rem 1.75rem !important}
#cet-booking .hero-in{padding:3.5rem 1.75rem !important}
h2.sec,.booking-section h2,.cta-section h2,.content-section h2,.faq-section h2{line-height:1.15}
#cet-home h2{line-height:1.12}
.feature-card h3,.fleet-card h3,.how-step h3{font-weight:700;line-height:1.3}
#cet-home .card h3,#cet-home .fleet-card h3{font-weight:700}
#cet-home .band h3{font-weight:800;line-height:1.15}
.feature-icon svg,#cet-home .card .ic svg{width:22px;height:22px;fill:none;stroke:#FBBA2A;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
.faq-q{align-items:center;line-height:1.4}
.hero.policy-hero{min-height:0 !important}
.policy-hero .hero-content.container{max-width:820px;padding:3rem 1.25rem 1rem !important}
.cancel-table{margin:0 0 1.25rem}
.article ul{list-style:disc;padding-left:1.1rem;margin-left:0}
.article li::marker{color:#FBBA2A}
.article .legal-cta a{background:linear-gradient(180deg,#FBBA2A,#E9A413);font-family:'Sora',sans-serif;border-radius:12px;padding:.9rem 1.6rem;text-decoration:none}
.book-embed-wrap{max-width:760px !important;background:rgba(255,255,255,.055);border:1px solid rgba(255,255,255,.1);border-radius:20px;padding:1rem;backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px)}
.cf-col h4{font-family:'Inter',sans-serif;font-weight:700;color:#fff !important;-webkit-text-fill-color:#fff !important}
.cf-cta h2,.cf-cta h3{color:#fff;font-family:'Sora',sans-serif;font-size:1.5rem;font-weight:800;letter-spacing:-.02em;line-height:1.2;margin:0 0 .5rem}
.cf-btn{padding:.9rem 1.7rem;border-radius:12px;font-weight:700;font-size:.95rem;text-decoration:none;transition:.2s;display:inline-block;font-family:'Sora',sans-serif}
.cf-btn.gold{background:linear-gradient(180deg,#FBBA2A,#E9A413);color:#0b0b0b;box-shadow:0 12px 38px -10px rgba(251,186,42,.55)}
#cet-home .btn-gold{white-space:nowrap}
.hero-trust,#cet-home .trust{gap:.5rem 1.1rem}
.fare-table td{font-family:'Sora',sans-serif;font-weight:700;color:#fff;text-align:right;white-space:nowrap}
@media(max-width:900px){#cet-home .band>div:last-child{text-align:center !important}}
.cf-bottom small{color:#a3a3ad !important;font-size:.8125rem}
.trust,.reassure,.how-step p,.rev .who{font-size:.875rem}
.cf-legal a{font-size:.8125rem}
.eyebrow{font-size:.72rem}
.cf-col h4{font-size:.75rem}
h1,h2{text-wrap:balance}
@media(max-width:560px){
 .hero-trust,.feature-card p,.fleet-card p,.cet-footer .cf-tag{font-size:.875rem !important}
 .cet-footer .cf-trust,.cet-footer .cf-bottom{font-size:.8125rem !important}
 #cet-booking .embed{padding:.25rem;border-radius:16px}
 div:has(>a.cf-phone){grid-column:1/-1}
 a[href^="mailto"]{white-space:nowrap}
 #cet-home .hero-in{padding:3rem 1.25rem !important}
 #cet-booking .hero-in{padding:3rem 1.25rem !important}
 #cet-home .wrap{padding:0 1.25rem}
 .cf-grid{grid-template-columns:1fr 1fr;gap:2rem 1.25rem}.cf-grid>div:first-child{grid-column:1/-1}
 .cet-hd .bar{padding:.85rem 1.25rem}
}
#cet-cookie,#cet-cookie span{color:#f2f2f2 !important;-webkit-text-fill-color:#f2f2f2 !important}
#cet-cookie a{color:#FBBA2A !important;-webkit-text-fill-color:#FBBA2A !important}
#cet-cookie button{color:#111 !important;-webkit-text-fill-color:#111 !important}
.cet-legal,.cet-legal a{color:#a9a9b3 !important;-webkit-text-fill-color:#a9a9b3 !important}
@media(max-width:400px){.eyebrow,#cet-home .eyebrow{letter-spacing:.2em}}
</style>'''

GALLERY_CSS = '''<style id="cet-gallery-dark">
body{background:#070709 !important}
.cet-gallery{max-width:1200px !important;padding:3.25rem 1.75rem 4rem !important}
.cet-gallery>h1{font-family:'Sora',sans-serif;font-weight:800;letter-spacing:-.02em;line-height:1.08;color:#fff;font-size:clamp(2.1rem,5vw,3.2rem);margin:0 0 2rem}
.cet-gallery>h1::before{content:"Our fleet";display:block;font-family:'Inter',sans-serif;font-size:.68rem;font-weight:700;letter-spacing:.3em;text-transform:uppercase;color:#FBBA2A;margin-bottom:1rem;padding-left:42px;background:linear-gradient(#FBBA2A,#FBBA2A) left center/30px 1px no-repeat}
.cet-gallery .grid>div>div{background:#0d0d12;border:1px solid rgba(255,255,255,.1);border-radius:18px;box-shadow:0 20px 50px -30px rgba(0,0,0,.9);transition:border-color .2s}
.cet-gallery .grid>div:hover>div{border-color:rgba(251,186,42,.5)}
.cet-gallery .grid img{height:auto !important;aspect-ratio:4/3;object-fit:cover !important;display:block}
.cet-gallery .col-span-full{color:#9a9aa6}
@media(max-width:560px){.cet-gallery{padding:2.5rem 1.25rem 3rem !important}.cet-gallery .grid{gap:.75rem}}
</style>'''

FONTS = ('<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
         '<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">')

DASHES = [
    (' - Route Detail</h2>', ': route detail</h2>'),
    ('Ready whenever you need us - early mornings', 'Ready whenever you need us: early mornings'),
    ('Every trip on one monthly statement - no paying per journey', 'Every trip on one monthly statement: no paying per journey'),
    ('Fill in your company details below - a couple of minutes.', 'Fill in your company details below. It takes a couple of minutes.'),
    ('reviews every application - no credit is extended', 'reviews every application. No credit is extended'),
]


REV_CSS = ('<style id="cet-revs-fix">#cet-home .rev-shell{position:relative;max-width:820px;margin:.5rem auto 0;padding:0 3.25rem}'
           '#cet-home .rev-shell .rev-wrap{margin:0;max-width:none}'
           '#cet-home .rev-arrow{position:absolute;top:50%;transform:translateY(-50%);width:44px;height:44px;border-radius:50%;'
           'border:1px solid rgba(251,186,42,.6);background:rgba(0,0,0,.55);color:#FBBA2A;font-size:1.25rem;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center}'
           '#cet-home .rev-arrow:hover{background:#FBBA2A;color:#111}#cet-home .rev-prev{left:0}#cet-home .rev-next{right:0}'
           '#cet-home .rev-dot{width:12px;height:12px;margin:0 2px;position:relative}#cet-home .rev-dot::after{content:"";position:absolute;inset:-12px}'
           '@media(max-width:560px){#cet-home .rev-shell{padding:0 0 3.5rem}#cet-home .rev-arrow{top:auto;bottom:0;transform:none}'
           '#cet-home .rev-prev{left:calc(50% - 52px)}#cet-home .rev-next{right:calc(50% - 52px)}}'
           '@media (prefers-reduced-motion:reduce){#cet-home .rev-track{transition:none}}</style>')

REV_JS = """(function () {
    var track = document.getElementById('cet-revs');
    var dotsWrap = document.getElementById('cet-rev-dots');
    if (!track || !dotsWrap) return;
    var n = track.children.length;
    if (n < 2) return;
    var wrap = track.parentNode, i = 0, timer = null, stopped = false;
    var shell = document.createElement('div'); shell.className = 'rev-shell';
    wrap.parentNode.insertBefore(shell, wrap); shell.appendChild(wrap);
    function arrow(cls, label, txt, step) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'rev-arrow ' + cls;
        b.setAttribute('aria-label', label); b.innerHTML = txt;
        b.addEventListener('click', function () { stop(); go(i + step); }); shell.appendChild(b);
    }
    arrow('rev-prev', 'Previous review', '&#8249;', -1);
    arrow('rev-next', 'Next review', '&#8250;', 1);
    for (var d = 0; d < n; d++) {
        var b = document.createElement('button'); b.type = 'button';
        b.className = 'rev-dot' + (d === 0 ? ' on' : '');
        b.setAttribute('aria-label', 'Review ' + (d + 1) + ' of ' + n);
        (function (k) { b.addEventListener('click', function () { stop(); go(k); }); })(d);
        dotsWrap.appendChild(b);
    }
    var dots = dotsWrap.children;
    function go(k) {
        i = ((k % n) + n) % n;
        track.style.transform = 'translateX(-' + (i * 100) + '%)';
        for (var j = 0; j < n; j++) dots[j].className = 'rev-dot' + (j === i ? ' on' : '');
    }
    function stop() { stopped = true; clearInterval(timer); }
    var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!reduce) timer = setInterval(function () { if (!stopped) go(i + 1); }, 7000);
    wrap.addEventListener('mouseenter', function () { clearInterval(timer); });
    wrap.addEventListener('mouseleave', function () { if (!stopped && !reduce) { clearInterval(timer); timer = setInterval(function () { go(i + 1); }, 7000); } });
    var x0 = null;
    wrap.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, {passive: true});
    wrap.addEventListener('touchend', function (e) {
        if (x0 === null) return; var dx = e.changedTouches[0].clientX - x0; x0 = null;
        if (Math.abs(dx) > 40) { stop(); go(i + (dx < 0 ? 1 : -1)); }
    });
})();"""


def apply(page, h):
    if 'id="cet-r2"' not in h:
        h = h.replace('</head>', CSS + '\n</head>', 1)
    h = h.replace('<style id="cet-home-fix">.hero-in.wrap{padding-left:1.5rem;padding-right:1.5rem}@media(min-width:768px){.hero-in.wrap{padding-left:1.75rem;padding-right:1.75rem}}</style>\n', '')
    # gold line icons instead of emoji
    for ent, paths in ICONS.items():
        svg = f'<svg viewBox="0 0 24 24" aria-hidden="true">{paths}</svg>'
        h = h.replace(f'class="feature-icon">{ent}<', f'class="feature-icon">{svg}<')
        h = h.replace(f'class="ic">{ent}<', f'class="ic">{svg}<')
    # one footer look
    h = h.replace('<div class="cf-logo">CENTRAL EXECUTIVE<span>TRANSFERS &middot; SHEFFIELD</span></div>', '<div class="cf-logo">CENTRAL<span>EXECUTIVE TRANSFERS</span></div>')
    h = h.replace('Get an instant quote', 'Get an instant price')
    h = h.replace('>admin@centralexecutivetransfers.co.uk</a>', '>admin@<wbr>centralexecutivetransfers.co.uk</a>')
    for a, b in DASHES:
        h = h.replace(a, b)
    h = h.replace('South Yorkshire &middot; 24/7<', 'South Yorkshire&nbsp;&middot;&nbsp;24/7<')
    if page == 'index':
        import re as _re
        if 'id="cet-revs-fix"' not in h:
            h = h.replace('</head>', REV_CSS + '\n</head>', 1)
        h = _re.sub(r"\(function \(\) \{\s*var track = document\.getElementById\('cet-revs'\);.*?\}\)\(\);", lambda m: REV_JS, h, count=1, flags=_re.S)
    if page == 'booking':
        h = h.replace('<p>Search, choose your vehicle and price, then complete details and payment in one flow.</p>', '', 1)
    if page in ('terms-and-conditions', 'privacy-policy', 'cancellation-policy'):
        h = re.sub(r'(<div class="legal-cta">.*?</div>\n)(</section>)', r'\1</div>\n\2', h, count=1, flags=re.S)
    if page == 'airport-transfers-sheffield':
        h = re.sub(r'<table(?![^>]*fare-table)', '<table class="fare-table"', h, count=1)
    if page == 'gallery':
        if 'family=Sora' not in h:
            h = h.replace('</head>', FONTS + '\n</head>', 1)
        if 'id="cet-gallery-dark"' not in h:
            h = h.replace('</head>', GALLERY_CSS + '\n</head>', 1)
        h = h.replace('class="container mx-auto px-4 py-10"', 'class="cet-gallery container mx-auto"', 1)
        h = h.replace('<h1 class="text-4xl md:text-5xl font-bold mb-6 text-black scroll-animate-y-reverse ease-in!"', '<h1 class="scroll-animate-y-reverse ease-in!"', 1)
        h = h.replace('grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3', 'grid grid-cols-2 md:grid-cols-3', 1)
    return h
