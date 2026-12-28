{{-- Activities & budget: the screen's code. It adds VIEWS['activities'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
/* ---------------------------------------------------------------- */
VIEWS['activities'] = {
  title: 'Activities & budget',
  render() {
    const ctx = App.ctx; const user = App.user;
    // In calendar order: earliest start first, then earliest end.
    const acts = ctx.activities.filter((a) => a.userId === user.id).sort((a, b) => a.from - b.from || a.to - b.to);
    const total = acts.reduce((s, a) => s + ActivityBudget.total(a.allocations), 0);

    return `
      ${UI.pageHead('Activities & budget', 'Plan your activities, with their schedule and budget.',
        `<button type="button" class="btn btn-primary" id="add-act">${icon('plus', 16)}Add activity</button>`)}
      ${UI.statStrip([
        { label: 'Activities planned', value: fmtNum(acts.length) },
        { label: 'Total budget', value: fmtPeso(total) },
      ])}
      <section class="panel">
        ${acts.length ? `<div class="table-wrap"><table class="table">
          <thead><tr><th>Activity</th><th>Schedule</th><th class="bud-cell">Budget</th><th>Fund source</th><th><span class="sr-only">Actions</span></th></tr></thead>
          <tbody class="bud-rows">${acts.map((a) => `<tr>
            <td class="wrap">${esc(a.activity)}</td>
            <td class="nowrap">${ActivityBudget.schedule(a)}</td>
            <td class="bud-cell">${UI.budgetDrop(a.allocations)}</td>
            <td>${UI.sourceList(a)}</td>
            <td class="actions">
              <button type="button" class="icon-btn" data-edit="${esc(a.id)}" aria-label="Edit activity">${icon('edit', 16)}</button>
              <button type="button" class="icon-btn" data-del="${esc(a.id)}" aria-label="Delete activity">${icon('trash', 16)}</button>
            </td></tr>`).join('')}
          </tbody></table></div>`
        : UI.empty('wallet', 'No activities yet', 'Add the activities you plan to run, with their schedule and budget.')}
      </section>`;
  },
  mount(root) {
    const ctx = App.ctx;
    $('#add-act', root).addEventListener('click', () => this.openForm(null));
    $$('[data-edit]', root).forEach((b) => b.addEventListener('click', () => this.openForm(ctx.activities.find((a) => a.id === b.dataset.edit))));
    $$('[data-del]', root).forEach((b) => b.addEventListener('click', async () => {
      const a = ctx.activities.find((x) => x.id === b.dataset.del);
      const ok = await confirmDialog({ title: 'Delete this activity?', message: `“${esc(a.activity)}” will be removed from your plan${a.allocations.length ? `, together with its ${fmtPeso(ActivityBudget.total(a.allocations))} budget` : ''}.`, confirmLabel: 'Delete activity', danger: true });
      if (!ok) return;
      await api.deleteActivity(a.id); toast('Activity deleted'); App.refresh();
    }));
  },

  /* Add or edit an activity. Its budget is a list of expenses, each with an amount and its own
     fund source; the total is worked out. */
  openForm(a) {
    const isNew = !a;
    a = a || { activity: '', from: Math.min(11, Math.max(0, currentMonthIndex())), to: 11, allocations: [] };
    let dirty = false; // budget changed but not saved yet
    const months = MONTHS_LONG.map((m, i) => ({ value: i, label: m }));
    // The list, plus any other source someone typed in before.
    const used = App.ctx.activities.flatMap((x) => ActivityBudget.sources(x)).filter((x) => !BUDGET_SOURCES.includes(x)).sort();
    const sources = [...BUDGET_SOURCES, ...new Set(used)].map((x) => ({ value: x, label: x, hint: '' }));
    const types = EXPENSE_TYPES.map((t) => ({ value: t.uacs, label: t.name, hint: t.uacs }));
    a.allocations.forEach((b) => { if (b.uacs && !types.some((t) => t.value === b.uacs)) types.unshift({ value: b.uacs, label: b.expense, hint: b.uacs }); });
    const wrap = openModal({
      title: isNew ? 'Add activity' : 'Edit activity',
      size: 'lg',
      beforeClose: () => !dirty || window.confirm('The budget changes aren\'t saved yet. Close without saving?'),
      body: `<form id="act-form" class="form" novalidate>
        <label class="field"><span>Activity</span><textarea id="f-act" rows="3" required>${esc(a.activity)}</textarea></label>
        <div class="field-row">
          <label class="field"><span>Starts</span>${UI.select('f-from', months, a.from)}</label>
          <label class="field"><span>Ends</span>${UI.select('f-to', months, a.to)}</label>
        </div>
        <div class="field"><span id="bud-label">Budget (optional)</span>
          <div class="bud" role="group" aria-labelledby="bud-label">
            <div class="lines" id="bud-lines"></div>
            <div class="bud-foot"><button type="button" class="btn btn-secondary btn-small" id="add-line">${icon('plus', 15)}Add expense</button><span>Total budget <strong id="bud-total"></strong></span></div>
          </div></div>
        <p class="form-error" role="alert" hidden></p>
      </form>`,
      footer: `<button type="button" class="btn btn-ghost" data-close>Cancel</button><button type="submit" form="act-form" class="btn btn-primary">${isNew ? 'Add activity' : 'Save changes'}</button>`,
    });

    // The budget lines. b is the saved line, or null for a new one; a new line left empty is skipped.
    const box = $('#bud-lines', wrap);
    const money = (v) => (v > 0 ? fmtMoney(v).slice(1) : '');
    const lines = []; let made = 0;
    const total = () => { $('#bud-total', wrap).textContent = fmtMoney(lines.reduce((t, l) => t + (parseNum(l.amount.value) || 0), 0)); };
    const addLine = (b, focus) => {
      const n = ++made;
      // A new line starts with the fund source of the line above it, which is often the same.
      const source = b ? b.source : lines.length ? lines[lines.length - 1].source : a.source || '';
      const el = document.createElement('div');
      el.className = 'line';
      el.innerHTML = `${UI.combo({ id: `b-type-${n}`, label: 'Expense', value: b && b.uacs, valueLabel: b && b.expense, placeholder: 'Choose the expense', searchLabel: 'Search by name or UACS code' })}
        <label class="field"><span>Amount (₱)</span><input class="b-num" type="text" inputmode="decimal" value="${esc(b ? money(b.amount) : '')}" placeholder="0.00" autocomplete="off"></label>
        ${UI.combo({ id: `b-src-${n}`, label: 'Fund source', value: source, valueLabel: source, placeholder: 'Choose the source', searchLabel: 'Search, or type another source' })}
        <button type="button" class="icon-btn" aria-label="Remove this expense" data-tip="Remove">${icon('trash', 16)}</button>`;
      box.append(el);
      const [typeBox, srcBox] = $$('.combo', el);
      const line = { el, b, uacs: b ? b.uacs : '', amount: $('.b-num', el), source, typeBox, srcBox };
      lines.push(line);
      const touched = () => { dirty = true; $('.form-error', wrap).hidden = true; $$('.is-invalid', el).forEach((x) => x.classList.remove('is-invalid')); total(); };
      UI.bindCombo(typeBox, types, line.uacs, (o) => { line.uacs = o.value; touched(); if (!line.amount.value) line.amount.focus(); });
      UI.bindCombo(srcBox, sources, source, (o) => {
        line.source = o.value; touched();
        if (!sources.some((x) => x.value === o.value)) sources.push({ value: o.value, label: o.label, hint: '' }); // for the next lines too
      }, { addNew: (t) => t.trim().replace(/\s+/g, ' '), newHint: 'Add as a new source' });
      line.amount.addEventListener('input', touched);
      line.amount.addEventListener('blur', () => { const v = parseNum(line.amount.value); if (v > 0) line.amount.value = money(v); });
      el.lastElementChild.addEventListener('click', () => { lines.splice(lines.indexOf(line), 1); el.remove(); dirty = true; total(); $('#add-line', wrap).focus(); });
      if (focus) $('.combo-btn', el).focus();
    };
    a.allocations.forEach((b) => addLine(b));
    if (!lines.length) addLine(null);
    total();
    $('#add-line', wrap).addEventListener('click', () => addLine(null, true));

    /* The budget to save, or null after marking what still needs filling in. */
    const readBudget = () => {
      const out = []; let bad = null;
      lines.forEach((l) => {
        const raw = l.amount.value.trim(); const v = parseNum(raw);
        if (!l.b && !l.uacs && !raw) return;
        const amount = v > 0 ? Math.round(v * 100) / 100 : 0;
        // [needs fixing, box, message]. A saved line that hasn't changed is left as it is.
        const asSaved = l.b && l.b.uacs === l.uacs && l.b.amount === amount && l.b.source === l.source;
        const checks = [
          [!l.uacs && !asSaved, $('.combo-btn', l.typeBox), 'Choose the expense, or remove that line.'],
          [!amount, l.amount, 'Enter the amount as a number above 0, like 5000.'],
          [!l.source && !asSaved, $('.combo-btn', l.srcBox), 'Choose the fund source of each expense.'],
        ];
        checks.forEach(([wrong, el, msg]) => { el.closest('.field').classList.toggle('is-invalid', wrong); if (wrong && !bad) bad = { el, msg }; });
        out.push({ id: l.b ? l.b.id : '', uacs: l.uacs, amount, source: l.source });
      });
      return bad ? { bad } : { out };
    };

    $('#act-form', wrap).addEventListener('submit', async (e) => {
      e.preventDefault();
      const err = $('.form-error', wrap);
      const show = (msg) => { err.textContent = msg; err.hidden = false; };
      const from = Number($('#f-from', wrap).value); const to = Number($('#f-to', wrap).value);
      if (!$('#f-act', wrap).value.trim()) { show('Describe the activity.'); return; }
      if (to < from) { show('The end month must be the same as or after the start month.'); return; }
      const { out, bad } = readBudget();
      if (bad) { show(bad.msg); bad.el.focus(); return; }
      try {
        await api.saveActivity({ id: a.id, activity: $('#f-act', wrap).value, from, to, allocations: out });
        dirty = false;
        closeModal(); toast(isNew ? 'Activity added' : 'Changes saved'); App.refresh();
      } catch (ex) { show(ex.message); }
    });
  },
};
@endverbatim
</script>
