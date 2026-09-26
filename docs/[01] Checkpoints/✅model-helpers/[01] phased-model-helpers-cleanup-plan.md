# Phased Plan — Model Helpers Cleanup (Strict Model Responsibility)

**Date:** 2026-09-12  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` (§3.2, §10)  
**Type:** Execution plan (Option 2 — Strict DDD Model Responsibility)  
**Goal:** Strip all business logic, cross-model database queries, UI presentation helpers, and state mutation methods out of `User`, `Notification`, and sibling Eloquent models into dedicated Actions, Services, and Presenters.

---

## 0. The Problem & Target State

### The Problem
The project's architecture rule (`.cursor/rules/theralink-ddd-laravel-architecture.mdc`) states:
> **Models may contain ONLY:** fillable, casts, relationships, scopes.  
> **Never place business logic in Models.**

Currently, several models carry non-data responsibilities:

1. **`Notification`:**
   - Presentation formatting: `displayBody()`, `displaySenderName()`, `displayTypeLabel()`, `displayCategory()`.
   - Business heuristics: `shouldDisplaySystemSenderName()`, `resolveNotificationType()`.
   - Read status checks: `isUnread()`.
2. **`User`:**
   - Multi-table cross-domain queries: `hasKnownPassword()`, `wasProvisionedWithAdminPassword()`, `hasPendingActivationToken()`, `canReceiveActivationResend()`, `canRequestPasswordReset()`.
   - State mutation: `assignRole()`.
   - Presentation: `fullName()`.
3. **`Patient` & `TherapistProfile` (Siblings):**
   - Query in accessor: `Patient::getIsActiveAttribute()` (runs a database query: `injuries()->where('status', 'active')->exists()`).
   - Presentation formatting: `Patient::fullName()`, `Patient::initials()`, `TherapistProfile::reminderDisplayName()`.

### Target Architecture
- **Models:** Pure schema mapping (fillable, hidden, casts, relations, query scopes, and framework contract interfaces like `FilamentUser`).
- **Application Services / Queries:** Multi-table checks (`UserAccountStatusService`, `PatientStatusQuery`).
- **Actions:** State mutations (`AssignUserRoleAction`).
- **Presenters / Formatters:** UI string generation (`NotificationPresenter`, `UserNamePresenter`).

---

## 1. Safety Rules & Execution Guidelines

1. **One phase per PR:** Never combine UI presentation changes with security/auth status extraction in the same step.
2. **Backwards compatibility during rollout:** Introduce new Services/Presenters first, migrate callers, then deprecate and remove model methods.
3. **No UI regression:** Screen outputs, emails, and PDFs must produce identical strings before and after extraction.
4. **Automated tests:** Feature and Unit tests must accompany each phase to guard against regressions.
5. **No raw SQL in UI:** Extracted helpers must reside in `app/Domains/{Domain}/Presenters/` or `app/Domains/{Domain}/Services/`.

---

## 2. Phased Roadmap Overview

| Phase | Target Scope | Key Classes Created / Modified | Risk / Footprint |
|-------|--------------|--------------------------------|------------------|
| **Phase 1** | `Notification` Presentation Extraction ✅ | `NotificationPresenter`, `notification-item.blade.php`, `notification-detail-modal.blade.php` | Completed (6 files) |
| **Phase 2** | `User` Cross-Table Activation Queries ✅ | `IUserAccountStatusService`, `UserAccountStatusService`, `PasswordRecoveryService`, `LoadTherapistAdminDetailQuery` | Completed (11 files) |
| **Phase 3** | `User` Role Mutation Extraction ✅ | `AssignUserRoleAction`, `CreateAdminUserAction`, `PatientRepository` | Completed (8 files) |
| **Phase 4** | `User` & `Patient` `fullName()` Migration ✅ | `UserNamePresenter` / `PatientPresenter`, Views, Actions, Jobs | Completed (58 files) |
| **Phase 5** | Sibling Computed Accessors & Queries | `Patient` (`isActive`, `age`), `TherapistProfile` (`reminderDisplayName`) | Medium (~8 files) |
| **Phase 6** | Architecture Guard & Final Cleanup | Pest Architecture Test (`ModelResponsibilityGuardTest`) | Low (Verification) |

---

## Phase 1: `Notification` Presentation Extraction ✅ (Complete)

### Objective
Remove UI formatting and type resolution methods from `App\Domains\Notifications\Models\Notification`.

### Current Methods in `Notification.php`:
- `displayBody(): string`
- `displayTypeLabel(): string`
- `displaySenderName(): string`
- `displayCategory(): string`
- `resolveNotificationType(): ?NotificationType`
- `shouldDisplaySystemSenderName(): bool`
- `isUnread(): bool`
- `recipientUserId(): int`

### Implementation Steps:
1. **Create Presenter:**
   `app/Domains/Notifications/Presenters/NotificationPresenter.php`:
   - Methods: `senderName(Notification $notification): string`, `body(Notification $notification): string`, `typeLabel(Notification $notification): string`, `category(Notification $notification): string`.
   - Encapsulates `resolveNotificationType()` and `shouldDisplaySystemSenderName()`.
2. **Extract Read State Helper:**
   Add query scope `scopeUnread()` (already exists) or helper in `NotificationService::isUnread(Notification $notification)`.
3. **Update Callers:**
   - `resources/views/filament/shared/pages/partials/notification-item.blade.php`
   - `resources/views/filament/shared/pages/partials/notification-detail-modal.blade.php`
   - `app/Filament/Shared/Pages/BaseNotificationsPage.php`
4. **Remove methods** from `App\Domains\Notifications\Models\Notification`.
5. **Add Unit Tests:**
   `tests/Unit/Domains/Notifications/Presenters/NotificationPresenterTest.php`.

---

## Phase 2: `User` Cross-Table Activation Queries ✅ (Complete)

### Objective
Remove token and credential queries from `App\Domains\Users\Models\User`.

### Current Methods in `User.php`:
- `hasKnownPassword(): bool` (queries `AccountActivationToken`)
- `wasProvisionedWithAdminPassword(): bool` (queries `AccountActivationToken`)
- `hasPendingActivationToken(): bool` (queries `AccountActivationToken`)
- `canReceiveActivationResend(): bool`
- `canRequestPasswordReset(): bool`

### Implementation Steps:
1. **Create Domain Service:**
   `app/Domains/Users/Services/UserAccountStatusService.php` (or under `App\Domains\PatientPortal\Services\`):
   ```php
   final class UserAccountStatusService
   {
       public function hasKnownPassword(User $user): bool;
       public function wasProvisionedWithAdminPassword(User $user): bool;
       public function hasPendingActivationToken(User $user): bool;
       public function canReceiveActivationResend(User $user): bool;
       public function canRequestPasswordReset(User $user): bool;
   }
   ```
2. **Update Callers:**
   - `app/Filament/Concerns/ManagesPatientPortalActivation.php`
   - `app/Domains/Therapists/Queries/LoadTherapistAdminDetailQuery.php`
   - `app/Domains/Therapists/Actions/ResendTherapistActivationAction.php`
   - `app/Core/Auth/Services/PasswordRecoveryService.php`
3. **Remove methods** from `App\Domains\Users\Models\User`.
4. **Add Unit & Feature Tests:**
   `tests/Unit/Domains/Users/Services/UserAccountStatusServiceTest.php`.

---

## Phase 3: `User` Role Mutation Extraction ✅ (Complete)

### Objective
Remove direct state mutation `assignRole()` from `App\Domains\Users\Models\User`.

### Current Method:
- `assignRole(UserRole $role): self` (bypasses guarded `$fillable` with `forceFill`)

### Implementation Steps:
1. **Create Action:**
   `app/Domains/Users/Actions/AssignUserRoleAction.php`:
   - Single responsibility: safely force-fills `role` and saves the user model.
2. **Update Callers:**
   - `app/Domains/Users/Actions/CreateAdminUserAction.php`
   - `app/Domains/Patients/Repositories/PatientRepository.php`
   - `app/Core/Auth/Services/CreateNewUser.php`
   - `app/Domains/Therapists/Actions/CreateTherapistWithSubscriptionAction.php`
3. **Remove** `assignRole()` from `App\Domains\Users\Models\User`.
4. **Verify tests** pass.

---

## Phase 4: `User` & `Patient` `fullName()` Migration ✅ (Complete)

### Objective
Extract name concatenation logic from `User` and `Patient` models into a shared Presenter/Formatter.

### Scope Analysis:
`->fullName()` is used in **55+ files** across:
- **Filament Pages & Livewire:** ~20 files
- **Blade Views & Modals:** ~12 files
- **Domain Services & Actions:** ~15 files
- **Reports & PDF Exports:** ~8 files

### Sub-Phases for Safe Rollout:

#### Sub-Phase 4A: Presenter Creation & Filament Bridge
1. Create `app/Domains/Users/Presenters/UserNamePresenter.php`:
   ```php
   final class UserNamePresenter
   {
       public static function format(?User $user): string;
       public static function formatPatient(?Patient $patient): string;
       public static function initials(?User $user): string;
   }
   ```
2. Filament contract `HasName::getFilamentName()` delegates to `UserNamePresenter::format($this)`.

#### Sub-Phase 4B: Backend Actions, Jobs & Mailers
Update all non-UI callers to use `UserNamePresenter::format($user)`:
- `app/Domains/Exports/Jobs/*`
- `app/Domains/Patients/Services/LaravelMonthlyNeglectedCasesMailer.php`
- `app/Domains/Appointments/Services/*`
- `app/Domains/PatientPortal/Actions/*`

#### Sub-Phase 4C: Frontend Blade Views & Modals
Update UI callers in:
- `resources/views/filament/admin/`
- `resources/views/filament/physio/`
- `resources/views/filament/patient/`
- `resources/views/exports/`

#### Sub-Phase 4D: Deprecation & Model Cleanup
Remove `fullName()` from `User.php` and `Patient.php`.

---

## Phase 5: Sibling Computed Accessors & Queries (Complete ✅)

### Objective
Clean up hidden queries and computed accessors in `Patient` and `TherapistProfile`.

### Targets Completed:
1. **`Patient::getIsActiveAttribute()`:**
   - *Extracted to:* `IPatientRepository::hasActiveInjury(int $patientId): bool` (implemented in `PatientRepository`) and `PatientPresenter::hasActiveCase(?Patient $patient): bool`.
   - *Model updated:* Removed `getIsActiveAttribute()`, added `'is_active' => 'boolean'` to `Patient::casts()`.
   - *Callers updated:* `patient-info-summary.blade.php`, `ComputedPatientStatusTest.php`, `PatientActiveStatusTest.php`, `PatientInjuriesTherapistScopingTest.php`, and `PatientActivateDeactivateTest.php`.
2. **`Patient::getAgeAttribute()` & `getPhoneAttribute()`:**
   - *Extracted to:* `PatientPresenter::age(?Patient $patient): int` and `PatientPresenter::phone(?Patient $patient): ?string`.
   - *Model updated:* Removed `getAgeAttribute()` and `getPhoneAttribute()` from `Patient.php`. Removed unused `Carbon` import.
   - *Callers updated:* `profile.blade.php`, `subjective-info.blade.php`, `patient-info-summary.blade.php`, `patients-list-row.blade.php`, `patients-list-mobile-card.blade.php`, `_portal-identity-fields.blade.php`, `AnalyticsRepository.php`, `ManagesPatientSubjectiveSections.php`, `MigratePhoneToUsers.php`, `PatientEncryptionTest.php`.
3. **`TherapistProfile::reminderDisplayName()` & `getPhoneAttribute()`:**
   - *Extracted to:* `TherapistProfilePresenter::reminderDisplayName(?TherapistProfile $profile, ?User $fallbackUser = null): string` and `TherapistProfilePresenter::phone(?TherapistProfile $profile): ?string`.
   - *Model updated:* Removed `reminderDisplayName()` and `getPhoneAttribute()` from `TherapistProfile.php`. Removed unused `UserNamePresenter` import.
   - *Callers updated:* `AppointmentReminderService.php`, `Settings.php`, `therapists.blade.php`.
4. **Unit Tests Added:**
   - `tests/Unit/Domains/Patients/Presenters/PatientPresenterTest.php`
   - `tests/Unit/Domains/Therapists/Presenters/TherapistProfilePresenterTest.php`

---

## Phase 6: Architecture Guard & Audit Close (Complete ✅)

### Objective
Enforce the boundary with Pest Architecture tests to prevent new helper methods from slipping back into models.

### Steps Completed:
1. **Added `tests/Unit/Architecture/ModelResponsibilityGuardTest.php`:**
   - Test 1: Verifies cleaned target models (`User`, `Notification`, `Patient`, `TherapistProfile`) contain 0 forbidden business logic, mutation, presentation, or token/activation query methods.
   - Test 2: Verifies no domain model declares query-executing accessors or hidden queries in `get*Attribute` methods.
   - Test 3: Verifies all domain models strictly declare only Eloquent relations (`Relation` return types), query scopes (`scope*`), framework contract methods (`casts`, `booted`, `prunable`, `canAccessPanel`, `getFilamentName`), or explicit frozen legacy helpers (fail-on-new).
   - Test 4: Verifies all domain model classes declare `declare(strict_types=1);`.
2. **Hardened strict types across all models:** Added `declare(strict_types=1);` to all 10 legacy model files that were missing it.
3. **Updated `docs/[01] Checkpoints/tech-stack-consistency-audit.md`:**
   - Marked `Models: fillable/casts/relations/scopes only` as Closed / Complete ✅ (§3.2 and §10).

---

## Exit Criteria
- [x] `User.php` contains 0 token/activation database queries. (Phase 2)
- [x] `User.php` contains 0 state mutation methods (`assignRole` extracted into `AssignUserRoleAction`). (Phase 3)
- [x] `User.php` and `Patient.php` contain 0 presentation / name concatenation methods (`fullName` and `initials` extracted into `UserNamePresenter` and `PatientPresenter`). (Phase 4)
- [x] `Notification.php` contains 0 string formatting / display methods. (Phase 1)
- [x] `Patient.php` and `TherapistProfile.php` contain 0 queries or presentation logic inside accessors/helpers (`getIsActiveAttribute`, `getAgeAttribute`, `getPhoneAttribute`, `reminderDisplayName` extracted). (Phase 5)
- [x] Automated architecture test prevents regressions (`ModelResponsibilityGuardTest` active with 4 guard tests). (Phase 6)
- [x] Technical stack audit closed for model responsibility in `tech-stack-consistency-audit.md`. (Phase 6)
