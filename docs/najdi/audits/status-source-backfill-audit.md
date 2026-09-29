# Status Source Backfill Audit

Date: 2026-09-29

Scope: read-only recon of `appointment_schedules.status_source` creation/reset behavior and safe backfill options. No production data change is proposed here.

## Executive finding

The production symptom is explained by the migration chain:

- `database/migrations/2026_09_27_000002_add_status_source_to_appointment_schedules_table.php` adds `appointment_schedules.status_source` with default `'system'`.
- `database/migrations/2026_09_27_000007_drop_appointment_confirmation_mechanic_columns.php` drops `status_source` if it exists.
- `database/migrations/2026_09_27_000008_restore_appointment_confirmation_columns.php` re-adds `status_source` with the same default if it is missing.

On a database with pre-existing completed appointments, both `000002` and the later `000008` recreation can materialize those rows as `status_source = 'system'`. Since `AppointmentSchedule::isUnconfirmed()` treats `status = completed AND status_source = system` as Unconfirmed, legacy completed history is reclassified unless it is explicitly backfilled.

## 1. Places `status_source` Is Written Or Defaulted

### Migrations

- `2026_09_27_000002_add_status_source_to_appointment_schedules_table.php`
  - Adds `status_source varchar(20) default 'system'`.
  - The class comment explicitly says existing rows default to system and completed legacy rows read as Unconfirmed.

- `2026_09_27_000007_drop_appointment_confirmation_mechanic_columns.php`
  - `up()` drops `appointment_schedules.status_source` if present.
  - `down()` re-adds it with default `'system'`.

- `2026_09_27_000008_restore_appointment_confirmation_columns.php`
  - `up()` re-adds `appointment_schedules.status_source` with default `'system'` if missing.
  - `down()` drops it.
  - This is the destructive reset when `000007` and `000008` run in sequence against a table that already had meaningful `status_source` values.

### Model

- `app/Domains/Appointments/Models/AppointmentSchedule.php`
  - `$fillable` includes `status_source`, so model creates/factory creates can mass-assign it when provided.
  - Casts `status_source` to `AppointmentStatusSource`.
  - `isUnconfirmed()` returns true only for `Completed + System`.

### Repository create and transition paths

- `app/Domains/Appointments/Repositories/AppointmentRepository.php`
  - `create(array $data)` force-sets `status = scheduled` and does not set `status_source`; DB default fills `system` unless the caller includes a value.
  - `recordInitialStatus(...)` force-fills `status_source` from the supplied source, currently `therapist` from service create.
  - `updateStatus(...)` force-fills both `status` and `status_source`, and records an event.
  - `hasTherapistConfirmedCompletion(...)` reads `status_source = therapist` to suppress the one-time analytics note.

- `app/Domains/Appointments/Repositories/AppointmentStatusEventRepository.php`
  - Writes status event `source`, not `appointment_schedules.status_source`. This does not backfill or repair the current row source.

### Service / transition writers

- `app/Domains/Appointments/Services/AppointmentService.php`
  - `create()` creates the row, then immediately calls `recordInitialStatus(..., Therapist, therapistId)`.
  - If a newly created/backdated appointment resolves from scheduled to completed, it calls `updateStatus(..., Completed, System)`. That row is intentionally Unconfirmed.
  - `update()` may rederive date/time changes to completed/scheduled using `updateStatus(..., System)`.
  - `complete()` writes `Completed + Therapist`, including confirming a previously unconfirmed system-completed row.
  - `cancel()`, `markNoShow()`, `revertToScheduled()` write their target status with `Therapist`.
  - `delete()` writes only a status event source through the repository delete path.

- `app/Domains/Appointments/Actions/CloseAppointmentAtEndTimeAction.php`
  - Auto-close path writes `Completed + System` through `AppointmentRepository::updateStatus(...)`.

### Factories

- `database/factories/AppointmentScheduleFactory.php`
  - Does not set `status_source`.
  - Any factory-created row that does not override `status_source` receives DB default `'system'`.
  - The `completed()` factory state only sets `status = completed`, so it creates an Unconfirmed completed appointment unless the test/seed overrides `status_source`.

### Seeders / demo import-like writers

No importer or observer was found that writes `appointment_schedules.status_source` directly. The appointment seeders generally create appointment rows without `status_source`, so completed demo rows default to system:

- `database/seeders/AnalyticsTestSeeder.php`
  - Uses `AppointmentSchedule::query()->create(...)` and `DB::table('appointment_schedules')->...` paths without `status_source` in the inspected appointment creation block.

- `database/seeders/DemoAnalyticsSeeder.php`
  - Multiple `AppointmentSchedule::query()->create(...)` and factory paths create completed/missed/cancelled rows without `status_source`.

- `database/seeders/DemoClinicalSeeder.php`
  - Appointment creation paths omit `status_source`.

- `database/seeders/FullDemoDatasetSeeder.php`
  - Bulk `DB::table('appointment_schedules')->insert(...)` rows omit `status_source`.

Impact: on seeded/demo data, completed rows often become Unconfirmed by default. That may be intentional for testing the new mechanic in some tests, but it makes demo/staging analytics look wrong if the desired meaning is legacy therapist-confirmed history.

### Observers

- `app/Domains/Analytics/Physio/Observers/AppointmentScheduleAnalyticsObserver.php`
  - Only observes changes to bust analytics caches; no `status_source` writes found.

## 2. Environment Reset Risk

### Production

Confirmed by context: production hit the reset. The manual production repair used a deploy-start cutoff of `2026-09-27 19:57:45 UTC` and row-local `date + time + timezone`.

### Staging at `/root/therapist-staging`

Could not verify directly: `ls /root/therapist-staging` returned `Permission denied` in this environment.

Conditional conclusion:

- If staging has existing `appointment_schedules` rows and has not already run `000002` through `000008`, it will hit the same reset when those migrations run.
- If staging already ran `000002`, had any meaningful `status_source` values, and then runs `000007` plus `000008`, `000007` will drop those values and `000008` will recreate the column with default `'system'`.
- If staging data is mostly seeded/demo rows created without `status_source`, many completed rows already read as Unconfirmed due to the default, even without the drop/re-add reset.

### Fresh installs

Fresh installs do not have legacy completed rows before these migrations. The `000002 -> 000007 -> 000008` sequence still drops and re-adds the column, but there are no existing appointment rows during migration, so there is no historical data to misclassify.

After install, normal `AppointmentService::create()` records initial source as `therapist`; auto-close and backdated date/time derivation use `system`. That behavior is coherent.

Seeded fresh installs are a caveat: seeders/factories that create completed rows without `status_source` will default them to system, so demo analytics can show historical completed data as Unconfirmed.

### CI / tests

CI migrations on empty test databases should not hit the legacy reset. Tests that create completed appointments through factories without overriding `status_source` will create Unconfirmed rows by default. Several analytics tests explicitly set `status_source`, but factory defaults remain a footgun for any test expecting a completed factory state to mean therapist-confirmed.

## 3. Safe Backfill Options

The target is legacy completed rows only. Do not backfill all completed rows after the feature is active, because auto-close creates legitimate `Completed + System` rows that should remain Unconfirmed.

### Option A: Hard-coded cutoff constant

Example policy:

- Compute each row's appointment start/end instant from `date + time` and row `timezone`.
- For `status = completed` rows with local appointment instant before a constant rollout instant, set `status_source = therapist`.

Pros:

- Matches the production repair precisely.
- Separates legacy history from post-feature auto-closed rows if the rollout instant is known.

Cons:

- Bakes an environment-specific deployment time into application history.
- Wrong for staging, local restored DBs, and future environments whose migration time differs.
- Not deterministic from schema/data alone unless the constant is defined as part of the product semantics, not as an ops timestamp.

This is appropriate as a one-off production operation, not a portable migration.

### Option B: Backfill only when the column is newly created

Policy:

- In `000008` or a new migration, detect whether `status_source` exists before adding it.
- If the column did not exist and the migration creates it, immediately set legacy `status = completed` rows to `status_source = therapist`.
- Leave existing `status_source` values untouched when the column already exists.

Pros:

- Deterministic and environment-independent.
- Idempotent: rerunning after the column exists does not rewrite rows.
- Protects existing correct values, including legitimate auto-closed `system` rows.
- Fits the actual failure mode: values are lost only when the column is absent/recreated.

Cons:

- If an environment already ran `000008` and now has reset data, a later migration cannot infer which `Completed + System` rows were legacy versus genuinely auto-closed without another signal.
- If `000007` drops a column that already contained real post-feature system completions, this option will classify all existing completed rows as therapist when `000008` recreates the column. That is still probably the least bad portable repair for the destructive migration chain, but it loses distinctions made between `000002` and `000007`.

### Option C: New repair migration with schema/data signal

Possible signal:

- Use `appointment_status_events` if present. Rows with an event `to_status = completed AND source = system` can remain system; completed rows with no such system completion event can be backfilled to therapist.

Pros:

- Can repair environments that already ran `000008`.
- Avoids hard-coded deploy time.

Cons:

- Event history starts at `2026_09_27_000001` and has no backfill. Legacy completed rows have no reliable event history, but rows created after event deployment may.
- More complex and still imperfect if events were also absent/lost/incomplete.

### Preferred migration shape

For portable safety, the best future migration behavior is Option B inside `000008` or a new migration that captures "column was just created" before adding it:

```php
$hadStatusSource = Schema::hasColumn('appointment_schedules', 'status_source');

Schema::table('appointment_schedules', function (Blueprint $table) use ($hadStatusSource): void {
    if (! $hadStatusSource) {
        $table->string('status_source', 20)->default('system')->after('status');
    }
});

if (! $hadStatusSource) {
    DB::table('appointment_schedules')
        ->where('status', 'completed')
        ->update(['status_source' => 'therapist']);
}
```

If the repair must handle environments that already ran the bad migration, a new migration needs a data-derived signal such as status events; otherwise it cannot distinguish legacy completed rows from legitimate auto-closed unconfirmed rows without an external cutoff.

## 4. Test That Would Prove The Backfill

Add a feature/database migration test that runs the relevant migration against a controlled legacy table state.

Minimum assertions:

1. Legacy completed rows stay Completed, not Unconfirmed:
   - Create `appointment_schedules` with `status = completed` before `status_source` exists, or simulate `000007` having dropped it.
   - Run the migration that creates/backfills `status_source`.
   - Assert raw `status_source = therapist`.
   - Hydrate `AppointmentSchedule` and assert `displayStatusValue() = completed`, `displayStatusLabel() = Completed`, and `isUnconfirmed() = false`.

2. Rows created after the migration by the auto-close job stay Unconfirmed:
   - After the migration, create a scheduled appointment with `status_source = therapist`/normal service create semantics.
   - Run `CloseAppointmentAtEndTimeAction` with the matching `close_job_id`.
   - Assert `status = completed`, `status_source = system`, and `isUnconfirmed() = true`.

3. Idempotence:
   - Run the backfill migration path twice, or run `up()` after the column already exists.
   - Assert existing `Completed + System` auto-close rows remain system on rerun.
   - Assert existing `Completed + Therapist` rows remain therapist.
   - Assert no duplicate column error and no broad rewrite occurs when `status_source` already exists.

Important detail: the test should include a completed legacy row and a legitimate post-migration auto-closed row in the same database. That is what proves the backfill does not flatten both cases into therapist.

## 5. UI / Analytics / One-Time Note Risk For Staging Data

### Appointment UI

Anywhere using `AppointmentSchedule::displayStatusValue()`, `displayStatusLabel()`, or `isUnconfirmed()` will show reset legacy completed rows as Unconfirmed. The visible surfaces include appointment lists/detail/status pills and patient appointment chain styling. This is a direct user-facing misclassification for staging/demo data.

### AnalyticsRepository

`app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php` depends on `status_source` in several metrics:

- `getStatCards()` counts sessions completed only when `status = completed AND status_source = therapist`.
- `getAppointmentsByStatus()` splits completed into confirmed completed versus unconfirmed.
- `getNoShowBySlot()` counts attended only for therapist-completed rows and reports system-completed rows as unconfirmed.

If staging legacy rows were reset to system, staging analytics will undercount confirmed completions, overcount unconfirmed completions, and depress/no-op no-show rates because attended excludes system-completed rows.

### One-time "Appointments now need confirming" note

`AppointmentRepository::hasTherapistConfirmedCompletion()` suppresses the note once a therapist has any `Completed + Therapist` row.

If staging legacy completed rows are reset to system:

- Therapists who had completed appointment history can still see the note as if they had never confirmed a completion.
- If all completed rows are system, the note will continue showing until the therapist confirms one row or dismisses the note.
- `therapist_profiles.analytics_confirmation_note_dismissed_at` is also dropped by `000007` and restored by `000008`, so any prior dismissals are lost in the same migration chain.

## Audit Notes

- `/root/therapist-staging` was not readable from this session, so staging migration status and actual row counts remain unverified.
- No production data change is recommended in this document.
