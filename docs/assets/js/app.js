/* Modulate Documentation Site — Core UI Controls, Theme Sync, Syntax Highlight, Command Palette & DX */
(() => {
  'use strict';

  const THEME_KEY = 'modulate-docs-theme-v4';
  const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const systemDarkMq = window.matchMedia('(prefers-color-scheme: dark)');

  const SUN_SVG =
    '<svg class="theme-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
    '<circle cx="12" cy="12" r="4"/>' +
    '<path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>' +
    '</svg>';

  const MOON_SVG =
    '<svg class="theme-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
    '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>' +
    '</svg>';

  const SEARCH_SVG =
    '<svg class="palette-icon" width="15" height="15" viewBox="0 0 20 20" fill="none" aria-hidden="true">' +
    '<circle cx="9" cy="9" r="6" stroke="currentColor" stroke-width="2"/>' +
    '<path d="M13.5 13.5L17.5 17.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>' +
    '</svg>';

  function getSystemTheme() {
    return systemDarkMq.matches ? 'dark' : 'light';
  }

  function getStoredTheme() {
    try {
      const value = localStorage.getItem(THEME_KEY);
      return value === 'dark' || value === 'light' ? value : null;
    } catch {
      return null;
    }
  }

  function setStoredTheme(value) {
    try {
      if (value === null) localStorage.removeItem(THEME_KEY);
      else localStorage.setItem(THEME_KEY, value);
    } catch {
      // Ignore storage errors (private mode / blocked site data).
    }
  }

  function applyTheme(theme, metaValue) {
    document.documentElement.setAttribute('data-theme', theme);
    const meta = document.querySelector('meta[name="color-scheme"]');
    if (meta) {
      meta.setAttribute('content', metaValue || theme);
    }
    const btn = document.getElementById('theme-toggle');
    if (btn) {
      btn.innerHTML = theme === 'dark' ? SUN_SVG : MOON_SVG;
      btn.setAttribute('aria-pressed', String(theme === 'dark'));
      btn.setAttribute('aria-label', theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme');
      btn.setAttribute('title', theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme');
    }
  }

  function syncThemeFromState() {
    const stored = getStoredTheme();
    if (stored) {
      applyTheme(stored, stored);
    } else {
      applyTheme(getSystemTheme(), 'light dark');
    }
  }

  function initTheme() {
    syncThemeFromState();

    const btn = document.getElementById('theme-toggle');
    if (btn) {
      btn.addEventListener('click', () => {
        const current = document.documentElement.getAttribute('data-theme') || getSystemTheme();
        const target = current === 'dark' ? 'light' : 'dark';
        const sys = getSystemTheme();
        if (target === sys) {
          setStoredTheme(null);
          applyTheme(target, 'light dark');
        } else {
          setStoredTheme(target);
          applyTheme(target, target);
        }
      });
    }

    if (typeof systemDarkMq.addEventListener === 'function') {
      systemDarkMq.addEventListener('change', () => {
        if (!getStoredTheme()) {
          applyTheme(getSystemTheme(), 'light dark');
        }
      });
    }

    window.addEventListener('storage', (event) => {
      if (event.key === THEME_KEY || event.key === null) {
        syncThemeFromState();
      }
    });
  }

  function escapeText(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  /* Zero-dependency single-pass syntax highlighter (php, bash, yaml) */
  const PHP_TOKEN_RE =
    /(\/\*[\s\S]*?\*\/|\/\/[^\n]*|#(?!\[)[^\n]*)|('(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*")|(\$[A-Za-z_][A-Za-z0-9_]*)|\b(namespace|use|class|interface|trait|enum|case|extends|implements|public|private|protected|function|return|new|readonly|final|abstract|static|const|void|int|string|bool|array|float|mixed|object|self|parent|true|false|null|match|if|elseif|else|foreach|for|while|as|try|catch|throw|fn)\b|\b([A-Z][A-Za-z0-9_]*)\b|\b(\d+(?:\.\d+)?)\b/g;

  const BASH_TOKEN_RE =
    /(#[^\n]*)|('(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*")|(\$\{[^}]+\}|\$[A-Za-z_][A-Za-z0-9_]*)|((?:^|\n)[ \t]*(?:\$[ \t]+)?(?:composer|php artisan|php|git|npm|npx|node|vendor\/bin\/pest|vendor\/bin\/phpstan|vendor\/bin\/pint|curl|cd)\b)|((?<=\s)--?[A-Za-z0-9][A-Za-z0-9-]*(?:=[^\s]*)?)/g;

  const YAML_TOKEN_RE =
    /(#[^\n]*)|('(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*")|((?:^|\n)[ \t]*(?:-[ \t]+)?[A-Za-z0-9_.-]+(?=:))|\b(true|false|null|\d+(?:\.\d+)?)\b/g;

  const JSON_TOKEN_RE =
    /("(?:\\.|[^"\\])*"(?=\s*:))|("(?:\\.|[^"\\])*")|\b(true|false|null)\b|(-?\d+(?:\.\d+)?)/g;

  function highlightPhp(raw) {
    let out = '';
    let last = 0;
    PHP_TOKEN_RE.lastIndex = 0;
    let m;
    while ((m = PHP_TOKEN_RE.exec(raw)) !== null) {
      out += escapeText(raw.slice(last, m.index));
      const tok = escapeText(m[0]);
      if (m[1]) out += `<span class="tok-com">${tok}</span>`;
      else if (m[2]) out += `<span class="tok-str">${tok}</span>`;
      else if (m[3]) out += `<span class="tok-var">${tok}</span>`;
      else if (m[4]) out += `<span class="tok-kw">${tok}</span>`;
      else if (m[5]) out += `<span class="tok-type">${tok}</span>`;
      else if (m[6]) out += `<span class="tok-num">${tok}</span>`;
      else out += tok;
      last = m.index + m[0].length;
    }
    out += escapeText(raw.slice(last));
    return out;
  }

  function highlightBash(raw) {
    let out = '';
    let last = 0;
    BASH_TOKEN_RE.lastIndex = 0;
    let m;
    while ((m = BASH_TOKEN_RE.exec(raw)) !== null) {
      out += escapeText(raw.slice(last, m.index));
      const full = m[0];
      if (m[1]) out += `<span class="tok-com">${escapeText(full)}</span>`;
      else if (m[2]) out += `<span class="tok-str">${escapeText(full)}</span>`;
      else if (m[3]) out += `<span class="tok-var">${escapeText(full)}</span>`;
      else if (m[4]) {
        const prefixMatch = full.match(/^(\s*(?:\$\s+)?)(.*)$/s);
        if (prefixMatch) {
          out += `${escapeText(prefixMatch[1])}<span class="tok-cmd">${escapeText(prefixMatch[2])}</span>`;
        } else {
          out += `<span class="tok-cmd">${escapeText(full)}</span>`;
        }
      } else if (m[5]) out += `<span class="tok-flag">${escapeText(full)}</span>`;
      else out += escapeText(full);
      last = m.index + full.length;
    }
    out += escapeText(raw.slice(last));
    return out;
  }

  function highlightYaml(raw) {
    let out = '';
    let last = 0;
    YAML_TOKEN_RE.lastIndex = 0;
    let m;
    while ((m = YAML_TOKEN_RE.exec(raw)) !== null) {
      out += escapeText(raw.slice(last, m.index));
      const full = m[0];
      if (m[1]) out += `<span class="tok-com">${escapeText(full)}</span>`;
      else if (m[2]) out += `<span class="tok-str">${escapeText(full)}</span>`;
      else if (m[3]) {
        const splitMatch = full.match(/^([\s\n]*(?:-[ \t]+)?)([A-Za-z0-9_.-]+)$/);
        if (splitMatch) {
          out += `${escapeText(splitMatch[1])}<span class="tok-key">${escapeText(splitMatch[2])}</span>`;
        } else {
          out += `<span class="tok-key">${escapeText(full)}</span>`;
        }
      } else if (m[4]) out += `<span class="tok-num">${escapeText(full)}</span>`;
      else out += escapeText(full);
      last = m.index + full.length;
    }
    out += escapeText(raw.slice(last));
    return out;
  }

  function highlightJson(raw) {
    let out = '';
    let last = 0;
    JSON_TOKEN_RE.lastIndex = 0;
    let m;
    while ((m = JSON_TOKEN_RE.exec(raw)) !== null) {
      out += escapeText(raw.slice(last, m.index));
      const tok = escapeText(m[0]);
      if (m[1]) out += `<span class="tok-key">${tok}</span>`;
      else if (m[2]) out += `<span class="tok-str">${tok}</span>`;
      else if (m[3]) out += `<span class="tok-kw">${tok}</span>`;
      else if (m[4]) out += `<span class="tok-num">${tok}</span>`;
      else out += tok;
      last = m.index + m[0].length;
    }
    out += escapeText(raw.slice(last));
    return out;
  }

  function highlightElement(el, lang, force = false) {
    if (!el) return;
    if (!force && el.dataset.highlighted === '1') return;
    const normalized = String(lang || el.getAttribute('data-lang') || '').toLowerCase();
    const raw = el.textContent || '';
    if (normalized === 'php') {
      el.innerHTML = highlightPhp(raw);
      el.dataset.highlighted = '1';
    } else if (normalized === 'bash' || normalized === 'sh' || normalized === 'shell') {
      el.innerHTML = highlightBash(raw);
      el.dataset.highlighted = '1';
    } else if (normalized === 'yaml' || normalized === 'yml') {
      el.innerHTML = highlightYaml(raw);
      el.dataset.highlighted = '1';
    } else if (normalized === 'json') {
      el.innerHTML = highlightJson(raw);
      el.dataset.highlighted = '1';
    }
  }

  function initSyntaxHighlighting() {
    document.querySelectorAll('pre code[data-lang]').forEach((code) => {
      highlightElement(code, code.getAttribute('data-lang'));
    });
  }

  function initReducedMotionSvg() {
    if (!prefersReducedMotion) return;
    document.querySelectorAll('svg').forEach((svg) => {
      if (typeof svg.pauseAnimations === 'function') {
        try {
          svg.pauseAnimations();
        } catch {
          // Ignore browsers that throw on hidden SVGs.
        }
      }
    });
  }

  function initMobileNav() {
    const toggle = document.getElementById('mobile-menu-toggle');
    const nav = document.getElementById('site-nav');
    if (!toggle || !nav) return;

    function setOpen(open) {
      nav.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', String(open));
      toggle.textContent = open ? 'Close' : 'Menu';
    }

    toggle.addEventListener('click', (event) => {
      event.stopPropagation();
      setOpen(!nav.classList.contains('is-open'));
    });

    nav.addEventListener('click', (event) => {
      if (event.target.closest('a')) {
        setOpen(false);
      }
    });

    document.addEventListener('click', (event) => {
      if (!nav.classList.contains('is-open')) return;
      if (!event.target.closest('.site-header')) {
        setOpen(false);
      }
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && nav.classList.contains('is-open')) {
        setOpen(false);
        toggle.focus();
      }
    });

    const desktopMq = window.matchMedia('(min-width: 961px)');
    const handleDesktopChange = (e) => {
      if (e.matches && nav.classList.contains('is-open')) {
        setOpen(false);
      }
    };
    if (typeof desktopMq.addEventListener === 'function') {
      desktopMq.addEventListener('change', handleDesktopChange);
    }
  }

  function initScrollChrome() {
    const header = document.querySelector('.site-header');
    let progressBar = document.querySelector('.scroll-progress-bar');

    if (!progressBar) {
      const wrap = document.createElement('div');
      wrap.className = 'scroll-progress';
      wrap.setAttribute('aria-hidden', 'true');
      progressBar = document.createElement('div');
      progressBar.className = 'scroll-progress-bar';
      wrap.appendChild(progressBar);
      document.body.prepend(wrap);
    }

    let ticking = false;
    function updateScroll() {
      const scrollY = window.scrollY;
      if (header) {
        header.classList.toggle('is-scrolled', scrollY > 10);
      }
      const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
      const ratio = maxScroll > 0 ? Math.min(1, Math.max(0, scrollY / maxScroll)) : 0;
      progressBar.style.transform = `scaleX(${ratio})`;
      ticking = false;
    }

    window.addEventListener(
      'scroll',
      () => {
        if (!ticking) {
          window.requestAnimationFrame(updateScroll);
          ticking = true;
        }
      },
      { passive: true }
    );

    updateScroll();
  }

  function initScrollReveals() {
    document.querySelectorAll('[data-reveal]').forEach((el) => {
      el.classList.add('is-revealed');
    });
  }

  let toastTimer = null;
  function showToast(message) {
    let toast = document.getElementById('modulate-toast');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'modulate-toast';
      toast.className = 'copy-toast';
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');
      document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.classList.add('is-visible');
    if (toastTimer) window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => {
      toast.classList.remove('is-visible');
    }, 1700);
  }

  async function writeClipboard(text) {
    try {
      await navigator.clipboard.writeText(text);
    } catch {
      const fallback = document.createElement('textarea');
      fallback.value = text;
      fallback.style.position = 'fixed';
      fallback.style.opacity = '0';
      document.body.appendChild(fallback);
      fallback.select();
      document.execCommand('copy');
      document.body.removeChild(fallback);
    }
  }

  function enhanceCodeWindows() {
    document.querySelectorAll('.code-window').forEach((win) => {
      const bar = win.querySelector('.code-bar');
      const code = win.querySelector('pre code');
      if (!bar || !code) return;
      if (bar.querySelector('.copy-btn, .sim-btn, [data-copy], [data-copy-target]')) return;

      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'copy-btn';
      btn.textContent = 'Copy';
      btn.addEventListener('click', async () => {
        const text = code.textContent.trim();
        if (!text) return;
        await writeClipboard(text);
        const orig = btn.textContent;
        btn.textContent = '✓ Copied';
        btn.classList.add('copied');
        showToast('Copied code snippet');
        window.setTimeout(() => {
          btn.textContent = orig;
          btn.classList.remove('copied');
        }, 1500);
      });
      const existingActions = bar.querySelector('.code-bar-actions');
      if (existingActions) {
        existingActions.appendChild(btn);
      } else if (bar.children.length >= 2) {
        const rightMeta = bar.children[1];
        const actions = document.createElement('div');
        actions.className = 'code-bar-actions';
        bar.replaceChild(actions, rightMeta);
        actions.appendChild(rightMeta);
        actions.appendChild(btn);
      } else {
        bar.appendChild(btn);
      }
    });
  }

  function initCopyButtons() {
    enhanceCodeWindows();

    document.addEventListener('click', async (event) => {
      const btn = event.target.closest('[data-copy], [data-copy-target]');
      if (!btn) return;

      let text = btn.getAttribute('data-copy') || '';
      const targetSelector = btn.getAttribute('data-copy-target');
      if (targetSelector) {
        const targetEl = document.querySelector(targetSelector);
        if (targetEl) text = targetEl.textContent.trim();
      }
      if (!text) return;

      const bar = btn.closest('.install-bar');
      await writeClipboard(text);

      const original = btn.textContent;
      btn.textContent = '✓ Copied';
      btn.classList.add('copied');
      if (bar) bar.classList.add('is-copied-flash');
      showToast(btn.classList.contains('cmd-permalink') ? 'Link copied to clipboard' : 'Copied to clipboard');

      window.setTimeout(() => {
        btn.textContent = original;
        btn.classList.remove('copied');
        if (bar) bar.classList.remove('is-copied-flash');
      }, 1500);
    });
  }

  function initSubnavSpy() {
    const strip = document.querySelector('.subnav-strip');
    if (!strip) return;
    const links = Array.from(strip.querySelectorAll('a[href^="#"]'));
    if (!links.length) return;

    const pairs = links
      .map((link) => {
        const id = link.getAttribute('href').slice(1);
        const target = document.getElementById(id);
        return target ? { link, target } : null;
      })
      .filter(Boolean);

    if (!pairs.length) return;

    function setActive(link) {
      links.forEach((l) => l.classList.toggle('is-active', l === link));
    }

    setActive(pairs[0].link);

    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(
        (entries) => {
          const visible = entries
            .filter((e) => e.isIntersecting)
            .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
          if (visible.length) {
            const match = pairs.find((p) => p.target === visible[0].target);
            if (match) setActive(match.link);
          }
        },
        { rootMargin: '-25% 0px -60% 0px', threshold: 0 }
      );
      pairs.forEach((p) => observer.observe(p.target));
    }
  }

  function initBackToTop() {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'back-to-top';
    btn.textContent = '↑ Top';
    btn.setAttribute('aria-label', 'Back to top');
    document.body.appendChild(btn);

    btn.addEventListener('click', () => {
      window.scrollTo({ top: 0, behavior: prefersReducedMotion ? 'auto' : 'smooth' });
    });

    let ticking = false;
    const sync = () => {
      btn.classList.toggle('is-visible', window.scrollY > 480);
      ticking = false;
    };
    window.addEventListener(
      'scroll',
      () => {
        if (!ticking) {
          window.requestAnimationFrame(sync);
          ticking = true;
        }
      },
      { passive: true }
    );
    sync();
  }

  const PALETTE_ITEMS = [
    { group: 'Pages', title: 'Overview', sub: 'Modular monolith diagram, quick start & roadmap', href: 'index.html' },
    { group: 'Pages', title: 'Architecture', sub: 'Ports & Adapters, Scaffold Builder & AST engine', href: 'architecture.html' },
    { group: 'Pages', title: 'Scaffold Builder', sub: 'Interactive modulate:make tree generator (Order default)', href: 'architecture.html#scaffold-builder' },
    { group: 'Pages', title: 'Violation Engine', sub: 'Regex vs AST rules & ModuleScanPipeline', href: 'architecture.html#violation-engine' },
    { group: 'Pages', title: 'Commands & Config', sub: 'Searchable reference for all 29 Artisan commands', href: 'commands.html' },
    { group: 'Pages', title: 'Config Reference', sub: 'Every config/modulate.php key explained', href: 'commands.html#config' },
    { group: 'Pages', title: 'Migration Guide', sub: 'Incremental side-by-side adoption playbook', href: 'guides.html#migration' },
    { group: 'Pages', title: 'Microservices Extraction', sub: 'In-process Order vs extracted order-service', href: 'guides.html#extraction' },
    { group: 'Pages', title: 'CI Action & VS Code', sub: 'modulate-lint action & VS Code v0.2.0', href: 'guides.html#tooling' },
    { group: 'Pages', title: 'Package Compatibility', sub: '15-package matrix indexed by modulate:doctor', href: 'guides.html#compatibility' },
    { group: 'Pages', title: 'Custom Paths & Namespaces', sub: 'ModuleContext, table_ownership & cache_path', href: 'guides.html#custom-paths' },
    { group: 'Pages', title: 'Audit History', sub: 'All release audit findings & resolutions', href: 'audit.html' },
    { group: 'Pages', title: 'Releases & Upgrading', sub: 'Changelog timeline & version upgrade guides', href: 'releases.html' },
    { group: 'Pages', title: 'Contributing', sub: 'Local setup, architecture, stubs & PR checklist', href: 'contributing.html' },
    ...[
      ['modulate:cache', 'Compile discovered providers into bootstrap/cache/modulate.php'],
      ['modulate:clear', 'Clear compiled module service provider manifest'],
      ['modulate:install', 'Publish config/modulate.php and editable stubs'],
      ['modulate:publish-stubs', 'Refresh stub templates after upgrades'],
      ['modulate:init', 'Bootstrap Shared/ and Auth/ modules safely'],
      ['modulate:make', 'Scaffold a complete self-contained module (e.g. Order)'],
      ['modulate:make-service', 'Generate {Name}Service and {Name}ServiceInterface'],
      ['modulate:make-event', 'Generate domain event (e.g. OrderPlaced) and Handle{Event} listener'],
      ['modulate:make-contract', 'Generate standalone Contract interface'],
      ['modulate:make-migration', 'Generate module-scoped migration'],
      ['modulate:make-controller', 'Generate Web/API/flat/http module controller'],
      ['modulate:make-model', 'Generate Eloquent model (+ optional migration)'],
      ['modulate:make-dto', 'Generate immutable readonly DTO (e.g. OrderData)'],
      ['modulate:make-action', 'Generate single-responsibility Action class (e.g. PlaceOrder)'],
      ['modulate:make-request', 'Generate FormRequest class (e.g. StoreOrderRequest)'],
      ['modulate:make-resource', 'Generate JsonResource class (e.g. OrderItemResource)'],
      ['modulate:make-policy', 'Generate authorization Policy class'],
      ['modulate:make-enum', 'Generate PHP backed Enum (e.g. OrderStatus)'],
      ['modulate:make-test', 'Generate Pest/PHPUnit unit, feature, E2E or Dusk test'],
      ['modulate:list', 'List modules, folder-based contracts & status'],
      ['modulate:rename', 'Rename module & rewrite references safely'],
      ['modulate:delete', 'Delete module with dependency impact scan'],
      ['modulate:move', 'Move module path & update PSR-4 namespaces'],
      ['modulate:check', 'Scan coupling, cycles, policies & baselines'],
      ['modulate:lint', 'CI alias for modulate:check (--ci, SARIF, JSON)'],
      ['modulate:health', 'Verify providers, bindings, routes, migrations & tests'],
      ['modulate:graph', 'Export ASCII, DOT, interactive HTML or Mermaid graph'],
      ['modulate:extract', 'Generate tailored microservices extraction checklist'],
      ['modulate:doctor', 'Audit Composer packages for compatibility'],
    ].map(([name, sub]) => ({
      group: 'Commands (29)',
      title: `php artisan ${name}`,
      sub,
      href: `commands.html?q=${encodeURIComponent(name)}#cmd-${name.replace(/[:]/g, '-')}`,
    })),
    ...[
      ['path', 'Relative modules directory (default: app/Modules)'],
      ['namespace', 'Base PSR-4 namespace (default: App\\Modules)'],
      ['discovery', 'Module provider discovery mode (auto / manual)'],
      ['cache_path', 'Compiled provider manifest path (bootstrap/cache/modulate.php)'],
      ['contracts_folder', 'Contracts folder name (default: Contracts)'],
      ['controllers_structure', 'Controller layout: split, flat, or http'],
      ['testing', 'Test stub format: pest or phpunit'],
      ['use_ast', 'Enable nikic/php-parser AST analysis (default: true)'],
      ['exclude_paths', 'Ignored dirs (Tests, Migrations, Resources)'],
      ['check_on_optimize', 'Opt-in optimize hook (default: false)'],
      ['allowed_dependencies', 'Per-module dependency allowlist matrix'],
      ['table_ownership', 'Explicit DB::table() module ownership map'],
      ['infrastructure_modules', 'Shared/infrastructure modules (default: [Shared])'],
      ['infrastructure_allowed_namespaces', 'Allowlisted sub-namespaces inside Shared/ (v2.0)'],
    ].map(([key, sub]) => ({
      group: 'Config Keys',
      title: `config('modulate.${key}')`,
      sub,
      href: 'commands.html#config',
    })),
  ];

  function initCommandPalette() {
    const actions = document.querySelector('.header-actions');
    const themeBtn = document.getElementById('theme-toggle');
    if (!actions) return;

    const isMac = /mac|iphone|ipad|ipod/i.test(navigator.platform || navigator.userAgent);
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.id = 'palette-trigger';
    trigger.className = 'icon-btn search-trigger-btn';
    trigger.setAttribute('aria-label', 'Open quick search');
    trigger.innerHTML = `${SEARCH_SVG}<span class="search-label">Search</span><kbd>${isMac ? '⌘K' : 'Ctrl K'}</kbd>`;
    if (themeBtn) actions.insertBefore(trigger, themeBtn);
    else actions.prepend(trigger);

    const dialog = document.createElement('dialog');
    dialog.id = 'modulate-palette';
    dialog.className = 'cmd-palette';
    dialog.setAttribute('closedby', 'any');
    dialog.setAttribute('aria-labelledby', 'palette-title');
    dialog.innerHTML = `
      <div class="palette-head">
        <span id="palette-title" class="sr-only">Quick search</span>
        ${SEARCH_SVG}
        <input id="palette-input" class="palette-input" type="search" placeholder="Search 29 commands, config keys, pages..." autocomplete="off" autofocus>
        <form method="dialog" class="palette-close-form">
          <button type="submit" class="palette-close" aria-label="Close quick search">Esc</button>
        </form>
      </div>
      <div id="palette-results" class="palette-results" role="listbox" aria-label="Search results"></div>
      <div class="palette-foot">
        <span><kbd>↑</kbd> <kbd>↓</kbd> Navigate</span>
        <span><kbd>↵</kbd> Open</span>
        <span><kbd>Esc</kbd> Close</span>
        <span class="palette-foot-hint">Press <kbd>/</kbd> anywhere to search</span>
      </div>`;
    document.body.appendChild(dialog);

    // Safari fallback for closedby="any" light dismiss (Modern Web Guidance).
    if (!('closedBy' in HTMLDialogElement.prototype)) {
      const outside = (e) => {
        const r = dialog.getBoundingClientRect();
        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      };
      let pressedOutside = false;
      dialog.addEventListener('pointerdown', (e) => {
        pressedOutside = outside(e);
      });
      dialog.addEventListener('pointerup', (e) => {
        if (pressedOutside && outside(e)) dialog.close();
      });
    }

    const input = dialog.querySelector('#palette-input');
    const resultsEl = dialog.querySelector('#palette-results');
    let filtered = [];
    let activeIdx = 0;

    function renderResults(query) {
      const q = (query || '').trim().toLowerCase();
      filtered = PALETTE_ITEMS.filter(
        (item) =>
          !q ||
          item.title.toLowerCase().includes(q) ||
          item.sub.toLowerCase().includes(q) ||
          item.group.toLowerCase().includes(q)
      ).slice(0, q ? 20 : 12);
      activeIdx = 0;

      if (!filtered.length) {
        resultsEl.innerHTML = `<div class="palette-empty">No results for <code>${escapeText(query)}</code>. Try a command like <code>cache</code>, <code>check</code>, or <code>extract</code>.</div>`;
        return;
      }

      let lastGroup = '';
      resultsEl.innerHTML = filtered
        .map((item, idx) => {
          const heading =
            item.group !== lastGroup
              ? `<div class="palette-group-label">${escapeText(item.group)}</div>`
              : '';
          lastGroup = item.group;
          return `${heading}<a class="palette-item${idx === 0 ? ' is-active' : ''}" role="option" aria-selected="${idx === 0 ? 'true' : 'false'}" data-idx="${idx}" href="${escapeText(item.href)}">
            <div class="palette-item-main">
              <span class="palette-item-title">${escapeText(item.title)}</span>
              <span class="palette-item-sub">${escapeText(item.sub)}</span>
            </div>
            <span class="palette-enter">↵</span>
          </a>`;
        })
        .join('');
    }

    function setActive(nextIdx) {
      const rows = Array.from(resultsEl.querySelectorAll('.palette-item'));
      if (!rows.length) return;
      activeIdx = (nextIdx + rows.length) % rows.length;
      rows.forEach((el, i) => {
        el.classList.toggle('is-active', i === activeIdx);
        el.setAttribute('aria-selected', String(i === activeIdx));
      });
      rows[activeIdx].scrollIntoView({ block: 'nearest' });
    }

    function openPalette() {
      if (dialog.open) return;
      renderResults(input.value);
      dialog.showModal();
      input.focus();
      input.select();
    }

    trigger.addEventListener('click', openPalette);

    input.addEventListener('input', () => renderResults(input.value));

    input.addEventListener('keydown', (event) => {
      if (event.isComposing) return;
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        setActive(activeIdx + 1);
      } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        setActive(activeIdx - 1);
      } else if (event.key === 'Enter' && filtered[activeIdx]) {
        event.preventDefault();
        const href = filtered[activeIdx].href;
        dialog.close();
        window.location.href = href;
      }
    });

    resultsEl.addEventListener('click', (event) => {
      if (event.target.closest('.palette-item')) {
        dialog.close();
      }
    });

    dialog.addEventListener('close', () => {
      dialog.returnValue = '';
    });

    document.addEventListener('keydown', (event) => {
      if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        if (dialog.open) dialog.close();
        else openPalette();
        return;
      }
      if (
        event.key === '/' &&
        !dialog.open &&
        !event.metaKey &&
        !event.ctrlKey &&
        !event.altKey
      ) {
        const tag = (event.target && event.target.tagName) || '';
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || event.target.isContentEditable) {
          return;
        }
        event.preventDefault();
        openPalette();
      }
    });
  }

  window.modulateToast = showToast;
  window.modulateCopyText = writeClipboard;
  window.modulateHighlight = highlightElement;

  document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    initSyntaxHighlighting();
    initReducedMotionSvg();
    initMobileNav();
    initScrollChrome();
    initScrollReveals();
    initCopyButtons();
    initSubnavSpy();
    initBackToTop();
    initCommandPalette();
  });
})();
