# Location maps_url — Pest bisect (179 failures)

**Date:** 2026-09-03  
**Status:** Bisect complete before Phase 2

---

## Protocol

1. Stashed all session work (reminder display name, starter clinic-location gating, recon docs).
2. Ran full Pest on clean `dev` HEAD.
3. Restored stash.

## Clean tree (no session changes)

| Field | Value |
|---|---|
| Branch | `dev` |
| Commit | `c5b88740` Merge branch 'dev' of https://github.com/therapistsystem35-collab/therapist into dev |
| `requiresClinicLocationSelection()` on `Appointments.php` | **Absent** |
| Blade call to that method | **Absent** |

**Full Pest (clean HEAD):**

```
Tests: 3 failed, 1 risky, 3 skipped, 3234 passed (18170 assertions)
Duration: 547.94s
```

Failures on HEAD are `tests/Feature/Domains/Patients/Batch1ValidationFixesTest.php` (3 tests asserting Livewire errors that the component no longer reports). Unrelated to appointments/reminders.

## Prior 179-failure run (this session)

Reported: **3061 passed, 179 failed, 1 risky, 3 skipped**, error:

`Method App\Filament\Physio\Pages\Appointments::requiresClinicLocationSelection does not exist`

That method **does not exist on `c5b88740`**. The blade on HEAD also does not call it. Both were added in this session (starter vs Epic clinic-location gating). The 179-failure suite was started **while those files were still being edited** (reminder-name Pest was already running in the background when the gating change landed). That is a mixed working-tree / mid-run artifact, not a failure on last known-good `dev`.

**Conclusion:** The 179 failures are **not present** at the last known-good commit. They were **introduced in this session** (or by running the full suite while the working tree was mid-edit). They are **not** pre-existing on `dev`.

---

## Working tree after Phase 2 (maps_url + reminder display name + clinic gating)

Two consecutive full Pest runs, identical exact counts:

| Run | Passed | Failed | Risky | Skipped | Assertions | Duration |
|---|---|---|---|---|---|---|
| 1 | 3244 | 0 | 1 | 3 | 18200 | 532.34s |
| 2 | 3244 | 0 | 1 | 3 | 18200 | 514.54s |

`AppointmentReminderTest`: 25 passed (includes maps_url append + null regression).
