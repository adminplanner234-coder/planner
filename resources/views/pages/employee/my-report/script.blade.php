{{-- My report: the screen's code. It adds VIEWS['my-report'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
/* ---------------------------------------------------------------- */
VIEWS['my-report'] = {
  title: 'My report',
  periods() { return [...Calc.periods(), { id: 'months', label: `Full year ${CONFIG.planYear}, month by month`, from: 0, to: 11 }]; },
  render(params) {
    const ctx = App.ctx; const user = App.user;
    const periods = this.periods();
    const period = periods.find((p) => p.id === params.period) || periods[0];
    const byMonth = period.id === 'months';
    const last = lastClosedMonth();
    const scope = { userId: user.id };
    const inds = Calc.ordered(ctx, Calc.indicatorsForUser(ctx, user.id));
    const to = Math.min(period.to, last);
    const rows = byMonth ? inds.map(({ ind }) => `<tr><td class="wrap">${esc(ind.name)}</td>
        <td class="num strong">${fmtValue(ind, Calc.actualRange(ctx, ind, scope, 0, 11))}</td>
        ${MONTHS.map((_, m) => { const v = Calc.actualRange(ctx, ind, scope, m, m); return `<td class="num">${v === null ? '' : fmtValue(ind, v)}</td>`; }).join('')}</tr>`).join('')
    : inds.map(({ ind }, i) => {
      const target = Calc.targetRange(ctx, ind, scope, period.from, period.to);
      const actual = to >= period.from ? Calc.actualRange(ctx, ind, scope, period.from, to) : null;
      const remarks = [...new Set(Calc.countedReports(ctx, ind, scope, period.from, period.to).map((s) => s.remarks).filter(Boolean))];
      return `<tr><td class="num">${i + 1}</td><td class="wrap">${esc(ind.name)}</td>
        <td class="num">${fmtValue(ind, target)}</td><td class="num">${fmtValue(ind, actual)}</td>
        <td class="num">${actual !== null && target !== null ? UI.variance(ind, actual - target) : '—'}</td>
        <td class="num">${actual !== null && target ? fmtPct(actual / target) : '—'}</td>
        <td class="wrap">${esc(remarks.join('; '))}</td></tr>`;
    }).join('');
    const partial = period.to > last;

    return `
      ${UI.pageHead('My report', 'A printable summary of your targets and accomplishments.',
        `<label class="field-inline">Period ${UI.select('period', periods.map((p) => ({ value: p.id, label: p.label })), period.id)}</label>
         <button type="button" class="btn btn-primary" id="print">${icon('printer', 16)}Print or save as PDF</button>`)}
      <article class="report-doc">
        <header class="report-head">
          <p class="report-office">${esc(CONFIG.office)}</p>
          <h2>Accomplishment report</h2>
          <dl class="report-meta ${user.area ? 'five' : ''}">
            <div><dt>Employee</dt><dd>${esc(user.name)}</dd></div>
            ${user.area ? `<div><dt>Assigned area</dt><dd>${esc(user.area)}</dd></div>` : ''}
            <div><dt>Division</dt><dd>${esc(user.division)}</dd></div>
            <div><dt>Period</dt><dd>${esc(period.label)}</dd></div>
            <div><dt>Date prepared</dt><dd>${fmtDate(today())}</dd></div>
          </dl>
        </header>
        <div class="table-wrap"><table class="table table-report">
          <thead><tr>${byMonth ? `<th>Indicator</th><th class="num">Total</th>${MONTHS.map((m) => `<th class="num">${m}</th>`).join('')}`
            : '<th class="num">No.</th><th>Indicator</th><th class="num">Target</th><th class="num">Accomplished</th><th class="num">Variance</th><th class="num">% of target</th><th>Remarks</th>'}</tr></thead>
          <tbody>${rows || `<tr><td colspan="${byMonth ? 14 : 7}" class="muted">No indicators assigned.</td></tr>`}</tbody>
        </table></div>
        <p class="report-note">${byMonth ? UI.yearNote : 'Variance = accomplished − target, so a negative number is how far short of the target.'} Only approved reports are counted.${partial && last >= 0 ? ` Months after ${MONTHS_LONG[last]} have not been reported yet, so this period is incomplete.` : ''}</p>
        ${UI.signatures([{ role: 'Prepared by', name: user.name }, { role: 'Reviewed by' }])}
      </article>`;
  },
  mount(root, params) {
    UI.fitTables(root);
    const periods = this.periods();
    const period = periods.find((p) => p.id === params.period) || periods[0];
    $('#period', root).addEventListener('change', (e) => { App.go(pageUrl('my-report?period=' + e.target.value)); });
    $('#print', root).addEventListener('click', () => printReport(`Accomplishment report - ${App.user.name} - ${period.label}`));
  },
};
@endverbatim
</script>
