# Analytics Descriptions And Seeder Recon

Phase 1 read-only reconnaissance for follow-up changes to `/physio-dashboard/analysis`.

## Part A: Card Descriptions

The page-level subtitle in `resources/views/filament/physio/pages/analysis.blade.php` uses `analytics-page__subtitle` and should stay visible as page context.

Existing `analytics-info-tip` markup is repeated inline. I found inline blocks in:

- `resources/views/filament/physio/pages/analysis.blade.php`: sessions confirmed stat, appointments held stat, reminders sent stat.
- `resources/views/filament/physio/pages/partials/analytics-pain-change-card.blade.php`: clinical insights card.
- `resources/views/filament/physio/pages/partials/analytics-locked-export-button.blade.php`: locked export button tooltip.

There is no shared `partials/analytics-info-tip.blade.php` partial/component today. Phase 2 should extract one shared partial and migrate these inline uses that are in scope, especially the clinical insights card, instead of adding a second icon there.

Cards with always-visible explanatory card descriptions:

| Card | Blade file | Description class | Current text / notes |
| --- | --- | --- | --- |
| Appointment outcomes / Appointments by status | `resources/views/filament/physio/pages/analysis.blade.php:403` | `analytics-chart-context` | "Appointments dated in this period, split by current status." |
| Caseload / Cases opened vs closed | `resources/views/filament/physio/pages/analysis.blade.php:468` | `analytics-chart-context` | "Cases opened or closed in this period, by case open and close dates. These can differ from the appointment counts above." |
| Attendance / No-show rate by weekday and hour | `resources/views/filament/physio/pages/partials/analytics-attendance-section.blade.php:15` | `analytics-chart-context` | Intro methodology paragraph: appointments in period, missed divided by missed plus completed, sample threshold, hatched cells, weeks Monday to Sunday. |
| Attendance / No-show rate by weekday and hour footer | `resources/views/filament/physio/pages/partials/analytics-attendance-section.blade.php:104` | `analytics-heatmap-legend__note` | "Hatched cells are below {{ $noShowBySlot['min_sample'] }} appointments; hover a cell for missed and completed counts." Keep the `analytics-heatmap-legend` low-to-high swatches visible; only this note moves into the tooltip. |
| Booking habits / Booking lead time | `resources/views/filament/physio/pages/partials/analytics-attendance-section.blade.php:124` | `analytics-chart-context` | "Appointments dated in this period. Days between booking and the appointment date; rescheduled appointments are measured to their current date." |
| Patient reminders / WhatsApp reminders sent | `resources/views/filament/physio/pages/analysis.blade.php:443` | `analytics-chart-context` | "Appointments dated in this period, counted on the appointment date rather than the day the reminder went out." |
| Demand by hour / Peak appointment hours | `resources/views/filament/physio/pages/analysis.blade.php:310` | `analytics-chart-context` | "Appointments dated in this period, excluding cancelled, by start time." |
| Demand by day / Busiest days of the week | `resources/views/filament/physio/pages/analysis.blade.php:336` | `analytics-chart-context` | "Appointments dated in this period, excluding cancelled. Weeks run Monday to Sunday." |
| Exercise library / Exercise library usage | `resources/views/filament/physio/pages/analysis.blade.php:548` | `analytics-chart-context` | "Most prescribed over sessions dated in this period, top {{ $exerciseUsage['limit'] ?? 10 }}." |
| Case mix / Body areas of new cases | `resources/views/filament/physio/pages/analysis.blade.php:580` | `analytics-chart-context` | "Cases opened in this period by body area, top {{ $bodyAreas['limit'] ?? 7 }}. Spelling and casing are grouped together." |
| Needs attention / Mid-treatment, nothing booked | `resources/views/filament/physio/pages/analysis.blade.php:379` | `analytics-chart-context` | "Open cases with no upcoming appointment, as of today — this list is not scoped to the selected period. Longest since last activity first." |

Related card already using an info icon:

- Clinical insights / Pain relief vs lasting change: `resources/views/filament/physio/pages/partials/analytics-pain-change-card.blade.php:18` has an inline `analytics-info-tip`, and `:33` still has an always-visible `analytics-chart-context` paragraph: "Scored sessions dated in this period, on the 0-10 pain scale recorded before and after each session." Phase 2 should migrate the existing icon to the shared partial and avoid duplicating it.

Descriptions that are not in scope because they are empty-state copy, live summaries, visible legends, values, or accessibility affordances:

- Stat values/trends/counts and chart legends in `analysis.blade.php`.
- `analytics-noshow-summary` live summary lines in `analytics-attendance-section.blade.php`.
- `analytics-chart-empty` title/description copy.
- `analytics-inactive-truncated-note`.
- The no-show `analytics-heatmap-legend` swatches and Low/High labels.

## Part B: Seeder And Factory Recon

Existing seeders relevant to analytics:

- `database/seeders/DemoAnalyticsSeeder.php`: targets `DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL` (`physio@example.com`), skips if marker emails already exist, creates demo patients, injuries/cases, workout sessions with pain scores, appointments, and direct `session_exercise` rows. It uses raw creates/inserts rather than model factories.
- `database/seeders/AnalyticsSeeder.php`: thin wrapper around `AnalyticsTestSeeder`, configurable via `ANALYTICS_SEED_PATIENTS` and `ANALYTICS_SEED_EXERCISES`.
- `database/seeders/AnalyticsTestSeeder.php`: large/stress analytics dataset for `physio@example.com`; wipes existing therapist data before seeding. Not suitable as a gentle local-viewing follow-up seeder without changes.
- `database/seeders/DemoClinicalSeeder.php`: rich clinical cases/sessions/pain scores for named demo patients.
- `database/seeders/PhysioPanelDemoSeeder.php`, `DemoDataSeeder.php`, `FullDemoDatasetSeeder.php`: broader demo orchestration/panel datasets.
- `database/seeders/PatientCaseSessionSeeder.php`: case/session demo data.
- `database/seeders/DemoLibrarySeeder.php`: exercise library content for the demo therapist.

Default local therapist target:

- `database/seeders/DemoTherapistAccountSeeder.php` creates `physio@example.com` with first name `Physio`, last name `Demo`, password `password`, physical therapist profile, main clinic location, and a default plan subscription.
- The "PD" dashboard initials appear to correspond to this `Physio Demo` account. Phase 2 should target this user unless another explicit local dev therapist is found in the runtime database.

Existing factories to reuse:

- `database/factories/UserFactory.php`: has `therapist()` and `patient()` states. Patient state sets email to null and assigns the Patient role after create.
- `database/factories/TherapistProfileFactory.php`: has `physicalTherapist()`, `withDefaultLocation()`, `active()`.
- `database/factories/PatientFactory.php`: creates patient user/profile data and supports clinic/private/inactive states. For the demo therapist, override `therapist_id` to `physio@example.com`'s user id.
- `database/factories/AppointmentScheduleFactory.php`: covers therapist, patient, date/time/timezone/duration/type/location/status, with `scheduled()`, `completed()`, `clinic()`, `private()` states. Override `therapist_id`, `patient_id`, `injury_id`, `date`, `time`, `status`, and probably `created_at` for booking lead-time variation.
- `database/factories/InjuryFactory.php`: case model factory with `closed()` and `forPatient(Patient $patient)` helpers. Useful for cases/body areas/open-vs-closed; override `injury_date`, `end_date`, `status`, body area, and fake/demo notes.
- `database/factories/WorkoutSessionFactory.php`: pain-score/session factory. Override `injury_id`, `therapist_id`, `session_date`, `pain_level_before`, `pain_level_after`.
- `database/factories/SessionExerciseFactory.php`: assignment/pivot factory for `session_exercise`; override `session_id` and `exercise_id` to avoid creating unrelated therapists/exercises.
- `database/factories/NotificationFactory.php`: unrelated to appointment reminder analytics, but exists for notification tests.

Factories or helpers that appear missing:

- No `ReminderFactory.php` exists, although `App\Domains\Notifications\Models\Reminder` uses `HasFactory`. The generic `reminders` table/model does not appear to feed the "WhatsApp reminders sent" analytics card.
- No `AuditLogFactory.php` exists, although `App\Core\Audit\Models\AuditLog` uses `HasFactory`.
- No first-party `ExerciseFactory.php` is present. `Exercise` uses `HasFactory`, but current seeds create exercises manually or use existing default/demo exercises. Phase 2 can either reuse `DemoLibrarySeeder`/existing default exercises or add an `ExerciseFactory` if local demo data must create new exercises.

Important reminder analytics finding:

- "WhatsApp reminders sent" analytics are based on `audit_logs` rows with `action = reminder.sent` tied to `AppointmentSchedule::class`, not on `App\Domains\Notifications\Models\Reminder`.
- `tests/Feature/Domains/Analytics/RemindersSentAnalyticsTest.php` creates an appointment and inserts into `audit_logs` with `entity_type = AppointmentSchedule::class`, `entity_id = $appointment->id`, and `new_values = {"channel":"whatsapp"}`.
- `app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php` delegates reminder counts to `AuditLogRepository::reminderSentCountsBySentDate(...)`. Despite nearby comments mentioning send date, tests assert the series buckets by appointment date.
- Phase 2 should seed appointment rows plus matching `audit_logs` `reminder.sent` rows, and optionally `appointment_schedules.reminder_sent_at` if useful for consistency.

Likely Phase 2 approach from recon:

- Create `AnalyticsDemoSeeder` with an immediate `app()->environment('local')` guard that throws/aborts outside local.
- Do not add it to `DatabaseSeeder`.
- Target `DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL` (`physio@example.com` / initials PD).
- Prefer factories for users, patients, injuries, workout sessions, appointment schedules, and session exercises.
- Reuse existing exercise rows where possible, especially default exercises or `DemoLibrarySeeder` output for `physio@example.com`; add an `ExerciseFactory` only if needed.
- Seed reminders with audit log rows, not the generic `reminders` table.
- Consider a marker convention, such as demo patient email/file number prefixes and/or audit `new_values` metadata, so local undo instructions can precisely delete demo rows.
