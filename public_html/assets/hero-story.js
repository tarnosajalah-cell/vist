(() => {
  const hero = document.getElementById('vistStoryHero');
  if (!hero) return;

  const stage = hero.querySelector('.vist-story-stage');
  const canvas = hero.querySelector('.vist-story-canvas');
  const bar = hero.querySelector('.vist-story-progress-bar');
  const beats = Array.from(hero.querySelectorAll('[data-story-beat]'));
  const totalFrames = parseInt(hero.getAttribute('data-frame-count') || '36', 10);
  const base = hero.getAttribute('data-frame-base') || '/assets/hero-story/frame-';
  const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const ctx = canvas ? canvas.getContext('2d') : null;
  const frames = new Array(totalFrames).fill(null);
  let currentDrawn = -1;
  let rafId = 0;
  let isVisible = true;

  const pad2 = (n) => (n < 10 ? '0' + n : String(n));

  const drawFrame = (idx) => {
    if (!ctx || !canvas) return;
    let pick = frames[idx];
    if (!pick) {
      for (let d = 1; d < totalFrames; d++) {
        if (idx - d >= 0 && frames[idx - d]) { pick = frames[idx - d]; break; }
        if (idx + d < totalFrames && frames[idx + d]) { pick = frames[idx + d]; break; }
      }
    }
    if (!pick) return;
    ctx.drawImage(pick, 0, 0, canvas.width, canvas.height);
    currentDrawn = idx;
    if (stage && !stage.classList.contains('is-canvas-ready')) {
      stage.classList.add('is-canvas-ready');
    }
  };

  const loadFrame = (idx) => {
    if (idx < 0 || idx >= totalFrames || frames[idx]) return;
    const img = new Image();
    img.decoding = 'async';
    img.onload = () => {
      frames[idx] = img;
      if (currentDrawn === -1 && idx === 0) drawFrame(0);
    };
    img.src = base + pad2(idx) + '.webp';
  };

  const jumpToPartnerChoice = (key, tabKey) => {
    const hub = document.getElementById('partnerHub');
    if (tabKey) {
      const tabBtn = document.querySelector('#partnerHubTabs [data-hub-tab="' + tabKey + '"]');
      if (tabBtn) tabBtn.click();
    }
    if (key && tabKey !== 'oleholeh') {
      const catBtn = document.querySelector('#partnerCatFilters [data-partner-cat="' + key + '"]');
      if (catBtn) catBtn.click();
    }
    if (hub) {
      hub.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
    }
  };

  hero.querySelectorAll('[data-story-jump]').forEach((el) => {
    el.addEventListener('click', (e) => {
      e.preventDefault();
      jumpToPartnerChoice(el.getAttribute('data-story-jump') || 'all', 'tiket');
    });
  });

  const planOpts = Array.from(hero.querySelectorAll('.vist-planner-opt'));
  let selectedPlan = { key: 'atraksi', tab: 'tiket' };
  planOpts.forEach((btn) => {
    btn.addEventListener('click', () => {
      planOpts.forEach((b) => {
        const on = b === btn;
        b.classList.toggle('is-selected', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
      });
      selectedPlan = {
        key: btn.getAttribute('data-plan-key') || 'atraksi',
        tab: btn.getAttribute('data-plan-tab') || 'tiket',
      };
    });
  });

  const goBtn = document.getElementById('vistStoryPlanGo');
  if (goBtn) {
    goBtn.addEventListener('click', () => {
      jumpToPartnerChoice(selectedPlan.key, selectedPlan.tab);
    });
  }

  if (reduced) {
    loadFrame(0);
    return;
  }

  const update = () => {
    rafId = 0;
    if (!isVisible) return;
    const rect = hero.getBoundingClientRect();
    const scrollable = Math.max(1, hero.offsetHeight - window.innerHeight);
    const progress = Math.min(1, Math.max(0, -rect.top / scrollable));
    const frameIdx = Math.min(totalFrames - 1, Math.max(0, Math.round(progress * (totalFrames - 1))));

    if (frameIdx !== currentDrawn) {
      drawFrame(frameIdx);
    }
    if (bar) {
      bar.style.width = (progress * 100).toFixed(1) + '%';
    }

    const activeBeat = progress < 0.27 ? 0 : progress < 0.56 ? 1 : progress < 0.78 ? 2 : 3;
    if (stage) {
      stage.setAttribute('data-stage', String(activeBeat));
    }
    beats.forEach((b, i) => {
      b.classList.toggle('is-active', i === activeBeat);
    });
  };

  const onScroll = () => {
    if (!rafId && isVisible) {
      rafId = window.requestAnimationFrame(update);
    }
  };

  if ('IntersectionObserver' in window) {
    const io = new IntersectionObserver((entries) => {
      isVisible = !!(entries[0] && entries[0].isIntersecting);
      if (isVisible) onScroll();
    }, { rootMargin: '200px 0px' });
    io.observe(hero);
  }

  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll, { passive: true });

  [0, 17, 35, 8, 26].forEach(loadFrame);
  const preloadRest = () => {
    for (let i = 0; i < totalFrames; i++) {
      loadFrame(i);
    }
  };
  if ('requestIdleCallback' in window) {
    window.requestIdleCallback(preloadRest, { timeout: 1200 });
  } else {
    window.setTimeout(preloadRest, 250);
  }
  update();
})();

(() => {
  const rail = document.getElementById('vistChapterRail');
  const fill = document.getElementById('vistChapterFill');
  const epilogue = document.getElementById('vistStoryEpilogue');
  const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!rail && !epilogue) return;

  const dots = rail ? Array.from(rail.querySelectorAll('[data-chapter-target]')) : [];
  const targets = dots.map((d) => ({
    dot: d,
    el: document.getElementById(d.getAttribute('data-chapter-target') || ''),
  })).filter((x) => x.el);

  let raf = 0;
  const syncPageStory = () => {
    raf = 0;
    const maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
    const pct = Math.min(1, Math.max(0, window.scrollY / maxScroll));
    if (fill) {
      fill.style.height = (pct * 100).toFixed(1) + '%';
    }
    if (targets.length) {
      let activeIdx = 0;
      const mid = window.innerHeight * 0.45;
      targets.forEach((t, i) => {
        if (t.el.getBoundingClientRect().top <= mid) activeIdx = i;
      });
      targets.forEach((t, i) => t.dot.classList.toggle('is-active', i === activeIdx));
    }
    if (epilogue && !reduced) {
      const r = epilogue.getBoundingClientRect();
      if (r.top < window.innerHeight && r.bottom > 0) {
        const ep = Math.min(1, Math.max(0, (window.innerHeight - r.top) / (window.innerHeight + r.height)));
        const scale = 1.08 - ep * 0.08;
        epilogue.style.setProperty('--vist-epi-scale', scale.toFixed(4));
      }
    }
  };

  const onScroll = () => {
    if (!raf) raf = window.requestAnimationFrame(syncPageStory);
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll, { passive: true });
  syncPageStory();
})();

(() => {
  const bridges = Array.from(document.querySelectorAll('[data-story-bridge]'));
  const shelves = Array.from(document.querySelectorAll('.vist-journey-shelf'));
  const chapters = Array.from(document.querySelectorAll('[data-story-chapter]'));
  const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!bridges.length && !shelves.length && !chapters.length) return;

  if (reduced) {
    bridges.forEach((b) => b.style.setProperty('--vist-bridge-p', '1'));
    chapters.forEach((c) => c.setAttribute('data-story-chapter', 'active'));
    return;
  }

  let raf = 0;
  const syncConnectedChapters = () => {
    raf = 0;
    const vh = window.innerHeight || 720;
    let activeMood = 'dawn';

    bridges.forEach((b) => {
      const r = b.getBoundingClientRect();
      const p = Math.min(1, Math.max(0, (vh * 0.92 - r.top) / (vh * 0.48)));
      b.style.setProperty('--vist-bridge-p', p.toFixed(3));
      if (r.top <= vh * 0.52) {
        const m = b.getAttribute('data-story-mood');
        if (m) activeMood = m;
      }
    });

    const epi = document.getElementById('vistStoryEpilogue');
    if (epi && epi.getBoundingClientRect().top <= vh * 0.65) {
      activeMood = 'twilight';
    }
    if (document.body && document.documentElement.getAttribute('data-theme') !== 'dark') {
      document.body.setAttribute('data-story-mood', activeMood);
    }

    chapters.forEach((c) => {
      const r = c.getBoundingClientRect();
      if (r.top <= vh * 0.88) {
        c.setAttribute('data-story-chapter', 'active');
      }
    });

    shelves.forEach((s) => {
      const r = s.getBoundingClientRect();
      const lit = r.top <= vh * 0.72 && r.bottom >= vh * 0.18;
      s.setAttribute('data-shelf-lit', lit ? '1' : '0');
    });
  };

  const onScroll = () => {
    if (!raf) raf = window.requestAnimationFrame(syncConnectedChapters);
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll, { passive: true });
  syncConnectedChapters();
})();

(() => {
  const menuIntro = document.querySelector('[data-menu-story="1"]');
  if (!menuIntro) return;
  const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const moodStart = menuIntro.getAttribute('data-story-mood-start') || 'morning';
  const moodEnd = menuIntro.getAttribute('data-story-mood-end') || 'twilight';
  let raf = 0;
  const tickMenu = () => {
    raf = 0;
    const maxS = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
    const p = Math.min(1, Math.max(0, window.scrollY / maxS));
    menuIntro.style.setProperty('--vist-menu-read', (p * 100).toFixed(1) + '%');
    if (!reduced) {
      menuIntro.style.setProperty('--vist-menu-scale', (1.02 + Math.min(0.08, p * 0.14)).toFixed(4));
    }
    if (document.body && document.documentElement.getAttribute('data-theme') !== 'dark') {
      document.body.setAttribute('data-story-mood', p > 0.62 ? moodEnd : moodStart);
    }
  };
  const onS = () => { if (!raf) raf = window.requestAnimationFrame(tickMenu); };
  window.addEventListener('scroll', onS, { passive: true });
  window.addEventListener('resize', onS, { passive: true });
  tickMenu();
})();


(() => {
  const stages = Array.from(document.querySelectorAll('[data-story-video]'));
  if (!stages.length) return;
  const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const pad2 = (n) => (n < 10 ? '0' + n : String(n));

  stages.forEach((sec) => {
    const canvas = sec.querySelector('.vist-video-canvas');
    const ctx = canvas ? canvas.getContext('2d') : null;
    const total = parseInt(sec.getAttribute('data-frame-count') || '24', 10);
    const base = sec.getAttribute('data-frame-base') || '';
    const bar = sec.querySelector('.vist-video-progress-bar');
    const counter = sec.querySelector('[data-video-counter]');
    const beats = Array.from(sec.querySelectorAll('[data-video-beat]'));
    if (!ctx || !canvas || !base) return;

    const frames = new Array(total).fill(null);
    let drawn = -1;
    let preloaded = false;
    let visible = false;
    let raf = 0;

    const draw = (idx) => {
      let img = frames[idx];
      if (!img) {
        for (let d = 1; d < total; d++) {
          if (idx - d >= 0 && frames[idx - d]) { img = frames[idx - d]; break; }
          if (idx + d < total && frames[idx + d]) { img = frames[idx + d]; break; }
        }
      }
      if (!img) return;
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      drawn = idx;
      if (!sec.classList.contains('is-canvas-ready')) {
        sec.classList.add('is-canvas-ready');
      }
    };

    const loadIdx = (i) => {
      if (i < 0 || i >= total || frames[i]) return;
      const im = new Image();
      im.decoding = 'async';
      im.onload = () => {
        frames[i] = im;
        if (drawn === -1 && i === 0) draw(0);
      };
      im.src = base + pad2(i) + '.webp';
    };

    const preloadAll = () => {
      if (preloaded) return;
      preloaded = true;
      [0, Math.floor(total / 2), total - 1].forEach(loadIdx);
      for (let i = 0; i < total; i++) loadIdx(i);
    };

    if (reduced) {
      loadIdx(0);
      return;
    }

    const tick = () => {
      raf = 0;
      if (!visible) return;
      const r = sec.getBoundingClientRect();
      const vh = window.innerHeight || 720;
      const scrollable = Math.max(1, sec.offsetHeight - vh);
      const p = Math.min(1, Math.max(0, -r.top / scrollable));
      const idx = Math.min(total - 1, Math.max(0, Math.round(p * (total - 1))));
      if (idx !== drawn) draw(idx);
      if (bar) bar.style.width = (p * 100).toFixed(1) + '%';
      if (counter) counter.textContent = pad2(idx + 1) + ' / ' + total;
      if (beats.length) {
        const bi = Math.min(beats.length - 1, Math.floor(p * beats.length * 0.999));
        beats.forEach((b, i) => b.classList.toggle('is-active', i === bi));
      }
    };

    const onScroll = () => {
      if (!raf && visible) raf = window.requestAnimationFrame(tick);
    };

    if ('IntersectionObserver' in window) {
      const io = new IntersectionObserver((entries) => {
        const isIn = !!(entries[0] && entries[0].isIntersecting);
        visible = isIn;
        if (isIn) {
          preloadAll();
          onScroll();
        }
      }, { rootMargin: '350px 0px' });
      io.observe(sec);
    } else {
      visible = true;
      preloadAll();
    }

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll, { passive: true });
  });
})();
