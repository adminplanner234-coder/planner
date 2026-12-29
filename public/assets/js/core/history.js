/* ==========================================================================
   history.js: how History entries read, shared by the History page,
   the "Recent activity" panels and the review popup (both roles)
   --------------------------------------------------------------------------
   Admins see everything in the plan year. Employees see what they did and
   what was done to their reports, targets and account.
   Entries are grouped by day, newest first, and can be filtered by type,
   person, indicator, report month, date and words.
   ========================================================================== */

const HISTORY_TYPES = [
  { id: 'report',   label: 'Reports',    icon: 'edit',         match: ['report.'] },
  { id: 'review',   label: 'Reviews',    icon: 'review',       match: ['review.'] },
  { id: 'target',   label: 'Targets',    icon: 'sliders',      match: ['indicator.', 'allocation.'] },
  { id: 'activity', label: 'Activities and budget', short: 'Activities', icon: 'wallet', match: ['activity.', 'budget.'] },
  { id: 'account',  label: 'Accounts',   icon: 'users',        match: ['user.', 'self.'] },
  { id: 'plan',     label: 'Plan years and reminders', short: 'Plan', icon: 'calendarPlus', match: ['plan.', 'reminder.'] },
  { id: 'access',   label: 'Sign-ins',   icon: 'logout',       match: ['session.'] },
];

const History = {
  typeOf(e) {
    return HISTORY_TYPES.find((t) => t.match.some((m) => e.action.startsWith(m))) || HISTORY_TYPES[0];
  },

  /* Turns one entry into a sentence. Returns { html, text, note, open } */
  describe(ctx, e) {
    const me = App.user.id;
    const r = e.refs || {};
    const nameOf = (id, fallback) => (Calc.user(ctx, id) || {}).name || (ctx.deletedUsers || {})[id] || fallback || 'Someone';
    // Which of the person's assigned areas it was, as in "Maria Santos (NC Tubigon)".
    const areaOf = (id) => { const u = id !== me && Calc.user(ctx, id); return u && u.area ? ` (${esc(u.area)})` : ''; };
    const actor = e.userId === me ? 'You' : nameOf(e.userId);
    const area = areaOf(r.aboutUserId);
    const aboutName = nameOf(r.aboutUserId, r.aboutName);
    const whose = r.aboutUserId === me ? 'your' : `${aboutName}'s`;
    const whom = r.aboutUserId === me ? 'you' : aboutName;
    const month = r.month !== undefined && r.month !== null ? MONTHS_LONG[r.month] : '';
    const ind = Calc.byId(ctx, r.indicatorId);
    const indName = r.indicatorName || (ind && ind.name) || 'an indicator';
    const val = r.value !== undefined && r.value !== null && ind ? ` (${fmtValue(ind, r.value)})` : '';
    const B = (t) => `<strong>${esc(t)}</strong>${t === actor && t !== 'You' ? areaOf(e.userId) : ''}`;
    const Q = (t) => `<em>${esc(t)}</em>`;
    let html; let note = '';
    switch (e.action) {
      case 'report.submitted': html = `${B(actor)} submitted the ${month} report for ${Q(indName)}${esc(val)}`; break;
      case 'report.draft':     html = `${B(actor)} saved a draft of the ${month} report for ${Q(indName)}${esc(val)}`; break;
      case 'report.withdrew':  html = `${B(actor)} withdrew the ${month} report for ${Q(indName)}`; break;
      case 'review.approved':  html = `${B(actor)} approved ${esc(whose)} ${month} report${area} for ${Q(indName)}${esc(val)}`; break;
      case 'review.returned':  html = `${B(actor)} returned ${esc(whose)} ${month} report${area} for ${Q(indName)}`; note = r.comment ? `“${r.comment}”` : ''; break;
      case 'review.reopened':  html = `${B(actor)} reopened ${esc(whose)} ${month} report${area} for ${Q(indName)} for correction`; break;
      case 'reminder.sent':    html = `${B(actor)} reminded ${B(whom)}${area} to submit the ${month} reports`; break;
      case 'indicator.added':  html = `${B(actor)} added the indicator ${Q(indName)}`; break;
      case 'indicator.edited': html = `${B(actor)} edited the indicator ${Q(indName)}`; note = e.detail; break;
      case 'indicator.deleted': html = `${B(actor)} deleted the indicator ${Q(indName)}`; break;
      case 'allocation.saved':
        html = r.indicatorName
          ? `${B(actor)} split the target for ${Q(indName)} between ${esc((r.staffNames || []).join(', ') || 'no one')}`
          : `${B(actor)} ${esc((e.detail || 'split the targets').replace(/^./, (c) => c.toLowerCase()))}`;
        break;
      case 'activity.added':   html = `${B(actor)} added the activity ${Q(r.activity)}`; break;
      case 'activity.edited':  html = `${B(actor)} edited the activity ${Q(r.activity)}`; break;
      case 'activity.deleted': html = `${B(actor)} deleted the activity ${Q(r.activity)}`; break;
      case 'budget.added':     html = `${B(actor)} allocated ${esc(fmtMoney(r.amount))} to ${Q(r.expense)} for the activity ${Q(r.activity)}`; note = r.source ? `Fund source: ${r.source}` : r.particulars; break;
      case 'budget.edited':    html = `${B(actor)} changed a budget allocation to ${esc(fmtMoney(r.amount))} for ${Q(r.expense)}, under the activity ${Q(r.activity)}`; note = r.source ? `Fund source: ${r.source}` : r.particulars; break;
      case 'budget.deleted':   html = `${B(actor)} deleted a budget allocation of ${esc(fmtMoney(r.amount))}${r.expense ? ` for ${Q(r.expense)}` : ''} from the activity ${Q(r.activity)}`; note = r.source ? `Fund source: ${r.source}` : r.particulars; break;
      case 'user.added':       html = `${B(actor)} created an account for ${B(whom)}${area}`; note = e.detail; break;
      case 'user.edited':      html = `${B(actor)} edited ${esc(whose)} account${area}`; note = e.detail; break;
      case 'user.password':    html = `${B(actor)} set a new password for ${B(whom)}${area}`; break;
      case 'user.credentials': html = `${B(actor)} emailed the sign-in details to ${B(whom)}${area}`; break;
      case 'user.archived':    html = `${B(actor)} moved ${esc(whose)} account${area} to the Archive`; break;
      case 'user.restored':    html = `${B(actor)} restored ${esc(whose)} account${area} from the Archive`; break;
      case 'user.deleted':     html = `${B(actor)} permanently deleted the account of ${B(whom)}`; note = e.detail; break;
      case 'self.profile':     html = `${B(actor)} updated ${e.userId === me ? 'your' : 'their'} profile`; break;
      case 'self.password':    html = `${B(actor)} changed ${e.userId === me ? 'your' : 'their'} password`; break;
      case 'session.signin':   html = `${B(actor)} signed in`; break;
      case 'plan.created':     html = `${B(actor)} created the ${esc(r.planYear)} plan`; note = e.detail; break;
      case 'plan.published':   html = `${B(actor)} published the ${esc(r.planYear)} plan for staff`; break;
      case 'plan.unpublished': html = `${B(actor)} moved the ${esc(r.planYear)} plan back to draft`; break;
      case 'plan.deleted':     html = `${B(actor)} deleted the ${esc(r.planYear)} draft plan`; break;
      default:                 html = `${B(actor)} ${esc(e.action)}`; note = e.detail;
    }
    const text = html.replace(/<[^>]+>/g, '').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#39;/g, "'");
    return { html, text, note, open: this.openAction(ctx, e) };
  },

  /* Where an entry leads: the report, the indicator, the account... */
  openAction(ctx, e) {
    const r = e.refs || {};
    const admin = App.user.role === 'admin';
    if (r.submissionId && ctx.submissions.some((s) => s.id === r.submissionId)) {
      if (admin) return { label: 'Open report', run: () => ReviewPopup.open(r.submissionId) };
      if (r.aboutUserId === App.user.id) return { label: 'Open report', run: () => App.go(pageUrl(`report?month=${r.month}&focus=${r.indicatorId}`)) };
    }
    const ind = Calc.byId(ctx, r.indicatorId);
    if (ind && (e.action.startsWith('indicator.') || e.action.startsWith('allocation.'))) {
      if (admin) return { label: 'Open targets', run: () => App.go(pageUrl(`allocation?ind=${ind.id}`)) };
      if (Calc.assignees(ctx, ind).includes(App.user.id)) return { label: 'Open indicator', run: () => UI.indicatorDetail(ctx, ind, { userId: App.user.id }, 'your own targets and reports') };
    }
    if (/^(activity|budget)\./.test(e.action) && r.aboutUserId === App.user.id) return { label: 'Open activities', run: () => App.go(pageUrl('activities')) };
    if (admin && e.action.startsWith('user.')) return { label: 'Open users', run: () => App.go(pageUrl(e.action === 'user.archived' ? 'users?view=archive' : 'users')) };
    if (admin && e.action.startsWith('plan.')) return { label: 'Open plan years', run: () => App.go(pageUrl('plans')) };
    return null;
  },

  dayLabel(iso) {
    const d = new Date(iso);
    const t = today();
    const sameDay = (a, b) => a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
    const y = new Date(t); y.setDate(t.getDate() - 1);
    const weekday = d.toLocaleDateString('en-US', { weekday: 'long' });
    if (sameDay(d, t)) return `Today, ${fmtDate(d)}`;
    if (sameDay(d, y)) return `Yesterday, ${fmtDate(d)}`;
    return `${weekday}, ${fmtDate(d)}`;
  },

  /* A compact list for dashboards and popups. */
  compactList(ctx, entries, { withDate = true } = {}) {
    if (!entries.length) return '<p class="muted">Nothing yet.</p>';
    return `<ul class="hist-compact">${entries.map((e) => {
      const d = this.describe(ctx, e); const t = this.typeOf(e);
      return `<li><span class="hist-ic">${icon(t.icon, 15)}</span>
        <span class="hist-main"><span class="hist-text">${d.html}</span>${d.note ? `<span class="hist-note">${esc(d.note)}</span>` : ''}</span>
        <span class="hist-when">${withDate ? fmtDateTime(e.at) : fmtTime(e.at)}</span></li>`;
    }).join('')}</ul>`;
  },

  recentPanel(ctx, n = 6) {
    const list = ctx.history.slice(0, n);
    return `<section class="panel">
      <div class="panel-head"><h2>Recent activity</h2><a href="${pageUrl('history')}">See full history</a></div>
      ${this.compactList(ctx, list)}
    </section>`;
  },
};
