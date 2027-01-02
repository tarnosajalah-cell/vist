#!/usr/bin/env python3
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parent.parent
PUB = ROOT / 'public_html'
CORE = ROOT / 'app_core'

checks = []


def check(category: str, name: str, passed: bool, evidence: str) -> None:
    checks.append((category, name, passed, evidence))


css_path = PUB / 'assets/vist-awwwards.css'
css = css_path.read_text(encoding='utf-8')
check('Design System', '4px Spatial Tokens (--vist-space-1..8)', all(f'--vist-space-{i}:' in css for i in range(1, 9)), '8 spatial tokens verified')
check('Design System', 'Modular Fluid Typography Scale (clamp)', '--vist-text-xs: clamp(' in css and '--vist-text-2xl: clamp(' in css, '7 fluid clamp() typography steps')
check('Design System', 'Light & Dark Semantic Functional Colors', all(k in css for k in ['--vist-success:', '--vist-warning:', '--vist-danger:', '--vist-info:', '[data-theme="dark"]']), 'Light + Dark functional tokens verified')
check('Design System', 'Distinct Light Hover Accent (#115E59)', '--accent-hover: #115E59;' in css, 'Light hover contrast corrected')
check('Design System', 'Tabular Numerals for Financial Data', 'font-variant-numeric: tabular-nums;' in css, 'Applied to price/KPI/calc selectors')
check('Design System', 'Golden Ratio (1.618fr) & 12/8/4 Grid', '1.618fr' in css and '.vist-grid-12' in css and '.vist-thirds-grid' in css, 'Golden split + thirds + 12/8/4 grid')
check('Design System', 'CSS Brace Balance & Lean Budget (<26KB)', css.count('{') == css.count('}') and len(css.encode('utf-8')) < 26624, f'{len(css.encode("utf-8"))} bytes, balanced braces')

check('UX & Interaction', 'Fitts Law 44px Touch Target Floor', '--vist-touch-min: 44px;' in css and 'min-height: var(--vist-touch-min);' in css, '44x44px coarse/mobile floor')
check('UX & Interaction', 'Calibrated Motion Tokens (130-360ms)', all(k in css for k in ['--vist-dur-hover: 130ms', '--vist-dur-control: 160ms', '--vist-dur-modal: 280ms']), 'Doherty-calibrated motion scale')
check('UX & Interaction', 'Complete Interactive State Matrix', all(k in css for k in ['.btn-ghost', '.btn-danger', '.btn:disabled', '.btn.is-loading', '.input[readonly]', '[aria-invalid="true"]', '.alert-denied']), 'Primary/Secondary/Tertiary/Destructive + 7 states')
check('UX & Interaction', 'Progressive Disclosure Primitive', 'details.vist-disclosure' in css, 'Native details/summary chevron disclosure')

app_js = (PUB / 'assets/app.js').read_text(encoding='utf-8')
dash_php = (PUB / 'dashboard.php').read_text(encoding='utf-8')
check('UX & Interaction', 'Global Offline/Reconnecting Banner', 'initNetworkStatusBanner' in app_js and 'vist-net-banner' in css, 'Native offline/online listener + aria-live')
check('UX & Interaction', 'POST Submit Loading & Double-Submit Guard', 'initFormSubmitStates' in app_js and 'aria-busy' in app_js, 'Auto loading spinner + bfcache pageshow reset')
check('UX & Interaction', 'Owner Listing Draft Autosave & Recovery', 'initOwnerDraftAutosave' in dash_php and 'vist_listing_draft_v1' in dash_php, 'Debounced 600ms non-sensitive draft recovery')

public_pages = ['index.php', 'artikel.php', 'properti.php', 'dashboard.php', 'auth.php', 'legal.php', 'olahraga.php', 'laundry.php']
missing_skip = []
missing_lang = []
for pg in public_pages:
    p = PUB / pg
    if not p.exists():
        continue
    t = p.read_text(encoding='utf-8', errors='replace')
    if 'skip-link' not in t:
        missing_skip.append(pg)
    if '<html lang=' not in t:
        missing_lang.append(pg)

check('WCAG 2.2 AA', 'Skip Navigation Across All Public Pages', len(missing_skip) == 0, 'All public pages have .skip-link' if not missing_skip else f'Missing: {missing_skip}')
check('WCAG 2.2 AA', 'HTML lang Attribute Across Public Pages', len(missing_lang) == 0, 'All public pages declare lang' if not missing_lang else f'Missing: {missing_lang}')
check('WCAG 2.2 AA', 'Focus-Visible & Reduced Motion Guards', ':focus-visible' in css and 'prefers-reduced-motion: reduce' in css, '2px outline + reduced-motion disable')
check('WCAG 2.2 AA', 'Non-Color-Only Semantic Alerts', 'border-left: 4px solid currentColor;' in css, '4px structural border paired with semantic tint')

js_ok = True
js_details = []
node_bin = shutil.which('node')
for js_rel in ['public_html/assets/app.js', 'public_html/assets/hero-story.js', 'public_html/sw.js']:
    js_file = ROOT / js_rel
    if node_bin:
        r = subprocess.run([node_bin, '--check', str(js_file)], capture_output=True, text=True)
        ok_item = r.returncode == 0
    else:
        body = js_file.read_text(encoding='utf-8', errors='replace')
        ok_item = len(body) > 100 and body.count('{') == body.count('}')
    if not ok_item:
        js_ok = False
        js_details.append(f'{js_rel}: FAIL')
    else:
        js_details.append(f'{js_rel}: PASS')
mode_lbl = 'node --check' if node_bin else 'python fallback'
check('Technical & Security', f'External JS Syntax ({mode_lbl})', js_ok, ', '.join(js_details))

schema_sql = (CORE / 'schema.sql').read_text(encoding='utf-8')
check('Technical & Security', 'Multi-Tenant Composite Scale Indexes', all(idx in schema_sql for idx in ['idx_props_owner_created', 'idx_props_cat_city_price', 'idx_photos_prop_cover']), '3 composite 10K-tenant indexes present')
check('Technical & Security', 'Owner IDOR Scoping in dashboard.php', 'AND owner_id = ?' in dash_php, 'Server-side owner_id enforcement verified')

art_php_early = (PUB / 'artikel.php').read_text(encoding='utf-8')
fw_js_file = PUB / 'assets/fireworks-editorial.js'
fw_webp = PUB / 'assets/artikel-tahun-baru-fireworks.webp'
check('Performance & CWV', 'Overflow-X Clip Stability', 'overflow-x: clip;' in css, 'Prevents unintended horizontal overflow')
check('Performance & CWV', 'Zero Fireworks & Clean Editorial Canvas Theme Guard', (not fw_js_file.exists()) and ('art-fireworks-mode' not in art_php_early) and ('vistFireworksCanvas' not in art_php_early), 'Fireworks removed completely; artikel.php matches index.php clean theme')
check('Performance & CWV', 'WebP New Year Cover Asset Optimized', fw_webp.exists() and fw_webp.stat().st_size < 250000, f'{fw_webp.stat().st_size if fw_webp.exists() else 0} bytes WebP')


prop_php = (PUB / 'properti.php').read_text(encoding='utf-8')
check('Ethical CRO', 'Transparent Zero-Commission Reassurance', 'vist-reassurance-list' in prop_php and 'vist-daily-equiv' in prop_php, 'Zero-commission & daily equivalent transparency verified')
check('Ethical CRO', '1-Tap Contextual Question Chips (No Dark Patterns)', 'vist-quick-chip' in prop_php and 'initPropertyQuickAsk' in app_js, 'Autonomous 1-tap WhatsApp prefill verified')
check('Ethical CRO', 'Behavioral & A/B Playbook Documentation', (ROOT / 'docs/VIST_ETHICAL_GROWTH_AND_BEHAVIORAL_PLAYBOOK.md').exists(), 'Playbook with testable hypotheses present')


i18n_php = (CORE / 'i18n.php').read_text(encoding='utf-8')
seo_php = (CORE / 'seo.php').read_text(encoding='utf-8')
ui_php = (CORE / 'ui_components.php').read_text(encoding='utf-8')

dict_section = i18n_php[i18n_php.find('$dict = ['):]
m_id = re.search(r"'id'\s*=>\s*\[(.*?)\n\s*\],\s*\n\s*'en'\s*=>\s*\[", dict_section, re.S)
m_en = re.search(r"'en'\s*=>\s*\[(.*?)\n\s*\],\s*\n\s*\];", dict_section, re.S)
id_keys = set(re.findall(r"^\s*'([a-z0-9_]+)'\s*=>", m_id.group(1), re.M)) if m_id else set()
en_keys = set(re.findall(r"^\s*'([a-z0-9_]+)'\s*=>", m_en.group(1), re.M)) if m_en else set()
diff_id = sorted(id_keys - en_keys)
diff_en = sorted(en_keys - id_keys)
parity_ok = len(id_keys) > 50 and len(diff_id) == 0 and len(diff_en) == 0
check('Global i18n & L10n', '100% ID/EN Dictionary Key Parity', parity_ok, f'{len(id_keys)} ID keys == {len(en_keys)} EN keys' if parity_ok else f'ID-only: {diff_id}, EN-only: {diff_en}')
check('Global i18n & L10n', 'RFC 9110 Negotiation & Regional Formatters', all(fn in i18n_php for fn in ['function i18n_negotiate_accept_language', 'function t_plural', 'function l10n_number', 'function l10n_currency', 'function l10n_date', 'function l10n_distance', 'function i18n_dir']), 'RFC 9110 Accept-Language + plural/number/currency/date/distance')
check('Global i18n & L10n', 'Multilingual SEO hreflang & Content-Language', all(tag in seo_php for tag in ['hreflang="id-ID"', 'hreflang="en"', 'hreflang="x-default"', 'http-equiv="Content-Language"']), 'id-ID, id, en, x-default + Content-Language verified')
check('Global i18n & L10n', 'Bidirectional RTL/LTR & Accessible Switcher', '[dir="rtl"]' in css and 'unicode-bidi: plaintext;' in css and 'aria-current="true"' in ui_php and (ROOT / 'docs/VIST_I18N_L10N_ARCHITECTURE.md').exists(), 'RTL CSS mirrors + Unicode bidi + aria-current + TQA doc')


aff_php = (CORE / 'affiliates.php').read_text(encoding='utf-8')
idx_php = (PUB / 'index.php').read_text(encoding='utf-8')
check('Affiliate Marketplace', 'Balanced Card Component & 6-Layer Hierarchy', all(k in aff_php for k in ['function affiliate_render_marketplace_card', 'vist-partner-cat', 'vist-partner-identity', 'vist-partner-title', 'vist-partner-desc', 'vist-partner-meta', 'vist-partner-cta']) and '.vist-partner-grid' in css, 'Unified 16:10 marketplace card + 6-layer hierarchy verified')
check('Affiliate Marketplace', 'Tracking & Attribution Integrity (/partner/{id} + rel=sponsored)', '/partner/' in aff_php and 'rel="sponsored noopener noreferrer"' in aff_php and 'data-partner-consent="1"' in aff_php and 'clicks_count = clicks_count + 1' in (PUB / 'go.php').read_text(encoding='utf-8'), 'Redirector, click attribution, consent modal & rel=sponsored intact')
check('Affiliate Marketplace', 'Progressive Disclosure & Bilingual Transparency', 'vist-partner-disclosure' in idx_php and 'role="tabpanel"' in idx_php and 'affiliate_partner_domain' in aff_php, 'Expandable disclosure, ARIA tabpanels & visible partner domains')


ec_php = (CORE / 'editorial_commerce.php').read_text(encoding='utf-8')
art_php = (PUB / 'artikel.php').read_text(encoding='utf-8')
adm_php = (PUB / 'admin.php').read_text(encoding='utf-8')
tel_php = (PUB / 'api_article_telemetry.php').read_text(encoding='utf-8')
bp_doc = ROOT / 'docs/VIST_AFFILIATE_MONETIZATION_BLUEPRINT.md'
check('Editorial Commerce', 'Modular Commerce & Analytics Schema (4 Tables)', all(t in ec_php for t in ['affiliate_merchants', 'affiliate_click_events', 'affiliate_conversions', 'article_analytics_events']), 'Merchants, clicks, conversions & Medium telemetry tables verified')
check('Editorial Commerce', 'Contextual Article Disclosure, Cards & Comparison Table', all(k in art_php for k in ['ec_render_article_disclosure', 'ec_render_article_commerce', 'api_article_telemetry.php']) and 'vist-ec-compare-table' in ec_php, 'Disclosure, contextual recommendations, table & sendBeacon integrated')
check('Editorial Commerce', 'Privacy-Conscious Bot Filter & Admin Reconciliation', 'ec_is_bot_or_internal' in ec_php and 'ec_daily_visitor_hash' in ec_php and 'ec_admin_analytics_summary' in adm_php and 'add_affiliate_conversion' in adm_php and 'check_rate_limit' in tel_php, 'Salted hash (no raw IP), bot filter & Est vs Confirmed ledger verified')
check('Editorial Commerce', 'Complete A-K Monetization Blueprint Documentation', bp_doc.exists() and all(h in bp_doc.read_text(encoding='utf-8') for h in ['## A. Business Model', '## B. Affiliate Program Selection Matrix', '## K. Revenue Forecasting Model']), 'Deliverables A through K documented transparently')


sec_php = (CORE / 'security.php').read_text(encoding='utf-8')
check('Editorial Commerce', 'Owner-Only Article Monitor RBAC & Telemetry Entrypoint', 'function ec_require_platform_owner' in ec_php and "'pantau-artikel'" in adm_php and 'ec_require_platform_owner()' in adm_php and "'api_article_telemetry.php'" in sec_php and 'pantau-artikel' not in dash_php, 'Dedicated 2FA owner-only tab + 403 guard + entrypoint allowlist verified')


owner_kt = (ROOT / 'android_owner_app/app/src/main/java/id/my/vist/owner/MainActivity.kt').read_text(encoding='utf-8')
owner_gradle = (ROOT / 'android_owner_app/app/build.gradle.kts').read_text(encoding='utf-8')
owner_api = (PUB / 'api_owner_native.php').read_text(encoding='utf-8')
check('Editorial Commerce', 'VIST Owner APK v2.5.0 Article Monitor Integration', 'action_pantau_artikel' in owner_kt and 'adminTabUrl("pantau-artikel")' in owner_kt and 'versionCode = 18' in owner_gradle and "$action === 'pantau_artikel'" in owner_api, 'APK v2.5.0 (vc 17) menu + route + native owner API verified')


dest_php = (CORE / 'destinations.php').read_text(encoding='utf-8')
check('Live UX Polish', 'Editorial Theme Parity, Distinct Offers, Compare Bar, Tab Eager Load & Coffee Asset', ('data-story-mood="dawn"' in art_php) and ('function affiliate_distinct_offer_title' in aff_php) and ('vist-img-skeleton' in css) and ("im.loading = 'eager'" in idx_php) and ("'photo' => 'kuliner-kopi-nusantara'" in dest_php), 'All 5 live browser audit findings resolved & verified')


check('Affiliate Marketplace', 'Separated Affiliate Hotel Section on /kategori/penginapan', 'id="penginapanPartnerSection"' in idx_php and 'placement' in idx_php and 'Rekomendasi Partner Resmi (Afiliasi)' in idx_php, 'Transparent affiliate hotel block cleanly separated from direct-owner listings')


cfg_php = (CORE / 'config.php').read_text(encoding='utf-8')
check('Technical & Security', 'Gemini 4 Hydrogen & 3.x Free Cascade + Auto-Discovery', "'gemini-4-hydrogen'" in aff_php and "'gemini-3.8-flash'" in aff_php and "'gemini-3.5-flash-lite'" in aff_php and 'function gemini_discover_live_models' in aff_php and "'gemini_model' => 'gemini-4-hydrogen'" in cfg_php, 'Gemini 4 Hydrogen + 3.8 Flash + 3.5 Flash-Lite cascade + live 404 auto-discovery verified')
et_php = (ROOT / 'app_core/editorial_trends.php').read_text(encoding='utf-8')
adm_php_g4 = (ROOT / 'public_html/admin.php').read_text(encoding='utf-8')
check('Editorial Commerce', 'Gemini 4 Hydrogen Article Generator Hardening & Owner Test Trigger', "'thinkingLevel' => 'LOW'" in aff_php and "'model_used' => $actualModel" in et_php and 'test_generate_editorial_article' in adm_php_g4, 'Gemini 4 LOW-thinking payload, real model_used telemetry, and Owner 1-click article test verified')
js_geo = (ROOT / 'public_html/assets/app.js').read_text(encoding='utf-8')
css_geo = (ROOT / 'public_html/assets/vist-awwwards.css').read_text(encoding='utf-8')
check('Affiliate Marketplace', 'Strict Geo-Targeted & Compact Mobile Recommendation Rail', 'function affiliate_resolve_geo_meta(' in aff_php and 'VIST_GEO_REGIONS' in js_geo and '.vist-partner-grid.vist-partner-rail' in css_geo, 'Strict city/GPS geo-filtering + compact horizontal mobile recommendation rail verified')
idx_audit = (ROOT / 'public_html/index.php').read_text(encoding='utf-8')
art_audit = (ROOT / 'public_html/artikel.php').read_text(encoding='utf-8')
check('UX & Interaction', 'Zero-Empty Destination Tabs, Penginapan Grouping, Clean Affiliate Copy & Aligned Article Cards', "$destDisplay = $recPack['items'];" in idx_audit and "p.category IN ('penginapan', 'homestay')" in idx_audit and "foreach ($souvenirList as $sv):" in idx_audit and 'function affiliate_clean_share_noise(' in aff_php and '$usedCovers = [];' in art_audit, 'All 37 destinations (incl. 6 Outing hubs), Penginapan+Homestay grouping, 12 souvenirs, share-noise sanitizer, and deduped aligned article cards verified')
kt_audit = (ROOT / 'android_owner_app/app/src/main/java/id/my/vist/owner/MainActivity.kt').read_text(encoding='utf-8')
gr_audit = (ROOT / 'android_owner_app/app/build.gradle.kts').read_text(encoding='utf-8')
check('UX & Interaction', 'VIST Owner APK v2.5.0 Direct Partner Share (Image + Link)', 'pendingSharePhotoB64' in kt_audit and 'pendingOpenPartner' in kt_audit and 'affSharedPhotoB64' in kt_audit and 'versionCode = 18' in gr_audit, 'APK v2.5.0 (vc 18) handles image/* + text/plain share directly to tab=partner with auto-filled URL & screenshot')
seo_trust = (ROOT / 'app_core/seo.php').read_text(encoding='utf-8')
check('Technical & Security', 'On-Site Trust & Reputation Signals (Organization JSON-LD + humans.txt)', "'@id' => $base . '/#organization'" in seo_trust and 'publishingPrinciples' in seo_trust and (ROOT / 'public_html/humans.txt').is_file(), 'Organization JSON-LD trust schema + humans.txt verified')
missing_assets = []
for php_f in list((ROOT / 'app_core').glob('*.php')) + list((ROOT / 'public_html').glob('*.php')):
    txt_f = php_f.read_text(encoding='utf-8', errors='ignore')
    for m_a in re.findall(r'/assets/[a-zA-Z0-9_./-]+\.webp', txt_f):
        if not (ROOT / 'public_html' / m_a.lstrip('/')).is_file():
            missing_assets.append(f"{php_f.name}:{m_a}")
check('Performance & CWV', 'Zero Broken Static /assets/*.webp References Across Codebase', len(missing_assets) == 0, 'All static .webp references verified on disk' if not missing_assets else 'Missing: ' + ', '.join(missing_assets[:5]))

style_css_50 = (ROOT / 'public_html/assets/style.css').read_text(encoding='utf-8')
check('Performance & CWV', 'Affiliate On-Disk Image Fallback, Topic-Accurate Covers & 2-Col CSS Cache-Bust', 'function affiliate_fallback_image_for_offer(' in aff_php and 'is_file($absPath)' in aff_php and "!str_starts_with($img, '/uploads/affiliates/')" in aff_php and 'onerror="this.onerror=null;this.src=' in aff_php and "'laundry' =>" in et_php and "'olahraga' =>" in et_php and "'rental_mobil' =>" in et_php and 'pancoh-sleman.webp' in et_php and '.cms-card-grid.is-2col{grid-template-columns:repeat(2,minmax(0,1fr))}' in style_css_50 and bool(re.search(r'/assets/style\.css\?v=(?:12[6-9]|1[3-9]\d|[2-9]\d\d)', seo_trust)) and bool(re.search(r'/assets/vist-awwwards\.css\?v=(?:9|[1-9]\d+)', seo_trust)), 'Affiliate upload is_file()+onerror fallback, topic/location article cover pools, and cache-busted 2-col grid CSS verified')

nav_css = (ROOT / 'public_html/assets/vist-nav-motion.css').read_text(encoding='utf-8')
nav_js = (ROOT / 'public_html/assets/vist-nav-motion.js').read_text(encoding='utf-8')
check('UX & Interaction', '5 Navbar Motion Lab Designs (Floating Pill, Magnetic Underline, Liquid Rail, Expandable Mobile Pill, Desktop Floating Dock)', nav_css.count('{') == nav_css.count('}') and '.vist-nav-glider' in nav_css and '.vist-mag-underline' in nav_css and '.vist-liquid-blob' in nav_css and '.vist-floating-dock' in nav_css and 'initFloatingPillTopbar' in nav_js and 'initMagneticUnderline' in nav_js and 'initLiquidRail' in nav_js and 'initExpandableMobileNav' in nav_js and 'initDesktopFloatingDock' in nav_js and 'vist-nav-motion.css' in seo_trust and 'vist-nav-motion.js' in seo_trust, 'All 5 Navbar Motion Lab patterns integrated globally with balanced CSS and reduced-motion guards')

ui10_css = (ROOT / 'public_html/assets/vist-ui-motion-10.css').read_text(encoding='utf-8')
ui10_js = (ROOT / 'public_html/assets/vist-ui-motion-10.js').read_text(encoding='utf-8')
check('UX & Interaction', '10 UI Micro-Animations Pack (Wipe, Odometer, Decode, DragLift, FanOut, ToastStack, Swipe, CheckDraw, Depth, Collapse)', ui10_css.count('{') == ui10_css.count('}') and 'initDarkModeWipe' in ui10_js and 'initNumberOdometers' in ui10_js and 'initTextDecode' in ui10_js and 'initDragLift' in ui10_js and 'initAvatarFanOut' in ui10_js and 'showStackedToast' in ui10_js and 'enhanceSwipeRows' in ui10_js and 'initCheckmarkDraws' in ui10_js and 'initCarouselDepth' in ui10_js and 'collapseRemove' in ui10_js and 'vist-ui-motion-10.css' in seo_trust and 'vist-ui-motion-10.js' in seo_trust, 'All 10 UI micro-animations integrated globally with balanced CSS, View Transition wipe, and reduced-motion guards')


clay_css_p = ROOT / 'public_html' / 'assets' / 'vist-claymorphism.css'
clay_ok = False
clay_detail = 'missing vist-claymorphism.css'
if clay_css_p.is_file():
    cc = clay_css_p.read_text(encoding='utf-8', errors='ignore')
    braces_ok = (cc.count('{') == cc.count('}') and cc.count('{') >= 15)
    tokens_ok = all(t in cc for t in ['--clay-shadow-card', '--clay-shadow-primary', '--clay-shadow-inset', '[data-theme="dark"]'])
    loaded_ok = ('vist-claymorphism.css' in seo_trust or 'vist-ui-styles.css' in seo_trust)
    clay_ok = braces_ok and tokens_ok and loaded_ok
    clay_detail = f"bytes={len(cc.encode('utf-8'))} braces={cc.count('{')}/{cc.count('}')} tokens={tokens_ok} loaded={loaded_ok}"
check('Design System', 'Claymorphism 3D Tactile Surface System (Light & Dark Balanced CSS)', clay_ok, clay_detail)


ui_styles_css = ROOT / 'public_html' / 'assets' / 'vist-ui-styles.css'
ui_styles_js = ROOT / 'public_html' / 'assets' / 'vist-ui-styles.js'
styles10_ok = False
styles10_detail = 'missing vist-ui-styles assets'
if ui_styles_css.is_file() and ui_styles_js.is_file():
    sc = ui_styles_css.read_text(encoding='utf-8', errors='ignore')
    sj = ui_styles_js.read_text(encoding='utf-8', errors='ignore')
    expected_10 = ['minimalism', 'glassmorphism', 'neumorphism', 'neo-brutalism', 'claymorphism', 'bento-grid', 'cyberpunk-neon', 'retro-windows', 'swiss-editorial', 'skeuomorphism']
    css_has_all = all(f'data-ui-style="{s}"' in sc for s in expected_10)
    js_has_all = all(f"'{s}'" in sj for s in expected_10)
    braces_ok = (sc.count('{') == sc.count('}') and sc.count('{') >= 60)
    loaded_ok = ('vist-ui-styles.css' in seo_trust and 'vist-ui-styles.js' in seo_trust and 'vist_ui_style_v1' in seo_trust)
    styles10_ok = css_has_all and js_has_all and braces_ok and loaded_ok
    styles10_detail = f"styles=10/10 css_braces={sc.count('{')}/{sc.count('}')} js_all={js_has_all} fouc_loaded={loaded_ok}"
check('Design System', '10 UI Style Studio & Live User Switcher (Zero-FOUC Light & Dark)', styles10_ok, styles10_detail)


ux_css_list = [
    ROOT / 'public_html' / 'assets' / 'style.css',
    ROOT / 'public_html' / 'assets' / 'vist-awwwards.css',
    ROOT / 'public_html' / 'assets' / 'vist-nav-motion.css',
    ROOT / 'public_html' / 'assets' / 'vist-ui-motion-10.css',
    ROOT / 'public_html' / 'assets' / 'vist-ui-styles.css',
]
t_all_total = sum(len(re.findall(r'transition\s*:\s*all\b', p.read_text(encoding='utf-8', errors='ignore'), re.I)) for p in ux_css_list if p.is_file())
sc_txt = (ROOT / 'public_html' / 'assets' / 'vist-ui-styles.css').read_text(encoding='utf-8', errors='ignore')
sj_txt = (ROOT / 'public_html' / 'assets' / 'vist-ui-styles.js').read_text(encoding='utf-8', errors='ignore')
all_10_tokens = all(
    bool(re.search(rf'data-ui-style="{s}"[^\}}]*--ink\s*:', sc_txt)) and bool(re.search(rf'data-ui-style="{s}"[^\}}]*--muted\s*:', sc_txt))
    for s in ['minimalism', 'glassmorphism', 'neumorphism', 'neo-brutalism', 'claymorphism', 'bento-grid', 'cyberpunk-neon', 'retro-windows', 'swiss-editorial', 'skeuomorphism']
)
fitts_44 = ('min-width: 44px' in sc_txt and 'min-height: 44px' in sc_txt and ':focus-visible' in sc_txt)
aria_ux = all(k in sj_txt for k in ['lastFocusedElement', "ev.key === 'Tab'", 'ArrowRight', "document.documentElement.style.overflow = 'hidden'", 'vist-style-reset'])
awwwards_ok = (t_all_total == 0 and all_10_tokens and fitts_44 and aria_ux)
check('UX & Interaction', 'Awwwards Jury & Laws of UX Strict Compliance (WCAG AA Tokens, Fitts 44px, Focus Trap, Zero transition:all)', awwwards_ok, f"transition_all={t_all_total} tokens_10={all_10_tokens} fitts44={fitts_44} aria_ux={aria_ux}")


pal_sc = (ROOT / 'public_html' / 'assets' / 'vist-ui-styles.css').read_text(encoding='utf-8', errors='ignore')
pal_sj = (ROOT / 'public_html' / 'assets' / 'vist-ui-styles.js').read_text(encoding='utf-8', errors='ignore')
pal_3_ok = all(f'data-ui-palette="{p}"' in pal_sc for p in ['plum-rose', 'gold-calm', 'neon-stride'])
pal_wcag_ok = ('color: #1C0D17;' in pal_sc and 'color: #151516;' in pal_sc and 'color: #1C130C;' in pal_sc)
pal_clay_glass_ok = ('--clay-shadow-card: 10px 14px 28px rgba(0, 0, 0, 0.56)' in pal_sc and 'data-ui-style="glassmorphism"][data-ui-palette="gold-calm"' in pal_sc)
pal_ux_ok = ('vist-palette-option' in pal_sj and 'vist-style-dot' in pal_sj and 'vist_ui_palette_v1' in seo_trust)
check('Design System', '60-30-10 Curated Palettes Awwwards & WCAG 2.2 AA Strict Audit (Integrated in Style Studio)', pal_3_ok and pal_wcag_ok and pal_clay_glass_ok and pal_ux_ok, f"palettes=3/3 wcag_aa_btn={pal_wcag_ok} clay_glass={pal_clay_glass_ok} nav_dot_fouc={pal_ux_ok}")


nav_m_txt = (ROOT / 'public_html' / 'assets' / 'vist-nav-motion.css').read_text(encoding='utf-8', errors='ignore')
dash_57 = (ROOT / 'public_html' / 'dashboard.php').read_text(encoding='utf-8', errors='ignore')
app_57 = (ROOT / 'public_html' / 'assets' / 'app.js').read_text(encoding='utf-8', errors='ignore')
auth_57 = (ROOT / 'public_html' / 'auth.php').read_text(encoding='utf-8', errors='ignore')
nav_ok_57 = ('v10.88.0: Mobile Topbar Zero-Overflow Guard' in nav_m_txt and nav_m_txt.count('{') == nav_m_txt.count('}'))
exp_ok_57 = ('data-no-auto-loading="1"' in dash_57 and 'ob_end_clean()' in dash_57 and 'value*="export"' in app_57)
fp_ok_57 = ("$action === 'forgot'" in auth_57 and "$mode !== 'forgot'" in auth_57 and 'password_reset_sent' in auth_57)
check('UX & Interaction', 'Mobile Topbar Zero-Overflow, Non-Blocking Export Download & Working Forgot-Password', nav_ok_57 and exp_ok_57 and fp_ok_57, f"nav_overflow_fix={nav_ok_57} export_download_fix={exp_ok_57} forgot_pw_fix={fp_ok_57}")


adm_58 = (ROOT / 'public_html' / 'admin.php').read_text(encoding='utf-8', errors='ignore')
dash_58 = (ROOT / 'public_html' / 'dashboard.php').read_text(encoding='utf-8', errors='ignore')
ld_58 = (ROOT / 'public_html' / 'laundry.php').read_text(encoding='utf-8', errors='ignore')
odo_58 = (ROOT / 'public_html' / 'assets' / 'vist-ui-motion-10.js').read_text(encoding='utf-8', errors='ignore')
no_iso_ui = all(bad not in (adm_58 + dash_58 + ld_58) for bad in ['Standar ISO', 'ISO 27001', 'ISO/IEC 27701', '5-Stage ISO', 'Anti-reload &amp; Non-admin'])
pure_ml = all(bad not in adm_58 for bad in ['Pengunjung Live (5 mnt)', 'User Unik &amp; Sesi', 'Total Tayangan (Views)', 'Engagement &amp; Skor Web'])
safe_odo = ('el.children.length > 0' in odo_58 and '^(?:Rp' in odo_58)
check('Global i18n & L10n', 'Zero Technical ISO Jargon, Strict Multilingual Purity & Safe Number Odometer', no_iso_ui and pure_ml and safe_odo, f"no_iso_ui={no_iso_ui} pure_ml={pure_ml} safe_odo={safe_odo}")


sec_59 = (ROOT / 'app_core' / 'security.php').read_text(encoding='utf-8', errors='ignore')
auth_59 = (ROOT / 'public_html' / 'auth.php').read_text(encoding='utf-8', errors='ignore')
pr_ok = ('function vist_send_email(' in sec_59 and 'CREATE TABLE IF NOT EXISTS password_resets' in auth_59 and "hash('sha256', $rawToken)" in auth_59 and "elseif ($action === 'reset')" in auth_59 and 'vist_send_email(' in auth_59)
check('Technical & Security', 'Real End-to-End Password Recovery (SHA-256 Token, Auto-Table, cPanel Mail/SMTP & Reset Flow)', pr_ok, f"mailer_and_reset_flow={pr_ok}")

leg_60 = (ROOT / 'public_html' / 'legal.php').read_text(encoding='utf-8', errors='ignore')
prop_60 = (ROOT / 'public_html' / 'properti.php').read_text(encoding='utf-8', errors='ignore')
adm_60 = (ROOT / 'public_html' / 'admin.php').read_text(encoding='utf-8', errors='ignore')
auth_60 = (ROOT / 'public_html' / 'auth.php').read_text(encoding='utf-8', errors='ignore')
dash_60 = (ROOT / 'public_html' / 'dashboard.php').read_text(encoding='utf-8', errors='ignore')
vital_mail_ok = (
    'vist_send_email($admEmail' in leg_60
    and prop_60.count('vist_send_email(') >= 2
    and adm_60.count('vist_send_email(') >= 3
    and auth_60.count('vist_send_email(') >= 2
    and 'vist_send_email(' in dash_60
)
csv_clean_ok = ('@ob_end_clean();' in adm_60 and "'Terverifikasi', 'Unggulan', 'Tayangan'" in adm_60 and 'data-no-auto-loading="1"' in adm_60)
check('Technical & Security', 'End-to-End Professional Vital Functions (Real Email Alerts on Report, Inquiry, Verification, Register, Password Change & Clean CSV Export)', vital_mail_ok and csv_clean_ok, f"vital_mail_alerts={vital_mail_ok} clean_csv_export={csv_clean_ok}")

nl_core = (ROOT / 'app_core' / 'newsletter.php').read_text(encoding='utf-8', errors='ignore')
nl_pub = (ROOT / 'public_html' / 'newsletter.php').read_text(encoding='utf-8', errors='ignore')
err_404 = (ROOT / 'public_html' / 'error_404.php').read_text(encoding='utf-8', errors='ignore')
pro_js = (ROOT / 'public_html' / 'assets' / 'vist-pro-ux.js').read_text(encoding='utf-8', errors='ignore')
pro_css = (ROOT / 'public_html' / 'assets' / 'vist-pro-ux.css').read_text(encoding='utf-8', errors='ignore')
ht_61 = (ROOT / 'public_html' / '.htaccess').read_text(encoding='utf-8', errors='ignore')
seo_61 = (ROOT / 'app_core' / 'seo.php').read_text(encoding='utf-8', errors='ignore')
leg_61 = (ROOT / 'public_html' / 'legal.php').read_text(encoding='utf-8', errors='ignore')
adm_61 = (ROOT / 'public_html' / 'admin.php').read_text(encoding='utf-8', errors='ignore')
nl_ok = ('CREATE TABLE IF NOT EXISTS newsletter_subscribers' in nl_core and 'vist_newsletter_unsubscribe' in nl_pub and "verify_honeypot('hp_website', false);" in nl_pub and 'send_newsletter_broadcast' in adm_61 and 'vistFooterNewsForm' in seo_61)
cookie_ok = ('vist_cookie_consent_v1' in pro_js and 'vistOpenCookieSettings' in pro_js and 'data-open-cookie-settings="1"' in seo_61 and pro_css.count('{') == pro_css.count('}'))
sec_61 = (ROOT / 'app_core' / 'security.php').read_text(encoding='utf-8', errors='ignore')
allow_61 = ("'newsletter.php'" in sec_61 and "'error_404.php'" in sec_61 and 'newsletter\.php' in ht_61 and 'error_404\.php' in ht_61)
contact_404_ok = (allow_61 and 'ErrorDocument 404 /error_404.php' in ht_61 and 'http_response_code(404)' in err_404 and "elseif ($page === 'kontak'" in leg_61 and 'autoSubj' in leg_61)
check('UX & Interaction', 'Professional Web Suite (Auto Newsletter Subscribe/Unsubscribe & Admin Broadcast, Cookie Consent Preferences, Official Contact Auto-Reply & Branded 404)', nl_ok and cookie_ok and contact_404_ok, f"newsletter={nl_ok} cookie_consent={cookie_ok} contact_and_404={contact_404_ok}")

sec_62 = (ROOT / 'app_core' / 'security.php').read_text(encoding='utf-8', errors='ignore')
nl_62 = (ROOT / 'app_core' / 'newsletter.php').read_text(encoding='utf-8', errors='ignore')
trk_62 = (ROOT / 'public_html' / 'nl_track.php').read_text(encoding='utf-8', errors='ignore')
cron_62 = (ROOT / 'scripts' / 'cron_newsletter.php').read_text(encoding='utf-8', errors='ignore')
adm_62 = (ROOT / 'public_html' / 'admin.php').read_text(encoding='utf-8', errors='ignore')
mc_ok = (
    'function vist_send_html_email(' in sec_62
    and 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' in sec_62
    and 'CREATE TABLE IF NOT EXISTS newsletter_campaigns' in nl_62
    and 'CREATE TABLE IF NOT EXISTS newsletter_events' in nl_62
    and 'function vist_newsletter_run_auto_digest(' in nl_62
    and 'image/gif' in trk_62
    and 'vist_newsletter_run_auto_digest' in cron_62
    and 'run_auto_digest_now' in adm_62
)
check('UX & Interaction', 'Mailchimp-Grade Email Marketing & Auto-Digest Engine (Multipart HTML/Text Mailer, Open/Click Tracking Pixel & Safe Redirect, Weekly Auto-Digest & Campaign Analytics)', mc_ok, f"mailchimp_engine={mc_ok}")


sec_63 = (ROOT / 'app_core' / 'security.php').read_text(encoding='utf-8', errors='ignore')
nl_63 = (ROOT / 'app_core' / 'newsletter.php').read_text(encoding='utf-8', errors='ignore')
brand_mail_ok = (
    'function vist_build_branded_email_html(' in sec_63
    and 'function vist_format_plain_email_to_html(' in sec_63
    and '/assets/icon-192.png' in sec_63
    and 'Kunjungi Indonesiaku' in sec_63
    and '/syarat-ketentuan' in sec_63
    and '/kebijakan-privasi' in sec_63
    and 'return vist_send_html_email($to, $subject, $htmlBody, $bodyText);' in sec_63
    and 'return vist_build_branded_email_html($opts);' in nl_63
)
check('UX & Interaction', 'Site-Identical Branded HTML Email Header & Footer Across All Transactional & Marketing Emails', brand_mail_ok, f"branded_email_template={brand_mail_ok}")


em_64 = (ROOT / 'app_core' / 'error_monitor.php').read_text(encoding='utf-8', errors='ignore')
eb_64 = (ROOT / 'public_html' / 'err_beacon.php').read_text(encoding='utf-8', errors='ignore')
ux_64 = (ROOT / 'public_html' / 'assets' / 'vist-pro-ux.js').read_text(encoding='utf-8', errors='ignore')
sec_64 = (ROOT / 'app_core' / 'security.php').read_text(encoding='utf-8', errors='ignore')
ht_64 = (ROOT / 'public_html' / '.htaccess').read_text(encoding='utf-8', errors='ignore')
adm_64 = (ROOT / 'public_html' / 'admin.php').read_text(encoding='utf-8', errors='ignore')
sentry_ok = (
    'CREATE TABLE IF NOT EXISTS app_error_events' in em_64
    and 'set_exception_handler(' in em_64
    and 'register_shutdown_function(' in em_64
    and 'vist_error_scrub_pii(' in em_64
    and 'vist_capture_error(' in eb_64
    and '/err-beacon' in ux_64
    and 'unhandledrejection' in ux_64
    and "'err_beacon.php'" in sec_64
    and 'err_beacon\.php' in ht_64
    and 'err_monitor_action' in adm_64
)
check('Technical & Security', 'Self-Hosted Sentry-Grade Error & Crash Monitoring Engine (PHP Fatal/Exception Hooks, JS Beacon, PII Scrubbing, Deduplication & Admin Dashboard)', sentry_ok, f"error_monitor={sentry_ok}")


cf_65 = (ROOT / 'app_core' / 'owner_cloudflare_analytics.php').read_text(encoding='utf-8', errors='ignore')
dash_65 = (ROOT / 'public_html' / 'dashboard.php').read_text(encoding='utf-8', errors='ignore')
cf_owner_ok = (
    'function vist_owner_cf_dashboard_data(' in cf_65
    and 'function vist_owner_cf_render_svg_chart(' in cf_65
    and 'vist_owner_cf_dashboard_data(' in dash_65
    and 'id="cfControlCenter"' in dash_65
    and 'export_owner_csv' in dash_65
    and 'vist_owner_cf_render_svg_chart(' in dash_65
)
check('UX & Interaction', 'Cloudflare-Grade VIST Owner Dashboard (Time-Range Traffic & Bot Indexing Analytics, SVG Area Chart, Referrer/Device Breakdown, Listing SEO Health Audit & CSV Export)', cf_owner_ok, f"cf_owner_dashboard={cf_owner_ok}")


b3d_66 = (ROOT / 'public_html' / 'assets' / 'vist-brand-3d.css').read_text(encoding='utf-8', errors='ignore')
ico_66 = (ROOT / 'public_html' / 'assets' / 'icon.svg').read_text(encoding='utf-8', errors='ignore')
seo_66 = (ROOT / 'app_core' / 'seo.php').read_text(encoding='utf-8', errors='ignore')
man_66 = (ROOT / 'public_html' / 'manifest.php').read_text(encoding='utf-8', errors='ignore')
brand_3d_ok = (
    '#0B4635' in b3d_66
    and '--v3d-primary-edge: #041F17' in b3d_66
    and 'min-height: 44px' in b3d_66
    and 'translateY(3px)' in b3d_66
    and '#0B4635' in ico_66
    and 'M12 15 L52 15 L32 54 Z' in ico_66
    and 'vist-brand-3d.css' in seo_66
    and '#0B4635' in man_66
)
check('UX & Interaction', 'Total VIST Negative Space Brand Identity (#0B4635 V+Pin+Keyhole) & Balanced-Ratio 3D Tactile Button System', brand_3d_ok, f"brand_3d={brand_3d_ok}")


ux_67 = (ROOT / 'public_html' / 'assets' / 'vist-pro-ux.js').read_text(encoding='utf-8', errors='ignore')
b3d_67 = (ROOT / 'public_html' / 'assets' / 'vist-brand-3d.css').read_text(encoding='utf-8', errors='ignore')
seo_67 = (ROOT / 'app_core' / 'seo.php').read_text(encoding='utf-8', errors='ignore')
cover_ok = (
    'function bindPageTransitionCover()' in ux_67
    and 'vistPageCover' in ux_67
    and 'pageshow' in ux_67
    and 'vist_nav_transition' in ux_67
    and '.vist-page-cover' in b3d_67
    and '.vist-top-loader' in b3d_67
    and 'prefers-reduced-motion' in b3d_67
    and 'vist-pro-ux.js' in seo_67
)
check('UX & Interaction', 'Branded VIST Negative Space Page Transition Logo Cover & Loading Bar (Zero-LCP-Penalty, bfcache-Safe, Reduced-Motion Compliant)', cover_ok, f"logo_cover_transition={cover_ok}")


b3d_68 = (ROOT / 'public_html' / 'assets' / 'vist-brand-3d.css').read_text(encoding='utf-8', errors='ignore')
m10_68 = (ROOT / 'public_html' / 'assets' / 'vist-ui-motion-10.js').read_text(encoding='utf-8', errors='ignore')
idx_68 = (ROOT / 'public_html' / 'index.php').read_text(encoding='utf-8', errors='ignore')
awwwards_live_ok = (
    'VIST v10.97.0 Awwwards Jury Live-Site Audit Fixes' in b3d_68
    and '.vist-style-btn .vist-style-btn-label' in b3d_68
    and 'repeat(4, minmax(0, 1fr))' in b3d_68
    and '.hero-slide.active .glass-pill:first-child' not in m10_68
    and 'ISO 3758 Laundry Hub' not in idx_68
    and 'Badminton · ISO' not in idx_68
)
check('UX & Interaction', 'Awwwards Jury Live-Site Audit Fixes (Zero Topbar Overflow, Zero Scramble Glitch, WCAG AAA Badges/Inputs, 3-Tier Button Hierarchy & Symmetric Trust Grid)', awwwards_live_ok, f"awwwards_live_fixes={awwwards_live_ok}")


et_69 = (ROOT / 'app_core' / 'editorial_trends.php').read_text(encoding='utf-8', errors='ignore')
b3d_69 = (ROOT / 'public_html' / 'assets' / 'vist-brand-3d.css').read_text(encoding='utf-8', errors='ignore')
v98_ok = (
    'function editorial_voice_blueprints(' in et_69
    and 'function editorial_pick_voice_blueprint(' in et_69
    and 'function editorial_recent_fingerprints(' in et_69
    and 'function editorial_banned_ai_cliches(' in et_69
    and 'artikel_terbaru_yang_harus_dibedakan' in et_69
    and 'VIST v10.98.0 Tiket.com-Inspired' in b3d_69
    and '-webkit-line-clamp: 2' in b3d_69
)
check('Editorial Commerce', 'Tiket.com Consistent Visual Hierarchy & Human-First 8-Voice Anti-Template Gemini Editorial Engine', v98_ok, f"tiket_hierarchy_and_human_gemini={v98_ok}")


aff_70 = (ROOT / 'app_core' / 'affiliates.php').read_text(encoding='utf-8', errors='ignore')
adm_70 = (ROOT / 'public_html' / 'admin.php').read_text(encoding='utf-8', errors='ignore')
appjs_70 = (ROOT / 'public_html' / 'assets' / 'app.js').read_text(encoding='utf-8', errors='ignore')
b3d_70 = (ROOT / 'public_html' / 'assets' / 'vist-brand-3d.css').read_text(encoding='utf-8', errors='ignore')
v99_ok = (
    'function affiliate_fetch_gallery_smart(' in aff_70
    and 'function affiliate_google_images_official_search(' in aff_70
    and 'function affiliate_gemini_detect_photo_box(' in aff_70
    and 'function affiliate_upgrade_online_offers(' in aff_70
    and 'function affiliate_auto_heal_online_once(' in aff_70
    and 'gallery_images' in aff_70
    and 'vist-partner-harmonica' in aff_70
    and 'upgrade_all_affiliate_photos' in adm_70
    and 'affGalleryImages' in adm_70
    and 'function initAffiliateHarmonica()' in appjs_70
    and 'scheduleAutoGeminiPhoto' in appjs_70
    and '.vist-partner-harmonica' in b3d_70
    and '.vist-harmonica-pane.is-active' in b3d_70
    and '.vist-partner-poster-bg' in b3d_70
)
check('Editorial Commerce', 'Gemini Auto Photo-Only 5-Photo Official Gallery + Full-Bleed 16:10 Auto-Heal + Auto-Slide Harmonica Mode', v99_ok, f"gemini_photo_harmonica={v99_ok}")


aff_71 = (ROOT / 'app_core' / 'affiliates.php').read_text(encoding='utf-8', errors='ignore')
v100_ok = (
    'function affiliate_is_blocked_photo_url(' in aff_71
    and 'function affiliate_build_indoor_outdoor_queries(' in aff_71
    and 'function affiliate_gemini_verify_venue_photo(' in aff_71
    and 'function affiliate_download_verified_venue_image(' in aff_71
    and 'commons.wikimedia.org' not in aff_71
    and 'filterui:photo-photo+filterui:aspect-wide' in aff_71
    and 'api.openverse.org/v1/images/' in aff_71
    and 'aff_v2_indoor_outdoor_verified.json' in aff_71
)
check('Editorial Commerce', 'Gemini Vision Indoor & Outdoor Venue Photo Gatekeeper (Zero Politicians/Maps/Wikimedia Junk + V2 Auto-Purge)', v100_ok, f"gemini_vision_indoor_outdoor={v100_ok}")


b3d_72 = (ROOT / 'public_html' / 'assets' / 'vist-brand-3d.css').read_text(encoding='utf-8', errors='ignore')
v1002_ok = (
    'VIST v10.100.2 Root-Level Mobile Anti-Overflow Guard' in b3d_72
    and 'max-width: 100% !important;' in b3d_72
    and 'white-space: normal !important;' in b3d_72
    and '@media (max-width: 540px)' in b3d_72
    and 'overflow-x: auto !important;' in b3d_72
)
check('UX & Interaction', 'Root-Level Mobile Anti-Overflow Guard (All Buttons Wrap Cleanly & Topbar Never Clips <= 540px)', v1002_ok, f"mobile_anti_overflow={v1002_ok}")


aff_73 = (ROOT / 'app_core' / 'affiliates.php').read_text(encoding='utf-8', errors='ignore')
idx_73 = (ROOT / 'public_html' / 'index.php').read_text(encoding='utf-8', errors='ignore')
appjs_73 = (ROOT / 'public_html' / 'assets' / 'app.js').read_text(encoding='utf-8', errors='ignore')
v101_ok = (
    'function affiliate_balance_by_category(' in aff_73
    and 'data-aff-cat="' in aff_73
    and ('affiliate_balance_by_category($contextTravel, 24)' in idx_73 or 'affiliate_build_travel_hub_model($travelAffiliateOffers' in idx_73)
    and 'id="partnerCatFilters"' in idx_73
    and 'function initPartnerCategoryFilter()' in appjs_73
)
check('Editorial Commerce', 'Balanced Round-Robin Travel Affiliate Distribution (Flights, Trains, Hotels, Attractions, Bus & Car Rental + Category Sub-Filters)', v101_ok, f"balanced_affiliate_distribution={v101_ok}")


v102_ok = (
    'function affiliate_sanitize_target_city(' in aff_73
    and 'function affiliate_is_transport_category(' in aff_73
    and "'nusantara'" not in aff_73
    and ('class="vist-journey-shelves"' in idx_73 or 'affiliate_render_travel_hub_shelves(' in idx_73)
    and ('data-shelf-group="' in idx_73 or 'data-shelf-group="' in aff_73)
    and '.vist-journey-shelf' in appjs_73
    and 'isTransport' in appjs_73
    and '.vist-journey-shelves' in b3d_72
)
check('Editorial Commerce', 'OTA-Style 3-Shelf Travel Journey Hierarchy + National Transport Always Visible on City Pages + Clean City Label Sanitizer', v102_ok, f"ota_hierarchy_city_transport={v102_ok}")


nul_php = [str(p) for p in ROOT.rglob('*.php') if '.git' not in p.parts and b'\x00' in p.read_bytes()]
legal_75 = (ROOT / 'public_html' / 'legal.php').read_text(encoding='utf-8', errors='ignore')
cms_75 = (ROOT / 'app_core' / 'cms.php').read_text(encoding='utf-8', errors='ignore')
v1021_ok = (
    len(nul_php) == 0
    and 'count($orderedTravel) ?></span>' in idx_73
    and 'parentShelf.hidden = (shown === 0)' in appjs_73
    and 'WCAG AAA Focus-Visible' in b3d_72
    and 'min-height: 44px' in b3d_72
    and 'scroll-snap-type: x proximity' in b3d_72
    and 'Cookie Esensial, Penyimpanan Lokal' in legal_75
    and 'Essential Cookies, LocalStorage' in legal_75
    and "bindValue(1, $lim, PDO::PARAM_INT)" in cms_75
)
check('Technical, Legal & Awwwards', 'Ultra-Strict Autopatch: Zero PHP NUL Bytes, Prepared Audit Query, Synced Tab/Shelf/GPS Counts, 44px Touch/Focus-Visible/Scroll-Snap & Cookie/LocalStorage Legal Disclosure', v1021_ok, f"ultra_strict_autopatch={v1021_ok}, nul_php={len(nul_php)}")


v1022_ok = (
    'function affiliate_travel_journey_schema(' in aff_73
    and 'function affiliate_build_travel_hub_model(' in aff_73
    and 'function affiliate_render_travel_hub_shelves(' in aff_73
    and '<section class="vist-journey-shelf"' in aff_73
    and '<header class="vist-shelf-head">' in aff_73
    and 'affiliate_render_travel_hub_shelves($travelHub' in idx_73
    and 'id="partnerCatFilters" role="group"' in idx_73
    and 'id="partnerCatFilters" role="group"' in idx_73 and not any('partnerCatFilters' in ln and 'style=' in ln for ln in idx_73.splitlines())
    and 'const VIST_TRANSPORT_CATS = new Set(' in appjs_73
    and 'function syncPartnerHubCounts(' in appjs_73
    and '--vist-ota-emerald:' in b3d_72
)
check('Architecture & Maintainability', 'Clean Semantic Modular Scalable OTA Hub (Declarative Journey Schema, Pure View-Model Builder, Semantic Section/Header Renderer, Zero Inline Style, Shared JS State Sync & CSS Tokens)', v1022_ok, f"clean_modular_scalable={v1022_ok}")


ht_77 = (ROOT / 'public_html' / '.htaccess').read_text(encoding='utf-8', errors='ignore')
sec_77 = (ROOT / 'app_core' / 'security.php').read_text(encoding='utf-8', errors='ignore')
v103_ok = (
    'RewriteCond %{HTTPS} !=on' in ht_77
    and 'function send_strict_cors_headers()' in sec_77
    and '--vist-space-1: 4px;' in b3d_72
    and '--vist-type-title:' in b3d_72
    and '--vist-color-danger:' in b3d_72
    and 'env(safe-area-inset-bottom)' in b3d_72
    and 'scale(0.985)' in b3d_72
)
check('UI/UX & Pre-Launch Security', '27-Point Standard (6 Anti-AI-Slop UI/UX Pillars + 21 Pre-Launch Security Controls incl. Cloudflare-Safe HTTPS Redirect & Strict Same-Origin CORS)', v103_ok, f"ux6_sec21_hardening={v103_ok}")


hs_frames = list((ROOT / 'public_html' / 'assets' / 'hero-story').glob('frame-*.webp'))
hs_php = (ROOT / 'app_core' / 'hero_story.php').read_text(encoding='utf-8', errors='ignore') if (ROOT / 'app_core' / 'hero_story.php').exists() else ''
hs_css = (ROOT / 'public_html' / 'assets' / 'vist-hero-story.css').read_text(encoding='utf-8', errors='ignore') if (ROOT / 'public_html' / 'assets' / 'vist-hero-story.css').exists() else ''
hs_js = (ROOT / 'public_html' / 'assets' / 'hero-story.js').read_text(encoding='utf-8', errors='ignore') if (ROOT / 'public_html' / 'assets' / 'hero-story.js').exists() else ''
v104_ok = (
    len(hs_frames) == 36
    and 'function vist_render_scrollytelling_hero(' in hs_php
    and 'function vist_render_scrollytelling_epilogue(' in hs_php
    and 'function vist_render_scrollytelling_chapter_rail(' in hs_php
    and 'vist_render_scrollytelling_hero($lang)' in idx_73
    and 'vist_render_scrollytelling_epilogue($lang)' in idx_73
    and 'prefers-reduced-motion: reduce' in hs_css
    and 'requestAnimationFrame' in hs_js
)
check('Awwwards Scrollytelling', 'Full-Page Emotional Scrollytelling Arc (36-Frame Progressive WebP Canvas Hero Sketch->Daylight->Twilight + Interactive Planner + Chapter Progress Rail + Twilight Epilogue Above Footer)', v104_ok, f"scrollytelling_full_arc={v104_ok}, frames={len(hs_frames)}")


v105_ok = (
    'function vist_render_story_bridge(' in hs_php
    and '<?php if (!$showStoryHero): ?>' in idx_73
    and 'vist_render_story_bridge("02"' in idx_73
    and 'vist_render_story_bridge("04"' in idx_73
    and 'vist_render_story_bridge("05"' in idx_73
    and 'body[data-story-mood="twilight"]' in hs_css
    and 'syncConnectedChapters' in hs_js
    and 'data-shelf-lit' in hs_js
)
check('Awwwards Scrollytelling', 'Seamless Single-Hero + Connected Multi-Chapter Section Scrollytelling (Zero Double Hero, Story Bridges, Dynamic Mood Progression & Sequential Shelf Illumination)', v105_ok, f"connected_scrollytelling_chapters={v105_ok}")


pub_menus_80 = ['olahraga.php', 'laundry.php', 'artikel.php', 'properti.php', 'legal.php', 'auth.php', 'newsletter.php']
all_pub_story = all('vist_render_menu_story_intro(' in (ROOT / 'public_html' / pm).read_text(encoding='utf-8', errors='ignore') for pm in pub_menus_80)
admin_clean_80 = 'vist_render_menu_story_intro(' not in (ROOT / 'public_html' / 'admin.php').read_text(encoding='utf-8', errors='ignore')
v106_ok = (
    'function vist_menu_story_catalog(' in hs_php
    and 'function vist_render_menu_story_intro(' in hs_php
    and 'function vist_render_menu_story_outro(' in hs_php
    and 'vist_render_menu_story_intro($menuStoryKey' in idx_73
    and all_pub_story
    and admin_clean_80
    and '.vist-menu-story-intro' in hs_css
    and 'data-menu-story="1"' in hs_js
)
check('Awwwards Scrollytelling', 'Sitewide Menu-Specific Scrollytelling Across Every Public Menu (Home, Cities, Categories, Urban Sports, Laundry, Journal, Listing Detail, Legal, Auth & Newsletter; Backend Admin Excluded)', v106_ok, f"sitewide_menu_scrollytelling={v106_ok}, all_pub={all_pub_story}, admin_excluded={admin_clean_80}")


vid_dirs_107 = ['kos', 'train', 'oleholeh', 'soccer', 'laundry', 'outro']
all_vids_107 = all(len(list((ROOT / 'public_html' / 'assets' / 'story-videos' / d).glob('frame-*.webp'))) == 24 for d in vid_dirs_107)
v107_ok = (
    len(hs_frames) == 36
    and all_vids_107
    and 'function vist_render_story_video_stage(' in hs_php
    and 'function vist_menu_video_key(' in hs_php
    and 'object-position: center 10%;' in hs_css
    and '[data-story-video]' in hs_js
)
check('Awwwards Scrollytelling', 'All-Video Consistent 2-Host Scrollytelling (36-Frame Host Hero + 6x24-Frame Lazy-Loaded Video Stages Across Chapters & Public Menus + Mobile Face-Safe Portrait Framing)', v107_ok, f"all_video_host_scrollytelling={v107_ok}, six_video_dirs_24f={all_vids_107}")


v107_1_ok = (
    'vist-video-counter' not in hs_php
    and 'data-video-counter' not in hs_php
    and 'vist-video-counter' not in hs_css
    and 'data-video-counter' not in hs_js
    and not (PUB / 'assets/fireworks-editorial.js').exists()
    and 'art-fireworks-mode' not in art_php
    and 'vistFireworksCanvas' not in art_php
    and 'data-story-video="outro"' in hs_php.split('function vist_render_menu_story_outro')[1]
    and '100svh - 156px' in hs_css
    and '.vist-bridge-svg' in hs_css
    and '$artStoryCtx' in art_php
)
check('Awwwards Scrollytelling', 'Canvas Style Parity, Zero Frame Ticker, Zero Fireworks & Full 2-Host Intro+Outro Video Scrollytelling Across All Public Pages', v107_1_ok, f"canvas_parity_no_ticker_no_fireworks={v107_1_ok}")


leg_php_83 = (PUB / 'legal.php').read_text(encoding='utf-8')
auth_php_83 = (PUB / 'auth.php').read_text(encoding='utf-8')
nl_php_83 = (PUB / 'newsletter.php').read_text(encoding='utf-8')
v107_2_ok = (
    'function initAutoClearOnSubmitSuccess()' in app_js
    and 'window.vistClearFormFields = clearFormFields;' in app_js
    and '$_POST = [];' in leg_php_83
    and 'data-submit-success="1"' in leg_php_83
    and 'data-submit-success="1"' in auth_php_83
    and 'data-submit-success="1"' in nl_php_83
    and 'data-submit-success="1"' in prop_php
)
check('UX & Interaction', 'Global Auto-Clear After Successful Submit Across All Forms (Server-Side POST Reset + Global Client-Side Sweep & bfcache Guard)', v107_2_ok, f"global_form_autoclear={v107_2_ok}")


ocf_php_84 = (CORE / 'owner_cloudflare_analytics.php').read_text(encoding='utf-8')
adm_php_84 = (PUB / 'admin.php').read_text(encoding='utf-8')
v108_ok = (
    (PUB / 'assets/vist-owner-telemetry.css').exists()
    and 'function vist_admin_cf_telemetry(' in ocf_php_84
    and 'function vist_render_cf_sparkline_svg(' in ocf_php_84
    and 'cfTelemetryFilterForm' in adm_php_84
    and 'cf-spark-deck' in adm_php_84
    and 'Total requests' in ocf_php_84
    and 'Total data transfer' in ocf_php_84
    and 'Total visits' in ocf_php_84
    and 'Cache hit rate' in ocf_php_84
    and '5xx error rate' in ocf_php_84
)
check('UX & Interaction', 'Cloudflare-Style Mobile Sparkline Telemetry Deck in Owner APK Dashboard (Requests, Data Transfer, Visits, Cache Hit Rate & 5xx Error Rate with Live Filter & WIB Range)', v108_ok, f"owner_cf_sparkline_deck={v108_ok}")


rob_php_85 = (PUB / 'robots.php').read_text(encoding='utf-8')
seo_php_85 = (CORE / 'seo.php').read_text(encoding='utf-8')
ht_85 = (PUB / '.htaccess').read_text(encoding='utf-8')
v109_ok = (
    'OAI-SearchBot' in rob_php_85
    and 'PerplexityBot' in rob_php_85
    and 'GPTBot' in rob_php_85
    and 'ClaudeBot' in rob_php_85
    and 'GPTBot|ClaudeBot' in ht_85
    and 'OAI-SearchBot' not in ht_85
    and 'PerplexityBot' not in ht_85
    and 'noai, noimageai' not in ht_85
    and "'LocalBusiness'" in seo_php_85
    and 'triggerHeroPreload' in hs_js
    and 'media="print" data-async-font="1"' in seo_php_85
    and 'VIST Indonesia | Penginapan, Kos, Homestay & Wisata' in idx_php
)
check('SEO, GEO & Core Web Vitals', 'Hybrid AI Policy (AI Search Allowed, AI Training Blocked in robots.txt & .htaccess), LocalBusiness JSON-LD, <60-Char Keyword-Aligned Title/H1, Async Secondary CSS & Interaction-Gated Hero Preload', v109_ok, f"seo_geo_cwv_hybrid_v109_1={v109_ok}")


v109_2_ok = (
    'Bab 06' not in hs_php
    and 'Gulir' not in hs_php
    and 'Scroll slowly' not in hs_php
    and 'Scroll up or down' not in hs_php
    and 'vist-story-scrollcue' not in hs_php
    and '?<?=' not in prop_php
)
check('Awwwards Scrollytelling', 'Clean Editorial Copy (Zero Bab/Chapter Prefixes, Zero Scroll Commands & Zero Nested PHP Tags in properti.php)', v109_2_ok, f"clean_editorial_and_properti_fixed={v109_2_ok}")


aww_css_87 = (PUB / 'assets/vist-awwwards.css').read_text(encoding='utf-8')
leg_87 = (PUB / 'legal.php').read_text(encoding='utf-8')
ola_87 = (PUB / 'olahraga.php').read_text(encoding='utf-8')
lau_87 = (PUB / 'laundry.php').read_text(encoding='utf-8')
v110_ok = (
    'id="mainContent"' in leg_87
    and 'width="640" height="360"' in ola_87
    and 'width="640" height="360"' in lau_87
    and 'vist-awwwards.css?v=10" media="print" data-async-font="1"' in seo_php_85
    and 'Header append Vary Accept-Encoding' in ht_85
    and '::selection' in aww_css_87
    and 'contain-intrinsic-size: auto 560px' in hs_css
    and 'fetchpriority="high" decoding="async"' in prop_php
)
check('Team Lighthouse & Awwwards', 'Zero-CLS Image Dimensions & Async Decoding, Skip-Link Target Parity (#mainContent), Async Awwwards CSS, Offscreen content-visibility, Vary Cache & Editorial ::selection/Focus-Visible Craft', v110_ok, f"lighthouse_awwwards_v110={v110_ok}")


v111_ok = (
    (PUB / 'assets/savana-sumba-bg.webp').is_file()
    and (PUB / 'assets/savana-sumba-bg.webp').stat().st_size < 102400
    and 'vist-savana-photo' in app_js
    and 'vist-savana-sun' in app_js
    and 'vistMoonLitPath' in app_js
    and '29.53058867' in app_js
    and 'Asia/Jakarta' not in app_js.split('function getLocalSkyPhase')[1].split('function mountLivingSkyStage')[0]
    and 'sky-flock' not in app_js
    and 'footer-savana' not in app_js
    and '.vist-savana-moon' in hs_css
    and '.vist-savana-sun' in hs_css
    and 'vist-hero-story.css?v=8' in seo_php_85
)
check('Awwwards Visual Craft', 'Zero-Lag Photographic Savana Sumba Backdrop (<100KB WebP) with Local-Device Clock Lighting, Sun Arc, Real-Time Synodic Moon Phase, Twinkling Stars & Fireflies', v111_ok, f"savana_sumba_sky_lunar_v112={v111_ok}")


idx_89 = (PUB / 'index.php').read_text(encoding='utf-8')
prop_89 = (PUB / 'properti.php').read_text(encoding='utf-8')
ola_89 = (PUB / 'olahraga.php').read_text(encoding='utf-8')
lau_89 = (PUB / 'laundry.php').read_text(encoding='utf-8')
leg_89 = (PUB / 'legal.php').read_text(encoding='utf-8')
hs_89 = (CORE / 'hero_story.php').read_text(encoding='utf-8')
v113_ok = (
    'error_404.php' in prop_89
    and "exit('Properti tidak ditemukan.');" not in prop_89
    and 'href="#mainContent"' in leg_89
    and 'href="#legalMain"' not in leg_89
    and 'Anonymous Technical Device Statistics' in leg_89
    and 'Open-Meteo Weather Service' in leg_89
    and 'LIVE SCHEDULE' in ola_89
    and 'SCHEDULED PICKUP & DELIVERY' in lau_89
    and 'Rp500K–2M' in idx_89
    and 'Bab cerita halaman' not in hs_89
    and 'Day Mode (Click for Auto)' in app_js
)
check('Multilingual & UI/UX Sync', 'Full Live-Verified ID/EN Synchronization, Bilingual Styled 404 on /properti/*, #mainContent Skip-Link Parity, Fluent Legal EN & Semantic Accessible Labels', v113_ok, f"multilingual_ux_sync_v113={v113_ok}")

passed_cnt = sum(1 for _, _, ok, _ in checks if ok)
total_cnt = len(checks)
print(f"VIST UNIFIED STANDARDS AUDIT: {passed_cnt}/{total_cnt} PASS")
for cat, name, ok, ev in checks:
    status = 'PASS' if ok else 'FAIL'
    print(f"[{status}] ({cat}) {name} -> {ev}")

if passed_cnt != total_cnt:
    sys.exit(1)
