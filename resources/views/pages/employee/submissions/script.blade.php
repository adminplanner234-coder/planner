{{-- My submissions: the screen's code. It adds VIEWS['submissions'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
/* ---------------------------------------------------------------- */
VIEWS['submissions'] = {
  title: 'My submissions',
  render(params) {
    const ctx = App.ctx; const user = App.user;
    const status = params.status || 'all';
    const month = params.month ?? 'all';
    const cur = Math.min(currentMonthIndex(), 11);
    const ended = reportingEnded(); // then only reports the admin returned can still be changed
    let list = ctx.submissions.filter((s) => s.userId === user.id);
    const counts = { all: list.length };
    ['submitted', 'returned', 'approved', 'draft'].forEach((k) => { counts[k] = list.filter((s) => s.status === k).length; });
    if (status !== 'all') list = list.filter((s) => s.status === status);
    if (month !== 'all') list = list.filter((s) => s.month === Number(month));
    list.sort((a, b) => b.month - a.month || (Calc.byId(ctx, a.indicatorId)?.no || 0) - (Calc.byId(ctx, b.indicatorId)?.no || 0));

    return `
      ${UI.pageHead('My submissions', 'Every report you have saved or submitted, with the admin\'s decision.')}
      <section class="panel">
        <div class="panel-head">
          <div id="st">${UI.segmented('Filter by status', [
            { value: 'all', label: 'All', count: counts.all },
            { value: 'submitted', label: 'Waiting', count: counts.submitted },
            { value: 'returned', label: 'Returned', count: counts.returned },
            { value: 'approved', label: 'Approved', count: counts.approved },
            { value: 'draft', label: 'Drafts', count: counts.draft },
          ], status)}</div>
          <label class="field-inline">Month ${UI.select('mf', [{ value: 'all', label: 'All months' }, ...MONTHS_LONG.slice(0, cur + 1).map((m, i) => ({ value: i, label: m }))], month)}</label>
        </div>
        ${list.length ? `<div class="table-wrap"><table class="table table-fit">
          <thead><tr><th>Month</th><th>Indicator</th><th class="num">Reported</th><th>Proof</th><th>Status</th><th>Submitted</th><th>Admin's comment</th><th><span class="sr-only">Actions</span></th></tr></thead>
          <tbody>${list.map((s) => {
            const ind = Calc.byId(ctx, s.indicatorId); if (!ind) return '';
            const action = ended && !s.reviewedAt ? '' : s.status === 'draft' || s.status === 'returned'
              ? `<a class="btn btn-ghost btn-small" href="${pageUrl(`report?month=${s.month}&focus=${ind.id}`)}">${icon('edit', 15)}${s.status === 'returned' ? 'Fix' : 'Edit'}</a>`
              : s.status === 'submitted' ? `<button type="button" class="btn btn-ghost btn-small" data-withdraw="${s.id}">${icon('undo', 15)}Withdraw</button>` : '';
            return `<tr>
              <td>${MONTHS[s.month]}</td>
              <td class="wrap">${esc(ind.name)}</td>
              <td class="num">${fmtValue(ind, s.value)}</td>
              <td>${s.attachments && s.attachments.length ? `<button type="button" class="link-btn proof-btn" data-proof="${s.id}">${icon('clip', 14)} ${plural(s.attachments.length, 'file')}</button>` : '<span class="muted">None</span>'}</td>
              <td>${UI.subChip(s.status)}</td>
              <td class="nowrap">${s.submittedAt && s.status !== 'draft' ? fmtDateTime(s.submittedAt) : '<span class="muted">Not yet</span>'}</td>
              <td class="wrap">${s.comment ? esc(s.comment) : '<span class="muted">None</span>'}</td>
              <td class="actions">${action}</td>
            </tr>`;
          }).join('')}</tbody></table></div>`
        : UI.empty('list', 'No submissions here', status === 'all' ? 'Reports you save or submit appear here.' : 'Nothing matches this filter. Try another status or month.', `<a class="btn btn-primary" href="${pageUrl('report')}">Report accomplishments</a>`)}
      </section>`;
  },
  mount(root, params) {
    const go = (patch) => {
      const p = { status: params.status || 'all', month: params.month ?? 'all', ...patch };
      App.go(pageUrl(`submissions?status=${p.status}&month=${p.month}`));
    };
    UI.bindSegmented($('#st', root), (v) => go({ status: v }));
    $('#mf', root).addEventListener('change', (e) => go({ month: e.target.value }));
    $$('[data-proof]', root).forEach((b) => b.addEventListener('click', () => {
      const s = App.ctx.submissions.find((x) => x.id === b.dataset.proof);
      const ind = Calc.byId(App.ctx, s.indicatorId);
      UI.showAttachments(s.attachments, `Proof for ${MONTHS_LONG[s.month]}: ${ind ? ind.name : ''}`);
    }));
    $$('[data-withdraw]', root).forEach((b) => b.addEventListener('click', async () => {
      const ok = await confirmDialog({ title: 'Withdraw this report?', message: 'It goes back to your drafts so you can edit it. Submit it again when it\'s ready.', confirmLabel: 'Withdraw report' });
      if (!ok) return;
      try { await api.withdrawSubmission(b.dataset.withdraw); toast('Report withdrawn to drafts'); App.refresh(); }
      catch (err) { toast(err.message, 'error'); }
    }));
  },
};
@endverbatim
</script>
