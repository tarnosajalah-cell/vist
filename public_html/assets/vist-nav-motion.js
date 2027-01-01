(function () {
  'use strict';

  var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function initFloatingPillTopbar() {
    var topbar = document.querySelector('.topbar');
    if (!topbar) return;
    var onScroll = function () {
      if (window.scrollY > 14) topbar.classList.add('is-scrolled');
      else topbar.classList.remove('is-scrolled');
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    var actions = topbar.querySelector('.nav-actions');
    if (!actions || prefersReduced) return;
    var glider = document.createElement('span');
    glider.className = 'vist-nav-glider';
    glider.setAttribute('aria-hidden', 'true');
    actions.insertBefore(glider, actions.firstChild);

    var items = actions.querySelectorAll('a, button, .lang-pill');
    var move = function (el) {
      if (!el || el.classList.contains('hidden')) return;
      var aRect = actions.getBoundingClientRect();
      var r = el.getBoundingClientRect();
      if (r.width <= 0) return;
      glider.style.width = r.width + 'px';
      glider.style.transform = 'translate3d(' + (r.left - aRect.left) + 'px, 0, 0)';
      glider.style.opacity = '1';
    };
    items.forEach(function (el) {
      el.addEventListener('mouseenter', function () { move(el); });
      el.addEventListener('focus', function () { move(el); });
    });
    actions.addEventListener('mouseleave', function () {
      glider.style.opacity = '0';
    });
  }

  function initMagneticUnderline() {
    var tabsWrap = document.querySelector('.search-tabs');
    if (!tabsWrap) return;
    var line = document.createElement('span');
    line.className = 'vist-mag-underline';
    line.setAttribute('aria-hidden', 'true');
    tabsWrap.appendChild(line);

    var getActive = function () {
      return tabsWrap.querySelector('.search-tab.active') || tabsWrap.querySelector('.search-tab');
    };
    var snap = function (el) {
      if (!el) return;
      var left = el.offsetLeft;
      var width = el.offsetWidth;
      if (width <= 0) return;
      line.style.width = width + 'px';
      line.style.transform = 'translate3d(' + left + 'px, 0, 0)';
      line.style.opacity = '1';
    };

    var tabs = tabsWrap.querySelectorAll('.search-tab');
    tabs.forEach(function (t) {
      t.addEventListener('mouseenter', function () { snap(t); });
      t.addEventListener('focus', function () { snap(t); });
      t.addEventListener('click', function () { snap(t); });
    });
    tabsWrap.addEventListener('mouseleave', function () { snap(getActive()); });
    window.addEventListener('resize', function () { snap(getActive()); }, { passive: true });
    requestAnimationFrame(function () { snap(getActive()); });
  }

  function initLiquidRail(containerSelector, itemSelector) {
    var rail = document.querySelector(containerSelector);
    if (!rail) return;
    var blob = document.createElement('span');
    blob.className = 'vist-liquid-blob';
    blob.setAttribute('aria-hidden', 'true');
    rail.insertBefore(blob, rail.firstChild);

    var morphTimer = null;
    var getActive = function () {
      return rail.querySelector(itemSelector + '.active') || rail.querySelector(itemSelector);
    };
    var move = function (el, animateMorph) {
      if (!el) return;
      var left = el.offsetLeft;
      var top = el.offsetTop;
      var width = el.offsetWidth;
      var height = el.offsetHeight;
      if (width <= 0 || height <= 0) return;
      if (animateMorph && !prefersReduced) {
        blob.classList.add('is-morphing');
        clearTimeout(morphTimer);
        morphTimer = setTimeout(function () {
          blob.classList.remove('is-morphing');
        }, 260);
      }
      blob.style.top = top + 'px';
      blob.style.height = height + 'px';
      blob.style.width = width + 'px';
      blob.style.transform = 'translate3d(' + left + 'px, 0, 0)';
      blob.style.opacity = '1';
    };

    var items = rail.querySelectorAll(itemSelector);
    items.forEach(function (it) {
      it.addEventListener('mouseenter', function () { move(it, true); });
      it.addEventListener('focus', function () { move(it, true); });
      it.addEventListener('click', function () {
        setTimeout(function () { move(getActive() || it, true); }, 20);
      });
    });
    rail.addEventListener('mouseleave', function () { move(getActive(), true); });
    window.addEventListener('resize', function () { move(getActive(), false); }, { passive: true });
    requestAnimationFrame(function () { move(getActive(), false); });
  }

  function initExpandableMobileNav() {
    var mnav = document.getElementById('mobileAppNav');
    if (!mnav) return;
    var items = mnav.querySelectorAll('.mnav-item');
    if (!items.length) return;
    var hasActive = mnav.querySelector('.mnav-item.active');
    if (!hasActive) {
      items[0].classList.add('active');
    }
    items.forEach(function (btn) {
      btn.addEventListener('click', function () {
        items.forEach(function (o) { o.classList.remove('active'); });
        btn.classList.add('active');
      });
    });
  }

  function initDesktopFloatingDock() {
    var path = window.location.pathname || '/';
    if (/^\/(admin|dashboard|masuk|daftar|2fa|auth|login)/i.test(path)) return;
    if (document.getElementById('vistFloatingDock')) return;

    var isEn = (document.documentElement.lang || '').toLowerCase().indexOf('en') === 0;
    var dockItems = [
      {
        href: '/',
        label: isEn ? 'Home' : 'Beranda',
        active: path === '/' || path === '/index.php',
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>'
      },
      {
        href: '/#destinasiNusantara',
        label: isEn ? 'Explore' : 'Jelajah',
        active: path.indexOf('/kategori') === 0 || path.indexOf('/lokasi') === 0,
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>'
      },
      {
        href: '/artikel',
        label: isEn ? 'Articles' : 'Artikel',
        active: path.indexOf('/artikel') === 0,
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>'
      },
      {
        href: '/#partnerHub',
        label: isEn ? 'Partners' : 'Partner',
        active: false,
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>'
      },
      {
        href: '/olahraga-urban',
        label: isEn ? 'Urban Sports' : 'Olahraga',
        active: path.indexOf('/olahraga') === 0,
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M6.5 6.5c3.5 3.5 3.5 7.5 0 11"/><path d="M17.5 6.5c-3.5 3.5-3.5 7.5 0 11"/></svg>'
      },
      {
        href: '/laundry',
        label: 'Laundry',
        active: path.indexOf('/laundry') === 0,
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="2"/><circle cx="12" cy="13" r="5"/><circle cx="8" cy="6" r="1"/><circle cx="11" cy="6" r="1"/></svg>'
      }
    ];

    var dock = document.createElement('nav');
    dock.id = 'vistFloatingDock';
    dock.className = 'vist-floating-dock';
    dock.setAttribute('aria-label', isEn ? 'Floating quick dock' : 'Dock navigasi cepat');

    var links = [];
    dockItems.forEach(function (item, idx) {
      var a = document.createElement('a');
      a.className = 'vist-dock-item' + (item.active ? ' is-active' : '');
      a.href = item.href;
      a.setAttribute('aria-label', item.label);
      a.innerHTML = item.svg + '<span class="vist-dock-tip" role="tooltip">' + item.label + '</span>';
      a.addEventListener('mouseenter', function () {
        links.forEach(function (el, j) {
          el.classList.toggle('is-neighbor', Math.abs(j - idx) === 1);
        });
      });
      links.push(a);
      dock.appendChild(a);
    });

    dock.addEventListener('mouseleave', function () {
      links.forEach(function (el) { el.classList.remove('is-neighbor'); });
    });

    document.body.appendChild(dock);

    var syncVisibility = function () {
      var compareBar = document.querySelector('.compare-bar:not(.hidden)');
      var nearFooter = (window.innerHeight + window.scrollY) >= (document.documentElement.scrollHeight - 160);
      dock.classList.toggle('is-hidden', Boolean(compareBar) || nearFooter);
    };
    window.addEventListener('scroll', syncVisibility, { passive: true });
    window.addEventListener('resize', syncVisibility, { passive: true });
    syncVisibility();
  }

  function boot() {
    initFloatingPillTopbar();
    initMagneticUnderline();
    initLiquidRail('#quickJumpDock', '.qj-pill');
    initLiquidRail('#partnerHubTabs', '.chip');
    initLiquidRail('#destRegionTabs', '.chip');
    initExpandableMobileNav();
    initDesktopFloatingDock();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
