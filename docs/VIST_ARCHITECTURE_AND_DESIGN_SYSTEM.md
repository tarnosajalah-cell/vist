# VIST (`vist.my.id`) Architecture, Design System & QA Reference (`v10.72.0`)

## 1. Layered System Architecture
VIST uses a lean, modular, zero-framework PHP 8.0-8.3 Native + MySQL PDO architecture designed for shared cPanel LiteSpeed hosting with Cloudflare Free edge caching and Rp 0 recurring infrastructure cost.

- **Presentation Layer (`public_html/`)**: Semantic server-rendered HTML5 views (`index.php`, `properti.php`, `artikel.php`, `dashboard.php`, `auth.php`, `legal.php`, `olahraga.php`, `laundry.php`, `sitemap.php`, `feed.php`, `robots.php`) with progressive enhancement via `assets/app.js` and conditional `assets/fireworks-editorial.js`.
- **Shared UI & SEO Layer (`app_core/ui_components.php`, `app_core/seo.php`)**: Centralized topbar, horizontal service tabs, single-row mobile navigation, unified footer, OpenGraph, JSON-LD structured data, and global stylesheet/token loading.
- **Domain & Business Rules (`app_core/`)**:
  - `property_suite.php`: Strict 8-category hospitality isolation (`kos`, `homestay`, `apartemen`, `penginapan`, `oleh-oleh`, `rental`, `olahraga-urban`, `laundry`), tier pricing, and idempotent schema index auto-migration.
  - `editorial_calendar_engine.php` + `editorial_trends.php`: Indonesian WIB (`Asia/Jakarta`) national calendar intelligence, Medium-style Editorial Pro standard (3,000-char minimum floor, 5,000-15,000 target tiers), and Google Trends ID blending.
  - `security.php`: Prepared PDO statements (`ATTR_EMULATE_PREPARES => false`), CSRF token verification, rate limiting, Cloudflare Turnstile support, and secure session/cookie defaults.
- **Persistence Layer (`app_core/schema.sql`)**: MySQL InnoDB tables with composite multi-tenant scale indexes (`idx_props_owner_created`, `idx_props_cat_city_price`, `idx_photos_prop_cover`).

## 2. Design System Tokens (`public_html/assets/vist-awwwards.css`)
- **Spatial Scale (4px base)**: `--vist-space-1` (4px) through `--vist-space-8` (64px).
- **Modular Fluid Typography (~1.25 ratio)**: `--vist-text-xs` to `--vist-text-2xl` using `clamp()`, body line-height `1.62`, tight heading line-height `1.22`, readable measure `68ch`, and `font-variant-numeric: tabular-nums` enforced across all price/KPI/estimate elements.
- **Motion System**: `--vist-dur-hover: 130ms`, `--vist-dur-control: 160ms`, `--vist-dur-dropdown: 210ms`, `--vist-dur-modal: 280ms`, `--vist-dur-transition: 360ms`, easing `cubic-bezier(0.22, 1, 0.36, 1)`, strictly disabled under `prefers-reduced-motion: reduce`.
- **Responsive Grid & Touch Targets**: 12-column desktop / 8-column tablet / 4-column mobile utility grid (`.vist-grid-12`), `overflow-x: clip`, and `min-height: 44px` on coarse-pointer/mobile interactive controls (Fitts's Law).

## 3. UX Resilience & Accessibility (WCAG 2.2 AA)
- **Skip Navigation & Landmarks**: `.skip-link` to `#mainContent` / `#legalMain` across public views, visible `:focus-visible` 2px outlines, semantic `<header>`, `<nav>`, `<main>`, `<article>`, `<footer>`.
- **Live Feedback & Recovery**:
  - Global offline/reconnecting status banner (`role="status" aria-live="polite"`) in `app.js`.
  - Owner listing form draft preservation and recovery (`localStorage`, debounced 600ms autosave for non-sensitive listing fields) in `dashboard.php`, preventing data loss on accidental refresh or flaky mobile connections.
  - `role="alert"` / `aria-live="polite"` feedback on authentication and discussion forms.

## 4. Security & Multi-Tenant Integrity
- Every owner mutation (`UPDATE`/`DELETE` on `properties` and `property_photos`) enforces server-side `AND owner_id = ?` scoping verified in sandbox IDOR simulation (0/1,000 cross-tenant breaches).
- All SQL queries use PDO prepared statements; all HTML output is escaped via `e()`.
- CSRF tokens required on all state-changing POST routes; `.github/` workflows are excluded from release ZIP archives.

## 5. Verified Sandbox Evidence & Known Limitations
- **Verified in Sandbox**:
  - 10,000 multi-tenant x 8-category SQLite3 stress test (10,000 listings, 20,000 tiers): 0 cross-category leaks, 0/1,000 IDOR breaches, indexed lookup latencies `0.033-0.082 ms`, 10K sitemap scan `7.634 ms`.
  - Static PHP header/structure check across 54 PHP files, `node --check` syntax validation across all external JS files (`app.js`, `sw.js`, `fireworks-editorial.js`), CSS token verification, and ZIP CRC integrity check.
- **Known Limitations (Requires Live Device/Browser Verification Post-Deploy)**:
  - Synthetic/static audits cannot substitute for real-world Chrome Lighthouse or CrUX field tests on mid-range Android devices over 4G; run PageSpeed Insights on `vist.my.id`, `/artikel`, and `/properti/...` after cPanel deployment to verify live LCP (`<= 2.5s`), INP (`<= 200ms`), and CLS (`<= 0.1`).
  - Manual screen-reader walkthrough (TalkBack on Android / NVDA on desktop) and Google Search Console URL inspection should be re-validated after pushing `v10.72.0`.

## 6. Atomic Design & 24 UI Principles Mapping (`v10.73.0`)
- **Atoms**: Semantic tokens (`--vist-space-*`, `--vist-text-*`, `--vist-dur-*`), light/dark functional colors (`--vist-success`, `--vist-warning`, `--vist-danger`, `--vist-info`), corrected light-mode `--accent-hover: #115E59`, button hierarchy (`.btn-primary`, `.btn`, `.btn-ghost`, `.btn-danger`), tabular numerals, and `:disabled` / `.is-loading` / `[readonly]` / `[aria-invalid="true"]` states.
- **Molecules**: Non-color-only semantic alerts (`.alert` with 4px left border), `<details class="vist-disclosure">` progressive disclosure, `.vist-draft-bar` recovery bar, `.vist-net-banner` offline indicator, and 44x44px touch controls.
- **Organisms & Templates**: Golden Ratio detail layout (`.detail-grid` / `.vist-golden-split` at `1.618fr : 1fr`), Rule-of-Thirds grid (`.vist-thirds-grid`), 12/8/4-column fluid grid (`.vist-grid-12`), horizontal swipeable navigation with right fade signifier, and isolated 8-category owner listing studio.
