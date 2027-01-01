(function () {
  'use strict';

  var STORAGE_KEY = 'vist_ui_style_v1';
  var DEFAULT_STYLE = 'claymorphism';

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

  var VALID_IDS = {};
  for (var i = 0; i < STYLES.length; i++) {
    VALID_IDS[STYLES[i].id] = STYLES[i];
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

  function applyStyle(styleId, notify) {
    if (!VALID_IDS[styleId]) styleId = DEFAULT_STYLE;
    var applyNow = function () {
      document.documentElement.setAttribute('data-ui-style', styleId);
      try {
        localStorage.setItem(STORAGE_KEY, styleId);
      } catch (e) {}
      syncActiveButtons(styleId);
    };

    if (notify && document.startViewTransition && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      try {
        document.startViewTransition(applyNow);
      } catch (e) {
        applyNow();
      }
    } else {
      applyNow();
    }

    if (notify) {
      var info = VALID_IDS[styleId];
      var msg = (isEnglish() ? 'UI Style: ' : 'Gaya UI: ') + info.name;
      if (typeof window.vistToast === 'function') {
        window.vistToast(msg, 'success');
      }
    }
  }

  function syncActiveButtons(styleId) {
    var options = document.querySelectorAll('.vist-style-option');
    for (var j = 0; j < options.length; j++) {
      var btn = options[j];
      var isActive = btn.getAttribute('data-style-id') === styleId;
      btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
    }
    var trigger = document.getElementById('vistStyleToggleBtn');
    if (trigger && VALID_IDS[styleId]) {
      var lbl = trigger.querySelector('.vist-style-btn-label');
      if (lbl) lbl.textContent = VALID_IDS[styleId].name;
      trigger.setAttribute('title', (isEnglish() ? 'UI Style: ' : 'Gaya UI: ') + VALID_IDS[styleId].name);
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

  function buildModal() {
    if (document.getElementById('vistStyleBackdrop')) return document.getElementById('vistStyleBackdrop');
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
    title.textContent = en ? 'Choose UI Style (10 Themes)' : 'Pilih Gaya Tampilan (10 Style UI)';
    var sub = document.createElement('p');
    sub.className = 'vist-style-sub';
    sub.textContent = en
      ? 'Pick the look you enjoy most. Saved automatically on your device.'
      : 'Bebas pilih gaya tampilan favoritmu. Tersimpan otomatis di perangkat ini.';
    titleWrap.appendChild(title);
    titleWrap.appendChild(sub);

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'vist-style-close';
    closeBtn.setAttribute('aria-label', en ? 'Close style picker' : 'Tutup pemilih gaya');
    closeBtn.innerHTML = '&times;';

    header.appendChild(titleWrap);
    header.appendChild(closeBtn);

    var grid = document.createElement('div');
    grid.className = 'vist-style-grid';

    var current = getSavedStyle();
    for (var k = 0; k < STYLES.length; k++) {
      (function (st, idx) {
        var opt = document.createElement('button');
        opt.type = 'button';
        opt.className = 'vist-style-option';
        opt.setAttribute('data-style-id', st.id);
        opt.setAttribute('aria-pressed', st.id === current ? 'true' : 'false');

        var swatch = document.createElement('span');
        swatch.className = 'vist-style-swatch swatch-' + st.id;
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

    sheet.appendChild(header);
    sheet.appendChild(grid);
    backdrop.appendChild(sheet);
    document.body.appendChild(backdrop);

    function closeModal() {
      backdrop.classList.remove('is-open');
      var trigger = document.getElementById('vistStyleToggleBtn');
      if (trigger) trigger.setAttribute('aria-expanded', 'false');
    }

    closeBtn.addEventListener('click', closeModal);
    backdrop.addEventListener('click', function (ev) {
      if (ev.target === backdrop) closeModal();
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && backdrop.classList.contains('is-open')) closeModal();
    });

    return backdrop;
  }

  function openModal() {
    var backdrop = buildModal();
    syncActiveButtons(getSavedStyle());
    backdrop.classList.add('is-open');
    var trigger = document.getElementById('vistStyleToggleBtn');
    if (trigger) trigger.setAttribute('aria-expanded', 'true');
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
    btn.setAttribute('aria-label', en ? 'Choose UI Style' : 'Pilih Gaya UI');
    btn.appendChild(createPaletteIcon());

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
  window.vistOpenStylePicker = openModal;

  function init() {
    applyStyle(getSavedStyle(), false);
    mountTrigger();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
