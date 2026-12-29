{{-- History: the screen's code. It adds VIEWS['history'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
VIEWS['history'] = {
  title: 'History',
  /* The filters come from the address (?type=report&ind=…), so a reload, the back button, or a
     redraw after someone else saves something keeps them. mount() writes them back as they change. */
  render(params) {
    const ctx = App.ctx;
    const admin = App.user.role === 'admin';
    const all = ctx.history;
    const counts = {};
    all.forEach((e) => { const t = History.typeOf(e).id; counts[t] = (counts[t] || 0) + 1; });
    const types = HISTORY_TYPES.filter((t) => counts[t.id]);
    const people = admin ? ctx.users.slice().sort((a, b) => accountLabel(a).localeCompare(accountLabel(b))) : [];
    const indNames = [...new Set(all.map((e) => (e.refs || {}).indicatorName).filter(Boolean))].sort();
    const type = types.some((t) => t.id === params.type) ? params.type : 'all';
    return `
      ${UI.pageHead('History', admin
        ? `Everything that happened in the ${CONFIG.planYear} plan, newest first. Use the filters to find something quickly.`
        : `Everything you did in the ${CONFIG.planYear} plan, and what the admin did with your reports and targets.`,
        `<button type="button" class="btn btn-secondary" id="h-export">${icon('download', 16)}Export to Excel</button>`)}
      <section class="panel hist-filters">
        <div id="h-type">${UI.segmented('Type', [{ value: 'all', label: 'All', count: all.length },
          ...types.map((t) => ({ value: t.id, label: t.short || t.label, count: counts[t.id] }))], type)}</div>
        <div class="hist-row">
          <label class="search">${icon('search', 16)}<input id="h-q" type="search" value="${esc(params.q || '')}" placeholder="Search names, indicators, comments" aria-label="Search history"></label>
          ${admin ? `<label class="field-inline">Person ${UI.select('h-person', [{ value: '', label: 'Everyone' }, ...people.map((u) => ({ value: u.id, label: accountLabel(u) }))], params.person || '')}</label>` : ''}
          <label class="field-inline">Indicator ${UI.select('h-ind', [{ value: '', label: 'All indicators' }, ...indNames.map((n) => ({ value: n, label: n.length > 60 ? n.slice(0, 58) + '…' : n }))], params.ind || '', 'style="max-width:280px"')}</label>
          <label class="field-inline">Report month ${UI.select('h-month', [{ value: '', label: 'Any month' }, ...MONTHS_LONG.map((m, i) => ({ value: i, label: m }))], params.month ?? '')}</label>
          <label class="field-inline">When ${UI.select('h-when', [
            { value: '', label: 'Any time' }, { value: 'today', label: 'Today' }, { value: '7', label: 'Last 7 days' },
            { value: '30', label: 'Last 30 days' }, { value: 'range', label: 'Pick dates' }], params.when || '')}</label>
          <span class="hist-range" id="h-range" ${params.when === 'range' ? '' : 'hidden'}>
            <label class="field-inline">From <input type="date" id="h-from" value="${esc(params.from || '')}"></label>
            <label class="field-inline">To <input type="date" id="h-to" value="${esc(params.to || '')}"></label>
          </span>
          <button type="button" class="btn btn-ghost btn-small" id="h-clear">Clear filters</button>
        </div>
      </section>
      <section class="panel">
        <p class="hist-summary" id="h-summary" aria-live="polite"></p>
        <div id="h-results"></div>
        <div class="hist-more"><button type="button" class="btn btn-secondary" id="h-more" hidden>Show more</button></div>
      </section>`;
  },

  mount(root) {
    const ctx = App.ctx;
    const all = ctx.history.map((e) => ({ e, d: History.describe(ctx, e), t: History.typeOf(e) }));
    const PAGE = 100;
    let shown = PAGE;
    // Start from what render() drew from the address. A value that isn't on the list (say, an
    // indicator from another year) has already fallen back to "All" in its dropdown.
    const val = (sel) => { const el = $(sel, root); return el ? el.value : ''; };
    const typeOn = $('#h-type .seg.is-on', root);
    const f = {
      type: typeOn ? typeOn.dataset.value : 'all', q: val('#h-q').trim().toLowerCase(), person: val('#h-person'),
      ind: val('#h-ind'), month: val('#h-month'), when: val('#h-when'), from: val('#h-from'), to: val('#h-to'),
    };
    const remember = () => {
      const range = f.when === 'range';
      history.replaceState(null, '', hashWith('history', {
        type: f.type === 'all' ? '' : f.type, q: val('#h-q').trim(), person: f.person, ind: f.ind,
        month: f.month, when: f.when, from: range ? f.from : '', to: range ? f.to : '',
      }));
      App.lastUrl = location.href;
    };

    const inRange = (iso) => {
      if (!f.when) return true;
      const d = new Date(iso); const t = today();
      const start = new Date(t); start.setHours(0, 0, 0, 0);
      if (f.when === 'today') return d >= start;
      if (f.when === '7' || f.when === '30') { start.setDate(start.getDate() - (Number(f.when) - 1)); return d >= start; }
      if (f.when === 'range') {
        if (f.from && d < new Date(f.from + 'T00:00:00')) return false;
        if (f.to && d > new Date(f.to + 'T23:59:59')) return false;
      }
      return true;
    };
    const filtered = () => all.filter(({ e, d, t }) => {
      const r = e.refs || {};
      if (f.type !== 'all' && t.id !== f.type) return false;
      if (f.person && e.userId !== f.person && r.aboutUserId !== f.person) return false;
      if (f.ind && r.indicatorName !== f.ind) return false;
      if (f.month !== '' && String(r.month) !== f.month) return false;
      if (!inRange(e.at)) return false;
      if (f.q) {
        const hay = (d.text + ' ' + (d.note || '') + ' ' + (e.detail || '')).toLowerCase();
        if (!f.q.split(/\s+/).every((w) => hay.includes(w))) return false;
      }
      return true;
    });

    const draw = () => {
      const list = filtered();
      $('#h-summary', root).textContent = list.length === all.length
        ? `${plural(all.length, 'entry', 'entries')}, newest first.`
        : `Showing ${plural(list.length, 'entry', 'entries')} of ${fmtNum(all.length)}.`;
      const page = list.slice(0, shown);
      let html = ''; let day = '';
      page.forEach(({ e, d, t }, i) => {
        const key = new Date(e.at).toDateString();
        if (key !== day) {
          if (day) html += '</ol></div>';
          day = key;
          const n = list.filter((x) => new Date(x.e.at).toDateString() === key).length;
          html += `<div class="hist-day"><h3 class="hist-day-head">${esc(History.dayLabel(e.at))}<span class="muted">${plural(n, 'entry', 'entries')}</span></h3><ol class="hist-list">`;
        }
        html += `<li class="hist-item">
          <span class="hist-time">${fmtTime(e.at)}</span>
          <span class="hist-ic t-${t.id}">${icon(t.icon, 16)}</span>
          <span class="hist-main"><span class="hist-text">${d.html}</span>
            ${d.note ? `<span class="hist-note">${esc(d.note)}</span>` : ''}
            <span class="hist-tag">${esc(t.label)}</span></span>
          ${d.open ? `<button type="button" class="btn btn-ghost btn-small" data-open="${i}">${esc(d.open.label)}</button>` : '<span></span>'}
        </li>`;
      });
      if (day) html += '</ol></div>';
      $('#h-results', root).innerHTML = page.length ? html
        : UI.empty('history', 'Nothing matches these filters', 'Try another type, person or date, or clear the filters.');
      $$('[data-open]', root).forEach((b) => b.addEventListener('click', () => page[Number(b.dataset.open)].d.open.run()));
      const more = $('#h-more', root);
      more.hidden = list.length <= shown;
      more.textContent = `Show ${Math.min(PAGE, list.length - shown)} more`;
      return list;
    };

    const reset = () => { shown = PAGE; remember(); draw(); };
    UI.bindSegmented($('#h-type', root), (v) => { f.type = v; reset(); });
    $('#h-q', root).addEventListener('input', (e) => { f.q = e.target.value.trim().toLowerCase(); reset(); });
    const p = $('#h-person', root); if (p) p.addEventListener('change', (e) => { f.person = e.target.value; reset(); });
    $('#h-ind', root).addEventListener('change', (e) => { f.ind = e.target.value; reset(); });
    $('#h-month', root).addEventListener('change', (e) => { f.month = e.target.value; reset(); });
    $('#h-when', root).addEventListener('change', (e) => { f.when = e.target.value; $('#h-range', root).hidden = f.when !== 'range'; reset(); });
    $('#h-from', root).addEventListener('change', (e) => { f.from = e.target.value; reset(); });
    $('#h-to', root).addEventListener('change', (e) => { f.to = e.target.value; reset(); });
    $('#h-more', root).addEventListener('click', () => { shown += PAGE; draw(); });
    $('#h-clear', root).addEventListener('click', () => { history.replaceState(null, '', pageUrl('history')); App.refresh(); });
    $('#h-export', root).addEventListener('click', () => {
      const list = filtered();
      const rows = list.map(({ e, d, t }) => {
        const r = e.refs || {};
        const dt = new Date(e.at);
        return [`${dt.getFullYear()}-${pad2(dt.getMonth() + 1)}-${pad2(dt.getDate())}`, `${pad2(dt.getHours())}:${pad2(dt.getMinutes())}`,
          accountLabel(Calc.user(ctx, e.userId) || { name: (ctx.deletedUsers || {})[e.userId] || '' }), t.label, d.text, d.note || '', r.indicatorName || '',
          r.month !== undefined && r.month !== null ? MONTHS_LONG[r.month] : ''];
      });
      downloadFile(`History ${CONFIG.planYear}.csv`, toCSV([['Date', 'Time', 'Person', 'Type', 'What happened', 'Details', 'Indicator', 'Report month'], ...rows]));
      toast(`Exported ${plural(rows.length, 'entry', 'entries')}`);
    });
    remember(); // drops anything from the address that didn't match a filter
    draw();
  },
};
@endverbatim
</script>
