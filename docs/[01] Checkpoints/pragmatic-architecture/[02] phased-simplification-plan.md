# Phased Simplification Plan (Option B — Pragmatic Architecture)

**Date:** 2026-09-12  
**Target:** Safe, step-by-step transition from Strict DDD to Pragmatic Laravel Architecture  
**Location:** `docs/[01] Checkpoints/pragmatic-architecture/`  

---

## 1. Roadmap Overview

| Phase | Scope | Primary Actions | Risk Level |
| :--- | :--- | :--- | :--- |
| **Phase 1** | **Model Accessors & Presenter Bridges** | Add pure in-memory accessors (`full_name`, `age`, `initials`) back to `User`, `Patient`, `TherapistProfile`. Presenters become thin bridges. | **Very Low** (Non-breaking) |
| **Phase 2** | **Project Rules & Architecture Guard Update** | Update `.cursor/rules/theralink-ddd-laravel-architecture.mdc` and `ModelResponsibilityGuardTest.php` to permit pure accessors while strictly banning queries in accessors. | **Very Low** |
| **Phase 3** | **1:1 Repository Interface Elimination** | Migrate type-hints from `IPatientRepository` → `PatientRepository`, delete 49 repository interface files, prune `AppServiceProvider`. | **Low** |
| **Phase 4** | **1:1 Service Interface Elimination** | Migrate type-hints from `IPatientService` → `PatientService`, delete 63 service interface files, prune remaining container bindings. | **Low** |
| **Phase 5** | **Blade Template Simplification** | Replace verbose `PatientPresenter::fullName($patient)` with `$patient->full_name` across Blade views. | **Very Low** |
| **Phase 6** | **Full System Verification** | Run complete Pest test suite, syntax checks, lints, and verify clean git status. | **Verification** |

---

## Phase 1: Model Accessors & Presenter Bridges

### Goal
Restore standard, elegant Eloquent accessors for pure string and in-memory data calculations.

### Tasks:
1. **`App\Domains\Users\Models\User`:**
   ```php
   public function fullName(): string
   {
       return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name])));
   }

   public function initials(): string
   {
       $fn = mb_strtoupper(mb_substr(trim((string) $this->first_name), 0, 1));
       $ln = mb_strtoupper(mb_substr(trim((string) $this->last_name), 0, 1));
       return ($fn . $ln) ?: '?';
   }
   ```
2. **`App\Domains\Patients\Models\Patient`:**
   ```php
   public function fullName(): string
   {
       return $this->user?->fullName() ?? '';
   }

   public function getAgeAttribute(): int
   {
       return $this->user?->date_of_birth ? \Carbon\Carbon::parse($this->user->date_of_birth)->age : 0;
   }

   public function getPhoneAttribute(): ?string
   {
       return $this->user?->phone;
   }
   ```
3. **`App\Domains\Therapists\Models\TherapistProfile`:**
   ```php
   public function reminderDisplayName(): string
   {
       $override = trim((string) ($this->reminder_display_name ?? ''));
       if ($override !== '') return $override;
       $name = trim($this->user?->fullName() ?? '');
       return $name !== '' ? $name : 'Therapist';
   }

   public function getPhoneAttribute(): ?string
   {
       return $this->user?->phone;
   }
   ```
4. **Presenter Bridges:**
   Keep `UserNamePresenter` and `PatientPresenter` methods delegating to the models so existing callers remain 100% operational without needing an immediate bulk rewrite.

---

## Phase 2: Update Project Rules & Architecture Guard

### Goal
Align documentation and automated tests with the pragmatic architecture.

### Tasks:
1. **Update `.cursor/rules/theralink-ddd-laravel-architecture.mdc`:**
   * **Models:** Clarify that pure in-memory Eloquent accessors (`fullName`, `age`, `phone` delegation) are encouraged. Maintain the strict ban on **database queries** in accessors.
   * **Repositories & Services:** Remove the mandate for 1:1 interfaces. Require interfaces only for polymorphic drivers (e.g., messaging channels, payment gateways).
   * **Actions:** Reaffirm the pragmatic mutation rule: Multi-step/multi-table operations require Actions; trivial single-field updates may be executed directly on models.
2. **Update `tests/Unit/Architecture/ModelResponsibilityGuardTest.php`:**
   * Guard 1: Verify **NO** query methods in accessors (`->where()`, `->exists()`, `->count()`, `DB::`).
   * Guard 2: Verify target models allow pure in-memory accessors and relations.
   * Guard 3: Strict types check.

---

## Phase 3: 1:1 Repository Interface Elimination

### Goal
Delete 49 redundant repository interface files and auto-wire concrete repositories.

### Tasks:
1. Update callers and constructors using `App\Domains\*\Interface\Repositories\I*Repository` to reference `App\Domains\*\Repositories\*Repository`.
2. Delete all 49 `I*Repository.php` files under `app/Domains/*/Interface/Repositories/`.
3. Remove the corresponding `$this->app->bind(...)` calls from `app/Providers/AppServiceProvider.php`.
4. Verify tests pass using concrete repositories.

---

## Phase 4: 1:1 Service Interface Elimination

### Goal
Delete 63 redundant service interface files and auto-wire concrete services.

### Tasks:
1. Update callers and constructors using `App\Domains\*\Interface\Services\I*Service` to reference `App\Domains\*\Services\*Service`.
2. Delete all 63 `I*Service.php` files under `app/Domains/*/Interface/Services/`.
3. Retain only polymorphic interfaces:
   * `App\Domains\Automation\Interface\Channels\IMessageChannel.php`
   * `App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway.php`
4. Remove the corresponding `$this->app->bind(...)` calls from `app/Providers/AppServiceProvider.php`.

---

## Phase 5: Blade Template Simplification

### Goal
Replace cumbersome presenter syntax in Blade views with clean, native Eloquent properties.

### Tasks:
* Replace `\App\Domains\Patients\Presenters\PatientPresenter::fullName($patient)` with `$patient->fullName()`.
* Replace `\App\Domains\Patients\Presenters\PatientPresenter::age($patient)` with `$patient->age`.
* Replace `\App\Domains\Users\Presenters\UserNamePresenter::format($user)` with `$user->fullName()`.

---

## Phase 6: Full System Verification

### Goal
Confirm total system integrity and verify performance.

### Tasks:
1. Run syntax verification across all files: `php -l ...`
2. Run linter: `ReadLints`
3. Run Pest Architecture Suite: `tests/Unit/Architecture/`
4. Run Domain Unit & Feature tests.
5. Check `git status` to ensure a clean, cohesive changeset.
