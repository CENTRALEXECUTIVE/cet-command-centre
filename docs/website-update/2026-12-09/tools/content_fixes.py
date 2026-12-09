"""Copy fixes agreed from the specialist reviews (review/*.md), applied by improve.py.
Every change is a small, exact replacement: the live layout and style stay as they are.
Facts only (prices from the booking system, 1 hour free airport waiting, DBS + Sheffield
City Council licence, Doncaster Sheffield Airport closed for now)."""
import re, json, html

SITE = 'https://centralexecutivetransfers.co.uk'
ROUTE_PRICE = {  # Executive, from Sheffield (QuoteService)
    'manchester': 105, 'leeds-bradford': 105, 'east-midlands': 105, 'liverpool': 170, 'birmingham': 150,
    'heathrow': 290, 'gatwick': 350, 'stansted': 280, 'luton': 255, 'newcastle': 255,
}
TOWN_LINKS = {'Rotherham': '/rotherham-airport-transfers', 'Barnsley': '/barnsley-airport-transfers',
              'Doncaster': '/doncaster-airport-transfers', 'Chesterfield': '/chesterfield-airport-transfers'}
AREAS = {  # postcode-annotated "Areas we cover" lines (checked against postcodes.io, 7 Dec 2026)
    'rotherham': 'Areas we cover: Rotherham town centre and Masbrough (S60, S61), Rawmarsh and Parkgate (S62), Wath-upon-Dearne (S63), Swinton (S64), Thrybergh (S65), Wickersley and Maltby (S66), Dinnington (S25).',
    'doncaster': 'Areas we cover: Doncaster town centre (DN1), Bessacarr, Cantley and Balby (DN4), Armthorpe (DN3), Bentley (DN5), Hatfield (DN7), Thorne (DN8), Bawtry (DN10), Conisbrough (DN12).',
    'barnsley': 'Areas we cover: Barnsley town centre and Worsbrough (S70), Royston and Athersley (S71), Cudworth (S72), Wombwell (S73), Hoyland (S74), Darton and Dodworth (S75), Penistone (S36).',
    'chesterfield': 'Areas we cover: Chesterfield town centre (S40, S41), Wingerworth (S42), Brimington and Staveley (S43), Bolsover (S44), Clay Cross (S45), Dronfield (S18).',
}
TOWN_META = {'rotherham': 'Airport transfers and chauffeurs from Rotherham, Wickersley, Maltby and Dinnington to Manchester, Leeds Bradford and East Midlands. Fixed prices, 24/7.', 'doncaster': 'Chauffeur service and airport transfers from Doncaster, Bessacarr, Thorne and Bawtry to Leeds Bradford, East Midlands and Manchester. Fixed prices, 24/7.', 'barnsley': 'Chauffeur hire and airport transfers from Barnsley, Penistone, Royston and Wombwell to Leeds Bradford, Manchester and East Midlands. Fixed prices, 24/7.', 'chesterfield': 'Chauffeur service and airport transfers from Chesterfield, Dronfield, Staveley and Clay Cross to East Midlands, Manchester and Birmingham. Fixed prices.'}
CHILD_SEAT = 'Yes, &pound;10 per seat, on request when you book. Tell us the age of each child so we can bring the right seat.'
WAIT_LINE = 'You get 1 hour of free waiting after landing.'

EVERYWHERE = [
    # visible rating, one format everywhere (emoji looked cheap on the dark/gold style)
    ('5 &#11088; by over 100 customers.', '5.0 on Google, from 100+ customers.'),
    ('5 &#11088;', '&#9733; 5.0'),
    # shared "Why choose" block (22 pages)
    ('All drivers licensed with enhanced DBS checks for your complete peace of mind.', 'All drivers are enhanced DBS-checked and licensed by Sheffield City Council.'),
    ('<h3 class="sora">Premium executive fleet</h3>', '<h3 class="sora">Mercedes executive fleet</h3>'),
    ('Executive Saloon, V-Class, 8-Seater Minibus and Rolls-Royce - all immaculately maintained.', 'Executive Saloon, V-Class, 8-Seater Minibus and a Rolls-Royce, all kept spotless.'),
    ('<h3 class="sora">Fixed transparent pricing</h3>', '<h3 class="sora">Fixed prices</h3>'),
    # email in one case everywhere (matches the schema)
    ('Admin@centralexecutivetransfers.co.uk', 'admin@centralexecutivetransfers.co.uk'),
    ('Admin&#64;centralexecutivetransfers.co.uk', 'admin&#64;centralexecutivetransfers.co.uk'),
    # route-page FAQs (10 pages): free waiting is 1 hour, not unlimited
    ('your chauffeur adjusts accordingly with no additional charge.', 'your chauffeur adjusts the pickup time. ' + WAIT_LINE),
    ('Absolutely. Central Executive Transfers operates 24 hours a day, 7 days a week, 365 days a year. Early morning departures and late-night arrivals are a core part of our service.',
     'Yes. Central Executive Transfers runs 24 hours a day, every day of the year, including early morning departures and late-night arrivals.'),
    ('We offer an Executive Saloon (Mercedes E-Class), an Executive V-Class, and an 8 Seater Minibus (Mercedes Vito). All modern, clean, and professionally maintained.',
     'An Executive Saloon (Mercedes E-Class), a Mercedes V-Class, an 8 Seater Minibus (Mercedes Vito) and a Rolls-Royce on request.'),
    ('Yes. We cover all of Sheffield and South Yorkshire including Rotherham, Barnsley, Doncaster, Chesterfield, Worksop, and surrounding towns.',
     'Yes. We cover Sheffield, Rotherham, Barnsley, Doncaster, Chesterfield, Worksop and the towns around them.'),
    # Chesterfield is in Derbyshire, not South Yorkshire
    ('We cover Sheffield and all of South Yorkshire including Rotherham, Barnsley, Doncaster, and Chesterfield', 'We cover Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield'),
    ('We cover all areas of Sheffield and South Yorkshire including Rotherham, Barnsley, Doncaster, and Chesterfield', 'We cover Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield'),
    ('<strong>all areas of Sheffield and South Yorkshire</strong> including Rotherham, Barnsley, Doncaster, and Chesterfield',
     '<strong>Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield</strong>'),
    # QA round (review/FINAL-QA.md)
    ('Your price is confirmed at booking. No hidden charges.', 'Your price is confirmed when you book.'),
    ('<h3>Luxury</h3>', '<h3>Rolls-Royce</h3>'),
    ('<h3 class="sora">Luxury</h3><p>Rolls-Royce or similar', '<h3 class="sora">Rolls-Royce</h3><p>Rolls-Royce Ghost or similar'),
    ('premium transfers to the UK', 'transfers to the UK'),
    ('Our Luxury Fleet', 'Our Fleet'),
    ('alt="Rolls-Royce luxury chauffeur Sheffield"', 'alt="Rolls-Royce chauffeur car, Sheffield"'),
    ('all UK airports. Fixed prices', 'all major UK airports. Fixed prices'),
    ('and all UK airports. Fixed prices', 'and other major UK airports. Fixed prices'),
    # round 2 (review/round2-seo-technical.md): terms charge waiting/tolls/parking, so no "no hidden charges"
    ('There is no surge pricing, no meter, and no hidden charges regardless of the time of day or night.', 'There is no surge pricing and no meter, day or night.'),
    ('All prices are fixed at the time of booking with no hidden charges or surcharges.', 'Your price is fixed when you book. Set holiday dates (Christmas, New Year, Halloween) carry a surcharge, which is included in your quote.'),
    ('All prices are fixed at the time of booking with no hidden charges.', 'Your price is confirmed when you book.'),
    ('All journeys are fixed-price with no hidden charges, and we include', 'Your price is confirmed when you book, and we include'),
    # round 2 compliance (review/round2-compliance.md)
    ('&middot; Verified Google review', '&middot; Google review'),
    ('<b>VAT</b> registered</span>', '<b>VAT</b> invoices available</span>'),
    ('VAT registered</div>', 'VAT invoices available</div>'),
    ('Your price is fixed when you book. No meters and no surge pricing.', 'Your price is fixed when you book. No meters.'),
    ('There is no surge pricing and no meter, day or night.', 'Your price is fixed when you book, with no meter. Set holiday dates (Christmas, New Year, Halloween) carry a surcharge, which is included in your quote.'),
    ('then waiting is charged.', 'then waiting is &pound;20 an hour (&pound;30 for larger vehicles), charged by the minute.'),
    ('Your price is confirmed at booking. No surge pricing, no meter, no surprises after the event.', 'Your price is confirmed at booking, with no meter and no surprises after the event.'),
    ('After that, waiting is charged.', 'After that, waiting is &pound;20 an hour (&pound;30 for larger vehicles), charged by the minute.'),
    ('<b>Fixed</b> prices, no hidden fees</span>', '<b>Fixed</b> prices, extras shown before you book</span>'),
    ('Sheffield to Edinburgh (approximately 3 to 3.5 hours), and Sheffield to Cardiff (approximately 2.5 to 3 hours)', 'Sheffield to Edinburgh (about 4.5 to 5 hours), and Sheffield to Cardiff (about 3 to 3.5 hours)'),
    ('Yes. Central Executive Transfers runs 24 hours a day, every day of the year,', 'Yes. Central Executive Transfers runs pre-booked journeys 24 hours a day, every day of the year,'),
    # ". Book online." keeps route metas within 160 characters
    (', 24/7. Book online."', ', 24/7."'),
]


PAGE = {
    'index': [
        ('alt="Executive Saloon"', 'alt="Mercedes E-Class executive saloon"'),
        ('alt="8 Seater Minibus"', 'alt="8 seater Mercedes Vito minibus"'),
        ('alt="Mercedes V-Class"', 'alt="Mercedes V-Class executive MPV"'),
        ('alt="Luxury Rolls-Royce"', 'alt="Rolls-Royce chauffeur car"'),
        ("Sheffield's premier executive chauffeur service &mdash; fixed-price airport transfers, corporate travel and luxury chauffeur hire. Real-time flight tracking, immaculate Mercedes, and licensed, vetted chauffeurs around the clock to Manchester, Heathrow and every UK airport. Arrive in a class of your own.",
         'Fixed-price airport transfers, corporate travel and chauffeur hire from Sheffield. Flight tracking, Mercedes cars and enhanced DBS-checked drivers, 24/7. Manchester Airport from &pound;105.'),
        ('One firm for every journey that matters &mdash; a 5am airport run or a full day of meetings, same car, same standard.',
         'One firm for every journey that matters. A 5am airport run or a full day of meetings, same car, same standard.'),
        ('We watch your flight and adjust &mdash; your chauffeur waits in arrivals with a name board, free of charge.',
         'We watch your flight and adjust. Your chauffeur waits in arrivals with a name board, with 1 hour of free waiting after landing.'),
        ("The price you're quoted is the price you pay. No meters, no surge, no hidden extras.",
         'Your price is fixed when you book. No meters and no surge pricing.'),
        ('<h3>24/7, any UK airport</h3><p>Early flight or a late landing &mdash; we run around the clock to Manchester, Heathrow and every UK airport.</p>',
         '<h3>24/7, all major UK airports</h3><p>Early flight or a late landing, we run around the clock to Manchester, Heathrow and all major UK airports.</p>'),
        ('A fully licensed operator with vetted, professional chauffeurs &mdash; never a gig-economy stranger.',
         'Every chauffeur is enhanced DBS-checked and licensed by Sheffield City Council.'),
        ('a single point of contact &mdash; set up in minutes.', 'a single point of contact. Set up in minutes.'),
        ('Get a fixed price in seconds &mdash; or open a business account for your whole team.', 'Get a fixed price in seconds, or open a business account for your whole team.'),
        ('<a href="/executive-chauffeur-sheffield">VIP chauffeur Sheffield <span>&rarr;</span></a>', '<a href="/long-distance-chauffeur-sheffield">Long distance chauffeur <span>&rarr;</span></a>'),
        ('<title>Sheffield Chauffeur Service and Airport Transfers | CET</title>', '<title>Central Executive Transfers | Executive Transfers Sheffield</title>'),
        ('<h1>Sheffield Chauffeur &amp; <span class="shine">Airport Transfers</span></h1>', '<h1>Executive Transfers <span class="shine">Sheffield</span></h1>'),
    ],
    'booking': [
        ('<title>Book an Airport Transfer Sheffield | Instant Price | CET</title>', '<title>Book Your Executive Transfer | Instant Fixed Price | CET</title>'),
        ('<h1>Reserve your <span class="shine">driver</span></h1>', '<h1>Book your <span class="shine">executive transfer</span></h1>'),
        ('No hidden fees &mdash; the price you see is the price you pay.', 'Your price is fixed when you book.'),
    ],
    'airport-transfers-sheffield': [
        ('<p>Other areas and vehicles: enter your postcode in the booking form for an instant price.',
         '<p>Prices are to the airport. Collections from the airport add &pound;10 for meet and greet. Need a VAT invoice? 20% VAT is added at checkout. Other areas and vehicles: enter your postcode in the booking form for an instant price.'),
        ('<h2 class="sec">Airport Transfers from Sheffield</h2>', '<h2 class="sec">Airport Taxis and Executive Airport Transfers from Sheffield</h2>'),
        ('Is Doncaster Sheffield Airport open to passengers?', 'Is there an airport in Sheffield?'),
        ('No. Doncaster Sheffield Airport is closed to passengers for now, with plans to reopen in a few years. We serve Manchester, Leeds Bradford and East Midlands instead.',
         'Sheffield has no passenger airport of its own. Doncaster Sheffield Airport is closed to passengers for now, with plans to reopen in a few years, so we take Sheffield travellers to Manchester, Leeds Bradford and East Midlands.'),
        ('Airport Transfers Sheffield | Fixed Prices, All UK Airports', 'Airport Transfers Sheffield | Fixed Prices to UK Airports'),
        ('Fixed prices to every UK airport &bull;', 'Fixed prices to all major UK airports &bull; 1 hour free waiting &bull;'),
        ('Our company is licensed by Sheffield City Council, and every driver is enhanced DBS-checked.', 'Every driver is enhanced DBS-checked and licensed by Sheffield City Council.'),
        ('Yes. Child seats are available on request when you book, in our Mercedes Executive saloon, V-Class or 8-seat minibus.', CHILD_SEAT),
    ],
    'barnsley-airport-transfers': [
        ('<title>Airport Transfers Barnsley | Fixed Price Chauffeur | CET</title>', '<title>Barnsley Chauffeur Hire and Airport Transfers | CET</title>'),
        ('<h1>Barnsley Airport Transfers <span>Fixed Price, Every Time</span></h1>', '<h1>Barnsley Chauffeur Hire <span>and Airport Transfers</span></h1>'),
        ('Yes. Child seats are available on request when you book. Choose an Executive saloon, V-Class or 8-seat minibus to suit your family or group.', CHILD_SEAT),
        ('Yes. We are licensed by Sheffield City Council and every driver is enhanced DBS-checked. Our fleet is Mercedes, plus a Rolls-Royce for special occasions.',
         'Yes. Every driver is enhanced DBS-checked and licensed by Sheffield City Council. Our fleet is Mercedes, plus a Rolls-Royce for special occasions.'),
    ],
    'rotherham-airport-transfers': [
        ('Dinnington and every postcode from S60 to S66', 'Dinnington and across S60 to S66 and S25'),
    ],
    'doncaster-airport-transfers': [
        ('<title>Airport Transfers Doncaster | Fixed Price Chauffeur | CET</title>', '<title>Doncaster Chauffeur Service and Airport Transfers | CET</title>'),
        ('<h1>Doncaster Airport Transfers <span>Fixed Price, Every Time</span></h1>', '<h1>Doncaster Chauffeur Service <span>and Airport Transfers</span></h1>'),
        ('and all DN postcodes we serve', 'and postcodes DN1 to DN12'),
        ('Doncaster travellers mostly use Leeds Bradford, East Midlands or Manchester.', 'From Doncaster we run to Leeds Bradford, East Midlands and Manchester.'),
    ],
    'executive-chauffeur-sheffield': [
        ('a professional, uniformed driver in a premium vehicle.', 'a professional, uniformed driver in an executive Mercedes or our Rolls-Royce.'),
        ("Sheffield's Premier Executive Chauffeur Service", "Executive Chauffeur Service in Sheffield"),
        ('<h1>Executive Chauffeur Sheffield <span>Professional, Licensed, Discreet</span></h1>', '<h1>Chauffeur Service Sheffield <span>Professional, Licensed, Discreet</span></h1>'),
        ('Central Executive Transfers provides a premium executive chauffeur service across Sheffield and South Yorkshire.', 'Central Executive Transfers provides executive car hire with a licensed chauffeur across Sheffield and South Yorkshire, for executive travel to airports, meetings and events.'),
    ],
    'corporate-travel-sheffield': [
        ('We serve businesses across all sectors including legal, finance, healthcare, technology, engineering, and professional services throughout Sheffield and South Yorkshire.',
         'Businesses of any size across Sheffield and South Yorkshire, from manufacturing and engineering firms to offices and professional services.'),
        ('<h2 class="sec">Sheffield Corporate Travel Services</h2>', '<h2 class="sec">Corporate Chauffeur Service in Sheffield</h2>'),
        ('Central Executive Transfers delivers comprehensive corporate travel solutions for businesses of all sizes across Sheffield and South Yorkshire.', 'Our corporate chauffeur service covers airport transfers, client meetings and events for businesses across Sheffield and South Yorkshire.'),
        ('We currently serve corporate clients across Sheffield including companies in legal, finance, manufacturing, healthcare, and technology sectors. Our active corporate accounts include businesses in Rotherham, Barnsley, Doncaster, and Chesterfield.',
         'We run monthly-invoiced accounts for businesses across Sheffield and South Yorkshire, from manufacturing and engineering firms to offices.'),
        ('alt="Executive Chauffeur Sheffield - Corporate Transfer"', 'alt="Corporate chauffeur collecting a business traveller in Sheffield"'),
    ],
    'gallery': [
        ('plus luxury cars for weddings and VIP travel.', 'plus a Rolls-Royce for weddings and special occasions.'),
        ('plus a Rolls-Royce for weddings and VIP travel.', 'plus a Rolls-Royce for weddings and special occasions.'),
        ('Our Executive Fleet &amp; Luxury Transfer Gallery', 'Our Executive Fleet &amp; Gallery'),
        ('Executive Car Hire Sheffield | Our Luxury Fleet | CET', 'Our Fleet | Mercedes E-Class, V-Class and Rolls-Royce | CET'),
    ],
    'prom-wedding-chauffeur-sheffield': [
        ('Rolls Royce Ghost</strong> - the most prestigious', 'Rolls-Royce Ghost</strong> (or a similar Rolls-Royce if ours is unavailable), the most prestigious'),
        ('Rolls Royce Ghost', 'Rolls-Royce Ghost'),
        ('with our immaculate Mercedes fleet', 'with our Mercedes fleet and a Rolls-Royce'),
        ('with immaculate executive Mercedes cars', 'with executive Mercedes cars or a Rolls-Royce'),
        ('Prom Car Hire Sheffield | Wedding &amp; Prom Chauffeurs | CET', 'Prom &amp; Wedding Chauffeur Sheffield | Rolls-Royce | CET'),
        ('Prom &amp;amp; Wedding', 'Prom and Wedding'),
        ('and professional drivers. Arrive in style. Book online today.', 'and professional chauffeurs. Book online today.'),
        ('our immaculate Mercedes fleet and Rolls Royce Ghost ensure you arrive in style and comfort.', 'our well-presented Mercedes fleet and Rolls-Royce Ghost get you there on time and in comfort.'),
        ('Arrive at your venue in absolute luxury, with a professionally presented chauffeur, immaculate interior, and an entrance that will never be forgotten.',
         'Arrive at your venue with a professionally presented chauffeur and a spotless interior.'),
    ],
    'mercedes-vclass-hire-sheffield': [
        ('8-seater luxury MPV', '8-seater executive MPV'),
        ('is a premium executive MPV', 'is an executive MPV'),
        ('The interior is premium throughout,', 'The interior is well-finished throughout,'),
        ('and premium group journeys.', 'and group journeys.'),
    ],
    'chesterfield-airport-transfers': [
        ('<title>Airport Transfers Chesterfield | Fixed Price Chauffeur | CET</title>', '<title>Chesterfield Chauffeur Service and Airport Transfers | CET</title>'),
        ('<h1>Chesterfield Airport Transfers <span>Fixed Price, Every Time</span></h1>', '<h1>Chesterfield Chauffeur Service <span>and Airport Transfers</span></h1>'),
    ],
    'open-account': [
        ('<h1>Open a business account <span>Corporate travel, invoiced monthly.</span></h1>', '<h1>Open a business account <span>Invoiced monthly, with VAT invoices.</span></h1>'),
    ],
    'minibus-hire-sheffield': [
        ('<h2 class="sec">Sheffield Executive Minibus Hire - Mercedes Vito</h2>', '<h2 class="sec">Airport Minibus Hire in Sheffield, With Driver</h2>'),
        ('alt="Central Executive Transfers Sheffield - Premium Fleet"', 'alt="8 seater Mercedes minibus for group travel in Sheffield"'),
    ],
    'long-distance-chauffeur-sheffield': [
        ('alt="Central Executive Transfers Sheffield - Premium Fleet"', 'alt="Mercedes executive car on a long distance chauffeur journey from Sheffield"'),
    ],
    'sheffield-to-manchester-airport-transfers': [
        ('<title>Sheffield to Manchester Airport Transfer | Fixed Price | CET</title>', '<title>Sheffield to Manchester Airport Taxi | From £105 | CET</title>'),
        ('follows the M1 northbound via the M67 corridor.', 'usually crosses the Pennines on the A628 and M67, or takes the M1 and M62, depending on traffic.'),
    ],
}


def link_towns(h):
    """Town names in the route pages' coverage line become links (no extra words)."""
    def repl(m):
        inner = m.group(1)
        for town, url in TOWN_LINKS.items():
            inner = re.sub(rf'\b{town}\b(?![^<]*</a>)', f'<a href="{url}">{town}</a>', inner, count=1)
        return '<strong>' + inner + '</strong>'
    return re.sub(r'<strong>(Sheffield, Rotherham, Barnsley, Doncaster,? and Chesterfield|Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield)</strong>', repl, h)


def rebuild_faq_schema(h):
    vis = re.findall(r'<button class="faq-q"[^>]*>(.*?)<span class="faq-plus"[^>]*>\+</span></button><div class="faq-a">(.*?)</div>', h, re.S)
    if not vis:
        return h
    clean = lambda s: re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', '', s))).strip()
    data = {'@context': 'https://schema.org', '@type': 'FAQPage', 'mainEntity': [
        {'@type': 'Question', 'name': clean(q), 'acceptedAnswer': {'@type': 'Answer', 'text': clean(a)}} for q, a in vis]}
    block = '<script type="application/ld+json">\n' + json.dumps(data, ensure_ascii=False) + '\n</script>'
    pat = re.compile(r'<script type="application/ld\+json">\s*\{[^<]*?"@type":\s*"FAQPage".*?</script>', re.S)
    return pat.sub(lambda m: block, h, count=1) if pat.search(h) else h


EXTRA_FAQ = {
    'executive-chauffeur-sheffield': ('Do you offer a VIP chauffeur service?', 'Yes. Discreet, experienced chauffeurs and our Rolls-Royce for VIP travel, with a fixed price agreed when you book.'),
}


def add_faq(h, q, a):
    if q in h:
        return h
    items = list(re.finditer(r'<div class="faq-item"><button class="faq-q"[^>]*>.*?</div></div>', h, re.S))
    if not items:
        return h
    last = items[-1]
    tpl = last.group(0)
    new = re.sub(r'(<button class="faq-q"[^>]*>).*?(<span class="faq-plus")', lambda m: m.group(1) + q + m.group(2), tpl, count=1, flags=re.S)
    new = re.sub(r'(<div class="faq-a">).*?(</div></div>)$', lambda m: m.group(1) + a + m.group(2), new, count=1, flags=re.S)
    return h[:last.end()] + new + h[last.end():]


def apply(page, h):
    for a, b in EVERYWHERE:
        h = h.replace(a, b)
    for a, b in PAGE.get(page, []):
        h = h.replace(a, b)
    town = page.replace('-airport-transfers', '')
    if page.startswith('sheffield-to-'):
        key = page[len('sheffield-to-'):-len('-airport-transfers')]
        price = ROUTE_PRICE.get(key)
        if price:
            h = h.replace('<p class="hero-sub">Fixed prices &bull; Flight tracking &bull; 24/7 service</p>',
                          f'<p class="hero-sub">From &pound;{price} fixed to the airport &bull; Flight tracking &bull; 1 hour free waiting &bull; 24/7</p>')
            # self-contained price answer (quotable on its own)
            def price_answer(m):
                nums = re.findall(r'(?:£|&pound;|&#163;)(\d+)', m.group(0))
                if len(nums) < 3:
                    return m.group(0)
                name = re.search(r'How much does a (Sheffield to [^<?]+?) transfer cost\?', h)
                route = name.group(1) if name else 'This'
                return (f'<div class="faq-a">A {route} transfer costs &pound;{nums[0]} in an Executive Saloon, &pound;{nums[1]} in an 8 Seater Minibus '
                        f'and &pound;{nums[2]} in a Mercedes V-Class. Collections from the airport add &pound;10 for meet and greet in arrivals. Prices are fixed when you book.</div>')
            h = re.sub(r'<div class="faq-a">(?:Our fixed prices are: )?Executive Saloon (?:£|&#163;)\d+, 8 Seater Minibus (?:£|&#163;)\d+, Executive V-Class (?:£|&#163;)\d+\.[^<]*</div>', price_answer, h)
        h = link_towns(h)
    if town in TOWN_META:
        h = re.sub(r'<meta name="description" content="[^"]*"', f'<meta name="description" content="{TOWN_META[town]}"', h, count=1)
    if town in TOWN_META:
        # Service schema names the same airports as the meta description
        airports = re.search(r' to (.+?)\. Fixed', TOWN_META[town]).group(1)
        h = re.sub(r'"description": "Executive airport transfers from [A-Za-z]+ to [^"]*"',
                   f'"description": "Executive airport transfers from {town.capitalize()} to {airports}. Fixed prices, 24/7 service."', h)
    if town in AREAS:
        h = re.sub(r'<p>Areas we cover: [^<]*</p>', f'<p>{AREAS[town]}</p>', h, count=1)
        name = town.capitalize()
        h = h.replace(f'<h2 class="sec">{name} Airport Transfers, Fixed Price</h2>', f'<h2 class="sec">Airport transfers from {name}</h2>')
        h = h.replace('<p class="hero-sub">Fixed prices &bull; Flight tracking &bull; 24/7 service &bull; All UK airports</p>',
                      '<p class="hero-sub">Fixed prices &bull; Flight tracking &bull; 1 hour free waiting &bull; 24/7</p>')
        more = ('<p>Also Heathrow, Gatwick, Stansted, Luton, Birmingham, Liverpool and Newcastle. '
                f'<a href="{SITE}/airport-transfers-sheffield">See all airport fares</a>.</p>')
        if 'See all airport fares' not in h:
            h = re.sub(r'(<p>Popular airports from ' + name + r': .*?</p>)', lambda m: m.group(1) + ' ' + more, h, count=1, flags=re.S)
    if page == 'airport-transfers-sheffield' and 'Gatwick Airport</a>' not in h:
        # the four airports missing from the fare list, same row format as the others
        row = re.search(r'<tr><t[dh][^>]*><a href="[^"]*sheffield-to-heathrow-airport-transfers">Heathrow Airport</a></t[dh]>.*?</tr>', h, re.S)
        if row:
            extra = ''
            for key, label in [('gatwick', 'Gatwick Airport'), ('stansted', 'Stansted Airport'), ('luton', 'Luton Airport'), ('newcastle', 'Newcastle Airport')]:
                r = row.group(0).replace('sheffield-to-heathrow-airport-transfers', f'sheffield-to-{key}-airport-transfers').replace('Heathrow Airport', label)
                r = re.sub(r'from (?:£|&pound;)\d+', f'from £{ROUTE_PRICE[key]}', r)
                extra += r
            h = h.replace(row.group(0), row.group(0) + extra, 1)
    if page == 'airport-transfers-sheffield':
        # Manchester first (the most-booked route), then cheapest to dearest (directors, 9 Dec 2026)
        tb = re.search(r'(<tbody>)(.*?)(</tbody>)', h, re.S)
        if tb:
            rows = re.findall(r'<tr>.*?</tr>', tb.group(2), re.S)
            def key(r):
                price = int(re.search(r'from (?:£|&pound;)(\d+)', r).group(1))
                return (0 if 'Manchester Airport' in r else 1, price)
            if rows and all(re.search(r'from (?:£|&pound;)\d+', r) for r in rows):
                h = h.replace(tb.group(0), tb.group(1) + ''.join(sorted(rows, key=key)) + tb.group(3), 1)
    if page in EXTRA_FAQ:
        h = add_faq(h, *EXTRA_FAQ[page])
    if page.startswith('sheffield-to-'):
        key = page[len('sheffield-to-'):-len('-airport-transfers')]
        price = ROUTE_PRICE.get(key)
        m = re.search(r'<meta name="description" content="([^"]*)"', h)
        if price and m and 'From £' not in m.group(1) and len(html.unescape(m.group(1))) + len(f'From £{price}. ') <= 158:
            h = h.replace(m.group(0), f'<meta name="description" content="From £{price}. {m.group(1)}"', 1)
    # meta keywords: ignored by Google, reads as stuffing
    h = re.sub(r'\s*<meta name="keywords" content="[^"]*"\s*/?>', '', h)
    return rebuild_faq_schema(h)
