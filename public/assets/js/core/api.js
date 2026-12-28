/* ==========================================================================
   api.js: talks to the Laravel backend
   --------------------------------------------------------------------------
   Every screen talks to the data only through this object. It has the same
   methods as the prototype's mock backend, but each one now calls the
   Laravel routes in routes/web.php, and the data lives in MySQL.
   A method that fails throws an Error with the server's message, which the
   screens show in the form or as a red toast.
   ========================================================================== */

const MAX_FILE_MB = APP.config.maxFileMb;
const MAX_FILE_DESC = APP.config.maxFileDescription; // characters in a proof file's optional description

const api = (() => {
  const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  async function call(method, path, body) {
    const opts = {
      method,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    };
    if (body instanceof FormData) opts.body = body;
    else if (body !== undefined) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    let res;
    try { res = await fetch(`${APP.base}/api/${path}`, opts); }
    catch (e) { throw new Error("Can't reach the server. Check that it's running, then try again."); }
    // Signed out (or the page was open too long): go back to the sign-in page.
    if (res.status === 401 || res.status === 419) {
      location.href = APP.loginUrl;
      throw new Error('Sign in again to continue.');
    }
    const data = await res.json().catch(() => null);
    // Some errors also say which part of the form to fix, e.g. { message, row, field }.
    if (!res.ok) throw Object.assign(new Error((data && data.message) || 'Something went wrong. Try again.'), { row: data && data.row, field: data && data.field });
    if (method !== 'GET') api.changed();
    return data;
  }
  const get = (path) => call('GET', path);
  const post = (path, body = {}) => call('POST', path, body);

  /* Several tabs or computers can have the tracker open at once. Each save tells the other tabs
     in this browser right away, and every open page also checks the server now and then, so the
     bell and the menu counts catch up with what others did. */
  const REV_KEY = CONFIG.storageKey + ':rev';

  return {
    /* ---------------- Everything a screen needs ---------------- */

    // GET /api/context
    loadContext: () => get('context'),

    // POST /api/year { year }
    setYear: (y) => post('year', { year: Number(y) }),

    /* ---------------- Plan years (admins) ---------------- */

    createPlan: ({ year, fromYear, baselines = {}, keepStaff }) => post('plans', { year, fromYear, baselines, keepStaff }),
    setPlanStatus: (y, status) => call('PATCH', `plans/${y}`, { status }),
    planSummaries: () => get('plans'),
    planData: (y) => get(`plans/${y}`),
    deletePlan: (y) => call('DELETE', `plans/${y}`),

    /* ---------------- Monthly reports ---------------- */

    saveSubmissions: (entries, submit) => post('submissions/batch', { entries, submit: !!submit }),
    withdrawSubmission: (id) => post(`submissions/${encodeURIComponent(id)}/withdraw`),
    reviewSubmissions: (ids, decision, comment) => post('submissions/review', { ids, decision, comment }),
    reopenSubmission: (id) => post(`submissions/${encodeURIComponent(id)}/reopen`),
    sendReminders: (userIds, month) => post('reminders', { userIds, month }),

    /* ---------------- Proof files ---------------- */

    // POST /api/files (multipart upload: file + optional description) -> { id, name, size, type, description }
    async uploadFile(file, description = '') {
      if (file.size > MAX_FILE_MB * 1048576) throw new Error(`${file.name} is larger than ${MAX_FILE_MB} MB. Attach a smaller file.`);
      const form = new FormData();
      form.append('file', file);
      form.append('description', String(description || '').trim().slice(0, MAX_FILE_DESC));
      return post('files', form);
    },

    // GET /api/files/:id -> the file, or null if it isn't on the server
    async getFile(id) {
      if (!id) return null;
      try {
        const res = await fetch(`${APP.base}/api/files/${encodeURIComponent(id)}`, { credentials: 'same-origin' });
        return res.ok ? await res.blob() : null;
      } catch (e) { return null; }
    },

    /* ---------------- Personal settings ---------------- */

    savePreferences: (patch) => call('PATCH', 'me/preferences', patch),
    resetPreferences: (keys) => post('me/preferences/reset', { keys }),
    updateProfile: ({ name }) => call('PATCH', 'me', { name }),
    changePassword: (current, next) => post('me/password', { current, next }),

    /* ---------------- Notifications ---------------- */

    markNotificationsRead: (ids) => post('notifications/read', { ids }),

    /* ---------------- Indicators & targets (admins) ---------------- */

    saveIndicator: (ind) => (ind.id ? call('PUT', `indicators/${encodeURIComponent(ind.id)}`, ind) : post('indicators', ind)),
    deleteIndicator: (id) => call('DELETE', `indicators/${encodeURIComponent(id)}`),
    saveAllocation: (indicatorId, allocation) => call('PUT', `allocations/${encodeURIComponent(indicatorId)}`, { allocation }),

    /* ---------------- Activities & budget ---------------- */

    // { id?, activity, from, to, allocations: [{ id?, uacs, amount, source }] }
    saveActivity: (a) => (a.id ? call('PUT', `activities/${encodeURIComponent(a.id)}`, a) : post('activities', a)),
    deleteActivity: (id) => call('DELETE', `activities/${encodeURIComponent(id)}`),

    /* ---------------- Users (admins) ---------------- */

    // A person and all of their accounts, saved together: { name, email, division, role, accounts: [{ id?, username, area, password?, active }] }
    savePerson: (person) => call('PUT', 'people', person),
    // The current passwords of these employee accounts, for the edit form: { id: password }, '' for one that isn't known.
    accountPasswords: (userIds) => get(`people/passwords?${userIds.map((id) => `ids[]=${encodeURIComponent(id)}`).join('&')}`),
    // One email with the details of each account: [{ id, password }].
    sendCredentials: (accounts) => post('people/send-credentials', {
      userIds: accounts.map((u) => u.id),
      passwords: Object.fromEntries(accounts.filter((u) => u.password).map((u) => [u.id, u.password])),
    }),

    /* ---------------- Demo data ---------------- */

    resetDemo: () => post('demo/reset'),

    /* ---------------- Keeping open pages up to date ---------------- */

    // Tells the other tabs in this browser that something was saved.
    changed() { try { localStorage.setItem(REV_KEY, Date.now() + Math.random().toString(36).slice(2, 6)); } catch (e) { /* ignore */ } },

    // Calls fn when another tab saved a change, or the server has changes this page hasn't seen.
    onOtherTabChange(fn) {
      window.addEventListener('storage', (e) => { if (e.key === REV_KEY) fn(); });
      setInterval(async () => {
        if (document.hidden || !App.ctx) return;
        try {
          const { rev } = await get('revision');
          if (rev && rev !== App.ctx.rev) { App.ctx.rev = rev; fn(); }
        } catch (e) { /* offline for a moment: try again next time */ }
      }, 20000);
    },
  };
})();
