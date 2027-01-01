(() => {
  'use strict';

  const palette = {
    forest: [164, 60],
    ocean: [202, 65],
    cobalt: [225, 68],
    royal: [249, 57],
    amethyst: [275, 48],
    orchid: [296, 46],
    rose: [338, 60],
    coral: [14, 64],
    amber: [37, 65],
    olive: [77, 49],
    bamboo: [126, 48],
    lagoon: [184, 60],
    slate: [215, 20],
    cocoa: [27, 32]
  };
  const backgrounds = [
    'plain', 'glow', 'aurora', 'dawn', 'dusk', 'mesh', 'dots',
    'grid', 'waves', 'diagonal', 'rings', 'paper', 'horizon', 'mosaic'
  ];
  const defaults = { mode: 'system', theme: 'forest', background: 'plain', rotate: false };
  const storageKey = 'schoolERP.public.appearance.v1';
  const media = matchMedia('(prefers-color-scheme: dark)');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const root = document.documentElement;
  let preferences = { ...defaults };

  try {
    const saved = JSON.parse(localStorage.getItem(storageKey) || 'null');
    if (saved && typeof saved === 'object') {
      if (['day', 'night', 'system'].includes(saved.mode)) preferences.mode = saved.mode;
      if (Object.hasOwn(palette, saved.theme)) preferences.theme = saved.theme;
      if (backgrounds.includes(saved.background)) preferences.background = saved.background;
      preferences.rotate = saved.rotate === true;
    }
  } catch {}

  function save() {
    try {
      localStorage.setItem(storageKey, JSON.stringify(preferences));
    } catch {}
  }

  function syncControls() {
    if (!document.body) return;
    document.querySelectorAll('[name="appearance_mode"]').forEach((el) => {
      el.checked = el.value === preferences.mode;
    });
    document.querySelectorAll('.theme-options [data-colour-theme]').forEach((el) => {
      const slug = el.dataset.colourTheme;
      el.setAttribute('aria-pressed', String(slug === preferences.theme));
      if (Object.hasOwn(palette, slug)) {
        el.style.setProperty('--swatch', 'hsl(' + palette[slug][0] + ' ' + palette[slug][1] + '% 35%)');
      }
    });
    const select = document.getElementById('background-theme');
    const rotate = document.getElementById('rotate-themes');
    if (select) select.value = preferences.background;
    if (rotate) rotate.checked = preferences.rotate;
    const active = document.querySelector('.theme-options [data-colour-theme="' + preferences.theme + '"] span');
    const mode = document.querySelector('[name="appearance_mode"][value="' + preferences.mode + '"] + span');
    const status = document.getElementById('appearance-status');
    if (status && active && mode && select && select.selectedOptions.length) {
      status.textContent = active.textContent + ' · ' + mode.textContent + ' · ' + select.selectedOptions[0].textContent;
    }
  }

  function apply() {
    const colour = palette[preferences.theme] || palette.forest;
    root.dataset.appearance = preferences.mode === 'system' ? (media.matches ? 'night' : 'day') : preferences.mode;
    root.dataset.appearanceMode = preferences.mode;
    root.dataset.colourTheme = preferences.theme;
    root.dataset.background = preferences.background;
    root.style.setProperty('--theme-h', colour[0]);
    root.style.setProperty('--theme-s', colour[1] + '%');
    root.style.colorScheme = root.dataset.appearance === 'night' ? 'dark' : 'light';
    syncControls();
  }

  apply();
  media.addEventListener('change', () => {
    if (preferences.mode === 'system') apply();
  });

  function initTooltips() {
    let tooltipEl = null;
    let activeTarget = null;
    let triggerMode = null;
    let wasFocusedInView = false;
    let suppressNextDialogCancel = false;
    let suppressNextFocusTarget = null;
    let suppressFocusUntil = 0;

    function isElementInView(el) {
      const rect = el.getBoundingClientRect();
      const vw = document.documentElement.clientWidth || window.innerWidth;
      return rect.bottom > 0 && rect.top < window.innerHeight && rect.right > 0 && rect.left < vw;
    }

    document.querySelectorAll('[data-tooltip]').forEach((el) => {
      if (el.tabIndex >= 0) return;
      if (el.tagName === 'LABEL' && el.querySelector('input, select, textarea, button')) return;
      el.tabIndex = 0;
    });

    function ensureTooltip() {
      if (!tooltipEl) {
        tooltipEl = document.createElement('div');
        tooltipEl.id = 'erp-tooltip';
        tooltipEl.className = 'erp-tooltip';
        tooltipEl.setAttribute('role', 'tooltip');
        tooltipEl.hidden = true;
        document.body.appendChild(tooltipEl);
      }
      return tooltipEl;
    }

    function positionTooltip(target, el) {
      const pad = 12;
      const gap = 8;
      const rect = target.getBoundingClientRect();
      const vw = document.documentElement.clientWidth || window.innerWidth;
      const vh = window.innerHeight;
      el.style.maxWidth = Math.min(280, Math.max(160, vw - pad * 2)) + 'px';
      const tipRect = el.getBoundingClientRect();

      let top = rect.top - tipRect.height - gap;
      if (top < pad) {
        top = rect.bottom + gap;
      }
      const maxTop = Math.max(pad, vh - tipRect.height - pad);
      top = Math.min(Math.max(pad, top), maxTop);

      let left = rect.left + (rect.width - tipRect.width) / 2;
      const maxLeft = Math.max(pad, vw - tipRect.width - pad);
      left = Math.min(Math.max(pad, left), maxLeft);

      el.style.left = Math.round(left) + 'px';
      el.style.top = Math.round(top) + 'px';
    }

    function hideTooltip() {
      if (activeTarget) {
        if (activeTarget.getAttribute('aria-describedby') === 'erp-tooltip') {
          activeTarget.removeAttribute('aria-describedby');
        }
        activeTarget = null;
      }
      triggerMode = null;
      wasFocusedInView = false;
      if (tooltipEl) {
        tooltipEl.dataset.visible = 'false';
        tooltipEl.hidden = true;
      }
    }

    function showTooltip(target, mode) {
      const text = (target.getAttribute('data-tooltip') || '').trim();
      if (!text) return;
      const el = ensureTooltip();
      const host = target.closest('dialog[open]') || document.body;
      if (el.parentElement !== host) {
        host.appendChild(el);
      }
      if (activeTarget && activeTarget !== target && activeTarget.getAttribute('aria-describedby') === 'erp-tooltip') {
        activeTarget.removeAttribute('aria-describedby');
      }
      activeTarget = target;
      triggerMode = mode;
      wasFocusedInView = mode === 'focus' ? isElementInView(target) : false;
      target.setAttribute('aria-describedby', 'erp-tooltip');
      el.textContent = text;
      el.dataset.visible = 'false';
      el.hidden = false;
      positionTooltip(target, el);
      el.dataset.visible = 'true';
    }

    function suppressFocusFor(target, ms = 300) {
      suppressNextFocusTarget = target || null;
      suppressFocusUntil = performance.now() + ms;
    }

    function hasVisibleDialogTooltip(dialog) {
      return Boolean(activeTarget && tooltipEl && !tooltipEl.hidden && dialog && dialog.contains(activeTarget));
    }

    function isDialogCancelSuppressed(dialog) {
      if (suppressNextDialogCancel) {
        suppressNextDialogCancel = false;
        return true;
      }
      return hasVisibleDialogTooltip(dialog);
    }

    document.addEventListener('mouseover', (event) => {
      const target = event.target instanceof Element ? event.target.closest('[data-tooltip]') : null;
      if (!target) return;
      if (target === activeTarget) return;
      showTooltip(target, 'pointer');
    });

    document.addEventListener('mouseout', (event) => {
      if (!activeTarget || triggerMode !== 'pointer') return;
      const next = event.relatedTarget instanceof Node ? event.relatedTarget : null;
      if (next && activeTarget.contains(next)) return;
      hideTooltip();
    });

    document.addEventListener('focusin', (event) => {
      const target = event.target instanceof Element ? event.target.closest('[data-tooltip]') : null;
      if (!target) return;
      if (target === suppressNextFocusTarget && performance.now() < suppressFocusUntil) {
        suppressNextFocusTarget = null;
        return;
      }
      showTooltip(target, 'focus');
    });

    document.addEventListener('focusout', (event) => {
      if (!activeTarget) return;
      const next = event.relatedTarget instanceof Node ? event.relatedTarget : null;
      if (next && activeTarget.contains(next)) return;
      hideTooltip();
    });

    document.addEventListener('pointerdown', (event) => {
      if (event.pointerType !== 'touch') return;
      const target = event.target instanceof Element ? event.target.closest('[data-tooltip]') : null;
      if (!target) {
        hideTooltip();
        return;
      }
      if (target.matches('a, button, input, select, textarea') && !target.classList.contains('info-tip')) {
        return;
      }
      if (event.target instanceof Element && event.target.closest('select, input, textarea')) {
        return;
      }
      if (activeTarget === target && tooltipEl && !tooltipEl.hidden) {
        hideTooltip();
      } else {
        showTooltip(target, 'pointer');
      }
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && activeTarget && tooltipEl && !tooltipEl.hidden) {
        if (activeTarget.closest('dialog[open]')) {
          event.preventDefault();
          event.stopPropagation();
          suppressNextDialogCancel = true;
          setTimeout(() => {
            suppressNextDialogCancel = false;
          }, 0);
        }
        hideTooltip();
      }
    }, true);

    function handleViewportChange() {
      if (!activeTarget || !tooltipEl || tooltipEl.hidden) return;
      if (triggerMode === 'focus') {
        const ae = document.activeElement;
        const stillFocused = ae && (activeTarget === ae || activeTarget.contains(ae));
        if (stillFocused) {
          const inView = isElementInView(activeTarget);
          if (inView) {
            wasFocusedInView = true;
            positionTooltip(activeTarget, tooltipEl);
            return;
          }
          if (!wasFocusedInView) {
            positionTooltip(activeTarget, tooltipEl);
            return;
          }
        }
      }
      hideTooltip();
    }

    window.addEventListener('scroll', handleViewportChange, { capture: true, passive: true });
    window.addEventListener('resize', handleViewportChange, { passive: true });

    return {
      hideTooltip,
      suppressFocusFor,
      isDialogCancelSuppressed
    };
  }

  function initMobileNav() {
    const toggle = document.getElementById('mobile-nav-toggle');
    const panel = document.getElementById('site-nav-panel');
    if (!toggle || !panel) return;

    function setOpen(open) {
      toggle.setAttribute('aria-expanded', String(open));
      panel.dataset.open = String(open);
    }

    toggle.addEventListener('click', () => {
      const isOpen = toggle.getAttribute('aria-expanded') === 'true';
      setOpen(!isOpen);
    });

    panel.addEventListener('click', (event) => {
      if (event.target instanceof Element && event.target.closest('a')) {
        setOpen(false);
      }
    });

    document.addEventListener('click', (event) => {
      if (toggle.getAttribute('aria-expanded') !== 'true') return;
      if (event.target instanceof Node && (panel.contains(event.target) || toggle.contains(event.target))) {
        return;
      }
      setOpen(false);
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
        setOpen(false);
        toggle.focus();
      }
    });

    window.addEventListener('resize', () => {
      if (window.innerWidth > 960 && toggle.getAttribute('aria-expanded') === 'true') {
        setOpen(false);
      }
    }, { passive: true });
  }

  function initTabs() {
    document.querySelectorAll('[data-tab-group]').forEach((group) => {
      const tabs = Array.from(group.querySelectorAll('[role="tab"][data-tab-target]'));
      const panels = Array.from(group.querySelectorAll('[role="tabpanel"][data-tab-panel]'));
      if (!tabs.length || !panels.length) return;

      function activate(tab, focusTab) {
        const targetId = tab.dataset.tabTarget;
        tabs.forEach((t) => {
          const selected = t === tab;
          t.setAttribute('aria-selected', String(selected));
          t.tabIndex = selected ? 0 : -1;
        });
        panels.forEach((p) => {
          const match = p.dataset.tabPanel === targetId;
          p.hidden = !match;
          p.classList.toggle('is-active', match);
        });
        if (focusTab) tab.focus();
      }

      tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab, false));
        tab.addEventListener('keydown', (event) => {
          let nextIndex = null;
          if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length;
          else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length;
          else if (event.key === 'Home') nextIndex = 0;
          else if (event.key === 'End') nextIndex = tabs.length - 1;
          if (nextIndex !== null) {
            event.preventDefault();
            activate(tabs[nextIndex], true);
          }
        });
      });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    syncControls();
    const { hideTooltip, suppressFocusFor, isDialogCancelSuppressed } = initTooltips();
    initMobileNav();
    initTabs();

    const dialog = document.getElementById('appearance-dialog');
    const open = document.getElementById('open-appearance');
    if (dialog && open) {
      function closeDialogCleanly() {
        suppressFocusFor(open, 300);
        hideTooltip();
        dialog.close();
      }
      open.addEventListener('click', () => {
        hideTooltip();
        dialog.showModal();
      });
      ['close-appearance', 'done-appearance'].forEach((id) => {
        const btn = document.getElementById(id);
        if (btn) btn.addEventListener('click', closeDialogCleanly);
      });
      dialog.addEventListener('cancel', (event) => {
        if (isDialogCancelSuppressed(dialog)) {
          event.preventDefault();
          hideTooltip();
          return;
        }
        suppressFocusFor(open, 300);
        hideTooltip();
      });
      dialog.addEventListener('close', () => {
        suppressFocusFor(open, 300);
        hideTooltip();
      });
      dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
          const box = dialog.getBoundingClientRect();
          if (
            event.clientX < box.left ||
            event.clientX > box.right ||
            event.clientY < box.top ||
            event.clientY > box.bottom
          ) {
            closeDialogCleanly();
          }
        }
      });
      document.querySelectorAll('[name="appearance_mode"]').forEach((el) => {
        el.addEventListener('change', () => {
          preferences.mode = el.value;
          save();
          apply();
        });
      });
      document.querySelectorAll('.theme-options [data-colour-theme]').forEach((el) => {
        el.addEventListener('click', () => {
          preferences.theme = el.dataset.colourTheme;
          save();
          apply();
        });
      });
      const bgSelect = document.getElementById('background-theme');
      if (bgSelect) {
        bgSelect.addEventListener('change', (event) => {
          preferences.background = event.target.value;
          save();
          apply();
        });
      }
      const rotateBox = document.getElementById('rotate-themes');
      if (rotateBox) {
        rotateBox.addEventListener('change', (event) => {
          preferences.rotate = event.target.checked;
          save();
          apply();
        });
      }
      const resetBtn = document.getElementById('reset-appearance');
      if (resetBtn) {
        resetBtn.addEventListener('click', () => {
          preferences = { ...defaults };
          save();
          apply();
        });
      }
      setInterval(() => {
        if (!preferences.rotate || document.hidden || reduced.matches) return;
        const names = Object.keys(palette);
        preferences.theme = names[(names.indexOf(preferences.theme) + 1) % names.length];
        save();
        apply();
      }, 45000);
    }
  });
})();
