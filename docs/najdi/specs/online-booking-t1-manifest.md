# Online Booking — T1 manifest

Every file T1 creates, modifies or deletes. **This list is exactly what to stage, nothing else.**

Status: **COMPLETE** — awaiting STOP-gate runs on `feature/online-booking`.

## Context for staging

Authored while the working tree was on `play`, which also carries unrelated
parallel work (the System Activity readability refactor and a per-domain
`Audit/` + `Providers/` restructure). **None of that is T1.** Paths explicitly
*not* mine are listed at the bottom so they are easy to exclude.

Every shared file below was verified byte-identical to `origin/dev` with
`git diff origin/dev -- <file>` immediately before editing. Only `tests/TestCase.php`
differs from dev, and only by the pre-approved change in this task.

Nothing in T1 references a play-only path — verified with `git cat-file -e origin/dev:<path>`
for `AuditActionCatalog`, `ActivityPresenterRegistry`, `ActivityResolutionContext`.
Confirmed by grep: no T1 file imports any of them.

---

## New files (49)

### Migrations (11) — `database/migrations/`

| File | Creates |
|---|---|
| `2026_10_03_000001_create_booking_settings_table.php` | `booking_settings` (spec 16.1), defaults per spec 5.1 |
| `2026_10_03_000002_create_booking_slug_history_table.php` | `booking_slug_history` (16.2) |
| `2026_10_03_000003_create_booking_location_settings_table.php` | `booking_location_settings` (16.2b) + capacity 1–10 CHECK |
| `2026_10_03_000004_create_booking_working_hours_table.php` | `booking_working_hours` (16.3) + weekday 0–6 and `start < end` CHECKs |
| `2026_10_03_000005_create_booking_blocks_table.php` | `booking_blocks` (16.4) + date-order, times-both-or-neither, time-order CHECKs |
| `2026_10_03_000006_create_booking_requests_table.php` | `booking_requests` (16.5) + status/source/patient_type/duration CHECKs, 3 indexes. `therapist_location_id` nullable + ON DELETE SET NULL |
| `2026_10_03_000007_create_booking_strikes_table.php` | `booking_strikes` (16.6) |
| `2026_10_03_000008_create_booking_blocklist_table.php` | `booking_blocklist` (16.7) |
| `2026_10_03_000009_create_booking_otps_table.php` | `booking_otps` (16.8) |
| `2026_10_03_000010_add_source_to_appointment_schedules_table.php` | `appointment_schedules.source` (16.9.1), `hasColumn`-guarded both ways |
| `2026_10_03_000011_add_actor_type_to_audit_logs_table.php` | `audit_logs.actor_type` (16.9.2), `hasColumn`-guarded both ways |

### Booking domain (15) — `app/Domains/Booking/`

`BookingServiceProvider.php`
`Enums/BookingRequestStatus.php`, `Enums/ApprovalMode.php`, `Enums/BookingRequestSource.php`, `Enums/BookingPatientType.php`
`Models/BookingSettings.php`, `Models/BookingSlugHistory.php`, `Models/BookingLocationSettings.php`, `Models/BookingWorkingHours.php`, `Models/BookingBlock.php`, `Models/BookingRequest.php`, `Models/BookingStrike.php`, `Models/BookingBlocklistEntry.php`, `Models/BookingOtp.php`
`Policies/BookingRequestPolicy.php`

### Enums outside the Booking domain (2)

`app/Domains/Appointments/Enums/AppointmentSource.php`
`app/Core/Audit/Enums/AuditActorType.php`

### Config (1)

`config/booking.php`

### Factories (10) — `database/factories/`

`TherapistLocationFactory.php` (none existed before T1)
`BookingSettingsFactory.php`, `BookingSlugHistoryFactory.php`, `BookingLocationSettingsFactory.php`,
`BookingWorkingHoursFactory.php`, `BookingBlockFactory.php`, `BookingRequestFactory.php`,
`BookingStrikeFactory.php`, `BookingBlocklistEntryFactory.php`, `BookingOtpFactory.php`

### Tests (7)

`tests/Unit/Domains/Booking/BookingRequestStatusTest.php`
`tests/Feature/Domains/Booking/BookingRequestEncryptionTest.php`
`tests/Feature/Domains/Booking/BookingSchemaConstraintTest.php`
`tests/Feature/Domains/Booking/AppointmentSourcePlumbingTest.php`
`tests/Feature/Domains/Booking/BookingMigrationSafetyTest.php`
`tests/Feature/Domains/Booking/BookingModelRelationsTest.php`
`tests/Feature/Domains/Booking/AuditActorTypeTest.php`

### Docs (2)

`docs/najdi/specs/online-booking-t1-manifest.md` (this file)
`docs/najdi/specs/online-booking-spec.md` (spec v1.1 + the 16.5 SET NULL amendment and changelog item 14; was not previously on this branch)

---

## Modified files (11) — all surgical

| File | Change | Lines | vs dev |
|---|---|---|---|
| `app/Domains/Appointments/Models/AppointmentSchedule.php` | `source` in `$fillable`, cast to `AppointmentSource`, 1 import | +3 | same as dev |
| `app/Domains/Appointments/DTO/CreateAppointmentData.php` | trailing `AppointmentSource $source = Manual`, 1 import | +4 | same as dev |
| `app/Domains/Appointments/Services/AppointmentService.php` | persist `source` in `create()`; carry it through the DTO rebuild in `coerceGuestNameToOwnedPatient()` | +2 | same as dev |
| `app/Domains/Appointments/Repositories/AppointmentRepository.php` | default `source` in `create()`; add to `update()` strip list; docblock; 1 import | +4 / ~1 | same as dev |
| `app/Domains/Therapists/Models/TherapistLocation.php` | add `HasFactory` + explicit `newFactory()` (model is under `App\Domains`, so discovery can't find it) | +11 | same as dev |
| `app/Core/Audit/Models/AuditLog.php` | `actor_type` in `$fillable`, enum cast, 1 import | +3 | same as dev |
| `app/Core/Audit/Services/AuditLogService.php` | trailing `?AuditActorType $actorType = null`, stored as-is | +6 | same as dev |
| `database/factories/AppointmentScheduleFactory.php` | `source` defaults to `manual`, new `onlineBooking()` state | +13 | same as dev |
| `bootstrap/providers.php` | register `BookingServiceProvider` | +1 | same as dev |
| `config` → `.env.example` | `BOOKING_ENABLED=false`, `BOOKING_PHONE_HASH_KEY=` + comments | +8 | same as dev |
| `tests/TestCase.php` | allow `therapist_testing_booking` in the test-DB guard (pre-approved) | +6 / −3 | **differs from dev** (this change only) |

## Deleted files (1)

| File | Note |
|---|---|
| `public/js/app/components/apexcharts.js` | Pre-approved, to be committed separately. Tracked on both `origin/dev` and `play`, 528KB, referenced nowhere. The guard test that flags it (`tests/Unit/Architecture/DeadVendorAssetGuardTest.php`) is **play-only, not on `origin/dev`**. |

---

## NOT part of T1 — exclude when staging

Parallel work present in the same working tree:

- `app/Core/Audit/Presentation/` (`ActivityPresenterRegistry.php`, `ActivityResolutionContext.php`)
- `app/Core/Audit/Support/AuditActionCatalog.php`, `app/Core/Audit/Support/ActivityLabels.php`
- `app/Core/Audit/Services/SystemActivityAdminService.php`
- `app/Filament/Admin/Pages/SystemActivity.php`
- `app/Providers/AppServiceProvider.php`
- `app/Domains/*/Audit/` and `app/Domains/*/Providers/` (Appointments, Injuries, Patients, Subscriptions, Therapists, Users)
- `public/css/filament/Admin/Pages/system-activity.css`
- `resources/views/filament/admin/pages/system-activity.blade.php`, `.../partials/system-activity-details-modal.blade.php`
- `tests/Feature/Core/Audit/SystemActivityReadabilityTest.php`
- `tests/Feature/Filament/Admin/SystemActivityPageTest.php`
- `tests/Unit/Core/Audit/ActivityPresenterRegistryTest.php`
- `tests/Unit/Architecture/SystemActivityResolverBoundaryTest.php`

T1 deliberately does **not** touch `AppServiceProvider.php`: the booking policy is
registered in `BookingServiceProvider::boot()` via the same `Gate::policy()`
mechanism, which keeps authorisation wiring inside the domain and leaves one
fewer shared file in the diff.

---

## Cross-domain allowlist

**Zero entries added.** Confirmed by running `CrossDomainImportScanner` against
`app/Domains` rather than by inspection: `Booking` contributes **0** tracked
category-E imports (repo-wide total unchanged at 70). The scanner excludes the
`Users` domain entirely as the identity kernel, and excludes all `Models\*`
imports as category C; category E is only
`Services|Actions|Repositories|Interface\{Services,Repositories,Actions,Gateways}`.
T1 ships models, enums, factories, a policy and a provider, so nothing qualifies.
`CrossDomainImportTest` passes unchanged.

---

## Notes for later tasks

1. `app/Domains/Booking/` ships `Enums/`, `Models/` and `Policies/` only. Spec
   rule 2.8 also lists `DTO/`, `Actions/`, `Services/`, `Repositories/` and
   `Interface/`; git cannot track an empty directory, so those are created by the
   task that first puts a file in them (T3 onward).
2. `BookingRequestPolicy` denies every ability. Real rules land in T7. Nothing
   calls it yet — no routes, no UI.
3. `BookingServiceProvider::register()` is intentionally empty; the spec 17
   bindings arrive with the services themselves.
4. `config('booking.phone_hash_key')` has no default. T4 must fail loudly rather
   than hash with an empty key, otherwise every `phone_hash` collapses to one
   value per input across environments.

## Dev-DB verification commands (STOP gate step 2b)

Run on the dev database. Step 1 and 5 should print identical count and checksum;
step 3 shows the pre-migration state.

```bash
# 1. Before — row count and checksum
docker compose exec -T postgres psql -U therapist -d therapist -c "
  SELECT count(*) AS rows,
         md5(string_agg(
           id || '|' || date || '|' || time || '|' || status || '|' ||
           coalesce(patient_id::text,'-') || '|' ||
           coalesce(therapist_location_id::text,'-') || '|' || timezone,
           ',' ORDER BY id)) AS checksum
  FROM appointment_schedules;"

# 2. Apply the eleven T1 migrations
docker compose exec -T app php artisan migrate

# 3. After migrate — must match step 1 exactly (source is additive)
docker compose exec -T postgres psql -U therapist -d therapist -c "
  SELECT count(*) AS rows,
         md5(string_agg(
           id || '|' || date || '|' || time || '|' || status || '|' ||
           coalesce(patient_id::text,'-') || '|' ||
           coalesce(therapist_location_id::text,'-') || '|' || timezone,
           ',' ORDER BY id)) AS checksum
  FROM appointment_schedules;"

# 3b. Every pre-existing row took the default
docker compose exec -T postgres psql -U therapist -d therapist -c "
  SELECT source, count(*) FROM appointment_schedules GROUP BY source;"

# 4. Roll back ONLY the T1 migrations (exactly 11 steps)
docker compose exec -T app php artisan migrate:rollback --step=11

# 5. After rollback — must still match step 1
docker compose exec -T postgres psql -U therapist -d therapist -c "
  SELECT count(*) AS rows,
         md5(string_agg(
           id || '|' || date || '|' || time || '|' || status || '|' ||
           coalesce(patient_id::text,'-') || '|' ||
           coalesce(therapist_location_id::text,'-') || '|' || timezone,
           ',' ORDER BY id)) AS checksum
  FROM appointment_schedules;"

# 6. Re-apply
docker compose exec -T app php artisan migrate
```

Confirm before step 4 that `migrate:status` lists exactly the eleven
`2026_10_03_*` migrations as the most recent `Ran` entries, so `--step=11` cannot
reach anything older.
