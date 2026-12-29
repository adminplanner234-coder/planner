{{-- Reports: the screen's code. It adds VIEWS['reports'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
/* ---------------------------------------------------------------- */
VIEWS['reports'] = {
  title: 'Reports',
  render(params) {
    const ctx = App.ctx;
    const periods = Calc.periods();
    const period = periods.find((p) => p.id === params.period) || periods[0];
    const div = params.div || 'all';
    const view = params.view || 'indicator';
    const scope = div === 'all' ? {} : { division: div };
    const last = lastClosedMonth();
    const upTo = Math.min(period.to, last);
    const partial = period.to > last;
    const table = view === 'employee' ? this.employeeRows(ctx, div, period, upTo) : view === 'month' ? this.monthRows(ctx, scope, period) : this.indicatorRows(ctx, scope, period, upTo);
    return `
      ${UI.pageHead('Reports', 'Build a report for any period, then print it or export it for Excel.',
        `<button type="button" class="btn btn-secondary" id="x-summary">${icon('download', 16)}Export this table</button>
         <button type="button" class="btn btn-secondary" id="x-monthly">${icon('download', 16)}Export monthly accomplishments</button>
         <button type="button" class="btn btn-primary" id="print">${icon('printer', 16)}Print</button>`)}
      <section class="panel controls">
        <label class="field-inline">Period ${UI.select('r-period', periods.map((p) => ({ value: p.id, label: p.label })), period.id)}</label>
        <label class="field-inline">Division ${UI.select('r-div', divisionOptions(), div)}</label>
        <div id="r-view">${UI.segmented('Group by', [{ value: 'indicator', label: 'By indicator' }, { value: 'month', label: 'By month' }, { value: 'employee', label: 'By employee' }], view)}</div>
      </section>
      <article class="report-doc">
        <header class="report-head">
          <p class="report-office">${esc(CONFIG.office)}</p>
          <h2>${CONFIG.planYear} Action Plan accomplishment report</h2>
          <dl class="report-meta">
            <div><dt>Period</dt><dd>${esc(period.label)}</dd></div>
            <div><dt>Division</dt><dd>${div === 'all' ? 'All divisions' : esc(div)}</dd></div>
            <div><dt>Grouped by</dt><dd>${{ month: 'Indicator and month', employee: 'Employee' }[view] || 'Indicator'}</dd></div>
            <div><dt>Date prepared</dt><dd>${fmtDate(today())}</dd></div>
          </dl>
        </header>
        <div class="table-wrap"><table class="table table-report table-fit" id="report-table">
          <thead><tr>${table.head.map((h) => `<th class="${h.num ? 'num' : ''}">${esc(h.label)}</th>`).join('')}</tr></thead>
          <tbody>${table.rows.map((r) => `<tr>${r.cells.map((c, i) => `<td class="${table.head[i].num ? 'num' : ''} ${table.head[i].wrap ? 'wrap' : ''}" data-csv="${esc(String(c.text ?? ''))}">${c.html ?? esc(c.text)}</td>`).join('')}</tr>`).join('')}</tbody>
        </table></div>
        <p class="report-note">${view === 'month' ? UI.yearNote : 'Variance = accomplished − target, so a negative number is how far short of the target (for percentages, in percentage points).'} Only approved reports are counted.${partial && last >= 0 ? ` Accomplishments are in through ${MONTHS_LONG[last]}, so this period is not complete yet.` : ''}</p>
        ${UI.signatures([{ role: 'Prepared by', name: App.user.name }, { role: 'Approved by' }])}
      </article>`;
  },
  indicatorRows(ctx, scope, period, upTo) {
    const head = [
      { label: 'No.', num: true }, { label: 'Indicator', wrap: true }, { label: 'Annual target', num: true }, { label: 'Category' }, { label: 'Division' },
      { label: `${CONFIG.planYear - 1} baseline`, num: true },
      { label: 'Target for period', num: true }, { label: 'Accomplished', num: true }, { label: 'Variance', num: true }, { label: '% of target', num: true }, { label: 'Status' },
    ];
    const rows = Calc.ordered(ctx, Calc.indicatorsInScope(ctx, scope)).map(({ ind }) => {
      const target = Calc.targetRange(ctx, ind, scope, period.from, period.to);
      const actual = upTo >= period.from ? Calc.actualRange(ctx, ind, scope, period.from, upTo) : null;
      const ev = upTo >= period.from ? Calc.evaluate(ctx, ind, scope, period.from, upTo) : { status: 'nodata' };
      return {
        cells: [
          { text: ind.no }, { text: ind.name }, { text: fmtValue(ind, Calc.annualTarget(ctx, ind, scope)) }, { text: ind.category }, { text: ind.division },
          { text: fmtValue(ind, ind.baseline) },
          { text: fmtValue(ind, target) }, { text: fmtValue(ind, actual) },
          actual !== null && target !== null
            ? { text: fmtVariance(ind, actual - target), html: UI.variance(ind, actual - target) } : { text: '—' },
          { text: actual !== null && target ? fmtPct(actual / target) : '—' },
          { text: STATUS[ev.status].label, html: UI.statusChip(ev.status) },
        ],
      };
    });
    return { head, rows };
  },
  /* Indicator, total, then each month of the period. */
  monthRows(ctx, scope, period) {
    const months = MONTHS.map((label, m) => ({ label, m })).slice(period.from, period.to + 1);
    const head = [{ label: 'Indicator', wrap: true }, { label: 'Total', num: true }, ...months.map(({ label }) => ({ label, num: true }))];
    const show = (ind, v) => ({ text: v === null ? '' : fmtValue(ind, v) });
    const rows = Calc.ordered(ctx, Calc.indicatorsInScope(ctx, scope)).map(({ ind }) => {
      const total = show(ind, Calc.actualRange(ctx, ind, scope, period.from, period.to));
      return { cells: [{ text: ind.name }, { ...total, html: `<strong>${esc(total.text)}</strong>` }, ...months.map(({ m }) => show(ind, Calc.actualRange(ctx, ind, scope, m, m)))] };
    });
    return { head, rows };
  },
  employeeRows(ctx, div, period, upTo) {
    const head = [
      { label: 'Employee' }, { label: 'Assigned area' }, { label: 'Division' }, { label: 'Indicators', num: true },
      { label: 'Reports received', num: true }, { label: 'Average pace', num: true }, { label: 'Behind', num: true },
    ];
    const users = ctx.users.filter((u) => u.role === 'employee' && (div === 'all' || u.division === div))
      .sort((a, b) => a.division.localeCompare(b.division) || a.name.localeCompare(b.name) || a.area.localeCompare(b.area));
    const rows = users.map((u) => {
      const inds = Calc.indicatorsForUser(ctx, u.id);
      let expected = 0; let received = 0;
      for (let m = period.from; m <= upTo; m++) {
        inds.forEach((ind) => { expected++; if (['submitted', 'approved'].includes(Calc.reportStatus(ctx, u.id, ind.id, m))) received++; });
      }
      const evs = upTo >= period.from ? inds.map((ind) => Calc.evaluate(ctx, ind, { userId: u.id }, period.from, upTo)) : [];
      const avg = Calc.averagePace(evs);
      return {
        cells: [
          { text: u.name, html: `<span class="person">${UI.avatar(u, 24)}${esc(u.name)}</span>` }, { text: u.area || '—' }, { text: u.division }, { text: inds.length },
          { text: expected ? `${received} of ${expected}` : '—' }, { text: fmtPct(avg) },
          { text: evs.filter((e) => e.status === 'behind').length },
        ],
      };
    });
    return { head, rows };
  },
  mount(root, params) {
    const ctx = App.ctx;
    UI.fitTables(root);
    const go = (patch) => { App.go(hashWith('reports', { period: params.period, div: params.div, view: params.view, ...patch })); };
    // A full year opens month by month, and one month has no months to list. The buttons can still change it after.
    $('#r-period', root).addEventListener('change', (e) => {
      const p = e.target.value; const view = params.view || 'indicator';
      go({ period: p, view: view === 'indicator' && p === 'year' ? 'month' : view === 'month' && /^m\d/.test(p) ? 'indicator' : params.view });
    });
    $('#r-div', root).addEventListener('change', (e) => go({ div: e.target.value === 'all' ? '' : e.target.value }));
    UI.bindSegmented($('#r-view', root), (v) => go({ view: v, period: v === 'month' && !/^(Q|year)/.test(params.period || '') ? 'year' : params.period }));
    const periods = Calc.periods();
    const period = periods.find((p) => p.id === params.period) || periods[0];
    const div = params.div || 'all';
    $('#print', root).addEventListener('click', () => printReport(`Action Plan ${CONFIG.planYear} accomplishment report - ${period.label} - ${div === 'all' ? 'All divisions' : div}`));
    $('#x-summary', root).addEventListener('click', () => {
      const head = $$('#report-table thead th', root).map((th) => th.textContent.trim());
      // Each cell's plain value (not its on-screen text, which includes things like avatar initials).
      // Plain "-" instead of the display minus sign so Excel reads variances as numbers.
      const rows = $$('#report-table tbody tr', root).map((tr) => $$('td', tr).map((td) => (td.dataset.csv ?? td.textContent).trim().replace(/−/g, '-')));
      downloadFile(`Action Plan ${CONFIG.planYear} report - ${period.label} - ${div}.csv`, toCSV([head, ...rows]));
      toast('Exported the report table');
    });
    // Same layout as the "2027 Targets & Monthly Breakdown" sheet, filled with approved accomplishments.
    $('#x-monthly', root).addEventListener('click', () => {
      const scope = div === 'all' ? {} : { division: div };
      const last = lastClosedMonth();
      const head = ['(PGS / OORC)', 'Division', 'Strategic Objective / Indicator', `${CONFIG.planYear - 1} Accomp`, `${CONFIG.planYear} Annual Target`,
        ...MONTHS, 'Q1 Total', 'Q2 Total', 'Q3 Total', 'Q4 Total', 'Year to date', 'Target to date', 'Variance to date', '% of annual target'];
      const raw = (ind, v) => v === null ? '' : ind.type === 'percent' ? Math.round(v * 1000) / 10 + '%' : Math.round(v * 100) / 100;
      const rows = Calc.ordered(ctx, Calc.indicatorsInScope(ctx, scope)).map(({ ind, depth }) => {
        const ytd = last >= 0 ? Calc.actualRange(ctx, ind, scope, 0, last) : null;
        const annual = Calc.annualTarget(ctx, ind, scope);
        const toDate = last >= 0 ? Calc.targetRange(ctx, ind, scope, 0, last) : null;
        return [ind.category, ind.division, '  '.repeat(depth) + ind.name, raw(ind, ind.baseline), raw(ind, annual),
          ...MONTHS.map((_, m) => m <= last ? raw(ind, Calc.actualRange(ctx, ind, scope, m, m)) : ''),
          ...QUARTERS.map((q) => q.from <= last ? raw(ind, Calc.actualRange(ctx, ind, scope, q.from, Math.min(q.to, last))) : ''),
          raw(ind, ytd), raw(ind, toDate), ytd !== null && toDate !== null ? raw(ind, ytd - toDate) : '',
          ytd !== null && annual ? Math.round((ytd / annual) * 100) + '%' : ''];
      });
      downloadFile(`Action Plan ${CONFIG.planYear} monthly accomplishments - ${div}.csv`, toCSV([head, ...rows]));
      toast('Exported the monthly accomplishments');
    });
  },
};
@endverbatim
</script>
