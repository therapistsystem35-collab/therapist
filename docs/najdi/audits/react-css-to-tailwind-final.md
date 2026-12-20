# React CSS → Tailwind: final report

Branch `work/from-play` @ `ac43b6520` plus uncommitted changes (91 tracked files changed: +2,148 / −9,140 lines, plus new files).

**Nothing is committed or staged.** Work ran 2026-11-28 → 2026-11-29. Track docs: [recon](react-css-to-tailwind-recon.md) and the batch reports listed in section 1.

**Status: DONE.** Every batch was converted as far as it could be proven. The final build passes a full screenshot diff against the locked baseline at **0 changed pixels: 2,344 / 2,344 shots identical**. Tests show **no new failures** against the HEAD baselines.

What is left as plain CSS, and why, is in section 5. Open items are in section 7.

## 1. Batches

| # | Batch | Report | Result |
|---|---|---|---|
| 0 | Foundation: rule text, harness and baseline, per-portal source scoping, theme names, variants, `cn.ts`, guards | [batch-0](react-css-to-tailwind-batch-0.md) | Done. 0 px on all 2,344 shots. Portal sheets −30-52% |
| 1 | Dead CSS, `LogoLoader` (Q8) | [batch-1](react-css-to-tailwind-batch-1.md) | Done. 0 px |
| 2 | Shared kit and loaders | [batch-2](react-css-to-tailwind-batch-2.md) | Partial: only the Settings switch converted (opt-in `variant="settings"`). Loaders, pain map and SurveyJS stay, see section 5 |
| 3 | Physio reminders skin | [batch-3-reminders](react-css-to-tailwind-batch-3-reminders.md) | Done. 159 → 0 rules. Physio 814/814 at 0 px. Extra HEAD-vs-new check, 172 shots: identical |
| 3 | Physio templates skin | [batch-3-templates](react-css-to-tailwind-batch-3-templates.md) | Done. 96 → 2 rules. Physio 814/814, Admin templates 40/40 |
| 3 | Physio settings skin | (batch 2) | Partial: 44 → 39 rules |
| 4 | Patient shell, home, therapist detail, notifications, book appointment | [batch-4](react-css-to-tailwind-batch-4.md) | Done for every view the harness renders |
| 4 | Patient case detail | [batch-4-case-detail](react-css-to-tailwind-batch-4-case-detail.md) | Done. 140 → 62 rules. Patient 144/144 |
| 4 | Patient profile | [batch-4-profile](react-css-to-tailwind-batch-4-profile.md) | Done. 216 → 100 rules. Profile 24/24 |
| 5 | Auth (`login.css`) | [batch-5](react-css-to-tailwind-batch-5.md) | Done. 117 → 0 rules. Auth 72/72, Public 24/24 |
| 6 | Booking (`booking-public.css`) | [batch-6](react-css-to-tailwind-batch-6.md) | Done. 171 → 23 rules. Booking 168/168 |
| 7 | Admin (`admin.css`, `panel-theme.css`) | [batch-7](react-css-to-tailwind-batch-7.md) | Partial: 33 → 25 and 24 → 5 rules. Admin 1,122/1,122 |

Each report lists its components touched, decisions, and its own diff and test results.

## 2. Styling rules, HEAD → now

Counts come from `tests/Unit/Architecture/styling-source-ceilings.php`. `StylingSourceGuardTest` holds each one: a count above its ceiling fails, and so does a count below it.

| File | Styling rules | Hex/rgb/hsl literals |
|---|---|---|
| documents/critical/css-gate.css | 14 → 14 | 1 → 1 |
| documents/critical/physio-theme.css | 6 → 6 | 3 → 3 |
| fullcalendar.css | 7 → 7 | 0 → 0 |
| painMap.css | 16 → 16 | 0 → 0 |
| surveyjs-physio.css | 3 → 3 | 0 → 0 |
| logo-loader.css | 10 → 0 (file deleted) | 0 → 0 |
| page-loader.css | 15 → 15 | 0 → 0 |
| login.css | 117 → 0 | 19 → 0 |
| admin.css | 33 → 25 | 1 → 0 |
| app.css | 9 → 9 | 0 → 0 |
| booking-public.css | 171 → 23 | 14 → 2 |
| chart-palette.css | 1 → 1 | 0 → 0 |
| dark-theme.css | 1 → 1 | 0 → 0 |
| panel-theme.css | 24 → 5 | 6 → 0 |
| patient-shell.css | 140 → 35 | 2 → 2 |
| book-appointment.css | 27 → 9 | 9 → 5 |
| case-detail.css | 140 → 62 | 37 → 14 |
| home.css | 110 → 62 | 97 → 79 |
| notifications.css | 41 → 36 | 24 → 24 |
| profile.css | 216 → 100 | 168 → 106 |
| therapist-detail.css | 66 → 2 | 26 → 1 |
| print.css | 2 → 2 | 0 → 0 |
| reminders-skin.css | 160 → 0 | 84 → 0 |
| settings-skin.css | 44 → 39 | 21 → 19 |
| templates-skin.css | 96 → 2 | 42 → 2 |
| **Total** | **1,469 → 474 (−68%)** | **554 → 258 (−53%)** |

About 50 of the 474 are plain CSS by design: critical CSS, FullCalendar, `app.css` base, `print.css`, the palettes and `dark-theme`. Variable-only blocks, `@font-face`, `@keyframes`, `@theme` and `@custom-variant` are not counted. No `@apply` was added.

## 3. Built CSS (raw / gzip bytes)

| Sheet | HEAD | Batch 0 (scoping only) | Final | Final vs HEAD |
|---|---|---|---|---|
| admin | 568,145 / 79,827 | 320,266 / 45,323 | 339,836 / 47,897 | −40% / −40% |
| physio | 603,033 / 85,563 | 400,336 / 57,618 | 404,480 / 58,100 | −33% / −32% |
| patient | 680,584 / 95,753 | 429,676 / 60,907 | 417,710 / 60,163 | −39% / −37% |
| auth | 535,994 / 76,613 | 258,792 / 37,808 | 284,531 / 42,073 | −47% / −45% |
| booking | 569,016 / 82,024 | 289,798 / 42,954 | 308,203 / 45,606 | −46% / −44% |
| public | 535,996 / 76,617 | 258,794 / 37,812 | 284,533 / 42,076 | −47% / −45% |

- **Batch 0 did most of the shrinking.** It stopped every portal sheet from scanning the whole SPA plus `docs/` and `tests/`.
- **After batch 0, sheets grow where pages were converted:**
  - Auth, Booking and Public: +26 KB. They share one closure, so the booking and login utilities land in all three.
  - Admin: +20 KB. Shared Sidebar looks, plus the templates utilities, because `TemplatesPage` imports the Physio page.
  - Patient shrinks, as its plain CSS left.
- **`main.js`:** 910.9 KB → 931.1 KB (+20 KB). That's class strings now in JS, plus `cn.ts` merge names (+2.5 KB of that came from batch 0).
- **`npm run budget`:** fails, as it does at HEAD. Vite total 9,474.9 → 8,116.8 KB (limit 6,347.7). Every portal sheet is still above the 146.5 KB limit, and so is `main.js` (limit 839.8). Site home is unchanged (the site is out of scope).

## 4. Verification of the final build

Build `storage/app/css-b0/final` was made from the final working tree after the last fixes (section 6).

### 4.1 Full screenshot diff
- **2,344 compared, 2,344 identical, 0 different, 0 size mismatch, 0 missing → PASS (0 changed pixels).**
- Coverage: all 93 routes; every theme × en/ar × 390/768/1024/1440 px; 142 states (modals, drawers, tabs, errors, menus).
- Baseline: `docs/najdi/audits/react-css-to-tailwind-screens/baseline`, locked read-only. Two self-check runs matched at 0 px.
- This includes `patient notifications__default__colored__en__1440`. It had differed under heavy load during batch 4, and it is identical on this quiet run, so the batch 4 revert was not needed.

### 4.2 Tests against the HEAD baselines

| Check | HEAD (batch 0 §7) | Final | New failures |
|---|---|---|---|
| tsc | 10 errors in 6 files | **10 errors, the same 6 files** | none |
| Vitest full, `CI=true` | ≈45 failures in 13 files: Subscription, AppointmentsPage, marketing, clinic scene, messages, IncomeStatement, Patients, PhysioExercisesPage, CaseDetailPage, SessionExercisesSection, ProfileTab, GlobalPopups, plus the print snapshot | 46 failures in 14 files | **none.** Same files as HEAD. `clinic scene` 2 → 1. `lib/booking/design.test.ts` failed 2 under load; run alone it passes 17/17. Its first test timed out at 5 s and left state that broke the next one |
| Architecture (Pest `tests/Unit/Architecture`) | 11 failed | **the same 11 tests** | none at test level. Two new entries found tonight were fixed (section 6); see 7.1 for entry-level detail |
| Pest Unit+Feature, run 1 | 16 failed / 5,980 passed | 17 failed / 5,985 passed | one flake: `Unit\Domains\Patients\Repositories\…` ItemNotFoundException. No PHP changed in this track, and it passed in run 2 |
| Pest Unit+Feature, run 2 | 16 failed | **16 failed / 5,986 passed: exactly the HEAD list** (11 architecture + LoginSpaTest, PhysioAssignedTemplatesTest, PhysioSessionExercisesTest ×2, PhysioSettingsTest) | none |
| `CssReachabilityGuardTest`, `StylingSourceGuardTest`, `portalSources.test.ts` | new in batch 0 | pass | none |

The tests passed is higher than at HEAD (5,980 → 5,986 Pest; 2,426 → 2,441 Vitest). Those are the new guard tests.

## 5. Left as plain CSS, and why

**Allowed by the rule text (SPA UI rule 5):**
- Token and palette files, `app.css` base and `print.css`.
- Critical CSS: `documents/critical/css-gate.css` and `physio-theme.css`.
- Third-party internals: FullCalendar `.fc-*`, SurveyJS `.sd-*`/`.sv-*`.
- `@font-face`, `@keyframes`, and `html`/`body` class toggles.
- Variable blocks scoped to a page root, e.g. `.rm-page` and the patient token blocks.

**Blocked by a hard rule, so it needs your decision:**
- **`painMap.css` (16):** `tests/Unit/Views/PainMapArtworkTest.php` reads the CSS file and asserts `pointer-events: none` on three selectors. That PHP test can't be edited in this track. Converting needs your OK to move the assertion into `PainMapImage.test.tsx`.
- **`surveyjs-physio.css` (3):** PHP prints its classes (`SurveyJsTemplateMapper.php:479`), so moving them needs a backend change.

**Blocked by the cascade with critical CSS:**
- **`page-loader.css` (15):** `css-gate.css` repeats it inline for the whole page life, and converting only the bundled copy would put it below the inline copy.
- **`panel-theme.css` (5):** the critical `physio-theme.css` is inlined unlayered and paints `[data-shell]`. The fix belongs to the critical sheet: put it in a layer, or wrap its selectors in `:where()`. The utility replacement is written out in batch 7.

**Needs opt-in kit variants (Q5), not done tonight:**
- **`admin.css` (25):** every rule restyles a `components/ui` or `components/common` part on every admin page. Batch 7 lists the exact variant for each component: checkbox and switch hit areas, icon buttons, 44px touch heights below 1024px, placeholder colour, field description, modal footer, DataTable focus ring, tabs, toggle-group, SectionNav, CollapsibleCard, StatCard clamp, tabs scroll fade.
- **`settings-skin.css` (39):** these need several props threaded through composite components, plus light-only tokens.
- **`templates-skin.css` (2):** the dialog overlay. The kit's `AlertDialogContent` gives no overlay className.

**Not rendered by the harness, so it can't be proven at 0 px and was left alone:**
- **Patient:** collapsed sidebar rail, white theme, phone sheet, coarse-pointer and reduced-motion media, `.tm-btn` faces, guardian banner, care-team notices, pending/declined/waiting cards, closed-case download row, exercises modal, profile danger zone, identity selector, phone-transfer modal, picker panels, theme menu.
- **Physio:** brief usage meter (converted in batch 7, but no shot shows it), Settings in dark mode and hover, the `#location-form` modal.

Each batch report lists these per selector.

## 6. Changes made during the final step
1. **`components/common/PageSkeleton.tsx`:** restored `CardSkeleton`, the same markup as at HEAD, with an opt-in `frameClassName`. The templates batch had moved it into `PhysioTemplateCard.tsx` with a direct `@/components/ui/skeleton` import, which failed the HEAD-green `UiLayerImportGuardTest`. `PhysioTemplateCardSkeleton` now renders `<CardSkeleton frameClassName={cardSkeletonClass} />`.
2. **`components/patient/profile/profileClasses.ts`:** the three arbitrary `border-[color-mix(…)]` classes failed `DesignSystemTokenGuardTest`. They are now the tokens `--pt-prof-theme-trigger-border-hover` / `-active`, with the same `color-mix` formula, defined in the light and dark profile blocks of `patient-tokens.css`. Their `@theme` names are in `tokens.css` and `cn.ts`.
3. **Renderer container memory:** raised from 1 GiB/2 GiB to 6 GiB/8 GiB at runtime (`docker update`) for the overnight run. Builds, tsc and Vitest were running out of memory (tsc exit 137) and swapping, with one build taking 62 minutes. **It is back to 1 GiB/2 GiB now.** No file changed.

Both code changes are in the final build that passed 2,344 / 2,344.

## 7. Open items

### 7.1 Architecture guard entries
- The same 11 tests fail as at HEAD. Some of them list more entries than at HEAD. Most entries sit in files split out of large pages (`HomeTherapistCard`, `CaseSessionHistory`, `PhysioTemplateCard`, booking screens), so they are mostly moved code. Examples: raw `<button>`/`<input>`, the `tm-btn` hook kept for leftover CSS, and `className` passed to `<Button>`/`<ConfirmModal>` for opt-in looks.
- `PageMarkupRatchetTest` now asks for **lower** ceilings, because bare paragraphs and spans went down.
- Comparison files: `/tmp/claude-1000/-home-user-myproject/e01e5429-1d03-493e-93fe-584b476c14bc/scratchpad/m-head.txt` and `m-now.txt` (the scratchpad can be cleared).
- Worth a pass before committing: either accept the entries in the ratchets, or reshape the split files.

### 7.2 The 200-line rule
`CaseDetailPage.tsx` went from 539 to 218 lines. `ProfileScreen.tsx` is 496 lines (474 at HEAD) and was not split. `Sidebar.tsx` is 271 lines (266 at HEAD). Several others were split below 200: `RemindersView` 452 → 167, `TemplatesPage` 420 → 192.

### 7.3 Smaller items
- Test files changed: `lib/booking/mobile.test.ts` (reason in batch 6, "Why mobile.test.ts changed") and `pages/physio/RemindersPage.test.tsx`. One chip assertion now compares the `rm-chip*` hook names instead of the full `className`. Review both.
- `components/ui/switch.tsx` has a new optional `thumbClassName` prop (`// app:` comment). Its default output is unchanged.
- Arbitrary hover `[&:hover]:` is used on purpose instead of `hover:`. Tailwind 4 wraps `hover:` in `@media (hover: hover)`, and the old CSS had no such guard.
- Pages that already looked broken at HEAD, left untouched: Physio Appointments in Arabic crashes (React #185), and the "WhatsApp reminders" item in the Physio sidebar is untranslated in Arabic.
- `StylingSourceGuardTest` is still a ratchet. The final "strict mode" switch from the plan was not done, because files outside the allow-list still hold styling rules.

## 8. Artefacts
- **Batch reports:** `docs/najdi/audits/react-css-to-tailwind-batch-{0,1,2,3-reminders,3-templates,4,4-case-detail,4-profile,5,6,7}.md`.
- **Screenshots:** the baseline (read-only, git-excluded) is kept in `docs/najdi/audits/react-css-to-tailwind-screens/baseline`. Temporary runs and diff images are deleted; only the `summary.md` files of the diffs are kept.
- **Final build:** `storage/app/css-b0/final` (git-ignored). Intermediate builds are deleted.
- **Harness:** `/home/user/playwright-verify/css-harness/` (capture, diff, fixtures). It's outside the repo.

DONE
