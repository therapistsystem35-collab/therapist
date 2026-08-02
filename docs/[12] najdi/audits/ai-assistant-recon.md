# AI Assistant (Physio Panel Chatbot) — Phase 1 Recon

Date: 2026-07-23
Status: **Read-only recon complete. Awaiting sign-off before Phase 2 (domain scaffold).**

Scope: confirm existing building blocks so the new `app/Domains/AiAssistant/` domain reuses them instead of re-deriving queries/patterns, per the two-mode (patient-scoped / general) chatbot design.

---

## 1. Patient-scoped context — existing repos/services to reuse

### 1.1 `Patient::injuries()` therapist-scoping fix (must be respected)

`app/Domains/Patients/Models/Patient.php`:

```php
public function injuries(): HasMany
{
    $relation = $this->hasMany(Injury::class, 'user_id', 'user_id');

    if ($this->exists && $this->therapist_id !== null) {
        return $relation->where('injuries.therapist_id', $this->therapist_id);
    }

    return $relation->whereColumn('injuries.therapist_id', 'patients.therapist_id');
}
```

Why: `patients.user_id` is the patient-portal identity, which can be shared across multiple `therapist_id` rows (multi-therapist / re-linked patients). A naive `user_id`-only join would leak another therapist's injuries for the same patient user. Any new context-builder reading case data **must** filter by both `user_id = patient.user_id` AND `therapist_id = <current therapist>` — never `user_id` alone.

The safe path is to call the repository methods below (they already bake in the double filter) rather than touching `$patient->injuries()` directly.

### 1.2 Reusable read paths, by data type

| Data | Interface | Impl | Key method(s) |
|---|---|---|---|
| Patient root | `IPatientService` (`app/Domains/Patients/Interface/Services`) | `PatientService` | `findForTherapist(int $patientId, int $therapistUserId): ?Patient` — **the entry point**; also `describeRelationshipClinicalData(int $patientId): RelationshipClinicalDataCounts` |
| Cases (injuries) | `IInjuryService` (`app/Domains/Injuries/Interface/Services`) | `InjuryService` | `listForPatient(int $patientUserId, int $therapistUserId): Collection`, `findForPatient(int $injuryId, int $patientUserId): ?Injury` — double-filters `user_id` + `therapist_id` |
| Sessions | `ISessionService` (`app/Domains/Sessions/Interface/Services`) | `SessionService` | `listForCase(int $injuryId): Collection`, `findById(int $id): ?WorkoutSession` |
| Prescribed exercises (per session) | `ISessionExerciseRepository` (`app/Domains/Sessions/Repositories`) | `SessionExerciseRepository` | `listForSession(int $sessionId): Collection` (eager-loads `exercise`) |
| Exercise library | `IExerciseRepository` (`app/Domains/Exercises/Repositories`) | `ExerciseRepository` | `findById`, `listForPhysioTherapistOrderedByName` — no direct "prescribed for patient" query; assembled via Session → SessionExercise |
| Medications | `IMedicationService` (`app/Domains/Patients/Interface/Services`) | `MedicationService` | `listForPatient(int $patientUserId): Collection` — **`user_id`-only filter, no therapist scope at this layer**; ownership must already be verified upstream via `findForTherapist()` |
| Patient files/documents | `IPatientDocumentService` (`app/Domains/Patients/Interface/Services`) | `PatientDocumentService` | `listForPatient(int $patientUserId): Collection` — same `user_id`-only caveat as Medications |
| Appointments (patient-linked) | `IAppointmentRepository` (`app/Domains/Appointments/Repositories`) | `AppointmentRepository` | `getForRange(int $therapistId, string $start, string $end, ?string $status = null, ?int $patientId = null)` — pass both `$therapistId` and `$patientId` explicitly |

No dedicated `PatientContextBuilderService`/aggregate-clinical-picture service exists today. The closest precedent is the `PatientProfile` Filament page (`app/Filament/Physio/Patients/Pages/PatientProfile.php`), which fans out across the services above in its computed properties — that's the blueprint for the new `PatientContextBuilderService`, but it is UI-bound and not itself reusable as a service.

### 1.3 Ownership-check pattern (must be replicated exactly, no exceptions)

Canonical trait: `App\Core\Support\Traits\AuthorizesPhysioPatientAccess` (`app/Core/Support/Traits/AuthorizesPhysioPatientAccess.php`):

```php
protected function authorizePatientOwnership(int $patientId): void
{
    $therapistUserId = $this->therapistUserId(); // (int) auth()->id()
    $owns = $therapistUserId !== 0
        && Patient::query()->where('id', $patientId)->where('therapist_id', $therapistUserId)->exists();
    abort_unless($owns, 403);
}
```

Used today by `PatientCaseDetail`, `PatientFiles`, `PatientProfile`, `PatientFolder`, `PatientAssessments`, `PatientSessionDetail`, `PatientRehabilitation`, `PatientSurgicalHistory`, `PatientMedicalHistory`, `PhysioExportController`.

Standard idiom repo-wide: **never fetch a Patient by id alone — always chain `where('therapist_id', $therapistUserId)`**, or call `IPatientService::findForTherapist($patientId, $therapistUserId)` which bakes this in.

**Plan for `PatientContextBuilderService`:** resolve the patient once via `IPatientService::findForTherapist($patientId, $therapistUserId)` (404/abort if null), then derive `$patient->user_id` from that verified instance before calling any `listForPatient($patientUserId, ...)` method above. This gives ownership verification for free and matches the existing pattern with no new authorization logic invented.

Column-typo note (observed, not touched): `reffered_by`, `diagnose` (Injury) vs `diagnosis` (Patient), `target_munscle`, `difficulety_klevel`, `family_tel` exist on `Patient`/`Injury`/`Exercise` — left as-is per instructions.

---

## 2. General-mode context — existing aggregate stat queries to reuse

| Stat | Exact existing method | Cached? |
|---|---|---|
| Total patient count | `IPatientRepository::countForTherapist(...)` / `IPhysioPatientListService::countCaseloadForTherapist(int $therapistUserId): int` | no |
| Active/open-case patient count | `IPhysioPatientListService::countOpenCasesForTherapist(int $therapistUserId): int` | Redis, 60s |
| Discharged/closed-case patient count | `IPhysioPatientListService::countClosedCasesForTherapist(int $therapistUserId): int` | Redis, 60s |
| Today's appointment count | `IAppointmentRepository::countForDate(int $therapistId, string $date): int` | wrapped 30s inline in `Dashboard.php` via generic `cache()` helper (not part of the repo API) |
| This-week remaining appointment count | `IAppointmentRepository::countForRange(int $therapistId, string $start, string $end, ?string $status = null): int` | same 30s inline wrap |
| Missed-this-week appointment count | `IAppointmentRepository::countByStatusForWeek(int $therapistId, AppointmentStatus $status, string $start, string $end): int` | same 30s inline wrap |
| Case status breakdown (severity) | `IAnalyticsService::getCaseSeverity(AnalyticsFilterData $filter): array` | Redis, versioned, 120s |
| Case status breakdown (opened vs closed) | `IAnalyticsService::getCasesOpenedVsClosed(AnalyticsFilterData $filter): array` | Redis, versioned, 120s |
| Active caseload / completion rate | `IAnalyticsService::getCaseCompletionRate(AnalyticsFilterData $filter): array` (`total_active`, `closed_this_period`, `caseload_in_period`, `rate`) | Redis, versioned, 120s |
| Revenue summary | `ITransactionService::getCachedStatCardTotals(int $therapistId, Carbon $from, Carbon $to): array` → `{totalRevenue, totalExpenses, netProfit, marginPercent}` | Redis, 60s |

`AnalyticsFilterData($therapistId, $from, $to)` is the DTO `IAnalyticsService` methods expect — the general-mode context builder will need a default period (e.g. current month or all-time) to pass in; **needs a decision in Phase 2/3**, not assumed here.

Note: `AnalyticsRepository::getStatCards()` computes `total_patients`/`new_patients` via an **inline** `Patient::query()` rather than delegating to `IPatientRepository` — for an all-time "total patients" figure, prefer `IPatientRepository::countForTherapist()` directly rather than going through `getStatCards()`, to avoid coupling to analytics-period semantics.

**Caching / encrypted-field rule:** `PatientRepository::PATIENT_USER_LIST_KEY` docblock explicitly flags that one cached list stores decrypted Eloquent models (acceptable only because Redis is same-host/trusted). The new domain must not introduce any new cache read/write path against `Patient`/`User` models — reuse the interfaces above via DI, which already respect this constraint, rather than caching anything itself.

---

## 3. wire:navigate / SPA persistence precedent

**No panel-level persistent widget exists today.** The only precedent for surviving `wire:navigate` is the Chart.js pattern in `Analysis.php` / `analysis.blade.php`:

- `@script` / `@endscript` block, re-executed by Livewire on each mount.
- Listens for `document.addEventListener('livewire:navigated', handler)`, storing the handler on `window.__theralinkAnalyticsNavHandler` and removing/re-adding it each time the `@script` re-runs, to avoid double-binding.
- Guards against being on the wrong page via `document.querySelector('.analytics-page')` — tears down (`destroyCharts()`) if navigated away, re-inits if navigated back.
- Chart instances live on a `window.__theralinkAnalyticsChartInstances` global so they survive IIFE re-execution but are explicitly destroyed/recreated per navigation (canvases are new DOM nodes after each morph).
- `wire:ignore` on chart containers/JSON payload prevents Livewire diffing from clobbering the live canvas.
- CSP nonce (`{{ $cspNonce }}`) is threaded into the inline `<script>` (required — `AssignCspNonce`/`ApplyContentSecurityPolicy` middleware is active on the Physio panel).

This is a **per-page** pattern, not global. `PhysioPanelProvider` (`app/Providers/Filament/PhysioPanelProvider.php`) has no `->plugins()`, and its `CONTENT_START`/`CONTENT_END` render hooks render into the Livewire-morphed region (torn down/rebuilt on every nav), so content placed there is not exempt.

**Recommendation for the floating button (decision needed at Phase 4, not decided here):** register a genuinely global Livewire component via a render hook placed **outside** the morphed region — e.g. `PanelsRenderHook::BODY_END` (or `SCRIPTS_AFTER`) in `PhysioPanelProvider`, similar to how Filament's own topbar/sidebar persist. This avoids needing the `@script`/`livewire:navigated` re-attach dance at all, since a component rendered at body level (not inside `CONTENT_START`/`CONTENT_END`) isn't torn down by the SPA morph. If that turns out not to hold in practice, the fallback is to replicate the `analysis.blade.php` `@script` + `livewire:navigated` idiom scoped to the panel layout.

---

## 4. ServiceProvider registration pattern

Two coexisting conventions; the one to follow for a new domain is **B**:

**A.** Big `app/Providers/AppServiceProvider.php` — houses many `$this->app->bind(...)` calls plus domain event listeners. Used for lighter/shared bindings (Subscriptions' `IFeatureAccessService`, `System_Loggings`' `IAuditLogRepository`, etc.)

**B.** Dedicated per-domain provider, registered in `bootstrap/providers.php` (not `config/app.php` — that file has no ServiceProvider entries in this app). Exact precedent to copy: `App\Domains\Automation\AutomationServiceProvider` — the provider class lives **inside the domain folder itself**:

```php
// app/Domains/Automation/AutomationServiceProvider.php
final class AutomationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IMessageChannel::class, WhatsAppChannel::class);
        $this->app->bind(INotificationDispatcher::class, NotificationDispatcher::class);
    }
}
```
registered as:
```php
// bootstrap/providers.php
return [
    App\Providers\AppServiceProvider::class,
    ...
    App\Domains\Automation\AutomationServiceProvider::class,
];
```

**Plan:** `app/Domains/AiAssistant/AiAssistantServiceProvider.php`, registered in `bootstrap/providers.php`.

### Domain folder template (from `Subscriptions`/`Appointments`)

```
app/Domains/AiAssistant/
├── AiAssistantServiceProvider.php
├── Actions/
├── DTO/
├── Enums/
├── Exceptions/
├── Interface/
│   ├── Repositories/
│   └── Services/
├── Models/          (only if needed — likely none in v1, no persistence)
├── Repositories/     (only if a new read path is genuinely needed)
├── Services/
└── Support/          (rate limiter, per AiAssistantRateLimiter below)
```
Interfaces prefixed `I`, under `Interface/Services` or `Interface/Repositories`; implementations `final class X implements IX` under `Services`/`Repositories`.

---

## 5. Audit logging + redaction

- `IAuditLogService` (`app/Domains/System_Loggings/Interface/Services`) / `AuditLogService` (`app/Domains/System_Loggings/Services`):
```php
public function log(
    string $action,
    ?Model $target = null,
    ?int $actorId = null,
    array $oldValues = [],
    array $newValues = [],
    ?string $entityType = null,
    ?int $entityId = null,
): AuditLog
```
- `LogRedactor` (`app/Core/Logging/LogRedactor.php`, all `public static`): `maskSensitiveSubstrings(string $value): string`, `maskEmail`, `maskPhone`, `maskContact`, `exceptionContext`, `slowQueryContext`.

**Plan:** every assistant query calls `IAuditLogService::log('ai_assistant.query', null, $therapistId, [], ['mode' => ..., 'patient_id' => ...])` — metadata only (therapist_id, patient_id if applicable, timestamp is automatic via `created_at`, mode). Never pass the raw prompt/response into `$newValues`. `LogRedactor` is available for any incidental string logging (e.g. error contexts) but is not needed for the structured audit call itself since we simply never include the message content.

---

## 6. Rate limiting pattern

Best-fit precedent — "N per hour" cap, from `app/Core/Auth/Services/PasswordRecoveryService.php`:
```php
public const int MAX_OTP_SENDS_PER_HOUR = 3;
public const int OTP_RATE_LIMIT_WINDOW = 3600;
$rateLimitKey = 'password-reset-otp:'.$user->id;
if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_OTP_SENDS_PER_HOUR)) { /* reject */ }
RateLimiter::hit($rateLimitKey, self::OTP_RATE_LIMIT_WINDOW);
```
Packaged-as-static-class precedent: `app/Domains/Exercises/Support/ExerciseRateLimiter.php`.

**Plan:** `App\Domains\AiAssistant\Support\AiAssistantRateLimiter`, key `"ai-assistant:messages:{$therapistId}"`, limit sourced from `config('ai-assistant.rate_limit_per_hour')` (default 20), window 3600s.

---

## 7. AI/Anthropic env var check — **MISSING, must be flagged**

Checked: `.env.example`, `.env`, `config/services.php`, whole-tree grep for `Anthropic`/`anthropic`, `dev-testing/fly.toml` (no root `fly.toml` exists), and **Fly secrets on the `thera-link` app** (`flyctl secrets list -a thera-link`).

**Result: `ANTHROPIC_API_KEY` does not exist anywhere** — not in `.env.example`, not in `config/services.php`, not as a Fly secret. This is a greenfield integration. No other AI/LLM-related var (`AI_`, `CLAUDE`, `OPENAI`, `LLM`, `CHATBOT`, `ASSISTANT`) exists either.

**Action required before Phase 3 (live API calls):** `ANTHROPIC_API_KEY` must be set via `flyctl secrets set -a thera-link ANTHROPIC_API_KEY=...` (Najdi's call — not something to run unprompted) before any non-streaming call can succeed in the deployed environment. Locally, it will need a `.env` entry for dev testing. Flagging now per instructions; not blocking Phase 2 scaffold work (config wiring can reference `env('ANTHROPIC_API_KEY')` with a null default and the feature flag gates actual use).

---

## 8. Patient-scoped vs general page classification

Physio panel pages are all plain Filament `Page` classes (no Resources), auto-discovered from `app/Filament/Physio/Pages/`, `app/Filament/Physio/Patients/Pages/`, `app/Filament/Physio/Templates/`. There is no route-model binding — patient/case/session identity comes from **encrypted query-string params** (`?patient_id=`, `?case_id=`, `?session_id=`) decrypted via `App\Core\Support\Traits\DecryptsRouteIds`. A page is patient-scoped iff its `mount()` calls `decryptPatientId()` and 404s if absent.

### PATIENT-SCOPED (mount to exactly one patient)

| Class | Route |
|---|---|
| `App\Filament\Physio\Patients\Pages\PatientProfile` | `/patients/profile?patient_id=` |
| `App\Filament\Physio\Patients\Pages\PatientCases` | `/patients/cases?patient_id=` |
| `App\Filament\Physio\Patients\Pages\PatientCaseDetail` | `/patients/case?patient_id=&case_id=` |
| `App\Filament\Physio\Patients\Pages\PatientSessionDetail` | `/patients/session?patient_id=&case_id=&session_id=` |
| `App\Filament\Physio\Patients\Pages\PatientAssessments` | `/patients/assessments?patient_id=` |
| `App\Filament\Physio\Patients\Pages\PatientFiles` | `/patients/documents?patient_id=` |
| `App\Filament\Physio\Patients\Pages\PatientFolder` | `/patient-folder?patient_id=&folder_id=` |
| `App\Filament\Physio\Patients\Pages\PatientMedicalHistory` | `/patients/medical-history?patient_id=` |
| `App\Filament\Physio\Patients\Pages\PatientRehabilitation` | `/patients/rehabilitation?patient_id=` |
| `App\Filament\Physio\Patients\Pages\PatientSurgicalHistory` | `/patients/surgical-history?patient_id=` |

No dedicated "patient-linked Appointments" page/class exists — patient-appointment linkage appears inline inside `PatientProfile` and the general `Appointments` calendar, never as its own patient-scoped route. Treat `PatientProfile`'s appointment data (already fetched for that patient) as the source when patient-scoped context needs appointment history — no new page classification needed here.

### GENERAL (practice-wide)

| Class | Route |
|---|---|
| `App\Filament\Physio\Pages\Dashboard` | `/` |
| `App\Filament\Physio\Pages\PatientsList` | `/patients` |
| `App\Filament\Physio\Pages\Appointments` | `/appointments` (practice-wide calendar) |
| `App\Filament\Physio\Pages\Analysis` | `/analysis` |
| `App\Filament\Physio\Pages\Finance\IncomeStatement` | `/income-statement` |
| `App\Filament\Physio\Pages\Exercises` | `/exercises` |
| `App\Filament\Physio\Pages\ExerciseDetails` | `/exercises/details?exercise=` (exercise-scoped, not patient) |
| `App\Filament\Physio\Pages\Notifications` | `/notifications` |
| `App\Filament\Physio\Pages\Billing` | `/billing` |
| `App\Filament\Physio\Pages\Subscription` | `/subscription` |
| `App\Filament\Physio\Pages\Settings` | `/settings` |
| `App\Filament\Physio\Pages\TemplatesList` | `/templates-list` |
| `App\Filament\Physio\Patients\Pages\PatientTemplates` | `/patient-templates` — **misleading name**, actually the therapist's own general template library scoped to `auth()->id()`, no `patient_id` anywhere; classify GENERAL |
| `App\Filament\Physio\Templates\EditTemplate` / `PreviewTemplate` / `TemplateDetails` | template-ID-scoped, not patient |

Mode-detection plan for Phase 4: derive mode from the current Livewire/Filament page class (`Filament::getCurrentPanel()` + current page FQCN, or simplest — check against the PATIENT-SCOPED class list above) rather than parsing the URL, since query params are encrypted and page class is the authoritative signal already used by `DecryptsRouteIds`.

---

## Open items / decisions needed before or during later phases (not blocking Gate 1)

1. `ANTHROPIC_API_KEY` Fly secret must be set by Najdi before Phase 3 live calls work in deployed env.
2. General-mode context needs a default period convention for `AnalyticsFilterData` (current month? all-time counts only, no analytics period?) — recommend all-time counts via `IPatientRepository`/`IPhysioPatientListService`/`IAppointmentRepository` directly (no period needed) rather than pulling in `IAnalyticsService`'s period-scoped methods, to keep general-mode context simple and cache-cheap. Flagging for Phase 3 sign-off.
3. Floating-button persistence approach (global render-hook Livewire component vs `@script`/`livewire:navigated` replication) needs to be validated empirically in Phase 4 — recon shows no existing panel-level persistent component to confirm the render-hook approach against.
4. `IFeatureAccessService`/subscription plan gating exists and is used by `Analysis.php` to gate metric visibility — task says "feature flag only, no AI Plan billing gate" for v1, so this is intentionally NOT wired in Phase 2/3, noted here only so it isn't accidentally reused.
