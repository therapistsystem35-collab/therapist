# Multi-Location Appointments Phase 2.2 Report

Date: 2026-08-30
Scope: Phase 2.2 implementation report for therapist-owned appointment locations.

## Summary

Phase 2.2 establishes the therapist location foundation needed for multi-location clinic appointments. The current workspace adds a `therapist_locations` model/table, a nullable `therapist_location_id` link on `appointment_schedules`, service/repository abstractions for location CRUD/default behavior, and a backfill path from the existing singleton therapist clinic address and phone fields.

This phase does not yet complete appointment-form selection, reminder variable rendering, or settings-tab UI management. Those remain follow-up work after the location foundation is reviewed.

## Implemented Coverage

- Added `therapist_locations` schema with `therapist_profile_id`, `name`, nullable `address`, nullable `phone`, `is_default`, timestamps, and a profile/default index.
- Added nullable `appointment_schedules.therapist_location_id` with a foreign key to `therapist_locations` and `nullOnDelete()`.
- Added backfill migration that creates one default `Main Clinic` location per therapist profile from `therapist_profiles.clinic_address` and `users.phone`.
- Added `TherapistLocation` model with `therapistProfile()` and `appointments()` relationships.
- Added `TherapistProfile::locations()` relationship.
- Added `AppointmentSchedule::therapistLocation()` relationship and made `therapist_location_id` fillable.
- Added `TherapistLocationData` DTO.
- Added action layer for create, update, delete, and set-default location operations.
- Added `ITherapistLocationRepository` / `TherapistLocationRepository`.
- Added `ITherapistLocationService` / `TherapistLocationService`.
- Bound the new repository and service interfaces in `AppServiceProvider`.

## Behavior Rules Covered

- First created location becomes default automatically.
- Creating a later location with `isDefault = true` unsets the previous default.
- Updating a location can promote it to default.
- Updating a default location with `isDefault = false` keeps it default, avoiding a no-default state.
- Deleting the last remaining location is blocked.
- Deleting the default location is blocked until another default is chosen.
- Deleting a location with non-cancelled future appointments is blocked.
- Location lookups are scoped through the therapist user's `therapistProfile.locations` relationship.

## Verification

Targeted test command run inside the existing app container:

```bash
docker exec myproject-app-1 sh -lc "php artisan test tests/Unit/Domains/Therapists/Services/TherapistLocationServiceTest.php --colors=never"
```

Result:

- `Tests\Unit\Domains\Therapists\Services\TherapistLocationServiceTest` passed.
- 9 tests passed.
- 22 assertions passed.

Covered test cases:

- create location
- update location
- delete non-default location with no future appointments
- block deleting last location
- block deleting location with future appointments
- block deleting default location
- set new default and unset prior default
- return locations/default for therapist user
- return empty collection/no default for user without therapist profile

## Remaining Gaps

- Appointment create/edit forms still need a clinic-location picker wired into both main appointments and patient-profile booking flows.
- Validation still needs to enforce `therapist_location_id` required for clinic appointments and null for private appointments.
- Reminder payload assembly still needs dynamic clinic location/address and phone values for Twilio variables `{{4}}` and `{{5}}`.
- Physio Settings still needs the appointment/location management UI.
- Legacy appointments without `therapist_location_id` need explicit fallback behavior in create/edit/reminder flows.
- A database-level uniqueness strategy for one default location per therapist profile has not been added; current enforcement is service-level.

## Review Notes

- The schema uses `therapist_profiles.id` as the location owner, matching the current one-profile-per-therapist model.
- The backfill treats `therapist_profiles.clinic_address` and `users.phone` as legacy source fields for the initial default location.
- The delete guard checks future non-cancelled appointments before allowing deletion, which protects scheduled clinic appointments from losing their location reference.
