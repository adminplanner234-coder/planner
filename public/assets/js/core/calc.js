/* ==========================================================================
   calc.js: the computation rules
   --------------------------------------------------------------------------
   All targets, totals, pace and status are worked out here, never typed in.
   This is what fixes the Excel problems: percentages are averaged instead of
   added, parent indicators total their sub-indicators automatically, and
   only approved reports count toward accomplishments.

   "scope" picks whose numbers to use:
     {}                    the whole office
     { division: 'SDD' }   one division
     { userId: 'u1' }      one employee
   ========================================================================== */

const STATUS = {
  on:       { label: 'On track',        icon: 'check',     tone: 'good' },
  risk:     { label: 'At risk',         icon: 'clock',     tone: 'warn' },
  behind:   { label: 'Behind',          icon: 'trendDown', tone: 'bad' },
  nodata:   { label: 'No reports yet',  icon: 'dashed',    tone: 'none' },
  notarget: { label: 'No target set',   icon: 'minus',     tone: 'none' },
};

const SUB_STATUS = {
  draft:     { label: 'Draft',                icon: 'edit',  tone: 'none' },
  submitted: { label: 'Waiting for approval', icon: 'clock', tone: 'info' },
  returned:  { label: 'Returned',             icon: 'undo',  tone: 'bad' },
  approved:  { label: 'Approved',             icon: 'check', tone: 'good' },
  missing:   { label: 'Not reported',         icon: 'alert', tone: 'warn' },
  open:      { label: 'Not started',          icon: 'dashed', tone: 'none' },
};

const Calc = {
  isSum(ind) { return INDICATOR_TYPES[ind.type] && INDICATOR_TYPES[ind.type].sums; },

  byId(ctx, id) { return ctx.indicators.find((i) => i.id === id); },

  user(ctx, id) { return ctx.users.find((u) => u.id === id); },

  /* How many people a list of account ids covers. Someone with several assigned areas counts once. */
  people(ctx, ids) { return new Set(ids.map((id) => { const u = this.user(ctx, id); return u ? personKey(u) : id; })).size; },

  children(ctx, ind) { return ctx.indicators.filter((i) => i.parentId === ind.id); },

  /* Indicators in display order: each parent followed by its sub-indicators. */
  ordered(ctx, list) {
    const ids = new Set(list.map((i) => i.id));
    const out = [];
    const visit = (ind, depth) => {
      out.push({ ind, depth });
      ctx.indicators.filter((c) => c.parentId === ind.id && ids.has(c.id)).sort((a, b) => a.no - b.no).forEach((c) => visit(c, depth + 1));
    };
    list.filter((i) => !i.parentId || !ids.has(i.parentId)).sort((a, b) => a.no - b.no).forEach((i) => visit(i, 0));
    return out;
  },

  /* Indicators that need a report from people (not totalled automatically). */
  reportable(ctx) { return ctx.indicators.filter((i) => !i.computed); },

  assignees(ctx, ind) { return Object.keys(ctx.allocations[ind.id] || {}); },

  /* A scope is one account { userId }, several accounts { userIds } (one person's assigned areas),
     a division { division } or the whole office {}. */
  scopeUsers(ctx, ind, scope) {
    const ids = this.assignees(ctx, ind);
    if (scope.userId) return ids.filter((id) => id === scope.userId);
    if (scope.userIds) return ids.filter((id) => scope.userIds.includes(id));
    if (scope.division) return ids.filter((id) => (this.user(ctx, id) || {}).division === scope.division);
    return ids;
  },

  indicatorsForUser(ctx, userId) {
    return this.reportable(ctx).filter((ind) => this.assignees(ctx, ind).includes(userId));
  },

  /* Indicators that belong to a scope: an employee's assigned ones, a division's own, or all. */
  indicatorsInScope(ctx, scope) {
    if (scope.userId) return this.indicatorsForUser(ctx, scope.userId);
    if (scope.userIds) return this.reportable(ctx).filter((ind) => this.assignees(ctx, ind).some((id) => scope.userIds.includes(id)));
    if (scope.division) return ctx.indicators.filter((i) => i.division === scope.division);
    return ctx.indicators.slice();
  },

  /* ---------------- Targets ---------------- */

  /* Target for months m0..m1 (inclusive). null when the scope has no one assigned. */
  targetRange(ctx, ind, scope, m0, m1) {
    if (m1 < m0 || m1 < 0) return this.isSum(ind) ? 0 : null;
    if (ind.computed) {
      if (ind.computed.kind === 'sum') {
        const parts = this.children(ctx, ind).map((c) => this.targetRange(ctx, c, scope, m0, m1)).filter((v) => v !== null);
        return parts.length ? parts.reduce((a, b) => a + b, 0) : null;
      }
      const num = this.byId(ctx, ind.computed.num); const den = this.byId(ctx, ind.computed.den);
      if (!num || !den) return ind.target;
      const a = this.annualTarget(ctx, num, scope); const b = this.annualTarget(ctx, den, scope);
      return a !== null && b ? a / b : ind.target;
    }
    const alloc = ctx.allocations[ind.id] || {};
    const users = this.scopeUsers(ctx, ind, scope);
    const whole = !scope.userId && !scope.userIds && !scope.division;
    if (!users.length) {
      if (!whole) return null;
      // Not allocated yet: pace the office target evenly through the year.
      return this.isSum(ind) ? (Number(ind.target) || 0) * (m1 - m0 + 1) / 12 : ind.target;
    }
    if (this.isSum(ind)) {
      return users.reduce((sum, u) => sum + alloc[u].slice(m0, m1 + 1).reduce((a, b) => a + (Number(b) || 0), 0), 0);
    }
    if (ind.type === 'stock') return users.reduce((sum, u) => sum + (Number(alloc[u][m1]) || 0), 0);
    return ind.target; // percentages and levels: everyone is measured against the same target
  },

  targetUpTo(ctx, ind, scope, m) { return this.targetRange(ctx, ind, scope, 0, m); },

  monthTarget(ctx, ind, scope, m) { return this.targetRange(ctx, ind, scope, m, m); },

  annualTarget(ctx, ind, scope) {
    // The office's annual target is the indicator's own (automatic totals and linked targets are kept up to date).
    if (!scope.userId && !scope.userIds && !scope.division && (!ind.computed || (ind.target !== null && ind.target !== undefined))) return ind.target;
    return this.targetRange(ctx, ind, scope, 0, 11);
  },

  /* ---------------- Accomplishments ---------------- */

  /* Reports that count: approved ones, plus waiting ones when opts.pending is true. */
  countedReports(ctx, ind, scope, m0, m1, opts = {}) {
    const users = new Set(this.scopeUsers(ctx, ind, scope));
    return ctx.submissions.filter((s) => s.indicatorId === ind.id && s.month >= m0 && s.month <= m1 &&
      users.has(s.userId) && (s.status === 'approved' || (opts.pending && s.status === 'submitted')));
  },

  aggregate(ind, reports) {
    if (!reports.length) return null;
    if (this.isSum(ind)) return reports.reduce((a, s) => a + Number(s.value), 0);
    if (ind.type === 'percent') return reports.reduce((a, s) => a + Number(s.value), 0) / reports.length;
    // stock and level: each person's latest month counts
    const latest = {};
    reports.forEach((s) => { if (!latest[s.userId] || s.month > latest[s.userId].month) latest[s.userId] = s; });
    const vals = Object.values(latest).map((s) => Number(s.value));
    return ind.type === 'stock' ? vals.reduce((a, b) => a + b, 0) : Math.max(...vals);
  },

  actualRange(ctx, ind, scope, m0, m1, opts = {}) {
    if (m1 < m0 || m1 < 0) return null;
    if (ind.computed) {
      if (ind.computed.kind === 'sum') {
        const parts = this.children(ctx, ind).map((c) => this.actualRange(ctx, c, scope, m0, m1, opts)).filter((v) => v !== null);
        return parts.length ? parts.reduce((a, b) => a + b, 0) : null;
      }
      const num = this.byId(ctx, ind.computed.num); const den = this.byId(ctx, ind.computed.den);
      if (!num || !den) return null;
      const a = this.actualRange(ctx, num, scope, m0, m1, opts); const b = this.actualRange(ctx, den, scope, m0, m1, opts);
      return a !== null && b ? a / b : null;
    }
    return this.aggregate(ind, this.countedReports(ctx, ind, scope, m0, m1, opts));
  },

  actualUpTo(ctx, ind, scope, m, opts) { return this.actualRange(ctx, ind, scope, 0, m, opts); },

  /* Reports for month m that are waiting for approval (they don't count yet). */
  waitingIn(ctx, ind, scope, m) {
    if (ind.computed) {
      const parts = ind.computed.kind === 'sum' ? this.children(ctx, ind) : [this.byId(ctx, ind.computed.num), this.byId(ctx, ind.computed.den)].filter(Boolean);
      return parts.reduce((a, c) => a + this.waitingIn(ctx, c, scope, m), 0);
    }
    return this.countedReports(ctx, ind, scope, m, m, { pending: true }).filter((s) => s.status === 'submitted').length;
  },

  /* The year so far: everything approved, against the target for the same months. The months run up to the
     last month that has ended, or further if a later month already has an approved report. */
  toDate(ctx, ind, scope) {
    let through = lastClosedMonth();
    for (let m = 11; m > through; m--) { if (this.actualRange(ctx, ind, scope, m, m) !== null) { through = m; break; } }
    if (through < 0) return { through, target: null, actual: null, variance: null };
    const ev = this.evaluate(ctx, ind, scope, 0, through);
    return { through, target: ev.target, actual: ev.actual, variance: ev.variance };
  },

  /* ---------------- Pace & status ---------------- */

  /* Pace = accomplishment ÷ target for the same months. 1 means exactly on plan. */
  evaluate(ctx, ind, scope, m0, m1) {
    if (m1 === undefined) { m1 = m0; m0 = 0; }
    const target = this.targetRange(ctx, ind, scope, m0, m1);
    const actual = this.actualRange(ctx, ind, scope, m0, m1);
    const annual = this.annualTarget(ctx, ind, scope);
    let pace = null;
    let status = 'nodata';
    if (m1 < 0) status = 'nodata';
    else if (!annual) status = 'notarget';
    else if (actual !== null && target) { pace = actual / target; status = this.statusOf(pace); }
    else if (actual !== null && !target) status = 'on'; // nothing was planned yet for these months
    const completion = actual !== null && annual ? actual / annual : null;
    // Variance = accomplished − target for the same months (negative = short of target).
    const variance = actual !== null && target !== null ? actual - target : null;
    return { target, actual, annual, pace, completion, variance, status };
  },

  statusOf(pace) {
    if (pace === null) return 'nodata';
    if (pace >= 0.95) return 'on';
    if (pace >= 0.75) return 'risk';
    return 'behind';
  },

  /* Average pace across indicators, each capped at 100% so one big overshoot can't hide the rest. */
  averagePace(evals) {
    const p = evals.map((e) => e.pace).filter((x) => x !== null && Number.isFinite(x));
    return p.length ? p.reduce((a, b) => a + Math.min(b, 1), 0) / p.length : null;
  },

  /* ---------------- Report compliance ---------------- */

  reportFor(ctx, userId, indId, m) {
    return ctx.submissions.find((s) => s.userId === userId && s.indicatorId === indId && s.month === m) || null;
  },

  /* Status of one expected report: approved, submitted, returned, draft, or missing. */
  reportStatus(ctx, userId, indId, m) {
    const s = this.reportFor(ctx, userId, indId, m);
    return s ? s.status : 'missing';
  },

  /* Reports an employee still owes for closed months (missing or still a draft). */
  overdueFor(ctx, userId) {
    const out = [];
    const last = lastClosedMonth();
    this.indicatorsForUser(ctx, userId).forEach((ind) => {
      for (let m = 0; m <= last; m++) {
        const st = this.reportStatus(ctx, userId, ind.id, m);
        if ((st === 'missing' || st === 'draft') && isOverdue(m)) out.push({ ind, month: m, status: st });
      }
    });
    return out;
  },

  /* For one month: how many reports were expected and how many arrived (waiting or approved). */
  compliance(ctx, m, scope = {}) {
    let expected = 0; let received = 0;
    this.reportable(ctx).forEach((ind) => {
      this.scopeUsers(ctx, ind, scope).forEach((uid) => {
        const u = this.user(ctx, uid);
        if (!u || !u.active) return;
        expected++;
        const st = this.reportStatus(ctx, uid, ind.id, m);
        if (st === 'submitted' || st === 'approved') received++;
      });
    });
    return { expected, received, rate: expected ? received / expected : null };
  },

  /* Staff with missing or draft reports for month m: [{ user, missing }] */
  missingByUser(ctx, m, scope = {}) {
    const map = {};
    this.reportable(ctx).forEach((ind) => {
      this.scopeUsers(ctx, ind, scope).forEach((uid) => {
        const st = this.reportStatus(ctx, uid, ind.id, m);
        if (st === 'missing' || st === 'draft') map[uid] = (map[uid] || 0) + 1;
      });
    });
    return Object.entries(map)
      .map(([uid, missing]) => ({ user: this.user(ctx, uid), missing }))
      .filter((x) => x.user && x.user.active)
      .sort((a, b) => b.missing - a.missing);
  },

  /* Allocation check for the Target Allocation screen. */
  allocationBalance(ind, alloc) {
    const users = Object.keys(alloc || {});
    if (!users.length) return { state: 'none', allocated: 0, target: Number(ind.target) || 0 };
    if (!this.isSum(ind) && ind.type !== 'stock') return { state: 'ok', allocated: ind.target, target: ind.target };
    const allocated = ind.type === 'stock'
      ? users.reduce((s, u) => s + (Number(alloc[u][11]) || 0), 0)
      : users.reduce((s, u) => s + alloc[u].reduce((a, b) => a + (Number(b) || 0), 0), 0);
    const target = Number(ind.target) || 0;
    const diff = Math.round((target - allocated) * 100) / 100;
    return { state: diff === 0 ? 'ok' : diff > 0 ? 'under' : 'over', allocated, target, diff };
  },

  /* The target breakdown behind the Excel's "Monthly Sum Variance" column.
     Monthly sum variance = the monthly (or per-person) targets added up − the annual target.
       0         the breakdown matches the annual target
       negative  part of the target isn't assigned to anyone yet (−27 = 27 still to assign)
       positive  more than the target is assigned
     The Excel added every row up. Here each type is totalled its own way:
       counts and amounts  months are added up
       running totals      the year-end (December) level counts; a quarter shows its closing level
       percentages, levels not split between people or months, so there's nothing to add up
       automatic totals    the breakdowns of the sub-indicators added together
     Pass `alloc` to check an allocation that isn't saved yet. */
  breakdown(ctx, ind, alloc) {
    const r2 = (x) => Math.round(x * 100) / 100;
    const target = ind.target === null || ind.target === undefined || ind.target === '' ? null : Number(ind.target);
    const result = (kind, months, quarters, total, tgt, perUser, assigned) => {
      const variance = total === null || tgt === null ? null : r2(total - tgt);
      const state = !assigned ? 'none' : variance === null ? 'ok' : variance === 0 ? 'ok' : variance < 0 ? 'under' : 'over';
      return { kind, months, quarters, total, target: tgt, variance, state, perUser, assigned };
    };
    const blank = () => Array(12).fill(null);
    if (ind.computed) {
      if (ind.computed.kind !== 'sum') return result('ratio', blank(), Array(4).fill(null), null, target, {}, true);
      const parts = this.children(ctx, ind).map((c) => this.breakdown(ctx, c));
      const sums = parts.filter((p) => p.total !== null);
      if (!sums.length) return result('sum', blank(), Array(4).fill(null), null, target, {}, true);
      const months = MONTHS.map((_, m) => r2(sums.reduce((a, p) => a + (p.months[m] || 0), 0)));
      const quarters = QUARTERS.map((_, q) => r2(sums.reduce((a, p) => a + (p.quarters[q] || 0), 0)));
      const perUser = {};
      sums.forEach((p) => Object.entries(p.perUser).forEach(([u, v]) => { perUser[u] = r2((perUser[u] || 0) + v); }));
      const tgt = r2(sums.reduce((a, p) => a + (p.target || 0), 0));
      return result('sum', months, quarters, r2(sums.reduce((a, p) => a + p.total, 0)), tgt, perUser, sums.every((p) => p.assigned));
    }
    const a = alloc || ctx.allocations[ind.id] || {};
    const users = Object.keys(a);
    const val = (u, m) => Number(a[u][m]) || 0;
    if (this.isSum(ind)) {
      if (!users.length) return result('sum', blank(), Array(4).fill(null), 0, target, {}, false);
      const months = MONTHS.map((_, m) => r2(users.reduce((s, u) => s + val(u, m), 0)));
      const quarters = QUARTERS.map((q) => r2(months.slice(q.from, q.to + 1).reduce((s, v) => s + v, 0)));
      const perUser = Object.fromEntries(users.map((u) => [u, r2(a[u].reduce((s, v) => s + (Number(v) || 0), 0))]));
      return result('sum', months, quarters, r2(months.reduce((s, v) => s + v, 0)), target, perUser, true);
    }
    if (ind.type === 'stock') {
      if (!users.length) return result('stock', blank(), Array(4).fill(null), 0, target, {}, false);
      const months = MONTHS.map((_, m) => r2(users.reduce((s, u) => s + val(u, m), 0)));
      const quarters = QUARTERS.map((q) => months[q.to]);
      const perUser = Object.fromEntries(users.map((u) => [u, val(u, 11)]));
      return result('stock', months, quarters, months[11], target, perUser, true);
    }
    // Percentages and levels: everyone assigned works toward the same target every month.
    const flat = users.length ? Array(12).fill(target) : blank();
    return result('flat', flat, users.length ? Array(4).fill(target) : Array(4).fill(null), null, target,
      Object.fromEntries(users.map((u) => [u, target])), users.length > 0);
  },

  /* Named periods used by reports. */
  periods() {
    const last = lastClosedMonth();
    const list = [];
    if (last >= 0) list.push({ id: 'ytd', label: `Year to date (Jan to ${MONTHS[last]})`, from: 0, to: last });
    QUARTERS.forEach((q) => list.push({ id: q.id, label: q.label, from: q.from, to: q.to }));
    list.push({ id: 'year', label: `Full year ${CONFIG.planYear}`, from: 0, to: 11 });
    MONTHS_LONG.forEach((name, i) => list.push({ id: 'm' + i, label: name, from: i, to: i }));
    return list;
  },
};
