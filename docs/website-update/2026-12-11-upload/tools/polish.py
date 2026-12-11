"""Website polish (11 Dec 2026, directors: 'improve animations, best in market'): updated2 -> updated3."""
import pathlib,re,shutil
S=pathlib.Path('/tmp/claude-0/s/181899906569/scratchpad/site/update')
src=S/'updated2'; dst=S/'updated3'
if dst.exists(): shutil.rmtree(dst)
shutil.copytree(src,dst)
CSS='''<style id="cet-polish">
picture[data-cet-speed]{display:contents}
@media (prefers-reduced-motion:no-preference){
html.cet-anim .cet-reveal{opacity:0;transform:translateY(22px);transition:opacity .75s cubic-bezier(.2,.7,.2,1),transform .75s cubic-bezier(.2,.7,.2,1)}
html.cet-anim .cet-reveal.in{opacity:1;transform:none}
@keyframes cetUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}
.hero-content.container>*,#cet-home .hero-in>div>*,#cet-booking .hero-in>*{animation:cetUp .8s cubic-bezier(.2,.7,.2,1) both}
.hero-content.container>*:nth-child(2),#cet-home .hero-in>div>*:nth-child(2){animation-delay:.08s}
.hero-content.container>*:nth-child(3),#cet-home .hero-in>div>*:nth-child(3){animation-delay:.16s}
.hero-content.container>*:nth-child(4),#cet-home .hero-in>div>*:nth-child(4){animation-delay:.24s}
.hero-content.container>*:nth-child(n+5),#cet-home .hero-in>div>*:nth-child(n+5){animation-delay:.32s}
@keyframes cetShine{to{background-position:200% center}}
.shine{background-size:200% auto !important;animation:cetShine 7s linear infinite}
@keyframes cetPulse{0%{box-shadow:0 0 0 0 rgba(37,211,102,.45)}70%{box-shadow:0 0 0 14px rgba(37,211,102,0)}100%{box-shadow:0 0 0 0 rgba(37,211,102,0)}}
.wa-float{animation:cetPulse 2.6s ease-out 1.5s 3}
}
@media (hover:hover){
.feature-card,.fleet-card,#cet-home .card,#cet-home .fleet-card,.cet-review{transition:transform .28s ease,box-shadow .28s ease,border-color .28s ease}
.feature-card:hover,.fleet-card:hover,#cet-home .card:hover,#cet-home .fleet-card:hover,.cet-review:hover{transform:translateY(-4px);box-shadow:0 18px 40px -18px rgba(251,186,42,.35);border-color:rgba(251,186,42,.35)}
.links a,#cet-home .links a{transition:transform .2s ease,border-color .2s ease,background .2s ease}
.links a:hover,#cet-home .links a:hover{transform:translateX(3px);border-color:rgba(251,186,42,.45)}
.btn-gold,.cta,.cf-btn.gold,.m-cta,.btn-primary{transition:transform .2s ease,box-shadow .2s ease,filter .2s ease}
.btn-gold:hover,.cta:hover,.cf-btn.gold:hover,.btn-primary:hover{transform:translateY(-2px);filter:brightness(1.06);box-shadow:0 16px 36px -12px rgba(251,186,42,.6)}
}
@media (max-width:560px){.wa-float{width:48px !important;height:48px !important;right:.9rem !important;bottom:.9rem !important}}
.cet-copy h2[style]{font-family:'Sora',sans-serif;font-weight:800;letter-spacing:-.02em}
.cet-copy h2[style]+ul{list-style:none;padding:0;margin:0 0 1rem;display:grid;gap:.55rem}
.cet-copy h2[style]+ul li{position:relative;padding:.7rem .9rem .7rem 2.6rem;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.09);border-radius:12px;color:#e9e9ee}
.cet-copy h2[style]+ul li::before{content:"";position:absolute;left:.95rem;top:50%;width:.95rem;height:.95rem;margin-top:-.5rem;border-radius:50%;background:#FBBA2A url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M5 12.5l4.5 4.5L19 7.5' fill='none' stroke='%23111' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") center/70% no-repeat}
.cet-review{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-radius:16px;padding:1.4rem}
.cet-review .stars{color:#FBBA2A;letter-spacing:.15em;font-size:.95rem;margin-bottom:.5rem}
.cet-review p{color:#e9e9ee !important;-webkit-text-fill-color:#e9e9ee !important;margin:0 0 .75rem}
.cet-review .who{color:#a9a9b3;font-size:.875rem}
</style>
<script id="cet-polish-js">document.addEventListener('DOMContentLoaded',function(){try{if(!('IntersectionObserver' in window)||(window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches))return;var sel='.content-section .container>*,.feature-card,.fleet-card,.faq-item,.cet-review,.booking-section .container>*,.fleet-section .container>*,.faq-section .container>*,.cta-section .container>*,.contact-section .container>*,#cet-home section .wrap>*,#cet-home .card,#cet-home .fleet-card,#cet-home .links a';var all=[].slice.call(document.querySelectorAll(sel));var set=new Set(all);var els=all.filter(function(e){for(var p=e.parentElement;p;p=p.parentElement){if(set.has(p))return false}return e.getBoundingClientRect().top>window.innerHeight*0.92&&!e.closest('#cet-cookie,.cet-gallery,iframe')});if(!els.length)return;document.documentElement.classList.add('cet-anim');els.forEach(function(e,i){e.classList.add('cet-reveal');e.style.transitionDelay=((i%4)*70)+'ms'});var io=new IntersectionObserver(function(es){es.forEach(function(en){if(en.isIntersecting){en.target.classList.add('in');io.unobserve(en.target)}})},{rootMargin:'0px 0px -6% 0px'});els.forEach(function(e){io.observe(e)});setTimeout(function(){els.forEach(function(e){e.classList.add('in')})},6000)}catch(err){document.documentElement.classList.remove('cet-anim')}});</script>
'''
REV={
 'russell':('Russell Vinter','I was provided with a door to door service that took away all the stresses of an airport trip. The car was everything I&rsquo;d hoped for from a prestige service. It was clean with plenty of leg room and comfort.'),
 'kirsten':('Kirsten Barry','Great experience. Would never book with anyone else now. Our driver was courteous and polite. He met us immediately at the departure gate with a sign.'),
 'gray':('gray bones','Recently utilized the executive service for airport transfer from Manchester to Sheffield (Sep/Oct). Online reservation system was slick and easy and communication throughout has been perfect.'),
 'emma':('Emma Drohan','We used Central Executive for our airport transfers from near Sheffield to Heathrow. The driver turned up in plenty of time, helped with our bags and gave us a smooth ride to the terminal.'),
}
PAGES={'sheffield-to-manchester-airport-transfers':['gray','kirsten'],'sheffield-to-heathrow-airport-transfers':['emma','russell'],'executive-chauffeur-sheffield':['russell','kirsten'],'corporate-travel-sheffield':['gray','emma']}
def review_section(keys):
    cards=''.join(f'<figure class="cet-review"><div class="stars" aria-label="5 out of 5">&#9733;&#9733;&#9733;&#9733;&#9733;</div><p>&ldquo;{REV[k][1]}&rdquo;</p><figcaption class="who">{REV[k][0]} &middot; Google review</figcaption></figure>' for k in keys)
    return ('<section class="content-section alt">\n  <div class="container">\n    <h2 class="sec">What customers say</h2>\n'
            f'    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:1.25rem;margin-top:1.4rem">{cards}</div>\n'
            '    <p style="margin-top:1rem"><a href="https://g.co/kgs/CQqsY6t" target="_blank" rel="noopener">Read all our Google reviews</a></p>\n  </div>\n</section>\n')
log=[]
for f in dst.glob('*.html'):
    t=f.read_text()
    assert t.count('</head>')==1; t=t.replace('</head>',CSS+'</head>',1)
    if f.stem in PAGES:
        i=t.find('<section class="faq-section'); assert i>0,f.stem
        t=t[:i]+review_section(PAGES[f.stem])+t[i:]; log.append('reviews '+f.stem)
    if f.stem=='event-chauffeur-sheffield':
        n=t.count('/assets/images/hero-9'); t=t.replace('/assets/images/hero-9','/assets/images/hero-10'); log.append(f'event hero 9->10 x{n}')
    f.write_text(t)
print('\n'.join(log)); print('pages',len(list(dst.glob('*.html'))))
