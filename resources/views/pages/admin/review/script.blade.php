{{-- Review submissions: the screen's code. It adds VIEWS['review'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
/* ---------------------------------------------------------------- */
VIEWS['review'] = {
  title: 'Review submissions',

  /* The filters, from the address: ?tab=returned&div=SDD&month=11&q=juan */
  filtersFrom(params) {
    return { tab: params.tab || 'submitted', div: params.div || 'all', month: params.month ?? 'all', q: params.q || '' };
  },

  /* The reports on this tab that pass the filters. The search matches the employee, area, division,
     indicator, month, remarks and the admin's comment; every word typed has to match. */
  filtered(ctx, f) {
    let list = ctx.submissions.filter((s) => s.status !== 'draft' && (f.tab === 'all' || s.status === f.tab));
    if (f.div !== 'all') list = list.filter((s) => (Calc.user(ctx, s.userId) || {}).division === f.div);
    if (f.month !== 'all') list = list.filter((s) => s.month === Number(f.month));
    const words = f.q.toLowerCase().split(/\s+/).filter(Boolean);
    if (words.length) {
      list = list.filter((s) => {
        const u = Calc.user(ctx, s.userId) || {}; const ind = Calc.byId(ctx, s.indicatorId) || {};
        const hay = [u.name, u.area, u.division, ind.name, MONTHS_LONG[s.month], s.remarks, s.comment].join(' ').toLowerCase();
        return words.every((w) => hay.includes(w));
      });
    }
    // Newest first: by submission time while waiting, by review time once reviewed.
    // A returned report that was submitted again is waiting again, so its new submission time counts.
    const when = (s) => String(s.status === 'submitted' ? s.submittedAt : (s.reviewedAt || s.submittedAt));
    return list.sort((a, b) => when(b).localeCompare(when(a)));
  },

  render(params) {
    const ctx = App.ctx;
    const f = this.filtersFrom(params);
    const base = ctx.submissions.filter((s) => s.status !== 'draft');
    const counts = { submitted: 0, returned: 0, approved: 0, all: base.length };
    base.forEach((s) => { counts[s.status] = (counts[s.status] || 0) + 1; });
    const lastM = Math.min(currentMonthIndex(), 11);

    return `
      ${UI.pageHead('Review submissions', 'Check each report and its proof, then approve it or return it with a comment. Approved reports count toward accomplishments and are locked. Newest reports are listed first.')}
      <section class="panel">
        <div class="panel-head">
          <div id="tabs">${UI.segmented('Show', [
            { value: 'submitted', label: 'Waiting', count: counts.submitted },
            { value: 'returned', label: 'Returned', count: counts.returned },
            { value: 'approved', label: 'Approved', count: counts.approved },
            { value: 'all', label: 'All', count: counts.all },
          ], f.tab)}</div>
          <div class="toolbar">
            <label class="search">${icon('search', 16)}<input id="rv-q" type="search" value="${esc(f.q)}" placeholder="Search employee or indicator" aria-label="Search reports"></label>
            <label class="field-inline">Division ${UI.select('f-div', divisionOptions(), f.div)}</label>
            <label class="field-inline">Month ${UI.select('f-month', [{ value: 'all', label: 'All months' }, ...MONTHS_LONG.slice(0, lastM + 1).map((m, i) => ({ value: i, label: m }))], f.month)}</label>
          </div>
        </div>
        <div id="rv-list">${this.listHtml(ctx, this.filtered(ctx, f), f)}</div>
      </section>`;
  },

  /* The bulk bar and the table (or an empty message). The search redraws just this part. */
  listHtml(ctx, list, f) {
    const waitingTab = f.tab === 'submitted';
    const shown = list.slice(0, 300);
    const empty = f.q
      ? UI.empty('search', 'No reports match your search', 'Check the spelling, or search for an employee, indicator or month.')
      : UI.empty(waitingTab ? 'check' : 'list', waitingTab ? 'Nothing waiting for review' : 'No reports here', waitingTab ? 'New submissions show up here as staff send them.' : 'Try another tab or filter.');
    return `
        ${f.q && list.length ? `<p class="muted small" aria-live="polite">${plural(list.length, 'report')} found</p>` : ''}
        ${waitingTab && list.length ? `<div class="bulk-bar">
          <label class="check"><input type="checkbox" id="all"> Select all</label>
          <button type="button" class="btn btn-primary btn-small" id="bulk" disabled>${icon('check', 15)}Approve selected</button>
        </div>` : ''}
        ${list.length ? `<div class="table-wrap"><table class="table table-hover">
          <thead><tr>${waitingTab ? '<th class="col-check"><span class="sr-only">Select</span></th>' : ''}
            <th>Employee</th><th>Indicator</th><th>Month</th><th class="num">Reported</th><th class="num">Month target</th><th>Proof</th>
            <th>${waitingTab ? 'Submitted' : 'Status'}</th><th><span class="sr-only">Actions</span></th></tr></thead>
          <tbody>${shown.map((s) => {
            const u = Calc.user(ctx, s.userId); const ind = Calc.byId(ctx, s.indicatorId); if (!u || !ind) return '';
            const t = Calc.monthTarget(ctx, ind, { userId: u.id }, s.month);
            return `<tr>
              ${waitingTab ? `<td class="col-check"><input type="checkbox" class="pick" value="${s.id}" aria-label="Select report from ${esc(accountLabel(u))}"></td>` : ''}
              <td><span class="person">${UI.avatar(u, 26)}<span>${esc(u.name)}<span class="muted block">${esc(areaAndDivision(u))}</span></span></span></td>
              <td class="wrap">${esc(ind.name)}</td>
              <td>${MONTHS[s.month]}</td>
              <td class="num strong">${fmtValue(ind, s.value)}</td>
              <td class="num muted">${fmtValue(ind, t)}</td>
              <td>${s.attachments && s.attachments.length ? `${icon('clip', 14)} ${s.attachments.length}` : '<span class="text-warn">None</span>'}</td>
              <td class="nowrap">${waitingTab ? fmtDateTime(s.submittedAt) : UI.subChip(s.status)}</td>
              <td class="actions"><button type="button" class="btn btn-ghost btn-small" data-review="${s.id}">${icon('eye', 15)}${waitingTab ? 'Review' : 'View'}</button></td>
            </tr>`;
          }).join('')}</tbody></table></div>
          ${list.length > shown.length ? `<p class="muted small">Showing the first ${shown.length} of ${list.length}. Narrow the filters to see the rest.</p>` : ''}`
        : empty}`;
  },

  mount(root, params) {
    const f = this.filtersFrom(params);
    const go = (patch) => { App.go(hashWith('review', { tab: params.tab, div: params.div, month: params.month, q: f.q, ...patch })); };
    UI.bindSegmented($('#tabs', root), (v) => go({ tab: v }));
    $('#f-div', root).addEventListener('change', (e) => go({ div: e.target.value === 'all' ? '' : e.target.value }));
    $('#f-month', root).addEventListener('change', (e) => go({ month: e.target.value === 'all' ? '' : e.target.value }));

    // Select all, Approve selected and the Review buttons, for the rows on screen.
    const bindList = () => {
      const bulk = $('#bulk', root);
      const sync = () => {
        const n = $$('.pick:checked', root).length;
        if (bulk) { bulk.disabled = !n; bulk.innerHTML = `${icon('check', 15)}${n ? `Approve ${n} selected` : 'Approve selected'}`; }
      };
      const all = $('#all', root);
      if (all) all.addEventListener('change', () => { $$('.pick', root).forEach((c) => { c.checked = all.checked; }); sync(); });
      $$('.pick', root).forEach((c) => c.addEventListener('change', sync));
      if (bulk) bulk.addEventListener('click', async () => {
        const ids = $$('.pick:checked', root).map((c) => c.value);
        const ok = await confirmDialog({ title: `Approve ${plural(ids.length, 'report')}?`, message: 'Approved reports count toward accomplishments and are locked for staff.', confirmLabel: `Approve ${ids.length}` });
        if (!ok) return;
        const { changed } = await api.reviewSubmissions(ids, 'approved', '');
        // Some may have been withdrawn, or reviewed by another admin, since the list was drawn.
        if (changed) toast(`Approved ${plural(changed, 'report')}`);
        if (changed < ids.length) toast(`${plural(ids.length - changed, 'report')} ${ids.length - changed === 1 ? "isn't" : "aren't"} waiting for approval anymore.`, 'error');
        App.refresh();
      });
      $$('[data-review]', root).forEach((b) => b.addEventListener('click', () => ReviewPopup.open(b.dataset.review)));
    };
    bindList();

    // Search as you type: redraw just the list so the box keeps focus, and keep the words in the address.
    const search = $('#rv-q', root);
    let typing = null;
    search.addEventListener('input', () => {
      clearTimeout(typing);
      typing = setTimeout(() => {
        f.q = search.value.trim();
        history.replaceState(null, '', hashWith('review', { tab: params.tab, div: params.div, month: params.month, q: f.q }));
        App.lastUrl = location.href;
        $('#rv-list', root).innerHTML = this.listHtml(App.ctx, this.filtered(App.ctx, f), f);
        bindList();
      }, 150);
    });
    // Opened from a notification: show that report, then drop it from the address so a refresh doesn't reopen it.
    if (params.open) {
      const { open, ...rest } = params;
      history.replaceState(null, '', hashWith('review', rest));
      App.lastUrl = location.href;
      ReviewPopup.open(open);
    }
  },
};
@endverbatim
</script>
