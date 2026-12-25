(function () {
  const PREF_KEY = 'hn_user_prefs_v3';
  const FAV_KEY = 'hn_favs_v3';
  const CMP_KEY = 'hn_compare_v3';
  const THEME_KEY = 'hn_theme_v3';

  function readJson(key, fallback) {
    try {
      const raw = localStorage.getItem(key);
      if (raw) return JSON.parse(raw);
    } catch (e) {}
    return fallback;
  }

  function writeJson(key, val) {
    try {
      localStorage.setItem(key, JSON.stringify(val));
    } catch (e) {}
  }

  function showToast(msg) {
    let el = document.getElementById('hnToast');
    if (!el) {
      el = document.createElement('div');
      el.id = 'hnToast';
      el.className = 'toast';
      document.body.appendChild(el);
    }
    el.textContent = msg;
    el.classList.remove('hidden');
    clearTimeout(el._timer);
    el._timer = setTimeout(() => el.classList.add('hidden'), 2600);
  }

  function initAntiInspect() {
    document.addEventListener('contextmenu', (e) => {
      if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA')) return;
      e.preventDefault();
    });
    document.addEventListener('dragstart', (e) => {
      if (e.target && e.target.tagName === 'IMG') e.preventDefault();
    });
    document.addEventListener('keydown', (e) => {
      const k = (e.key || '').toLowerCase();
      const ctrl = e.ctrlKey || e.metaKey;
      if (e.key === 'F12') { e.preventDefault(); return; }
      if (ctrl && e.shiftKey && (k === 'i' || k === 'j' || k === 'c')) { e.preventDefault(); return; }
      if (ctrl && (k === 'u' || k === 's')) { e.preventDefault(); }
    });
  }


  function initHeroCarousel() {
    const wrap = document.getElementById('heroCarousel');
    if (!wrap) return;
    const slides = Array.from(wrap.querySelectorAll('.hero-slide'));
    const dots = Array.from(wrap.querySelectorAll('.carousel-dot'));
    const prevBtn = document.getElementById('heroPrev');
    const nextBtn = document.getElementById('heroNext');
    if (slides.length < 2) return;

    let current = parseInt(wrap.dataset.initialSlide || '0', 10) || 0;
    let timer = null;
    let touchStartX = 0;

    function loadSlideImg(idx) {
      const s = slides[(idx + slides.length) % slides.length];
      if (!s) return;
      const img = s.querySelector('img[data-src]');
      if (img && img.dataset.src && img.getAttribute('src') !== img.dataset.src) {
        img.src = img.dataset.src;
      }
    }

    function goTo(idx) {
      current = (idx + slides.length) % slides.length;
      loadSlideImg(current);
      loadSlideImg(current + 1);
      slides.forEach((s, i) => s.classList.toggle('active', i === current));
      dots.forEach((d, i) => d.classList.toggle('active', i === current));
    }
    window.addEventListener('load', () => {
      setTimeout(() => loadSlideImg(current + 1), 1500);
    }, { once: true });
    wrap._goToSlide = goTo;

    function startAuto() {
      stopAuto();
      timer = setInterval(() => goTo(current + 1), 5500);
    }

    function stopAuto() {
      if (timer) clearInterval(timer);
      timer = null;
    }

    if (prevBtn) prevBtn.addEventListener('click', () => { goTo(current - 1); startAuto(); });
    if (nextBtn) nextBtn.addEventListener('click', () => { goTo(current + 1); startAuto(); });
    dots.forEach((d) => {
      d.addEventListener('click', () => {
        goTo(Number(d.dataset.slideTo || 0));
        startAuto();
      });
    });

    wrap.addEventListener('mouseenter', stopAuto);
    wrap.addEventListener('mouseleave', startAuto);
    wrap.addEventListener('touchstart', (e) => {
      touchStartX = e.touches[0].clientX;
      stopAuto();
    }, { passive: true });
    wrap.addEventListener('touchend', (e) => {
      const dx = e.changedTouches[0].clientX - touchStartX;
      if (Math.abs(dx) > 40) {
        goTo(dx < 0 ? current + 1 : current - 1);
      }
      startAuto();
    }, { passive: true });

    startAuto();
  }

  function initReveal() {
    const items = document.querySelectorAll('.reveal');
    if (!items.length) return;
    if (!('IntersectionObserver' in window)) {
      items.forEach((el) => el.classList.add('is-visible'));
      return;
    }
    const io = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.08 });
    items.forEach((el) => io.observe(el));
  }

  function initTheme() {
    const saved = localStorage.getItem(THEME_KEY);
    if (saved === 'dark') {
      document.documentElement.setAttribute('data-theme', 'dark');
    }
    const btn = document.getElementById('themeToggleBtn');
    if (!btn) return;
    const syncLabel = () => {
      const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
      btn.textContent = isDark ? '☀' : '☾';
      btn.setAttribute('aria-label', isDark ? 'Mode Terang' : 'Mode Gelap');
    };
    syncLabel();
    btn.addEventListener('click', () => {
      const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
      if (isDark) {
        document.documentElement.removeAttribute('data-theme');
        localStorage.setItem(THEME_KEY, 'light');
      } else {
        document.documentElement.setAttribute('data-theme', 'dark');
        localStorage.setItem(THEME_KEY, 'dark');
      }
      syncLabel();
    });
  }

  function initPwa() {
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('/sw.js').catch(() => {});
    }
    let deferredPrompt = null;
    const installBtn = document.getElementById('pwaInstallBtn');
    window.addEventListener('beforeinstallprompt', (e) => {
      e.preventDefault();
      deferredPrompt = e;
      if (installBtn) installBtn.classList.remove('hidden');
    });
    if (installBtn) {
      installBtn.addEventListener('click', async () => {
        if (!deferredPrompt) return;
        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        installBtn.classList.add('hidden');
      });
    }
  }

  function recordInterest(cat, city, price) {
    const p = readJson(PREF_KEY, { categories: {}, cities: {}, avgPrice: 0, views: 0 });
    if (cat) p.categories[cat] = (p.categories[cat] || 0) + 1;
    if (city) {
      const key = String(city).toLowerCase();
      p.cities[key] = (p.cities[key] || 0) + 1;
    }
    const numPrice = Number(price) || 0;
    if (numPrice > 0) {
      p.avgPrice = p.views > 0 ? Math.round(((p.avgPrice * p.views) + numPrice) / (p.views + 1)) : numPrice;
      p.views += 1;
    }
    writeJson(PREF_KEY, p);
  }

  function initRecommendations() {
    const shelf = document.getElementById('recShelf');
    const grid = document.getElementById('recGrid');
    const cards = Array.from(document.querySelectorAll('[data-prop-card]'));
    if (!shelf || !grid || cards.length < 2) return;

    const prefs = readJson(PREF_KEY, { categories: {}, cities: {}, avgPrice: 0, views: 0 });
    const hasHistory = Object.keys(prefs.categories).length > 0 || Object.keys(prefs.cities).length > 0;
    if (!hasHistory) return;

    const scored = cards.map((card) => {
      const cat = card.dataset.cat || '';
      const city = (card.dataset.city || '').toLowerCase();
      const price = Number(card.dataset.price || 0);
      const featured = Number(card.dataset.featured || 0);
      let score = featured * 2;
      if (prefs.categories[cat]) score += prefs.categories[cat] * 4;
      if (prefs.cities[city]) score += prefs.cities[city] * 5;
      if (prefs.avgPrice > 0 && price > 0) {
        const diffRatio = Math.abs(price - prefs.avgPrice) / prefs.avgPrice;
        if (diffRatio <= 0.35) score += 3;
      }
      return { card, score };
    }).filter((x) => x.score > 0).sort((a, b) => b.score - a.score).slice(0, 3);

    if (scored.length === 0) return;
    grid.textContent = '';
    scored.forEach((item) => {
      const clone = item.card.cloneNode(true);
      clone.removeAttribute('data-prop-card');
      clone.classList.add('is-visible');
      grid.appendChild(clone);
    });
    shelf.classList.remove('hidden');
  }

  function initFavoritesAndCompare() {
    let favOnly = false;

    function syncBadges() {
      const favs = readJson(FAV_KEY, []);
      const cmps = readJson(CMP_KEY, []);

      const favBadge = document.getElementById('favCountBadge');
      if (favBadge) favBadge.textContent = String(favs.length);

      document.querySelectorAll('[data-fav-btn]').forEach((btn) => {
        const id = String(btn.dataset.favBtn);
        const on = favs.includes(id);
        btn.classList.toggle('active', on);
        if (btn.classList.contains('tool-fab')) {
          btn.textContent = on ? '♥' : '♡';
        }
      });

      document.querySelectorAll('[data-cmp-btn]').forEach((btn) => {
        const id = String(btn.dataset.cmpBtn);
        const on = cmps.some((x) => String(x.id) === id);
        btn.classList.toggle('active', on);
      });

      const bar = document.getElementById('compareBar');
      const countEl = document.getElementById('compareBarCount');
      if (bar && countEl) {
        countEl.textContent = String(cmps.length);
        bar.classList.toggle('hidden', cmps.length === 0);
      }

      if (favOnly) {
        document.querySelectorAll('[data-prop-card]').forEach((card) => {
          card.classList.toggle('hidden', !favs.includes(String(card.dataset.propId)));
        });
      }
    }

    document.body.addEventListener('click', (e) => {
      const favBtn = e.target.closest('[data-fav-btn]');
      if (favBtn) {
        e.preventDefault();
        const id = String(favBtn.dataset.favBtn);
        let favs = readJson(FAV_KEY, []);
        if (favs.includes(id)) {
          favs = favs.filter((x) => x !== id);
          showToast('Removed from favorites / Dihapus dari favorit.');
        } else {
          favs.push(id);
          showToast('Saved to favorites / Disimpan ke favorit.');
        }
        writeJson(FAV_KEY, favs);
        syncBadges();
        return;
      }

      const cmpBtn = e.target.closest('[data-cmp-btn]');
      if (cmpBtn) {
        e.preventDefault();
        const id = String(cmpBtn.dataset.cmpBtn);
        let cmps = readJson(CMP_KEY, []);
        if (cmps.some((x) => String(x.id) === id)) {
          cmps = cmps.filter((x) => String(x.id) !== id);
          writeJson(CMP_KEY, cmps);
          syncBadges();
          return;
        }
        if (cmps.length >= 3) {
          showToast('Maksimal 3 properti untuk dibandingkan.');
          return;
        }
        cmps.push({
          id: id,
          title: cmpBtn.dataset.title || '',
          cat: cmpBtn.dataset.cat || '',
          city: cmpBtn.dataset.city || '',
          landmark: cmpBtn.dataset.landmark || '',
          price: cmpBtn.dataset.priceText || '',
          facilities: cmpBtn.dataset.facilities || '-',
          url: cmpBtn.dataset.url || '#',
        });
        writeJson(CMP_KEY, cmps);
        showToast('Ditambahkan ke perbandingan.');
        syncBadges();
      }
    });

    const favToggle = document.getElementById('favFilterBtn');
    if (favToggle) {
      favToggle.addEventListener('click', () => {
        favOnly = !favOnly;
        favToggle.classList.toggle('btn-primary', favOnly);
        const favs = readJson(FAV_KEY, []);
        document.querySelectorAll('[data-prop-card]').forEach((card) => {
          card.classList.toggle('hidden', favOnly && !favs.includes(String(card.dataset.propId)));
        });
      });
    }

    const openCmp = document.getElementById('openCompareModal');
    const clearCmp = document.getElementById('clearCompareBtn');
    const modal = document.getElementById('compareModal');
    const closeCmp = document.getElementById('closeCompareModal');
    const bodyEl = document.getElementById('compareModalBody');

    if (clearCmp) {
      clearCmp.addEventListener('click', () => {
        writeJson(CMP_KEY, []);
        syncBadges();
      });
    }

    if (openCmp && modal && bodyEl) {
      openCmp.addEventListener('click', () => {
        const cmps = readJson(CMP_KEY, []);
        if (cmps.length === 0) return;
        bodyEl.textContent = '';
        const wrap = document.createElement('div');
        wrap.className = 'table-wrap';
        const table = document.createElement('table');
        table.className = 'table';
        const thead = document.createElement('thead');
        const headTr = document.createElement('tr');
        const th0 = document.createElement('th');
        th0.textContent = 'Aspek';
        headTr.appendChild(th0);
        cmps.forEach((c) => {
          const th = document.createElement('th');
          const a = document.createElement('a');
          const safeUrl = (typeof c.url === 'string' && c.url.startsWith('/')) ? c.url : '#';
          a.setAttribute('href', safeUrl);
          a.textContent = String(c.title || '');
          th.appendChild(a);
          headTr.appendChild(th);
        });
        thead.appendChild(headTr);
        table.appendChild(thead);
        const tbody = document.createElement('tbody');
        const rows = [
          ['Kategori', (c) => c.cat],
          ['Tarif', (c) => c.price],
          ['Kota', (c) => c.city],
          ['Patokan', (c) => c.landmark],
          ['Fasilitas', (c) => c.facilities],
        ];
        rows.forEach(([label, fn]) => {
          const tr = document.createElement('tr');
          const td0 = document.createElement('td');
          const st = document.createElement('strong');
          st.textContent = label;
          td0.appendChild(st);
          tr.appendChild(td0);
          cmps.forEach((c) => {
            const td = document.createElement('td');
            td.textContent = String(fn(c) || '-');
            tr.appendChild(td);
          });
          tbody.appendChild(tr);
        });
        table.appendChild(tbody);
        wrap.appendChild(table);
    requestAnimationFrame(() => enhanceTableWrap(wrap));
        bodyEl.appendChild(wrap);
        modal.classList.remove('hidden');
      });
    }

    if (closeCmp && modal) {
      closeCmp.addEventListener('click', () => modal.classList.add('hidden'));
      modal.addEventListener('click', (e) => {
        if (e.target === modal) modal.classList.add('hidden');
      });
    }

    syncBadges();
  }

  function initClearButtons() {
    document.body.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-clear-target]');
      if (!btn) return;
      const input = document.getElementById(btn.dataset.clearTarget);
      if (!input) return;
      input.value = '';
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.focus();
    });

    document.querySelectorAll('[data-clear-target]').forEach((btn) => {
      const input = document.getElementById(btn.dataset.clearTarget);
      if (!input) return;
      const sync = () => btn.classList.toggle('hidden', input.value.trim().length === 0);
      input.addEventListener('input', sync);
      sync();
    });
  }

  function initGalleryAndLightbox() {
    const mainImg = document.getElementById('galleryMainImg');
    const lightbox = document.getElementById('lightboxModal');
    const lightboxImg = document.getElementById('lightboxImg');
    if (!mainImg) return;

    document.querySelectorAll('[data-thumb-src]').forEach((btn) => {
      btn.addEventListener('click', () => {
        mainImg.src = btn.dataset.thumbSrc;
        document.querySelectorAll('[data-thumb-src]').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
      });
    });

    if (lightbox && lightboxImg) {
      mainImg.addEventListener('click', () => {
        lightboxImg.src = mainImg.src;
        lightbox.classList.remove('hidden');
      });
      lightbox.addEventListener('click', () => lightbox.classList.add('hidden'));
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') lightbox.classList.add('hidden');
      });
    }
  }

  function initShareAndWaTracker() {
    const shareBtn = document.getElementById('sharePropBtn');
    if (shareBtn) {
      shareBtn.addEventListener('click', async () => {
        const url = window.location.href;
        const title = document.title;
        if (navigator.share) {
          try {
            await navigator.share({ title, url });
            return;
          } catch (e) {}
        }
        try {
          await navigator.clipboard.writeText(url);
          showToast('Tautan disalin / Link copied.');
        } catch (e) {
          showToast('Salin tautan dari bilah alamat browser.');
        }
      });
    }

    const surveyDateInput = document.getElementById('surveyDateInput');
    const waLinks = document.querySelectorAll('[data-wa-track]');

    function formatIndoDate(iso) {
      if (!iso || iso.indexOf('-') === -1) return '';
      const parts = iso.split('-');
      return parts.length === 3 ? parts[2] + '-' + parts[1] + '-' + parts[0] : iso;
    }

    if (surveyDateInput) {
      surveyDateInput.addEventListener('change', () => {
        const formatted = formatIndoDate(surveyDateInput.value);
        waLinks.forEach((a) => {
          const baseHref = a.dataset.baseWa || a.href;
          if (!a.dataset.baseWa) a.dataset.baseWa = baseHref;
          const extra = formatted ? encodeURIComponent(' Rencana survei/check-in tanggal ' + formatted + '.') : '';
          a.href = baseHref + extra;
        });
      });
    }

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.content : '';
    waLinks.forEach((a) => {
      a.addEventListener('click', () => {
        const propId = a.dataset.waTrack;
        if (!propId || !csrfToken) return;
        const fd = new FormData();
        fd.append('_csrf', csrfToken);
        fd.append('property_id', propId);
        fd.append('event', 'wa_click');
        fetch('/track.php', { method: 'POST', body: fd, keepalive: true }).catch(() => {});
      });
    });
  }

  function initSeoMeterAndAssistant() {
    const titleEl = document.getElementById('f_title');
    const cityEl = document.getElementById('f_city');
    const landEl = document.getElementById('f_landmark');
    const facEl = document.getElementById('f_facilities');
    const descEl = document.getElementById('f_description');
    const scoreText = document.getElementById('seoScoreText');
    const scoreFill = document.getElementById('seoScoreFill');

    function updateSeoScore() {
      if (!scoreText || !scoreFill || !titleEl) return;
      let score = 0;
      const t = titleEl.value.trim();
      const c = cityEl ? cityEl.value.trim() : '';
      const l = landEl ? landEl.value.trim() : '';
      const f = facEl ? facEl.value.trim() : '';
      const d = descEl ? descEl.value.trim() : '';

      if (t.length >= 18) score += 25;
      else if (t.length >= 8) score += 12;
      if (c.length >= 3) score += 15;
      if (l.length >= 6) score += 20;
      if (f.length >= 5) score += 15;
      if (d.length >= 120) score += 25;
      else if (d.length >= 50) score += 12;

      scoreText.textContent = score + '%';
      scoreFill.style.width = score + '%';
      scoreFill.style.background = score >= 80 ? '#059669' : (score >= 50 ? '#0284C7' : '#0D9488');
    }

    [titleEl, cityEl, landEl, facEl, descEl].forEach((el) => {
      if (el) el.addEventListener('input', updateSeoScore);
    });
    updateSeoScore();

    const btn = document.getElementById('generateSeoBtn');
    if (!btn) return;
    btn.addEventListener('click', () => {
      const catEl = document.getElementById('f_category');
      const provEl = document.getElementById('f_province');
      const priceEl = document.getElementById('f_price');
      const unitEl = document.getElementById('f_unit');
      const noteEl = document.getElementById('seoAssistantStatus');

      const catMap = { kos: 'Kos', homestay: 'Homestay', apartemen: 'Apartemen', penginapan: 'Penginapan' };
      const catLabel = catMap[catEl.value] || 'Hunian';
      const city = (cityEl.value || '').trim();
      const prov = (provEl.value || '').trim();
      const landmark = (landEl.value || '').trim();
      const fac = facEl ? facEl.value.trim() : '';
      const priceNum = Number(priceEl.value || 0);
      const unit = unitEl.value || 'bulan';
      const rawDesc = (descEl.value || '').trim();

      if (!city || !landmark) {
        if (noteEl) noteEl.textContent = 'Isi Kota dan Patokan Terdekat dulu agar deskripsi hunian lebih akurat.';
        return;
      }

      if (!titleEl.value.trim()) {
        titleEl.value = catLabel + ' Nyaman ' + landmark + ' ' + city;
      }

      const priceText = priceNum > 0 ? 'Rp' + priceNum.toLocaleString('id-ID') + '/' + unit : 'tarif bersahabat';
      const facText = fac !== '' ? fac : (rawDesc !== '' ? rawDesc : 'AC, WiFi kencang, kamar mandi dalam, parkir aman');
      const locText = prov ? city + ', ' + prov : city;

      descEl.value =
        titleEl.value.trim() + ' adalah pilihan ' + catLabel.toLowerCase() + ' strategis di ' + locText + ' yang berada di area ' + landmark + '. ' +
        'Ideal untuk karyawan, mahasiswa, maupun wisatawan dengan tarif mulai ' + priceText + '.\n\n' +
        'Fasilitas Utama: ' + facText + '.\n\n' +
        'Hubungi pengelola langsung via WhatsApp untuk cek kamar kosong hari ini, jadwal survei lokasi, dan penawaran sewa terbaru.';

      updateSeoScore();
      if (noteEl) noteEl.textContent = 'Deskripsi hunian siap pakai berhasil disusun.';
    });
  }

  function compressToWebp(file, maxWidth, quality) {
    return new Promise((resolve, reject) => {
      const img = new Image();
      const url = URL.createObjectURL(file);
      img.onload = () => {
        URL.revokeObjectURL(url);
        let w = img.width;
        let h = img.height;
        if (w > maxWidth) {
          h = Math.round((h / w) * maxWidth);
          w = maxWidth;
        }
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        canvas.getContext('2d').drawImage(img, 0, 0, w, h);
        canvas.toBlob((blob) => {
          if (!blob) return reject(new Error('Gagal kompresi'));
          resolve(new File([blob], 'photo.webp', { type: 'image/webp' }));
        }, 'image/webp', quality);
      };
      img.onerror = () => {
        URL.revokeObjectURL(url);
        reject(new Error('File bukan gambar valid'));
      };
      img.src = url;
    });
  }

  function initUploads() {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.content : '';
    document.querySelectorAll('.photo-input').forEach((input) => {
      input.addEventListener('change', async (e) => {
        const file = e.target.files[0];
        const propId = e.target.dataset.uploadProp;
        const statusEl = document.getElementById('status_' + propId);
        if (!file) return;
        statusEl.textContent = uiTxt('Memproses & mengunggah foto...', 'Optimizing & uploading photo...');
        try {
          const compressed = await compressToWebp(file, 1280, 0.82);
          const fd = new FormData();
          fd.append('_csrf', csrfToken);
          fd.append('property_id', propId);
          fd.append('photo', compressed);
          const res = await fetch('/upload_photo.php', { method: 'POST', body: fd });
          const data = await res.json();
          if (!res.ok || !data.ok) {
            statusEl.textContent = data.error || 'Upload gagal.';
            return;
          }
          statusEl.textContent = uiTxt('Foto berhasil diunggah!', 'Photo uploaded!');
          window.location.reload();
        } catch (err) {
          statusEl.textContent = 'Gagal memproses foto.';
        }
      });
    });
  }


  function enhanceTableWrap(wrap) {
    if (!wrap || wrap.dataset.uxEnhanced === '1') return;
    wrap.dataset.uxEnhanced = '1';
    let hint = null;
    const parent = wrap.parentElement;
    if (parent) {
      hint = document.createElement('div');
      hint.className = 'table-scroll-hint';
      hint.setAttribute('aria-hidden', 'true');
      hint.textContent = 'Geser tabel ke samping ↔';
      parent.insertBefore(hint, wrap);
    }
    const syncState = () => {
      const scrollable = wrap.scrollWidth > wrap.clientWidth + 4;
      const atEnd = wrap.scrollLeft + wrap.clientWidth >= wrap.scrollWidth - 4;
      wrap.classList.toggle('is-scrollable', scrollable);
      wrap.classList.toggle('is-scrolled-end', atEnd);
      if (hint) {
        hint.classList.toggle('visible', scrollable);
      }
    };
    wrap.addEventListener('scroll', syncState, { passive: true });
    window.addEventListener('resize', syncState, { passive: true });
    window.addEventListener('orientationchange', syncState, { passive: true });
    if (typeof ResizeObserver === 'function') {
      const ro = new ResizeObserver(syncState);
      ro.observe(wrap);
      const innerTable = wrap.querySelector('table');
      if (innerTable) ro.observe(innerTable);
    }
    requestAnimationFrame(syncState);
  }

  function initResponsiveTables() {
    document.querySelectorAll('.table-wrap').forEach(enhanceTableWrap);
  }


  function initAdminGeminiAffiliate() {
    const btn = document.getElementById('btnGeminiAffCopy');
    const form = document.getElementById('affAdminForm');
    if (!btn || !form) return;
    const statusEl = document.getElementById('geminiAffStatus');
    const urlEl = document.getElementById('affUrl');
    const catEl = document.getElementById('affCat');
    const partnerEl = document.getElementById('affPartner');
    const hintEl = document.getElementById('affHint');
    const titleEl = document.getElementById('affTitle');
    const subEl = document.getElementById('affSubtitle');
    const badgeEl = document.getElementById('affBadge');
    const ctaEl = document.getElementById('affCta');
    const csrfEl = form.querySelector('input[name="_csrf"]');

    btn.addEventListener('click', async () => {
      const urlVal = urlEl ? urlEl.value.trim() : '';
      if (!urlVal || !urlVal.startsWith('https://')) {
        if (statusEl) statusEl.textContent = 'Tempel tautan partner terlebih dahulu.';
        if (urlEl) urlEl.focus();
        return;
      }
      btn.disabled = true;
      const origText = btn.textContent;
      btn.textContent = 'Merangkai copywriting...';
      if (statusEl) statusEl.textContent = 'Menyusun teks dengan Gemini AI...';
      try {
        const body = new URLSearchParams();
        body.set('_csrf', csrfEl ? csrfEl.value : '');
        body.set('act', 'ai_generate_affiliate');
        body.set('affiliate_url', urlVal);
        body.set('category', catEl ? catEl.value : 'pesawat');
        body.set('partner_name', partnerEl ? partnerEl.value : 'Blibli Tiket');
        body.set('hint', hintEl ? hintEl.value : '');
        const res = await fetch(btn.dataset.endpoint || window.location.href, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString(),
          credentials: 'same-origin'
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          if (statusEl) statusEl.textContent = data.error || 'Gagal membuat copywriting.';
          return;
        }
        if (titleEl && data.title) titleEl.value = data.title;
        if (subEl && data.subtitle) subEl.value = data.subtitle;
        if (badgeEl && data.badge_text) badgeEl.value = data.badge_text;
        if (ctaEl && data.cta_label) ctaEl.value = data.cta_label;
        if (hintEl && data.target_city && !hintEl.value.trim()) hintEl.value = data.target_city;
        if (statusEl) statusEl.textContent = data.notice || 'Copywriting siap ditinjau dan ditayangkan.';
      } catch (err) {
        if (statusEl) statusEl.textContent = 'Koneksi gagal. Silakan coba lagi.';
      } finally {
        btn.disabled = false;
        btn.textContent = origText;
      }
    });
  }


  function initSocialShare() {
    document.querySelectorAll('[data-copy-link]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const link = btn.dataset.copyLink || window.location.href;
        const orig = btn.textContent;
        try {
          if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(link);
          }
          btn.textContent = uiTxt('Tautan disalin!', 'Link copied!');
          setTimeout(() => { btn.textContent = orig; }, 1800);
        } catch (err) {
          btn.textContent = orig;
        }
      });
    });

    document.querySelectorAll('[data-native-share]').forEach((btn) => {
      if (!navigator.share) {
        btn.classList.add('hidden');
        return;
      }
      btn.addEventListener('click', async () => {
        try {
          await navigator.share({
            title: btn.dataset.shareTitle || document.title,
            text: btn.dataset.shareText || document.title,
            url: btn.dataset.shareUrl || window.location.href
          });
        } catch (err) {
        }
      });
    });
  }



  function initSmartAutocompleteAndTabSync() {
    const input = document.getElementById('qInput');
    const menu = document.getElementById('qSuggest');
    const dataEl = document.getElementById('vistSuggestData');
    const catSel = document.getElementById('catSelect');
    const carousel = document.getElementById('heroCarousel');
    const isEn = document.documentElement.lang === 'en';
    const slideMap = { '': 0, kos: 3, homestay: 5, apartemen: 6, penginapan: 7 };
    const phMap = isEn ? {
      '': 'Search district, city, province, or landmark across Indonesia...',
      kos: 'Search district, campus, factory, or city (Cikupa, UI, Cikarang)...',
      apartemen: 'Search district, CBD, MRT/LRT, or city (SCBD, BSD, Setiabudi)...',
      homestay: 'Search district, tourism village, or city (Ubud, Borobudur, Toba)...',
      penginapan: 'Search district, beach, or destination (Kuta, Labuan Bajo, Waisai)...'
    } : {
      '': 'Cari kecamatan, kota, provinsi, atau patokan seluruh Indonesia...',
      kos: 'Cari kecamatan, kampus, pabrik, atau kota (Cikupa, UI, Cikarang)...',
      apartemen: 'Cari kecamatan, CBD, MRT/LRT, atau kota (SCBD, BSD, Setiabudi)...',
      homestay: 'Cari kecamatan, desa wisata, atau kota (Ubud, Borobudur, Toba)...',
      penginapan: 'Cari kecamatan, pantai, atau destinasi (Kuta, Labuan Bajo, Waisai)...'
    };

    if (catSel) {
      catSel.addEventListener('change', () => {
        const val = catSel.value || '';
        if (input && phMap[val] !== undefined) input.placeholder = phMap[val];
        if (carousel && typeof carousel._goToSlide === 'function' && slideMap[val] !== undefined) {
          carousel._goToSlide(slideMap[val]);
        }
        document.querySelectorAll('.search-tabs .search-tab').forEach((tb) => {
          const href = tb.getAttribute('href') || '';
          const match = val === '' ? (href === '/' || href.startsWith('/lokasi/')) : (href.includes('/kategori/' + val) || href.includes('cat=' + val));
          tb.classList.toggle('active', match);
        });
      });
    }

    if (!input || !menu || !dataEl) return;
    let curated = [];
    try { curated = JSON.parse(dataEl.textContent || '[]'); } catch (e) { curated = []; }

    let wilayah = null;
    let wilayahLoading = false;
    function ensureWilayah() {
      if (wilayah || wilayahLoading) return;
      wilayahLoading = true;
      fetch('/assets/wilayah-id.json', { credentials: 'same-origin' })
        .then((r) => (r.ok ? r.json() : null))
        .then((d) => {
          if (d && Array.isArray(d.p) && Array.isArray(d.k) && Array.isArray(d.c)) {
            wilayah = d;
            if (document.activeElement === input && input.value.trim().length >= 2) {
              renderList(input.value);
            }
          }
        })
        .catch(() => {})
        .finally(() => { wilayahLoading = false; });
    }

    const catLabel = (c) => {
      if (c === 'kos') return isEn ? 'Boarding' : 'Kos';
      if (c === 'apartemen') return isEn ? 'Apartment' : 'Apartemen';
      if (c === 'homestay') return 'Homestay';
      if (c === 'penginapan') return isEn ? 'Stay' : 'Wisata';
      if (c === 'kec') return isEn ? 'District' : 'Kecamatan';
      if (c === 'kab') return isEn ? 'City / Reg.' : 'Kab / Kota';
      if (c === 'prov') return isEn ? 'Province' : 'Provinsi';
      return isEn ? 'City' : 'Kota';
    };

    function buildQueryUrl(term, activeCat) {
      let url = '/?q=' + encodeURIComponent(term);
      if (activeCat) url += '&cat=' + encodeURIComponent(activeCat);
      return url;
    }

    function renderList(qRaw) {
      const q = (qRaw || '').trim().toLowerCase();
      const activeCat = catSel ? (catSel.value || '') : '';
      const results = [];
      const seen = new Set();

      for (let i = 0; i < curated.length; i++) {
        const it = curated[i];
        const hay = (it.l + ' ' + it.s).toLowerCase();
        if (q !== '' && !hay.includes(q)) continue;
        let score = 50;
        if (activeCat !== '' && it.c === activeCat) score += 45;
        if (q !== '' && it.l.toLowerCase().startsWith(q)) score += 35;
        const key = it.l.toLowerCase();
        if (!seen.has(key)) {
          seen.add(key);
          results.push({ l: it.l, s: it.s, c: it.c, u: it.u, score, idx: i });
        }
      }

      if (q.length >= 2 && wilayah) {
        const provs = wilayah.p;
        const kabs = wilayah.k;
        const kecs = wilayah.c;
        let natAdded = 0;

        for (let i = 0; i < provs.length && natAdded < 12; i++) {
          const pn = provs[i];
          const pl = pn.toLowerCase();
          if (pl.includes(q)) {
            const key = 'p:' + pl;
            if (!seen.has(key)) {
              seen.add(key);
              results.push({ l: pn, s: isEn ? 'Indonesia Province' : 'Provinsi di Indonesia', c: 'prov', u: buildQueryUrl(pn, activeCat), score: pl.startsWith(q) ? 88 : 55, idx: 1000 + i });
              natAdded++;
            }
          }
        }

        for (let i = 0; i < kabs.length && natAdded < 18; i++) {
          const kn = kabs[i][1];
          const kl = kn.toLowerCase();
          if (kl.includes(q)) {
            const pn = provs[kabs[i][0]] || '';
            const cleanCity = kn.replace(/^(Kab\.|Kota)\s+/i, '');
            const key = 'k:' + kl;
            if (!seen.has(key)) {
              seen.add(key);
              results.push({ l: kn, s: pn, c: 'kab', u: buildQueryUrl(cleanCity, activeCat), score: (kl.startsWith(q) || cleanCity.toLowerCase().startsWith(q)) ? 92 : 62, idx: 2000 + i });
              natAdded++;
            }
          }
        }

        for (let i = 0; i < kecs.length && natAdded < 28; i++) {
          const cn = kecs[i][1];
          const cl = cn.toLowerCase();
          if (cl.includes(q)) {
            const kabObj = kabs[kecs[i][0]];
            const kn = kabObj ? kabObj[1] : '';
            const pn = kabObj ? (provs[kabObj[0]] || '') : '';
            const key = 'c:' + cl + '|' + kn.toLowerCase();
            if (!seen.has(key)) {
              seen.add(key);
              results.push({ l: (isEn ? 'Dist. ' : 'Kec. ') + cn, s: kn + (pn ? ', ' + pn : ''), c: 'kec', u: buildQueryUrl(cn, activeCat), score: cl.startsWith(q) ? 95 : 65, idx: 3000 + i });
              natAdded++;
            }
          }
        }
      }

      results.sort((a, b) => b.score - a.score || a.idx - b.idx);
      const top = results.slice(0, 8);
      menu.textContent = '';
      if (!top.length) {
        menu.classList.add('hidden');
        input.setAttribute('aria-expanded', 'false');
        return;
      }
      top.forEach((it) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'suggest-item';
        btn.setAttribute('role', 'option');
        const main = document.createElement('span');
        main.className = 'suggest-main';
        const title = document.createElement('strong');
        title.textContent = it.l;
        const sub = document.createElement('small');
        sub.textContent = it.s;
        main.appendChild(title);
        main.appendChild(sub);
        const badge = document.createElement('span');
        badge.className = 'suggest-tag';
        badge.textContent = catLabel(it.c);
        btn.appendChild(main);
        btn.appendChild(badge);
        btn.addEventListener('mousedown', (ev) => {
          ev.preventDefault();
          window.location.href = it.u;
        });
        menu.appendChild(btn);
      });
      menu.classList.remove('hidden');
      input.setAttribute('aria-expanded', 'true');
    }

    let debounceTimer = null;
    input.addEventListener('focus', () => {
      ensureWilayah();
      renderList(input.value);
    });
    input.addEventListener('input', () => {
      ensureWilayah();
      if (debounceTimer) clearTimeout(debounceTimer);
      debounceTimer = setTimeout(() => renderList(input.value), 60);
    });
    input.addEventListener('blur', () => {
      setTimeout(() => {
        menu.classList.add('hidden');
        input.setAttribute('aria-expanded', 'false');
      }, 160);
    });
  }

  function initDestinationRegionFilter() {
    const tabWrap = document.getElementById('destRegionTabs');
    const grid = document.getElementById('destGrid');
    if (!tabWrap || !grid) return;
    const btns = Array.from(tabWrap.querySelectorAll('[data-region-filter]'));
    const cards = Array.from(grid.querySelectorAll('.dest-card'));
    btns.forEach((btn) => {
      btn.addEventListener('click', () => {
        const target = btn.dataset.regionFilter || 'all';
        btns.forEach((b) => b.classList.toggle('active', b === btn));
        cards.forEach((card) => {
          const match = target === 'all' || card.dataset.region === target;
          card.classList.toggle('hidden', !match);
        });
      });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    const detailTrack = document.getElementById('detailTrackData');
    if (detailTrack) {
      recordInterest(detailTrack.dataset.cat, detailTrack.dataset.city, detailTrack.dataset.price);
    }

    document.body.addEventListener('click', (e) => {
      const card = e.target.closest('[data-prop-card]');
      if (card) {
        recordInterest(card.dataset.cat, card.dataset.city, card.dataset.price);
      }
    });

    initAntiInspect();
    initHeroCarousel();
    initReveal();
    initTheme();
    initPwa();
    initRecommendations();
    initFavoritesAndCompare();
    initClearButtons();
    initGalleryAndLightbox();
    initShareAndWaTracker();
    initSeoMeterAndAssistant();
    initUploads();
    initResponsiveTables();
    initAdminGeminiAffiliate();
    initSocialShare();
    initDestinationRegionFilter();
    initSmartAutocompleteAndTabSync();
  });
})();
