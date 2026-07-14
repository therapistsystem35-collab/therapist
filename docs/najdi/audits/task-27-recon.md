# Task 27 Recon — Physio Exercise JSON Endpoints & Rate Limiting

**Scope:** Exercise library JSON/data endpoints in TheraLink; current throttling/rate-limit status; caching; test coverage.  
**Date:** 2026-07-14  
**Mode:** Read-only recon (facts only, no fix recommendations).

---

## Summary

| Item | Finding |
|---|---|
| **Dedicated JSON route** | **One:** `GET /physio-api/exercises` (`physio.api.exercises`) |
| **`routes/api.php`** | **Does not exist** — no Laravel default API throttle group applies |
| **Route middleware** | `web`, `auth`, `EnsureUserIsPhysioTherapist` — **no `throttle:` middleware** |
| **Public exposure** | **Not public** — session auth + physio therapist role required |
| **Response shape** | Paginated, filterable JSON: `{ data, meta, stats }` |
| **Query cost** | **DB on every call** — paginated SELECT + COUNT + 5 aggregate COUNT queries for stats; **no exercise-domain caching** |
| **Primary consumer** | Alpine.js `physioExercisesPage()` in `public/js/filament/filament/exercises.js` via `fetch()` from Physio Exercises page |
| **Admin library pagination** | **No dedicated JSON route** — `fetchLibraryPage()` Livewire method on Admin Exercises page via `POST /livewire/update` |
| **Session exercise picker** | **Not JSON** — `PatientSessionDetail::availableExercisesForSelect()` loads full list via `allOrderedByName()` on page render |
| **Patient panel** | **No exercise library JSON endpoint** — exercises shown via eager-loaded session relations on `CaseDetail` |
| **Livewire `/livewire/update`** | Uses `web` middleware only — **no throttle**; reachable with valid session + CSRF |
| **Caching mitigation** | **None** for exercise library queries; default cache store is `database` but unused in Exercises domain |
| **Throttling tests** | **None** for exercise endpoints; existing throttle tests cover login/password-reset only |

---

## 1. Route Search Results

### Searched locations

| Location | Result |
|---|---|
| `routes/web.php` | `GET /physio-api/exercises` → `ExerciseLibraryJsonController` |
| `routes/api.php` | **File does not exist** |
| `routes/physio.php` | Referenced in `bootstrap/app.php:18-20` but **file does not exist** |
| `routes/console.php`, `routes/settings.php` | No exercise routes |
| `app/Http/Controllers/` | Only `Physio/ExerciseLibraryJsonController.php` returns exercise JSON |
| `app/Filament/Physio/` | Exercises pages use JSON endpoint (Physio) or Livewire methods (session picker) |
| `app/Filament/Admin/Pages/Exercises.php` | `fetchLibraryPage()` — Livewire-backed pagination, not HTTP JSON route |
| `app/Filament/Patient/` | No exercise library JSON route |
| `app/Livewire/` | No standalone exercise Livewire components (Filament Pages used instead) |
| `config/livewire.php` | No rate-limit configuration |
| `bootstrap/app.php` | No global throttle on `web` group |
| `app/Providers/FortifyServiceProvider.php` | Rate limiters defined for `login` and `two-factor` only |

---

## 2. Endpoint Inventory

### 2.1 Dedicated JSON route — Physio exercise library

| Field | Value |
|---|---|
| **Path** | `GET /physio-api/exercises` |
| **Route name** | `physio.api.exercises` |
| **Handler** | `app/Http/Controllers/Physio/ExerciseLibraryJsonController.php` (`__invoke`) |
| **Registration** | `routes/web.php:53-57` |

**Middleware stack (in order):**

1. **`web` group** (Laravel default + app append):
   - `EncryptCookies`
   - `AddQueuedCookiesToResponse`
   - `StartSession`
   - `ShareErrorsFromSession`
   - `ValidateCsrfToken` (GET exempt from CSRF verification)
   - `SubstituteBindings`
   - `AuthenticateSession` (if enabled)
   - `AssignCspNonce` (appended)
   - `ApplyContentSecurityPolicy` (appended)
   - `PreventSensitiveResponseCaching` (appended)
   - `RejectSoftDeletedAuthenticatedUser` (appended)
   - `RejectExpiredTherapistSubscription` (appended)
2. **`auth`** — requires authenticated `web` guard session
3. **`EnsureUserIsPhysioTherapist`** — `app/Core/Auth/Middleware/EnsureUserIsPhysioTherapist.php`

**Authorization inside controller:**

- `Gate::authorize('viewAny', Exercise::class)` — `ExercisePolicy::viewAny()` allows physio therapists **or** admins, but admins are blocked earlier by `EnsureUserIsPhysioTherapist` (403). Test confirms: `tests/Feature/Filament/Physio/ExercisesPageTest.php:574-578`.

**Throttle status:** **None.** No `throttle:` middleware on route or `web` group. Not registered under `api` middleware (which would include `throttle:api` when configured).

**Auth requirement:** **Authenticated physio therapist session.** Not a public/token API. Unauthenticated requests hit `auth` middleware (redirect to `/login` for web requests; no dedicated unauthenticated test for this route).

**Query parameters (all optional):**

| Param | Default | Notes |
|---|---|---|
| `page` | `1` | Min 1 |
| `per_page` | `36` (`ExerciseLibraryQueryData::DEFAULT_PER_PAGE`) | Clamped 1–100 |
| `q` | `''` | ILIKE search on name, desc, equipment, body_area, target_munscle |
| `body_area` | `''` | Exact match |
| `difficulty` | `''` | Maps to `difficulety_klevel` column |
| `library_source` | `all` | `all` \| `default` \| `mine` |
| `active_status` | `all` | `all` \| `active` \| `inactive` |

**Response:**

```json
{
  "data": [ /* ExerciseLibraryRowPresenter::toPhysioLibraryArray rows */ ],
  "meta": { "current_page", "last_page", "per_page", "total", "has_more" },
  "stats": { "total", "defaultLibrary", "myCustom", "myActive", "myInactive" }
}
```

**Data scope:** Therapist-scoped via `ExerciseRepository::paginateForPhysioTherapist()` — active default library exercises **or** therapist-owned custom exercises (`physioLibraryBaseQuery`).

**Query cost (per request, no cache):**

- `paginateForPhysioTherapist()` — paginated SELECT + total COUNT (2 queries)
- `physioLibraryStats()` — 5 separate COUNT queries on cloned base builder
- **Total: ~7 DB queries per JSON call**

**Consumer:**

- `resources/views/filament/physio/pages/exercises.blade.php:12` sets `libraryJsonUrl: route('physio.api.exercises')`
- `public/js/filament/filament/exercises.js` — `refreshLibraryFromJson()` uses `fetch()` with `credentials: 'same-origin'`, optional `X-CSRF-TOKEN`, `Accept: application/json`
- Filter changes debounced **50 ms client-side** (`scheduleLibraryRefetch`) — not server rate limiting
- Physio Exercise Details page (`exercise-details.blade.php`) does **not** set `libraryJsonUrl`; no JSON refetch on that page

**Initial page load:** `app/Filament/Physio/Pages/Exercises.php::mount()` runs the same repository pagination + stats before Alpine takes over.

---

### 2.2 Livewire-backed library pagination — Admin Exercises

| Field | Value |
|---|---|
| **HTTP surface** | `POST /livewire/update` (Livewire default update route) |
| **Component** | `App\Filament\Admin\Pages\Exercises` |
| **Method** | `fetchLibraryPage(array $filters, IExerciseRepository $exerciseRepository): array` |
| **Panel URL** | `GET /admin-dashboard/exercises` |
| **Route registration** | Livewire: `vendor/livewire/livewire/src/Mechanisms/HandleRequests/HandleRequests.php:22-24` — `Route::post('/livewire/update', ...)->middleware('web')` |

**Middleware stack for `/livewire/update`:**

- Same **`web` group** as above (including appended middleware)
- **No `auth` middleware on the Livewire route itself**
- Auth enforced by Filament panel when invoking component methods (session must be valid; component checks `auth()->user()?->isAdmin()` and `Gate::authorize('viewAny', Exercise::class)`)

**Throttle status:** **None** on `/livewire/update` or in `config/livewire.php`.

**Reachability via direct `livewire/update` calls:** **Yes**, in principle — any authenticated session that can resolve the component snapshot can invoke public methods. Admin `fetchLibraryPage` requires admin session + policy. CSRF token required (POST + `web` middleware).

**Response:** Livewire JSON payload (not a standalone REST endpoint) containing:

```php
[
    'exercises' => /* paginated admin rows */,
    'stats' => /* adminLibraryStats */,
    'meta' => /* pagination meta */,
    'filterOptions' => /* body_areas, difficulties, target_muscles */,
    'append' => bool,
]
```

**Query cost:** `paginateForAdminCardList()` (with `withCount('images')`, eager `createrUser`) + `adminLibraryStats()` (5 COUNT queries). **No caching.**

**Consumer:** `public/js/filament/admin/admin-exercises-list.js` — `$wire.fetchLibraryPage(...)`.

---

### 2.3 Livewire-backed exercise mutations — Physio Exercises page

| Field | Value |
|---|---|
| **HTTP surface** | `POST /livewire/update` |
| **Component** | `App\Filament\Physio\Pages\Exercises` |
| **Methods returning exercise row JSON** | `createExercise(array $payload): array`, `updateExercise(int $id, array $payload): array` |
| **Panel URL** | `GET /physio-dashboard/exercises` |

**Throttle status:** **None.**

**Note:** These return single exercise rows after writes; they are not library-list endpoints but are reachable via the same unthrottled Livewire channel.

---

### 2.4 Session exercise picker — Physio Patient Session Detail (not JSON)

| Field | Value |
|---|---|
| **Panel URL** | `GET /physio-dashboard/patients/session` (encrypted query params) |
| **Component** | `App\Filament\Physio\Patients\Pages\PatientSessionDetail` |
| **Data method** | `availableExercisesForSelect(?int $keepExerciseId = null): Collection` |
| **Repository call** | `IExerciseRepository::allOrderedByName()` — **full table SELECT**, ordered by name |
| **Scoping** | **Not therapist-scoped** at repository level; filters out already-assigned session exercises only |
| **Delivery** | Rendered into Blade `<select>` options on Livewire re-render (`detail.blade.php`, `add-session-exercise-modal.blade.php`) |
| **JSON endpoint** | **None** |
| **Throttle** | **None** (Filament panel + Livewire `web` stack) |

`listForPhysioTherapistOrderedByName()` exists in the repository interface/implementation but is **not called** from application code (only unit tests/docs reference it).

---

### 2.5 Patient panel — exercise data (not library JSON)

| Field | Value |
|---|---|
| **Component** | `App\Filament\Patient\Pages\CaseDetail` |
| **Loading** | Eager-loads `workoutSessions.sessionExercises.exercise` — session-assigned exercises only |
| **Exercise library JSON** | **None** |
| **Throttle** | **None** on panel routes |

---

## 3. Exposure & Rate-Limit Implications

### 3.1 True public API vs session-backed endpoints

| Surface | Public? | Mechanism |
|---|---|---|
| `GET /physio-api/exercises` | **No** | Session cookie + `auth` + physio role middleware |
| `POST /livewire/update` (library fetch) | **No** | Session cookie + CSRF + Filament panel auth checks in component |
| Session picker (Blade) | **No** | Filament physio panel auth middleware |

There is **no** Sanctum/token-based public exercise API. The physio JSON route is a **session-authenticated adjunct** to the Physio panel, not an external API.

### 3.2 Laravel default API throttle

- `routes/api.php` **does not exist**
- `bootstrap/app.php` registers only `web`, `console`, and `health: '/up'`
- Laravel's `api` middleware group includes `throttle:api` when API routes are used — **not applicable** to `/physio-api/exercises` (registered under `web`)

### 3.3 Livewire `/livewire/update` inheritance

- Livewire registers `POST /livewire/update` with **`middleware('web')` only**
- Inherits full `web` stack including appended middleware (`PreventSensitiveResponseCaching` treats `livewire/update` as sensitive — `app/Http/Middleware/PreventSensitiveResponseCaching.php:35`)
- **Does not inherit** Filament panel middleware (`EnsureUserIsPhysioTherapist`, `EnsureUserIsAdmin`) — those apply to panel page routes, not globally to Livewire
- Component-level `abort_unless()` / `Gate::authorize()` enforce role checks inside methods
- **`config/livewire.php` has no throttle settings**

### 3.4 Application-wide rate limiters (none for exercises)

Registered in `app/Providers/FortifyServiceProvider.php`:

- `login` — IP + credential-key limits
- `two-factor` — 5/minute

Other `RateLimiter` usage (password reset, OTP, uploads, password change) — **none** reference exercises or `/physio-api/*`.

---

## 4. Caching

| Area | Finding |
|---|---|
| **Exercise repository** | No `Cache::` / `cache()` calls in `app/Domains/Exercises/` |
| **ExerciseLibraryJsonController** | Direct repository calls every request |
| **Filament Exercises pages** | Direct repository calls on mount / Livewire method invocation |
| **Default cache store** | `config/cache.php` — `env('CACHE_STORE', 'database')`; Redis configured as optional store but **unused for exercise library** |
| **HTTP caching** | `PreventSensitiveResponseCaching` sets `Cache-Control: no-store` on `physio-api/*` and `livewire/update` |
| **Client debounce** | 50 ms filter debounce in `exercises.js` — reduces rapid client firing only |

Caching is **not** a substitute for server-side rate limiting on these endpoints (and no response caching exists anyway).

---

## 5. Test Coverage

### Tests touching exercise JSON / library loading

| Test file | Coverage |
|---|---|
| `tests/Feature/Filament/Physio/ExercisesPageTest.php` | JSON scoping, pagination, admin forbidden, Livewire CRUD — **no throttle/429 tests** |
| `tests/Feature/Security/PreventSensitiveResponseCachingTest.php:81-90` | Asserts no-store headers on authenticated `physio.api.exercises` |
| `tests/Feature/Filament/Admin/AdminExercisesPageTest.php:286+` | `fetchLibraryPage` pagination via Livewire — **no throttle tests** |
| `tests/Unit/Domains/Exercises/Repositories/ExerciseRepositoryTest.php` | Repository scoping logic |

### Throttle tests in codebase (unrelated to exercises)

- `tests/Feature/Auth/LoginLockoutTest.php`
- `tests/Feature/Auth/PasswordResetTest.php`
- `tests/Feature/Auth/PasswordResetOtpResendTest.php`
- `tests/Feature/Filament/Physio/SettingsPageTest.php` (password change rate limit)

**No test** asserts 429 / `Retry-After` / repeated-hit behavior for `/physio-api/exercises` or exercise-related Livewire methods.

---

## 6. Prior Audit Cross-Reference

`docs/[05] Najdi/audits/security-recon-report.md` (lines 264-271) previously noted:

> **Rate limit:** Relies on session auth; no dedicated API limiter

This recon confirms that finding for the current codebase state.

---

## 7. File Reference Index

| Purpose | Path |
|---|---|
| Route definition | `routes/web.php:53-57` |
| JSON controller | `app/Http/Controllers/Physio/ExerciseLibraryJsonController.php` |
| Repository / queries | `app/Domains/Exercises/Repositories/ExerciseRepository.php` |
| Query DTO | `app/Domains/Exercises/DTO/ExerciseLibraryQueryData.php` |
| Policy | `app/Domains/Exercises/Policies/ExercisePolicy.php` |
| Physio middleware | `app/Core/Auth/Middleware/EnsureUserIsPhysioTherapist.php` |
| Physio Exercises page | `app/Filament/Physio/Pages/Exercises.php` |
| Admin library Livewire | `app/Filament/Admin/Pages/Exercises.php` (`fetchLibraryPage`) |
| Session picker | `app/Filament/Physio/Patients/Pages/PatientSessionDetail.php` |
| Alpine JSON client | `public/js/filament/filament/exercises.js` |
| Admin Alpine client | `public/js/filament/admin/admin-exercises-list.js` |
| Blade JSON URL wiring | `resources/views/filament/physio/pages/exercises.blade.php:12` |
| Web middleware config | `bootstrap/app.php:34-40` |
| Livewire update route | `vendor/livewire/livewire/src/Mechanisms/HandleRequests/HandleRequests.php:22-24` |
| No-store middleware | `app/Http/Middleware/PreventSensitiveResponseCaching.php` |

---

---

*End of Task 27 recon. No fix recommendations — facts only.*
