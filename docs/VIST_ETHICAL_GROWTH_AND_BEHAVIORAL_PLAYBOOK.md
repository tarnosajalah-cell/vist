# VIST Ethical Growth, Behavioral Science & CRO Playbook (`v10.75.0`)

## 1. Core Ethical Guardrails (Non-Negotiable)
Every growth, copywriting, and interface decision on VIST (`vist.my.id`) must uphold **Transparency, Informed Consent, Autonomy, Fairness, Privacy by Design, Non-Deception, Accessibility, and Long-Term Trust**:
- **Strictly Prohibited**: Fake countdown timers, fabricated "only 1 room left" scarcity, synthetic reviews/testimonials, hidden fees, confirmshaming copy, or manipulative popups.
- **Hypothesis-Driven Mindset**: Every behavioral principle below is treated as a testable hypothesis to be validated with real user telemetry, never as a guaranteed conversion formula.

## 2. Applied Behavioral Architecture Across VIST

| Pillar | Applied Principles in VIST | Concrete Implementation | Primary KPI to Measure |
| :--- | :--- | :--- | :--- |
| **1. Attention** | Von Restorff, Salience, Processing Fluency, Picture Superiority | Single primary CTA hierarchy (`.btn-wa` / `.btn-primary`), high-contrast hero photography, 68ch Medium reading column | Hero-to-search CTR, scroll depth |
| **2. Pricing** | Partitioned Pricing, Mental Accounting, Pain of Paying | Interactive cost estimator with explicit `Rp 0 komisi VIST` line + honest monthly-to-daily equivalent (`~Rp XX.XXX / hari`) in `tabular-nums` | Estimator engagement -> WhatsApp CTR |
| **3. Persuasion** | Authority, Brand Consistency, Trust Transfer, Pratfall Honesty | Explicit safety guide & report-listing links right inside the decision sidebar; verified owner name and direct contact | Inquiry completion rate, report-to-trust ratio |
| **4. Decision** | Hick's Law, Paradox of Choice, Default Effect, Autonomy | Strict 1-category isolation across 8 verticals (zero mixed fields); neutral default filters; "bebas tanya & survei dulu tanpa komitmen bayar" | Listing form completion rate, bounce rate |
| **5. Motivation** | Goal Gradient Effect, Self-Relevance, Empathy | Live `Kelengkapan Info` progress meter (`0-100%`) + draft autosave recovery on `dashboard.php` | Owner publish conversion rate |
| **6. Communication** | Concrete Language, Cognitive Ease, Question-Behavior Effect, Storytelling | 1-tap contextual quick-question chips (`Tanya ketersediaan`, `Cek rincian biaya`, `Jadwalkan survei`) + Medium-style narrative essays | WhatsApp prefill click-through rate |
| **7. Experience** | Peak-End Rule, Customer Effort, Service Recovery | Debounced 600ms draft preservation, automatic POST loading state, global offline/reconnecting banner | Form abandonment rate, error recovery rate |
| **8. Digital Design** | Cognitive Load, Miller's Law, Gestalt, Fitts's Law, Progressive Disclosure | 4px spacing tokens, 44x44px touch floor, Golden Ratio `1.618fr : 1fr` detail split, native `<details class="vist-disclosure">` | Mobile INP, tap error rate, task time |
| **9. Brand** | Brand Authenticity, Word-of-Mouth, Network Effect | 1-tap WhatsApp/native share pills with preformatted transparent price + city summary; zero third-party jargon | Organic share rate, direct/returning traffic |
| **10. Ethics** | Privacy by Design, Non-Deception, Accessibility (WCAG 2.2 AA) | Zero third-party invasive trackers, `.skip-link`, `:focus-visible`, `prefers-reduced-motion`, non-color-only alerts | Accessibility audit pass rate, repeat visits |

## 3. Recommended A/B Test Backlog (Post-Deploy)
Run one controlled experiment at a time with sufficient sample size before declaring a winner:
1. **Hypothesis A (Mental Accounting)**: Showing daily equivalent (`~Rp XX.XXX / hari`) under monthly kos/apartemen prices increases qualified WhatsApp inquiries without raising bounce rate.
2. **Hypothesis B (Question-Behavior Effect)**: Offering 3 one-tap question chips above the WhatsApp CTA increases inquiry click-through rate and owner reply rate compared to a generic greeting.
3. **Hypothesis C (Goal Gradient)**: Highlighting the `Kelengkapan Info` progress bar + automatic draft recovery increases first-time owner listing publish rate on mobile 4G networks.
