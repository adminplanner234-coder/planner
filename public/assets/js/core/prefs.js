/* ==========================================================================
   prefs.js: personal settings (appearance, display, notifications)
   --------------------------------------------------------------------------
   Each person's choices are saved with their account (api.savePreferences)
   and applied to the page by setting attributes on <html>, which the CSS
   reads: data-theme, data-accent, data-font, data-density, data-sidebar,
   data-motion, plus the --fs text-size variable.
   ========================================================================== */

const DEFAULT_PREFS = {
  theme: 'light',          // light | dark | pink | system
  accent: 'blue',          // see ACCENTS
  ownAccent: '',           // the accent the person picked themselves, to go back to after Soft pink
  font: 'default',         // see FONTS
  textSize: 100,           // percent: 90 | 100 | 112 | 125
  density: 'comfortable',  // comfortable | compact
  sidebar: 'expanded',     // expanded | collapsed
  motion: 'system',        // system | reduce
  dateFormat: 'mdy',       // mdy | dmy | numeric | iso
  timeFormat: '12',        // 12 | 24
  startPage: '',           // a route; empty = the first menu item
  notify: { submitted: true, withdrew: true, approved: true, returned: true, reopened: true, reminder: true },
};

const ACCENTS = [
  { id: 'blue',   name: 'Blue',   hex: '#1F64C8', note: 'Default' },
  { id: 'sky',    name: 'Sky',    hex: '#0274B3' },
  { id: 'indigo', name: 'Indigo', hex: '#4B49D1' },
  { id: 'teal',   name: 'Teal',   hex: '#127A7A' },
  { id: 'violet', name: 'Violet', hex: '#6E3CC2' },
  { id: 'slate',  name: 'Slate',  hex: '#475569' },
  { id: 'rose',   name: 'Rose',   hex: '#B12F61' },
];

const FONTS = [
  { id: 'default', name: 'Public Sans and Archivo', note: 'Default', family: "'Public Sans Variable', 'Public Sans', system-ui, sans-serif", display: "'Archivo Variable', 'Archivo', system-ui, sans-serif" },
  { id: 'inter', name: 'Inter', note: 'Neutral and compact', family: "'Inter Variable', 'Inter', system-ui, sans-serif",
    css: ['https://cdn.jsdelivr.net/npm/@fontsource-variable/inter@5/index.css'] },
  { id: 'atkinson', name: 'Atkinson Hyperlegible', note: 'Easiest to read, made for low vision', family: "'Atkinson Hyperlegible', system-ui, sans-serif",
    css: ['https://cdn.jsdelivr.net/npm/@fontsource/atkinson-hyperlegible@5/400.css', 'https://cdn.jsdelivr.net/npm/@fontsource/atkinson-hyperlegible@5/700.css'] },
  { id: 'system', name: 'System font', note: "Your device's own font, loads fastest", family: "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif" },
];

const Prefs = {
  current: JSON.parse(JSON.stringify(DEFAULT_PREFS)),

  merge(saved) {
    const p = { ...JSON.parse(JSON.stringify(DEFAULT_PREFS)), ...(saved || {}) };
    p.notify = { ...DEFAULT_PREFS.notify, ...((saved && saved.notify) || {}) };
    return p;
  },

  isDark(p) {
    if (p.theme === 'dark') return true;
    if (p.theme === 'system') { try { return matchMedia('(prefers-color-scheme: dark)').matches; } catch (e) { return false; } }
    return false;
  },

  /* What to save when a theme is picked. Soft pink also switches the accent to Rose, so the whole page is
     pink; any other theme brings back the accent from before. Rose stays only if the person picked it. */
  forTheme(theme) {
    const p = this.current;
    const own = p.ownAccent || (p.accent === 'rose' ? DEFAULT_PREFS.accent : p.accent);
    return { theme, accent: theme === 'pink' ? 'rose' : p.accent === 'rose' ? own : p.accent, ownAccent: own };
  },

  /* What to save when an accent is picked. Rose is part of Soft pink, so there it isn't a choice to keep. */
  forAccent(accent) {
    return accent === 'rose' && this.current.theme === 'pink' ? { accent } : { accent, ownAccent: accent };
  },

  loadFont(id) {
    const f = FONTS.find((x) => x.id === id);
    (f && f.css || []).forEach((href) => {
      if (document.querySelector(`link[data-font="${href}"]`)) return;
      const l = document.createElement('link');
      l.rel = 'stylesheet'; l.href = href; l.dataset.font = href;
      document.head.appendChild(l);
    });
  },

  /* Applies settings to the page right away. */
  apply(saved) {
    const p = this.merge(saved);
    this.current = p;
    const root = document.documentElement;
    // Soft pink is its own theme: warm, low-glare light colors for long hours at the screen.
    root.dataset.theme = p.theme === 'pink' ? 'pink' : this.isDark(p) ? 'dark' : 'light';
    root.dataset.accent = ACCENTS.some((a) => a.id === p.accent) ? p.accent : 'blue';
    root.dataset.density = p.density;
    root.dataset.sidebar = p.sidebar;
    root.dataset.motion = p.motion;
    root.style.setProperty('--fs', String((Number(p.textSize) || 100) / 100));
    const font = FONTS.find((x) => x.id === p.font) || FONTS[0];
    this.loadFont(font.id);
    root.style.setProperty('--font-body', font.family);
    root.style.setProperty('--font-display', font.display || font.family);
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', root.dataset.theme === 'dark' ? '#070C16' : root.dataset.theme === 'pink' ? '#F6B7CF' : (ACCENTS.find((a) => a.id === root.dataset.accent) || ACCENTS[0]).hex);
    // Remember the look on this device so the sign-in page matches.
    try { localStorage.setItem(CONFIG.storageKey + ':ui', JSON.stringify(p)); } catch (e) { /* ignore */ }
    if (typeof App !== 'undefined' && App.syncSidebar) App.syncSidebar();
  },

  /* Before anyone signs in, use the last look chosen on this device. */
  applyDevice() {
    let saved = null;
    try { saved = JSON.parse(localStorage.getItem(CONFIG.storageKey + ':ui') || 'null'); } catch (e) { saved = null; }
    this.apply(saved);
  },
};

// "Match system" follows the device when it switches between light and dark.
try {
  matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    if (Prefs.current.theme === 'system') Prefs.apply(Prefs.current);
  });
} catch (e) { /* older browsers */ }

// Signed in: the person's own settings come with the page, so the right look shows straight away.
// On the sign-in page: the last look chosen on this device.
if (window.APP && APP.prefs) Prefs.apply(APP.prefs); else Prefs.applyDevice();

