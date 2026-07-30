# System Activity UI/UX Recon

Date: 2026-07-29

## Phase 1: Details Modal, Entity Links, Counts

### Scope

- Read-only recon for the requested polish pass.
- No implementation changes made in this phase.
- Stop Gate 1 remains active: confirm approach before implementation.

### 1. Current `View details` implementation

- Current source: `resources/views/filament/admin/pages/system-activity.blade.php`.
- The details control is currently an inline table-cell `<details class="system-activity-page__details">`.
- The full technical details DOM lives inside each row:
  - readable sentence
  - raw action
  - raw entity
  - entity id
  - previous values JSON
  - new values JSON
- The CSS for `.system-activity-page__details-body` applies grid layout, padding, borders, and background to that inline details body.
- Conclusion: this is inline row expansion, not a modal or slide-over. Even though native closed `<details>` should hide children, the current architecture keeps the detail UI coupled to table row layout and is the likely source of the screenshot issue where collapsed rows visually reserve too much empty vertical space.

### 2. Existing admin modal / details patterns

- No Filament table `Action::make(...)->modal()` or `->slideOver()` pattern was found in the current admin panel code by source search.
- The closest house-style precedent is `ContactSubmissions`:
  - Page state: `public bool $showDetailsModal = false`
  - selected record payload stored in a locked array
  - page method `viewDetails(...)` loads one presented record
  - page method `closeDetails()` clears modal state
  - Blade root entangles the boolean into Alpine and prevents body scroll while open
  - modal partial uses `<x-form-modal ...>` with bounded styling
- Other admin pages also use custom modal components such as `<x-form-modal>` and `<x-confirm-modal>` with Alpine state, rather than inline row expansion for richer dialogs.
- Recommended approach for Phase 2A:
  - Follow `ContactSubmissions` and use a System Activity details modal partial backed by Livewire page state.
  - Add `showDetailsModal` and `viewingActivity` state to `SystemActivity`.
  - Add `viewDetails(int $auditLogId)` and `closeDetails()` methods.
  - Use the existing service/repository path to load and present one audit row by id.
  - Keep table rows compact; the table should only render a button that opens the modal.

### 3. Entity detail links

- Existing Patient admin detail URL:
  - Page: `App\Filament\Admin\Pages\PatientDetail`
  - URL pattern: `PatientDetail::getUrl(['patient' => EncryptedId::encode($patientId)])`
  - Query key: `patient`
  - ID form: patient record id encrypted through `App\Core\Support\EncryptedId::encode(...)`
- Existing Therapist admin detail URL:
  - Page: `App\Filament\Admin\Pages\Therapist\TherapistDetails`
  - URL pattern: `TherapistDetails::getUrl(['therapist_id' => encrypt($therapistProfileId)])`
  - Query key: `therapist_id`
  - ID form: therapist profile id encrypted with Laravel `encrypt(...)`
- Audit logs may store entity ids inconsistently by taxonomy:
  - `patient` entity type can link directly when `entity_id` is the patient record id.
  - `App\Domains\Patients\Models\Patient` can also link directly when `entity_id` is the patient record id.
  - `therapist_profile` can link directly when `entity_id` is the therapist profile id.
  - `App\Domains\Therapists\Models\TherapistProfile` can link directly when `entity_id` is the therapist profile id.
  - Some therapist actions observed in sample data store `therapist_id` in `new_values`; if `entity_id` is absent or not a therapist profile id, a resolver may need to inspect values or deliberately leave it unlinked.
  - Non-record audit entity types such as `admin_broadcast`, `admin_analytics`, and `database_backup` should stay plain text.
- Recommended approach for Phase 2B:
  - Keep link generation in the service/support layer, not Blade conditionals.
  - Add an entity-link resolver that returns `null` unless the entity type and id are confidently linkable.
  - Return `entity_url` alongside `entity_label` in presented rows and modal payload.
  - Start with conservative support for Patient and TherapistProfile mappings only; leave ambiguous taxonomy plain.

### 4. Action/entity filter counts

- Current `IAuditLogRepository` supports:
  - `listDistinctActions()`
  - `paginateForAdminTable(...)`
- It does not currently expose grouped counts by action or entity type.
- Efficient implementation is cheap and should not be N+1:
  - action counts: one grouped aggregate query on `audit_logs.action`
  - entity counts: one grouped aggregate query on `audit_logs.entity_type`
- Best repository methods:
  - `countByAction(): array<string, int>`
  - `countByEntityType(): array<string, int>`
- Suggested query shape:
  - `AuditLog::query()->select('action')->selectRaw('COUNT(*) as aggregate')->groupBy('action')->pluck('aggregate', 'action')`
  - `AuditLog::query()->whereNotNull('entity_type')->select('entity_type')->selectRaw('COUNT(*) as aggregate')->groupBy('entity_type')->pluck('aggregate', 'entity_type')`
- Existing indexes:
  - `audit_logs` has `index(['entity_type', 'entity_id'])`, which helps entity grouping/filtering.
  - `audit_logs` has `index(['user_id', 'action'])`, but no standalone `action` index.
- Recommendation:
  - Use the grouped aggregate queries in the repository first; this avoids per-option loops.
  - If production volume is high and action count queries become slow, consider a future standalone `action` index, but do not add schema in this UI polish pass unless profiling shows need.
  - Let `SystemActivityAdminService` merge counts into friendly option labels, e.g. `Portal Activation Resent (14)`, after applying panel-category prefix filtering for actions.

### 5. Row numbering

- Current paginator already caps rows to `PER_PAGE * MAX_PAGES` and returns a standard `LengthAwarePaginator`.
- Recommended row-number source:
  - Add row number during presentation after pagination using paginator `firstItem()` plus row offset.
  - For example, the first row on page 1 renders as `#1`; the first row on page 2 with 15 per page renders as `#16`.
- This should stay in the service/page presentation layer rather than in SQL, because it is display-only and tied to current pagination order.

## Stop Gate 1

Recon is complete. Recommended implementation path:

- Replace inline row `<details>` with the existing admin `<x-form-modal>` pattern modeled on Contact Submissions.
- Add conservative entity-link resolution in the service/support layer for Patient and TherapistProfile only.
- Add grouped count methods to `IAuditLogRepository` / `AuditLogRepository`, then merge those counts into friendly filter labels in `SystemActivityAdminService`.
- Add display row numbers from paginator position during presentation.

Phase 2 implementation was approved after this gate.

## Phase 2: Implementation

Date: 2026-07-29

### Phase 2A: Details modal

- Replaced inline table-row `<details>` expansion with the existing admin modal pattern used by Contact Submissions.
- Added Livewire state to `SystemActivity`:
  - `showDetailsModal`
  - locked `viewingActivity`
- Added `viewDetails(int $auditLogId, ?int $rowNumber = null)` and `closeDetails()`.
- Added modal partial: `resources/views/filament/admin/pages/partials/system-activity-details-modal.blade.php`.
- The modal preserves the requested content structure:
  - readable activity sentence at top
  - friendly action badge, timestamp, and event number
  - technical details section with actor, entity, raw action, raw entity, entity id, old values, and new values
- The main table now renders only a compact `View details` button, so collapsed rows no longer contain the inline technical details body.

### Phase 2B: Entity links

- Entity links are resolved in `SystemActivityAdminService`, not in Blade query logic.
- Presented rows now include:
  - `entity_label`
  - nullable `entity_url`
- Conservative link support added:
  - `patient`
  - `App\Domains\Patients\Models\Patient`
  - `therapist_profile`
  - `App\Domains\Therapists\Models\TherapistProfile`
- Patient links use `PatientDetail::getUrl(['patient' => EncryptedId::encode($patientId)], panel: 'admin')`.
- Therapist links use `TherapistDetails::getUrl(['therapist_id' => encrypt($therapistProfileId)], panel: 'admin')`.
- Non-record or ambiguous audit entities such as `admin_broadcast`, `admin_analytics`, `database_backup`, and `users` remain plain text.

### Phase 2C: Row numbering and filter counts

- Added single-query aggregate methods to `IAuditLogRepository` / `AuditLogRepository`:
  - `countByAction(): array`
  - `countByEntityType(): array`
- Query shape uses grouped aggregates, not per-option loops:
  - group by `action`
  - group by `entity_type`
- `SystemActivityAdminService` now appends counts to friendly filter option labels, for example `Case Report Viewed (1)`.
- Row numbers are added during paginator presentation using `firstItem() + row offset`.
- Main table now includes a compact row-number column with values like `#1`, `#2`, etc.
- The modal receives the displayed row number from the table button so `Event #N` matches the visible row.

### Targeted verification

- Pre-run check: `docker top myproject-app-1` showed only php-fpm processes and no concurrent `artisan` or test process.
- Syntax checks passed:
  - `php -l app/Domains/System_Loggings/Interface/Repositories/IAuditLogRepository.php`
  - `php -l app/Domains/System_Loggings/Repositories/AuditLogRepository.php`
  - `php -l app/Domains/System_Loggings/Interface/Services/ISystemActivityAdminService.php`
  - `php -l app/Domains/System_Loggings/Services/SystemActivityAdminService.php`
  - `php -l app/Filament/Admin/Pages/SystemActivity.php`
  - `php -l tests/Feature/Filament/Admin/SystemActivityPageTest.php`
- Targeted Docker test command:
  - `docker exec myproject-app-1 php artisan test tests/Unit/Domains/System_Loggings/ActivityLabelsTest.php tests/Unit/Domains/System_Loggings/ActivityDescriptionResolverTest.php tests/Feature/Filament/Admin/SystemActivityPageTest.php --colors=never`
- Targeted Docker result:
  - `5 passed, 50 assertions`

## Stop Gate 2

- Phase 2 implementation is complete.
- Full-suite verification has not been run yet.
- Per task instructions, stop before Phase 3 full-suite verification and before any commit.
