# Homepage How It Works Section Audit - 2026-08-15

## Scope

Phase 1 read-only recon for adding a three-step "How to get started" section directly below the public homepage plans preview.

No product code was changed. No tests were run in this phase because the request stops at recon.

## Plans Section Location

- Homepage view: `resources/views/public/home.blade.php`.
- Controller: `app/Http/Controllers/PublicSite/HomeController.php:13-17` renders `public.home` and passes `plansPreview` from `SubscriptionPlanPreviewService`.
- The homepage includes the plans partial at `resources/views/public/home.blade.php:524-527`.
- The next section after plans is the final CTA at `resources/views/public/home.blade.php:529-555`.
- Therefore the new section should be inserted after line 527 and before the final CTA block at line 529.

The plans section itself lives in `resources/views/partials/public-subscription-plans.blade.php:24-195` and only renders when `$plans !== []`.

- Section wrapper: `<section class="tl-section tl-section--plans" id="plans">` at `resources/views/partials/public-subscription-plans.blade.php:24-25`.
- Heading wrapper: `<div class="tl-section__heading tl-reveal">` at lines 26-29.
- Plans root: `<div class="tl-public-plans" id="tl-public-plans">` at line 31.
- Billing bar: `.tl-public-plans__billing-bar` with `data-reveal` at lines 31-49.
- Plan cards: `.tl-public-plans__card` articles with `data-plan-id` and `data-reveal` at lines 60-141.
- Custom card: `.tl-public-plans__card--custom` with `data-reveal` at lines 145-190.
- JSON payload for billing JS: `#tl-plans-payload` at line 194.

Spacing conventions are centralized in `public/css/public-home.css`.

- `.tl-section` uses `padding-block: var(--hp-section-gap)` and `padding-inline: var(--hp-content-pad)` at `public/css/public-home.css:89-93`.
- `--hp-section-gap` is `3.5rem` by default, `2.75rem` at `max-width: 960px`, and `2.25rem` at `max-width: 600px` (`public/css/public-home.css:29-33`, `1620-1622`, `1800-1802`).
- Section headings use max width `42rem`, centered text, and `margin-bottom: 2rem` at `public/css/public-home.css:95-100`, reduced at tablet/mobile (`1728-1730`, `1879-1881`).
- The current section rhythm is tinted features, white bridge, tinted testimonials, white plans, white CTA (`public/css/public-home.css:125-147`).

## Existing Tone And Voice

The public site copy is calm, direct, clinical, and workflow-oriented. It avoids aggressive marketing claims and focuses on organization, access boundaries, and practice operations.

Representative homepage copy:

- Hero eyebrow: "Connecting therapists and patients through organized care." (`resources/views/public/home.blade.php:88`).
- Hero headline: "The organized way to run your practice." (`resources/views/public/home.blade.php:90-92`).
- Hero support names concrete objects: patient records, treatment plans, appointments, progress, admin time, treatment time (`resources/views/public/home.blade.php:94-98`).
- Feature heading: "Everything your practice needs in one workspace." (`resources/views/public/home.blade.php:257-260`).
- Plans heading: "A plan for the size of your practice." (`resources/views/partials/public-subscription-plans.blade.php:26-29`).
- Final CTA clarifies provisioned onboarding: "We onboard a small number of practices at a time and configure each workspace personally." (`resources/views/public/home.blade.php:536-540`).

About and Contact reinforce the same tone:

- About hero: "Care works better when everything stays connected." (`resources/views/public/about.blade.php:36-39`).
- About trust copy emphasizes role boundaries and appropriate access (`resources/views/public/about.blade.php:156-160`, `168-183`).
- Contact intro: "Send a message about access, plans, or the platform. We read every enquiry." (`resources/views/public/contact.blade.php:36-40`).
- Contact aside explicitly says therapist accounts are created through approved onboarding and there is no public signup (`resources/views/public/contact.blade.php:274-280`).
- Policies also state accounts are created by invitation, with admins creating therapist accounts and activation/sign-in accepting terms (`resources/views/public/policies.blade.php:301`).

Copy recommendation for Phase 2 should preserve the requested three-step meaning without implying self-serve registration:

- Section kicker: `Getting started`
- Heading: `Start with a guided setup.`
- Lead: `Tell us about your practice, and we will provision the workspace before your first login.`
- Step 1 title: `Contact Us`
- Step 1 copy: `Send a short enquiry so our team can confirm fit and prepare your clinic account.`
- Step 2 title: `Activate Your Account`
- Step 2 copy: `When setup is ready, use your activation link to set a password and sign in.`
- Step 3 title: `Manage Your Patients`
- Step 3 copy: `Add patients, schedule sessions, and keep daily practice work in one workspace.`

## Existing Step-Based Patterns

There is no active step sequence markup on the current public homepage. The page currently uses:

- Hero handoff cards linked by a decorative thread (`resources/views/public/home.blade.php:111-170`).
- Feature wheel options and preview panels (`resources/views/public/home.blade.php:262-349`).
- Problem-to-solution rows with Heroicons and right arrows (`resources/views/public/home.blade.php:369-472`).
- Plan cards with check icons and CTA buttons (`resources/views/partials/public-subscription-plans.blade.php:108-140`).

There are legacy shared public styles for `.tl-steps` and `.tl-step` in `public/css/filament/public/home.css:1512-1551`, with a mobile collapse at `public/css/filament/public/home.css:2077-2087`. However, current public Blade files do not render `.tl-steps` or `.tl-step`; the new homepage uses the newer `public/css/public-home.css` layer for homepage-specific sections. The About CSS comments mention circular badges matching a homepage `.tl-step__icon` (`public/css/filament/public/about.css:438`), but no such current homepage selector exists in `public/css/public-home.css`.

Filament/panel step-like UI is unrelated to this public marketing surface. Search hits include pagination, exercise instruction steps, case exam labels, and form `step` attributes. Those are panel workflow controls, not reusable public marketing components.

Recommendation: create a small homepage-scoped pattern in `public/css/public-home.css` rather than reuse legacy `.tl-step` names from `public/css/filament/public/home.css`. This avoids coupling the new section to old public-home scaffolding and keeps the implementation aligned with the current homepage naming style, e.g. `.tl-start-steps`, `.tl-start-step`, or `.tl-onboarding`.

## Color Tokens

The public homepage loads two CSS layers:

- Shared public nav/footer/button/token layer: `css/filament/public/home.css` at `resources/views/public/home.blade.php:37-38`.
- Homepage-specific layout and section layer: `css/public-home.css` at `resources/views/public/home.blade.php:40-41`.

`public/css/public-home.css` explicitly says color tokens live in `home.css :root` and that homepage CSS only defines geometry, spacing, and shadow tokens (`public/css/public-home.css:23-28`).

Core shared color tokens live in `public/css/filament/public/home.css:17-96`, including:

- Brand: `--tl-blue`, `--tl-green`, darkened variants, soft/tint variants.
- Surfaces/text: `--tl-surface`, `--tl-page-bg`, `--tl-text`, `--tl-text-secondary`, `--tl-border`.
- Marketing: `--marketing-ink`, `--marketing-accent`, `--marketing-accent-soft`, `--marketing-surface`, `--marketing-muted`.
- Hero/solid: `--hero-grad-*`, `--hero-accent-green`, `--hero-cream`, `--tl-section-solid-blue`, `--tl-section-solid-green`, `--tl-on-solid`, `--tl-on-solid-muted`.

Homepage-specific tokens in `public/css/public-home.css:29-45` include:

- Layout: `--hp-content-max`, `--hp-content-pad`, `--hp-section-gap`.
- Radius: `--hp-radius-sm`, `--hp-radius`, `--hp-radius-lg`, `--hp-radius-xl`, `--hp-radius-pill`.
- Shadows: `--hp-shadow-*`.

Recommendation: use `--tl-blue` and `--tl-green` for numbered badges/connectors, `--marketing-ink`/`--tl-text` for titles/body, and `--tl-surface` or `--tl-section-tint-green`/`--tl-section-tint-blue` for the section canvas. Since both plans and final CTA are white, a subtle tinted "getting started" band would help separate the new section from the surrounding white sections without introducing a new palette.

## Scroll Reveal And Animation Conventions

The homepage has two reveal systems, both initialized by `public/js/public-home.js`.

- `.tl-reveal` is used for section headings. JS adds `.js-reveal` to `<html>`, then `.tl-reveal--in` when observed (`public/js/public-home.js:54-101`). CSS is at `public/css/public-home.css:149-175`.
- `[data-reveal]` is used for larger content blocks/cards. The inline head script adds `.js-ready` immediately and has a 2s fallback that adds `.is-revealed` to unrevealed `[data-reveal]` elements (`resources/views/public/home.blade.php:58-72`). CSS is at `public/css/public-home.css:177-201`.

Current usage:

- Feature section heading uses `.tl-reveal`; feature showcase uses `data-reveal` (`resources/views/public/home.blade.php:256-267`).
- Bridge section heading uses `.tl-reveal`; swap block uses `data-reveal` (`resources/views/public/home.blade.php:356-362`).
- Testimonial heading uses `.tl-reveal`; carousel itself does not use `data-reveal` (`resources/views/public/home.blade.php:490-503`).
- Plans heading uses `.tl-reveal`; billing bar and cards use `data-reveal` (`resources/views/partials/public-subscription-plans.blade.php:24-65`, `145-149`).
- Final CTA uses `.tl-reveal` on the CTA panel (`resources/views/public/home.blade.php:532-533`).

Recommendation: use `.tl-reveal` on the new section heading and `data-reveal` on the sequence container or individual step articles. If individual steps use `data-reveal`, add scoped stagger selectors like the existing plans grid delays rather than changing the global reveal behavior.

## Phase 2 Placement Notes

- Insert after the plans partial include and before final CTA.
- Use an `h2` for the section heading to match all other homepage sections.
- Keep the section wrapper as `.tl-section` plus a new modifier, likely `.tl-section--getting-started`.
- Keep all new selectors homepage-scoped in `public/css/public-home.css`.
- Do not alter plan selectors, IDs, or data attributes because `public/js/public-home.js` depends on them (`public/css/public-home.css:1100-1107`).
- No protected typo columns or database schema names are touched by this task.
