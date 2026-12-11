"""Agent review fixes (11 Dec 2026) applied to the approved preview pages -> update/updated2."""
import pathlib,re,shutil
S=pathlib.Path('/tmp/claude-0/s/181899906569/scratchpad/site/update')
src=S/'updated'; dst=S/'updated2'
if dst.exists(): shutil.rmtree(dst)
shutil.copytree(src,dst)
log=[]
def edit(page,old,new,count=None,regex=False):
    p=dst/(page+'.html'); h=p.read_text()
    n=len(re.findall(old,h)) if regex else h.count(old)
    assert n>0,(page,old[:60])
    if count is not None: assert n==count,(page,old[:60],n)
    h=re.sub(old,new,h) if regex else h.replace(old,new)
    p.write_text(h); log.append(f'{page}: {old[:50]!r} x{n}')
def desc(page,new):
    for attr in ('name="description"','property="og:description"','name="twitter:description"'):
        p=dst/(page+'.html'); h=p.read_text()
        h2=re.sub(r'(<meta '+re.escape(attr)+r' content=")[^"]*(")',lambda m:m.group(1)+new+m.group(2),h)
        p.write_text(h2)
    assert len(new.replace('&amp;','&'))<=160,(page,len(new))
    log.append(f'{page}: description')
def title(page,new):
    edit(page,r'<title>[^<]*</title>',f'<title>{new}</title>',regex=True)
    for attr in ('property="og:title"','name="twitter:title"'):
        p=dst/(page+'.html'); h=p.read_text()
        p.write_text(re.sub(r'(<meta '+re.escape(attr)+r' content=")[^"]*(")',lambda m:m.group(1)+new+m.group(2),h))
ROUTES=[f.stem for f in dst.glob('sheffield-to-*.html')]
# 1 schema type: LimousineService is not a schema.org type
for f in dst.glob('*.html'):
    if 'LimousineService' in f.read_text(): edit(f.stem,'"LimousineService"','"LocalBusiness"')
# 2 hub: wrong "same fixed price" claim (visible + JSON-LD), town links, onward links, CTA
edit('airport-transfers-sheffield','around the clock, with the same fixed price confirmed at booking.','around the clock. Fares from each town are on its page, and your fixed price is confirmed when you book.',count=2)
edit('airport-transfers-sheffield','We provide airport transfers from Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield.','We provide airport transfers from Sheffield, <a href="/rotherham-airport-transfers">Rotherham</a>, <a href="/barnsley-airport-transfers">Barnsley</a>, <a href="/doncaster-airport-transfers">Doncaster</a> and <a href="/chesterfield-airport-transfers">Chesterfield</a>.',count=1)
edit('airport-transfers-sheffield','</table> <p>Prices are to the airport.','</table> <p>Travelling for work? See <a href="/corporate-travel-sheffield">corporate travel</a>. Six or more passengers? See <a href="/mercedes-vclass-hire-sheffield">V-Class hire</a> and <a href="/minibus-hire-sheffield">minibus hire</a>.</p> <p>Prices are to the airport.',count=1)
desc('airport-transfers-sheffield','Fixed-price airport transfers from Sheffield to all major UK airports, with flight tracking and meet &amp; greet. Executive chauffeurs, 24/7. Book online.')
# 3 routes: CTA in description, onward links
for r in ROUTES:
    edit(r,'Fixed-price executive transfer from Sheffield','Fixed price from Sheffield')
    edit(r,'and a licensed chauffeur, 24/7."','and a licensed chauffeur. Book online, 24/7."')
    edit(r,'<a href="/sheffield-to-newcastle-airport-transfers">Newcastle</a>.</p>' if 'newcastle' not in r else '</a>.</p>',
         None,count=None) if False else None
    p=dst/(r+'.html'); h=p.read_text()
    m=re.search(r'(<p><strong>Other airports from Sheffield:</strong>.*?</p>)',h)
    assert m,r
    h=h.replace(m.group(1),m.group(1)+' <p>All airports and fares: <a href="/airport-transfers-sheffield">airport transfers from Sheffield</a>. Travelling with 5 or more? See <a href="/mercedes-vclass-hire-sheffield">V-Class hire</a> or <a href="/minibus-hire-sheffield">minibus hire</a>.</p>',1)
    p.write_text(h); log.append(f'{r}: onward links')
title('sheffield-to-manchester-airport-transfers','Sheffield to Manchester Airport Transfers | Taxi From £105')
# 4 Rotherham / Barnsley fare accuracy
edit('rotherham-airport-transfers','<h3 class="sora">Sheffield fares</h3><p>Rotherham uses the same airport fares as Sheffield, shown above.</p>','<h3 class="sora">Sheffield fares, with small differences</h3><p>Most of Rotherham uses Sheffield&rsquo;s airport fares, shown above. Your exact fixed price shows when you book.</p>',count=1)
edit('rotherham-airport-transfers','From Rotherham to Manchester Airport an Executive saloon is £105 and a V-Class is £165, fixed when you book. Leeds Bradford and East Midlands are the same price.','From Rotherham to Manchester Airport an Executive saloon is from £105 and a V-Class from £165, fixed when you book. Dinnington (S25) is £125 to Manchester. Leeds Bradford and East Midlands are from £105.',count=2)
edit('barnsley-airport-transfers','Liverpool is £170 and £225.','Liverpool is from £170 and £225.',count=2)
desc('barnsley-airport-transfers','Chauffeur hire and airport transfers from Barnsley, Penistone and Wombwell to Leeds Bradford, Manchester and East Midlands. Fixed prices. Book online.')
# 5 Chesterfield is in Derbyshire
edit('chesterfield-airport-transfers','Sheffield &middot; South Yorkshire&nbsp;&middot;&nbsp;24/7','Chesterfield &middot; Derbyshire&nbsp;&middot;&nbsp;24/7')
desc('chesterfield-airport-transfers','Chauffeur service and airport transfers from Chesterfield, Dronfield and Staveley to East Midlands, Manchester and Birmingham. From £90. Book online.')
desc('doncaster-airport-transfers','Chauffeur service and airport transfers from Doncaster, Thorne and Bawtry to Leeds Bradford, East Midlands and Manchester. Fixed prices. Book online.')
# 6 service pages: CTAs, honest long-distance description, titles
desc('executive-chauffeur-sheffield','Executive chauffeur service in Sheffield with licensed drivers and Mercedes cars. Airport, corporate and event travel. Fixed prices. Book online.')
desc('corporate-travel-sheffield','Corporate travel in Sheffield: airport transfers, client meetings and events with licensed chauffeurs. Fixed prices, monthly invoicing. Open an account.')
desc('long-distance-chauffeur-sheffield','Long distance chauffeur service from Sheffield to London and across the UK. Fixed prices agreed up front, licensed drivers. Get a quote online.')
desc('mercedes-vclass-hire-sheffield','Mercedes V-Class hire in Sheffield with a licensed chauffeur, up to 7 passengers. Airports, corporate groups, families. Fixed prices. Book online.')
desc('minibus-hire-sheffield','8-seater minibus hire in Sheffield with a licensed chauffeur. Airport transfers, groups and events. Fixed prices. Book online.')
title('prom-wedding-chauffeur-sheffield','Prom Car Hire Sheffield | Wedding &amp; Prom Chauffeurs | CET')
title('gallery','Our Fleet | Mercedes E-Class, V-Class and Rolls-Royce | CET')
# 7 executive page: price + links under "Use it for"
p=dst/'executive-chauffeur-sheffield.html'; h=p.read_text()
i=h.index('<h2 class="sec">Use it for</h2>'); j=h.index('</ul>',i)+5
h=h[:j]+'\n    <p>Fixed airport fares start at £105, and Sheffield to London starts at £320 in an Executive saloon.</p>'+h[j:]
p.write_text(h); log.append('executive: price + links')
# 8 cancellation wording
edit('cancellation-policy','Rolls Royce and luxury vehicle reservations','Rolls-Royce reservations')
print('\n'.join(log)); print(len(log),'edits')
