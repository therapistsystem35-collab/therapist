# Typography System Audit — 2026-08-22

Phase 1 recon for the TheraLink typography unification: **Manrope** across the
public site, **Inter** across the Admin/Physio/Patient Filament panels.
Read-only — no code changed.

---

## 1. Public site font setup (confirmed)

`public/css/filament/public/home.css` declares the tokens, and every public
page consumes them:

```css
--tl-font:    "Inter Variable", "Inter", "Segoe UI", sans-serif;
--tl-display: "Fraunces", "Iowan Old Style", "Palatino Linotype", "URW Palladio L", serif;
```

- `--tl-font` (Inter) → body copy, nav, buttons, most UI text.
- `--tl-display` (Fraunces) → headings and a few brand/kicker elements.
- Inter Variable is self-hosted at `public/fonts/filament/filament/inter/` and
  loaded via `<link rel="stylesheet" href="…/inter/index.css">` directly in
  `resources/views/public/{home,about,policies,contact}.blade.php` (plus a
  `<link rel="preload">` on the Latin subset). This is Filament's own
  published Inter asset, reused by the public site rather than a separate
  font pipeline.
- Fraunces is self-hosted at `public/fonts/fraunces/fraunces-latin-wght-normal.woff2`,
  one variable file, weight range `500 700`, Latin-only, loaded via a
  project-authored `@font-face` block + `<link rel="preload">`.

**Every selector using `var(--tl-display)` (Fraunces) — all switch to Manrope:**

| File | Lines |
|---|---|
| `public/css/filament/public/home.css` | 1244, 1342, 1540, 1838 |
| `public/css/filament/public/about.css` | 57, 71, 143, 511 |
| `public/css/filament/public/contact.css` | 50, 104 |
| `public/css/filament/public/policies.css` | 235, 479, 746 |
| `public/css/filament/public/home-plans.css` | 191, 210 |
| `public/css/public-home.css` | 112, 334, 1697, 2011, 2102 |

20 selectors total across 6 files.

**Boundary case to flag:** `resources/views/partials/public-footer.blade.php:5`
renders the footer wordmark as live text —
`<a class="tl-footer__brand-name" href="…">TheraLink</a>` — styled at
`home.css:1838` with `font-family: var(--tl-display)`. This is **not** the
brand logo image; it's a text link that happens to spell the brand name, and
it will move to Manrope along with everything else under `--tl-display`. The
actual nav logo (`resources/views/partials/public-nav.blade.php:6`,
`<img class="tl-nav__logo-img" src="…/Logo-dashboards.png">`) is a raster PNG,
not live text — confirmed unaffected by any font-family change, per the "logo
stays exactly as-is" rule.

---

> **Correction (post Phase-2 kickoff):** §2 below concluded the panels don't
> render in Inter today. That conclusion was **wrong** — it was reached by
> grepping static CSS files and missed that Filament injects its font
> mechanism at runtime via inline Blade output. Empirical verification via
> `php artisan tinker` against the running containers confirmed: all three
> panels resolve `getFontFamily()` to `'Inter Variable'` with
> `LocalFontProvider` (self-hosted), and `FilamentAsset::renderStyles()`
> auto-injects the `inter/index.css` `<link>` on every panel page via
> `@filamentStyles` — completely independent of the dead
> `--font-sans: 'Instrument Sans'` Tailwind token traced below, which is
> real but was never the thing driving panel typography. The panels already
> rendered in Inter before Phase 2 started. Phase 2 scoped Task 1 down
> accordingly: no duplicate font loading was added; only the misleading dead
> token was corrected (now points at Inter for accuracy, still unused). The
> tracing below is left intact as a record of the (incorrect) static-analysis
> path, with this note as the correction.

## 2. Filament panel font baseline — not what the brief assumed

None of the four `PanelProvider` classes (`AdminPanelProvider`,
`PhysioPanelProvider`, `PatientPanelProvider`, `PublicPanelProvider`) call
`->font()`. So panel typography isn't set via Filament's panel config at all
— it falls through to whatever CSS actually reaches the page. Tracing that
chain:

1. All three authenticated panels load `@vite(['resources/css/app.css'])`
   (`resources/views/filament/{admin,physio,patient}/styles.blade.php:11-13`).
2. `resources/css/app.css` imports Filament's own scaffolding, which sets a
   Tailwind v4 `@theme` token:
   ```css
   --font-sans: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif, …;
   ```
   This is Filament 4's stub default (Filament switched its own default
   panel font from Inter to Instrument Sans in v4) — not something this
   project deliberately configured.
3. **`--font-sans` is never actually consumed.** In the built
   `public/css/filament/filament/app.css`, `var(--font-sans)` appears **0**
   times, and no `.font-sans` utility class was even generated (Tailwind's
   tree-shaking dropped it as unused — no template applies a `font-sans`
   class to `html`/`body`).
4. The base element rule that *is* live is:
   ```css
   html,:host{ font-family: var(--default-font-family, ui-sans-serif, system-ui, sans-serif, …); }
   --default-font-family: var(--font-family), ui-sans-serif, system-ui, sans-serif, …;
   ```
   `--font-family` (note: different token, no `-sans`) is never defined
   anywhere in the build, so that reference is dead and the list falls
   through to `ui-sans-serif, system-ui, sans-serif`.
5. **"Instrument Sans" is also never self-hosted** — no `@font-face` for it
   exists anywhere in `public/`, and no font file matching it exists under
   `public/fonts/`.

**Net effect: none of the three panels render in Inter today.** The
`--font-sans: 'Instrument Sans'` override is inert dead config, and because
it was never wired up, the panels currently render in the browser/OS default
sans-serif (San Francisco, Segoe UI, Roboto, etc., depending on platform) —
not Inter, not Instrument Sans. Additionally, Inter Variable itself is
**only loaded on the public site** today (via the direct `<link>` in the
public Blade views); it is not linked into any of the three panel layouts at
all, so even a working `font-sans` override couldn't have resolved to Inter.

This means Phase 2 §B is **not** a normalization-only pass — it needs an
explicit, real font change in all three panels: load Inter's self-hosted CSS
in each panel layout and set the base font-family to it (removing or
overriding the dead `--font-sans: 'Instrument Sans'` token so it doesn't
mislead future readers of `resources/css/app.css`).

---

## 3. Inline / rogue font declarations

| File | Line | Declaration | In scope? |
|---|---|---|---|
| `resources/views/mail/contact-form-received.blade.php` | 8 | `font-family:Arial,Helvetica,sans-serif` | Email HTML — outside typography scope (email clients need web-safe fonts; recommend excluding) |
| `resources/views/exports/income-statement-report.blade.php` | 9 | `font-family: DejaVu Sans, sans-serif` | PDF export (dompdf) — outside scope, dompdf has no access to Inter/Manrope webfonts |
| `resources/views/exports/analytics-report.blade.php` | 9 | `font-family: DejaVu Sans, sans-serif` | PDF export — same as above |
| `resources/views/exports/patient-session-report.blade.php` | 46 | `font-family: DejaVu Sans, sans-serif` | PDF export — same as above |
| `resources/views/exports/case-report.blade.php` | 58, 61 | `DejaVu Sans` / `'Amiri', 'DejaVu Sans'` (Arabic) | PDF export — same as above |
| `resources/views/filament/physio/appointments/partials/pdf-header.blade.php` | 24, 27 | `font-family: DejaVu Sans, sans-serif` | PDF export — same as above |
| `resources/views/filament/admin/pages/patients.blade.php` | 569 | `font-family: ui-monospace, monospace` | Intentional monospace (data/code display) — not a body-text font, leave as-is |
| `resources/views/filament/physio/patients/partials/delete-patient-confirm-modal.blade.php` | 26 | `font-family: ui-monospace, monospace` | Intentional monospace — leave as-is |
| `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php` | 742 | `font-family:monospace` | Intentional monospace — leave as-is |
| `resources/views/filament/physio/patients/cases/detail.blade.php` | 1151 | `font-family:monospace` | Intentional monospace — leave as-is |

No occurrences of Poppins, Montserrat, Roboto, or Arial/Helvetica outside the
one email template. No `system-ui`/`-apple-system`/`BlinkMacSystemFont`
hardcoded outside the dead Tailwind fallback chain described in §2.

**Recommendation:** the five PDF/DejaVu Sans declarations and the one email
Arial declaration are correctly out of scope (dompdf and email clients can't
load self-hosted webfonts) — explicitly exclude them from Phase 2 rather than
touching them. The four monospace declarations are intentional (masked
IDs/codes) and should stay monospace.

---

## 4. Weights currently loaded vs. used

- **Inter Variable**: one variable font file per Unicode range (6 files:
  cyrillic-ext, cyrillic, greek-ext, greek, vietnamese, latin-ext, latin —
  actually 7, see `public/fonts/filament/filament/inter/index.css`), each
  `font-weight: 100 900` (full variable range in one file per subset). No
  static per-weight files, so there's no "unused weight" waste — the whole
  range is one download per subset, and only the weights actually requested
  by CSS get rendered.
- **Fraunces**: one variable file, `font-weight: 500 700`, Latin-only —
  matches actual usage (headings use 600–700 per the CSS scan).
- **Weights actually used in public CSS `font-weight` declarations**: 400,
  500, 600, 700, 800 appear across the public CSS files. 800 shows up on
  `.tl-kicker` (home.css:348) and a couple of others — within Inter
  Variable's loaded range, no extra file needed.
- **Nothing is unused/wasted** on the public site — the variable-font
  approach naturally covers whatever weights CSS asks for. No cleanup needed
  here beyond the token swap itself.

---

## 5. Manrope availability

Confirmed: **Manrope is not self-hosted or referenced anywhere** in
`public/` or `resources/` (case-insensitive search, zero hits).

Two existing self-hosting patterns are available to reuse for Phase 2:
1. **Inter's pattern** (`public/fonts/filament/filament/inter/`) — Filament's
   own published multi-subset variable font + generated `index.css`. Heavier
   (7 subset files) and tied to Filament's asset publishing.
2. **Fraunces' pattern** (`public/fonts/fraunces/` + hand-written
   `@font-face` in `home.css`) — a single Latin-only variable woff2 with a
   project-authored `@font-face` block. Simpler, and this is the pattern
   worth reusing for Manrope: the public site is Latin/English-only in its UI
   copy (Arabic only appears in PDF exports via Amiri), so a single
   Latin-subset variable file at `public/fonts/manrope/` mirroring the
   Fraunces setup is the lowest-effort, most consistent choice — one
   `@font-face` block, one file, weight range `400 700` per the brief.

---

## 6. Table/form typography inconsistencies inside panels

Concrete, non-blind list for Phase 2 normalization. Font-weight tallies
(counts of each `font-weight:` value found) per panel CSS tree:

| Panel | 400 | 500 | 600 | 650 | 700 | 750 | 800 | 850 | 900 | 950 |
|---|---|---|---|---|---|---|---|---|---|---|
| Admin (`public/css/filament/Admin/`) | 23 | 29 | 107 | 5 | 76 | 6 | 27 | 5 | 6 | 10 |
| Physio (`public/css/filament/Physio/`) | 8 | 139 | 224 | – | 122 | – | 9 | – | – | – |
| Patient (`public/css/filament/Patient/`) | 2 | 6 | 36 | 2 | 15 | – | – | – | – | – |

Admin alone uses ten distinct weight values (400 through 950, including odd
values like 650/750/850/950 that aren't in the brief's normalized scale of
400/500/600/700) — the widest spread of the three, and the clearest
candidate for cleanup.

**Table header inconsistencies (Admin), concrete example — `thead th`
font-size and letter-spacing differ module to module with no evident reason:**

| Module | File | `font-size` | `letter-spacing` | `font-weight` |
|---|---|---|---|---|
| Patients | `Admin/Pages/patients.css:326` | `0.7rem` | `0.06em` | `700` |
| Therapists | `Admin/Pages/therapists.css:402` | `0.6875rem` | `0.08em` | *(inherited, not set)* |
| Admins | `Admin/Pages/admins.css:68` | `0.6875rem` | `0.08em` | *(inherited)* |
| Billing | `Admin/Pages/billing.css:268` | `0.72rem` | `0.12em` | *(inherited)* |
| Storage | `Admin/Pages/storage.css:195` | `0.72rem` | `0.12em` | *(inherited)* |
| Subscription plans | `Admin/Pages/subscription-plans.css:842` | `0.72rem` | `0.12em` | *(inherited)* |
| Waiting list | `Admin/Pages/waiting-list.css:103` | `0.75rem` | `0.04em` | `650` |
| Contact submissions | `Admin/Pages/contact-submissions.css:167` | `0.75rem` | `0.035em` | `700` |

Four different `font-size` values (0.6875rem / 0.7rem / 0.72rem / 0.75rem),
five different `letter-spacing` values (0.035em / 0.04em / 0.06em / 0.08em /
0.12em), and three different `font-weight` values (650 / 700, plus the four
above with no weight set at all — inheriting whatever the ambient value is)
for what should be one consistent table-header treatment. Per the brief's
target (table headers: 600, 13–14px), this is the single highest-value
normalization: one shared table-header rule instead of eight near-duplicate
per-module ones.

Physio and Patient panels don't show this same per-module `thead th`
duplication pattern as starkly (weights cluster more tightly at 500/600/700),
but still mix 500 and 600 for what look like equivalent label roles across
`patients.css`, `appointments.css`, `analytics.css`, `income-statement.css`,
`exercises.css`, `templates.css`, and `dashboard.css` — worth a pass in Phase
2 but lower priority than the Admin table-header divergence.

---

## Punch list (ordered by effort, token/config first)

1. **Panel font wiring (highest priority — this is a real gap, not
   cosmetic)**: self-host Manrope's sibling fix for panels — load Inter into
   all three panel layouts (currently only the public site loads it) and
   remove/override the dead `--font-sans: 'Instrument Sans'` token in
   `resources/css/app.css` so the panels actually render in Inter instead of
   falling through to the OS default sans-serif.
2. **Public site token swap**: self-host Manrope (Fraunces-style single
   Latin-subset variable file), point `--tl-font` and `--tl-display` at it,
   retire or collapse the two-token distinction per Phase 2 judgment call.
3. **Admin table-header consolidation**: replace the six near-duplicate
   per-module `thead th` blocks (three font-sizes, three letter-spacings)
   with one shared rule at the brief's target (600 weight, 13–14px).
4. **Admin weight-scale cleanup**: collapse the ten distinct `font-weight`
   values down to the brief's four (400/500/600/700) — Admin is the only
   panel using odd intermediate weights (650/750/850/950).
5. **Physio/Patient module-level weight normalization**: lower-priority pass
   reconciling 500-vs-600 usage for equivalent label roles across the seven
   Physio page CSS files.
6. **Leave untouched**: the 5 PDF/DejaVu Sans + Amiri declarations, the 1
   email Arial declaration, and the 4 monospace declarations — all
   intentional and outside a webfont-based typography system.

---

## Logo confirmation

Nav logo (`public-nav.blade.php:6`) is a raster PNG (`Logo-dashboards.png`,
3509×2481) rendered via `<img>` — not live text, not affected by any
font-family change. The only live-text brand mark is the footer wordmark
(`public-footer.blade.php:5`), flagged in §1 — it will pick up Manrope along
with the rest of `--tl-display` unless told otherwise.
