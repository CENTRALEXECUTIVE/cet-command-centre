// Pure calculations behind the Tax centre, Driving, Wedding, CET tracker, Year in review,
// spending limits and automatic backups. No DOM here, so it can be tested in Node.
import * as C from './calc.js';
import { taxOn } from './insights.js';

const lc = (s) => String(s || '').toLowerCase();

// ---------- work income sources ----------
export function sourceOf(t) {
  const n = lc(`${t.note} ${t.description}`);
  if (/\buber\b/.test(n)) return 'Uber';
  if (/\bbolt\b/.test(n)) return 'Bolt';
  if (/alpha|goose|\bmax\b|veezu|yorkshire|fielding/.test(n)) return 'Other driving work';
  if (/central|cet\b|airport job|manchester|heathrow/.test(n) || t.category === 'Business') return 'Central Executive & own jobs';
  if (/school|\bht\b/.test(n)) return 'School run';
  return 'Other driving work';
}
export function isWorkIncome(t, cfg) {
  return t.type === 'income' && (new Set(cfg?.income || []).has(t.category) || !!t.business);
}
// Costs the company (CET) should pay you back are not your self-employed costs.
export const isCetCost = (t) => t.type === 'expense' && (/cet costs|cet card|paid personally/i.test(`${t.subcategory} ${t.note}`) || (t.category === 'BUSINESS' && /central|google ads|fiverr|godaddy|linkedin|easytaxi|buyout/i.test(t.note)));
// Fines and speed-awareness courses can never be claimed.
export const isDisallowed = (t) => /\bpcn\b|fine\b|penalty|awareness course|speeding|parking charge notice/i.test(`${t.note} ${t.subcategory}`);
export function isWorkCost(t, cfg) {
  return t.type === 'expense' && (new Set(cfg?.costs || []).has(t.category) || !!t.business) && !isCetCost(t) && !isDisallowed(t) && t.category !== '🧾Taxes';
}
const VEHICLE = /fuel|petrol|diesel|repair|service|tyre|insurance|licen|road tax|mot\b|wash|valet|parts|garage/i;
export function costLine(t) {
  const x = `${t.subcategory} ${t.note}`;
  if (/fuel|petrol|diesel|esso|shell|bp\b|texaco|jet\b/i.test(x)) return 'Fuel';
  if (/insurance|acorn|zego|ingenie/i.test(x)) return 'Insurance';
  if (/repair|service|tyre|mechanic|garage|parts|brake|mercedes|halfords|oil/i.test(x)) return 'Repairs, servicing & tyres';
  if (/licen|road tax|dvla|\bmot\b|plate|dbs|badge|council/i.test(x)) return 'Licensing, road tax & MOT';
  if (/wash|valet/i.test(x)) return 'Car wash & valeting';
  if (/airport|parking|drop|pick|congestion|toll|dart|ulez/i.test(x)) return 'Airport fees, parking & tolls';
  if (/cover/i.test(x)) return 'Cover drivers';
  if (/rent|hire/i.test(x)) return 'Car hire';
  if (/chatgpt|claude|phone|sim\b/i.test(x)) return 'Phone & software';
  return 'Other work costs';
}
export const isVehicleLine = (line) => ['Fuel', 'Insurance', 'Repairs, servicing & tyres', 'Licensing, road tax & MOT', 'Car wash & valeting'].includes(line);

// ---------- tax year ----------
// startYear 2025 = 6 Apr 2025 to 5 Apr 2026, filed and paid by 31 Jan 2027.
export function tyRange(startYear) {
  return { start: `${startYear}-04-06`, end: `${startYear + 1}-04-05`, label: `${startYear}/${String(startYear + 1).slice(2)}`, startYear };
}
export const currentTaxStart = (now = C.today()) => (now >= `${now.slice(0, 4)}-04-06` ? +now.slice(0, 4) : +now.slice(0, 4) - 1);

const group = (list, keyOf) => {
  const m = new Map();
  for (const t of list) { const k = keyOf(t); m.set(k, C.round2((m.get(k) || 0) + t.amount)); }
  return [...m].map(([name, total]) => ({ name, total })).sort((a, b) => b.total - a.total);
};

export function taxReport(state, startYear, now = C.today()) {
  const cfg = state.settings?.tax || {};
  const ty = tyRange(startYear);
  const inYear = state.transactions.filter((t) => t.date >= ty.start && t.date <= ty.end);
  // Sources you've said aren't part of your income are left out (and listed, so nothing is hidden).
  const skip = new Set(cfg.skipSources || []);
  const allInc = inYear.filter((t) => isWorkIncome(t, cfg));
  const inc = allInc.filter((t) => !skip.has(sourceOf(t)));
  const skipped = group(allInc.filter((t) => skip.has(sourceOf(t))), sourceOf);
  const cost = inYear.filter((t) => isWorkCost(t, cfg));
  const privatePct = C.num(cfg.privatePct ?? 0.1);
  const income = group(inc, sourceOf);
  const rawCosts = group(cost, costLine);
  const costs = rawCosts.map((c) => (isVehicleLine(c.name) ? { ...c, claim: C.round2(c.total * (1 - privatePct)) } : { ...c, claim: c.total }));
  const capital = C.round2(C.num(cfg.capital?.[ty.label] || 0));
  const incomeTotal = C.round2(C.sum(income, (x) => x.total));
  const costsTotal = C.round2(C.sum(costs, (x) => x.claim) + capital);
  const profit = C.round2(Math.max(0, incomeTotal - costsTotal));
  const finished = now > ty.end;
  // Partway through a year: project the full year at the same pace.
  const elapsed = finished ? 1 : Math.max(0.02, (C.daysBetween(ty.start, now) + 1) / (C.daysBetween(ty.start, ty.end) + 1));
  const projectedProfit = C.round2(profit / elapsed);
  const tax = taxOn(finished ? profit : projectedProfit);
  // Payments on account for this year are paid in Dec–Aug after the year starts (31 Jan and 31 Jul).
  const paidAuto = state.transactions.filter((t) => t.type === 'expense' && (t.category === '🧾Taxes' || /hmrc|tax bill|payment on account/i.test(t.note)) && t.date >= `${startYear}-12-01` && t.date <= `${startYear + 1}-08-31`);
  const paidList = paidAuto.map((t) => ({ date: t.date, amount: t.amount, note: t.note }));
  const paid = cfg.paid?.[ty.label] != null ? C.num(cfg.paid[ty.label]) : C.round2(C.sum(paidList, (x) => x.amount));
  const balancing = C.round2(tax.total - paid);
  const poa = tax.total > 1000 ? C.round2(tax.total / 2) : 0;
  const schedule = [
    { date: `${startYear + 2}-01-31`, what: `Balance for ${ty.label}${poa ? ` + 1st payment on account for ${startYear + 1}/${String(startYear + 2).slice(2)}` : ''}`, amount: C.round2(Math.max(0, balancing) + poa) },
    ...(poa ? [{ date: `${startYear + 2}-07-31`, what: `2nd payment on account for ${startYear + 1}/${String(startYear + 2).slice(2)}`, amount: poa }] : []),
  ];
  const vehicleTotal = C.round2(C.sum(rawCosts.filter((c) => isVehicleLine(c.name)), (c) => c.total));
  const cetCosts = C.round2(C.sum(inYear.filter(isCetCost), (t) => t.amount));
  const disallowed = inYear.filter((t) => t.type === 'expense' && (new Set(cfg.costs || []).has(t.category) || t.business) && isDisallowed(t));
  return { ...ty, finished, elapsed, income, incomeTotal, costs, capital, costsTotal, profit, projectedProfit, tax, paid, paidList, balancing, poa, schedule, privatePct, vehicleTotal, cetCosts, disallowed, skipped, months: monthsOf(inc, cost, ty) };
}
function monthsOf(inc, cost, ty) {
  const out = [];
  for (let d = ty.start.slice(0, 7); d <= ty.end.slice(0, 7); d = C.monthKey(C.addMonths(d + '-01', 1))) out.push({ month: d, income: C.round2(C.sum(inc.filter((t) => t.date.startsWith(d)), (t) => t.amount)), costs: C.round2(C.sum(cost.filter((t) => t.date.startsWith(d)), (t) => t.amount)) });
  return out;
}
export function accountantSummary(r) {
  const L = [`Self-employment summary ${r.label} (6 April ${r.startYear} to 5 April ${r.startYear + 1})`, `Trade: private hire / executive driver`, '', 'Income received:'];
  r.income.forEach((x) => L.push(`  ${x.name}: £${x.total.toFixed(2)}`));
  L.push(`  Total: £${r.incomeTotal.toFixed(2)}`, '', `Allowable costs (actual costs, ${Math.round(r.privatePct * 100)}% private use taken off car costs):`);
  r.costs.forEach((x) => L.push(`  ${x.name}: £${x.claim.toFixed(2)}${x.claim !== x.total ? ` (of £${x.total.toFixed(2)} spent)` : ''}`));
  if (r.capital) L.push(`  Capital allowances: £${r.capital.toFixed(2)}`);
  L.push(`  Total: £${r.costsTotal.toFixed(2)}`, '', `Profit: £${r.profit.toFixed(2)}`, `Estimated Income Tax £${r.tax.tax.toFixed(2)} + Class 4 NI £${r.tax.ni.toFixed(2)} = £${r.tax.total.toFixed(2)}`, `Payments on account already made: £${C.num(r.paid).toFixed(2)}`);
  if (r.cetCosts) L.push('', `Not included: £${r.cetCosts.toFixed(2)} of Central Executive Transfers Ltd costs paid personally (to be repaid by the company).`);
  L.push('', 'Uber and Bolt figures are payouts received (after their fees). Their annual tax summaries give gross fares and fees.');
  return L.join('\n');
}

// ---------- tax set-aside ----------
export function potAccount(state) {
  const id = state.settings?.tax?.potId;
  return state.accounts.find((a) => a.id === id) || state.accounts.find((a) => /tax/i.test(a.name)) || state.accounts.find((a) => a.group === 'savings' && /pot/i.test(a.name)) || null;
}
export const setAsideRate = (state) => C.num(state.settings?.tax?.rate ?? 0.25);
export function setAsideFor(amount, state) { return C.round2(C.num(amount) * setAsideRate(state)); }

// ---------- is driving worth it ----------
export function drivingReport(state, now = C.today(), n = 12) {
  const cfg = state.settings?.tax || {};
  const months = C.lastNMonths(n + 1, now).slice(0, n);
  const from = months[0] + '-01', to = C.monthKey(now) + '-01';
  const inRange = state.transactions.filter((t) => t.date >= from && t.date < to);
  const inc = inRange.filter((t) => isWorkIncome(t, cfg)), cost = inRange.filter((t) => isWorkCost(t, cfg));
  const per = months.map((m) => {
    const i = C.sum(inc.filter((t) => t.date.startsWith(m)), (t) => t.amount), c = C.sum(cost.filter((t) => t.date.startsWith(m)), (t) => t.amount);
    return { month: m, income: C.round2(i), costs: C.round2(c), net: C.round2(i - c) };
  });
  const used = per.filter((p) => p.income || p.costs);
  const div = used.length || 1;
  const income = C.round2(C.sum(per, (p) => p.income)), costs = C.round2(C.sum(per, (p) => p.costs));
  const sources = group(inc, sourceOf).map((x) => ({ ...x, share: income ? x.total / income : 0 }));
  const lines = group(cost, costLine).map((x) => ({ ...x, perMonth: C.round2(x.total / div) }));
  const net = C.round2(income - costs);
  const tax = taxOn(net * (12 / div));
  const afterTaxMonth = C.round2((net * (12 / div) - tax.total) / 12);
  return { months: per, used: used.length, income, costs, net, sources, lines, perMonth: { income: C.round2(income / div), costs: C.round2(costs / div), net: C.round2(net / div), afterTax: afterTaxMonth }, costRatio: income ? costs / income : 0, perWeek: C.round2((afterTaxMonth * 12) / 52) };
}

// ---------- wedding ----------
export const WEDDING_TEMPLATE = [['Venue & hall', 8000], ['Catering', 7000], ['Mahr & gold', 5000], ['Clothes', 2500], ['Photo & video', 1500], ['Decor & flowers', 1500], ['Honeymoon', 3000], ['Other & buffer', 1500]];
export function weddingPlan(state, now = C.today()) {
  const w = state.wedding || {};
  const goal = state.goals?.sinking?.find((g) => /wedding/i.test(g.name));
  const target = C.num(w.budget || goal?.target || 30000);
  const date = w.date || goal?.date || '';
  const items = w.items || [];
  const planned = C.round2(C.sum(items, (i) => C.num(i.budget)));
  const spent = C.round2(C.sum(items, (i) => C.num(i.paid)));
  const held = C.round2(C.sum((state.networth?.assets || []).filter((a) => /wedding/i.test(a.name)), (a) => C.num(a.value)));
  const saved = C.round2(Math.max(held, C.num(goal?.saved)));
  const hagbadAcc = state.accounts.find((a) => /hagbad/i.test(a.name));
  const hagbadBal = hagbadAcc ? C.round2(C.accountBalances(state.accounts, state.transactions)[hagbadAcc.id] || 0) : 0;
  const hagbad = w.useHagbad === false ? 0 : C.num(w.hagbad ?? hagbadBal);
  const have = C.round2(saved + hagbad + spent);
  const gap = C.round2(Math.max(0, target - have));
  const days = date ? Math.max(0, C.daysBetween(now, date)) : null;
  const monthsLeft = date ? Math.max(1, Math.ceil(days / 30.44)) : null;
  return { target, date, items, planned, spent, held, saved, hagbad, hagbadAcc, have, gap, days, monthsLeft, perMonth: monthsLeft ? C.round2(gap / monthsLeft) : null, progress: target ? Math.min(1, have / target) : 0 };
}

// ---------- what Central Executive owes ----------
export function owedSummary(state) {
  const list = state.owed || [];
  const out = list.filter((x) => !x.repaid), back = list.filter((x) => x.repaid);
  const known = new Set(list.map((x) => x.txId).filter(Boolean));
  const claimable = state.transactions.filter((t) => isCetCost(t) && !known.has(t.id)).sort((a, b) => b.date.localeCompare(a.date));
  return { outstanding: C.round2(C.sum(out, (x) => C.num(x.amount))), repaid: C.round2(C.sum(back, (x) => C.num(x.amount))), open: out, back, claimable, claimableTotal: C.round2(C.sum(claimable, (t) => t.amount)) };
}
// Keeps the "Owed by Central Executive" asset in step with the tracker.
export function syncOwedAsset(state) {
  const total = owedSummary(state).outstanding;
  const assets = (state.networth.assets ||= []);
  let a = assets.find((x) => /central exec|cet/i.test(x.name) && /owe/i.test(x.name));
  if (!a) { if (!total) return; a = { id: Math.random().toString(36).slice(2, 10), name: 'Owed by Central Executive', value: 0 }; assets.push(a); }
  a.value = total;
}

// ---------- spending limits ----------
export function limitStatus(state, now = C.today()) {
  const lim = state.settings?.limits || {};
  const mk = C.monthKey(now);
  const dom = +now.slice(8), dim = new Date(+now.slice(0, 4), +now.slice(5, 7), 0).getDate();
  const spent = new Map();
  for (const t of state.transactions) if (t.type === 'expense' && t.date.startsWith(mk)) spent.set(t.category, (spent.get(t.category) || 0) + t.amount);
  return Object.entries(lim).filter(([, v]) => C.num(v) > 0).map(([category, limit]) => {
    const s = C.round2(spent.get(category) || 0); limit = C.num(limit);
    const pace = s / Math.max(0.05, dom / dim);
    return { category, limit, spent: s, left: C.round2(limit - s), used: s / limit, over: s > limit, warn: s <= limit && (s >= limit * 0.9 || pace > limit * 1.15) };
  }).sort((a, b) => b.used - a.used);
}
export function limitsFromBudget(state) {
  const out = {};
  for (const i of state.budget?.items || []) if (i.category && i.group !== 'savings') out[i.category] = C.round2((out[i.category] || 0) + C.num(i.amount));
  return out;
}

// ---------- year in review ----------
export function yearReview(state, year) {
  const y = String(year);
  const list = state.transactions.filter((t) => t.date.startsWith(y) && t.type !== 'transfer');
  const prev = state.transactions.filter((t) => t.date.startsWith(String(+year - 1)) && t.type !== 'transfer');
  const tot = (l, type) => C.round2(C.sum(l.filter((t) => t.type === type), (t) => t.amount));
  const income = tot(list, 'income'), spent = tot(list, 'expense');
  const months = Array.from({ length: 12 }, (_, i) => { const mk = `${y}-${String(i + 1).padStart(2, '0')}`; const l = list.filter((t) => t.date.startsWith(mk)); return { month: mk, income: tot(l, 'income'), spent: tot(l, 'expense') }; });
  const active = months.filter((m) => m.income || m.spent);
  const byNet = [...active].sort((a, b) => b.income - b.spent - (a.income - a.spent));
  const cats = group(list.filter((t) => t.type === 'expense'), (t) => t.category);
  const prevCats = new Map(group(prev.filter((t) => t.type === 'expense'), (t) => t.category).map((c) => [c.name, c.total]));
  const hist = (state.networth?.history || []).filter((h) => h.date.startsWith(y)).sort((a, b) => a.date.localeCompare(b.date));
  return {
    year: +year, income, spent, saved: C.round2(income - spent), rate: income ? (income - spent) / income : 0, entries: list.length,
    prev: { income: tot(prev, 'income'), spent: tot(prev, 'expense') },
    months, best: byNet[0], worst: byNet.at(-1),
    cats: cats.slice(0, 8).map((c) => ({ ...c, before: prevCats.get(c.name) || 0 })),
    sources: group(list.filter((t) => t.type === 'income'), (t) => (isWorkIncome(t, state.settings?.tax) ? sourceOf(t) : t.category)),
    biggest: list.filter((t) => t.type === 'expense').sort((a, b) => b.amount - a.amount).slice(0, 5),
    netWorth: hist.length ? { first: hist[0], last: hist.at(-1) } : null,
  };
}
export const yearsWithData = (state) => [...new Set(state.transactions.map((t) => t.date.slice(0, 4)))].sort().reverse();

// ---------- automatic backups ----------
// Keeps the newest `keep` snapshots, at most one a week.
export function rollBackups(list, state, now = new Date().toISOString(), keep = 4) {
  const l = Array.isArray(list) ? [...list] : [];
  const last = l[0]?.at;
  if (last && new Date(now) - new Date(last) < 7 * 864e5) return null;
  l.unshift({ at: now, entries: state.transactions.length, state });
  return l.slice(0, keep);
}
export const VEHICLE_RE = VEHICLE;
