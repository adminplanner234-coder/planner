{{-- Indicators: the screen's code. It adds VIEWS['indicators'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
/* ---------------------------------------------------------------- */
VIEWS['indicators'] = {
  title: 'Indicators',
  render() {
    const ctx = App.ctx;
    const ordered = Calc.ordered(ctx, ctx.indicators);
    return `
      ${UI.pageHead('Indicators', `The master list for the ${CONFIG.planYear} plan. Enter an indicator once here and it appears on every screen and report.`,
        `<button type="button" class="btn btn-primary" id="add-ind">${icon('plus', 16)}Add indicator</button>`)}
      <section class="panel">
        <div class="panel-head">
          <div class="toolbar">
            <label class="search">${icon('search', 16)}<input id="q" type="search" placeholder="Search indicators" aria-label="Search indicators"></label>
            <label class="field-inline">Division ${UI.select('f-div', divisionOptions(), 'all')}</label>
            <label class="field-inline">Category ${UI.select('f-cat', [{ value: 'all', label: 'All' }, ...CATEGORIES], 'all')}</label>
            <label class="field-inline">Type ${UI.select('f-type', [{ value: 'all', label: 'All types' }, ...Object.entries(INDICATOR_TYPES).map(([k, t]) => ({ value: k, label: t.label }))], 'all')}</label>
          </div>
          <span class="muted" id="count">${plural(ctx.indicators.length, 'indicator')}</span>
        </div>
        <div class="table-wrap"><table class="table table-hover">
          <thead><tr><th class="num">No.</th><th>Indicator</th><th>Category</th><th>Division</th><th>Type</th><th class="num">${CONFIG.planYear - 1} baseline</th><th class="num">${CONFIG.planYear} target</th><th class="num">Staff</th><th><span class="sr-only">Actions</span></th></tr></thead>
          <tbody>${ordered.map(({ ind, depth }) => `
            <tr data-name="${esc(ind.name.toLowerCase())}" data-div="${esc(ind.division)}" data-cat="${esc(ind.category)}" data-type="${esc(ind.type)}">
              <td class="num muted">${ind.no}</td>
              <td>${UI.indName(ind, depth)}</td>
              <td class="nowrap">${esc(ind.category)}</td>
              <td>${esc(ind.division)}</td>
              <td class="nowrap">${esc(UI.typeLabel(ind))}</td>
              <td class="num">${fmtValue(ind, ind.baseline)}</td>
              <td class="num strong nowrap">${ind.targetFrom ? `<span class="linked-mark" data-tip="${esc(UI.targetRule(ctx, ind))}">${icon('link', 14)}<span class="sr-only">Linked: ${esc(UI.targetRule(ctx, ind))}</span></span>` : ''}${fmtValue(ind, ind.target)}</td>
              <td class="num">${ind.computed ? '<span class="muted">Auto</span>' : Calc.people(ctx, Calc.assignees(ctx, ind)) || '<span class="text-warn">0</span>'}</td>
              <td class="actions">
                <button type="button" class="icon-btn" data-edit="${ind.id}" aria-label="Edit ${esc(ind.name)}">${icon('edit', 16)}</button>
                <button type="button" class="icon-btn" data-del="${ind.id}" aria-label="Delete ${esc(ind.name)}">${icon('trash', 16)}</button>
              </td>
            </tr>`).join('')}
          </tbody></table></div>
        <p class="filter-empty" hidden>No indicators match these filters.</p>
      </section>`;
  },
  mount(root) {
    const ctx = App.ctx;
    const apply = () => {
      const q = $('#q', root).value.trim().toLowerCase();
      const d = $('#f-div', root).value; const c = $('#f-cat', root).value; const t = $('#f-type', root).value;
      let n = 0;
      $$('tbody tr', root).forEach((tr) => {
        const ok = (!q || tr.dataset.name.includes(q)) && (d === 'all' || tr.dataset.div === d) && (c === 'all' || tr.dataset.cat === c) && (t === 'all' || tr.dataset.type === t);
        tr.hidden = !ok; if (ok) n++;
      });
      $('#count', root).textContent = plural(n, 'indicator');
      $('.filter-empty', root).hidden = n > 0;
    };
    ['#q', '#f-div', '#f-cat', '#f-type'].forEach((s) => $(s, root).addEventListener(s === '#q' ? 'input' : 'change', apply));
    $('#add-ind', root).addEventListener('click', () => this.openForm(null));
    $$('[data-edit]', root).forEach((b) => b.addEventListener('click', () => this.openForm(Calc.byId(ctx, b.dataset.edit))));
    $$('[data-del]', root).forEach((b) => b.addEventListener('click', async () => {
      const ind = Calc.byId(ctx, b.dataset.del);
      const n = ctx.submissions.filter((s) => s.indicatorId === ind.id).length;
      const ok = await confirmDialog({
        title: 'Delete this indicator?',
        message: `<strong>${esc(ind.name)}</strong> will be removed from the plan.${n ? ` Its ${plural(n, 'report')} and staff targets will be deleted too.` : ''} This can't be undone.`,
        confirmLabel: 'Delete indicator', danger: true,
      });
      if (!ok) return;
      try { await api.deleteIndicator(ind.id); toast('Indicator deleted'); App.refresh(); } catch (ex) { toast(ex.message, 'error'); }
    }));
  },
  openForm(ind) {
    const ctx = App.ctx;
    const isNew = !ind;
    ind = ind || { name: '', category: 'PGS', division: 'SDD', type: 'count', parentId: null, computed: null, baseline: null, target: 0 };
    const asInput = (v, type) => v === null || v === undefined ? '' : type === 'percent' ? Math.round(v * 1000) / 10 : v;
    // Indicators that stand alone, and those with sub-indicators of their own (a group inside a group).
    const parents = ctx.indicators.filter((i) => i.id !== ind.id && (!i.parentId || ctx.indicators.some((c) => c.parentId === i.id)));
    const others = ctx.indicators.filter((i) => i.id !== ind.id);
    const comp = ind.computed ? ind.computed.kind : 'none';
    const tf = ind.targetFrom || null;
    const linkSources = others.filter((i) => i.type !== 'level');
    const pctSources = others.filter((i) => i.type === 'percent');
    const wrap = openModal({
      title: isNew ? 'Add indicator' : 'Edit indicator',
      size: 'lg',
      body: `<form id="ind-form" class="form" novalidate>
        <label class="field"><span>Strategic objective or indicator</span><textarea id="i-name" rows="2" required>${esc(ind.name)}</textarea></label>
        <div class="field-row three">
          <label class="field"><span>Category</span>${UI.select('i-cat', CATEGORIES, ind.category)}</label>
          <label class="field"><span>Division</span>${UI.select('i-div', DIVISIONS.map((d) => ({ value: d.id, label: d.name })), ind.division)}</label>
          <label class="field"><span>How it's measured</span>${UI.select('i-type', Object.entries(INDICATOR_TYPES).map(([k, t]) => ({ value: k, label: t.label })), ind.type)}</label>
        </div>
        <p class="field-help" id="type-help"></p>
        <div class="field-row">
          <label class="field"><span>Part of (optional)</span>${UI.select('i-parent', [{ value: '', label: 'None, it stands alone' }, ...parents.map((p) => ({ value: p.id, label: p.name }))], ind.parentId || '')}</label>
          <label class="field"><span>Totalled automatically?</span>${UI.select('i-comp', [{ value: 'none', label: 'No, staff report it' }, { value: 'sum', label: 'Yes, add up its sub-indicators' }, { value: 'ratio', label: 'Yes, divide one indicator by another' }], comp)}</label>
        </div>
        <div class="field-row" id="ratio-row" ${comp === 'ratio' ? '' : 'hidden'}>
          <label class="field"><span>Numerator (A)</span>${UI.select('i-num', others.map((p) => ({ value: p.id, label: p.name })), ind.computed?.num || '')}</label>
          <label class="field"><span>Denominator (B)</span>${UI.select('i-den', others.map((p) => ({ value: p.id, label: p.name })), ind.computed?.den || '')}</label>
        </div>
        <div class="field-row" id="tmode-row">
          <label class="field"><span>How the target is set</span>${UI.select('i-tmode', [{ value: 'enter', label: 'Enter the target' }, { value: 'linked', label: "Work it out from another indicator's target" }], tf ? 'linked' : 'enter')}</label>
        </div>
        <div class="link-box" id="link-box" ${tf ? '' : 'hidden'}>
          <div class="field-row">
            <label class="field"><span>Take the target of</span>${UI.select('i-of', linkSources.map((p) => ({ value: p.id, label: `${p.no}. ${p.name.trim()}` })), tf ? tf.of : (linkSources[0] || {}).id)}</label>
            <label class="field"><span>Multiply it by</span>${UI.select('i-by', [{ value: 'fixed', label: 'A fixed percentage' }, ...pctSources.map((p) => ({ value: p.id, label: `The target of ${p.no}. ${p.name.trim()}` }))], tf && tf.factorOf ? tf.factorOf : 'fixed')}</label>
          </div>
          <label class="field field-narrow" id="factor-field"><span>Percentage</span>
            <span class="input-unit has-unit"><input id="i-factor" type="text" inputmode="decimal" value="${esc(tf && tf.factor ? Math.round(tf.factor * 10000) / 100 : '')}"><span class="unit">%</span></span></label>
          <p class="link-preview" id="link-preview" aria-live="polite"></p>
        </div>
        <div class="field-row">
          <label class="field"><span>${CONFIG.planYear - 1} accomplishment (baseline)</span>
            <span class="input-unit"><input id="i-base" type="text" inputmode="decimal" value="${esc(asInput(ind.baseline, ind.type))}"><span class="unit"></span></span></label>
          <label class="field"><span>${CONFIG.planYear} annual target</span>
            <span class="input-unit"><input id="i-target" type="text" inputmode="decimal" value="${esc(asInput(ind.target, ind.type))}"><span class="unit"></span></span></label>
        </div>
        <p class="field-help" id="target-help"></p>
        <p class="form-error" hidden></p>
      </form>`,
      footer: `<button type="button" class="btn btn-ghost" data-close>Cancel</button><button type="submit" form="ind-form" class="btn btn-primary">${isNew ? 'Add indicator' : 'Save changes'}</button>`,
    });
    // The link as chosen in the form, or null.
    const readLink = () => {
      if ($('#i-comp', wrap).value !== 'none' || $('#i-tmode', wrap).value !== 'linked') return null;
      const by = $('#i-by', wrap).value;
      const pct = parseNum($('#i-factor', wrap).value);
      return by === 'fixed' ? { of: $('#i-of', wrap).value, factor: pct === null || Number.isNaN(pct) ? null : pct / 100 } : { of: $('#i-of', wrap).value, factorOf: by };
    };
    // Works the linked target out with the same rules the server uses.
    const previewLink = (type) => {
      const link = readLink();
      if (!link || !link.of) return null;
      const tmp = ctx.indicators.map((i) => ({ ...i }));
      let me = tmp.find((i) => i.id === ind.id);
      if (!me) { me = { id: '__new', type, computed: null, parentId: null }; tmp.push(me); }
      Object.assign(me, { type, computed: null, targetFrom: link.factor === null ? null : link });
      if (!me.targetFrom) return null;
      resolveTargets(tmp);
      return me.target;
    };

    const unitOf = (type) => ({ percent: '%', amount: 'PhP M', level: 'Level' }[type] || '');
    const sync = () => {
      const type = $('#i-type', wrap).value; const c = $('#i-comp', wrap).value;
      $('#type-help', wrap).textContent = INDICATOR_TYPES[type].help;
      $$('.unit', wrap).forEach((u) => { if (u.closest('#factor-field')) return; u.textContent = unitOf(type); u.parentElement.classList.toggle('has-unit', !!u.textContent); });
      $('#ratio-row', wrap).hidden = c !== 'ratio';
      const linked = c === 'none' && $('#i-tmode', wrap).value === 'linked';
      $('#tmode-row', wrap).hidden = c !== 'none';
      $('#link-box', wrap).hidden = !linked;
      $('#factor-field', wrap).hidden = $('#i-by', wrap).value !== 'fixed';
      const t = $('#i-target', wrap);
      t.disabled = c !== 'none' || linked;
      if (linked) {
        const link = readLink(); const src = Calc.byId(ctx, link.of);
        const factorInd = link.factorOf ? Calc.byId(ctx, link.factorOf) : null;
        const v = previewLink(type);
        t.value = v === null ? '' : (type === 'percent' ? Math.round(v * 1000) / 10 : v);
        $('#link-preview', wrap).innerHTML = src && (factorInd || link.factor)
          ? `${esc(fmtValue(src, src.target))} × ${factorInd ? esc(fmtValue(factorInd, factorInd.target)) : esc(fmtNum(link.factor * 100, 2) + '%')} = <strong>${esc(fmtValue({ type }, v))}</strong>. It updates by itself when ${factorInd ? 'either of those targets' : 'that target'} changes.`
          : 'Enter the percentage to see the target.';
      }
      $('#target-help', wrap).textContent = c === 'sum' ? 'The target is the total of its sub-indicators.'
        : c === 'ratio' ? 'The target is worked out as the target of A divided by the target of B.'
          : linked ? '' : type === 'percent' ? 'Enter percentages as numbers from 0 to 100.' : '';
    };
    ['#i-type', '#i-comp', '#i-tmode', '#i-of', '#i-by'].forEach((s) => $(s, wrap).addEventListener('change', sync));
    $('#i-factor', wrap).addEventListener('input', sync);
    sync();
    $('#ind-form', wrap).addEventListener('submit', async (e) => {
      e.preventDefault();
      const err = $('.form-error', wrap);
      const type = $('#i-type', wrap).value; const c = $('#i-comp', wrap).value;
      const base = parseNum($('#i-base', wrap).value); const tgt = parseNum($('#i-target', wrap).value);
      const fromInput = (v) => v === null ? null : type === 'percent' ? v / 100 : v;
      // The boxes show percentages with one decimal. One that wasn't touched keeps its exact value (71.43% stays 71.43%).
      const value = (box, before) => (box.value === box.defaultValue && type === ind.type ? before : fromInput(parseNum(box.value)));
      let msg = '';
      const link = readLink();
      if (!$('#i-name', wrap).value.trim()) msg = 'Enter the indicator name.';
      else if (Number.isNaN(base) || (!link && Number.isNaN(tgt))) msg = 'Use numbers only for the baseline and target.';
      else if (link && link.factor !== undefined && !(link.factor > 0)) msg = 'Enter a percentage above 0, like 75.';
      else if (c === 'none' && !link && tgt === null) msg = 'Enter the annual target.';
      else if (c === 'ratio' && $('#i-num', wrap).value === $('#i-den', wrap).value) msg = 'Pick two different indicators for A and B.';
      if (msg) { err.textContent = msg; err.hidden = false; return; }
      const data = {
        ...(isNew ? {} : { id: ind.id }),
        name: $('#i-name', wrap).value.trim(),
        category: $('#i-cat', wrap).value, division: $('#i-div', wrap).value, type,
        parentId: $('#i-parent', wrap).value || null,
        computed: c === 'none' ? null : c === 'sum' ? { kind: 'sum' } : { kind: 'ratio', num: $('#i-num', wrap).value, den: $('#i-den', wrap).value },
        baseline: value($('#i-base', wrap), ind.baseline),
        target: c === 'none' && !link ? value($('#i-target', wrap), ind.target) : ind.target,
        targetFrom: link,
      };
      try {
        const saved = await api.saveIndicator(data);
        closeModal();
        const n = (saved.linked || []).length;
        toast(`${isNew ? 'Indicator added' : 'Changes saved'}${n ? `. ${plural(n, 'linked target')} updated too` : ''}`);
        App.refresh();
      }
      catch (ex) { err.textContent = ex.message; err.hidden = false; }
    });
  },
};
@endverbatim
</script>
