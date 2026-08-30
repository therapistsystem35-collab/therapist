# Location Deletion — Historical Appointment FK Behavior: Recon + Options

Date: 2026-08-30
Scope: Recon and product options only. No guard, migration, or FK
behavior was changed. No option is implemented or picked here.

---

## Task 1 — Current behavior, confirmed exactly

### 1.1 What "future" means in the delete guard

`TherapistLocationService::delete()`
(`app/Domains/Therapists/Services/TherapistLocationService.php:80-97`)
runs four checks in order:

1. `locations->count() <= 1` → `CannotDeleteLastLocationException`
2. `locationRepository->hasFutureAppointments($location)` →
   `LocationHasFutureAppointmentsException`
3. `$location->is_default` → `CannotDeleteDefaultLocationException`
4. otherwise `locationRepository->delete($location)` → hard delete

The "future" test is `TherapistLocationRepository::hasFutureAppointments()`
(`app/Domains/Therapists/Repositories/TherapistLocationRepository.php:68-75`),
verbatim:

```php
public function hasFutureAppointments(TherapistLocation $location): bool
{
    return AppointmentSchedule::query()
        ->where('therapist_location_id', $location->id)
        ->whereDate('date', '>=', today()->toDateString())
        ->where('status', '!=', AppointmentStatus::Cancelled->value)
        ->exists();
}
```

Precise semantics:

- **"Future" is a pure calendar-date comparison: `DATE(date) >= today`.**
  It does **not** look at `appointment_schedules.time` at all.
- A **same-day appointment whose `time` already passed earlier today**
  still counts as "future" and **blocks** deletion (date is `>= today`).
- A **cancelled** appointment never blocks, regardless of date
  (`status != 'cancelled'`; enum value `AppointmentStatus::Cancelled = 'cancelled'`).
- A **past, non-cancelled** appointment (`date < today`) does **not**
  block — this is the case that silently nulls on delete.
- `today()` is Laravel's helper → app-timezone `Carbon::today()` at
  00:00, compared date-only via `whereDate`.

So the guard protects *scheduled upcoming visits* only. It offers no
protection to historical visits or to cancelled upcoming ones.

### 1.2 Is `nullOnDelete()` still the FK behavior?

Yes. Confirmed unchanged. Only three migrations touch this area, all
dated 2026-08-30:

| Migration | Effect |
|---|---|
| `2026_08_30_000003_create_therapist_locations_table.php` | creates `therapist_locations` |
| `2026_08_30_000004_add_therapist_location_id_to_appointment_schedules_table.php` | adds the FK |
| `2026_08_30_000005_backfill_therapist_locations_table.php` | seeds one `Main Clinic` per profile; no schema change |

The FK definition (`..._000004`, lines 13-19):

```php
$table->foreignId('therapist_location_id')
    ->nullable()
    ->after('location_type')
    ->constrained('therapist_locations')
    ->nullOnDelete();
```

`down()` is `dropConstrainedForeignId('therapist_location_id')`. No later
migration alters, drops, or re-adds this constraint. Nothing in
Sub-phase 2.2 / 2.3 changed it — it is still **`ON DELETE SET NULL`**.
(The dbml reference doc `docs/[01] Database/theralink.dbml` predates the
feature and does not yet list this ref; the migration is authoritative.)

### 1.3 Does anything read `therapist_location_id` on a *past* appointment for display?

**Today: no. Nothing renders the specific clinic name or address of any
appointment — past or future.** An exhaustive search for
`therapist_location_id` / `therapistLocation` across `app/`, `resources/`,
`database/` returns only:

| Location | Purpose | Display? |
|---|---|---|
| `AppointmentSchedule::therapistLocation()` + `therapist_location_id` fillable (`app/Domains/Appointments/Models/AppointmentSchedule.php:43,85-88`) | relation + mass-assign | no |
| `TherapistLocation::appointments()` (`app/Domains/Therapists/Models/TherapistLocation.php:34-37`) | inverse relation | no (unused) |
| `TherapistLocationRepository::hasFutureAppointments()` | the delete guard itself | no |
| `Appointments.php:1221-1224` | pre-fills the **edit** form field `newTherapistLocationId` from `$appt->therapist_location_id`, falling back to the default location id when null | edit form, not display |
| `AppointmentService::create()/update()` (`:78,153`) | writes the FK | no |
| `AppointmentFieldGuard` (`:27,33,45-47`) | validates FK is null for Private, set for Clinic | no |
| `appointment-form-modal.blade.php:310`, `booking-appointment-form-modal.blade.php:169` | populate the picker from `$this->therapistLocations` (therapist's **live** locations), not from the appointment's stored FK | no |
| `Settings.php` location tab + `appointment-reminder-preview.blade.php` | reads the selected `TherapistLocation` record directly for the reminder preview card | no (not appointment-scoped) |

Every place that *does* show an appointment's "location" shows the
**`location_type` enum** ("Clinic" / "Private"), never the clinic record:

- `app/Filament/Physio/Support/AppointmentDetailPayload.php:46` →
  `'locationLabel' => $appointment->location_type->label()`, rendered in
  `resources/views/filament/physio/pages/partials/appointment-detail-modal.blade.php:68`
- `resources/views/filament/physio/patients/folders/appointments-chain.blade.php:499`
  → `$location = $appointment->location_type;`
- Calendar event assembly in `app/Filament/Physio/Pages/Appointments.php:688,703`
  → `location_type->value` only
- Reminder send path
  (`app/Domains/Appointments/Services/AppointmentReminderService.php:216,267`,
  `AppointmentReminderTemplateResolver`) keys the template off
  `location_type` only; dynamic address/phone (`{{4}}` / `{{5}}`) are
  **not yet wired** (confirmed by the Phase 2.2 report "Remaining Gaps"
  and the recon doc §5).

**Consequence for the decision.** A `nullOnDelete` wipe on historical
rows is currently **invisible** — no screen, export, invoice, or receipt
would show "no location", because none of them read the FK yet. There are
no appointment PDFs/receipts/invoices in the codebase at all.

**But the Phase 2.2 report explicitly plans work that will start reading
it**, at which point deleted-location history goes blank. The files that
would need `$appointment->therapistLocation?->name` / `->address` once
those gaps are closed, and would therefore silently show nothing for a
nulled row:

- `app/Filament/Physio/Support/AppointmentDetailPayload.php` +
  `resources/views/filament/physio/pages/partials/appointment-detail-modal.blade.php`
  (appointment detail modal)
- `resources/views/filament/physio/patients/folders/appointments-chain.blade.php`
  (patient case appointment timeline)
- `resources/views/filament/physio/patients/cases/detail.blade.php`
  (case detail, renders the chain)
- `app/Domains/Appointments/Services/AppointmentReminderService.php`
  (reminder `{{4}}` / `{{5}}` assembly — mostly future appointments, so
  lower historical risk, but re-send / audit-trail paths touch it)
- any future appointment receipt / invoice / export (none exist today —
  greenfield)

---

## Task 2 — Options (trade-offs only; nothing chosen)

### Option A — Leave as-is (`nullOnDelete`, past appointments unprotected)

- **Schema change:** none.
- **Behavior:** deleting a non-default, non-last location with only past
  and/or cancelled-future appointments succeeds and sets
  `therapist_location_id = NULL` on every one of those historical rows.
- **Upside:** zero work; the guard already reads "logically" if you
  accept that which clinic a *finished* visit happened at is not
  something the product needs to retain. Nothing is visibly broken today
  (Task 1.3).
- **Downside / risk:** silent, irreversible history loss. A therapist who
  renames or consolidates clinics (delete "Old Downtown", keep "Main")
  erases the location of every past visit at the old site. Becomes a
  visible "—/blank" regression the moment any of the planned Phase 2.2
  display/reminder gaps ship. Contradicts the codebase's established
  posture on therapist-initiated destruction (see Task 3).

### Option B — Block deletion if *any* appointment references the location

- **Schema change:** none.
- **Code change:** rename `hasFutureAppointments()` →
  `hasAnyAppointments()` and drop both the `whereDate('date', '>=', ...)`
  and the `status != cancelled` filters — any row with
  `therapist_location_id = $location->id` blocks deletion. Rename the
  exception / message to match.
- **Upside:** simplest possible mental model; strictest data protection;
  no history can ever be lost because the location can never leave.
- **Downside:** a location used once, years ago, is **permanently
  undeletable**. Therapists accumulate dead entries in every
  location dropdown and in Settings forever. Forces a separate
  "archive / hide location" concept to exist anyway to keep the pickers
  clean — at which point you've built Option D's UI surface without
  Option D's clean data model. Also strands the backfilled "Main Clinic"
  row for any therapist who wants to switch to properly named locations.

### Option C — Allow deletion, preserve history via a denormalized snapshot

- **Schema change:** add nullable snapshot columns to
  `appointment_schedules`, e.g. `location_name_snapshot`,
  `location_address_snapshot` (and `location_phone_snapshot` if reminders
  will re-render from history).
- **Write path:** populate the snapshot at **appointment
  creation/edit time** (in `AppointmentService::create()/update()`,
  alongside the existing `therapist_location_id` write), from the chosen
  `TherapistLocation`. Independent of the live FK.
- **Delete behavior:** unchanged — FK still `nullOnDelete`, the live
  relationship goes away, but the snapshot columns preserve name/address
  *as they were when the appointment was booked*.
- **Upside:** legitimate cleanup of stale locations stays possible;
  history never goes blank; snapshot is point-in-time correct even if the
  location was later renamed/re-addressed (arguably *more* correct than a
  live FK for a receipt-like view). Matches the general "denormalize to
  avoid cascade loss" instinct.
- **Downside:** most schema + write-path surface of the four options;
  two sources of truth (`therapist_location_id` vs snapshot) that a
  reader must know how to reconcile ("prefer live relation, fall back to
  snapshot"); needs a one-time backfill of snapshots for existing rows;
  every future display/reminder consumer must be written against the
  fallback rule, not the naive relation.

### Option D — Soft-delete locations instead of hard-delete

- **Schema change:** add `deleted_at` to `therapist_locations`; add
  `use SoftDeletes` to the `TherapistLocation` model.
- **Delete behavior:** `TherapistLocationRepository::delete()` becomes a
  soft delete. `therapist_location_id` on historical appointments keeps
  its **real** value forever; the FK's `nullOnDelete` simply never fires
  (Laravel issues an `UPDATE ... deleted_at`, not a `DELETE`).
- **Guard change:** the `hasFutureAppointments()` block can stay, be
  relaxed, or be dropped — a soft delete no longer risks data loss, so
  its only remaining job is UX ("don't retire a location that still has
  upcoming visits pointing at it"). Product choice, not a data-safety
  requirement.
- **Reads:** Eloquent's `SoftDeletes` global scope auto-excludes trashed
  rows from `TherapistLocation::query()`, so
  `TherapistLocationRepository::allForProfile()`, the
  `TherapistProfile::locations()` / `therapistProfile.locations`
  relation, `locationsForTherapistUser()`, `defaultLocationForTherapistUser()`,
  and the Settings list all drop the deleted location from active
  dropdowns automatically. `$appointment->therapistLocation` on a
  historical row would return `null` unless it opts into `withTrashed()`
  — so history displays should load the relation `withTrashed()`.
- **Upside:** directly mirrors the `Patient` model precedent (Task 3);
  no history loss; no second source of truth; smallest *conceptual*
  change.
- **Downside:** touches more of Sub-phase 2.2's existing code than A/B.
  Specifically:
  - the two `exists:therapist_locations,id` validation rules
    (`Appointments.php:1293`,
    `ManagesPatientAppointmentBooking.php:223`) will still accept a
    *trashed* location id — need `whereNull('deleted_at')` on the rule.
  - `is_default` / last-location guards
    (`delete()` count check, backfill's `is_default` uniqueness
    assumptions, `setDefault()` locking query in
    `TherapistLocationRepository:50-66`) must all be verified to run
    against non-trashed rows only (mostly free via the global scope, but
    the raw `DB::table()` backfill and any `withoutGlobalScopes()` paths
    need an explicit check).
  - history-display code must remember `withTrashed()` on the relation.
  - a "restore location" affordance may be expected once soft delete
    exists.
  - unique indexes / future DB-level "one default per profile"
    constraints must account for `deleted_at`.

---

## Task 3 — Which option fits existing conventions (recommendation, not implementation)

**The codebase already has a settled philosophy for therapist-initiated
destruction, and it is *not* "hard delete and null the references".**

- **`Patient` uses `SoftDeletes`** —
  `app/Domains/Patients/Models/Patient.php:22` (`use HasFactory, SoftDeletes;`),
  and the DB reference doc records it:
  `docs/[01] Database/migrations-and-models.md:14` — *"`Patient` … Soft
  deletes; …"*.
- **Therapist-side "Delete Patient" is an unlink, not a delete** — QA doc
  `docs/[10]TheraLink-QA-docs/Physio/docs/QA-Physio/03-patients.md:18`
  (*"therapist-side 'delete' is actually just an unlink with a warning,
  not a real delete"*) and `:36` (*"Admin hard-deletes … vs Therapist
  unlinks (warning-only, never blocked)"*). Hard delete exists only on
  the Admin side and is gated by clinical-data guards.
- The one place `appointment_schedules` FKs *do* use `set null`
  (`patient_id`, `injury_id` per the dbml) is effectively defused for
  patients by that same soft-delete: because `Patient` is soft-deleted,
  the `appointment_schedules.patient_id` `set null` path rarely actually
  fires in normal therapist workflows.

That philosophy should apply here too: which clinic a visit happened at
is clinical/operational history a therapist should not be able to erase
as a side effect of tidying a dropdown. **Option D (soft-delete
`therapist_locations`) is the best fit** — it is the same mechanism the
codebase already chose for the analogous "therapist wants this record
gone from their lists, but its history must survive" problem
(`Patient`), it keeps a single source of truth, and Eloquent's global
scope means most of the active-location queries in Sub-phase 2.2 keep
working unchanged. Its real cost is disciplined follow-through on the
`exists:` validation rules, the `is_default` / last-location guards, and
`withTrashed()` on history reads — more than Option A, but bounded and
mechanical. **Option C is the reasonable second choice** and is
*complementary*, not exclusive: if reminder re-rendering or a future
receipt needs the address *as it was at booking time* (not as later
edited), a snapshot column earns its place on top of D. **Option A**
should be rejected as inconsistent with the `Patient` precedent and a
latent blank-field regression against the Phase 2.2 roadmap; **Option B**
should be rejected because permanently undeletable locations force an
archive concept to be built anyway — which is just Option D with a worse
data model.

---

## Status

Recon complete. Awaiting an explicit decision on A / B / C / D (or D+C)
before any implementation prompt is written. No code, guard, migration,
or FK change has been made.
