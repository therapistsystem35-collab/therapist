# React patient flow parity: full status report

Date: 2026-11-19 · Branch: `work/from-play` · Nothing staged or committed.
Reference: Filament production code at `origin/main` @ `7ed32dccd` (read-only snapshot), plus `docs/najdi/audits/react-patient-flow-parity-recon.md`.

---

## 1. Summary

| Screen | Scope | State |
|---|---|---|
| Tokens + shared components | Foundation for all screens | Done |
| A. Panel shell | Out of scope (dropped by you) | Not touched, except one RTL sidebar bug fix |
| B. Appointment details | Modal, both pages | Done, checked side by side |
| C. New appointment | Patient booking modal | Done, checked side by side and live |
| D. Health Profile | Medical history page | Done, checked side by side and live |/ac
| E. New case | Create-case modal | Built and reviewed; 2 small fixes pending |
| F. Case page | One long page, tabs removed | Built and reviewed; fixes pending |
| G. Session panel | Panel under the session carousel | Built, tested, reviewed; fixes pending |
| Security review of new endpoints | Backend | 1 medium and 1 low finding; fixes were in progress |
| Full test runs (Vitest + Pest, twice) | Final gate | **Not run** |
| Final review | Independent reviewer | Done once; re-check needed after fixes |

**Not done yet:** the fixes from the review, the full test runs, a rebuild, the final re-check, and your commit.

---

## 2. What is done, per screen

### 2.1 Foundation

- **Tokens:** one shared source. Raw colors in `styles/palette.css`, semantic variables in `styles/tokens.css`, physio-only values in `styles/physio.css`, dark values in `styles/dark-theme.css`, appointment colors in `styles/appointment-palette.css`, chart colors in `styles/chart-palette.css`.
- **Danger red** is `#dc2626`, scoped to the Physio portal as `--physio-danger`. The global `--destructive` is unchanged.
- **Dark-mode primary** stays `#2a7ac0`. Production's `#5ba4e0` failed the contrast guard (white on it is 2.68:1), so it was not used.
- **Shared components** (in `components/common/`):
  - New: `SectionLabel`, `SegmentedChoice`, `SoftButton`, `Pill`, `IconCircleButton`, `CollapsibleCard`, `CountLine`, `modal/ModalKebabMenu`, `modal/ModalDraftRestored`, `modal/PhysioModalForm`, `modal/DetailSheet`, `modal/ModalCloseButton`, `casepage/*`, `session/*`.
  - Extended with additive props only: `FormModal` (`frame`, `size`, `mobileFullScreen`, `confirmDiscard`), `EmptyState` (`appearance`, `addAction`), `DropdownMenu` (`appearance`), `Tabs`, `RecordTable`, `DatePicker` (`iconPosition`), `Textarea`.
- **Shared draft hook:** `lib/hooks/useModalDraft.ts` (in-memory, per key). Used by the patient booking modal and the New case modal.
- **Guards:** token, portal, translation, Blade-free and contract guards are in place and were green except for the known items in §5.

### 2.2 B. Appointment details modal: done

- One `AppointmentDetailModal` (`pages/physio/appointments/`) serves the patient chain and the calendar.
- Key/value table in Filament row order: time zone, type pill, location chip, status pill, phone, notes, sessions this day, last session, reminders-off note.
- Footer buttons follow Filament's status matrix (Complete, Missed, Cancel, Scheduled). The patient chain now has status buttons; it previously had none.
- Kebab menu: chain shows Delete only; calendar shows View patient and Delete.
- **New endpoint:** `GET /api/physio/calendar/appointments/{id}/context`. Returns last session and sessions on that day, both **scoped to the current therapist**.
- Side-by-side screenshots checked at 1440 and 390 in English, and Arabic at 1440.
- **Calendar "Edit" is not in the menu:** there is no endpoint to update a calendar appointment yet.

### 2.3 C. New appointment (patient booking): done

- Patient card, Schedule section (date, time with AM/PM, duration, location with clinic dropdown inside the Clinic option), appointment type (4 segmented), notes.
- **"0 min" bug fixed.** Root cause: Laravel's resource layer turned the minutes-keyed durations map into a plain list, so the select got keys 0-3 and the default 45 matched nothing. Fixed with `preserveKeys` on three resources. The calendar booking modal had the same bug and is fixed too.
- Silent in-memory draft: Esc, X and overlay keep it; Cancel discards it; reopen restores it; key shared per patient; blur-capture bug fixed.
- Phone: full-screen form, Cancel above Save.
- **Deliberate differences (you approved):** formatted date, toast without the time-zone caption, no draft for an untouched form.

### 2.4 D. Health Profile: done

- Sleep pattern card removed from the page. Backend endpoint, route, rules and data kept.
- Tabs match Filament's values. Focus ring only for keyboard focus.
- Table column widths match Filament: its per-column widths were never compiled, so columns share the width equally.
- Empty states: 48px rounded icon box, dashed "+ Add …" footer link; on phones, a bordered box.
- Patient sub-navigation (`PatientRecordNav`) now matches Filament's mobile record nav, with the patient name above it. Shared with Subjective Info and the appointment chain.
- Document dates zero-padded on the client ("Nov 04, 2026").
- Navigation guard and `beforeunload` guard added, with Filament's wording.
- Side-by-side checked at 1440 and 390, English and Arabic.

### 2.5 E. New case modal: built, pending 2 fixes

- `pages/physio/patients/NewCaseModal.tsx`, mounted by `PatientProfilePage` for create. The edit path still uses the old `CaseFormModal`.
- Layout matches Filament: 768px frame, subtitle, CASE DETAILS label, Title | Cause, Body area | Case type | Start date, Severity (3 segmented, per-option colors, click again to clear), Diagnosis | Notes.
- Start date uses the local date (fixes the UTC bug), max today. Enter submits.
- No Status field; the server defaults to active.
- Silent draft: Esc, X and overlay keep it; Cancel discards it. The reviewer confirmed this live, in English and Arabic.
- Payload: `{caseForm}` with 8 fields, no status.
- **Pending:** the title field is not natively `required` (only the star is shown).
- **Known differences:** the date input is a DatePicker, not the browser's native field; the typeahead is a native `datalist`, not Filament's listbox (deferred).

### 2.6 F. Case page: built, pending fixes

- Tabs (Main / Sessions / Assessments / Files) removed. Replaced by one long page as in Filament: breadcrumb and title, header buttons (Add session, Upload doc, Case brief when enabled, gear menu), closed-case notice, info card with dividers and the pain-map column, notes and discharge cells, Referral & Assessment (collapsed by default, 3 accented blocks), sessions card with pain-progression chart and card carousel, mobile anchor nav.
- Modals: New Session, Edit Referral, Edit Activities, Edit Notes, Edit Discharge, Edit Case, Close case, Upload doc (with success step), Page layout (5 toggles, stored locally and read by the session panel), template assign / fill / view / remove, text preview.
- Unsaved-changes prompt and navigation guard via `caseUnsaved.ts`.
- Timeline date zero-padded on the client ("May 01, 2026").
- Pain chart uses physio-scoped colors.
- **Backend for F (done):**
  - Case-level referral: migration `2026_11_10_000001_add_referral_detail_columns_to_injuries_table.php` (byte-identical to `main`), `Injury` fields, DTO, action, validation. Reads and writes the case. Patient columns are never written by new code.
  - Pain progression data and `case_ordinal` on sessions.
  - Assigned-template Fill, View and Delete for case and session.
  - Session `assignable_templates` (session-applicable templates only).
- **Known differences:** the case assign picker is a Combobox; the fill/view modal shows only the day for "Last filled"; the template "Last filled" has no time (API gives the date only); Filament's CSP-blocked fonts issue is pending.

### 2.7 G. Session panel: built, pending fixes

- `pages/physio/patients/case/session/` (panel, sections, 8 modals, helpers). Shared `components/common/session/*` (`PainSlider` is the 0-10 slider).
- Toolbar: Add Payment (warning), Edit Session (info), Delete Session (danger). Hidden when the case is closed.
- Sections, open by default: Session Info (payment pill in the therapist's currency), Treatment (inline editor, clamp, View full), Exercises (table, inline edit, remove confirm, Rows 10/25/50, Download PDF, Create exercise, Add Exercise with full dose fields), Assigned Templates (assign, fill, view, remove).
- Modals: Edit Session (wired to the existing PUT), Add Payment, typed-DELETE delete session, add exercise, create exercise (reuses the library form), assign template, fill/view template (SurveyForm), text preview.
- Layout toggles (Treatment, Exercises, Templates) hide those sections.
- Tests: 36 Vitest tests passing at last run.
- **Backend for G (done):** session exercise PUT and DELETE, full dose fields in the resource, `case_ordinal`, `assignable_templates`.
- **Known differences:** the Info header tint is now a token (`#eef6fb`), applied; the "Assign Template" button is solid primary; Weight and Notes columns show below 1280px (Filament hides them, pending).

---

## 3. Fixes in flight when I stopped (not verified)

Two background fixers were stopped mid-task. **Their edits may be partial. Review the diff before relying on any item below.**

### 3.1 Backend fixer (stopped)

| # | Finding | Severity | Intended fix | State |
|---|---|---|---|---|
| S1 | Exercise id accepted without a visibility check: a therapist could attach another therapist's private or inactive exercise to a session (`PhysioCaseSessionController::exerciseId`, used by `storeExercise` and `updateExercise`). Confirmed by reading the code. | **Medium (security)** | Resolve through the library's own visibility rules (default + active, or own custom); drop the raw numeric id branch; 422 for anything not visible. Tests for other therapist's private, inactive, default, and own custom. | Unknown. The fixer had 6 failing tests when stopped. |
| S2 | A nested array in a template answer causes a 500 (`Array to string conversion` in `serializeSurveyValue`). Authenticated and owner-only, rolled back, no data impact. | Low | Validate answer values as scalars or arrays of scalars; 422 otherwise. Test. | Unknown |

### 3.2 Frontend fixer (stopped)

| # | Finding | Severity | Intended fix | State |
|---|---|---|---|---|
| F1 | After a reload with `?session_id=`, the open session's card isn't highlighted, and clicking it again doesn't deselect. Cause: the page compares the URL's encrypted id with the card's id, and the encrypted id changes on every response. | **High** | Compare by a stable key from the case detail resource. Vitest test. | Unknown. The fixer had reached the title `required` item. |
| F2 | "Case title *" has no native `required` attribute. | Medium | Pass `required` to the input. Test. | Partly done (the fixer's last note said to add `required`) |
| F3 | About 24 console errors per case-page load: Google Fonts blocked by CSP, from the SurveyForm CSS. | Low-medium | Override the survey font to the app font, or lazy-load the survey CSS. | Not done |
| F4 | Exercise row buttons named "Edit: name" / "Remove: name"; Filament uses "Edit name" / "Remove name". | Visible | Rename; update tests. | Not done |
| F5 | Weight and Notes columns show below 1280px; Filament hides them below xl. | Visible | Hide below 1280px. Phone card layout is intended. | Not done |
| F6 | Arabic: the Body area select has no chevron. | Visible (RTL) | Logical positioning in the shared Select. | Unknown |
| F7 | Arabic: user text with leading or trailing punctuation shows a stray period. | Nit (RTL) | `dir="auto"` on user-text cells. | Not done |

---

## 4. Still to do

### 4.1 Must do before commit

1. **Review and finish §3** (both fixers' diffs). Confirm S1 is a real fix, with its tests passing.
2. **Rebuild the frontend** in the renderer container (the app container has no Node). Command used before:
   `"/mnt/c/Program Files/Docker/Docker/resources/bin/docker.exe" exec -w /var/www/html -e NODE_OPTIONS=--max-old-space-size=6144 myproject-renderer-1 sh -c 'node scripts/tokens-export.mjs && node node_modules/vite/bin/vite.js build && node node_modules/vite/bin/vite.js build --ssr && node bootstrap/ssr/renderer.mjs prerender'`
   Then restart app, renderer, nginx and queue, and confirm the served bundle hash changed (the last one was `main-Dth2abJL.js`).
3. **Full Vitest suite, twice**, identical counts. Last full frontend run: 150 files / 928 tests in the scoped run; the full run was not repeated after the latest edits.
4. **Full Pest suite, twice**, identical counts, inside `myproject-app-1`, serially (no `--parallel`), with `--exclude-testsuite=Browser` if phpunit lists it. Nothing else may be running Pest at the same time (concurrent runs corrupt the test DB). Faking of remote disks is in place.
5. **Architecture guards:** only the 3 known DashboardPage failures may remain (§5).
6. **Delete verification screenshots** before committing: `docs/najdi/audits/react-parity-screens/` is git-ignored, but the `review/` and `live/` folders hold generated PNGs. Delete them when you're done with them.
7. **Your commit.** I haven't committed or staged anything.

### 4.2 Needs your decision

| Item | Why it's open |
|---|---|
| Demo clinic location | James Demo's appointments have no clinic row, so the detail shows "Clinic". Fix is a seeder change plus a dev-data backfill. Needs your approval. |
| Input border and label colors | Modal fields use `#e5e7eb` / weight 500 / `#0f172a`; Filament uses `#d1d5db` / weight 600 / `#374151`. Needs a token decision. |
| Typeahead | Filament has a custom suggestion list; React uses a native `datalist`. Large change. Approve? |
| Dates | Filament zero-pads the day in several places; React shows "Nov 1". The carousel and API still use `M j, Y`. Shared backend formatting; approve a change? |
| "Last filled" time | Filament shows the time; the API returns only the date. Needs a backend label change. |
| Arabic date digits | The new-case date input shows Latin digits next to Arabic-digit tables. Accepted or changed? |
| Calendar "Edit" | Needs a calendar update endpoint and an edit-mode booking modal. Out of this patient-flow scope unless you want it. |
| Assigned-template "Last filled" with time, and the case assign combobox | Covered above; confirm whether the combobox change is wanted as a Combobox (it's a native select in some places). |

### 4.3 Not verified (I could not check these)

- **Closed case:** the demo data has no closed case, so the closed-case notice, discharge card and hidden Add session button were not seen live.
- **Edit Referral and Edit Case modals:** not opened live (the demo case has no referral data).
- **Filled-template fill/view (SurveyJS):** not opened live, to avoid writing data.
- **Arabic restored-draft banner:** text not matched.
- **Chart colors and head tints:** confirmed in the built CSS only, not visually (the demo case shows the empty chart state).
- **Layout toggles in the panel:** covered by unit tests; not toggled in a browser.
- **Phone (390) review of F and G:** the reviewer checked layout and clickability, but the 390 side-by-sides for F and G were not all reviewed by me.

---

## 5. Test and guard status

| Suite | Last result | Notes |
|---|---|---|
| Pest: touched feature tests (B, C, D, referral, exercises, templates, case, session) | Passed at their last runs | Re-run after §3 fixes |
| Pest: `tests/Unit/Architecture` | Green except 3 | The 3 come from `DashboardPage.tsx` (`physio-dashboard-stats-heading` and classes), which nobody in this work touched |
| Pest: translation, language, token, Blade-free guards | Green at last run | |
| Vitest: scoped runs (components, physio pages, lib, shells) | Last scoped run: 150 files / 928 tests passing | Not the full suite |
| Vitest: `Patients.test.tsx` | 45 passing | Fixed by making the header counts plain text, as production does |
| Full Vitest suite | **Not run** | |
| Full Pest suite | **Not run** | Must be run twice |
| TypeScript | Only 2 errors, in `lib/api/physio/exercises.ts` (lines 200 and 225), not touched by this work | Pre-existing |

Test-safety change: `tests/TestCase.php` fakes every remote (s3-driver) disk in every Feature and Unit test, so the suite cannot reach production storage. `AdminBlogPostsTest` also fakes `r2` explicitly.

---

## 6. Known issues and deliberate deviations

**Deliberate (you approved):**
- Formatted date in the new-appointment modal (no native date field).
- Toast without the time-zone caption.
- No draft for an untouched form.

**Deliberate (kept from earlier decisions):**
- Payment pills use the therapist's currency.
- Lucide icons chosen to match Heroicon size and color.
- Dark-mode primary `#2a7ac0` (contrast guard).
- Four Filament color pairs below WCAG AA kept for parity (pinned as floors in the guard).

**Pre-existing, outside this work:**
- `DashboardPage.tsx` breaks 3 architecture guards.
- `Patients.tsx` header counts were missing separators (now fixed, §2.1 context).
- `lib/api/physio/exercises.ts` has 2 TypeScript errors.

**Data and seeding:**
- James Demo's appointments have no clinic location (shows "Clinic").
- Dev DB already ran the referral migration; no new migration is needed.

---

## 7. Files

### 7.1 Backend (changed)

`app/Domains/Injuries/{Actions/UpdateCaseReferralBackgroundAction.php, DTO/UpdateCaseReferralBackgroundData.php, Models/Injury.php, Requests/UpdateCaseRules.php, Services/InjuryService.php}`
`app/Domains/Sessions/{Repositories/SessionRepository.php, Services/SessionService.php}`
`app/Domains/Templates/Requests/AssignTemplateRules.php`
`app/Http/Controllers/Api/Physio/{PhysioCaseDetailController.php, PhysioCaseSessionController.php}`
`app/Http/Resources/Physio/Appointments/{BookingFormOptionsResource.php, CalendarFeedResource.php, PatientAppointmentsResource.php}`
`app/Http/Resources/Physio/Cases/{CaseDetailResource.php, CaseSessionResource.php, CaseTemplateEntryRows.php}`
`routes/api.php`
`lang/{en,ar}/physio.php`, `lang/{en,ar}/kit.php`
`tests/Feature/Api/{AdminBlogPostsTest.php, PhysioAppointmentsChainTest.php, PhysioCalendarTest.php}`
`tests/TestCase.php`
`tests/Unit/Architecture/{DesignSystemTokenGuardTest.php, page-markup-ceilings.php}`
`tests/Unit/Domains/Injuries/Actions/UpdateCaseReferralBackgroundActionTest.php`

### 7.2 Backend (new)

`app/Domains/Appointments/DTO/AppointmentDetailContextData.php`
`app/Domains/Templates/Actions/` (FillAssignedTemplateAction)
`app/Http/Controllers/Api/Physio/{PhysioAppointmentDetailContextController.php, PhysioAssignedTemplateController.php}`
`app/Http/Controllers/Api/Physio/Support/PhysioAppointmentDetailContext.php`
`app/Http/Resources/Physio/Appointments/AppointmentDetailContextResource.php`
`app/Http/Resources/Physio/Cases/AssignedTemplateResource.php`
`database/migrations/2026_11_10_000001_add_referral_detail_columns_to_injuries_table.php`
`tests/Feature/Api/{PhysioAppointmentDetailContextTest.php, PhysioAssignedTemplatesTest.php, PhysioCaseReferralTest.php, PhysioSessionExercisesTest.php}`

### 7.3 Backend (deleted)

- `GetAppointmentDetailContextAction` (moved into `Support/PhysioAppointmentDetailContext.php`).
- Unused unscoped last-session query (`findLastSessionForPatient`).

### 7.4 Frontend (changed, 46 files)

Shared components, shell, pages, API clients, styles and tests, including `CaseDetailPage.tsx`, `PatientProfilePage.tsx`, `MedicalHistoryPage.tsx`, `AppointmentsChainPage.tsx`, `AppointmentsPage.tsx`, `Patients.tsx`, `PatientRecordNav.tsx`, `FormModal.tsx`, `RecordTable.tsx`, `Tabs.tsx`, `EmptyState.tsx`, `DropdownMenu.tsx`, `DatePicker.tsx`, `Textarea.tsx`, `Button.tsx`, `ui/button.tsx`, `ui/native-select.tsx`, `lib/api/physio/{appointments,cases,patientProfile,patientRecord}.ts`, `lib/api/queryKeys.ts`, and the `styles/*.css` token files.

### 7.5 Frontend (new, ~60 files)

Foundation components (§2.1), `components/common/{casepage,session}/`, `modal/{PhysioModalForm,DetailSheet,ModalCloseButton,ModalDraftRestored,ModalKebabMenu}.tsx`, `lib/hooks/useModalDraft.ts`, `lib/api/physio/caseSession.ts`, `pages/physio/appointments/`, `pages/physio/patients/{NewCaseModal,PatientBookingModal}.tsx`, `pages/physio/patients/case/{CaseInfoSection,CaseLayoutModal,CaseReferralSection,CaseSessionsSection,CaseTemplateModals,CaseTextPreviewModal,NewSessionModal,UploadDocModal,caseLayoutPrefs,caseUnsaved,useFieldsDirty}.ts(x)`, `pages/physio/patients/case/session/`.

### 7.6 Frontend (deleted)

- `SleepPatternCard.tsx` and its test.
- `pages/shared/appointments/AppointmentBookingFields.tsx` and its test (moved to `pages/physio/appointments/CalendarBookingFields.tsx`).
- Case tabs: `CaseMainTab`, `CaseAssessmentsTab`, `CaseFilesTab` (and test), `CaseSessionsTab`.
- `SessionModals.tsx`.

### 7.7 Outside the repo (scratch and harness)

- Screenshot harness: `/home/user/playwright-verify/parity/` (`run.mjs` and screen definitions for appointment-detail, new-appointment, health-profile, new-case, case-page, session-panel).
- Review scripts: `/home/user/playwright-verify/parity/review-*.mjs`.
- Screenshots: `docs/najdi/audits/react-parity-screens/` (git-ignored).

---

## 8. Recommended order from here

1. Review and finish the §3 fixes (S1, S2, F1–F7).
2. Rebuild, restart, and confirm the bundle hash changed.
3. Re-run the reviewer's live checks on E, F and G for the fixed items only.
4. Full Vitest run, twice. Full Pest run, twice (serially, nothing else running).
5. Decide the §4.2 items.
6. Delete the verification screenshots.
7. You review the diff and commit.
