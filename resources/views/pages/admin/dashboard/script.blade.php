{{-- Dashboard: the screen's code. It adds VIEWS['dashboard'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
VIEWS['dashboard'] = {
  title: 'Dashboard',

  // What the Accomplishments panel shows: 'now' (to date), 'month' or 'year'. Kept while the tracker is open.
  show: { mode: 'now', month: null },

  /* The month shown in Month: the one picked, else the last one that has ended. */
  monthShown() {
    const max = currentMonthIndex() < 0 ? 11 : Math.min(currentMonthIndex(), 11);
    const m = this.show.month === null ? Math.max(0, lastClosedMonth()) : this.show.month;
    return Math.min(m, max);
  },

  /* How many reports are waiting for approval behind one number. */
  waitingFor(ctx, ind, scope, m) {
    if (ind.computed) {
      const parts = ind.computed.kind === 'sum' ? Calc.children(ctx, ind) : [Calc.byId(ctx, ind.computed.num), Calc.byId(ctx, ind.computed.den)].filter(Boolean);
      return parts.reduce((a, c) => a + this.waitingFor(ctx, c, scope, m), 0);
    }
    return Calc.scopeUsers(ctx, ind, scope).filter((u) => Calc.reportStatus(ctx, u, ind.id, m) === 'submitted').length;
  },

  /* The table in the Accomplishments panel, for the filter picked. */
  accomplishments(ctx, scope) {
    const list = Calc.ordered(ctx, Calc.indicatorsInScope(ctx, scope));
    const last = lastClosedMonth();
    const attrs = (ind, status = '') => `data-status="${status}" data-name="${esc(ind.name.toLowerCase())}"`;
    const name = (ind, depth) => `<button type="button" class="link-btn" data-detail="${ind.id}">${UI.indName(ind, depth)}</button>`;

    if (this.show.mode === 'year') {
      const cur = Math.min(currentMonthIndex(), 11);
      let anyWaiting = false;
      const rows = list.map(({ ind, depth }) => ({
        depth, attrs: attrs(ind), name: name(ind, 0),
        total: `<span data-tip="${esc(`Annual target: ${fmtValue(ind, Calc.annualTarget(ctx, ind, scope))}`)}">${fmtValue(ind, Calc.actualRange(ctx, ind, scope, 0, 11))}</span>`,
        months: MONTHS.map((_, m) => {
          if (m > cur) return '';
          const v = Calc.actualRange(ctx, ind, scope, m, m); const w = this.waitingFor(ctx, ind, scope, m);
          if (w) anyWaiting = true;
          const tip = `${MONTHS_LONG[m]}\nTarget: ${fmtValue(ind, Calc.monthTarget(ctx, ind, scope, m))}\nApproved: ${fmtValue(ind, v)}${w ? `\n${plural(w, 'report')} waiting for your review` : ''}`;
          return `<span class="yc ${w ? 'yc-submitted' : v === null ? 'yc-open' : ''}" data-tip="${esc(tip)}">${w ? icon('clock', 13) : ''}${v === null ? '—' : esc(fmtValue(ind, v))}</span>`;
        }),
      }));
      return `${anyWaiting ? `<p class="year-legend"><span class="yc yc-submitted">${icon('clock', 13)}Has reports waiting for your review</span></p>` : ''}
        ${UI.yearTable(rows)}
        <p class="report-note">Only approved reports are counted. ${UI.yearNote}</p>`;
    }

    if (this.show.mode === 'month') {
      const m = this.monthShown();
      return `<div class="table-wrap table-tall"><table class="table table-hover table-fit">
        <thead><tr><th>Indicator</th><th>Division</th><th class="num">${MONTHS[m]} target</th><th class="num">Accomplished</th><th class="num" title="Accomplished minus target">Variance</th><th class="num">% of target</th><th>Reports</th></tr></thead>
        <tbody>${list.map(({ ind, depth }) => {
          const target = Calc.monthTarget(ctx, ind, scope, m);
          const actual = Calc.actualRange(ctx, ind, scope, m, m);
          const users = Calc.scopeUsers(ctx, ind, scope);
          const count = (st) => users.filter((u) => Calc.reportStatus(ctx, u, ind.id, m) === st).length;
          const waiting = ind.computed ? 0 : count('submitted');
          const reports = ind.computed ? '<span class="muted">Automatic</span>' : !users.length ? '<span class="muted">No one assigned</span>'
            : `${count('approved')} of ${users.length} approved${waiting ? `<span class="sub-num">${waiting} waiting</span>` : ''}`;
          return `<tr ${attrs(ind)}><td>${name(ind, depth)}</td><td>${esc(ind.division)}</td>
            <td class="num">${fmtValue(ind, target)}</td><td class="num strong">${fmtValue(ind, actual)}</td>
            <td class="num">${actual !== null && target !== null ? UI.variance(ind, actual - target) : '<span class="muted">—</span>'}</td>
            <td class="num">${actual !== null && target ? fmtPct(actual / target) : '<span class="muted">—</span>'}</td>
            <td class="nowrap">${reports}</td></tr>`;
        }).join('')}</tbody></table></div>
        <p class="report-note">${MONTHS_LONG[m]} ${CONFIG.planYear} only. Only approved reports are counted.</p>`;
    }

    const through = last >= 0 ? MONTHS[last] : '';
    return `${UI.paceLegend(through)}
      <div class="table-wrap table-tall"><table class="table table-hover table-fit">
        <thead><tr><th class="num">No.</th><th>Indicator</th><th class="num">Annual target</th><th>Division</th><th class="num">Target through ${through}</th><th class="num">Accomplished</th><th class="num" title="Accomplished minus target">Variance</th><th class="col-pace">Pace</th><th>Status</th></tr></thead>
        <tbody>${list.map(({ ind, depth }) => { const ev = Calc.evaluate(ctx, ind, scope, last); return `
          <tr ${attrs(ind, ev.status)}>
            <td class="num muted">${ind.no}</td>
            <td>${name(ind, depth)}</td>
            <td class="num strong">${fmtValue(ind, ev.annual)}</td>
            <td>${esc(ind.division)}</td>
            <td class="num">${fmtValue(ind, ev.target)}</td>
            <td class="num">${fmtValue(ind, ev.actual)}</td>
            <td class="num">${UI.variance(ind, ev.variance)}</td>
            <td class="col-pace">${UI.paceBar(ind, ev, through)}</td>
            <td>${UI.statusChip(ev.status)}</td>
          </tr>`; }).join('')}
        </tbody></table></div>`;
  },

  /* The activities of the division picked, in calendar order like the employees' own list. */
  actsIn(ctx, div) {
    return ctx.activities.filter((a) => div === 'all' || (Calc.user(ctx, a.userId) || {}).division === div).sort((a, b) => a.from - b.from || a.to - b.to);
  },

  /* The rows of the Activities and budget table. source: null for everything; else only the amounts from that
     fund source ('' = the ones with none), so the total at the bottom is what that source pays for. */
  actRows(ctx, acts, source) {
    return acts.map((a) => {
      const lines = source === null ? a.allocations : a.allocations.filter((b) => (b.source || '') === source);
      if (source !== null && !lines.length && !(!a.allocations.length && (a.source || '') === source)) return '';
      const u = Calc.user(ctx, a.userId) || { name: 'Unknown', division: '' };
      return `<tr data-budget="${ActivityBudget.total(lines)}" data-name="${esc([a.activity, u.name, u.area, u.division, ...ActivityBudget.sources(a)].join(' ').toLowerCase())}">
        <td class="wrap">${esc(a.activity)}</td>
        <td><span class="person">${UI.avatar(u, 26)}<span>${esc(u.name)}<span class="muted block">${esc(areaAndDivision(u))}</span></span></span></td>
        <td class="nowrap">${ActivityBudget.schedule(a)}</td>
        <td class="bud-cell">${UI.budgetDrop(lines)}</td>
        <td>${UI.sourceList(a)}</td></tr>`;
    }).join('');
  },

  /* What staff planned on their Activities & budget screen. acts: the ones in the division picked. */
  activitiesPanel(ctx, acts, div) {
    const cur = currentMonthIndex();
    const total = acts.reduce((t, a) => t + ActivityBudget.total(a.allocations), 0);
    const now = acts.filter((a) => cur >= a.from && cur <= a.to).length;
    const none = acts.filter((a) => !a.allocations.length).length;
    const sources = [...new Set(acts.flatMap((a) => ActivityBudget.sources(a)))].sort();
    const unset = acts.some((a) => (a.allocations.length ? a.allocations.some((b) => !b.source) : !a.source));
    return `<section class="panel" id="act-panel">
      <div class="panel-head">
        <h2>Activities and budget</h2>
        ${acts.length ? `<div class="toolbar">
          <label class="field-inline">Fund source ${UI.select('act-src', [{ value: 'all', label: 'All' }, ...sources.map((x) => ({ value: `=${x}`, label: x })), ...(unset ? [{ value: '=', label: 'None' }] : [])], 'all')}</label>
          <label class="search">${icon('search', 16)}<input id="act-q" type="search" placeholder="Search activity, name or area" aria-label="Search activities"></label>
        </div>` : ''}
      </div>
      ${acts.length ? `
        ${UI.statStrip([
          { label: 'Activities planned', value: fmtNum(acts.length), note: `by ${plural(Calc.people(ctx, acts.map((a) => a.userId)), 'person', 'people')}` },
          { label: 'Total budget', value: fmtPeso(total), note: none ? `${plural(none, 'activity', 'activities')} without a budget` : '' },
          ...(cur >= 0 && cur <= 11 ? [{ label: `Running in ${MONTHS_LONG[cur]}`, value: fmtNum(now) }] : []),
        ])}
        <div class="table-wrap table-tall act-table"><table class="table table-hover table-fit">
          <thead><tr><th>Activity</th><th>Employee</th><th>Schedule</th><th class="bud-cell">Budget</th><th>Fund source</th></tr></thead>
          <tbody>${this.actRows(ctx, acts, null)}</tbody>
          <tfoot><tr><th scope="row" colspan="3" id="act-label">Total budget</th><td class="strong" id="act-total">${fmtPeso(total)}</td><td></td></tr></tfoot>
        </table></div>
        <p class="filter-empty" id="act-none" hidden>No activities match. Clear the search or pick another fund source.</p>`
      : UI.empty('wallet', 'No activities yet', `${div === 'all' ? 'Activities' : `Activities of ${esc(div)} staff`} show up here once staff add them on their Activities and budget screen.`)}
    </section>`;
  },

  render(params) {
    const ctx = App.ctx;
    const last = lastClosedMonth();
    const through = last >= 0 ? MONTHS[last] : '';
    const div = params.div || 'all';
    const scope = div === 'all' ? {} : { division: div };
    const inds = Calc.indicatorsInScope(ctx, scope);
    const evals = inds.map((ind) => ({ ind, ev: Calc.evaluate(ctx, ind, scope, last) }));
    const leaves = evals.filter((x) => !x.ind.computed);
    const avg = Calc.averagePace(leaves.map((x) => x.ev));
    const counts = { on: 0, risk: 0, behind: 0, nodata: 0 };
    leaves.forEach((x) => { if (counts[x.ev.status] !== undefined) counts[x.ev.status]++; });
    const inDiv = (uid) => div === 'all' || (Calc.user(ctx, uid) || {}).division === div;
    const pending = ctx.submissions.filter((s) => s.status === 'submitted' && inDiv(s.userId));
    const missing = last >= 0 ? Calc.missingByUser(ctx, last, scope) : [];
    const missingPeople = Calc.people(ctx, missing.map((x) => x.user.id));
    const comp = last >= 0 ? Calc.compliance(ctx, last, scope) : { expected: 0, received: 0, rate: null };
    const lastName = last >= 0 ? MONTHS_LONG[last] : 'last month\'s';

    const divRows = DIVISIONS.map((d) => {
      const e = Calc.indicatorsInScope(ctx, { division: d.id }).filter((i) => !i.computed).map((i) => Calc.evaluate(ctx, i, { division: d.id }, last));
      const v = Calc.averagePace(e);
      const behind = e.filter((x) => x.status === 'behind').length;
      return { key: d.id, label: d.name, value: v, tip: `${d.name}: ${v !== null ? fmtPct(v) + ' of target pace' : 'no approved reports yet'}\n${e.length} indicators, ${behind} behind` };
    });

    const monthly = MONTHS.map((label, m) => {
      if (m > last) return { label, value: null, tip: `${MONTHS_LONG[m]}: not due yet` };
      const c = Calc.compliance(ctx, m, scope);
      return { label, value: c.rate, tip: `${MONTHS_LONG[m]}: ${c.received} of ${c.expected} reports received (${fmtPct(c.rate)})` };
    });

    const scopeName = div === 'all' ? 'The office' : div;
    const headline = avg === null ? `${scopeName} has no approved reports yet.` : `${scopeName} is at ${fmtPct(avg)} of target pace through ${lastName}.`;
    const acts = this.actsIn(ctx, div);
    const maxM = currentMonthIndex() < 0 ? 11 : Math.min(currentMonthIndex(), 11);
    // The six indicators furthest behind their target so far (lowest pace first).
    const behindList = leaves.filter((x) => x.ev.pace !== null && (x.ev.status === 'behind' || x.ev.status === 'risk'))
      .sort((a, b) => a.ev.pace - b.ev.pace).slice(0, 6);

    return `
      <div class="page-tools">
        <label class="field-inline">Division ${UI.select('div', divisionOptions(), div)}</label>
      </div>
      <section class="hero">
        <p class="hero-date">${esc(CONFIG.office)}, ${CONFIG.planYear} Action Plan. Today is ${fmtDate(today())}.</p>
        <h1 class="hero-title">${esc(headline)}</h1>
        <p class="lede">Average pace across ${plural(leaves.length, 'indicator')}, counting approved reports only. Each indicator counts up to 100%, so one big overshoot can't hide the ones that are behind.</p>
      </section>
      ${UI.statStrip([
        { label: 'Indicators tracked', value: fmtNum(inds.length), note: `${inds.filter((i) => i.computed).length} are totalled automatically` },
        { label: 'Waiting for your review', value: fmtNum(pending.length), href: pageUrl('review'), tone: pending.length ? 'info' : '' },
        { label: last >= 0 ? `${lastName} reports received` : 'Reports received', value: fmtPct(comp.rate), note: last >= 0 ? `${comp.received} of ${comp.expected}` : 'No month has ended yet' },
        { label: last >= 0 ? `Staff with missing ${lastName} reports` : 'Staff with missing reports', value: fmtNum(missingPeople), tone: missing.length ? 'warn' : '', note: missing.length > missingPeople ? `across ${missing.length} assigned areas` : '' },
        { label: 'Budget planned', value: fmtPeso(acts.reduce((t, a) => t + ActivityBudget.total(a.allocations), 0)), note: `<a href="#act-panel" id="to-acts">${plural(acts.length, 'activity', 'activities')}</a>` },
      ])}
      <section class="panel">
        <div class="panel-head">
          <h2>Furthest behind target</h2>
          <span class="muted">Through ${esc(lastName)}. Variance = accomplished − target. <a href="#all-indicators" id="to-all">See all ${inds.length} indicators</a></span>
        </div>
        ${behindList.length ? `<div class="table-wrap"><table class="table table-hover table-fit">
          <thead><tr><th>Indicator</th><th>Division</th><th class="num">Target through ${through}</th><th class="num">Accomplished</th><th class="num">Variance</th><th class="col-pace">Pace</th><th>Status</th></tr></thead>
          <tbody>${behindList.map(({ ind, ev }) => `<tr>
            <td><button type="button" class="link-btn" data-detail="${ind.id}">${UI.indName(ind, 0)}</button></td>
            <td>${esc(ind.division)}</td>
            <td class="num">${fmtValue(ind, ev.target)}</td>
            <td class="num">${fmtValue(ind, ev.actual)}</td>
            <td class="num">${UI.variance(ind, ev.variance)}</td>
            <td class="col-pace">${UI.paceBar(ind, ev, through)}</td>
            <td>${UI.statusChip(ev.status)}</td></tr>`).join('')}
          </tbody></table></div>`
        : UI.empty('check', 'Nothing is behind', 'Every indicator with approved reports is on track.')}
      </section>
      <section class="panel" id="all-indicators">
        <div class="panel-head">
          <h2>Accomplishments</h2>
          <label class="search">${icon('search', 16)}<input id="q" type="search" placeholder="Search indicators" aria-label="Search indicators"></label>
        </div>
        <div class="acc-tools">
          ${UI.periodFilter(ctx, {
            modes: [{ value: 'now', label: 'To date' }, { value: 'month', label: 'Month' }, { value: 'year', label: 'Year' }],
            mode: this.show.mode, month: this.monthShown(), months: MONTHS_LONG.slice(0, maxM + 1).map((label, value) => ({ value, label })),
          })}
          <div id="flt" ${this.show.mode === 'now' ? '' : 'hidden'}>${UI.segmented('Filter by status', [
            { value: 'all', label: 'All' }, { value: 'behind', label: 'Behind', count: counts.behind },
            { value: 'risk', label: 'At risk', count: counts.risk }, { value: 'on', label: 'On track', count: counts.on },
          ], 'all')}</div>
        </div>
        <div id="acc-body"></div>
        <p class="filter-empty" id="acc-none" hidden>No indicators match. Clear the search or pick another filter.</p>
      </section>
      <div class="grid-2">
        <section class="panel">
          <div class="panel-head"><h2>Pace by division</h2><span class="muted">Select a division to focus on it</span></div>
          ${UI.paceRows(divRows)}
        </section>
        <section class="panel">
          <div class="panel-head"><h2>Indicator status</h2><span class="muted">Through ${esc(lastName)}</span></div>
          ${UI.statusStack(counts)}
          <p class="muted small">On track means at least 95% of the planned amount so far. At risk is 75% to 94%. Behind is below 75%.</p>
        </section>
      </div>
      <div class="grid-2">
        <section class="panel">
          <div class="panel-head"><h2>Reports received by month</h2><span class="muted">Waiting or approved, out of all expected</span></div>
          ${UI.rateColumns(monthly, { highlight: last })}
        </section>
        <section class="panel">
          <div class="panel-head"><h2>Missing ${esc(lastName)} reports</h2>${last >= 0 ? `<span class="muted">Were due ${fmtDate(dueDate(last))}</span>` : ''}</div>
          ${missing.length ? `<ul class="checklist" id="missing">${missing.map((x) => `
            <li><label><input type="checkbox" value="${x.user.id}" checked>${UI.avatar(x.user, 28)}
              <span class="cl-name">${esc(x.user.name)}<span class="muted">${esc(areaAndDivision(x.user))}</span></span>
              <span class="cl-count">${plural(x.missing, 'report')}</span></label></li>`).join('')}
            </ul>
            <div class="panel-foot"><button type="button" class="btn btn-secondary" id="remind">${icon('send', 16)}Send reminder</button></div>`
          : UI.empty('check', 'Everyone has reported', `All ${esc(lastName)} reports are in.`)}
        </section>
      </div>
      ${this.activitiesPanel(ctx, acts, div)}
      ${History.recentPanel(ctx)}`;
  },
  mount(root, params) {
    const div = params.div || 'all';
    const scope = div === 'all' ? {} : { division: div };
    $('#div', root).addEventListener('change', (e) => { App.go(hashWith('dashboard', { div: e.target.value === 'all' ? '' : e.target.value })); });
    $$('.hbar', root).forEach((b) => b.addEventListener('click', () => { App.go(hashWith('dashboard', { div: b.dataset.key === div ? '' : b.dataset.key })); }));
    const ctx = App.ctx;

    // Accomplishments: the filter redraws only this table, so the page stays where it is.
    const body = $('#acc-body', root);
    let filter = 'all'; let q = '';
    const apply = () => {
      let shown = 0;
      $$('tbody tr', body).forEach((tr) => {
        const ok = (this.show.mode !== 'now' || filter === 'all' || tr.dataset.status === filter) && (!q || tr.dataset.name.includes(q));
        tr.hidden = !ok; if (ok) shown++;
      });
      $('#acc-none', root).hidden = shown > 0;
    };
    const draw = () => { body.innerHTML = this.accomplishments(ctx, scope); $('#flt', root).hidden = this.show.mode !== 'now'; apply(); UI.fitTables(body); };
    UI.bindPeriodFilter(root, { onMode: (mode) => { this.show.mode = mode; draw(); }, onMonth: (m) => { this.show.month = m; draw(); } });
    UI.bindSegmented($('#flt', root), (v) => { filter = v; apply(); });
    $('#q', root).addEventListener('input', (e) => { q = e.target.value.trim().toLowerCase(); apply(); });
    UI.fitTables(root);
    draw();
    root.firstElementChild.addEventListener('click', (e) => {
      const b = e.target.closest('[data-detail]');
      if (b) UI.indicatorDetail(ctx, Calc.byId(ctx, b.dataset.detail), scope, div === 'all' ? 'the whole office' : `${div} only`);
    });

    // Activities and budget: the amounts and their total follow the fund source and the search.
    const src = $('#act-src', root); const aq = $('#act-q', root);
    if (src) {
      const acts = this.actsIn(ctx, div); const tbody = $('#act-panel tbody', root);
      const applyActs = () => {
        const words = aq.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const trs = $$('tr', tbody);
        trs.forEach((tr) => { tr.hidden = !words.every((w) => tr.dataset.name.includes(w)); });
        const seen = trs.filter((tr) => !tr.hidden);
        $('#act-total', root).textContent = fmtPeso(Math.round(seen.reduce((t, tr) => t + Number(tr.dataset.budget), 0) * 100) / 100);
        $('#act-label', root).textContent = (src.value === 'all' ? 'Total budget' : src.value === '=' ? 'Total with no fund source' : `Total from ${src.value.slice(1)}`)
          + (words.length ? `, ${plural(seen.length, 'activity', 'activities')} shown` : '');
        $('#act-none', root).hidden = seen.length > 0;
        $('.act-table', root).hidden = !seen.length;
      };
      src.addEventListener('change', () => { tbody.innerHTML = this.actRows(ctx, acts, src.value === 'all' ? null : src.value.slice(1)); applyActs(); });
      aq.addEventListener('input', applyActs);
    }
    $('#to-acts', root).addEventListener('click', (e) => { e.preventDefault(); $('#act-panel', root).scrollIntoView({ behavior: 'smooth' }); });
    $('#to-all', root)?.addEventListener('click', (e) => { e.preventDefault(); $('#all-indicators', root).scrollIntoView({ behavior: 'smooth' }); });
    const remind = $('#remind', root);
    if (remind) remind.addEventListener('click', async () => {
      const ids = $$('#missing input:checked', root).map((i) => i.value);
      if (!ids.length) { toast('Select at least one person to remind.', 'error'); return; }
      await api.sendReminders(ids, lastClosedMonth());
      toast(`Reminder sent to ${plural(Calc.people(App.ctx, ids), 'person', 'people')}`);
      App.refresh();
    });
  },
};
@endverbatim
</script>
