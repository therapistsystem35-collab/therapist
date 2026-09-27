# Analytics Confirmation Mismatch Audit

Phase 1 recon only. No product code changes made.

## Summary

The Analytics page currently contains an appointment-confirmation mechanic built around `appointment_schedules.status_source`. A completed appointment with `status_source = system` is rendered and reported as `Unconfirmed`; a completed appointment with `status_source = therapist` is treated as confirmed/attended.

That mechanic conflicts with the intended product behavior. The intended metric definitions mostly match the current status model except where `status_source` splits completed appointments into “confirmed” and “unconfirmed”.

## Metric Calculation Findings

### Sessions Confirmed

- Intended definition: count of appointments the therapist has explicitly marked completed, across all patients.
- Current calculation: `App\Domains\Analytics\Physio\Repositories\AnalyticsRepository::getStatCards()`.
- Query: `AppointmentSchedule` rows for the therapist where `status = completed`, `status_source = therapist`, and `date` is inside the selected period.
- UI label: `resources/views/filament/physio/pages/analysis.blade.php`, stat card key `sessions_completed`.
- Export labels:
  - `app/Domains/Analytics/Physio/Exports/Sheets/SummarySheet.php`
  - `resources/views/exports/analytics-report.blade.php`
- Match: partially matches the literal “therapist explicitly marked completed” wording. It does not match the desired removal of the confirmation/unconfirmed mechanic if completed appointments should be product-valid without a separate source distinction.

### Active Patients

- Intended definition: patients with at least one open case.
- Current calculation: `App\Domains\Analytics\Physio\Repositories\AnalyticsRepository::getStatCards()` delegates to `App\Domains\Patients\Repositories\PatientCaseMetricsRepository::countPatientsWithOpenCaseDuring()`.
- Query: patients for the therapist with at least one related injury whose `injury_date <= selected end` and whose `end_date` is null or `end_date >= selected start`.
- Important detail: this method does not filter injury status through `openInjuryStatuses()` (`active`, `on_hold`). It is period-overlap by case dates, including cases that have an `end_date` after the selected start.
- UI label: `resources/views/filament/physio/pages/analysis.blade.php`, stat card key `active_patients`.
- Match: partial/no. It matches “patients with a case active during the selected period,” not strictly “patients with at least one open case” if open means current open status.

### New Patients

- Intended definition: patients created in the selected period.
- Current calculation: `App\Domains\Analytics\Physio\Repositories\AnalyticsRepository::getStatCards()`.
- Query: `Patient` rows where `therapist_id` matches and `created_at` is between selected period start/end days.
- UI label: `resources/views/filament/physio/pages/analysis.blade.php`, stat card key `new_patients`.
- Export labels:
  - `app/Domains/Analytics/Physio/Exports/Sheets/SummarySheet.php`
  - `resources/views/exports/analytics-report.blade.php`
- Match: yes.

### Appointments Held

- Intended definition: appointments marked completed.
- Current calculation: `App\Domains\Analytics\Physio\Repositories\AnalyticsRepository::getStatCards()` delegates to `App\Domains\Appointments\Repositories\AppointmentRepository::countHeldInRange()`.
- Query: appointments for the therapist dated from selected start through `min(selected end, yesterday)`, excluding `cancelled` and `missed`.
- Current behavior includes completed appointments, system-completed “unconfirmed” appointments, and any past scheduled/non-cancelled/non-missed rows.
- UI copy explicitly says held means past-dated appointments not cancelled or missed, whether confirmed or not.
- Match: no. Intended definition says completed only; current definition is broader.

### Reminders Sent

- Intended definition: total appointment reminders sent in the selected period.
- Current calculation:
  - `App\Domains\Analytics\Physio\Services\AnalyticsService::getRemindersSentStat()`
  - `App\Domains\Analytics\Physio\Repositories\AnalyticsRepository::getRemindersSent()`
  - `App\Core\Audit\Repositories\AuditLogRepository::reminderSentCountsByAppointmentDate()`
- Query: `audit_logs.action = reminder.sent` joined to `appointment_schedules`, scoped by therapist, but filtered/bucketed by `appointment_schedules.date`, not `audit_logs.created_at`.
- Send source: `App\Domains\Appointments\Services\AppointmentReminderService::finalizeSuccessfulDelivery()` logs `reminder.sent` after handing the WhatsApp reminder to the provider.
- UI label: `resources/views/filament/physio/pages/analysis.blade.php`, stat card key `remindersSent`.
- Match: partial/no. It counts reminders for appointments dated in the selected period, not reminders sent during the selected period.

## Unconfirmed / Needs Confirming Mechanic

### Database Columns And Migrations

- `database/migrations/2026_09_27_000002_add_status_source_to_appointment_schedules_table.php`
  - Adds `appointment_schedules.status_source`, default `system`.
  - Migration comment says legacy completed rows read as `Unconfirmed` until therapist confirms them.
- `database/migrations/2026_09_27_000006_add_analytics_confirmation_note_dismissed_at_to_therapist_profiles.php`
  - Adds `therapist_profiles.analytics_confirmation_note_dismissed_at`.
  - Used only to suppress the Analytics banner.
- `database/migrations/2026_09_27_000001_create_appointment_status_events_table.php`
  - Adds `appointment_status_events.source`.
  - This records who changed appointment statuses and is broader audit history; it may remain useful even if the current-status `status_source` column is removed.

### Models And Enums

- `app/Domains/Appointments/Enums/AppointmentStatusSource.php`
  - Defines `therapist`, `system`, and `import`.
  - Documentation states system-completed appointments are shown as `Unconfirmed`.
- `app/Domains/Appointments/Models/AppointmentSchedule.php`
  - `$fillable` includes `status_source`.
  - Casts `status_source` to `AppointmentStatusSource`.
  - `isUnconfirmed()` returns true when `status = completed` and `status_source = system`.
  - `displayStatusValue()` maps that condition to `unconfirmed`.
  - `displayStatusLabel()` maps that condition to `Unconfirmed`.
- `app/Domains/Therapists/Models/TherapistProfile.php`
  - Casts `analytics_confirmation_note_dismissed_at`.

### Appointment Status Writes And Scheduled Job

- `app/Domains/Appointments/Repositories/AppointmentRepository.php`
  - `updateStatus()` writes both `status` and `status_source`.
  - `recordInitialStatus()` records source into status events.
  - `delete()` records source into status events.
  - `hasTherapistConfirmedCompletion()` drives the Analytics banner.
  - `countHeldInRange()` intentionally preserves the confirmed-vs-held gap.
- `app/Domains/Appointments/Services/AppointmentService.php`
  - `create()` writes initial `status_source = therapist`; if a backdated appointment resolves to completed, it rewrites source to `system`.
  - `update()` rewrites source to `system` when date/time derivation changes status.
  - `complete()` treats an unconfirmed appointment as a confirm action: it keeps `completed` but rewrites source to `therapist`.
  - `cancel()`, `markNoShow()`, and `revertToScheduled()` write source `therapist`.
  - `scheduleAutoClose()` dispatches per-appointment close jobs.
- `app/Domains/Appointments/Actions/CloseAppointmentAtEndTimeAction.php`
  - Auto-closes scheduled appointments to `completed` with source `system`.
  - Comment says this is shown as `Unconfirmed` until confirmed.
- `app/Domains/Appointments/Jobs/CloseAppointmentAtEndTimeJob.php`
  - Queue job that calls the action above. This is the scheduled job touching the mechanic; it is not registered in `routes/console.php`.

### Analytics Services And Repository

- `app/Domains/Analytics/Physio/Services/AnalyticsConfirmationNoteService.php`
  - Entire service exists for the banner.
  - Shows banner when no therapist-confirmed completion exists and dismissal column is null.
- `app/Filament/Physio/Pages/Analysis.php`
  - Property `showConfirmationNote`.
  - `mount()` calls `AnalyticsConfirmationNoteService::shouldShow()`.
  - `dismissConfirmationNote()` writes dismissal timestamp.
- `app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php`
  - `getStatCards()` excludes system-completed rows from `sessions_completed`.
  - `getAppointmentsByStatus()` splits completed rows into `completed` and `unconfirmed`.
  - `getNoShowBySlot()` counts only therapist-source completions as attended and reports system-source completions as `unconfirmed`.
- `app/Domains/Analytics/Physio/Services/AnalyticsService.php`
  - `getAppointmentsByStatus()` includes `unconfirmed` totals.
  - `getNoShowBySlot()` excludes unconfirmed completions from the no-show denominator and returns `unconfirmed`.

### Filament / Blade UI

- `resources/views/filament/physio/pages/analysis.blade.php`
  - Banner title: `Appointments now need confirming`.
  - Banner copy explains manual confirmation and legacy auto-close behavior.
  - “Sessions confirmed” tooltip excludes automatically closed appointments.
  - “Appointments held” tooltip explains the gap to unconfirmed appointments.
  - “Appointments by status” chart includes `Unconfirmed`, colors, legend labels, and JS datasets.
- `resources/views/filament/physio/pages/partials/analytics-attendance-section.blade.php`
  - Explains missed ÷ completed-you-confirmed.
  - Displays unconfirmed counts and tells the therapist to confirm or mark missed.
- `resources/views/exports/analytics-report.blade.php`
  - PDF/export copy repeats the confirmed/unconfirmed split.
  - Appointments-by-status table includes unconfirmed.
  - No-show copy excludes unconfirmed.
- `app/Domains/Analytics/Physio/Exports/Sheets/AppointmentsSheet.php`
  - `STATUS_KEYS` includes `unconfirmed`; exported heading includes `Unconfirmed`.
- `app/Domains/Analytics/Physio/Exports/Sheets/SummarySheet.php`
  - Comments and labels preserve confirmed-vs-held wording.
- `app/Domains/Analytics/Physio/Exports/Sheets/NoShowBySlotSheet.php`
  - Exports an “Unconfirmed, excluded from the rate” row.
- `app/Filament/Physio/Support/AppointmentDetailPayload.php`
  - Sends `displayStatusValue`, `statusLabel`, and `isUnconfirmed` to appointment detail UI.
- `resources/views/filament/physio/pages/partials/appointment-detail-modal.blade.php`
  - Status pill uses display status.
  - Complete button remains visible for `isUnconfirmed`, functioning as a confirm action even though the label is “Complete”.
- `app/Filament/Physio/Concerns/ManagesAppointmentDetail.php`
  - `completeAppointment()` calls `AppointmentService::complete()`; this doubles as the confirm-unconfirmed action.
- Appointment display surfaces using `displayStatusValue()` / `displayStatusLabel()`:
  - `resources/views/filament/physio/pages/appointments.blade.php`
  - `app/Filament/Physio/Pages/Appointments.php`
  - `resources/views/filament/physio/appointments/day-print.blade.php`
  - `resources/views/filament/physio/appointments/week-print.blade.php`
  - `resources/views/filament/physio/appointments/month-print.blade.php`
  - `resources/views/filament/physio/pages/dashboard.blade.php`
  - `resources/views/filament/physio/patients/folders/appointments-chain.blade.php`
- UI legends containing `Unconfirmed`:
  - `resources/views/filament/physio/pages/appointments.blade.php`
  - `resources/views/filament/physio/patients/folders/appointments-chain.blade.php`

### CSS

- `public/css/filament/Physio/Pages/appointments.css`
  - Styles unconfirmed appointment events, detail status pills, action coloring, and legends.
- `public/css/filament/Physio/Patient/patientAppointmentsChain.css`
  - Styles unconfirmed dots/status in patient appointment chain.
- `public/css/filament/Physio/Pages/analytics.css`
  - Styles `.analytics-legend-swatch--unconfirmed`.
  - Styles the `.analytics-release-note*` banner block.

### Tests Tied To The Mechanic

- `tests/Unit/Domains/Analytics/Physio/Repositories/AnalyticsRepositoryTest.php`
  - Asserts completed/system rows are excluded from confirmed sessions and split as unconfirmed.
- `tests/Unit/Domains/Appointments/AppointmentStatusEventsTest.php`
  - Asserts display status becomes unconfirmed for system-completed rows.
- `tests/Unit/Domains/Appointments/Repositories/AppointmentRepositoryTest.php`
  - Covers `status_source` behavior.
- `tests/Unit/Domains/Appointments/Services/AppointmentServiceTest.php`
  - Covers confirming an unconfirmed/system-completed appointment.
- `tests/Feature/Domains/Analytics/AnalyticsBlockEBehaviourTest.php`
  - Covers the confirmation banner.
- `tests/Feature/Domains/Analytics/AnalyticsNewMetricsTest.php`
  - Covers no-show exclusion and completed/unconfirmed separation.

## Proposed Removal Plan

1. Decide whether appointment auto-close should remain.
   - If yes, auto-close should set `status = completed` without creating a separate therapist confirmation requirement.
   - If no, remove or revise `CloseAppointmentAtEndTimeJob`, `CloseAppointmentAtEndTimeAction`, and `AppointmentService::scheduleAutoClose()`.

2. Remove the product-facing unconfirmed state.
   - Delete or neutralize `AppointmentSchedule::isUnconfirmed()`.
   - Make `displayStatusValue()` and `displayStatusLabel()` return the real `status` only.
   - Remove `isUnconfirmed` from `AppointmentDetailPayload`.
   - Remove `Unconfirmed` legends, statuses, chart series, copy, and CSS.

3. Remove the Analytics banner.
   - Delete `AnalyticsConfirmationNoteService`.
   - Remove `Analysis::$showConfirmationNote`, `mount()` banner check, and `dismissConfirmationNote()`.
   - Remove the banner markup from `resources/views/filament/physio/pages/analysis.blade.php`.
   - Drop `therapist_profiles.analytics_confirmation_note_dismissed_at`.

4. Fix metric definitions.
   - `Sessions confirmed`: decide whether to keep `status_source = therapist` as the historical/audit way to know explicit therapist completion. If `status_source` is dropped, use `appointment_status_events` or a replacement `completed_by_user_id/completed_at` audit field.
   - `Appointments held`: change to `status = completed` in the selected period if the intended definition is “appointments marked completed”.
   - `Reminders sent`: filter by `audit_logs.created_at` inside the selected period, not `appointment_schedules.date`, if the intended definition is sent during the selected period.
   - `No-show rate`: count completed appointments as attended without excluding system-source completions, unless the product explicitly needs “therapist-marked only”.

5. Update exports and tests after implementation.
   - Remove unconfirmed columns/rows from Analytics exports.
   - Replace tests that encode the mismatch with tests for intended definitions.

## Data Migration Implications

- Dropping `appointment_schedules.status_source` removes the current way to distinguish “completed by therapist action” from “completed by system auto-close” on the current row.
- If `Sessions confirmed` must remain “therapist explicitly marked completed,” preserve that signal before dropping the column:
  - Use `appointment_status_events` where `to_status = completed` and `source = therapist`, or
  - Add a durable column such as `completed_by_user_id` / `completed_at` populated only by explicit therapist completion.
- Existing legacy rows defaulted to `status_source = system`; current analytics treats them as unconfirmed. Removing the mechanic means those rows should either become ordinary completed appointments or be backfilled according to the new chosen rule.
- Dropping `therapist_profiles.analytics_confirmation_note_dismissed_at` is low risk once the banner is removed; it only stores dismissal state.
- `appointment_status_events.source` should not be dropped automatically. It is event history and still useful for audit even if current-row `status_source` goes away.
- If auto-close remains, the data model should be clear that `status = completed` is valid product truth regardless of who set it. Do not reintroduce a UI-visible “needs confirming” derived state.
