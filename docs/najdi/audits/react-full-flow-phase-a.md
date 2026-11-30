# React full flow: Phase A2 (two bug fixes)

Branch `work/from-play` @ `0f9f58ceb`, worktree `.worktrees/ff-a2b` (lane A2B). Nothing is committed or staged.
Only the two fixes you approved are in. The 404, the five Pest failures and the plan-lock copy are untouched.

## 1. Fix 1: Arabic Physio Appointments crash (React #185)

**Cause (confirmed by the test):** `calendarDefaults()` ran on every render and, for Arabic with Latin digits (Physio), built a new
`{ ...arLocale, code: 'ar-u-nu-latn' }` object each time. FullCalendar compares options by identity, so every render rebuilt its date
environment and fired `datesSet` again. `AppointmentsPage` sets state from `datesSet`, so it looped until React threw #185.

**Fix:** `components/common/canvas/calendar/Calendar.tsx`: the `ar-u-nu-latn` locale object is built once, at module level
(`latinArabic`), and `fullCalendarArabic()` returns it (or the plain `arLocale`). The optional `setPeriod` guard in
`AppointmentsPage.tsx` was **not** added: the loop is gone without it, and the page file stays untouched.

**Test (written first, new tests in `Calendar.test.tsx`, "calendarDefaults in Arabic with Latin digits (Physio)"):**

| Test | At HEAD (before the fix) | After |
|---|---|---|
| `calendarDefaults().locale` is the same object on every call, with code `ar-u-nu-latn` | **fails**: "expected {...} to be {...} // Object.is equality (serializes to the same string)" | passes |
| `<Calendar>` in Arabic/Latin digits, with a `datesSet` that sets state, renders without a loop (fewer than 5 `datesSet` calls) | **fails**: `expected 52 to be less than 5` (the loop was running) | passes |

The two existing Calendar tests still pass. `AppointmentsPage.test.tsx` has the same 7 failures before and after (they are in
the Phase 0 list: agenda/period tests, not this change).

## 2. Fix 2: "WhatsApp reminders" in the Arabic Physio sidebar

**Cause:** `lib/shell/localizeShell.ts` `ITEM_KEYS` had no `/reminders` entry, and `physio.shell_nav` had no `reminders` line in en or ar.

**Fix:**
- `localizeShell.ts`: `'/reminders': 'reminders'`.
- `resources/lang-parts/en/physio/shell.php`: `'reminders' => 'WhatsApp reminders'` in `shell_nav`.
- `resources/lang-parts/ar/physio/shell.php`: `'reminders' => 'تذكيرات واتساب'` (the same words as the reminders page title).

**Test (new file, not an edit to an existing assertion):** `lib/shell/localizeShell.physioNav.test.ts`. It feeds `localizeShell` the 11
real Physio paths and English labels, in the sidebar and in search, with the real Arabic catalog (`fullCatalog('ar')`), and asserts that
none keeps its English label and every label contains Arabic letters.

| | At HEAD | After |
|---|---|---|
| `localizeShell.physioNav.test.ts` | **fails**: the labels that kept English: `["WhatsApp reminders"]` | passes |
| `localizeShell.test.ts` (existing) | passes | passes |

**Export:** `i18n:export` could not be rerun: Docker/WSL interop went down at about 11:02 (every `docker.exe` call gives "Exec format
error", and the Docker Desktop WSL integration is empty). I added the `reminders` line by hand to the git-ignored
`resources/js/generated/i18n/{en,ar}/physio.json` of this worktree (same place in `shell_nav`), which is what the export would write. **The export
must be rerun when Docker is back** (`docker.exe exec -w /var/www/html/.worktrees/ff-a2b myproject-app-1 php artisan i18n:export`); it
only rewrites those two ignored files.

## 3. Files

| File | Change |
|---|---|
| `resources/js/spa/components/common/canvas/calendar/Calendar.tsx` | module-level `latinArabic` locale |
| `resources/js/spa/components/common/canvas/calendar/Calendar.test.tsx` | 2 new tests (existing 2 untouched) |
| `resources/js/spa/lib/shell/localizeShell.ts` | `'/reminders': 'reminders'` |
| `resources/js/spa/lib/shell/localizeShell.physioNav.test.ts` | new |
| `resources/lang-parts/en/physio/shell.php`, `resources/lang-parts/ar/physio/shell.php` | `shell_nav.reminders` |

No existing test file was changed in A2.

## 4. Screenshots

Harness: `/home/user/playwright-verify/css-harness` against `baseline-2` (read-only, not touched). All results below are against the final `baseline-2` (its `ready` flag is in `status.md`).
Shots are in `docs/najdi/audits/react-css-to-tailwind-screens/phase-a/` (git-excluded): `a2-before/` (copies of the 88 baseline shots that changed), `a2-after/` (captured from an A2-only build), `a2-changed-shots.txt` (the exact list), `diff-a2/` (the diff images).

### 4.1 Before and after

- **Arabic Physio Appointments (16 shots).** Before: the "Something went wrong" error screen (React #185), with "WhatsApp reminders" in English in the sidebar. After: the calendar renders, and the sidebar item reads "تذكيرات واتساب". Pixel differences or size changes on all 16: `physio/appointments__{default,empty,error}__*__ar__*.png` (default in colored, white, dark at 390, 768, 1024, 1440; empty and error colored at 390 and 1440). 8 are size changes (the page now has content, so it is taller than the error screen).
  - Note: the fixture for Arabic Appointments was recorded while the page crashed, so it has no `GET /api/physio/booking-requests` answer. The harness lists that as a "problem" for these 15 shots and the page shows its booking-requests area empty. The calendar itself is the real one. A fixture re-record would show the full page (harness work, not code).
- **Arabic Physio sidebar, every other Physio page (72 shots in the A2-only run, 118 more in the full run).** A single band of about 1,185 to 1,226 changed pixels at the "WhatsApp reminders" row (y about 510 to 530, at the sidebar edge; the sidebar is on the right in Arabic). The English word became the Arabic label. On `reminders` the count is slightly higher (1,225) because that row is the selected one.
  - Pages: analysis, dashboard (default, daily-briefing, loading, sidebar-sheet), income-statement, notifications, reminders, settings (all tabs), subscription, and in the full run exercises, exercise-details, patient-*, templates, etc. (all `__ar__`).
- **No other pixel changed** in the Physio portal: every English shot (425), and every Arabic shot except the band above, is identical.

### 4.2 Numbers

| Run | Build | Compared | Identical | Changed | Why |
|---|---|---:|---:|---:|---|
| `a2-after` (A2-only build `a2b-1`, Physio, partial run, then Appointments) | HEAD + A2 | 337 | 249 | 88 | 72 sidebar band (Arabic only) and 16 Appointments (Arabic only); 0 English |
| Full Physio portal, final build `a2b-8` (A2 + Phase B) | A2 + B | 814 | 608 | 206: A2 shots only | Every changed shot is an `__ar__` shot with the sidebar band, or an Arabic Appointments shot |
| All 6 portals, final build `a2b-8` | A2 + B | 2,344 | 2,138 | 206, all Physio Arabic and all A2 |
| Boot-flag neutrality (see Phase B report) | HEAD build and boot | 72 | 72 | 0 | |

The A2-only run was stopped before it covered every Physio shot (the machine was heavily loaded and the capture slots were shared). The other Physio shots, and every other portal, were compared on the final A2 + B build, which contains the A2 fix as well. A2 changes only `Calendar.tsx` (Physio-only), `localizeShell.ts` (returns the shell unchanged for English and for the other panels) and two lang lines, so Admin, Patient, Auth, Booking and Public cannot change because of it.

## Integration proof (main session, 2026-11-29)

- **Approval:** the user approved both A2 fixes on 2026-11-29 at about 16:00 EET, after the A1 recon. A2 is applied after Phase B as its own phase (`locks/phase-a2.patch`, relative to Phase B).
- **Build:** `.worktrees/ff-int-a2` = HEAD + Phase B + A2, build `css-b0/int-a2`. `php artisan i18n:export` in the app container gave the same `physio.json` as the hand-patched one.
- **Scope check:** all 454 Arabic Physio shots captured with `--boot`, then diffed against baseline-2 (2,712 shots, C1 states included). 260 differ. Each one was classified by the bounding box of its changed pixels (`a2-boxes.mjs`):
  - 16 are the Appointments page (all themes and widths), which now renders instead of the error screen;
  - 244 are the sidebar label only: one box of at most 158 × 17 px at y 515–531, the same place on every shot (x 1244–1399 at 1440, x 828–983 at 1024, the phone sheet at 390). A visual crop shows "WhatsApp reminders" become "تذكيرات واتساب";
  - 0 are anything else.
- The 206 of the A2B run became 260 here, because baseline-2 gained C1's Physio states. Phase B on its own is 0 px on every Physio shot.
- English shots are covered by the final full check of the merged tree.
