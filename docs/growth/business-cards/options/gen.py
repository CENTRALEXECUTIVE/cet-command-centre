import sys
QR=open('qr.svg').read()
base={'bg': 'radial-gradient(ellipse 120% 95% at 28% 12%, #1E2E4A 0%, #132038 45%, #0A1222 100%)', 'ink': '#F5F1E8', 'mute': '#AEB6C6', 'gold': '#FBBA2A', 'mono': True}
V={
 'A1':dict(base, title='Cormorant Garamond + Montserrat (current)', serif="'Cormorant Garamond'", sw=600, sans='Montserrat', fonts='Cormorant+Garamond:wght@600&family=Montserrat:wght@400;500;600'),
 'A2':dict(base, title='Cinzel + Montserrat', serif="'Cinzel'", sw=600, sans='Montserrat', fonts='Cinzel:wght@600&family=Montserrat:wght@400;500;600'),
 'A3':dict(base, title='Playfair Display + Raleway', serif="'Playfair Display'", sw=500, sans='Raleway', fonts='Playfair+Display:wght@500&family=Raleway:wght@400;500;600'),
 'A4':dict(base, title='Bodoni Moda + Montserrat', serif="'Bodoni Moda'", sw=500, sans='Montserrat', fonts='Bodoni+Moda:wght@500&family=Montserrat:wght@400;500;600'),
 'A5':dict(base, title='Marcellus + Jost', serif="'Marcellus'", sw=400, sans='Jost', fonts='Marcellus&family=Jost:wght@400;500;600'),
 'A6':dict(base, title='Libre Caslon Display + Lato', serif="'Libre Caslon Display'", sw=400, sans='Lato', fonts='Libre+Caslon+Display&family=Lato:wght@400;700'),
}
base=None
ICON={
'phone':'<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/>',
'wa':'<path d="M3 21l1.7-5A8.5 8.5 0 1 1 8 19.4L3 21z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1.3-1.3-2-1-.8.8a4 4 0 0 1-2.5-2.5l.8-.8-1-2L9 9.5z"/>',
'mail':'<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M3 6.5l9 6.5 9-6.5"/>',
'web':'<circle cx="12" cy="12" r="9.5"/><path d="M2.5 12h19M12 2.5c2.6 2.8 3.9 6 3.9 9.5S14.6 18.7 12 21.5C9.4 18.7 8.1 15.5 8.1 12S9.4 5.3 12 2.5z"/>',
}
def ic(k,g): return f'<svg viewBox="0 0 24 24" fill="none" stroke="{g}" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{ICON[k]}</svg>'
def page(k,v):
    mark_color = v['gold'] if v.get('goldmark') else v['ink']
    if v['mono']:
        front_mid=f'''<div class="mark">CET</div><div class="rule"></div>
        <div class="name">CENTRAL EXECUTIVE TRANSFERS</div><div class="sub">CHAUFFEUR SERVICE · SHEFFIELD</div>'''
        back_head=f'<div class="bmark">CET</div><div class="bname">CENTRAL EXECUTIVE TRANSFERS</div>'
    else:
        front_mid=f'''<div class="word">Central Executive</div><div class="word2">TRANSFERS</div><div class="rule"></div>
        <div class="sub gold">CHAUFFEUR SERVICE · SHEFFIELD</div>'''
        back_head=f'<div class="bword">Central Executive Transfers</div>'
    g=v['gold']
    return f'''<!doctype html><html><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family={v['fonts']}&display=block" rel="stylesheet">
<style>
@page {{ size:91mm 61mm; margin:0 }} *{{box-sizing:border-box;margin:0;padding:0}}
body{{font-family:{v['sans']},sans-serif;color:{v['ink']};-webkit-print-color-adjust:exact;print-color-adjust:exact}}
.card{{width:91mm;height:61mm;position:relative;overflow:hidden;page-break-after:always;background:{v['bg']}}}
/* everything lives inside the SAFE box: 4 mm inside the trim = 7 mm from the bleed edge */
.safe{{position:absolute;inset:7mm 7.5mm;display:flex;flex-direction:column}}
.front .safe{{align-items:center;justify-content:center;text-align:center}}
.mark{{font-family:{v['serif']};font-weight:{v['sw']};font-size:13.5mm;line-height:.95;letter-spacing:.2em;padding-left:.2em;color:{mark_color}}}
.word{{font-family:{v['serif']};font-weight:{v['sw']};font-size:7.4mm;line-height:1.05;letter-spacing:.01em}}
.word2{{font-weight:500;font-size:2.6mm;letter-spacing:.62em;padding-left:.62em;margin-top:1.6mm}}
.rule{{width:26mm;height:.4mm;background:{g};margin:3.2mm 0 2.8mm}}
.name{{font-weight:500;font-size:2.4mm;letter-spacing:.3em;padding-left:.3em;white-space:nowrap}}
.sub{{font-weight:500;font-size:1.85mm;letter-spacing:.34em;padding-left:.34em;color:{v['mute']};margin-top:1.5mm;white-space:nowrap}}
.sub.gold{{color:{g};margin-top:0}}
.tag{{font-family:{v['serif']};font-weight:{v['sw']};font-size:2.95mm;margin-top:6mm;letter-spacing:.03em;white-space:nowrap}}
.tag b{{color:{g};font-weight:{v['sw']}}}
/* back */
.bmark{{font-family:{v['serif']};font-weight:{v['sw']};font-size:4.6mm;line-height:1;letter-spacing:.18em;color:{mark_color}}}
.bname{{font-weight:500;font-size:1.8mm;letter-spacing:.28em;margin-top:1.4mm;white-space:nowrap}}
.bword{{font-family:{v['serif']};font-weight:{v['sw']};font-size:3.9mm;line-height:1.1;white-space:nowrap}}
.brule{{width:12mm;height:.35mm;background:{g};margin-top:1.8mm}}
.row{{display:flex;flex:1;align-items:center;gap:3mm;margin-top:1.4mm}}
ul{{list-style:none;flex:1;min-width:0}}
li{{display:flex;align-items:center;gap:2.4mm;font-size:2.95mm;font-weight:500;line-height:1.15;margin:1.55mm 0;white-space:nowrap}}
li svg{{width:3.3mm;height:3.3mm;flex:none}} li small{{display:block;font-size:1.65mm;color:{v['mute']};font-weight:400;letter-spacing:.08em}}
li.em{{font-size:2.3mm}}
.vdiv{{width:.28mm;align-self:stretch;margin:1.5mm 0;background:{g};opacity:.85}}
.qrcol{{width:17.5mm;flex:none;text-align:center}}
.qr{{width:17.5mm;height:17.5mm;background:#fff;border-radius:1.2mm;padding:1.4mm}} .qr svg{{width:100%;height:100%;display:block}}
.book{{font-size:1.5mm;font-weight:600;letter-spacing:.26em;padding-left:.26em;margin-top:1.4mm}}
.base{{height:.28mm;background:{g};margin-top:1.4mm}}
.strip{{display:flex;justify-content:space-between;font-size:1.55mm;font-weight:500;letter-spacing:.12em;margin-top:1.6mm;white-space:nowrap}}
.strip i{{color:{g};font-style:normal;letter-spacing:0}}
</style></head><body>
<section class="card front"><div class="safe">{front_mid}
<div class="tag">Executive Travel. <b>Business Class Service.</b></div></div></section>
<section class="card back"><div class="safe">
{back_head}<div class="brule"></div>
<div class="row"><ul>
<li>{ic('phone',g)}0114 399 8242</li>
<li>{ic('wa',g)}<span>07405 172435<small>WHATSAPP 24/7</small></span></li>
<li class="em">{ic('mail',g)}admin@centralexecutivetransfers.co.uk</li>
<li>{ic('web',g)}centralexecutivetransfers.co.uk</li></ul>
<div class="vdiv"></div><div class="qrcol"><div class="qr">{QR}</div><div class="book">BOOK ONLINE</div></div></div>
<div class="base"></div>
<div class="strip"><span>CHAUFFEUR SERVICE</span><i>|</i><span>AIRPORT TRANSFERS</span><i>|</i><span>CORPORATE</span><i>|</i><span>WEDDINGS</span></div>
</div></section></body></html>'''
for k,v in V.items():
    open(f'card-{k}.html','w').write(page(k,v))
import json; json.dump({k:v['title'] for k,v in V.items()},open('titles.json','w'))
