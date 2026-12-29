{{-- Report accomplishments: the screen's code. It adds VIEWS['report'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
/* ---------------------------------------------------------------- */
VIEWS['report'] = {
  title: 'Report accomplishments',
  render(params) {
    const ctx = App.ctx; const user = App.user;
    const cur = currentMonthIndex();
    if (cur < 0) return UI.pageHead('Report accomplishments') + UI.empty('calendarPlus', `The ${CONFIG.planYear} plan hasn't started`, 'You can report January accomplishments once January begins.');
    const ended = reportingEnded(); // a past year can be looked at, but only the reports the admin returned can be changed
    const filter = (mode) => UI.periodFilter(ctx, { modes: [{ value: 'month', label: 'Month' }, { value: 'year', label: 'Year' }], mode });
    if (params.view === 'year') return this.renderYear(ctx, user, ended, filter('year'));
    const maxM = Math.min(cur, 11);
    const scope = { userId: user.id };
    const inds = Calc.ordered(ctx, Calc.indicatorsForUser(ctx, user.id));
    const overdue = Calc.overdueFor(ctx, user.id);
    let month = params.month !== undefined ? parseInt(params.month, 10) : (overdue.length && !ended ? overdue[0].month : maxM);
    if (!(month >= 0 && month <= maxM)) month = maxM;

    const rail = MONTHS.map((label, m) => {
      if (m > maxM) return `<button type="button" class="rail-m is-future" disabled><span>${label}</span><i></i></button>`;
      const sts = inds.map(({ ind }) => Calc.reportStatus(ctx, user.id, ind.id, m));
      let state = 'done'; let tip = 'All reported';
      if (sts.includes('returned')) { state = 'bad'; tip = 'Has returned reports'; }
      else if (sts.some((s) => s === 'missing' || s === 'draft')) {
        state = m < cur && isOverdue(m) ? 'warn' : 'open';
        const n = sts.filter((s) => s === 'missing' || s === 'draft').length;
        tip = `${n} not submitted yet`;
      }
      return `<button type="button" class="rail-m is-${state} ${m === month ? 'is-on' : ''}" data-month="${m}" aria-pressed="${m === month}" data-tip="${esc(`${MONTHS_LONG[m]}: ${tip}`)}"><span>${label}</span><i></i></button>`;
    }).join('');

    const due = dueDate(month);
    const isLocked = (ind) => {
      const s = Calc.reportFor(ctx, user.id, ind.id, month);
      return ended ? !isForCorrection(s) : !!s && (s.status === 'approved' || s.status === 'submitted');
    };
    const lockedCount = inds.filter(({ ind }) => isLocked(ind)).length;
    const openCount = inds.length - lockedCount;
    const dueLine = ended ? `These are your ${MONTHS_LONG[month]} ${CONFIG.planYear} reports. The year has ended, so ${openCount ? 'only the ones the admin returned can be changed' : "they can't be changed"}.` : month < cur
      ? (isOverdue(month)
        ? `<span class="text-warn">${icon('alert', 16)}${MONTHS_LONG[month]} reports were due ${fmtDate(due)}.</span>`
        : `${MONTHS_LONG[month]} reports are due ${fmtDate(due)}.`)
      : `${MONTHS_LONG[month]} is still in progress. Reports are due ${fmtDate(due)}, and you can save drafts as you go.`;

    const rows = inds.map(({ ind, depth }) => {
      const s = Calc.reportFor(ctx, user.id, ind.id, month);
      const status = s ? s.status : (month < cur ? 'missing' : 'open');
      const locked = isLocked(ind);
      const target = Calc.monthTarget(ctx, ind, scope, month);
      const shown = s && s.value !== null && s.value !== undefined ? (ind.type === 'percent' ? Math.round(s.value * 1000) / 10 : s.value) : '';
      const files = (s && s.attachments) || [];
      return `<tr data-id="${ind.id}" class="${locked ? 'is-locked' : ''}">
        <td>
          ${UI.indName(ind, 0)}${parentHint(ctx, ind, depth)}
          <span class="ind-type">${esc(UI.typeLabel(ind))}</span>
          ${status === 'returned' && s.comment ? `<div class="callout">${icon('undo', 15)}<span><strong>Admin's comment:</strong> ${esc(s.comment)}</span></div>` : ''}
        </td>
        <td class="num">${fmtValue(ind, target)}</td>
        <td>
          <label class="input-unit ${unitFor(ind) ? 'has-unit' : ''}">
            <input type="text" inputmode="decimal" class="val" value="${esc(shown)}" ${locked ? 'disabled' : ''} aria-label="Accomplished for ${esc(ind.name)}">
            ${unitFor(ind) ? `<span>${unitFor(ind)}</span>` : ''}
          </label>
        </td>
        <td><input type="text" class="remarks" value="${esc(s ? s.remarks : '')}" placeholder="Optional" ${locked ? 'disabled' : ''} aria-label="Remarks for ${esc(ind.name)}"></td>
        <td class="proof">
          ${locked ? '' : `<button type="button" class="btn btn-ghost btn-small" data-attach>${icon('clip', 15)}Attach</button>
            <input type="file" multiple hidden accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt">`}
          <ul class="files">${files.map((f, i) => UI.entryFile(f, i, !locked)).join('')}</ul>
        </td>
        <td>${status === 'approved' ? `<span class="chip chip-good">${icon('lock', 14)}Approved</span>` : UI.subChip(status)}</td>
      </tr>`;
    }).join('');

    return `
      ${UI.pageHead('Report accomplishments', ended ? `What you reported in ${CONFIG.planYear}.` : 'Enter what you accomplished for the month and attach proof. Approved entries are locked.')}
      <section class="panel">
        ${filter('month')}
        <div class="rail" role="group" aria-label="Choose a month">${rail}</div>
        <div class="entry-tools">
          <p class="due-line">${dueLine}</p>
          ${openCount && lockedCount ? `<label class="check"><input type="checkbox" id="only-open" checked> Show only entries still to fill (${openCount} of ${inds.length})</label>` : ''}
        </div>
        ${inds.length ? `<form id="report-form" novalidate>
          <div class="table-wrap"><table class="table table-entry">
            <thead><tr><th>Indicator</th><th class="num">${MONTHS[month]} target</th><th>Accomplished</th><th>Remarks</th><th>Proof</th><th>Status</th></tr></thead>
            <tbody>${rows}</tbody>
          </table></div>
          ${ended && !openCount ? '' : `<div class="form-bar">
            <span id="filled" class="muted"></span>
            <div class="form-bar-actions">
              <button type="button" class="btn btn-secondary" id="save-draft">Save draft</button>
              <button type="submit" class="btn btn-primary">${icon('send', 16)}Submit for approval</button>
            </div>
          </div>`}
        </form>` : UI.empty('target', 'Nothing to report', 'No indicators are assigned to you yet.')}
      </section>`;
  },

  /* The Year filter: every month side by side. Approved reports make up the total; the rest are
     marked with their status. Each month and number opens that month's entry. */
  renderYear(ctx, user, ended, filter) {
    const scope = { userId: user.id };
    const cur = currentMonthIndex();
    const used = new Set(); // which marks to explain under the filter
    const rows = Calc.ordered(ctx, Calc.indicatorsForUser(ctx, user.id)).map(({ ind, depth }) => {
      let waiting = 0;
      const months = MONTHS.map((_, m) => {
        if (m > Math.min(cur, 11)) return '';
        const s = Calc.reportFor(ctx, user.id, ind.id, m);
        const status = s ? s.status : (isOverdue(m) ? 'missing' : 'open');
        if (status === 'submitted') waiting++;
        if (status !== 'approved' && status !== 'open') used.add(status);
        const st = SUB_STATUS[status];
        const value = s && s.value !== null && s.value !== undefined ? fmtValue(ind, s.value) : '';
        const tip = `${MONTHS_LONG[m]}: ${st.label}${value ? `, ${value}` : ''}\nTarget: ${fmtValue(ind, Calc.monthTarget(ctx, ind, scope, m))}`;
        return `<a class="yc yc-${status}" href="${pageUrl(`report?month=${m}&focus=${ind.id}`)}" data-tip="${esc(tip)}">${status === 'approved' || status === 'open' ? '' : icon(st.icon, 13)}${value ? esc(value) : status === 'missing' ? '<span class="sr-only">Not reported</span>' : '—'}</a>`;
      });
      return {
        depth, months,
        name: `${UI.indName(ind, 0)}${parentHint(ctx, ind, depth)}`,
        total: `<span data-tip="${esc(`Annual target: ${fmtValue(ind, Calc.annualTarget(ctx, ind, scope))}`)}">${fmtValue(ind, Calc.actualRange(ctx, ind, scope, 0, 11))}</span>${waiting ? `<span class="sub-num">+${waiting} waiting</span>` : ''}`,
      };
    });
    const legend = ['submitted', 'returned', 'draft', 'missing'].filter((k) => used.has(k))
      .map((k) => `<span class="yc yc-${k}">${icon(SUB_STATUS[k].icon, 13)}${SUB_STATUS[k].label}</span>`).join('');
    return `
      ${UI.pageHead('Report accomplishments', `Everything you reported in ${CONFIG.planYear}, month by month. Select a month or a number to ${ended ? 'see that report' : 'open that report'}.`)}
      <section class="panel">
        ${filter}
        ${rows.length ? `${legend ? `<p class="year-legend">${legend}</p>` : ''}
          ${UI.yearTable(rows, { monthHead: (label, m) => (m <= Math.min(cur, 11) ? `<a href="${pageUrl(`report?month=${m}`)}">${label}</a>` : label) })}
          <p class="report-note">Only approved reports count in the total. ${UI.yearNote}</p>`
        : UI.empty('target', 'Nothing to report', 'No indicators are assigned to you yet.')}
      </section>`;
  },

  mount(root, params) {
    UI.bindPeriodFilter(root, { onMode: (v) => App.go(hashWith('report', { view: v === 'year' ? 'year' : '', month: params.month })) });
    const form = $('#report-form', root);
    $$('.rail-m[data-month]', root).forEach((b) => b.addEventListener('click', () => { App.go(pageUrl('report?month=' + b.dataset.month)); }));
    if (!form) return;
    const ctx = App.ctx; const user = App.user;
    const month = parseInt(($('.rail-m.is-on', root) || {}).dataset?.month ?? currentMonthIndex(), 10);
    const files = {};
    $$('tbody tr', form).forEach((tr) => {
      const s = Calc.reportFor(ctx, user.id, tr.dataset.id, month);
      files[tr.dataset.id] = s && s.attachments ? s.attachments.slice() : [];
    });

    // Leaving with entries that aren't saved yet asks first; closing or reloading the tab asks too.
    const edited = () => {
      App.pageEdited = true;
      App.beforeLeave = () => window.confirm(`Your ${MONTHS_LONG[month]} entries aren't saved yet. Leave without saving?`);
      App.hasUnsaved = () => true;
    };
    const renderFiles = (tr) => {
      const list = files[tr.dataset.id];
      $('.files', tr).innerHTML = list.map((f, i) => UI.entryFile(f, i, true)).join('');
    };
    let uploading = 0; // proof files on their way to the server
    const countFilled = () => {
      if (uploading) { if ($('#filled', root)) $('#filled', root).textContent = `Uploading ${plural(uploading, 'proof file')}…`; return; }
      const open = $$('tbody tr:not(.is-locked)', form);
      const filled = open.filter((tr) => $('.val', tr).value.trim() !== '').length;
      if ($('#filled', root)) $('#filled', root).textContent = open.length ? `${filled} of ${open.length} open entries filled` : 'Everything for this month is submitted or approved.';
    };
    countFilled();
    // Saving waits for the uploads, so a report is never sent without a proof file that was still on its way.
    const uploads = (change) => {
      uploading += change;
      $$('.form-bar-actions button', form).forEach((b) => { b.disabled = uploading > 0; });
      countFilled();
    };

    form.addEventListener('input', (e) => { if (e.target.matches('.val, .remarks')) edited(); if (e.target.classList.contains('val')) { e.target.closest('td').classList.remove('is-invalid'); countFilled(); } });
    form.addEventListener('click', async (e) => {
      const tr = e.target.closest('tr');
      if (e.target.closest('[data-attach]')) { $('input[type=file]', tr).click(); }
      const rm = e.target.closest('[data-rm]');
      if (rm) { files[tr.dataset.id].splice(Number(rm.dataset.rm), 1); renderFiles(tr); edited(); }
      const view = e.target.closest('[data-view]');
      if (view) UI.openAttachment(files[tr.dataset.id][Number(view.dataset.view)]);
      const ed = e.target.closest('[data-edit-desc]');
      if (ed) {
        const list = files[tr.dataset.id]; const i = Number(ed.dataset.editDesc);
        const out = await UI.describeFiles([list[i]], { editing: true });
        if (!out) return;
        list[i] = { ...list[i], description: out[0] }; // saved with the report on Save draft or Submit
        renderFiles(tr); edited();
        const again = $(`[data-edit-desc="${i}"]`, tr); if (again) again.focus();
      }
    });
    $$('input[type=file]', form).forEach((inp) => inp.addEventListener('change', async () => {
      const tr = inp.closest('tr');
      const picked = Array.from(inp.files);
      inp.value = '';
      const limit = MAX_FILE_MB * 1048576;
      picked.filter((f) => f.size > limit).forEach((f) => toast(`${f.name} is larger than ${MAX_FILE_MB} MB. Attach a smaller file.`, 'error'));
      const fits = picked.filter((f) => f.size <= limit);
      if (!fits.length) return;
      const notes = await UI.describeFiles(fits);
      if (!notes) return; // cancelled: nothing is attached
      edited();
      uploads(fits.length);
      for (const [i, f] of fits.entries()) {
        try { files[tr.dataset.id].push(await api.uploadFile(f, notes[i])); renderFiles(tr); }
        catch (err) { toast(err.message, 'error'); }
        uploads(-1);
      }
    }));

    if (!$('#save-draft', root)) { // a past year: look only
      const row = params.focus && $(`tr[data-id="${CSS.escape(params.focus)}"]`, form);
      if (row) { row.classList.add('is-focus'); row.scrollIntoView({ block: 'center' }); }
      return;
    }

    /* What's in the form: an entry for each row with a number, remarks or proof. value is null while the
       number is still missing; changed says whether the row differs from what was saved. */
    const collect = () => {
      const entries = []; let bad = 0;
      $$('tbody tr:not(.is-locked)', form).forEach((tr) => {
        const ind = Calc.byId(ctx, tr.dataset.id);
        const saved = Calc.reportFor(ctx, user.id, ind.id, month);
        const box = $('.val', tr);
        const typed = box.value !== box.defaultValue;
        const n = parseNum(box.value);
        const cell = box.closest('td');
        cell.classList.remove('is-invalid');
        if (Number.isNaN(n) || n < 0 || (ind.type === 'percent' && n > 100)) { cell.classList.add('is-invalid'); bad++; return; }
        // The box shows percentages with one decimal, so a number that wasn't touched keeps its exact value.
        const value = !typed && saved ? saved.value : n !== null && ind.type === 'percent' ? n / 100 : n;
        const remarks = $('.remarks', tr).value.trim();
        const attachments = files[ind.id];
        const changed = typed || remarks !== (saved ? saved.remarks : '') || JSON.stringify(attachments) !== JSON.stringify((saved && saved.attachments) || []);
        if (value === null && !remarks && !attachments.length && !changed) return;
        entries.push({ changed, entry: { indicatorId: ind.id, month, value, remarks, attachments } });
      });
      return { entries, bad };
    };

    const focusInvalid = () => { const c = $('.is-invalid input', form); if (c) c.focus(); };

    /* Sends the entries, then shows the month as saved. If it fails, they stay in the form and App shows why. */
    const save = async (send) => {
      const buttons = $$('.form-bar-actions button', form);
      buttons.forEach((b) => { b.disabled = true; });
      try { await send(); }
      catch (ex) { buttons.forEach((b) => { b.disabled = false; }); throw ex; }
      App.beforeLeave = null; App.hasUnsaved = null;
      App.go(pageUrl('report?month=' + month));
    };
    const alreadySent = (n) => toast(`${plural(n, 'report')} ${n === 1 ? "wasn't" : "weren't"} changed: already submitted or approved.`, 'error');

    $('#save-draft', root).addEventListener('click', async () => {
      const { entries, bad } = collect();
      if (bad) { toast('Fix the highlighted numbers first. Use numbers only, and keep percentages at 100 or below.', 'error'); focusInvalid(); return; }
      if (!entries.length) { toast('Enter a number, remarks or proof to save a draft.', 'error'); return; }
      const list = entries.filter((x) => x.changed).map((x) => x.entry);
      if (!list.length) { toast('Everything here is already saved.'); return; }
      await save(async () => {
        const { changed } = await api.saveSubmissions(list, false);
        if (changed) toast(`Saved ${plural(changed, 'draft')} for ${MONTHS_LONG[month]}`);
        if (changed < list.length) alreadySent(list.length - changed);
      });
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const { entries, bad } = collect();
      if (bad) { toast('Fix the highlighted numbers first. Use numbers only, and keep percentages at 100 or below.', 'error'); focusInvalid(); return; }
      const list = entries.filter((x) => x.entry.value !== null).map((x) => x.entry);
      if (!list.length) { toast('Enter at least one number to submit.', 'error'); return; }
      const noNumber = entries.filter((x) => x.entry.value === null); // only remarks or proof so far
      const drafts = noNumber.filter((x) => x.changed).map((x) => x.entry);
      const noProof = list.filter((x) => !x.attachments.length).length;
      const ok = await confirmDialog({
        title: `Submit ${MONTHS_LONG[month]} reports?`,
        message: `You're submitting ${plural(list.length, 'report')} for approval. You can't edit them while they're waiting, but you can withdraw them from My submissions.` +
          (noProof ? `<br><br><strong>${plural(noProof, 'report')} ${noProof === 1 ? 'has' : 'have'} no proof attached.</strong> The admin may return ${noProof === 1 ? 'it' : 'them'}.` : '') +
          (noNumber.length ? `<br><br><strong>${plural(noNumber.length, 'entry', 'entries')} ${noNumber.length === 1 ? 'has' : 'have'} no number yet.</strong> ${noNumber.length === 1 ? 'It stays a draft' : 'They stay drafts'} for now.` : ''),
        confirmLabel: 'Submit for approval',
      });
      if (!ok) return;
      await save(async () => {
        if (drafts.length) await api.saveSubmissions(drafts, false);
        const { changed } = await api.saveSubmissions(list, true);
        if (changed) toast(`Submitted ${plural(changed, 'report')} for approval`);
        if (changed < list.length) alreadySent(list.length - changed);
      });
    });

    const onlyOpen = $('#only-open', root);
    if (onlyOpen) {
      if (params.focus && $(`tr.is-locked[data-id="${CSS.escape(params.focus)}"]`, form)) onlyOpen.checked = false;
      const applyOpen = () => $$('tbody tr.is-locked', form).forEach((tr) => { tr.hidden = onlyOpen.checked; });
      onlyOpen.addEventListener('change', applyOpen);
      applyOpen();
    }

    if (params.focus) {
      const tr = $(`tr[data-id="${CSS.escape(params.focus)}"]`, form);
      if (tr) {
        tr.classList.add('is-focus');
        tr.scrollIntoView({ block: 'center' });
        const inp = $('.val:not([disabled])', tr); if (inp) inp.focus({ preventScroll: true });
      }
    }
  },
};
@endverbatim
</script>
