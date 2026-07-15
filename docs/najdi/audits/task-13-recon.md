# Task 13 Recon — Smart Fuzzy Name Search

**Scope:** Admin Patients list search, Admin Therapists list search, Physio Patients list search; PostgreSQL / `pg_trgm` readiness.  
**Branch:** `dev`  
**Date:** 2026-07-15  
**Mode:** Read-only recon (no code changes).

---

## Summary

| Surface | Entry (Livewire) | DTO / args | Service | Repository method | Match style today |
|---|---|---|---|---|---|
| Admin Patients | `Filament\Admin\Pages\Patients` → `/admin-dashboard/patients` | `AdminPatientFilterData` | `AdminPatientService::list` / `count` | `AdminPatientRepository::filteredUsersQuery` | `LOWER(...) LIKE LOWER(?)` substring on names (+ email/phone) |
| Admin Therapists | `Filament\Admin\Pages\Therapist\Therapists` → `/admin-dashboard/therapists` | `FilterTherapistsDTO` | `TherapistService::getFilteredTherapists` | `TherapistRepository::filterTherapists` | Eloquent `like '%term%'` (PG case-sensitive) on names + email |
| Physio Patients | `Filament\Physio\Pages\PatientsList` → `/physio-dashboard/patients` | `?string $search`, `?string $status` | *(page calls repo directly)* | `PatientRepository::buildFilteredPatientQuery` via `listForTherapist` / `countForTherapist` | `LOWER(...) LIKE LOWER(?)` on names (+ email/phone) |

| Item | Finding |
|---|---|
| **PostgreSQL** | **16.13** (Alpine / `x86_64-pc-linux-musl`) inside `myproject-postgres-1` |
| **`pg_trgm`** | **Not installed** — `pg_extension` contains only `plpgsql` |
| **Name columns** | Plaintext on `users`: `first_name`, `middle_name`, `last_name` — only `address` is encrypted on `User` |
| **Existing name indexes** | B-tree expression indexes `idx_users_first_name_lower`, `idx_users_last_name_lower` — **not** trigram |
| **List-result caching** | **None** for filtered name searches; only unfiltered count/stats caches |
| **Extra search sites** | **Yes** — several (Add Patient modals, appointments typeahead, billing/storage, etc.). See §5. **Stop before Phase 2 commit until scope for these is approved.** |

---

## 1. Admin Patients (`/admin-dashboard/patients`)

### Call chain

```
resources/views/filament/admin/pages/patients.blade.php
  wire:model.live.debounce.300ms="search"
  wire:model.live.debounce.300ms="therapistSearch"
  wire:model.live="statusFilter"
        ↓
App\Filament\Admin\Pages\Patients::getViewData()
  → new AdminPatientFilterData(search, therapistSearch, statusFilter)
  → IAdminPatientService::list($filters, PER_PAGE=25, page)
  → IAdminPatientService::count($filters)
        ↓
App\Domains\Patients\Services\AdminPatientService
  → IAdminPatientRepository::listWithFilters / countAllWithFilters
        ↓
App\Domains\Patients\Repositories\AdminPatientRepository::filteredUsersQuery()
```

**Classes (confirmed):**

| Layer | Class |
|---|---|
| Page | `App\Filament\Admin\Pages\Patients` |
| DTO | `App\Domains\Patients\DTO\Patient\AdminPatientFilterData` (`search`, `therapistSearch`, `statusFilter`) |
| Service | `App\Domains\Patients\Services\AdminPatientService` implements `IAdminPatientService` |
| Repository | `App\Domains\Patients\Repositories\AdminPatientRepository` implements `IAdminPatientRepository` |
| Binding | `PatientServiceProvider` |

### Current `$search` query (patient name/identity)

Not `ILIKE` keyword — case-insensitive via `LOWER(col) LIKE LOWER(?)` with `%term%` wrap. Full scan relative to role/filter scope: `User::whereHas('patients', …)` then AND the OR name/email/phone group. Existing `LOWER(first_name)` / `LOWER(last_name)` B-tree indexes can help **prefix**-style patterns but **leading-wildcard** `%term%` typically still scans.

**Columns for `$filters->search`:**

| Column / expression | Searched? |
|---|---|
| `users.first_name` | Yes |
| `users.last_name` | Yes |
| `users.middle_name` | **No** |
| `CONCAT(first_name, ' ', last_name)` | Yes |
| `users.email` | Yes |
| `users.phone` | Yes (`LIKE`, not lowercased) |

### Combined filters (same builder)

| Filter | Behavior |
|---|---|
| `therapistSearch` | Separate `whereHas('patients.therapist', …)` with same name/email/phone LIKE pattern on **therapist** `users` (also **no** `middle_name`) |
| `statusFilter` | `active` → any patient pivot `is_active=true`; `disabled` → has patients but none active |

Fuzzy Phase 2 for this page should change **patient `$search` name matching only**; preserve AND with `therapistSearch` / `statusFilter`. Spec also says keep companion filters non-fuzzy unless review expands scope — **`therapistSearch` is same page, different filter term** (see §5).

### Caching

| What | Cached? |
|---|---|
| Filtered list rows | **No** |
| Filtered count (any search / therapistSearch / status set) | **No** — live `countAllWithFilters` |
| Unfiltered total only | Yes — `admin:patients:total_count`, 60s (`AdminPatientService::TOTAL_COUNT_CACHE_KEY`) |
| Stat cards | Yes — `admin:patients:stats`, 60s |

### Related (inherits list query)

`AdminPatientsExport` → `listAllWithFilters($filters)` — same `filteredUsersQuery`. Fuzzy on `$search` will automatically apply to Excel export; no separate wire-up.

---

## 2. Admin Therapists (`/admin-dashboard/therapists`)

### Call chain

```
resources/views/filament/admin/TherapistPage/therapists.blade.php
  wire:model.live.debounce.300ms="search"
  (+ status / planId / endingWithin filters)
        ↓
App\Filament\Admin\Pages\Therapist\Therapists::getTherapistsProperty()
  → new FilterTherapistsDTO(search, status, planId, endingWithin)
  → ITherapistService::getFilteredTherapists($dto)
        ↓
App\Domains\Therapists\Services\TherapistService::getFilteredTherapists
        ↓
App\Domains\Therapists\Repositories\TherapistRepository::filterTherapists
```

**Classes (confirmed — do not assume alternate names):**

| Layer | Class |
|---|---|
| Page | `App\Filament\Admin\Pages\Therapist\Therapists` |
| DTO | `App\Domains\Therapists\DTO\FilterTherapistsDTO` |
| Service | `App\Domains\Therapists\Services\TherapistService` implements `ITherapistService` |
| Repository | `App\Domains\Therapists\Repositories\TherapistRepository` implements `ITherapistRepository` |
| Binding | `AppServiceProvider` (not a dedicated TherapistServiceProvider) |

### Current `$search` query

```php
->whereHas('user', function ($userQuery) use ($term): void {
    $userQuery->where(function ($inner) use ($term): void {
        $inner->where('first_name', 'like', '%'.$term.'%')
            ->orWhere('middle_name', 'like', '%'.$term.'%')
            ->orWhere('last_name', 'like', '%'.$term.'%')
            ->orWhere('email', 'like', '%'.$term.'%');
    });
})
```

On PostgreSQL, Eloquent `like` maps to SQL `LIKE` (**case-sensitive**), unlike Admin/Physio patient lists which force `LOWER(...)`. No phone search on this filter.

**Columns:**

| Column | Searched? |
|---|---|
| `first_name` | Yes |
| `middle_name` | Yes |
| `last_name` | Yes |
| Full-name CONCAT | **No** |
| `email` | Yes |
| `phone` | **No** |

### Combined filters

| Filter | Behavior |
|---|---|
| `status` | `active` / `suspended` on `users.is_active` |
| `planId` | `whereHas('user.subscriptions', plan_id=…)` |
| `endingWithin` | `subscription_ends_at` window (`today` / `week` / `month`) |

Pagination: `paginate(10)`, `orderBy('id', 'desc')`.

### Caching

| What | Cached? |
|---|---|
| Filtered list | **No** |
| Stat cards | Yes — `admin:therapists:stats`, 60s (`TherapistService::STATS_CACHE_KEY`) |

---

## 3. Therapist Patients list (`/physio-dashboard/patients`)

### Call chain

```
resources/views/filament/physio/pages/patients.blade.php
  wire:model.live.debounce.300ms="search"
  statusFilter pills (URL-tracked)
        ↓
App\Filament\Physio\Pages\PatientsList
  getPatientsProperty() / getTotalCountProperty()
  → effectiveSearchTerm()  // null unless trim(search) length >= 2
  → IPatientRepository::listForTherapist / countForTherapist
        ↓
App\Domains\Patients\Repositories\PatientRepository::buildFilteredPatientQuery
```

**Note:** List does **not** go through `PatientService`. The page resolves `IPatientRepository` via `app()`. `PatientSearchService` is a **different** path (Add Patient modal only).

| Layer | Class |
|---|---|
| Page | `App\Filament\Physio\Pages\PatientsList` (`slug = patients`) |
| Service | *(none for list filter)* |
| Repository | `App\Domains\Patients\Repositories\PatientRepository` implements `IPatientRepository` |
| Binding | `PatientServiceProvider` |

### Current `$search` query

Scoped to `patients.therapist_id = $therapistUserId`, `join users`, then:

| Column / expression | Searched? |
|---|---|
| `users.first_name` | Yes |
| `users.last_name` | Yes |
| `users.middle_name` | Yes |
| `CONCAT(first, ' ', last)` | Yes |
| `CONCAT(first, ' ', COALESCE(middle,''), ' ', last)` | Yes |
| `users.phone` | Yes |
| `users.email` | Yes (`COALESCE`) |

Same `LOWER(...) LIKE LOWER(?)` pattern as Admin Patients. Cursor pagination (`cursorPaginate`), `orderBy('patients.id')`.

### Combined filters

| Filter | Behavior |
|---|---|
| `status` / `$statusFilter` | `active` → has injury `status=active`; `inactive` → no such injury |
| Min length | Server guard: search ignored unless ≥ 2 characters |

### Caching

| What | Cached? |
|---|---|
| Filtered list / filtered count | **No** |
| Active/inactive **stat cards** (unfiltered by search) | Yes — Redis keys via `countActiveForTherapist` / `countInactiveForTherapist` |
| Add-modal user list | Separate — `PatientRepository::PATIENT_USER_LIST_KEY` (not list filter) |

---

## 4. Column / encryption / index notes

### Encryption

- `User` casts: only `address` → `encrypted`.
- Name fields are plaintext — safe for SQL fuzzy/`similarity`/`metaphone` column without decrypt-before-query.
- Docs (`TheraLink-DB-Reference.md`) align: identity names live on `users` as plain columns.

### Schema (local DB sample)

- `users.first_name` / `last_name`: `varchar(255) NOT NULL`
- `users.middle_name`: `varchar(255) NULL`
- Local row count at recon time: **47** users; **0** with non-empty `middle_name` (still searched on Therapists + Physio lists)

### Index recommendation (for Phase 2 review — not applied)

| Option | Pros | Cons |
|---|---|---|
| **A. GIN `gin_trgm_ops` on `first_name` + `last_name` (and optionally `middle_name`)** | Matches per-field `similarity()`; aligns with uneven column use across the three pages | CONCAT exact-tier still expression-based |
| **B. Generated stored `full_name` + one GIN** | Cleaner single-column CONCAT / similarity | Must define middle inclusion; diverges from Admin Patients (no middle today); more migration surface |

**Recon preference for Phase 2:** **Option A** — index `first_name` and `last_name` (add `middle_name` only if fuzzy tiers search it). Keep existing LOWER B-trees; they still help non-fuzzy / other queries. Avoid generated `full_name` unless review wants one similarity score over the full string.

### Phonetic column / observer / backfill naming

- No `name_metaphone` column today.
- No `UserObserver` today (existing observers are Analytics-domain only).
- Documented command `theralink:backfill-first-visit-date` / `BackfillFirstVisitDate` appears in product docs but **is not present** under `app/Console/Commands/` (only `theralink:encrypt-existing-data`, `migrate-phone-to-users`, etc.). Phase 2 should still follow the **documented** naming pattern `theralink:backfill-name-metaphone`.

---

## 5. Extra search locations (Phase 2 stop condition)

Task stop: *“Stop before committing if the recon reveals a 4th search location not mentioned above.”*

The following are **not** the three §2c wire targets. They use name substring matching and should **not** receive fuzzy wiring in Phase 2 unless explicitly expanded after review:

| Location | UX | Notes |
|---|---|---|
| `AdminPatientRepository` — `therapistSearch` branch | Admin Patients list companion filter | Same page as primary target; task says preserve combination — typically keep exact |
| `Patients::buildTherapistSuggestions` | Assign-therapist typeahead | Separate UI from list `$search` |
| `PatientSearchService` (+ Admin `searchUsersForCreate`) | Add Patient **modals** | PHP `str_contains` on first/last; phone via `userByNormalizedPhone()` |
| `PatientRepository::searchForTherapist` | Physio Appointments patient typeahead | Name LIKE + phone PHP path |
| `PatientRepository::searchDropdown` | Appears unused in app code (tests only) | — |
| `StorageRepository::listWithUsage` | Admin storage list | Name/email/phone LIKE |
| `PaymentRepository::queryAll` | Admin billing search | Therapist name CONCAT |
| `BuildsExerciseSessionUsageQuery` | Admin exercise-session usage | Therapist name columns |
| Client calendar filter in `appointments.js` | In-memory `indexOf` on loaded events | Not SQL |

**Verdict:** Extra locations exist. Phase 1 complete; **do not start Phase 2 / do not commit** until review confirms:

1. Fuzzy only on the three list `$search` name matchers, and  
2. Explicit yes/no for `therapistSearch` (same Admin Patients page).

---

## 6. Shared `NameSearchService` placement (architecture fit)

### Task proposal

`NameSearchService` + interface, bound in a ServiceProvider, injected into `AdminPatientRepository`, `TherapistRepository`, `PatientRepository`.

### Fit with current DDD

| Observation | Implication |
|---|---|
| Name columns live on `Users\Models\User` | Shared logic belongs with **Users** (or Core), not Patients-only |
| Users domain today is thin (`Support/`, `Actions/`, no repos/services provider) | New bindings likely land in **`AppServiceProvider`** (same as `ITherapistRepository`) or a new `UsersServiceProvider` |
| Repositories own SQL; services own workflows | Injecting an application “Service” into three repos is unusual here — `PatientSearchService` is consumed by pages/services, **not** repos |
| Cross-domain rule | Patients must not call Therapists services and vice versa; a **Users**-owned query helper avoids that |

### Recommendation for Phase 2 (pending approval)

1. Place shared helper under **`App\Domains\Users\`** (e.g. `Interface\Services\INameSearchService` + `Services\NameSearchService`, or a query-constraint class if reviewers prefer not to call it a Service).
2. Bind in **`AppServiceProvider`** (or new Users provider).
3. Method shape: accept Eloquent `Builder` + term + options (table alias `users.`, whether to include `middle_name`, whether email/phone stay as exact-tier OR branches) and apply the tiered WHERE — **short-circuit tiers** as specified.
4. Inject into the **three repositories** per task (acceptable as a shared *read constraint* owned by Users). Do **not** put fuzzy logic in Filament pages.
5. Keep email/phone matching as today’s non-fuzzy OR branches unless review says otherwise — task is name fuzzy only.

Tiered flow target (implementation reminder, not done):

1. Exact/prefix ILIKE (preserve current substring behavior as tier 1).  
2. Trigram `similarity > 0.3`, order by score.  
3. `name_metaphone = metaphone(?)`, trigram score as tiebreaker.  
4. Short-circuit when a tier returns results.

---

## 7. PostgreSQL / extension check (executed)

```text
Host: docker service postgres (compose files: docker-compose.yml + docker-compose.local.yml)
Command: SELECT version(); SELECT extname, extversion FROM pg_extension;

version: PostgreSQL 16.13 on x86_64-pc-linux-musl
extensions: plpgsql 1.0 only
→ CREATE EXTENSION IF NOT EXISTS pg_trgm; required in Phase 2 migration
```

PG 16 fully supports `pg_trgm` GIN indexes and `similarity()`.

---

## 8. Phase 2 readiness checklist (for reviewers)

- [ ] Approve fuzzy scope = three list `$search` name matchers only  
- [ ] Confirm `therapistSearch` stays exact  
- [ ] Confirm index choice: **per-column GIN on first/last** (recon preference) vs generated `full_name`  
- [ ] Confirm `middle_name` in fuzzy tiers for Therapists + Physio only (Admin Patients list currently omits it)  
- [ ] Confirm Users-domain `INameSearchService` + inject into three repos  
- [ ] Confirm Admin Therapists case-sensitivity: lift to same `LOWER`/`ILIKE` as patients when touching that query  
- [ ] After approval only: migration + backfill command + observer + wire + tests  

**Phase 1 complete — waiting for review before any Phase 2 code.**
)
