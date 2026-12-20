# React CSS → Tailwind: batch 4, patient case detail

Branch `work/from-play`, uncommitted. Date: 2026-11-28. Track: [recon](react-css-to-tailwind-recon.md), appendix
[D3-patient](react-css-to-tailwind-recon/D3-patient.md) (`spa/styles/patient/case-detail.css`). Nothing is committed or staged.

Scope: `resources/js/spa/styles/patient/case-detail.css` and the page that prints its classes
(`pages/patient/CaseDetailPage.tsx` + `pages/patient/components/Case*`). Harness route: portal `patient`, route
`case-detail` (default view in colored + dark, en + ar, 390/768/1024/1440; `empty` and `error` states in colored at 390/1440).
That is 24 baseline shots. The harness has no closed case, no unpaid session, no red/neutral pain dot and no exercises modal.

## 1. What changed

| File | Change |
|---|---|
| `styles/patient/case-detail.css` | 1,056 → 468 lines. Converted rules deleted (section 2). What is left is listed in section 5. |
| `styles/patient/therapist-detail.css` | Deleted `.pt-back-link` (+ its `min-width: 768px` rule) and `.admin-page-header__main/__copy/__title-row/__title` (+ `max-width: 767px`)/`__subtitle/__meta/__badge/__badge--success/__badge--muted` (12 rule blocks). After this port no markup prints these classes (grep of `resources/js` incl. tests, and `app/`). Ownership of these rules was handed to this batch by the coordinator. Header comment updated. |
| `styles/patient-tokens.css` | New "Case detail" section in the light block (35 variables) and the dark block (25 overrides): `--pt-case-*` (ink, tint, row hover, table head, row line, row-button hover, session card surface/border, card Exercises button, pain dots, paid/unpaid badge, three shadows, the 11 Chart.js colours). |
| `styles/tokens.css` | New `@theme inline` block "Patient case detail": 22 colours, 3 shadows (`--color-pt-case-*`, `--shadow-pt-case-*`). Removed the batch-0 names this file's port made unused: `--color-cd-ink`, `--color-cd-payment-{bg,border,dot,fg}`, `--color-cd-row-hover`, `--color-cd-tint`, `--color-cd-tint-border`, `--shadow-cd-payment` (their variables no longer exist). `--color-cd-empty-*` stay (the modal's `.cd-empty-state` still defines them). |
| `lib/cn.ts` | The new names added to the color / shadow lists; the removed `cd-*` names (except `cd-empty-*`) taken out. |
| `pages/patient/CaseDetailPage.tsx` | 539 → 218 lines. Layout only: back link (`patientBackLinkClass`), breadcrumb, error/skeleton, `PatientPageHeader` (title, subtitle, `patientStatusBadge` success/muted), treatment summary, pain progression, report button (still the CSS class, see 5), session history, modal. |
| `pages/patient/components/caseClasses.ts` (new) | All class constants and the cva's (session dot tones, payment badge + dot tones). |
| `pages/patient/components/casePainChart.ts` (new) | `ChartTheme`, `readChartTheme`, `painChartConfig` moved out of the page unchanged, except the variable names it reads: `--cd-chart-*` → `--pt-case-chart-*`. |
| `pages/patient/components/CasePainChartCard.tsx` (new) | The chart card (ref, theme state, layout effect re-reading the colours on a theme switch, Chart.js canvas). Moved from the page. |
| `pages/patient/components/CaseSessionHistory.tsx` (new) | Section heading, empty state, table, row helpers (number, duration, exercises, payment badge, action buttons). |
| `pages/patient/components/CaseSessionCards.tsx` (new) | The session cards below 1200px. |
| `tests/Unit/Architecture/styling-source-ceilings.php` | case-detail.css and therapist-detail.css ceilings lowered (section 3). |

`CaseExercisesModal.tsx` and `CaseIcons.tsx` are unchanged.

## 2. Rules converted (and deleted from case-detail.css)

- Page column `.cd-page` (+ `::after` flex item, `min-width: 768px`, `max-width: 767px`, dark background/text). `cd-page` stays on the element as the hook of the dark blanket (section 5).
- Header `.cd-page .admin-page-header` (+ 768px) → `PatientPageHeader`; dark title/back-link white and the dark header badges → `patientBackLinkClass`, `patientStatusBadge` and the `--pt-badge-*` dark values that already existed.
- Treatment summary (`.pt-treatment-summary`, `> div`, `> div + div`, `__value`, `__value--date`, `__label`).
- Pain progression (`.cd-progress-section`, `-stats`, `-stat`, `__value`, `__label`), chart card (`.cd-pain-chart-card` + its dark variables → patient-tokens.css, `__head`, `__label`, `__sub`, `__canvas-wrap`, `__canvas-wrap canvas`).
- Session history (`.cd-sessions-section`, `.pt-section-heading`, `.cd-section-label`, `svg`), table (`.cd-table-wrap`, `.cd-table`, `thead`, `th`, `td`, `tbody tr:first-child td`, `tbody tr:hover`, `.cd-cell-exercises`, `.cd-cell-payment`, `.cd-cell-action`, `.cd-action-group`), session number, pain dots (4 tones), payment badge (+ dot, paid, unpaid, both dark), row buttons `.cd-download-icon-btn` (+ `svg`, hover, disabled, dark), cards (`.cd-session-cards`, `.cd-session-card` + dark, `__head` + 767px, `__label`, `__title`, `__details`, `__detail`, `__detail:first-child`, `dt`, `dd`, `__actions`, `__actions [data-pt=exercises-btn]`), the 1199px media block.
- Empty state, default size (the page's): `.cd-empty-state--default`; the page uses its own utilities with the `--tl-empty-*` colours (same values as `--cd-empty-*`, light and dark).
- Dark: `.cd-page` background/colour, the muted-grey exception rule (`:is(.admin-page-header__subtitle, .pt-section-hint, .pt-treatment-summary__label, .cd-session-card__detail dt)` → `dark:text-pt-text-muted!` on those four elements), `.cd-table thead`, `.cd-table td`, `.cd-table tbody tr:hover`, `.cd-page .cd-payment-badge`, `.cd-page .cd-download-icon-btn`, title/back link, badges, session card.
- `#patient-session-exercises { --cd-ink; --cd-tint }` (the modal's copy of the page variables) deleted; the two modal rules that used them now read `--pt-case-ink` / `--pt-case-tint` (same values, defined on the portal root, which the portaled dialog inherits).

How the cascade was kept:
- Production's dark blanket (every `h1…h6, p, span, label, strong, b, small, li, dt, dd, th, td, a, button, svg` white) stays unlayered CSS. It beats any utility, as the old page rules (lower specificity) lost to it before, so the light colours of those elements could move to utilities unchanged.
- The four elements production greys in dark instead (`#a8b7cc` = dark `--pt-text-muted`) carry `dark:text-pt-text-muted!`: an important layered declaration beats the unlayered normal blanket, as the old (0,4,1) rule did.
- Dark overrides that used to win by specificity are theme-switching tokens: row-button hover keeps the surface in dark (`--pt-case-btn-hover-*`), the card Exercises button is surface/border in dark (`--pt-case-card-btn-*`), table head and row lines are light in dark (`--pt-case-thead-bg`, `--pt-case-row-border`), card surface/border.
- `:hover` → `[&:hover]` / `[&:hover:not(:disabled)]` (no `(hover: hover)` media wrapper). `transition` → `transition-[color,border-color,background] duration-150 ease-[ease]`. `letter-spacing: normal` → `tracking-[normal]`. `1fr 1fr` → `grid-cols-[1fr_1fr]` (not `grid-cols-2`, which is `minmax(0,1fr)`). Canvas `!important` size → `w-full! h-full!` on the canvas (Chart.js writes inline sizes). Row line removal `border-top: none` → `[tr:first-child>&]:border-t-0` (0 width in the collapsed table, same result).

## 3. Ceilings

| File | styling_rules | hex |
|---|---|---|
| `patient/case-detail.css` | 140 → 62 | 37 → 14 |
| `patient/therapist-detail.css` | 14 → 2 | 4 → 1 |

## 4. Verification

Builds (all via `scratchpad/build.sh`): `b4-case-1` (first candidate), `b4-case-2` (final, reported). Both contain other agents' in-progress edits; only the case page is judged here.

**Route `patient / case-detail`, 24 shots (16 default: colored + dark × en + ar × 390/768/1024/1440; empty ×4 and error ×4: colored × en + ar × 390/1440):**

| Run | Build | Result |
|---|---|---|
| `b4-case-1` | `b4-case-1` | FAIL: 4 identical, 20 size mismatch (every default and empty shot 1 px shorter). Error shots identical. |
| `b4-case-2` | `b4-case-2` | **PASS: 24 compared, 24 identical, 0 different, 0 size mismatch, 0 missing (0 changed pixels).** |

The two bugs `b4-case-1` found, both fixed in `b4-case-2`:
1. "Newest first" lost `profile.css`'s portal-wide `.pt-section-hint` rule (margin-top .25rem, 0.875rem, line-height 1.5, secondary colour), which also styled this page at HEAD. The span now carries those utilities (`caseSectionHintClass`).
2. `cn(valueClass, 'text-[1rem]')` for the latest-session date: tailwind-merge drops `leading-*` when a later font-size class arrives (Tailwind's `text-*` steps set a line height), so the date lost `line-height: 1.3`. It now uses its own full class string (`caseSummaryDateClass`). Worth knowing for other batches: never add a `text-[size]` to a string that has a `leading-*` through `cn()`.

**Full patient portal** (run `b4-case-full`, build `b4-case-2`; all 6 routes, every theme, locale, width and state the harness has, incl. therapist-detail, home and book-appointment, which load the same sheet and lost the `therapist-detail.css` header/back-link rules): **144 compared, 144 identical, 0 different, 0 size mismatch, 0 missing → PASS (0 changed pixels).**

**Built patient sheet** (`patient-*.css`, step2 → b4-case-2): 429,676 → 417,535 bytes raw, 61,599 → 60,702 gzip. This includes the other patient agents' work in the same build, so it is not attributable to this file alone. Source `case-detail.css`: 27,477 → 12,810 bytes.

**Tests:**
- Vitest (CI=true): `CaseDetailPage.test.tsx` (6), `PatientTrail.test.tsx` (3), `TherapistDetailPage.test.tsx`, `styles/portalSources.test.ts`: 32/32 pass. At HEAD (before any edit) `CaseDetailPage.test.tsx` also passed 6/6 in this checkout, so the "1 known failure" did not reproduce.
- tsc: the 10 pre-existing errors in the same 6 files, no new ones.
- `StylingSourceGuardTest` + `CssReachabilityGuardTest`: 8/8 pass (after the other agents lowered their ceilings; my two entries pass).

## 5. Left as CSS in case-detail.css, and why

- **The closed case's "Download case report" button** (`.cd-case-download-btn` + hover, disabled, svg; `.cd-case-download-row`; its two dark rules). The fixtures only have an active case, so no harness shot shows it.
- **The session exercises modal** (`#patient-session-exercises` dialog rules incl. the ≤767 / ≤480 sheet, `.cd-exercises-modal-body`, info block, exercise cards, stat chips, visually-hidden `dt`, equipment, notes, attachments + links, the compact `.cd-empty-state` and its variables, and their dark rules). The harness has no modal state for this route.
- **`[data-portal="patient"] [data-slot="dialog-overlay"]`**: the patient dialog overlay. It applies to every patient dialog, not only this page, and no harness state opens one here.
- **Production's dark blanket** `:is(.cd-page, .cd-exercises-modal-body) :is(h1 … svg) { color: #fff }`. It reaches into components this page does not own (breadcrumb, ErrorState, PageSkeleton) and into the modal; as an unlayered rule it reproduces production's cascade exactly. `cd-page` and `cd-exercises-modal-body` stay as its hooks.

Variants of rendered elements were converted even though the fixtures never show them: red/neutral pain dots, the unpaid badge (light/dark), disabled row buttons, hover states. Their values are copied 1:1; they are **not** pixel-verified.

## 6. Decisions

1. Header switched to `PatientPageHeader` with `autoDir`, so the subtitle now also carries `dir="auto"` (it had none). Its text starts with a strong character of the page language (en "Active since…", ar "نشطة منذ…"), so the resolved direction equals the inherited one; the shots confirm it.
2. Chart colours moved from variables on the chart card to portal-level tokens; `readChartTheme` reads the same element. The page's initial `useState` read of `document.documentElement` now returns the real colours instead of empty strings; the layout effect still re-reads them from the card before paint, and the chart is rebuilt once as before.
3. `actions(session, labelled)` → `actions(session, inCard)` (it was only `true` for cards); the card Exercises button gets its full-row tinted classes from it instead of a parent `[data-pt]` selector.
4. Dead hooks dropped: `cd-sessions-section` (margin-top 0 = default), `cd-session-card__detail--full`, `pt-section-hint` on this page (its profile.css look is utilities now, see 4), all `cd-*`/`pt-treatment-*` class names of converted elements (grep: nothing reads them).
5. Empty state uses the existing `--tl-empty-*` tokens rather than a new set (identical values).
6. Pages over 200 lines: the page went 539 → 218 by moving the chart and the session history into components; it is still slightly over 200 (state, queries, handlers and layout), left as is.
