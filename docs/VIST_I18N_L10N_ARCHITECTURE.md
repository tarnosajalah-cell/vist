# VIST Multilingual i18n & L10n Architecture (`v10.76.0`)

## 1. Centralized Locale Registry & Language Negotiation (`app_core/i18n.php`)
- **Precedence Order**: Explicit URL `?lang=` parameter (validated against `i18n_active_codes()`) -> active PHP session `$_SESSION['_lang']` -> persistent `SameSite=Lax` cookie `__hn_lang` (180 days) -> **RFC 9110 weighted `Accept-Language` negotiator (`i18n_negotiate_accept_language`)** -> safe default `'id'`.
- **Cache & Proxy Safety**: Emits `Vary: Cookie, Accept-Language` and `Content-Language: <BCP47>` (`id-ID` / `en-US`) so CDN and browser caches never serve mismatched language variants.
- **Safe Multi-Level Fallback**: `t($key, $params)` resolves `active_lang -> en -> id -> $key`, preventing blank labels or raw crashes if a future locale is partially translated.

## 2. Regional Formatting, Pluralization & Unicode/Bidi Support
- **Grammatical Pluralization**: `t_plural($singularKey, $pluralKey, $count)` supports singular/plural grammar (`1 property available` vs `5 properties available`) alongside `{placeholder}` interpolation.
- **Regional Formatters**:
  - `l10n_number()`: Locale-specific decimal and thousands separators (`1.500.000` in ID vs `1,500,000` in EN).
  - `l10n_currency()`: Authentic currency notation (`Rp 1.500.000` in ID vs `IDR 1,500,000` in EN).
  - `l10n_date()`: Native localized month names (`1 Januari 2027` in ID vs `January 1, 2027` in EN) anchored explicitly to `Asia/Jakarta` (WIB).
  - `l10n_distance()`: Metric distance formatting (`450 m` / `1,4 km` in ID vs `1.4 km` in EN).
- **Unicode & Bidirectional Layout (LTR/RTL)**: `i18n_is_rtl()` and `i18n_dir()` plus `[dir="rtl"]` logical mirrors and `unicode-bidi: plaintext` in `public_html/assets/vist-awwwards.css` ensure mixed-script user content (Latin, Arabic, CJK) renders cleanly without layout corruption.

## 3. Multilingual SEO (`app_core/seo.php`) & Accessible Language Switcher (`app_core/ui_components.php`)
- **Clean `hreflang` Matrix**: Strips any stale `lang=` query parameter before emitting `hreflang="id-ID"`, `hreflang="id"`, `hreflang="en"`, and `hreflang="x-default"`, paired with `og:locale` and `og:locale:alternate`.
- **Accessible Switcher**: Uses native language names in `aria-label`/`title` (`Bahasa Indonesia`, `English`), `hreflang`, and `aria-current="true"` on the active locale.

## 4. Translation Quality Assurance (TQA) Protocol
- **Automated Parity Gate**: `scripts/audit_vist_unified_standards.py` verifies 100% key parity between `id` and `en` dictionaries in `app_core/i18n.php` (0 missing keys).
- **Linguistic & Cultural Review Checklist (Pre-Release for Any New Locale)**:
  1. Native-speaker review for natural phrasing (zero literal word-for-word translation).
  2. Terminology glossary consistency across all 8 hospitality verticals (`Kos`, `Homestay`, `Apartemen`, `Penginapan`, `Oleh-Oleh`, `Rental Kendaraan`, `Olahraga Urban`, `Laundry`).
  3. UI expansion test (+30% string length headroom) and RTL mirror check before activating any new locale in `i18n_supported_locales()`.
