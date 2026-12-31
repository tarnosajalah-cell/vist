(function () {
  'use strict';

  const bootEl = document.getElementById('usBootstrapData');
  if (!bootEl) return;

  let boot = null;
  try {
    boot = JSON.parse(bootEl.textContent || '{}');
  } catch (e) {
    return;
  }

  const lang = boot.lang === 'en' ? 'en' : 'id';
  const catalog = Array.isArray(boot.catalog) ? boot.catalog : [];
  const bySlug = Object.create(null);
  catalog.forEach((v) => { bySlug[v.slug] = v; });

  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta ? (csrfMeta.getAttribute('content') || '') : '';

  const state = {
    venueSlug: boot.activeSlug || (catalog[0] ? catalog[0].slug : ''),
    sportFilter: 'all',
    cityFilter: 'all',
    schedule: boot.initialSchedule || null,
    selectedCourt: null,
    selectedHour: null,
    waitlistTarget: null,
  };

  // Sync dark/light theme with VIST global preference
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
    citySelect: document.getElementById('usCitySelect'),
    venueGrid: document.getElementById('usVenueGrid'),
    sportBadge: document.getElementById('usActiveSportBadge'),
    schedTitle: document.getElementById('usSchedulerTitle'),
    schedAddr: document.getElementById('usActiveAddress'),
    dateInput: document.getElementById('usDateInput'),
    refreshBtn: document.getElementById('usRefreshBtn'),
    liveStat: document.getElementById('usLiveStat'),
    matrix: document.getElementById('usMatrixContainer'),
    facStrip: document.getElementById('usFacilitiesStrip'),
    selSummary: document.getElementById('usSelectedSummary'),
    form: document.getElementById('usBookingForm'),
    duration: document.getElementById('usDurationSelect'),
    players: document.getElementById('usPlayersInput'),
    name: document.getElementById('usNameInput'),
    phone: document.getElementById('usPhoneInput'),
    equipCheck: document.getElementById('usEquipCheck'),
    equipLabel: document.getElementById('usEquipLabel'),
    openPlayCheck: document.getElementById('usOpenPlayCheck'),
    openPlayExtra: document.getElementById('usOpenPlayExtra'),
    skillSelect: document.getElementById('usSkillSelect'),
    openPlayNote: document.getElementById('usOpenPlayNote'),
    totalDisplay: document.getElementById('usTotalDisplay'),
    splitDisplay: document.getElementById('usSplitDisplay'),
    feedback: document.getElementById('usFormFeedback'),
    conflictAlts: document.getElementById('usConflictAlts'),
    submitBtn: document.getElementById('usSubmitBtn'),
    receiptBox: document.getElementById('usReceiptBox'),
    openPlayCount: document.getElementById('usOpenPlayCount'),
    openPlayList: document.getElementById('usOpenPlayList'),
    ratingSummary: document.getElementById('usRatingSummary'),
    reviewForm: document.getElementById('usReviewForm'),
    revName: document.getElementById('usRevName'),
    revRating: document.getElementById('usRevRating'),
    revBody: document.getElementById('usRevBody'),
    revFeedback: document.getElementById('usRevFeedback'),
    reviewsList: document.getElementById('usReviewsList'),
    lookupModal: document.getElementById('usLookupModal'),
    openLookupBtn: document.getElementById('usOpenLookupBtn'),
    lookupForm: document.getElementById('usLookupForm'),
    lookupCode: document.getElementById('usLookupCode'),
    lookupPhone4: document.getElementById('usLookupPhone4'),
    lookupResult: document.getElementById('usLookupResult'),
    waitModal: document.getElementById('usWaitlistModal'),
    waitInfo: document.getElementById('usWaitlistSlotInfo'),
    waitForm: document.getElementById('usWaitlistForm'),
    waitName: document.getElementById('usWaitName'),
    waitPhone: document.getElementById('usWaitPhone'),
    waitFeedback: document.getElementById('usWaitFeedback'),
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

  function activeVenue() {
    return bySlug[state.venueSlug] || catalog[0];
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

  function updatePriceSummary() {
    const v = activeVenue();
    if (!v) return;
    const dur = Math.max(1, Math.min(3, parseInt(el.duration.value, 10) || 1));
    const players = Math.max(1, Math.min(v.max_players || 16, parseInt(el.players.value, 10) || 1));
    const eq = el.equipCheck && el.equipCheck.checked ? (v.equipment_fee || 0) : 0;
    const total = (v.price_per_hour * dur) + eq;
    const split = Math.ceil(total / players);
    if (el.totalDisplay) el.totalDisplay.textContent = formatIdr(total);
    if (el.splitDisplay) el.splitDisplay.textContent = formatIdr(split);
  }

  function updateSelectedBox() {
    const v = activeVenue();
    const dateVal = el.dateInput ? el.dateInput.value : '';
    const dur = Math.max(1, Math.min(3, parseInt(el.duration.value, 10) || 1));
    if (!state.selectedCourt || state.selectedHour === null) {
      el.selSummary.innerHTML = lang === 'en'
        ? 'Click any available green slot on the matrix to lock your time.'
        : 'Klik slot tersedia pada matriks jadwal untuk memilih lapangan &amp; jam main.';
      el.selSummary.classList.remove('has-selection');
      return;
    }
    const prefix = lang === 'en' ? v.court_prefix_en : v.court_prefix_id;
    const endH = state.selectedHour + dur;
    el.selSummary.classList.add('has-selection');
    el.selSummary.innerHTML =
      '<strong>' + esc(prefix) + ' #' + state.selectedCourt + '</strong>' +
      '<span>' + esc(dateVal) + ' · ' + pad2(state.selectedHour) + ':00–' + pad2(endH) + ':00 WIB (' + dur + ' ' + (lang === 'en' ? 'hr' : 'jam') + ')</span>';
  }

  function canFitDuration(courtObj, startHour, dur) {
    if (!courtObj || !Array.isArray(courtObj.slots)) return false;
    for (let k = 0; k < dur; k++) {
      const target = courtObj.slots.find((s) => s.hour === startHour + k);
      if (!target || target.status !== 'available') return false;
    }
    return true;
  }

  function renderMatrix() {
    const sched = state.schedule;
    const v = activeVenue();
    if (!sched || !v || !el.matrix) return;

    const dur = Math.max(1, Math.min(3, parseInt(el.duration.value, 10) || 1));
    const prefix = lang === 'en' ? v.court_prefix_en : v.court_prefix_id;
    const waitMap = sched.waitlist_counts || {};

    let html = '<table class="us-matrix-table"><thead><tr><th scope="col">' +
      (lang === 'en' ? 'Court / Zone' : 'Lapangan / Zona') + '</th>';
    sched.hours.forEach((h) => {
      html += '<th scope="col">' + pad2(h) + ':00</th>';
    });
    html += '</tr></thead><tbody>';

    sched.courts.forEach((court) => {
      html += '<tr><th scope="row" class="us-court-th">' + esc(prefix) + ' #' + court.court_no + '</th>';
      court.slots.forEach((slot) => {
        const isSelected = state.selectedCourt === court.court_no &&
          state.selectedHour !== null &&
          slot.hour >= state.selectedHour &&
          slot.hour < state.selectedHour + dur;

        let cls = 'us-slot-btn ';
        let label = '';
        let disabledAttr = '';
        let titleText = '';

        if (isSelected) {
          cls += 'is-selected';
          label = lang === 'en' ? 'Picked' : 'Dipilih';
          titleText = prefix + ' #' + court.court_no + ' ' + pad2(slot.hour) + ':00';
        } else if (slot.status === 'available') {
          cls += 'is-avail';
          label = pad2(slot.hour);
          titleText = (lang === 'en' ? 'Book ' : 'Pilih ') + prefix + ' #' + court.court_no + ' · ' + pad2(slot.hour) + ':00';
        } else if (slot.status === 'booked') {
          cls += slot.open_play ? 'is-openplay' : 'is-booked';
          const wCnt = waitMap[court.court_no + ':' + slot.hour] || 0;
          label = slot.open_play ? 'Open' : (lang === 'en' ? 'Full' : 'Penuh');
          titleText = (lang === 'en' ? 'Booked, click to join waitlist' : 'Sudah terisi, klik untuk masuk daftar tunggu') + (wCnt > 0 ? ' (' + wCnt + ')' : '');
        } else {
          cls += 'is-passed';
          label = '-';
          disabledAttr = ' disabled';
          titleText = lang === 'en' ? 'Time passed' : 'Jam terlewat';
        }

        html += '<td><button type="button" class="' + cls + '" data-court="' + court.court_no + '" data-hour="' + slot.hour + '" data-status="' + esc(slot.status) + '" title="' + esc(titleText) + '"' + disabledAttr + '>' + esc(label) + '</button></td>';
      });
      html += '</tr>';
    });
    html += '</tbody></table>';
    el.matrix.innerHTML = html;

    if (el.liveStat && sched.summary) {
      el.liveStat.textContent = sched.summary.available + ' ' + (lang === 'en' ? 'slots open' : 'slot tersedia') +
        ' · ' + sched.summary.booked + ' ' + (lang === 'en' ? 'booked' : 'terjadwal');
    }
    updateSelectedBox();
  }

  function renderCommunity() {
    const sched = state.schedule;
    if (!sched) return;

    const ops = Array.isArray(sched.open_play) ? sched.open_play : [];
    if (el.openPlayCount) el.openPlayCount.textContent = String(ops.length);
    if (el.openPlayList) {
      if (ops.length === 0) {
        el.openPlayList.innerHTML = '<p class="us-empty-note">' +
          (lang === 'en'
            ? 'No open-play sparring sessions yet for this date. Check "Open Play" when booking to invite players.'
            : 'Belum ada sesi open-play pada tanggal ini. Centang opsi "Open Play" saat booking untuk mengajak teman sparring.') +
          '</p>';
      } else {
        el.openPlayList.innerHTML = ops.map((op) =>
          '<div class="us-openplay-item">' +
            '<div class="us-openplay-top">' +
              '<strong>Court #' + op.court_no + ' · ' + esc(op.time_iso) + '</strong>' +
              '<span class="us-iso-tag">' + esc(op.skill_level.toUpperCase()) + '</span>' +
            '</div>' +
            '<p class="us-openplay-meta">' +
              (lang === 'en' ? 'Host: ' : 'Host: ') + esc(op.host_name) + ' · ' + op.player_count + '/' + op.max_players + ' ' + (lang === 'en' ? 'players' : 'pemain') +
              (op.note ? ' - "' + esc(op.note) + '"' : '') +
            '</p>' +
          '</div>'
        ).join('');
      }
    }

    if (el.ratingSummary) {
      el.ratingSummary.textContent = '★ ' + Number(sched.rating_avg || 0).toFixed(1) + ' (' + (sched.rating_count || 0) + ')';
    }
    const revs = Array.isArray(sched.reviews) ? sched.reviews : [];
    if (el.reviewsList) {
      if (revs.length === 0) {
        el.reviewsList.innerHTML = '<p class="us-empty-note">' +
          (lang === 'en' ? 'Be the first athlete to review this arena.' : 'Jadilah atlet pertama yang mengulas arena ini.') + '</p>';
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

  function applyVenueHeader() {
    const v = activeVenue();
    if (!v) return;
    if (el.sportBadge) el.sportBadge.textContent = (lang === 'en' ? v.sport_label_en : v.sport_label_id) + ' · ' + v.city;
    if (el.schedTitle) el.schedTitle.textContent = v.name;
    if (el.schedAddr) el.schedAddr.textContent = v.address + ' · ' + v.spec_badge;
    if (el.players) {
      el.players.max = String(v.max_players || 16);
      if (parseInt(el.players.value, 10) > (v.max_players || 16)) {
        el.players.value = String(v.max_players || 4);
      }
    }
    if (el.equipLabel) {
      el.equipLabel.textContent = (lang === 'en' ? v.equipment_label_en : v.equipment_label_id) + ' (+' + formatIdr(v.equipment_fee) + ')';
    }
    if (el.facStrip) {
      const facs = lang === 'en' ? v.facilities_en : v.facilities_id;
      el.facStrip.innerHTML = facs.map((f) => '<span class="us-fac-chip">' + esc(f) + '</span>').join('');
    }
    document.querySelectorAll('.us-venue-card').forEach((card) => {
      const isSel = card.getAttribute('data-venue-slug') === v.slug;
      card.classList.toggle('is-selected', isSel);
      const btn = card.querySelector('.us-select-venue-btn');
      if (btn) {
        btn.classList.toggle('btn-primary', isSel);
        btn.textContent = isSel
          ? (lang === 'en' ? 'Active Schedule' : 'Jadwal Aktif')
          : (lang === 'en' ? 'Check Slots' : 'Cek Jadwal');
      }
    });
    updatePriceSummary();
  }

  async function fetchSchedule() {
    const dateVal = el.dateInput ? el.dateInput.value : '';
    if (el.refreshBtn) el.refreshBtn.disabled = true;
    try {
      const res = await fetch('/api/urban-sports?action=slots&venue=' + encodeURIComponent(state.venueSlug) + '&date=' + encodeURIComponent(dateVal), {
        credentials: 'same-origin',
      });
      const data = await res.json();
      if (data && data.ok && data.schedule) {
        state.schedule = data.schedule;
        state.selectedCourt = null;
        state.selectedHour = null;
        renderMatrix();
        renderCommunity();
      }
    } catch (err) {
      // keep previous schedule
    } finally {
      if (el.refreshBtn) el.refreshBtn.disabled = false;
    }
  }

  function applyFilters() {
    document.querySelectorAll('.us-venue-card').forEach((card) => {
      const sp = card.getAttribute('data-sport') || '';
      const ct = card.getAttribute('data-city') || '';
      const okSport = state.sportFilter === 'all' || sp === state.sportFilter;
      const okCity = state.cityFilter === 'all' || ct === state.cityFilter;
      card.classList.toggle('hidden', !(okSport && okCity));
    });
  }

  // Sport tabs
  document.querySelectorAll('.us-sport-tab').forEach((tab) => {
    tab.addEventListener('click', () => {
      state.sportFilter = tab.getAttribute('data-us-sport') || 'all';
      document.querySelectorAll('.us-sport-tab').forEach((t) => {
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

  // Select venue card
  if (el.venueGrid) {
    el.venueGrid.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-select-venue]');
      if (!btn) return;
      const slug = btn.getAttribute('data-select-venue');
      if (!slug || !bySlug[slug]) return;
      state.venueSlug = slug;
      state.selectedCourt = null;
      state.selectedHour = null;
      clearFeedback(el.feedback);
      if (el.conflictAlts) el.conflictAlts.classList.add('hidden');
      if (el.receiptBox) el.receiptBox.classList.add('hidden');
      applyVenueHeader();
      fetchSchedule();
      const sec = document.getElementById('usSchedulerSection');
      if (sec) sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  if (el.dateInput) {
    el.dateInput.addEventListener('change', () => {
      clearFeedback(el.feedback);
      if (el.conflictAlts) el.conflictAlts.classList.add('hidden');
      fetchSchedule();
    });
  }
  if (el.refreshBtn) el.refreshBtn.addEventListener('click', fetchSchedule);

  // Matrix click delegation
  if (el.matrix) {
    el.matrix.addEventListener('click', (e) => {
      const btn = e.target.closest('.us-slot-btn');
      if (!btn || btn.disabled) return;
      const courtNo = parseInt(btn.getAttribute('data-court'), 10);
      const hour = parseInt(btn.getAttribute('data-hour'), 10);
      const status = btn.getAttribute('data-status');

      if (status === 'booked') {
        state.waitlistTarget = { courtNo, hour };
        const v = activeVenue();
        if (el.waitInfo) {
          el.waitInfo.textContent = v.name + ' · Court #' + courtNo + ' · ' + el.dateInput.value + ' (' + pad2(hour) + ':00 WIB)';
        }
        clearFeedback(el.waitFeedback);
        if (el.waitModal) el.waitModal.classList.remove('hidden');
        return;
      }

      if (status !== 'available') return;
      const dur = Math.max(1, Math.min(3, parseInt(el.duration.value, 10) || 1));
      const courtObj = state.schedule && state.schedule.courts.find((c) => c.court_no === courtNo);
      if (!canFitDuration(courtObj, hour, dur)) {
        showFeedback(el.feedback, lang === 'en'
          ? 'Consecutive hours are not available for this duration. Try 1 hour or another slot.'
          : 'Jam berurutan tidak cukup untuk durasi tersebut. Coba ubah ke 1 jam atau pilih slot lain.', true);
        return;
      }
      clearFeedback(el.feedback);
      if (el.conflictAlts) el.conflictAlts.classList.add('hidden');
      state.selectedCourt = courtNo;
      state.selectedHour = hour;
      renderMatrix();
    });
  }

  if (el.duration) {
    el.duration.addEventListener('change', () => {
      updatePriceSummary();
      if (state.selectedCourt && state.selectedHour !== null) {
        const dur = Math.max(1, Math.min(3, parseInt(el.duration.value, 10) || 1));
        const courtObj = state.schedule && state.schedule.courts.find((c) => c.court_no === state.selectedCourt);
        if (!canFitDuration(courtObj, state.selectedHour, dur)) {
          state.selectedCourt = null;
          state.selectedHour = null;
        }
      }
      renderMatrix();
    });
  }
  if (el.players) el.players.addEventListener('input', updatePriceSummary);
  if (el.equipCheck) el.equipCheck.addEventListener('change', updatePriceSummary);
  if (el.openPlayCheck && el.openPlayExtra) {
    el.openPlayCheck.addEventListener('change', () => {
      el.openPlayExtra.classList.toggle('hidden', !el.openPlayCheck.checked);
    });
  }

  // Submit booking
  if (el.form) {
    el.form.addEventListener('submit', async (e) => {
      e.preventDefault();
      clearFeedback(el.feedback);
      if (el.conflictAlts) el.conflictAlts.classList.add('hidden');

      if (!state.selectedCourt || state.selectedHour === null) {
        showFeedback(el.feedback, lang === 'en' ? 'Please select an available slot on the matrix first.' : 'Silakan pilih slot tersedia di matriks jadwal terlebih dahulu.', true);
        return;
      }

      const payload = {
        action: 'book',
        venue_slug: state.venueSlug,
        court_no: state.selectedCourt,
        booking_date: el.dateInput.value,
        start_hour: state.selectedHour,
        duration: parseInt(el.duration.value, 10) || 1,
        customer_name: el.name.value.trim(),
        customer_phone: el.phone.value.trim(),
        player_count: parseInt(el.players.value, 10) || 2,
        with_equipment: !!(el.equipCheck && el.equipCheck.checked),
        open_play: !!(el.openPlayCheck && el.openPlayCheck.checked),
        skill_level: el.skillSelect ? el.skillSelect.value : 'all',
        open_play_note: el.openPlayNote ? el.openPlayNote.value.trim() : '',
      };

      el.submitBtn.disabled = true;
      try {
        const res = await fetch('/api/urban-sports', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken,
          },
          body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          showFeedback(el.feedback, (data && data.error) || 'Gagal memproses booking.', true);
          if (data && data.conflict && Array.isArray(data.alternatives) && data.alternatives.length > 0 && el.conflictAlts) {
            el.conflictAlts.innerHTML = '<div class="us-alt-title">' +
              (lang === 'en' ? 'Instant Free Alternatives:' : 'Alternatif Slot Kosong Terdekat:') + '</div>' +
              data.alternatives.map((a) =>
                '<button type="button" class="btn btn-sm us-alt-btn" data-alt-court="' + a.court_no + '" data-alt-hour="' + a.start_hour + '">' + esc(a.label) + '</button>'
              ).join('');
            el.conflictAlts.classList.remove('hidden');
            fetchSchedule();
          }
          return;
        }

        const b = data.booking;
        if (el.receiptBox) {
          el.receiptBox.innerHTML =
            '<div class="us-receipt-badge">ISO CONFIRMED · ZERO CONFLICT</div>' +
            '<h4>' + esc(b.booking_code) + '</h4>' +
            '<p><strong>' + esc(b.venue_name) + '</strong> · Court #' + b.court_no + '<br>' +
            esc(b.booking_date) + ' · ' + pad2(b.start_hour) + ':00–' + pad2(b.end_hour) + ':00 WIB<br>' +
            (lang === 'en' ? 'Total: ' : 'Total: ') + formatIdr(b.total_idr) + ' (' + formatIdr(b.split_per_player_idr) + '/' + (lang === 'en' ? 'player' : 'orang') + ')</p>' +
            '<div class="us-receipt-actions">' +
              '<a class="btn btn-sm btn-primary" href="' + esc(b.ics_url) + '">' + (lang === 'en' ? 'Download Kalender Calendar' : 'Unduh Kalender Kalender') + '</a>' +
              '<a class="btn btn-sm" href="' + esc(b.wa_url) + '" target="_blank" rel="noopener noreferrer">Konfirmasi WhatsApp</a>' +
            '</div>';
          el.receiptBox.classList.remove('hidden');
        }
        showFeedback(el.feedback, lang === 'en' ? 'Booking confirmed and saved.' : 'Jadwal berhasil dipesan dan langsung tercatat.', false);
        await fetchSchedule();
      } catch (err) {
        showFeedback(el.feedback, lang === 'en' ? 'Network error. Please retry.' : 'Gangguan koneksi. Silakan coba lagi.', true);
      } finally {
        el.submitBtn.disabled = false;
      }
    });
  }

  // Click conflict alternative
  if (el.conflictAlts) {
    el.conflictAlts.addEventListener('click', (e) => {
      const btn = e.target.closest('.us-alt-btn');
      if (!btn) return;
      state.selectedCourt = parseInt(btn.getAttribute('data-alt-court'), 10);
      state.selectedHour = parseInt(btn.getAttribute('data-alt-hour'), 10);
      el.conflictAlts.classList.add('hidden');
      clearFeedback(el.feedback);
      renderMatrix();
    });
  }

  // Waitlist modal
  document.querySelectorAll('[data-us-close-waitlist]').forEach((b) => {
    b.addEventListener('click', () => {
      if (el.waitModal) el.waitModal.classList.add('hidden');
    });
  });
  if (el.waitForm) {
    el.waitForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!state.waitlistTarget) return;
      clearFeedback(el.waitFeedback);
      try {
        const res = await fetch('/api/urban-sports', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
          body: JSON.stringify({
            action: 'waitlist',
            venue_slug: state.venueSlug,
            court_no: state.waitlistTarget.courtNo,
            booking_date: el.dateInput.value,
            start_hour: state.waitlistTarget.hour,
            customer_name: el.waitName.value.trim(),
            customer_phone: el.waitPhone.value.trim(),
          }),
        });
        const data = await res.json();
        showFeedback(el.waitFeedback, (data && (data.message || data.error)) || 'OK', !data || !data.ok);
        if (data && data.ok) {
          fetchSchedule();
        }
      } catch (err) {
        showFeedback(el.waitFeedback, 'Gagal mendaftar waitlist.', true);
      }
    });
  }

  // Lookup & Cancel modal
  if (el.openLookupBtn && el.lookupModal) {
    el.openLookupBtn.addEventListener('click', () => {
      el.lookupModal.classList.remove('hidden');
      if (el.lookupResult) el.lookupResult.classList.add('hidden');
    });
  }
  document.querySelectorAll('[data-us-close-modal]').forEach((b) => {
    b.addEventListener('click', () => {
      if (el.lookupModal) el.lookupModal.classList.add('hidden');
    });
  });

  if (el.lookupForm) {
    el.lookupForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const code = el.lookupCode.value.trim().toUpperCase();
      const phone4 = el.lookupPhone4.value.replace(/\D+/g, '').slice(-4);
      el.lookupResult.classList.remove('hidden');
      el.lookupResult.innerHTML = '<p>' + (lang === 'en' ? 'Verifying...' : 'Memverifikasi...') + '</p>';
      try {
        const res = await fetch('/api/urban-sports?action=lookup&code=' + encodeURIComponent(code) + '&phone4=' + encodeURIComponent(phone4), {
          credentials: 'same-origin',
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          el.lookupResult.innerHTML = '<p class="us-err-text">' + esc((data && data.error) || 'Tidak ditemukan.') + '</p>';
          return;
        }
        const b = data.booking;
        el.lookupResult.innerHTML =
          '<div class="us-lookup-card">' +
            '<strong>' + esc(b.booking_code) + '</strong>' +
            '<p>' + esc(b.venue_name) + ' · Court #' + b.court_no + '<br>' +
            esc(b.booking_date) + ' · ' + pad2(b.start_hour) + ':00–' + pad2(b.end_hour) + ':00 WIB<br>' +
            esc(b.customer_name) + ' · ' + formatIdr(b.total_idr) + '</p>' +
            '<div class="us-receipt-actions">' +
              '<a class="btn btn-sm btn-primary" href="' + esc(b.ics_url) + '">Kalender</a>' +
              '<button type="button" class="btn btn-sm us-cancel-btn" data-cancel-code="' + esc(b.booking_code) + '" data-cancel-p4="' + esc(phone4) + '">' +
                (lang === 'en' ? 'Cancel & Release Slot' : 'Batalkan & Bebaskan Slot') +
              '</button>' +
            '</div>' +
          '</div>';
      } catch (err) {
        el.lookupResult.innerHTML = '<p class="us-err-text">Gagal memverifikasi kode.</p>';
      }
    });
  }

  if (el.lookupResult) {
    el.lookupResult.addEventListener('click', async (e) => {
      const btn = e.target.closest('.us-cancel-btn');
      if (!btn) return;
      btn.disabled = true;
      try {
        const res = await fetch('/api/urban-sports', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
          body: JSON.stringify({
            action: 'cancel',
            booking_code: btn.getAttribute('data-cancel-code'),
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

  // Review submission
  if (el.reviewForm) {
    el.reviewForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (el.revFeedback) el.revFeedback.textContent = '';
      try {
        const res = await fetch('/api/urban-sports', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
          body: JSON.stringify({
            action: 'review',
            venue_slug: state.venueSlug,
            author_name: el.revName.value.trim(),
            rating: parseInt(el.revRating.value, 10) || 5,
            comment_body: el.revBody.value.trim(),
          }),
        });
        const data = await res.json();
        if (el.revFeedback) {
          el.revFeedback.textContent = (data && (data.message || data.error)) || '';
        }
        if (data && data.ok) {
          el.revBody.value = '';
          fetchSchedule();
        }
      } catch (err) {
        if (el.revFeedback) el.revFeedback.textContent = 'Gagal mengirim ulasan.';
      }
    });
  }

  // Initial render (safe when catalog is empty / tenant-ready)
  if (catalog.length > 0 && state.venueSlug) {
    applyVenueHeader();
    renderMatrix();
    renderCommunity();
  }
})();
