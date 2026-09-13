# Independent branch architecture audit

**Question:** Can the code related to this branch still be simplified using a different architecture?

**Branch under review:** `dev` (vs `main`, plus large in-progress working tree: interface deletion / pragmatic DDD cleanup)

**Method:** Code-only scan of `app/`, `resources/views/filament/` scale, providers, and Filament/Livewire surfaces. **No prior checkpoint docs were used as inputs.** Findings below are from live tree evidence.

**Status legend:** ✅ done · ⚠️ remaining / open · ⏭️ skipped / defer

**Inventory snapshot (working tree — live rescan 2026-09-13 #5, post fat-pages 0–24 + Finding 12b–d):**

| Layer | Count |
|-------|------:|
| Top-level Domains | **18** |
| Domain Actions | **106** |
| Domain Services | **81** |
| Domain Repositories | **51** (concrete; no `I*Repository`) |
| PHP interfaces under `app/` | **3** polymorphic only (`IMessageChannel`, `ISubscriptionPaymentGateway`, `ITurnstileService`) + Notifications event contracts |
| Filament PHP LOC | ~**35.6k** across **138** files |
| Filament `Resource` classes | **0** |
| Heuristic residual pure pass-through Actions | **0** open wave (Finding 10 ✅); NameCasing wrappers folded into Services (Finding 12d ✅) |
| Tracked category-E cross-domain imports | **65** (allowlist **65** — drift cleared, Finding 12c ✅) |
| Fat-pages plan | Phases **0–24 ✅** (`docs/[01] Checkpoints/✅filament pages/`) |

---

## Verdict (short)

**No — do not switch architectures.**

The current pragmatic Laravel + DDD shape (Actions / Services / Repositories / Events / Filament Pages) still fits this product. A modular monolith, full hexagonal ports everywhere, CQRS/event-sourcing, or a Filament Resources rewrite would **add** cost without removing the real leftover smells.

**Yes — there is still simplification left**, but it is:

1. ✅ Finish residual cleanup from the interface-deletion track (naming grammar, empty stub ServiceProviders, light domain merges). ✅ `IPasswordRecoveryService` removed.
2. ✅ Pass-through Action clusters collapsed (Findings 2 + 10); Discount stack collapsed.
3. ⚠️ **Residual fat Filament composition** (Finding 7 + Finding **12a** composed-LOC only) — fat-pages Phases **0–24 ✅**; portal Eloquent ✅ cleared (`Reports`/`Profile`/`CaseDetail`/`TherapistDetail` + Exercise details); Exercise twins shared ✅ (12b). Optional further composed islands remain (e.g. `SubscriptionPlans`, reminders Concern).
4. ✅ **Shared-kernel discipline** — `SystemLoggings` → `Core/Audit`; billing out of `TherapistService` into orchestrator Actions.
5. ✅ **Finding 12b–d closed** — category-E drift fixed (`PatientDocumentService`); Exercise catalog/document Concerns shared; NameCasing/thin Action wrappers folded. **12e** thin clinical façades stay (intentional).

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

✅ **Discount stack:** deleted pass-through Discount Actions **and** thin `DiscountSubscriptionPlanService`; `PlanDetails` calls `DiscountSubscriptionPlanRepository` for trivial create/status (Finding 2 / P1 #5).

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
- ✅ Renamed domain `System_Loggings` → `SystemLoggings`, then relocated to **`App\Core\Audit`** (Finding 5 / P3 #10 ✅ — no domain folder remains).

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

## Finding 7 — Filament: god-pages, not wrong framework choice ⚠️ (partial — composed-LOC only)

**Severity:** High (UX maintainability) historically — **domain extraction + presentation islands Phases 0–24 ✅**; portal/exercise Eloquent ✅ cleared; residual work is **optional composed-LOC islands (Finding 12a)** only.

There are **zero** Filament Resources. The product is custom Page + Blade (~**35.6k** PHP LOC Filament). That matches the premium Pattern-A design system — **do not “simplify” by wholesale Resource migration.**

Cross-track: `docs/[01] Checkpoints/✅filament pages/[01] phased-fat-pages-plan.md` — Phases **0–24 ✅**.

### Progress on formerly largest surfaces ✅

| Was (~audit start) | Now (live) | Path | Status |
|-------------------:|-----------:|------|--------|
| ~1646 | **420** | `Admin/Pages/Therapist/TherapistDetails.php` | ✅ thinned (Phase 4 + 12 tabs) |
| ~1527 | **687** | `Physio/Pages/PatientsList.php` | ✅ thinned (Phase 1 + 13 modal island) |
| ~1476 | **127** | `Physio/Pages/Settings.php` | ✅ thinned (Phase 8 + 14 tabs) |
| ~1246 | **652** | `Physio/Patients/Pages/PatientCaseDetail.php` | ✅ thinned (Phase 6 + 16 field modals) |
| ~1178 / 1167 | **593** | `Physio/Pages/Finance/IncomeStatement.php` | ✅ thinned (Phase 5 + 17 table island) |
| ~1047 | **338** | `Admin/Pages/Patients.php` | ✅ thinned (Phase 1 + 18 `AdminPatientModal`) |
| ~949 | **464** | `Physio/Patients/Livewire/CaseSessionPanel.php` | ✅ thinned (Phase 6 + 18 payment/exercise modals) |
| ~846 | **23** | `Physio/Concerns/ManagesAddPatientModal.php` | ✅ facade (Phase 19) |
| ~803 | **394** | `Admin/Pages/Therapist/Therapists.php` | ✅ thinned (Phase 20 create modal) |
| ~792 | **765** (moved) | `Physio/Livewire/Concerns/ManagesAppointmentBooking.php` | ✅ absorbed into booking modal package (Phase 21) |
| ~757 / ~740 | **225** / **423** | `ManagesAssignedTemplates` / `EditTemplate` | ✅ thinned (Phase 22) |
| ~1366 god Concern | **split** | `ManagesPatientSubjectiveSections` | ✅ gone — remapped to overview / clinical / identity Concerns (Phase 2 + 15) |
| portal/exercise Eloquent | **cleared** | Patient `Reports`/`Profile`/`CaseDetail`/`TherapistDetail` + Admin/Physio `ExerciseDetails` | ✅ Phase 23 + portal mount follow-up (`PatientPortalService` / Repository) |

### Still largest / remaining fat ⚠️ (optional)

**Single-file LOC (live 2026-09-13 #5):**

| LOC | Path | Note |
|----:|------|------|
| 765 | `Physio/Livewire/Concerns/ManagesAppointmentBooking.php` | ✅ Phase 21 absorbed; still large form-state concern |
| 764 | `Physio/Concerns/ManagesIncomeStatementTransactions.php` | ✅ island; still large |
| 712 | `Admin/Pages/SubscriptionPlans.php` | ⚠️ admin catalog surface (outside fat-pages Phase 24) |
| 711 | `Admin/Concerns/ManagesAdminPatientModal.php` | ✅ Phase 18/19 twin; still sizable |
| 687 | `Physio/Pages/PatientsList.php` | ✅ thinned; still sizable |
| 671 | `Physio/Concerns/ManagesPhysioSettingsReminders.php` | ⚠️ settings tab remnant |
| 652 | `Physio/Patients/Pages/PatientCaseDetail.php` | ✅ thinned page; see composed LOC |
| 651 | `Admin/Pages/PlanDetails.php` | ⚠️ admin plan surface |
| 650 | `Physio/Pages/Appointments.php` | ✅ calendar shell (booking modal package separate) |
| 644 | `Admin/Pages/Templates.php` | ⚠️ admin templates |
| 629 | `Physio/Patients/Concerns/ManagesPatientCaseFieldModals.php` | ✅ extracted island; still sizable |

**Composed surfaces (page + used Concerns / islands — the real size signal; live #5):**

| ~Effective LOC | Surface |
|---------------:|---------|
| ~2200 | `PatientCaseDetail` + field modals / fill / assigned templates / case documents |
| ~2000 | Physio `Settings` + locations / profile / reminders / security tabs |
| ~1643 | `PatientMedicalHistory` + clinical-history Concerns + section islands |
| ~1469 | Physio `Appointments` + booking modal package |
| ~1357 | `IncomeStatement` + transactions concern |
| ~1829 | Admin `TherapistDetails` + profile / quota / subscription / WhatsApp (unchanged estimate) |

Page-only LOC understates maintainability cost — prefer measuring **composed** LOC when prioritizing splits.

### What is already good ✅

- Many mutations call Services / multi-step Actions after authorize.
- Proven islands: `CaseSessionPanel` + session payment/exercise modals, Settings tabs, TherapistDetails tabs, IncomeStatement transactions table, patient field modals, add-patient modals (Physio + Admin), Admin Therapists create modal, appointment booking modal package, template fill/edit splits.
- Fat-pages plan domain phases (0–9) and presentation splits (**10–24**) marked complete in that checkpoint.

### Cleanup still needed in Pages ⚠️

- ✅ Patient portal **mount Eloquent**: `CaseDetail` / `TherapistDetail` — Service/Repo reads (follow-up to Phase 23)
- ✅ Patient portal `Reports` / `Profile` + Admin/Physio `ExerciseDetails` — Phase 23 (Service/Repo reads)
- ⚠️ Other bounded Eloquent-in-UI (when touched): find-before-authorize patterns — fold behind Services/Repos
- ✅ Domain Presenters: **no DB access** (`PatientPresenter::hasActiveInjury` in-memory only) — Finding 9
- ✅ Stub `PatientFolderStore` **removed** (Phase 24 option 2 — delete unused folder UI; no fake catalog ids)
- ✅ Admin↔Physio Exercise twins — shared `ProvidesExerciseCatalogOptions` + `MapsExerciseDocumentRows` (Finding 12b)

### Architecture direction for UI (incremental)

1. ✅ Fat-pages Phases 18–23 shipped (session modals, add-patient facade, Therapists list, booking absorb, templates, portal/exercise Eloquent).
2. ✅ Phase 24 — `PatientFolderStore` stub UI deleted (option 2).
3. ✅ Patient portal `CaseDetail` / `TherapistDetail` mount Eloquent → `PatientPortalService` / Repository.
4. ✅ Exercise twins shared (Finding 12b).
5. ⚠️ Optional further composed-LOC islands (`SubscriptionPlans`, reminders Concern, medical-history stack) — Finding **12a** only; **not** required to close Finding 7’s planned wave.
6. Optional Resource **pilot** only for stock Admin CRUD if stock Filament chrome is acceptable.
7. ✅ **Do not** convert clinical hubs, calendars, income statement, or settings to Resources (decision stands).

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
| `CloseAppointmentAtEndTimeJob` | `CloseAppointmentAtEndTimeAction` (correlation token + reminder invalidate; not interactive `AppointmentService::complete`) |

One-off backfills remain intentionally fat.

---

## Finding 9 — Observers / Models / Core Auth ✅

**Severity:** Low (healthy)

- ✅ Observers found are cache-bust / derived index columns — not hidden business workflows.
- ✅ Models largely avoid query-in-accessor patterns; orchestration lives in Services/Actions.
- ✅ `PatientPresenter::hasActiveInjury` is in-memory only (no repository fallback). Callers that need DB checks use `PatientRepository::hasActiveInjury`; patient-info summary uses `$activeCasesCount`.
- ✅ `PatientFolderStore` deleted (Phase 24); no hard-coded folder catalog in production.
- ✅ `Core/Auth` vs `Domains/Users` split is sound (session/security vs identity data). Device-session ownership vs `Therapists/Devices` clarified under Finding 6.

No systemic case for event-sourcing or aggregate-root ceremony.

---

## Finding 10 — Residual pass-through Actions (wave 2) ✅

**Severity:** Medium (layer discipline — same policy as Finding 2)

**Resolved (2026-09-13):** Folded ~**27** pure `execute()` → one Service/Repository pass-throughs. Callers (Filament + tests) now authorize on Page → matching `*Service`. Action classes deleted.

### Clusters folded ✅

| Cluster | Folded into |
|---------|-------------|
| Subscriptions plans / assign / cancel | `SubscriptionPlanService`, `TherapistSelfSubscriptionService`, `TherapistSubscriptionCancellationService`, `TherapistSubscriptionAssignmentService` (`AssignPlanSubscriptionWithOptionalExtraDaysAction` kept — multi-step) |
| Sessions CRUD + exercise-in-session | `SessionService`, `SessionExerciseService` |
| Templates assignments / answers | `FormEntryService` (`setAssignmentActive` for unassign); orphan `DeleteCustomTemplateAction` deleted (UI already used `TemplateService`) |
| Therapists location / quota / status | `TherapistLocationService`, `TherapistQuotaLimitService`, `TherapistService` |
| Thin upload wrappers | Inner `UploadPatientDocumentAction` / `UploadInjuryDocumentAction` deleted; outer `*FileAction` → `PatientDocumentService` / `InjuryDocumentService` |
| Other | `AppointmentService::revertToScheduled`, `InjuryService::updateCase`, `AccountActivationService::sendPatientActivationData` |

### Minor Action→Repo orphans ✅

- `DeleteTherapistLeadAction` — deleted; Admin `Leads` uses `TherapistLeadRepository` + `ModelNotFoundException`.
- `DeleteCustomTemplateAction` — deleted (unused by Filament).

### Keep (not pass-through)

- Multi-step / payment / NameCasing / dedup Actions (`CreateAppointmentAction`, `RecordSessionPaymentAction`, `AssignPlanSubscriptionWithOptionalExtraDaysAction`, create-therapist-with-billing, guardian/activation workflows, exports, outer upload `*FileAction`s).

**Architecture implication:** Still **not** a reason for CQRS, modules, or Resources. Finding 2 policy continues: authorize on Page → Service for single-aggregate mutations.

---

## Finding 11 — Independent rescan notes (2026-09-13) ⚠️ / ✅

**Method:** Fresh code-only scan of `app/` + Filament LOC; prior checkpoint prose not used as evidence.

| Check | Result |
|-------|--------|
| Switch architecture? | ✅ **No** — Option B still correct |
| 1:1 `I*Repository` / `I*Service` left? | ✅ **None** delete-candidates (keep polymorphic: `IMessageChannel`, `ISubscriptionPaymentGateway`, `ITurnstileService` + Notifications event contracts) |
| `DTOs/` / `Queries/` domain folders? | ✅ **None** |
| Empty stub providers? | ✅ PublicIntake / Analytics / Backup providers retain real boot work |
| Discount Action+Service theatre? | ✅ Collapsed — `PlanDetails` uses `DiscountSubscriptionPlanRepository` for trivial writes |
| Thin Service→Repo (no rules) | ⏭️ **Skipped for now** — `PatientDocumentService` stays as read/row-write/signed-URL façade; outer `*FileAction` owns quota/audit. Collapse only if upload/delete is rewritten |
| Fat UI | ✅ Phases 0–24 complete; composed-LOC remnants optional (Finding 7 / 12a) |
| Pass-through Actions | ✅ Wave 2 folded — Finding 10 (~27 Actions deleted; callers → Services) |
| Raw Eloquent in Pages | ✅ Patient portal CaseDetail/TherapistDetail mounts cleared; Reports/Profile + Exercise details ✅ Phase 23 |
| Hard-coded patient folders | ✅ Removed with Phase 24 (option 2 — delete stub UI) |
| Follow-up rescan | → **Finding 12** |

---

## Finding 12 — Independent rescan #2 (2026-09-13) ✅

**Question re-asked:** Can this branch’s code be simplified by adopting a **different** architecture?

**Method:** Fresh code-only scan of `app/` (Domains + Filament sizes + interface/DTO/Queries folders + category-E scanner vs allowlist). Prior checkpoint prose not used as evidence.

### Verdict ✅

**No — do not switch architectures.** Live tree still matches pragmatic Option B:

| Alternative | Worth it? | Live evidence |
|-------------|-----------|---------------|
| Modular monolith / Laravel modules | **No** | 18 domain folders; no `modules/` package; packaging would not shrink composed Filament |
| Full hexagonal / ports on every Service | **No** | Only 3 polymorphic `I*`; **0** `I*Repository` / 1:1 `I*Service` |
| CQRS + event sourcing | **No** | **0** `Queries/` / aggregates / event-store; Events are workflow/audit hooks |
| Filament Resources everywhere | **No** | **0** Resources; UI is custom Pages + Concerns + islands |
| Drop Domains → transaction scripts | **No** | Multi-step Actions still earn keep; pass-through waves ✅ |

### What is still simplifiable (same Option B)

| ID | Severity | Finding | Evidence | Prefer |
|----|----------|---------|----------|--------|
| **12a** | High | **Composed** Filament surfaces still huge after page thin-down | Settings ~2000, CaseDetail stack ~2200, MedicalHistory ~1643 (live #5) | Optional further islands; fat-pages **0–24 ✅**; measure composed LOC (Finding 7) |
| **12b** | Medium | Admin↔Physio **Exercise** twins | ✅ Shared `ProvidesExerciseCatalogOptions` + `MapsExerciseDocumentRows`; live LOC Admin Exercises **533** / Details **505** vs Physio **449** / **420** | Panel-specific write Concerns remain (`HandlesAdminExercisePayload` / `HandlesPhysioExerciseWrite`) |
| **12c** | Medium | Category-E **allowlist drift** | ✅ `PatientPortalService` → `PatientDocumentService::countForUserIds`; allowlist **65/65**, drift **0** | — |
| **12d** | Low | Residual **NameCasing / thin Action** wrappers | ✅ Folded: Template NameCasing → `TemplateService`; location create/update Actions deleted; role + password → `UserService` | — |
| **12e** | Low / skip | Clinical-history **Services** are thin façades | `MedicalHistoryService` / `MedicationService` / `SurgicalHistoryService` / `RehabilitationService` (~78–101 LOC, mostly repo forwards) after Finding 2 Action collapse | Same stance as `PatientDocumentService` (Finding 11 skipped) — keep as Page API façade |

### Explicit non-findings (do not chase)

- **Notifications / Settings / Storage / AccountActivation** Service imports across domains — intentionally **excluded** by `CrossDomainImportScanner` as hubs/infra (not new illegal coupling).
- **Observers / query-in-accessors / VO folders / ES** — still healthy / absent (Finding 9).
- Pure pass-through Action waves — still ✅ (Finding 10).

**Architecture implication:** Remaining value is optional composed-LOC islands (12a) and intentional thin clinical façades (12e), **not** a different architecture. Findings 12b–d ✅.

---

## Alternatives considered

| Alternative | Worth it? | Status |
|-------------|-----------|--------|
| Modular monolith / Laravel modules | **No** | — |
| Full hexagonal / ports on every Service | **No** | — |
| CQRS + event sourcing | **No** | ✅ leftover `Queries/` naming debt cleared (Finding 3) |
| Transaction scripts with no Domains | **No** | — |
| Filament Resources everywhere | **No** | — |
| Collapse Action+Service for trivial mutations | **Yes** | ✅ Finding 2 + Discount + Finding 10 wave 2 done |
| Split god Pages → Livewire islands | **Yes** | ✅ fat-pages Phases 0–24 (Finding 7); ⚠️ optional composed-LOC only (Finding 12a); Exercise twins shared ✅ (12b) |
| Finish 1:1 interface deletion | **Yes** | ✅ complete |
| Light domain merges (marketing / analytics / backups) | **Optional** | ✅ done (Finding 6) |
| Eventize all hub Service calls (Notifications/Storage) | **No** | Scanner hubs by design; non-hub category-E (Finding 12c ✅) |

---

## Recommended priority (if continuing simplification)

### P0 — Same architecture, finish the wave

1. ✅ Delete Contact / WaitingList / TherapistLeads / Backups / Whish / Auth `IPasswordRecoveryService` 1:1 interfaces.
2. ✅ Rename TherapistLeads `DTOs/` → `DTO/`; remove 1-field delete DTOs; rename leftover `Queries/` → Services; rename `System_Loggings` → `SystemLoggings`.
3. ✅ Unregister empty ServiceProviders.

### P1 — Layer policy

4. ✅ Eliminate pass-through Actions in clinical history, finance CRUD, settings updates, appointment status wrappers (Finding 2).
5. ✅ Collapse Service **or** Action for Discount — never both for a one-line create.
6. ✅ Extract fat scheduled commands into Actions/Services (Finding 8).
7. ✅ Residual pass-through wave 2 — Sessions / Templates / Subscription plan CRUD / Therapist location-quota (Finding 10).

### P2 — Presentation maintainability

8. ✅ Fat-pages Phases **18–23** — session modals, add-patient facade, Admin Therapists list, booking absorb, templates, portal Reports/Profile + Exercise Eloquent.
9. ✅ **Phase 24** — deleted `PatientFolderStore` stub folder UI (option 2).
10. ⚠️ Optional: continue splitting by **composed** LOC (`SubscriptionPlans`, reminders Concern, medical-history stack) — Finding **12a** only.
11. ✅ Deeper Admin↔Physio share for **Exercises/ExerciseDetails** twins (Finding 12b) — catalog options + document row mapping Concerns.
12. ✅ Move raw Eloquent out of Patient portal mounts (`CaseDetail` / `TherapistDetail`) — Service/Repo follow-up to Phase 23.
13. ✅ Fix category-E drift: `PatientPortalService` → `PatientDocumentService` (Finding 12c).
14. ✅ Fold NameCasing location/template Actions + role/password thin Actions into Services (Finding 12d); leave clinical-history thin Services (12e).

**Fat Filament already done (do not re-open):** ✅ TherapistDetails, Settings, PatientsList, PatientCaseDetail, IncomeStatement, Admin Patients + CaseSessionPanel modals, subjective god-Concern split, Add-Patient facade, Admin Therapists create modal, booking Concern absorb, assigned templates + EditTemplate, portal Reports/Profile/CaseDetail/TherapistDetail + Exercise details Eloquent, PatientFolderStore stub removal, Exercise twin share (12b); fat-pages Phases **0–24**.

### P3 — Shared-kernel discipline

15. ✅ Relocate `SystemLoggings` → `App\Core\Audit`; WhatsApp usage analytics → `Analytics\Admin`.
16. ✅ Create + update billing on orchestrator Actions; `TherapistService` no longer owns payment gateway.
17. ✅ Merge public-intake micro-domains (`PublicIntake`); unify Analytics pair (`Analytics/{Physio,Admin}`); move Backups → `Core/Backup`.

---

## Direct answer

| Question | Answer |
|----------|--------|
| Can this branch’s code still be simplified? | **Yes** — optional composed Filament LOC only (Finding **12a**); Findings **12b–d** ✅. |
| By adopting a **different** architecture? | **No** — not modular packages, not CQRS/ES, not Resources-everywhere, not dropping Domains, not ports-on-everything. |
| What would actually simplify further? | ⚠️ Same Option B: optional composed-LOC islands (Finding 12a); clinical-history façades stay (12e). |

**Bottom line:** Independent rescan **#5** confirms the branch does **not** need a new architecture. Domain/provider/interface/shared-kernel/pass-through waves and fat-pages Phases **0–24** are ✅. Portal mount Eloquent + Findings **12b–d** ✅. Remaining value is **optional composed Filament LOC (12a)** inside Option B.
