/* ==========================================================================
   components.js: building blocks shared by employee and admin screens
   (page header, stat strip, chips, pace bar, charts, indicator detail)
   ========================================================================== */

const UI = {
  pageHead(title, sub = '', actions = '') {
    return `<header class="page-head">
      <div class="page-head-text"><h1>${esc(title)}</h1>${sub ? `<p class="lede">${sub}</p>` : ''}</div>
      ${actions ? `<div class="page-head-actions">${actions}</div>` : ''}
    </header>`;
  },

  /* items: [{ label, value, note, href, tone }] */
  statStrip(items) {
    return `<div class="stats">${items.map((it) => {
      const inner = `<span class="stat-label">${esc(it.label)}</span>
        <span class="stat-value ${it.tone ? 'tone-' + it.tone : ''}">${it.value}</span>
        ${it.note ? `<span class="stat-note">${it.note}</span>` : ''}`;
      return it.href ? `<a class="stat stat-link" href="${it.href}">${inner}</a>` : `<div class="stat">${inner}</div>`;
    }).join('')}</div>`;
  },

  /* Variance with its sign, red when short of target and green when ahead. */
  /* How a worked-out target is calculated, in words: "75% of No. 2 Number of MSMEs assisted". */
  targetRule(ctx, ind) {
    const tf = ind.targetFrom;
    if (!tf) return '';
    const src = Calc.byId(ctx, tf.of);
    const name = (x) => x ? `No. ${x.no} ${x.name.trim()}` : 'a deleted indicator';
    if (tf.factorOf) {
      const f = Calc.byId(ctx, tf.factorOf);
      return `The target of ${name(src)} × the target of ${name(f)}${f ? ` (${fmtValue(f, f.target)})` : ''}`;
    }
    return `${fmtNum((Number(tf.factor) || 0) * 100, 2)}% of the target of ${name(src)}`;
  },

  variance(ind, v) {
    if (v === null || v === undefined || !Number.isFinite(v)) return '<span class="muted">—</span>';
    const r = Math.round(v * 1000) / 1000;
    const cls = r < 0 ? 'var-neg' : r > 0 ? 'var-pos' : 'var-zero';
    return `<span class="var ${cls}">${fmtVariance(ind, v)}</span>`;
  },

  /* A password box with a show/hide button, and optionally a Generate button (generate: 'icon' for a small one). */
  passwordField({ id, label, value = '', show = false, generate = false, autocomplete = 'current-password', required = false, placeholder = '' }) {
    return `<div class="field">
      <label for="${id}">${esc(label)}</label>
      <div class="pw-row">
        <span class="pw-wrap">
          <input id="${id}" type="${show ? 'text' : 'password'}" value="${esc(value)}" autocomplete="${autocomplete}" ${required ? 'required' : ''} ${placeholder ? `placeholder="${esc(placeholder)}"` : ''} spellcheck="false" autocapitalize="off">
          <button type="button" class="pw-toggle" aria-label="${show ? 'Hide password' : 'Show password'}" aria-pressed="${show}">${icon(show ? 'eye' : 'eyeOff', 18)}</button>
        </span>
        ${generate === 'icon' ? `<button type="button" class="icon-btn pw-generate" aria-label="Generate a password" data-tip="Generate a password">${icon('key', 17)}</button>`
          : generate ? `<button type="button" class="btn btn-secondary pw-generate">${icon('key', 16)}Generate</button>` : ''}
      </div>
    </div>`;
  },

  /* The sign-off block at the end of a printable report: [{ role: 'Prepared by', name: 'Juan' }, { role: 'Approved by' }] */
  signatures(signers) {
    return `<div class="signatures">${signers.map((s) => `<div class="sig">
      <span class="sig-role">${esc(s.role)}:</span><span class="sig-line"></span>
      <strong class="sig-name">${s.name ? esc(s.name) : '&nbsp;'}</strong><span class="sig-note">Signature over printed name</span>
      <span class="sig-date">Date: <span class="sig-blank"></span></span></div>`).join('')}</div>`;
  },

  statusChip(key) {
    const s = STATUS[key] || STATUS.nodata;
    return `<span class="chip chip-${s.tone}">${icon(s.icon, 14)}${s.label}</span>`;
  },

  subChip(key) {
    const s = SUB_STATUS[key] || SUB_STATUS.missing;
    return `<span class="chip chip-${s.tone}">${icon(s.icon, 14)}${s.label}</span>`;
  },

  typeLabel(ind) { return (INDICATOR_TYPES[ind.type] || {}).label || ind.type; },

  avatar(user, size = 32) {
    return `<span class="avatar" style="--size:${size}px" aria-hidden="true">${esc(initials(user ? user.name : '?'))}</span>`;
  },

  empty(iconName, title, text, action = '') {
    return `<div class="empty">${icon(iconName, 28)}<h3>${esc(title)}</h3><p>${text}</p>${action}</div>`;
  },

  /* The pace bar: the fill is what was accomplished, the tick is where the plan says
     you should be by now, and the full track is the annual target. */
  paceBar(ind, ev, throughLabel) {
    const isPct = ind.type === 'percent';
    const max = Math.max(isPct ? 1 : 0, ev.annual || 0, ev.actual || 0, ev.target || 0) || 1;
    const fill = ev.actual !== null ? Math.max(0, Math.min(100, (ev.actual / max) * 100)) : 0;
    const mark = ev.target !== null ? Math.max(0, Math.min(100, (ev.target / max) * 100)) : null;
    const tip = [
      `Accomplished: ${fmtValue(ind, ev.actual)}`,
      `Target through ${throughLabel}: ${fmtValue(ind, ev.target)}`,
      `Variance: ${fmtVariance(ind, ev.variance)}`,
      `Annual target: ${fmtValue(ind, ev.annual)}`,
      ev.pace !== null ? `Pace: ${fmtPct(ev.pace)} of plan` : 'No approved reports yet',
    ].join('\n');
    return `<div class="pace" tabindex="0" data-tip="${esc(tip)}" aria-label="${esc(tip.replace(/\n/g, '. '))}">
      <div class="pace-track">
        <div class="pace-fill" style="width:${fill}%"></div>
        ${mark !== null ? `<div class="pace-mark" style="left:${mark}%"></div>` : ''}
      </div>
      <span class="pace-num">${ev.pace !== null ? fmtPct(ev.pace) : '—'}</span>
    </div>`;
  },

  paceLegend(throughLabel) {
    return `<p class="pace-legend" aria-hidden="true">
      <span class="pl-fill"></span>Accomplished
      <span class="pl-mark"></span>Target through ${esc(throughLabel)}
      <span class="pl-track"></span>Annual target
      <span class="pl-note">Variance = accomplished − target through ${esc(throughLabel)}</span></p>`;
  },

  segmented(name, options, value) {
    return `<div class="segmented" role="radiogroup" aria-label="${esc(name)}">${options.map((o) =>
      `<button type="button" role="radio" aria-checked="${o.value === value}" class="seg ${o.value === value ? 'is-on' : ''}" data-value="${esc(o.value)}">${o.label}${o.count !== undefined ? `<span class="seg-count">${o.count}</span>` : ''}</button>`).join('')}</div>`;
  },

  /* onChange can return false to keep the button that was on (e.g. staying with unsaved changes). */
  bindSegmented(root, onChange) {
    const mark = (b) => $$('.seg', root).forEach((x) => { x.classList.toggle('is-on', x === b); x.setAttribute('aria-checked', x === b); });
    $$('.seg', root).forEach((b) => b.addEventListener('click', () => {
      const before = $('.seg.is-on', root);
      mark(b);
      if (onChange(b.dataset.value) === false) mark(before);
    }));
  },

  /* Keeps the tables inside root from scrolling sideways: one that's wider than its panel is drawn just
     small enough to fit, and at its normal size again when there's room. Phones are left alone, since a
     whole table would be too small to read there. */
  fitTables(root) {
    const fit = (wrap) => {
      const table = $('table', wrap);
      if (!table || !wrap.clientWidth) return;
      table.style.zoom = '';
      if (!matchMedia('(min-width: 721px)').matches) return;
      const pad = getComputedStyle(wrap);
      const room = wrap.clientWidth - parseFloat(pad.paddingLeft) - parseFloat(pad.paddingRight);
      if (table.offsetWidth > room) table.style.zoom = Math.floor((room / table.offsetWidth) * 1000) / 1000;
    };
    // Fits again when the window, the side menu or the scrollbar on the right changes the room there is
    const watcher = new ResizeObserver((entries) => requestAnimationFrame(() => entries.forEach((e) => fit(e.target))));
    const wraps = $$('.table-wrap:not(.ta-steps)', root); // those show a few months at a time instead
    wraps.forEach((wrap) => { fit(wrap); watcher.observe(wrap); });
    document.fonts.ready.then(() => wraps.forEach(fit));
  },

  /* The arrows above a month-by-month table (monthlyTable with steps). The columns are spread so that whole
     months fill the room beside the indicator and the year, and each arrow shows the next ones. */
  fitMonths(root) {
    $$('.ta-steps', root).forEach((wrap) => {
      const table = $('.ta-table', wrap);
      const tools = wrap.previousElementSibling;
      const heads = $$('.ta-group-head', table); // the year, then January to December
      const sizes = ['--ta-t', '--ta-a', '--ta-v'];
      let first = 0; // the group at the left, which stays there when the room changes

      // Narrow windows only pin the indicator, so there the year moves with the months.
      const isPinned = (th) => getComputedStyle(th).position === 'sticky';
      const moving = () => heads.filter((th) => !isPinned(th));
      const pinned = () => heads.filter(isPinned).reduce((w, th) => w + th.offsetWidth, $('thead .sheet-name', table).offsetWidth);
      const left = (th) => th.offsetLeft - pinned();
      const inView = () => moving().filter((th) => left(th) >= wrap.scrollLeft - 2 && left(th) + th.offsetWidth <= wrap.scrollLeft + wrap.clientWidth - pinned() + 2);

      const label = () => {
        const names = inView().map((th) => th.textContent.trim());
        $('.ta-range', tools).textContent = names.length > 1 ? `${names[0]} to ${names[names.length - 1]}` : names[0] || '';
        $('[data-ta-step="-1"]', tools).disabled = wrap.scrollLeft <= 2;
        $('[data-ta-step="1"]', tools).disabled = wrap.scrollLeft + wrap.clientWidth >= wrap.scrollWidth - 2;
      };
      const go = (index) => {
        const groups = moving();
        first = Math.max(0, Math.min(index, groups.length - 1));
        wrap.scrollLeft = left(groups[first]);
        label();
      };
      const fit = () => {
        if (!wrap.clientWidth) return; // hidden for now: it fits when it's shown
        sizes.forEach((v) => table.style.removeProperty(v));
        if (matchMedia('(min-width: 721px)').matches) {
          // The year is as wide as a month, so together they share the room beside the indicator.
          const least = $$('tr:nth-child(2) th', table.tHead).slice(0, 3).map((th) => parseFloat(getComputedStyle(th).minWidth));
          const group = least[0] + least[1] + (UI.showVariance ? least[2] : 0);
          const room = wrap.clientWidth - $('thead .sheet-name', table).offsetWidth;
          const grow = room / (Math.max(1, Math.floor(room / group)) * group);
          if (grow > 1) sizes.forEach((v, i) => table.style.setProperty(v, `${Math.floor(least[i] * grow * 100) / 100}px`));
        }
        go(first);
      };

      $$('[data-ta-step]', tools).forEach((b) => b.addEventListener('click', () => go(first + Number(b.dataset.taStep) * Math.max(1, inView().length))));
      wrap.addEventListener('scroll', () => {
        // Also moved by swiping, or by the keyboard when it reaches a link further on
        const at = moving().findIndex((th) => left(th) >= wrap.scrollLeft - 2);
        if (at >= 0) first = at;
        label();
      }, { passive: true });
      // Fits again when the window, the side menu or Show variance changes the room there is
      new ResizeObserver(() => requestAnimationFrame(fit)).observe(wrap);
      $('[data-ta-var]', tools).addEventListener('change', () => requestAnimationFrame(fit));
      fit();
      document.fonts.ready.then(fit);
    });
  },

  /* The Month / Year filter above a list of accomplishments.
     modes:  the buttons, e.g. [{ value: 'month', label: 'Month' }, { value: 'year', label: 'Year' }]
     months: the months to choose from in Month, or null when the page has its own month picker
     The Year menu lists the plan years, and switches the whole tracker to the one picked, like the menu at the top. */
  periodFilter(ctx, { modes, mode, month = 0, months = null }) {
    const years = ctx.years.filter((y) => y.status !== 'none').map((y) => ({ value: y.year, label: String(y.year) }));
    return `<div class="period-filter" id="period-filter">
      ${UI.segmented('Show by month or year', modes, mode)}
      ${months ? `<label class="field-inline" id="pf-month-wrap" ${mode === 'month' ? '' : 'hidden'}>Month ${UI.select('pf-month', months, month)}</label>` : ''}
      <label class="field-inline">Year ${UI.select('pf-year', years, ctx.year)}</label>
    </div>`;
  },

  bindPeriodFilter(root, { onMode, onMonth }) {
    const box = $('#period-filter', root);
    if (!box) return;
    UI.bindSegmented(box, (mode) => { const m = $('#pf-month-wrap', box); if (m) m.hidden = mode !== 'month'; return onMode(mode); });
    const m = $('#pf-month', box); if (m) m.addEventListener('change', () => onMonth(Number(m.value)));
    $('#pf-year', box).addEventListener('change', async (e) => {
      if (App.beforeLeave && !App.beforeLeave()) { e.target.value = String(App.ctx.year); return; }
      try { await api.setYear(Number(e.target.value)); }
      catch (ex) { e.target.value = String(App.ctx.year); throw ex; } // back to the year still showing
      toast(`Now viewing the ${e.target.value} plan`);
      App.render({ quiet: true }); // stays at the same place on the page
    });
  },

  /* The Year layout: indicator, total, then January to December.
     rows: [{ name, total, months: [12 cells], depth, attrs }], all HTML. monthHead(label, m) can turn a heading into a link. */
  yearTable(rows, { monthHead = (label) => label } = {}) {
    return `<div class="table-wrap sheet-wrap"><table class="table table-hover sheet year-table">
      <thead><tr><th class="sheet-name">Indicator</th><th class="num yt-total">Total</th>${MONTHS.map((label, m) => `<th class="num">${monthHead(label, m)}</th>`).join('')}</tr></thead>
      <tbody>${rows.map((r) => `<tr ${r.attrs || ''}><th scope="row" class="sheet-name" style="--depth:${r.depth || 0}">${r.name}</th><td class="num yt-total">${r.total}</td>${r.months.map((c) => `<td class="num">${c}</td>`).join('')}</tr>`).join('')}</tbody>
    </table></div>`;
  },
  yearNote: 'Total adds up counts and amounts. For percentages it shows the average, and for running totals and levels the latest month.',

  /* Target and accomplishment side by side for the year and for every month, one row per indicator, for one
     scope: an account { userId }, one person's areas { userIds }, a division or the whole office.
       Indicator | Annual: Target, Accomplished | Jan: Target, Accomplished | Feb: ... | Dec: ...
     Target        the targets from Target allocation (the annual target for the year).
     Accomplished  approved reports only, from the employees' monthly reports; for the year, everything approved so far.
                   A clock marks reports waiting for approval: they don't count until they're approved.
     "Show variance" adds a Variance column to the year and to each month (accomplished − target). The year's
     variance compares what's approved so far with the target for the same months. Months that haven't started
     show only the target.
     rows: [{ ind, depth }]. Options:
       name(ind)            what the indicator cell shows (default: its name)
       attrs(ind)           attributes for the indicator's row, for filters
       monthHead(label, m)  a month heading
       cellLink(ind, m)     where an accomplishment links to, or ''
       steps                arrows to move through the months, instead of a scrollbar below the table (UI.fitMonths) */
  showVariance: kept.get('variance', false), // the "Show variance" box, kept while the tracker is open
  monthlyTable(ctx, rows, scope, opts = {}) {
    const { name = (ind) => UI.indName(ind, 0), attrs = () => '', monthHead = (label) => label, cellLink = () => '', steps = false } = opts;
    const started = Math.min(currentMonthIndex(), 11); // the last month that has started (-1 before January)
    const ended = lastClosedMonth();
    const nowM = currentMonthIndex() >= 0 && currentMonthIndex() <= 11 ? currentMonthIndex() : -1;
    const span = UI.showVariance ? 3 : 2;
    const dash = (tip) => `<span class="muted" ${tip ? `data-tip="${esc(tip)}"` : ''}>—</span>`;
    const clock = (n) => `<span class="ta-wait" data-tip="${esc(`${plural(n, 'report')} waiting for approval. ${n === 1 ? 'It counts' : 'They count'} once approved.`)}">${icon('clock', 13)}<span class="sr-only">${plural(n, 'report')} waiting for approval</span></span>`;
    // cls: m-first starts a group (a line on its left), m-alt shades every other month so the pairs are easy to follow.
    const grp = (m) => (m % 2 ? 'm-alt' : '');
    const body = rows.map(({ ind, depth }) => {
      let waitingAll = 0;
      const months = MONTHS.map((_, m) => {
        const target = Calc.monthTarget(ctx, ind, scope, m);
        const future = m > started;
        const tCell = `<td class="num ta-t m-first ${grp(m)} ${future ? 'is-future' : ''}">${target === null ? '' : esc(fmtValue(ind, target))}</td>`;
        if (future) return `${tCell}<td class="num ta-a ${grp(m)}"></td><td class="num ta-v ${grp(m)}"></td>`;
        const actual = Calc.actualRange(ctx, ind, scope, m, m);
        const waiting = Calc.waitingIn(ctx, ind, scope, m);
        waitingAll += waiting;
        let cell = actual !== null ? esc(fmtValue(ind, actual)) : dash(waiting ? '' : m <= ended ? 'No approved report' : `${MONTHS_LONG[m]} is still in progress`);
        if (waiting) cell = `${clock(waiting)}${cell}`;
        const href = cellLink(ind, m);
        const vTip = actual !== null && target !== null ? `${MONTHS_LONG[m]}: ${fmtValue(ind, actual)} accomplished against a target of ${fmtValue(ind, target)}` : '';
        return `${tCell}<td class="num ta-a ${grp(m)}" ${vTip ? `data-tip="${esc(vTip)}"` : ''}>${href ? `<a class="ta-link" href="${href}">${cell}</a>` : cell}</td>
          <td class="num ta-v ${grp(m)}">${actual !== null && target !== null ? UI.variance(ind, actual - target) : m <= ended && !waiting ? dash() : ''}</td>`;
      }).join('');
      const annual = Calc.annualTarget(ctx, ind, scope);
      const sofar = Calc.toDate(ctx, ind, scope);
      const through = sofar.through > 0 ? `${MONTHS[0]} to ${MONTHS[sofar.through]}` : MONTHS[0];
      const vTip = sofar.variance === null ? '' : `Accomplished so far minus the target for ${through} (${fmtValue(ind, sofar.target)})`;
      return `<tr class="ta-row" ${attrs(ind)}>
        <th scope="row" class="sheet-name" style="--depth:${depth || 0}">${name(ind)}</th>
        <td class="num ta-t ta-year ta-year-first">${annual === null ? '' : esc(fmtValue(ind, annual))}</td>
        <td class="num ta-a ta-year" data-tip="Approved so far this year">${waitingAll ? clock(waitingAll) : ''}${sofar.actual === null ? dash() : esc(fmtValue(ind, sofar.actual))}</td>
        <td class="num ta-v ta-year" ${vTip ? `data-tip="${esc(vTip)}"` : ''}>${UI.variance(ind, sofar.variance)}</td>
        ${months}</tr>`;
    }).join('');
    const sub = (alt = '', first = 'm-first', year = '') => `<th class="num ta-t ${first} ${alt} ${year}">Target</th><th class="num ta-a ${alt} ${year}">Accomplished</th><th class="num ta-v ${alt} ${year}">${year ? 'Variance to date' : 'Variance'}</th>`;
    const nav = `<div class="ta-nav" role="group" aria-label="Months shown">
        <button type="button" class="icon-btn" data-ta-step="-1" aria-label="Earlier months">${icon('chevron', 16)}</button>
        <span class="ta-range" aria-live="polite"></span>
        <button type="button" class="icon-btn" data-ta-step="1" aria-label="Later months">${icon('chevron', 16)}</button></div>`;
    return `<div class="ta-tools">${steps ? nav : ''}<label class="check"><input type="checkbox" data-ta-var ${UI.showVariance ? 'checked' : ''}> Show variance</label></div>
      <div class="table-wrap sheet-wrap ${steps ? 'ta-steps' : ''}"><table class="table sheet ta-table ${UI.showVariance ? 'show-var' : ''}">
      <thead>
        <tr><th class="sheet-name" rowspan="2" scope="col">Indicator</th>
          <th class="ta-group-head ta-year ta-year-first" colspan="${span}" data-span scope="colgroup">Annual</th>
          ${MONTHS.map((label, m) => `<th class="ta-group-head m-first ${grp(m)} ${m === nowM ? 'is-now' : ''}" colspan="${span}" data-span scope="colgroup">${monthHead(label, m)}</th>`).join('')}</tr>
        <tr>${sub('', 'ta-year-first', 'ta-year')}${MONTHS.map((_, m) => sub(grp(m))).join('')}</tr>
      </thead>
      <tbody>${body}</tbody>
    </table></div>`;
  },
  monthlyNote: 'Accomplished counts approved reports only; a clock marks reports waiting for approval. The annual accomplishment is everything approved so far: counts and amounts are added up, percentages averaged, and running totals and levels show the latest month. Tick Show variance to see accomplished minus target; the annual variance compares the year so far with the target for the same months.',

  select(id, options, value, attrs = '') {
    return `<select id="${id}" ${attrs}>${options.map((o) => {
      const v = typeof o === 'object' ? o.value : o; const l = typeof o === 'object' ? o.label : o;
      return `<option value="${esc(v)}" ${String(v) === String(value) ? 'selected' : ''}>${esc(l)}</option>`;
    }).join('')}</select>`;
  },

  /* A dropdown with a search box, for long lists. options: [{ value, label, hint }].
     Put the HTML in the page, then call bindCombo to make it work.
     addNew (optional) tidies up what was typed, so it can be picked even when it isn't in the list; newHint is the note beside it. */
  combo({ id, label, value, valueLabel, placeholder, searchLabel }) {
    return `<div class="field" id="${id}-field"><span id="${id}-label">${esc(label)}</span>
      <div class="combo" id="${id}">
        <button type="button" class="combo-btn ${value ? '' : 'is-empty'}" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="${id}-label ${id}-text"><span id="${id}-text">${esc(value ? valueLabel : placeholder)}</span>${icon('chevron', 16)}</button>
        <div class="combo-panel" hidden>
          <div class="combo-head"><span>${esc(label)}</span><button type="button" class="icon-btn combo-x" aria-label="Close the list">${icon('x', 16)}</button></div>
          <div class="combo-search"><input type="search" class="combo-q" role="combobox" aria-expanded="true" aria-autocomplete="list" aria-controls="${id}-list" aria-label="${esc(searchLabel)}" placeholder="${esc(searchLabel)}" autocomplete="off" spellcheck="false"></div>
          <ul class="combo-list" id="${id}-list" role="listbox" aria-labelledby="${id}-label"></ul>
          <p class="combo-none" hidden>Nothing matches. Try another word or code.</p>
        </div>
      </div></div>`;
  },

  bindCombo(box, options, value, onPick, { addNew = null, newHint = 'Add to the list' } = {}) {
    const btn = $('.combo-btn', box); const panel = $('.combo-panel', box); const q = $('.combo-q', box); const ul = $('.combo-list', box);
    let shown = []; let active = 0;
    const mark = () => {
      $$('li', ul).forEach((li, i) => li.classList.toggle('is-active', i === active));
      const li = ul.children[active];
      if (li) { q.setAttribute('aria-activedescendant', li.id); li.scrollIntoView({ block: 'nearest' }); } else q.removeAttribute('aria-activedescendant');
    };
    const draw = () => {
      const words = q.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
      shown = options.filter((o) => { const hay = `${o.label} ${o.hint || ''}`.toLowerCase(); return words.every((w) => hay.includes(w)); });
      const typed = addNew ? addNew(q.value) : '';
      if (typed && !options.some((o) => o.label.toLowerCase() === typed.toLowerCase())) shown.push({ value: typed, label: typed, hint: newHint });
      ul.innerHTML = shown.map((o, i) => `<li role="option" id="${ul.id}-${i}" data-i="${i}" aria-selected="${o.value === value}"><span>${esc(o.label)}</span><span>${esc(o.hint || '')}</span></li>`).join('');
      ul.hidden = !shown.length; $('.combo-none', box).hidden = !!shown.length;
      active = Math.max(0, words.length ? 0 : shown.findIndex((o) => o.value === value));
      mark();
    };
    const close = (refocus) => { if (panel.hidden) return; panel.hidden = true; btn.setAttribute('aria-expanded', 'false'); if (refocus) btn.focus(); };
    const open = () => { q.value = ''; panel.hidden = false; btn.setAttribute('aria-expanded', 'true'); draw(); q.focus({ preventScroll: true }); panel.scrollIntoView({ block: 'nearest' }); };
    const pick = (o) => {
      if (!o) return;
      value = o.value;
      $('.combo-btn > span', box).textContent = o.label; btn.classList.remove('is-empty');
      close(true); onPick(o);
    };
    btn.addEventListener('click', () => (panel.hidden ? open() : close(true)));
    btn.addEventListener('keydown', (e) => { if (e.key === 'ArrowDown' && panel.hidden) { e.preventDefault(); open(); } });
    $('.combo-x', box).addEventListener('click', () => close(true));
    q.addEventListener('input', draw);
    panel.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(true); return; } // closes the list, not the popup it's in
      if (e.target !== q) return;
      if (e.key === 'Enter') { e.preventDefault(); pick(shown[active]); }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (shown.length) { active = (active + (e.key === 'ArrowDown' ? 1 : -1) + shown.length) % shown.length; mark(); }
      }
    });
    ul.addEventListener('mousedown', (e) => e.preventDefault()); // keeps the search box focused while picking
    ul.addEventListener('click', (e) => { const li = e.target.closest('li'); if (li) pick(shown[Number(li.dataset.i)]); });
    box.addEventListener('focusout', (e) => { if (!box.contains(e.relatedTarget)) close(false); });
  },

  /* An activity's budget as a dropdown: the total, which opens to each expense with its amount and fund source. */
  budgetDrop(lines) {
    if (!lines.length) return '<span class="muted">None</span>';
    return `<details class="bud-drop"><summary>${fmtPeso(ActivityBudget.total(lines))}${icon('chevron', 16)}</summary>
      <div class="bud-lines" role="table" aria-label="Budget by expense">
        <div role="row" class="bud-lines-head"><span role="columnheader">Type of expense</span><span role="columnheader">Amount</span><span role="columnheader">Fund source</span></div>
        ${lines.map((b) => `<div role="row"><span role="cell">${b.uacs ? esc(b.expense) : '<span class="tone-warn">Not chosen yet</span>'}</span><span role="cell">${fmtPeso(b.amount)}</span><span role="cell">${b.source ? esc(b.source) : '<span class="tone-warn">Not set yet</span>'}</span></div>`).join('')}
      </div></details>`;
  },

  /* Every fund source of an activity, one under the other. */
  sourceList(a) {
    const list = ActivityBudget.sources(a);
    return list.length ? list.map((x) => `<span class="src" title="${esc(x)}">${esc(x)}</span>`).join('') : '<span class="muted">None</span>';
  },

  indName(ind, depth = 0) {
    return `<span class="ind-name" style="--depth:${depth}">${esc(ind.name)}${ind.computed ? ` <span class="tag" title="Totalled automatically">Auto</span>` : ''}</span>`;
  },

  /* ---------------- Proof files ---------------- */

  /* A list of attachments; each one opens in the viewer. */
  fileList(atts) {
    return `<ul class="file-list">${atts.map((f, i) => `
      <li><button type="button" class="file-open" data-file="${i}" aria-label="View ${esc(f.name)}${f.description ? `: ${esc(f.description)}` : ''}">
        ${icon(fileKind(f.type, f.name) === 'Image' ? 'eye' : 'file', 16)}
        <span class="file-text">
          <span class="file-name">${esc(f.name)}</span>
          ${f.description ? `<span class="file-desc">${esc(f.description)}</span>` : ''}
        </span>
        <span class="muted">${fileSize(f.size || 0)}</span>
        <span class="file-view">View</span>
      </button></li>`).join('')}</ul>`;
  },

  /* One file in the Proof column of the report form. Editable rows get
     buttons to change the description and to remove the file. */
  entryFile(f, i, editable) {
    return `<li><button type="button" class="fname" data-view="${i}" title="View ${esc(f.name)}">${icon('file', 14)}<span>${esc(f.name)}</span></button>${editable
      ? `<button type="button" class="ed" data-edit-desc="${i}" title="${f.description ? 'Edit description' : 'Add a description'}" aria-label="${f.description ? 'Edit the description of' : 'Add a description to'} ${esc(f.name)}">${icon('edit', 12)}</button><button type="button" class="x" data-rm="${i}" aria-label="Remove ${esc(f.name)}">${icon('x', 12)}</button>`
      : ''}${f.description ? `<span class="fdesc" title="${esc(f.description)}">${esc(f.description)}</span>` : ''}</li>`;
  },

  /* Asks for an optional description of each proof file before it's attached
     (or of one attached file, with editing: true). items: [{ name, size, type, description }].
     Resolves to the descriptions in the same order, or null if cancelled. */
  describeFiles(items, { editing = false } = {}) {
    return new Promise((resolve) => {
      let answered = false;
      const many = items.length > 1;
      const wrap = openModal({
        title: editing ? 'Proof description' : many ? `Attach ${items.length} files` : 'Attach proof',
        size: 'md',
        stack: true,
        body: `<form id="desc-form" class="form" novalidate>
          <p class="muted">Say briefly what ${many ? 'each file shows' : 'the file shows'}, so the admin knows what they're looking at.</p>
          <ul class="desc-list">${items.map((f) => `
            <li>
              <div class="desc-file">${icon(fileKind(f.type, f.name) === 'Image' ? 'eye' : 'file', 16)}<span class="file-name">${esc(f.name)}</span><span class="muted">${fileSize(f.size || 0)}</span></div>
              <label class="field"><span>Description (optional)${many ? `<span class="sr-only"> for ${esc(f.name)}</span>` : ''}</span>
                <input type="text" class="desc-input" maxlength="${MAX_FILE_DESC}" value="${esc(f.description || '')}" placeholder="Example: Attendance sheet for the April 18 MSME training"></label>
            </li>`).join('')}</ul>
        </form>`,
        footer: `<button type="button" class="btn btn-ghost" data-close>Cancel</button>
          <button type="submit" form="desc-form" class="btn btn-primary">${editing ? 'Save description' : `${icon('clip', 16)}${many ? `Attach ${items.length} files` : 'Attach file'}`}</button>`,
        onClose: () => { if (!answered) resolve(null); },
      });
      $('#desc-form', wrap).addEventListener('submit', (e) => {
        e.preventDefault();
        answered = true;
        const out = $$('.desc-input', wrap).map((inp) => inp.value.trim().slice(0, MAX_FILE_DESC));
        closeModal();
        resolve(out);
      });
    });
  },

  bindFileList(root, atts) {
    $$('[data-file]', root).forEach((b) => b.addEventListener('click', () => UI.openAttachment(atts[Number(b.dataset.file)])));
  },

  /* A popup listing a report's files (used where only a count fits). */
  showAttachments(atts, title) {
    const wrap = openModal({
      title, size: 'md',
      body: atts.length ? UI.fileList(atts) : '<p class="muted">No proof attached.</p>',
      footer: '<button type="button" class="btn btn-primary" data-close>Close</button>',
    });
    UI.bindFileList(wrap, atts);
  },

  /* Opens one attachment on top of whatever is open.
     Images and PDFs show inside the page; other files can be downloaded. */
  async openAttachment(att) {
    const blob = att.id ? await api.getFile(att.id) : null;
    const type = (blob && blob.type) || att.type || '';
    const kind = fileKind(type, att.name);
    const url = blob ? URL.createObjectURL(blob) : null;
    let body;
    if (!blob) {
      body = `<div class="viewer-empty">${icon('file', 36)}
        <h3>${att.sample ? 'This is a sample file' : 'This file couldn\'t be found'}</h3>
        <p>${att.sample
          ? 'It comes with the demo data, so there is no real file behind it. Files that staff attach open here.'
          : 'It may have been removed from the server. Ask the person who attached it to attach it again.'}</p></div>`;
    } else if (kind === 'Image') {
      body = `<div class="viewer-stage"><img class="viewer-img" src="${url}" alt="${esc(att.name)}"></div>`;
    } else if (kind === 'PDF' || /^text\//.test(type)) {
      body = `<iframe class="viewer-frame" src="${url}" title="${esc(att.name)}"></iframe>`;
    } else {
      body = `<div class="viewer-empty">${icon('file', 36)}<h3>No preview for this kind of file</h3>
        <p>Browsers can't show ${esc(kind.toLowerCase())}s inside the page. Download it to open it on your computer.</p></div>`;
    }
    openModal({
      title: att.name,
      size: 'xl',
      stack: true,
      body: `<p class="viewer-meta muted">${esc(kind)}, ${fileSize(att.size || (blob && blob.size) || 0)}</p>${att.description ? `<p class="viewer-desc">${esc(att.description)}</p>` : ''}${body}`,
      footer: `${url ? `<a class="btn btn-secondary" href="${url}" download="${esc(att.name)}">${icon('download', 16)}Download</a>
        <a class="btn btn-secondary" href="${url}" target="_blank" rel="noopener">Open in new tab</a>` : ''}
        <button type="button" class="btn btn-primary" data-close>Close</button>`,
      onClose: () => { if (url) setTimeout(() => URL.revokeObjectURL(url), 60000); },
    });
  },

  /* ---------------- Charts ---------------- */

  /* Column chart of rates (0..1) per month. data: [{ label, value|null, tip }] */
  rateColumns(data, { highlight } = {}) {
    const ticks = [1, 0.5, 0];
    return `<div class="colchart" role="img" aria-label="Reports received by month">
      <div class="colchart-axis">${ticks.map((t) => `<span>${t * 100}%</span>`).join('')}</div>
      <div class="colchart-plot">
        ${ticks.map((t) => `<div class="gridline" style="bottom:${t * 100}%"></div>`).join('')}
        <div class="colchart-cols">${data.map((d, i) => `
          <div class="col ${d.value === null ? 'is-empty' : ''}" ${d.tip ? `data-tip="${esc(d.tip)}" tabindex="0"` : ''}>
            ${d.value !== null ? `<div class="col-bar" style="height:${Math.max(1.5, d.value * 100)}%"></div>` : ''}
            ${i === highlight && d.value !== null ? `<span class="col-val" style="bottom:${d.value * 100}%">${fmtPct(d.value)}</span>` : ''}
          </div>`).join('')}
        </div>
      </div>
      <div class="colchart-labels">${data.map((d) => `<span>${esc(d.label)}</span>`).join('')}</div>
    </div>`;
  },

  /* Horizontal bars of pace per group, with a 100% plan line. rows: [{ label, value, tip, key }] */
  paceRows(rows) {
    const max = Math.max(1.2, ...rows.map((r) => r.value || 0));
    const planAt = (1 / max) * 100;
    return `<div class="hbars">${rows.map((r) => `
      <button type="button" class="hbar" data-key="${esc(r.key)}" data-tip="${esc(r.tip)}">
        <span class="hbar-label">${esc(r.label)}</span>
        <span class="hbar-track">
          ${r.value !== null ? `<span class="hbar-fill" style="width:${(Math.min(r.value, max) / max) * 100}%"></span>` : ''}
          <span class="hbar-plan" style="left:${planAt}%"></span>
        </span>
        <span class="hbar-val">${r.value !== null ? fmtPct(r.value) : '—'}</span>
      </button>`).join('')}
      <div class="hbar-foot"><span class="hbar-label"></span><span class="hbar-axis"><span style="left:${planAt}%">Plan</span></span><span></span></div>
    </div>`;
  },

  /* One stacked bar of indicator status counts, with a legend that names each part. */
  statusStack(counts) {
    const order = ['on', 'risk', 'behind', 'nodata', ...(counts.notarget ? ['notarget'] : [])];
    const total = order.reduce((a, k) => a + (counts[k] || 0), 0) || 1;
    return `<div class="stack" role="img" aria-label="${esc(order.map((k) => `${STATUS[k].label}: ${counts[k] || 0}`).join(', '))}">
      ${order.filter((k) => counts[k]).map((k) => `<span class="stack-seg seg-${STATUS[k].tone}" style="flex:${counts[k]}" data-tip="${esc(`${STATUS[k].label}: ${counts[k]} of ${total} indicators`)}"></span>`).join('')}
    </div>
    <ul class="stack-legend">${order.map((k) => `
      <li><span class="sw seg-${STATUS[k].tone}"></span>${icon(STATUS[k].icon, 14)}<span class="sl-label">${STATUS[k].label}</span><span class="sl-count">${counts[k] || 0}</span></li>`).join('')}
    </ul>`;
  },

  /* Monthly target (outlined) vs accomplished (solid) for one indicator. */
  monthlyChart(ind, rows) {
    const max = Math.max(...rows.map((r) => Math.max(r.target || 0, r.actual || 0)), ind.type === 'percent' ? 1 : 0) || 1;
    const half = max / 2;
    return `<div class="mchart">
      <div class="mchart-legend"><span><i class="sw sw-target"></i>Target</span><span><i class="sw sw-actual"></i>Accomplished (approved)</span></div>
      <div class="mchart-body">
        <div class="mchart-axis"><span>${fmtValue(ind, max)}</span><span>${fmtValue(ind, half)}</span><span>0</span></div>
        <div class="mchart-plot">
          <div class="gridline" style="bottom:100%"></div><div class="gridline" style="bottom:50%"></div><div class="gridline" style="bottom:0"></div>
          <div class="mchart-cols">${rows.map((r, i) => `
            <div class="mcol" tabindex="0" data-tip="${esc(`${MONTHS_LONG[i]}\nTarget: ${fmtValue(ind, r.target)}\nAccomplished: ${fmtValue(ind, r.actual)}`)}">
              <span class="mbar mbar-target" style="height:${r.target ? Math.max(1, (r.target / max) * 100) : 0}%"></span>
              <span class="mbar mbar-actual" style="height:${r.actual ? Math.max(1, (r.actual / max) * 100) : 0}%"></span>
            </div>`).join('')}
          </div>
        </div>
      </div>
      <div class="mchart-labels">${MONTHS.map((m) => `<span>${m}</span>`).join('')}</div>
    </div>`;
  },

  /* ---------------- Indicator detail (modal) ---------------- */

  indicatorDetail(ctx, ind, scope, scopeLabel) {
    const last = lastClosedMonth();
    const through = last >= 0 ? MONTHS[last] : '—';
    const ev = Calc.evaluate(ctx, ind, scope, last);
    const userScope = !!scope.userId;
    const rows = MONTHS.map((_, m) => ({
      target: Calc.monthTarget(ctx, ind, scope, m),
      actual: m <= last ? Calc.actualRange(ctx, ind, scope, m, m) : null,
    }));
    const t = INDICATOR_TYPES[ind.type] || {};

    const reportCell = (m) => {
      if (ind.computed) return '<span class="muted">Automatic</span>';
      if (m > currentMonthIndex()) return '<span class="muted">Not yet due</span>';
      if (userScope) {
        const st = Calc.reportStatus(ctx, scope.userId, ind.id, m);
        return UI.subChip(st === 'missing' && m === currentMonthIndex() ? 'open' : st);
      }
      const users = Calc.scopeUsers(ctx, ind, scope);
      const got = users.filter((u) => ['submitted', 'approved'].includes(Calc.reportStatus(ctx, u, ind.id, m))).length;
      return `<span class="${got < users.length ? 'text-warn' : ''}">${got} of ${users.length} received</span>`;
    };

    let people = '';
    if (!userScope && !ind.computed) {
      const users = Calc.scopeUsers(ctx, ind, scope);
      people = `<h3 class="section-title">By employee</h3>
        ${users.length ? `<div class="table-wrap"><table class="table">
          <thead><tr><th>Employee</th><th class="num">Annual target</th><th class="num">Target through ${through}</th><th class="num">Accomplished</th><th class="num">Variance</th><th class="col-pace">Pace</th></tr></thead>
          <tbody>${users.map((uid) => {
            const u = Calc.user(ctx, uid); const e = Calc.evaluate(ctx, ind, { userId: uid }, last);
            return `<tr><td><span class="person">${UI.avatar(u, 26)}<span>${esc(u.name)}${u.area ? `<span class="muted block">${esc(u.area)}</span>` : ''}</span></span></td>
              <td class="num">${fmtValue(ind, e.annual)}</td><td class="num">${fmtValue(ind, e.target)}</td>
              <td class="num">${fmtValue(ind, e.actual)}</td><td class="num">${UI.variance(ind, e.variance)}</td><td class="col-pace">${UI.paceBar(ind, e, through)}</td></tr>`;
          }).join('')}</tbody></table></div>`
          : '<p class="muted">No one is assigned yet. Assign staff on the Target allocation screen.</p>'}`;
    }

    const linkNote = ind.targetFrom
      ? `<p class="info-note">${icon('link', 16)}<span>Target worked out as ${esc(UI.targetRule(ctx, ind).replace(/^The/, 'the'))}. It updates by itself when that changes.</span></p>` : '';
    const childNote = ind.computed
      ? `<p class="info-note">${icon('info', 16)}<span>${ind.computed.kind === 'sum'
        ? 'Totalled automatically from: ' + Calc.children(ctx, ind).map((c) => esc(c.name.trim())).join(', ') + '.'
        : `Worked out automatically as ${esc((Calc.byId(ctx, ind.computed.num) || {}).name || '')} ÷ ${esc((Calc.byId(ctx, ind.computed.den) || {}).name || '')}.`}</span></p>`
      : '';

    openModal({
      title: ind.name,
      size: 'lg',
      body: `
        <div class="detail-meta">
          <span class="tag">${esc(ind.category)}</span><span class="tag">${esc(ind.division)}</span>
          <span class="tag">${esc(t.label || ind.type)}</span>
          <span class="muted">${esc(t.help || '')}</span>
        </div>
        ${scopeLabel ? `<p class="muted detail-scope">Showing ${esc(scopeLabel)}.</p>` : ''}
        ${childNote}${linkNote}
        ${UI.statStrip([
          { label: 'Annual target', value: fmtValue(ind, ev.annual) },
          { label: `Target through ${through}`, value: fmtValue(ind, ev.target) },
          { label: 'Accomplished', value: fmtValue(ind, ev.actual), note: 'approved reports only' },
          { label: 'Variance', value: UI.variance(ind, ev.variance), note: 'accomplished − target' },
          { label: 'Status', value: UI.statusChip(ev.status), note: ev.pace !== null ? `${fmtPct(ev.pace)} of plan` : '' },
        ])}
        <h3 class="section-title">Month by month</h3>
        ${UI.monthlyChart(ind, rows)}
        <div class="table-wrap"><table class="table table-compact">
          <thead><tr><th>Month</th><th class="num">Target</th><th class="num">Accomplished</th><th class="num">Variance</th><th>Reports</th></tr></thead>
          <tbody>${rows.map((r, m) => {
            const line = `<tr><td>${MONTHS_LONG[m]}</td><td class="num">${fmtValue(ind, r.target)}</td>
              <td class="num">${fmtValue(ind, r.actual)}</td>
              <td class="num">${r.actual !== null && r.target !== null ? UI.variance(ind, r.actual - r.target) : '<span class="muted">—</span>'}</td>
              <td>${reportCell(m)}</td></tr>`;
            const q = QUARTERS.find((x) => x.to === m);
            if (!q) return line;
            // Quarter subtotal, like the Q1 to Q4 Total columns in the Excel file (only months already reported count).
            const upTo = Math.min(q.to, last);
            const qt = Calc.targetRange(ctx, ind, scope, q.from, q.to);
            const qa = upTo >= q.from ? Calc.actualRange(ctx, ind, scope, q.from, upTo) : null;
            const qtDue = upTo >= q.from ? Calc.targetRange(ctx, ind, scope, q.from, upTo) : null;
            // A quarter that's partly reported compares the months so far, so its target is to date too.
            const partial = upTo >= q.from && upTo < q.to;
            return line + `<tr class="row-subtotal"><th scope="row">${q.id} total${partial ? ` <span class="muted">(${upTo === q.from ? `${MONTHS[upTo]} only so far` : `${MONTHS[q.from]} to ${MONTHS[upTo]}`})</span>` : ''}</th>
              <td class="num">${fmtValue(ind, partial ? qtDue : qt)}</td><td class="num">${fmtValue(ind, qa)}</td>
              <td class="num">${qa !== null && qtDue !== null ? UI.variance(ind, qa - qtDue) : '<span class="muted">—</span>'}</td><td></td></tr>`;
          }).join('')}</tbody>
        </table></div>
        ${people}`,
      footer: '<button type="button" class="btn btn-ghost" data-close>Close</button>',
    });
  },
};

/* "Show variance" above a month-by-month table: adds or removes the Variance columns on every such table on
   the page, without redrawing it. The headings over each month span 3 columns with variance, 2 without. */
document.addEventListener('change', (e) => {
  const box = e.target.closest('[data-ta-var]');
  if (!box) return;
  UI.showVariance = box.checked;
  kept.set('variance', UI.showVariance);
  $$('.ta-table').forEach((t) => {
    t.classList.toggle('show-var', UI.showVariance);
    $$('[data-span]', t).forEach((th) => { th.colSpan = UI.showVariance ? 3 : 2; });
  });
  $$('[data-ta-var]').forEach((b) => { b.checked = UI.showVariance; });
});
