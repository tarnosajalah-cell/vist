(function () {
  'use strict';

  var STORAGE_KEY = 'vist_ui_style_v1';
  var PALETTE_KEY = 'vist_ui_palette_v1';
  var DEFAULT_STYLE = 'claymorphism';
  var DEFAULT_PALETTE = 'default';
  var lastFocusedElement = null;
  var prevOverflow = '';

  var STYLES = [
    { id: 'minimalism', name: 'Minimalism', idDesc: 'Bersih, datar, garis tipis', enDesc: 'Clean, flat, hairline borders' },
    { id: 'glassmorphism', name: 'Glassmorphism', idDesc: 'Kaca buram transparan elegan', enDesc: 'Frosted translucent glass' },
    { id: 'neumorphism', name: 'Neumorphism', idDesc: 'Timbul lembut monokrom', enDesc: 'Soft extruded monochrome' },
    { id: 'neo-brutalism', name: 'Neo-Brutalism', idDesc: 'Garis tegas, bayangan tajam', enDesc: 'Bold borders, hard shadows' },
    { id: 'claymorphism', name: 'Claymorphism', idDesc: 'Permukaan 3D empuk & ramah', enDesc: 'Puffy 3D tactile clay' },
    { id: 'bento-grid', name: 'Bento Grid', idDesc: 'Kartu modular rapi modern', enDesc: 'Modular compartmental tiles' },
    { id: 'cyberpunk-neon', name: 'Cyberpunk Neon', idDesc: 'Gelap futuristik & neon cyan', enDesc: 'Dark futuristic neon glow' },
    { id: 'retro-windows', name: 'Retro Windows', idDesc: 'Nostalgia klasik bevel 95/98', enDesc: 'Classic 95/98 beveled chrome' },
    { id: 'swiss-editorial', name: 'Swiss Editorial', idDesc: 'Tipografi tajam & grid majalah', enDesc: 'Crisp grid & editorial red' },
    { id: 'skeuomorphism', name: 'Skeuomorphism', idDesc: 'Tekstur nyata & tombol glossy', enDesc: 'Realistic bevels & depth' }
  ];

  var PALETTES = [
    { id: 'default', name: 'Warna Bawaan', enName: 'Style Default', c60: '#0F766E', c30: '#E2E8F0', c10: '#14B8A6' },
    { id: 'plum-rose', name: 'Plum Rose', enName: 'Plum Rose', c60: '#1C0D17', c30: '#4A2545', c10: '#E84393' },
    { id: 'gold-calm', name: 'Gold Calm', enName: 'Gold Calm', c60: '#2B1F16', c30: '#8F794C', c10: '#F5BA45' },
    { id: 'neon-stride', name: 'Neon Stride', enName: 'Neon Stride', c60: '#151516', c30: '#5D5F65', c10: '#F73138' }
  ];

  var VALID_IDS = {};
  for (var i = 0; i < STYLES.length; i++) {
    VALID_IDS[STYLES[i].id] = STYLES[i];
  }
  var VALID_PALETTES = {};
  for (var p = 0; p < PALETTES.length; p++) {
    VALID_PALETTES[PALETTES[p].id] = PALETTES[p];
  }

  function isEnglish() {
    var lang = (document.documentElement.getAttribute('lang') || 'id').toLowerCase();
    return lang.indexOf('en') === 0;
  }

  function getSavedStyle() {
    try {
      var saved = localStorage.getItem(STORAGE_KEY);
      if (saved && VALID_IDS[saved]) return saved;
    } catch (e) {}
    var attr = document.documentElement.getAttribute('data-ui-style');
    if (attr && VALID_IDS[attr]) return attr;
    return DEFAULT_STYLE;
  }

  function getSavedPalette() {
    try {
      var saved = localStorage.getItem(PALETTE_KEY);
      if (saved && VALID_PALETTES[saved]) return saved;
    } catch (e) {}
    var attr = document.documentElement.getAttribute('data-ui-palette');
    if (attr && VALID_PALETTES[attr]) return attr;
    return DEFAULT_PALETTE;
  }

  function runWithTransition(fn, animate) {
    if (animate && document.startViewTransition && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      try {
        document.startViewTransition(fn);
        return;
      } catch (e) {}
    }
    fn();
  }

  function applyStyle(styleId, notify) {
    if (!VALID_IDS[styleId]) styleId = DEFAULT_STYLE;
    runWithTransition(function () {
      document.documentElement.setAttribute('data-ui-style', styleId);
      try {
        localStorage.setItem(STORAGE_KEY, styleId);
      } catch (e) {}
      syncActiveButtons(styleId, getSavedPalette());
    }, notify);

    if (notify) {
      var info = VALID_IDS[styleId];
      var msg = (isEnglish() ? 'Visual Style: ' : 'Gaya Tampilan: ') + info.name;
      if (typeof window.vistToast === 'function') {
        window.vistToast(msg, 'success');
      }
    }
  }

  function applyPalette(paletteId, notify) {
    if (!VALID_PALETTES[paletteId]) paletteId = DEFAULT_PALETTE;
    runWithTransition(function () {
      if (paletteId === DEFAULT_PALETTE) {
        document.documentElement.removeAttribute('data-ui-palette');
      } else {
        document.documentElement.setAttribute('data-ui-palette', paletteId);
      }
      try {
        localStorage.setItem(PALETTE_KEY, paletteId);
      } catch (e) {}
      syncActiveButtons(getSavedStyle(), paletteId);
    }, notify);

    if (notify) {
      var info = VALID_PALETTES[paletteId];
      var pname = isEnglish() ? info.enName : info.name;
      var msg = (isEnglish() ? 'Color Palette: ' : 'Palet Warna: ') + pname;
      if (typeof window.vistToast === 'function') {
        window.vistToast(msg, 'success');
      }
    }
  }

  function syncActiveButtons(styleId, paletteId) {
    var options = document.querySelectorAll('.vist-style-option');
    for (var j = 0; j < options.length; j++) {
      var btn = options[j];
      btn.setAttribute('aria-pressed', btn.getAttribute('data-style-id') === styleId ? 'true' : 'false');
    }
    var palBtns = document.querySelectorAll('.vist-palette-option');
    for (var q = 0; q < palBtns.length; q++) {
      var pbtn = palBtns[q];
      pbtn.setAttribute('aria-pressed', pbtn.getAttribute('data-palette-id') === paletteId ? 'true' : 'false');
    }
    var trigger = document.getElementById('vistStyleToggleBtn');
    if (trigger && VALID_IDS[styleId]) {
      var lbl = trigger.querySelector('.vist-style-btn-label');
      if (lbl) lbl.textContent = VALID_IDS[styleId].name;
      var dot = trigger.querySelector('.vist-style-dot');
      if (dot) {
        if (paletteId && paletteId !== DEFAULT_PALETTE && VALID_PALETTES[paletteId]) {
          dot.style.background = VALID_PALETTES[paletteId].c10;
          dot.classList.add('is-active');
        } else {
          dot.classList.remove('is-active');
        }
      }
      var pSuffix = (paletteId && paletteId !== DEFAULT_PALETTE && VALID_PALETTES[paletteId]) ? (' · ' + VALID_PALETTES[paletteId].name) : '';
      trigger.setAttribute('title', (isEnglish() ? 'Visual Style: ' : 'Gaya Tampilan: ') + VALID_IDS[styleId].name + pSuffix);
    }
  }

  function createPaletteIcon() {
    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.innerHTML = '<circle cx="13.5" cy="6.5" r=".5" fill="currentColor"></circle><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"></circle><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"></circle><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"></circle><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"></path>';
    return svg;
  }

  function getFocusable(container) {
    return Array.prototype.slice.call(
      container.querySelectorAll('button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')
    );
  }

  function closeModal() {
    var backdrop = document.getElementById('vistStyleBackdrop');
    if (!backdrop || !backdrop.classList.contains('is-open')) return;
    backdrop.classList.remove('is-open');
    document.documentElement.style.overflow = prevOverflow;
    var trigger = document.getElementById('vistStyleToggleBtn');
    if (trigger) trigger.setAttribute('aria-expanded', 'false');
    if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
      lastFocusedElement.focus();
    } else if (trigger) {
      trigger.focus();
    }
  }

  function buildModal() {
    var existing = document.getElementById('vistStyleBackdrop');
    if (existing) return existing;
    var en = isEnglish();
    var backdrop = document.createElement('div');
    backdrop.id = 'vistStyleBackdrop';
    backdrop.className = 'vist-style-backdrop';
    backdrop.setAttribute('role', 'dialog');
    backdrop.setAttribute('aria-modal', 'true');
    backdrop.setAttribute('aria-labelledby', 'vistStyleTitle');

    var sheet = document.createElement('div');
    sheet.className = 'vist-style-sheet';

    var header = document.createElement('div');
    header.className = 'vist-style-header';

    var titleWrap = document.createElement('div');
    var title = document.createElement('h2');
    title.id = 'vistStyleTitle';
    title.className = 'vist-style-title';
    title.textContent = en ? 'Visual Style & Color Palette' : 'Gaya Tampilan & Palet Warna';
    var sub = document.createElement('p');
    sub.className = 'vist-style-sub';
    sub.textContent = en
      ? 'Mix 10 UI styles with 3 curated 60-30-10 palettes. Saved automatically.'
      : 'Padukan 10 gaya tampilan dengan 3 palet warna 60-30-10. Tersimpan otomatis.';
    titleWrap.appendChild(title);
    titleWrap.appendChild(sub);

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'vist-style-close';
    closeBtn.setAttribute('aria-label', en ? 'Close style picker' : 'Tutup pemilih gaya');
    closeBtn.innerHTML = '&times;';

    header.appendChild(titleWrap);
    header.appendChild(closeBtn);

    var palSection = document.createElement('div');
    palSection.className = 'vist-palette-section';
    var palLabel = document.createElement('div');
    palLabel.className = 'vist-style-section-label';
    palLabel.textContent = en ? 'Color Palette (60% Main / 30% Sec / 10% Accent)' : 'Palet Warna (60% Utama / 30% Sekunder / 10% Aksen)';
    palSection.appendChild(palLabel);

    var palGrid = document.createElement('div');
    palGrid.className = 'vist-palette-grid';
    var currentPal = getSavedPalette();
    for (var m = 0; m < PALETTES.length; m++) {
      (function (pal) {
        var pbtn = document.createElement('button');
        pbtn.type = 'button';
        pbtn.className = 'vist-palette-option';
        pbtn.setAttribute('data-palette-id', pal.id);
        pbtn.setAttribute('aria-pressed', pal.id === currentPal ? 'true' : 'false');

        var bar = document.createElement('span');
        bar.className = 'vist-palette-bar';
        bar.setAttribute('aria-hidden', 'true');
        bar.innerHTML = '<i style="width:60%;background:' + pal.c60 + '"></i><i style="width:30%;background:' + pal.c30 + '"></i><i style="width:10%;background:' + pal.c10 + '"></i>';

        var pname = document.createElement('span');
        pname.className = 'vist-palette-name';
        pname.textContent = en ? pal.enName : pal.name;

        pbtn.appendChild(bar);
        pbtn.appendChild(pname);
        pbtn.addEventListener('click', function () {
          applyPalette(pal.id, true);
        });
        palGrid.appendChild(pbtn);
      })(PALETTES[m]);
    }
    palSection.appendChild(palGrid);

    var styleLabel = document.createElement('div');
    styleLabel.className = 'vist-style-section-label';
    styleLabel.textContent = en ? 'Visual Style (10 Themes)' : 'Gaya Tampilan (10 Pilihan)';

    var grid = document.createElement('div');
    grid.className = 'vist-style-grid';

    var current = getSavedStyle();
    for (var k = 0; k < STYLES.length; k++) {
      (function (st, idx) {
        var opt = document.createElement('button');
        opt.type = 'button';
        opt.className = 'vist-style-option';
        opt.setAttribute('data-style-id', st.id);
        opt.setAttribute('data-style-idx', String(idx));
        opt.setAttribute('aria-pressed', st.id === current ? 'true' : 'false');

        var swatch = document.createElement('span');
        swatch.className = 'vist-style-swatch swatch-' + st.id;
        swatch.setAttribute('aria-hidden', 'true');
        swatch.textContent = String(idx + 1);

        var meta = document.createElement('span');
        meta.className = 'vist-style-meta';
        var nm = document.createElement('span');
        nm.className = 'vist-style-name';
        nm.textContent = st.name;
        var ds = document.createElement('span');
        ds.className = 'vist-style-desc';
        ds.textContent = en ? st.enDesc : st.idDesc;
        meta.appendChild(nm);
        meta.appendChild(ds);

        var chk = document.createElement('span');
        chk.className = 'vist-style-check';
        chk.setAttribute('aria-hidden', 'true');
        chk.textContent = '\u2713';

        opt.appendChild(swatch);
        opt.appendChild(meta);
        opt.appendChild(chk);

        opt.addEventListener('click', function () {
          applyStyle(st.id, true);
        });
        grid.appendChild(opt);
      })(STYLES[k], k);
    }

    var footer = document.createElement('div');
    footer.className = 'vist-style-footer';
    var hint = document.createElement('span');
    hint.className = 'vist-style-hint';
    hint.textContent = en ? 'Tip: Use Arrow keys or Esc' : 'Tips: Gunakan panah atau Esc';
    var resetBtn = document.createElement('button');
    resetBtn.type = 'button';
    resetBtn.className = 'vist-style-reset';
    resetBtn.textContent = en ? 'Reset Default' : 'Kembalikan Bawaan';
    resetBtn.addEventListener('click', function () {
      applyPalette(DEFAULT_PALETTE, false);
      applyStyle(DEFAULT_STYLE, true);
    });
    footer.appendChild(hint);
    footer.appendChild(resetBtn);

    sheet.appendChild(header);
    sheet.appendChild(palSection);
    sheet.appendChild(styleLabel);
    sheet.appendChild(grid);
    sheet.appendChild(footer);
    backdrop.appendChild(sheet);
    document.body.appendChild(backdrop);

    closeBtn.addEventListener('click', closeModal);
    backdrop.addEventListener('click', function (ev) {
      if (ev.target === backdrop) closeModal();
    });

    backdrop.addEventListener('keydown', function (ev) {
      if (!backdrop.classList.contains('is-open')) return;
      if (ev.key === 'Escape') {
        ev.preventDefault();
        closeModal();
        return;
      }
      if (ev.key === 'Tab') {
        var focusables = getFocusable(sheet);
        if (!focusables.length) return;
        var first = focusables[0];
        var last = focusables[focusables.length - 1];
        if (ev.shiftKey && document.activeElement === first) {
          ev.preventDefault();
          last.focus();
        } else if (!ev.shiftKey && document.activeElement === last) {
          ev.preventDefault();
          first.focus();
        }
        return;
      }
      if (ev.key === 'ArrowRight' || ev.key === 'ArrowLeft' || ev.key === 'ArrowDown' || ev.key === 'ArrowUp' || ev.key === 'Home' || ev.key === 'End') {
        var activeEl = document.activeElement;
        if (activeEl && activeEl.classList.contains('vist-palette-option')) {
          ev.preventDefault();
          var pOpts = Array.prototype.slice.call(palGrid.querySelectorAll('.vist-palette-option'));
          var pIdx = pOpts.indexOf(activeEl);
          var pNext = pIdx;
          if (ev.key === 'ArrowRight' || ev.key === 'ArrowDown') pNext = (pIdx + 1) % pOpts.length;
          else if (ev.key === 'ArrowLeft' || ev.key === 'ArrowUp') pNext = (pIdx - 1 + pOpts.length) % pOpts.length;
          else if (ev.key === 'Home') pNext = 0;
          else if (ev.key === 'End') pNext = pOpts.length - 1;
          if (pOpts[pNext]) pOpts[pNext].focus();
          return;
        }
        if (!activeEl || !activeEl.classList.contains('vist-style-option')) return;
        ev.preventDefault();
        var opts = Array.prototype.slice.call(grid.querySelectorAll('.vist-style-option'));
        var idx = opts.indexOf(activeEl);
        var cols = window.innerWidth <= 420 ? 1 : 2;
        var nextIdx = idx;
        if (ev.key === 'ArrowRight') nextIdx = (idx + 1) % opts.length;
        else if (ev.key === 'ArrowLeft') nextIdx = (idx - 1 + opts.length) % opts.length;
        else if (ev.key === 'ArrowDown') nextIdx = Math.min(opts.length - 1, idx + cols);
        else if (ev.key === 'ArrowUp') nextIdx = Math.max(0, idx - cols);
        else if (ev.key === 'Home') nextIdx = 0;
        else if (ev.key === 'End') nextIdx = opts.length - 1;
        if (opts[nextIdx]) opts[nextIdx].focus();
      }
    });

    return backdrop;
  }

  function openModal() {
    lastFocusedElement = document.activeElement;
    var backdrop = buildModal();
    syncActiveButtons(getSavedStyle(), getSavedPalette());
    prevOverflow = document.documentElement.style.overflow;
    document.documentElement.style.overflow = 'hidden';
    backdrop.classList.add('is-open');
    var trigger = document.getElementById('vistStyleToggleBtn');
    if (trigger) trigger.setAttribute('aria-expanded', 'true');
    var activeOpt = backdrop.querySelector('.vist-style-option[aria-pressed="true"]') || backdrop.querySelector('.vist-style-close');
    if (activeOpt && typeof activeOpt.focus === 'function') {
      setTimeout(function () {
        activeOpt.focus();
      }, 40);
    }
  }

  function mountTrigger() {
    if (document.getElementById('vistStyleToggleBtn')) return;
    var en = isEnglish();
    var current = getSavedStyle();
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'vistStyleToggleBtn';
    btn.setAttribute('aria-haspopup', 'dialog');
    btn.setAttribute('aria-expanded', 'false');
    btn.setAttribute('aria-label', en ? 'Choose Visual Style' : 'Pilih Gaya Tampilan');
    btn.appendChild(createPaletteIcon());

    var dot = document.createElement('span');
    dot.className = 'vist-style-dot';
    dot.setAttribute('aria-hidden', 'true');
    btn.appendChild(dot);

    var label = document.createElement('span');
    label.className = 'vist-style-btn-label';
    label.textContent = VALID_IDS[current] ? VALID_IDS[current].name : 'Style';
    btn.appendChild(label);

    btn.addEventListener('click', openModal);

    var themeBtn = document.getElementById('themeToggleBtn');
    var navActions = document.querySelector('.nav-actions');
    if (themeBtn && themeBtn.parentNode) {
      btn.className = 'btn btn-icon vist-style-btn';
      themeBtn.parentNode.insertBefore(btn, themeBtn);
    } else if (navActions) {
      btn.className = 'btn btn-icon vist-style-btn';
      navActions.appendChild(btn);
    } else {
      btn.className = 'vist-style-fab-fallback';
      document.body.appendChild(btn);
    }
  }

  window.vistSetUIStyle = function (id) {
    applyStyle(id, true);
  };
  window.vistSetUIPalette = function (id) {
    applyPalette(id, true);
  };
  window.vistOpenStylePicker = openModal;

  function init() {
    applyStyle(getSavedStyle(), false);
    applyPalette(getSavedPalette(), false);
    mountTrigger();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
