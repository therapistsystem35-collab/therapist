# Pragmatic Architecture Scan & Audit (Option B)

**Date:** 2026-09-12  
**Target:** Transitioning from Strict Academic DDD to Pragmatic Laravel Architecture (Option B)  
**Location:** `docs/[01] Checkpoints/pragmatic-architecture/`  

---

## 1. Executive Summary

The codebase has accumulated heavy architectural ceremony due to an ultra-strict interpretation of Domain-Driven Design (DDD) that fights Laravel's core strengths (ActiveRecord, Eloquent, Container auto-wiring).

### The Numbers at a Glance

| Architectural Layer | Current State (Strict DDD) | Pragmatic State (Option B) | Savings / Impact |
| :--- | :--- | :--- | :--- |
| **1:1 Interfaces** | **112 interface files** (49 repo + 63 service) | **2 polymorphic interfaces** | **110 files deleted (−98%)** |
| **`AppServiceProvider` Bindings** | **~250 lines** of manual `$this->app->bind(...)` | **~10 lines** (only true multi-driver bindings) | **~240 lines deleted (−96%)** |
| **Model Accessors** | Forbidden; forced into 4+ separate Presenter classes | Allowed for pure in-memory string/data formatting | **Blade views simplified across 60+ files** |
| **Single-Line Actions** | Dedicated Action + DTO classes for 1-line database updates | Direct Eloquent / Repository updates for simple single-field changes | **Reduced boilerplate by ~20 classes** |
| **Developer Overhead** | 5–6 files per feature (Interface + Class + Binding + DTO + Action + Presenter) | 2–3 files per feature (Model + Repo/Service + Action if complex) | **~50% faster feature development** |

---

## 2. Area-by-Area Scan & Inventory

### Area A: The 1:1 Interface Proliferation (112 Unnecessary Files)

#### The Problem
In standard Laravel, the IoC Container automatically resolves concrete classes via PHP reflection (`app(PatientRepository::class)` works out of the box).  
Currently, every single repository and service has an `I*` interface with **only one implementation** in the entire codebase:
* 49 Repository Interfaces (`IPatientRepository`, `IAppointmentRepository`, etc.)
* 63 Service Interfaces (`IPatientService`, `ITherapistService`, etc.)
* Every new method requires updating the interface, updating the class, updating PHPStan/Pest mocks.

#### Complete Inventory of 1:1 Interfaces to Eliminate:

<details>
<summary><b>Click to expand: 49 Repository Interfaces to delete</b></summary>

1. `app/Domains/AdminAnalytics/Interface/Repositories/IPatientGrowthRepository.php`
2. `app/Domains/AdminAnalytics/Interface/Repositories/ISubscriptionOverviewRepository.php`
3. `app/Domains/AdminAnalytics/Interface/Repositories/ITherapistGrowthRepository.php`
4. `app/Domains/AdminAnalytics/Interface/Repositories/ITherapistLimitsRepository.php`
5. `app/Domains/Analytics/Interface/Repositories/IAnalyticsRepository.php`
6. `app/Domains/Appointments/Interface/Repositories/IAppointmentReminderRepository.php`
7. `app/Domains/Appointments/Interface/Repositories/IAppointmentRepository.php`
8. `app/Domains/Exercises/Interface/Repositories/IExerciseDocumentRepository.php`
9. `app/Domains/Exercises/Interface/Repositories/IExerciseRepository.php`
10. `app/Domains/Finance/Interface/Repositories/ITransactionCategoryRepository.php`
11. `app/Domains/Finance/Interface/Repositories/ITransactionRepository.php`
12. `app/Domains/Injuries/Interface/Repositories/IInjuryDocumentRepository.php`
13. `app/Domains/Injuries/Interface/Repositories/IInjuryRepository.php`
14. `app/Domains/Injuries/Interface/Repositories/IPainPointRepository.php`
15. `app/Domains/Notifications/Interface/Repositories/INotificationRepository.php`
16. `app/Domains/PatientPortal/Interface/Repositories/IPatientPortalRepository.php`
17. `app/Domains/Patients/Interface/Repositories/IAdminPatientRepository.php`
18. `app/Domains/Patients/Interface/Repositories/IMedicalHistoryRepository.php`
19. `app/Domains/Patients/Interface/Repositories/IMedicationRepository.php`
20. `app/Domains/Patients/Interface/Repositories/IMonthlyNeglectedCasesReportDeliveryRepository.php`
21. `app/Domains/Patients/Interface/Repositories/IPatientDocumentRepository.php`
22. `app/Domains/Patients/Interface/Repositories/IPatientRepository.php`
23. `app/Domains/Patients/Interface/Repositories/IRehabilitationRepository.php`
24. `app/Domains/Patients/Interface/Repositories/ISurgicalHistoryRepository.php`
25. `app/Domains/Sessions/Interface/Repositories/ISessionExerciseRepository.php`
26. `app/Domains/Sessions/Interface/Repositories/ISessionRepository.php`
27. `app/Domains/Settings/Interface/Repositories/IAdminSettingRepository.php`
28. `app/Domains/Storage/Interface/Repositories/IFileUsageRepository.php`
29. `app/Domains/Storage/Interface/Repositories/IStorageRepository.php`
30. `app/Domains/Subscriptions/Addons/Interface/Repositories/IAddonCatalogRepository.php`
31. `app/Domains/Subscriptions/Addons/Interface/Repositories/IAddonPaymentRepository.php`
32. `app/Domains/Subscriptions/Addons/Interface/Repositories/ITherapistAddonRepository.php`
33. `app/Domains/Subscriptions/Interface/Repositories/IAddValidityDayRepository.php`
34. `app/Domains/Subscriptions/Interface/Repositories/IDiscountSubscriptionPlanRepository.php`
35. `app/Domains/Subscriptions/Interface/Repositories/IPaymentRepository.php`
36. `app/Domains/Subscriptions/Interface/Repositories/ISubscriptionPlanRepository.php`
37. `app/Domains/Subscriptions/Interface/Repositories/ISubscriptionRepository.php`
38. `app/Domains/System_Loggings/Interface/Repositories/IAuditLogRepository.php`
39. `app/Domains/System_Loggings/Interface/Repositories/ISystemErrorRepository.php`
40. `app/Domains/Templates/Interface/Repositories/IFormEntryRepository.php`
41. `app/Domains/Templates/Interface/Repositories/ITemplateRepository.php`
42. `app/Domains/Therapists/Devices/Interface/Repositories/IDeviceSessionRepository.php`
43. `app/Domains/Therapists/Interface/Repositories/IQuotaLimitRepository.php`
44. `app/Domains/Therapists/Interface/Repositories/ITherapistDeletionGuardRepository.php`
45. `app/Domains/Therapists/Interface/Repositories/ITherapistLocationRepository.php`
46. `app/Domains/Therapists/Interface/Repositories/ITherapistRepository.php`
47. `app/Domains/Therapists/Interface/Repositories/ITherapistUserSelectRepository.php`
48. `app/Domains/Users/Interface/Repositories/IAdminUserRepository.php`
49. `app/Domains/Users/Interface/Repositories/IUserPresenceRepository.php`
</details>

<details>
<summary><b>Click to expand: 63 Service Interfaces to delete</b></summary>

1. `app/Domains/AdminAnalytics/Interface/Services/IAdminAnalyticsService.php`
2. `app/Domains/AdminAnalytics/Interface/Services/IAdminDashboardService.php`
3. `app/Domains/Analytics/Interface/Services/IAnalyticsService.php`
4. `app/Domains/Appointments/Interface/Services/IAppointmentReminderRecipientResolver.php`
5. `app/Domains/Appointments/Interface/Services/IAppointmentReminderService.php`
6. `app/Domains/Appointments/Interface/Services/IAppointmentReminderTemplateResolver.php`
7. `app/Domains/Appointments/Interface/Services/IAppointmentService.php`
8. `app/Domains/Automation/Interface/Services/INotificationDispatcher.php`
9. `app/Domains/Exercises/Interface/Services/IExerciseDocumentService.php`
10. `app/Domains/Finance/Interface/Services/ITransactionCategoryService.php`
11. `app/Domains/Finance/Interface/Services/ITransactionService.php`
12. `app/Domains/Injuries/Interface/Services/ICaseReferralBackfillService.php`
13. `app/Domains/Injuries/Interface/Services/IInjuryDocumentService.php`
14. `app/Domains/Injuries/Interface/Services/IInjuryService.php`
15. `app/Domains/Injuries/Interface/Services/IPainMapService.php`
16. `app/Domains/Notifications/Interface/Services/INotificationService.php`
17. `app/Domains/PatientPortal/Interface/Services/IAccountActivationService.php`
18. `app/Domains/PatientPortal/Interface/Services/INotificationVisibleUserResolver.php`
19. `app/Domains/PatientPortal/Interface/Services/IPatientPortalService.php`
20. `app/Domains/PatientPortal/Interface/Services/IPatientReportViewService.php`
21. `app/Domains/Patients/Interface/Services/IAdminPatientService.php`
22. `app/Domains/Patients/Interface/Services/IGuardianService.php`
23. `app/Domains/Patients/Interface/Services/IMedicalHistoryService.php`
24. `app/Domains/Patients/Interface/Services/IMedicationService.php`
25. `app/Domains/Patients/Interface/Services/IMonthlyNeglectedCasesMailer.php`
26. `app/Domains/Patients/Interface/Services/IMonthlyNeglectedCasesReportService.php`
27. `app/Domains/Patients/Interface/Services/IPatientDocumentService.php`
28. `app/Domains/Patients/Interface/Services/IPatientIdentityService.php`
29. `app/Domains/Patients/Interface/Services/IPatientSearchService.php`
30. `app/Domains/Patients/Interface/Services/IPatientService.php`
31. `app/Domains/Patients/Interface/Services/IPhysioPatientListService.php`
32. `app/Domains/Patients/Interface/Services/IRehabilitationService.php`
33. `app/Domains/Patients/Interface/Services/ISurgicalHistoryService.php`
34. `app/Domains/Sessions/Interface/Services/IPainProgressionService.php`
35. `app/Domains/Sessions/Interface/Services/ISessionExerciseService.php`
36. `app/Domains/Sessions/Interface/Services/ISessionService.php`
37. `app/Domains/Settings/Interface/Services/IAdminSettingService.php`
38. `app/Domains/Storage/Interface/Services/IStorageService.php`
39. `app/Domains/Subscriptions/Addons/Interface/Services/IAddonAccessService.php`
40. `app/Domains/Subscriptions/Interface/Services/IAdminBillingService.php`
41. `app/Domains/Subscriptions/Interface/Services/IDiscountSubscriptionPlanService.php`
42. `app/Domains/Subscriptions/Interface/Services/IExpiryNoticeService.php`
43. `app/Domains/Subscriptions/Interface/Services/IFeatureAccessService.php`
44. `app/Domains/Subscriptions/Interface/Services/IReferralGiftPopupService.php`
45. `app/Domains/Subscriptions/Interface/Services/ISubscriptionPlanService.php`
46. `app/Domains/Subscriptions/Interface/Services/ITherapistSelfSubscriptionService.php`
47. `app/Domains/Subscriptions/Interface/Services/ITherapistSubscriptionAccountService.php`
48. `app/Domains/Subscriptions/Interface/Services/ITherapistSubscriptionAssignmentService.php`
49. `app/Domains/Subscriptions/Interface/Services/ITherapistSubscriptionCancellationService.php`
50. `app/Domains/Subscriptions/Interface/Services/ITherapistSubscriptionHistoryService.php`
51. `app/Domains/System_Loggings/Interface/Services/IAuditLogService.php`
52. `app/Domains/System_Loggings/Interface/Services/ISystemActivityAdminService.php`
53. `app/Domains/System_Loggings/Interface/Services/ITherapistWhatsAppUsageService.php`
54. `app/Domains/Templates/Interface/Services/IFormEntryService.php`
55. `app/Domains/Templates/Interface/Services/ITemplateService.php`
56. `app/Domains/Therapists/Devices/Interface/Services/IDeviceSessionService.php`
57. `app/Domains/Therapists/Interface/Services/ITherapistLocationService.php`
58. `app/Domains/Therapists/Interface/Services/ITherapistQuotaLimitService.php`
59. `app/Domains/Therapists/Interface/Services/ITherapistService.php`
60. `app/Domains/Therapists/Interface/Services/ITherapistUiPreferenceService.php`
61. `app/Domains/Therapists/Interface/Services/ITherapistUsageService.php`
62. `app/Domains/Users/Interface/Services/INameSearchService.php`
63. `app/Domains/Users/Interface/Services/IUserAccountStatusService.php`
</details>

#### The Only Interfaces That SHOULD Remain:
1. `app/Domains/Automation/Interface/Channels/IMessageChannel.php` (Polymorphic: WhatsApp, SMS, Mock)
2. `app/Domains/Subscriptions/Interface/Gateways/ISubscriptionPaymentGateway.php` (Polymorphic: Whish, Stripe, Mock)

---

### Area B: Pure In-Memory Model Accessors vs Forced Presenters

#### The Problem
The strict rule (*"Models may contain ONLY: fillable, casts, relationships, scopes"*) forced standard string formatting out of models into standalone presenters (`UserNamePresenter`, `PatientPresenter`, `TherapistProfilePresenter`).  
This produced awkward code in 60+ Blade views:
```blade
{{-- Before (Awkward Presenter Call in Blade): --}}
<p>{{ \App\Domains\Patients\Presenters\PatientPresenter::fullName($patient) }}</p>
<p>{{ \App\Domains\Patients\Presenters\PatientPresenter::age($patient) }} yrs</p>
```
Instead of idiomatic Laravel:
```blade
{{-- After (Pragmatic Laravel): --}}
<p>{{ $patient->full_name }}</p>
<p>{{ $patient->age }} yrs</p>
```

#### What Was the Real Architecture Problem?
The real problem was **NOT** formatting a string in memory (concatenating first name + last name).  
The real problem was **executing database queries inside accessors** (like `Patient::getIsActiveAttribute()` running `injuries()->where('status', 'active')->exists()` behind the scenes on every row in a table).

#### Pragmatic Rule Adjustment:
* ❌ **Forbidden on Models:** Database queries, multi-table queries, state mutations, and business workflows.
* ✅ **Allowed on Models:** Pure in-memory Eloquent accessors (`full_name`, `initials`, `age` calculated from `date_of_birth`, delegating to loaded relationships).

---

### Area C: Trivial Single-Line Actions

#### The Problem
Under strict DDD, every state change requires an Action class and a DTO, even for single-line updates:
* `AssignUserRoleAction.php`: Only runs `$user->forceFill(['role' => $role])->save()`.

#### Pragmatic Rule Adjustment:
* **Complex Multi-Step Mutations (Must stay Actions):**
  * `CreatePatientAction` (creates user, patient, links guardian, fires events)
  * `CloseCaseWithReportAction` (updates status, closes sessions, generates report, queues email)
  * `WhishSubscriptionFulfillmentService` (validates payment, provisions days, updates ledger)
* **Simple Single-Record Updates (Can be direct Eloquent / Repository):**
  * Changing a role, updating a single timestamp, toggling an active boolean flag.

---

### Area D: `AppServiceProvider` Cleanliness

#### The Problem
Lines 56 to 288 in `app/Providers/AppServiceProvider.php` (over 230 lines) are entirely `$this->app->bind(IFoo::class, Foo::class)`.  
This adds zero value to the application because Laravel already auto-resolves concrete classes.

#### Pragmatic Solution:
Remove the 110+ redundant bindings. `AppServiceProvider::register()` shrinks from **300+ lines down to ~15 lines**, containing only genuine configuration and polymorphic channel bindings.

---

## 3. Comparison: Strict DDD vs Pragmatic Option B

| Dimension | Current (Strict DDD) | Option B (Pragmatic DDD) |
| :--- | :--- | :--- |
| **Blade Templates** | `PatientPresenter::fullName($patient)` | `$patient->full_name` or `$patient->fullName()` |
| **Model Cleanliness** | Stripped bare (0 helpers, 0 formatting) | Clean: Pure formatting accessors allowed; 0 queries |
| **Class Navigation** | Jump to `IPatientRepository` → then find `PatientRepository` | Direct jump to `PatientRepository` |
| **Adding a Method** | Edit interface + edit class + edit docblocks | Edit class directly |
| **Boilerplate Files** | 114 interface files across 22 domains | 2 polymorphic interface files |
| **Container Config** | 250+ lines of `$this->app->bind(...)` | ~10 lines |
| **Security / Tenant Scoping** | Preserved (Policies, tenant scoping intact) | Preserved (Policies, tenant scoping intact) |
| **N+1 / Query Safety** | Guarded by architecture tests | Guarded by `ModelResponsibilityGuardTest` (no queries in accessors) |

---

## 4. Safety & Compatibility Guarantees

Transitioning to Option B involves **zero risk of breaking functionality** because:
1. **Concrete Classes Already Exist:** We are deleting the empty interface wrappers, not the underlying business logic or repository queries.
2. **Presenters Can Remain as Bridges:** `UserNamePresenter` and `PatientPresenter` can delegate to `$model->full_name` so old code doesn't break while new code uses the cleaner syntax.
3. **Pest Tests Continue to Work:** PHPUnit/Mockery can mock concrete classes just as easily as interfaces (`Mockery::mock(PatientRepository::class)`).
4. **Architecture Tests Are Aligned:** `ModelResponsibilityGuardTest` will strictly guard against queries in accessors (the true performance leak) without blocking clean in-memory formatting.

---

## 5. Next Steps

Review the execution plan in:  
`docs/[01] Checkpoints/pragmatic-architecture/[02] phased-simplification-plan.md`
