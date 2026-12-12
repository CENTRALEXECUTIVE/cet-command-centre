"""Website polish (11 Dec 2026, directors: 'improve animations, best in market'): updated2 -> updated3."""
import pathlib,re,shutil
S=pathlib.Path('/tmp/claude-0/s/181899906569/scratchpad/site/update')
src=S/'updated2'; dst=S/'updated3'
if dst.exists(): shutil.rmtree(dst)
shutil.copytree(src,dst)
CSS='''<style id="cet-polish">
picture[data-cet-speed]{display:contents}
html,body{overflow-x:clip}
.cet-hd nav>a,.cet-hd .drop>button{white-space:nowrap}
@media (max-width:1240px) and (min-width:941px){.cet-hd .bar{gap:.9rem}.cet-hd nav{gap:.1rem}.cet-hd nav>a,.cet-hd .drop>button{padding:.55rem .55rem}.cet-hd .bar .tel{display:none}}
.info-table{max-width:100%}
@media (max-width:560px){.info-table th,.info-table td{padding:.55rem .45rem}}
.faq-list+p{margin-top:2rem !important}
.faq-list+p+p{margin-top:.75rem !important}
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
.cet-rv{position:relative;max-width:780px;margin:1.4rem auto 0;padding:0 3.1rem}
.cet-rv-window{overflow:hidden;border-radius:16px}
.cet-rv-track{display:flex;transition:transform .55s cubic-bezier(.2,.7,.2,1)}
.cet-rv-slide{flex:0 0 100%;min-width:100%;padding:2px}
.cet-rv .cet-review{min-height:100%;padding:1.6rem 1.5rem}
.cet-rv .cet-review p{font-size:1.05rem;line-height:1.6}
.cet-rv-arrow{position:absolute;top:calc(50% - 1.2rem);transform:translateY(-50%);width:42px;height:42px;border-radius:50%;border:1px solid rgba(251,186,42,.45);background:rgba(11,11,13,.85);color:#FBBA2A;font-size:1.6rem;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:background .2s,color .2s,transform .2s}
.cet-rv-arrow:hover{background:#FBBA2A;color:#111}
.cet-rv-prev{left:0}.cet-rv-next{right:0}
.cet-rv-dots{display:flex;justify-content:center;gap:.5rem;margin-top:1rem}
.cet-rv-dot{width:9px;height:9px;border-radius:50%;border:0;padding:0;background:rgba(255,255,255,.25);cursor:pointer;transition:background .2s,width .2s}
.cet-rv-dot[aria-current="true"]{background:#FBBA2A;width:22px;border-radius:6px}
@media (max-width:560px){.cet-rv{padding:0 0 0 0}.cet-rv-arrow{top:auto;bottom:-.35rem;transform:none;width:38px;height:38px}.cet-rv-prev{left:0}.cet-rv-next{right:0}.cet-rv-dots{margin-top:1.1rem;min-height:38px;align-items:center}}
</style>
<script id="cet-polish-js">document.addEventListener('DOMContentLoaded',function(){try{if(!('IntersectionObserver' in window)||(window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches))return;var sel='.content-section .container>*,.feature-card,.fleet-card,.faq-item,.cet-review,.booking-section .container>*,.fleet-section .container>*,.faq-section .container>*,.cta-section .container>*,.contact-section .container>*,#cet-home section .wrap>*,#cet-home .card,#cet-home .fleet-card,#cet-home .links a';var all=[].slice.call(document.querySelectorAll(sel));var set=new Set(all);var els=all.filter(function(e){for(var p=e.parentElement;p;p=p.parentElement){if(set.has(p))return false}return e.getBoundingClientRect().top>window.innerHeight*0.92&&!e.closest('#cet-cookie,.cet-gallery,iframe')});if(!els.length)return;document.documentElement.classList.add('cet-anim');els.forEach(function(e,i){e.classList.add('cet-reveal');e.style.transitionDelay=((i%4)*70)+'ms'});var io=new IntersectionObserver(function(es){es.forEach(function(en){if(en.isIntersecting){en.target.classList.add('in');io.unobserve(en.target)}})},{rootMargin:'0px 0px -6% 0px'});els.forEach(function(e){io.observe(e)});setTimeout(function(){els.forEach(function(e){e.classList.add('in')})},6000)}catch(err){document.documentElement.classList.remove('cet-anim')}});</script>
<script id="cet-rv-js">document.addEventListener('DOMContentLoaded',function(){[].forEach.call(document.querySelectorAll('.cet-rv'),function(c){var t=c.querySelector('.cet-rv-track'),sl=c.querySelectorAll('.cet-rv-slide'),dots=c.querySelectorAll('.cet-rv-dot'),n=sl.length,i=0,timer=null,stopped=false;if(!n)return;function go(k){i=(k+n)%n;t.style.transform='translateX('+(-100*i)+'%)';[].forEach.call(dots,function(d,j){d.setAttribute('aria-current',j===i?'true':'false')});[].forEach.call(sl,function(s,j){s.setAttribute('aria-hidden',j===i?'false':'true')})}function stop(){stopped=true;clearInterval(timer)}c.querySelector('.cet-rv-prev').addEventListener('click',function(){stop();go(i-1)});c.querySelector('.cet-rv-next').addEventListener('click',function(){stop();go(i+1)});[].forEach.call(dots,function(d,j){d.addEventListener('click',function(){stop();go(j)})});var x0=null;c.addEventListener('touchstart',function(e){x0=e.touches[0].clientX},{passive:true});c.addEventListener('touchend',function(e){if(x0===null)return;var dx=e.changedTouches[0].clientX-x0;x0=null;if(Math.abs(dx)>40){stop();go(i+(dx<0?1:-1))}});var reduce=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;if(!reduce){timer=setInterval(function(){if(!stopped)go(i+1)},7000);c.addEventListener('mouseenter',function(){clearInterval(timer)});c.addEventListener('mouseleave',function(){if(!stopped&&!reduce){clearInterval(timer);timer=setInterval(function(){go(i+1)},7000)}})}go(0)})});</script>
'''
REV={
 'russell':('Russell Vinter','I was provided with a door to door service that took away all the stresses of an airport trip. The car was everything I&rsquo;d hoped for from a prestige service. It was clean with plenty of leg room and comfort.'),
 'kirsten':('Kirsten Barry','Great experience. Would never book with anyone else now. Our driver was courteous and polite. He met us immediately at the departure gate with a sign.'),
 'gray':('gray bones','Recently utilized the executive service for airport transfer from Manchester to Sheffield (Sep/Oct). Online reservation system was slick and easy and communication throughout has been perfect.'),
 'emma':('Emma Drohan','We used Central Executive for our airport transfers from near Sheffield to Heathrow. The driver turned up in plenty of time, helped with our bags and gave us a smooth ride to the terminal.'),
}
PAGES={'sheffield-to-manchester-airport-transfers':['gray','kirsten'],'sheffield-to-heathrow-airport-transfers':['emma','russell'],'executive-chauffeur-sheffield':['russell','kirsten'],'corporate-travel-sheffield':['emma','gray']}
ORDER=['russell','kirsten','gray','emma']
def review_section(keys):
    keys=keys+[k for k in ORDER if k not in keys]
    slides=''.join(f'<div class="cet-rv-slide" role="group" aria-roledescription="slide" aria-label="Review {i+1} of {len(keys)}"><figure class="cet-review"><div class="stars" aria-label="5 out of 5">&#9733;&#9733;&#9733;&#9733;&#9733;</div><p>&ldquo;{REV[k][1]}&rdquo;</p><figcaption class="who">{REV[k][0]} &middot; Google review</figcaption></figure></div>' for i,k in enumerate(keys))
    dots=''.join(f'<button type="button" class="cet-rv-dot" aria-label="Show review {i+1}"></button>' for i in range(len(keys)))
    return ('<section class="content-section alt">\n  <div class="container">\n    <h2 class="sec">What customers say</h2>\n'
            '    <div class="cet-rv" aria-roledescription="carousel" aria-label="Customer reviews">'
            '<button type="button" class="cet-rv-arrow cet-rv-prev" aria-label="Previous review">&#8249;</button>'
            f'<div class="cet-rv-window"><div class="cet-rv-track">{slides}</div></div>'
            '<button type="button" class="cet-rv-arrow cet-rv-next" aria-label="Next review">&#8250;</button>'
            f'<div class="cet-rv-dots">{dots}</div></div>\n'
            '    <p style="margin-top:1rem;text-align:center"><a href="https://g.co/kgs/CQqsY6t" target="_blank" rel="noopener">Read all our Google reviews</a></p>\n  </div>\n</section>\n')
log=[]
for f in dst.glob('*.html'):
    t=f.read_text()
    assert t.count('</head>')==1; t=t.replace('</head>',CSS+'</head>',1)
    if f.stem in PAGES:
        i=t.find('<section class="faq-section'); assert i>0,f.stem
        t=t[:i]+review_section(PAGES[f.stem])+t[i:]; log.append('reviews '+f.stem)
    if f.stem=='booking':
        a='<h2 style="color:#fff;font-size:1.4rem;margin:0 0 .75rem">Included in your fare</h2><ul><li>Fixed price confirmed when you book</li><li>Flight tracking when you give the flight number</li><li>1 hour free waiting after an airport landing</li><li>Pre-booked, 24 hours a day, 7 days a week</li></ul><h2 style="color:#fff;font-size:1.4rem;margin:1.5rem 0 .75rem">Extras, shown before you pay</h2>'
        assert t.count(a)==1; t=t.replace(a,'<h2 style="color:#fff;font-size:1.4rem;margin:0 0 .75rem">Extras, shown before you pay</h2>'); log.append('booking: Included removed')
    if f.stem=='event-chauffeur-sheffield':
        n=t.count('/assets/images/hero-9'); t=t.replace('/assets/images/hero-9','/assets/images/hero-10'); log.append(f'event hero 9->10 x{n}')
    f.write_text(t)
print('\n'.join(log)); print('pages',len(list(dst.glob('*.html'))))

# ---- Unique per-route content (11 Dec 2026, directors: route pages must not be one template) ----
# Facts: review/round3-route-facts.md (each airport's own site, Dec 2026). [UNCERTAIN] fees left out.
# Drop-off/parking charges are included in our fixed price (directors, 11 Dec 2026).
import json
AIR={
 'manchester':('Manchester Airport','Manchester',"Pre-booked cars can&rsquo;t collect at the terminal kerb at Manchester. Your chauffeur parks in the short-stay car park and meets you inside arrivals at Terminal 2, or Terminal 3 if you fly Ryanair, with a name board, then walks you to the car.","Manchester charges &pound;5.50 for five minutes at the Terminal 2 and 3 drop-off zones (2026).",{'Rotherham':105,'Barnsley':105,'Chesterfield':110,'Doncaster':140}),
 'leeds-bradford':('Leeds Bradford Airport','Leeds Bradford',"Leeds Bradford has one terminal, at Yeadon. Your chauffeur meets you in arrivals with a name board and walks you to the car, parked in the Terminal Front Express car park a short walk away.",None,{'Rotherham':105,'Barnsley':105,'Chesterfield':115,'Doncaster':140}),
 'east-midlands':('East Midlands Airport','East Midlands',"East Midlands has one terminal. Your chauffeur meets you in arrivals with a name board and walks you to the car in the airport&rsquo;s short-stay or rapid drop-off area.","East Midlands charges &pound;8 for up to 10 minutes to drop off at the terminal (since September 2026).",{'Rotherham':105,'Barnsley':105,'Chesterfield':90,'Doncaster':120}),
 'birmingham':('Birmingham Airport','Birmingham',"Birmingham has one terminal. Your chauffeur meets you in the arrivals hall with a name board and walks you to the car.",None,{'Rotherham':150,'Barnsley':165,'Chesterfield':140,'Doncaster':185}),
 'liverpool':('Liverpool John Lennon Airport','Liverpool',"At Liverpool, pre-booked private hire must drop off and collect in the airport car parks, not at the kerb. Your chauffeur meets you in arrivals with a name board and walks you to the car.",None,{'Rotherham':170,'Barnsley':170,'Chesterfield':185,'Doncaster':210}),
 'heathrow':('Heathrow Airport','Heathrow',"Heathrow doesn&rsquo;t allow pick-ups on the terminal forecourts. Your chauffeur parks in your terminal&rsquo;s short-stay car park, about two minutes&rsquo; walk away, and meets you inside the terminal with a name board.","Heathrow charges &pound;7 per visit to drop off at a terminal (since January 2026).",{'Rotherham':290,'Barnsley':290,'Chesterfield':285,'Doncaster':320}),
 'gatwick':('Gatwick Airport','Gatwick',"Gatwick has a North and a South Terminal, and cars can&rsquo;t cross between their forecourts, so tell us your terminal when you book. Your chauffeur meets you at the arrivals exit of the right terminal with a name board.","Gatwick charges &pound;10 for 10 minutes to drop off, the highest in the UK (2026).",{'Rotherham':350,'Barnsley':350,'Chesterfield':340,'Doncaster':365}),
 'stansted':('Stansted Airport','Stansted',"Stansted has one terminal. Your chauffeur meets you in the arrivals hall with a name board and walks you to the short-stay car park, two or three minutes away.","Stansted charges &pound;10 for up to 15 minutes to drop off (since March 2026).",{'Rotherham':280,'Barnsley':280,'Chesterfield':295,'Doncaster':320}),
 'luton':('Luton Airport','Luton',"Luton has one terminal. Your chauffeur meets you in the arrivals hall with a name board and walks you to the car park.","Luton charges &pound;9 for up to 12 minutes to drop off at the terminal (2026).",{'Rotherham':255,'Barnsley':255,'Chesterfield':250,'Doncaster':280}),
 'newcastle':('Newcastle Airport','Newcastle',"Newcastle has one terminal, with the Express pick-up car park right outside. Your chauffeur meets you at the arrivals exit with a name board.",None,{'Rotherham':255,'Barnsley':255,'Chesterfield':250}),
}
def fares_answer(f):
    parts=[]
    rb=[t for t in ('Rotherham','Barnsley') if t in f]
    if len(rb)==2 and f['Rotherham']==f['Barnsley']: parts.append(f"from Rotherham and Barnsley it is from &pound;{f['Rotherham']}")
    else: parts+= [f"from {t} it is from &pound;{f[t]}" for t in rb]
    for t in ('Chesterfield','Doncaster'):
        if t in f: parts.append(f"from {t} &pound;{f[t]}")
    s='In an Executive saloon, '+', '.join(parts[:-1])+(' and ' if len(parts)>1 else '')+parts[-1]+'.'
    if 'Doncaster' not in f: return s+' From Doncaster, and for a few outlying postcodes, your exact fixed price shows when you book.'
    return s+' A few outlying postcodes differ slightly, and your exact fixed price shows when you book.'
for key,(full,short,meet,fee,fares) in AIR.items():
    f=dst/f'sheffield-to-{key}-airport-transfers.html'; t=f.read_text()
    para2=(f"<p>{fee} Airport drop-off and parking charges are included in your fixed price.</p>" if fee else "<p>Airport drop-off and parking charges are included in your fixed price.</p>")
    sec=(f'<section class="content-section">\n  <div class="container">\n    <h2 class="sec">Meeting your driver at {short}</h2>\n'
         f'    <p>{meet}</p>{para2}<p>Your flight is tracked, so if you land early or late your chauffeur adjusts, with 1 hour of free waiting after landing.</p>\n  </div>\n</section>\n')
    k=t.find('at a glance</h2>'); e=t.find('</section>',k)+len('</section>\n'); assert k>0
    t=t[:e]+sec+t[e:]
    q=f"How much is it from Rotherham, Barnsley, Chesterfield or Doncaster to {short}?"; a=fares_answer(fares)
    items=[m.end() for m in re.finditer(r'<div class="faq-item">.*?</div></div>\n',t)]; assert len(items)>=2, key
    t=t[:items[1]]+f'      <div class="faq-item"><button class="faq-q" aria-expanded="false">{q}<span class="faq-plus" aria-hidden="true">+</span></button><div class="faq-a">{a}</div></div>\n'+t[items[1]:]
    m=re.search(r'(<script type="application/ld\+json">\s*)(\{"@context": "https://schema.org", "@type": "FAQPage".*?\})(\s*</script>)',t,re.S); assert m,key
    import html as H
    data=json.loads(m.group(2)); data['mainEntity'].insert(2,{"@type":"Question","name":q,"acceptedAnswer":{"@type":"Answer","text":H.unescape(a)}})
    t=t[:m.start(2)]+json.dumps(data,ensure_ascii=False)+t[m.end(2):]
    f.write_text(t); print('route unique:',key)

# ---- Design review fixes (11 Dec 2026, phone + desktop design agents) ----
TOWN={'barnsley':'Barnsley','doncaster':'Doncaster','rotherham':'Rotherham'}
for f in dst.glob('*.html'):
    t=f.read_text(); o=t
    town=f.stem.replace('-airport-transfers','')
    if town in TOWN:
        a='<div class="eyebrow">Sheffield &middot; South Yorkshire'; assert t.count(a)==1,f.stem
        t=t.replace(a,f'<div class="eyebrow">{TOWN[town]} &middot; South Yorkshire')
    t=t.replace('>V-Class hire</a>','>V&#8209;Class hire</a>')
    t=t.replace('Rolls Royce','Rolls-Royce').replace('MPV - 7','MPV &ndash; 7')
    if t!=o: f.write_text(t); print('design fix:',f.stem)

# ---- Gallery in the main menu (directors, 12 Dec 2026: "not seen it anywhere") ----
for f in dst.glob('*.html'):
    t=f.read_text(); o=t
    t=t.replace('      <a href="/open-account">Business Accounts</a>','      <a href="/gallery">Our Fleet</a>\n      <a href="/open-account">Business Accounts</a>',1)
    t=t.replace('    <a href="/open-account">Business Accounts</a>\n    <a href="/#contact">Contact</a>','    <a href="/gallery">Our Fleet</a>\n    <a href="/open-account">Business Accounts</a>\n    <a href="/#contact">Contact</a>',1)
    if t!=o: f.write_text(t)
