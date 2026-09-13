# Independent branch architecture audit

**Question:** Can the code related to this branch still be simplified using a different architecture?

**Branch under review:** `dev` (vs `main`, plus large in-progress working tree: interface deletion / pragmatic DDD cleanup)

**Method:** Code-only scan of `app/`, `resources/views/filament/` scale, providers, and Filament/Livewire surfaces. **No prior checkpoint docs were used as inputs.** Findings below are from live tree evidence.

**Inventory snapshot (working tree):**

| Layer | Count |
|-------|------:|
| Domain PHP files | ~871 across 23 domains |
| Actions | 178 |
| Services | ~98 |
| Repositories (concrete) | ~52–60 |
| DTOs | 164 |
| PHP interfaces under `app/` | ~17 real interfaces |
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

1. **Finish residual cleanup** from the interface-deletion track (leftover 1:1 Contracts, naming grammar). Empty stub ServiceProviders ✅ removed.
2. **Tighten the layer policy** (stop defaulting every CRUD noun to Action → Service → Repository → DTO).
3. **Split god Filament Pages / fat Concerns** into nested Livewire islands — same architecture style, less coupling.

That is incremental architecture discipline inside Option B, not a different architecture.

---

## What this branch already improved (context only)

Compared to `main`, `dev` is a large simplification wave (~1.3k files touched historically; working tree currently shows ~546 modified + ~114 deleted, heavily concentrated on deleting 1:1 `I*Repository` / `I*Service` interfaces and typing concretes).

That direction is correct. This audit asks what **still** remains after that wave.

---

## Finding 1 — Leftover 1:1 interfaces ✅ (mostly)

**Severity:** High (clarity) / Low (runtime)

**Almost done.** Only `IPasswordRecoveryService` remains as a 1:1 delete-candidate.

### Delete-candidates (one concrete impl, no alt driver)

| Interface | Path | Status |
|-----------|------|--------|
| `IContactSubmissionRepository` (+ ReadStatus) | `Contact/.../Contracts/` | ✅ gone |
| `IContactSubmissionService` / `AdminService` | `Contact/.../Contracts/` | ✅ gone |
| `IWaitingListEntryRepository` / `IWaitingListService` | `WaitingList/.../Contracts/` | ✅ gone |
| `ITherapistLeadRepository` | `TherapistLeads/.../Contracts/` | ✅ gone |
| `BackupRepositoryInterface` / `DatabaseDumpServiceInterface` | `Backups/` | ✅ gone |
| `IWhishCheckoutService` | `Subscriptions/Whish/.../Contracts/` | ✅ gone |
| `IPasswordRecoveryService` | `Core/Auth/Contracts/` | still present (1:1) |

Providers that still have **real** boot work (rate limiters / commands) — keep:
`ContactServiceProvider`, `WaitingListServiceProvider`, `BackupServiceProvider`.

### Keep (polymorphic / multi-impl seams)

| Interface | Why keep |
|-----------|----------|
| `IMessageChannel` | Channel drivers |
| `ISubscriptionPaymentGateway` | Payment driver seam |
| `ITurnstileService` | Prod vs test/no-op stub |
| `NotifiableEvent` / `NotificationRecipient` / `ProvidesNotificationMetadata` | Event contracts, not 1:1 repos |

**Architecture implication:** None new. Completing the same policy already adopted on this branch. Remaining 1:1: `IPasswordRecoveryService` only.

---

## Finding 2 — Triple stack for trivial CRUD (biggest remaining domain win)

**Severity:** High

~40+ Actions are pure pass-throughs (`Action → one Service method`). Dense clusters:

- **Clinical history:** Medication / MedicalHistory / SurgicalHistory / Rehabilitation × Create/Update/Delete
- **Appointments status:** Cancel / Complete / MarkNoShow / Delete
- **Finance:** Transaction + CustomCategory CRUD
- **Settings:** UpdateGeneral / Notification / ActivationLimit
- **WaitingList / Contact submit:** Action → Service → Repository (4 hops for a create)

Example shape (representative):

```php
// DeleteMedicationAction — only forwards
public function execute(MedicationHistory $medication): void
{
    $this->medicationService->delete($medication);
}
```

Some Services are themselves near pass-throughs to repositories (e.g. `DiscountSubscriptionPlanService`, `WaitingListService`).

### Layer policy change (not a new paradigm)

| Case | Prefer |
|------|--------|
| Multi-step / multi-table / payment / events / locks | **Action** (may call Services/Repos) |
| Non-trivial domain rules on one aggregate | **Service** (Livewire calls Service after authorize) |
| Trivial single-field / single-record update | Direct Eloquent or Repository — **no** Action+DTO theatre |
| Complex reads / filters / aggregates | **Repository** (keep — these earn their keep) |

**Do not adopt CQRS-lite or a command bus** — the stack is already command-heavy.

**Keep fat/query repos:** `PatientRepository` (~1k LOC), `AnalyticsRepository`, `AppointmentRepository`, `NotificationRepository`, `TransactionRepository`. Deleting those would make Filament Pages worse.

---

## Finding 3 — DTO / folder grammar leftovers ✅

**Severity:** Medium

**Done:**
- Removed 1-field ID / filter wrapper DTOs; Actions/Services now take primitives (`int $id`, `?string $search`, `?string $sleepPattern`):
  `DeleteTherapistLeadData`, `DeleteContactSubmissionDTO`, `DeleteSubscriptionPlanDTO`, `DeleteExerciseData`, `UpdatePatientSleepPatternData`, `WaitingListFilterData`.
- Renamed TherapistLeads `DTOs/` → `DTO/`.
- Renamed leftover `Queries/` to Services (or folded into existing Service):
  - `LoadTherapistAdminDetailQuery` → `TherapistAdminDetailService`
  - `GetIncomeStatementPeriodReportQuery` → `IncomeStatementReportService`
  - `GetTherapistExportStatusQuery` → `TherapistExportStatusService`
  - `GetCasePainChartQuery` → folded into `PainProgressionService`
- Renamed domain `System_Loggings` → `SystemLoggings` (folder grammar; shared-kernel relocation remains Finding 5 / P3).

---

## Finding 4 — Empty / stub ServiceProviders ✅

**Severity:** Low

**Done:** Unregistered and deleted empty shells:
`AdminAnalytics`, `Appointment`, `Devices`, `Finance`, `Injury`, `Patient`, `PatientPortal`, `Session`, `Storage`, `Template` ServiceProviders.

`PatientPortalActivationService` now relies on container auto-wiring (singleton registration was unnecessary for a stateless service).

**Still registered (not stubs — real boot work; keep):**
`ContactServiceProvider` (contact rate limiter), `WaitingListServiceProvider` (waiting-list rate limiter), `BackupServiceProvider` (registers backup console command).

`TherapistLeadsServiceProvider` ✅ already removed with its 1:1 interface.

---

## Finding 5 — Shared-kernel leakage (not solved by packaging)

**Severity:** High (discipline) / Wrong fix if treated as “new architecture”

### `SystemLoggings`

- ~72 domain files call `AuditLogService` directly (~264 touches).
- Acts as a shared sink, not a bounded context.
- Misplaced analytics coupling exists inside the domain (e.g. WhatsApp usage vs AdminAnalytics date resolver).

**Simplify inside current architecture:** treat audit/error logging as **Core** or a true shared kernel; prefer domain events → listeners where atomicity allows (some listeners already exist). Folder renamed `System_Loggings` → `SystemLoggings` (Finding 3); relocation still open.

### `Users`

- Highest fan-in (~157). Expected for Laravel identity.
- Risk is growing more cross-domain “user workflow” services inside clinical domains — keep Users as identity kernel only.

### Therapists ↔ Subscriptions

- Intentional orchestrators remain (`CreateTherapistWithSubscriptionAction`, billing paths in `TherapistService`).
- Payment atomicity is a poor fit for “events only.”
- **Simplify:** one explicit billing/create orchestrator entry point; do not invent a modular package boundary just for this.

**Would Composer modules / `nwidart/laravel-modules` help?** No — same edges, more ceremony.

---

## Finding 6 — Nested packages: mostly justified

| Nested package | Verdict |
|----------------|---------|
| `Subscriptions/Whish` | Keep — payment anti-corruption layer |
| `Subscriptions/Addons` | Keep — separate catalog/lifecycle |
| `Therapists/Devices` | Keep UX listing/revoke; clarify overlap with `Core/Auth` device fingerprint/session |

Do **not** promote these to top-level domains.

Optional light merges (tidiness only, not architecture change):

- `Contact` + `WaitingList` + `TherapistLeads` → public intake / marketing
- `Analytics` + `AdminAnalytics` → one analytics domain with panel-specific services
- `Backups` → `Core` or `Storage`

**Do not merge:** PatientPortal↔Patients, Sessions↔Exercises, Finance↔Subscriptions.

---

## Finding 7 — Filament: god-pages, not wrong framework choice

**Severity:** High (UX maintainability)

There are **zero** Filament Resources. The product is custom Page + Blade (~33k PHP LOC Filament; large matching Blade). That matches the premium Pattern-A design system — **do not “simplify” by wholesale Resource migration.**

### Largest surfaces (LOC)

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

### What is already good

Many mutations already call `*Action->execute(...)` after authorize. The problem is **orchestration + UI state + query colocation**, not wholesale domain logic rewritten in Pages.

### Cleanup still needed in Pages

- Patient portal `Reports` page: raw Eloquent queries + direct updates
- Admin/Physio `ExerciseDetails`: direct `Exercise::query()`
- Presenters that only wrap `fullName()` / `initials()` (ceremony); fix any Presenter that queries (`PatientPresenter::hasActiveInjury` risk)
- Stub `PatientFolderStore` (hard-coded sample folders)

### Architecture direction for UI (incremental)

1. Split god-pages into nested Livewire islands (proven pattern: `CaseSessionPanel`).
2. Share Admin↔Physio twins only where product is identical (add-patient modal, exercise row mapping, booking field state).
3. Optional Resource **pilot** only for stock Admin CRUD (`Admins`, `Leads`, `ContactSubmissions`) if stock Filament chrome is acceptable there.
4. **Do not** convert clinical hubs, calendars, income statement, or settings to Resources.

---

## Finding 8 — Console / Jobs residual fat

**Severity:** Medium

Thin commands that delegate (good) coexist with fat scheduled CLIs that still own orchestration:

- `CheckSubscriptionExpiryCommand` (~224 LOC)
- `SendSubscriptionExpiryWhatsAppCommand`
- `SendFixedTimeAppointmentRemindersCommand` (cross-domain)
- Export reconcile/clean commands

Jobs: most export/reminder jobs correctly call Actions; outliers put workflow inline (`AutoDeclineStalePendingReportsAccessJob` even bypasses `AuditLogService` with raw `AuditLog::create`; `CloseAppointmentAtEndTimeJob` mutates status without `CompleteAppointmentAction`).

**Simplify:** CLI/Job shells → domain Action/Service. One-off backfills may stay fat.

---

## Finding 9 — Observers / Models / Core Auth

**Severity:** Low (healthy)

- Observers found are cache-bust / derived index columns — not hidden business workflows.
- Models largely avoid query-in-accessor patterns; orchestration lives in Services/Actions.
- `Core/Auth` vs `Domains/Users` split is sound (session/security vs identity data). Clarify device-session ownership vs `Therapists/Devices`.

No systemic case for event-sourcing or aggregate-root ceremony.

---

## Alternatives considered

| Alternative | Worth it? | Why |
|-------------|-----------|-----|
| Modular monolith / Laravel modules | **No** | Folder boundaries already exist; packages won’t fix audit fan-in or god-pages |
| Full hexagonal / ports on every Service | **No** | This branch is correctly deleting that debt |
| CQRS + event sourcing | **No** | Fights Filament/Eloquent; leftover `Queries/` are naming debt only |
| Transaction scripts with no Domains | **No** | Would re-bloat Filament Pages |
| Filament Resources everywhere | **No** | Conflicts with custom Blade / Pattern A; high rewrite cost |
| Collapse Action+Service for trivial mutations | **Yes** | Highest remaining domain leverage |
| Split god Pages → Livewire islands | **Yes** | Highest remaining UI leverage |
| Finish 1:1 interface deletion | **Yes** | Completes current branch policy |
| Light domain merges (marketing / analytics / backups) | **Optional** | Tidiness only |

---

## Recommended priority (if continuing simplification)

### P0 — Same architecture, finish the wave

1. ✅ Delete Contact / WaitingList / TherapistLeads / Backups / Whish 1:1 interfaces. Remaining: `IPasswordRecoveryService` only.
2. ✅ Rename TherapistLeads `DTOs/` → `DTO/`; remove 1-field delete DTOs; rename leftover `Queries/` → Services; rename `System_Loggings` → `SystemLoggings`.
3. ✅ Unregister empty ServiceProviders.

### P1 — Layer policy (largest remaining simplification)

4. Eliminate pass-through Actions in clinical history, finance CRUD, settings updates, appointment status wrappers (~40–60 files).
5. Collapse Service **or** Action for Discount / WaitingList — never both for a one-line create.
6. Extract fat scheduled commands into Actions/Services.

### P2 — Presentation maintainability

7. Split `TherapistDetails`, `PatientsList`, `Settings`, `PatientCaseDetail`, `IncomeStatement` into workflow islands.
8. Shared AddPatient Livewire; unify exercise payload mapping Admin↔Physio.
9. Move raw Eloquent out of Patient portal / Exercise detail Pages.

### P3 — Shared-kernel discipline

10. Relocate `SystemLoggings` toward Core / shared kernel; migrate new audit writes toward events where safe.
11. Single create-therapist-with-billing orchestrator; shrink billing out of `TherapistService`.
12. Optional: merge public-intake micro-domains; unify Analytics pair.

---

## Direct answer

| Question | Answer |
|----------|--------|
| Can this branch’s code still be simplified? | **Yes.** |
| By adopting a **different** architecture? | **No** — not modular packages, not CQRS/ES, not Resources-everywhere, not dropping Domains. |
| What would actually simplify further? | Finish leftover interface/provider debt; **stricter Action vs Service rules**; **split god Filament Pages**; shared-kernel discipline for Users/Audit. |

**Bottom line:** After the `dev` pragmatic-DDD / interface-deletion work, remaining value is **discipline and page decomposition inside the current architecture**, not another architecture bet.
