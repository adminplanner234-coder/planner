{{-- Users: the screen's code. It adds VIEWS['users'], which App (public/assets/js/core/app.js)
     draws with the data from /api/context. render(params) returns the HTML; mount(root, params) adds the events. --}}
<script>
@verbatim
/* ---------------------------------------------------------------- */
VIEWS['users'] = {
  title: 'Users',
  /* Two tabs: the accounts in use, and the Archive (?view=archive) with the ones that can't sign in anymore. */
  render(params) {
    const ctx = App.ctx;
    const archive = params.view === 'archive';
    const users = ctx.users.filter((u) => u.active !== archive).sort((a, b) => (a.role === b.role ? 0 : a.role === 'admin' ? -1 : 1) || a.division.localeCompare(b.division)
      || a.name.localeCompare(b.name) || personKey(a).localeCompare(personKey(b)) || a.area.localeCompare(b.area));
    const to = (u, area) => hashWith('allocation', { view: 'people', person: u.id, area: area ? u.id : '' });
    return `
      ${UI.pageHead('Users', archive
        ? 'Archived accounts can\'t sign in, but their reports and targets stay in the plans. Restore an account to use it again, or delete it permanently.'
        : 'Each assigned area has its own username and password, so its data stays separate. Select a name to see where they\'re assigned and what\'s allocated to them.',
        `<button type="button" class="btn btn-primary" id="add-user">${icon('plus', 16)}Add user</button>`)}
      <section class="panel">
        <div class="panel-head">
          <div id="u-view">${UI.segmented('Show', [
            { value: 'users', label: 'Users', count: ctx.users.filter((u) => u.active).length },
            { value: 'archive', label: 'Archive', count: ctx.users.filter((u) => !u.active).length },
          ], archive ? 'archive' : 'users')}</div>
          <div class="toolbar">
          <label class="search">${icon('search', 16)}<input id="q" type="search" placeholder="Search name, area or username" aria-label="Search users"></label>
          <label class="field-inline">Division ${UI.select('f-div', divisionOptions(), 'all')}</label>
        </div></div>
        ${users.length ? '' : UI.empty('archive', 'The Archive is empty', 'When someone leaves or changes areas, archive their account on the Users tab.')}
        <div class="table-wrap" ${users.length ? '' : 'hidden'}><table class="table table-hover table-users ${archive ? 'table-fit' : ''}">
          <thead><tr><th>Name</th><th>Username</th><th>Assigned area</th><th>Division</th><th>Role</th><th class="num">Indicators</th><th><span class="sr-only">Actions</span></th></tr></thead>
          <tbody>${users.map((u) => {
            const admin = u.role === 'admin';
            return `
            <tr data-name="${esc([u.name, u.email, u.area, u.username].join(' ').toLowerCase())}" data-div="${esc(u.division)}" data-person="${esc(`${u.role} ${personKey(u)}`)}">
              <td><span class="person">${UI.avatar(u, 28)}<span>${admin ? esc(u.name) : `<a class="name-link" href="${to(u)}" title="See what's allocated to ${esc(u.name)}">${esc(u.name)}</a>`}<span class="muted small block">${esc(u.email)}</span></span></span></td>
              <td>${esc(u.username)}</td>
              <td class="nowrap">${admin ? '<span class="muted">All areas</span>' : u.area ? `<a class="name-link" href="${to(u, true)}" aria-label="${esc(accountLabel(u))}: see the monthly targets">${esc(u.area)}</a>` : `<span class="text-warn">${icon('alert', 15)}Not set yet</span>`}</td>
              <td>${esc(u.division)}</td>
              <td>${admin ? '<span class="tag tag-strong">Admin</span>' : 'Employee'}</td>
              <td class="num">${admin ? '<span class="muted">All</span>' : Calc.indicatorsForUser(ctx, u.id).length}</td>
              <td class="actions">${archive
                ? `<button type="button" class="btn btn-ghost btn-small" data-restore="${u.id}" aria-label="Restore ${esc(accountLabel(u))}">${icon('undo', 15)}Restore</button>
                   <button type="button" class="btn btn-ghost btn-small is-danger" data-delete="${u.id}" aria-label="Delete ${esc(accountLabel(u))} permanently">${icon('trash', 15)}Delete permanently</button>`
                : `<button type="button" class="btn btn-ghost btn-small" data-edit="${u.id}" aria-label="Edit ${esc(u.name)}">${icon('edit', 15)}Edit</button>
                   ${u.id === App.user.id ? '' : `<button type="button" class="btn btn-ghost btn-small" data-archive="${u.id}" aria-label="Archive ${esc(accountLabel(u))}">${icon('archive', 15)}Archive</button>`}`}</td>
            </tr>`; }).join('')}</tbody></table></div>
        <p class="filter-empty" hidden>No accounts match. Clear the search or pick another division.</p>
      </section>`;
  },
  mount(root) {
    const ctx = App.ctx;
    const apply = () => {
      const q = $('#q', root).value.trim().toLowerCase(); const d = $('#f-div', root).value;
      let prev = null;
      $$('tbody tr', root).forEach((tr) => {
        tr.hidden = !((!q || q.split(/\s+/).every((w) => tr.dataset.name.includes(w))) && (d === 'all' || tr.dataset.div === d));
        if (tr.hidden) return;
        // The name shows once, on the person's first row; their other areas are listed under it.
        const more = !!prev && prev.dataset.person === tr.dataset.person;
        tr.classList.toggle('is-more', more);
        if (prev) prev.classList.toggle('has-more', more);
        prev = tr;
      });
      if (prev) prev.classList.remove('has-more');
      $('.filter-empty', root).hidden = !!prev || !$$('tbody tr', root).length;
    };
    $('#q', root).addEventListener('input', apply);
    $('#f-div', root).addEventListener('change', apply);
    apply();
    UI.bindSegmented($('#u-view', root), (v) => App.go(hashWith('users', { view: v === 'archive' ? 'archive' : '' })));
    $('#add-user', root).addEventListener('click', () => this.openForm([]));
    // Archive, Restore and Delete permanently. The button waits for the answer, so nothing is sent twice.
    const each = (name, run) => $$(`[data-${name}]`, root).forEach((b) => b.addEventListener('click', async () => {
      b.disabled = true;
      try { await run(Calc.user(ctx, b.dataset[name])); }
      catch (ex) { toast(ex.message, 'error'); }
      b.disabled = false;
    }));
    each('archive', (u) => this.archive(u));
    each('restore', async (u) => {
      await api.restoreAccount(u.id);
      toast(`${accountLabel(u)} can sign in again`);
      App.refresh();
    });
    each('delete', (u) => this.deleteForever(u));
    $$('[data-edit]', root).forEach((b) => b.addEventListener('click', async () => {
      const u = Calc.user(ctx, b.dataset.edit);
      b.disabled = true; App.busy(true); // the form opens once the passwords are in
      try {
        await this.openForm(ctx.users.filter((x) => x.role === u.role && personKey(x) === personKey(u)).sort((a, c) => a.area.localeCompare(c.area)));
      } catch (ex) { toast(ex.message, 'error'); }
      b.disabled = false; App.busy(false);
    }));
  },

  async archive(u) {
    const others = App.ctx.users.filter((x) => x.id !== u.id && x.active && x.role === u.role && personKey(x) === personKey(u)).map((x) => x.area).sort();
    const ok = await confirmDialog({
      title: 'Archive this account?',
      message: `<strong>${esc(accountLabel(u))}</strong> won't be able to sign in. The reports and targets stay in the plans, and you can restore the account from the Archive.`
        + (others.length ? `<br><br>Their ${others.length === 1 ? 'account' : 'accounts'} for ${esc(this.listed(others))} ${others.length === 1 ? 'stays' : 'stay'} active.` : ''),
      confirmLabel: 'Archive',
    });
    if (!ok) return;
    await api.archiveAccount(u.id);
    toast(`${accountLabel(u)} moved to the Archive`);
    App.refresh();
  },

  /* Deleting can't be undone and takes the person's reports out of every plan, so it first shows what would go. */
  async deleteForever(u) {
    const r = await api.accountRecords(u.id);
    const parts = [
      r.reports && plural(r.reports, 'report'), r.files && plural(r.files, 'proof file'),
      r.indicators && `targets on ${plural(r.indicators, 'indicator')}`, r.activities && plural(r.activities, 'activity', 'activities'),
    ].filter(Boolean);
    const ok = await confirmDialog({
      title: 'Delete this account permanently?',
      message: `<strong>${esc(accountLabel(u))}</strong> will be deleted${parts.length
        ? `, with everything in it: ${esc(this.listed(parts))}${r.years.length ? `, from the ${esc(this.listed(r.years.map(String)))} ${r.years.length === 1 ? 'plan' : 'plans'}` : ''}.` : '. It has no reports or targets.'}`
        + (r.approved ? `<br><br><strong>The accomplishments in those plans will go down,</strong> because ${plural(r.approved, 'approved report')} won't count anymore. To keep them, leave the account in the Archive.` : '')
        + "<br><br>This can't be undone.",
      confirmLabel: 'Delete permanently',
      danger: true,
    });
    if (!ok) return;
    await api.deleteAccount(u.id);
    toast(`${accountLabel(u)} was deleted permanently`);
    App.refresh();
  },

  /* "NC Loon, NC Tubigon and NC Ubay" */
  listed(items) {
    return items.length > 1 ? `${items.slice(0, -1).join(', ')} and ${items[items.length - 1]}` : items.join('');
  },

  /* Add or edit a person, with a line for each assigned area: username, area and password side by side.
     One button saves everything together. accounts: their saved accounts, or [] for someone new.
     The current passwords are shown, so the admin can look one up or change it. */
  async openForm(accounts) {
    const current = accounts.length ? await api.accountPasswords(accounts.map((a) => a.id)) : {};
    const ctx = App.ctx;
    const isNew = !accounts.length;
    const p = accounts[0] || { name: '', email: '', division: 'SDD', role: 'employee' };
    const ids = accounts.map((a) => a.id);
    const self = ids.includes(App.user.id);
    const mixed = new Set(accounts.map((a) => a.division)).size > 1;
    // The list, plus any area an admin typed in before.
    let saving = false;
    const areas = [...ASSIGNED_AREAS, ...[...new Set(ctx.users.map((x) => x.area))].filter((x) => x && !ASSIGNED_AREAS.includes(x)).sort()]
      .map((x) => ({ value: x, label: x, hint: '' }));
    const wrap = openModal({
      title: isNew ? 'Add user' : `Edit ${p.name}`,
      size: 'lg',
      beforeClose: () => !saving, // the passwords still have to be shown
      body: `<form id="user-form" class="form" novalidate>
        <div class="field-row">
          <label class="field"><span>Full name</span><input id="u-name" type="text" value="${esc(p.name)}" autocomplete="off" required></label>
          <label class="field"><span>Email (the sign-in details are sent here)</span><input id="u-email" type="email" value="${esc(p.email)}" autocomplete="off" required></label>
        </div>
        <p class="info-note" id="u-note" hidden></p>
        <div class="field-row">
          <label class="field"><span>Division</span>${UI.select('u-div', [...(mixed ? [{ value: '', label: 'Keep the division of each area' }] : []), ...DIVISIONS.map((d) => ({ value: d.id, label: d.name }))], mixed ? '' : p.division)}</label>
          <label class="field"><span>Role</span>${UI.select('u-role', [{ value: 'employee', label: 'Employee' }, { value: 'admin', label: 'Admin' }], p.role, self ? 'disabled title="You can\'t change your own role"' : accounts.length > 1 ? 'disabled title="The role can only change while they have one assigned area"' : '')}</label>
        </div>
        <div class="field"><span id="accts-label">Accounts</span>
          <div class="accts" role="group" aria-labelledby="accts-label">
            <div class="lines" id="accts"></div>
            <div class="accts-foot"><button type="button" class="btn btn-secondary btn-small" id="add-acct">${icon('plus', 15)}Add another area</button><span class="muted small" id="accts-help"></span></div>
          </div></div>
        <label class="check"><input type="checkbox" id="u-send" ${isNew ? 'checked' : ''}> Email the sign-in details to this person after saving</label>
        <p class="form-error" role="alert" hidden></p>
      </form>`,
      footer: `<button type="button" class="btn btn-ghost" data-close>Cancel</button><button type="submit" form="user-form" class="btn btn-primary" id="u-save"></button>`,
    });
    const box = $('#accts', wrap);
    const name = $('#u-name', wrap); const email = $('#u-email', wrap); const role = $('#u-role', wrap); const err = $('.form-error', wrap);
    const lines = []; let made = 0;
    const isAdmin = () => role.value === 'admin';
    const areaOf = (l) => (isAdmin() ? '' : l.area);

    // A new line fills in its username and password once there's an area (or, for an admin, a name).
    // It stops filling in the username when someone types their own.
    const takenBy = (l) => [...ctx.users.filter((x) => !ids.includes(x.id)).map((x) => x.username), ...lines.filter((x) => x !== l).map((x) => x.user.value)];
    const fill = (l) => {
      if (l.saved || !(isAdmin() ? name.value.trim() && l === lines[0] : l.area)) return;
      if (l.auto) l.user.value = suggestUsername(name.value, areaOf(l), takenBy(l));
      if (!l.pass.value) $('.pw-generate', l.el).click();
    };
    // A saved username only follows a change of area, and only if it's still the one that was filled in.
    const follow = (l, before) => {
      if (l.saved && same(l.user.value, suggestUsername(p.name, before, takenBy(l)))) l.user.value = suggestUsername(name.value, areaOf(l), takenBy(l));
      else fill(l);
    };
    const same = (a, b) => a.toLowerCase() === b.toLowerCase();
    const isBlank = (l) => !l.saved && !isAdmin() && !l.area && !l.user.value.trim() && !l.pass.value;
    // The lines that get saved. An admin has one account; empty lines are skipped.
    const used = () => { const list = isAdmin() ? lines.slice(0, 1) : lines.filter((l) => !isBlank(l)); return list.length ? list : lines.slice(0, 1); };

    const refresh = () => {
      const admin = isAdmin();
      err.hidden = true; // whatever was wrong is being changed
      $$('.is-invalid', wrap).forEach((x) => x.classList.remove('is-invalid'));
      $('.accts', wrap).classList.toggle('is-admin', admin);
      lines.forEach((l, i) => { l.el.hidden = admin && i > 0; });
      $('#add-acct', wrap).hidden = admin;
      $('#accts-help', wrap).textContent = admin ? 'Admins see every assigned area.'
        : isNew ? 'The username and password fill in when you choose the area. Empty lines are skipped.'
          : lines.some((l) => l.saved && !l.current) ? 'A password set before this version can\'t be shown. Set a new one and it will show here.'
            : 'These are the current passwords. Type over one to change it.';
      const n = used().length;
      $('#u-save', wrap).textContent = !isNew ? 'Save all' : n > 1 ? `Create ${n} accounts` : 'Create account';
      // This person's accounts that aren't in this form, found by email.
      const key = email.value.trim().toLowerCase();
      const theirs = key ? ctx.users.filter((x) => !ids.includes(x.id) && personKey(x) === key) : [];
      const names = theirs.map((x) => (x.area || (x.role === 'admin' ? 'all areas (admin)' : 'no area yet')) + (x.active ? '' : ' (in the Archive)')).join(', ');
      const note = $('#u-note', wrap);
      note.hidden = !theirs.length;
      note.innerHTML = theirs.length ? `${icon('info', 16)}<span>${esc(theirs[0].name)} already has ${theirs.length === 1 ? 'an account' : 'accounts'} for ${esc(names)}. ${isNew ? 'What you add here goes with those.' : 'A new name or email here changes those too.'}</span>` : '';
      areas.forEach((o) => { o.hint = [...theirs, ...lines].some((x) => x.area === o.value) ? 'Already added' : ''; });
    };

    const addLine = (acct, focus) => {
      const n = ++made;
      const el = document.createElement('div');
      el.className = 'line';
      el.innerHTML = `
        <div class="field"><label for="acct-${n}-user">Username</label><input id="acct-${n}-user" type="text" value="${esc(acct ? acct.username : '')}" autocomplete="off" autocapitalize="off" spellcheck="false"></div>
        ${UI.combo({ id: `acct-${n}-area`, label: 'Assigned area', value: acct && acct.area, valueLabel: acct && acct.area, placeholder: 'Choose an area', searchLabel: 'Search, or type a new area' })}
        <div class="field all-areas"><span>Assigned area</span><span class="ro">All areas</span></div>
        ${UI.passwordField({ id: `acct-${n}-pass`, label: 'Password', value: (acct && current[acct.id]) || '', show: !!(acct && current[acct.id]), generate: 'icon', autocomplete: 'new-password', placeholder: acct ? 'Not changed' : '' })}
        ${acct ? `<label class="check" data-tip="Untick to move this account to the Archive, so it can't sign in"><input type="checkbox" ${acct.active ? 'checked' : ''} ${acct.id === App.user.id ? 'disabled' : ''}>Active</label>`
          : `<button type="button" class="icon-btn line-x" aria-label="Remove this line" data-tip="Remove">${icon('x', 16)}</button>`}`;
      box.append(el);
      const l = { el, saved: acct, current: (acct && current[acct.id]) || '', area: acct ? acct.area : '', auto: true, user: $('input', el), pass: $('.pw-wrap input', el), active: $('.check input', el) };
      lines.push(l);
      l.user.addEventListener('input', () => { l.auto = !l.user.value; refresh(); });
      l.pass.addEventListener('input', refresh);
      UI.bindCombo($('.combo', el), areas, l.area, (o) => { const before = l.area; l.area = o.value; follow(l, before); refresh(); },
        { addNew: (t) => t.trim().split(/\s+/).filter(Boolean).map((w) => (/^nc$/i.test(w) ? 'NC' : w[0].toUpperCase() + w.slice(1))).join(' '), newHint: 'Add as a new area' });
      const x = $('.line-x', el);
      if (x) x.addEventListener('click', () => {
        lines.splice(lines.indexOf(l), 1); el.remove();
        if (!lines.length) addLine(null);
        refresh(); $('#add-acct', wrap).focus();
      });
      refresh();
      if (focus) $('.combo-btn', el).focus();
    };
    accounts.forEach((a) => addLine(a));
    if (isNew) { addLine(null); addLine(null); }

    $('#add-acct', wrap).addEventListener('click', () => { if (!isNew) $('#u-send', wrap).checked = true; addLine(null, true); });
    name.addEventListener('input', () => { lines.forEach(fill); refresh(); });
    email.addEventListener('input', refresh);
    role.addEventListener('change', () => { lines.forEach((l) => follow(l, isAdmin() ? l.area : '')); refresh(); });

    $('#user-form', wrap).addEventListener('submit', async (e) => {
      e.preventDefault();
      if (saving) return;
      const list = used();
      const save = $('#u-save', wrap); const label = save.textContent;
      const done = () => { saving = false; save.disabled = false; save.textContent = label; };
      saving = true; save.disabled = true;
      try {
        const saved = await api.savePerson({
          name: name.value, email: email.value, division: $('#u-div', wrap).value, role: role.value,
          accounts: list.map((l) => ({ id: l.saved ? l.saved.id : '', username: l.user.value, area: l.area, password: l.pass.value === l.current ? '' : l.pass.value, active: l.saved ? l.active.checked : true })),
        });
        // Whatever the person signs in with that's new to them is shown, and emailed if ticked.
        // Ticked with nothing changed, it sends their current details again.
        const all = saved.map((u, i) => ({ ...u, password: list[i].pass.value || list[i].current }));
        const changed = all.filter((u) => u.signInChanged);
        const tell = changed.length || !$('#u-send', wrap).checked ? changed : all.filter((u) => u.active);
        // The accounts are saved by now, so if the email fails the details are still shown, with the reason.
        let emailed = false; let problem = '';
        if (tell.length && $('#u-send', wrap).checked) {
          save.textContent = 'Sending the email…';
          try { await api.sendCredentials(tell); emailed = true; } catch (ex) { problem = ex.message; }
        }
        done();
        closeModal();
        if (tell.length) this.showCredentials(tell, { emailed, problem });
        else toast('Changes saved');
        App.refresh();
      } catch (ex) {
        done();
        err.textContent = ex.message; err.hidden = false;
        $$('.is-invalid', wrap).forEach((x) => x.classList.remove('is-invalid'));
        const l = list[ex.row];
        const input = l && { user: l.user, pass: l.pass, area: $('.combo-btn', l.el) }[ex.field];
        if (input) { input.closest('.field').classList.add('is-invalid'); input.focus(); }
        err.scrollIntoView({ block: 'nearest' });
      }
    });
  },

  /* After saving: the message the person gets, with the details of each new or changed account.
     An admin's own password is shown only here; employees' can be looked up again with Edit. problem: why the email wasn't sent, if it was meant to be. */
  showCredentials(accounts, { emailed, problem = '' }) {
    const person = accounts[0];
    const msg = credentialsMessage(person, accounts);
    const made = accounts.filter((u) => u.isNew).length;
    const wrap = openModal({
      title: made ? `${plural(made, 'account')} created` : accounts.some((u) => u.signInChanged) ? 'Sign-in details changed' : 'Sign-in details',
      size: accounts.length > 1 ? 'md' : 'sm',
      body: `<p class="form-error" id="cred-problem" role="alert" ${problem ? '' : 'hidden'}>${problem ? `The email wasn't sent. ${esc(problem)}` : ''}</p>
        <p class="confirm-text" id="cred-about">${emailed
          ? `This was emailed to <strong>${esc(msg.to)}</strong>.`
          : `Send this to ${esc(person.name)} yourself.${person.role === 'admin' && person.password ? ' The password isn\'t shown again after you close this.' : ''}`}</p>
        <div class="mail">
          <p class="mail-subject">${esc(msg.subject)}</p>
          <p>${esc(msg.intro)}</p>
          ${msg.accounts.map((rows, i) => `<dl class="cred-box">${rows.map(([k, v]) => `<div><dt>${esc(k)}</dt><dd>${k === 'Password' && !accounts[i].password ? `<span class="muted">${esc(v)}</span>` : esc(v)}</dd></div>`).join('')}</dl>`).join('')}
          ${msg.outro ? `<p class="muted small">${esc(msg.outro)}</p>` : ''}
        </div>`,
      footer: `${emailed ? '' : `<button type="button" class="btn btn-secondary" id="cred-email">${icon('send', 16)}${problem ? 'Try the email again' : 'Email'}</button>`}
        <button type="button" class="btn btn-secondary" id="cred-copy">${icon('file', 16)}Copy</button>
        <button type="button" class="btn btn-primary" data-close>Done</button>`,
    });
    $('#cred-copy', wrap).addEventListener('click', async () => { await copyText(msg.text); toast('Sign-in details copied'); });
    const em = $('#cred-email', wrap);
    if (em) em.addEventListener('click', async () => {
      const error = $('#cred-problem', wrap);
      em.disabled = true;
      try {
        await api.sendCredentials(accounts);
        error.hidden = true;
        $('#cred-about', wrap).innerHTML = `This was emailed to <strong>${esc(msg.to)}</strong>.`;
        toast(`Sign-in details emailed to ${msg.to}`);
        App.refresh();
      } catch (ex) {
        error.textContent = `The email wasn't sent. ${ex.message}`; error.hidden = false;
        em.disabled = false;
      }
    });
  },
};
@endverbatim
</script>
