{{-- Plan years: the screen's code. It adds VIEWS['plans'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
/* ---------------------------------------------------------------- */
VIEWS['plans'] = {
  title: 'Plan years',
  render() {
    return `
      ${UI.pageHead('Plan years', 'Each year has its own indicators, targets, reports and history. Add a year here, set its targets, then publish it so staff can see it.')}
      <section class="panel">
        <div class="panel-head"><h2>Years</h2><span class="muted">Switch years any time with the year menu at the top</span></div>
        <div id="plan-table"><p class="part-loading"><span class="spinner" aria-hidden="true"></span>Loading…</p></div>
      </section>
      <div class="grid-2">
        <section class="panel">
          <h2>Add a plan year</h2>
          <form id="plan-form" class="form" novalidate>
            <div class="field-row">
              <label class="field"><span>Year</span><input id="p-year" type="text" inputmode="numeric" maxlength="4"></label>
              <label class="field"><span>Start from</span><select id="p-from"></select></label>
            </div>
            <label class="check" id="p-base-wrap"><input type="checkbox" id="p-base" checked> <span id="p-base-label">Use accomplishments as the new baselines</span></label>
            <label class="check" id="p-staff-wrap"><input type="checkbox" id="p-staff" checked> Keep the same staff assigned to each indicator</label>
            <p class="field-help">The new year starts as a draft with empty targets. Only admins can see a draft until you publish it.</p>
            <p class="form-error" hidden></p>
            <div><button type="submit" class="btn btn-primary">${icon('calendarPlus', 16)}Create plan year</button></div>
          </form>
        </section>
        <section class="panel">
          <h2>How a new year works</h2>
          <ol class="steps">
            <li><strong>Create the year.</strong> Copy last year's indicators, or start empty for a new set.</li>
            <li><strong>Baselines fill in by themselves</strong> from last year's approved accomplishments. No more typing the "Accomp as of Nov" column.</li>
            <li><strong>Set the new targets</strong> on Indicators, then split them on Target allocation.</li>
            <li><strong>Publish the year</strong> when it's ready. Staff then see it in their year menu and can start reporting.</li>
          </ol>
        </section>
      </div>
      <section class="panel" id="p-preview-panel">
        <div class="panel-head"><h2>Baseline preview</h2><span class="muted" id="p-preview-note"></span></div>
        <div id="p-preview"></div>
      </section>`;
  },

  // Months of approved reports a year has: all of a past year, up to last month for this year, none for a future year.
  lastMonthOf(y) {
    const t = today();
    if (y < t.getFullYear()) return 11;
    if (y > t.getFullYear()) return -1;
    return t.getMonth() - 1;
  },

  async mount(root, params) {
    let summaries;
    try { summaries = await api.planSummaries(); }
    catch (ex) { $('#plan-table', root).innerHTML = `<p class="form-error">${esc(ex.message)}</p>`; return; }
    const viewing = App.ctx.year;
    const nowYear = today().getFullYear();
    const statusChip = (p) => p.status === 'published'
      ? `<span class="chip chip-good">${icon('check', 14)}Published</span>`
      : `<span class="chip chip-none">${icon('edit', 14)}Draft</span>`;
    const when = (y) => (y < nowYear ? 'Ended' : y > nowYear ? 'Upcoming' : 'This year');
    $('#plan-table', root).innerHTML = `<div class="table-wrap"><table class="table table-hover">
      <thead><tr><th>Year</th><th>Status</th><th>Period</th><th class="num">Indicators</th><th class="num">Targets set</th><th class="num">Staff assigned</th><th class="num">Reports</th><th><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>${summaries.map((p) => `<tr>
        <td><strong>${p.year}</strong>${p.year === viewing ? ' <span class="tag">Viewing</span>' : ''}</td>
        <td>${statusChip(p)}</td>
        <td>${when(p.year)}</td>
        <td class="num">${p.indicators}</td>
        <td class="num">${p.targetsSet} of ${p.reportable}</td>
        <td class="num">${p.staff}</td>
        <td class="num">${fmtNum(p.reports)}</td>
        <td class="actions">
          ${p.year !== viewing ? `<button type="button" class="btn btn-ghost btn-small" data-open="${p.year}">Open</button>` : ''}
          ${p.status === 'draft'
            ? `<button type="button" class="btn btn-secondary btn-small" data-publish="${p.year}">Publish</button>
               ${p.reports ? '' : `<button type="button" class="icon-btn" data-del="${p.year}" aria-label="Delete the ${p.year} draft">${icon('trash', 16)}</button>`}`
            : `<button type="button" class="btn btn-ghost btn-small" data-draft="${p.year}">Move to draft</button>`}
        </td></tr>`).join('')}</tbody></table></div>`;

    const switchTo = async (y, url) => { await api.setYear(y); App.go(url || pageUrl('dashboard')); };
    $$('[data-open]', root).forEach((b) => b.addEventListener('click', () => switchTo(Number(b.dataset.open))));
    $$('[data-publish]', root).forEach((b) => b.addEventListener('click', async () => {
      const y = Number(b.dataset.publish);
      const p = summaries.find((x) => x.year === y);
      const ok = await confirmDialog({ title: `Publish the ${y} plan?`, message: `Staff will see the ${y} plan in their year menu and can report on it.${p.targetsSet < p.reportable ? `<br><br><strong>${p.reportable - p.targetsSet} indicators still have no target.</strong> You can set them after publishing.` : ''}`, confirmLabel: `Publish ${y}` });
      if (!ok) return;
      await api.setPlanStatus(y, 'published'); toast(`Published the ${y} plan`); App.refresh();
    }));
    $$('[data-draft]', root).forEach((b) => b.addEventListener('click', async () => {
      const y = Number(b.dataset.draft);
      const ok = await confirmDialog({ title: `Move the ${y} plan to draft?`, message: `Staff won't see the ${y} plan until you publish it again. Nothing is deleted.`, confirmLabel: 'Move to draft' });
      if (!ok) return;
      await api.setPlanStatus(y, 'draft'); toast(`The ${y} plan is a draft again`); App.refresh();
    }));
    $$('[data-del]', root).forEach((b) => b.addEventListener('click', async () => {
      const y = Number(b.dataset.del);
      const ok = await confirmDialog({ title: `Delete the ${y} draft?`, message: `The ${y} plan and its indicators and targets will be removed. This can't be undone.`, confirmLabel: `Delete ${y}`, danger: true });
      if (!ok) return;
      try { await api.deletePlan(y); toast(`Deleted the ${y} draft`); App.refresh(); } catch (ex) { toast(ex.message, 'error'); }
    }));

    // Add a year: default to the year after the latest one, copying the latest.
    const latest = summaries[summaries.length - 1];
    const yearIn = $('#p-year', root); const from = $('#p-from', root);
    // Opened from "Create the 2029 plan": fill in that year and bring the form into view.
    yearIn.value = params.new || (latest ? latest.year + 1 : nowYear);
    if (params.new) { $('#plan-form', root).scrollIntoView({ block: 'center' }); yearIn.focus({ preventScroll: true }); }
    from.innerHTML = summaries.slice().reverse().map((p) => `<option value="${p.year}">Copy the ${p.year} plan</option>`).join('') + '<option value="">Start empty</option>';
    let srcCtx = null; let baselines = {};
    const preview = async () => {
      const fy = Number(from.value) || null;
      const ny = Number(yearIn.value) || '?';
      $('#p-base-wrap', root).hidden = !fy; $('#p-staff-wrap', root).hidden = !fy;
      $('#p-preview-panel', root).hidden = !fy;
      if (!fy) { baselines = {}; return; }
      $('#p-base-label', root).textContent = `Use ${fy} accomplishments as the ${ny} baselines`;
      srcCtx = await api.planData(fy);
      const last = this.lastMonthOf(fy);
      baselines = {};
      const rows = Calc.ordered(srcCtx, srcCtx.indicators).map(({ ind, depth }) => {
        const actual = last >= 0 ? Calc.actualRange(srcCtx, ind, {}, 0, last) : null;
        baselines[ind.id] = actual;
        return `<tr><td class="num muted">${ind.no}</td><td>${UI.indName(ind, depth)}</td>
          <td class="num">${fmtValue(ind, Calc.annualTarget(srcCtx, ind, {}))}</td>
          <td class="num">${fmtValue(ind, actual)}</td>
          <td class="num strong">${fmtValue(ind, $('#p-base', root).checked ? actual : ind.baseline)}</td></tr>`;
      }).join('');
      $('#p-preview-note', root).textContent = last >= 0 ? `${fy} accomplishments through ${MONTHS_LONG[last]}` : `${fy} has no reports yet`;
      $('#p-preview', root).innerHTML = `<div class="table-wrap table-tall"><table class="table">
        <thead><tr><th class="num">No.</th><th>Indicator</th><th class="num">${fy} target</th><th class="num">${fy} accomplished</th><th class="num">${ny} baseline</th></tr></thead>
        <tbody>${rows}</tbody></table></div>`;
    };
    from.addEventListener('change', preview);
    yearIn.addEventListener('input', () => { if (/^\d{4}$/.test(yearIn.value)) preview(); });
    $('#p-base', root).addEventListener('change', preview);
    await preview();

    $('#plan-form', root).addEventListener('submit', async (e) => {
      e.preventDefault();
      const err = $('.form-error', root);
      const y = Number(yearIn.value); const fy = Number(from.value) || null;
      try {
        await api.createPlan({ year: y, fromYear: fy, baselines: $('#p-base', root).checked ? baselines : {}, keepStaff: $('#p-staff', root).checked });
        toast(`Created the ${y} plan as a draft. Set its targets next.`);
        await api.setYear(y);
        App.go(pageUrl('indicators'));
      } catch (ex) { err.textContent = ex.message; err.hidden = false; }
    });
  },
};
@endverbatim
</script>
