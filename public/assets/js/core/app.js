/* ==========================================================================
   app.js: the app shell, navigation and page rendering
   --------------------------------------------------------------------------
   Every page is its own Laravel route (routes/web.php) with its own folder
   in resources/views/pages. The page's script adds its screen to VIEWS, and
   App draws it into <main> with the data from /api/context.
   Addresses look like  /report?month=3&focus=i5
   ========================================================================== */

// The menu for each role, from config/tracker.php: { employee: [{ route, label, icon }], admin: [...] }
const NAV = APP.nav;

// Each page's script adds its screen here: VIEWS['dashboard'] = { title, render(params), mount(root, params) }
const VIEWS = {};

const App = {
  user: APP.user,
  ctx: null,
  route: APP.page,
  beforeLeave: null,     // a view can set this to block navigation (e.g. unsaved changes)
  hasUnsaved: null,      // ...and this, so closing the tab asks first too
  leaving: false,
  leaveTimer: null,
  loader: null,          // the layout's loader, kept so it can be shown again
  lastUrl: location.href,

  async boot() {
    App.loader = $('#main .page-loading').cloneNode(true);
    App.bindShell();
    // Moving back and forward between filters of the same page.
    window.addEventListener('popstate', () => {
      if (location.href.split('#')[0] === App.lastUrl.split('#')[0]) return; // e.g. the "Skip to content" link
      if (App.beforeLeave && !App.beforeLeave()) { history.pushState(null, '', App.lastUrl); return; }
      App.render();
    });
    // Links to other pages, so unsaved changes can stop them and filters of the same page don't reload it.
    document.addEventListener('click', (e) => {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      const a = e.target.closest('a[href]');
      if (!a || a.target || a.hasAttribute('download')) return;
      const href = a.getAttribute('href');
      if (!href || href.startsWith('#') || href.startsWith('blob:')) return;
      const url = new URL(a.href, location.href);
      if (url.origin !== location.origin || !url.href.startsWith(APP.base)) return;
      e.preventDefault();
      App.go(url.href);
    });
    // The Back button can bring this page back from the browser's cache exactly as it was left,
    // mid-way to another page.
    window.addEventListener('pageshow', (e) => { if (e.persisted) App.stay(); });
    window.addEventListener('beforeunload', (e) => {
      if (!App.leaving && App.hasUnsaved && App.hasUnsaved()) { e.preventDefault(); e.returnValue = ''; }
    });
    api.onOtherTabChange(() => App.onOtherTabChange());
    App.render();
  },

  /* Another tab or person saved a change, e.g. an employee submitted a report while the admin has the
     tracker open. The bell and the menu counts update straight away. The page is redrawn too, unless
     the person is busy with it (a popup is open, or they've typed, picked or attached something on it);
     then it catches up the next time they open a page. */
  pageEdited: false,
  syncTimer: null,
  onOtherTabChange() {
    clearTimeout(App.syncTimer);
    App.syncTimer = setTimeout(async () => {
      if (!App.user || !$('#main')) return;
      const active = document.activeElement;
      const typing = active && active.closest && active.closest('#main') && /^(INPUT|SELECT|TEXTAREA)$/.test(active.tagName);
      if (!modalStack.length && !App.pageEdited && !App.beforeLeave && !typing) { App.render({ quiet: true }); return; }
      try {
        const fresh = await api.loadContext();
        App.ctx.rev = fresh.rev;
        App.updateChrome(App.route, fresh);
      } catch (e) { /* signed out elsewhere or the account changed: the next page handles it */ }
    }, 150);
  },

  /* This page's filters and one-time actions, from the address: ?month=3&focus=i5 */
  parseUrl() {
    const params = {};
    new URLSearchParams(location.search).forEach((v, k) => { params[k] = v; });
    return { route: App.route, params };
  },

  refresh() { App.render(); },

  /* The page that opens after sign-in: the person's choice in Settings > Display, or the first menu item. */
  startRoute() {
    const allowed = NAV[App.user.role].map((n) => n.route);
    const sp = Prefs.current.startPage;
    return sp && sp !== 'settings' && allowed.includes(sp) ? sp : allowed[0];
  },

  /* With the side menu collapsed, each icon shows its name on hover. */
  syncSidebar() {
    const collapsed = document.documentElement.dataset.sidebar === 'collapsed';
    $$('#sidebar nav a').forEach((a) => {
      const label = (a.querySelector('span:not(.nav-badge)') || {}).textContent || '';
      if (collapsed) { a.setAttribute('data-tip', label); a.setAttribute('aria-label', label); }
      else { a.removeAttribute('data-tip'); a.removeAttribute('aria-label'); }
    });
  },

  /* Go to an address. Another filter of this page redraws it; another page loads it.
     Returns false when the person stays to finish their unsaved changes. */
  go(url) {
    const u = new URL(url, location.href);
    if (App.beforeLeave && !App.beforeLeave()) return false;
    if (u.pathname === location.pathname) {
      if (u.href !== location.href) history.pushState(null, '', u.href);
      App.render();
      return true;
    }
    App.leave();
    App.markNav(u.pathname);
    location.href = u.href;
    return true;
  },

  /* On the way to another page: this one fades and the loader shows in the middle. If the next page
     never comes (the person pressed Stop), this one comes back. */
  leave() {
    App.leaving = true;
    App.busy(true);
    const shell = $('.shell');
    if (!$('.page-loading', shell)) shell.append(App.loader.cloneNode(true));
    shell.classList.add('is-leaving');
    clearTimeout(App.leaveTimer);
    App.leaveTimer = setTimeout(App.stay, 20000);
  },

  /* Still on this page after all: clear the loader and point the menu at this page again. */
  stay() {
    clearTimeout(App.leaveTimer);
    App.leaving = false;
    App.busy(false);
    $$('.shell > .page-loading').forEach((el) => el.remove());
    $('.shell').classList.remove('is-leaving');
    App.markNav(location.pathname);
  },

  /* The thin bar at the top while a page or its data loads. */
  busy(on) {
    const bar = $('#page-progress');
    if (!bar) return;
    bar.classList.remove('is-on');
    bar.hidden = !on;
    if (on) { void bar.offsetWidth; bar.classList.add('is-on'); } // restarts the animation
  },

  /* Highlights the menu item for an address straight away, before its page has loaded. */
  markNav(pathname) {
    $$('#sidebar nav a').forEach((a) => {
      const on = a.pathname === pathname;
      a.classList.toggle('is-on', on);
      if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
  },

  /* quiet: a redraw because someone else saved something. It keeps the scroll position and
     focus, and skips one-time actions in the address (open a report, focus a row, new plan). */
  async render({ quiet = false } = {}) {
    App.beforeLeave = null;
    App.hasUnsaved = null;
    App.lastUrl = location.href;
    App.pageEdited = false;
    const { route, params } = App.parseUrl();
    if (quiet) { delete params.open; delete params.focus; delete params.new; }
    const keepY = window.scrollY;
    if (!quiet) App.busy(true);
    try { App.ctx = await api.loadContext(); }
    catch (e) {
      toast(e.message, 'error');
      // The first load failed: swap the loader for a way to try again.
      const first = $('#main .page-loading');
      if (first) {
        $('#main').innerHTML = UI.empty('alert', "This page didn't load", esc(e.message), '<button type="button" class="btn btn-secondary" id="retry-load">Try again</button>');
        $('#retry-load').addEventListener('click', () => { $('#main').replaceChildren(App.loader.cloneNode(true)); App.render(); });
      }
      return;
    } finally { if (!quiet) App.busy(false); }
    CONFIG.planYear = App.ctx.year; // every screen works on the year picked in the top bar
    // keep the signed-in user fresh in case an admin edited them
    App.user = App.ctx.users.find((u) => u.id === App.user.id) || App.user;
    Prefs.apply(App.ctx.prefs);
    App.updateChrome(route);
    const view = VIEWS[route];
    const main = $('#main');
    main.classList.toggle('is-first', !!$('.page-loading', main)); // the first screen fades in where the loader was
    const needsPlan = !['settings', 'history', 'plans', 'users'].includes(route);
    if (App.ctx.noPlan && needsPlan) {
      main.innerHTML = `<div class="view view-noplan">${App.noPlanPage()}</div>`;
      $$('[data-goto-year]', main).forEach((b) => b.addEventListener('click', async () => { await api.setYear(Number(b.dataset.gotoYear)); App.refresh(); }));
      document.title = `${App.ctx.year} · Action Plan Tracker`;
      window.scrollTo(0, quiet ? keepY : 0);
      return;
    }
    main.innerHTML = `<div class="view view-${route}">${App.yearBanner()}${view.render(params)}</div>`;
    $$('[data-goto-year]', main).forEach((b) => b.addEventListener('click', async () => { await api.setYear(Number(b.dataset.gotoYear)); App.refresh(); }));
    if (view.mount) view.mount(main, params);
    document.title = `${view.title} · Action Plan Tracker`;
    if (quiet) { window.scrollTo(0, keepY); return; }
    if (!params.focus) window.scrollTo(0, 0);
    main.focus({ preventScroll: true });
  },

  /* Shown when the year picked has no plan yet (or only a draft that employees can't see). */
  noPlanPage() {
    const y = App.ctx.year;
    const now = today().getFullYear();
    const admin = App.user.role === 'admin';
    const current = App.ctx.years.find((x) => x.year === now && x.status !== 'none');
    const latest = App.ctx.years.find((x) => x.status !== 'none');
    const goTo = current || latest;
    return `<section class="no-plan">
      <p class="no-plan-year" aria-hidden="true">${y}</p>
      <h1>There's no ${y} plan yet</h1>
      <p class="lede">${admin
        ? `Create it to set the ${y} indicators and targets. You can copy an earlier year, and its accomplishments become the ${y} baselines by themselves.`
        : `Your admin publishes the ${y} plan when it's ready. Until then, there's nothing to see or report for ${y}.`}</p>
      <div class="no-plan-actions">
        ${admin ? `<a class="btn btn-primary" href="${pageUrl(`plans?new=${y}`)}">${icon('calendarPlus', 16)}Create the ${y} plan</a>` : ''}
        ${goTo ? `<button type="button" class="btn btn-secondary" data-goto-year="${goTo.year}">Go to ${goTo.year}</button>` : ''}
      </div>
    </section>`;
  },

  /* How a year reads in the year menu. */
  yearLabel(y) {
    const now = today().getFullYear();
    const tags = [];
    if (y.year === now) tags.push('this year');
    if (y.status === 'draft') tags.push('draft');
    if (y.status === 'none') tags.push('no plan yet');
    return `${y.year}${tags.length ? ` (${tags.join(', ')})` : ''}`;
  },

  /* A note at the top of every screen when the year being viewed isn't this year's published plan. */
  yearBanner() {
    const y = App.ctx.year;
    const now = today().getFullYear();
    const info = App.ctx.years.find((x) => x.year === y) || {};
    const back = y !== now && App.ctx.years.some((x) => x.year === now && x.status !== 'none')
      ? `<button type="button" class="btn btn-ghost btn-small" data-goto-year="${now}">Go to ${now}</button>` : '';
    if (info.status === 'draft') {
      return `<div class="year-banner is-draft">${icon('edit', 18)}<span>You're viewing the <strong>${y} plan</strong>. It's still a draft, so staff can't see it until you publish it on <a href="${pageUrl('plans')}">Plan years</a>.</span>${back}</div>`;
    }
    if (y < now) {
      const note = !reportingEnded() ? ` Its reports can still be sent until ${fmtDate(dueDate(11))}.`
        : App.user.role === 'admin' ? '' : ' Its reports can no longer be changed, unless the admin returns one to you.';
      return `<div class="year-banner">${icon('history', 18)}<span>You're viewing the <strong>${y} plan</strong>, which has ended.${note}</span>${back}</div>`;
    }
    if (y > now) return `<div class="year-banner">${icon('calendarPlus', 18)}<span>You're viewing the <strong>${y} plan</strong>. Reporting starts in January ${y}.</span>${back}</div>`;
    return '';
  },

  /* ---------------- Shell (drawn by resources/views/layouts/app.blade.php) ---------------- */

  bindShell() {
    App.syncSidebar();
    // Notes when the person starts changing something on the page, so a change saved
    // elsewhere doesn't redraw the page under them (see onOtherTabChange).
    const main = $('#main');
    ['input', 'change'].forEach((t) => main.addEventListener(t, () => { App.pageEdited = true; }));
    main.addEventListener('click', (e) => { if (e.target.closest('form')) App.pageEdited = true; });
    $('#year-pick').addEventListener('change', async (e) => {
      if (App.beforeLeave && !App.beforeLeave()) { e.target.value = String(App.ctx.year); return; }
      try { await api.setYear(Number(e.target.value)); }
      catch (ex) { e.target.value = String(App.ctx.year); throw ex; } // back to the year still showing
      toast(`Now viewing the ${e.target.value} plan`);
      App.refresh();
    });
    /* Signing out asks first, so a stray click doesn't end the session. With unsaved changes the
       page's own "Leave without saving?" question is enough, so it isn't asked twice. */
    $('#logout').addEventListener('click', async () => {
      const unsaved = !!(App.hasUnsaved && App.hasUnsaved());
      if (App.beforeLeave && !App.beforeLeave()) return;
      if (!unsaved && !(await confirmDialog({ title: 'Sign out?', message: "You'll need your username and password to sign in again.", confirmLabel: 'Sign out' }))) return;
      App.leave();
      $('#logout-form').submit();
    });
    const sidebar = $('#sidebar'); const scrim = $('#scrim'); const menu = $('#menu');
    const setMenu = (open) => { sidebar.classList.toggle('open', open); scrim.hidden = !open; menu.setAttribute('aria-expanded', open); };
    menu.addEventListener('click', () => setMenu(!sidebar.classList.contains('open')));
    scrim.addEventListener('click', () => setMenu(false));
    $$('nav a', sidebar).forEach((a) => a.addEventListener('click', () => setMenu(false)));

    const bell = $('#bell'); const notes = $('#notes');
    bell.addEventListener('click', (e) => {
      e.stopPropagation();
      const open = notes.hidden; notes.hidden = !open; bell.setAttribute('aria-expanded', open);
    });
    document.addEventListener('click', (e) => { if (!e.target.closest('.bell-wrap')) { notes.hidden = true; bell.setAttribute('aria-expanded', 'false'); } });
    notes.addEventListener('click', async (e) => {
      if (e.target.closest('#mark-all')) {
        e.stopPropagation();
        await api.markNotificationsRead(null);
        App.refresh();
        return;
      }
      const a = e.target.closest('a[data-note]');
      if (!a) return;
      e.preventDefault();
      if (a.classList.contains('is-unread')) {
        App.showNoteRead(a);
        await api.markNotificationsRead([a.dataset.note]);
      }
      notes.hidden = true; bell.setAttribute('aria-expanded', 'false');
      App.go(a.getAttribute('href'));
    });

    const reset = $('#reset-demo');
    if (reset) reset.addEventListener('click', async () => {
      const ok = await confirmDialog({ title: 'Reset the demo data?', message: 'Every change saved in the database is cleared and the sample data comes back.', confirmLabel: 'Reset demo data', danger: true });
      if (!ok) return;
      try { await api.resetDemo(); toast('Demo data reset'); App.render(); }
      catch (ex) { toast(ex.message, 'error'); }
    });
  },

  /* Active nav item, badges, page crumb and notifications.
     ctx: fresher data than the page's own, when someone else saved a change. */
  updateChrome(route, ctx = App.ctx) {
    const u = App.user;
    $$('#sidebar nav a').forEach((a) => {
      const on = a.dataset.route === route;
      a.classList.toggle('is-on', on);
      if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    // The name and assigned area under the menu, in case they were just changed
    const name = $('#sidebar .su-text strong'); if (name) name.textContent = u.name;
    const about = $('#sidebar .su-about'); if (about) about.textContent = `${u.role === 'admin' ? 'Admin, ' : ''}${areaAndDivision(u)}`;
    const av = $('#sidebar .side-user .avatar'); if (av) av.textContent = initials(u.name);
    const view = VIEWS[route];
    $('#crumb').textContent = view.title;
    // The demo date, in the date style picked in Settings
    const dd = $('#demo-date');
    if (dd) {
      const d = fmtDate(today());
      dd.textContent = `Demo date: ${d}`;
      dd.dataset.tip = `The tracker pretends today is ${d} so the sample plan has data. Change TRACKER_DEMO_TODAY in the .env file.`;
    }
    // Year menu and the year under the office name
    const yp = $('#year-pick');
    yp.innerHTML = ctx.years.map((y) => `<option value="${y.year}" ${y.year === ctx.year ? 'selected' : ''}>${esc(App.yearLabel(y))}</option>`).join('');
    const st = (ctx.years.find((y) => y.year === ctx.year) || {}).status;
    $('#plan-year-label').textContent = `${ctx.year} plan${st === 'draft' ? ' (draft)' : st === 'none' ? ' (not created yet)' : ''}`;

    // Counts on the menu items
    const badge = {};
    if (u.role === 'admin') {
      badge.review = ctx.submissions.filter((s) => s.status === 'submitted').length;
      badge.allocation = Calc.reportable(ctx).filter((i) => Calc.allocationBalance(i, ctx.allocations[i.id]).state !== 'ok').length;
    } else {
      badge.report = Calc.overdueFor(ctx, u.id).length;
      badge.submissions = ctx.submissions.filter((s) => s.userId === u.id && s.status === 'returned').length;
    }
    $$('#sidebar nav a').forEach((a) => {
      const b = $('.nav-badge', a); const n = badge[a.dataset.route] || 0;
      b.hidden = !n; b.textContent = n > 99 ? '99+' : n;
    });

    // Notifications: one line per event, newest first (types turned off in Settings are hidden)
    const list = (ctx.notifications || []).filter((n) => Prefs.current.notify[n.type] !== false);
    const unread = list.filter((n) => !n.read).length;
    const count = $('.bell-count');
    count.hidden = !unread; count.textContent = unread > 99 ? '99+' : unread; count.dataset.n = unread;
    $('#bell').setAttribute('aria-label', unread ? `Notifications, ${unread} unread` : 'Notifications');
    const shown = list.slice(0, 60);
    $('#notes').innerHTML = `
      <div class="dd-head"><p class="dd-title">Notifications</p>
        ${unread ? '<button type="button" class="link-btn dd-mark" id="mark-all">Mark all as read</button>' : ''}</div>
      ${shown.length ? `<ul class="notes">${shown.map((n) => App.noteItem(n, ctx)).join('')}</ul>
        ${list.length > shown.length ? `<p class="muted dd-more">Showing the latest ${shown.length} of ${list.length}.</p>` : ''}`
      : '<p class="muted dd-empty">No notifications yet.</p>'}`;
  },

  /* Shows one notification as read straight away: no tint, no dot, one fewer in the bell count. */
  showNoteRead(a) {
    a.classList.remove('is-unread');
    const dot = $('.note-dot', a); if (dot) dot.remove();
    const count = $('.bell-count');
    const left = Math.max(0, (Number(count.dataset.n) || 0) - 1);
    count.dataset.n = left; count.hidden = !left; count.textContent = left > 99 ? '99+' : left;
    $('#bell').setAttribute('aria-label', left ? `Notifications, ${left} unread` : 'Notifications');
    if (!left) { const m = $('#mark-all'); if (m) m.remove(); }
  },

  /* One notification line: who did what, on which indicator, and when. */
  noteItem(n, ctx = App.ctx) {
    const actor = Calc.user(ctx, n.actorId) || { name: (ctx.deletedUsers || {})[n.actorId] || 'Someone' };
    const ind = Calc.byId(ctx, n.indicatorId);
    const sub = ctx.submissions.find((s) => s.id === n.submissionId);
    const month = n.month !== undefined ? MONTHS_LONG[n.month] : '';
    const who = `<strong>${esc(accountLabel(actor))}</strong>`;
    const value = sub && ind && n.type === 'submitted' ? ` (${esc(fmtValue(ind, sub.value))})` : '';
    const text = {
      submitted: `${who} submitted a report for ${month}${value}`,
      withdrew: `${who} withdrew a report for ${month}`,
      approved: `${who} approved your ${month} report`,
      returned: `${who} returned your ${month} report`,
      reopened: `${who} reopened your ${month} report for correction`,
      reminder: `${who} reminded you to submit your ${month} reports`,
    }[n.type] || `${who} updated a report`;
    const href = {
      submitted: pageUrl(`review?open=${n.submissionId}`),
      withdrew: pageUrl(`review?open=${n.submissionId}`),
      approved: pageUrl('submissions?status=approved'),
      returned: ind ? pageUrl(`report?month=${n.month}&focus=${ind.id}`) : pageUrl('submissions?status=returned'),
      reopened: ind ? pageUrl(`report?month=${n.month}&focus=${ind.id}`) : pageUrl('submissions'),
      reminder: pageUrl(`report?month=${n.month}`),
    }[n.type] || pageUrl('');
    return `<li><a href="${esc(href)}" data-note="${esc(n.id)}" class="note ${n.read ? '' : 'is-unread'}">
      ${UI.avatar(actor, 32)}
      <span class="note-body">
        <span class="note-text">${text}</span>
        ${ind ? `<span class="note-ind">${esc(ind.name)}</span>` : ''}
        ${n.type === 'returned' && n.comment ? `<span class="note-comment">“${esc(n.comment)}”</span>` : ''}
        <span class="note-time">${fmtDateTime(n.at)}</span>
      </span>
      ${n.read ? '' : '<span class="note-dot"><span class="sr-only">Unread</span></span>'}
    </a></li>`;
  },
};

document.addEventListener('DOMContentLoaded', () => App.boot());
