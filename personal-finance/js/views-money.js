// Tax centre, Is driving worth it?, Wedding planner, What CET owes, Year in review,
// plus the spending-limits card (Budget plan) and automatic backups card (Settings).
import * as C from './calc.js';
import * as T from './tools.js';
import { columns, meter, ring, PALETTE } from './charts.js';
import { shiftCards } from './views-extra.js';
import { ctx, esc, gbp, gbp0, gbpK, pct, niceDate, shortMonth, monthLabel, field, select, delBtn, addBtn, catsOf, bare } from './ui.js';

const S = () => ctx.state;
const bars = (items, fmt = gbp0) => { const max = Math.max(1, ...items.map((x) => x.total)); return `<ul class="bars">${items.map((c, i) => `<li><span class="b-name">${esc(c.name)}</span><span class="b-track"><span style="width:${(c.total / max) * 100}%;background:${PALETTE[i % PALETTE.length]}"></span></span><span class="b-val">${fmt(c.total)}</span></li>`).join('')}</ul>`; };
const days = (iso) => C.daysBetween(C.today(), iso);

// ---------- TAX CENTRE ----------
export function tax() {
  const s = S(), now = C.today();
  const cur = T.currentTaxStart(now);
  const year = Number(ctx.ui.taxYear || (now < `${cur + 1}-02-01` ? cur - 1 : cur));
  const r = T.taxReport(s, year, now);
  const pot = T.potAccount(s);
  const potBal = pot ? C.accountBalances(s.accounts, s.transactions)[pot.id] || 0 : 0;
  const next = r.schedule.find((x) => x.date >= now) || r.schedule[0];
  const short = C.round2(Math.max(0, (next?.amount || 0) - potBal));
  const yrs = [cur, cur - 1, cur - 2];
  const tcfg = s.settings.tax;
  return `<header class="page-head"><div><p class="eyebrow">Tax centre · self-employed</p><h1>Tax year ${esc(r.label)}</h1>
    <p class="lede">${r.finished ? `Your return for ${esc(r.label)} is due by <b>31 January ${year + 2}</b>, online. Here is the maths from what you've logged.` : `This tax year is ${pct(r.elapsed)} through. Figures are projected to the full year at your current pace.`}</p></div>
    <select class="in" data-ui="taxYear" aria-label="Tax year">${yrs.map((y) => `<option value="${y}" ${y === year ? 'selected' : ''}>${y}/${String(y + 1).slice(2)}</option>`).join('')}</select></header>

  <section class="kpis">
    <div class="kpi t1"><span class="k-label">Work income</span><span class="k-val pos">${gbp0(r.incomeTotal)}</span><span class="k-foot">${r.finished ? 'received in the year' : 'so far'}</span></div>
    <div class="kpi t2"><span class="k-label">Allowable costs</span><span class="k-val">${gbp0(r.costsTotal)}</span><span class="k-foot">${pct(r.incomeTotal ? r.costsTotal / r.incomeTotal : 0)} of income</span></div>
    <div class="kpi t3"><span class="k-label">Profit${r.finished ? '' : ' (full-year pace)'}</span><span class="k-val">${gbp0(r.finished ? r.profit : r.projectedProfit)}</span><span class="k-foot">what you're taxed on</span></div>
    <div class="kpi t4"><span class="k-label">Tax + NI</span><span class="k-val neg">${gbp0(r.tax.total)}</span><span class="k-foot">${gbp0(r.tax.tax)} tax · ${gbp0(r.tax.ni)} Class 4 NI</span></div>
  </section>

  <section class="grid-2">
    <div class="card"><div class="card-head"><h2>What to pay, and when</h2></div>
      <ul class="due-list">${r.schedule.map((x) => `<li><span><b>${niceDate(x.date)}</b><small class="muted">${esc(x.what)}</small></span><b class="${x.date >= now ? 'neg' : ''}">${gbp0(x.amount)}</b></li>`).join('')}</ul>
      <p class="muted small-print">Already paid towards ${esc(r.label)}: <b>${gbp(r.paid)}</b>${r.paidList.length ? ` (${r.paidList.map((p) => `${niceDate(p.date)} ${gbp(p.amount)}`).join(', ')})` : ''}. Payments on account are each half of the year's bill and are only charged when the bill is over £1,000.</p></div>
    <div class="card"><div class="card-head"><h2>Tax pot</h2>${pot ? `<span class="muted">${esc(pot.name)}</span>` : ''}</div>
      ${pot ? `<div class="totals"><div><span>In the pot</span><b>${gbp0(potBal)}</b></div><div><span>Next payment</span><b>${gbp0(next?.amount)}</b></div><div><span>Short by</span><b class="${short ? 'neg' : 'pos'}">${gbp0(short)}</b></div></div>
        ${meter(next?.amount ? potBal / next.amount : 1, short ? 'warn' : 'ok')}
        <p>${short ? `To cover ${niceDate(next.date)} you need <b>${gbp0(short)}</b> more${days(next.date) > 30 ? `, about <b>${gbp0(short / Math.max(1, Math.ceil(days(next.date) / 7)))}</b> a week` : ''}.` : 'The next payment is covered. 👍'}</p>
        ${short ? `<button class="btn primary small" data-action="tax-topup" data-amount="${short}">Move ${gbp0(short)} into the pot</button>` : ''}`
      : '<p class="muted">Choose which savings account is your tax pot below.</p>'}
      <div class="form-grid"><label class="lbl">Tax pot account${select('settings.tax||potId', pot?.id || '', [['', '— choose —'], ...s.accounts.filter((a) => a.group === 'savings' || a.group === 'bank').map((a) => [a.id, a.name])])}</label>
        <label class="lbl">Set aside from each payout${field('settings.tax||rate', T.setAsideRate(s), { type: 'pct' })}</label></div>
      <p class="muted small-print">When you add Uber, Bolt or job income, Money HQ offers to move this share into the pot for you. Move it in your banking app too.</p></div>
  </section>

  <section class="grid-2">
    <div class="card"><div class="card-head"><h2>Income by source</h2><span class="muted">${gbp0(r.incomeTotal)}</span></div>${r.income.length ? bars(r.income) : '<p class="muted">No work income logged in this tax year.</p>'}
      <p class="lbl">Counted as income</p><div class="chips small">${[...r.income, ...r.skipped].map((x) => `<button class="chip ${r.skipped.includes(x) ? '' : 'on'}" data-tax-toggle="skipSources|${esc(x.name)}">${esc(x.name)}</button>`).join('')}</div>
      ${r.skipped.length ? `<p class="muted small-print">Left out: ${r.skipped.map((x) => `${esc(x.name)} ${gbp0(x.total)}`).join(', ')}. Tap to count it again.</p>` : ''}</div>
    <div class="card"><div class="card-head"><h2>Allowable costs</h2><span class="muted">${gbp0(r.costsTotal)}</span></div>
      ${r.costs.length ? `<div class="table-wrap"><table class="table"><tbody>${r.costs.map((c) => `<tr><td>${esc(c.name)}</td><td class="r">${gbp0(c.claim)}${c.claim !== c.total ? `<small class="muted">of ${gbp0(c.total)}</small>` : ''}</td></tr>`).join('')}${r.capital ? `<tr><td>Capital allowances (car)</td><td class="r">${gbp0(r.capital)}</td></tr>` : ''}</tbody></table></div>` : '<p class="muted">No business costs logged.</p>'}
      <div class="form-grid"><label class="lbl">Personal use of the car${field('settings.tax||privatePct', r.privatePct, { type: 'pct' })}</label><label class="lbl">Capital allowances ${esc(r.label)}${field(`settings.tax.capital||${r.label}`, r.capital || '', { type: 'money', placeholder: 'from your accountant' })}</label></div></div>
  </section>

  <section class="card"><div class="card-head"><h2>Month by month</h2><span class="legend"><i class="dot pos"></i>Income <i class="dot neg"></i>Costs</span></div>
    ${columns(r.months.map((m) => ({ label: shortMonth(m.month), a: m.income, b: m.costs })), { fmt: gbpK, aLabel: 'Income', bLabel: 'Costs' })}</section>

  <section class="card"><div class="card-head"><h2>Before you file: check these</h2></div>
    <ul class="checklist">
      <li><b>Uber and Bolt annual tax summaries.</b> Download them from each app's driver hub. Your bank shows payouts after fees; the return can show gross fares with the fees as a cost. The profit comes out the same.</li>
      <li><b>Cash jobs.</b> Every cash fare and tip counts as income. Log them on the day.</li>
      <li><b>Central Executive Transfers.</b> Money CET paid you for driving is counted here. ${r.cetCosts ? `<b>${gbp0(r.cetCosts)}</b> of CET's own costs (ads, website, payouts) you paid personally is <b>left out</b>: the company should pay you back. <a href="#owed">Track it</a>.` : ''}</li>
      <li><b>Car bought or sold?</b> A car is not a normal cost. It goes in capital allowances, and selling one can add a "balancing charge". Ask your accountant and enter the figure above.</li>
      <li><b>Mileage or actual costs?</b> These figures use actual costs. If you used the 45p a mile method for this car before, you must stick with it.</li>
      ${r.disallowed.length ? `<li><b>Not claimable:</b> ${r.disallowed.map((t) => `${esc(t.note)} ${gbp0(t.amount)}`).join(', ')} (fines and courses are never allowed). Left out.</li>` : ''}
      <li><b>Other income.</b> Bank interest over £1,000, rent, or a PAYE job all go on the return too.</li>
    </ul>
    <div class="row-btns"><button class="btn primary small" data-action="tax-copy">Copy summary for my accountant</button><a class="btn ghost small" href="https://www.gov.uk/log-in-file-self-assessment-tax-return" target="_blank" rel="noopener">File online (GOV.UK)</a></div>
    <p class="muted small-print">An estimate for England, Wales and Northern Ireland: Income Tax plus Class 4 National Insurance (Class 2 is no longer charged). It doesn't include student loan, pension relief, or any other income. Check with your accountant before you pay.</p></section>

  <section class="card"><div class="card-head"><h2>What counts</h2></div>
    <div class="grid-2"><div><p class="lbl">Work income</p><div class="chips small">${catsOf('income').map((c) => `<button class="chip ${tcfg.income.includes(c) ? 'on' : ''}" data-tax-toggle="income|${esc(c)}">${esc(c)}</button>`).join('')}</div></div>
      <div><p class="lbl">Work costs</p><div class="chips small">${catsOf('expense').map((c) => `<button class="chip ${tcfg.costs.includes(c) ? 'on' : ''}" data-tax-toggle="costs|${esc(c)}">${esc(c)}</button>`).join('')}</div></div></div>
    <p class="muted small-print">Anything you tick "Business" when adding it counts too.</p></section>`;
}

// ---------- IS DRIVING WORTH IT ----------
export function driving() {
  const s = S(), d = T.drivingReport(s);
  const hours = C.num(s.settings.driving?.hours);
  const perHour = hours ? (d.perMonth.afterTax * 12) / 52 / hours : 0;
  const best = d.sources[0];
  return `<header class="page-head"><div><p class="eyebrow">Is driving worth it?</p><h1>You keep about ${gbp0(d.perMonth.afterTax)} a month</h1>
    <p class="lede">Over the last ${d.used} months, after car costs and tax, driving left you about <b>${gbp0(d.perWeek)}</b> a week. Car costs take <b>${pct(d.costRatio)}</b> of everything you earn.</p></div></header>
  <section class="kpis">
    <div class="kpi t1"><span class="k-label">Earned a month</span><span class="k-val pos">${gbp0(d.perMonth.income)}</span><span class="k-foot">average, last ${d.used} months</span></div>
    <div class="kpi t2"><span class="k-label">Car & work costs</span><span class="k-val neg">${gbp0(d.perMonth.costs)}</span><span class="k-foot">${gbp0(d.perMonth.costs * 12)} a year</span></div>
    <div class="kpi t3"><span class="k-label">Profit a month</span><span class="k-val">${gbp0(d.perMonth.net)}</span><span class="k-foot">before tax</span></div>
    <div class="kpi t4"><span class="k-label">${hours ? 'Per hour, after tax' : 'Per week, after tax'}</span><span class="k-val grad">${hours ? gbp(perHour) : gbp0(d.perWeek)}</span><span class="k-foot">${hours ? `at ${hours} hours a week` : 'add your hours below for £ per hour'}</span></div>
  </section>
  <section class="card"><div class="card-head"><h2>Each month</h2><span class="legend"><i class="dot pos"></i>Earned <i class="dot neg"></i>Costs</span></div>
    ${columns(d.months.map((m) => ({ label: shortMonth(m.month), a: m.income, b: m.costs })), { fmt: gbpK, aLabel: 'Earned', bLabel: 'Costs' })}</section>
  <section class="grid-2">
    <div class="card"><div class="card-head"><h2>Who pays you most</h2></div>${d.sources.length ? bars(d.sources) : '<p class="muted">No work income in the last year.</p>'}
      ${best ? `<p class="muted">${esc(best.name)} brought in ${pct(best.share)} of your work income.</p>` : ''}</div>
    <div class="card"><div class="card-head"><h2>What the car costs</h2><span class="muted">per month</span></div>
      ${d.lines.length ? `<div class="table-wrap"><table class="table"><tbody>${d.lines.map((l) => `<tr><td>${esc(l.name)}</td><td class="r">${gbp0(l.perMonth)}</td><td class="r muted">${gbp0(l.total)} / yr</td></tr>`).join('')}</tbody></table></div>` : '<p class="muted">No costs logged.</p>'}</div>
  </section>
  <section class="card"><div class="card-head"><h2>Your hours</h2></div>
    <div class="form-grid"><label class="lbl">Hours you drive in a typical week${field('settings.driving||hours', hours || '', { type: 'number', placeholder: 'e.g. 45' })}</label></div>
    <p class="muted small-print">The Mercedes itself isn't in these costs: what you paid for it is spread over its life through capital allowances (see the Tax centre).</p></section>
  ${shiftCards()}`;
}

// ---------- WEDDING ----------
export function wedding() {
  const s = S(), w = T.weddingPlan(s);
  const items = s.wedding.items;
  return `<header class="page-head"><div><p class="eyebrow">Wedding planner</p><h1>${w.days != null ? `${w.days} days to go` : 'Your wedding'}</h1>
    <p class="lede">${w.gap ? `You have <b>${gbp0(w.have)}</b> of <b>${gbp0(w.target)}</b>. To get there${w.date ? ` by ${niceDate(w.date)}` : ''} you need <b>${gbp0(w.perMonth || w.gap)}</b>${w.perMonth ? ' a month' : ''}.` : `You have the full ${gbp0(w.target)} covered. 🎉`}</p></div></header>
  <section class="grid-2">
    <div class="card center">${ring(w.progress, pct(w.progress), 'of the budget')}</div>
    <div class="card"><div class="card-head"><h2>Where the money is</h2></div>
      <ul class="due-list"><li><span>Saved / held by Mum</span><b>${gbp0(w.saved)}</b></li>
        <li><span>Hagbad ${w.hagbadAcc ? '(your payout)' : ''}</span><b>${gbp0(w.hagbad)}</b></li>
        <li><span>Already paid for</span><b>${gbp0(w.spent)}</b></li>
        <li><span><b>Still to find</b></span><b class="neg">${gbp0(w.gap)}</b></li></ul>
      <div class="form-grid"><label class="lbl">Date${field('wedding||date', w.date, { type: 'date' })}</label><label class="lbl">Total budget${field('wedding||budget', w.target, { type: 'money' })}</label>
        <label class="lbl">Hagbad payout${field('wedding||hagbad', w.hagbad, { type: 'money' })}</label></div></div>
  </section>
  <section class="card"><div class="card-head"><h2>Budget breakdown</h2><span class="muted">${gbp0(w.planned)} planned · ${gbp0(w.spent)} paid</span></div>
    ${items.length ? `<div class="table-wrap"><table class="table edit"><thead><tr><th>What</th><th class="r">Budget</th><th class="r">Paid so far</th><th></th><th></th></tr></thead><tbody>
      ${items.map((i) => `<tr><td>${field(`wedding.items|${i.id}|name`, i.name, { label: 'What' })}</td><td>${field(`wedding.items|${i.id}|budget`, i.budget, { type: 'money', cls: 'r', label: 'Budget' })}</td><td>${field(`wedding.items|${i.id}|paid`, i.paid, { type: 'money', cls: 'r', label: 'Paid' })}</td><td class="r">${C.num(i.paid) >= C.num(i.budget) && C.num(i.budget) ? '<span class="pill ok">paid</span>' : ''}</td><td>${delBtn('wedding.items', i.id, i.name)}</td></tr>`).join('')}</tbody></table></div>
      ${w.planned !== w.target ? `<p class="muted">Your breakdown adds up to ${gbp0(w.planned)}, ${w.planned > w.target ? `${gbp0(w.planned - w.target)} over` : `${gbp0(w.target - w.planned)} under`} the ${gbp0(w.target)} budget.</p>` : ''}`
      : `<p class="muted">Start from a typical split of ${gbp0(w.target)} and change any line.</p><button class="btn primary small" data-action="wedding-template">Use a starting breakdown</button>`}
    <div class="row-btns">${addBtn('wedding.items', 'Add a line', { name: '', budget: 0, paid: 0 })}</div></section>`;
}

// ---------- WHAT CET OWES ----------
export function owed() {
  const s = S(), o = T.owedSummary(s);
  return `<header class="page-head"><div><p class="eyebrow">Central Executive</p><h1>CET owes you ${gbp0(o.outstanding)}</h1>
    <p class="lede">Money you've paid for the company, or work it hasn't paid for yet. Tick each one off when it's paid back. The total feeds your net worth.</p></div></header>
  <section class="card"><div class="card-head"><h2>Still owed</h2><span class="muted">${gbp0(o.outstanding)}${o.repaid ? ` · ${gbp0(o.repaid)} paid back` : ''}</span></div>
    ${s.owed.length ? `<div class="table-wrap"><table class="table edit"><thead><tr><th>Date</th><th>What for</th><th class="r">Amount</th><th>Paid back</th><th></th></tr></thead><tbody>
      ${[...s.owed].sort((a, b) => (a.repaid - b.repaid) || String(b.date).localeCompare(a.date)).map((x) => `<tr class="${x.repaid ? 'muted' : ''}"><td>${field(`owed|${x.id}|date`, x.date, { type: 'date', label: 'Date' })}</td><td>${field(`owed|${x.id}|what`, x.what, { label: 'What for' })}</td><td>${field(`owed|${x.id}|amount`, x.amount, { type: 'money', cls: 'r', label: 'Amount' })}</td>
        <td><label class="lbl inline"><input type="checkbox" class="check" data-bind="owed|${x.id}|repaid" data-kind="bool" ${x.repaid ? 'checked' : ''}> ${x.repaid ? 'Yes' : 'No'}</label></td><td>${delBtn('owed', x.id, x.what)}</td></tr>`).join('')}</tbody></table></div>` : '<p class="muted">Nothing owed yet.</p>'}
    <div class="row-btns">${addBtn('owed', 'Add something CET owes', { date: C.today(), what: '', amount: 0, repaid: false })}</div></section>
  ${o.claimable.length ? `<section class="card"><div class="card-head"><h2>CET costs you paid yourself</h2><span class="muted">${o.claimable.length} entries · ${gbp0(o.claimableTotal)}</span></div>
    <p class="muted">These look like company costs (ads, website, driver payouts). If CET should pay you back and they aren't already in the ${gbp0(o.outstanding)} above, add them.</p>
    <div class="table-wrap"><table class="table"><tbody>${o.claimable.slice(0, 40).map((t) => `<tr><td class="nowrap">${niceDate(t.date)}</td><td>${esc(t.note || t.subcategory)}</td><td class="r">${gbp(t.amount)}</td><td class="r"><button class="btn ghost small" data-owe-tx="${esc(t.id)}">Add</button></td></tr>`).join('')}</tbody></table></div>
    <div class="row-btns"><button class="btn ghost small" data-action="owe-all">Add all ${o.claimable.length}</button></div></section>` : ''}`;
}

// ---------- YEAR IN REVIEW ----------
export function review() {
  const s = S(), yrs = T.yearsWithData(s);
  const year = ctx.ui.reviewYear || yrs[0] || C.today().slice(0, 4);
  const y = T.yearReview(s, year);
  const ch = (a, b) => (b ? `${a >= b ? '▲' : '▼'} ${pct(Math.abs(a - b) / b)} on ${+year - 1}` : '');
  return `<header class="page-head"><div><p class="eyebrow">Year in review</p><h1>${esc(year)} in money</h1>
    <p class="lede">You brought in <b>${gbp0(y.income)}</b> and spent <b>${gbp0(y.spent)}</b>, ${y.saved >= 0 ? `keeping <b>${gbp0(y.saved)}</b> (${pct(y.rate)})` : `<b>${gbp0(-y.saved)}</b> more than came in`}. ${y.entries.toLocaleString()} entries logged.</p></div>
    <select class="in" data-ui="reviewYear" aria-label="Year">${yrs.map((x) => `<option ${x === String(year) ? 'selected' : ''}>${x}</option>`).join('')}</select></header>
  <section class="kpis">
    <div class="kpi t1"><span class="k-label">Brought in</span><span class="k-val pos">${gbp0(y.income)}</span><span class="k-foot">${ch(y.income, y.prev.income)}</span></div>
    <div class="kpi t2"><span class="k-label">Spent</span><span class="k-val neg">${gbp0(y.spent)}</span><span class="k-foot">${ch(y.spent, y.prev.spent)}</span></div>
    <div class="kpi t3"><span class="k-label">Kept</span><span class="k-val">${gbp0(y.saved)}</span><span class="k-foot">${pct(y.rate)} of income</span></div>
    <div class="kpi t4"><span class="k-label">Best month</span><span class="k-val">${y.best ? esc(monthLabel(y.best.month)) : '—'}</span><span class="k-foot">${y.best ? `kept ${gbp0(y.best.income - y.best.spent)}` : ''}${y.worst && y.worst !== y.best ? ` · hardest ${esc(monthLabel(y.worst.month))}` : ''}</span></div>
  </section>
  <section class="card"><div class="card-head"><h2>Month by month</h2><span class="legend"><i class="dot pos"></i>In <i class="dot neg"></i>Out</span></div>${columns(y.months.map((m) => ({ label: shortMonth(m.month), a: m.income, b: m.spent })), { fmt: gbpK })}</section>
  <section class="grid-2">
    <div class="card"><div class="card-head"><h2>Where it came from</h2></div>${bars(y.sources.slice(0, 7).map((x) => ({ ...x, name: bare(x.name) })))}</div>
    <div class="card"><div class="card-head"><h2>Where it went</h2></div>
      <div class="table-wrap"><table class="table"><tbody>${y.cats.map((c) => `<tr><td>${esc(c.name)}</td><td class="r">${gbp0(c.total)}</td><td class="r muted">${c.before ? `${c.total >= c.before ? '▲' : '▼'} ${gbp0(Math.abs(c.total - c.before))}` : 'new'}</td></tr>`).join('')}</tbody></table></div></div>
  </section>
  <section class="card"><div class="card-head"><h2>Biggest single spends</h2></div>
    <ul class="due-list">${y.biggest.map((t) => `<li><span>${esc(t.note || t.category)}<small class="muted">${niceDate(t.date)} · ${esc(t.category)}</small></span><b>${gbp0(t.amount)}</b></li>`).join('')}</ul>
    ${y.netWorth ? `<p>Net worth went from <b>${gbp0(y.netWorth.first.net)}</b> (${niceDate(y.netWorth.first.date)}) to <b>${gbp0(y.netWorth.last.net)}</b> (${niceDate(y.netWorth.last.date)}).</p>` : ''}</section>`;
}

// ---------- spending limits (Budget plan) ----------
export function limitsCard() {
  const s = S(), st = new Map(T.limitStatus(s).map((x) => [x.category, x]));
  const cats = catsOf('expense').filter((c) => c !== '🧾Taxes');
  return `<section class="card" id="limits"><div class="card-head"><h2>Spending limits</h2><span class="muted">a monthly cap per category · Home warns you near or over it</span></div>
    <div class="table-wrap"><table class="table edit"><thead><tr><th>Category</th><th class="r">Limit / month</th><th>This month</th></tr></thead><tbody>
    ${cats.map((c) => { const x = st.get(c); return `<tr><td>${esc(c)}</td><td>${field(`settings.limits||${c}`, s.settings.limits[c] || '', { type: 'money', cls: 'r', placeholder: 'no limit', label: `${c} limit` })}</td><td>${x ? `${meter(x.used, x.over ? 'over' : x.warn ? 'warn' : 'ok')}<small class="muted">${gbp0(x.spent)} · ${x.over ? `${gbp0(-x.left)} over` : `${gbp0(x.left)} left`}</small>` : ''}</td></tr>`; }).join('')}
    </tbody></table></div>
    <div class="row-btns"><button class="btn ghost small" data-action="limits-from-budget">Fill from my budget plan</button></div></section>`;
}
export function limitNudges() {
  return T.limitStatus(S()).filter((x) => x.over || x.warn).slice(0, 2).map((x) => `<div class="nudge ${x.over ? 'warn' : ''}"><strong>${esc(bare(x.category))}: ${x.over ? `${gbp0(-x.left)} over your limit` : `${gbp0(x.left)} left`}</strong> this month (${gbp0(x.spent)} of ${gbp0(x.limit)}).${x.over ? '' : ' You are spending faster than the limit allows.'} <a href="#plan">Limits</a></div>`);
}

// ---------- automatic backups (Settings) ----------
export function backupsCard() {
  const list = ctx.autoBackups || [];
  return `<section class="card"><div class="card-head"><h2>Automatic backups</h2><span class="muted">one a week, last ${list.length ? 4 : 0} kept on this device</span></div>
    ${list.length ? `<ul class="due-list">${list.map((b, i) => `<li><span>${niceDate(b.at.slice(0, 10))}<small class="muted">${b.entries.toLocaleString()} entries</small></span><button class="btn ghost small" data-restore-auto="${i}">${ctx.ui.confirmAuto === i ? 'Tap again to restore' : 'Restore'}</button></li>`).join('')}</ul>` : '<p class="muted">The first one is made next time the app opens.</p>'}
    <p class="muted small-print">These protect against mistakes, not a lost phone. For that, keep sync on, or save a backup file to yourself every month.</p></section>`;
}
