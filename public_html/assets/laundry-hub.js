(function () {
  'use strict';

  const bootEl = document.getElementById('ldBootstrapData');
  if (!bootEl) return;

  let boot = null;
  try {
    boot = JSON.parse(bootEl.textContent || '{}');
  } catch (e) {
    return;
  }

  const lang = boot.lang === 'en' ? 'en' : 'id';
  const catalog = Array.isArray(boot.catalog) ? boot.catalog : [];
  const tiers = boot.tiers || {};
  const bySlug = Object.create(null);
  catalog.forEach((o) => { bySlug[o.slug] = o; });

  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta ? (csrfMeta.getAttribute('content') || '') : '';

  const state = {
    outletSlug: boot.activeSlug || (catalog[0] ? catalog[0].slug : ''),
    catFilter: 'all',
    cityFilter: 'all',
    schedule: boot.initialSchedule || null,
    selectedCourier: null,
    selectedSlot: null,
    waitlistTarget: null,
  };

  const rootHtml = document.documentElement;
  const savedTheme = localStorage.getItem('vist_theme');
  if (savedTheme === 'dark' || savedTheme === 'light') {
    rootHtml.setAttribute('data-theme', savedTheme);
  }
  const themeBtn = document.getElementById('themeToggleBtn');
  if (themeBtn) {
    themeBtn.addEventListener('click', () => {
      const next = rootHtml.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      rootHtml.setAttribute('data-theme', next);
      localStorage.setItem('vist_theme', next);
    });
  }

  const el = {
    citySelect: document.getElementById('ldCitySelect'),
    outletGrid: document.getElementById('ldOutletGrid'),
    catBadge: document.getElementById('ldActiveCatBadge'),
    schedTitle: document.getElementById('ldSchedulerTitle'),
    schedAddr: document.getElementById('ldActiveAddress'),
    dateInput: document.getElementById('ldDateInput'),
    refreshBtn: document.getElementById('ldRefreshBtn'),
    liveStat: document.getElementById('ldLiveStat'),
    matrix: document.getElementById('ldMatrixContainer'),
    facStrip: document.getElementById('ldFacilitiesStrip'),
    selSummary: document.getElementById('ldSelectedSummary'),
    form: document.getElementById('ldBookingForm'),
    tierSelect: document.getElementById('ldTierSelect'),
    weightInput: document.getElementById('ldWeightInput'),
    fragranceSelect: document.getElementById('ldFragranceSelect'),
    nameInput: document.getElementById('ldNameInput'),
    phoneInput: document.getElementById('ldPhoneInput'),
    addressInput: document.getElementById('ldAddressInput'),
    careNote: document.getElementById('ldCareNote'),
    totalDisplay: document.getElementById('ldTotalDisplay'),
    deliveryPreview: document.getElementById('ldDeliveryPreview'),
    feedback: document.getElementById('ldFormFeedback'),
    conflictAlts: document.getElementById('ldConflictAlts'),
    submitBtn: document.getElementById('ldSubmitBtn'),
    receiptBox: document.getElementById('ldReceiptBox'),
    ratingSummary: document.getElementById('ldRatingSummary'),
    reviewForm: document.getElementById('ldReviewForm'),
    revName: document.getElementById('ldRevName'),
    revRating: document.getElementById('ldRevRating'),
    revBody: document.getElementById('ldRevBody'),
    revFeedback: document.getElementById('ldRevFeedback'),
    reviewsList: document.getElementById('ldReviewsList'),
    lookupModal: document.getElementById('ldLookupModal'),
    openLookupBtn: document.getElementById('ldOpenLookupBtn'),
    lookupForm: document.getElementById('ldLookupForm'),
    lookupCode: document.getElementById('ldLookupCode'),
    lookupPhone4: document.getElementById('ldLookupPhone4'),
    lookupResult: document.getElementById('ldLookupResult'),
    waitModal: document.getElementById('ldWaitlistModal'),
    waitInfo: document.getElementById('ldWaitlistSlotInfo'),
    waitForm: document.getElementById('ldWaitlistForm'),
    waitName: document.getElementById('ldWaitName'),
    waitPhone: document.getElementById('ldWaitPhone'),
    waitFeedback: document.getElementById('ldWaitFeedback'),
  };

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatIdr(n) {
    return 'Rp ' + Math.max(0, Math.round(Number(n) || 0)).toLocaleString('id-ID');
  }

  function pad2(h) {
    return String(h).padStart(2, '0');
  }

  function activeOutlet() {
    return bySlug[state.outletSlug] || catalog[0];
  }

  function showFeedback(target, msg, isErr) {
    if (!target) return;
    target.textContent = msg;
    target.classList.remove('hidden', 'is-ok', 'is-err');
    target.classList.add(isErr ? 'is-err' : 'is-ok');
  }

  function clearFeedback(target) {
    if (!target) return;
    target.textContent = '';
    target.classList.add('hidden');
  }

  function estimateDeliveryText(dateStr, pickupHour, tierKey) {
    if (!dateStr || pickupHour === null) return '-';
    const hrs = (tiers[tierKey] && tiers[tierKey].hours) ? tiers[tierKey].hours : 48;
    const parts = dateStr.split('-').map((x) => parseInt(x, 10));
    if (parts.length !== 3) return '-';
    const d = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2], pickupHour, 0, 0));
    d.setUTCHours(d.getUTCHours() + hrs);
    let h = d.getUTCHours();
    if (h < 8) {
      h = 8;
    } else if (h > 20) {
      d.setUTCDate(d.getUTCDate() + 1);
      h = 8;
    } else if (h % 2 !== 0) {
      h = Math.min(20, h + 1);
    }
    const iso = d.getUTCFullYear() + '-' + pad2(d.getUTCMonth() + 1) + '-' + pad2(d.getUTCDate());
    return iso + ' · ' + pad2(h) + ':00–' + pad2(h + 2) + ':00 WIB';
  }

  function updateSummary() {
    const o = activeOutlet();
    if (!o) return;
    const tierKey = el.tierSelect ? el.tierSelect.value : 'reguler';
    const mult = (tiers[tierKey] && tiers[tierKey].multiplier) ? tiers[tierKey].multiplier : 1.0;
    const minKg = Math.max(1, o.min_kg || 1);
    const weight = Math.max(minKg, Math.min(30, parseFloat(el.weightInput.value) || minKg));
    const pickupFee = weight >= minKg ? (o.pickup_fee || 0) : 10000;
    const total = Math.round(weight * o.price_per_kg * mult) + pickupFee;
    if (el.totalDisplay) el.totalDisplay.textContent = formatIdr(total);
    if (el.deliveryPreview) {
      el.deliveryPreview.textContent = estimateDeliveryText(el.dateInput.value, state.selectedSlot, tierKey);
    }
  }

  function updateSelectedBox() {
    const o = activeOutlet();
    if (!state.selectedCourier || state.selectedSlot === null) {
      el.selSummary.innerHTML = lang === 'en'
        ? 'Select an available courier pickup window on the matrix.'
        : 'Pilih slot kurir jemput yang tersedia pada matriks di samping.';
      el.selSummary.classList.remove('has-selection');
      updateSummary();
      return;
    }
    const prefix = lang === 'en' ? o.courier_prefix_en : o.courier_prefix_id;
    el.selSummary.classList.add('has-selection');
    el.selSummary.innerHTML =
      '<strong>' + esc(prefix) + ' #' + state.selectedCourier + '</strong>' +
      '<span>' + (lang === 'en' ? 'Pickup: ' : 'Jemput: ') + esc(el.dateInput.value) + ' · ' + pad2(state.selectedSlot) + ':00–' + pad2(state.selectedSlot + 2) + ':00 WIB</span>';
    updateSummary();
  }

  function renderMatrix() {
    const sched = state.schedule;
    const o = activeOutlet();
    if (!sched || !o || !el.matrix) return;

    const prefix = lang === 'en' ? o.courier_prefix_en : o.courier_prefix_id;
    const waitMap = sched.waitlist_counts || {};

    let html = '<table class="us-matrix-table"><thead><tr><th scope="col">' +
      (lang === 'en' ? 'Courier Fleet' : 'Armada Kurir') + '</th>';
    sched.slot_hours.forEach((h) => {
      html += '<th scope="col">' + pad2(h) + '–' + pad2(h + 2) + '</th>';
    });
    html += '</tr></thead><tbody>';

    sched.couriers.forEach((c) => {
      html += '<tr><th scope="row" class="us-court-th">' + esc(prefix) + ' #' + c.courier_no + '</th>';
      c.slots.forEach((slot) => {
        const isSel = state.selectedCourier === c.courier_no && state.selectedSlot === slot.hour;
        let cls = 'us-slot-btn ';
        let label = '';
        let disabledAttr = '';
        let titleText = '';

        if (isSel) {
          cls += 'is-selected';
          label = lang === 'en' ? 'Picked' : 'Dipilih';
          titleText = prefix + ' #' + c.courier_no + ' ' + slot.window;
        } else if (slot.status === 'available') {
          cls += 'is-avail';
          label = pad2(slot.hour) + ':00';
          titleText = (lang === 'en' ? 'Book pickup ' : 'Pilih jemput ') + slot.window;
        } else if (slot.status === 'booked') {
          cls += 'is-booked';
          const wCnt = waitMap[c.courier_no + ':' + slot.hour] || 0;
          label = lang === 'en' ? 'Full' : 'Penuh';
          titleText = (lang === 'en' ? 'Full, click to join courier waitlist' : 'Penuh, klik untuk masuk daftar tunggu kurir') + (wCnt > 0 ? ' (' + wCnt + ')' : '');
        } else {
          cls += 'is-passed';
          label = '-';
          disabledAttr = ' disabled';
          titleText = lang === 'en' ? 'Window passed' : 'Jadwal lewat';
        }
        html += '<td><button type="button" class="' + cls + '" data-courier="' + c.courier_no + '" data-slot="' + slot.hour + '" data-status="' + esc(slot.status) + '" title="' + esc(titleText) + '"' + disabledAttr + '>' + esc(label) + '</button></td>';
      });
      html += '</tr>';
    });
    html += '</tbody></table>';
    el.matrix.innerHTML = html;

    if (el.liveStat && sched.summary) {
      el.liveStat.textContent = sched.summary.available + ' ' + (lang === 'en' ? 'pickup slots open' : 'slot jemput tersedia') +
        ' · ' + sched.summary.booked + ' ' + (lang === 'en' ? 'scheduled' : 'terjadwal');
    }
    updateSelectedBox();
  }

  function renderReviews() {
    const sched = state.schedule;
    if (!sched) return;
    if (el.ratingSummary) {
      el.ratingSummary.textContent = '★ ' + Number(sched.rating_avg || 0).toFixed(1) + ' (' + (sched.rating_count || 0) + ')';
    }
    const revs = Array.isArray(sched.reviews) ? sched.reviews : [];
    if (el.reviewsList) {
      if (revs.length === 0) {
        el.reviewsList.innerHTML = '<p class="us-empty-note">' +
          (lang === 'en' ? 'Be the first customer to review this laundry hub.' : 'Jadilah pelanggan pertama yang mengulas outlet laundry ini.') + '</p>';
      } else {
        el.reviewsList.innerHTML = revs.map((r) => {
          const stars = '★'.repeat(Math.max(1, Math.min(5, r.rating))) + '☆'.repeat(5 - Math.max(1, Math.min(5, r.rating)));
          return '<article class="us-rev-item">' +
            '<div class="us-rev-head"><strong>' + esc(r.author_name) + '</strong><span class="us-stars">' + stars + '</span></div>' +
            '<p>' + esc(r.comment_body) + '</p>' +
          '</article>';
        }).join('');
      }
    }
  }

  function applyOutletHeader() {
    const o = activeOutlet();
    if (!o) return;
    if (el.catBadge) el.catBadge.textContent = (lang === 'en' ? o.cat_label_en : o.cat_label_id) + ' · ' + o.city;
    if (el.schedTitle) el.schedTitle.textContent = o.name;
    if (el.schedAddr) el.schedAddr.textContent = o.address + ' · ' + o.spec_badge;
    if (el.weightInput) {
      el.weightInput.min = String(o.min_kg || 1);
      if (parseFloat(el.weightInput.value) < (o.min_kg || 1)) {
        el.weightInput.value = String(o.min_kg || 1);
      }
    }
    if (el.facStrip) {
      const facs = lang === 'en' ? o.facilities_en : o.facilities_id;
      el.facStrip.innerHTML = facs.map((f) => '<span class="us-fac-chip">' + esc(f) + '</span>').join('');
    }
    document.querySelectorAll('.us-venue-card').forEach((card) => {
      const isSel = card.getAttribute('data-outlet-slug') === o.slug;
      card.classList.toggle('is-selected', isSel);
      const btn = card.querySelector('.ld-select-outlet-btn');
      if (btn) {
        btn.classList.toggle('btn-primary', isSel);
        btn.textContent = isSel
          ? (lang === 'en' ? 'Active Courier' : 'Jadwal Aktif')
          : (lang === 'en' ? 'Check Pickup' : 'Cek Kurir');
      }
    });
    updateSummary();
  }

  async function fetchSchedule() {
    const dateVal = el.dateInput ? el.dateInput.value : '';
    if (el.refreshBtn) el.refreshBtn.disabled = true;
    try {
      const res = await fetch('/api/laundry?action=slots&outlet=' + encodeURIComponent(state.outletSlug) + '&date=' + encodeURIComponent(dateVal), {
        credentials: 'same-origin',
      });
      const data = await res.json();
      if (data && data.ok && data.schedule) {
        state.schedule = data.schedule;
        state.selectedCourier = null;
        state.selectedSlot = null;
        renderMatrix();
        renderReviews();
      }
    } catch (err) {
      // keep existing schedule
    } finally {
      if (el.refreshBtn) el.refreshBtn.disabled = false;
    }
  }

  function applyFilters() {
    document.querySelectorAll('.us-venue-card').forEach((card) => {
      const ct = card.getAttribute('data-cat') || '';
      const cy = card.getAttribute('data-city') || '';
      const okCat = state.catFilter === 'all' || ct === state.catFilter;
      const okCity = state.cityFilter === 'all' || cy === state.cityFilter;
      card.classList.toggle('hidden', !(okCat && okCity));
    });
  }

  document.querySelectorAll('.ld-cat-tab').forEach((tab) => {
    tab.addEventListener('click', () => {
      state.catFilter = tab.getAttribute('data-ld-cat') || 'all';
      document.querySelectorAll('.ld-cat-tab').forEach((t) => {
        const active = t === tab;
        t.classList.toggle('active', active);
        t.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      applyFilters();
    });
  });

  if (el.citySelect) {
    el.citySelect.addEventListener('change', () => {
      state.cityFilter = el.citySelect.value || 'all';
      applyFilters();
    });
  }

  if (el.outletGrid) {
    el.outletGrid.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-select-outlet]');
      if (!btn) return;
      const slug = btn.getAttribute('data-select-outlet');
      if (!slug || !bySlug[slug]) return;
      state.outletSlug = slug;
      state.selectedCourier = null;
      state.selectedSlot = null;
      clearFeedback(el.feedback);
      if (el.conflictAlts) el.conflictAlts.classList.add('hidden');
      if (el.receiptBox) el.receiptBox.classList.add('hidden');
      applyOutletHeader();
      fetchSchedule();
      const sec = document.getElementById('ldSchedulerSection');
      if (sec) sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  if (el.dateInput) el.dateInput.addEventListener('change', fetchSchedule);
  if (el.refreshBtn) el.refreshBtn.addEventListener('click', fetchSchedule);
  if (el.tierSelect) el.tierSelect.addEventListener('change', updateSummary);
  if (el.weightInput) el.weightInput.addEventListener('input', updateSummary);

  if (el.matrix) {
    el.matrix.addEventListener('click', (e) => {
      const btn = e.target.closest('.us-slot-btn');
      if (!btn || btn.disabled) return;
      const courierNo = parseInt(btn.getAttribute('data-courier'), 10);
      const slotHour = parseInt(btn.getAttribute('data-slot'), 10);
      const status = btn.getAttribute('data-status');

      if (status === 'booked') {
        state.waitlistTarget = { courierNo, slotHour };
        const o = activeOutlet();
        if (el.waitInfo) {
          el.waitInfo.textContent = o.name + ' · Kurir #' + courierNo + ' · ' + el.dateInput.value + ' (' + pad2(slotHour) + ':00–' + pad2(slotHour + 2) + ':00 WIB)';
        }
        clearFeedback(el.waitFeedback);
        if (el.waitModal) el.waitModal.classList.remove('hidden');
        return;
      }

      if (status !== 'available') return;
      clearFeedback(el.feedback);
      if (el.conflictAlts) el.conflictAlts.classList.add('hidden');
      state.selectedCourier = courierNo;
      state.selectedSlot = slotHour;
      renderMatrix();
    });
  }

  if (el.form) {
    el.form.addEventListener('submit', async (e) => {
      e.preventDefault();
      clearFeedback(el.feedback);
      if (el.conflictAlts) el.conflictAlts.classList.add('hidden');

      if (!state.selectedCourier || state.selectedSlot === null) {
        showFeedback(el.feedback, lang === 'en' ? 'Please select an available courier pickup window first.' : 'Silakan pilih slot kurir jemput yang tersedia terlebih dahulu.', true);
        return;
      }

      el.submitBtn.disabled = true;
      try {
        const res = await fetch('/api/laundry', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
          body: JSON.stringify({
            action: 'book',
            outlet_slug: state.outletSlug,
            courier_no: state.selectedCourier,
            pickup_date: el.dateInput.value,
            pickup_slot: state.selectedSlot,
            service_tier: el.tierSelect.value,
            weight_kg: parseFloat(el.weightInput.value) || 3,
            fragrance: el.fragranceSelect.value,
            customer_name: el.nameInput.value.trim(),
            customer_phone: el.phoneInput.value.trim(),
            pickup_address: el.addressInput.value.trim(),
            care_note: el.careNote.value.trim(),
          }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          showFeedback(el.feedback, (data && data.error) || 'Gagal menjadwalkan kurir.', true);
          if (data && data.conflict && Array.isArray(data.alternatives) && data.alternatives.length > 0 && el.conflictAlts) {
            el.conflictAlts.innerHTML = '<div class="us-alt-title">' +
              (lang === 'en' ? 'Instant Free Courier Slots:' : 'Alternatif Slot Kurir Kosong:') + '</div>' +
              data.alternatives.map((a) =>
                '<button type="button" class="btn btn-sm ld-alt-btn" data-alt-courier="' + a.courier_no + '" data-alt-slot="' + a.pickup_slot + '">' + esc(a.label) + '</button>'
              ).join('');
            el.conflictAlts.classList.remove('hidden');
            fetchSchedule();
          }
          return;
        }

        const ord = data.order;
        if (el.receiptBox) {
          el.receiptBox.innerHTML =
            '<div class="us-receipt-badge">ISO CONFIRMED · PICKUP &amp; DELIVERY LOCKED</div>' +
            '<h4>' + esc(ord.order_code) + '</h4>' +
            '<p><strong>' + esc(ord.outlet_name) + '</strong> · Kurir #' + ord.courier_no + '<br>' +
            (lang === 'en' ? 'Pickup: ' : 'Jemput: ') + esc(ord.pickup_date) + ' · ' + pad2(ord.pickup_slot) + ':00–' + pad2(ord.pickup_slot + 2) + ':00 WIB<br>' +
            (lang === 'en' ? 'Auto Delivery: ' : 'Estimasi Antar: ') + esc(ord.delivery_date) + ' · ' + pad2(ord.delivery_slot) + ':00–' + pad2(ord.delivery_slot + 2) + ':00 WIB<br>' +
            esc(ord.service_label) + ' · ' + ord.weight_kg + ' kg · ' + formatIdr(ord.total_idr) + '</p>' +
            '<div class="us-receipt-actions">' +
              '<a class="btn btn-sm btn-primary" href="' + esc(ord.ics_url) + '">' + (lang === 'en' ? 'Download 2× Kalender Pass' : 'Unduh Kalender Kalender') + '</a>' +
              '<a class="btn btn-sm" href="' + esc(ord.wa_url) + '" target="_blank" rel="noopener noreferrer">Konfirmasi WhatsApp</a>' +
            '</div>';
          el.receiptBox.classList.remove('hidden');
        }
        showFeedback(el.feedback, lang === 'en' ? 'Pickup and delivery schedule confirmed.' : 'Slot kurir terkunci atomik! Jadwal jemput & antar resmi terdaftar.', false);
        await fetchSchedule();
      } catch (err) {
        showFeedback(el.feedback, lang === 'en' ? 'Network error. Please retry.' : 'Gangguan koneksi. Silakan coba lagi.', true);
      } finally {
        el.submitBtn.disabled = false;
      }
    });
  }

  if (el.conflictAlts) {
    el.conflictAlts.addEventListener('click', (e) => {
      const btn = e.target.closest('.ld-alt-btn');
      if (!btn) return;
      state.selectedCourier = parseInt(btn.getAttribute('data-alt-courier'), 10);
      state.selectedSlot = parseInt(btn.getAttribute('data-alt-slot'), 10);
      el.conflictAlts.classList.add('hidden');
      clearFeedback(el.feedback);
      renderMatrix();
    });
  }

  document.querySelectorAll('[data-ld-close-waitlist]').forEach((b) => {
    b.addEventListener('click', () => { if (el.waitModal) el.waitModal.classList.add('hidden'); });
  });
  if (el.waitForm) {
    el.waitForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!state.waitlistTarget) return;
      clearFeedback(el.waitFeedback);
      try {
        const res = await fetch('/api/laundry', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
          body: JSON.stringify({
            action: 'waitlist',
            outlet_slug: state.outletSlug,
            courier_no: state.waitlistTarget.courierNo,
            pickup_date: el.dateInput.value,
            pickup_slot: state.waitlistTarget.slotHour,
            customer_name: el.waitName.value.trim(),
            customer_phone: el.waitPhone.value.trim(),
          }),
        });
        const data = await res.json();
        showFeedback(el.waitFeedback, (data && (data.message || data.error)) || 'OK', !data || !data.ok);
        if (data && data.ok) fetchSchedule();
      } catch (err) {
        showFeedback(el.waitFeedback, 'Gagal mendaftar waitlist.', true);
      }
    });
  }

  if (el.openLookupBtn && el.lookupModal) {
    el.openLookupBtn.addEventListener('click', () => {
      el.lookupModal.classList.remove('hidden');
      if (el.lookupResult) el.lookupResult.classList.add('hidden');
    });
  }
  document.querySelectorAll('[data-ld-close-modal]').forEach((b) => {
    b.addEventListener('click', () => { if (el.lookupModal) el.lookupModal.classList.add('hidden'); });
  });

  const stageLabels = {
    scheduled_pickup: lang === 'en' ? '1/5 · Pickup Scheduled' : '1/5 · Terjadwal Jemput',
    courier_enroute: lang === 'en' ? '2/5 · Courier En Route' : '2/5 · Kurir Menuju Lokasi',
    washing_iso: lang === 'en' ? '3/5 · ISO 1-Machine Wash' : '3/5 · Proses Cuci ISO',
    qc_steam: lang === 'en' ? '4/5 · Steam & QC Check' : '4/5 · Setrika Uap & QC',
    ready_delivery: lang === 'en' ? '5/5 · Out for Delivery' : '5/5 · Siap Antar ke Pintu',
  };

  if (el.lookupForm) {
    el.lookupForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const code = el.lookupCode.value.trim().toUpperCase();
      const phone4 = el.lookupPhone4.value.replace(/\D+/g, '').slice(-4);
      el.lookupResult.classList.remove('hidden');
      el.lookupResult.innerHTML = '<p>' + (lang === 'en' ? 'Checking status...' : 'Memeriksa status...') + '</p>';
      try {
        const res = await fetch('/api/laundry?action=lookup&code=' + encodeURIComponent(code) + '&phone4=' + encodeURIComponent(phone4), {
          credentials: 'same-origin',
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          el.lookupResult.innerHTML = '<p class="us-err-text">' + esc((data && data.error) || 'Tidak ditemukan.') + '</p>';
          return;
        }
        const o = data.order;
        el.lookupResult.innerHTML =
          '<div class="us-lookup-card">' +
            '<strong>' + esc(o.order_code) + '</strong>' +
            '<div class="us-iso-tag" style="margin:6px 0;">' + esc(stageLabels[o.stage] || o.stage) + '</div>' +
            '<p>' + esc(o.outlet_name) + ' · Kurir #' + o.courier_no + '<br>' +
            (lang === 'en' ? 'Pickup: ' : 'Jemput: ') + esc(o.pickup_date) + ' · ' + pad2(o.pickup_slot) + ':00–' + pad2(o.pickup_slot + 2) + ':00 WIB<br>' +
            (lang === 'en' ? 'Delivery: ' : 'Antar: ') + esc(o.delivery_date) + ' · ' + pad2(o.delivery_slot) + ':00–' + pad2(o.delivery_slot + 2) + ':00 WIB<br>' +
            esc(o.customer_name) + ' · ' + o.weight_kg + ' kg · ' + formatIdr(o.total_idr) + '</p>' +
            '<div class="us-receipt-actions">' +
              '<a class="btn btn-sm btn-primary" href="' + esc(o.ics_url) + '">Kalender</a>' +
              '<button type="button" class="btn btn-sm ld-cancel-btn" data-cancel-code="' + esc(o.order_code) + '" data-cancel-p4="' + esc(phone4) + '">' +
                (lang === 'en' ? 'Cancel & Release Courier' : 'Batalkan & Bebaskan Slot Kurir') +
              '</button>' +
            '</div>' +
          '</div>';
      } catch (err) {
        el.lookupResult.innerHTML = '<p class="us-err-text">Gagal memeriksa status pesanan.</p>';
      }
    });
  }

  if (el.lookupResult) {
    el.lookupResult.addEventListener('click', async (e) => {
      const btn = e.target.closest('.ld-cancel-btn');
      if (!btn) return;
      btn.disabled = true;
      try {
        const res = await fetch('/api/laundry', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
          body: JSON.stringify({
            action: 'cancel',
            order_code: btn.getAttribute('data-cancel-code'),
            phone4: btn.getAttribute('data-cancel-p4'),
          }),
        });
        const data = await res.json();
        el.lookupResult.innerHTML = '<p class="' + (data && data.ok ? 'us-ok-text' : 'us-err-text') + '">' + esc((data && (data.message || data.error)) || 'Selesai.') + '</p>';
        if (data && data.ok) fetchSchedule();
      } catch (err) {
        btn.disabled = false;
      }
    });
  }

  if (el.reviewForm) {
    el.reviewForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (el.revFeedback) el.revFeedback.textContent = '';
      try {
        const res = await fetch('/api/laundry', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
          body: JSON.stringify({
            action: 'review',
            outlet_slug: state.outletSlug,
            author_name: el.revName.value.trim(),
            rating: parseInt(el.revRating.value, 10) || 5,
            comment_body: el.revBody.value.trim(),
          }),
        });
        const data = await res.json();
        if (el.revFeedback) el.revFeedback.textContent = (data && (data.message || data.error)) || '';
        if (data && data.ok) {
          el.revBody.value = '';
          fetchSchedule();
        }
      } catch (err) {
        if (el.revFeedback) el.revFeedback.textContent = 'Gagal mengirim ulasan.';
      }
    });
  }

  if (catalog.length > 0 && state.outletSlug) {
    applyOutletHeader();
    renderMatrix();
    renderReviews();
  }
})();
