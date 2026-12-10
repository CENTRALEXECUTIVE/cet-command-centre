# Council session 02: website copy and the booking path (10 Dec 2026)

> Simulated council: each take is built from the advisor's published
> frameworks and positions, not their actual review. None of these people has
> looked at Central Executive Transfers.

## The question before the council

"What should the website say and do so more visitors book? Should we show prices up front?"

What's at stake: with Google Ads stopped, the website (organic search, Google Maps, people
who see our social posts) is the main way new private customers find us and book without a phone
call. The November review counts website organic at roughly 7 to 11 new bookings a month across its
scenarios (several of its figures are marked as assumptions). Every visitor we lose in the
booking form now costs us a booking we cannot buy back with ad spend.

## The evidence the council was given

**Booking log, last 5 days (from the directors):**

| Outcome | Attempts |
|---|---|
| Blocked (a red error stopped the press) | 19 |
| Abandoned (form filled in, left without booking) | 6 |
| Booked | 2 |

- 2 bookings from 27 recorded attempts. These are attempts, not people: one customer, Anita,
  tried 4 times and never finished. We don't have a count of unique people.
- Most blocks came at the **luggage boxes** and the **date/time picker**.

**What the pages say** (`docs/website-update/2026-12-09/updated/`):

- Homepage H1: "Executive Transfers Sheffield". The sub-line names the benefits: fixed price, flight
  tracking, Mercedes cars, DBS-checked drivers, 24/7, "Manchester Airport from £105". Main button:
  "Get an instant price".
- Prices are **already shown up front** as "from" fares: the homepage lists five airports, and
  the airport page has a ten-airport fare table (Manchester, Leeds Bradford and East Midlands from £105,
  up to Gatwick from £350), plus drive times and the extras (meet and greet £10, child seat £10, waiting
  after the free hour £20/£30 an hour, VAT +20%).
- Booking page: "Your price is fixed when you book", a plain list of what's included and the extras,
  then the form.

**What the booking form actually asks before it shows a price** (`resources/views/widget/book.blade.php`):
step 1 asks for journey type, pickup address and postcode, drop-off address and postcode, pickup date
and time (a single `datetime-local` box; the error text has to explain "day, hour and minutes, then
Done"), the flight if it's an airport collection, passengers, **suitcases and cabin bags (both required, both
start on "—")**, and **"Do you need a business (VAT) invoice?" Yes/No (required)**. The price
only appears on the vehicle step after that. The form also turns away any journey sooner than 8 hours
ahead. One more thing: the vehicle step's footnote says "Prices confirmed by our office before your journey"
and the form header says "confirmed by our office". Both sit awkwardly next to "Your price is fixed when you book".

The handover log shows the same pattern before this week: on 28 Nov three customers were stopped by
a blank return date (hour picked, minutes left on "--") and luggage left on "—", and on 2 Dec a
JELD-WEN booker was stopped by the VAT Yes/No question.

**So the honest answer to "should we show prices up front?" starts here:** the marketing pages
already do. The form doesn't. The real price is locked behind the exact fields where people are
getting stuck.

## Seated: David Ogilvy, Claude Hopkins, Alex Hormozi, Rory Sutherland, Seth Godin (council session)

Copy and creative review (Ogilvy, Hopkins) plus funnels and conversion path (Hormozi, Hopkins). Rory
Sutherland is seated to test the illogical option the others would skip. **Seth Godin is the designated
dissenter**: his warnings about price-led selling and pressure tactics cut against the way the question leans.

---

### David Ogilvy: research first, then factual copy that sells

Ogilvy's first question would be whether we've done our homework, and here we have unusually good
research: a log of every press. He would read it the way he read direct-response returns, as the
one part of marketing that tells the truth. It says the copy is not the main problem. A visitor who
reaches the form has already been persuaded by the headline, the fares and the reviews. The sale is
being lost after the persuasion is finished. He'd see that as the most expensive possible place to lose it.

On the copy itself he'd apply his headline doctrine (most people read only the headline, so in his
words from *Confessions* "you have spent eighty cents out of your dollar"). "Executive Transfers Sheffield"
is a search phrase, not a promise. He would want a headline that carries a benefit and a fact,
something like "Fixed-price airport transfers from Sheffield. Manchester from £105.", and he would keep
"Executive Transfers Sheffield" in the page title and as an eyebrow line for search. He'd approve of
the airport page as it stands: long, specific copy suits a considered purchase, and the fare table,
drive times and extras are exactly the factual selling he preferred to cleverness.

He would be hard on the contradiction. A firm whose promise is "fixed price" cannot then say "prices
confirmed by our office" at the moment of choice. To a customer that reads as "the price may change",
which undoes the whole page. He would also want the brand to sound like one firm everywhere: calm,
owner-run and specific, never "secure your driver now" on one page and "confirmed by our office" on the next.

**Bottom line:** the persuasion works; make the headline promise the fixed price, remove every line that
casts doubt on it, and judge the result by the booking log, not by taste.

### Claude Hopkins: the booking log is your coupon, so use it

Hopkins would be delighted that the business already has his keyed coupon. Every attempt is recorded
with its outcome and its error. In *Scientific Advertising* he argued almost any question can be
answered cheaply by a test, and he'd say this one barely needs a test: 19 blocked against 2 booked is
the return, and the return says the form refuses customers who have already decided to buy. He would
not let anyone debate copy while that is true.

His method: change one thing at a time, read the log, keep what lifts bookings. First the luggage boxes,
then the date and time, then the VAT question, each change measured against the 19/6/2 baseline over the
next equal stretch of days. He'd want the log to record the step and the field for every block and every
abandon, so each fix can be credited or dropped.

On prices he would back the specific figure over the general claim every time. In *Scientific Advertising*
platitudes and generalities "roll off the human understanding like water from a duck", and "fixed price"
on its own is a generality. "Manchester Airport from £105, meet and greet £10, 1 hour free waiting" is a
reason-why claim. So yes to prices up front, and he'd push further. He'd want the customer's own exact price
shown as early as the form can calculate it, because the exact price is the product proving itself, his
sampling principle applied to a fare. He would also see a preemptive claim the page underplays: the
free hour of waiting with flight tracking, and the published extras. Other firms may do the same, but
we're the ones saying it plainly.

**Bottom line:** fix the form one field at a time, read the log after each change, and put the exact
fare in front of the customer before asking for anything the fare doesn't need.

### Alex Hormozi: the denominator is killing the offer

Hormozi would run the Value Equation. Dream outcome (a calm, fixed-price, flight-tracked transfer)
and perceived likelihood (5.0 rating, licensed, DBS-checked, named fares) are strong. The denominator
is where we lose: effort and sacrifice. Before seeing what it costs, a customer fills in up to a dozen
fields, including two luggage dropdowns that start blank, a fiddly date box and a tax question many
private customers won't understand. He'd say the offer is good and the delivery mechanism is taxing
people for the privilege of hearing the price.

His fix is to cut effort before price to the minimum the fare actually depends on: where from,
where to, when, how many people. Show the price for each car. Then ask for luggage on the vehicle step,
where it actually decides which car fits, and default the cabin bags to 0. Ask about VAT on the details step,
or show the price both with and without VAT. Replace the single date-time box with a plain date plus an
hour and minute list in 15-minute steps. Each removed field shrinks the denominator.

He would also treat Anita and every other blocked or abandoned customer as warm leads, not lost data.
In his Core Four, warm outreach is the cheapest lead there is: someone who tried four times wants to
book. Someone at the office should call or WhatsApp each one by hand the same day, using the details in the
log. Because the reply is about a booking the customer started, it's a service reply, not marketing.
He'd be blunt: two directors who can turn even half of those 25 failed attempts into a booking by
phoning them back should be doing that before anything else this week.

**Bottom line:** show the price after four answers, move everything else after the price, and phone
back every failed attempt the same day.

### Rory Sutherland: the opposite of a better form is a human

Sutherland would agree the form needs fixing and then ask the question the others skip: what is the
psychological problem? A customer booking an airport run is anxious about one thing, being stranded
at 4am or at arrivals. A long form that rejects them with red errors makes that anxiety worse. Every
block tells them this firm might be hard to deal with. His Uber-map point applies: the map didn't
shorten the wait, it took the uncertainty out of it. So he'd ask what takes the uncertainty out of booking
with us.

His answer would be the opposite of a smarter form: make the human route obvious and dignified.
A line beside the form along the lines of "Rather not fill in a form? WhatsApp us your journey and we'll
send your fixed price" turns an owner-run firm's apparent weakness (two people) into its signal. The
doorman fallacy is his warning here: if the business tries to automate the phone call away entirely, it
may destroy the reassurance that sells a premium chauffeur over a cheaper taxi app. For a corporate
booker, a reply from a director is worth more than a slick checkout.

On prices he would split the question. A "from" price anchors expectations and reduces the fear of an
unknown bill, so keep it. But he would warn against making the site feel like a price comparison tool.
The fixed price matters because it removes uncertainty, not because it's low. He'd also question
the 8-hour rule's wording: a customer turned away for asking too late is the most motivated buyer on the
site, and the message should hand them straight to WhatsApp or the phone as a welcome, not an apology.
He would admit this is reasoning from behaviour, not hard data. The log will show whether WhatsApp
enquiries rise.

**Bottom line:** fix the form, but also give anxious customers a visible human shortcut, because
reassurance is what a premium transfer firm is really selling.

### Seth Godin (dissenter): you're asking the wrong question

Godin would start with "who's it for, and what's it for?" and point out that the question "should we
show prices?" assumes the visitor is mostly comparing prices. Some are, and they will find a cheaper
taxi. The customers we want, the family flying from Manchester, the PA booking a director, the
international visitor arriving at Heathrow, want certainty and to be looked after. He'd warn that
pushing prices harder, adding "book now" pressure and copying checkout tactics drags a remarkable
service towards the middle, where the cheapest firm wins.

He would dissent most from the funnel language: "secure your driver now", "reserve your driver now",
optimise the conversion rate. In *Permission Marketing* the alternative to interruption is earning trust
and keeping it, and he'd say the booking form is a promise. Rejecting a customer four times breaks that promise
before the journey even starts. The fix isn't more persuasion. It's to stop treating customers as
traffic: make the form forgiving, never let a mistake cost them their details, and follow up like a
person would.

His positive case: the remarkable thing about this firm is that the directors drive the executive jobs
themselves and run an office that answers 24/7. The site barely says that. He'd put it near the top, in
plain words, and he would rather grow from customers who tell others (reviews, corporate referrals) than
from squeezing more bookings out of strangers. He'd keep prices visible as information, but would never
lead with "cheap" or discount to win the booking.

**Bottom line:** show prices as honest information, not as the pitch; the thing worth leading with is
who drives the car and how you treat people, and a form that rejects customers is the first broken promise.

---

## Where the council disagrees

1. **Price as the pitch or price as information.** Hopkins and Hormozi want the exact fare as early
   and as loud as possible, because a specific figure is the strongest reason to buy and an unknown
   cost is effort. Godin wants prices visible but not leading, because price-first framing attracts
   comparison shoppers and pulls a premium firm towards the cheapest. *The real trade-off:* more bookings
   from price-sensitive strangers against keeping the firm positioned on certainty and service.
   *What would settle it:* log the step where each abandon happens. If people mostly leave *after*
   seeing their price, price is the objection and Godin's warning binds. If they leave *before* it
   (as the current 19 blocks suggest), showing it earlier is pure gain.

2. **A better form or a visible human route.** Hormozi and Hopkins say fix the self-serve path,
   because it's the only route that scales for two people who are often driving. Sutherland says the
   human shortcut (WhatsApp your journey) is the reassurance a premium customer is buying, and
   Godin agrees. *The real trade-off:* director time against conversion and trust. Every WhatsApp quote
   costs minutes a director may not have while on a job. *What would settle it:* over the next two
   weeks, count website bookings and WhatsApp/phone enquiries that mention the website, and how long
   each WhatsApp quote took to answer. If replies are slow at busy times, the form has to carry the load.

3. **Long reassuring copy or the form at the top.** Ogilvy defends the long, factual airport page
   (fares, drive times, extras, FAQs) as the right selling for a considered purchase. Hormozi would
   put the price check at the very top of every page and cut anything between the visitor and it.
   *The real trade-off:* SEO depth and reassurance against speed. *What would settle it:* this mostly
   dissolves in practice. Keep the long content for search and for the cautious reader, and keep the
   price check above it on every page. The booking log will show whether people who reach the form
   still fail, which is the bigger question.

4. **Measure everything or trust the psycho-logic.** Hopkins wants every change credited by the log
   before it stays. Sutherland argues some of the value (feeling looked after, the directors' name on it)
   won't show in a 5-day count. *What would settle it:* use the log for the form fixes, where the effect is
   immediate and countable, and accept slower evidence (reviews mentioning the directors, repeat and
   referred customers) for the copy and positioning changes.

## Chair's synthesis

Yes, show prices up front, and keep doing it on the pages, where "from" fares are already doing their
job. But this was the wrong question to start with. The pages are persuading people. The booking form
is turning them away: 2 bookings from 27 attempts, with the real price hidden behind the two fields that
block the most people. The biggest win for a 2-person business with no ad budget is to stop losing customers
who have already decided to book, and to call back the ones we've already lost. Copy changes come second.

**Do, this week:**

- **Call back every blocked and abandoned attempt from the last 5 days by hand, starting with Anita.**
  The log has their details (Full details, then "Make booking from this"). Use the phone or WhatsApp,
  apologise for the form, offer to book it for them. Then make it a standing office habit: check the booking
  log every morning and evening. (Hand-off: `reply` skill for the wording; the directors send it.)
- **Fix the copy contradictions** in the widget and booking page: remove "Prices confirmed by our office
  before your journey" and "confirmed by our office" so every line agrees with "Your price is fixed when
  you book". Give the 8-hour notice message a welcoming tone with one-tap WhatsApp and call links. (Hand-off:
  `copy-editing`; widget wording is a Command Centre change, so it goes to staging only and is pushed
  when the directors say "deploy".)
- **Add the human shortcut** next to the form on the booking and airport pages: a line along the lines of
  "Rather not fill in a form? WhatsApp us your journey and we'll send your fixed price." (Hand-off:
  `copywriting`; page files for the directors to upload. Nobody touches `public_html` directly.)

**Do, this month (one change at a time, read the log after each):**

1. **Luggage:** move suitcases and cabin bags to the vehicle step, where they decide which car fits;
   cabin bags default to 0. Keep the rule that a car that can't fit the luggage can't be chosen.
2. **Date and time:** replace the single date-time box with a date box plus hour and minute lists in
   15-minute steps.
3. **Price sooner:** show each car's price after pickup, drop-off, date/time and passengers. Ask VAT
   on the details step, or show the price with and without VAT side by side. (Directors to decide;
   the 2 Dec JELD-WEN block shows the question costs bookings where it sits now.)
4. **Homepage headline:** lead with the promise and a fact, for example "Fixed-price airport transfers
   from Sheffield. Manchester from £105.", keeping "Executive Transfers Sheffield" in the title and as the
   eyebrow line for search. Add one plain line near the top that the directors drive the executive jobs
   themselves. (Hand-off: `copywriting`.)

Each form change is a Command Centre change: build and test it on staging, add a feature test, and push
only when the directors say "deploy". Prefer changes that need no migration. If logging the step and field
of each block needs one, say so clearly before deploying.

- **Tripwire (Godin):** if the log starts showing abandons *after* the price is displayed, or WhatsApp
  enquiries turn into haggling over price, stop pushing price harder. Lead with the service and the
  directors instead, and never discount to win a booking.
- **Measure (Hopkins):** baseline is 19 blocked / 6 abandoned / 2 booked over 5 days. After each fix,
  compare the next 5 days against it and keep only what lifts bookings.
- **Execute with:** `reply` (call-backs), `copy-editing` (contradictions, notice message), `copywriting`
  (headline, human shortcut line), `interaction-design` and `accessibility-compliance` (the date/time and
  luggage controls on phones), `marketing-psychology` (framing the price and the VAT choice).

**Facts to confirm before publishing new copy:** the "5.0, 100+ Google reviews" claim isn't in
`docs/growth/BUSINESS_FACTS.md`. [CONFIRM: current Google rating and review count]. The facts file gives
Barnsley → Manchester at £110 and the site says Manchester "from £105" from Sheffield. Both may be right, but
the directors should confirm the "from" fares match the price matrix before they're used in a headline.
