(function () {
  'use strict';

  var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function checkmarkSvg(size) {
    var s = size || 20;
    return '<svg class="vist-check-svg" width="' + s + '" height="' + s + '" viewBox="0 0 24 24" aria-hidden="true">' +
      '<circle class="vist-check-circle" cx="12" cy="12" r="10"></circle>' +
      '<path class="vist-check-tick" d="M7.5 12.5 10.6 15.6 16.8 9.2"></path>' +
      '</svg>';
  }

  /* 01 | Dark Mode Wipe — radial circular reveal from #themeToggleBtn */
  function initDarkModeWipe() {
    var btn = document.getElementById('themeToggleBtn');
    if (!btn || prefersReduced) return;

    btn.addEventListener('click', function (ev) {
      var rect = btn.getBoundingClientRect();
      var x = ev.clientX || (rect.left + rect.width / 2);
      var y = ev.clientY || (rect.top + rect.height / 2);
      var maxR = Math.hypot(
        Math.max(x, window.innerWidth - x),
        Math.max(y, window.innerHeight - y)
      );

      if (typeof document.startViewTransition === 'function') {
        try {
          var vt = document.startViewTransition(function () {
            /* Theme class toggled by app.js listener on same click */
          });
          vt.ready.then(function () {
            document.documentElement.animate(
              {
                clipPath: [
                  'circle(0px at ' + x + 'px ' + y + 'px)',
                  'circle(' + maxR + 'px at ' + x + 'px ' + y + 'px)'
                ]
              },
              {
                duration: 520,
                easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                pseudoElement: '::view-transition-new(root)'
              }
            );
          }).catch(function () {});
          return;
        } catch (e) {}
      }

      var overlay = document.createElement('div');
      overlay.className = 'vist-theme-wipe-overlay';
      overlay.style.setProperty('--wipe-x', x + 'px');
      overlay.style.setProperty('--wipe-y', y + 'px');
      var goingDark = document.documentElement.getAttribute('data-theme') !== 'dark';
      overlay.style.background = goingDark ? 'rgba(7, 19, 22, 0.28)' : 'rgba(255, 255, 255, 0.32)';
      document.body.appendChild(overlay);
      requestAnimationFrame(function () {
        overlay.classList.add('is-expanding');
        setTimeout(function () {
          overlay.classList.add('is-fading');
          setTimeout(function () { overlay.remove(); }, 280);
        }, 420);
      });
    }, true);
  }

  /* 02 | Number Odometer — vertical rolling digits on KPI & counters */
  function animateOdometer(el) {
    if (!el || el.dataset.odoDone === '1' || prefersReduced) return;
    if (el.children && el.children.length > 0) return;
    var raw = (el.textContent || '').trim();
    if (!raw || raw.length > 16 || !/^(?:Rp\s*)?[\d.,]+(?:\s*%)?$/.test(raw)) return;
    el.dataset.odoDone = '1';

    var frag = document.createDocumentFragment();
    var tracks = [];
    for (var i = 0; i < raw.length; i++) {
      var ch = raw[i];
      if (ch >= '0' && ch <= '9') {
        var slot = document.createElement('span');
        slot.className = 'vist-odo-slot';
        var track = document.createElement('span');
        track.className = 'vist-odo-track';
        for (var d = 0; d <= 9; d++) {
          var dg = document.createElement('span');
          dg.className = 'vist-odo-digit';
          dg.textContent = String(d);
          track.appendChild(dg);
        }
        slot.appendChild(track);
        frag.appendChild(slot);
        tracks.push({ track: track, digit: parseInt(ch, 10), delay: i * 45 });
      } else {
        var sep = document.createElement('span');
        sep.textContent = ch;
        frag.appendChild(sep);
      }
    }
    el.classList.add('vist-odo');
    el.textContent = '';
    el.appendChild(frag);

    requestAnimationFrame(function () {
      tracks.forEach(function (t) {
        setTimeout(function () {
          t.track.style.transform = 'translate3d(0, -' + (t.digit * 10) + '%, 0)';
        }, t.delay);
      });
    });
  }

  function initNumberOdometers() {
    var targets = document.querySelectorAll('.stat-val, .adm-kpi-val, [data-odometer="1"]');
    if (!targets.length || prefersReduced) return;
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (en.isIntersecting) {
            animateOdometer(en.target);
            io.unobserve(en.target);
          }
        });
      }, { threshold: 0.25 });
      targets.forEach(function (el) { io.observe(el); });
    } else {
      targets.forEach(animateOdometer);
    }
  }

  /* 03 | Text Decode — crisp editorial character decode on hero pill & brand sub */
  function decodeText(el) {
    if (!el || el.dataset.decodeDone === '1' || prefersReduced) return;
    var original = (el.textContent || '').trim();
    if (!original || original.length > 48) return;
    el.dataset.decodeDone = '1';
    var glyphs = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789#%&*';
    var frame = 0;
    var totalFrames = Math.min(20, Math.max(10, original.length));
    el.classList.add('vist-decoding');

    var timer = setInterval(function () {
      frame++;
      var revealed = Math.floor((frame / totalFrames) * original.length);
      var out = '';
      for (var i = 0; i < original.length; i++) {
        var c = original[i];
        if (i < revealed || c === ' ' || c === '·' || c === '-') {
          out += c;
        } else {
          out += glyphs[Math.floor(Math.random() * glyphs.length)];
        }
      }
      el.textContent = out;
      if (frame >= totalFrames) {
        clearInterval(timer);
        el.textContent = original;
        el.classList.remove('vist-decoding');
      }
    }, 26);
  }

  function initTextDecode() {
    var els = document.querySelectorAll('.hero-slide.active .glass-pill:first-child, [data-decode="1"]');
    els.forEach(function (el) {
      setTimeout(function () { decodeText(el); }, 120);
    });
  }

  /* 04 | Drag Lift — lift-and-reorder for saved spots & drag-lift lists */
  function initDragLift(container) {
    if (!container || container.dataset.dragBound === '1') return;
    container.dataset.dragBound = '1';
    var dragged = null;

    var bindItems = function () {
      container.querySelectorAll('.saved-spot-row, [data-drag-item]').forEach(function (item) {
        if (item.dataset.dragItemBound === '1') return;
        item.dataset.dragItemBound = '1';
        item.classList.add('vist-drag-item');
        item.setAttribute('draggable', 'true');

        item.addEventListener('dragstart', function () {
          dragged = item;
          item.classList.add('is-dragging');
        });
        item.addEventListener('dragend', function () {
          item.classList.remove('is-dragging');
          container.querySelectorAll('.is-drag-over').forEach(function (x) {
            x.classList.remove('is-drag-over');
          });
          dragged = null;
        });
        item.addEventListener('dragover', function (e) {
          e.preventDefault();
          if (!dragged || dragged === item) return;
          item.classList.add('is-drag-over');
        });
        item.addEventListener('dragleave', function () {
          item.classList.remove('is-drag-over');
        });
        item.addEventListener('drop', function (e) {
          e.preventDefault();
          item.classList.remove('is-drag-over');
          if (!dragged || dragged === item) return;
          var rect = item.getBoundingClientRect();
          var before = (e.clientY - rect.top) < rect.height / 2;
          container.insertBefore(dragged, before ? item : item.nextSibling);
        });
      });
    };

    bindItems();
    if ('MutationObserver' in window) {
      new MutationObserver(bindItems).observe(container, { childList: true });
    }
  }

  /* 05 | Avatar Fan Out — interactive hover/tap fan-out on avatar clusters */
  function initAvatarFanOut() {
    document.querySelectorAll('.vist-avatar-fan').forEach(function (cluster) {
      cluster.addEventListener('click', function () {
        cluster.classList.toggle('is-fanned');
      });
    });
  }

  /* 06 | Toast Stack — stacked notification deck with hover/tap expand + Checkmark Draw */
  var toastStackEl = null;
  function getToastStack() {
    if (!toastStackEl) {
      toastStackEl = document.createElement('div');
      toastStackEl.className = 'vist-toast-stack';
      toastStackEl.setAttribute('aria-live', 'polite');
      toastStackEl.addEventListener('click', function () {
        toastStackEl.classList.toggle('is-expanded');
      });
      document.body.appendChild(toastStackEl);
    }
    return toastStackEl;
  }

  function showStackedToast(message, isSuccess) {
    var stack = getToastStack();
    var card = document.createElement('div');
    card.className = 'vist-toast-card';
    card.innerHTML = (isSuccess !== false ? checkmarkSvg(20) : '') + '<span></span>';
    card.querySelector('span').textContent = String(message || '');
    stack.insertBefore(card, stack.firstChild);

    setTimeout(function () {
      card.classList.add('is-leaving');
      setTimeout(function () { card.remove(); }, 280);
    }, 3600);
  }

  function hookLegacyToast() {
    var legacy = document.getElementById('toast');
    if (!legacy || !('MutationObserver' in window)) return;
    new MutationObserver(function () {
      var txt = (legacy.textContent || '').trim();
      if (txt && !legacy.classList.contains('hidden')) {
        legacy.classList.add('hidden');
        showStackedToast(txt, true);
      }
    }).observe(legacy, { attributes: true, childList: true, characterData: true, subtree: true });
  }

  /* 07 | Swipe Actions + 10 | Delete Collapse */
  function collapseRemove(el, onDone) {
    if (!el) return;
    if (prefersReduced) {
      el.remove();
      if (typeof onDone === 'function') onDone();
      return;
    }
    el.style.maxHeight = el.offsetHeight + 'px';
    requestAnimationFrame(function () {
      el.classList.add('vist-collapsing');
      setTimeout(function () {
        el.remove();
        if (typeof onDone === 'function') onDone();
      }, 340);
    });
  }

  function enhanceSwipeRows(container) {
    if (!container) return;
    container.querySelectorAll('.saved-spot-row').forEach(function (row) {
      if (row.dataset.swipeBound === '1') return;
      row.dataset.swipeBound = '1';
      var startX = 0;
      var deltaX = 0;
      row.addEventListener('touchstart', function (e) {
        if (e.touches && e.touches[0]) startX = e.touches[0].clientX;
      }, { passive: true });
      row.addEventListener('touchmove', function (e) {
        if (!e.touches || !e.touches[0]) return;
        deltaX = e.touches[0].clientX - startX;
        if (deltaX < -10 && deltaX > -110) {
          row.style.transform = 'translateX(' + deltaX + 'px)';
        }
      }, { passive: true });
      row.addEventListener('touchend', function () {
        if (deltaX < -64) {
          var removeBtn = row.querySelector('[data-remove-spot], .btn-del');
          if (removeBtn) {
            collapseRemove(row, function () { removeBtn.click(); });
          } else {
            collapseRemove(row);
          }
        } else {
          row.style.transform = '';
        }
        deltaX = 0;
      });
    });
  }

  /* 08 | Checkmark Draw — inject animated SVG tick into .alert-ok banners */
  function initCheckmarkDraws() {
    document.querySelectorAll('.alert-ok').forEach(function (al) {
      if (al.dataset.checkBound === '1') return;
      al.dataset.checkBound = '1';
      var wrap = document.createElement('span');
      wrap.style.cssText = 'display:inline-flex;vertical-align:middle;margin-right:8px;';
      wrap.innerHTML = checkmarkSvg(20);
      al.insertBefore(wrap, al.firstChild);
    });
  }

  /* 09 | Carousel Depth — center focus + side depth scale on horizontal rails */
  function initCarouselDepth() {
    if (prefersReduced) return;
    var rails = document.querySelectorAll('.recent-strip, #partnerHub .vist-partner-rail');
    rails.forEach(function (rail) {
      rail.classList.add('vist-depth-rail');
      var update = function () {
        var rRect = rail.getBoundingClientRect();
        if (rRect.width <= 0) return;
        var center = rRect.left + rRect.width / 2;
        var kids = Array.prototype.slice.call(rail.children);
        if (kids.length < 3) {
          kids.forEach(function (k) {
            k.classList.remove('is-depth-side');
            k.classList.add('is-depth-focus');
          });
          return;
        }
        kids.forEach(function (k) {
          var kr = k.getBoundingClientRect();
          var kc = kr.left + kr.width / 2;
          var dist = Math.abs(center - kc);
          var isFocus = dist < Math.max(kr.width * 0.72, 220);
          k.classList.toggle('is-depth-focus', isFocus);
          k.classList.toggle('is-depth-side', !isFocus);
        });
      };
      rail.addEventListener('scroll', update, { passive: true });
      window.addEventListener('resize', update, { passive: true });
      requestAnimationFrame(update);
    });
  }

  function boot() {
    initDarkModeWipe();
    initNumberOdometers();
    initTextDecode();
    initAvatarFanOut();
    initCheckmarkDraws();
    initCarouselDepth();
    hookLegacyToast();

    document.querySelectorAll('.saved-spot-list, [data-drag-lift="1"]').forEach(function (list) {
      initDragLift(list);
      enhanceSwipeRows(list);
      if ('MutationObserver' in window) {
        new MutationObserver(function () { enhanceSwipeRows(list); }).observe(list, { childList: true });
      }
    });
  }

  window.VistMotion = {
    toast: showStackedToast,
    collapseRemove: collapseRemove,
    checkmarkSvg: checkmarkSvg,
    decodeText: decodeText,
    animateOdometer: animateOdometer
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
