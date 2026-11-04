# Physio Panel — Page 4: Cases & Sessions

Case (`Injury` model, UI always "Case") lifecycle, `WorkoutSession` records, exercise assignment, pain tracking, report generation on close.

## 🔒 Security

- Session delete verifies the full session → case → person → therapist chain — confirm a crafted request against a session belonging to a case that doesn't fully resolve to the current therapist is rejected, not just checked at the case level and assumed safe below that.
- Delete pattern requires typing `DELETE` (case-sensitive) — confirm lowercase "delete" is genuinely rejected, and that this same-case guard applies consistently to both Case delete and Session delete, not just one of the two.
- Confirm `Injury::patient()` relationship (`belongsTo(Patient, 'user_id', 'user_id')`) can't be exploited to view a case for a `user_id` that matches a different therapist's patient row for the same shared real person — re-verify the therapist-scoping fix (`PatientInjuriesTherapistScopingTest`) holds specifically at the Case Detail page's `mount()`, not just at the list-query level.
- `ExportCaseReportAction` ownership guard — confirm export can't be triggered for a case ID belonging to another therapist via a direct route hit, even if the export button itself is hidden in the UI for that case.
- Confirm encrypted fields on this page (`diagnosis`, `notes`, `cause`, assessment `notes`/`observation`) are never logged in plaintext anywhere (logging, browser console, network tab) during normal create/edit operations.

## 🎨 UI

- Case timeline pain color-coding — confirm exact threshold boundaries (`>=7` red, `>=4` amber, else green) render correctly at each boundary value (3, 4, 6, 7) rather than an approximate/rounded color assignment.
- Two-column Case Detail layout (60/40) — confirm it degrades sensibly on mobile (stacked, not squeezed side-by-side into unreadable columns) since this is one of the most information-dense pages in the app.
- New Case slide-over — confirm it doesn't lose entered data if accidentally dismissed (click-outside, Esc key) without an explicit "discard changes?" prompt for a partially-filled form.
- Assessment panels (Physical/Lifestyle/Psychological) — confirm each panel's save state is independent; filling only one shouldn't visually suggest the others are also complete/saved.
- Session creation with exercise assignment — confirm sets/reps/duration/weight fields have sensible numeric input constraints (no negative reps, no zero-duration on a timed exercise) with clear inline validation.
- Case status badges (Active 🟢 / On Hold 🟡 / Closed ⚫) — confirm consistent color/icon usage between the case list, Case Detail header, and any exported PDF.

## ⚡ Performance

- Case timeline view — confirm sessions-sorted-newest-first with pain-trend summary (requires ≥2 completed sessions with pain data) doesn't recompute the full trend on every refetch or re-render; should be cached or computed once per load, not per keystroke on an unrelated field.
- Case Detail page load — confirm the two-column layout's data (sessions, documents, assessments) loads without N+1 (e.g. one query per session to fetch its assigned exercises, rather than an eager-loaded batch).
- `first_visit_date` auto-populate check — confirm this doesn't add a redundant extra query on every single case/session creation just to check "is this the first one," if a simpler indexed check or cached flag could answer it.
- Export a case report for a case with many sessions and full assessment history — confirm PDF generation stays fast and doesn't load unnecessary unrelated data (e.g. other cases for the same patient) into the export context.

## 🔀 Logic Flow

- Report generation gate — close a case for the first time (`report_generated_at` set), reopen it, confirm the case PDF becomes hidden from the patient portal again on reopen; then re-close and confirm the report becomes available again — walk the full reopen/reclose cycle, not just the first close.
- `first_visit_date` race — two tabs create a brand-new patient's first case and first session at nearly the same instant; confirm this auto-populated date doesn't get set twice or inconsistently by two competing writes.
- Two sessions created on the same case at nearly the same time (two tabs) — confirm both are saved distinctly with no overwrite or duplicate-ID collision.
- Case severity/status combination edge cases — a case marked "Closed" but then a new session is somehow still creatable against it (via a stale open form submitted after the case was closed in another tab) — confirm the backend rejects adding a session to an already-closed case, not just the UI hiding the "New Session" button.
- Reopening a case that has a guardian-linked patient with `reports_access_status = declined` — confirm the reopen/close cycle's effect on report visibility is entirely independent of the patient-portal consent status; these are two unrelated gates (case status + report availability vs consent) that must both correctly apply without interfering with each other.
- Session marked Completed with a pain_level_post but no pain_level_pre (or vice versa) — confirm the timeline/trend logic handles partial pain data gracefully rather than erroring or silently treating a missing value as zero.
