# Real flow example + Alpine.js

A **live, file-by-file walkthrough** using code that exists in this repo—not theory.

See also: [what_is_my_project_request_flow.md](./what_is_my_project_request_flow.md) for the overall architecture.

---

## Real example: “Add therapist” (Admin Therapists)

| Item | Value |
|------|--------|
| **URL** | `/admin-dashboard/therapists` |
| **Page class (Livewire “controller”)** | `app/Filament/Admin/Pages/Therapist/Therapists.php` |
| **Blade** | `resources/views/filament/admin/TherapistPage/therapists.blade.php` + `AddTherapist.blade.php` |

**Note:** Admin **Patients** (`resources/views/filament/admin/pages/patients.blade.php`) is mostly **static mock UI**—no `wire:`, no Actions. It is **not** a good flow example. **Therapists** is the reference implementation.

---

### Step 0 — Page load (read flow)

1. Browser hits `/admin-dashboard/therapists`.
2. Filament registers that route from `AdminPanelProvider` → discovers `Therapists` page.
3. Middleware: logged in + admin (`EnsureUserIsAdmin`).
4. Livewire renders `therapists.blade.php`.
5. Table data: Blade uses `$this->therapists` → PHP computed property `getTherapistsProperty()`:

```php
// app/Filament/Admin/Pages/Therapist/Therapists.php
public function getTherapistsProperty(): LengthAwarePaginator
{
    $dto = new FilterTherapistsDTO(/* search, status, planId */);
    return $this->therapistService->getFilteredTherapists($dto);
}
```

6. **Service** → `TherapistRepository::filterTherapists()` → **DB** → rows back to Blade.

**Search/filter:** typing in search uses `wire:model.live.debounce.300ms="search"` — small Livewire round-trip, **no full page reload**, **no Action** (just re-query the list).

---

### Step 1 — Open modal (Alpine only, instant)

User clicks **“Add therapist”**:

```blade
{{-- resources/views/filament/admin/TherapistPage/therapists.blade.php --}}
<button
    type="button"
    x-on:click="createModalOpen = true; $dispatch('reset-therapist-create-client-errors')"
>
    Add therapist
</button>
```

- `createModalOpen` lives in Alpine `x-data` on the page shell (lines 7–39 of `therapists.blade.php`).
- Modal overlay uses `x-bind:class="{ 'is-open': createModalOpen }"` via `<x-form-modal alpine-show="createModalOpen">`.
- **No PHP call yet** — modal shows in the browser immediately.

This matches the workspace rule: **Alpine = show/hide only** for modals.

---

### Step 2 — User fills form (Livewire + Alpine + JS)

Inside `AddTherapist.blade.php`:

| Layer | Role |
|-------|------|
| **Livewire** | Server state: `wire:model="createData.email"`, etc. |
| **Alpine** | Form component: `x-data="therapistCreateFormValidator()"` — client validation, password toggle, submit disabled state |
| **HTML5** | `required`, `minlength`, `type="email"`, etc. |

Example — password toggle (pure Alpine, no server):

```blade
<button type="button" x-on:click="showPassword = ! showPassword">
```

---

### Step 3 — Click “Create therapist” (browser → server)

```blade
{{-- AddTherapist.blade.php --}}
<button type="button" x-on:click="submitCreate()">Create therapist</button>
```

`submitCreate()` in `public/js/filament/Therapist/therapist-create-form.js`:

```javascript
async submitCreate() {
    // client validateAll(data) first — blocks bad submit
    await this.$wire.submitNewTherapist(data);
}
```

`$wire` = call the Livewire method on `Therapists.php` over HTTP (AJAX-style).

---

### Step 4 — PHP page method (presentation layer)

```php
// app/Filament/Admin/Pages/Therapist/Therapists.php
public function submitNewTherapist(array $data): void
{
    $this->createData = $data;

    $validator = Validator::make(['createData' => $this->createData], $this->rules(), $this->messages());

    if ($validator->fails()) {
        $this->notifyCreateTherapistFailed($validator->errors()->first());
        $this->closeCreateTherapistModal(); // dispatch event
        return;
    }

    try {
        $dto = CreateTherapistDTO::fromArray($this->createData);
        $this->createAction->execute($dto);
    } catch (Throwable $throwable) {
        $this->notifyCreateTherapistFailed('...');
        $this->closeCreateTherapistModal();
        throw $throwable;
    }

    $this->resetPage();
    Notification::make()->title('Therapist created successfully')->success()->send();
    $this->closeCreateTherapistModal();
}

private function closeCreateTherapistModal(): void
{
    $this->dispatch('close-create-therapist-modal');
}
```

---

### Step 5 — Domain layers

| Layer | File | What happens |
|--------|------|----------------|
| **DTO** | `app/Domains/Therapists/DTO/CreateTherapistDTO.php` | Typed payload from `$createData` |
| **Action** | `app/Domains/Therapists/Actions/CreateTherapistAction.php` | `execute($dto)` — use case entry |
| **Service** | `app/Domains/Therapists/Services/TherapistService.php` | DB transaction: `User::create`, repo creates profile, `Subscription::create` |
| **Repository** | `app/Domains/Therapists/Repositories/TherapistRepository.php` | `create()` saves `TherapistProfile` |
| **DB** | `users`, `therapist_profiles`, `subscriptions` | Persisted |

```php
// CreateTherapistAction.php
public function execute(CreateTherapistDTO $dto): TherapistProfile
{
    return $this->therapistService->createTherapist($dto);
}
```

---

### Step 6 — Back to browser (end)

1. Livewire response updates the page (table refreshes via `resetPage()`).
2. Filament shows success notification.
3. Alpine hears `close-create-therapist-modal`:

```blade
{{-- therapists.blade.php --}}
x-on:close-create-therapist-modal.window="createModalOpen = false; $wire.resetCreateForm()"
```

4. Modal closes, form cleared — **done**.

### Flow diagram (Add therapist)

```mermaid
flowchart LR
    A[Click Add] --> B[Alpine: modal open]
    B --> C[Fill form: wire:model + Alpine validator]
    C --> D[submitCreate JS]
    D --> E["$wire.submitNewTherapist"]
    E --> F[Therapists.php validate]
    F --> G[CreateTherapistAction]
    G --> H[TherapistService + Repository]
    H --> I[DB]
    I --> J[Notification + dispatch close event]
    J --> K[Alpine closes modal]
```

---

## Contrast: Physio “Add patient” (same domain idea, different UI)

| Item | Value |
|------|--------|
| **URL** | `/physio-dashboard/patients` |
| **Page** | `app/Filament/Physio/Pages/PatientsList.php` |
| **Blade** | `resources/views/filament/physio/pages/patients.blade.php` |

| Therapists (target pattern) | Patients list (older pattern) |
|-----------------------------|-------------------------------|
| Alpine `createModalOpen` | PHP `$showAddPatientModal` + `@if ($showAddPatientModal)` |
| Open = instant in browser | Open = `wire:click` → server sets flag → re-render |
| Close via `dispatch('close-...')` | `closeAddPatientModal()` on Page |

**Submit** still hits domain code:

```php
// PatientsList.php
$patient = app(CreatePatientAction::class)->execute($data);
$this->closeAddPatientModal();
Notification::make()->title('Patient created')->success()->send();
$this->redirect(PatientProfile::getUrl(['patient_id' => EncryptedId::encode(...)], panel: 'physio'));
```

Same **Action → Service → DB**; different **modal UX** (Alpine vs Livewire boolean).

---

## Third real example: JSON API (classic route → controller)

| Item | Value |
|------|--------|
| **URL** | `GET /physio-api/exercises` |
| **Route** | `routes/web.php` |
| **Handler** | `app/Http/Controllers/Physio/ExerciseLibraryJsonController.php` |

```php
public function __invoke(IExerciseRepository $exerciseRepository): JsonResponse
{
    Gate::authorize('viewAny', Exercise::class);
    $rows = $exerciseRepository->listForPhysioTherapistOrderedByName($therapistUserId)
        ->map(/* presenter */)
        ->values()
        ->all();
    return response()->json($rows);
}
```

No Blade, no Livewire — **closest to university MVC** in this app.

---

## What is Alpine.js?

**Alpine** is a small JavaScript library (bundled with Livewire/Filament). Behavior lives **in HTML** via attributes:

| Attribute | Meaning |
|-----------|---------|
| `x-data="{ open: false }"` | Local JS state for that element subtree |
| `x-on:click="open = true"` | Click handler |
| `x-show="open"` | Show/hide DOM |
| `x-bind:class="{ 'active': open }"` | Dynamic CSS classes |
| `x-effect="..."` | Run when reactive state changes |
| `x-cloak` | Hide until Alpine initializes (avoid flash) |
| `$wire` | Bridge to Livewire — call PHP methods from JS |
| `$dispatch('event-name')` | Browser custom event (listen with `x-on:foo.window`) |

Think: **lightweight interactivity in the browser** without a separate React/Vue SPA.

---

## When Alpine is used in this project

### Use Alpine for (fast, no server round-trip)

1. **Open/close modals** — `createModalOpen = true` on Therapists page.
2. **Confirm dialogs** — delete therapist modal state in `x-data` on `therapists.blade.php`.
3. **Small UI** — password visibility, disabled submit while `submitting`.
4. **Listen for Livewire events** — `x-on:close-create-therapist-modal.window="..."`.
5. **Lock body scroll** — `x-effect="document.body.style.overflow = ..."`.

Shared modal shell: `resources/views/components/form-modal.blade.php`:

```blade
x-bind:class="{ 'is-open': {{ $alpineShow }} }"
x-on:click.self="... close + $wire.resetCreateForm() ..."
x-on:keydown.escape.window="..."
```

Other Filament blades using Alpine heavily: admin exercises, plan-details, physio exercise modals, case detail, documents, etc. (grep `x-data` under `resources/views/filament/`).

### Use Livewire (`wire:*`) for (needs server)

1. **Form fields synced to PHP** — `wire:model`, `wire:model.live`, `wire:model.blur`.
2. **Submit / business calls** — `$wire.submitNewTherapist()`, `wire:submit="createPatient"`.
3. **Pagination, filters** — `wire:model.live="search"`.
4. **Loading overlays** — `wire:loading wire:target="search,..."`.

### Use plain JS files for (complex client rules)

- `public/js/filament/Therapist/therapist-create-form.js` — `validateAll()` before `$wire` call.
- Similar patterns under `public/js/filament/` for other entities.

### Do **not** use Alpine for

- Creating/updating records in the database.
- Authorization (use Policies / `authorize()` in PHP).
- Authoritative validation rules (PHP `rules()` / `Validator` wins).

---

## Who does what? (“Add therapist” summary)

| Task | Technology |
|------|------------|
| Route + auth | Laravel + Filament `AdminPanelProvider` |
| Page / list / submit method | Livewire — `Therapists` Page |
| Modal open/close | **Alpine** (`createModalOpen`) |
| Form values on server | **Livewire** `wire:model` on `createData.*` |
| Instant client validation | **Alpine + JS** (`therapistCreateFormValidator`) |
| Authoritative validation | **PHP** in `submitNewTherapist()` |
| Business write | **Action → Service → Repository** |
| Toast + close modal event | **PHP** `Notification` + `dispatch('close-create-therapist-modal')` |
| Reset form on close | Alpine calls **`$wire.resetCreateForm()`** |

---

## Quick mental rules

- **Alpine** = make the UI feel instant in the browser (modals, toggles, listen for events).
- **Livewire** = talk to PHP without hand-writing `fetch()`.
- **Action / Service / Repository** = real business logic and database.

**University “controller”** ≈ Filament `Page` method (e.g. `submitNewTherapist`).

**University “business logic”** ≈ `CreateTherapistAction` + `TherapistService` (not Blade, not Alpine).

---

## Key files for this example

| Purpose | Path |
|---------|------|
| Page (Livewire) | `app/Filament/Admin/Pages/Therapist/Therapists.php` |
| List + Alpine shell | `resources/views/filament/admin/TherapistPage/therapists.blade.php` |
| Create modal form | `resources/views/filament/admin/TherapistPage/AddTherapist.blade.php` |
| Modal component | `resources/views/components/form-modal.blade.php` |
| Client validator JS | `public/js/filament/Therapist/therapist-create-form.js` |
| Modal CSS | `public/css/filament/form-modal.css` |
| Create action | `app/Domains/Therapists/Actions/CreateTherapistAction.php` |
| Service | `app/Domains/Therapists/Services/TherapistService.php` |
| Repository | `app/Domains/Therapists/Repositories/TherapistRepository.php` |
| Panel registration | `app/Providers/Filament/AdminPanelProvider.php` |
