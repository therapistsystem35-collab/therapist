# Public Pages UI/UX Audit — July 22, 2026

## Summary

The public marketing pages are structurally solid: titles, language attributes, shared nav/footer, focus styles, and most semantic scaffolding are already in place. I found 11 issues worth tracking in Phase 2: 5 Medium and 6 Low, with no clear High-severity blockers in this pass. The main themes are shared design-token drift away from the locked palette, inconsistent reduced-motion behavior, one real IA defect on Contact (`#privacy` dead link), and a few keyboard/mobile polish gaps rather than outright broken layouts.

## Home

### Issues found

- [Severity: Medium] Hidden cinematic destination links create invisible tab stops before the main content — [resources/views/public/home.blade.php:165](resources/views/public/home.blade.php:165) and [public/css/filament/public/home.css:965](public/css/filament/public/home.css:965) — the links are clipped to a 1px box until focus, so keyboard users encounter navigation targets with no visible resting state — Suggested fix: keep those links visibly rendered in a compact card/list treatment, or remove them from tab order until a visible state is available.
- [Severity: Medium] Reduced-motion users still inherit smooth scrolling from shared CSS — [public/css/filament/public/home.css:40](public/css/filament/public/home.css:40) and [public/css/filament/public/home.css:2070](public/css/filament/public/home.css:2070) — internal anchor navigation can still animate despite a reduced-motion preference, which is an accessibility inconsistency — Suggested fix: gate `scroll-behavior: smooth` behind `prefers-reduced-motion: no-preference`, or override it in shared reduce-mode rules.
- [Severity: Low] Shared public-page chrome already exceeds the locked palette before page-specific CSS layers add more variation — [public/css/filament/public/home.css:1](public/css/filament/public/home.css:1) and [public/css/filament/public/home.css:45](public/css/filament/public/home.css:45) — extra brand shades and hardcoded neutrals make later cross-page polish harder to keep consistent — Suggested fix: collapse shared color usage to a small semantic layer derived strictly from the locked token set.

### N/A categories

- Forms & inputs — no form is present on the Home page.

## About Us

### Issues found

- [Severity: Low] The connection map drops support-node text labels below 380px and falls back to icon-only chips — [public/css/filament/public/about.css:1050](public/css/filament/public/about.css:1050) — the overall diagram still has an accessible label, but the visual meaning of Appointments/Records/Sessions/Reports becomes less clear on the smallest screens — Suggested fix: keep abbreviated labels visible, or add a stacked legend below the diagram at the smallest breakpoint.
- [Severity: Low] About-specific neutrals and surface treatments drift from the shared locked palette — [public/css/filament/public/about.css:1](public/css/filament/public/about.css:1), [public/css/filament/public/about.css:94](public/css/filament/public/about.css:94), and [public/css/filament/public/about.css:782](public/css/filament/public/about.css:782) — the page feels adjacent to the system rather than fully inside it — Suggested fix: replace bespoke neutrals with shared semantic tokens already defined in the public shell.

### N/A categories

- Forms & inputs — no form is present on the About Us page.

## Contact Us

### Issues found

- [Severity: Medium] “Privacy information” links point to a non-existent `#privacy` anchor on the Policies page — [resources/views/public/contact.blade.php:213](resources/views/public/contact.blade.php:213), [resources/views/public/contact.blade.php:264](resources/views/public/contact.blade.php:264), and [resources/views/public/policies.blade.php:27](resources/views/public/policies.blade.php:27) — users looking for privacy details are sent to the top of a long page instead of the intended section — Suggested fix: add a real privacy section id on Policies, or retarget both links to the first relevant existing anchor.
- [Severity: Medium] Validation is primarily post-submit; there is no inline pre-submit guidance or live field feedback beyond native browser behavior — [resources/views/public/contact.blade.php:58](resources/views/public/contact.blade.php:58), [resources/views/public/contact.blade.php:91](resources/views/public/contact.blade.php:91), and [public/js/filament/public/contact.js:4](public/js/filament/public/contact.js:4) — users only get actionable correction cues after a roundtrip, which slows form completion on mobile and for longer messages — Suggested fix: add lightweight inline validation/hint states on blur/input while keeping server validation authoritative.
- [Severity: Low] Reduced-motion mode still animates the submit indicator indefinitely — [public/css/filament/public/contact.css:450](public/css/filament/public/contact.css:450) — the fallback pulse is gentler than a spinner, but it is still avoidable motion during a waiting state — Suggested fix: switch reduced-motion mode to a static icon plus “Sending…” text.
- [Severity: Low] Contact introduces page-specific body/error colors outside the locked palette — [public/css/filament/public/contact.css:3](public/css/filament/public/contact.css:3), [public/css/filament/public/contact.css:74](public/css/filament/public/contact.css:74), and [public/css/filament/public/contact.css:207](public/css/filament/public/contact.css:207) — this weakens consistency with the shared public-page shell — Suggested fix: map supporting and error colors to shared semantic tokens derived from the locked set.

### N/A categories

- Performance & loading — no distinct Contact-specific loading issue stood out beyond the shared CSS/font concerns already covered elsewhere.

## Policy

### Issues found

- [Severity: Low] Policies-specific neutrals and table surfaces rely on many hardcoded values outside the locked palette — [public/css/filament/public/policies.css:1](public/css/filament/public/policies.css:1), [public/css/filament/public/policies.css:111](public/css/filament/public/policies.css:111), [public/css/filament/public/policies.css:541](public/css/filament/public/policies.css:541), and [public/css/filament/public/policies.css:580](public/css/filament/public/policies.css:580) — this page reads as visually related, but not fully governed by the same design system as the rest of the site — Suggested fix: normalize the page’s neutral/background/table colors through shared semantic tokens.
- [Severity: Low, borderline Medium] Draft placeholders are distributed throughout otherwise production-styled legal content — [resources/views/public/policies.blade.php:45](resources/views/public/policies.blade.php:45), [resources/views/public/policies.blade.php:57](resources/views/public/policies.blade.php:57), [resources/views/public/policies.blade.php:147](resources/views/public/policies.blade.php:147), and [resources/views/public/policies.blade.php:328](resources/views/public/policies.blade.php:328) — the draft notice helps, but repeated inline `[PLACEHOLDER]` and `[PROPOSED — confirm]` markers still interrupt trust scanning on a public-facing page — Suggested fix: consolidate unresolved items into a clearly separated draft appendix or visually de-emphasize placeholder markers relative to the main copy.

### N/A categories

- Forms & inputs — no user input form is present on the Policy page.

## Cross-page issues

- [Severity: Medium] Reduced-motion handling is inconsistent across the public pages — [public/css/filament/public/home.css:40](public/css/filament/public/home.css:40), [public/css/filament/public/about.css:1062](public/css/filament/public/about.css:1062), [public/css/filament/public/contact.css:450](public/css/filament/public/contact.css:450), and [public/css/filament/public/policies.css:1034](public/css/filament/public/policies.css:1034) — About and Policy explicitly neutralize smooth scrolling, while Home and Contact do not, so the same user preference produces different behavior page to page — Suggested fix: move the reduced-motion policy into shared CSS instead of patching it per page.
- [Severity: Medium] Shared button states are incomplete/inconsistent — [public/css/filament/public/home.css:185](public/css/filament/public/home.css:185) and [public/css/filament/public/contact.css:223](public/css/filament/public/contact.css:223) — hover and focus are defined, but shared buttons do not expose a clear `:active` treatment and disabled treatment exists only for the Contact submit button — Suggested fix: standardize default/hover/focus/active/disabled states for primary, secondary, and nav buttons in the shared layer.
- [Severity: Low] Editorial casing drifts across shared navigation and CTAs — [resources/views/partials/public-nav.blade.php:10](resources/views/partials/public-nav.blade.php:10), [resources/views/public/about.blade.php:42](resources/views/public/about.blade.php:42), and [resources/views/public/policies.blade.php:353](resources/views/public/policies.blade.php:353) — examples include `Contact Us` in navigation vs `Contact us` in CTAs, plus `Back to home` alongside title-case page labels — Suggested fix: adopt one casing convention for page names and CTA verbs across the public site.
- [Severity: Low] The shared public token layer is already broader than the locked palette the audit was asked to enforce — [public/css/filament/public/home.css:1](public/css/filament/public/home.css:1) — page-specific CSS then adds more one-off values, increasing drift and maintenance cost — Suggested fix: establish a minimal semantic token layer derived from the locked six colors, then refactor pages to consume only that layer.

## Recommended fix order

1. Fix the Contact → Policies dead `#privacy` links.
2. Move reduced-motion behavior into shared public CSS so Home, Contact, About, and Policy all behave the same.
3. Make Home’s cinematic destination links visibly discoverable for keyboard users instead of clipped hidden tab stops.
4. Standardize shared button states, especially `:active` and disabled treatments.
5. Add inline pre-submit guidance/validation behavior to the Contact form.
6. Tighten the shared token system, then remove page-specific color drift in Home/About/Contact/Policy CSS.
7. Simplify Policies draft placeholder presentation so the page scans more cleanly in public contexts.
8. Clean up remaining low-severity copy and smallest-breakpoint polish items.
