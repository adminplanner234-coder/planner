/* ==========================================================================
   helpers.js: small helpers that more than one page uses
   (they were at the top of the employee and admin screen files)
   ========================================================================== */

function unitFor(ind) {
  return { percent: '%', amount: 'PhP M', level: 'Level' }[ind.type] || '';
}

function parentHint(ctx, ind, depth) {
  if (!ind.parentId || depth > 0) return '';
  const p = Calc.byId(ctx, ind.parentId);
  return p ? `<span class="ind-parent">Part of: ${esc(p.name)}</span>` : '';
}

function divisionOptions(allLabel = 'All divisions') {
  return [{ value: 'all', label: allLabel }, ...DIVISIONS.map((d) => ({ value: d.id, label: d.name }))];
}

/* Prints the page with the report's name as the document title, so "Save as PDF" suggests it as the file name */
function printReport(title) {
  const before = document.title;
  document.title = title;
  window.addEventListener('afterprint', () => { document.title = before; }, { once: true });
  window.print();
}

/* The address of a page with filters, e.g. hashWith('review', { div: 'SDD' }) -> /review?div=SDD
   (the name is kept from the prototype, where addresses started with #/) */
function hashWith(route, params) {
  const q = Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== '').map(([k, v]) => `${k}=${encodeURIComponent(v)}`).join('&');
  return pageUrl(`${route}${q ? '?' + q : ''}`);
}

/* An activity's budget is a list of expenses, each with an amount and its own fund source.
   Used by the Activities & budget page and the admin dashboard. */
const ActivityBudget = {
  total(list) { return Math.round(list.reduce((t, b) => t + b.amount, 0) * 100) / 100; },
  /* The different fund sources of an activity's expenses (or the one it was given before it had any amounts). */
  sources(a) { return [...new Set(a.allocations.length ? a.allocations.map((b) => b.source) : [a.source])].filter(Boolean); },
  schedule(a) { return a.from === a.to ? MONTHS_LONG[a.from] : (a.from === 0 && a.to === 11 ? 'January to December' : `${MONTHS[a.from]} to ${MONTHS[a.to]}`); },
};
