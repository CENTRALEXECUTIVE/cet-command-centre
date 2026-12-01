import test from 'node:test';
import assert from 'node:assert/strict';
import * as T from '../js/tools.js';
import { blankState, migrate } from '../js/store.js';

const tx = (o) => ({ id: Math.random().toString(36).slice(2), time: '12:00', accountId: 'bank', subcategory: '', note: '', description: '', ...o });
function state(extra = []) {
  const s = blankState();
  s.settings.tax = { income: ['💰 Salary', 'Business'], costs: ['BUSINESS', '🚖 Transport'], capital: {}, paid: {}, privatePct: 0.1 };
  s.transactions = [
    tx({ date: '2025-05-01', type: 'income', amount: 30000, category: '💰 Salary', note: 'Uber' }),
    tx({ date: '2025-06-01', type: 'income', amount: 10000, category: 'Business', note: 'Central job' }),
    tx({ date: '2025-07-01', type: 'income', amount: 5000, category: '💰 Salary', note: 'Bolt' }),
    tx({ date: '2025-07-02', type: 'expense', amount: 5000, category: '🚖 Transport', subcategory: 'Fuel', note: 'Esso' }),
    tx({ date: '2025-07-03', type: 'expense', amount: 1000, category: 'BUSINESS', subcategory: 'Cover drivers', note: 'Huzaifa' }),
    tx({ date: '2025-07-04', type: 'expense', amount: 1595, category: 'BUSINESS', note: 'Central Google Ads' }),
    tx({ date: '2025-07-05', type: 'expense', amount: 60, category: '🚖 Transport', note: 'Parking fine MAN' }),
    tx({ date: '2026-01-02', type: 'expense', amount: 500, category: '🧾Taxes', note: 'Tax Bill Upfront 25/26' }),
    tx({ date: '2026-07-26', type: 'expense', amount: 500, category: '🧾Taxes', note: 'Tax Bill Upfront 25/26' }),
    tx({ date: '2026-05-01', type: 'income', amount: 999, category: '💰 Salary', note: 'Uber' }), // next tax year
    ...extra,
  ];
  return s;
}

test('tax year 2025/26 report: sources, costs, private use, CET costs and fines left out', () => {
  const r = T.taxReport(state(), 2025, '2026-12-01');
  assert.equal(r.label, '2025/26');
  assert.equal(r.incomeTotal, 45000);
  assert.deepEqual(r.income.map((x) => x.name), ['Uber', 'Central Executive & own jobs', 'Bolt']);
  assert.equal(r.costs.find((c) => c.name === 'Fuel').claim, 4500); // 10% personal use off car costs
  assert.equal(r.costs.find((c) => c.name === 'Cover drivers').claim, 1000); // not a car cost
  assert.equal(r.costsTotal, 5500);
  assert.equal(r.profit, 39500);
  assert.equal(r.cetCosts, 1595);
  assert.equal(r.disallowed.length, 1);
  assert.equal(r.paid, 1000);
  assert.ok(r.finished);
  // Jan 2027 = balance (bill − paid) + half the bill as the first payment on account.
  assert.equal(r.schedule[0].date, '2027-01-31');
  assert.equal(r.schedule[0].amount, Math.round((r.tax.total - 1000 + r.tax.total / 2) * 100) / 100);
  assert.equal(r.schedule[1].date, '2027-07-31');
});

test('capital allowances reduce profit; accountant summary lists the figures', () => {
  const s = state(); s.settings.tax.capital['2025/26'] = 1500;
  const r = T.taxReport(s, 2025, '2026-12-01');
  assert.equal(r.profit, 38000);
  const txt = T.accountantSummary(r);
  assert.match(txt, /Capital allowances: £1500.00/);
  assert.match(txt, /Not included: £1595.00/);
});

test('tax pot account and set-aside', () => {
  const s = state();
  s.accounts.push({ id: 'pot', name: 'NatWest savings pot', group: 'savings', opening: 0 });
  assert.equal(T.potAccount(s).id, 'pot');
  assert.equal(T.setAsideFor(200, s), 50);
  s.settings.tax.rate = 0.3;
  assert.equal(T.setAsideFor(200, s), 60);
});

test('driving report averages the last 12 full months', () => {
  const s = state();
  const d = T.drivingReport(s, '2026-05-15');
  assert.equal(d.months.length, 12);
  assert.equal(d.months[0].month, '2025-05');
  assert.equal(d.months.at(-1).month, '2026-04');
  assert.equal(d.income, 45000);
  assert.ok(d.costRatio > 0.13 && d.costRatio < 0.14);
});

test('wedding plan counts money held, hagbad and items paid', () => {
  const s = state();
  s.goals.sinking.push({ id: 'w', name: 'Wedding', target: 30000, date: '2027-03-31', saved: 6000 });
  s.wedding = { items: [{ id: 'a', name: 'Venue', budget: 8000, paid: 1000 }], hagbad: 6000 };
  const w = T.weddingPlan(s, '2026-12-01');
  assert.equal(w.have, 13000);
  assert.equal(w.gap, 17000);
  assert.equal(w.monthsLeft, 4);
  assert.equal(w.perMonth, 4250);
});

test('CET owed: tracker total feeds the net-worth asset; migrate carries an old balance over', () => {
  const s = state();
  s.networth.assets = [{ id: 'x', name: 'Owed by Central Executive', value: 1800 }];
  delete s.owed;
  const m = migrate(s);
  assert.equal(m.owed.length, 1);
  assert.equal(m.owed[0].amount, 1800);
  assert.equal(T.owedSummary(m).claimable.length, 1); // the Google Ads cost
  m.owed.push({ id: 'y', date: '2025-07-04', what: 'Google Ads', amount: 1595, repaid: false });
  m.owed[0].repaid = true;
  T.syncOwedAsset(m);
  assert.equal(m.networth.assets[0].value, 1595);
});

test('spending limits flag over and near', () => {
  const s = blankState();
  s.settings.limits = { '🍜 Food': 100, '👬🏻 Social Life': 200 };
  s.transactions = [tx({ date: '2026-12-10', type: 'expense', amount: 120, category: '🍜 Food' }), tx({ date: '2026-12-10', type: 'expense', amount: 190, category: '👬🏻 Social Life' })];
  const st = T.limitStatus(s, '2026-12-20');
  assert.equal(st[0].category, '🍜 Food');
  assert.ok(st[0].over);
  assert.ok(st[1].warn && !st[1].over);
});

test('year review and weekly auto backups', () => {
  const y = T.yearReview(state(), 2025);
  assert.equal(y.income, 45000);
  assert.equal(y.months.length, 12);
  const s = state();
  const a = T.rollBackups([], s, '2026-12-01T10:00:00Z');
  assert.equal(a.length, 1);
  assert.equal(T.rollBackups(a, s, '2026-12-03T10:00:00Z'), null); // too soon
  let l = a;
  for (let i = 1; i <= 5; i++) l = T.rollBackups(l, s, `2026-12-${String(1 + i * 7).padStart(2, '0')}T10:00:00Z`) || l;
  assert.equal(l.length, 4);
});

test('income sources can be left out of the tax report', () => {
  const s = state([tx({ date: '2025-08-01', type: 'income', amount: 1000, category: '💰 Salary', note: 'Alpha' })]);
  assert.equal(T.taxReport(s, 2025, '2026-12-01').incomeTotal, 46000);
  s.settings.tax.skipSources = ['Other driving work'];
  const r = T.taxReport(s, 2025, '2026-12-01');
  assert.equal(r.incomeTotal, 45000);
  assert.deepEqual(r.skipped, [{ name: 'Other driving work', total: 1000 }]);
});

test('other firms are never counted as Central', () => {
  assert.equal(T.sourceOf({ note: 'Max job', category: 'Business' }), 'Other driving work');
  assert.equal(T.sourceOf({ note: 'Manchester airport Goose', category: '💰 Salary' }), 'Other driving work');
  assert.equal(T.sourceOf({ note: 'Uber goose' }), 'Uber');
});
