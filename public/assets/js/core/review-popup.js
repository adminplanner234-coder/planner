/* ==========================================================================
   review-popup.js: the popup where the admin approves, returns or reopens
   one report. Opened from Review submissions, from History and from the bell.
   ========================================================================== */

const ReviewPopup = {
  open(id) {
    const ctx = App.ctx;
    const s = ctx.submissions.find((x) => x.id === id);
    if (!s) { toast('That report no longer exists.', 'error'); return; }
    const u = Calc.user(ctx, s.userId); const ind = Calc.byId(ctx, s.indicatorId);
    const scope = { userId: u.id };
    const t = Calc.monthTarget(ctx, ind, scope, s.month);
    const history = [s.month - 3, s.month - 2, s.month - 1].filter((m) => m >= 0).map((m) => {
      const r = Calc.reportFor(ctx, u.id, ind.id, m);
      return `<tr><td>${MONTHS_LONG[m]}</td><td class="num">${fmtValue(ind, Calc.monthTarget(ctx, ind, scope, m))}</td><td class="num">${r ? fmtValue(ind, r.value) : '—'}</td><td>${UI.subChip(r ? r.status : 'missing')}</td></tr>`;
    }).join('');
    const waiting = s.status === 'submitted';
    const hasNumber = s.value !== null && s.value !== undefined; // a draft can be saved without one
    const wrap = openModal({
      title: waiting ? 'Review report' : 'Report details',
      size: 'lg',
      body: `
        <div class="review-top">
          <div class="person">${UI.avatar(u, 40)}<span><strong>${esc(u.name)}</strong><span class="muted block">${esc(areaAndDivision(u))}. ${MONTHS_LONG[s.month]} ${CONFIG.planYear}</span></span></div>
          ${UI.subChip(s.status)}
        </div>
        <p class="review-ind">${esc(ind.name)}</p>
        ${UI.statStrip([
          { label: 'Reported', value: fmtValue(ind, s.value) },
          { label: `${MONTHS[s.month]} target`, value: fmtValue(ind, t) },
          { label: 'Variance', value: hasNumber && t !== null ? UI.variance(ind, s.value - t) : '—' },
          { label: 'Of the month target', value: hasNumber && t ? fmtPct(s.value / t) : '—' },
        ])}
        <div class="review-cols">
          <div>
            <h3 class="section-title">Remarks</h3>
            <p>${s.remarks ? esc(s.remarks) : '<span class="muted">No remarks.</span>'}</p>
            <h3 class="section-title">Proof</h3>
            ${s.attachments && s.attachments.length ? UI.fileList(s.attachments) : '<p class="text-warn">No proof attached.</p>'}
            ${s.comment && !waiting ? `<h3 class="section-title">Comment</h3><p>${esc(s.comment)}</p>` : ''}
          </div>
          <div>
            <h3 class="section-title">Previous months</h3>
            ${history ? `<table class="table table-compact"><thead><tr><th>Month</th><th class="num">Target</th><th class="num">Reported</th><th>Status</th></tr></thead><tbody>${history}</tbody></table>` : '<p class="muted">This is the first month of the year.</p>'}
          </div>
        </div>
        <h3 class="section-title">History of this report</h3>
        ${History.compactList(ctx, ctx.history.filter((e) => e.refs && e.refs.submissionId === s.id).slice().reverse())}
        ${waiting ? `<label class="field"><span>Comment for ${esc(u.name.split(' ')[0])} (needed when you return a report)</span><textarea id="rv-comment" rows="3" placeholder="Example: Please attach the attendance sheet for the April 18 training."></textarea></label>
          <p class="form-error" hidden></p>` : ''}`,
      footer: waiting
        ? `<button type="button" class="btn btn-ghost" data-close>Cancel</button>
           <button type="button" class="btn btn-secondary" id="rv-return">${icon('undo', 16)}Return for revision</button>
           <button type="button" class="btn btn-primary" id="rv-approve">${icon('check', 16)}Approve</button>`
        : `${s.status === 'approved' ? `<button type="button" class="btn btn-secondary" id="rv-reopen">${icon('lock', 16)}Reopen for correction</button>` : ''}
           <button type="button" class="btn btn-primary" data-close>Close</button>`,
    });
    if (s.attachments && s.attachments.length) UI.bindFileList(wrap, s.attachments);
    const decide = async (decision) => {
      const comment = $('#rv-comment', wrap).value.trim();
      try {
        const { changed } = await api.reviewSubmissions([s.id], decision, comment);
        closeModal();
        if (!changed) toast("Nothing was changed: this report isn't waiting for approval anymore.", 'error'); // withdrawn, or another admin was first
        else toast(decision === 'approved' ? 'Report approved' : `Report returned to ${u.name.split(' ')[0]}`);
        App.refresh();
      } catch (ex) { const e = $('.form-error', wrap); e.textContent = ex.message; e.hidden = false; $('#rv-comment', wrap).focus(); }
    };
    if (waiting) {
      $('#rv-approve', wrap).addEventListener('click', () => decide('approved'));
      $('#rv-return', wrap).addEventListener('click', () => decide('returned'));
    }
    const reopen = $('#rv-reopen', wrap);
    if (reopen) reopen.addEventListener('click', async () => {
      await api.reopenSubmission(s.id);
      closeModal(); toast(`Report reopened. ${u.name.split(' ')[0]} can edit it now.`); App.refresh();
    });
  }
};
