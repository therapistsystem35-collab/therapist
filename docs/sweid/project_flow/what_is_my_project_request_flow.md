# TheraLink request flow

How requests move through this project compared to classic university MVC (`View → Route → Controller → business logic → navigation`).

---

## The big picture: university vs TheraLink

| What you learned | What you have here |
|------------------|-------------------|
| **View** (Blade/HTML) | Still Blade — mostly under `resources/views/filament/...` |
| **Route** | Still Laravel routes, but **dashboard URLs are registered by Filament panels**, not big `routes/web.php` files |
| **Controller** | **Rare.** Only a couple of HTTP controllers. **Filament `Page` classes play the “controller” role** (they are Livewire components) |
| **Business logic in controller** | **Intended location:** `app/Domains/*/Actions` + `Services` (+ sometimes `Repositories`) |
| **Navigation** | Filament sidebar + `redirect()` / `getUrl()` between pages |

Mental model:

**University:** `View → Route → Controller → logic`

**TheraLink:** `Blade view ↔ Filament Page (Livewire) ↔ Route (auto) ↔ Action/Service ↔ Repository/Model ↔ DB`

---

## Where a request starts (entry points)

There are several front doors, not one.

### 1. Login (classic-ish, Fortify)

- **Start:** `GET/POST /login` (Fortify + `resources/views/auth/login.blade.php`)
- **End:** redirect to `/admin-dashboard` or `/physio-dashboard` via `LoginResponse`
- **No** Filament Page, **no** domain Action for login — auth is framework-level in `app/Core/Auth`

### 2. Admin panel (most admin features)

- **Start:** URL like `/admin-dashboard/therapists`
- **Registered by:** `AdminPanelProvider` → `path('admin-dashboard')` + `discoverPages(...)`
- **Middleware:** session, CSRF, `EnsureUserIsAdmin`, etc.

### 3. Physio panel (therapist workspace)

- **Start:** `/physio-dashboard/...`
- **Registered by:** `PhysioPanelProvider` → `path('physio-dashboard')`

### 4. Small JSON API (real controller)

- **Start:** `GET /physio-api/exercises` in `routes/web.php`
- **Handler:** `ExerciseLibraryJsonController` — authorize → **repository** → JSON
- Closest thing to “route → controller” in the old sense

### 5. Settings (Livewire Volt — side path)

- `routes/settings.php` uses **Volt** routes (`settings/profile`, etc.) — separate from Filament dashboards

**Root `/`** only redirects to login — there is no public marketing site.

---

## Main flow (most of the app): Filament page write

Example: **create therapist** on the admin Therapists page.

```mermaid
sequenceDiagram
    participant Browser
    participant Blade
    participant Page as Filament Page (Livewire)
    participant Action as Domain Action
    participant Service as Domain Service
    participant Repo as Repository
    participant DB

    Browser->>Blade: Click submit (wire:submit)
    Blade->>Page: Livewire HTTP request
    Page->>Page: validate(), authorize (sometimes)
    Page->>Page: Build DTO from form data
    Page->>Action: execute(DTO)
    Action->>Service: createTherapist(...)
    Service->>Repo: create profile / queries
    Service->>DB: transaction (User, Subscription, etc.)
    DB-->>Service: models
    Service-->>Action: result
    Action-->>Page: TherapistProfile
    Page->>Browser: Notification + dispatch close modal + re-render list
```

### Concrete code path

1. **View:** `resources/views/filament/admin/TherapistPage/...` — form calls `wire:submit="submitNewTherapist"`
2. **“Controller”:** `app/Filament/Admin/Pages/Therapist/Therapists.php` — validates, maps DTO, calls action, shows Filament notification
3. **Action:** `CreateTherapistAction::execute(CreateTherapistDTO)`
4. **Service:** `TherapistService::createTherapist()` — transaction, rules, multiple models
5. **Repository:** `ITherapistRepository` for therapist-specific persistence
6. **End:** Livewire re-renders the page; list comes from `getTherapistsProperty()` → `ITherapistService::getFilteredTherapists()`

**Read flow (list/detail):** same Page class, but often **Service or Repository directly** in a computed property (`getTherapistsProperty`), not always an Action.

---

## What each layer is for

| Piece | Folder | Role |
|-------|--------|------|
| **Filament** | `app/Filament/`, panel providers | UI shell: nav, layout, auth to panel, discovers pages |
| **Livewire** | Built into every Filament `Page` | Stateful UI: `$createData`, `wire:model`, `wire:submit` without full page reload |
| **Blade** | `resources/views/filament/...` | HTML + Alpine for modals (on newer screens) |
| **Page (presentation)** | `app/Filament/.../Pages/` | HTTP/Livewire entry: validation, policies, DTO mapping, notifications — **should stay thin** |
| **DTO** | `app/Domains/*/DTO/` | Typed input for a use case |
| **Action** | `app/Domains/*/Actions/` | One use case: `execute()` — entry for writes |
| **Service** | `app/Domains/*/Services/` | Orchestration, transactions, multi-step domain work |
| **Repository** | `app/Domains/*/Repositories/` | Query/persist abstraction (bound in `AppServiceProvider`) |
| **Model** | `app/Domains/*/Models/` | Eloquent: relations, casts, scopes — **no business rules** (goal) |
| **Policy** | `app/Domains/*/Policies/` | `authorize()` who can do what |
| **Events/Listeners** | Some domains (e.g. Exercises, Subscriptions) | Side effects (audit logs, etc.) — **not used everywhere yet** |
| **Route** | Filament auto + tiny `routes/web.php` | Maps URL → Livewire component or controller |
| **Controller** | `app/Http/Controllers/` | Almost unused except JSON helper |

**Note:** Filament **Action** (e.g. header button `Action::make('createPatient')`) is **not** your domain `CreatePatientAction` — it is Filament’s UI button API. Same word, different things.

---

## Layer diagram (intended architecture)

```
┌─────────────────────────────────────────────────────────┐
│  PRESENTATION                                           │
│  Filament Page (Livewire) + Blade + Alpine (modals)     │
│  - validation, authorize, wire:submit, notifications    │
└───────────────────────────┬─────────────────────────────┘
                            │ DTO
┌───────────────────────────▼─────────────────────────────┐
│  APPLICATION                                            │
│  Actions (use cases)  →  Services (orchestration)       │
└───────────────────────────┬─────────────────────────────┘
                            │
┌───────────────────────────▼─────────────────────────────┐
│  INFRASTRUCTURE / PERSISTENCE                           │
│  Repositories  →  Eloquent Models  →  database          │
└─────────────────────────────────────────────────────────┘
```

**Cross-cutting (wrap the whole stack):**

- **Policies** before sensitive operations
- **Global exception reporter** in `bootstrap/app.php` → `system_errors` table
- **Encrypted IDs** in URLs (`EncryptedId`) for patients, etc.

---

## Is it consistent?

**Mostly yes on the happy path for writes**, with real gaps.

### What is consistent

- Domain code lives under **`app/Domains/{Name}/`** (Patients, Therapists, Exercises, …).
- Filament pages **inject Actions/Services** in `boot()` or `app(...)`.
- **Writes** often go: Page → DTO → `*Action::execute()` → Service/Repository.
- **Interfaces + bindings** in `AppServiceProvider` for repositories/services.
- **Policies** on patient/exercise/etc. access (`authorize`, `Gate::authorize`).
- **Tests** hit the same stack via `Livewire::test(SomePage::class)`.

### Where it is not fully consistent

1. **Actions are not always the brain**
   - `CreateTherapistAction` → delegates to **Service** (thin wrapper).
   - `CreateExerciseAction` → talks to **Repository directly**, fires event — **no Service**.

2. **Repositories are not used for everything**
   - `TherapistService` still does `User::create()` and `Subscription::create()` inline instead of only repositories.

3. **Presentation layer still has logic** (rules say avoid this)
   - `PatientsList::phoneExistsForTherapist()` runs `DB::table` + `Patient::query()` in the Page.
   - `Therapists::getSelectableSubscriptionPlansProperty()` uses `SubscriptionPlanModel::query()` in the Page.

4. **UI patterns differ**
   - Therapists: Alpine `createModalOpen` + `close-create-therapist-modal` (target pattern in workspace rules).
   - Patients list: older `$showAddPatientModal` + `wire:click` style.

5. **Events** exist for Exercises/Subscription plans, but many other domains do not fire domain events yet.

6. **Almost no classic controllers** — by design for Filament; only JSON endpoint breaks the mold in a clean way.

7. **Filament Resources** are barely used; most CRUD is **custom Pages + Blade**, not Resource tables.

**Summary:** architecture direction is consistent; strict DDD purity is not 100% everywhere.

---

## Where things end

| Operation | Typical “end” |
|-----------|----------------|
| **Create/update/delete** | DB commit in Service/Repository/Action; Filament notification; modal close event; Livewire refresh |
| **List/search** | Paginator/collection returned to Blade; no redirect |
| **Create patient** | Same + **`redirect()` to PatientProfile** URL with encrypted `patient_id` |
| **Login** | HTTP redirect to dashboard |
| **Unhandled exception** | Laravel error response + row in **`system_errors`** (global handler) |
| **JSON exercises** | `JsonResponse` — no Blade |

---

## How to trace a feature day to day

1. **Which panel?** Admin (`/admin-dashboard`) or Physio (`/physio-dashboard`).
2. **Which Filament Page?** `app/Filament/.../Pages/...`.
3. **Which Blade?** `resources/views/filament/...`.
4. **On submit, which Livewire method?** Search `wire:submit` or `wire:click` in that Blade.
5. **Does it call an Action?** Jump to `app/Domains/.../Actions/`.
6. **Action → Service or Repository?** Then models/DB.

**University “controller” ≈ Filament `Page` method** (for UI).

**University “business logic” ≈ `Action` + `Service`** (not the Blade, not Alpine).

---

## Short mental model

```
URL
 → Laravel route (Filament registers it)
 → Middleware (auth, role)
 → Filament Page [Livewire component]  ← presentation / “controller”
 → validate + Policy
 → Domain Action
 → Service and/or Repository
 → Models / DB
 → back to Page → Blade re-render + toast
```

---

## Key file references

| Concern | Location |
|---------|----------|
| Route bootstrap | `bootstrap/app.php` |
| Web routes (minimal) | `routes/web.php` |
| Admin panel registration | `app/Providers/Filament/AdminPanelProvider.php` |
| Physio panel registration | `app/Providers/Filament/PhysioPanelProvider.php` |
| Repository/service bindings | `app/Providers/AppServiceProvider.php` |
| Login redirect | `app/Core/Auth/Responses/LoginResponse.php` |
| Example write flow | `app/Filament/Admin/Pages/Therapist/Therapists.php` |
| Example domain action | `app/Domains/Therapists/Actions/CreateTherapistAction.php` |
| Example JSON controller | `app/Http/Controllers/Physio/ExerciseLibraryJsonController.php` |
| Global error persistence | `bootstrap/app.php` + `app/Core/ExceptionHandling/SystemErrorReporter.php` |
