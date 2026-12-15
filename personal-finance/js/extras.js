// Shift log, fuel & mileage, bills calendar, 0% balance-transfer countdown, zakat reminder,
// speak/type-to-add parser and the weekly money report. Pure functions, testable in Node.
import * as C from './calc.js';
import { sourceOf, costLine, isWorkIncome, potAccount, limitStatus } from './tools.js';

const lc = (s) => String(s || '').toLowerCase();

// ---------- shift log ----------
export const PLATFORMS = ['Uber', 'Bolt', 'Central', 'School run'];
const PSRC = { Uber: 'Uber', Bolt: 'Bolt', Central: 'Central Executive & own jobs', 'School run': 'School run' };

// £ per hour for each platform over the last `days` days. Income only counts from the first
// logged shift in the window, so hours and money cover the same stretch.
export function shiftReport(state, now = C.today(), days = 90) {
  const from = C.addDays(now, -days);
  const shifts = (state.shifts || []).filter((s) => s.date > from && s.date <= now);
  const first = shifts.reduce((a, s) => (s.date < a ? s.date : a), now);
  const inc = shifts.length ? state.transactions.filter((t) => t.type === 'income' && t.date >= first && t.date <= now) : [];
  const rows = PLATFORMS.map((p) => {
    const sh = shifts.filter((s) => s.platform === p);
    const hours = C.round2(C.sum(sh, (s) => s.hours)), miles = Math.round(C.sum(sh, (s) => s.miles));
    const earned = C.round2(C.sum(inc.filter((t) => sourceOf(t) === PSRC[p]), (t) => t.amount));
    return { platform: p, shifts: sh.length, hours, miles, earned, perHour: hours ? C.round2(earned / hours) : 0, perMile: miles ? C.round2(earned / miles) : 0 };
  }).filter((r) => r.shifts);
  const hours = C.round2(C.sum(rows, (r) => r.hours)), earned = C.round2(C.sum(rows, (r) => r.earned)), miles = C.sum(rows, (r) => r.miles);
  return { from: first, count: shifts.length, rows, hours, miles, earned, perHour: hours ? C.round2(earned / hours) : 0, best: [...rows].sort((a, b) => b.perHour - a.perHour)[0] || null };
}

// ---------- fuel & mileage ----------
export function fuelReport(state, now = C.today(), n = 6) {
  const months = C.lastNMonths(n, now);
  const fuelTx = state.transactions.filter((t) => t.type === 'expense' && costLine(t) === 'Fuel');
  const per = months.map((m) => {
    const fuel = C.round2(C.sum(fuelTx.filter((t) => t.date.startsWith(m)), (t) => t.amount));
    const miles = Math.round(C.sum((state.shifts || []).filter((s) => s.date.startsWith(m)), (s) => s.miles));
    return { month: m, fuel, miles, perMile: miles ? C.round2(fuel / miles) : 0 };
  });
  const withMiles = per.filter((p) => p.miles > 0);
  const fm = C.sum(withMiles, (p) => p.fuel), mm = C.sum(withMiles, (p) => p.miles);
  const full = per.slice(0, -1).filter((p) => p.fuel > 0);
  return { months: per, perMile: mm ? C.round2(fm / mm) : 0, miles: mm, avgMonth: full.length ? C.round2(C.sum(full, (p) => p.fuel) / full.length) : per.at(-1).fuel, thisMonth: per.at(-1).fuel };
}

// ---------- bills calendar ----------
function prevDate(iso, freq) {
  if (freq === 'weekly') return C.addDays(iso, -7);
  if (freq === 'fortnightly') return C.addDays(iso, -14);
  if (freq === 'yearly') return C.addMonths(iso, -12);
  return C.addMonths(iso, -1);
}
// Every repeating payment that lands between two dates (inclusive).
export function occurrences(state, from, to) {
  const out = [];
  for (const r of state.recurring || []) {
    if (!r.next || !(C.num(r.amount) > 0)) continue;
    let d = r.next, guard = 0;
    while (d > from && guard++ < 400) d = prevDate(d, r.freq);
    for (guard = 0; d <= to && guard < 400; guard++, d = C.nextDate(d, r.freq)) if (d >= from) out.push({ date: d, id: r.id, name: r.name, amount: C.num(r.amount), type: r.type || 'expense', accountId: r.accountId, toAccountId: r.toAccountId });
  }
  return out.sort((a, b) => a.date.localeCompare(b.date));
}
const LIQUID = ['cash', 'bank'];
// A month of bills plus, from today on, where your cash and current accounts are heading.
export function billsCalendar(state, mk, now = C.today()) {
  const start = mk + '-01', end = C.addDays(C.addMonths(start, 1), -1);
  const occ = occurrences(state, start, end);
  const days = {};
  for (const o of occ) (days[o.date] ||= []).push(o);
  const out = C.round2(C.sum(occ.filter((o) => o.type === 'expense'), (o) => o.amount));
  const inn = C.round2(C.sum(occ.filter((o) => o.type === 'income'), (o) => o.amount));
  let tightest = null, projection = null;
  if (end >= now) {
    const liquid = new Set(state.accounts.filter((a) => LIQUID.includes(a.group)).map((a) => a.id));
    const bal = C.accountBalances(state.accounts, state.transactions);
    let cash = C.round2(C.sum([...liquid], (id) => bal[id]));
    const startCash = cash;
    const ahead = occurrences(state, C.addDays(now, 1), end);
    tightest = { date: now, balance: cash };
    for (const o of ahead) {
      const fromL = liquid.has(o.accountId), toL = liquid.has(o.toAccountId);
      if (o.type === 'expense' && fromL) cash -= o.amount;
      else if (o.type === 'income' && fromL) cash += o.amount;
      else if (o.type === 'transfer' && fromL !== toL) cash += toL ? o.amount : -o.amount;
      cash = C.round2(cash);
      if (o.date >= start && cash < tightest.balance) tightest = { date: o.date, balance: cash };
    }
    projection = { start: startCash, end: cash };
  }
  // Busiest week of the month by money going out.
  const weeks = [];
  for (let d = start; d <= end; d = C.addDays(d, 7)) {
    const we = C.addDays(d, 6) > end ? end : C.addDays(d, 6);
    weeks.push({ from: d, to: we, out: C.round2(C.sum(occ.filter((o) => o.type === 'expense' && o.date >= d && o.date <= we), (o) => o.amount)) });
  }
  const heaviest = [...weeks].sort((a, b) => b.out - a.out)[0];
  return { start, end, days, out, inn, count: occ.length, tightest, projection, heaviest: heaviest?.out ? heaviest : null };
}

// ---------- 0% balance transfer countdown ----------
export function promoStatus(state, now = C.today()) {
  const bal = C.accountBalances(state.accounts, state.transactions);
  return state.accounts.filter((a) => a.promoEnd).map((a) => {
    const owed = C.round2(Math.max(0, -(bal[a.id] || 0)));
    const days = C.daysBetween(now, a.promoEnd);
    const months = Math.max(1, C.monthsBetween(now, a.promoEnd) + (days > 0 ? 0 : 1));
    return { id: a.id, name: a.name, end: a.promoEnd, owed, days, months, perMonth: days > 0 ? C.round2(owed / months) : owed, ended: days < 0 };
  });
}

// ---------- zakat date ----------
// Zakat falls a lunar year (354 days) after the last one, so a past date rolls forward by that.
export function zakatNext(state, now = C.today()) {
  let d = state.zakat?.dueDate;
  if (!d) return null;
  let guard = 0;
  while (C.daysBetween(d, now) > 30 && guard++ < 50) d = C.addDays(d, 354);
  return { date: d, days: C.daysBetween(now, d) };
}

// ---------- speak or type to add ----------
const UNITS = { zero: 0, oh: 0, one: 1, a: 1, two: 2, three: 3, four: 4, five: 5, six: 6, seven: 7, eight: 8, nine: 9, ten: 10, eleven: 11, twelve: 12, thirteen: 13, fourteen: 14, fifteen: 15, sixteen: 16, seventeen: 17, eighteen: 18, nineteen: 19 };
const TENS = { twenty: 20, thirty: 30, forty: 40, fourty: 40, fifty: 50, sixty: 60, seventy: 70, eighty: 80, ninety: 90 };
const SCALE = { hundred: 100, thousand: 1000, grand: 1000, k: 1000 };
const POUND = /^(pounds?|quid|squid|£)$/, PENCE = /^(p|pence|pee)$/;
const isNumWord = (w) => w in UNITS && w !== 'a' || w in TENS || w in SCALE || /^\d+(\.\d+)?$/.test(w);
// Reads the first amount in the words: "forty pounds fifty", "twelve fifty", "£40.50", "1.2k".
export function readAmount(words) {
  let i = words.findIndex((w, j) => isNumWord(w) && !(w in SCALE) || (w === 'a' && SCALE[words[j + 1]]));
  if (i < 0) return { amount: null, used: [] };
  const used = [];
  const segs = [[]];
  let prev = null, sep = null;
  for (; i < words.length; i++) {
    const w = words[i];
    if (w === 'and' && segs.at(-1).length) { used.push(i); continue; }
    if (POUND.test(w) || w === 'point') { used.push(i); if (segs.length > 1) break; sep = w === 'point' ? 'point' : 'pound'; segs.push([]); prev = null; continue; }
    if (PENCE.test(w)) { used.push(i); if (segs.length === 1) sep = 'pence'; break; }
    if (!(isNumWord(w) || (w === 'a' && SCALE[words[i + 1]]))) break;
    const small = (x) => x in UNITS || x in TENS || /^\d+$/.test(x) && +x < 100;
    // "twelve fifty": a new small number straight after a finished one starts the pence.
    if (prev && small(w) && segs.length === 1 && (prev in UNITS && !(w in SCALE)) && !(prev in TENS)) { sep = 'pound'; segs.push([]); }
    else if (prev && prev in TENS && w in TENS && segs.length === 1) { sep = 'pound'; segs.push([]); }
    if (segs.length > 2) break;
    segs.at(-1).push(w); used.push(i); prev = w;
  }
  const val = (ws) => {
    let total = 0, cur = 0;
    for (const w of ws) {
      if (/^\d+(\.\d+)?$/.test(w)) cur += Number(w);
      else if (w in UNITS) cur += UNITS[w];
      else if (w in TENS) cur += TENS[w];
      else if (w === 'hundred') cur = (cur || 1) * 100;
      else if (w in SCALE) { total += (cur || 1) * SCALE[w]; cur = 0; }
    }
    return total + cur;
  };
  const pounds = val(segs[0]);
  if (sep === 'pence' && segs.length === 1) return { amount: C.round2(pounds / 100), used };
  const rest = segs[1] || [];
  if (!rest.length) return { amount: C.round2(pounds), used };
  if (sep === 'point') { const digits = rest.map((w) => (/^\d+$/.test(w) ? w : String(UNITS[w] ?? TENS[w] ?? ''))).join(''); return { amount: C.round2(Number(`${pounds}.${digits}`)), used }; }
  return { amount: C.round2(pounds + val(rest) / 100), used };
}
const FILLER = new Set(['on', 'for', 'at', 'spent', 'paid', 'pay', 'by', 'with', 'the', 'my', 'today', 'yesterday', 'from', 'to', 'of', 'in', 'got', 'i', 'just', 'some', 'and', 'it', 'was', 'put', 'add', 'log', 'me', 'via', 'using']);
export function parseSpoken(text, state, now = C.today()) {
  const raw = lc(text).replace(/£\s*(\d)/g, '£ $1').replace(/(\d)(k)\b/g, '$1 k').replace(/[^a-z0-9£.\s']/g, ' ').replace(/\.(?!\d)/g, ' ');
  const words = raw.split(/\s+/).filter(Boolean);
  const { amount, used } = readAmount(words);
  const left = words.filter((_, i) => !used.includes(i));
  const phrase = ` ${left.join(' ')} `;
  const out = { amount, date: /\byesterday\b/.test(phrase) ? C.addDays(now, -1) : undefined };
  const drop = new Set();
  // Account: by name first ("Virgin", "Hagbad"), then by kind ("on card", "cash").
  const accts = [...state.accounts].sort((a, b) => b.name.length - a.name.length);
  const byName = accts.find((a) => a.name.length > 2 && phrase.includes(` ${lc(a.name)} `));
  const kind = /\b(credit card|card|mastercard|visa)\b/.test(phrase) ? 'card' : /\bcash\b/.test(phrase) ? 'cash' : /\b(bank|debit|current account|natwest)\b/.test(phrase) ? 'bank' : null;
  const acct = byName || (kind && state.accounts.find((a) => a.group === kind));
  if (acct) { out.accountId = acct.id; for (const w of lc(acct.name).split(/\s+/)) drop.add(w); }
  for (const w of ['card', 'credit', 'cash', 'bank', 'debit', 'mastercard', 'visa', 'natwest', 'current', 'account']) drop.add(w);
  // Match a note you've used before; its last category comes with it.
  const book = new Map();
  for (const t of state.transactions) { const n = String(t.note || '').trim(); if (n && (!book.has(lc(n)) || t.date >= book.get(lc(n)).date)) book.set(lc(n), t); }
  const hit = [...book.entries()].filter(([k]) => k.length > 1 && phrase.includes(` ${k} `)).sort((a, b) => b[0].length - a[0].length)[0];
  const income = /\b(got paid|paid me|earned|income|received|takings|wages|salary)\b/.test(phrase);
  if (hit) {
    const t = hit[1];
    Object.assign(out, { note: t.note, type: t.type === 'transfer' ? 'expense' : t.type, category: t.category, subcategory: t.subcategory || '' });
    if (income) out.type = 'income';
    return out;
  }
  out.type = income ? 'income' : 'expense';
  const kindCats = state.categories.filter((c) => c.kind === out.type);
  const bare = (n) => lc(n).replace(/^[^a-z0-9]+/i, '').trim();
  for (const c of kindCats) {
    const sub = (c.subs || []).find((x) => x && phrase.includes(` ${lc(x)} `));
    if (sub) { out.category = c.name; out.subcategory = sub; break; }
    if (bare(c.name) && phrase.includes(` ${bare(c.name)} `)) { out.category = c.name; break; }
  }
  const note = left.filter((w) => !FILLER.has(w) && !drop.has(w) && !POUND.test(w) && !/^\d/.test(w)).join(' ');
  if (note) out.note = note.replace(/\b\w/g, (m) => m.toUpperCase());
  return out;
}

// ---------- weekly money report ----------
export function weeklyReport(state, now = C.today()) {
  const cfg = state.settings?.tax || {};
  const from = C.addDays(now, -6);
  const inWeek = (t, a = from, b = now) => t.date >= a && t.date <= b;
  const wk = state.transactions.filter((t) => inWeek(t));
  const totals = (list) => ({ in: C.round2(C.sum(list.filter((t) => t.type === 'income'), (t) => t.amount)), out: C.round2(C.sum(list.filter((t) => t.type === 'expense'), (t) => t.amount)) });
  const cur = totals(wk);
  const past = [];
  for (let i = 1; i <= 8; i++) { const b = C.addDays(from, -1 - (i - 1) * 7), a = C.addDays(b, -6); const l = state.transactions.filter((t) => inWeek(t, a, b)); if (l.length) past.push(totals(l)); }
  const avg = { in: past.length ? C.round2(C.sum(past, (p) => p.in) / past.length) : 0, out: past.length ? C.round2(C.sum(past, (p) => p.out) / past.length) : 0 };
  const work = wk.filter((t) => isWorkIncome(t, cfg) && !(cfg.skipSources || []).includes(sourceOf(t)));
  const bySource = new Map();
  for (const t of work) bySource.set(sourceOf(t), (bySource.get(sourceOf(t)) || 0) + t.amount);
  const sources = [...bySource].map(([name, total]) => ({ name, total: C.round2(total) })).sort((a, b) => b.total - a.total);
  const byCat = new Map();
  for (const t of wk.filter((x) => x.type === 'expense')) byCat.set(t.category, (byCat.get(t.category) || 0) + t.amount);
  const cats = [...byCat].map(([name, total]) => ({ name, total: C.round2(total) })).sort((a, b) => b.total - a.total).slice(0, 5);
  const shifts = (state.shifts || []).filter((s) => inWeek(s));
  const hours = C.round2(C.sum(shifts, (s) => s.hours));
  const workIn = C.round2(C.sum(work, (t) => t.amount));
  const pot = potAccount(state);
  const setAside = pot ? C.round2(C.sum(wk.filter((t) => t.type === 'transfer' && t.toAccountId === pot.id), (t) => t.amount)) : 0;
  const daysLogged = new Set(wk.map((t) => t.date)).size;
  const limits = limitStatus(state, now).filter((l) => l.over || l.warn);
  return { from, to: now, ...cur, net: C.round2(cur.in - cur.out), avg, weeks: past.length, sources, cats, workIn, hours, perHour: hours ? C.round2(workIn / hours) : 0, miles: Math.round(C.sum(shifts, (s) => s.miles)), setAside, setAsideTarget: C.round2(workIn * C.num(cfg.rate ?? 0.25)), entries: wk.length, daysLogged, limits };
}
