(function () {
  'use strict';

  var CONSENT_KEY = 'vist_cookie_consent_v1';
  var isEn = (document.documentElement.lang || 'id').toLowerCase().indexOf('en') === 0;

  var L = isEn ? {
    title: 'Cookie Preferences',
    desc: 'VIST uses essential cookies for login, language, and theme settings, plus optional analytics cookies to improve recommendations.',
    acceptAll: 'Accept All',
    essentialOnly: 'Essential Only',
    customize: 'Cookie Settings',
    modalTitle: 'Manage Your Cookie Preferences',
    essTitle: 'Essential Cookies (Always Active)',
    essDesc: 'Required for login sessions, security protection, chosen language, and display style.',
    anaTitle: 'Analytics & Experience Cookies',
    anaDesc: 'Helps us understand popular destinations and improve search relevance without selling your data.',
    savePrefs: 'Save Preferences',
    close: 'Close',
    sending: 'Subscribing...',
    netErr: 'Connection error. Please try again.'
  } : {
    title: 'Pengaturan Cookie',
    desc: 'VIST menggunakan cookie wajib untuk sesi masuk, bahasa, dan gaya tampilan, serta cookie statistik opsional untuk meningkatkan kualitas layanan.',
    acceptAll: 'Terima Semua',
    essentialOnly: 'Hanya Penting',
    customize: 'Atur Cookie',
    modalTitle: 'Atur Preferensi Cookie Anda',
    essTitle: 'Cookie Wajib (Selalu Aktif)',
    essDesc: 'Diperlukan agar sesi masuk, keamanan formulir, pilihan bahasa, dan tema tampilan berjalan normal.',
    anaTitle: 'Cookie Statistik & Pengalaman',
    anaDesc: 'Membantu kami memahami destinasi populer dan menyempurnakan pencarian tanpa menjual data Anda.',
    savePrefs: 'Simpan Pilihan',
    close: 'Tutup',
    sending: 'Mendaftarkan...',
    netErr: 'Gangguan koneksi. Silakan coba lagi.'
  };

  function readConsent() {
    try {
      var raw = localStorage.getItem(CONSENT_KEY);
      if (raw) {
        var parsed = JSON.parse(raw);
        if (parsed && typeof parsed.analytics === 'boolean') return parsed;
      }
    } catch (e) {}
    return null;
  }

  function writeConsent(analyticsAllowed) {
    var payload = { essential: true, analytics: !!analyticsAllowed, updatedAt: Date.now() };
    window.__VIST_COOKIE_CONSENT__ = payload;
    try {
      localStorage.setItem(CONSENT_KEY, JSON.stringify(payload));
    } catch (e) {}
    var val = analyticsAllowed ? 'all' : 'essential';
    var secure = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = 'vist_cookie_consent=' + val + '; Max-Age=15552000; Path=/; SameSite=Lax' + secure;
    removeBanner();
    removeModal();
  }

  function removeBanner() {
    var el = document.getElementById('vistCookieBanner');
    if (el) el.remove();
  }

  function removeModal() {
    var el = document.getElementById('vistCookieBackdrop');
    if (el) el.remove();
  }

  function openModal() {
    removeModal();
    var current = readConsent();
    var anaChecked = current ? !!current.analytics : true;

    var bd = document.createElement('div');
    bd.id = 'vistCookieBackdrop';
    bd.className = 'vist-cookie-backdrop';
    bd.setAttribute('role', 'dialog');
    bd.setAttribute('aria-modal', 'true');
    bd.setAttribute('aria-labelledby', 'vistCookieModalTitle');

    bd.innerHTML =
      '<div class="vist-cookie-modal">' +
        '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px;">' +
          '<h2 id="vistCookieModalTitle" style="margin:0;font-size:1.1rem;">' + L.modalTitle + '</h2>' +
          '<button type="button" id="vistCookieCloseBtn" class="btn btn-icon" aria-label="' + L.close + '">✕</button>' +
        '</div>' +
        '<div class="vist-cookie-opt">' +
          '<div><div class="vist-cookie-opt-title">' + L.essTitle + '</div><div class="vist-cookie-opt-desc">' + L.essDesc + '</div></div>' +
          '<label class="vist-cookie-switch"><input type="checkbox" checked disabled aria-label="' + L.essTitle + '"></label>' +
        '</div>' +
        '<div class="vist-cookie-opt">' +
          '<div><div class="vist-cookie-opt-title">' + L.anaTitle + '</div><div class="vist-cookie-opt-desc">' + L.anaDesc + '</div></div>' +
          '<label class="vist-cookie-switch"><input type="checkbox" id="vistCookieAnaToggle"' + (anaChecked ? ' checked' : '') + ' aria-label="' + L.anaTitle + '"></label>' +
        '</div>' +
        '<div class="vist-cookie-actions" style="margin-top:14px;justify-content:flex-end;">' +
          '<button type="button" id="vistCookieEssBtn" class="btn btn-sm btn-ghost">' + L.essentialOnly + '</button>' +
          '<button type="button" id="vistCookieSaveBtn" class="btn btn-sm btn-primary">' + L.savePrefs + '</button>' +
        '</div>' +
      '</div>';

    document.body.appendChild(bd);

    bd.addEventListener('click', function (ev) {
      if (ev.target === bd) removeModal();
    });
    document.getElementById('vistCookieCloseBtn').addEventListener('click', removeModal);
    document.getElementById('vistCookieEssBtn').addEventListener('click', function () { writeConsent(false); });
    document.getElementById('vistCookieSaveBtn').addEventListener('click', function () {
      var cb = document.getElementById('vistCookieAnaToggle');
      writeConsent(cb ? !!cb.checked : false);
    });
  }

  function renderBanner() {
    if (readConsent()) {
      window.__VIST_COOKIE_CONSENT__ = readConsent();
      return;
    }
    if (document.getElementById('vistCookieBanner')) return;
    var b = document.createElement('aside');
    b.id = 'vistCookieBanner';
    b.className = 'vist-cookie-banner';
    b.setAttribute('role', 'region');
    b.setAttribute('aria-label', L.title);
    b.innerHTML =
      '<div class="vist-cookie-head">' + L.title + '</div>' +
      '<p class="vist-cookie-text">' + L.desc + '</p>' +
      '<div class="vist-cookie-actions">' +
        '<button type="button" id="vistCookieAcceptAll" class="btn btn-sm btn-primary">' + L.acceptAll + '</button>' +
        '<button type="button" id="vistCookieEssential" class="btn btn-sm btn-ghost">' + L.essentialOnly + '</button>' +
        '<button type="button" id="vistCookieCustomize" class="btn btn-sm btn-ghost">' + L.customize + '</button>' +
      '</div>';
    document.body.appendChild(b);

    document.getElementById('vistCookieAcceptAll').addEventListener('click', function () { writeConsent(true); });
    document.getElementById('vistCookieEssential').addEventListener('click', function () { writeConsent(false); });
    document.getElementById('vistCookieCustomize').addEventListener('click', openModal);
  }

  function bindFooterNewsletter() {
    var form = document.getElementById('vistFooterNewsForm');
    if (!form) return;
    var statusEl = document.getElementById('vistFooterNewsStatus');
    var btn = form.querySelector('button[type="submit"]');
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      if (btn) btn.disabled = true;
      if (statusEl) {
        statusEl.className = 'vist-fn-status';
        statusEl.textContent = L.sending;
      }
      var fd = new FormData(form);
      fetch('/newsletter', {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' },
        body: fd,
        credentials: 'same-origin'
      }).then(function (r) {
        return r.text().then(function (txt) {
          try { return JSON.parse(txt); } catch (e) {
            return { ok: false, message: (txt && txt.length < 180) ? txt.replace(/<[^>]+>/g, '').trim() : L.netErr };
          }
        });
      }).then(function (data) {
        if (statusEl) {
          statusEl.className = 'vist-fn-status ' + (data && data.ok ? 'is-ok' : 'is-err');
          statusEl.textContent = (data && data.message) ? data.message : L.netErr;
        }
        if (data && data.ok) {
          var emailInput = form.querySelector('input[name="email"]');
          if (emailInput) emailInput.value = '';
        }
      }).catch(function () {
        if (statusEl) {
          statusEl.className = 'vist-fn-status is-err';
          statusEl.textContent = L.netErr;
        }
      }).finally(function () {
        if (btn) btn.disabled = false;
      });
    });
  }


  function bindErrorMonitor() {
    var sentCount = 0;
    var seenKeys = {};
    function reportErr(payload) {
      if (sentCount >= 5) return;
      var key = (payload.level || '') + '|' + (payload.message || '') + '|' + (payload.file || '') + ':' + (payload.line || 0);
      if (!payload.message || seenKeys[key]) return;
      seenKeys[key] = true;
      sentCount += 1;
      try {
        var body = JSON.stringify({
          level: payload.level || 'error',
          message: String(payload.message).slice(0, 480),
          file: String(payload.file || '').slice(0, 240),
          line: Number(payload.line || 0) || 0,
          stack: String(payload.stack || '').slice(0, 2400),
          url: String(window.location.href || '').slice(0, 240)
        });
        if (navigator.sendBeacon) {
          var blob = new Blob([body], { type: 'application/json' });
          navigator.sendBeacon('/err-beacon', blob);
        } else if (window.fetch) {
          fetch('/err-beacon', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true, credentials: 'same-origin' }).catch(function () {});
        }
      } catch (e) {}
    }
    window.addEventListener('error', function (ev) {
      if (!ev || !ev.message) return;
      reportErr({
        level: 'error',
        message: ev.message,
        file: ev.filename || '',
        line: ev.lineno || 0,
        stack: (ev.error && ev.error.stack) ? ev.error.stack : ''
      });
    });
    window.addEventListener('unhandledrejection', function (ev) {
      var reason = ev ? ev.reason : '';
      var msg = (reason && reason.message) ? reason.message : String(reason || 'Unhandled Promise Rejection');
      var stk = (reason && reason.stack) ? reason.stack : '';
      reportErr({ level: 'unhandledrejection', message: msg, file: '', line: 0, stack: stk });
    });
  }


  function bindPageTransitionCover() {
    if (!document.body || document.getElementById('vistPageCover')) return;

    var topLoader = document.createElement('div');
    topLoader.id = 'vistTopLoader';
    topLoader.className = 'vist-top-loader';
    topLoader.setAttribute('aria-hidden', 'true');

    var cover = document.createElement('div');
    cover.id = 'vistPageCover';
    cover.className = 'vist-page-cover';
    cover.setAttribute('aria-hidden', 'true');
    cover.innerHTML =
      '<div class="vist-cover-emblem">' +
        '<svg viewBox="0 0 64 64" width="60" height="60" aria-hidden="true">' +
          '<path d="M12 15 L52 15 L32 54 Z" fill="#FFFFFF"/>' +
          '<path d="M32 14.5 C25.2 14.5 21 19.6 21 26 C21 32.8 32 42.5 32 42.5 C32 42.5 43 32.8 43 26 C43 19.6 38.8 14.5 32 14.5 Z" fill="#0B4635"/>' +
          '<circle cx="32" cy="24.2" r="3.4" fill="#FFFFFF"/>' +
          '<path d="M30.1 26.8 L29.1 33.4 H34.9 L33.9 26.8 Z" fill="#FFFFFF"/>' +
        '</svg>' +
      '</div>' +
      '<div class="vist-cover-bar"><div class="vist-cover-bar-fill"></div></div>';

    document.body.appendChild(topLoader);
    document.body.appendChild(cover);

    var safetyTimer = null;
    function hideCover() {
      if (safetyTimer) {
        clearTimeout(safetyTimer);
        safetyTimer = null;
      }
      cover.classList.remove('is-active');
      topLoader.classList.remove('is-active');
    }

    function showCover(withCurtain) {
      topLoader.classList.add('is-active');
      if (withCurtain) {
        cover.classList.add('is-active');
      }
      if (safetyTimer) clearTimeout(safetyTimer);
      safetyTimer = setTimeout(hideCover, 3200);
    }

    var arrivedFromNav = false;
    try {
      arrivedFromNav = sessionStorage.getItem('vist_nav_transition') === '1';
      sessionStorage.removeItem('vist_nav_transition');
    } catch (_) {}

    if (arrivedFromNav) {
      cover.classList.add('is-active');
      requestAnimationFrame(function () {
        setTimeout(hideCover, 150);
      });
    }

    window.addEventListener('pageshow', function () {
      hideCover();
    });

    document.addEventListener('click', function (ev) {
      if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
      var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
      if (!a) return;
      if (a.hasAttribute('download') || a.hasAttribute('data-no-transition')) return;
      var target = (a.getAttribute('target') || '').toLowerCase();
      if (target && target !== '_self') return;
      var rawHref = (a.getAttribute('href') || '').trim();
      if (!rawHref || rawHref.charAt(0) === '#' || /^(mailto:|tel:|javascript:|blob:|data:)/i.test(rawHref)) return;

      var url;
      try {
        url = new URL(a.href, window.location.href);
      } catch (_) {
        return;
      }
      if (url.origin !== window.location.origin) return;
      if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) return;

      ev.preventDefault();
      try {
        sessionStorage.setItem('vist_nav_transition', '1');
      } catch (_) {}
      showCover(true);
      setTimeout(function () {
        window.location.assign(url.href);
      }, 125);
    });

    document.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented) return;
      var form = ev.target;
      if (!form || form.hasAttribute('data-no-transition')) return;
      var t = (form.getAttribute('target') || '').toLowerCase();
      if (t && t !== '_self') return;
      showCover(false);
      setTimeout(function () {
        if (topLoader.classList.contains('is-active')) {
          try {
            sessionStorage.setItem('vist_nav_transition', '1');
          } catch (_) {}
          cover.classList.add('is-active');
        }
      }, 220);
    });
  }

  function init() {
    window.vistOpenCookieSettings = openModal;
    document.addEventListener('click', function (ev) {
      var trigger = ev.target && ev.target.closest ? ev.target.closest('[data-open-cookie-settings]') : null;
      if (trigger) {
        ev.preventDefault();
        openModal();
      }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') removeModal();
    });
    renderBanner();
    bindFooterNewsletter();
    bindErrorMonitor();
    bindPageTransitionCover();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
