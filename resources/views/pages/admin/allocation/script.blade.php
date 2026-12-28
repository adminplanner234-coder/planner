{{-- Target allocation: the screen's code. It adds VIEWS['allocation'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
/* ---------------------------------------------------------------- */
VIEWS['allocation'] = {
  title: 'Target allocation',
  render(params) {
    const ctx = App.ctx;
    const view = ['monthly', 'people'].includes(params.view) ? params.view : 'edit';
    const list = Calc.ordered(ctx, Calc.reportable(ctx)).map((x) => x.ind);
    const off = list.filter((i) => Calc.breakdown(ctx, i).state !== 'ok').length;
    const views = UI.segmented('View', [
      { value: 'edit', label: `${icon('sliders', 15)}Edit one indicator` },
      { value: 'monthly', label: `${icon('table', 15)}Monthly breakdown` },
      { value: 'people', label: `${icon('users', 15)}Per-person breakdown` },
    ], view);
    const head = UI.pageHead('Target allocation',
      `Split each annual target between staff and months. The <strong>monthly sum variance</strong> is the breakdown added up minus the annual target, like the column in the Excel file: 0 means it adds up${off ? `, and ${plural(off, 'indicator')} ${off === 1 ? "doesn't" : "don't"} yet` : ''}.`);
    const person = view === 'people' ? this.accountsOf(ctx, params.person) : [];
    const body = view === 'edit' ? this.renderEditor(ctx, params, list) : person.length ? this.renderPerson(ctx, person, params) : this.renderSheet(ctx, params, view);
    return `${head}<div class="alloc-views" id="al-view">${views}</div>${body}`;
  },

  /* The monthly sum variance as a coloured number, or a dash when there's nothing to add up. */
  sumVar(ind, b) {
    if (b.variance === null) {
      const why = b.target === null && b.kind !== 'flat' && b.kind !== 'ratio' ? 'No annual target yet. Set it on the Indicators screen.' : b.kind === 'ratio' ? 'Worked out by dividing two targets, so there is nothing to add up.' : 'Percentages and levels are not added up, so there is nothing to balance.';
      return `<span class="muted" data-tip="${esc(why)}">—</span>`;
    }
    const cls = b.state === 'none' ? 'sv-under' : `sv-${b.state}`;
    const tip = b.state === 'ok' ? 'Adds up to the annual target' : b.state === 'over' ? `${fmtValue(ind, b.variance)} more than the annual target is assigned`
      : b.state === 'none' ? 'No one is assigned yet' : `${fmtValue(ind, -b.variance)} of the annual target isn't assigned yet`;
    return `<span class="sv ${cls}" data-tip="${esc(tip)}">${b.state === 'ok' ? icon('check', 13) : ''}${fmtVariance(ind, b.variance)}</span>`;
  },

  /* Two heading rows for the staff columns, like "Maria Santos" over "NC Tubigon | NC Ubay": the person on
     top, and each of their assigned areas underneath in its own column.
       before          headings on the left that span both rows
       note(u)         a second line under the area, or ''
       tool(u)         a button beside the area, or '' */
  staffHeadings(groups, { before, note = () => '', tool = () => '' }) {
    return `<thead><tr>${before}${groups.map((g) => `<th class="who" colspan="${g.accounts.length}" scope="colgroup"><span class="who-name">${UI.avatar(g.user, 24)}<span>${esc(g.user.name)}</span></span></th>`).join('')}</tr>
      <tr>${groups.map((g) => g.accounts.map((u, i) => `<th class="area ${i ? '' : 'who-first'}" scope="col"><span class="area-head">
        <span>${u.area ? esc(u.area) : '<span class="tone-warn">No area yet</span>'}${note(u) ? `<span class="muted block">${esc(note(u))}</span>` : ''}</span>${tool(u)}</span></th>`).join('')).join('')}</tr></thead>`;
  },

  renderEditor(ctx, params, list) {
    const bd = Object.fromEntries(list.map((i) => [i.id, Calc.breakdown(ctx, i)]));
    const sel = Calc.byId(ctx, params.ind) || list.find((i) => bd[i.id].state !== 'ok') || list[0];
    const issues = list.filter((i) => bd[i.id].state !== 'ok').length;
    const stateIcon = { ok: ['check', 'Adds up'], under: ['alert', 'Not fully assigned'], over: ['alert', 'More than the target is assigned'], none: ['dashed', 'No one assigned'] };
    return `
      <div class="alloc">
        <aside class="panel alloc-list">
          <label class="search">${icon('search', 16)}<input id="aq" type="search" placeholder="Find an indicator" aria-label="Find an indicator"></label>
          <div class="alloc-filter">${UI.select('adiv', divisionOptions(), 'all', 'aria-label="Division"')}
            <label class="check"><input type="checkbox" id="aissues"> Doesn't add up (${issues})</label></div>
          <ul id="alist">${list.map((i) => { const b = bd[i.id]; return `
            <li data-name="${esc(i.name.toLowerCase())}" data-div="${esc(i.division)}" data-state="${b.state}">
              <a href="${hashWith('allocation', { ind: i.id })}" class="${sel && i.id === sel.id ? 'is-on' : ''}" ${sel && i.id === sel.id ? 'aria-current="true"' : ''}>
                <span class="al-state st-${b.state}" title="${stateIcon[b.state][1]}">${icon(stateIcon[b.state][0], 14)}<span class="sr-only">${stateIcon[b.state][1]}</span></span>
                <span class="al-name">${esc(i.name)}<span class="muted">${esc(i.division)}</span></span>
                ${b.state === 'under' || b.state === 'over' ? `<span class="al-var sv-${b.state}">${fmtVariance(i, b.variance)}</span>` : ''}
              </a></li>`; }).join('')}
          </ul>
        </aside>
        <section class="panel alloc-editor" id="editor" data-ind="${sel ? sel.id : ''}"></section>
      </div>`;
  },

  /* The two sheet views: like "2027 Targets & Monthly Breakdown" and the "Per Person Breakdown" sheets. */
  sheetData(ctx, view, div) {
    const inds = Calc.ordered(ctx, ctx.indicators.filter((i) => div === 'all' || i.division === div));
    const rows = inds.map(({ ind, depth }) => ({ ind, depth, b: Calc.breakdown(ctx, ind) }));
    let staff = [];
    if (view === 'people') {
      const ids = new Set(ctx.users.filter((u) => u.role === 'employee' && u.active && (div === 'all' || u.division === div)).map((u) => u.id));
      rows.forEach((r) => { if (!r.ind.computed) Object.keys(r.b.perUser).forEach((u) => ids.add(u)); });
      staff = [...ids].map((id) => Calc.user(ctx, id)).filter(Boolean)
        .sort((a, b) => (div !== 'all' && a.division !== b.division ? (a.division === div ? -1 : 1) : 0) || a.division.localeCompare(b.division) || a.name.localeCompare(b.name) || personKey(a).localeCompare(personKey(b)) || a.area.localeCompare(b.area));
    }
    return { rows, staff };
  },

  /* All the accounts of the person an account belongs to, by assigned area. */
  accountsOf(ctx, userId) {
    const u = userId && Calc.user(ctx, userId);
    return u ? ctx.users.filter((x) => x.role === 'employee' && personKey(x) === personKey(u)).sort((a, b) => a.area.localeCompare(b.area)) : [];
  },

  personMenu(ctx, accounts = []) {
    const people = groupByPerson(ctx.users.filter((u) => u.role === 'employee').sort((a, b) => a.name.localeCompare(b.name) || personKey(a).localeCompare(personKey(b))));
    const now = accounts.length ? (people.find((g) => personKey(g.user) === personKey(accounts[0])) || {}).user : null;
    return `<label class="field-inline">Person ${UI.select('s-person', [{ value: '', label: 'Everyone' }, ...people.map((g) => ({ value: g.user.id, label: g.user.name }))], now ? now.id : '')}</label>`;
  },

  /* Per-person breakdown of one person: the areas they're assigned to and the targets allocated to them.
     All areas shows each area's annual share side by side; one area shows its targets month by month.
     Opened from the names on the Users screen. */
  renderPerson(ctx, accounts, params) {
    const p = accounts[0];
    const y = CONFIG.planYear;
    const only = accounts.length === 1 ? p : accounts.find((u) => u.id === params.area) || null;
    const areaName = (u) => `${u.area || 'No area yet'}${u.active ? '' : ' (turned off)'}`;
    const count = (u) => Calc.indicatorsForUser(ctx, u.id).length;
    const list = Calc.ordered(ctx, Calc.reportable(ctx).filter((ind) => (only ? [only] : accounts).some((u) => Calc.assignees(ctx, ind).includes(u.id))));
    const link = (ind) => `<a href="${hashWith('allocation', { ind: ind.id })}">${esc(ind.name.trim())}</a>`;
    let table;
    if (!list.length) {
      table = UI.empty('sliders', 'Nothing allocated yet', `${esc(p.name)} has no ${y} targets${only && accounts.length > 1 ? ` for ${esc(only.area)}` : ''} yet. Open an indicator and add them under Add staff.`,
        `<a class="btn btn-primary" href="${pageUrl('allocation')}">Edit one indicator</a>`);
    } else if (only) {
      // One area: target, accomplishment and variance for every month. The accomplishments are this account's approved reports.
      table = UI.monthlyTable(ctx, list, { userId: only.id }, { name: link });
    } else {
      // All areas: the same, for all of this person's areas together, then each area's share of the annual target.
      table = `${UI.monthlyTable(ctx, list, { userIds: accounts.map((u) => u.id) }, { name: link })}
        <p class="report-note">All ${plural(accounts.length, 'area')} together. Select an area above to see only that area. ${UI.monthlyNote}</p>
        <h3 class="sheet-sub">Each area's share of the annual target</h3>
        <div class="table-wrap sheet-wrap"><table class="table table-hover sheet person-table">
        <thead><tr><th class="sheet-name">Indicator</th><th class="num">Office target</th><th class="num q-col">Total</th>
          ${accounts.map((u) => `<th class="num"><a href="${hashWith('allocation', { view: 'people', person: p.id, area: u.id })}">${esc(areaName(u))}</a></th>`).join('')}</tr></thead>
        <tbody>${list.map(({ ind }) => {
          const shares = accounts.map((u) => (Calc.assignees(ctx, ind).includes(u.id) ? Calc.annualTarget(ctx, ind, { userId: u.id }) : null));
          const adds = Calc.isSum(ind) || ind.type === 'stock';
          return `<tr><th scope="row" class="sheet-name">${link(ind)}</th><td class="num muted">${fmtValue(ind, ind.target)}</td>
            <td class="num q-col strong">${adds ? fmtValue(ind, Math.round(shares.reduce((t, v) => t + (v || 0), 0) * 100) / 100) : '<span class="muted">—</span>'}</td>
            ${shares.map((v) => `<td class="num">${v === null ? '' : fmtValue(ind, v)}</td>`).join('')}</tr>`;
        }).join('')}</tbody></table></div>`;
    }
    return `
      <section class="panel sheet-panel">
        <div class="panel-head">
          <div class="person">${UI.avatar(p, 44)}<span><h2>${esc(p.name)}</h2><span class="muted small">${accounts.length === 1 ? `Assigned to ${esc(areaAndDivision({ ...p, area: areaName(p) }))}` : `${plural(accounts.length, 'assigned area')}, ${esc([...new Set(accounts.map((u) => u.division))].join(', '))}`}. ${plural(list.length, 'indicator')} in ${y}.</span></span></div>
          ${this.personMenu(ctx, accounts)}
        </div>
        ${accounts.length > 1 ? `<div id="p-area" class="p-area">${UI.segmented('Assigned area', [{ value: '', label: 'All areas' }, ...accounts.map((u) => ({ value: u.id, label: esc(areaName(u)), count: count(u) }))], only ? only.id : '')}</div>` : ''}
        ${table}
        ${list.length ? `<p class="report-note">${only ? `Monthly targets${only.area ? ` for ${esc(only.area)}` : ''} next to the accomplishments ${esc(p.name.split(' ')[0])} reported. ${UI.monthlyNote}`
          : 'Percentages and levels are the same target in every area, so they aren\'t added up.'} Select an indicator to change its allocation.</p>` : ''}
      </section>`;
  },

  renderSheet(ctx, params, view) {
    const div = params.div || (view === 'people' ? 'SDD' : 'all');
    const onlyOff = params.off === '1';
    const { rows, staff } = this.sheetData(ctx, view, div);
    const isOff = (b) => b.variance !== null && b.state !== 'ok';
    const counts = { ok: 0, off: 0, flat: 0, blank: 0 };
    rows.forEach((r) => {
      if (r.b.variance !== null) { if (isOff(r.b)) counts.off++; else counts.ok++; }
      else if (r.b.kind === 'flat' || r.b.kind === 'ratio') counts.flat++;
      else counts.blank++;
    });
    const shown = rows.filter((r) => !onlyOff || isOff(r.b));
    const y = CONFIG.planYear;
    const cell = (ind, v, cls = '') => `<td class="num ${cls}">${v === null || v === undefined ? '' : esc(fmtValue(ind, v))}</td>`;
    const nameCell = (ind, depth) => `<th scope="row" class="sheet-name" style="--depth:${depth}">
        ${ind.computed ? `<span>${esc(ind.name.trim())}</span> <span class="tag tag-sm" data-tip="Totalled automatically from its sub-indicators">Auto</span>`
          : `<a href="${hashWith('allocation', { ind: ind.id })}">${esc(ind.name.trim())}</a>`}${ind.targetFrom ? `<span class="linked-mark" data-tip="${esc(UI.targetRule(ctx, ind))}">${icon('link', 13)}</span>` : ''}</th>`;
    const spanNote = (r, n) => {
      const { ind, b } = r;
      if (b.kind === 'ratio') return `<td colspan="${n}" class="sheet-note">Worked out as A ÷ B</td>`;
      if (!b.assigned && b.kind !== 'sum') return `<td colspan="${n}" class="sheet-note text-warn">No one assigned yet</td>`;
      if (!b.assigned && !ind.computed) return `<td colspan="${n}" class="sheet-note text-warn">No one assigned yet</td>`;
      if (b.kind === 'flat') return `<td colspan="${n}" class="sheet-note">Not split by month. Everyone assigned works toward ${esc(fmtValue(ind, ind.target))}.</td>`;
      return null;
    };
    let table;
    if (view === 'monthly') {
      // The quarter totals and the variance come first, so they show without scrolling to the side.
      table = `<thead><tr><th class="sheet-name">Strategic objective / indicator</th>${QUARTERS.map((q) => `<th class="num q-col">${q.id} total</th>`).join('')}<th class="num sv-col">Monthly sum variance</th>
          <th>Division</th><th class="num">${y - 1} accomp.</th><th class="num">${y} annual target</th>${MONTHS.map((m) => `<th class="num">${m}</th>`).join('')}</tr></thead>
        <tbody>${shown.map((r) => {
          const { ind, depth, b } = r;
          const note = spanNote(r, 12);
          const months = note || b.months.map((v) => cell(ind, v)).join('');
          const quarters = b.kind === 'flat' || b.kind === 'ratio' || (!b.assigned && !ind.computed)
            ? b.quarters.map((v) => cell(ind, v, 'q-col muted')).join('')
            : b.quarters.map((v, k) => `<td class="num q-col" ${b.kind === 'stock' ? `data-tip="Level at the end of ${QUARTERS[k].id}"` : ''}>${v === null ? '' : esc(fmtValue(ind, v))}</td>`).join('');
          return `<tr class="${isOff(b) ? 'is-off' : ''}">${nameCell(ind, depth)}${quarters}<td class="num sv-col">${this.sumVar(ind, b)}</td><td>${esc(ind.division)}</td>${cell(ind, ind.baseline)}${cell(ind, ind.target, 'strong')}${months}</tr>`;
        }).join('')}</tbody>`;
    } else {
      const groups = groupByPerson(staff);
      const firsts = new Set(groups.map((g) => g.accounts[0].id));
      table = `${this.staffHeadings(groups, {
        before: `<th class="sheet-name" rowspan="2">Strategic objective / indicator</th><th class="num" rowspan="2">${y - 1} accomp.</th><th class="num" rowspan="2">${y} annual target</th>
          <th class="num q-col" rowspan="2">Total assigned</th><th class="num sv-col" rowspan="2">Monthly sum variance</th>`,
        note: (u) => (div !== 'all' && u.division !== div ? u.division : ''),
      })}
        <tbody>${shown.map((r) => {
          const { ind, depth, b } = r;
          const note = b.kind === 'ratio' ? spanNote(r, staff.length || 1) : null;
          const shares = note || (staff.length ? staff.map((u) => {
            const v = b.perUser[u.id];
            return `<td class="num ${b.kind === 'flat' ? 'muted' : ''} ${firsts.has(u.id) ? 'who-first' : ''}">${v === undefined || v === null ? '' : esc(fmtValue(ind, v))}</td>`;
          }).join('') : '<td></td>');
          const total = b.total === null ? '' : esc(fmtValue(ind, b.total));
          return `<tr class="${isOff(b) ? 'is-off' : ''}">${nameCell(ind, depth)}${cell(ind, ind.baseline)}${cell(ind, ind.target, 'strong')}<td class="num q-col">${total}</td><td class="num sv-col">${this.sumVar(ind, b)}</td>${shares}</tr>`;
        }).join('')}</tbody>`;
    }
    return `
      <section class="panel sheet-panel">
        <div class="panel-head sheet-controls">
          <div class="toolbar">
            <label class="field-inline">Division ${UI.select('s-div', divisionOptions(), div)}</label>
            ${view === 'people' ? this.personMenu(ctx) : ''}
            <label class="check"><input type="checkbox" id="s-off" ${onlyOff ? 'checked' : ''}> Only rows that don't add up</label>
          </div>
          <button type="button" class="btn btn-secondary" id="s-export">${icon('download', 16)}Export for Excel</button>
        </div>
        <p class="sheet-summary">
          <span class="sv sv-ok">${icon('check', 13)}${plural(counts.ok, 'row')} add${counts.ok === 1 ? 's' : ''} up</span>
          <span class="sv ${counts.off ? 'sv-under' : 'sv-ok'}">${plural(counts.off, 'row')} ${counts.off === 1 ? "doesn't" : "don't"}</span>
          ${counts.blank ? `<span class="text-warn">${plural(counts.blank, 'row')} without an annual target yet</span>` : ''}
          <span class="muted">${counts.flat} ${counts.flat === 1 ? 'percentage, level or ratio' : 'percentages, levels or ratios'} (nothing to add up)</span>
        </p>
        ${shown.length ? `<div class="table-wrap sheet-wrap"><table class="table sheet ${view === 'people' ? 'sheet-people' : 'sheet-monthly'}" id="sheet">${table}</table></div>`
          : UI.empty('check', 'Everything adds up', 'Every breakdown in this division matches its annual target.')}
        <p class="report-note">${view === 'monthly'
          ? 'Monthly targets are all assigned staff added together. Counts and amounts add up month by month; running totals show the level for each month, and a quarter shows its closing level, so the variance compares the December level with the target. Percentages and levels are the same every month and aren\'t added up (the Excel file added them, which is why it showed −100%).'
          : 'Each person\'s share of the annual target, with one column for each area assigned to them, as set on the Edit one indicator view. Running totals show the year-end level. The variance is the shares added up minus the annual target, so it always matches the Monthly breakdown.'}
          Select an indicator to change its breakdown.</p>
      </section>`;
  },

  mount(root, params) {
    const ctx = App.ctx;
    const view = ['monthly', 'people'].includes(params.view) ? params.view : 'edit';
    UI.bindSegmented($('#al-view', root), (v) => { App.go(hashWith('allocation', { view: v === 'edit' ? '' : v, ind: v === 'edit' ? params.ind : '' })); });
    if (view !== 'edit') { this.mountSheet(root, params, view); return; }
    this.mountEditor(root);
  },

  mountSheet(root, params, view) {
    const ctx = App.ctx;
    const person = $('#s-person', root);
    if (person) person.addEventListener('change', () => { App.go(hashWith('allocation', { view, div: person.value ? '' : params.div, person: person.value })); });
    const areas = $('#p-area', root);
    if (areas) UI.bindSegmented(areas, (area) => { App.go(hashWith('allocation', { view, person: params.person, area })); });
    if (!$('#s-div', root)) return; // one person: nothing else to set up
    const div = params.div || (view === 'people' ? 'SDD' : 'all');
    const go = (patch) => { App.go(hashWith('allocation', { view, div: params.div, off: params.off, ...patch })); };
    $('#s-div', root).addEventListener('change', (e) => go({ div: e.target.value }));
    $('#s-off', root).addEventListener('change', (e) => go({ off: e.target.checked ? '1' : '' }));
    $('#s-export', root).addEventListener('click', () => {
      const { rows, staff } = this.sheetData(ctx, view, div);
      const y = CONFIG.planYear;
      const raw = (ind, v) => v === null || v === undefined ? '' : ind.type === 'percent' ? Math.round(v * 1000) / 10 + '%' : Math.round(v * 100) / 100;
      const front = (ind, depth) => [ind.category, ind.division, '  '.repeat(depth) + ind.name.trim(), raw(ind, ind.baseline), raw(ind, ind.target)];
      const front0 = ['(PGS / OORC)', 'Division', 'Strategic Objective / Indicator', `${y - 1} Accomp`, `${y} Annual Target`];
      let out;
      if (view === 'monthly') {
        out = [[...front0, ...MONTHS, 'Q1 Total', 'Q2 Total', 'Q3 Total', 'Q4 Total', 'Monthly Sum Variance'],
          ...rows.map(({ ind, depth, b }) => [...front(ind, depth), ...b.months.map((v) => raw(ind, v)), ...b.quarters.map((v) => raw(ind, v)), b.variance === null ? 'n/a' : raw(ind, b.variance)])];
      } else {
        out = [[...front0, ...staff.map(accountLabel), 'Total Assigned', 'Monthly Sum Variance'],
          ...rows.map(({ ind, depth, b }) => [...front(ind, depth), ...staff.map((u) => raw(ind, b.perUser[u.id])), raw(ind, b.total), b.variance === null ? 'n/a' : raw(ind, b.variance)])];
      }
      const divName = div === 'all' ? 'All divisions' : div;
      downloadFile(`${y} Targets - ${view === 'monthly' ? 'Monthly Breakdown' : 'Per Person Breakdown'} - ${divName}.csv`, toCSV(out));
      toast(`Exported the ${view === 'monthly' ? 'monthly' : 'per-person'} breakdown`);
    });
  },

  mountEditor(root) {
    const ctx = App.ctx;
    const editor = $('#editor', root);
    const ind = Calc.byId(ctx, editor.dataset.ind);
    // list filters
    const applyList = () => {
      const q = $('#aq', root).value.trim().toLowerCase(); const d = $('#adiv', root).value; const only = $('#aissues', root).checked;
      $$('#alist li', root).forEach((li) => { li.hidden = !((!q || li.dataset.name.includes(q)) && (d === 'all' || li.dataset.div === d) && (!only || li.dataset.state !== 'ok')); });
    };
    $('#aq', root).addEventListener('input', applyList);
    $('#adiv', root).addEventListener('change', applyList);
    $('#aissues', root).addEventListener('change', applyList);
    const cur = $('#alist a.is-on', root); if (cur) cur.scrollIntoView({ block: 'nearest' });
    if (!ind) { editor.innerHTML = UI.empty('sliders', 'No indicators yet', 'Add indicators first, then allocate their targets here.'); return; }

    let state = JSON.parse(JSON.stringify(ctx.allocations[ind.id] || {}));
    let dirty = false;
    const isGrid = Calc.isSum(ind) || ind.type === 'stock';
    const isStock = ind.type === 'stock';
    const decimals = ind.type === 'amount' ? 2 : 0;
    const employees = ctx.users.filter((u) => u.role === 'employee' && u.active);
    const sortUsers = (ids) => ids.sort((a, b) => {
      const ua = Calc.user(ctx, a); const ub = Calc.user(ctx, b);
      return (ua.division === ind.division ? 0 : 1) - (ub.division === ind.division ? 0 : 1) || ua.name.localeCompare(ub.name)
        || personKey(ua).localeCompare(personKey(ub)) || ua.area.localeCompare(ub.area);
    });

    // Leaving with unsaved changes asks first.
    App.beforeLeave = () => !dirty || window.confirm('You have unsaved allocation changes. Leave without saving?');
    App.hasUnsaved = () => dirty; // closing or reloading the tab asks too

    const banner = () => {
      const b = Calc.breakdown(ctx, ind, state);
      if (b.state === 'none') return `<div class="balance st-none">${icon('dashed', 18)}<span>No one is assigned yet. Add staff below, then split the target.</span></div>`;
      if (ind.target === null || ind.target === undefined) return `<div class="balance st-none">${icon('dashed', 18)}<span>This indicator has no annual target yet${ind.targetFrom ? ', because the target it comes from isn\'t set' : ''}. Set it on the Indicators screen, then split it here.</span></div>`;
      if (!isGrid) return `<div class="balance st-ok">${icon('check', 18)}<span>Each assigned person is measured against ${fmtValue(ind, ind.target)}. Percentages and levels aren't added up, so there's no monthly sum variance.</span></div>`;
      const what = isStock ? `The year-end (December) level is ${fmtValue(ind, b.total)}` : `The months add up to ${fmtValue(ind, b.total)}`;
      const sv = `Monthly sum variance <strong class="sv sv-${b.state}">${fmtVariance(ind, b.variance)}</strong>`;
      if (b.state === 'ok') return `<div class="balance st-ok">${icon('check', 18)}<span>${sv}. ${what}, which matches the annual target.</span></div>`;
      return `<div class="balance st-${b.state}">${icon('alert', 18)}<span>${sv}. ${what} against a target of ${fmtValue(ind, b.target)}, so ${b.state === 'under' ? `${fmtValue(ind, -b.variance)} still needs to be assigned` : `${fmtValue(ind, b.variance)} more than the target is assigned`}.</span></div>`;
    };

    const rowTotal = (uid) => isStock ? Number(state[uid][11]) || 0 : state[uid].reduce((a, b) => a + (Number(b) || 0), 0);
    const colTotal = (m) => Object.keys(state).reduce((a, uid) => a + (Number(state[uid][m]) || 0), 0);
    const quarterStrip = () => {
      const b = Calc.breakdown(ctx, ind, state);
      return `<dl class="qstrip">
        ${QUARTERS.map((q, k) => `<div><dt>${q.id} ${isStock ? 'level' : 'total'}</dt><dd>${b.quarters[k] === null ? '—' : fmtValue(ind, b.quarters[k])}</dd></div>`).join('')}
        <div><dt>${isStock ? 'Year-end level' : 'Year total'}</dt><dd>${fmtValue(ind, b.total)}</dd></div>
        <div><dt>Annual target</dt><dd>${fmtValue(ind, ind.target)}</dd></div>
        <div class="qstrip-sv"><dt>Monthly sum variance</dt><dd>${this.sumVar(ind, b)}</dd></div>
      </dl>`;
    };

    const draw = () => {
      const ids = sortUsers(Object.keys(state));
      const groups = groupByPerson(ids.map((uid) => Calc.user(ctx, uid)));
      const firsts = new Set(groups.map((g) => g.accounts[0].id));
      const edge = (uid) => (firsts.has(uid) ? 'who-first' : '');
      const free = employees.filter((u) => !state[u.id]).sort((a, b) => a.name.localeCompare(b.name) || a.area.localeCompare(b.area));
      const addSel = free.length ? `<label class="field-inline">Add staff
        <select id="add-user"><option value="">Choose a name and assigned area</option>
          ${['own', 'other'].map((g) => {
            const group = free.filter((u) => (u.division === ind.division) === (g === 'own'));
            return group.length ? `<optgroup label="${g === 'own' ? esc(ind.division) : 'Other divisions'}">${group.map((u) => `<option value="${u.id}">${esc(accountLabel(u))}${g === 'other' ? ` (${esc(u.division)})` : ''}</option>`).join('')}</optgroup>` : '';
          }).join('')}
        </select></label>` : '';

      editor.innerHTML = `
        <div class="alloc-head">
          <div>
            <h2>${esc(ind.name)}</h2>
            <p class="muted">${esc(ind.division)}, ${esc(UI.typeLabel(ind))}. Annual target <strong>${fmtValue(ind, ind.target)}</strong>.</p>
            ${ind.targetFrom ? `<p class="muted small">${icon('link', 13)} ${esc(UI.targetRule(ctx, ind))}. Change it on the Indicators screen.</p>` : ''}
          </div>
        </div>
        <div id="balance">${banner()}</div>
        ${isGrid ? `
          ${isStock ? '<p class="field-help">For a running total, enter the level each person should reach by each month. December is the year-end level.</p>' : ''}
          ${ids.length ? `<div class="table-wrap grid-wrap"><table class="table grid-table">
            ${this.staffHeadings(groups, {
              before: `<th class="m-col" rowspan="2">Month</th><th class="num t-col" rowspan="2">${isStock ? 'Office level' : 'Month total'}</th>`,
              note: (u) => (u.division !== ind.division ? u.division : ''),
              tool: (u) => `<button type="button" class="icon-btn" data-remove="${u.id}" aria-label="Remove ${esc(accountLabel(u))}" data-tip="Remove ${esc(accountLabel(u))}">${icon('x', 15)}</button>`,
            })}
            <tbody>${MONTHS_LONG.map((mName, m) => `<tr>
              <th scope="row" class="m-col">${mName}</th>
              <td class="num t-col col-total" data-m="${m}">${fmtNum(colTotal(m), decimals)}</td>
              ${ids.map((uid) => `<td class="${edge(uid)}"><input type="text" inputmode="decimal" class="cell" data-uid="${uid}" data-m="${m}" value="${esc(state[uid][m])}" aria-label="${esc(accountLabel(Calc.user(ctx, uid)))}, ${mName}"></td>`).join('')}
            </tr>`).join('')}</tbody>
            <tfoot><tr><th scope="row" class="m-col">${isStock ? 'Year-end level' : 'Year total'}</th>
              <td class="num strong t-col" id="grand">${fmtNum(ids.reduce((a, uid) => a + rowTotal(uid), 0), decimals)}</td>
              ${ids.map((uid) => `<td class="num strong row-total ${edge(uid)}" data-uid="${uid}">${fmtNum(rowTotal(uid), decimals)}</td>`).join('')}</tr></tfoot>
          </table></div>
          <div id="qstrip">${quarterStrip()}</div>` : ''}
        ` : `
          <p class="field-help">${esc(INDICATOR_TYPES[ind.type].help)} Targets aren't split between people. Everyone assigned is measured against the same ${fmtValue(ind, ind.target)}.</p>
          <ul class="assignees">${ids.map((uid) => { const u = Calc.user(ctx, uid); return `<li>${UI.avatar(u, 28)}<span>${esc(accountLabel(u))}<span class="muted block">${esc(u.division)}</span></span><button type="button" class="icon-btn" data-remove="${uid}" aria-label="Remove ${esc(accountLabel(u))}">${icon('x', 16)}</button></li>`; }).join('')}</ul>
        `}
        <div class="alloc-actions">
          ${addSel}
          <div class="spacer"></div>
          ${isGrid ? `<button type="button" class="btn btn-ghost" id="clear" ${ids.length ? '' : 'disabled'}>Clear</button>
          <button type="button" class="btn btn-secondary" id="split" ${ids.length ? '' : 'disabled'}>${icon('sliders', 16)}Split evenly</button>` : ''}
          <button type="button" class="btn btn-primary" id="save">Save allocation</button>
        </div>`;
      bind();
    };

    const refreshTotals = () => {
      $$('.row-total', editor).forEach((td) => { td.textContent = fmtNum(rowTotal(td.dataset.uid), decimals); });
      $$('.col-total', editor).forEach((td) => { td.textContent = fmtNum(colTotal(Number(td.dataset.m)), decimals); });
      const g = $('#grand', editor); if (g) g.textContent = fmtNum(Object.keys(state).reduce((a, uid) => a + rowTotal(uid), 0), decimals);
      $('#balance', editor).innerHTML = banner();
      const q = $('#qstrip', editor); if (q) q.innerHTML = quarterStrip();
    };

    const bind = () => {
      $$('.cell', editor).forEach((inp) => inp.addEventListener('input', () => {
        const uid = inp.dataset.uid; const n = parseNum(inp.value);
        inp.classList.toggle('is-invalid', Number.isNaN(n) || n < 0);
        state[uid][Number(inp.dataset.m)] = Number.isNaN(n) || n === null ? 0 : n;
        dirty = true; refreshTotals();
      }));
      $$('[data-remove]', editor).forEach((b) => b.addEventListener('click', () => { delete state[b.dataset.remove]; dirty = true; draw(); }));
      const add = $('#add-user', editor);
      if (add) add.addEventListener('change', () => {
        if (!add.value) return;
        state[add.value] = isGrid ? Array(12).fill(0) : Array(12).fill(ind.target);
        dirty = true; draw();
      });
      const split = $('#split', editor);
      if (split) split.addEventListener('click', () => { state = splitTarget(ind, sortUsers(Object.keys(state))); dirty = true; draw(); });
      const clear = $('#clear', editor);
      if (clear) clear.addEventListener('click', () => { Object.keys(state).forEach((u) => { state[u] = Array(12).fill(0); }); dirty = true; draw(); });
      $('#save', editor).addEventListener('click', async () => {
        if ($('.cell.is-invalid', editor)) { toast('Fix the highlighted cells first. Use numbers of 0 or more.', 'error'); return; }
        const b = Calc.breakdown(ctx, ind, state);
        if (isGrid && (b.state === 'under' || b.state === 'over')) {
          const ok = await confirmDialog({ title: 'Save a breakdown that doesn\'t add up?', message: `The monthly sum variance is <strong>${esc(fmtVariance(ind, b.variance))}</strong>: ${b.state === 'under' ? `${esc(fmtValue(ind, -b.variance))} of the annual target isn't assigned yet` : `${esc(fmtValue(ind, b.variance))} more than the annual target is assigned`}. You can fix it later.`, confirmLabel: 'Save anyway' });
          if (!ok) return;
        }
        await api.saveAllocation(ind.id, state);
        dirty = false;
        toast('Allocation saved');
        App.refresh();
      });
    };
    draw();
  },
};
@endverbatim
</script>
