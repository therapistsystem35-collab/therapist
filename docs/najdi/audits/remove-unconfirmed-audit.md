# Remove Unconfirmed Audit

Date: 2026-09-29

Scope: read-only recon for removing the product-facing "Unconfirmed" appointment state. Desired behavior: auto-closed appointments are plain `Completed` everywhere, as they were before `appointment_schedules.status_source`; analytics counts auto-closed completed sessions as attended.

No production data backfill is proposed. Existing production migrations that already ran should not be edited.

## Executive Finding

The app currently has two separate concepts entangled:

1. Current-row appointment source: `appointment_schedules.status_source`.
2. Event audit source: `appointment_status_events.source`.

The product-facing "Unconfirmed" state comes from the current-row source. Specifically, `AppointmentSchedule::isUnconfirmed()` maps `status = completed AND status_source = system` to `Unconfirmed`. That affects appointment UI classes/labels, analytics queries, analytics service payloads, the analytics page note, and tests.

If `status_source` is ignored in current-state logic, auto-closed appointments become ordinary completed appointments everywhere. `appointment_status_events.source` can still preserve whether a transition was system- or therapist-originated for audit/history.

## 1. Reference Map

### `isUnconfirmed()`

- `app/Domains/Appointments/Models/AppointmentSchedule.php`
  - Defines `isUnconfirmed()` as completed + system source.
  - `displayStatusValue()` returns `unconfirmed` when true.
  - `displayStatusLabel()` returns `Unconfirmed` when true.

- `app/Domains/Appointments/Services/AppointmentService.php`
  - `complete()` has a special branch: if `isUnconfirmed()`, it updates the same completed row from source `system` to `therapist` and returns. This makes "Complete" double as "confirm auto-closed appointment."

- Tests:
  - `tests/Unit/Domains/Appointments/AppointmentStatusEventsTest.php`
  - `tests/Unit/Domains/Appointments/Services/AppointmentServiceTest.php`

### `displayStatusValue()` / `displayStatusLabel()`

Definitions:

- `app/Domains/Appointments/Models/AppointmentSchedule.php`

Consumers:

- `app/Filament/Physio/Pages/Appointments.php`
  - Calendar event class includes `appt-fc-event--{displayStatusValue}`.

- `app/Filament/Physio/Support/AppointmentDetailPayload.php`
  - Sends `displayStatusValue` and `statusLabel` to the shared appointment detail modal.

- `resources/views/filament/physio/pages/dashboard.blade.php`
  - Today's appointments badge class/label.

- `resources/views/filament/physio/appointments/day-print.blade.php`
  - Print badge class/label.

- `resources/views/filament/physio/appointments/week-print.blade.php`
  - Print badge class/label.

- `resources/views/filament/physio/appointments/month-print.blade.php`
  - Print badge class/label.

- `resources/views/filament/physio/patients/folders/appointments-chain.blade.php`
  - Patient appointment chain node class, dot class, and status pill label.

Behavior if removed/neutralized:

- These surfaces will all render auto-closed completed rows as `completed` / `Completed` because they already defer to the model helper.

### `AppointmentStatusSource`

App/domain uses:

- `app/Domains/Appointments/Enums/AppointmentStatusSource.php`
  - Enum values: `therapist`, `system`, `import`.
  - Comment says system completed rows are shown as Unconfirmed.

- `app/Domains/Appointments/Models/AppointmentSchedule.php`
  - Casts `status_source` to the enum.

- `app/Domains/Appointments/Models/AppointmentStatusEvent.php`
  - Casts event `source` to the enum.

- `app/Domains/Appointments/Repositories/AppointmentRepository.php`
  - `updateStatus()` writes current-row `status_source`.
  - `recordInitialStatus()` writes current-row `status_source`.
  - `delete()` accepts a source for the deleted status event.
  - `hasTherapistConfirmedCompletion()` filters current rows by source.

- `app/Domains/Appointments/Repositories/AppointmentStatusEventRepository.php`
  - Writes event `source`.

- `app/Domains/Appointments/Services/AppointmentService.php`
  - Uses `Therapist` for user-driven status actions.
  - Uses `System` for create/update schedule re-derivation.
  - Uses `Therapist` for deletes/status changes.

- `app/Domains/Appointments/Actions/CloseAppointmentAtEndTimeAction.php`
  - Auto-close writes `Completed + System`.

- `app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php`
  - Uses the enum only to split completed rows by current-row source.

Tests:

- `tests/Feature/Domains/Analytics/AnalyticsBlockEBehaviourTest.php`
- `tests/Feature/Domains/Analytics/AnalyticsNewMetricsTest.php`
- `tests/Unit/Domains/Analytics/Physio/Repositories/AnalyticsRepositoryTest.php`
- `tests/Unit/Domains/Appointments/AppointmentStatusEventsTest.php`
- `tests/Unit/Domains/Appointments/Interface/AppointmentInterfaceTest.php`
- `tests/Unit/Domains/Appointments/Repositories/AppointmentRepositoryTest.php`
- `tests/Unit/Domains/Appointments/Services/AppointmentServiceTest.php`

### `hasTherapistConfirmedCompletion()`

- `app/Domains/Appointments/Repositories/AppointmentRepository.php`
  - Returns whether a therapist has any `completed + therapist-source` appointment.
  - Only known app consumer is analytics note visibility.

- `app/Filament/Physio/Pages/Analysis.php`
  - `resolveShowConfirmationNote()` returns false if note dismissed; otherwise returns the inverse of `hasTherapistConfirmedCompletion()`.

With the Unconfirmed mechanic removed, this method should be deleted or left unused/inert. Keeping it callable has no product value unless another future feature needs "therapist explicitly completed at least one appointment."

### `"unconfirmed"` / `"Unconfirmed"` Strings

Product-facing app/code:

- `app/Domains/Appointments/Models/AppointmentSchedule.php`
  - Returns `unconfirmed` / `Unconfirmed`.

- `app/Domains/Appointments/Enums/AppointmentStatusSource.php`
  - Comment documents Unconfirmed semantics.

- `app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php`
  - Produces `unconfirmed` series/counts.

- `app/Domains/Analytics/Physio/Services/AnalyticsService.php`
  - Carries `unconfirmed` in appointments-by-status and no-show payloads; comments describe excluding unconfirmed from rates.

- `resources/views/filament/physio/pages/analysis.blade.php`
  - One-time note text names `Unconfirmed`.

CSS and style selectors:

- `public/css/filament/Physio/Pages/appointments.css`
  - Unconfirmed variables, legend dot, detail pill styles.

- `public/css/filament/Physio/Pages/appointments-fullcalendar.css`
  - FullCalendar unconfirmed event styling.

- `public/css/filament/Physio/Pages/dashboard.css`
  - Dashboard unconfirmed badge styling.

- `public/css/filament/Physio/Patient/patientAppointmentsChain.css`
  - Patient chain unconfirmed dot styling.

- `public/css/filament/Physio/Pages/analytics.css`
  - Analytics unconfirmed legend swatch.

- `public/css/filament/Physio/appointments-day-print.css`
  - Print `status-unconfirmed`.

- `public/css/filament/Physio/appointments-week-print.css`
  - Print `status-unconfirmed`.

Tests:

- `tests/Feature/Security/SpreadsheetFormulaInjectionExportTest.php`
- `tests/Feature/Domains/Analytics/AnalyticsNewMetricsTest.php`
- `tests/Unit/Domains/Analytics/Physio/Repositories/AnalyticsRepositoryTest.php`
- `tests/Unit/Domains/Appointments/AppointmentStatusEventsTest.php`
- `tests/Unit/Domains/Appointments/Services/AppointmentServiceTest.php`

Docs:

- `docs/najdi/audits/analytics-confirmation-mismatch-audit.md`
- `docs/najdi/audits/analytics-completion-audit.md`
- `docs/najdi/audits/analytics-surface-audit.md`
- `docs/najdi/audits/status-source-backfill-audit.md`

Non-product/general English uses:

- `docs/najdi/audits/therapist-timezone-flow-recon.md`
- `docs/[05] TheraLink-QA-docs/Admin/07-templates.md`
- `docs/[05] TheraLink-QA-docs/Physio/docs/QA-Physio/06-templates.md`
- `docs/[05] TheraLink-QA-docs/Physio/docs/QA-Physio/08-analytics.md`

These use "unconfirmed" in the ordinary sense and are not part of the appointment state.

## 2. Queries Filtering Or Grouping On `status_source`

### `AnalyticsRepository::getStatCards()` around line 156

Current:

- Counts `sessions_completed` where:
  - `therapist_id = ?`
  - `date between period`
  - `status = completed`
  - `status_source = therapist`

If `status_source` is ignored:

- `sessions_completed` becomes all completed appointments in the period, including auto-closed rows.
- This matches the new goal: auto-closed completed sessions count as completed/attended.
- The label "Sessions confirmed" should change, because it would no longer mean confirmed by therapist. Safer labels: "Sessions completed" or "Completed appointments."

### `AnalyticsRepository::getAppointmentsByStatus()` around lines 211 and 215

Current:

- `completed` series counts `status = completed AND status_source = therapist`.
- `unconfirmed` series counts `status = completed AND status_source = system`.
- `missed` and `cancelled` ignore source.
- Repository returns keys `completed`, `unconfirmed`, `missed`, `cancelled`.

If `status_source` is ignored:

- `completed` should count all `status = completed`.
- `unconfirmed` should be removed or always zero.
- Status chart/export becomes Completed, Missed, Cancelled only.
- Existing Excel `AppointmentsSheet` already exports only Completed/Missed/Cancelled, but it currently receives `completed` with therapist-only semantics. Once the repository counts all completed, the Excel shape becomes correct without adding/removing an Unconfirmed column.

### `AnalyticsRepository::getNoShowBySlot()` around lines 261 and 265

Current:

- `attended` counts `status = completed AND status_source = therapist`.
- `unconfirmed` counts `status = completed AND status_source = system`.
- `missed` counts all missed.
- AnalyticsService computes no-show denominator as `missed + attended`; unconfirmed rows are excluded.

If `status_source` is ignored:

- `attended` should count all `status = completed`.
- `unconfirmed` should be removed or always zero.
- No-show denominator becomes `missed + all completed`.
- Copy should stop saying "confirmed appointments"; use "completed or missed appointments" or "rated appointments."
- Auto-closed completed sessions count as attended, matching the goal.

### `AppointmentRepository::updateStatus()` around line 258

Current:

- Writes current-row `status_source = $source->value` for every status transition.
- Also records a status event with the same source.

If `status_source` is ignored:

- Option A: still writes the column, but nothing reads it for UI/analytics; event source remains useful.
- Option B: remove current-row write before dropping the column, but keep `AppointmentStatusEventRepository::record(..., $source, ...)` for event history.

### `AppointmentRepository::recordInitialStatus()` around line 274

Current:

- Writes current-row `status_source` on freshly created appointments.
- Records initial status event.

If `status_source` is ignored:

- Option A: harmless but redundant current-row write.
- Option B: remove current-row write; still record the initial status event source if event history should remain.

### `AppointmentRepository::hasTherapistConfirmedCompletion()` around line 349

Current:

- Returns true if any completed appointment has `status_source = therapist`.
- Drives the one-time confirmation note.

If `status_source` is ignored:

- The method becomes obsolete. If left in place, it should not be called.
- If the note is removed, no equivalent query is needed.

## 3. One-Time Note And `analytics_confirmation_note_dismissed_at`

Current pieces:

- Migration `2026_09_27_000006_add_analytics_confirmation_note_dismissed_at_to_therapist_profiles.php`
  - Adds dismissal timestamp.

- Migrations `2026_09_27_000007` and `2026_09_27_000008`
  - Drop and restore the column.

- `app/Domains/Therapists/Models/TherapistProfile.php`
  - Fillable and cast include `analytics_confirmation_note_dismissed_at`.

- `app/Filament/Physio/Pages/Analysis.php`
  - Public `showConfirmationNote`.
  - `dismissConfirmationNote()` writes `analytics_confirmation_note_dismissed_at`.
  - `resolveShowConfirmationNote()` checks dismissal and `hasTherapistConfirmedCompletion()`.

- `resources/views/filament/physio/pages/analysis.blade.php`
  - Renders "Appointments now need confirming" note and Unconfirmed explanatory copy.

What to remove or leave inert:

- Remove the view block entirely.
- Remove `showConfirmationNote`, `dismissConfirmationNote()`, and `resolveShowConfirmationNote()` from `Analysis.php`, or force `resolveShowConfirmationNote()` to always return false as a short-lived compatibility step.
- Remove the `AppointmentRepository::hasTherapistConfirmedCompletion()` method if no other caller remains.
- Leave `analytics_confirmation_note_dismissed_at` inert if choosing Option A. It becomes unused schema debt but has no runtime effect.
- If choosing Option B, drop `analytics_confirmation_note_dismissed_at` in the same new cleanup migration as `appointment_schedules.status_source`.

Do not edit the already-run 2026-09-27 migrations.

## 4. Options

### Option A: Keep `appointment_schedules.status_source`, ignore it in logic/UI

What changes:

- Make `displayStatusValue()` and `displayStatusLabel()` return only the real status.
- Delete or neutralize `isUnconfirmed()`.
- Remove the special `AppointmentService::complete()` branch that treats completed/system as confirmable.
- Change analytics queries to count all `completed` rows, remove `unconfirmed` series/counts from service payloads and copy.
- Remove the analytics confirmation note.
- Keep current-row `status_source` writes as harmless audit-ish metadata, or stop writing it while leaving the nullable/defaulted column.

Pros:

- Lowest migration risk.
- No need to coordinate code deploy with a schema drop.
- Fastest safe path to restore pre-feature behavior.
- Keeps production's manually fixed data harmless.
- Preserves a current-row source field if it becomes useful later.

Cons:

- Leaves dead schema and likely dead code unless cleaned carefully.
- Future contributors may accidentally reintroduce `status_source` semantics.
- Factories/seeders may keep populating a meaningless field.

### Option B: Drop `appointment_schedules.status_source` with a new migration

What changes:

- First remove all current-row reads/writes/casts/fillable references.
- Add a new migration that drops `appointment_schedules.status_source`.
- Also consider dropping `therapist_profiles.analytics_confirmation_note_dismissed_at` in that new migration because the note is gone.
- Keep `appointment_status_events.source` and `AppointmentStatusSource` if event history still records transition source.

Pros:

- Cleanest model: one current appointment status; no hidden source split.
- Prevents accidental return of Unconfirmed behavior.
- Removes the exact column that caused production confusion.

Cons:

- Higher deploy risk because any missed current-row write will fail after migration.
- Requires a new migration and careful deploy ordering.
- If any external/reporting process reads `status_source`, it will break.
- Still need the enum for `appointment_status_events.source` unless event source is redesigned too.

### Recommendation

Recommend Option B as the target, implemented with a careful two-part cleanup in one release:

- Remove every current-row dependency on `appointment_schedules.status_source`.
- Add a new cleanup migration to drop `appointment_schedules.status_source` and, if no longer used, `therapist_profiles.analytics_confirmation_note_dismissed_at`.
- Keep `appointment_status_events.source` and `AppointmentStatusSource` for audit/event history.

Reason: the product goal is explicit: no Unconfirmed state anywhere, and auto-close must behave exactly like plain Completed. Keeping a dead current-row source column creates ongoing risk that analytics or UI re-splits completed appointments later. Since production data is already fixed manually and no backfill is wanted, the safest long-term model is to remove the current-row source column rather than preserve confusing state.

If schedule risk is high, Option A is an acceptable temporary compatibility step, but it should have a follow-up ticket to drop the column.

## 5. Tests To Change Or Keep

### Must change

- `tests/Unit/Domains/Appointments/AppointmentStatusEventsTest.php`
  - Change tests asserting system-completed displays as Unconfirmed.
  - New expected behavior: `Completed + System` displays `Completed` / `completed`; `isUnconfirmed()` should be removed or false.
  - Keep event-source assertions.

- `tests/Unit/Domains/Appointments/Services/AppointmentServiceTest.php`
  - Replace "confirms an unconfirmed (system-completed) appointment."
  - New behavior should probably assert that calling `complete()` on an already completed appointment, regardless of source, follows ordinary completed transition rules. If `complete()` currently throws for completed/therapist, it should also throw for completed/system once Unconfirmed is gone.

- `tests/Unit/Domains/Analytics/Physio/Repositories/AnalyticsRepositoryTest.php`
  - Tests saying auto-closed "must not count as a session" must invert.
  - `getStatCards()` should count all completed rows.
  - `getAppointmentsByStatus()` should not split unconfirmed.
  - `getNoShowBySlot()` should include system-completed rows in attended.

- `tests/Feature/Domains/Analytics/AnalyticsNewMetricsTest.php`
  - Rename/replace "excludes unconfirmed completions" and "only unconfirmed completions" cases.
  - Assert system-completed rows count as attended and can satisfy the no-show sample threshold.
  - Remove `totals['unconfirmed']` expectations.

- `tests/Feature/Domains/Analytics/AnalyticsBlockEBehaviourTest.php`
  - Remove confirmation-note tests:
    - shows note until dismissed
    - never shows once therapist confirmed
    - keeps showing while every completion is auto-closed
  - Update "Sessions confirmed" wording/count expectations if the label changes to "Sessions completed."

- `tests/Feature/Security/SpreadsheetFormulaInjectionExportTest.php`
  - Remove `unconfirmed` from `NoShowBySlotSheet` fixture if the service/export payload drops it.

- Any tests asserting page text:
  - Replace `Sessions confirmed` with the chosen new label if changed.
  - Ensure `Unconfirmed` no longer appears on analytics or appointment surfaces.

### Must stay, adjusted only if signatures change

- `tests/Unit/Domains/Appointments/Repositories/AppointmentRepositoryTest.php`
  - Keep tests proving `updateStatus()` stores status and records status events.
  - If Option B drops the current-row column, remove only the assertion on `$appointment->status_source`; keep event `source` assertions.

- `tests/Unit/Domains/Appointments/Interface/AppointmentInterfaceTest.php`
  - Keep source parameter assertions if `AppointmentRepository::updateStatus()` and event recording still accept `AppointmentStatusSource`.
  - Change only if current-row source removal also changes repository method signatures.

- Auto-close job/action tests, reminder invalidation tests, appointment transition tests
  - Should stay: auto-close still transitions scheduled to completed, now as ordinary completed.
  - Add/keep an assertion that auto-closed completed appointments render/count as completed.

- Analytics export coverage and plan gating tests
  - Stay: exports and gated panels still exist.
  - Update labels/copy only where they referenced "confirmed" or an `unconfirmed` payload.

## Implementation Watch List For Later Phases

- Remove Unconfirmed CSS selectors after display helpers stop producing `unconfirmed`; otherwise dead styles remain.
- Update docs/audits or leave historical audits as history. Product docs should not describe Unconfirmed as current behavior.
- Do not touch already-run 2026-09-27 migrations; add a new migration for cleanup if choosing Option B.
