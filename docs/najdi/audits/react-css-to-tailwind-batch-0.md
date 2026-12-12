# React CSS → Tailwind: batch 0 (foundation, no visual change)

Branch `work/from-play` @ `ac43b6520` plus uncommitted changes. Date: 2026-11-28. Track: [recon](react-css-to-tailwind-recon.md).
Nothing is committed or staged. Batch 0 changes **no pixels**. Proof: 2,344 of 2,344 screenshots are identical to the locked baseline (section 4).

## 1. What changed (files)

| File | Change |
|---|---|
| `.cursor/rules/theralink.mdc` | New SPA UI rule 5, "Plain CSS is allowed only where listed" (old items 5-14 renumbered to 6-15). Verification item gains the screenshot-harness exception for this track. |
| `resources/js/spa/styles/tokens.css` | New `@theme inline` block (+143 lines) after the existing one. It names 112 colours, 15 radii and 7 shadows for the raw variables the legacy page and skin CSS use, e.g. `--color-pt-text: var(--pt-text)`. Palette steps and gradients are not named. Unused names emit nothing. |
| `resources/js/spa/styles/app.css` | 19 `@custom-variant`s after `dark`: `colored`, `white` (same `:where([data-theme=…])` form as `dark`). Exact inclusive width queries: `upto-1199`, `upto-1100`, `upto-1023`, `upto-960`, `upto-768`, `upto-767`, `upto-640`, `upto-639`, `upto-480`, `upto-430`, `below-360` (= `max-width: 359.98px`). Height queries: `upto-h-720`, `upto-h-640`. Input queries: `can-hover`, `touch-only`, `coarse-pointer`, `no-script`. |
| `resources/js/spa/lib/cn.ts` | The new names are added to `extendTailwindMerge` (shadow, radius, color). |
| `resources/js/spa/styles/{admin,physio,patient,auth,booking,public}.css` | Per-portal `@source not` block: `../test`, `../**/*.test.{ts,tsx}`, `docs/`, `tests/`, plus the SPA folders the portal never imports (admin 28, physio 13, patient 30, auth/booking/public 36). |
| `resources/js/spa/styles/portalSources.test.ts` (new, 171 lines) | Vitest guard for the scoping lists (section 5). |
| `tests/Unit/Architecture/StylingSourceGuardTest.php` (new, 419 lines) + `styling-source-ceilings.php` (new) | Styling-source guard in "ratchet" mode (section 6). |
| `docs/najdi/audits/react-css-to-tailwind-recon.md` | One sentence reworded (line 170), see 3.1. |

The screenshot harness and its images are outside git:
- The harness is in `/home/user/playwright-verify/css-harness/`.
- The images are in `docs/najdi/audits/react-css-to-tailwind-screens/`, which is listed in `.git/info/exclude`.

## 2. Screenshot harness and baseline (items 2 and 3)

**How it works:**
- It replays recorded API fixtures, so the server API is never called. Writes are answered locally and none reached the server.
- Sessions are minted via tinker in the app container. Those session rows are the only server-side writes.
- Accounts: admin user 1, physio user 4, patient user 5, booking slug `9CPN-3T5U`.
- Booking screens are built from the Pest snapshot JSON; public pages use crafted JSON.
- Timezone is Asia/Beirut and randomness is seeded. Date is frozen on auth, booking and public. The other portals keep a running clock so Chart.js can animate.
- Masked areas: Turnstile, the login logo, and the OTP resend countdown. External images (avatars, flags, R2) become a flat tile.

**Coverage:**

| Portal | Routes | Default shots | State shots | Themes |
|---|---:|---:|---:|---|
| admin | 34 | 816 | 306 | colored, white, dark |
| physio | 21 | 492 | 322 | colored, white, dark |
| patient | 6 | 96 | 48 | colored, dark |
| auth | 8 | 64 | 8 | default |
| booking | 21 | 168 | 0 | default |
| public | 3 | 24 | 0 | default |
| **Total** | **93** | **1,660** | **684** (142 states) | |

- Default views cover every theme × en/ar × 390/768/1024/1440 px.
- States (modals, drawers, tabs, errors, menus) run at 390 and 1440 px, in two themes.

**Not covered:**
- Physio Appointments in Arabic: the month, week, day and create-modal states are dropped (see 2.1).
- Physio medical-history "add condition" in Arabic, because no Arabic label exists.
- Login 422 state: submit stays disabled behind Turnstile.
- 768/1024 px for most states.
- The site and PDFs, which are out of scope.
- Avatars and flags are not pixel-real.

**Self-check (item 3):**
- It took three pairs of runs.
- Pair 1 had 214 differences: anti-aliasing noise under parallel load, react-query retries and toasts. Fixed with Chromium raster flags, a 3.8 s quiet wait, toast and animation waits, and one Chromium per worker.
- Pair 2 had 5-7 differences: raster image resampling and a ticking OTP countdown. Fixed with masks, a majority-of-reloads rule, and three identical screenshots before a shot counts as settled.
- Pair 3: **2,344 / 2,344 identical**.
- The baseline was captured solo (8 workers, 3,363 s). It diffs 0 px against self-check run 2 and is `chmod -R a-w`.

### 2.1 Pages that already look broken at HEAD (recorded as they are, not touched)
- **Physio → Appointments in Arabic** crashes with React error #185 ("maximum update depth"). It reproduces against the live app. The baseline holds the error screen for its 16 Arabic default shots.
- **Physio sidebar in Arabic:** "WhatsApp reminders" is not translated.
- **Patient Arabic screens:** a `TypeError … reading 'count'` was seen once in an early run and not in the final runs. Not traced.

## 3. Theme names, variants, `cn.ts` (item 5): CSS byte-identical

- Build: `vite build --outDir storage/app/css-b0/step1`. The harness reads `public/build`, so no build ever goes there.
- **Result: all 18 built CSS files are byte-identical (sha256) to the HEAD build.**

### 3.1 One trap found and fixed
The first step-1 build was not identical: 3 rules per portal sheet appeared (`.rounded-rm`, `.shadow-rm`, `.colored:bg-card`). They came from text, not code:
- The new `cn.ts` comment named two classes.
- The recon report mentions `colored:bg-card`. Every portal sheet scanned `docs/**/*.md` at that point.

Once a theme name exists, any file that spells the class makes Tailwind emit it. I reworded both lines and the next build was byte-identical. Docs are no longer scanned (section 4).

### 3.2 `cn.ts` merge behaviour
I checked the same 11 merges against the old and new `cn.ts`:
- **Before:** `cn('shadow-card','shadow-rm')` kept both, because `shadow-rm` was read as a shadow colour. `cn('rounded-md','rounded-rm')` also kept both.
- **After:** the later class wins in both cases.
- Every existing merge is unchanged (`text-sm`/`text-label`, `shadow-sm`/`shadow-card`, `px-2 px-4`, colours).

**Cost:** `main.js` +2.5 KB (910.9 → 913.4 KB). That is the 112 colour names. Exactness rule 8 requires them, although tailwind-merge already merges colour names correctly.

## 4. Per-portal source scoping (item 4)

Each portal sheet used to scan the whole SPA plus `docs/**/*.md` and `tests/`. Now each one skips the folders its panel never imports.

**How the import closures are computed:**
- A panel's closure is `main.tsx` + the router's static imports + its own shell + its own lazy routes.
- Auth, Booking and Public share one document (`AuthLayout`), so they share one closure.
- A panel document never renders another panel's routes: `lib/navigation/documentHost.ts` reloads the document when a route leaves its panel.
- Only folders fully outside a closure are listed. Single files in shared folders stay scanned, so the lists stay short.

**Proof 1: what the built CSS lost and gained.** Each sheet is compared as (at-rule context, one selector, one declaration) atoms against the HEAD build:

| Sheet | Raw bytes | Gzip bytes | Atoms | Added | Removed |
|---|---|---|---|---:|---:|
| admin | 568,145 → 320,266 | 80,893 → 45,841 | 9,624 → 6,023 | **0** | 3,601 |
| physio | 603,033 → 400,336 | 86,663 → 58,230 | 10,671 → 7,798 | **0** | 2,873 |
| patient | 680,584 → 429,676 | 97,070 → 61,717 | 12,705 → 9,049 | **0** | 3,656 |
| auth | 535,994 → 258,792 | 77,648 → 38,311 | 8,857 → 4,793 | **0** | 4,064 |
| booking | 569,016 → 289,798 | 83,074 → 43,465 | 9,687 → 5,579 | **0** | 4,108 |
| public | 535,996 → 258,794 | 77,650 → 38,312 | 8,857 → 4,793 | **0** | 4,064 |

- Nothing was added or changed; scoping only removes.
- Every removed atom is in Tailwind's own output: `@layer utilities`, `@layer theme`, `@layer properties`, and `@property` rules for removed utilities. No hand-written rule changed.
- All other sheets (site, print, errors) are byte-identical.
- (A naive line diff showed about 11 "added" rules per sheet. They are rules the minifier had merged with a selector that is now gone, e.g. `.shrink`, so they now print on their own.)

**Proof 2: static reachability.** For each portal I checked every removed class and theme variable against that portal's closure files, `resources/js/documents`, `app/**/*.php` and `lang`. I also matched runtime-built prefixes (`` `foo-${…}` ``, `'foo-' +`). There were 17 hits, all false positives:
- `group`, `peer`: from inside removed `:where(.group)` selectors.
- `contents`: from inside the removed arbitrary selector `fieldset:not(.contents)`.
- `group-${index}`: a React `key`.
- `data-${…}`: builds attribute names.
- `--ease-in`: prefix of `--ease-in-out`.
- `--color-tl-page`: only the removed `bg-tl-page` used it.

**Proof 3: `CssReachabilityGuardTest`:** passes.

**Proof 4: full screenshot diff.**
- Build `storage/app/css-b0/step2` was made before any batch 1+ edit.
- All 93 routes, all themes, locales, widths and states.
- **2,344 compared, 2,344 identical, 0 different, 0 size mismatch, 0 missing → PASS (0 changed pixels).**

## 5. `portalSources.test.ts` (keeps the scoping honest)

**What it does:**
- Recomputes the six closures with `@babel/parser`, reading sources through `import.meta.glob(…, ?raw)`.
- Parses each sheet's `@source not` folders.

**What it fails on:**
- A file the portal imports sits in a folder its sheet excludes. The message says which line to delete.
- An excluded folder no longer exists.
- A closure looks broken: it must contain `main.tsx` and the portal's shell, and have more than 50 files.

**Results:**
- 18/18 pass.
- Bite test: adding `@source not '../shells/physio'` to `physio.css` fails test 1. It names `GlobalPopups.tsx`, `LocaleToggle.tsx` and one more file. The line was then removed and the file confirmed identical to before.

**Notes:**
- Vitest stubs every `.css` import, `?raw` included, so the six sheets are read with a dynamic `node:fs` import. The module name is held in a variable, so tsc needs no Node types.
- `@babel/parser` is a transitive dependency, not listed in `package.json`.

## 6. `StylingSourceGuardTest` (item 6)

Six tests:
1. Every CSS file under `resources/js/spa` and `resources/js/documents` (site excluded) is on the list.
2. Per-file styling-rule and hex counts equal their ceiling in **both** directions. A count above the ceiling fails; a count below it fails until you lower the ceiling.
3. No `@apply`.
4. CSS imports match the map.
5. Static inline styles match the map (empty).
6. Counter self-test.

- **Not counted:** `@font-face`, `@keyframes`, `@theme`, `@custom-variant`, `@utility`, `@property` bodies, variable-only blocks, third-party selectors (`.fc-`, `.sd-`, `.sv-`, `.svc-`), and `html.` / `body.` class rules.
- **Mode:** a ratchet. It is green today and can only move down. Switching to strict, where only listed files may hold styling rules, comes after batch 7.

## 7. Baselines (item 7)

All counts are at HEAD `ac43b6520` before any change unless marked.

| Check | Result |
|---|---|
| tsc | exit 1, **10 errors in 6 files**: `lib/api/physio/exercises.ts` 205, 230 (TS18047); `lib/booking/design.test.ts:84` and `mobile.test.ts:2` (TS2591); `CaseSessionPanel.tsx` 84, 87, 89 ×2 (TS2339); `LocationFormModal.tsx:178` (TS6133); `settings/booking/logic.ts:4` (TS6196). With batch 0: same 10. |
| Vitest (quiet full run, no CI) | 43 failed, 2,426 passed, 1 skipped (2,470) in 12 of 307 files; 1,576.8 s. Failing files: Subscription 24, AppointmentsPage 7, marketing.test 2, clinic scene 2, and one each in messages, IncomeStatement, Patients, PhysioExercisesPage, CaseDetailPage, SessionExercisesSection, ProfileTab, GlobalPopups. Flaky: AiUsage "clears every filter…" and clinic scene "keeps every planted foot…". With `CI=true`: +2 (the `appointments-schedule` en/ar snapshots are missing at HEAD), so 45 expected. **Run Vitest with `CI=true`.** Without it Vitest writes the missing snapshot into `print.test.ts.snap` (happened once; restored from HEAD). |
| Architecture (Pest `tests/Unit/Architecture`) | 11 failed, 104 passed at HEAD: ComponentKit, DataDisplayPrimitive, DesignSystemContract ×4, DesignSystemToken (`DataTable.tsx` color-mix class), PageMarkupRatchet, TranslationSource ×2, UiDebt. With batch 0: the same 11 fail, plus 6 new passing tests (StylingSourceGuard). `CssReachabilityGuardTest` passes. |
| Pest ×2 (Unit + Feature, 4 processes) | Both runs identical: 16 failed, 35 skipped, 5,980 passed (34,888 assertions). The 16 are the 11 architecture tests above plus 5 Feature tests: PhysioSessionExercisesTest ×2, PhysioSettingsTest (WhatsApp preview, final-class mock), LoginSpaTest (maintenance notice), PhysioAssignedTemplatesTest (500 at `SurveyJsTemplateMapper.php:620`). |
| Build + budget | Fails at HEAD and with batch 0. Vite total: 9,474.9 → **7,978.2 KB** (limit 6,347.7). Portal CSS (limit 146.5 KB): patient 664.6 → **419.6**, physio 588.9 → **391.0**, booking 555.7 → **283.0**, admin 554.8 → **312.8**, auth and public 523.4 → **252.7**. `main.js` 910.9 → 913.4 (limit 839.8). Site home CSS 100.1 (limit 98.1, unchanged; site out of scope). |

The budget tool's KB figures are its own rounding of the raw sizes in section 4.

**Not run:** the full Pest suite after the batch 0 changes. By the time the screenshot proof passed, batch 1+ edits were already in the working tree, so a run then would test both together. The batch 0 changes outside CSS and TS are the rule text and the new architecture tests, which were run on their own. A full Pest run over the whole result is planned at the end of the track.

## 8. Decisions made in batch 0
- Variant names: `upto-N` for inclusive `max-width: Npx`, and `below-360` for the one fractional query. This avoids the exclusive `max-[N]:` (`width < N`). Arbitrary `max-[480.02px]:` was not used.
- Scoping is folder-level only, and only for folders fully outside a closure. Single files in shared folders stay scanned. A safe over-include costs bytes, never pixels.
- `docs/`, `tests/`, `spa/test` and `*.test.*` are excluded from every portal sheet. The docs scan was the cause of the step-1 trap (3.1).
- Builds for this track go to `storage/app/css-b0/<name>` (git-ignored by `storage/app/.gitignore`). `public/build` stays the HEAD build the harness baseline was taken from.
