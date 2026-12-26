# VIST — Commercial Open-Source License & Attribution Manifest

All core software, typography, and brand vector elements in VIST (`vist.my.id`) use permissive, commercial-safe open-source licenses or original geometry with zero copyleft (GPL/AGPL) or proprietary font dependencies.

## 1. Brand Logo & Icons (`#30-L`)
- **Icon Geometry (`icon.svg`, `favicon.ico`, `icon-192.png`, `icon-512.png`, `apple-touch-icon.png`)**: Original custom geometric vector artwork (squircle, map pin, dual-tone keyhole). Free for unrestricted commercial use and trademark registration (PDKI DJKI / WIPO).
- **Logo Combination Mark (`logo-vist-30l.svg`, `vist_logo_30L_djki_wipo.png`)**:
  - Typography: **Inter** (ExtraBold & SemiBold) by Rasmus Andersson — licensed under **SIL Open Font License 1.1 (OFL-1.1)** (commercial use permitted, no royalty, no attribution required on logos).
  - SVG glyphs are converted to pure vector `<path>` outlines with zero external font dependencies.

## 2. Web Typography
- **Plus Jakarta Sans** (Tokotype) — **SIL Open Font License 1.1 (OFL-1.1)** (commercial use permitted).
- **Outfit** (Rodrigo Fuenzalida / Outfit.io) — **SIL Open Font License 1.1 (OFL-1.1)** (commercial use permitted).
- Generic fallback only (`system-ui, sans-serif`); zero proprietary font families (`Arial`, `Helvetica`, `SF Pro`) referenced.

## 3. Source Code & Frameworks
- **Web Backend & Frontend (`app_core/`, `public_html/`, `scripts/`)**: 100% native PHP, vanilla JavaScript, and pure CSS — **MIT License** (zero third-party JS/CSS/Composer/NPM dependencies).
- **Footer Security Badges**: Original inline geometric SVG paths.
- **VIST Owner Android App (`android_owner_app/`)**: Kotlin + AndroidX + Material Components — **Apache License 2.0** (commercial use permitted).

## 4. Third-Party Services (Optional Runtime Integrations)
- **Cloudflare / Cloudflare Turnstile**: Free/Commercial tier per Cloudflare Terms of Service.
- **Google Fonts / Google Analytics / IndexNow**: Standard public web APIs per respective Terms of Service.
- **Wilayah Indonesia Data (`wilayah-id.json`)**: Standard Indonesian administrative division names/codes (public administrative reference data).

## Anti-Cloning & DMCA Copyright Guard
- **Components:** Domain-Lock Mirror Guard (`app.js`), Host Verification & Site-Cloner Guard (`app_core/waf.php`), Anti-Hotlink Rules (`public_html/.htaccess`), and Self-Hosted Copyright/DMCA Vector Badge.
- **License:** MIT License (100% original open-source code, free for commercial use, zero proprietary third-party scripts).
