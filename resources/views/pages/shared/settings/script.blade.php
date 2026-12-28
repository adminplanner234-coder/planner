{{-- Settings: the screen's code. It adds VIEWS['settings'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
const SETTINGS_TABS = [
  { id: 'appearance', label: 'Appearance', icon: 'palette' },
  { id: 'display', label: 'Display', icon: 'monitor' },
  { id: 'notifications', label: 'Notifications', icon: 'bell' },
  { id: 'account', label: 'Account', icon: 'user' },
];

const NOTIFY_TYPES = {
  admin: [
    { id: 'submitted', title: 'New reports', desc: 'When someone submits a report for your review' },
    { id: 'withdrew', title: 'Withdrawn reports', desc: 'When someone takes back a report they submitted' },
  ],
  employee: [
    { id: 'approved', title: 'Approved reports', desc: 'When the admin approves one of your reports' },
    { id: 'returned', title: 'Returned reports', desc: 'When the admin sends a report back with a comment' },
    { id: 'reopened', title: 'Reopened reports', desc: 'When the admin unlocks an approved report for correction' },
    { id: 'reminder', title: 'Reminders', desc: 'When the admin reminds you to submit your reports' },
  ],
};

function choiceCard(name, value, current, title, desc, preview = '') {
  return `<label class="choice">
    <input type="radio" name="${name}" value="${esc(value)}" ${String(current) === String(value) ? 'checked' : ''}>
    ${preview}
    <span class="choice-name">${title}<span class="tick">${icon('check', 16)}</span></span>
    ${desc ? `<span class="choice-desc">${desc}</span>` : ''}
  </label>`;
}

function miniPreview(kind) {
  const cls = kind === true || kind === 'dark' ? 'tp-dark' : kind === 'pink' ? 'tp-pink' : '';
  return `<span class="tp ${cls}" aria-hidden="true"><span class="tp-side"></span><span class="tp-main"><i></i><i></i><i></i></span></span>`;
}

VIEWS['settings'] = {
  title: 'Settings',
  render(params) {
    const tab = SETTINGS_TABS.some((t) => t.id === params.tab) ? params.tab : 'appearance';
    return `
      ${UI.pageHead('Settings', 'These settings are yours alone. Everyone else keeps their own.',
        '<span class="save-state" id="save-state" aria-live="polite">Changes save automatically</span>')}
      <div class="settings">
        <nav class="panel set-nav" aria-label="Settings sections">
          ${SETTINGS_TABS.map((t) => `<a href="${pageUrl(`settings?tab=${t.id}`)}" class="${t.id === tab ? 'is-on' : ''}" ${t.id === tab ? 'aria-current="page"' : ''}>${icon(t.icon, 18)}${t.label}</a>`).join('')}
        </nav>
        <div class="set-body">${this[tab](Prefs.current)}</div>
      </div>`;
  },

  /* ---------------- Appearance ---------------- */
  appearance(p) {
    return `
      <section class="panel set-group">
        <h2>Theme</h2>
        <p class="set-desc">Choose a light or dark look. Dark is easier on the eyes in a dim room. Soft pink uses warm, low-glare colors and softer text for long hours at the screen.</p>
        <div class="choices" role="radiogroup" aria-label="Theme">
          ${choiceCard('theme', 'light', p.theme, 'Light', 'Bright background', miniPreview(false))}
          ${choiceCard('theme', 'dark', p.theme, 'Dark', 'Dark background', miniPreview(true))}
          ${choiceCard('theme', 'pink', p.theme, 'Soft pink', 'Warm and low-glare, for long screen time', miniPreview('pink'))}
          ${choiceCard('theme', 'system', p.theme, 'Match system', 'Follows your device setting', `<span class="tp-pair" aria-hidden="true">${miniPreview(false)}${miniPreview(true)}</span>`)}
        </div>
      </section>
      <section class="panel set-group">
        <h2>Accent color</h2>
        <p class="set-desc">Used for buttons, links, the menu and charts. Status colors (green, amber and red) stay the same so they always mean the same thing.</p>
        <div class="swatches" role="radiogroup" aria-label="Accent color">
          ${ACCENTS.map((a) => `<label class="swatch" title="${a.name}${a.note ? ' (' + a.note + ')' : ''}">
            <input type="radio" name="accent" value="${a.id}" ${p.accent === a.id ? 'checked' : ''}>
            <span class="dot" style="background:${a.hex}">${icon('check', 18)}</span>${a.name}</label>`).join('')}
        </div>
      </section>
      <section class="panel set-group">
        <h2>Font</h2>
        <p class="set-desc">The typeface for all text. Fonts other than the system font are downloaded the first time you pick them.</p>
        <div class="font-opts" role="radiogroup" aria-label="Font">
          ${FONTS.map((f) => `<label class="font-opt">
            <input type="radio" name="font" value="${f.id}" ${p.font === f.id ? 'checked' : ''}>
            <span class="fo-name">${f.name}<span>${f.note}</span></span>
            <span class="fo-sample" style="font-family:${f.family}">The office is at 87% of target pace through April.</span>
          </label>`).join('')}
        </div>
      </section>
      <div><button type="button" class="btn btn-ghost" data-reset="theme,accent,font">${icon('refresh', 16)}Reset appearance to default</button></div>`;
  },

  /* ---------------- Display ---------------- */
  display(p) {
    const sample = new Date(today()); sample.setHours(16, 35);
    const dateExamples = {
      mdy: `${MONTHS[sample.getMonth()]} ${sample.getDate()}, ${sample.getFullYear()}`,
      dmy: `${sample.getDate()} ${MONTHS[sample.getMonth()]} ${sample.getFullYear()}`,
      numeric: `${pad2(sample.getMonth() + 1)}/${pad2(sample.getDate())}/${sample.getFullYear()}`,
      iso: `${sample.getFullYear()}-${pad2(sample.getMonth() + 1)}-${pad2(sample.getDate())}`,
    };
    const pages = NAV[App.user.role].filter((n) => n.route !== 'settings');
    return `
      <section class="panel set-group">
        <h2>Layout and text</h2>
        <p class="set-desc">Make text bigger, fit more on the screen, or give the page more room.</p>
        <div class="set-row">
          <div class="set-label">Text size<span>Changes the size of all text</span></div>
          <div>
            <div data-pref="textSize">${UI.segmented('Text size', [
              { value: '90', label: 'Small' }, { value: '100', label: 'Default' },
              { value: '112', label: 'Large' }, { value: '125', label: 'Extra large' },
            ], String(p.textSize))}</div>
            <p class="muted" style="margin-top:10px">Juan, you're at 87% of your target pace through April.</p>
          </div>
        </div>
        <div class="set-row">
          <div class="set-label">Density<span>How much space sits around tables and panels</span></div>
          <div class="choices" role="radiogroup" aria-label="Density">
            ${choiceCard('density', 'comfortable', p.density, 'Comfortable', 'More space, easier to scan')}
            ${choiceCard('density', 'compact', p.density, 'Compact', 'Fits more rows on the screen')}
          </div>
        </div>
        <div class="set-row">
          <div class="set-label">Side menu<span>On computer screens</span></div>
          <div class="choices" role="radiogroup" aria-label="Side menu">
            ${choiceCard('sidebar', 'expanded', p.sidebar, 'Expanded', 'Icons and names')}
            ${choiceCard('sidebar', 'collapsed', p.sidebar, 'Collapsed', 'Icons only, more room for content')}
          </div>
        </div>
        <div class="set-row">
          <div class="set-label">Motion<span>Animations such as bars filling in</span></div>
          <div class="choices" role="radiogroup" aria-label="Motion">
            ${choiceCard('motion', 'system', p.motion, 'Follow device setting', 'Plays unless your device asks for less motion')}
            ${choiceCard('motion', 'reduce', p.motion, 'Reduce motion', 'Turns animations off')}
          </div>
        </div>
      </section>
      <section class="panel set-group">
        <h2>Date, time and start page</h2>
        <p class="set-desc">How dates and times are written across the tracker, and which page opens after you sign in.</p>
        <div class="set-row">
          <label class="set-label" for="pref-date">Date format</label>
          <div>${UI.select('pref-date', [
            { value: 'mdy', label: dateExamples.mdy }, { value: 'dmy', label: dateExamples.dmy },
            { value: 'numeric', label: dateExamples.numeric + ' (month/day/year)' }, { value: 'iso', label: dateExamples.iso },
          ], p.dateFormat, 'data-pref="dateFormat" style="max-width:320px"')}</div>
        </div>
        <div class="set-row">
          <div class="set-label">Time format</div>
          <div class="choices" role="radiogroup" aria-label="Time format">
            ${choiceCard('timeFormat', '12', p.timeFormat, '12-hour', '4:35 PM')}
            ${choiceCard('timeFormat', '24', p.timeFormat, '24-hour', '16:35')}
          </div>
        </div>
        <div class="set-row">
          <label class="set-label" for="pref-start">Start page<span>Opens after you sign in</span></label>
          <div>${UI.select('pref-start', pages.map((n) => ({ value: n.route, label: n.label })), p.startPage || pages[0].route, 'data-pref="startPage" style="max-width:320px"')}</div>
        </div>
      </section>
      <div><button type="button" class="btn btn-ghost" data-reset="textSize,density,sidebar,motion,dateFormat,timeFormat,startPage">${icon('refresh', 16)}Reset display to default</button></div>`;
  },

  /* ---------------- Notifications ---------------- */
  notifications(p) {
    const types = NOTIFY_TYPES[App.user.role] || [];
    return `
      <section class="panel set-group">
        <h2>Notifications in the bell</h2>
        <p class="set-desc">Pick what shows in the bell at the top of the page. Turning one off also leaves it out of the unread count. Turn it back on to see those notifications again.</p>
        ${types.map((t) => `<label class="switch">
          <span class="sw-text"><strong>${t.title}</strong><span>${t.desc}</span></span>
          <input type="checkbox" data-notify="${t.id}" ${p.notify[t.id] !== false ? 'checked' : ''} aria-label="${t.title}">
        </label>`).join('')}
      </section>`;
  },

  /* ---------------- Account ---------------- */
  account() {
    const u = App.user;
    const admin = u.role === 'admin';
    const head = `<div class="profile-head">${UI.avatar(u, 52)}<span><strong>${esc(u.name)}</strong><span class="muted">${admin ? `Admin, ${esc(u.division)}` : esc(areaAndDivision(u))}</span></span></div>`;
    if (!admin) {
      // Employees don't manage their own account: the admin creates it and sets the password.
      return `
        <section class="panel set-group">
          <h2>Your account</h2>
          ${head}
          <dl class="ro-list">
            <div><dt>Full name</dt><dd>${esc(u.name)}</dd></div>
            <div><dt>Assigned area</dt><dd>${esc(u.area || 'Not set yet')}</dd></div>
            <div><dt>Username (used to sign in)</dt><dd>${esc(u.username)}</dd></div>
            <div><dt>Email</dt><dd>${esc(u.email)}</dd></div>
            <div><dt>Division</dt><dd>${esc(u.division)}</dd></div>
            <div><dt>Role</dt><dd>Employee</dd></div>
          </dl>
          <p class="info-note">${icon('info', 16)}<span>Your admin manages your account, including your password. If anything here is wrong or you need a new password, ask your admin.</span></p>
        </section>
        <section class="panel set-group">
          <h2>Sign out</h2>
          <p class="set-desc">Sign out of the tracker on this device.</p>
          <div><button type="button" class="btn btn-secondary" id="set-logout">${icon('logout', 16)}Sign out</button></div>
        </section>`;
    }
    return `
      <section class="panel set-group">
        <h2>Profile</h2>
        ${head}
        <form id="profile-form" class="form form-narrow" novalidate>
          <label class="field"><span>Full name</span><input id="pf-name" type="text" value="${esc(u.name)}" autocomplete="name" required></label>
          <div class="field"><span>Username (used to sign in)</span><div class="ro">${esc(u.username)}</div></div>
          <div class="field"><span>Email</span><div class="ro">${esc(u.email)}</div></div>
          <p class="field-help">Change usernames, emails, divisions and roles on the Users screen.</p>
          <p class="form-error" hidden></p>
          <div><button type="submit" class="btn btn-primary">Save profile</button></div>
        </form>
      </section>
      <section class="panel set-group">
        <h2>Your password</h2>
        <p class="set-desc">Use at least 8 characters. To set a password for someone else, edit their account on the Users screen.</p>
        <form id="pw-form" class="form form-narrow" novalidate>
          ${UI.passwordField({ id: 'pw-cur', label: 'Current password', autocomplete: 'current-password' })}
          ${UI.passwordField({ id: 'pw-new', label: 'New password', autocomplete: 'new-password', generate: true })}
          ${UI.passwordField({ id: 'pw-conf', label: 'Confirm new password', autocomplete: 'new-password' })}
          <p class="form-error" hidden></p>
          <div><button type="submit" class="btn btn-primary">Change password</button></div>
        </form>
      </section>
      <section class="panel set-group">
        <h2>Sign out</h2>
        <p class="set-desc">Sign out of the tracker on this device.</p>
        <div><button type="button" class="btn btn-secondary" id="set-logout">${icon('logout', 16)}Sign out</button></div>
      </section>`;
  },

  mount(root) {
    const state = $('#save-state', root);
    let timer = null;
    const saved = () => {
      state.innerHTML = `${icon('check', 15)}Saved`;
      state.classList.add('is-saved');
      clearTimeout(timer);
      timer = setTimeout(() => { state.textContent = 'Changes save automatically'; state.classList.remove('is-saved'); }, 2000);
    };
    const save = async (patch) => {
      const next = await api.savePreferences(patch);
      App.ctx.prefs = next;
      Prefs.apply(next);
      App.updateChrome('settings');
      saved();
    };

    // Radio choices: theme, accent, font, density, sidebar, motion, time format
    $$('input[type=radio][name]', root).forEach((r) => r.addEventListener('change', () => {
      if (!r.checked) return;
      // Picking Soft pink also switches the accent to Rose, so the whole page is pink. It can be changed after.
      if (r.name === 'theme' && r.value === 'pink' && Prefs.current.accent !== 'rose') {
        save({ theme: 'pink', accent: 'rose' }).then(() => {
          const sw = $('input[name="accent"][value="rose"]', root); if (sw) sw.checked = true;
        });
        return;
      }
      save({ [r.name]: r.value });
    }));
    // Text size buttons
    $$('[data-pref] .segmented', root).forEach((seg) => {
      const key = seg.parentElement.dataset.pref;
      UI.bindSegmented(seg.parentElement, (v) => save({ [key]: key === 'textSize' ? Number(v) : v }));
    });
    // Dropdowns: date format, start page
    $$('select[data-pref]', root).forEach((s) => s.addEventListener('change', () => save({ [s.dataset.pref]: s.value })));
    // Notification switches
    $$('[data-notify]', root).forEach((c) => c.addEventListener('change', () => save({ notify: { [c.dataset.notify]: c.checked } })));
    // Reset buttons
    $$('[data-reset]', root).forEach((b) => b.addEventListener('click', async () => {
      const next = await api.resetPreferences(b.dataset.reset.split(','));
      App.ctx.prefs = next;
      Prefs.apply(next);
      toast('Settings reset to default');
      App.refresh();
    }));
    // Load every font so the samples show in their own typeface
    if ($('.font-opts', root)) FONTS.forEach((f) => Prefs.loadFont(f.id));

    // Account
    const profile = $('#profile-form', root);
    if (profile) profile.addEventListener('submit', async (e) => {
      e.preventDefault();
      const err = $('.form-error', profile);
      try {
        await api.updateProfile({ name: $('#pf-name', profile).value });
        toast('Profile saved');
        App.refresh();
      } catch (ex) { err.textContent = ex.message; err.hidden = false; }
    });
    const pw = $('#pw-form', root);
    // A generated password is filled into the confirm box too.
    if (pw) $('#pw-new', pw).addEventListener('pw-generated', (e) => { const c = $('#pw-conf', pw); c.value = e.target.value; c.type = 'text'; });
    if (pw) pw.addEventListener('submit', async (e) => {
      e.preventDefault();
      const err = $('.form-error', pw);
      err.hidden = true;
      if ($('#pw-new', pw).value !== $('#pw-conf', pw).value) { err.textContent = 'The new passwords don\'t match. Type the same password in both boxes.'; err.hidden = false; return; }
      try {
        await api.changePassword($('#pw-cur', pw).value, $('#pw-new', pw).value);
        pw.reset();
        toast('Password changed');
      } catch (ex) { err.textContent = ex.message; err.hidden = false; }
    });
    const out = $('#set-logout', root);
    if (out) out.addEventListener('click', () => $('#logout').click());
  },
};
@endverbatim
</script>
