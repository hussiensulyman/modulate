/* Modulate Documentation Site — Core UI Controls, Scroll Progress & Fast Safe Reveals */
(() => {
  'use strict';

  const THEME_KEY = 'modulate-docs-theme-v4';
  const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    const btn = document.getElementById('theme-toggle');
    if (btn) {
      const label = btn.querySelector('.theme-label');
      if (label) {
        label.textContent = theme === 'dark' ? 'Light' : 'Dark';
      }
      btn.setAttribute('aria-pressed', String(theme === 'dark'));
    }
  }

  function initTheme() {
    const saved = localStorage.getItem(THEME_KEY);
    applyTheme(saved === 'dark' || saved === 'light' ? saved : 'light');

    const btn = document.getElementById('theme-toggle');
    if (!btn) return;

    btn.addEventListener('click', () => {
      const current = document.documentElement.getAttribute('data-theme') || 'light';
      const next = current === 'dark' ? 'light' : 'dark';
      localStorage.setItem(THEME_KEY, next);
      applyTheme(next);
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
    const items = Array.from(document.querySelectorAll('[data-reveal]'));
    if (!items.length || prefersReducedMotion) return;

    document.documentElement.classList.add('js-motion-ready');

    const revealVisible = () => {
      const cutoff = window.innerHeight + 120;
      items.forEach((el) => {
        if (el.classList.contains('is-revealed')) return;
        if (el.getBoundingClientRect().top <= cutoff) {
          el.classList.add('is-revealed');
        }
      });
    };

    items.forEach((el) => {
      const delay = el.getAttribute('data-reveal-delay');
      if (delay) el.style.setProperty('--reveal-delay', `${delay}ms`);
    });

    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(
        (entries) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting) {
              entry.target.classList.add('is-revealed');
              observer.unobserve(entry.target);
            }
          });
        },
        { threshold: 0.01, rootMargin: '0px 0px 100px 0px' }
      );
      items.forEach((el) => observer.observe(el));
    }

    window.addEventListener('scroll', revealVisible, { passive: true });
    revealVisible();
    window.setTimeout(() => {
      items.forEach((el) => el.classList.add('is-revealed'));
    }, 900);
  }

  function initCopyButtons() {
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

      const original = btn.textContent;
      btn.textContent = '✓ Copied';
      btn.classList.add('copied');
      if (bar) bar.classList.add('is-copied-flash');

      window.setTimeout(() => {
        btn.textContent = original;
        btn.classList.remove('copied');
        if (bar) bar.classList.remove('is-copied-flash');
      }, 1500);
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    initMobileNav();
    initScrollChrome();
    initScrollReveals();
    initCopyButtons();
  });
})();
