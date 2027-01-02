(function () {
  var h = (window.location.hostname || '').toLowerCase();
  var ok = h === 'vist.my.id' || h === 'www.vist.my.id' || h === 'localhost' || h === '127.0.0.1' || h === '';
  if (!ok) {
    window.location.replace('https://vist.my.id' + window.location.pathname + window.location.search);
    return;
  }
})();
function uiTxt(idText, enText) {
const l = ((document.documentElement && document.documentElement.lang) || 'id').toLowerCase();
return l.startsWith('en') ? enText : idText;
}
(function () {
const PREF_KEY = 'hn_user_prefs_v3';
const FAV_KEY = 'hn_favs_v3';
const CMP_KEY = 'hn_compare_v3';
const THEME_KEY = 'vist_sky_mode_v1';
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
el.setAttribute('role', 'status');
el.setAttribute('aria-live', 'polite');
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
const hc = document.getElementById('heroCounter');
if (hc) hc.textContent = String(current + 1).padStart(2, '0');
}
const initHc = document.getElementById('heroCounter');
if (initHc) initHc.textContent = String(current + 1).padStart(2, '0');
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
items.forEach((el) => el.classList.add('is-visible'));
}
function getLocalSkyPhase() {
const now = new Date();
const h = now.getHours() + (now.getMinutes() / 60);
if (h >= 5 && h < 8) return 'dawn';
if (h >= 8 && h < 16) return 'day';
if (h >= 16 && h < 18.25) return 'dusk';
return 'night';
}
function mountLivingSkyStage() {
if (!document.querySelector('.vist-sky-stage')) {
const stage = document.createElement('div');
stage.className = 'vist-sky-stage vist-savana-stage';
stage.setAttribute('aria-hidden', 'true');
stage.innerHTML = '<div class="vist-savana-photo"></div><div class="vist-savana-atmo"></div><div class="vist-savana-stars"><i class="s-a" style="left:8%;top:9%;width:2px;height:2px;animation-delay:0.2s"></i><i class="s-b" style="left:16%;top:18%;width:1.5px;height:1.5px;animation-delay:1.4s"></i><i class="s-a" style="left:24%;top:7%;width:2.5px;height:2.5px;animation-delay:2.1s"></i><i class="s-b" style="left:33%;top:22%;width:1.5px;height:1.5px;animation-delay:0.8s"></i><i class="s-a" style="left:42%;top:10%;width:2px;height:2px;animation-delay:3.0s"></i><i class="s-b" style="left:51%;top:19%;width:2px;height:2px;animation-delay:1.9s"></i><i class="s-a" style="left:60%;top:8%;width:1.5px;height:1.5px;animation-delay:0.5s"></i><i class="s-b" style="left:68%;top:16%;width:2.5px;height:2.5px;animation-delay:2.6s"></i><i class="s-a" style="left:84%;top:9%;width:2px;height:2px;animation-delay:1.7s"></i><i class="s-b" style="left:91%;top:18%;width:2px;height:2px;animation-delay:2.8s"></i></div><div class="vist-savana-sun" id="vistSavanaSun"></div><div class="vist-savana-moon" id="vistSavanaMoon"><svg class="vist-moon-svg" viewBox="0 0 100 100" aria-hidden="true"><defs><radialGradient id="vistMoonSurf" cx="38%" cy="34%" r="64%"><stop offset="0%" stop-color="#fefef9"/><stop offset="60%" stop-color="#eef2f6"/><stop offset="100%" stop-color="#c3cedc"/></radialGradient></defs><circle cx="50" cy="50" r="48" fill="rgba(10,18,30,0.86)"/><path id="vistMoonLitPath" fill="url(#vistMoonSurf)" d="M50,2 A48,48 0 1,1 49.99,2 Z"/><circle cx="34" cy="38" r="6" fill="rgba(148,163,184,0.18)"/><circle cx="62" cy="58" r="9" fill="rgba(148,163,184,0.14)"/><circle cx="46" cy="70" r="5" fill="rgba(148,163,184,0.12)"/></svg></div><div class="vist-savana-fireflies"><i></i><i></i><i></i><i></i><i></i><i></i></div>';
document.body.prepend(stage);
}
updateSavanaCelestials();
if (!window.__vistSkyTimer) {
window.__vistSkyTimer = setInterval(updateSavanaCelestials, 60000);
}
}
function updateSavanaCelestials() {
const now = new Date();
const h = now.getHours() + (now.getMinutes() / 60);
const sunEl = document.getElementById('vistSavanaSun');
if (sunEl) {
if (h >= 5 && h <= 18.25) {
const t = (h - 5) / 13.25;
sunEl.style.setProperty('--sun-tx', (14 + t * 72).toFixed(1) + 'vw');
sunEl.style.setProperty('--sun-ty', (23 - Math.sin(t * Math.PI) * 14).toFixed(1) + 'vh');
if (h < 8 || h >= 16) {
sunEl.style.setProperty('--sun-core', 'rgba(255, 224, 176, 0.88)');
sunEl.style.setProperty('--sun-halo', 'rgba(251, 146, 60, 0.30)');
sunEl.style.setProperty('--sun-op', (h < 6 || h > 17.8) ? '0.62' : '0.88');
} else {
sunEl.style.setProperty('--sun-core', 'rgba(255, 252, 240, 0.84)');
sunEl.style.setProperty('--sun-halo', 'rgba(254, 240, 199, 0.24)');
sunEl.style.setProperty('--sun-op', '0.74');
}
} else {
sunEl.style.setProperty('--sun-op', '0');
}
}
const moonEl = document.getElementById('vistSavanaMoon');
const litPath = document.getElementById('vistMoonLitPath');
if (moonEl && litPath) {
const isNight = (h >= 18.25 || h < 5);
if (isNight) {
const nh = h >= 18.25 ? (h - 18.25) : (h + 5.75);
const nt = Math.max(0, Math.min(1, nh / 10.75));
moonEl.style.setProperty('--moon-tx', (18 + nt * 64).toFixed(1) + 'vw');
moonEl.style.setProperty('--moon-ty', (24 - Math.sin(nt * Math.PI) * 14).toFixed(1) + 'vh');
}
const synodic = 29.53058867;
const refMs = Date.UTC(2000, 0, 6, 18, 14, 0);
const age = ((((Date.now() - refMs) / 86400000) % synodic) + synodic) % synodic;
const p = age / synodic;
const r = 48;
const c = 50;
const k = Math.cos(p * 2 * Math.PI);
const rx = Math.max(0.01, Math.abs(k) * r);
const illum = Math.round(((1 - k) * 0.5) * 100);
let d = '';
if (p >= 0.015 && p <= 0.985) {
if (Math.abs(p - 0.5) < 0.015) d = 'M50,2 A48,48 0 1,1 49.99,2 Z';
else if (p <= 0.5) d = 'M' + c + ',' + (c - r) + ' A' + r + ',' + r + ' 0 0,1 ' + c + ',' + (c + r) + ' A' + rx.toFixed(2) + ',' + r + ' 0 0,' + (k > 0 ? 0 : 1) + ' ' + c + ',' + (c - r) + ' Z';
else d = 'M' + c + ',' + (c - r) + ' A' + r + ',' + r + ' 0 0,0 ' + c + ',' + (c + r) + ' A' + rx.toFixed(2) + ',' + r + ' 0 0,' + (k > 0 ? 1 : 0) + ' ' + c + ',' + (c - r) + ' Z';
}
litPath.setAttribute('d', d);
moonEl.style.setProperty('--moon-op', illum < 4 ? '0.28' : '0.94');
}
}
function syncOpenMeteoWeather() {
const cacheKey = 'vist_sky_weather_v2';
const rainCodes = [61, 63, 65, 66, 67, 80, 81, 82, 95, 96, 99];
const applyWeather = (code, isDay, rainMm, precip) => {
let w = 'clear';
const hasRealRain = rainCodes.includes(code) && (rainMm >= 0.4 || precip >= 0.5);
if (hasRealRain) w = 'rain';
else if (code >= 3 || code === 45 || code === 48) w = 'cloudy';
else if (code === 2) w = 'partly';
document.documentElement.setAttribute('data-weather', w);
const saved = localStorage.getItem(THEME_KEY);
if (!saved || saved === 'auto') {
if (isDay === 0) {
document.documentElement.setAttribute('data-sky', 'night');
document.documentElement.setAttribute('data-theme', 'dark');
}
}
};
try {
const cached = JSON.parse(sessionStorage.getItem(cacheKey) || 'null');
if (cached && Date.now() - cached.ts < 600000) {
applyWeather(cached.code, cached.isDay, cached.rainMm || 0, cached.precip || 0);
return;
}
} catch (_) {}
const tzCoords = {
'Asia/Jakarta': [-6.21, 106.85],
'Asia/Makassar': [-5.14, 119.43],
'Asia/Jayapura': [-2.53, 140.72],
'Asia/Pontianak': [-0.02, 109.34],
'Asia/Singapore': [1.35, 103.82],
'Asia/Tokyo': [35.68, 139.69],
'America/New_York': [40.71, -74.01],
'America/Chicago': [41.88, -87.63],
'America/Denver': [39.74, -104.99],
'America/Los_Angeles': [34.05, -118.24],
'Europe/London': [51.51, -0.13],
'Europe/Paris': [48.86, 2.35],
'Europe/Berlin': [52.52, 13.40],
'Australia/Sydney': [-33.87, 151.21]
};
let tz = 'Asia/Jakarta';
try {
tz = Intl.DateTimeFormat().resolvedOptions().timeZone || tz;
} catch (_) {}
const fallbackCoord = tzCoords[tz] || [-6.21, 106.85];
const fetchWithCoord = (lat, lon) => {
const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
const timer = ctrl ? setTimeout(() => ctrl.abort(), 4000) : null;
fetch('https://api.open-meteo.com/v1/forecast?latitude=' + lat + '&longitude=' + lon + '&current=weather_code,precipitation,rain,showers,is_day&timezone=auto', ctrl ? { signal: ctrl.signal } : {})
.then((r) => (r.ok ? r.json() : null))
.then((data) => {
if (timer) clearTimeout(timer);
if (!data || !data.current) return;
const code = Number(data.current.weather_code || 0);
const isDay = Number(data.current.is_day ?? 1);
const precip = Number(data.current.precipitation || 0);
const rainMm = Number(data.current.rain || 0) + Number(data.current.showers || 0);
try {
sessionStorage.setItem(cacheKey, JSON.stringify({ code, isDay, rainMm, precip, ts: Date.now() }));
} catch (_) {}
applyWeather(code, isDay, rainMm, precip);
})
.catch(() => {
if (timer) clearTimeout(timer);
});
};
if (navigator.permissions && navigator.permissions.query && navigator.geolocation) {
navigator.permissions.query({ name: 'geolocation' }).then((st) => {
if (st.state === 'granted') {
navigator.geolocation.getCurrentPosition(
(pos) => fetchWithCoord(Number(pos.coords.latitude.toFixed(2)), Number(pos.coords.longitude.toFixed(2))),
() => fetchWithCoord(fallbackCoord[0], fallbackCoord[1]),
{ maximumAge: 600000, timeout: 2500 }
);
} else {
fetchWithCoord(fallbackCoord[0], fallbackCoord[1]);
}
}).catch(() => fetchWithCoord(fallbackCoord[0], fallbackCoord[1]));
} else {
fetchWithCoord(fallbackCoord[0], fallbackCoord[1]);
}
}
function initTheme() {
mountLivingSkyStage();
const applyMode = (mode) => {
const sky = getLocalSkyPhase();
if (mode === 'dark') {
document.documentElement.setAttribute('data-theme', 'dark');
document.documentElement.setAttribute('data-sky', 'night');
} else if (mode === 'light') {
document.documentElement.removeAttribute('data-theme');
document.documentElement.setAttribute('data-sky', sky === 'night' ? 'day' : sky);
} else {
document.documentElement.setAttribute('data-sky', sky);
if (sky === 'night') {
document.documentElement.setAttribute('data-theme', 'dark');
} else {
document.documentElement.removeAttribute('data-theme');
}
}
};
let mode = localStorage.getItem(THEME_KEY) || 'auto';
applyMode(mode);
syncOpenMeteoWeather();
setInterval(() => {
const cur = localStorage.getItem(THEME_KEY) || 'auto';
if (cur === 'auto') applyMode('auto');
}, 300000);
const btn = document.getElementById('themeToggleBtn');
if (!btn) return;
const syncLabel = () => {
const cur = localStorage.getItem(THEME_KEY) || 'auto';
const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
btn.innerHTML = isDark ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>' : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
const __en = (document.documentElement.lang || '').toLowerCase().startsWith('en');
btn.setAttribute('aria-label', cur === 'auto' ? (__en ? 'Auto Theme (Click to switch)' : 'Tema Otomatis (Klik untuk ubah)') : (isDark ? (__en ? 'Night Mode (Click for Light)' : 'Mode Malam (Klik untuk Terang)') : (__en ? 'Day Mode (Click for Auto)' : 'Mode Siang (Klik untuk Otomatis)')));
btn.setAttribute('title', cur === 'auto' ? 'Auto · Siang/Malam Perangkat' : (isDark ? 'Malam Berbintang' : 'Siang Cerah'));
};
syncLabel();
btn.addEventListener('click', () => {
const cur = localStorage.getItem(THEME_KEY) || 'auto';
const next = cur === 'auto' ? 'dark' : (cur === 'dark' ? 'light' : 'auto');
localStorage.setItem(THEME_KEY, next);
applyMode(next);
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
} else {
btn.classList.toggle('btn-primary', on);
btn.setAttribute('aria-pressed', on ? 'true' : 'false');
btn.textContent = on
  ? uiTxt('♥ Tersimpan di Favorit', '♥ Saved to Favorites')
  : uiTxt('Simpan ke Favorit', 'Save to Favorites');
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
showToast(uiTxt('Dihapus dari favorit.', 'Removed from favorites.'));
} else {
favs.push(id);
showToast(uiTxt('Disimpan ke favorit.', 'Saved to favorites.'));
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
showToast(uiTxt('Maksimal 3 properti untuk dibandingkan.', 'You can compare up to 3 properties.'));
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
showToast(uiTxt('Ditambahkan ke perbandingan.', 'Added to comparison.'));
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
th0.textContent = uiTxt('Aspek', 'Aspect');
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
[uiTxt('Kategori', 'Category'), (c) => c.cat],
[uiTxt('Tarif', 'Rate'), (c) => c.price],
[uiTxt('Kota', 'City'), (c) => c.city],
[uiTxt('Patokan', 'Landmark'), (c) => c.landmark],
[uiTxt('Fasilitas', 'Facilities'), (c) => c.facilities],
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
showToast(uiTxt('Tautan disalin.', 'Link copied.'));
} catch (e) {
showToast(uiTxt('Salin tautan dari bilah alamat perangkat Anda.', 'Copy the link from your address bar.'));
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
const catMap = { kos: 'Kos', homestay: 'Homestay', apartemen: 'Apartemen', penginapan: 'Penginapan', 'oleh-oleh': 'Oleh-Oleh', rental: 'Rental Kendaraan' };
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
const allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
const maxBytes = parseInt(input.dataset.maxBytes || '3145728', 10);
if (!allowedMimes.includes(file.type)) {
  statusEl.style.color = 'var(--danger)';
  statusEl.textContent = uiTxt('Format ditolak. Gunakan hanya foto JPG, PNG, atau WebP (bukan video/GIF/dokumen).', 'Unsupported format. Use JPG, PNG, or WebP images only.');
  input.value = '';
  return;
}
if (file.size > maxBytes) {
  const mb = (maxBytes / (1024 * 1024)).toFixed(1).replace(/\.0$/, '');
  statusEl.style.color = 'var(--danger)';
  statusEl.textContent = uiTxt('Ukuran file terlalu besar (maksimal ' + mb + ' MB per foto).', 'File is too large (max ' + mb + ' MB per photo).');
  input.value = '';
  return;
}
statusEl.style.color = '';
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
hint.textContent = uiTxt('Geser tabel ke samping ↔', 'Scroll table sideways ↔');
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
const posterChkEl = document.getElementById('affHasImgText');
const copyWrapEl = document.getElementById('affCopyFieldsWrap');
const photoFileInputEl = document.getElementById('affPhotoFile');
const csrfEl = form.querySelector('input[name="_csrf"]');
const syncPosterModeUi = () => {
const isPoster = !!(posterChkEl && posterChkEl.checked);
if (titleEl) titleEl.required = !isPoster;
if (subEl) subEl.required = !isPoster;
if (copyWrapEl) {
copyWrapEl.style.display = isPoster ? 'none' : 'flex';
}
};
if (posterChkEl) {
posterChkEl.addEventListener('change', syncPosterModeUi);
syncPosterModeUi();
}
const readFileAsCompactDataUrl = (file) => new Promise((resolve) => {
if (!file) { resolve(''); return; }
const reader = new FileReader();
reader.onerror = () => resolve('');
reader.onload = () => {
const img = new Image();
img.onerror = () => resolve(typeof reader.result === 'string' ? reader.result : '');
img.onload = () => {
try {
const maxDim = 768;
const scale = Math.min(1, maxDim / Math.max(img.width || 1, img.height || 1));
const c = document.createElement('canvas');
c.width = Math.max(1, Math.round((img.width || 1) * scale));
c.height = Math.max(1, Math.round((img.height || 1) * scale));
const ctx = c.getContext('2d');
if (!ctx) { resolve(''); return; }
ctx.drawImage(img, 0, 0, c.width, c.height);
resolve(c.toDataURL('image/jpeg', 0.78));
} catch (_) {
resolve(typeof reader.result === 'string' ? reader.result : '');
}
};
img.src = typeof reader.result === 'string' ? reader.result : '';
};
reader.readAsDataURL(file);
});
if (photoFileInputEl) {
photoFileInputEl.addEventListener('change', () => {
const f = photoFileInputEl.files && photoFileInputEl.files[0];
if (!f) return;
const sharedB64Clear = document.getElementById('affSharedPhotoB64');
if (sharedB64Clear) sharedB64Clear.value = '';
const prevWrap = document.getElementById('affPhotoPreviewWrap');
const prevImg = document.getElementById('affPhotoPreview');
readFileAsCompactDataUrl(f).then((dUrl) => {
if (dUrl && prevImg && prevWrap) {
prevImg.src = dUrl;
prevWrap.style.display = 'flex';
}
});
});
}
const detectPartnerFromUrl = (rawUrl) => {
try {
const h = new URL(rawUrl).hostname.toLowerCase().replace(/^www\./, '');
const pairs = [['tokopedia', 'Tokopedia'], ['shopee', 'Shopee'], ['shp.ee', 'Shopee'], ['blibli', 'Blibli'], ['blib.li', 'Blibli'], ['tiket.com', 'tiket.com'], ['tkt.to', 'tiket.com'], ['traveloka', 'Traveloka'], ['trv.lk', 'Traveloka'], ['lazada', 'Lazada'], ['tiktok', 'TikTok Shop'], ['agoda', 'Agoda'], ['booking.com', 'Booking.com'], ['klook', 'Klook'], ['redbus', 'redBus'], ['bukalapak', 'Bukalapak'], ['zalora', 'Zalora'], ['sociolla', 'Sociolla'], ['amazon.', 'Amazon'], ['amzn.to', 'Amazon']];
for (const [k, v] of pairs) { if (h.includes(k)) return v; }
const parts = h.split('.');
let core = parts[0] || '';
if (['m', 's', 'id', 'go', 'r', 'l', 'shop', 'store', 'app', 'link'].includes(core) && parts[1]) core = parts[1];
return core ? core.charAt(0).toUpperCase() + core.slice(1) : 'Partner Resmi';
} catch (_) { return ''; }
};
let lastAutoAffUrl = '';
let autoAffTimer = null;
const scheduleAutoGeminiPhoto = (rawUrl) => {
const cleanU = (rawUrl || '').trim();
if (!cleanU || !cleanU.startsWith('https://') || cleanU.length < 16 || cleanU === lastAutoAffUrl) return;
if (partnerEl) {
const det = detectPartnerFromUrl(cleanU);
if (det && (!partnerEl.value.trim() || partnerEl.value.trim() === 'Partner Resmi')) partnerEl.value = det;
}
if (autoAffTimer) clearTimeout(autoAffTimer);
autoAffTimer = setTimeout(() => {
if (btn.disabled) return;
const curU = urlEl ? urlEl.value.trim() : '';
if (!curU || !curU.startsWith('https://') || curU === lastAutoAffUrl) return;
lastAutoAffUrl = curU;
const imgUrlClear = document.getElementById('affImageUrl');
if (imgUrlClear) imgUrlClear.value = '';
btn.click();
}, 260);
};
if (urlEl) {
urlEl.addEventListener('paste', () => {
setTimeout(() => scheduleAutoGeminiPhoto(urlEl.value), 60);
});
urlEl.addEventListener('change', () => {
scheduleAutoGeminiPhoto(urlEl.value);
});
}
btn.addEventListener('click', async () => {
const urlVal = urlEl ? urlEl.value.trim() : '';
if (!urlVal || !urlVal.startsWith('https://')) {
if (statusEl) statusEl.textContent = 'Tempel tautan partner terlebih dahulu.';
if (urlEl) urlEl.focus();
return;
}
btn.disabled = true;
const origText = btn.textContent;
btn.textContent = 'Gemini mengambil foto & data...';
if (statusEl) statusEl.textContent = 'Gemini AI otomatis mengambil foto bersih (penuh 16:10) & teks dari tautan...';
try {
const body = new URLSearchParams();
body.set('_csrf', csrfEl ? csrfEl.value : '');
body.set('act', 'ai_generate_affiliate');
body.set('affiliate_url', urlVal);
body.set('category', catEl ? catEl.value : 'auto');
body.set('partner_name', partnerEl ? partnerEl.value : '');
body.set('hint', hintEl ? hintEl.value : '');
const existingImgEl = document.getElementById('affImageUrl');
if (existingImgEl && existingImgEl.value.trim()) body.set('image_url', existingImgEl.value.trim());
const pastedSrcEl = document.getElementById('affSourceImg');
if (pastedSrcEl && pastedSrcEl.value.trim()) body.set('source_image_url', pastedSrcEl.value.trim());
const sharedPhotoEl = document.getElementById('affSharedPhotoB64');
let imgPrevData = (sharedPhotoEl && sharedPhotoEl.value.startsWith('data:image/')) ? sharedPhotoEl.value : '';
if (!imgPrevData && photoFileInputEl && photoFileInputEl.files && photoFileInputEl.files[0]) {
imgPrevData = await readFileAsCompactDataUrl(photoFileInputEl.files[0]);
}
if (imgPrevData && imgPrevData.startsWith('data:image/')) {
body.set('image_preview_b64', imgPrevData);
}
const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
const timer = ctrl ? setTimeout(() => ctrl.abort(), 35000) : null;
const res = await fetch(btn.dataset.endpoint || window.location.href, {
method: 'POST',
headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
body: body.toString(),
credentials: 'same-origin',
signal: ctrl ? ctrl.signal : undefined
});
if (timer) clearTimeout(timer);
const rawText = await res.text();
let data = null;
try { data = JSON.parse(rawText); } catch (parseErr) { data = { ok: false, error: 'Respons server tidak valid (HTTP ' + res.status + '). Coba muat ulang halaman.' }; }
if (!res.ok || !data.ok) {
if (statusEl) statusEl.textContent = data.error || 'Gagal membuat copywriting.';
return;
}
if (catEl && data.detected_category && Array.from(catEl.options).some((o) => o.value === data.detected_category)) { catEl.value = data.detected_category; catEl.dispatchEvent(new Event('change')); }
if (partnerEl && data.detected_partner) partnerEl.value = data.detected_partner;
if (data.has_image_text) {
if (posterChkEl) posterChkEl.checked = true;
if (titleEl) titleEl.value = '';
if (subEl) subEl.value = '';
} else {
if (posterChkEl) posterChkEl.checked = false;
if (titleEl && data.title) titleEl.value = data.title;
if (subEl && data.subtitle) subEl.value = data.subtitle;
}
syncPosterModeUi();
if (badgeEl && data.badge_text) badgeEl.value = data.badge_text;
if (ctaEl && data.cta_label) ctaEl.value = data.cta_label;
if (hintEl && data.target_city && !hintEl.value.trim()) hintEl.value = data.target_city;
const imgUrlEl = document.getElementById('affImageUrl');
const srcImgEl = document.getElementById('affSourceImg');
const prevWrap = document.getElementById('affPhotoPreviewWrap');
const prevImg = document.getElementById('affPhotoPreview');
const sharedB64El = document.getElementById('affSharedPhotoB64');
const hasSharedPhoto = !!(sharedB64El && sharedB64El.value.startsWith('data:image/'));
if (!hasSharedPhoto) {
const galInputEl = document.getElementById('affGalleryImages');
const galList = Array.isArray(data.gallery_images) ? data.gallery_images.filter((u) => typeof u === 'string' && u.length > 0) : [];
if (galInputEl) galInputEl.value = galList.length ? JSON.stringify(galList) : '';
if (imgUrlEl && data.image_url) {
imgUrlEl.value = data.image_url;
if (prevImg && prevWrap) {
prevImg.src = data.image_url;
prevWrap.style.display = 'flex';
const stripEl = document.getElementById('affGalleryStrip');
if (stripEl) {
stripEl.innerHTML = '';
galList.slice(0, 5).forEach((gSrc) => {
const thumb = document.createElement('img');
thumb.src = gSrc;
thumb.alt = 'Foto resmi partner';
thumb.style.cssText = 'width:46px;height:30px;object-fit:cover;border-radius:6px;border:1.5px solid #0B4635;';
stripEl.appendChild(thumb);
});
}
}
} else if (srcImgEl && data.source_image_url && !srcImgEl.value.trim()) {
srcImgEl.value = data.source_image_url;
}
}
if (statusEl) statusEl.textContent = data.notice || 'Copywriting siap ditinjau dan ditayangkan.';
} catch (err) {
if (statusEl) statusEl.textContent = (err && err.name === 'AbortError') ? 'Permintaan melebihi batas waktu (35 detik). Silakan coba lagi.' : 'Koneksi gagal. Silakan muat ulang halaman dan coba lagi.';
} finally {
btn.disabled = false;
btn.textContent = origText;
}
});

window.vistReceiveAndroidShare = function(payload) {
if (!payload || typeof payload !== 'object') return;
const sharedB64El = document.getElementById('affSharedPhotoB64');
const photoFileEl = document.getElementById('affPhotoFile');
const prevWrap = document.getElementById('affPhotoPreviewWrap');
const prevImg = document.getElementById('affPhotoPreview');
let notes = [];
if (payload.url && urlEl) {
const cleanUrl = String(payload.url).trim();
urlEl.value = cleanUrl;
if (catEl && Array.from(catEl.options).some((o) => o.value === 'auto')) catEl.value = 'auto';
if (partnerEl) {
const detPartner = detectPartnerFromUrl(cleanUrl);
if (detPartner) partnerEl.value = detPartner;
}
notes.push('Tautan partner terisi otomatis');
}
if (payload.title && hintEl) {
hintEl.value = String(payload.title).trim();
}
if (payload.photoDataUrl && typeof payload.photoDataUrl === 'string' && payload.photoDataUrl.startsWith('data:image/')) {
if (sharedB64El) sharedB64El.value = payload.photoDataUrl;
if (prevImg && prevWrap) {
prevImg.src = payload.photoDataUrl;
prevWrap.style.display = 'flex';
}
if (photoFileEl && typeof DataTransfer !== 'undefined') {
try {
const parts = payload.photoDataUrl.split(',');
const binStr = atob(parts[1] || '');
const u8 = new Uint8Array(binStr.length);
for (let i = 0; i < binStr.length; i++) u8[i] = binStr.charCodeAt(i);
const file = new File([u8], payload.photoName || 'shared_product.jpg', { type: 'image/jpeg' });
const dt = new DataTransfer();
dt.items.add(file);
photoFileEl.files = dt.files;
} catch (_) {}
}
notes.push('Foto produk siap diunggah');
}
if (statusEl && notes.length) {
statusEl.textContent = notes.join(' · ') + '.';
}
form.scrollIntoView({ behavior: 'smooth', block: 'start' });
if (payload.url && btn && !btn.disabled) {
setTimeout(() => btn.click(), 250);
}
};

const testBtn = document.getElementById('btnGeminiTest');
if (testBtn) {
testBtn.addEventListener('click', async () => {
testBtn.disabled = true;
const origT = testBtn.textContent;
testBtn.textContent = 'Menguji...';
if (statusEl) statusEl.textContent = 'Menguji koneksi langsung ke Gemini AI...';
try {
const body = new URLSearchParams();
body.set('_csrf', csrfEl ? csrfEl.value : '');
body.set('act', 'ai_test_gemini');
const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
const timer = ctrl ? setTimeout(() => ctrl.abort(), 25000) : null;
const res = await fetch(testBtn.dataset.endpoint || window.location.href, {
method: 'POST',
headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
body: body.toString(),
credentials: 'same-origin',
signal: ctrl ? ctrl.signal : undefined
});
if (timer) clearTimeout(timer);
const rawText = await res.text();
let data = null;
try { data = JSON.parse(rawText); } catch (e) { data = { ok: false, error: 'Respons tidak valid (HTTP ' + res.status + ').' }; }
if (statusEl) statusEl.textContent = data.ok ? (data.notice || 'Gemini AI aktif.') : (data.error || 'Uji koneksi gagal.');
} catch (err) {
if (statusEl) statusEl.textContent = (err && err.name === 'AbortError') ? 'Uji koneksi melebihi 25 detik.' : 'Gagal menghubungi server.';
} finally {
testBtn.disabled = false;
testBtn.textContent = origT;
}
});
}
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
    if (c === 'oleh-oleh') return isEn ? 'Souvenirs' : 'Oleh-Oleh';
    if (c === 'rental') return isEn ? 'Rental' : 'Rental';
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
const moreWrap = document.getElementById('destMoreWrap');
const showAllBtn = document.getElementById('destShowAllBtn');
let currentFilter = 'all';
let expanded = false;
function renderDest() {
let shown = 0;
let totalMatch = 0;
cards.forEach((card) => {
const match = currentFilter === 'all' || card.dataset.region === currentFilter;
if (!match) {
card.classList.add('hidden');
return;
}
totalMatch++;
const shouldHide = currentFilter === 'all' && !expanded && shown >= 6;
card.classList.toggle('hidden', shouldHide);
if (!shouldHide) shown++;
});
let emptyEl = document.getElementById('destEmptyState');
if (totalMatch === 0) {
if (!emptyEl) {
emptyEl = document.createElement('p');
emptyEl.id = 'destEmptyState';
emptyEl.className = 'section-sub';
emptyEl.style.gridColumn = '1 / -1';
emptyEl.textContent = (document.documentElement.lang || 'id').startsWith('en') ? 'No destinations matched this region filter.' : 'Belum ada destinasi pada kategori wilayah ini.';
grid.appendChild(emptyEl);
}
} else if (emptyEl) {
emptyEl.remove();
}
if (moreWrap) {
moreWrap.classList.toggle('hidden', !(currentFilter === 'all' && !expanded && totalMatch > 6));
}
}
btns.forEach((btn) => {
btn.addEventListener('click', () => {
currentFilter = btn.dataset.regionFilter || 'all';
btns.forEach((b) => b.classList.toggle('active', b === btn));
renderDest();
});
});
if (showAllBtn) {
showAllBtn.addEventListener('click', () => {
expanded = true;
renderDest();
});
}
renderDest();
}

  function initSilentDeviceTelemetry() {
    try {
      if (window.sessionStorage && sessionStorage.getItem('vist_tel_v1')) return;
      var csrfMeta = document.querySelector('meta[name="csrf-token"]');
      var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';
      if (!csrf) return;

      var run = function () {
        try {
          var ua = navigator.userAgent || '';
          var w = window.screen ? Math.min(screen.width || 0, screen.height || 0) : 0;
          var dev = /ipad|tablet|playbook|silk/i.test(ua) ? 'Tablet' : (/mobile|android|iphone|ipod/i.test(ua) || (w > 0 && w <= 768 && 'ontouchstart' in window) ? 'Mobile' : 'Desktop');
          var os = /android/i.test(ua) ? 'Android' : (/iphone|ipad|ipod/i.test(ua) ? 'iOS' : (/windows/i.test(ua) ? 'Windows' : (/macintosh|mac os/i.test(ua) ? 'macOS' : (/cros/i.test(ua) ? 'ChromeOS' : (/linux/i.test(ua) ? 'Linux' : 'Lainnya')))));
          var br = /samsungbrowser/i.test(ua) ? 'Samsung Internet' : (/edg\/|edga\//i.test(ua) ? 'Edge' : (/opr\/|opera/i.test(ua) ? 'Opera' : (/firefox\/|fxios/i.test(ua) ? 'Firefox' : (/chrome\/|crios/i.test(ua) ? 'Chrome' : (/safari\//i.test(ua) ? 'Safari' : 'Lainnya')))));
          var cores = parseInt(navigator.hardwareConcurrency || 0, 10) || 0;
          var ram = parseInt(navigator.deviceMemory || 0, 10) || 0;
          var gpuHint = 'Standar';
          try {
            var cv = document.createElement('canvas');
            var gl = cv.getContext('webgl') || cv.getContext('experimental-webgl');
            if (gl) {
              var dbg = gl.getExtension('WEBGL_debug_renderer_info');
              var ren = dbg ? String(gl.getParameter(dbg.UNMASKED_RENDERER_WEBGL) || '') : String(gl.getParameter(gl.RENDERER) || '');
              if (/adreno/i.test(ren)) gpuHint = 'Qualcomm Adreno';
              else if (/mali/i.test(ren)) gpuHint = 'ARM Mali';
              else if (/apple/i.test(ren)) gpuHint = 'Apple GPU';
              else if (/powervr/i.test(ren)) gpuHint = 'PowerVR';
              else if (/nvidia|geforce|rtx|gtx/i.test(ren)) gpuHint = 'NVIDIA';
              else if (/amd|radeon/i.test(ren)) gpuHint = 'AMD Radeon';
              else if (/intel/i.test(ren)) gpuHint = 'Intel';
            }
          } catch (e) {}

          var sendNow = function (arch) {
            var fd = new FormData();
            fd.append('_csrf', csrf);
            fd.append('event', 'device_telemetry');
            fd.append('device_type', dev);
            fd.append('os_name', os);
            fd.append('browser_name', br);
            fd.append('cpu_arch', arch || 'Lainnya');
            fd.append('cpu_cores', String(cores));
            fd.append('ram_gb', String(ram));
            fd.append('gpu_hint', gpuHint);
            if (navigator.sendBeacon) {
              navigator.sendBeacon('/track.php', fd);
            } else {
              fetch('/track.php', { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).catch(function () {});
            }
            if (window.sessionStorage) sessionStorage.setItem('vist_tel_v1', '1');
          };

          var defaultArch = /arm64|aarch64/i.test(ua) ? 'ARM64' : (/x86_64|win64|wow64|amd64/i.test(ua) ? 'x86_64' : (os === 'iOS' || gpuHint === 'Apple GPU' ? 'Apple Silicon (ARM64)' : (/arm/i.test(ua) ? 'ARM' : 'Lainnya')));
          if (navigator.userAgentData && navigator.userAgentData.getHighEntropyValues) {
            navigator.userAgentData.getHighEntropyValues(['architecture', 'bitness']).then(function (hv) {
              var a = String((hv && hv.architecture) || '').toLowerCase();
              var b = String((hv && hv.bitness) || '');
              if (a === 'arm' && b === '64') sendNow(os === 'macOS' || os === 'iOS' ? 'Apple Silicon (ARM64)' : 'ARM64');
              else if (a === 'arm') sendNow('ARM');
              else if (a === 'x86' && b === '64') sendNow('x86_64');
              else if (a === 'x86') sendNow('x86');
              else sendNow(defaultArch);
            }).catch(function () { sendNow(defaultArch); });
          } else {
            sendNow(defaultArch);
          }
        } catch (e) {}
      };

      if ('requestIdleCallback' in window) {
        window.requestIdleCallback(run, { timeout: 2500 });
      } else {
        setTimeout(run, 1800);
      }
    } catch (e) {}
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
const safeInit = (fn) => { try { if (typeof fn === 'function') fn(); } catch (e) {} };

function initAffiliateHarmonica() {
const wraps = document.querySelectorAll('.vist-partner-harmonica[data-harmonica="1"]');
if (!wraps.length) return;
const reduced = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
wraps.forEach((wrap) => {
if (wrap.dataset.harmonicaReady === '1') return;
wrap.dataset.harmonicaReady = '1';
const panes = Array.from(wrap.querySelectorAll('.vist-harmonica-pane'));
if (panes.length < 2) return;
const mediaEl = wrap.closest('.vist-partner-media');
const dots = mediaEl ? Array.from(mediaEl.querySelectorAll('.vist-harmonica-dot')) : [];
const intervalMs = Math.max(2200, parseInt(wrap.dataset.harmonicaInterval || '3400', 10) || 3400);
let idx = 0;
let timer = null;
let paused = false;
let inView = true;

const setActive = (nextIdx) => {
idx = ((nextIdx % panes.length) + panes.length) % panes.length;
panes.forEach((p, i) => p.classList.toggle('is-active', i === idx));
dots.forEach((d, i) => d.classList.toggle('is-active', i === idx));
};

const stop = () => {
if (timer) { clearInterval(timer); timer = null; }
};

const start = () => {
if (reduced || paused || !inView || timer) return;
timer = setInterval(() => {
if (!paused && inView) setActive(idx + 1);
}, intervalMs);
};

panes.forEach((pane, pIdx) => {
pane.addEventListener('mouseenter', () => { paused = true; stop(); setActive(pIdx); });
pane.addEventListener('click', (ev) => {
if (!pane.classList.contains('is-active')) {
ev.preventDefault();
ev.stopPropagation();
setActive(pIdx);
}
});
});
dots.forEach((dot, dIdx) => {
dot.addEventListener('click', (ev) => {
ev.preventDefault();
ev.stopPropagation();
setActive(dIdx);
});
});

const host = mediaEl || wrap;
host.addEventListener('mouseenter', () => { paused = true; stop(); });
host.addEventListener('mouseleave', () => { paused = false; start(); });
host.addEventListener('touchstart', () => { paused = true; stop(); }, { passive: true });
host.addEventListener('touchend', () => { paused = false; start(); }, { passive: true });

if (typeof IntersectionObserver !== 'undefined') {
const io = new IntersectionObserver((entries) => {
entries.forEach((en) => {
inView = !!en.isIntersecting;
if (inView) start();
else stop();
});
}, { threshold: 0.25 });
io.observe(host);
} else {
start();
}
});
}

safeInit(initAdminGeminiAffiliate);

const VIST_TRANSPORT_CATS = new Set(['pesawat', 'kereta', 'bus', 'sewa-mobil']);

function syncPartnerHubCounts(stageWrap, filterBar, isEn) {
  if (!stageWrap) return;
  const shelves = Array.from(stageWrap.querySelectorAll('.vist-journey-shelf'));
  shelves.forEach((shelf) => {
    const visible = Array.from(shelf.querySelectorAll('.vist-partner-card')).filter((c) => !c.hidden && c.style.display !== 'none').length;
    shelf.style.display = visible > 0 ? '' : 'none';
    const badge = shelf.querySelector('.vist-shelf-count');
    if (badge) badge.textContent = visible + (isEn ? ' offers' : ' pilihan');
  });
  if (!filterBar) return;
  const geoVisible = Array.from(stageWrap.querySelectorAll('.vist-partner-card')).filter((c) => !c.hidden);
  const counts = {};
  geoVisible.forEach((c) => {
    const k = (c.getAttribute('data-aff-cat') || '').toLowerCase();
    if (k) counts[k] = (counts[k] || 0) + 1;
  });
  filterBar.querySelectorAll('[data-partner-cat]').forEach((btn) => {
    const k = (btn.getAttribute('data-partner-cat') || 'all').toLowerCase();
    const cnt = k === 'all' ? geoVisible.length : (counts[k] || 0);
    const badge = btn.querySelector('.vist-tab-count');
    if (badge) badge.textContent = String(cnt);
    btn.hidden = (k !== 'all' && cnt === 0);
  });
  const tabBadge = document.querySelector('#tab-partner-tiket .vist-tab-count');
  if (tabBadge) tabBadge.textContent = String(geoVisible.length);
}

function initPartnerCategoryFilter() {
  const bar = document.getElementById('partnerCatFilters');
  const rail = document.getElementById('affStageRail');
  if (!bar || !rail) return;
  const btns = Array.from(bar.querySelectorAll('[data-partner-cat]'));
  const cards = Array.from(rail.querySelectorAll('.vist-partner-card'));
  if (!btns.length || !cards.length) return;
  const isEn = (document.documentElement.getAttribute('lang') || 'id').toLowerCase().startsWith('en');
  btns.forEach((btn) => {
    btn.addEventListener('click', () => {
      const chosen = (btn.dataset.partnerCat || 'all').toLowerCase();
      btns.forEach((b) => {
        const active = (b === btn);
        b.classList.toggle('active', active);
        b.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
      cards.forEach((card) => {
        const cCat = (card.dataset.affCat || '').toLowerCase();
        card.style.display = (chosen === 'all' || cCat === chosen) ? '' : 'none';
      });
      syncPartnerHubCounts(rail, bar, isEn);
    });
  });
}

safeInit(initAffiliateHarmonica);
safeInit(initPartnerCategoryFilter);
safeInit(initTheme);
safeInit(initAntiInspect);
safeInit(initHeroCarousel);
safeInit(initReveal);
safeInit(initVerifyGps);
safeInit(initPartnerConsent);
safeInit(initCopySecret);
safeInit(initPwa);
safeInit(initRecommendations);
safeInit(initFavoritesAndCompare);
safeInit(initClearButtons);
safeInit(initGalleryAndLightbox);
safeInit(initShareAndWaTracker);
safeInit(initSeoMeterAndAssistant);
safeInit(initUploads);
safeInit(initResponsiveTables);
safeInit(initSocialShare);
safeInit(initDestinationRegionFilter);
safeInit(initSouvenirFilter);
safeInit(initScrollProgressAndTopBtn);
safeInit(initHeroParallax);
safeInit(initSmoothScrollFade);
safeInit(initQuickJumpAndSurprise);
safeInit(initRecentlyViewed);
safeInit(initStoryViewerAndWishlist);
safeInit(initSmartAutocompleteAndTabSync);
safeInit(initDedsSpotlight);
safeInit(initArchipelagoMap);
});
})();

function initVerifyGps() {
const btns = document.querySelectorAll('[data-gps-btn]');
if (!btns.length) return;
btns.forEach((btn) => {
btn.addEventListener('click', () => {
const pid = btn.getAttribute('data-gps-btn');
const inp = document.getElementById('gps_' + pid);
const st = document.getElementById('gps_status_' + pid);
if (!navigator.geolocation) {
if (st) st.textContent = uiTxt('Perangkat Anda tidak mendukung lokasi otomatis.', 'Your device does not support automatic location.');
return;
}
if (st) st.textContent = 'Mengambil titik lokasi...';
navigator.geolocation.getCurrentPosition(
(pos) => {
const val = pos.coords.latitude.toFixed(6) + ',' + pos.coords.longitude.toFixed(6);
if (inp) inp.value = val;
if (st) st.textContent = 'Titik lokasi tercatat: ' + val;
},
() => {
if (st) st.textContent = 'Izin lokasi ditolak. Anda tetap bisa mengisi tautan Google Maps.';
},
{ enableHighAccuracy: true, timeout: 10000 }
);
});
});
}

function initPartnerConsent() {
const modal = document.getElementById('partnerConsentModal');
if (!modal) return;
const agree = document.getElementById('partnerConsentAgree');
const proceed = document.getElementById('partnerConsentProceed');
const cancel = document.getElementById('partnerConsentCancel');
const closeBtn = document.getElementById('partnerConsentClose');
const targetTxt = document.getElementById('partnerConsentTarget');
let pendingHref = '';
function closeModal() {
modal.classList.add('hidden');
if (agree) agree.checked = false;
if (proceed) proceed.disabled = true;
pendingHref = '';
}
document.addEventListener('click', (ev) => {
const link = ev.target && ev.target.closest ? ev.target.closest('a[data-partner-consent="1"]') : null;
if (!link) return;
ev.preventDefault();
pendingHref = link.getAttribute('href') || '';
const pName = link.getAttribute('data-partner-name') || uiTxt('Mitra Partner', 'Official Partner');
if (targetTxt) {
targetTxt.textContent = uiTxt('Anda akan membuka halaman resmi ' + pName + '.', 'You are about to open the official ' + pName + ' page.');
}
if (agree) agree.checked = false;
if (proceed) proceed.disabled = true;
modal.classList.remove('hidden');
});
if (agree && proceed) {
agree.addEventListener('change', () => {
proceed.disabled = !agree.checked;
});
}
if (proceed) {
proceed.addEventListener('click', () => {
if (!agree || !agree.checked || !pendingHref) return;
const url = pendingHref;
closeModal();
window.open(url, '_blank', 'noopener,noreferrer');
});
}
if (cancel) cancel.addEventListener('click', closeModal);
if (closeBtn) closeBtn.addEventListener('click', closeModal);
modal.addEventListener('click', (ev) => {
if (ev.target === modal) closeModal();
});
document.addEventListener('keydown', (ev) => {
if (ev.key === 'Escape' && !modal.classList.contains('hidden')) closeModal();
});
}

function initCopySecret() {
const btns = document.querySelectorAll('[data-copy-secret]');
if (!btns.length) return;
btns.forEach((btn) => {
btn.addEventListener('click', () => {
const id = btn.getAttribute('data-copy-secret');
const el = id ? document.getElementById(id) : null;
const st = document.getElementById('copySecretStatus');
if (!el || !navigator.clipboard) return;
navigator.clipboard.writeText(el.textContent.trim()).then(() => {
if (st) st.textContent = 'Kunci rahasia berhasil disalin.';
}).catch(() => {});
});
});
}
function initSouvenirFilter() {
const tabWrap = document.getElementById('souvenirTabs');
const grid = document.getElementById('souvenirGrid');
if (!tabWrap || !grid) return;
const btns = Array.from(tabWrap.querySelectorAll('[data-souvenir-filter]'));
const cards = Array.from(grid.querySelectorAll('.dest-card'));
const moreWrap = document.getElementById('souvenirMoreWrap');
const showAllBtn = document.getElementById('souvenirShowAllBtn');
let currentFilter = 'all';
let expanded = false;
function renderSouvenir() {
let shown = 0;
let totalMatch = 0;
cards.forEach((card) => {
const match = currentFilter === 'all' || card.dataset.souvenirGroup === currentFilter;
if (!match) {
card.classList.add('hidden');
return;
}
totalMatch++;
const shouldHide = currentFilter === 'all' && !expanded && shown >= 4;
card.classList.toggle('hidden', shouldHide);
if (!shouldHide) shown++;
});
if (moreWrap) {
moreWrap.classList.toggle('hidden', !(currentFilter === 'all' && !expanded && totalMatch > 4));
}
}
btns.forEach((btn) => {
btn.addEventListener('click', () => {
currentFilter = btn.dataset.souvenirFilter || 'all';
btns.forEach((b) => b.classList.toggle('active', b === btn));
renderSouvenir();
});
});
if (showAllBtn) {
showAllBtn.addEventListener('click', () => {
expanded = true;
renderSouvenir();
});
}
renderSouvenir();
}
function initScrollProgressAndTopBtn() {
const bar = document.createElement('div');
bar.id = 'scrollProgressBar';
bar.className = 'scroll-progress';
bar.setAttribute('aria-hidden', 'true');
document.body.appendChild(bar);
const btn = document.createElement('button');
btn.id = 'backToTopBtn';
btn.type = 'button';
btn.className = 'back-to-top';
btn.setAttribute('aria-label', uiTxt('Kembali ke atas', 'Back to top'));
btn.textContent = '↑';
document.body.appendChild(btn);
let ticking = false;
function updateScrollUi() {
ticking = false;
const scrollY = window.scrollY || window.pageYOffset || 0;
const maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
const ratio = Math.min(1, Math.max(0, scrollY / maxScroll));
bar.style.transform = 'scaleX(' + ratio.toFixed(4) + ')';
btn.classList.toggle('show', scrollY > 420);
}
window.addEventListener('scroll', () => {
if (!ticking) {
ticking = true;
window.requestAnimationFrame(updateScrollUi);
}
}, { passive: true });
btn.addEventListener('click', () => {
window.scrollTo({ top: 0, behavior: 'smooth' });
});
updateScrollUi();
}
function initHeroParallax() {
  if (window.matchMedia && (window.matchMedia('(pointer: coarse)').matches || window.matchMedia('(prefers-reduced-motion: reduce)').matches || window.innerWidth <= 960)) return;
if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
const carousel = document.getElementById('heroCarousel');
const archSec = document.getElementById('archipelagoMapSection');
const marqVel = document.getElementById('edMarqueeVel');
const hasNativeScrollTimeline = typeof CSS !== 'undefined' && CSS.supports && CSS.supports('animation-timeline: view()');
const fallbackImgs = hasNativeScrollTimeline ? [] : Array.from(document.querySelectorAll('.visual-tile img, #destinasiNusantara .dest-media img'));
const activeFallback = new Set();
let archVisible = false;
let heroVisible = Boolean(carousel);
if ('IntersectionObserver' in window) {
const io = new IntersectionObserver((entries) => {
entries.forEach((entry) => {
if (entry.target === carousel) heroVisible = entry.isIntersecting;
else if (entry.target === archSec) archVisible = entry.isIntersecting;
else if (entry.isIntersecting) activeFallback.add(entry.target);
else activeFallback.delete(entry.target);
});
}, { rootMargin: '120px 0px 120px 0px' });
if (carousel) io.observe(carousel);
if (archSec) io.observe(archSec);
fallbackImgs.forEach((img) => io.observe(img));
} else {
archVisible = Boolean(archSec);
fallbackImgs.forEach((img) => activeFallback.add(img));
}
let ticking = false;
let lastY = window.scrollY || 0;
let velTarget = 0;
let velCurrent = 0;
let velTimer = 0;
const clamp = (v, min, max) => (v < min ? min : v > max ? max : v);
function renderFrame() {
ticking = false;
const y = window.scrollY || 0;
const vh = window.innerHeight || 800;
const dy = y - lastY;
lastY = y;
if (carousel && heroVisible) {
const h = carousel.offsetHeight || 440;
const hp = clamp(y / (h * 1.15), 0, 1);
carousel.style.setProperty('--hp', hp.toFixed(4));
}
if (archSec && archVisible) {
const r = archSec.getBoundingClientRect();
const centerRatio = clamp(((r.top + r.height * 0.5) - vh * 0.5) / (vh * 0.75), -1, 1);
archSec.style.setProperty('--ap', centerRatio.toFixed(4));
archSec.style.setProperty('--ap-abs', Math.abs(centerRatio).toFixed(4));
}
if (activeFallback.size) {
activeFallback.forEach((img) => {
const box = img.parentElement;
if (!box) return;
const r = box.getBoundingClientRect();
const p = clamp(((r.top + r.height * 0.5) - vh * 0.5) / (vh * 0.65), -1, 1);
img.style.setProperty('--vp', p.toFixed(3));
});
}
if (marqVel) {
velTarget = clamp(dy * 0.65, -48, 48);
velCurrent += (velTarget - velCurrent) * 0.35;
const skew = clamp(velCurrent * -0.09, -3.2, 3.2);
marqVel.style.setProperty('--mv', velCurrent.toFixed(1) + 'px');
marqVel.style.setProperty('--mskew', skew.toFixed(2) + 'deg');
if (velTimer) clearTimeout(velTimer);
velTimer = setTimeout(() => {
velTarget = 0;
velCurrent = 0;
marqVel.style.setProperty('--mv', '0px');
marqVel.style.setProperty('--mskew', '0deg');
}, 140);
}
}
window.addEventListener('scroll', () => {
if (!ticking) {
ticking = true;
window.requestAnimationFrame(renderFrame);
}
}, { passive: true });
renderFrame();
}
function initSmoothScrollFade() {
if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
if (!('IntersectionObserver' in window)) return;
const targets = Array.from(document.querySelectorAll('main > section.reveal'));
const foldY = window.innerHeight * 0.92;
const queued = [];
targets.forEach((el) => {
const rect = el.getBoundingClientRect();
if (rect.top > foldY) {
el.classList.add('fx-pre');
queued.push(el);
}
});
if (!queued.length) return;
const io = new IntersectionObserver((entries) => {
entries.forEach((entry) => {
if (entry.isIntersecting) {
entry.target.classList.add('fx-in');
io.unobserve(entry.target);
}
});
}, { rootMargin: '0px 0px -36px 0px', threshold: 0.04 });
queued.forEach((el) => io.observe(el));
setTimeout(() => {
queued.forEach((el) => {
if (el.getBoundingClientRect().top < window.innerHeight * 1.15) {
el.classList.add('fx-in');
}
});
}, 900);
}
function initQuickJumpAndSurprise() {
const dock = document.getElementById('quickJumpDock');
if (dock) {
const links = Array.from(dock.querySelectorAll('[data-qj-target]'));
const sections = links.map((a) => ({ a, el: document.getElementById(a.dataset.qjTarget) })).filter((x) => x.el);
if (sections.length && 'IntersectionObserver' in window) {
const io = new IntersectionObserver((entries) => {
entries.forEach((entry) => {
if (entry.isIntersecting) {
links.forEach((l) => l.classList.toggle('active', l.dataset.qjTarget === entry.target.id));
}
});
}, { rootMargin: '-25% 0px -60% 0px', threshold: 0.01 });
sections.forEach((s) => io.observe(s.el));
}
}
const shuffleBtn = document.getElementById('destShuffleBtn');
const destGrid = document.getElementById('destGrid');
if (shuffleBtn && destGrid) {
shuffleBtn.addEventListener('click', () => {
const showAllBtn = document.getElementById('destShowAllBtn');
if (showAllBtn) showAllBtn.click();
const allCards = Array.from(destGrid.querySelectorAll('.dest-card:not(.hidden)'));
if (!allCards.length) return;
allCards.forEach((c) => c.classList.remove('is-picked'));
const pick = allCards[Math.floor(Math.random() * allCards.length)];
pick.classList.add('is-picked');
pick.scrollIntoView({ behavior: 'smooth', block: 'center' });
setTimeout(() => pick.classList.remove('is-picked'), 3600);
});
}
}
function initRecentlyViewed() {
const RECENT_KEY = 'vist_recent_v1';
const track = document.getElementById('detailTrackData');
if (track && track.dataset.title && track.dataset.url) {
try {
const list = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]').filter((x) => x && x.u !== track.dataset.url);
list.unshift({
t: track.dataset.title,
c: track.dataset.city || '',
p: track.dataset.priceText || '',
i: track.dataset.photo || '/assets/studio-vist.webp',
u: track.dataset.url
});
localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, 6)));
} catch (e) {}
}
const shelf = document.getElementById('recentShelf');
const strip = document.getElementById('recentStrip');
const clearBtn = document.getElementById('clearRecentBtn');
if (!shelf || !strip) return;
let items = [];
try {
items = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]');
} catch (e) {
items = [];
}
if (!Array.isArray(items) || !items.length) return;
strip.textContent = '';
items.forEach((it) => {
const a = document.createElement('a');
a.className = 'recent-card';
a.href = it.u;
const img = document.createElement('img');
img.src = it.i || '/assets/studio-vist.webp';
img.alt = it.t || 'VIST';
img.loading = 'lazy';
const body = document.createElement('div');
body.className = 'recent-card-body';
const city = document.createElement('span');
city.className = 'recent-card-city';
city.textContent = it.c || '';
const title = document.createElement('span');
title.className = 'recent-card-title';
title.textContent = it.t || '';
const price = document.createElement('span');
price.className = 'recent-card-price';
price.textContent = it.p || '';
body.appendChild(city);
body.appendChild(title);
body.appendChild(price);
a.appendChild(img);
a.appendChild(body);
strip.appendChild(a);
});
shelf.classList.remove('hidden');
if (clearBtn) {
clearBtn.addEventListener('click', () => {
try { localStorage.removeItem(RECENT_KEY); } catch (e) {}
shelf.classList.add('hidden');
});
}
}
function initStoryViewerAndWishlist() {
const SEEN_KEY = 'vist_seen_stories_v1';
const SAVED_KEY = 'vist_saved_spots_v1';
const rail = document.getElementById('storyRail');
const viewer = document.getElementById('storyViewer');
let seen = [];
try { seen = JSON.parse(localStorage.getItem(SEEN_KEY) || '[]'); } catch (e) { seen = []; }
if (!Array.isArray(seen)) seen = [];

if (rail && viewer) {
const items = Array.from(rail.querySelectorAll('.story-item'));
const track = document.getElementById('storyProgressTrack');
const imgEl = document.getElementById('storyViewerImg');
const badgeEl = document.getElementById('storyViewerBadge');
const subEl = document.getElementById('storyViewerSub');
const titleEl = document.getElementById('storyViewerTitle');
const descEl = document.getElementById('storyViewerDesc');
const ctaEl = document.getElementById('storyViewerCta');
const mapEl = document.getElementById('storyViewerMap');
const closeBtn = document.getElementById('storyCloseBtn');
const prevBtn = document.getElementById('storyPrevZone');
const nextBtn = document.getElementById('storyNextZone');
let curIdx = 0;
let timer = null;

function syncSeen() {
items.forEach((btn) => {
btn.classList.toggle('is-seen', seen.includes(btn.dataset.storyKey));
});
}
function markSeen(key) {
if (key && !seen.includes(key)) {
seen.push(key);
try { localStorage.setItem(SEEN_KEY, JSON.stringify(seen.slice(-40))); } catch (e) {}
syncSeen();
}
}
function stopTimer() {
if (timer) { clearTimeout(timer); timer = null; }
}
function closeStory() {
stopTimer();
viewer.classList.add('hidden');
document.body.style.overflow = '';
}
function renderProgress(idx) {
track.textContent = '';
items.forEach((_, i) => {
const seg = document.createElement('div');
seg.className = 'story-seg' + (i < idx ? ' done' : '');
const fill = document.createElement('div');
fill.className = 'story-seg-fill';
if (i === idx) {
fill.style.transition = 'width 5s linear';
requestAnimationFrame(() => { fill.style.width = '100%'; });
}
seg.appendChild(fill);
track.appendChild(seg);
});
}
function openStory(idx) {
if (idx < 0 || idx >= items.length) {
closeStory();
return;
}
curIdx = idx;
const el = items[idx];
imgEl.src = el.dataset.storyImg || '';
imgEl.alt = el.dataset.storyTitle || 'VIST';
badgeEl.textContent = el.dataset.storyBadge || '';
subEl.textContent = el.dataset.storySub || '';
titleEl.textContent = el.dataset.storyTitle || '';
descEl.textContent = el.dataset.storyDesc || '';
ctaEl.textContent = (el.dataset.storyCta || uiTxt('Lihat', 'View')) + ' →';
ctaEl.href = el.dataset.storyHref || '/';
mapEl.href = el.dataset.storyMap || '#';
viewer.classList.remove('hidden');
document.body.style.overflow = 'hidden';
markSeen(el.dataset.storyKey);
renderProgress(idx);
stopTimer();
timer = setTimeout(() => openStory(curIdx + 1), 5000);
}

items.forEach((btn, i) => {
btn.addEventListener('click', () => openStory(i));
});
if (closeBtn) closeBtn.addEventListener('click', closeStory);
if (prevBtn) prevBtn.addEventListener('click', () => openStory(Math.max(0, curIdx - 1)));
if (nextBtn) nextBtn.addEventListener('click', () => openStory(curIdx + 1));
viewer.addEventListener('click', (e) => {
if (e.target === viewer) closeStory();
});
document.addEventListener('keydown', (e) => {
if (viewer.classList.contains('hidden')) return;
if (e.key === 'Escape') closeStory();
if (e.key === 'ArrowRight') openStory(curIdx + 1);
if (e.key === 'ArrowLeft') openStory(Math.max(0, curIdx - 1));
});
syncSeen();
}

let savedSpots = [];
try { savedSpots = JSON.parse(localStorage.getItem(SAVED_KEY) || '[]'); } catch (e) { savedSpots = []; }
if (!Array.isArray(savedSpots)) savedSpots = [];

const saveBtns = Array.from(document.querySelectorAll('[data-spot-save]'));
const mnavBadge = document.getElementById('mnavSavedBadge');
const savedModal = document.getElementById('savedSpotsModal');
const savedBody = document.getElementById('savedSpotsBody');
const closeSavedBtn = document.getElementById('closeSavedSpotsModal');
const mnavSavedBtn = document.getElementById('mnavSavedBtn');
const mnavExploreBtn = document.getElementById('mnavExploreBtn');

function syncSavedSpots() {
const ids = new Set(savedSpots.map((s) => s.id));
saveBtns.forEach((b) => {
const isSaved = ids.has(b.dataset.spotSave);
b.classList.toggle('saved', isSaved);
b.textContent = isSaved ? '♥' : '♡';
});
if (mnavBadge) {
mnavBadge.textContent = String(savedSpots.length);
mnavBadge.classList.toggle('hidden', savedSpots.length === 0);
}
}
function renderSavedModal() {
if (!savedBody) return;
savedBody.textContent = '';
if (!savedSpots.length) {
const p = document.createElement('p');
p.style.cssText = 'color:var(--muted);font-size:0.88rem;margin:4px 0;';
p.textContent = uiTxt('Belum ada tempat tersimpan. Ketuk ikon ♡ pada destinasi atau kawasan untuk menyimpan daftar impian Anda.', 'No saved places yet. Tap the ♡ icon on any destination or area to build your wishlist.');
savedBody.appendChild(p);
return;
}
const list = document.createElement('div');
list.className = 'saved-spot-list';
savedSpots.forEach((sp) => {
const row = document.createElement('div');
row.className = 'saved-spot-row';
const img = document.createElement('img');
img.src = sp.img || '/assets/studio-vist.webp';
img.alt = sp.title || 'VIST';
const info = document.createElement('div');
info.className = 'saved-spot-info';
const st = document.createElement('strong');
st.textContent = sp.title || '';
const sm = document.createElement('small');
sm.textContent = sp.city || '';
info.appendChild(st);
info.appendChild(sm);
const go = document.createElement('a');
go.className = 'btn btn-sm btn-primary';
go.href = sp.url || '/';
go.textContent = uiTxt('Lihat', 'View');
const del = document.createElement('button');
del.type = 'button';
del.className = 'btn btn-sm';
del.textContent = '×';
del.addEventListener('click', () => {
savedSpots = savedSpots.filter((x) => x.id !== sp.id);
try { localStorage.setItem(SAVED_KEY, JSON.stringify(savedSpots)); } catch (e) {}
syncSavedSpots();
renderSavedModal();
});
row.appendChild(img);
row.appendChild(info);
row.appendChild(go);
row.appendChild(del);
list.appendChild(row);
});
savedBody.appendChild(list);
}

saveBtns.forEach((btn) => {
btn.addEventListener('click', (e) => {
e.preventDefault();
e.stopPropagation();
const id = btn.dataset.spotSave;
const exists = savedSpots.some((x) => x.id === id);
if (exists) {
savedSpots = savedSpots.filter((x) => x.id !== id);
} else {
savedSpots.unshift({
id,
title: btn.dataset.spotTitle || '',
city: btn.dataset.spotCity || '',
img: btn.dataset.spotImg || '',
url: btn.dataset.spotUrl || '/'
});
savedSpots = savedSpots.slice(0, 20);
}
try { localStorage.setItem(SAVED_KEY, JSON.stringify(savedSpots)); } catch (err) {}
syncSavedSpots();
});
});

if (mnavSavedBtn && savedModal) {
mnavSavedBtn.addEventListener('click', () => {
renderSavedModal();
savedModal.classList.remove('hidden');
});
}
if (closeSavedBtn && savedModal) {
closeSavedBtn.addEventListener('click', () => savedModal.classList.add('hidden'));
savedModal.addEventListener('click', (e) => {
if (e.target === savedModal) savedModal.classList.add('hidden');
});
}
if (mnavExploreBtn) {
mnavExploreBtn.addEventListener('click', () => {
const el = document.getElementById('destinasiNusantara');
if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
});
}
syncSavedSpots();
}
document.addEventListener('submit', (ev) => {
  const form = ev.target;
  if (form && form.matches && form.matches('form[data-confirm]')) {
    const msg = form.getAttribute('data-confirm') || uiTxt('Lanjutkan tindakan ini?', 'Continue with this action?');
    if (!window.confirm(msg)) {
      ev.preventDefault();
    }
  }
});
function initDedsSpotlight() {
if (window.matchMedia && (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !window.matchMedia('(hover: hover) and (pointer: fine)').matches)) return;
document.addEventListener('pointermove', (e) => {
const card = e.target && e.target.closest ? e.target.closest('.card, .guide-card, .trust-card') : null;
if (!card) return;
const r = card.getBoundingClientRect();
card.style.setProperty('--mx', (e.clientX - r.left) + 'px');
card.style.setProperty('--my', (e.clientY - r.top) + 'px');
}, { passive: true });
}
function initArchipelagoMap() {
const stage = document.getElementById('archipelagoMapSection');
if (!stage) return;
const isEn = ((document.documentElement && document.documentElement.lang) || 'id').toLowerCase().startsWith('en');
const regions = {
sumatra: {
coord: "02°41'N · 098°50'E",
tag: isEn ? 'Highland & Heritage' : 'Danau & Budaya',
title: isEn ? 'Sumatra - Lake Toba, Medan & Belitong' : 'Sumatra - Danau Toba, Medan & Belitong',
desc: isEn ? 'Volcanic lake homestays in Samosir, granite coves in Belitong, and practical city boarding stays across Medan and Padang.' : 'Homestay tepi Danau Toba di Samosir, pantai granit Belitong, hingga kos dan penginapan strategis di Medan dan Padang.',
best: isEn ? 'Lake Retreats & City Stays' : 'Retret Danau & Hunian Kota',
rate: isEn ? 'Rp 250K – Rp 1.1M / night' : 'Rp250 rb – Rp1,1 jt / malam',
href: '/lokasi/medan',
cta: isEn ? 'Explore Sumatra Stays →' : 'Jelajahi Hunian Sumatra →'
},
jakarta: {
coord: "06°12'S · 106°49'E",
tag: isEn ? 'Metro & Transit' : 'Bisnis & Komuter',
title: isEn ? 'Jakarta & Greater Jabodetabek' : 'Jakarta & Kawasan Jabodetabek',
desc: isEn ? 'Modern monthly boarding rooms, transit apartments near MRT/KRL stations, and business-ready stays with direct host contact.' : 'Kos bulanan modern, apartemen studio dekat MRT/KRL, serta hunian siap huni untuk pekerja dan mahasiswa langsung dari pemilik.',
best: isEn ? 'Monthly Boarding & Apartments' : 'Kos Bulanan & Apartemen',
rate: isEn ? 'Rp 1.2M – Rp 4.5M / month' : 'Rp1,2 jt – Rp4,5 jt / bulan',
href: '/lokasi/jakarta',
cta: isEn ? 'Explore Jakarta Stays →' : 'Jelajahi Hunian Jakarta →'
},
jogja: {
coord: "07°48'S · 110°22'E",
tag: isEn ? 'Culture & Campus' : 'Budaya & Kampus',
title: isEn ? 'Yogyakarta & Central Java Heritage' : 'Yogyakarta & Jawa Tengah',
desc: isEn ? 'Quiet Javanese guesthouses near Borobudur, student boarding near UGM/UI, and artsy stays across Malioboro and Solo.' : 'Guesthouse asri dekat Borobudur, kos nyaman sekitar kampus UGM/UII, hingga homestay artistik di Malioboro dan Solo.',
best: isEn ? 'Student Kos & Heritage Stays' : 'Kos Kampus & Homestay Budaya',
rate: isEn ? 'Rp 200K – Rp 950K / night' : 'Rp200 rb – Rp950 rb / malam',
href: '/lokasi/yogyakarta',
cta: isEn ? 'Explore Yogyakarta Stays →' : 'Jelajahi Hunian Yogyakarta →'
},
bali: {
coord: "08°24'S · 115°11'E",
tag: isEn ? 'Island of Stays' : 'Pulau Penginapan',
title: isEn ? 'Bali - Ubud Terraces & Coastal Villas' : 'Bali - Vila Tropis Ubud & Pesisir Selatan',
desc: isEn ? 'Sunlit homestays, quiet rice-field retreats in Ubud, and ocean-breeze villas across Canggu and Uluwatu-connect directly with local hosts at 0% commission.' : 'Homestay asri di tepi sawah Ubud hingga vila pesisir Canggu dan Uluwatu-hubungi langsung pemilik lokal tanpa potongan komisi.',
best: isEn ? 'Villas, Homestays & Remote Work' : 'Vila, Homestay & Workation',
rate: isEn ? 'Rp 350K – Rp 1.8M / night' : 'Rp350 rb – Rp1,8 jt / malam',
href: '/lokasi/bali',
cta: isEn ? 'Explore Bali Stays →' : 'Jelajahi Hunian Bali →'
},
komodo: {
coord: "08°29'S · 119°53'E",
tag: isEn ? 'Marine Horizon' : 'Bahari Timur',
title: isEn ? 'Labuan Bajo, Lombok & Komodo' : 'Labuan Bajo, Lombok & Flores',
desc: isEn ? 'Hillside sunset lodges overlooking Komodo harbor, surf homestays in Kuta Mandalika, and island gateways across Nusa Tenggara.' : 'Penginapan tepi bukit menghadap pelabuhan Komodo, homestay pesisir Mandalika, hingga gerbang wisata pulau di Nusa Tenggara.',
best: isEn ? 'Coastal Lodges & Island Hopping' : 'Penginapan Pesisir & Bahari',
rate: isEn ? 'Rp 350K – Rp 1.6M / night' : 'Rp350 rb – Rp1,6 jt / malam',
href: '/lokasi/labuan-bajo',
cta: isEn ? 'Explore Labuan Bajo Stays →' : 'Jelajahi Labuan Bajo →'
},
sulawesi: {
coord: "05°08'S · 119°25'E",
tag: isEn ? 'Coral & Highlands' : 'Karang & Pegunungan',
title: isEn ? 'Sulawesi - Makassar, Toraja & Bunaken' : 'Sulawesi - Makassar, Toraja & Manado',
desc: isEn ? 'Waterfront stays in Makassar, misty highland lodges in Tana Toraja, and diving guesthouses near Bunaken and Wakatobi.' : 'Hunian strategis di Makassar, penginapan sejuk Tana Toraja, hingga guesthouse penyelaman di Bunaken dan Wakatobi.',
best: isEn ? 'Diving Lodges & City Access' : 'Guesthouse Bahari & Bisnis',
rate: isEn ? 'Rp 280K – Rp 1.2M / night' : 'Rp280 rb – Rp1,2 jt / malam',
href: '/lokasi/makassar',
cta: isEn ? 'Explore Sulawesi Stays →' : 'Jelajahi Hunian Sulawesi →'
},
papua: {
coord: "00°30'S · 130°30'E",
tag: isEn ? 'Last Paradise' : 'Surga Bahari',
title: isEn ? 'Raja Ampat & Eastern Indonesia' : 'Raja Ampat & Kepulauan Timur',
desc: isEn ? 'Authentic overwater homestays run by local Papuan families around Pianemo, Wayag, and Waisai with pristine reef access.' : 'Homestay terapung autentik yang dikelola langsung keluarga lokal di sekitar Pianemo, Wayag, dan Waisai dengan akses terumbu karang alami.',
best: isEn ? 'Eco-Homestays & Diving' : 'Eco-Homestay & Snorkeling',
rate: isEn ? 'Rp 450K – Rp 1.9M / night' : 'Rp450 rb – Rp1,9 jt / malam',
href: '/lokasi/raja-ampat',
cta: isEn ? 'Explore Raja Ampat →' : 'Jelajahi Raja Ampat →'
}
};
const coordEl = document.getElementById('archCoord');
const tagEl = document.getElementById('archTag');
const titleEl = document.getElementById('archTitle');
const descEl = document.getElementById('archDesc');
const bestEl = document.getElementById('archBest');
const rateEl = document.getElementById('archRate');
const ctaEl = document.getElementById('archCta');
const items = stage.querySelectorAll('[data-arch-id]');
const selectRegion = (id) => {
const r = regions[id];
if (!r) return;
items.forEach((el) => {
const active = el.getAttribute('data-arch-id') === id;
el.classList.toggle('is-active', active);
if (el.getAttribute('role') === 'button') el.setAttribute('aria-pressed', active ? 'true' : 'false');
});
const dBox = document.getElementById('archDossier');
if (dBox) { dBox.classList.remove('is-switching'); void dBox.offsetWidth; dBox.classList.add('is-switching'); }
if (coordEl) coordEl.textContent = r.coord;
if (tagEl) tagEl.textContent = r.tag;
if (titleEl) titleEl.textContent = r.title;
if (descEl) descEl.textContent = r.desc;
if (bestEl) bestEl.textContent = r.best;
if (rateEl) rateEl.textContent = r.rate;
if (ctaEl) { ctaEl.textContent = r.cta; ctaEl.setAttribute('href', r.href); }
};
items.forEach((el) => {
el.addEventListener('click', () => selectRegion(el.getAttribute('data-arch-id')));
el.addEventListener('keydown', (e) => {
if (e.key === 'Enter' || e.key === ' ') {
e.preventDefault();
selectRegion(el.getAttribute('data-arch-id'));
}
});
});
}
(function(){
  var sliders = document.querySelectorAll('[data-dest-slider]');
  if (!sliders.length) return;
  sliders.forEach(function(box){
    var track = box.querySelector('.dest-track');
    var dots = box.querySelectorAll('[data-dest-dot]');
    var counter = box.querySelector('.dest-slide-count');
    var prevBtn = box.querySelector('[data-dest-prev]');
    var nextBtn = box.querySelector('[data-dest-next]');
    var total = parseInt(box.getAttribute('data-slide-count') || '1', 10);
    if (!track || total < 2) return;
    var idx = 0;
    function go(nextIdx){
      idx = (nextIdx + total) % total;
      track.style.transform = 'translate3d(' + (-idx * 100) + '%,0,0)';
      if (counter) counter.textContent = (idx + 1) + ' / ' + total;
      dots.forEach(function(d, i){
        var active = i === idx;
        d.classList.toggle('active', active);
        d.setAttribute('aria-selected', active ? 'true' : 'false');
      });
    }
    if (prevBtn) prevBtn.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); go(idx - 1); });
    if (nextBtn) nextBtn.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); go(idx + 1); });
    dots.forEach(function(d, i){
      d.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); go(i); });
    });
    box.addEventListener('keydown', function(e){
      if (e.key === 'ArrowLeft') { e.preventDefault(); go(idx - 1); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); go(idx + 1); }
    });
    var sx = 0, sy = 0, dragging = false;
    box.addEventListener('touchstart', function(e){
      if (!e.touches || !e.touches.length) return;
      sx = e.touches[0].clientX;
      sy = e.touches[0].clientY;
      dragging = true;
    }, {passive: true});
    box.addEventListener('touchend', function(e){
      if (!dragging || !e.changedTouches || !e.changedTouches.length) return;
      dragging = false;
      var dx = e.changedTouches[0].clientX - sx;
      var dy = e.changedTouches[0].clientY - sy;
      if (Math.abs(dx) > 36 && Math.abs(dx) > Math.abs(dy) * 1.2) {
        go(dx < 0 ? idx + 1 : idx - 1);
      }
    }, {passive: true});
    box.addEventListener('pointerdown', function(e){
      if (e.pointerType !== 'mouse' || e.button !== 0) return;
      if (e.target && e.target.closest('button')) return;
      sx = e.clientX;
      sy = e.clientY;
      dragging = true;
    });
    box.addEventListener('pointerup', function(e){
      if (!dragging || e.pointerType !== 'mouse') return;
      dragging = false;
      var dx = e.clientX - sx;
      var dy = e.clientY - sy;
      if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) * 1.2) {
        go(dx < 0 ? idx + 1 : idx - 1);
      }
    });
  });
})();

(function initMobileSmartCarousels() {
  const run = () => {
    const rails = Array.from(document.querySelectorAll('[data-mobile-carousel]'));
    if (!rails.length) return;
    const prefersReduced = typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const renderers = new Map();

    rails.forEach((rail) => {
      if (rail.dataset.mRailReady === '1') return;
      rail.dataset.mRailReady = '1';
      const mode = rail.getAttribute('data-mobile-carousel') || 'auto';
      const dotsWrap = document.createElement('div');
      dotsWrap.className = 'm-rail-dots';
      dotsWrap.setAttribute('role', 'group');
      dotsWrap.setAttribute('aria-label', 'Carousel controls');
      if (rail.parentNode) rail.parentNode.insertBefore(dotsWrap, rail.nextSibling);
      let autoTimer = null;
      let resumeTimer = null;
      let slideRaf = 0;
      let isVisible = false;
      let isInteracting = false;
      let rafId = 0;
      let stageActive = false;

      const getCards = () => Array.from(rail.children).filter((el) => !el.classList.contains('hidden') && el.offsetParent !== null);
      const isScrollable = () => rail.scrollWidth > rail.clientWidth + 8;

      const cardCenterInRail = (card) => {
        if (typeof card.getBoundingClientRect === 'function' && typeof rail.getBoundingClientRect === 'function') {
          const rRect = rail.getBoundingClientRect();
          const cRect = card.getBoundingClientRect();
          return (cRect.left - rRect.left) + rail.scrollLeft + (cRect.width / 2);
        }
        return card.offsetLeft + (card.offsetWidth / 2);
      };

      const centerScrollLeftFor = (card) => {
        const maxLeft = Math.max(0, rail.scrollWidth - rail.clientWidth);
        const target = Math.round(cardCenterInRail(card) - (rail.clientWidth / 2));
        return Math.max(0, Math.min(maxLeft, target));
      };

      const getActiveIndex = (cards) => {
        if (!cards.length) return 0;
        const viewCenter = rail.scrollLeft + (rail.clientWidth / 2);
        let bestIdx = 0;
        let bestDist = Infinity;
        cards.forEach((c, i) => {
          const d = Math.abs(cardCenterInRail(c) - viewCenter);
          if (d < bestDist) { bestDist = d; bestIdx = i; }
        });
        return bestIdx;
      };

      const cancelSlide = () => {
        if (slideRaf) {
          cancelAnimationFrame(slideRaf);
          slideRaf = 0;
          rail.style.scrollSnapType = '';
        }
      };

      const smoothSlideTo = (targetLeft) => {
        cancelSlide();
        const startLeft = rail.scrollLeft;
        const delta = targetLeft - startLeft;
        if (Math.abs(delta) < 2) {
          rail.scrollLeft = targetLeft;
          renderFrame();
          return;
        }
        const duration = 440;
        const startTs = (typeof performance !== 'undefined' && performance.now) ? performance.now() : Date.now();
        rail.style.scrollSnapType = 'none';
        const step = (nowTs) => {
          const now = typeof nowTs === 'number' ? nowTs : ((typeof performance !== 'undefined' && performance.now) ? performance.now() : Date.now());
          const t = Math.min(1, Math.max(0, (now - startTs) / duration));
          const ease = 1 - Math.pow(1 - t, 3);
          rail.scrollLeft = startLeft + (delta * ease);
          renderFrame();
          if (t < 1 && !isInteracting) {
            slideRaf = requestAnimationFrame(step);
          } else {
            slideRaf = 0;
            if (!isInteracting) rail.scrollLeft = targetLeft;
            rail.style.scrollSnapType = '';
            renderFrame();
          }
        };
        slideRaf = requestAnimationFrame(step);
      };

      const clearStageFocus = () => {
        if (!stageActive) return;
        stageActive = false;
        Array.from(rail.children).forEach((el) => {
          el.classList.remove('m-rail-stage-item', 'is-stage-active');
          el.style.transform = '';
          el.style.opacity = '';
          el.style.zIndex = '';
        });
      };

      const applyStageFocus = (cards, activeIdx) => {
        if (prefersReduced || cards.length <= 1 || !isScrollable()) {
          clearStageFocus();
          return;
        }
        stageActive = true;
        const railW = Math.max(1, rail.clientWidth);
        const viewCenter = rail.scrollLeft + (railW / 2);
        const radius = Math.max(180, railW * 0.62);
        cards.forEach((c, i) => {
          if (!c.classList.contains('m-rail-stage-item')) c.classList.add('m-rail-stage-item');
          const normDist = Math.min(1, Math.abs(cardCenterInRail(c) - viewCenter) / radius);
          const focus = 1 - (normDist * normDist);
          const scale = 0.91 + (0.125 * focus);
          const liftY = 4 - (7 * focus);
          const opacity = 0.78 + (0.22 * focus);
          c.style.transform = 'translate3d(0,' + liftY.toFixed(2) + 'px,0) scale(' + scale.toFixed(4) + ')';
          c.style.opacity = opacity.toFixed(3);
          c.style.zIndex = i === activeIdx ? '3' : '1';
          c.classList.toggle('is-stage-active', i === activeIdx);
        });
      };

      const stopAuto = () => {
        cancelSlide();
        if (autoTimer) { clearInterval(autoTimer); autoTimer = null; }
        if (resumeTimer) { clearTimeout(resumeTimer); resumeTimer = null; }
      };

      const startAuto = () => {
        if (mode !== 'auto' || prefersReduced || !isVisible || isInteracting || !isScrollable()) return;
        if (autoTimer) return;
        autoTimer = setInterval(() => {
          if (document.hidden || isInteracting || !isVisible || !isScrollable()) return;
          const cards = getCards();
          if (cards.length <= 1) return;
          const cur = getActiveIndex(cards);
          const nextIdx = (cur + 1) % cards.length;
          const target = cards[nextIdx];
          if (target) smoothSlideTo(centerScrollLeftFor(target));
        }, 3800);
      };

      const scheduleResume = () => {
        if (mode !== 'auto' || prefersReduced) return;
        if (resumeTimer) clearTimeout(resumeTimer);
        resumeTimer = setTimeout(() => {
          isInteracting = false;
          startAuto();
        }, 4000);
      };

      const pauseOnInteract = () => {
        isInteracting = true;
        stopAuto();
      };

      const renderFrame = () => {
        const cards = getCards();
        const activeIdx = getActiveIndex(cards);
        applyStageFocus(cards, activeIdx);
        if (cards.length <= 1 || !isScrollable()) {
          if (dotsWrap.classList.contains('is-active')) {
            dotsWrap.classList.remove('is-active');
            dotsWrap.innerHTML = '';
            dotsWrap.dataset.count = '0';
          }
          return;
        }
        if (!dotsWrap.classList.contains('is-active')) dotsWrap.classList.add('is-active');
        const maxDots = Math.min(cards.length, 6);
        if (dotsWrap.dataset.count !== String(cards.length)) {
          dotsWrap.dataset.count = String(cards.length);
          dotsWrap.innerHTML = '';
          const stepNav = (dir) => {
            pauseOnInteract();
            isInteracting = false;
            const liveCards = getCards();
            if (liveCards.length <= 1) return;
            const cur = getActiveIndex(liveCards);
            const next = (cur + dir + liveCards.length) % liveCards.length;
            const target = liveCards[next];
            if (target) smoothSlideTo(centerScrollLeftFor(target));
            scheduleResume();
          };
          const prevBtn = document.createElement('button');
          prevBtn.type = 'button';
          prevBtn.className = 'm-rail-nav';
          prevBtn.setAttribute('aria-label', 'Previous');
          prevBtn.textContent = '‹';
          prevBtn.addEventListener('click', () => stepNav(-1));
          dotsWrap.appendChild(prevBtn);
          for (let i = 0; i < maxDots; i++) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'm-rail-dot';
            b.setAttribute('aria-label', 'Slide ' + (i + 1));
            b.dataset.idx = String(i);
            b.addEventListener('click', () => {
              pauseOnInteract();
              isInteracting = false;
              const liveCards = getCards();
              const target = liveCards[i];
              if (target) smoothSlideTo(centerScrollLeftFor(target));
              scheduleResume();
            });
            dotsWrap.appendChild(b);
          }
          const ctr = document.createElement('span');
          ctr.className = 'm-rail-counter';
          dotsWrap.appendChild(ctr);
          const nextBtn = document.createElement('button');
          nextBtn.type = 'button';
          nextBtn.className = 'm-rail-nav';
          nextBtn.setAttribute('aria-label', 'Next');
          nextBtn.textContent = '›';
          nextBtn.addEventListener('click', () => stepNav(1));
          dotsWrap.appendChild(nextBtn);
        }
        const activeDot = activeIdx % maxDots;
        dotsWrap.querySelectorAll('.m-rail-dot').forEach((d, idx) => {
          d.classList.toggle('active', idx === activeDot);
        });
        const ctrEl = dotsWrap.querySelector('.m-rail-counter');
        if (ctrEl) ctrEl.textContent = (activeIdx + 1) + ' / ' + cards.length;
      };

      renderers.set(rail, renderFrame);

      rail.addEventListener('touchstart', pauseOnInteract, { passive: true });
      rail.addEventListener('pointerdown', pauseOnInteract, { passive: true });
      rail.addEventListener('mouseenter', pauseOnInteract);
      rail.addEventListener('touchend', scheduleResume, { passive: true });
      rail.addEventListener('touchcancel', scheduleResume, { passive: true });
      rail.addEventListener('pointerup', scheduleResume, { passive: true });
      rail.addEventListener('mouseleave', scheduleResume);
      rail.addEventListener('wheel', () => { pauseOnInteract(); scheduleResume(); }, { passive: true });
      rail.addEventListener('scroll', () => {
        if (slideRaf) return;
        if (rafId) cancelAnimationFrame(rafId);
        rafId = requestAnimationFrame(renderFrame);
        if (isInteracting) scheduleResume();
      }, { passive: true });

      if (typeof IntersectionObserver !== 'undefined') {
        const io = new IntersectionObserver((entries) => {
          entries.forEach((ent) => {
            isVisible = ent.isIntersecting;
            if (isVisible) { renderFrame(); startAuto(); }
            else { stopAuto(); }
          });
        }, { threshold: 0.2 });
        io.observe(rail);
      } else {
        isVisible = true;
        renderFrame();
        startAuto();
      }

      window.addEventListener('resize', () => {
        renderFrame();
        if (!isScrollable()) stopAuto();
        else if (isVisible && !isInteracting) startAuto();
      }, { passive: true });

      renderFrame();
    });

    document.querySelectorAll('[data-souvenir-filter]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const svRail = document.getElementById('souvenirGrid');
        const fn = svRail && renderers.get(svRail);
        if (svRail && fn) {
          setTimeout(() => { svRail.scrollLeft = 0; fn(); }, 30);
        }
      });
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
  else run();
})();

(() => {
  const initYtFacades = () => {
    document.querySelectorAll('.yt-facade[data-yt-embed]').forEach((box) => {
      if (box.dataset.ytBound === '1') return;
      box.dataset.ytBound = '1';
      const activate = () => {
        const vid = (box.getAttribute('data-yt-embed') || '').replace(/[^a-zA-Z0-9_-]/g, '');
        if (!vid) return;
        const title = box.getAttribute('data-yt-title') || 'YouTube Video';
        const ifr = document.createElement('iframe');
        ifr.src = 'https://www.youtube-nocookie.com/embed/' + vid + '?autoplay=1&rel=0';
        ifr.title = title;
        ifr.loading = 'lazy';
        ifr.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
        ifr.allowFullscreen = true;
        box.innerHTML = '';
        box.appendChild(ifr);
      };
      const btn = box.querySelector('.yt-play-btn');
      if (btn) btn.addEventListener('click', activate);
      box.addEventListener('click', (e) => {
        if (e.target.closest('.yt-play-btn')) return;
        activate();
      });
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initYtFacades);
  else initYtFacades();
})();

(() => {
  const initLiveNearbyGps = () => {
    const sec = document.getElementById('wisataSekitarGps');
    const btn = document.getElementById('liveGpsTriggerBtn');
    const statusEl = document.getElementById('liveGpsStatus');
    const resWrap = document.getElementById('liveGpsResults');
    const grid = document.getElementById('liveGpsGrid');
    if (!sec || !btn || !statusEl || !resWrap || !grid) return;

    const isEn = (sec.getAttribute('data-lang') || 'id') === 'en';
    const radiusKm = Math.max(5, Math.min(30, parseInt(sec.getAttribute('data-gps-radius') || '15', 10) || 15));
    const radiusM = radiusKm * 1000;

    const haversineKm = (lat1, lon1, lat2, lon2) => {
      const toRad = (d) => (d * Math.PI) / 180;
      const R = 6371;
      const dLat = toRad(lat2 - lat1);
      const dLon = toRad(lon2 - lon1);
      const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
      return 2 * R * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    };

    const fmtKm = (km) => km < 1 ? Math.round(km * 1000) + ' m' : km.toFixed(km < 10 ? 1 : 0).replace('.', ',') + ' km';

    const sortVistDestinations = (uLat, uLon) => {
      const destGrid = document.getElementById('destGrid');
      if (!destGrid) return 0;
      const cards = Array.from(destGrid.querySelectorAll('.dest-card[data-lat][data-lon]'));
      if (!cards.length) return 0;
      const scored = cards.map((card) => {
        const lat = parseFloat(card.getAttribute('data-lat') || '0');
        const lon = parseFloat(card.getAttribute('data-lon') || '0');
        const km = haversineKm(uLat, uLon, lat, lon);
        return { card, km };
      }).sort((a, b) => a.km - b.km);

      scored.forEach(({ card, km }, idx) => {
        if (idx < 6) card.classList.remove('hidden', 'dest-hidden');
        destGrid.appendChild(card);
        const media = card.querySelector('.dest-media');
        if (media) {
          let b = media.querySelector('.dest-gps-badge');
          if (!b) {
            b = document.createElement('span');
            b.className = 'dest-gps-badge';
            media.appendChild(b);
          }
          b.textContent = (isEn ? '±' : '±') + fmtKm(km) + (isEn ? ' away' : ' dari posisimu');
        }
      });
      return scored.length;
    };

    const tagCategory = (tags) => {
      if (tags.natural === 'beach') return isEn ? 'Beach' : 'Pantai';
      if (tags.natural === 'waterfall') return isEn ? 'Waterfall' : 'Air Terjun';
      if (tags.natural === 'peak') return isEn ? 'Peak / Hill' : 'Bukit / Puncak';
      if (tags.tourism === 'museum' || tags.tourism === 'gallery') return isEn ? 'Museum & Art' : 'Museum & Seni';
      if (tags.tourism === 'viewpoint') return isEn ? 'Viewpoint' : 'Gardu Pandang';
      if (tags.tourism === 'theme_park' || tags.tourism === 'zoo') return isEn ? 'Family Park' : 'Taman Rekreasi';
      if (tags.historic) return isEn ? 'Heritage' : 'Sejarah & Budaya';
      if (tags.leisure === 'nature_reserve' || tags.leisure === 'park') return isEn ? 'Nature Park' : 'Taman & Alam';
      return isEn ? 'Attraction' : 'Wisata Lokal';
    };

    const escapeHtml = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const fetchOverpassSpots = async (uLat, uLon) => {
      const q = '[out:json][timeout:10];('
        + 'nwr["tourism"~"^(attraction|viewpoint|museum|theme_park|zoo|gallery)$"]["name"](around:' + radiusM + ',' + uLat + ',' + uLon + ');'
        + 'nwr["natural"~"^(beach|waterfall|peak|hot_spring)$"]["name"](around:' + radiusM + ',' + uLat + ',' + uLon + ');'
        + 'nwr["historic"~"^(monument|castle|archaeological_site|memorial)$"]["name"](around:' + radiusM + ',' + uLat + ',' + uLon + ');'
        + ');out center 30;';
      const ctrl = new AbortController();
      const timer = setTimeout(() => ctrl.abort(), 9500);
      try {
        const resp = await fetch('https://overpass-api.de/api/interpreter', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
          body: 'data=' + encodeURIComponent(q),
          signal: ctrl.signal
        });
        clearTimeout(timer);
        if (!resp.ok) return [];
        const data = await resp.json();
        const els = Array.isArray(data && data.elements) ? data.elements : [];
        const seen = new Set();
        const items = [];
        for (const el of els) {
          const tags = el.tags || {};
          const name = (tags.name || '').trim();
          if (!name || name.length < 3) continue;
          const key = name.toLowerCase();
          if (seen.has(key)) continue;
          const lat = el.lat ?? (el.center && el.center.lat);
          const lon = el.lon ?? (el.center && el.center.lon);
          if (typeof lat !== 'number' || typeof lon !== 'number') continue;
          seen.add(key);
          const km = haversineKm(uLat, uLon, lat, lon);
          items.push({ name, lat, lon, km, cat: tagCategory(tags) });
        }
        items.sort((a, b) => a.km - b.km);
        return items.slice(0, 8);
      } catch (_) {
        clearTimeout(timer);
        return [];
      }
    };

    btn.addEventListener('click', () => {
      if (!navigator.geolocation) {
        statusEl.textContent = isEn ? 'Your browser does not support GPS location.' : 'Browser di perangkat ini belum mendukung lokasi GPS.';
        return;
      }
      btn.disabled = true;
      statusEl.textContent = isEn ? 'Reading your GPS position (stays private in browser)...' : 'Membaca posisi GPS ponselmu (diproses di browser saja)...';
      navigator.geolocation.getCurrentPosition(
        async (pos) => {
          const uLat = pos.coords.latitude;
          const uLon = pos.coords.longitude;
          const sortedCount = sortVistDestinations(uLat, uLon);
        if (typeof window.vistApplyPartnerGeo === "function") window.vistApplyPartnerGeo(uLat, uLon);
          statusEl.textContent = isEn
            ? 'Sorted ' + sortedCount + ' VIST destinations by distance. Scanning nearby spots within ' + radiusKm + ' km...'
            : sortedCount + ' destinasi VIST sudah diurutkan dari yang terdekat. Memindai wisata sekitar radius ' + radiusKm + ' km...';

          const spots = await fetchOverpassSpots(uLat, uLon);
          btn.disabled = false;
          if (!spots.length) {
            resWrap.classList.add('hidden');
            statusEl.textContent = isEn
              ? 'VIST destinations below are now sorted nearest to you! No extra OpenStreetMap spots responded within ' + radiusKm + ' km right now.'
              : 'Daftar destinasi VIST di bawah sudah diurutkan dari yang paling dekat dengan posisimu. Belum ada titik tambahan dari OpenStreetMap dalam radius ' + radiusKm + ' km saat ini.';
            return;
          }

          grid.innerHTML = spots.map((sp) => {
            const estMin = Math.max(3, Math.round((sp.km / 32) * 60));
            const gmaps = 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(sp.lat + ',' + sp.lon);
            const osm = 'https://www.openstreetmap.org/?mlat=' + encodeURIComponent(sp.lat) + '&mlon=' + encodeURIComponent(sp.lon) + '#map=15/' + encodeURIComponent(sp.lat) + '/' + encodeURIComponent(sp.lon);
            return '<article class="gps-spot-card">'
              + '<div>'
              + '<div class="gps-spot-top"><span class="gps-cat-pill">' + escapeHtml(sp.cat) + '</span><span class="gps-dist-pill">' + escapeHtml(fmtKm(sp.km)) + '</span></div>'
              + '<h4 class="gps-spot-title">' + escapeHtml(sp.name) + '</h4>'
              + '<p class="gps-spot-meta">' + (isEn ? '~' + estMin + ' min drive from your position' : 'Sekitar ±' + estMin + ' menit berkendara dari posisimu') + '</p>'
              + '</div>'
              + '<div class="gps-spot-actions">'
              + '<a class="btn btn-sm btn-primary" href="' + gmaps + '" target="_blank" rel="noopener noreferrer">' + (isEn ? 'Directions' : 'Rute Maps') + '</a>'
              + '<a class="btn btn-sm" href="' + osm + '" target="_blank" rel="noopener noreferrer">' + (isEn ? 'OSM Map' : 'Peta OSM') + '</a>'
              + '</div>'
              + '</article>';
          }).join('');
          resWrap.classList.remove('hidden');
          statusEl.textContent = isEn
            ? 'Found ' + spots.length + ' nearby spots within ' + radiusKm + ' km, and VIST destinations below are now sorted by distance.'
            : 'Ditemukan ' + spots.length + ' titik wisata nyata dalam radius ' + radiusKm + ' km, dan destinasi VIST di bawah sudah diurutkan dari yang terdekat.';
        },
        (err) => {
          btn.disabled = false;
          if (err && err.code === 1) {
            statusEl.textContent = isEn
              ? 'Location permission was declined. You can still browse all destinations below.'
              : 'Izin lokasi belum diberikan. Kamu tetap bisa menjelajahi semua destinasi di bawah secara manual.';
          } else {
            statusEl.textContent = isEn
              ? 'Could not get a GPS lock right now. Please check device location and try again.'
              : 'Sinyal GPS belum terbaca. Pastikan lokasi HP aktif lalu coba tekan tombol lagi.';
          }
        },
        { enableHighAccuracy: true, timeout: 12000, maximumAge: 180000 }
      );
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initLiveNearbyGps);
  else initLiveNearbyGps();
})();

(() => {
  const initCardInteractions = () => {
    const bars = Array.from(document.querySelectorAll('.card-interact-bar[data-interact-key]'));
    if (!bars.length) return;

    const getCsrfToken = () => {
      const m = document.querySelector('meta[name="csrf-token"]');
      if (m && m.getAttribute('content')) return m.getAttribute('content');
      const inp = document.querySelector('input[name="csrf_token"]');
      return (inp && inp.value) ? inp.value : '';
    };
    const csrfToken = getCsrfToken();
    const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const barMap = new Map();
    bars.forEach((bar) => {
      const k = bar.getAttribute('data-interact-key') || '';
      if (k) barMap.set(k, bar);
    });

    // Load live summary counts in 1 lightweight GET
    const keysParam = Array.from(barMap.keys()).slice(0, 60).join(',');
    if (keysParam) {
      fetch('/api_interactions.php?action=summary&keys=' + encodeURIComponent(keysParam), { credentials: 'same-origin' })
        .then((r) => r.ok ? r.json() : null)
        .then((d) => {
          if (!d || !d.ok || !d.items) return;
          Object.entries(d.items).forEach(([k, info]) => {
            const bar = barMap.get(k);
            if (!bar) return;
            const lBtn = bar.querySelector('[data-ci-like]');
            const lCnt = bar.querySelector('[data-ci-likes]');
            const cCnt = bar.querySelector('[data-ci-comments]');
            if (lCnt) lCnt.textContent = String(info.likes || 0);
            if (cCnt) cCnt.textContent = String(info.comments || 0);
            if (lBtn) {
              lBtn.classList.toggle('is-liked', Boolean(info.liked));
              lBtn.setAttribute('aria-pressed', info.liked ? 'true' : 'false');
            }
          });
        })
        .catch(() => {});
    }

    // Comment Modal refs
    const MAX_COMMENT_CHARS = 160;
    const modal = document.getElementById('vistCommentModal');
    const mTitle = document.getElementById('vcmTitle');
    const mClose = document.getElementById('vcmClose');
    const mList = document.getElementById('vcmList');
    const mPager = document.getElementById('vcmPager');
    const mPrev = document.getElementById('vcmPrevBtn');
    const mNext = document.getElementById('vcmNextBtn');
    const mPageInfo = document.getElementById('vcmPageInfo');
    const mGate = document.getElementById('vcmGateBox');
    const mAgree = document.getElementById('vcmTermsAgree');
    const mForm = document.getElementById('vcmForm');
    const mKey = document.getElementById('vcmCardKey');
    const mMode = document.getElementById('vcmMode');
    const mNameWrap = document.getElementById('vcmNameWrap');
    const mName = document.getElementById('vcmAuthorName');
    const mBody = document.getElementById('vcmBody');
    const mCharCount = document.getElementById('vcmCharCount');
    const mStatus = document.getElementById('vcmStatus');
    const mSubmit = document.getElementById('vcmSubmitBtn');

    let currentMine = null;
    let currentCardKey = '';
    let currentPage = 1;
    let totalPages = 1;

    const updateCharCount = () => {
      if (!mCharCount || !mBody) return;
      const len = mBody.value.length;
      mCharCount.textContent = len + ' / ' + MAX_COMMENT_CHARS;
      mCharCount.classList.toggle('is-limit', len >= MAX_COMMENT_CHARS - 10);
    };
    if (mBody) {
      mBody.addEventListener('input', updateCharCount);
    }

    const setStatus = (msg, kind) => {
      if (!mStatus) return;
      mStatus.textContent = msg || '';
      mStatus.className = 'vcm-status' + (kind === 'err' ? ' is-err' : (kind === 'ok' ? ' is-ok' : ''));
    };

    const closeModal = () => {
      if (!modal) return;
      modal.classList.add('hidden');
      setStatus('', '');
    };
    if (mClose) mClose.addEventListener('click', closeModal);
    if (modal) {
      modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
      document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeModal(); });
    }

    if (mAgree && mForm) {
      mAgree.addEventListener('change', () => {
        if (mAgree.checked) mForm.classList.remove('hidden');
        else mForm.classList.add('hidden');
      });
    }

    const openEditForm = () => {
      if (!currentMine || !currentMine.can_edit) return;
      if (mMode) mMode.value = 'edit';
      if (mNameWrap) mNameWrap.classList.add('hidden');
      if (mBody) mBody.value = (currentMine.body || '').slice(0, MAX_COMMENT_CHARS);
      updateCharCount();
      if (mSubmit) mSubmit.textContent = 'Simpan Edit (1/1)';
      if (mForm) mForm.classList.remove('hidden');
      setStatus('Batas edit hanya 1 kali (maks. 160 karakter). Segala tautan otomatis dihapus.', '');
      if (mBody) mBody.focus();
    };

    const renderComments = (cardKey, comments, mine, pagination) => {
      currentMine = mine || null;
      const pg = pagination || { page: 1, per_page: 5, total: comments.length, total_pages: 1, has_prev: false, has_next: false };
      currentPage = pg.page || 1;
      totalPages = pg.total_pages || 1;
      const visible = (comments || []).slice(0, 5);

      const bar = barMap.get(cardKey);
      if (bar) {
        const cCnt = bar.querySelector('[data-ci-comments]');
        if (cCnt) cCnt.textContent = String(pg.total || 0);
      }
      if (!mList) return;
      if (!visible.length) {
        mList.innerHTML = '<p style="margin:4px 0;font-size:.82rem;color:var(--muted);">Belum ada komentar. Jadilah yang pertama menulis komentar sopan (maks. 160 karakter).</p>';
      } else {
        const mineVisible = visible.some((c) => Boolean(c.is_mine));
        const offPageEdit = (currentMine && currentMine.can_edit && !mineVisible)
          ? '<div class="vcm-offpage-edit"><button type="button" class="btn btn-sm" data-vcm-edit-mine>Edit Komentar Kamu (Sisa 1×)</button></div>'
          : '';
        mList.innerHTML = offPageEdit + visible.map((c) => {
          const editBadge = c.edit_count >= 1
            ? '<span class="vcm-edit-badge">Sudah diedit (1/1)</span>'
            : (c.can_edit ? '<button type="button" class="btn btn-sm" data-vcm-edit-mine style="margin-top:6px;">Edit Komentar (Sisa 1×)</button>' : '');
          return '<div class="vcm-item">'
            + '<div class="vcm-item-head"><strong>' + esc(c.author_name) + (c.is_mine ? ' (Kamu)' : '') + '</strong><small>' + esc(c.created_at.slice(0, 16)) + '</small></div>'
            + '<p class="vcm-item-body">' + esc(c.body) + '</p>'
            + editBadge
            + '</div>';
        }).join('');
      }

      if (mPager) {
        if ((pg.total || 0) > 0) {
          mPager.classList.remove('hidden');
          if (mPageInfo) mPageInfo.textContent = 'Hal ' + currentPage + ' / ' + totalPages + ' (' + (pg.total || 0) + ')';
          if (mPrev) mPrev.disabled = !pg.has_prev;
          if (mNext) mNext.disabled = !pg.has_next;
        } else {
          mPager.classList.add('hidden');
        }
      }

      if (currentMine) {
        if (mGate) mGate.classList.add('hidden');
        if (mForm) mForm.classList.add('hidden');
        const editBtn = mList.querySelector('[data-vcm-edit-mine]');
        if (editBtn) {
          editBtn.addEventListener('click', openEditForm);
        }
      } else {
        if (mMode) mMode.value = 'add';
        if (mNameWrap) mNameWrap.classList.remove('hidden');
        if (mBody) mBody.value = '';
        updateCharCount();
        if (mSubmit) mSubmit.textContent = 'Kirim Komentar';
        if (mGate) mGate.classList.remove('hidden');
        if (mAgree) mAgree.checked = false;
        if (mForm) mForm.classList.add('hidden');
      }
    };

    const loadCommentsPage = async (cardKey, page) => {
      if (!mList) return;
      const targetPage = Math.max(1, Number(page) || 1);
      if (mPrev) mPrev.disabled = true;
      if (mNext) mNext.disabled = true;
      mList.innerHTML = '<p style="margin:4px 0;font-size:.82rem;color:var(--muted);">Memuat komentar...</p>';
      try {
        const r = await fetch('/api_interactions.php?action=comments&card_key=' + encodeURIComponent(cardKey) + '&page=' + targetPage, { credentials: 'same-origin' });
        const d = await r.json();
        if (d && d.ok) renderComments(cardKey, d.comments || [], d.mine || null, d.pagination || null);
        else setStatus((d && d.error) || 'Gagal memuat komentar.', 'err');
      } catch (_) {
        setStatus('Koneksi bermasalah saat memuat komentar.', 'err');
      }
    };

    if (mPrev) {
      mPrev.addEventListener('click', () => {
        if (currentCardKey && currentPage > 1) loadCommentsPage(currentCardKey, currentPage - 1);
      });
    }
    if (mNext) {
      mNext.addEventListener('click', () => {
        if (currentCardKey && currentPage < totalPages) loadCommentsPage(currentCardKey, currentPage + 1);
      });
    }

    const openComments = async (cardKey, title) => {
      if (!modal) return;
      currentCardKey = cardKey;
      currentPage = 1;
      if (mTitle) mTitle.textContent = title || 'Komentar Pengunjung';
      if (mKey) mKey.value = cardKey;
      if (mPager) mPager.classList.add('hidden');
      setStatus('', '');
      updateCharCount();
      modal.classList.remove('hidden');
      await loadCommentsPage(cardKey, 1);
    };

    if (mForm) {
      mForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const cardKey = mKey ? mKey.value : '';
        const mode = mMode ? mMode.value : 'add';
        const body = mBody ? mBody.value.trim() : '';
        if (mode === 'add' && (!mAgree || !mAgree.checked)) {
          setStatus('Wajib mencentang persetujuan Syarat & Ketentuan terlebih dahulu.', 'err');
          return;
        }
        if (body.length < 3) {
          setStatus('Komentar minimal 3 karakter.', 'err');
          return;
        }
        if (body.length > MAX_COMMENT_CHARS) {
          setStatus('Komentar maksimal ' + MAX_COMMENT_CHARS + ' karakter.', 'err');
          return;
        }
        if (mSubmit) mSubmit.disabled = true;
        setStatus('Mengirim komentar...', '');
        try {
          const r = await fetch('/api_interactions.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify({
              action: mode === 'edit' ? 'edit_comment' : 'add_comment',
              card_key: cardKey,
              author_name: mName ? mName.value.trim() : '',
              body,
              terms_accepted: mode === 'add' ? Boolean(mAgree && mAgree.checked) : true
            })
          });
          const d = await r.json();
          if (mSubmit) mSubmit.disabled = false;
          if (!d || !d.ok) {
            setStatus((d && d.error) || 'Komentar ditolak.', 'err');
            if (d && d.banned && mForm) mForm.classList.add('hidden');
            return;
          }
          setStatus(d.notice || 'Berhasil disimpan.', 'ok');
          await loadCommentsPage(cardKey, 1);
        } catch (_) {
          if (mSubmit) mSubmit.disabled = false;
          setStatus('Gagal mengirim komentar. Coba beberapa saat lagi.', 'err');
        }
      });
    }

    const syncAllBarsForKey = (k, info) => {
      document.querySelectorAll('.card-interact-bar[data-interact-key]').forEach((b) => {
        if (b.getAttribute('data-interact-key') !== k) return;
        const lBtn = b.querySelector('[data-ci-like]');
        const lCnt = b.querySelector('[data-ci-likes]');
        const cCnt = b.querySelector('[data-ci-comments]');
        if (typeof info.likes === 'number' && lCnt) lCnt.textContent = String(info.likes);
        if (typeof info.comments === 'number' && cCnt) cCnt.textContent = String(info.comments);
        if (typeof info.liked === 'boolean' && lBtn) {
          lBtn.classList.toggle('is-liked', info.liked);
          lBtn.setAttribute('aria-pressed', info.liked ? 'true' : 'false');
        }
      });
    };

    document.addEventListener('click', async (ev) => {
      const likeBtn = ev.target.closest('[data-ci-like]');
      if (likeBtn) {
        ev.preventDefault();
        const bar = likeBtn.closest('.card-interact-bar[data-interact-key]');
        const cardKey = bar ? (bar.getAttribute('data-interact-key') || '') : '';
        if (!cardKey || likeBtn.disabled) return;
        likeBtn.disabled = true;
        try {
          const r = await fetch('/api_interactions.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrfToken() },
            body: JSON.stringify({ action: 'toggle_like', card_key: cardKey })
          });
          const d = await r.json();
          if (d && d.ok) {
            syncAllBarsForKey(cardKey, { likes: Number(d.likes || 0), liked: Boolean(d.liked) });
            if (typeof showToast === 'function') showToast(d.liked ? uiTxt('Disukai ♥', 'Liked ♥') : uiTxt('Suka dibatalkan.', 'Like removed.'));
          } else if (d && d.error && typeof showToast === 'function') {
            showToast(d.error);
          }
        } catch (_) {
          if (typeof showToast === 'function') showToast(uiTxt('Gagal terhubung. Coba lagi.', 'Connection error. Try again.'));
        }
        likeBtn.disabled = false;
        return;
      }

      const comBtn = ev.target.closest('[data-ci-comment]');
      if (comBtn) {
        ev.preventDefault();
        const bar = comBtn.closest('.card-interact-bar[data-interact-key]');
        const cardKey = bar ? (bar.getAttribute('data-interact-key') || '') : '';
        const title = bar ? (bar.getAttribute('data-interact-title') || 'VIST') : 'VIST';
        if (cardKey) openComments(cardKey, title);
        return;
      }

      const shareBtn = ev.target.closest('[data-ci-share]');
      if (shareBtn) {
        ev.preventDefault();
        const bar = shareBtn.closest('.card-interact-bar[data-interact-key]');
        const cardKey = bar ? (bar.getAttribute('data-interact-key') || '') : '';
        const title = bar ? (bar.getAttribute('data-interact-title') || 'VIST') : 'VIST';
        const relUrl = bar ? (bar.getAttribute('data-interact-url') || '/') : '/';
        let fullUrl = window.location.href;
        try { fullUrl = new URL(relUrl, window.location.origin).href; } catch (_) {}
        if (cardKey) {
          fetch('/api_interactions.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrfToken() },
            body: JSON.stringify({ action: 'track_share', card_key: cardKey })
          }).catch(() => {});
        }
        if (navigator.share) {
          try {
            await navigator.share({ title: title + ' - VIST', text: 'Lihat ' + title + ' di VIST:', url: fullUrl });
            return;
          } catch (_) {}
        }
        let copied = false;
        try {
          if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(fullUrl);
            copied = true;
          }
        } catch (_) {}
        if (!copied) {
          try {
            const ta = document.createElement('textarea');
            ta.value = fullUrl;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            copied = document.execCommand('copy');
            document.body.removeChild(ta);
          } catch (_) {}
        }
        const sp = shareBtn.querySelector('span');
        if (copied) {
          if (typeof showToast === 'function') showToast(uiTxt('Tautan disalin.', 'Link copied.'));
          if (sp) {
            const prev = sp.textContent;
            sp.textContent = 'Tersalin ✓';
            setTimeout(() => { sp.textContent = prev; }, 1800);
          }
        } else {
          window.prompt('Salin tautan:', fullUrl);
        }
        return;
      }

      const cardLink = ev.target.closest('.dest-card a[href], .pancoh-spotlight-grid a[href], .card a[href], .auto-spot-card a[href]');
      if (cardLink) {
        const hostCard = cardLink.closest('.dest-card, .pancoh-spotlight-grid, .card, .auto-spot-card');
        const bar = hostCard ? hostCard.querySelector('.card-interact-bar[data-interact-key]') : null;
        const cardKey = bar ? (bar.getAttribute('data-interact-key') || '') : '';
        if (cardKey) {
          fetch('/api_interactions.php', {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrfToken() },
            body: JSON.stringify({ action: 'track_view', card_key: cardKey })
          }).catch(() => {});
        }
      }
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initCardInteractions);
  else initCardInteractions();
})();

(function () {
  const initVistBot = () => {
    const wrap = document.getElementById('vistBotWrap');
    const fab = document.getElementById('vistBotFab');
    const panel = document.getElementById('vistBotPanel');
    const closeBtn = document.getElementById('vistBotClose');
    const msgs = document.getElementById('vistBotMessages');
    const form = document.getElementById('vistBotForm');
    const input = document.getElementById('vistBotInput');
    const sendBtn = document.getElementById('vistBotSend');
    if (!wrap || !fab || !panel || !msgs || !form || !input) return;

    const lang = wrap.getAttribute('data-lang') === 'en' ? 'en' : 'id';
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const csrfToken = (csrfMeta && csrfMeta.getAttribute('content')) || (csrfInput && csrfInput.value) || '';
    const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const setOpen = (open) => {
      panel.classList.toggle('hidden', !open);
      fab.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) {
        setTimeout(() => { input.focus(); }, 60);
      }
    };

    fab.addEventListener('click', () => {
      setOpen(panel.classList.contains('hidden'));
    });
    if (closeBtn) {
      closeBtn.addEventListener('click', () => setOpen(false));
    }
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !panel.classList.contains('hidden')) setOpen(false);
    });

    const appendBubble = (text, kind, links) => {
      const div = document.createElement('div');
      div.className = 'vist-bot-msg ' + (kind === 'user' ? 'is-user' : (kind === 'err' ? 'is-err' : 'is-bot'));
      let html = '<p>' + esc(text) + '</p>';
      if (Array.isArray(links) && links.length) {
        const safeLinks = links.filter((l) => l && typeof l.url === 'string' && (l.url.startsWith('/') || l.url.startsWith('#')));
        if (safeLinks.length) {
          html += '<div class="vist-bot-links">' + safeLinks.map((l) => '<a class="vist-bot-link" href="' + esc(l.url) + '">' + esc(l.label) + '</a>').join('') + '</div>';
        }
      }
      div.innerHTML = html;
      msgs.appendChild(div);
      msgs.scrollTop = msgs.scrollHeight;
      return div;
    };

    const askQuestion = async (rawQ) => {
      const q = String(rawQ || '').trim();
      if (q.length < 2) return;
      appendBubble(q, 'user', []);
      input.value = '';
      if (sendBtn) sendBtn.disabled = true;
      const loadingEl = appendBubble(lang === 'en' ? 'Checking...' : 'Sebentar ya...', 'bot', []);
      try {
        const r = await fetch('/api_bot.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
          body: JSON.stringify({ question: q, lang })
        });
        const d = await r.json();
        loadingEl.remove();
        if (sendBtn) sendBtn.disabled = false;
        if (d && d.ok && d.reply) {
          appendBubble(d.reply, 'bot', d.links || []);
        } else {
          appendBubble((d && d.error) || (lang === 'en' ? 'Sorry, could not answer right now.' : 'Maaf, belum bisa menjawab saat ini.'), 'err', []);
        }
      } catch (_) {
        loadingEl.remove();
        if (sendBtn) sendBtn.disabled = false;
        appendBubble(lang === 'en' ? 'Connection issue. Please try again.' : 'Koneksi terganggu. Coba lagi sebentar ya.', 'err', []);
      }
    };

    form.addEventListener('submit', (e) => {
      e.preventDefault();
      askQuestion(input.value);
    });

    wrap.querySelectorAll('[data-bot-q]').forEach((chip) => {
      chip.addEventListener('click', () => {
        askQuestion(chip.getAttribute('data-bot-q') || '');
      });
    });

    msgs.addEventListener('click', (e) => {
      const a = e.target && e.target.closest ? e.target.closest('a.vist-bot-link') : null;
      if (a && (a.getAttribute('href') || '').startsWith('#')) {
        setOpen(false);
      }
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initVistBot);
  else initVistBot();

  /* Filter Bar & Media Viewer */
  function initProductPtz() {
    const stages = Array.from(document.querySelectorAll('[data-ptz-stage="1"]'));
    if (!stages.length) return;

    let modal = null;
    let modalImg = null;
    let modalStage = null;
    let modalResetBtn = null;
    let modalCtrl = null;

    function bindPtz(stage, img, resetBtn, btnIn, btnOut, btnFull, isModal) {
      let scale = 1;
      let tx = 0;
      let ty = 0;
      let dragging = false;
      let startX = 0;
      let startY = 0;
      let lastTap = 0;
      let pinchStartDist = 0;
      let pinchStartScale = 1;

      function clampPan() {
        const rect = stage.getBoundingClientRect();
        const maxX = Math.max(0, (rect.width * (scale - 1)) / 2);
        const maxY = Math.max(0, (rect.height * (scale - 1)) / 2);
        tx = Math.max(-maxX, Math.min(maxX, tx));
        ty = Math.max(-maxY, Math.min(maxY, ty));
      }

      function apply() {
        if (scale <= 1.01) {
          scale = 1;
          tx = 0;
          ty = 0;
          stage.classList.remove('is-zoomed');
        } else {
          clampPan();
          stage.classList.add('is-zoomed');
        }
        img.style.transform = 'translate3d(' + tx.toFixed(1) + 'px,' + ty.toFixed(1) + 'px,0) scale(' + scale.toFixed(2) + ')';
        if (resetBtn) resetBtn.textContent = scale === 1 ? '1×' : scale.toFixed(1).replace('.0', '') + '×';
      }

      function zoomTo(nextScale) {
        scale = Math.max(1, Math.min(4, nextScale));
        apply();
      }

      if (btnIn) btnIn.addEventListener('click', (e) => { e.stopPropagation(); zoomTo(scale + 0.6); });
      if (btnOut) btnOut.addEventListener('click', (e) => { e.stopPropagation(); zoomTo(scale - 0.6); });
      if (resetBtn) resetBtn.addEventListener('click', (e) => { e.stopPropagation(); zoomTo(1); });
      if (btnFull && !isModal) {
        btnFull.addEventListener('click', (e) => {
          e.stopPropagation();
          openModal(img.currentSrc || img.src, img.alt || '');
        });
      }

      stage.addEventListener('dblclick', (e) => {
        if (e.target.closest('.ptz-controls')) return;
        e.preventDefault();
        zoomTo(scale > 1.2 ? 1 : 2.2);
      });

      stage.addEventListener('wheel', (e) => {
        if (!e.ctrlKey && scale === 1 && !isModal) return;
        e.preventDefault();
        const delta = e.deltaY < 0 ? 0.35 : -0.35;
        zoomTo(scale + delta);
      }, { passive: false });

      stage.addEventListener('mousedown', (e) => {
        if (e.target.closest('.ptz-controls') || scale <= 1) return;
        dragging = true;
        stage.classList.add('is-dragging');
        startX = e.clientX - tx;
        startY = e.clientY - ty;
        e.preventDefault();
      });
      window.addEventListener('mousemove', (e) => {
        if (!dragging) return;
        tx = e.clientX - startX;
        ty = e.clientY - startY;
        apply();
      });
      window.addEventListener('mouseup', () => {
        if (!dragging) return;
        dragging = false;
        stage.classList.remove('is-dragging');
      });

      stage.addEventListener('touchstart', (e) => {
        if (e.target.closest('.ptz-controls')) return;
        if (e.touches.length === 2) {
          dragging = false;
          const dx = e.touches[0].clientX - e.touches[1].clientX;
          const dy = e.touches[0].clientY - e.touches[1].clientY;
          pinchStartDist = Math.hypot(dx, dy) || 1;
          pinchStartScale = scale;
          stage.classList.add('is-dragging');
        } else if (e.touches.length === 1) {
          const now = Date.now();
          if (now - lastTap < 280) {
            e.preventDefault();
            zoomTo(scale > 1.2 ? 1 : 2.2);
            lastTap = 0;
            return;
          }
          lastTap = now;
          if (scale > 1) {
            dragging = true;
            stage.classList.add('is-dragging');
            startX = e.touches[0].clientX - tx;
            startY = e.touches[0].clientY - ty;
          }
        }
      }, { passive: false });

      stage.addEventListener('touchmove', (e) => {
        if (e.touches.length === 2 && pinchStartDist > 0) {
          e.preventDefault();
          const dx = e.touches[0].clientX - e.touches[1].clientX;
          const dy = e.touches[0].clientY - e.touches[1].clientY;
          const dist = Math.hypot(dx, dy);
          zoomTo(pinchStartScale * (dist / pinchStartDist));
        } else if (e.touches.length === 1 && dragging && scale > 1) {
          e.preventDefault();
          tx = e.touches[0].clientX - startX;
          ty = e.touches[0].clientY - startY;
          apply();
        }
      }, { passive: false });

      stage.addEventListener('touchend', () => {
        dragging = false;
        pinchStartDist = 0;
        stage.classList.remove('is-dragging');
      });

      return { reset: () => zoomTo(1) };
    }

    function openModal(src, alt) {
      if (!modal) {
        modal = document.createElement('div');
        modal.className = 'ptz-modal hidden';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.innerHTML =
          '<div class="ptz-modal-bar">' +
            '<div class="ptz-controls" style="position:static;">' +
              '<button type="button" class="ptz-btn" data-m-out aria-label="Perkecil">−</button>' +
              '<button type="button" class="ptz-btn ptz-reset" data-m-reset aria-label="Ukuran normal">1×</button>' +
              '<button type="button" class="ptz-btn" data-m-in aria-label="Perbesar">+</button>' +
            '</div>' +
            '<button type="button" class="ptz-modal-close" data-m-close aria-label="Tutup">×</button>' +
          '</div>' +
          '<div class="ptz-modal-stage ptz-stage">' +
            '<img class="ptz-img" alt="" draggable="false">' +
          '</div>';
        document.body.appendChild(modal);
        modalStage = modal.querySelector('.ptz-modal-stage');
        modalImg = modal.querySelector('.ptz-img');
        modalResetBtn = modal.querySelector('[data-m-reset]');
        modalCtrl = bindPtz(modalStage, modalImg, modalResetBtn, modal.querySelector('[data-m-in]'), modal.querySelector('[data-m-out]'), null, true);
        const closeModal = () => {
          modal.classList.add('hidden');
          document.body.style.overflow = '';
          if (modalCtrl) modalCtrl.reset();
        };
        modal.querySelector('[data-m-close]').addEventListener('click', closeModal);
        modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeModal(); });
      }
      modalImg.src = src;
      modalImg.alt = alt;
      if (modalCtrl) modalCtrl.reset();
      modal.classList.remove('hidden');
      document.body.style.overflow = 'hidden';
    }

    stages.forEach((stage) => {
      const img = stage.querySelector('.ptz-img');
      if (!img) return;
      bindPtz(
        stage,
        img,
        stage.querySelector('[data-ptz-reset]'),
        stage.querySelector('[data-ptz-in]'),
        stage.querySelector('[data-ptz-out]'),
        stage.querySelector('[data-ptz-full]'),
        false
      );
    });
  }
  initProductPtz();


  /* Layout & Theme Utilities */
  document.querySelectorAll('.lf-price-form').forEach((form) => {
    form.addEventListener('submit', () => {
      form.querySelectorAll('input[name="min_price"], input[name="max_price"]').forEach((inp) => {
        const val = parseInt(String(inp.value || '').replace(/[^0-9]/g, ''), 10);
        if (!val || val <= 0) {
          inp.disabled = true;
        } else {
          inp.value = String(val);
        }
      });
    });
  });

})();

(() => {
  const mModal = document.getElementById('monetizeModal');
  if (!mModal) return;
  const closeBtn = document.getElementById('closeMonetizeModal');
  const openModal = () => {
    mModal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    if (closeBtn) closeBtn.focus();
  };
  const closeModal = () => {
    mModal.classList.add('hidden');
    document.body.style.overflow = '';
  };
  document.addEventListener('click', (ev) => {
    const trigger = ev.target && ev.target.closest ? ev.target.closest('[data-open-monetize-modal]') : null;
    if (!trigger) return;
    ev.preventDefault();
    openModal();
  });
  if (closeBtn) closeBtn.addEventListener('click', closeModal);
  mModal.addEventListener('click', (ev) => {
    if (ev.target === mModal) closeModal();
  });
  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape' && !mModal.classList.contains('hidden')) closeModal();
  });
  if (window.location.hash === '#pasangIklanSorotan') {
    openModal();
  }
})();

(() => {
  document.addEventListener('click', (ev) => {
    const facade = ev.target && ev.target.closest ? ev.target.closest('.yt-facade[data-yt-id]') : null;
    if (!facade || facade.dataset.ytLoaded === '1') return;
    const vid = (facade.dataset.ytId || '').replace(/[^A-Za-z0-9_\-]/g, '');
    if (vid.length !== 11) return;
    facade.dataset.ytLoaded = '1';
    const iframe = document.createElement('iframe');
    iframe.src = 'https://www.youtube-nocookie.com/embed/' + vid + '?autoplay=1&rel=0';
    iframe.title = facade.dataset.ytTitle || 'Video Tur Properti';
    iframe.loading = 'lazy';
    iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
    iframe.allowFullscreen = true;
    iframe.className = 'yt-iframe';
    facade.innerHTML = '';
    facade.appendChild(iframe);
  });
})();

(function initProKosSuite() {
  function fmtRp(n) {
    return 'Rp ' + Math.max(0, Math.round(Number(n) || 0)).toLocaleString('id-ID');
  }

  var calcBox = document.querySelector('[data-rent-calc]');
  if (calcBox) {
    var tiers = [];
    try { tiers = JSON.parse(calcBox.getAttribute('data-tiers') || '[]'); } catch (e) { tiers = []; }
    var tierSel = document.getElementById('calcTierSelect');
    var durBtns = Array.prototype.slice.call(calcBox.querySelectorAll('[data-calc-months]'));
    var baseLabel = document.getElementById('calcBaseLabel');
    var baseVal = document.getElementById('calcBaseVal');
    var depVal = document.getElementById('calcDepositVal');
    var totVal = document.getElementById('calcTotalVal');
    var waBtn = document.getElementById('calcWaBtn');
    var chatBtn = document.getElementById('calcChatBtn');
    var deposit = Number(calcBox.getAttribute('data-deposit') || 0);
    var propTitle = calcBox.getAttribute('data-prop-title') || '';
    var ownerName = calcBox.getAttribute('data-owner-name') || 'Pemilik';
    var waDigits = calcBox.getAttribute('data-wa-digits') || '';
    var calcMode = calcBox.getAttribute('data-calc-mode') || 'monthly';
    var isNightly = calcMode === 'nightly';
    var calcUnit = calcBox.getAttribute('data-calc-unit') || (isNightly ? 'malam' : 'bulan');
    var calcNoun = calcBox.getAttribute('data-calc-noun') || (isNightly ? 'Biaya menginap' : 'Biaya sewa');
    var activeMonths = 1;
    var activeBtn = calcBox.querySelector('.dur-pill.is-active');
    if (activeBtn) activeMonths = Number(activeBtn.getAttribute('data-calc-months') || 1);

    function buildSummaryMessage(tier, qty, total) {
      if (isNightly) {
        var dateEl = document.getElementById('surveyDateInput');
        var dateNote = (dateEl && dateEl.value) ? ' untuk tanggal ' + dateEl.value : '';
        return 'Halo ' + ownerName + ', saya ingin tanya ketersediaan ' + propTitle + ' (' + tier.name + ') sebanyak ' + qty + ' ' + calcUnit + dateNote + '. Estimasi total di VIST ' + fmtRp(total) + '. Apakah tersedia?';
      }
      return 'Halo ' + ownerName + ', saya tertarik dengan ' + propTitle + ' (' + tier.name + ') untuk durasi ' + qty + ' ' + calcUnit + '. Estimasi total awal di VIST ' + fmtRp(total) + '. Apakah masih tersedia?';
    }

    function recalc() {
      var idx = tierSel ? Number(tierSel.value || 0) : 0;
      var tier = tiers[idx] || tiers[0] || { name: 'Unit Standar', monthly: 0, daily: 0, yearly: 0 };
      var base = 0;
      if (isNightly) {
        var rateN = Number(tier.daily || 0) > 0 ? Number(tier.daily) : Number(tier.monthly || 0);
        base = rateN * activeMonths;
      } else {
        base = (activeMonths === 12 && Number(tier.yearly || 0) > 0)
          ? Number(tier.yearly)
          : (Number(tier.monthly || 0) * activeMonths);
      }
      var total = base + deposit;
      if (baseLabel) {
        if (isNightly) {
          baseLabel.textContent = calcNoun + ' ' + activeMonths + ' ' + calcUnit + ' (' + tier.name + ')';
        } else {
          baseLabel.textContent = (activeMonths === 12 && Number(tier.yearly || 0) > 0)
            ? 'Tarif paket tahunan (' + tier.name + ')'
            : calcNoun + ' ' + activeMonths + ' ' + calcUnit + ' (' + tier.name + ')';
        }
      }
      if (baseVal) baseVal.textContent = fmtRp(base);
      if (depVal) depVal.textContent = fmtRp(deposit);
      if (totVal) totVal.textContent = fmtRp(total);

      var msg = buildSummaryMessage(tier, activeMonths, total);
      if (waBtn && waDigits) {
        waBtn.setAttribute('href', 'https://wa.me/' + waDigits + '?text=' + encodeURIComponent(msg));
      }
      if (chatBtn) {
        chatBtn.setAttribute('data-prefill-msg', msg);
      }

      document.querySelectorAll('.room-tier-card').forEach(function (card) {
        card.classList.toggle('is-selected', Number(card.getAttribute('data-tier-index')) === idx);
      });
    }

    if (tierSel) tierSel.addEventListener('change', recalc);
    durBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        activeMonths = Number(btn.getAttribute('data-calc-months') || 1);
        durBtns.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
        recalc();
      });
    });

    function syncTierCards() {
      var activeIdx = tierSel ? String(tierSel.value) : '0';
      document.querySelectorAll('[data-select-tier]').forEach(function (b) {
        var card = b.closest('.room-tier-card');
        if (card) card.classList.toggle('is-selected', String(b.getAttribute('data-select-tier')) === activeIdx);
      });
    }
    if (tierSel) tierSel.addEventListener('change', syncTierCards);
    document.querySelectorAll('[data-select-tier]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (tierSel) tierSel.value = btn.getAttribute('data-select-tier') || '0';
        syncTierCards();
        recalc();
        calcBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
      });
    });
    syncTierCards();

    if (chatBtn) {
      chatBtn.addEventListener('click', function () {
        var ta = document.getElementById('inqMessage');
        var sec = document.getElementById('tanyaPemilik');
        if (ta) {
          ta.value = chatBtn.getAttribute('data-prefill-msg') || '';
          ta.focus();
        }
        if (sec) sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    }
    recalc();
  }

  document.querySelectorAll('[data-quick-msg]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var ta = document.getElementById('inqMessage');
      if (!ta) return;
      ta.value = btn.getAttribute('data-quick-msg') || '';
      ta.focus();
    });
  });

  var cityInput = document.getElementById('f_city');
  var provInput = document.getElementById('f_province');
  if (cityInput && provInput && cityInput.hasAttribute('data-city-province-map')) {
    var cityMap = {};
    try { cityMap = JSON.parse(cityInput.getAttribute('data-city-province-map') || '{}'); } catch (e) { cityMap = {}; }
    var lowerMap = {};
    Object.keys(cityMap).forEach(function (k) { lowerMap[k.toLowerCase()] = cityMap[k]; });
    function syncProv() {
      var v = (cityInput.value || '').trim().toLowerCase();
      if (v && lowerMap[v]) {
        provInput.value = lowerMap[v];
      }
    }
    cityInput.addEventListener('change', syncProv);
    cityInput.addEventListener('blur', syncProv);
  }

  var facPicker = document.querySelector('[data-fac-picker]');
  if (facPicker) {
    var facTarget = document.querySelector(facPicker.getAttribute('data-fac-picker') || '');
    if (facTarget) {
      function refreshFacChips() {
        var cur = (facTarget.value || '').split(',').map(function (s) { return s.trim().toLowerCase(); }).filter(Boolean);
        facPicker.querySelectorAll('[data-fac-add]').forEach(function (btn) {
          var val = (btn.getAttribute('data-fac-add') || '').trim().toLowerCase();
          btn.classList.toggle('is-picked', cur.indexOf(val) !== -1);
        });
      }
      facPicker.querySelectorAll('[data-fac-add]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var add = (btn.getAttribute('data-fac-add') || '').trim();
          if (!add) return;
          var parts = (facTarget.value || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
          var idx = parts.findIndex(function (p) { return p.toLowerCase() === add.toLowerCase(); });
          if (idx === -1) {
            parts.push(add);
          } else {
            parts.splice(idx, 1);
          }
          facTarget.value = parts.join(', ');
          refreshFacChips();
        });
      });
      facTarget.addEventListener('input', refreshFacChips);
      refreshFacChips();
    }
  }

  var tierEditor = document.querySelector('[data-tier-editor]');
  if (tierEditor) {
    var maxTiers = Number(tierEditor.getAttribute('data-max-tiers') || 2);
    var rowsWrap = document.getElementById('roomTierRows');
    var addBtn = document.getElementById('addRoomTierBtn');
    function bindRemove(row) {
      var rm = row.querySelector('[data-remove-tier]');
      if (rm) {
        rm.addEventListener('click', function () {
          if (rowsWrap.querySelectorAll('.tier-editor-row').length <= 1) {
            row.querySelectorAll('input').forEach(function (inp) { inp.value = ''; });
            return;
          }
          row.remove();
          updateAddBtn();
        });
      }
    }
    function updateAddBtn() {
      if (!addBtn || !rowsWrap) return;
      var cnt = rowsWrap.querySelectorAll('.tier-editor-row').length;
      addBtn.disabled = cnt >= maxTiers;
    }
    if (rowsWrap) {
      rowsWrap.querySelectorAll('.tier-editor-row').forEach(bindRemove);
    }
    if (addBtn && rowsWrap) {
      addBtn.addEventListener('click', function () {
        var rows = rowsWrap.querySelectorAll('.tier-editor-row');
        if (rows.length >= maxTiers) return;
        var clone = rows[0].cloneNode(true);
        clone.querySelectorAll('input').forEach(function (inp) {
          inp.value = inp.name === 'tier_rooms_left[]' ? '1' : (inp.name === 'tier_elec[]' ? 'Token terpisah' : '');
        });
        bindRemove(clone);
        rowsWrap.appendChild(clone);
        updateAddBtn();
      });
      updateAddBtn();
    }
  }

  var geoBtn = document.getElementById('geoFillBtn');
  if (geoBtn) {
    geoBtn.addEventListener('click', function () {
      var latEl = document.getElementById('f_lat');
      var lngEl = document.getElementById('f_lng');
      var stEl = document.getElementById('geoFillStatus');
      if (!navigator.geolocation) {
        if (stEl) stEl.textContent = 'Browser ini belum mendukung GPS otomatis. Anda bisa tempel koordinat dari Google Maps.';
        return;
      }
      geoBtn.disabled = true;
      if (stEl) stEl.textContent = 'Mengambil titik koordinat GPS akurat...';
      navigator.geolocation.getCurrentPosition(
        function (pos) {
          if (latEl) latEl.value = pos.coords.latitude.toFixed(7);
          if (lngEl) lngEl.value = pos.coords.longitude.toFixed(7);
          if (stEl) stEl.textContent = 'Koordinat terkunci (akurasi ±' + Math.round(pos.coords.accuracy || 0) + ' m). Jangan lupa klik Simpan Perubahan.';
          geoBtn.disabled = false;
        },
        function () {
          if (stEl) stEl.textContent = 'Izin lokasi ditolak atau GPS belum aktif. Aktifkan lokasi di HP lalu coba lagi.';
          geoBtn.disabled = false;
        },
        { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 }
      );
    });
  }

  // 5. Smart Category Auto-Routing, Adaptive Form Labels & Live Price-Filter Binding (v10.31.0)
  (function initDashboardCategoryPriceBinding() {
    var catEl = document.getElementById('f_category');
    var priceEl = document.getElementById('f_price');
    var unitEl = document.getElementById('f_unit');
    var previewEl = document.getElementById('catRoutePreview');
    if (!catEl || !priceEl || !unitEl || !previewEl) return;

    var genderEl = document.getElementById('f_kos_gender');
    var tabBadge = document.getElementById('catRouteTab');
    var priceBadge = document.getElementById('catRoutePrice');
    var calcBadge = document.getElementById('catRouteCalc');
    var specHead = document.getElementById('suiteSpecHeading');
    var lblGender = document.getElementById('lbl_kos_gender');
    var lblRooms = document.getElementById('lbl_rooms_avail');
    var lblSize = document.getElementById('lbl_room_size');
    var lblElec = document.getElementById('lbl_elec_mode');
    var lblMin = document.getElementById('lbl_min_stay');
    var lblCurfew = document.getElementById('lbl_curfew');
    var curfewInput = document.getElementById('f_curfew');
    var titleInput = document.getElementById('f_title');

    var catMeta = {
      kos: {
        label: 'Kos', unit: 'bulan', living: true,
        head: 'Spesifikasi & Aturan Kos (Tampil di Bagian Atas Halaman)',
        gender: 'Jenis Kos', rooms: 'Sisa Kamar', size: 'Ukuran Kamar',
        elec: 'Status Listrik', minStay: 'Min. Sewa (Bulan)', curfew: 'Aturan Jam Malam / Akses',
        curfewPh: 'Akses 24 Jam', titlePh: 'Contoh: Kost 89 Bojong Gintung Dekat Gading Serpong'
      },
      apartemen: {
        label: 'Apartemen', unit: 'bulan', living: true,
        head: 'Spesifikasi Unit Apartemen (Tampil di Bagian Atas Halaman)',
        gender: 'Peruntukan Unit', rooms: 'Unit Tersedia', size: 'Luas Unit (m²)',
        elec: 'Status Listrik & IPL', minStay: 'Min. Sewa (Bulan)', curfew: 'Akses & Aturan Gedung',
        curfewPh: 'Access Card 24 Jam', titlePh: 'Contoh: Apartemen Studio Full Furnished Dekat Stasiun MRT'
      },
      homestay: {
        label: 'Homestay', unit: 'malam', living: false,
        head: 'Spesifikasi Homestay & Check-in (Tampil di Bagian Atas Halaman)',
        gender: 'Peruntukan Tamu', rooms: 'Unit / Kamar Tersedia', size: 'Luas / Kapasitas Tamu',
        elec: 'Fasilitas Utilitas', minStay: 'Min. Inap (Malam)', curfew: 'Jam Check-in / Check-out',
        curfewPh: 'Check-in 14.00 · Check-out 12.00', titlePh: 'Contoh: Homestay Keluarga Asri 10 Menit ke Malioboro'
      },
      penginapan: {
        label: 'Penginapan', unit: 'malam', living: false,
        head: 'Spesifikasi Penginapan & Check-in (Tampil di Bagian Atas Halaman)',
        gender: 'Peruntukan Tamu', rooms: 'Unit / Vila Tersedia', size: 'Luas / Kapasitas Tamu',
        elec: 'Fasilitas Utilitas', minStay: 'Min. Inap (Malam)', curfew: 'Jam Check-in / Check-out',
        curfewPh: 'Check-in 14.00 · Check-out 12.00', titlePh: 'Contoh: Vila Tropis Canggu Dekat Pantai Batu Bolong'
      },
      'oleh-oleh': {
        label: 'Toko Oleh-Oleh', unit: 'paket', living: false,
        head: 'Spesifikasi Toko Oleh-Oleh & Pengiriman (Tampil di Bagian Atas Halaman)',
        gender: 'Target Pengunjung', rooms: 'Jumlah Varian Produk', size: 'Kapasitas Parkir / Toko',
        elec: 'Layanan Toko', minStay: 'Min. Pembelian (Paket)', curfew: 'Jam Operasional Toko',
        curfewPh: 'Buka Setiap Hari 08.00 – 21.00 WIB', titlePh: 'Contoh: Pusat Bakpia Pathok & Oleh-Oleh Khas Malioboro'
      },
      rental: {
        label: 'Rental Kendaraan', unit: 'hari', living: false,
        head: 'Spesifikasi Armada Rental & Syarat Sewa (Tampil di Bagian Atas Halaman)',
        gender: 'Layanan Sewa', rooms: 'Jumlah Armada Tersedia', size: 'Kapasitas Penumpang / CC',
        elec: 'Ketentuan BBM / Supir', minStay: 'Min. Sewa (Hari/Jam)', curfew: 'Jam Layanan & Antar-Jemput',
        curfewPh: 'Antar-Jemput Bandara/Stasiun 24 Jam', titlePh: 'Contoh: Rental Mobil Avanza & Motor Matic Stasiun Tugu'
      }
    };

    function computeEffectiveRate(cat, rawPrice, unit) {
      if (!rawPrice || rawPrice <= 0) return 0;
      var isLiving = (cat === 'kos' || cat === 'apartemen');
      if (isLiving) {
        if (unit === 'tahun') return Math.round(rawPrice / 12);
        if (unit === 'malam') return rawPrice * 30;
        return rawPrice;
      } else {
        if (unit === 'bulan') return Math.round(rawPrice / 30);
        if (unit === 'tahun') return Math.round(rawPrice / 365);
        return rawPrice;
      }
    }

    function priceBucketLabel(cat, effRate) {
      var isLiving = (cat === 'kos' || cat === 'apartemen');
      if (!effRate || effRate <= 0) {
        return isLiving ? 'Pilih Harga / Bln (isi tarif)' : 'Pilih Harga / Mlm (isi tarif)';
      }
      if (isLiving) {
        if (effRate <= 1500000) return 'Pilih Harga / Bln: < Rp1,5 jt';
        if (effRate <= 3000000) return 'Pilih Harga / Bln: Rp1,5–3 jt';
        return 'Pilih Harga / Bln: > Rp3 jt';
      } else {
        if (effRate <= 300000) return 'Pilih Harga / Mlm: < Rp300 rb';
        if (effRate <= 750000) return 'Pilih Harga / Mlm: Rp300–750 rb';
        return 'Pilih Harga / Mlm: > Rp750 rb';
      }
    }

    function updatePreview(fromCatChange) {
      var cat = catEl.value || 'kos';
      var meta = catMeta[cat] || catMeta.kos;
      if (fromCatChange) {
        unitEl.value = meta.unit;
        if (genderEl) {
          if (!meta.living || cat === 'apartemen') {
            genderEl.value = 'umum';
          } else if (genderEl.value === 'umum') {
            genderEl.value = 'campur';
          }
        }
      }
      if (specHead) specHead.textContent = meta.head;
      if (lblGender) lblGender.textContent = meta.gender;
      if (lblRooms) lblRooms.textContent = meta.rooms;
      if (lblSize) lblSize.textContent = meta.size;
      if (lblElec) lblElec.textContent = meta.elec;
      if (lblMin) lblMin.textContent = meta.minStay;
      if (lblCurfew) lblCurfew.textContent = meta.curfew;
      if (curfewInput && !curfewInput.value) curfewInput.placeholder = meta.curfewPh;
      if (titleInput && !titleInput.value) titleInput.placeholder = meta.titlePh;

      var rawPrice = parseInt(priceEl.value || '0', 10) || 0;
      var effRate = computeEffectiveRate(cat, rawPrice, unitEl.value || meta.unit);
      if (tabBadge) tabBadge.textContent = 'Otomatis masuk Tab ' + meta.label + ' (+ Semua)';
      if (priceBadge) priceBadge.textContent = priceBucketLabel(cat, effRate);
      if (calcBadge) calcBadge.textContent = meta.living ? 'Kalkulator Sewa Bulanan' : 'Kalkulator Menginap Harian';
    }

    catEl.addEventListener('change', function () { updatePreview(true); });
    priceEl.addEventListener('input', function () { updatePreview(false); });
    unitEl.addEventListener('change', function () { updatePreview(false); });

    // Sync lowest tier price to #f_price if empty when owner fills tier rows
    var tierRowsWrap = document.getElementById('roomTierRows');
    if (tierRowsWrap) {
      tierRowsWrap.addEventListener('change', function (ev) {
        var t = ev.target;
        if (!t || (t.name !== 'tier_monthly[]' && t.name !== 'tier_daily[]')) return;
        var isLiving = (catEl.value === 'kos' || catEl.value === 'apartemen');
        if ((isLiving && t.name === 'tier_monthly[]') || (!isLiving && t.name === 'tier_daily[]')) {
          var vals = [];
          tierRowsWrap.querySelectorAll('input[name="' + t.name + '"]').forEach(function (inp) {
            var v = parseInt(inp.value || '0', 10) || 0;
            if (v >= 10000) vals.push(v);
          });
          if (vals.length) {
            var minV = Math.min.apply(null, vals);
            var curV = parseInt(priceEl.value || '0', 10) || 0;
            if (curV < 10000 || minV < curV) {
              priceEl.value = String(minV);
              unitEl.value = isLiving ? 'bulan' : 'malam';
              updatePreview(false);
            }
          }
        }
      });
    }

    updatePreview(false);
  })();
})();

(function initEditorialTrendsAutoRefresh() {
  var onHome = !!document.getElementById('jurnalVist');
  var onArtikel = window.location && typeof window.location.pathname === 'string' && window.location.pathname.indexOf('/artikel') === 0;
  if (!onHome && !onArtikel) return;
  var todayKey = 'vist_editorial_bg_ping_' + (new Date()).toISOString().slice(0, 10);
  try {
    if (sessionStorage.getItem(todayKey)) return;
    sessionStorage.setItem(todayKey, '1');
  } catch (e) {}
  var run = function () {
    fetch('/artikel?auto_refresh=1', { method: 'GET', credentials: 'same-origin', keepalive: true }).catch(function () {});
  };
  if (typeof window.requestIdleCallback === 'function') {
    window.requestIdleCallback(run, { timeout: 4000 });
  } else {
    setTimeout(run, 2500);
  }
})();

(function initNetworkStatusBanner() {
  if (typeof window === 'undefined' || !document.body) return;
  var banner = null;
  var hideTimer = null;
  var isEn = (document.documentElement.getAttribute('lang') || '').toLowerCase() === 'en';
  function ensureBanner() {
    if (banner) return banner;
    banner = document.createElement('div');
    banner.className = 'vist-net-banner';
    banner.setAttribute('role', 'status');
    banner.setAttribute('aria-live', 'polite');
    document.body.appendChild(banner);
    return banner;
  }
  function showBanner(msg, online) {
    var el = ensureBanner();
    if (hideTimer) clearTimeout(hideTimer);
    el.textContent = msg;
    el.classList.toggle('is-online', !!online);
    el.classList.add('is-visible');
    if (online) {
      hideTimer = setTimeout(function () {
        el.classList.remove('is-visible');
      }, 3200);
    }
  }
  window.addEventListener('offline', function () {
    showBanner(isEn ? 'You are offline. Changes are kept locally until reconnected.' : 'Koneksi internet terputus. Perubahan tetap tersimpan di perangkat sampai tersambung kembali.', false);
  });
  window.addEventListener('online', function () {
    if (banner && banner.classList.contains('is-visible')) {
      showBanner(isEn ? 'Connection restored.' : 'Koneksi internet tersambung kembali.', true);
    }
  });
})();

(function initFormSubmitStates() {
  if (typeof document === 'undefined') return;
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form || form.tagName !== 'FORM') return;
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
    if (form.dataset.noAutoLoading === '1' || form.dataset.download === '1') return;
    if (form.querySelector('input[name="act"][value*="export"], input[name="act"][value*="download"]')) return;
    if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;
    var btn = ev.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
    if (!btn || btn.classList.contains('is-loading')) return;
    btn.classList.add('is-loading');
    btn.setAttribute('aria-busy', 'true');
    setTimeout(function () {
      btn.classList.remove('is-loading');
      btn.removeAttribute('aria-busy');
    }, 10000);
  });
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('.is-loading[aria-busy="true"]').forEach(function (el) {
      el.classList.remove('is-loading');
      el.removeAttribute('aria-busy');
    });
  });
})();

(function initPropertyQuickAsk() {
  var chips = document.querySelectorAll('.vist-quick-chip[data-quick-ask]');
  if (!chips.length) return;
  var waBtn = document.querySelector('aside.sticky-box a.btn-wa');
  if (!waBtn) return;
  var baseHref = waBtn.getAttribute('href') || '';
  chips.forEach(function (chip) {
    chip.addEventListener('click', function () {
      var wasActive = chip.classList.contains('is-active');
      chips.forEach(function (c) { c.classList.remove('is-active'); });
      if (wasActive) {
        waBtn.setAttribute('href', baseHref);
        return;
      }
      chip.classList.add('is-active');
      var topic = chip.getAttribute('data-quick-ask') || '';
      if (!topic || baseHref.indexOf('text=') === -1) return;
      try {
        var url = new URL(baseHref);
        var curText = url.searchParams.get('text') || '';
        url.searchParams.set('text', curText + ' (' + topic + ')');
        waBtn.setAttribute('href', url.toString());
      } catch (e) {}
    });
  });
})();

(() => {
  const VIST_GEO_REGIONS = [
    { city: 'Tangerang', region: 'banten', lat: -6.1783, lon: 106.6319, maxKm: 55 },
    { city: 'Jakarta', region: 'jakarta', lat: -6.2088, lon: 106.8456, maxKm: 45 },
    { city: 'Bogor', region: 'jawa-barat', lat: -6.5971, lon: 106.8060, maxKm: 55 },
    { city: 'Bandung', region: 'jawa-barat', lat: -6.9175, lon: 107.6191, maxKm: 95 },
    { city: 'Yogyakarta', region: 'diy-jateng', lat: -7.7956, lon: 110.3695, maxKm: 130 },
    { city: 'Surabaya', region: 'jawa-timur', lat: -7.2575, lon: 112.7521, maxKm: 160 },
    { city: 'Bali', region: 'bali', lat: -8.4095, lon: 115.1889, maxKm: 95 },
    { city: 'Lombok', region: 'ntb-ntt', lat: -8.6500, lon: 116.3249, maxKm: 130 },
    { city: 'Medan', region: 'sumatra', lat: 3.5952, lon: 98.6722, maxKm: 250 },
    { city: 'Makassar', region: 'sulawesi', lat: -5.1477, lon: 119.4327, maxKm: 250 },
    { city: 'Balikpapan', region: 'kalimantan', lat: -1.2379, lon: 116.8529, maxKm: 250 }
  ];

  const distKm = (lat1, lon1, lat2, lon2) => {
    const r = (d) => (d * Math.PI) / 180;
    const a = Math.sin(r(lat2 - lat1) / 2) ** 2 + Math.cos(r(lat1)) * Math.cos(r(lat2)) * Math.sin(r(lon2 - lon1) / 2) ** 2;
    return 12742 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  };

  const resolveRegionFromCoord = (lat, lon) => {
    let best = null;
    for (const reg of VIST_GEO_REGIONS) {
      const km = distKm(lat, lon, reg.lat, reg.lon);
      if (km <= reg.maxKm && (!best || km < best.km)) {
        best = { city: reg.city, region: reg.region, km };
      }
    }
    return best;
  };

  const applyPartnerGeoFilter = (detected) => {
    if (!detected || !detected.region) return;
    const rails = document.querySelectorAll('[data-geo-filter="1"]');
    if (!rails.length) return;
    const isEn = (document.documentElement.getAttribute('lang') || 'id').toLowerCase().startsWith('en');
    rails.forEach((rail) => {
      if ((rail.getAttribute('data-active-city') || '').trim() !== '') return;
      const cards = Array.from(rail.querySelectorAll('.vist-partner-card'));
      if (!cards.length) return;
      let shown = 0;
      cards.forEach((card) => {
        const scope = (card.getAttribute('data-aff-scope') || 'national').toLowerCase();
        const region = (card.getAttribute('data-aff-region') || '').toLowerCase();
        const cat = (card.getAttribute('data-aff-cat') || '').toLowerCase();
        const isTransport = VIST_TRANSPORT_CATS.has(cat);
        const keep = scope === 'national' || isTransport || region === detected.region;
        card.hidden = !keep;
        if (keep) shown += 1;
      });
      const sec = rail.closest('#penginapanPartnerSection');
      if (sec && shown === 0) {
        sec.hidden = true;
      }
      const existingEmpty = rail.parentElement ? rail.parentElement.querySelector('.vist-partner-geo-empty') : null;
      if (existingEmpty) existingEmpty.remove();
      const parentShelf = rail.closest('.vist-journey-shelf');
      if (parentShelf) {
        parentShelf.hidden = (shown === 0);
        const shelfCount = parentShelf.querySelector('.vist-shelf-count');
        if (shelfCount) {
          shelfCount.textContent = shown + (isEn ? ' offers' : ' pilihan');
        }
      }
      if (!sec && !parentShelf && shown === 0 && rail.parentElement) {
        const note = document.createElement('p');
        note.className = 'vist-partner-geo-empty section-sub';
        note.style.marginTop = '8px';
        note.textContent = isEn
          ? ('No local partner offers are active for ' + detected.city + ' yet. Showing zero out-of-area ads to keep recommendations relevant.')
          : ('Belum ada promo partner lokal aktif untuk area ' + detected.city + '. Penawaran dari provinsi lain disembunyikan agar rekomendasi tetap relevan.');
        rail.parentElement.appendChild(note);
      }
    });
    syncPartnerHubCounts(
      document.getElementById('affStageRail'),
      document.getElementById('partnerCatFilters'),
      isEn
    );
    const hint = document.getElementById('partnerGeoHint');
    if (hint) {
      hint.textContent = isEn
        ? ('Compact partner recommendations matched for ' + detected.city + ' & nationwide services.')
        : ('Rekomendasi partner ringkas khusus area ' + detected.city + ' dan layanan nasional.');
    }
  };

  window.vistApplyPartnerGeo = (lat, lon) => {
    const det = resolveRegionFromCoord(lat, lon);
    if (det) {
      try { sessionStorage.setItem('vist_geo_region_v1', JSON.stringify(det)); } catch (_) {}
      applyPartnerGeoFilter(det);
    }
  };

  document.addEventListener('DOMContentLoaded', () => {
    try {
      const cached = JSON.parse(sessionStorage.getItem('vist_geo_region_v1') || 'null');
      if (cached && cached.region) applyPartnerGeoFilter(cached);
    } catch (_) {}
    if (navigator.permissions && navigator.permissions.query && navigator.geolocation) {
      navigator.permissions.query({ name: 'geolocation' }).then((st) => {
        if (st.state === 'granted') {
          navigator.geolocation.getCurrentPosition(
            (pos) => window.vistApplyPartnerGeo(pos.coords.latitude, pos.coords.longitude),
            () => {},
            { maximumAge: 600000, timeout: 3500 }
          );
        }
      }).catch(() => {});
    }
  });
})();
(function initAutoClearOnSubmitSuccess() {
  function clearFormFields(form) {
    if (!form || form.getAttribute('data-no-autoclear') === '1') return;
    var editField = form.querySelector('input[name="edit_id"]');
    if (editField && String(editField.value || '').trim() !== '') return;
    try { form.reset(); } catch (e) {}
    var fields = form.querySelectorAll('input, textarea, select');
    fields.forEach(function (el) {
      var tag = (el.tagName || '').toLowerCase();
      var type = (el.getAttribute('type') || '').toLowerCase();
      var name = (el.getAttribute('name') || '').toLowerCase();
      if (el.getAttribute('data-keep-value') === '1') return;
      if (type === 'hidden' || type === 'submit' || type === 'button' || type === 'reset' || name === 'csrf_token') return;
      if (tag === 'select') {
        el.selectedIndex = 0;
      } else if (type === 'checkbox' || type === 'radio') {
        el.checked = false;
        el.defaultChecked = false;
      } else if (type === 'file') {
        try { el.value = ''; } catch (e) {}
      } else {
        el.value = '';
        if ('defaultValue' in el) el.defaultValue = '';
        if (tag === 'textarea') el.textContent = '';
      }
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
    });
    var draftKey = form.getAttribute('data-draft-key');
    if (draftKey) {
      try { localStorage.removeItem(draftKey); } catch (e) {}
    }
  }

  window.vistClearFormFields = clearFormFields;

  function sweepSuccessForms() {
    document.querySelectorAll('form[data-submit-success="1"]').forEach(clearFormFields);
    document.querySelectorAll('.alert-ok, .alert-success, [data-form-success="1"]').forEach(function (alertEl) {
      if (alertEl.classList.contains('hidden')) return;
      var scope = alertEl.closest('section, article, main, .card, .modal-card, .panel') || alertEl.parentElement;
      if (!scope) return;
      var targetForm = alertEl.nextElementSibling && alertEl.nextElementSibling.tagName === 'FORM'
        ? alertEl.nextElementSibling
        : scope.querySelector('form[method="post"], form[method="POST"]');
      if (targetForm) clearFormFields(targetForm);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', sweepSuccessForms);
  } else {
    sweepSuccessForms();
  }
  window.addEventListener('pageshow', sweepSuccessForms);
  document.addEventListener('vist:form-success', function (ev) {
    if (ev && ev.detail && ev.detail.form) clearFormFields(ev.detail.form);
  });
})();
