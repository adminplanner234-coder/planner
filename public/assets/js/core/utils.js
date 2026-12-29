/* ==========================================================================
   utils.js: small helpers shared by every screen
   (formatting, dates, icons, modal, confirm, toast, tooltip, downloads)
   ========================================================================== */

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

function esc(value) {
  return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/* What a screen remembers while the tracker is open in this tab, e.g. which table it shows. Every page is
   loaded on its own, so a variable would forget it when you go to another screen. */
const kept = {
  get(key, fallback) {
    try { return JSON.parse(sessionStorage.getItem(`${CONFIG.storageKey}:kept:${key}`)) ?? fallback; } catch (e) { return fallback; }
  },
  set(key, value) {
    try { sessionStorage.setItem(`${CONFIG.storageKey}:kept:${key}`, JSON.stringify(value)); } catch (e) { /* ignore */ }
  },
};

/* ---------------- Dates ---------------- */

function today() {
  return CONFIG.demoToday ? new Date(CONFIG.demoToday + 'T09:00:00') : new Date();
}

/* Month index of today within the plan year: -1 before the year starts, 12 after it ends. */
function currentMonthIndex() {
  const d = today();
  if (d.getFullYear() < CONFIG.planYear) return -1;
  if (d.getFullYear() > CONFIG.planYear) return 12;
  return d.getMonth();
}

/* The most recent month that has ended (its reports are now due). -1 if none yet. */
function lastClosedMonth() {
  return Math.min(11, currentMonthIndex() - 1);
}

function dueDate(month) {
  return new Date(CONFIG.planYear, month + 1, CONFIG.reportDueDay, 23, 59);
}

function isOverdue(month) {
  return today() > dueDate(month);
}

/* The year is over and its December reports were due already. Until then, staff can still send the year's reports. */
function reportingEnded() {
  return currentMonthIndex() > 11 && isOverdue(11);
}

/* A report the admin sent back that isn't submitted again yet. It can be corrected even after the year has ended. */
function isForCorrection(s) {
  return !!s && (s.status === 'returned' || (s.status === 'draft' && !!s.reviewedAt));
}

/* Dates and times follow each person's choice in Settings > Display. */
function datePrefs() {
  const p = typeof Prefs !== 'undefined' ? Prefs.current : {};
  return { date: p.dateFormat || 'mdy', time: p.timeFormat || '12' };
}
const pad2 = (n) => String(n).padStart(2, '0');

function fmtDate(d, withYear = true) {
  if (!d) return '';
  const date = d instanceof Date ? d : new Date(d);
  const y = date.getFullYear(); const m = date.getMonth(); const day = date.getDate();
  switch (datePrefs().date) {
    case 'dmy': return `${day} ${MONTHS[m]}${withYear ? ' ' + y : ''}`;
    case 'numeric': return `${pad2(m + 1)}/${pad2(day)}${withYear ? '/' + y : ''}`;
    case 'iso': return `${y}-${pad2(m + 1)}-${pad2(day)}`;
    default: return `${MONTHS[m]} ${day}${withYear ? ', ' + y : ''}`;
  }
}

function fmtTime(d) {
  const date = d instanceof Date ? d : new Date(d);
  if (datePrefs().time === '24') return `${pad2(date.getHours())}:${pad2(date.getMinutes())}`;
  return date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
}

function fmtDateTime(d) {
  if (!d) return '';
  return fmtDate(d, false) + ', ' + fmtTime(d);
}

function greeting() {
  const h = new Date().getHours();
  return h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening';
}

/* ---------------- Numbers ---------------- */

function fmtNum(n, maxDecimals = 0) {
  if (n === null || n === undefined || Number.isNaN(n)) return '—';
  return Number(n).toLocaleString('en-US', { maximumFractionDigits: maxDecimals, minimumFractionDigits: 0 });
}

/* Formats a value the way its indicator is measured. */
function fmtValue(ind, v) {
  if (v === null || v === undefined || Number.isNaN(v)) return '—';
  switch (ind.type) {
    case 'percent': return fmtNum(v * 100, 1) + '%';
    case 'amount': return '₱' + fmtNum(v, 2) + 'M';
    case 'level': return 'Level ' + fmtNum(v, 1);
    default: return fmtNum(v, 2);
  }
}

/* Variance = accomplished − target. Shown with a sign: −50 means 50 short, +20 means 20 ahead.
   For percentage indicators it is in percentage points (90% − 95% = −5%). */
function fmtVariance(ind, v) {
  if (v === null || v === undefined || !Number.isFinite(v)) return '—';
  const f = ind.type === 'percent' ? 1000 : 100;
  const r = Math.round(v * f) / f;
  if (r === 0) return '0';
  const sign = r > 0 ? '+' : '−';
  const a = Math.abs(r);
  switch (ind.type) {
    case 'percent': return sign + fmtNum(a * 100, 1) + '%';
    case 'amount': return sign + '₱' + fmtNum(a, 2) + 'M';
    case 'level': return sign + fmtNum(a, 1) + (a === 1 ? ' level' : ' levels');
    default: return sign + fmtNum(a, 2);
  }
}

function fmtPct(ratio) {
  if (ratio === null || ratio === undefined || !Number.isFinite(ratio)) return '—';
  return Math.round(ratio * 100) + '%';
}

function fmtPeso(n) {
  if (n === null || n === undefined || n === '') return '—';
  return '₱' + Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 });
}

/* The same with centavos, for the budget allocation form: ₱60,000.00 */
function fmtMoney(n) {
  return '₱' + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function parseNum(str) {
  if (str === null || str === undefined) return null;
  const s = String(str).replace(/[,₱\s%]/g, '');
  if (s === '') return null;
  const n = Number(s);
  return Number.isFinite(n) ? n : NaN;
}

function plural(n, word, pluralWord) {
  return `${fmtNum(n)} ${n === 1 ? word : pluralWord || word + 's'}`;
}

function initials(name) {
  return String(name).split(/\s+/).filter((p) => /^[A-Za-z]/.test(p)).slice(0, 2).map((p) => p[0]).join('').toUpperCase();
}

/* A readable kind for a file: "Image", "PDF", "Word document"... */
function fileKind(type, name) {
  const ext = String(name || '').split('.').pop().toLowerCase();
  if (/^image\//.test(type) || ['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext)) return 'Image';
  if (type === 'application/pdf' || ext === 'pdf') return 'PDF';
  if (['doc', 'docx'].includes(ext)) return 'Word document';
  if (['xls', 'xlsx', 'csv'].includes(ext)) return 'Spreadsheet';
  return ext ? ext.toUpperCase() + ' file' : 'File';
}

function fileSize(bytes) {
  if (bytes < 1024) return bytes + ' B';
  if (bytes < 1048576) return Math.round(bytes / 1024) + ' KB';
  return (bytes / 1048576).toFixed(1) + ' MB';
}

/* ---------------- Icons (inline SVG, 24px grid) ---------------- */

const ICONS = {
  grid: '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>',
  target: '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1"/>',
  edit: '<path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4"/>',
  list: '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4.5 6h.01M4.5 12h.01M4.5 18h.01"/>',
  wallet: '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M15.5 14.5h2"/>',
  printer: '<path d="M6 9V3.5h12V9"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v6.5H7z"/>',
  review: '<rect x="3.5" y="3.5" width="17" height="17" rx="3"/><path d="M8 12l3 3 5-6"/>',
  sliders: '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
  chart: '<path d="M3 20.5h18"/><path d="M6 17V11M11 17V5M16 17v-8M20 17v-4"/>',
  users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M15.5 4.6a3.5 3.5 0 010 6.8M18 14.6c1.8.8 3 2.6 3.4 5.4"/>',
  calendarPlus: '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4M12 13v5M9.5 15.5h5"/>',
  history: '<path d="M3.5 12a8.5 8.5 0 102.6-6.1"/><path d="M3.5 4v5h5"/><path d="M12 8v4.2l3 1.8"/>',
  bell: '<path d="M6 16v-5a6 6 0 1112 0v5l1.5 2h-15L6 16z"/><path d="M10 20.5a2 2 0 004 0"/>',
  logout: '<path d="M15 4h3a2 2 0 012 2v12a2 2 0 01-2 2h-3"/><path d="M10 17l-5-5 5-5M5 12h11"/>',
  menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
  x: '<path d="M6 6l12 12M18 6L6 18"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  search: '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4-4"/>',
  clip: '<path d="M20.5 11.5l-8.3 8.3a5 5 0 01-7-7L13.6 4.4a3.4 3.4 0 014.8 4.8l-8.4 8.4a1.7 1.7 0 01-2.4-2.4l7.7-7.7"/>',
  download: '<path d="M12 4v11M7 10.5l5 5 5-5M4 20h16"/>',
  link: '<path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/>',
  table: '<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><path d="M3.5 9.5h17M3.5 14.5h17M9.5 9.5v10"/>',
  alert: '<path d="M12 3.5l9.5 17h-19L12 3.5z"/><path d="M12 10v4.5M12 17.5h.01"/>',
  check: '<path d="M5 12.5l4.5 4.5L19 7"/>',
  clock: '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
  lock: '<rect x="5" y="11" width="14" height="9.5" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>',
  trash: '<path d="M4 7h16M9.5 7V4.5h5V7M6 7l1 13h10l1-13"/>',
  archive: '<rect x="3.5" y="4.5" width="17" height="4.5" rx="1"/><path d="M5 9v10.5h14V9M10 13h4"/>',
  undo: '<path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 010 11H11"/>',
  send: '<path d="M20.5 3.5L10 14"/><path d="M20.5 3.5l-6.5 17-4-6.5-6.5-4 17-6.5z"/>',
  info: '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5.5M12 7.8h.01"/>',
  minus: '<path d="M6 12h12"/>',
  file: '<path d="M14 3.5H7a2 2 0 00-2 2v13a2 2 0 002 2h10a2 2 0 002-2V8.5z"/><path d="M14 3.5v5h5"/>',
  refresh: '<path d="M20 11a8 8 0 10-2.3 5.7"/><path d="M20 4.5V11h-6.5"/>',
  chevron: '<path d="M9 6l6 6-6 6"/>',
  dashed: '<circle cx="12" cy="12" r="8" stroke-dasharray="2.6 3"/>',
  trendDown: '<path d="M3 7l6.5 6.5 4-4L21 17"/><path d="M21 11v6h-6"/>',
  eye: '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
  settings: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/>',
  palette: '<path d="M12 3a9 9 0 100 18c1.1 0 1.8-.8 1.8-1.8 0-.5-.2-.9-.5-1.2-.3-.3-.5-.7-.5-1.2 0-1 .8-1.8 1.8-1.8H17a4 4 0 004-4C21 6.6 17 3 12 3z"/><circle cx="7.5" cy="11" r="1"/><circle cx="10" cy="7.5" r="1"/><circle cx="14.5" cy="7.5" r="1"/>',
  monitor: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 20.5c1-4 4.2-6 8-6s7 2 8 6"/>',
  eyeOff: '<path d="M3 3l18 18"/><path d="M10.6 5.7A9.9 9.9 0 0112 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 01-3 3.8M6.6 6.7C4 8.4 2.5 12 2.5 12S6 18.5 12 18.5c1.6 0 3-.4 4.3-1"/><path d="M9.9 9.9a3 3 0 004.2 4.2"/>',
  key: '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3M14 9l2 2"/>',
};

function icon(name, size = 18, extraClass = '') {
  return `<svg class="ic ${extraClass}" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name] || ''}</svg>`;
}

/* ---------------- Toasts ---------------- */

function toast(message, kind = 'ok') {
  let box = $('#toasts');
  if (!box) {
    box = document.createElement('div');
    box.id = 'toasts';
    box.setAttribute('role', 'status');
    box.setAttribute('aria-live', 'polite');
    document.body.appendChild(box);
  }
  if ($$('.toast:not(.leaving)', box).some((x) => x.textContent === String(message))) return; // already showing
  const t = document.createElement('div');
  t.className = `toast toast-${kind}`;
  t.innerHTML = `${icon(kind === 'error' ? 'alert' : 'check', 18)}<span>${esc(message)}</span>`;
  box.appendChild(t);
  setTimeout(() => { t.classList.add('leaving'); setTimeout(() => t.remove(), 300); }, 3600);
}

/* ---------------- Modal ---------------- */

/* Modals stack: a file viewer can open on top of the review popup.
   stack: false (the default) closes any open modal first. */
const modalStack = [];

function openModal({ title, body, footer = '', size = 'md', onMount, onClose, beforeClose, stack = false }) {
  if (!stack) while (modalStack.length) closeModal(true);
  const wrap = document.createElement('div');
  wrap.className = 'modal-backdrop';
  wrap.innerHTML = `
    <div class="modal modal-${size}" role="dialog" aria-modal="true" aria-labelledby="modal-title" tabindex="-1">
      <header class="modal-head">
        <h2 id="modal-title">${esc(title)}</h2>
        <button type="button" class="icon-btn" data-close aria-label="Close">${icon('x')}</button>
      </header>
      <div class="modal-body">${body}</div>
      ${footer ? `<footer class="modal-foot">${footer}</footer>` : ''}
    </div>`;
  document.body.appendChild(wrap);
  document.body.classList.add('modal-open');
  modalStack.push({ el: wrap, lastFocus: document.activeElement, onClose, beforeClose });
  wrap.addEventListener('mousedown', (e) => { if (e.target === wrap) closeModal(); });
  $$('[data-close]', wrap).forEach((b) => b.addEventListener('click', () => closeModal()));
  if (onMount) onMount(wrap);
  const first = $('[autofocus]', wrap) || $('.modal-body input:not([disabled]):not([type=hidden]), .modal-body select, .modal-body textarea', wrap);
  (first || $('.modal', wrap)).focus();
  return wrap;
}

/* Closes the top modal. Its beforeClose, if any, can return false to keep it open (unsaved changes). */
function closeModal(silent) {
  const m = modalStack[modalStack.length - 1];
  if (!m || (!silent && m.beforeClose && !m.beforeClose())) return;
  modalStack.pop();
  m.el.remove();
  if (!modalStack.length) document.body.classList.remove('modal-open');
  if (m.onClose) m.onClose();
  if (!silent && m.lastFocus && m.lastFocus.focus) m.lastFocus.focus();
}

document.addEventListener('keydown', (e) => {
  const top = modalStack[modalStack.length - 1];
  if (!top) return;
  if (e.key === 'Escape') { e.preventDefault(); closeModal(); return; }
  if (e.key === 'Tab') {
    const f = $$('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])', top.el)
      .filter((x) => !x.disabled && x.offsetParent !== null);
    if (!f.length) return;
    if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
    else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
  }
});

function confirmDialog({ title, message, confirmLabel = 'Confirm', danger = false }) {
  return new Promise((resolve) => {
    let answered = false;
    const wrap = openModal({
      title,
      size: 'sm',
      stack: true,
      body: `<p class="confirm-text">${message}</p>`,
      footer: `<button type="button" class="btn btn-ghost" data-close>Cancel</button>
               <button type="button" class="btn ${danger ? 'btn-danger' : 'btn-primary'}" data-ok autofocus>${esc(confirmLabel)}</button>`,
    });
    $('[data-ok]', wrap).addEventListener('click', () => { answered = true; closeModal(); resolve(true); });
    const obs = new MutationObserver(() => {
      if (!document.body.contains(wrap)) { obs.disconnect(); if (!answered) resolve(false); }
    });
    obs.observe(document.body, { childList: true });
  });
}

/* ---------------- Tooltip (for chart marks and pace bars) ---------------- */

(function setupTooltip() {
  const tip = document.createElement('div');
  tip.id = 'tip';
  tip.setAttribute('role', 'tooltip');
  document.addEventListener('DOMContentLoaded', () => document.body.appendChild(tip));
  let active = null;
  const show = (el) => {
    active = el;
    tip.textContent = el.getAttribute('data-tip'); // plain text; use "\n" for new lines
    tip.classList.add('show');
    const r = el.getBoundingClientRect();
    const tr = tip.getBoundingClientRect();
    let left = r.left + r.width / 2 - tr.width / 2;
    left = Math.max(8, Math.min(left, window.innerWidth - tr.width - 8));
    let top = r.top - tr.height - 10;
    if (top < 8) top = r.bottom + 10;
    // The page is drawn at --zoom (see tracker.css): screen positions are divided by it.
    const zoom = parseFloat(getComputedStyle(document.body).zoom) || 1;
    tip.style.left = left / zoom + 'px';
    tip.style.top = top / zoom + 'px';
  };
  const hide = () => { active = null; tip.classList.remove('show'); };
  document.addEventListener('mouseover', (e) => { const el = e.target.closest('[data-tip]'); if (el && el !== active) show(el); else if (!el && active) hide(); });
  document.addEventListener('focusin', (e) => { const el = e.target.closest('[data-tip]'); if (el) show(el); });
  document.addEventListener('focusout', hide);
  window.addEventListener('scroll', hide, true);
})();

/* ---------------- Dropdowns ---------------- */

/* Opens a dropdown when the mouse button is let go, not when it's pressed. With little room under the
   dropdown, the browser draws its list over it, right under the pointer; letting go then picked whatever
   was there and closed the list straight away. */
(function setupDropdowns() {
  if (!('showPicker' in HTMLSelectElement.prototype)) return;
  let pressed = null;
  document.addEventListener('mousedown', (e) => {
    pressed = e.button === 0 && matchMedia('(pointer: fine)').matches ? e.target.closest('select') : null;
    if (!pressed) return;
    e.preventDefault();
    pressed.focus({ preventScroll: true });
  });
  document.addEventListener('click', (e) => {
    const select = pressed; pressed = null;
    if (select && e.target === select) select.showPicker();
  });
})();

/* ---------------- Passwords ---------------- */

/* The email that tells someone about their accounts: the username, assigned area and password of each.
   accounts: [{ username, area, password }], password empty when it hasn't changed.
   Returns its parts, and `text`, the whole message as plain text. */
function credentialsMessage(person, accounts) {
  const one = accounts.length === 1 ? accounts[0] : null;
  const m = {
    to: person.email,
    subject: one ? `Your Action Plan Tracker account${one.area ? ` for ${one.area}` : ''}` : 'Your Action Plan Tracker accounts',
    intro: `Hi ${person.name.split(' ')[0]}, here are your sign-in details for the Action Plan Tracker.`,
    accounts: accounts.map((a) => [['Username', a.username], ...(a.area ? [['Assigned area', a.area]] : []), ['Password', a.password || 'Not changed']]),
    outro: !one ? 'Each assigned area has its own username and password. Sign in with the one for the area you\'re reporting on.'
      : one.area ? `Use these only for ${one.area}. If you handle other areas, each one has its own username and password.` : '',
  };
  m.text = [m.subject, '', m.intro, ...m.accounts.flatMap((rows) => ['', ...rows.map(([k, v]) => `${k}: ${v}`)]), ...(m.outro ? ['', m.outro] : [])].join('\n');
  return m;
}

/* A random password that is easy to read out (no 0/O or 1/l/I). */
function generatePassword(length = 10) {
  const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  const bytes = new Uint32Array(length);
  try { crypto.getRandomValues(bytes); } catch (e) { for (let i = 0; i < length; i++) bytes[i] = Math.floor(Math.random() * 4294967296); }
  return Array.from(bytes, (b) => chars[b % chars.length]).join('');
}

/* Show / hide password buttons (any .pw-toggle next to a password box).
   The icon shows the current state: plain eye = visible, slashed eye = hidden. */
document.addEventListener('click', (e) => {
  const t = e.target.closest('.pw-toggle');
  if (t) {
    const input = t.parentElement.querySelector('input');
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    t.setAttribute('aria-pressed', String(show));
    t.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    t.innerHTML = icon(show ? 'eye' : 'eyeOff', 18);
    input.focus();
    return;
  }
  const g = e.target.closest('.pw-generate');
  if (g) {
    const input = g.closest('.field').querySelector('input');
    input.value = generatePassword();
    input.type = 'text';
    const tog = g.closest('.field').querySelector('.pw-toggle');
    if (tog) { tog.setAttribute('aria-pressed', 'true'); tog.setAttribute('aria-label', 'Hide password'); tog.innerHTML = icon('eye', 18); }
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new CustomEvent('pw-generated', { bubbles: true }));
  }
});

async function copyText(text) {
  try { await navigator.clipboard.writeText(text); return true; } catch (e) { /* fall back below */ }
  const ta = document.createElement('textarea');
  ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
  document.body.appendChild(ta); ta.select();
  try { document.execCommand('copy'); } catch (e) { /* ignore */ }
  ta.remove();
  return true;
}

/* ---------------- Files ---------------- */

/* Excel runs text that starts with = + - or @ as a formula ("- 2 seminars" shows #NAME?), so an apostrophe
   goes in front of it. Numbers like -5, +3% and −₱1.5M stay as they are. */
function toCSV(rows) {
  return rows.map((r) => r.map((c) => {
    let s = c === null || c === undefined ? '' : String(c);
    if (/^\s*[=+\-@]/.test(s) && !/^\s*[+-]₱?[\d,.]+(%|M| levels?)?$/.test(s)) s = `'${s}`;
    return /[",\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
  }).join(',')).join('\r\n');
}

function downloadFile(filename, content, type = 'text/csv;charset=utf-8') {
  const blob = new Blob(['﻿' + content], { type });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/* ---------------- Pages (Laravel routes) ---------------- */

/* The address of a page: pageUrl('report?month=3') -> http://127.0.0.1:8000/report?month=3.
   Works when the tracker runs in a sub-folder too (e.g. http://localhost/planner/public). */
function pageUrl(path = '') {
  return APP.base + '/' + String(path).replace(/^\/+/, '');
}

/* A message shown just before going to another page is shown again on the next page. */
(function carryToasts() {
  const KEY = 'dti-bohol-tracker-v1:toasts';
  window.addEventListener('pagehide', () => {
    const live = $$('#toasts .toast:not(.leaving)').map((t) => ({ text: t.textContent, kind: t.classList.contains('toast-error') ? 'error' : 'ok' }));
    try { sessionStorage.setItem(KEY, JSON.stringify({ at: Date.now(), live })); } catch (e) { /* ignore */ }
  });
  document.addEventListener('DOMContentLoaded', () => {
    let saved = null;
    try { saved = JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch (e) { saved = null; }
    try { sessionStorage.setItem(KEY, 'null'); } catch (e) { /* ignore */ }
    if (saved && Date.now() - saved.at < 5000) saved.live.forEach((t) => toast(t.text, t.kind));
  });
})();
