/* ==========================================================================
   data.js: settings, lookup lists and the target rules
   --------------------------------------------------------------------------
   The settings come from the server (config/tracker.php) through
   window.APP, so PHP and JavaScript always agree. The sample data now
   lives in the MySQL database (database/seeders/DemoDataSeeder.php).
   ========================================================================== */

const CONFIG = {
  office: APP.config.office,
  // The plan year being viewed. It changes when someone picks another year in the top bar.
  planYear: APP.config.planYear,
  // The tracker pretends today is this date so the 2027 plan has data to show.
  // Set TRACKER_DEMO_TODAY= (empty) in .env to use the real date.
  demoToday: APP.config.demoToday,
  // A month's accomplishments are due on this day of the following month.
  reportDueDay: APP.config.reportDueDay,
  storageKey: 'dti-bohol-tracker-v1',
};

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const MONTHS_LONG = ['January', 'February', 'March', 'April', 'May', 'June', 'July',
  'August', 'September', 'October', 'November', 'December'];

const QUARTERS = [
  { id: 'Q1', label: 'Q1 (Jan to Mar)', from: 0, to: 2 },
  { id: 'Q2', label: 'Q2 (Apr to Jun)', from: 3, to: 5 },
  { id: 'Q3', label: 'Q3 (Jul to Sep)', from: 6, to: 8 },
  { id: 'Q4', label: 'Q4 (Oct to Dec)', from: 9, to: 11 },
];

// Division codes from the Excel template. Add full names when confirmed with the client.
const DIVISIONS = [
  { id: 'SDD', name: 'SDD' },
  { id: 'CPD', name: 'CPD' },
  { id: 'FAD', name: 'FAD' },
  { id: 'PMSU', name: 'PMSU' },
  { id: 'HR', name: 'HR' },
];

const CATEGORIES = ['PGS', 'OORC', 'PGS & OORC'];

/* Assigned areas in the Add user form: the provincial office, then a Negosyo Center (NC) for every
   town in Bohol. The list is in config/tracker.php. Admins can also type a new area in the form,
   and it stays in the list for the next account. */
const ASSIGNED_AREAS = APP.config.assignedAreas || [];

/* An account is one person in one assigned area. Someone who handles several areas has one account
   for each, so the data stays separate. Accounts with the same email belong to the same person. */

// How an account reads wherever staff are listed: "Maria Santos - NC Tubigon".
function accountLabel(u) { return u.area ? `${u.name} - ${u.area}` : u.name; }

// The area and division under a name: "NC Tubigon, SDD".
function areaAndDivision(u) { return [u.area, u.division].filter(Boolean).join(', '); }

const personKey = (u) => String(u.email || u.id).trim().toLowerCase();

// Accounts put together by person, in the order given: [{ user, accounts }].
function groupByPerson(users) {
  const groups = [];
  users.forEach((u) => {
    const last = groups[groups.length - 1];
    if (last && personKey(last.user) === personKey(u)) last.accounts.push(u);
    else groups.push({ user: u, accounts: [u] });
  });
  return groups;
}

/* The username an account starts with: the name, then the area.
     Maria Clara + NC Tubigon  ->  mariaclarancTubigon
   If that's taken, a number is added at the end. app/Support/Usernames.php does the same on the server. */
function suggestUsername(name, area, taken = []) {
  const words = (t) => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').split(/[^A-Za-z0-9]+/).filter(Boolean);
  const person = words(name).join('').toLowerCase();
  if (!person) return '';
  const place = words(area).map((w) => (/^[A-Z0-9]{2,}$/.test(w) ? w.toLowerCase() : w[0].toUpperCase() + w.slice(1))).join('');
  const used = new Set(taken.map((t) => String(t || '').toLowerCase()));
  const base = person + place;
  let out = base;
  for (let n = 2; used.has(out.toLowerCase()); n++) out = base + n;
  return out;
}

// Fund sources in the activity form (config/tracker.php). Staff can also type another one there, and it stays in the list.
const BUDGET_SOURCES = APP.config.budgetSources || [];

/* The types of expense a budget can be allocated to, each with its UACS object code: [{ uacs, name }].
   The code is searchable in the list. The list is in config/tracker.php. */
const EXPENSE_TYPES = APP.config.expenseTypes || [];

/* How each kind of indicator is totalled. The Excel file added percentages
   together; these rules total each type the right way. */
const INDICATOR_TYPES = {
  count:   { label: 'Count',          sums: true,  help: 'Monthly numbers are added up. Example: MSMEs assisted.' },
  amount:  { label: 'Amount (PhP M)', sums: true,  help: 'Monthly amounts in millions of pesos are added up.' },
  stock:   { label: 'Running total',  sums: false, help: 'Each month reports the current total and the latest month counts. Example: active LPCCs.' },
  percent: { label: 'Percentage',     sums: false, help: 'Monthly percentages are averaged, never added.' },
  level:   { label: 'Level',          sums: false, help: 'The latest level reported counts. Example: Level 3.' },
};

/* Recalculates every target that comes from other targets, the way the Excel's formulas did:
     targetFrom { of, factor }    target of `of` × factor                  (E4  = E5 × 0.75)
     targetFrom { of, factorOf }  target of `of` × target of `factorOf`    (E15 = E4 × E14)
     automatic total (sum)        the sub-indicators' targets added up     (E20 = SUM(E21:E23))
     automatic ratio              target of A ÷ target of B                (E18 = E19 / E20)
   Changes the list in place and returns what changed: [{ id, name, from, to }]. */
function resolveTargets(indicators) {
  const byId = Object.fromEntries(indicators.map((i) => [i.id, i]));
  const num = (v) => (v === null || v === undefined || v === '' ? null : Number(v));
  const round = (ind, v) => {
    if (v === null || !Number.isFinite(v)) return null;
    if (ind.type === 'percent') return Math.round(v * 10000) / 10000;
    if (ind.type === 'level') return Math.round(v * 10) / 10;
    if (ind.type === 'amount') return Math.round(v * 100) / 100;
    return Math.round(v); // counts and running totals are whole numbers
  };
  const before = Object.fromEntries(indicators.map((i) => [i.id, num(i.target)]));
  for (let pass = 0; pass < indicators.length + 1; pass++) {
    let moved = false;
    indicators.forEach((ind) => {
      let next;
      if (ind.computed && ind.computed.kind === 'sum') {
        const kids = indicators.filter((c) => c.parentId === ind.id);
        if (!kids.length) return;
        const vals = kids.map((c) => num(c.target));
        next = vals.every((v) => v !== null) ? vals.reduce((a, b) => a + b, 0) : null;
        next = next === null ? null : Math.round(next * 100) / 100;
      } else if (ind.computed && ind.computed.kind === 'ratio') {
        const a = byId[ind.computed.num]; const b = byId[ind.computed.den];
        if (!a || !b) return;
        next = num(a.target) !== null && num(b.target) ? round(ind, num(a.target) / num(b.target)) : null;
      } else if (ind.targetFrom && byId[ind.targetFrom.of]) {
        const src = num(byId[ind.targetFrom.of].target);
        const f = ind.targetFrom.factorOf ? num((byId[ind.targetFrom.factorOf] || {}).target) : num(ind.targetFrom.factor);
        next = src === null || f === null ? null : round(ind, src * f);
      } else return;
      if (next !== num(ind.target)) { ind.target = next; moved = true; }
    });
    if (!moved) break;
  }
  return indicators.filter((i) => num(i.target) !== before[i.id]).map((i) => ({ id: i.id, name: i.name, from: before[i.id], to: num(i.target) }));
}

/* Ids an indicator's target is worked out from (directly). */
function targetSources(ind, indicators) {
  if (ind.computed && ind.computed.kind === 'sum') return indicators.filter((c) => c.parentId === ind.id).map((c) => c.id);
  if (ind.computed && ind.computed.kind === 'ratio') return [ind.computed.num, ind.computed.den];
  if (ind.targetFrom) return [ind.targetFrom.of, ind.targetFrom.factorOf].filter(Boolean);
  return [];
}

/* Splits a total into equal parts that still add up exactly. */
function splitNumber(total, parts, decimals = 0) {
  const f = Math.pow(10, decimals);
  const t = Math.round(total * f);
  const base = Math.floor(t / parts);
  const rem = t - base * parts;
  return Array.from({ length: parts }, (_, i) => (base + (i < rem ? 1 : 0)) / f);
}

/* Default allocation of an indicator's annual target to a set of staff.
   Returns { userId: [12 monthly targets] }. */
function splitTarget(ind, userIds) {
  const out = {};
  if (!userIds.length) return out;
  const decimals = ind.type === 'amount' ? 2 : 0;
  const target = Number(ind.target) || 0;
  if (ind.type === 'count' || ind.type === 'amount') {
    const shares = splitNumber(target, userIds.length, decimals);
    userIds.forEach((uid, i) => { out[uid] = splitNumber(shares[i], 12, decimals); });
  } else if (ind.type === 'stock') {
    const shares = splitNumber(target, userIds.length, 0);
    userIds.forEach((uid, i) => { out[uid] = Array(12).fill(shares[i]); });
  } else {
    userIds.forEach((uid) => { out[uid] = Array(12).fill(target); });
  }
  return out;
}
