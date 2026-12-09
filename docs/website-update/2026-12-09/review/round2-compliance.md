# Round 2: UK compliance review (version 4 pages)

Reviewer: compliance. Scope: the 29 pages in `updated/`, checked against the booking widget they embed
(`resources/views/widget/book.blade.php`) and the live pricing config (`config/cet.php`), because the
pages make promises the widget has to keep. These are text and legal points, so I worked from the
page text and source; a render doesn't change any of them. Local files only. I edited no pages.

**Nearly every item below is on the live site today too** ("also live"). The update hasn't caused
them. It's just the cheapest moment to fix them.

**Rule names used.** CPUTR 2008 was replaced on 6 April 2025 by the **Digital Markets, Competition
and Consumers Act 2024 (DMCC), Part 4 Chapter 1** (s.226 misleading actions, s.227 misleading
omissions, including the material information required in an "invitation to purchase": trader
identity and geographical address, and a total price that includes taxes and mandatory charges;
Schedule 20 banned practices, including the fake and misleading review practices). CMA guidance:
CMA207 (unfair commercial practices, including drip pricing) and CMA208 (fake reviews).

Legend: **MUST** = a legal requirement, or a claim that is untrue as worded. **SHOULD** = real
risk or a conflict with your own terms. **NICE** = good practice.

---

## MUST

### 1. Company details: no company number, registered office, VAT number or licensing authority on any page (also live)
**Pages:** all 29. The footer only says `&copy; 2026 Central Executive Transfers Ltd. All rights reserved.`

**What the law requires:**
- **Company, Limited Liability Partnership and Business (Names and Trading Disclosures) Regulations
  2015, regs 24–25:** a company's website must show its registered name, **the part of the UK it is
  registered in, its company number and its registered office address.** This isn't optional, and
  being a service-area business doesn't exempt you.
- **Electronic Commerce (EC Directive) Regulations 2002, reg 6(1):** the following must be "easily,
  directly and permanently accessible": the trader's name, the geographic address where it is
  established, email, company number, **VAT number** (reg 6(1)(g)), and, because private hire is a
  licensed activity, **the supervisory authority** (reg 6(1)(e)), which here is Sheffield City Council.
- **DMCC s.227:** route pages that show a price and a Book button are "invitations to purchase". For
  those, the trader's identity and geographical address count as material information.

**What it does NOT require:** a street address in the header, on the contact block, in schema, or on
Google Business Profile. The legal address is the **registered office**, and it can be your
accountant's or a registered-office service's address. Since the Economic Crime and Corporate
Transparency Act 2023 (from 4 March 2024) it must be an "appropriate address" (post must reach you;
a PO box is not allowed). Putting it in a small legal line keeps you a service-area business for
SEO. Keep it out of the JSON-LD `address` and never mark it up as `PostalAddress`.

**Least intrusive compliant fix:** one small grey line in every footer, directly above the `&copy;` line:
```html
<p class="cet-legal" style="font-size:12px;opacity:.7;margin:0 0 6px">Central Executive Transfers Ltd, registered in England and Wales no. 15749931, VAT no. GB[VAT NUMBER]. Central Executive Transfers PVT LTD, registered in England and Wales no. [NUMBER]. Registered office: [REGISTERED OFFICE ADDRESS]. Private hire operator licence OP037, Sheffield City Council.</p>
```
If the directors won't have even that on every page, the minimum is a footer link `Company info`
on every page that goes to a short section at the top of the Terms page with the same sentence. A
link in every footer counts as "permanently accessible" under reg 6. The registered office must
then appear on that page. (Company no. 15749931 has no SC/NI prefix, so it is registered in
England and Wales.) The CHANGES.md open question, "show company number and OP037?", is not
optional: the answer is yes.

### 2. The site never says which company the customer contracts with, and that may be a licensing problem (also live)
**Pages:** terms-and-conditions, cancellation-policy, privacy-policy, booking.
The Terms (s.1) and Cancellation page name only "Central Executive Transfers Ltd". The privacy page
names no company at all. But the booking system routes every **non-VAT** booking (most consumers)
to **Central Executive Transfers PVT LTD**, which takes the payment through Stripe and issues the
invoice (`Booking::billingEntity()`).

- **Consumer law (DMCC s.227; Consumer Rights Act 2015 s.50, where information given becomes a
  contract term):** the customer is told they contract with Ltd, then gets charged and invoiced by
  a different company that the site never mentions. The trader's identity is material information.
- **Licensing (Local Government (Miscellaneous Provisions) Act 1976 s.46(1)(d), with "operate" defined
  in s.80 as making provision for inviting or accepting bookings):** if PVT LTD is the party that
  accepts the booking, PVT LTD is "operating" private hire and needs **its own operator licence**.
  OP037 covers only the company it was issued to. **Ask Sheffield City Council licensing or a
  licensing solicitor before relying on this structure.** The usual safe set-up is that Ltd
  (OP037) accepts every booking as operator, and PVT LTD only collects payment as Ltd's agent.

**Fix (Terms, new 1.2; repeat the same sentence at the top of the Cancellation and Privacy pages):**
> 1.2 Your booking is accepted by Central Executive Transfers Ltd (company no. 15749931), the licensed private hire operator (Sheffield City Council licence OP037). If you do not ask for a VAT invoice, payment is collected and invoiced by our sister company Central Executive Transfers PVT LTD (company no. [NUMBER]) on our behalf. If you ask for a VAT invoice, Central Executive Transfers Ltd invoices you directly. Registered office for both: [REGISTERED OFFICE ADDRESS].

(Only use this wording if it matches what the solicitor or council confirms.)

### 3. Google tags fire before any cookie consent (PECR reg 6) (also live)
**Pages:** 26 pages load Google Tag Manager `GTM-WHH77L45` on page load. index, booking and gallery
load GA4 `gtag/js?id=G-HJ3FR5PRNW` directly. There's no consent banner and no consent default on
any page. The widget comments show GTM includes the **Conversion Linker** (`_gcl_aw` ad-click
cookie), which is an advertising cookie.

**Rule:** Privacy and Electronic Communications Regulations 2003, reg 6. Non-essential cookies need
prior consent. The Data (Use and Access) Act 2025 adds an exception for analytics used only to
improve your own site, but it only applies with clear information and a simple way to object, and
it **never covers advertising cookies such as `_gcl_*`**. Check that it's in force before you rely
on it. Today the site gives neither the information nor the opt-out, and the privacy page says
"control cookies through your browser settings", which the ICO says does not count as consent.

**Fix:**
1. Put this first in `<head>` on every page, before the GTM or gtag snippet:
```html
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}
gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',wait_for_update:500});
try{if(localStorage.getItem('cet_cookies')==='yes'){gtag('consent','update',{analytics_storage:'granted'});}}catch(e){}</script>
```
2. Add a small bottom bar (dark/gold, one line) on first visit:
```html
<div id="cet-cookie" role="region" aria-label="Cookies" hidden>We use analytics cookies to see how the site is used. <button type="button" data-c="yes">Accept</button> <button type="button" data-c="no">Reject</button> <a href="/privacy-policy#cookies">Details</a></div>
<script>(function(){var b=document.getElementById('cet-cookie'),v;try{v=localStorage.getItem('cet_cookies')}catch(e){}if(!v)b.hidden=false;b.addEventListener('click',function(e){var c=e.target.getAttribute('data-c');if(!c)return;try{localStorage.setItem('cet_cookies',c)}catch(e){}if(c==='yes')gtag('consent','update',{analytics_storage:'granted'});b.hidden=true;});})();</script>
```
   Accept and Reject must look equally prominent (ICO guidance). Add a `Cookie settings` footer link
   that clears `cet_cookies` and shows the bar again.
3. Ads have stopped (4 Nov 2026), so remove the Conversion Linker and any Ads tags from the GTM
   container. Load GA4 once, through GTM, on all pages. At the moment three pages load it a second
   way.

### 4. The privacy policy is missing most of what UK GDPR Art 13 requires (also live)
**Page:** privacy-policy. It doesn't name the controller (just "Central Executive Transfers", with no
company, number or address). It doesn't list who receives the data, give retention periods,
mention the right to complain to the ICO, or cover international transfers. It says nothing about
cookies or analytics by name, the masked call/SMS line, the AI phone assistant, or tracking links.

**Rule:** UK GDPR Art 13(1)(a), (c)–(f) and Art 13(2)(a), (b), (d); PECR reg 6 (cookie information).

**Fix:** replace sections 1, 6, 7, 8 and 12, and add 6a, with this text (short, plain):
> **1. Who we are.** Central Executive Transfers Ltd (company no. 15749931) and Central Executive Transfers PVT LTD (company no. [NUMBER]) are the controllers of your data. Registered office: [REGISTERED OFFICE ADDRESS]. Contact: admin@centralexecutivetransfers.co.uk, 0114 399 8242. ICO registration: [ZA…].
>
> **6. Who we share it with.** Your driver (name, pickup details and a masked phone line, never your real number); our payment providers Square and Stripe; Google (maps and address lookup, and website analytics if you accept cookies); Twilio (the masked call and text line between you and your driver); our email and hosting providers; and, if you ask us to, another licensed operator who covers your journey. Some of these providers process data in the USA under UK-approved safeguards (the UK–US data bridge or standard contract clauses).
>
> **6a. Calls and messages.** Texts on the masked driver line may be reviewed by our directors to settle disputes or for safety. [If the AI phone assistant is live:] Calls to our office may be answered by an automated assistant, and what you say is transcribed so we can take your booking.
>
> **7. How long we keep it.** Booking and invoice records: 6 years (tax law). Driver location data for a journey: 90 days. Other enquiries: 12 months.
>
> **8. Cookies.** We use essential cookies to make booking work. With your consent, we use Google Analytics cookies to see how the site is used. You can change your choice at any time using "Cookie settings" at the bottom of every page.
>
> **12. Complaints.** Contact us first. You can also complain to the Information Commissioner's Office: ico.org.uk, 0303 123 1113.

Add `id="cookies"` to the section 8 heading. Change "Last updated" to the publish date.
(Retention figures: 90 days for GPS matches `cet:prune-gps`. Confirm the others with the
directors before publishing.)

### 5. Airport collections cost £10 more than the headline price says (drip pricing)
**Pages:** all 10 `sheffield-to-*` route pages, airport-transfers-sheffield, index.
The widget adds a **mandatory £10 meet and greet** to every airport pickup and won't let the
customer remove it. Its own code comment says: "Meet & greet is mandatory on an arrival and baked
into the price", with `cet.surcharges.meet_greet` = 10. But the pages advertise meet and greet as
part of the service alongside a flat price:
- route FAQ: `A Sheffield to Manchester Airport transfer costs £105 in an Executive Saloon, £140 in an 8 Seater Minibus and £165 in a Mercedes V-Class. Prices are fixed when you book.` (Repeated on every route page with that route's figures. A customer collected from the airport actually pays £115.)
- hub hero: `Fixed prices to all major UK airports • 1 hour free waiting • Flight tracking • Meet & greet`, followed by a table of `from £105`.

**Rules:** CAP Code 3.18 (quoted prices must include non-optional charges that apply to all or most
buyers); CAP 3.22 ("from" prices must not exaggerate availability); DMCC s.227 and CMA207 (drip
pricing: a mandatory charge must be in the headline price).

**Fix (short):**
- Route FAQ answer, replacing the template on all 10 pages (and the matching `acceptedAnswer` text in the FAQPage JSON-LD, word for word):
  > `A Sheffield to [Airport] transfer costs £[X] in an Executive Saloon, £[Y] in an 8 Seater Minibus and £[Z] in a Mercedes V-Class. Collections from the airport add £10 for meet and greet in arrivals. Prices are fixed when you book.`
- Route hero line: `From &pound;105 fixed &bull; Flight tracking &bull; 1 hour free waiting &bull; 24/7` → `From &pound;105 fixed to the airport &bull; Flight tracking &bull; 1 hour free waiting &bull; 24/7`
- Hub, after the table: replace `Other areas and vehicles: enter your postcode in the booking form for an instant price.` with `Prices are to the airport. Collections from the airport add £10 for meet and greet. Other areas and vehicles: enter your postcode for an instant price.`

(The other way to fix it is to build the £10 into the fare in both directions and stop showing it
as a line item. Then the current copy is fine as it stands.)

### 6. "No surcharges" and "regardless of the time of day or night" are untrue (also live)
**Pages:**
- mercedes-vclass-hire-sheffield FAQ: `Yes. All prices are fixed at the time of booking with no hidden charges or surcharges.`
- event-chauffeur-sheffield FAQ: `There is no surge pricing, no meter, and no hidden charges regardless of the time of day or night.`
- index: `Your price is fixed when you book. No meters and no surge pricing.`

The pricing config applies date surcharges every year: Halloween +60%, Christmas Eve +25%,
Christmas Day and Boxing Day +50%, New Year's Eve +25% to +50%, New Year's Day +50% to +80%. On
top of those, `PricingRuleEngine` has bank-holiday and night uplifts. Terms 3.7 also reserves a
bank-holiday surcharge.

**Rules:** CAP 3.1 and 3.7 (misleading, unsubstantiated); DMCC s.226.

**Fix:**
- V-Class FAQ → `Yes. Your price is fixed when you book. Set holiday dates (Christmas, New Year, Halloween) carry a surcharge, which is included in your quote.`
- Event FAQ → `Yes. Your price is fixed when you book, with no meter. Set holiday dates (Christmas, New Year, Halloween) carry a surcharge, which is included in your quote.`
- index → `Your price is fixed when you book. No meters.` ("Surge pricing" means demand pricing, so the old sentence isn't strictly false. But with +80% on New Year's Day, it invites a complaint.)
- Update both FAQ answers in the FAQPage JSON-LD as well.

### 7. Terms 3.1 says prices include VAT, but the widget adds 20% VAT; the "VAT registered" badge is misleading (Terms also live)
**Pages:** terms-and-conditions 3.1: `All prices quoted are inclusive of VAT where applicable.` The
widget's VAT question reads: `Yes — I'll reclaim VAT (20% VAT added, VAT invoice provided)`. So a
£105 fare costs a VAT-invoice customer £126. Meanwhile the hero badge `VAT registered` appears on
every page, but most consumers are contracted with PVT LTD, which charges no VAT.

**Rules:** CAP 3.18 (consumer prices must include VAT; business-only prices may exclude it, but must
say so prominently); DMCC s.226; CRA 2015 s.50 (the Terms say one thing and the checkout does
another).

**Fix:**
- Terms 3.1 → `3.1 Our standard prices are the full price you pay; no VAT is added. If you ask for a VAT invoice, your booking is supplied by Central Executive Transfers Ltd and VAT at 20% is added to the price, shown before you book.`
- Hub, after the table (combine with item 5): `Need a VAT invoice? 20% VAT is added at checkout.`
- Badge: `VAT registered` → `VAT invoices available` (hero badges and footer trust line on all pages).
- Aside for the directors (not a website point): run the two-company VAT split past your
  accountant. HMRC can treat artificially separated businesses as one (VAT Act 1994, Sch 1 para 2).

### 8. "Verified Google review" claims a verification that doesn't happen (also live)
**Page:** index, 5 times: `gray bones &middot; Verified Google review`, and the same for the others.
Google doesn't verify that a reviewer actually travelled. "Verified" tells the reader someone checked.

**Rules:** DMCC Schedule 20 (banned: publishing consumer reviews in a misleading way) and CMA208;
CAP 3.1.

**Fix:** `Verified Google review` → `Google review` (all 5). Keep the "See all reviews on Google" link.

### 9. Terms 3.7 doesn't match the surcharges you actually charge
**Page:** terms-and-conditions 3.7: `Bookings made on UK bank holidays (including Christmas Eve, ... New Year's Day) may be subject to a surcharge.`
Halloween (+60%) isn't a bank holiday and isn't mentioned. The percentages aren't given, and the
surcharge depends on the journey date, not the date you book.

**Rules:** CRA 2015 s.68 (transparency) and s.50; DMCC s.227.

**Fix:** `3.7 Journeys on these dates carry a surcharge, included in your quote: Halloween (31 Oct) +60%; Christmas Eve +25%; Christmas Day and Boxing Day +50%; New Year's Eve +25% (from 6pm +50%); New Year's Day +80% until 6am, then +50%. Other UK bank holidays may carry a surcharge, also shown in your quote.`

### 10. The checkout button must say the customer is agreeing to pay (CCRs reg 14)
**Where:** the booking widget (it's embedded in `booking.html` and every page's booking box).
The final button reads `Book now`.

**Rule:** Consumer Contracts (Information, Cancellation and Additional Charges) Regulations 2013.
Reg 6 takes passenger transport out of most of the Regulations, **but the "obligation to pay"
button rule (reg 14(3)–(4)) and the additional-payments rule (reg 40) still apply.** The button has
to say "order with obligation to pay" or something equally unambiguous. "Book now" alone is weak.
(There's no 14-day cooling-off right for passenger transport, so you don't need to add one. The
Cancellation page as written is the right place for cancellation terms.)

**Fix:** button text `Book now` → `Book and pay £[total]` (or `Confirm booking – I agree to pay`
when paying cash to the driver).

---

## SHOULD

### 11. "Every driver is licensed by Sheffield City Council" conflicts with subcontracting (Terms 5.3)
**Pages:** index, all town pages, the hub, all route pages ("All drivers are enhanced DBS-checked
and licensed by Sheffield City Council"), and executive-chauffeur (`All Central Executive Transfers
chauffeurs are fully licensed by Sheffield City Council`).
Terms 5.3 allow subcontracting "to a trusted third-party licensed private hire operator", and 5.4
says drivers are licensed by "the relevant licensing authority". A covering operator's driver may
be licensed by Rotherham, Barnsley or elsewhere. That makes the absolute claim untrue on those
journeys (CAP 3.7).

**Fix:** keep the marketing claim. Add to Terms 5.3: `If another operator covers your journey, their driver will hold a private hire licence from their own council, which includes an enhanced DBS check.` If cover drivers aren't all Sheffield-licensed, change the marketing wording to `Our chauffeurs are enhanced DBS-checked and licensed by Sheffield City Council.`

### 12. "We watch your flight and adjust" vs Terms 4.3–4.4, which make the customer responsible for telling you
**Pages:** index (`We watch your flight and adjust.`), route FAQs (`If your flight is delayed or lands
ahead of schedule your chauffeur adjusts the pickup time.`). Terms 4.3 make free adjustment
conditional on the customer notifying you, and 4.4 charge the full fare if a cancellation is
notified late. A customer who relies on the marketing could lose out (CRA 2015 s.50; DMCC s.226).

**Fix:** Terms 4.3 → `4.3 If you gave us your flight number, we track it and adjust your pickup to the actual landing time at no extra charge. If you did not, please tell us about any delay as soon as you can.` Leave 4.4 (cancelled flights) as it is.

### 13. Waiting charges are mentioned but the rate is never given
**Pages:** hub, Doncaster and Rotherham FAQs (`After that, waiting is charged.`), Terms 3.4 and 4.2
(`our standard waiting rate`). The config sets £20 an hour for Executive and £30 an hour for the
Minibus, V-Class and Rolls-Royce, charged by the minute. Via stops bill from arrival.

**Rules:** CRA 2015 s.68 (transparency) and s.50; CAP 3.17.

**Fix:**
- FAQ: `After that, waiting is charged.` → `After that, waiting is £20 an hour (£30 for larger vehicles), charged by the minute.`
- Terms 3.4: replace `Waiting time beyond this period will be charged at our standard waiting rate.` with `Waiting beyond this is charged at £20 per hour for Executive cars and £30 per hour for the Minibus, V-Class and Rolls-Royce, charged per minute. Waiting at any extra stop is charged from arrival.`
- Terms 4.2: `our standard waiting rate` → `the rates in clause 3.4`.

### 14. Child seats cost £10 each, but the pages don't say so
**Pages:** hub and Barnsley FAQ: `Yes, on request when you book. Tell us the age of each child so we
can bring the right seat.` The widget charges £10 per seat. An optional extra doesn't have to be in
the headline price, but when you describe it, the cost should be clear (CMA207; CAP 3.17).

**Fix:** `Yes, £10 per seat, on request when you book. Tell us the age of each child so we can bring the right seat.` Update the JSON-LD too. Terms 6.1: add `Child seats are £10 each.`

### 15. Qualify "24/7"
**Pages:** all ("24/7", "24 hours a day, 7 days a week", "every day of the year"). Terms 2.5 says
bookings under 24 hours' notice are "subject to availability, please call". If the phone isn't
answered by a person through the night, "Talk to the office" next to "24/7" overclaims (CAP 3.1, 3.7).

**Fix:** keep "24/7" in the hero badges. In body copy, write `We run pre-booked journeys 24 hours a day, every day.` (exec, event, corporate, V-Class, route FAQ "Can I book an early morning transfer?").

### 16. Long-distance journey times are wrong
**Page:** long-distance-chauffeur-sheffield: `Sheffield to Edinburgh (approximately 3 to 3.5 hours)`.
It's about 250 miles, so around 4.5 to 5 hours by road. Cardiff (about 190 miles) is closer to 3 to
3.5 hours than `2.5 to 3`. A factual claim must be accurate (CAP 3.1).

**Fix:** `Sheffield to Edinburgh (about 4.5 to 5 hours), and Sheffield to Cardiff (about 3 to 3.5 hours)`.

### 17. Terms that are likely unfair, and so unenforceable, against consumers (CRA 2015 Part 2)
Most of these are in the Terms the customer ticks at checkout. Under CRA s.62, a term that's unfair
doesn't bind the consumer, and CMA or Trading Standards can require changes. Replacement text:

- **3.5 chargebacks:** `Any disputed payments or chargebacks raised without prior contact with CET will be treated as a breach of these terms.` A consumer's card-scheme and Consumer Credit Act s.75 rights can't be restricted. → `If you have a problem with a payment, please contact us first so we can put it right.` Delete "Any costs associated with debt recovery will be passed to the customer" for consumers (CRA Sch 2 Part 1 para 6).
- **3.6 late-payment interest** (Late Payment of Commercial Debts Act 1998) applies to business customers only → start it with `For business customers,`.
- **10.6 amendments:** a change within 24 hours counts as a cancellation **plus** the new fare, so moving a pickup by an hour can cost 150%. That's a charge out of proportion to your loss (CRA Sch 2 Part 1 para 6; CMA guidance on cancellation charges). → `Amendments within 24 hours of pick-up are made free of charge where we can (any price difference applies). If we cannot accommodate the change, the cancellation charges above apply.` Make the same change on the Cancellation page.
- **12.3:** `CET accepts no liability for missed flights ... regardless of cause.` You can't exclude liability for your own failure to use reasonable care and skill (CRA s.49 and s.57). → add `This does not apply where the delay is caused by our failure to provide the service with reasonable care and skill.`
- **12.4:** `CET accepts no responsibility or liability for any loss, damage, or deterioration to luggage ... howsoever caused.` "Howsoever caused" covers your own driver's negligence (CRA s.65 and s.62). → replace `howsoever caused` with `except where caused by our negligence`.
- **14.1:** `We ask that complaints are submitted within 7 days ... CET reserves the right to decline complaints submitted outside of this window`. A trader can't shorten statutory rights. → `Please tell us within 7 days if you can, as this helps us investigate. This does not affect your legal rights.`

### 18. Complaints clause points to an address that isn't given
**Page:** Terms 14.2: `Complaints can be submitted by email to our business address.` No such
address is defined anywhere.
**Fix:** `Complaints can be sent to admin@centralexecutivetransfers.co.uk or made by phone on 0114 399 8242.`

### 19. The word "taxi": check your operator licence conditions (also live, 23 uses)
**Pages:** Manchester `<title>Sheffield to Manchester Airport Taxi | From £105 | CET</title>`; hub
`<h2>Airport Taxis and Executive Airport Transfers from Sheffield`. Many councils' private hire
operator conditions forbid "taxi" or "cab" in a PH operator's advertising, because only hackney
carriages can be hailed. Transport Act 1980 s.64 is the vehicle-sign version of the same rule. I
can't see Sheffield's conditions attached to OP037 from here. **Check them before publishing.** If
they restrict it, use `Sheffield to Manchester Airport Transfers | From £105 | CET` and
`Airport Transfers and Executive Chauffeurs from Sheffield`.

### 20. Booking widget: don't make customers "accept" the privacy policy
**Where:** widget checkbox `I accept the Privacy Policy`. Your lawful basis for processing is the
contract, not consent. Asking people to "accept" a privacy notice muddles that (ICO guidance on
UK GDPR Art 6 and 7).
**Fix:** remove the second checkbox and show a line under the Terms box: `We use your details to run your booking. See our <a href="…/privacy-policy">Privacy Policy</a>.`

### 21. Disabled passengers: say there's no extra charge (Equality Act 2010)
**Page:** Terms 7.1: `Guide dogs and registered assistance dogs are always permitted and must be declared at the time of booking.`
Under Equality Act 2010 ss.168–170, as amended by the Taxis and Private Hire Vehicles (Disabled
Persons) Act 2022, operators and drivers must carry assistance dogs **at no extra charge**, must
give reasonable mobility assistance, and must not charge extra for it.
**Fix:** `7.1 Assistance dogs are always carried at no extra charge. Please mention them when you book so we can plan. We never charge extra, including waiting time, for help given to a disabled passenger.` Also make the £150 soiling charge in 9.7 exclude this: `This does not apply to assistance dogs or to incidents related to a disability.`

### 22. Rolls-Royce: named model vs "or similar"
**Page:** prom-wedding (`Rolls Royce Ghost` 3 times, with no "or similar"), while the fleet cards say
`Rolls-Royce Ghost or similar` and Terms 5.1 says you book a category, not a model. If a wedding
couple is promised a Ghost and a different car turns up, that's a misleading action (DMCC s.226;
CAP 3.1).
**Fix:** either confirm you'll always send the Ghost for weddings, or write `the Rolls-Royce Ghost (or a similar Rolls-Royce if ours is unavailable)` once on that page. Also use `Rolls-Royce` with the hyphen for consistency.

### 23. Booking page: "no hidden fees" next to charges that are decided later
**Page:** booking `Fixed prices, no hidden fees`. Waiting time, extra stops, tolls and parking can be
added after booking (Terms 3.4). Since they're disclosed, this is defensible. Tighten it so it
can't be challenged (CAP 3.1).
**Fix:** `Fixed prices, extras shown before you book`.

### 24. Refresh the "Last updated" dates
Terms and Cancellation say `August 2026`, Privacy says `June 2026`. Once the changes above go in, use
the publish date so the version customers accepted can be identified (CRA s.50).

---

## NICE

### 25. ICO data protection fee
`cet.ico_registration_number` is empty. Each controller (Ltd and PVT LTD) must pay the ICO fee under
the Data Protection (Charges and Information) Regulations 2018. It doesn't have to be on the site,
but check both are paid and add the number to Privacy section 1 (item 4).

### 26. Accessibility statement (not mandatory)
The Public Sector Bodies Accessibility Regulations don't apply to a private company, so there's no
legal requirement. The Equality Act 2010 s.29 anticipatory duty does apply, and the booking widget
is a third-party iframe. One line in the footer or on the Terms page is enough:
`Need help booking or using this site? Call 0114 399 8242 or WhatsApp us and we will book for you.`
Add `We do not currently run a wheelchair-accessible vehicle; ask us and we will arrange one.`
if that's true.

### 27. The review count must stay true
"5.0 / 100+ Google reviews" is backed today (HANDOVER notes 104 reviews). It's hard-coded on 29
pages, so if the rating drops to 4.9 it becomes a false claim (CAP 3.7). Check it monthly. CMA208
suggests a one-line review policy. Add under "See all reviews on Google":
`We show reviews exactly as posted on Google and never pay for them.`

### 28. Google Fonts load from Google's servers
This sends every visitor's IP address to Google before consent. The UK risk is low, but
self-hosting Sora and Inter removes it and makes pages faster. Otherwise list Google Fonts under
"Who we share it with" in the privacy policy.

### 29. Prom bookings (minors)
Adding one line to the prom FAQ would help safeguarding and set expectations:
`For school proms we carry no alcohol and need a parent's contact number at booking.`
Only add it if that's your actual policy.

---

### Summary for the directors (plain English)
1. **The address question.** By law, the site must show the company number, the registered office
   address, the VAT number and "Sheffield City Council, licence OP037" (item 1). It does **not**
   have to be a street address customers see as your base. Use your accountant's or a
   registered-office service's address, in one small grey footer line, and keep it out of Google's
   data. That keeps you a service-area business.
2. **Check the two-company set-up with a licensing solicitor or the council first** (item 2). If the
   sister company takes the booking, it may need its own operator licence.
3. **Turn on a simple cookie Accept/Reject bar** before Google tags load (item 3), and update the
   privacy page (item 4).
4. **Copy fixes:** add "+£10 for airport collections" (item 5), remove "no surcharges" (item 6),
   fix VAT wording (item 7), and drop "Verified" from the reviews (item 8). Each is a one-line text
   change.
5. **FAQ text lives in two places.** Every FAQ change must also go into that page's FAQPage
   JSON-LD, word for word, or Google's checks will flag a mismatch.
