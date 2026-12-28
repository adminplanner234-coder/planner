{{-- My targets: the screen's code. It adds VIEWS['my-targets'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
VIEWS['my-targets'] = {
  title: 'My targets',
  // Which table "Your indicators" shows: 'todate' or 'months'. Kept while the tracker is open.
  view: kept.get('my-targets', 'todate'),
  render() {
    const ctx = App.ctx; const user = App.user;
    const last = lastClosedMonth(); const cur = currentMonthIndex();
    const through = last >= 0 ? MONTHS[last] : '';
    const scope = { userId: user.id };
    const inds = Calc.indicatorsForUser(ctx, user.id);
    const mine = ctx.submissions.filter((s) => s.userId === user.id);
    const overdue = Calc.overdueFor(ctx, user.id);
    const returned = mine.filter((s) => s.status === 'returned');
    const waiting = mine.filter((s) => s.status === 'submitted');
    
    const rows = Calc.ordered(ctx, inds).map(({ ind, depth }) => ({
      ind, depth,
      ev: Calc.evaluate(ctx, ind, scope, last),
      waiting: waiting.filter((s) => s.indicatorId === ind.id).length,
      reportMonth: (overdue.find((o) => o.ind.id === ind.id) || returned.find((s) => s.indicatorId === ind.id) || { month: Math.min(cur, 11) }).month,
    }));
    const counts = { all: rows.length, behind: 0, risk: 0, on: 0, nodata: 0 };
    rows.forEach((r) => { if (counts[r.ev.status] !== undefined) counts[r.ev.status]++; });
    const avg = Calc.averagePace(rows.map((r) => r.ev));
    const first = user.name.split(' ')[0];

    const headline = !inds.length
      ? `${first}, no indicators are assigned to you yet.`
      : avg === null
        ? `${first}, your progress shows here once your first reports are approved.`
        : `${first}, you're at ${fmtPct(avg)} of your target pace through ${MONTHS_LONG[last]}.`;
    
    const overdueMonths = [...new Set(overdue.map((o) => o.month))];
    const alerts = [];
    if (overdue.length) {
      const m = overdueMonths[0];
      alerts.push(`<div class="alert alert-warn">${icon('alert', 20)}
        <div><strong>${plural(overdue.length, 'report')} overdue.</strong>
        ${overdueMonths.length === 1 ? `${MONTHS_LONG[m]} reports were due ${fmtDate(dueDate(m))}.` : `Covers ${overdueMonths.map((x) => MONTHS_LONG[x]).join(', ')}.`}</div>
        <a class="btn btn-primary btn-small" href="${pageUrl(`report?month=${m}`)}">Report ${MONTHS_LONG[m]}</a></div>`);
    }
    if (returned.length) {
      alerts.push(`<div class="alert alert-bad">${icon('undo', 20)}
        <div><strong>${plural(returned.length, 'report')} returned to you.</strong> Read the admin's comment, fix the entry and submit it again.</div>
        <a class="btn btn-secondary btn-small" href="${pageUrl('submissions?status=returned')}">See what to fix</a></div>`);
    }
    if (!alerts.length && cur >= 0 && cur <= 11) {
      alerts.push(`<div class="alert alert-ok">${icon('check', 20)}
        <div><strong>You're up to date.</strong> ${MONTHS_LONG[cur]} reports are due ${fmtDate(dueDate(cur))}.</div></div>`);
    }

    return `
      <section class="hero">
        <p class="hero-date">${greeting()}. Today is ${fmtDate(today())}.</p>
        <h1 class="hero-title">${esc(headline)}</h1>
        <p class="lede">${inds.length ? `Measured across ${plural(inds.length, 'indicator')} assigned to you${user.area ? ` for <strong>${esc(user.area)}</strong>` : ''}. Only approved reports count.` : 'Your admin assigns indicators and targets. Check back once that is done.'}</p>
        <div class="alerts">${alerts.join('')}</div>
      </section>
      ${UI.statStrip([
        { label: 'Indicators assigned', value: fmtNum(inds.length) },
        { label: 'Waiting for approval', value: fmtNum(waiting.length), href: pageUrl('submissions?status=submitted') },
        { label: 'Returned to you', value: fmtNum(returned.length), tone: returned.length ? 'bad' : '', href: pageUrl('submissions?status=returned') },
        { label: 'Behind pace', value: fmtNum(counts.behind), tone: counts.behind ? 'bad' : '', note: `${counts.risk} more at risk` },
      ])}
      <section class="panel">
        <div class="panel-head">
          <h2>Your indicators</h2>
          <div class="toolbar">
            <div id="flt">${UI.segmented('Filter by status', [
              { value: 'all', label: 'All', count: counts.all },
              { value: 'behind', label: 'Behind', count: counts.behind },
              { value: 'risk', label: 'At risk', count: counts.risk },
              { value: 'on', label: 'On track', count: counts.on },
              { value: 'nodata', label: 'No reports', count: counts.nodata },
            ], 'all')}</div>
            <label class="search">${icon('search', 16)}<input id="q" type="search" placeholder="Search indicators" aria-label="Search indicators"></label>
          </div>
        </div>
        ${rows.length ? `<div class="ind-views-head">
          <div id="ind-view">${UI.segmented('Show', [{ value: 'todate', label: 'To date' }, { value: 'months', label: 'Month by month' }], this.view)}</div>
          <div id="legend-todate" ${this.view === 'todate' ? '' : 'hidden'}>${UI.paceLegend(through)}</div>
        </div>
        <div id="v-months" ${this.view === 'months' ? '' : 'hidden'}>
          ${UI.monthlyTable(ctx, Calc.ordered(ctx, inds), scope, {
            name: (ind) => `<button type="button" class="link-btn" data-detail="${ind.id}">${UI.indName(ind, 0)}</button>`,
            attrs: (ind) => { const r = rows.find((x) => x.ind.id === ind.id); return `data-status="${r ? r.ev.status : ''}" data-name="${esc(ind.name.toLowerCase())}"`; },
            monthHead: (label, m) => (m <= Math.min(cur, 11) ? `<a href="${pageUrl(`report?month=${m}`)}">${label}</a>` : label),
            cellLink: (ind, m) => pageUrl(`report?month=${m}&focus=${ind.id}`),
            steps: true,
          })}
          <p class="report-note">Your monthly targets${user.area ? ` for ${esc(user.area)}` : ''} next to what you reported. ${UI.monthlyNote} Select a number to open that month's report.</p>
        </div>
        <div id="v-todate" ${this.view === 'todate' ? '' : 'hidden'}><div class="table-wrap table-tall"><table class="table table-hover table-fit">
          <thead><tr>
            <th>Indicator</th>
            <th class="num">Annual target</th>
            <th class="num">Target through ${through}</th>
            <th class="num">Accomplished</th>
            <th class="num" title="Accomplished minus target">Variance</th>
            <th class="col-pace">Pace</th>
            <th>Status</th>
            <th><span class="sr-only">Actions</span></th>
          </tr></thead>
          <tbody>${rows.map((r) => `
            <tr data-status="${r.ev.status}" data-name="${esc(r.ind.name.toLowerCase())}">
              <td><button type="button" class="link-btn" data-detail="${r.ind.id}">${UI.indName(r.ind, r.depth)}</button>${parentHint(ctx, r.ind, r.depth)}</td>
              <td class="num strong">${fmtValue(r.ind, r.ev.annual)}</td>
              <td class="num">${fmtValue(r.ind, r.ev.target)}</td>
              <td class="num">${fmtValue(r.ind, r.ev.actual)}${r.waiting ? `<span class="sub-num">+${r.waiting} waiting</span>` : ''}</td>
              <td class="num">${UI.variance(r.ind, r.ev.variance)}</td>
              <td class="col-pace">${UI.paceBar(r.ind, r.ev, through)}</td>
              <td>${UI.statusChip(r.ev.status)}</td>
              <td class="actions"><a class="btn btn-ghost btn-small" href="${pageUrl(`report?month=${r.reportMonth}&focus=${r.ind.id}`)}">${icon('edit', 15)}Report</a></td>
            </tr>`).join('')}
          </tbody></table></div></div>
          <p class="filter-empty" hidden>No indicators match. Clear the search or pick another filter.</p>`
        : UI.empty('target', 'Nothing assigned yet', 'When your admin assigns indicators to you, they show up here with your monthly targets.')}
      </section>
      ${History.recentPanel(ctx)}`;
  },
  mount(root) {
    let filter = 'all'; let q = '';
    // The filters and search apply to both tables.
    const apply = () => {
      let shown = 0;
      $$('#v-todate tbody tr, #v-months tbody tr', root).forEach((el) => {
        const ok = (filter === 'all' || el.dataset.status === filter) && (!q || el.dataset.name.includes(q));
        el.hidden = !ok; if (ok && el.closest(`#v-${this.view}`)) shown++;
      });
      const e = $('.filter-empty', root); if (e) e.hidden = shown > 0;
    };
    const views = $('#ind-view', root);
    if (views) UI.bindSegmented(views, (v) => {
      this.view = v; kept.set('my-targets', v);
      $('#v-todate', root).hidden = v !== 'todate'; $('#legend-todate', root).hidden = v !== 'todate';
      $('#v-months', root).hidden = v !== 'months';
      apply();
    });
    UI.fitMonths(root);
    const flt = $('#flt', root); if (flt) UI.bindSegmented(flt, (v) => { filter = v; apply(); });
    const qi = $('#q', root); if (qi) qi.addEventListener('input', (e) => { q = e.target.value.trim().toLowerCase(); apply(); });
    $$('[data-detail]', root).forEach((b) => b.addEventListener('click', () =>
      UI.indicatorDetail(App.ctx, Calc.byId(App.ctx, b.dataset.detail), { userId: App.user.id }, 'your own targets and reports')));
  },
};
@endverbatim
</script>
