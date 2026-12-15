// Screens for the shift log, fuel & mileage, bills calendar, weekly report and the Home nudges
// for the 0% card countdown and zakat date.
import * as C from './calc.js';
import * as X from './extras.js';
import { columns, PALETTE } from './charts.js';
import { ctx, esc, gbp, gbp0, gbpK, pct, niceDate, shortMonth, monthLabel, field, select, delBtn, addBtn, bare } from './ui.js';

const S = () => ctx.state;
const short = (iso) => `${+iso.slice(8)} ${['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][+iso.slice(5, 7) - 1]}`;

// ---------- Driving page: shift log + fuel ----------
export function shiftCards() {
  const s = S(), r = X.shiftReport(s), f = X.fuelReport(s);
  const recent = [...(s.shifts || [])].sort((a, b) => b.date.localeCompare(a.date)).slice(0, ctx.ui.allShifts ? 200 : 8);
  const last = [...(s.shifts || [])].sort((a, b) => b.date.localeCompare(a.date))[0];
  const tpl = { date: C.today(), platform: last?.platform || 'Uber', hours: 0, miles: 0 };
  return `<section class="card" id="shifts"><div class="card-head"><h2>Shift log</h2>${addBtn('shifts', 'Log a shift', tpl)}</div>
    ${r.rows.length ? `<p class="lede small">Last 90 days: <b>${r.hours} hours</b> for ${gbp0(r.earned)}, so <b>${gbp(r.perHour)} an hour</b> before costs.${r.best && r.rows.length > 1 ? ` ${esc(r.best.platform)} pays best.` : ''}</p>
    <div class="table-wrap"><table class="table"><thead><tr><th>Platform</th><th class="r">Shifts</th><th class="r">Hours</th><th class="r">Earned</th><th class="r">£ / hour</th><th class="r">£ / mile</th></tr></thead><tbody>
      ${r.rows.map((x) => `<tr><td>${esc(x.platform)}</td><td class="r">${x.shifts}</td><td class="r">${x.hours}</td><td class="r">${gbp0(x.earned)}</td><td class="r"><b>${gbp(x.perHour)}</b></td><td class="r">${x.miles ? gbp(x.perMile) : '—'}</td></tr>`).join('')}</tbody></table></div>`
    : '<p class="muted">Log each shift (hours, and miles if you know them) to see what Uber, Bolt and Central really pay per hour. Earnings come from what you already log.</p>'}
    ${recent.length ? `<div class="shift-list">${recent.map((x) => `<div class="shift-row">${field(`shifts|${x.id}|date`, x.date, { type: 'date', label: 'Shift date' })}${select(`shifts|${x.id}|platform`, x.platform, X.PLATFORMS, { label: 'Platform' })}<label class="lbl tiny">Hours${field(`shifts|${x.id}|hours`, x.hours || '', { type: 'number', step: '0.25', label: 'Hours', placeholder: '0' })}</label><label class="lbl tiny">Miles${field(`shifts|${x.id}|miles`, x.miles || '', { type: 'number', step: '1', label: 'Miles', placeholder: '0' })}</label>${delBtn('shifts', x.id, 'shift')}</div>`).join('')}</div>
      ${(s.shifts || []).length > 8 ? `<button class="link" data-toggle-ui="allShifts">${ctx.ui.allShifts ? 'Show fewer' : `Show all ${(s.shifts || []).length}`}</button>` : ''}` : ''}
  </section>
  <section class="card" id="fuel"><div class="card-head"><h2>Fuel & mileage</h2><span class="muted">${f.perMile ? `${gbp(f.perMile)} a mile` : 'add miles to your shifts for cost per mile'}</span></div>
    <div class="kpis mini"><div class="kpi"><span class="k-label">Fuel this month</span><span class="k-val">${gbp0(f.thisMonth)}</span></div><div class="kpi"><span class="k-label">Average month</span><span class="k-val">${gbp0(f.avgMonth)}</span></div><div class="kpi"><span class="k-label">Fuel per mile</span><span class="k-val">${f.perMile ? `${Math.round(f.perMile * 100)}p` : '—'}</span><span class="k-foot">${f.miles ? `${f.miles.toLocaleString('en-GB')} miles logged` : 'no miles yet'}</span></div></div>
    ${columns(f.months.map((m) => ({ label: shortMonth(m.month), a: m.fuel, b: 0 })), { fmt: gbpK, aLabel: 'Fuel', bLabel: 'Other' })}
    <p class="muted small-print">Fuel is anything you log with “fuel”, “petrol”, “diesel”, Shell, Esso, BP and so on in the note or subcategory.${f.perMile ? ` HMRC's simplified rate is 45p a mile for the first 10,000 business miles, a useful check against your real ${Math.round(f.perMile * 100)}p of fuel.` : ''}</p></section>`;
}

// ---------- Repeating page: bills calendar ----------
export function billsCard() {
  const s = S(), now = C.today();
  const mk = ctx.ui.billMonth || C.monthKey(now);
  const b = X.billsCalendar(s, mk, now);
  const first = new Date(b.start + 'T12:00').getDay(), lead = (first + 6) % 7; // Monday first
  const dim = +b.end.slice(8);
  const cells = [];
  for (let i = 0; i < lead; i++) cells.push('<div class="bc-cell empty"></div>');
  for (let d = 1; d <= dim; d++) {
    const iso = `${mk}-${String(d).padStart(2, '0')}`, list = b.days[iso] || [];
    const out = C.sum(list.filter((o) => o.type === 'expense'), (o) => o.amount), inn = C.sum(list.filter((o) => o.type === 'income'), (o) => o.amount);
    const tight = b.tightest && b.tightest.date === iso && list.length;
    cells.push(`<div class="bc-cell ${iso === now ? 'today' : ''} ${tight ? 'tight' : ''} ${list.length ? 'has' : ''}" title="${esc(list.map((o) => `${o.name} ${gbp(o.amount)}`).join(', '))}"><span class="bc-d">${d}</span>${out ? `<span class="bc-out">${gbpK(out)}</span>` : ''}${inn ? `<span class="bc-in">+${gbpK(inn)}</span>` : ''}${list.slice(0, 2).map((o) => `<small>${esc(o.name)}</small>`).join('')}${list.length > 2 ? `<small>+${list.length - 2} more</small>` : ''}</div>`);
  }
  const t = b.tightest;
  return `<section class="card" id="bills-cal"><div class="card-head"><h2>Bills calendar</h2><span class="row-btns"><button class="btn ghost small" data-bill-step="-1" aria-label="Previous month">‹</button><b>${esc(monthLabel(mk, true))}</b><button class="btn ghost small" data-bill-step="1" aria-label="Next month">›</button></span></div>
    <p class="lede small">${b.count ? `${gbp0(b.out)} of bills this month${b.inn ? ` and ${gbp0(b.inn)} coming in on repeat` : ''}.` : 'Nothing on repeat this month.'}
      ${t && b.count ? ` Cash and current accounts are lowest on <b>${niceDate(t.date)}</b> at <b class="${t.balance < 0 ? 'neg' : ''}">${gbp0(t.balance)}</b>${t.balance < 0 ? ', so move money in before then.' : '.'}` : ''}
      ${b.heaviest ? ` Busiest week: ${short(b.heaviest.from)} to ${short(b.heaviest.to)} (${gbp0(b.heaviest.out)}).` : ''}</p>
    <div class="bc-grid">${['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => `<div class="bc-h">${d}</div>`).join('')}${cells.join('')}</div>
    <p class="muted small-print">The low point only counts repeating payments from tomorrow on, starting from today's cash and current account balances. Day-to-day spending comes on top.</p></section>`;
}

// ---------- Accounts page: 0% countdown under each card ----------
export function promoLine(a) {
  const p = X.promoStatus(S()).find((x) => x.id === a.id);
  if (!p) return '';
  if (p.ended) return `<p class="promo-line warn">0% ended ${niceDate(p.end)}. Interest is now being charged on ${gbp0(p.owed)}.</p>`;
  return `<p class="promo-line ${p.days <= 90 ? 'warn' : ''}">0% ends ${niceDate(p.end)}: <b>${p.days} days</b>. ${p.owed ? `Pay <b>${gbp0(p.perMonth)} a month</b> to clear ${gbp0(p.owed)} in time.` : 'Nothing owed on it.'}</p>`;
}

// ---------- Home nudges ----------
export function extraNudges() {
  const s = S(), now = C.today(), out = [];
  if (s.settings.sample) return out;
  for (const p of X.promoStatus(s, now)) {
    if (!p.owed) continue;
    if (p.ended) out.push(`<div class="nudge warn"><strong>${esc(p.name)}: 0% has ended.</strong> ${gbp0(p.owed)} is now on interest. Clear it or move it to a new 0% deal. <a href="#accounts">Accounts</a></div>`);
    else if (p.days <= 120) out.push(`<div class="nudge ${p.days <= 45 ? 'warn' : ''}"><strong>${esc(p.name)}: 0% ends in ${p.days} days</strong> (${niceDate(p.end)}). Pay ${gbp0(p.perMonth)} a month to clear ${gbp0(p.owed)} before interest starts. <a href="#accounts">Accounts</a></div>`);
  }
  const z = X.zakatNext(s, now);
  if (z && z.days <= 30) out.push(`<div class="nudge ${z.days <= 7 ? 'warn' : ''}"><strong>Zakat ${z.days > 0 ? `is due in ${z.days} day${z.days > 1 ? 's' : ''}` : z.days === 0 ? 'is due today' : `was due ${-z.days} day${z.days < -1 ? 's' : ''} ago`}</strong> (${niceDate(z.date)}). Update gold and silver prices, then check the amount. <a href="#invest">Work it out</a></div>`);
  return out;
}

// ---------- Weekly report page ----------
export function weekReport() {
  const s = S(), r = X.weeklyReport(s, ctx.ui.weekEnd || C.today());
  const diff = (a, b) => (b ? `${a >= b ? '▲' : '▼'} ${gbp0(Math.abs(a - b))} vs usual` : '');
  const max = Math.max(1, ...r.cats.map((c) => c.total));
  return `<header class="page-head"><div><p class="eyebrow">Weekly money report</p><h1>${short(r.from)} to ${short(r.to)}</h1>
    <p class="lede">${r.entries ? `You brought in <b>${gbp0(r.in)}</b> and spent <b>${gbp0(r.out)}</b>, so you're <b class="${r.net < 0 ? 'neg' : 'pos'}">${r.net < 0 ? 'down' : 'up'} ${gbp0(Math.abs(r.net))}</b> on the week. You logged on ${r.daysLogged} of 7 days.` : 'Nothing logged in these 7 days yet.'}</p></div>
    <label class="lbl">Week ending<input type="date" class="in" data-ui="weekEnd" value="${esc(ctx.ui.weekEnd || C.today())}"></label></header>
  <section class="kpis">
    <div class="kpi t1"><span class="k-label">In</span><span class="k-val pos">${gbp0(r.in)}</span><span class="k-foot">${diff(r.in, r.avg.in)}</span></div>
    <div class="kpi t2"><span class="k-label">Out</span><span class="k-val neg">${gbp0(r.out)}</span><span class="k-foot">${diff(r.out, r.avg.out)}</span></div>
    <div class="kpi t3"><span class="k-label">Driving per hour</span><span class="k-val">${r.hours ? gbp(r.perHour) : '—'}</span><span class="k-foot">${r.hours ? `${r.hours} hours${r.miles ? `, ${r.miles} miles` : ''}` : '<a href="#driving">log your shifts</a>'}</span></div>
    <div class="kpi t4"><span class="k-label">Put aside for tax</span><span class="k-val">${gbp0(r.setAside)}</span><span class="k-foot">${r.setAsideTarget ? `aim: ${gbp0(r.setAsideTarget)}` : 'no work income this week'}</span></div>
  </section>
  <section class="grid-2">
    <div class="card"><div class="card-head"><h2>Work income</h2><b>${gbp0(r.workIn)}</b></div>${r.sources.length ? `<ul class="due-list">${r.sources.map((x) => `<li><span>${esc(x.name)}</span><b>${gbp0(x.total)}</b></li>`).join('')}</ul>` : '<p class="muted">No work income logged this week.</p>'}</div>
    <div class="card"><div class="card-head"><h2>Where it went</h2></div>${r.cats.length ? `<ul class="bars">${r.cats.map((c, i) => `<li><span class="b-name">${esc(bare(c.name))}</span><span class="b-track"><span style="width:${(c.total / max) * 100}%;background:${PALETTE[i % PALETTE.length]}"></span></span><span class="b-val">${gbp0(c.total)}</span></li>`).join('')}</ul>` : '<p class="muted">No spending logged.</p>'}</div>
  </section>
  ${r.limits.length ? `<section class="card"><div class="card-head"><h2>Spending limits</h2></div><ul class="due-list">${r.limits.map((l) => `<li><span>${esc(bare(l.category))}</span><b class="${l.over ? 'neg' : ''}">${gbp0(l.spent)} of ${gbp0(l.limit)}${l.over ? ' · over' : ' · close'}</b></li>`).join('')}</ul></section>` : ''}
  <section class="card"><div class="card-head"><h2>Before next week</h2></div><ul class="checklist">
    ${r.daysLogged < 7 ? `<li>${7 - r.daysLogged} day${7 - r.daysLogged > 1 ? 's have' : ' has'} nothing logged. Cash spends or fuel missing? <button class="link" data-action="quick-add">Add now</button></li>` : '<li>Every day has entries. 👌</li>'}
    ${r.setAsideTarget > r.setAside + 1 ? `<li>Move ${gbp0(r.setAsideTarget - r.setAside)} to your tax pot to stay on track. <a href="#tax">Tax centre</a></li>` : ''}
    ${r.weeks ? `<li>A usual week for you: ${gbp0(r.avg.in)} in, ${gbp0(r.avg.out)} out (last ${r.weeks} weeks).</li>` : ''}
  </ul><div class="row-btns"><button class="btn primary small" data-action="week-done">All logged for this week</button></div></section>`;
}
