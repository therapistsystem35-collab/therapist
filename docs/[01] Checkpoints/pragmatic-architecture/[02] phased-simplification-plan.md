# Phased Simplification Plan (Option B — Pragmatic Architecture)

**Date:** 2026-09-12  
**Target:** Safe, step-by-step transition from Strict DDD to Pragmatic Laravel Architecture  
**Location:** `docs/[01] Checkpoints/pragmatic-architecture/`  

---

## 1. Roadmap Overview

| Phase | Scope | Primary Actions | Risk Level | Status |
| :--- | :--- | :--- | :--- | :--- |
| **Phase 1** | **Model Accessors & Presenter Bridges** | Add pure in-memory accessors (`full_name`, `age`, `initials`) back to `User`, `Patient`, `TherapistProfile`. Presenters become thin bridges. | **Very Low** (Non-breaking) | ✅ Done |
| **Phase 2** | **Project Rules & Architecture Guard Update** | Update `.cursor/rules/theralink-ddd-laravel-architecture.mdc` and `ModelResponsibilityGuardTest.php` to permit pure accessors while strictly banning queries in accessors. | **Very Low** | ✅ Done |
| **Phase 3** | **1:1 Repository Interface Elimination** | Migrate type-hints from `IPatientRepository` → `PatientRepository`, delete 49 repository interface files, prune `AppServiceProvider`. | **Low** | ✅ Done |
| **Phase 4** | **1:1 Service Interface Elimination** | Migrate type-hints from `IPatientService` → `PatientService`, delete 63 service interface files, prune remaining container bindings. | **Low** | ✅ Done |
| **Phase 5** | **Blade Template Simplification** | Replace verbose `PatientPresenter::fullName($patient)` with `$patient->full_name` across Blade views. | **Very Low** | ✅ Done |
| **Phase 6** | **Full System Verification** | Run complete Pest test suite, syntax checks, lints, and verify clean git status. | **Verification** | ⬜ Pending |

---

## Phase 1: Model Accessors & Presenter Bridges ✅

### Goal
Restore standard, elegant Eloquent accessors for pure string and in-memory data calculations.

### Tasks:
1. ✅ **`App\Domains\Users\Models\User`:** `fullName()`, `initials()`; `getFilamentName()` delegates to `fullName()`.
2. ✅ **`App\Domains\Patients\Models\Patient`:** `fullName()`, `getAgeAttribute()`, `getPhoneAttribute()`.
3. ✅ **`App\Domains\Therapists\Models\TherapistProfile`:** `reminderDisplayName()`, `getPhoneAttribute()`.
4. ✅ **Presenter Bridges:** `UserNamePresenter`, `PatientPresenter`, and `TherapistProfilePresenter` delegate to models so existing callers remain operational.

---

## Phase 2: Update Project Rules & Architecture Guard ✅

### Goal
Align documentation and automated tests with the pragmatic architecture.

### Tasks:
1. ✅ **Update `.cursor/rules/theralink-ddd-laravel-architecture.mdc`:**
   * **Models:** Pure in-memory Eloquent accessors encouraged; database queries in accessors banned.
   * **Repositories & Services:** No new 1:1 interfaces; interfaces only for polymorphic drivers.
   * **Actions:** Multi-step/multi-table → Actions; trivial single-field updates may be direct Eloquent.
2. ✅ **Update `tests/Unit/Architecture/ModelResponsibilityGuardTest.php`:**
   * Guard 1: No query methods in accessors (`->where()`, `->exists()`, `->count()`, `DB::`).
   * Guard 2: Target models expose pure in-memory accessors and relations.
   * Guard 3: Strict types check.

---

## Phase 3: 1:1 Repository Interface Elimination ✅

### Goal
Delete 49 redundant repository interface files and auto-wire concrete repositories.

### Tasks:
1. ✅ Update callers and constructors from `App\Domains\*\Interface\Repositories\I*Repository` → `App\Domains\*\Repositories\*Repository`.
2. ✅ Delete all 49 `I*Repository.php` files under `app/Domains/*/Interface/Repositories/`.
3. ✅ Remove corresponding `$this->app->bind(...)` calls from `AppServiceProvider` and domain providers.
4. ✅ Verify concrete repositories resolve via container auto-wiring.

**Note:** Contact / WaitingList / TherapistLeads repos under `Repositories/Contracts/` were out of the Phase 3 inventory of 49 and remain unchanged.

---

## Phase 4: 1:1 Service Interface Elimination ✅

### Goal
Delete 63 redundant service interface files and auto-wire concrete services.

### Tasks:
1. ✅ Update callers and constructors from `App\Domains\*\Interface\Services\I*` → concrete `App\Domains\*\Services\*` (incl. `IMonthlyNeglectedCasesMailer` → `LaravelMonthlyNeglectedCasesMailer`).
2. ✅ Delete all 63 interface files under `app/Domains/*/Interface/Services/`.
3. ✅ Retain polymorphic / core contracts:
   * `App\Domains\Automation\Interface\Channels\IMessageChannel`
   * `App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway`
   * (also retained outside the 63: `ITurnstileService`, `IPasswordRecoveryService`, `IWhishCheckoutService`, Contact/WaitingList Contracts)
4. ✅ Remove corresponding `$this->app->bind(...)` calls from `AppServiceProvider` and domain providers.

---

## Phase 5: Blade Template Simplification ✅

### Goal
Replace cumbersome presenter syntax in Blade views with clean, native Eloquent properties.

### Tasks:
* ✅ Replace `PatientPresenter::fullName($patient)` with `$patient->fullName()` (16 Blade files).
* ✅ Replace `PatientPresenter::age($patient)` with `$patient->age`.
* ✅ Replace `UserNamePresenter::format($user)` with `$user->fullName()`.
* ✅ Also migrated Blade `initials` calls to `$user->initials()` / `$patient->user?->initials()`.
* ✅ Left query-backed helpers (e.g. `PatientPresenter::hasActiveCase`) on presenters.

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
