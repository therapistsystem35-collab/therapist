# Last CSS to Tailwind — Step 0

Date: 2026-12-12. Branch `work/from-play`, audited at HEAD `26ceeddc6b8fa0ef2f9b3ad6b051692dbd0d3f99`.

Step 0 only. No scoped CSS or application code was changed. No git operation, backend change, write request, database access, or environment deployment was performed.

## Result

The filename-level status check substantially over-counted the remaining conversion work. Most long files are Tailwind portal-entry/source lists followed by token definitions. The actual remaining conversion surface is **3 declaration rules**:

1. `booking-public.css:171` — booking selection colours.
2. `booking-public.css:177` — overflow wrapping for booking headings/text labels.
3. `patient/case-detail.css:6` — patient dialog overlay colour and blur.

There are no dead rules in this scope.

## Classification

`@import` and `@source not` entries below are build/source configuration, not visual declaration rules. They stay with their portal entry sheet. `@theme`, `@custom-variant`, and custom-property-only blocks are token definitions.

### Booking

#### `resources/js/spa/styles/booking-public.css`

| Line/rule | Classification | Reason |
|---|---|---|
| 3 `[data-portal='booking']` | token definition — stays | Booking palette, radii, shadows, fonts, motion and state tokens only. |
| 81 `html[data-portal='booking'][dir='rtl']` | token definition — stays | RTL font/gradient token override. |
| 86 `@theme` | token definition — stays | Exposes the booking tokens to Tailwind. |
| 147 `html[data-portal='booking']` | allowed base/toggle — stays | `html` host sizing, scroll and tap behaviour. |
| 156 `html[data-portal='booking'] body` | allowed base/toggle — stays | Body host sizing, clipping, font and background. |
| 166 tablet `html … body` | allowed base/toggle — stays | Responsive body background for the booking document. |
| 171 `[data-portal='booking'] ::selection` | **convert** | Exact Tailwind `selection:` utilities can live on the booking root. |
| 177 `[data-portal='booking'] :is(h1, h2, p, dd, label)` | **convert** | `overflow-wrap:anywhere` can be carried by the rendered elements/utilities. |
| 183 reduced-motion universal selector | exact-match CSS — stays | A descendant-wide accessibility reset cannot be replaced by element utilities with identical coverage. Add an explicit exact-match comment when touched. |
| 200 `.tlb-gutter` | exact-match CSS — stays | Printed by `BookingDocumentShell.php`; replacement would require a backend change, which this track forbids. |
| 204 `.tl-nav__logo` | exact-match CSS — stays | Shared by the PHP first paint and React shell. |
| 213 `.tl-nav__logo:focus-visible` | exact-match CSS — stays | Same PHP/React class contract; exact focus geometry is baseline-covered. |
| 219 `[data-booking-header] .tl-nav__logo:focus-visible` | exact-match CSS — stays | Same server class contract and white-on-gradient focus colour. |
| 224 `.tlb-wordmark` | exact-match CSS — stays | The PHP first paint emits this SVG class. |
| 233 `.tlb-headcard` | exact-match CSS — stays | The PHP first-paint ghost uses this class. |
| 243 `.tlb-headcard--ghost` | exact-match CSS — stays | Server-first-paint-only layout contract. |
| 248 `.tlb-ghost-line` | exact-match CSS — stays | Server-first-paint-only skeleton geometry. |
| 254 `.tlb-ghost-line--title` | exact-match CSS — stays | Server-first-paint-only skeleton geometry. |
| 260 `.tlb-ghost-line--short` | exact-match CSS — stays | Server-first-paint-only skeleton geometry. |
| 264 `.tlb-ghost-pill` | exact-match CSS — stays | Server-first-paint-only header placeholder. |
| 274 tablet `.tlb-headcard` | exact-match CSS — stays | Responsive part of the server/React shared contract. |
| 278 tablet `.tlb-headcard--ghost` | exact-match CSS — stays | Responsive server-first-paint geometry. |
| 283 tablet `.tlb-card` | exact-match CSS — stays | The PHP first paint emits this class. |
| 292 `.tlb-band` | exact-match CSS — stays | The PHP first paint emits the header band. |
| 297 `.tlb-skeleton` | exact-match CSS — stays | Used by both the PHP first paint and React loading state. |
| 303 `@keyframes tlb-pulse` | allowed keyframes — stays | Required by the shared skeleton animation. |
| 310 `@keyframes tlb-spin` | allowed keyframes — stays | Required by booking busy buttons. |

#### `resources/js/spa/styles/booking.css`

| Rule | Classification | Reason |
|---|---|---|
| `@import` and every `@source not` | portal build/source configuration — stays | Tailwind portal closure, not page styling. |
| 260 `:root, [data-portal='booking']` | token definition — stays | Maps the host primary token. |

### Auth

#### `resources/js/spa/pages/auth/login.css`

| Line/rule | Classification | Reason |
|---|---|---|
| 8 `body.auth-theme-gradient` | allowed body toggle — stays | Body background toggled by the auth layout. |
| 12 `html.tl-fit-viewport, body.tl-fit-viewport` | allowed html/body toggle — stays | Viewport lock toggled by a class. |
| 18 `.tl-login` | token definition — stays | Auth palette, sizes, shadows, gradients and motif variables only. |
| 79 phone `.tl-login` | token definition — stays | Responsive logo-size token overrides only. |
| 88 short `.tl-login--fit` | token definition — stays | Height-responsive logo token overrides only. |
| 97 shorter `.tl-login--fit` | token definition — stays | Height-responsive logo token overrides only. |
| `@keyframes login-bg-drift-back`, `login-bg-drift-mid`, `login-bg-drift-front`, `login-card-enter`, `tl-login-heartbeat-draw` | allowed keyframes — stay | Existing auth background/card/loading motion. |

#### `resources/js/spa/styles/auth.css`

| Rule | Classification | Reason |
|---|---|---|
| `@import` and every `@source not` | portal build/source configuration — stays | Tailwind portal closure. |
| 258 `:root, [data-portal='auth']` | token definition — stays | Maps the host primary token. |

### Panels

#### `resources/js/spa/styles/admin.css`

| Line/rule | Classification | Reason |
|---|---|---|
| `@import` and every `@source not` | portal build/source configuration — stays | Tailwind portal closure. |
| 146, 150, 156, 162 portal/theme selectors | token definitions — stay | Admin primary token variants only. |
| 176, 184, 196, 200 `:root[data-portal='admin']` variants | token definitions — stay | Typography, radius, semantic-state and placeholder tokens only. |
| 208 `@supports` / `@keyframes admin-tabs-fade` | allowed keyframes — stays | Scroll-driven tab-edge mask animation. |

#### `resources/js/spa/styles/physio.css`

| Line/rule | Classification | Reason |
|---|---|---|
| `@import` and every `@source not` | portal build/source configuration — stays | Tailwind portal closure. |
| 142 physio portal, 170 dark, 177 coloured-sidebar | token definitions — stay | Primary, semantic surface and sidebar tokens only. |

#### `resources/js/spa/styles/reminders-skin.css`

| Line/rule | Classification | Reason |
|---|---|---|
| 10–11 `@custom-variant rm-cards/rm-phone` | token/variant definition — stays | Tailwind container variants used by reminder utilities. |
| 14 and 66 `.rm-page` | token definitions — stay | Reminder palette, sizing, radius and shadow variables only. |
| 43 and 88 dark `.rm-page` | token definitions — stay | Dark token overrides only. |
| 108 coarse-pointer `.rm-page` | token definition — stays | Touch-size token override only. |

#### `resources/js/spa/styles/patient.css`

| Rule | Classification | Reason |
|---|---|---|
| `@import` and every `@source not` | portal build/source configuration — stays | Tailwind portal closure. |
| 284 `@theme inline` animation variables | token definition — stays | Exposes patient sheet animation names. |
| `@keyframes pshell-sheet-in`, `pshell-sheet-in-rtl` | allowed keyframes — stay | Patient mobile sheet motion. |

#### `resources/js/spa/styles/patient-shell.css`

| Line/rule | Classification | Reason |
|---|---|---|
| 6 patient-shell `:focus-visible` selector | exact-match CSS — stays | It must remain unlayered to override kit input/picker outlines with the existing 3 px patient ring; the file already records the pixel-diff reason. |

#### `resources/js/spa/styles/patient/case-detail.css`

| Line/rule | Classification | Reason |
|---|---|---|
| 6 patient `[data-slot='dialog-overlay']` | **convert** | Move the exact rgba background and 4 px blur to the shared dialog overlay’s patient portal variant. |

#### `resources/js/spa/styles/patient/therapist-detail.css`

| Line/rule | Classification | Reason |
|---|---|---|
| 10 `.td-empty` | token definition — stays | Empty-state colour variables only. |
| 17 dark `.td-empty` | token definition — stays | Dark empty-state token overrides only. |

### Public SPA and SurveyJS classification

#### `resources/js/spa/styles/public.css`

This is the small public **SPA** entry for `/map`, `/contact`, and `/e`, not a public marketing-site stylesheet. Its `@import`/`@source not` entries stay as portal build configuration. The only declaration rule, line 261 `:root, [data-portal='public']`, is a token definition and stays.

#### `resources/js/spa/components/common/canvas/survey/surveyjs-physio.css`

| Line/rule | Classification | Reason |
|---|---|---|
| 2 `.tpl-survey-section` | third party / named section-header exception — stays | PHP prints this class inside SurveyJS HTML. |
| 6 `.tpl-survey-section__eyebrow` | third party / named section-header exception — stays | PHP prints this class inside SurveyJS HTML. |
| 15 `.tpl-survey-section__title` | third party / named section-header exception — stays | PHP prints this class inside SurveyJS HTML. |
| 24 `:root { --font-family: … }` | third-party internal — stays | Overrides SurveyJS’s own root font variable after its stylesheet loads. |

## Harness gaps found and added

Before conversion, the existing harness did not hold the following scoped states long enough to render them:

- booking server first paint: `.tlb-headcard--ghost`, ghost lines, ghost pill, shared band/card/gutter/skeleton;
- booking header logo `:focus-visible`;
- booking reduced-motion media state;
- booking times loading skeleton and busy submit spinner;
- booking locale menu open/hover (state coverage requested for the flow);
- auth submit hover and held busy submit (state coverage requested for auth);
- PHP-generated SurveyJS `.tpl-survey-section*` HTML;
- Patient white theme in the normal route matrix.

These were added to the existing external harness in `/home/user/playwright-verify/css-harness/` (`capture.mjs`, `states-c1.mjs`, `routes.mjs`, `extract-selectors.mjs`, `coverage.mjs`). Targeted smoke captures passed before the baseline run. The existing patient case `exercises-modal` fixture already rendered the dialog-overlay rule.

## Baseline

Location: `docs/najdi/audits/last-css/baseline/`. Older baselines were not touched.

After an initially over-broad full-portal capture was stopped, its 868 generated PNGs were moved intact to `/tmp/last-css-aborted-full-run-1-20261212`. The final baseline is intentionally limited to selectors that will change or were needed to classify an exception.

| Set | Per run | Coverage |
|---|---:|---|
| Booking | 198 | All 21 public booking screens/steps at 390, 768, 1024 and 1440, English and Arabic; server first paint, focus, open/hover locale menu, reduced motion, times loading and busy submit. |
| Patient case/dialog | 76 | Case detail at all four widths, English/Arabic, coloured/white/dark; empty, error, closed, loading/disabled, exercises modal and hover states. |
| SurveyJS section header | 12 | English/Arabic, coloured/white/dark, 390 and 1440; the server-generated section header is asserted visible. |
| **Total** | **286** | Targeted Step 0 baseline. |

Both captures completed with **0 harness problems**. Strict comparison (`pixelmatch`, threshold 0, antialiasing included):

- compared: **286**
- identical: **286**
- different: **0**
- size mismatch: **0**
- missing: **0**
- extra: **0**
- result: **PASS — 0 changed pixels**

Comparison report: `baseline/diff-run-1-vs-run-2/summary.md` and `summary.json`.

## Step 1 boundary

Step 0 stops here. The next implementation work is only the two booking rules, then the patient dialog-overlay rule. Token-only and allowed/exact-match CSS is not conversion work.
