import test from 'node:test';
import assert from 'node:assert/strict';
import * as X from '../js/extras.js';
import { blankState } from '../js/store.js';

const tx = (o) => ({ id: Math.random().toString(36).slice(2), time: '12:00', accountId: 'bank', subcategory: '', note: '', description: '', ...o });
const words = (s) => s.toLowerCase().replace(/£\s*(\d)/g, '£ $1').split(/\s+/);

function state() {
  const s = blankState();
  s.settings.tax.income = ['💰 Salary', 'Business'];
  s.transactions = [
    tx({ date: '2026-12-01', type: 'income', amount: 300, category: '💰 Salary', note: 'Uber' }),
    tx({ date: '2026-12-02', type: 'income', amount: 100, category: '💰 Salary', note: 'Bolt' }),
    tx({ date: '2026-12-03', type: 'income', amount: 200, category: 'Business', note: 'Central job' }),
    tx({ date: '2026-11-20', type: 'income', amount: 999, category: '💰 Salary', note: 'Uber' }), // before first shift
    tx({ date: '2026-12-04', type: 'expense', amount: 60, category: '🚖 Transport', subcategory: 'Fuel', note: 'Shell', accountId: 'card' }),
    tx({ date: '2026-11-04', type: 'expense', amount: 40, category: '🚖 Transport', subcategory: 'Fuel', note: 'Esso', accountId: 'card' }),
    tx({ date: '2026-12-10', type: 'expense', amount: 4.5, category: '🍔 Food', subcategory: 'Coffee', note: 'Costa', accountId: 'card' }),
  ];
  s.shifts = [
    { id: 'a', date: '2026-12-01', platform: 'Uber', hours: 10, miles: 200 },
    { id: 'b', date: '2026-12-02', platform: 'Bolt', hours: 5, miles: 100 },
    { id: 'c', date: '2026-12-03', platform: 'Central', hours: 4, miles: 0 },
  ];
  return s;
}

test('readAmount understands spoken and typed money', () => {
  const cases = { 'fuel forty pounds on card': 40, 'twelve fifty costa': 12.5, '£40.50 shell': 40.5, 'one hundred and twenty uber': 120, 'seven ninety nine': 7.99, 'fifty p': 0.5, 'three pounds twenty five': 3.25, 'two thousand five hundred': 2500, 'four point five': 4.5 };
  for (const [k, v] of Object.entries(cases)) assert.equal(X.readAmount(words(k)).amount, v, k);
  assert.equal(X.readAmount(words('costa on card')).amount, null);
});

test('shiftReport works out £ per hour per platform from the first shift on', () => {
  const r = X.shiftReport(state(), '2026-12-15');
  const uber = r.rows.find((x) => x.platform === 'Uber');
  assert.equal(uber.earned, 300); // the 20 Nov Uber money is before the first shift
  assert.equal(uber.perHour, 30);
  assert.equal(uber.perMile, 1.5);
  assert.equal(r.rows.find((x) => x.platform === 'Central').perHour, 50);
  assert.equal(r.hours, 19);
  assert.equal(r.best.platform, 'Central');
});

test('fuelReport gives fuel per month and per mile', () => {
  const f = X.fuelReport(state(), '2026-12-15');
  assert.equal(f.thisMonth, 60);
  assert.equal(f.miles, 300);
  assert.equal(f.perMile, 0.2);
  assert.equal(f.avgMonth, 40);
});

test('billsCalendar places repeating payments and finds the low point', () => {
  const s = state();
  s.accounts.find((a) => a.id === 'bank').opening = 0;
  s.transactions = [tx({ date: '2026-12-01', type: 'income', amount: 1000, category: '💰 Salary', note: 'Uber' })];
  s.recurring = [
    { id: 'r1', name: 'Rent', type: 'expense', amount: 800, accountId: 'bank', freq: 'monthly', next: '2026-12-20' },
    { id: 'r2', name: 'Gym', type: 'expense', amount: 25, accountId: 'card', freq: 'monthly', next: '2026-12-23' },
    { id: 'r3', name: 'Pay', type: 'income', amount: 500, accountId: 'bank', freq: 'weekly', next: '2026-12-22' },
    { id: 'r4', name: 'Old', type: 'expense', amount: 10, accountId: 'bank', freq: 'weekly', next: '2027-01-05' },
  ];
  const b = X.billsCalendar(s, '2026-12', '2026-12-15');
  assert.equal(b.days['2026-12-20'][0].name, 'Rent');
  assert.equal(b.days['2026-12-08'].length, 2); // weekly rules stepped back from their next date
  assert.equal(b.out, 800 + 25 + 50);
  assert.deepEqual(b.tightest, { date: '2026-12-20', balance: 200 }); // card bills don't touch cash
  assert.equal(b.projection.start, 1000);
});

test('promoStatus counts down and splits the balance', () => {
  const s = state();
  s.accounts.find((a) => a.id === 'card').promoEnd = '2027-06-15';
  s.transactions = [tx({ date: '2026-12-01', type: 'expense', amount: 1200, accountId: 'card', category: 'x' })];
  const p = X.promoStatus(s, '2026-12-15')[0];
  assert.equal(p.owed, 1200);
  assert.equal(p.months, 6);
  assert.equal(p.perMonth, 200);
  assert.equal(p.days, 182);
});

test('zakatNext rolls a past date forward by a lunar year', () => {
  const s = state();
  assert.equal(X.zakatNext(s), null);
  s.zakat.dueDate = '2025-03-01';
  const z = X.zakatNext(s, '2026-12-15');
  assert.equal(z.date, '2027-02-07');
  s.zakat.dueDate = '2026-12-20';
  assert.equal(X.zakatNext(s, '2026-12-15').days, 5);
});

test('parseSpoken fills note, category and account', () => {
  const s = state();
  const a = X.parseSpoken('Costa three fifty on card', s, '2026-12-15');
  assert.deepEqual([a.amount, a.note, a.category, a.subcategory, a.accountId, a.type], [3.5, 'Costa', '🍔 Food', 'Coffee', 'card', 'expense']);
  const b = X.parseSpoken('Uber paid me 120 yesterday', s, '2026-12-15');
  assert.deepEqual([b.amount, b.type, b.note, b.date], [120, 'income', 'Uber', '2026-12-14']);
  const c = X.parseSpoken('parking twelve pounds cash', s, '2026-12-15');
  assert.deepEqual([c.amount, c.note, c.accountId], [12, 'Parking', 'cash']);
});

test('weeklyReport compares the week with usual and checks tax set aside', () => {
  const s = state();
  s.shifts = [{ id: 'a', date: '2026-12-10', platform: 'Uber', hours: 8, miles: 0 }];
  s.transactions.push(tx({ date: '2026-12-11', type: 'income', amount: 240, category: '💰 Salary', note: 'Uber' }));
  const r = X.weeklyReport(s, '2026-12-15');
  assert.equal(r.in, 240);
  assert.equal(r.out, 4.5);
  assert.equal(r.workIn, 240);
  assert.equal(r.perHour, 30);
  assert.equal(r.setAsideTarget, 60);
  assert.ok(r.weeks >= 1);
  assert.equal(r.sources[0].name, 'Uber');
});
