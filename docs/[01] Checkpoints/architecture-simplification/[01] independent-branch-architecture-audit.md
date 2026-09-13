# Independent branch architecture audit

**Question:** Can the code related to this branch still be simplified using a different architecture?

**Branch under review:** `dev` (vs `main`, plus large in-progress working tree: interface deletion / pragmatic DDD cleanup)

**Method:** Code-only scan of `app/`, `resources/views/filament/` scale, providers, and Filament/Livewire surfaces. **No prior checkpoint docs were used as inputs.** Findings below are from live tree evidence.

**Status legend:** ✅ done · ⚠️ remaining / open

**Inventory snapshot (working tree):**

| Layer | Count |
|-------|------:|
| Domain PHP files | ~871 across 19 domains (+ nested packages) |
| Actions | 178 |
| Services | ~98 |
| Repositories (concrete) | ~52–60 |
| DTOs | 164 |
| PHP interfaces under `app/` | ~4 keep-worthy (polymorphic seams only) |
| Filament PHP LOC | ~33,185 across 88 files |
| Filament `Resource` classes | **0** |
| Policies | 27 |
| Domain Events / Listeners | 28 / 15 |
| ValueObjects folders | **0** |

---

## Verdict (short)

**No — do not switch architectures.**

The current pragmatic Laravel + DDD shape (Actions / Services / Repositories / Events / Filament Pages) still fits this product. A modular monolith, full hexagonal ports everywhere, CQRS/event-sourcing, or a Filament Resources rewrite would **add** cost without removing the real leftover smells.

**Yes — there is still simplification left**, but it is:

1. ✅ Finish residual cleanup from the interface-deletion track (naming grammar, empty stub ServiceProviders, light domain merges). ✅ `IPasswordRecoveryService` removed (concrete `PasswordRecoveryService` only).
2. ⚠️ **Tighten remaining layer policy** (near pass-through Services such as Discount; keep Action vs Service discipline).
3. ⚠️ **Split god Filament Pages / fat Concerns** into nested Livewire islands — same architecture style, less coupling.
4. ✅ **Shared-kernel discipline** — `SystemLoggings` → `Core/Audit`; billing out of `TherapistService` into orchestrator Actions.

That is incremental architecture discipline inside Option B, not a different architecture.

---

## What this branch already improved (context only)

Compared to `main`, `dev` is a large simplification wave (~1.3k files touched historically; working tree currently shows ~546 modified + ~114 deleted, heavily concentrated on deleting 1:1 `I*Repository` / `I*Service` interfaces and typing concretes).

That direction is correct. This audit asks what **still** remains after that wave.

---

## Finding 1 — Leftover 1:1 interfaces ✅

**Severity:** High (clarity) / Low (runtime)

**Done.** All 1:1 delete-candidates removed, including `IPasswordRecoveryService` → concrete `PasswordRecoveryService` (Actions type-hint the class; container bind deleted; `Core/Auth/Contracts/` removed).

### Delete-candidates (one concrete impl, no alt driver)

| Interface | Path | Status |
|-----------|------|--------|
| `IContactSubmissionRepository` (+ ReadStatus) | `Contact/.../Contracts/` | ✅ gone |
| `IContactSubmissionService` / `AdminService` | `Contact/.../Contracts/` | ✅ gone |
| `IWaitingListEntryRepository` / `IWaitingListService` | `WaitingList/.../Contracts/` | ✅ gone |
| `ITherapistLeadRepository` | `TherapistLeads/.../Contracts/` | ✅ gone |
| `BackupRepositoryInterface` / `DatabaseDumpServiceInterface` | `Backups/` | ✅ gone |
| `IWhishCheckoutService` | `Subscriptions/Whish/.../Contracts/` | ✅ gone |
| `IPasswordRecoveryService` | `Core/Auth/Contracts/` | ✅ gone |

Providers that still have **real** boot work (rate limiters / commands) — keep:
`PublicIntakeServiceProvider`, `BackupServiceProvider`, `AnalyticsServiceProvider`.

`ContactServiceProvider` / `WaitingListServiceProvider` / `TherapistLeadsServiceProvider` ✅ removed.

### Keep (polymorphic / multi-impl seams) ✅

| Interface | Why keep |
|-----------|----------|
| `IMessageChannel` | Channel drivers |
| `ISubscriptionPaymentGateway` | Payment driver seam |
| `ITurnstileService` | Prod vs test/no-op stub |
| `NotifiableEvent` / `NotificationRecipient` / `ProvidesNotificationMetadata` | Event contracts, not 1:1 repos |

**Architecture implication:** None new. Interface-deletion track for 1:1 seams is complete on this branch.

---

## Finding 2 — Triple stack for trivial CRUD ✅

**Severity:** High (addressed)

**Done:** Removed pass-through Actions so callers go **Page/Controller → Service → (Repo) → DB**. Actions remain for multi-step / multi-table / payment / events / locks.

Clusters collapsed:
- ✅ **Clinical history:** Medication / MedicalHistory / SurgicalHistory / Rehabilitation Create/Update/Delete → respective Services
- ✅ **Appointments:** Cancel / Complete / MarkNoShow / Delete / Reschedule + reminder send/final-failure → `AppointmentService` / `AppointmentReminderService`
- ✅ **Finance:** Transaction + CustomCategory CRUD → `TransactionService` / `TransactionCategoryService` (`RecordSessionPaymentAction` kept; now calls `TransactionService` directly)
- ✅ **Settings:** UpdateGeneral / Notification / ActivationLimit → `AdminSettingService`
- ✅ **Contact / waitlist:** submit → `ContactSubmissionService`; delete → `ContactSubmissionAdminService::delete`; orphan `JoinWaitingListAction` / `WaitingListService` deleted (Finding 6)
- ✅ **Extras:** sleep pattern / document download → `PatientService` / `PatientDocumentService`

**Keep (not pass-through):** `CreateAppointmentAction` (NameCasing), `RecordSessionPaymentAction`, export Actions, fat patient/guardian/payment workflows.

Layer policy (still in force):

| Case | Prefer |
|------|--------|
| Multi-step / multi-table / payment / events / locks | **Action** (may call Services/Repos) |
| Non-trivial domain rules on one aggregate | **Service** (Livewire calls Service after authorize) |
| Trivial single-field / single-record update | Direct Eloquent or Repository — **no** Action+DTO theatre |
| Complex reads / filters / aggregates | **Repository** (keep — these earn their keep) |

**Do not adopt CQRS-lite or a command bus** — the stack is already command-heavy.

**Keep fat/query repos:** `PatientRepository` (~1k LOC), `AnalyticsRepository` (now under `Analytics/Physio`), `AppointmentRepository`, `NotificationRepository`, `TransactionRepository`. Deleting those would make Filament Pages worse.

✅ **Discount stack:** deleted pass-through `CreateDiscountSubscriptionPlanAction` / `UpdateDiscountSubscriptionPlanStatusAction`; `PlanDetails` calls `DiscountSubscriptionPlanService` directly (P1 #5).

---

## Finding 3 — DTO / folder grammar leftovers ✅

**Severity:** Medium

**Done:**
- ✅ Removed 1-field ID / filter wrapper DTOs; Actions/Services now take primitives (`int $id`, `?string $search`, `?string $sleepPattern`):
  `DeleteTherapistLeadData`, `DeleteContactSubmissionDTO`, `DeleteSubscriptionPlanDTO`, `DeleteExerciseData`, `UpdatePatientSleepPatternData`, `WaitingListFilterData`.
- ✅ Renamed TherapistLeads `DTOs/` → `DTO/` (now under `PublicIntake/TherapistLeads/DTO`).
- ✅ Renamed leftover `Queries/` to Services (or folded into existing Service):
  - `LoadTherapistAdminDetailQuery` → `TherapistAdminDetailService`
  - `GetIncomeStatementPeriodReportQuery` → `IncomeStatementReportService`
  - `GetTherapistExportStatusQuery` → `TherapistExportStatusService`
  - `GetCasePainChartQuery` → folded into `PainProgressionService`
- ✅ Renamed domain `System_Loggings` → `SystemLoggings` (folder grammar; ⚠️ shared-kernel relocation remains Finding 5 / P3 #10).

---

## Finding 4 — Empty / stub ServiceProviders ✅

**Severity:** Low

**Done:** Unregistered and deleted empty shells:
`AdminAnalytics`, `Appointment`, `Devices`, `Finance`, `Injury`, `Patient`, `PatientPortal`, `Session`, `Storage`, `Template` ServiceProviders.

`PatientPortalActivationService` now relies on container auto-wiring (singleton registration was unnecessary for a stateless service).

**Still registered (not stubs — real boot work; keep):**
`PublicIntakeServiceProvider` (contact + waiting-list rate limiters), `BackupServiceProvider` (registers backup console command under `Core/Backup`), `AnalyticsServiceProvider` (observers).

`ContactServiceProvider` / `WaitingListServiceProvider` / `TherapistLeadsServiceProvider` ✅ removed (Finding 6 PublicIntake merge).

---

## Finding 5 — Shared-kernel leakage (not solved by packaging) ✅

**Severity:** High (discipline) / Wrong fix if treated as “new architecture”

### Audit shared kernel ✅

- Relocated `Domains/SystemLoggings` → **`App\Core\Audit`** (models, services, repos, policies, listeners, system errors).
- Misplaced WhatsApp usage analytics moved to **`Analytics\Admin`** (`TherapistWhatsAppUsageService` + DTO); still reads via `AuditLogRepository`.
- Existing domain events → audit listeners retained under Core (login / admin user / plan / payment amount).

### `Users` (discipline only — no code move)

- Highest fan-in expected for Laravel identity. Keep Users as identity kernel only — do not grow clinical user workflows into other domains.

### Therapists ↔ Subscriptions ✅

- **Create:** already `CreateTherapistWithSubscriptionAction` (TherapistService create only forwards).
- **Update plan/duration/charge:** extracted to `ApplyTherapistSubscriptionChangesAction`.
- `TherapistService` no longer depends on `ISubscriptionPaymentGateway` or `SubscriptionRepository`.

**Would Composer modules / `nwidart/laravel-modules` help?** No — same edges, more ceremony.

---

## Finding 6 — Nested packages: mostly justified ✅

| Nested package | Verdict |
|----------------|---------|
| `Subscriptions/Whish` | ✅ Keep — payment anti-corruption layer |
| `Subscriptions/Addons` | ✅ Keep — separate catalog/lifecycle |
| `Therapists/Devices` | ✅ Keep nested — Physio Settings list/revoke UX only |

Do **not** promote these to top-level domains.

### Devices vs Core/Auth ownership ✅

- **Core/Auth** — authoritative `device_fingerprints` lifecycle, login max-device enforcement (`DeviceDetectionService`), session destruction (`RevokeUserSessionsAction`), stale cleanup. Live-device source of truth: `device_fingerprints.session_id`.
- **Therapists/Devices** — therapist self-service presentation (list DTOs + single-device revoke rules + audit); must call Core revoke/stale-cleanup actions — never duplicate.

### Light merges ✅

- ✅ `Contact` + `WaitingList` + `TherapistLeads` → `PublicIntake` (`Submissions/` + `TherapistLeads/`); orphan `WaitingListEntry` stack deleted; one `PublicIntakeServiceProvider`.
- ✅ `Analytics` + `AdminAnalytics` → `Analytics/{Physio,Admin}`; dead 1:1 interfaces removed.
- ✅ `Backups` → `Core/Backup`.

**Do not merge:** PatientPortal↔Patients, Sessions↔Exercises, Finance↔Subscriptions.

---

## Finding 7 — Filament: god-pages, not wrong framework choice ⚠️

**Severity:** High (UX maintainability)

There are **zero** Filament Resources. The product is custom Page + Blade (~33k PHP LOC Filament; large matching Blade). That matches the premium Pattern-A design system — **do not “simplify” by wholesale Resource migration.**

### Largest surfaces (LOC) ⚠️ still fat

| LOC | Path |
|----:|------|
| 1646 | `Admin/Pages/Therapist/TherapistDetails.php` |
| 1527 | `Physio/Pages/PatientsList.php` |
| 1476 | `Physio/Pages/Settings.php` |
| 1367 | `Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php` |
| 1246 | `Physio/Patients/Pages/PatientCaseDetail.php` |
| 1178 | `Physio/Pages/Finance/IncomeStatement.php` |
| 1047 | `Admin/Pages/Patients.php` |
| 950 | `Physio/Patients/Livewire/CaseSessionPanel.php` |

Effective stacks are worse when Page + Concerns combine (medical history / case clinical surfaces approach 2–3k LOC).

### What is already good ✅

Many mutations already call `*Action->execute(...)` / Services after authorize. The problem is **orchestration + UI state + query colocation**, not wholesale domain logic rewritten in Pages. Proven island: `CaseSessionPanel`.

### Cleanup still needed in Pages ⚠️

- ⚠️ Patient portal `Reports` page: raw Eloquent queries + direct updates
- ⚠️ Admin/Physio `ExerciseDetails` (and related write concerns): direct `Exercise::query()`
- ⚠️ Presenters that only wrap `fullName()` / `initials()` (ceremony); `PatientPresenter::hasActiveInjury` still queries repo when relation not loaded
- ⚠️ Stub `PatientFolderStore` (hard-coded sample folders)

### Architecture direction for UI (incremental) ⚠️

1. ⚠️ Split god-pages into nested Livewire islands (proven pattern: `CaseSessionPanel`).
2. ⚠️ Share Admin↔Physio twins only where product is identical (add-patient modal, exercise row mapping, booking field state).
3. Optional Resource **pilot** only for stock Admin CRUD (`Admins`, `Leads`, `ContactSubmissions`) if stock Filament chrome is acceptable there.
4. ✅ **Do not** convert clinical hubs, calendars, income statement, or settings to Resources (decision stands).

---

## Finding 8 — Console / Jobs residual fat ✅

**Severity:** Medium

**Done:** CLI/Job shells now delegate to domain Actions:

| Shell | Action |
|-------|--------|
| `CheckSubscriptionExpiryCommand` | `SendSubscriptionExpiryNotificationsAction` |
| `SendSubscriptionExpiryWhatsAppCommand` | `QueueSubscriptionExpiryWhatsAppMessagesAction` |
| `SendFixedTimeAppointmentRemindersCommand` | `QueueFixedTimeAppointmentRemindersAction` |
| `CleanPhysioExports` / `CleanTherapistExports` | `ExpirePhysioExportsAction` / `ExpireTherapistExportsAction` |
| `ReconcileStuckPhysioExports` / `ReconcileStuckTherapistExports` | matching Actions |
| `ReconcileStorageUsage` | `ReconcileTherapistStorageUsageAction` |
| `AutoDeclineStalePendingReportsAccessJob` | `AutoDeclineStalePendingReportsAccessAction` (via `AuditLogService`) |
| `CloseAppointmentAtEndTimeJob` | `CloseAppointmentAtEndTimeAction` (correlation token + reminder invalidate; not `CompleteAppointmentAction`) |

One-off backfills remain intentionally fat.

---

## Finding 9 — Observers / Models / Core Auth ✅

**Severity:** Low (healthy)

- ✅ Observers found are cache-bust / derived index columns — not hidden business workflows.
- ✅ Models largely avoid query-in-accessor patterns; orchestration lives in Services/Actions. (Presenter query edge: see Finding 7 ⚠️ `PatientPresenter::hasActiveInjury`.)
- ✅ `Core/Auth` vs `Domains/Users` split is sound (session/security vs identity data). Device-session ownership vs `Therapists/Devices` clarified under Finding 6.

No systemic case for event-sourcing or aggregate-root ceremony.

---

## Alternatives considered

| Alternative | Worth it? | Status |
|-------------|-----------|--------|
| Modular monolith / Laravel modules | **No** | — |
| Full hexagonal / ports on every Service | **No** | — |
| CQRS + event sourcing | **No** | ✅ leftover `Queries/` naming debt cleared (Finding 3) |
| Transaction scripts with no Domains | **No** | — |
| Filament Resources everywhere | **No** | — |
| Collapse Action+Service for trivial mutations | **Yes** | ✅ main clusters done (Finding 2); ⚠️ Discount thin Service remains |
| Split god Pages → Livewire islands | **Yes** | ⚠️ open (Finding 7 / P2) |
| Finish 1:1 interface deletion | **Yes** | ✅ complete (`IPasswordRecoveryService` gone) |
| Light domain merges (marketing / analytics / backups) | **Optional** | ✅ done (Finding 6) |

---

## Recommended priority (if continuing simplification)

### P0 — Same architecture, finish the wave

1. ✅ Delete Contact / WaitingList / TherapistLeads / Backups / Whish / Auth `IPasswordRecoveryService` 1:1 interfaces.
2. ✅ Rename TherapistLeads `DTOs/` → `DTO/`; remove 1-field delete DTOs; rename leftover `Queries/` → Services; rename `System_Loggings` → `SystemLoggings`.
3. ✅ Unregister empty ServiceProviders.

### P1 — Layer policy (largest remaining simplification)

4. ✅ Eliminate pass-through Actions in clinical history, finance CRUD, settings updates, appointment status wrappers (Finding 2).
5. ✅ Collapse Service **or** Action for Discount — never both for a one-line create. (`WaitingListService` already deleted with PublicIntake; Discount Actions removed → `DiscountSubscriptionPlanService`.)
6. ✅ Extract fat scheduled commands into Actions/Services (Finding 8).

### P2 — Presentation maintainability

7. ⚠️ Split `TherapistDetails`, `PatientsList`, `Settings`, `PatientCaseDetail`, `IncomeStatement` into workflow islands.
8. ⚠️ Shared AddPatient Livewire; unify exercise payload mapping Admin↔Physio.
9. ⚠️ Move raw Eloquent out of Patient portal / Exercise detail Pages; fix Presenter query / `PatientFolderStore` stub.

### P3 — Shared-kernel discipline

10. ✅ Relocate `SystemLoggings` → `App\Core\Audit`; WhatsApp usage analytics → `Analytics\Admin`.
11. ✅ Create + update billing on orchestrator Actions; `TherapistService` no longer owns payment gateway.
12. ✅ Merge public-intake micro-domains (`PublicIntake`); unify Analytics pair (`Analytics/{Physio,Admin}`); move Backups → `Core/Backup`.

---

## Direct answer

| Question | Answer |
|----------|--------|
| Can this branch’s code still be simplified? | **Yes** — mostly P2 god-pages + remaining layer-policy nits (e.g. Discount). |
| By adopting a **different** architecture? | **No** — not modular packages, not CQRS/ES, not Resources-everywhere, not dropping Domains. |
| What would actually simplify further? | ⚠️ **Split god Filament Pages**; ⚠️ collapse thin Discount Service/Action; keep shared-kernel discipline. |

**Bottom line:** After the `dev` pragmatic-DDD / interface-deletion / Finding 3–6–8 work, remaining value is **page decomposition and shared-kernel discipline inside the current architecture**, not another architecture bet.
