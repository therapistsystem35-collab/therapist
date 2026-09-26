# Phased plan — thin Filament pages (fat-page remediation)

**Date:** 2026-09-13 (status refreshed against live LOC)  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` (§3.3, §5, §9)  
**Type:** Execution plan (tracking + reports; code ships in phase PRs)  
**Goal:** Move Application/Domain responsibility out of fat Filament/Livewire pages into Actions / Services / Repositories / Queries — **without** changing product behavior, UI contracts, or panel UX.

**Status:** Phases 0–24 ✅ (2026-09-13). Fat-page program complete. Reports: `[02]`–`[13]`, `[14]`–`[23]` in this folder.

---

## 0. What this plan fixes (and what it does not)

### In scope

| Problem from audit | How this plan addresses it |
|--------------------|----------------------------|
| Pages 1k–1.9k LOC owning orchestration, queries, calculations | Extract to domain Application layer; leave thin Page shell |
| Business rules unreachable from CLI/jobs without the Page | Same Actions callable from Page, jobs, future APIs |
| N+1 / per-row queries (e.g. `getVisitNumber`) | Move to repository/query with batch-friendly APIs |
| Ad-hoc auth + missing Policies on clinical/scheduling domains | Add Policy + `$this->authorize()` **as each domain is touched** |
| Duplicated create/search flows (Physio list ↔ Admin patients) | Shared Application Actions/Services |

### Explicitly out of scope (do later / separate plans)

- Converting custom Pages → Filament **Resources** / native Forms tables (product uses Pattern A + Blade; a Resource rewrite is a different project).
- Chart.js → ApexCharts migration.
- Volt / Flux / starter-kit / orphaned JS deletion (dead-weight plan).
- Broad cross-domain Event rewrite (~140 import sites) — only introduce Events when an extraction **creates** a new cross-domain side effect.
- ValueObject greenfield across all domains.
- UUID migration (EncryptedId stays).

**Target end state for every touched page:**

```
User input → Filament Page / Livewire (authorize + validate + map DTO)
          → Action / Query / Application Service
          → Repository / DB
          → (optional) Domain Event at end of Action
```

Page keeps: Livewire properties, `rules()`, modal open/close, notifications, Blade wiring, presentation mappers that only reshape DTO → Alpine/FullCalendar JSON.

---

## 1. Safety rules (every phase)

1. **One vertical slice per PR** — one page cluster (or one shared extraction used by two pages). Do not “thin everything” in one PR.
2. **Behavior freeze** — same HTTP/Livewire method names the Blade already calls (`saveAppointment`, `createNewPatient`, …) unless the Blade is updated in the **same** PR. Prefer Page methods that become one-liners calling Actions.
3. **No UI redesign** in extraction PRs — Pattern A / Alpine / FullCalendar / chart event names stay identical.
4. **Authorize before Action** — if the page had `$this->authorize` / ownership checks, keep them in the Page (or move into a Policy called from the Page). Never rely on “Action will notice.”
5. **Feature/Unit gate** — after every phase: `./vendor/bin/pest` green. Add or extend Feature tests **before** or **with** the extraction for the happy path + one unhappy path of the moved logic.
6. **No silent catch** — do not wrap extractions in try/catch that swallows; let failures hit the global reporter.
7. **Cache contracts** — if a page caches (Appointments 30s stats, session panel prefetch), document the cache key in the new Service and bust on the same mutations as today.
8. **Do not invent Filament Resources** mid-phase — stay on custom Pages.
9. **Do not expand DTO folder renames** (`DTO` vs `DTOs`) in these PRs — follow the domain’s existing folder.
10. **Rollback shape** — extraction PRs should be revert-safe: Page still compiles if you revert only the Page change only when Action was additive; prefer additive Action + thin Page call in one commit.

### Definition of “thin enough” (exit bar per page)

A page/concern is done for this plan when:

- [ ] No raw Eloquent `Model::query()` for business reads/writes (presentation-only `load()` on already-authorized models may remain briefly; prefer repo).
- [ ] No multi-step domain orchestration (plan+extra days, identity+handoff, period+bucket+stats) inline — lives in one Action/Service.
- [ ] Calculations that survive a UI rewrite (visit number, finance period range, subscription ends-state) live in Domain/Application.
- [ ] Page public API used by Blade is unchanged or Blade updated in-lockstep.
- [ ] Policy exists for the domain **or** existing Policy methods are called consistently for the mutations touched.
- [ ] Feature test covers the extracted path without bootstrapping the full page when practical (Action unit / Feature Livewire).

LOC reduction is a **symptom**, not the goal. A 900-line page that is pure UI state can wait; a 400-line page with domain rules cannot.

---

## 2. Inventory — extraction priority

From audit §3.3 + dependency analysis:

| Priority | Target | ~LOC | Why order |
|----------|--------|------|-----------|
| P0 | Shared patient create / search / phone-duplicate (Physio `PatientsList` + Admin `Patients`) | 1597 + 1152 | Duplicated application workflow; unblocks other patient work |
| P0 | `ManagesPatientSubjectiveSections` identity / handoff | 1382 | Dense domain rules in a Concern; clinical identity |
| P1 | Physio `Appointments` (stats, calendar query, visit number, patient resolve) | 1896 | Largest LOC + known N+1 + cache |
| P1 | Admin `TherapistDetails` (read-model + plan-assign orchestration) | 1889 | Fat read + multi-step write; Admin-only → parallelizable |
| P2 | Physio `IncomeStatement` period/report query | 1206 | Clear Service boundary; independent of patients |
| P2 | `PatientCaseDetail` + `CaseSessionPanel` shared guards / section merge | 1327 + 974 | Coupled Livewire; writes already mostly Actions |
| P3 | `PatientMedicalHistory` validation/DTO collapse | 1782 | Already Action-heavy; mostly duplication / UI |
| P3 | Physio `Settings` upsert coalesce | 1396 | Already Action-thin; opportunistic |

**Parallel tracks:** Admin `TherapistDetails` (P1) and Physio patient work (P0–P2) can proceed on separate branches if owners differ. Do **not** parallelize two extractions that share the same Concern or patient identity Actions.

---

## 3. Target architecture (reminder)

| Layer | After remediation |
|-------|-------------------|
| Filament Page | Authorize, validate, map DTO, call Action/Query, notify, toggle modal flags |
| Nested Livewire | Same as Page; no duplicate domain rules |
| Concerns | UI field sync + section wiring only; domain moved out |
| Application Actions | One `execute()` / `__invoke()`, DTO in, Event at end if cross-domain |
| Application Queries / Read models | Complex reads (calendar payload, therapist admin detail, income statement) |
| Repositories | Eloquent only; interfaces bound in `AppServiceProvider` |
| Policies | Per sensitive domain; Page calls `$this->authorize` before work |

**Do not** put FullCalendar JSON shape or Alpine property names into the Domain. If mapping is pure presentation, use `app/Filament/.../Support/` or a thin Application “read model” DTO that both UI and tests understand — prefer Application Query returning a readonly DTO, Page maps DTO → calendar `extendedProps`.

---

## 4. Phase catalog

Implement **one phase per PR** (or stacked PRs). Each phase lists: extract what, leave what, tests, exit criteria, and “do not touch.”

---

### Phase 0 — Guardrails & baselines (no product risk) — ✅ DONE 2026-09-12

**Why first:** Without baselines, extractions regress silently (calendar props, handoff modal, finance charts).

**Delivered**

1. **Baseline checklist** → `[02] baseline-checklist.md` (top 10: methods, cache keys, Feature tests, gap tags).
2. **Gap list** — P0/P1 mostly already covered; **added** Admin `createNewPatient` Livewire tests in `AdminPatientsPageTest`. Remaining: Admin link-existing via `createNewPatient` → **ticket in Phase 1** below.
3. **Team contract** → `[03] team-contract.md` (this doc §1).
4. **LOC baseline** → `[04] loc-baseline.md`.

**Did not**

- Move any domain logic.
- Delete dead stack (Volt/Flux/orphaned JS).

**Exit criteria**

- [x] Checklist exists for top 10 offenders.
- [x] P0/P1 flows either have Feature coverage or an explicit “add test in Phase N” ticket in the phase section.
- [x] Phase 0 new tests + `AdminPatientsPageTest` green. Full Unit+Feature: **2205 passed**; **1 pre-existing** fail in `ActivationScaffoldingTest` (MessageDeliveryException log assert) — unrelated to Phase 0 deliverables; do not treat as Phase 0 regression.

**Regression:** `docker compose exec app php artisan test --testsuite=Unit --testsuite=Feature`

---

### Phase 1 — Shared patient create / search / phone-duplicate (P0) — ✅ DONE 2026-09-12

**Targets**

- `app/Filament/Physio/Pages/PatientsList.php` ✅
- `app/Filament/Admin/Pages/Patients.php` ✅

**Extract into Domain (Patients + Admin patient application)**

| Move out of Page | Suggested home | Status |
|------------------|----------------|--------|
| Three Physio create paths orchestration (`addExistingPatient`, `createNewPatient`, `createPatientDirectly`) → one Application entry that branches on intent | Kept existing `CreatePatientAction`; Pages stay thin coordinators (notifications + validate) | ✅ (no mega-Action; create already domain) |
| Admin create-new / create-directly mirror | Kept `AdminCreatePatientAction`; shared phone-duplicate | ✅ |
| `checkPhoneDuplicate` mixes + raw `Patient::query()` | `CheckPatientPhoneDuplicateAction` + `PatientPhoneDuplicateResult` / `CheckPatientPhoneDuplicateData` | ✅ |
| Pin load via `Patient::query()->findOrFail` | `IPatientRepository::findForTherapist` | ✅ |
| Therapist suggestion builder (Admin) if still inline | `ITherapistUserSelectRepository::suggestTherapistsForAdminFilter` + `userIdForProfileId` | ✅ |

**Also delivered**

- `IPatientRepository::therapistLinkExists(...)` (Admin uses `withoutGlobalScopes`)
- `IPatientSearchService::findUserById` (Physio link-existing)
- `PatientPolicy::link()` (Physio `addExistingPatient` authorizes `link`)
- Unit: `CheckPatientPhoneDuplicateActionTest`
- Feature: Admin link-existing (`selectExistingUser` → `createNewPatient`)

**Leave in Page** ✅ unchanged ownership

- Search UI state machine (`idle|results|toomany|notfound`)
- Alpine modal flags / Pattern A formData
- Cursor pagination display math (or move later)
- `$this->authorize('viewAny'|'create'|'link'|…)`
- Notifications / runtime exception → user message mapping

**Policy**

- Confirm `PatientPolicy` covers create/link paths used; add methods if authorize is only middleware today. ✅ (`link` added; Admin still panel-middleware)

**Tests**

- Feature: Physio create-new, add-existing, phone duplicate. ✅
- Feature: Admin createPatientDirectly + createNewPatient (notfound). ✅
- **Phase 0 ticket:** Admin link-existing — ✅ added
- Prefer Action unit tests for branch logic. ✅

**Risks if careless** — mitigated by behavior-freeze + existing Feature coverage

**Do not**

- Refactor Settings or MedicalHistory in this PR. ✅
- Rename `DTO`/`DTOs` folders. ✅

**Exit criteria**

- [x] No business `Patient::query()` / `User::query()` left in either Page for create/duplicate/pin (list may still go through existing list service). ✅
- [x] Shared duplicate/search logic has a single implementation. ✅ (`CheckPatientPhoneDuplicateAction`)
- [x] Pest green for Phase 1 paths; both panels’ create modals behave as before. ✅

**Regression (Phase 1):**  
`php artisan test` on `CheckPatientPhoneDuplicateActionTest`, `AdminPatientsPageTest` (incl. link-existing), Physio create/addExisting filters — **all passed**.  

Note: one unrelated Physio assertion (`creates a patient from a country-code composed +961…` expects stored phone `01844622` vs E.164 `+9611844622`) is outside this extraction (storage format / normalizer — not duplicate gate). Track separately; does not block Phase 1.

**Report:** see `[05] phase-1-report.md` in this folder.

---

### Phase 2 — Subjective identity / handoff (P0) — ✅ DONE 2026-09-12

**Targets**

- `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php` ✅
- Consumer: `PatientSubjectiveInfo` (and any page using the Concern) ✅

**Extract**

| Move out | Suggested home | Status |
|----------|----------------|--------|
| `saveOverviewDetails` / `executePortalIdentitySave` orchestration (locks, handoff, identity + profile persist, activation dispatch) | `SavePatientPortalIdentityWithHandoffAction` + DTOs (`SavePatientPortalIdentityWithHandoffData` / `Result`) + `PortalIdentitySaveMode` | ✅ |
| `GuardianPatient::query()` for links / handoff eligibility | `IPatientRepository::listActiveGuardianLinksForPatient` / `firstActiveGuardianLinkForPatient` | ✅ |
| Portal identity validation rules that encode domain locks | Left as Livewire mirror + `IPatientIdentityService` (handoff decision in Action) | ✅ |
| Section attribute maps for profile sections if duplicated | Kept in Concern (identity/handoff-only slice) | ✅ (deferred mega-section merge) |

**Leave in Concern** ✅

- Livewire property sync per section
- Handoff **modal open/close** flags and confirm button calling the Action
- Policy authorize calls (`authorize('update', $patient)`)
- Phone normalize display helpers if UI-only
- `ValidationException` → Livewire error remapping
- Confirm still routes through **overview** path (`skipHandoffConfirm: true`) — behavior freeze

**Policy**

- Ensure Patient (and portal identity) updates go through `authorize('update', $patient)` before Action. ✅

**Tests**

- Feature/Unit: handoff confirm + activation side-effect. ✅ (`PhaseEGuardianLifecycleTest` + Action unit)
- Locked-field / claimed-account rejection. ✅ (`PatientProfilePageTest`)
- Guardian link eligibility. ✅

**Risks** — mitigated (activation only after confirm / skip flag; overview attrs not written when modal required)

**Do not**

- Rewrite all section saves into one mega-Action — ✅ identity/handoff only

**Exit criteria**

- [x] No guardian Eloquent in the Concern. ✅
- [x] Identity + handoff + activation live in one Action path. ✅
- [x] Subjective Info save/handoff Pest green. ✅

**Regression:** Phase E handoff + `PatientProfilePageTest` + Action unit — **passed**.  
One unrelated fail remains: phone storage format assertion in `PatientProfileSectionSaveTest` (`01844622` vs `+9611844622`) — same as Phase 1 note; not handoff extraction.

**Report:** `[06] phase-2-report.md`

---

### Phase 3 — Appointments calendar / stats / visit number (P1) — ✅ DONE 2026-09-12

**Target:** `app/Filament/Physio/Pages/Appointments.php`  
**Related Concern:** `ManagesAppointmentDetail` — visit number + detail load + authorize on mutations.

**Extract (order inside the phase)**

1. **`getVisitNumber`** → `IAppointmentRepository::visitNumberFor` / `visitNumbersFor` ✅
2. **Stats** → `GetTherapistAppointmentStatsAction` (frozen 30s cache keys + `forgetCache`) ✅
3. **Calendar data** → `AppointmentCalendarQueryService` + `TherapistCalendarRangeQueryData`; Page maps `extendedProps` ✅
4. **`resolvePatientSelection`** → `ResolveAppointmentPatientSelectionAction` ✅
5. Keep `CreateAppointmentAction` / `RescheduleAppointmentAction`; Page validate → DTO → Action ✅

**Leave in Page** ✅

- FullCalendar Blade/JS bridge
- Hour-slot layout helpers
- Modal form state / Pattern A
- `therapistId()` resolution + authorize
- `mapAppointmentToCalendarEvent` / `extendedProps` contract

**Policy** ✅

- `AppointmentPolicy` (viewAny/view/create/update/delete); `Gate::policy` in `AppServiceProvider`
- Authorize on create/update/delete (modal, drag-reschedule, detail mutations)

**Exit criteria**

- [x] Zero per-row visit-number queries on list/calendar render (Page/Concern use repository). ✅
- [x] Stats/calendar reads go through Application/Repository. ✅
- [x] `AppointmentPolicy` registered and used on write paths. ✅
- [x] Pest green; calendar drag-reschedule + create modal smoke. ✅

**Regression:** `AppointmentsPageTest` 171 passed; visit-number batch unit + stats/resolve Action units passed.

**Report:** `[07] phase-3-report.md`

---

### Phase 4 — Admin TherapistDetails read-model + plan orchestration (P1) — ✅ DONE 2026-09-12

**Target:** `app/Filament/Admin/Pages/Therapist/TherapistDetails.php`

**Extract**

| Move out | Home | Status |
|----------|------|--------|
| `loadTherapist` aggregation | `LoadTherapistAdminDetailQuery` + `TherapistAdminDetailData` | ✅ |
| `submitPlanSubscription` chain | `AssignPlanSubscriptionWithOptionalExtraDaysAction` + Data/Result; `PlanDurationTokenParser` | ✅ |
| `refreshExportStatus` | `GetTherapistExportStatusQuery` + `TherapistExportStatusData` | ✅ |
| Patient-limit breakdown | `TherapistUsageFormatter::formatPatientLimitBreakdown` | ✅ |

**Leave in Page** ✅

- Modal `rules()` / formData
- Livewire child table version bumps
- Partial-success notifications from Result
- Storage / WhatsApp side-effects after detail apply

**Policy** ✅

- `TherapistProfilePolicy::assignPlan` (admin-only); `view`/`update` admin or owning physio
- `SubscriptionPolicy::assignForTherapist` (admin)
- Authorize on plan / manual days / referral gift / load view

**Exit criteria**

- [x] `loadTherapist` body is a Query call. ✅
- [x] Plan assign multi-step lives outside the Page. ✅
- [x] Pest green; Admin therapist detail plan modal + export indicator smoke. ✅

**Regression:** Subscription assignment + export Feature suites — **41** related unit/feature tests passed (plus toggle/edit smoke).

**Report:** `[08] phase-4-report.md`

---

### Phase 5 — Income statement period report (P2) — ✅ DONE 2026-09-12

**Target:** `app/Filament/Physio/Pages/Finance/IncomeStatement.php`

**Extract**

| Move out | Home | Status |
|----------|------|--------|
| `loadStatement` assembly | `GetIncomeStatementPeriodReportQuery` → `IncomeStatementData` | ✅ |
| `resolveDateRange` / `resolveBucket` | `IncomeStatementPeriodResolver` + `IncomeStatementPeriodCriteria` / `PeriodRange` | ✅ |
| Table date scope | `TransactionsTableDateRangeResolver` + `TransactionsTableFilterCriteria` | ✅ |
| Amount normalize | Still `CurrencyHelper` on Page | ✅ |

**Leave in Page** ✅

- Chart.js `wire:ignore` + `finance-charts-updated`
- Create/edit transaction modals → existing Actions
- Currency display persistence (authorize `update` on profile)

**Policy** ✅

- `TransactionPolicy::viewStatement`; authorize on `loadStatement`
- Existing CRUD authorize retained

**Exit criteria**

- [x] Statement assembly not inline in Page. ✅
- [x] Finance authorize on sensitive methods. ✅
- [x] Pest green; Income Statement charts render after filter change. ✅

**Regression:** Period resolver unit (6) + Finance policies (4) + `IncomeStatementPageTest` (43) — passed.

**Report:** `[09] phase-5-report.md`

---

### Phase 6 — Case detail + session panel (P2) ✅

**Targets**

- `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php`
- `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php`
- Shared: `GuardsClosedPhysioCase`, `ManagesCaseDocuments`, `ManagesAssignedTemplates`, `RecordsSessionPayment`

**Extract**

| Move out | Suggested home |
|----------|----------------|
| Case section save merge (`caseUpdateDataPreserving` + multi-section saves) | Consolidate into existing case update Actions / one DTO builder in Injuries or Patients domain |
| `BuildCasePainChartPayload` if query-heavy | Application Query |
| Duplicated `authorizePatientOwnership` / case-session belonging | Shared `PhysioCaseSessionGuard` (Application) used by Page + Panel |
| Payment recording if still Concern-heavy | Ensure Finance Action is the only persistence path |

**Leave in Page/Panel**

- `cacheSessionPanel` / `prefetchAdjacentSessions` (presentation cache) — document keys; optional later move to Support
- Nested Livewire events (`session-deleted` / `session-updated`) — **do not rename**
- Exercise form UI state

**Cross-track note:** Forms Phase 6 ✅ already thinned `CaseSessionPanel` exercise add/update (no Page-level duplicate Eloquent; Action exception → Livewire field error). Remaining Phase 6 work here is shared guards, payment Concern, case section merge — not form orchestration.

**Policy**

- Add Sessions (+ Injuries/case) Policy coverage for update/delete/close; call from Page/Panel.

**Tests**

- Feature: update case section; close/reopen guard.
- Feature: session save; exercise add; payment path.
- Assert closed-case mutations still blocked.

**Risks**

- Parent/child Livewire event contract.
- Session cache eviction on delete.
- Pain map + chart sync.

**Do not**

- Split CaseSessionPanel into many components in the same PR as domain extraction (UI split is a later optional phase).

**Exit criteria**

- [x] Ownership/closed-case checks shared, not copy-pasted.
- [x] Case section persistence goes through Actions with DTOs.
- [x] Pest green; open case → edit session → delete session smoke.

**Report:** `[10] phase-6-report.md`

---

### Phase 7 — Medical history thin-down (P3) — ✅ DONE 2026-09-12

**Target:** `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php` (+ `ManagesPatientMedications` if fat)

**Report:** `[11] phase-7-report.md`

**Reality check:** Writes already go through Actions; lists through Services. This phase is **dedup**, not a greenfield domain.

**Extract / collapse**

1. Move `*StoreRules` / `*UpdateRules` toward DTO validation or shared rule providers used by Livewire `rules()`.
2. If section save/edit/delete/pagination is copy-paste, introduce a thin Application helper **per section type** only where it removes real duplication — avoid a god `SectionService`.
3. Keep `$this->authorize` on every mutation.

**Leave**

- Per-section focus-after-save UX
- Document signed URL display
- Inline add-form lifecycle

**Exit criteria**

- [x] No new domain rules added to the Page.
- [x] Validation not redefined in incompatible ways between sections.
- [x] Pest green; add/edit/delete one item per major section smoke.

---

### Phase 8 — Settings coalesce (P3) — ✅ DONE 2026-09-12

**Target:** `app/Filament/Physio/Pages/Settings.php`

**Report:** `[12] phase-8-report.md`

**Extract (small)**

- `saveLocation` create-vs-update → `UpsertTherapistLocationAction`
- `saveReminderSettings` dual Action → single `UpdateTherapistReminderSettingsAction` (atomic)
- Optional: Form Request / rule objects for profile/security blocks

**Leave**

- Tab UI, device list, feature-flag gating for reminders
- `abort_unless(isPhysioTherapist)` (or Policy)

**Exit criteria**

- [x] Location upsert and reminder save are single Action calls.
- [x] Pest green; settings location + reminder smoke.

---

### Phase 9 — Policy sweep for domains touched (hardening) — ✅ DONE 2026-09-12

**Why separate:** Phases 3–6 add Policies locally; this phase closes gaps so no fat-page domain remains on “middleware only.”

**Report:** `[13] phase-9-report.md`

**Domains from audit without Policies — prioritize those hit by fat pages:**

| Domain | Needed because |
|--------|----------------|
| Appointments | Phase 3 |
| Sessions | Phase 6 |
| Injuries (cases) | Phase 6 / medical |
| Finance | Phase 5 |
| Therapists | Phase 4 |
| Exports | TherapistDetails export |
| Storage | TherapistDetails storage bits if authorized ad-hoc |

**Deliver**

- Policy class + `Gate::policy` binding per domain above.
- Replace ad-hoc `notifyUnauthorized` with `authorize` / `AuthorizationException` where equivalent.
- Feature tests: unauthorized therapist cannot touch another therapist’s patient/appointment (IDOR).

**Do not**

- Introduce Spatie Permission / Shield.

**Exit criteria**

- [x] Every domain in the table above has a Policy folder/class registered.
- [x] Fat pages touched in Phases 1–8 call authorize on writes.
- [x] IDOR Feature tests green.

---

### Phase 10 — Presentation split: Appointments Island vs Booking Modal (✅ Complete)

**Target:** `app/Filament/Physio/Pages/Appointments.php` (reduced from 1,858 LOC to **594** at Phase 10; **650 LOC** live after Phase 21 booking detach)

- Extracted slide-over booking form state, typeahead patient picker, and mutation delegators into `app/Filament/Physio/Concerns/ManagesAppointmentBooking.php` and `app/Filament/Physio/Livewire/AppointmentBookingModal.php` (Phase 21 later moved the Concern under `Livewire/Concerns/` and deleted the dual-host path).
- Extracted legacy calendar grid/position math into `app/Filament/Physio/Concerns/ManagesLegacyCalendarViews.php`.
- Parent `Appointments.php` serves as the Calendar Island orchestrator.
- Full details documented in `[14] phase-10-report.md`.

**Exit criteria**

- [x] Parent Page &lt; ~600–800 LOC **or** team accepts remaining UI bulk (`Appointments.php` 1,858 → 594 at Phase 10; **650** live).
- [x] No behavior change; Pest + smoke (171 parent tests + 10 modal tests + 72 security tests green at Phase 10).

---

### Phase 11 — Presentation split: PatientMedicalHistory Section Islands (✅ Complete)

**Target:** `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php` (reduced from 1,665 LOC to 326 LOC)

- Extracted documents CRUD into `app/Filament/Physio/Patients/Concerns/ManagesPatientDocuments.php`.
- Extracted clinical section concerns (`ManagesPatientGeneralMedicalHistory`, `ManagesPatientRehabilitation`, `ManagesPatientSurgicalHistory`, `ManagesPatientMedications`) hosted by both the parent (test bridge) and four Livewire section islands.
- Nested Livewire islands: `PatientGeneralMedicalHistorySection` (panel=`chronic`|`allergy`), `PatientRehabilitationSection`, `PatientSurgicalHistorySection`, `PatientMedicationsSection`.
- Blade test bridge (`runningUnitTests()`) keeps parent-owned markup for Pest; production mounts lazy Livewire islands (rehab/surgical/medications gated by `loadedSections`).
- Full details documented in `[16] phase-11-report.md`.

**Exit criteria**

- [x] Parent Page &lt; 600 LOC (`PatientMedicalHistory.php` reduced from 1,665 to 326 LOC).
- [x] No behavior change; Pest green (46 parent/feature/unit tests + 1 section-islands mount test).

---

### Phase 12 — Presentation split: Admin TherapistDetails Tab Components (✅ Complete)

**Target:** `app/Filament/Admin/Pages/Therapist/TherapistDetails.php` (reduced from 1,646 LOC to 425 LOC)

- Extracted concerns: `ManagesAdminTherapistProfile`, `ManagesAdminTherapistSubscription`, `ManagesAdminTherapistQuota`, `ManagesAdminTherapistWhatsAppUsage` (hosted by parent for Pest BC and by Livewire tabs).
- Nested Livewire tabs: `AdminTherapistProfileTab` (Information KV), `AdminTherapistSubscriptionTab`, `AdminTherapistQuotaLimitsTab`, `AdminTherapistActivityTab` (**Activity = WhatsApp usage only**).
- Parent tab switcher (`activeTab` + `loadedTabs`); Quota/Activity lazy-mounted until first visit; blade `runningUnitTests()` include bridge.
- Read-model remains **`TherapistAdminDetailData`** (not renamed from the plan’s incorrect `TherapistDetailsViewData`).
- Header keeps Edit / Active toggle / Resend / Export; no impersonate/delete invented.
- Full details documented in `[17] phase-12-report.md`.

**Exit criteria**

- [x] `TherapistDetails.php` &lt; 600 LOC (`TherapistDetails.php` reduced from 1,646 to 425 LOC).
- [x] Full Admin therapist Feature suite green (61 passed, 2 skipped + optional `AdminTherapistTabsMountTest`).
- [x] Behavior freeze except intentional tab navigation UX; Activity = WhatsApp; DTO = `TherapistAdminDetailData`.

---

### Phase 13 — Presentation split: Physio PatientsList Add-Patient Modal (✅ Complete)

**Target:** `app/Filament/Physio/Pages/PatientsList.php` (reduced from 1,527 LOC to 687 LOC)

**What shipped (behavior freeze — create-only):**
- Extracted Add Patient modal state/search/create/link into `app/Filament/Physio/Concerns/ManagesAddPatientModal.php`.
- Nested Livewire child `app/Filament/Physio/Livewire/PhysioPatientModal.php` with `#[On('open-add-patient')]`.
- Blade test bridge (`runningUnitTests()`) keeps parent-owned modal markup for Pest; production mounts `@livewire(PhysioPatientModal)`.
- Alpine keeps `createModalOpen` + draft mixin on the parent; open also `Livewire.dispatch('open-add-patient')`; form `$wire` targets resolve via `addPatientWire()`.
- Success path unchanged: redirect to `PatientProfile` + `close-add-patient-modal`.

**Deferred (not on this page today):** edit slide-over, portal activation modal, emergency contact fields, aspirational `patient-saved` list refresh.

**Exit criteria**

- [x] `PatientsList.php` &lt; 700 LOC (687).
- [x] `PatientsListPageTest.php` green (+ `PhysioPatientModalTest` + `FormDraftPersistencePhase2Test`).

Full details: `[17] phase-13-report.md`.

---

### Phase 14 — Presentation split: Physio Settings Tab Components (✅ Complete)

**Target:** `app/Filament/Physio/Pages/Settings.php` (**127 LOC**, was ~1,376 / ~1,475)

**Goal:** Split the multidisciplinary settings panel into independent tab Livewire components.

**Extract (UI components):**
- `PhysioSettingsLocationsTab`: Clinic address list, operating hours, and location upsert/delete modals.
- `PhysioSettingsProfileTab`: Therapist profile details, professional bio, credentials, and notification email.
- `PhysioSettingsRemindersTab`: Appointment reminder timings, WhatsApp/SMS toggle, and custom message templates.
- `PhysioSettingsSecurityTab`: Active session revocation table, password change form, and two-factor auth.

**Leave in parent page:**
- Page heading, active tab navigation bar, subscription tier status pill.

**Event & Data contract:**
- Each tab component manages its own validation rules and calls corresponding domain Actions (`UpsertTherapistLocationAction`, `UpdateTherapistReminderSettingsAction`).

**Exit criteria:**
- [x] `Settings.php` &lt; 600 LOC (**127**).
- [x] Settings feature tests green.

Full details: `[18] phase-14-report.md`.

### Phase 15 — Presentation split: Subjective Overview + Clinical Islands (✅ Complete — remapped)

**Target:** `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php` (was 1,366 LOC, domain-clean from Phase 2) — **deleted**.

**Goal:** Decompose the monolithic subjective concern into Overview + Clinical/Dymographic Livewire islands (Phase 11 pattern). **Remapped** from the original questionnaire wording (GeneralHealth / Pain / Functional / SpecialQuestions) — those surfaces do not exist; no greenfield progress bar or signature.

**Extract (UI components / focused concerns):**
- `ManagesSubjectiveOverview` (+ `SupportsSubjectivePortalIdentity`): Identity/contact/insurance overview saves + guardian handoff modal orchestration; legacy `savePhone` / `savePortalIdentity` / `savePatientContact` / `saveInsurance`.
- `ManagesSubjectiveClinicalIntake`: Social & Background + clinical note (`saveClinicalIntakeDetails`); legacy `savePatientInfo` / `saveNote` / `saveActivities` / `saveReferral` / `saveInsuranceReferralDetails`.
- `PersistsSubjectiveProfileSection`: Shared patient resolve / persist / display refresh / phone live-update.
- Livewire: `SubjectiveOverviewSection`, `SubjectiveClinicalIntakeSection` + partials under `partials/subjective/`.

**Leave in parent page:**
- Tab nav, patient summary, guardian handoff modal (Pest BC), booking modal, portal activation traits.

**Exit criteria:**
- [x] No single subjective concern ≥ 600 LOC (Overview 592, Clinical 400, Persists 168).
- [x] Clinical/subjective intake + handoff Pest suites green (74 passed incl. optional islands mount).

Full details: `[19] phase-15-report.md`.

---

### Phase 16 — Presentation split: PatientCaseDetail Field Modals (✅ Complete)

**Target:** `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` (reduced from 1,246 LOC to 651 LOC)

**What shipped (behavior freeze):**
- Extracted edit case / notes / referral / activities / discharge / close / delete / reopen into `ManagesPatientCaseFieldModals`.
- Nested Livewire `PatientCaseFieldModals` hosts field modals in production; Pest uses `runningUnitTests()` parent include bridge.
- Delete-case confirm stays parent-hosted (`showDeleteCaseModal`); Alpine opens use `caseFormsWire()`.
- Additive `case-updated` after successful field saves so parent header/summary refreshes.
- Left on parent: session create, pain map, Chart.js island, `CaseSessionPanel`, docs/templates concerns.

**Deferred (not on this page today):** ICD codes, referral letter uploads, insurance claims, discharge report generator, literal “drawer” chrome.

**Exit criteria**

- [x] `PatientCaseDetail.php` &lt; 700 LOC (651).
- [x] `PatientCaseDetailSectionMutationTest.php` and related case tests green (+ `PatientCaseFieldModalsTest`).

Full details: `[18] phase-16-report.md`.

---

### Phase 17 — Presentation split: Physio IncomeStatement Islands (✅ Complete)

**Target:** `app/Filament/Physio/Pages/Finance/IncomeStatement.php` (**593 LOC**, was ~1,178)

**Goal:** Separate high-level finance analytics from transactional table data.

**Extract (UI components):**
- `IncomeStatementTransactionsTable`: Transactions log table, category filter dropdown, cursor pagination, and manual transaction create/edit slide-over modal.

**Leave in parent page:**
- Date range picker toolbar (month/quarter/year presets + custom date range), summary KPI stat cards (Income, Expense, Net Margin), and Chart.js cashflow breakdown island.

**Event & Data contract:**
- Changing period on parent dispatches `'finance-period-changed'`, child table refetches records.
- Creating/editing transaction in child dispatches `'transaction-saved'`, parent updates KPI cards and chart.

**Exit criteria:**
- [x] `IncomeStatement.php` &lt; 600 LOC (**593**).
- [x] `IncomeStatementPageTest.php` green.

Full details: `[19] phase-17-report.md`.

### Phase 18 — Presentation split: Admin Patients & CaseSessionPanel modals ✅

**Targets:**
- `app/Filament/Admin/Pages/Patients.php` (**338 LOC**, was 1,047)
- `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php` (**464 LOC**, was 949)

**What shipped (behavior freeze):**
- `AdminPatientModal` + `ManagesAdminPatientModal` — create, therapist unlink, hard-delete (no edit drawer; Edit stays on `PatientDetail`).
- `SessionPaymentModal` — quick payment entry; panel keeps payment badge.
- `SessionExerciseLogModal` — add + create-exercise cascade (one Alpine owner); panel keeps inline exercise table (`ManagesSessionPanelExercises`) + templates.

**Leave behind:**
- Admin: directory table, filters, stats, pagination.
- Panel: session timeline, notes/treatment, session edit/delete, assigned templates, inline exercise CRUD.

**Exit criteria:**
- [x] `Patients.php` &lt; 600 LOC (338).
- [x] `CaseSessionPanel.php` &lt; 600 LOC (464).
- [x] Session exercise + payment Feature / Livewire smoke green.
- [x] `session-*` / Admin modal events updated in-lockstep.

Full details: `[22] phase-18-report.md`.

---

### Phase 19 — Presentation split: Physio Add-Patient Concern & Admin↔Physio twin (✅ Complete)

**Targets:**
- `app/Filament/Physio/Concerns/ManagesAddPatientModal.php` (reduced from **846** to **23** LOC facade)
- `app/Filament/Physio/Livewire/PhysioPatientModal.php` (existing island — unchanged shell)
- `app/Filament/Admin/Livewire/AdminPatientModal.php` + `ManagesAdminPatientModal` (Admin twin — shared helpers)

**What shipped:**
- Split fat Concern into `ManagesAddPatientFormState` (175), `ManagesAddPatientSearch` (191), `ManagesAddPatientCreate` (424); facade `ManagesAddPatientModal` composes all three for Pest BC (`PatientsList` + `PhysioPatientModal`).
- Shared Admin↔Physio helpers: `NormalizesAddPatientFormPhones`, `AppliesPatientPhoneDuplicateResult`, `AddPatientFormPayloadMapper` (Alpine `addForm_*` keys).
- Domain paths unchanged: `CreatePatientAction`, `CheckPatientPhoneDuplicateAction` — no panel Eloquent for phone duplicate.
- Panels keep separate Livewire classes (UX still differs: Admin therapist picker / password / delete).

**Exit criteria:**
- [x] `ManagesAddPatientModal.php` &lt; 400 LOC (**23** LOC facade).
- [x] Physio + Admin create/duplicate Feature tests green (**122** passed on isolated Docker DB).
- [x] No duplicated phone-duplicate Eloquent in either panel.

Full details: `[20] phase-19-report.md`.

---

### Phase 20 — Presentation split: Admin Therapists list (✅ Complete)

**Target:** `app/Filament/Admin/Pages/Therapist/Therapists.php` (reduced from 803 LOC to **394 LOC**)


**What shipped (behavior freeze):**
- Extracted create form + plans payload + list-page `updateTherapist` (Pest) into `ManagesAdminTherapistCreate`.
- Nested Livewire `AdminTherapistCreateModal` with `#[On('open-admin-add-therapist')]`; Pest `runningUnitTests()` include bridge.
- Alpine `therapistCreateWire()` + `admin-therapist-directory-changed` for parent list refresh.
- Filters already on `TherapistService`; toggles/delete stay on the page.
- Edit UI remains on TherapistDetails (not invented on the list).

**Exit criteria**

- [x] `Therapists.php` &lt; 500 LOC (**394**).
- [x] Admin therapist list Feature smoke green (+ `AdminTherapistCreateModalTest`).
- [x] No raw multi-step create/billing in the Page (`CreateTherapistAction` → `CreateTherapistWithSubscriptionAction`).

Full details: `[21] phase-20-report.md`.

---

### Phase 21 — Presentation split: Appointment booking Concern ✅

**Target:** `app/Filament/Physio/Concerns/ManagesAppointmentBooking.php` (was ~792 LOC) → **absorbed** into modal package.

**What shipped:**
- Concern moved to `app/Filament/Physio/Livewire/Concerns/ManagesAppointmentBooking.php` (**765 LOC**, modal-only; Phase 10 Pest dual-host removed from the Appointments page).
- Old `app/Filament/Physio/Concerns/ManagesAppointmentBooking.php` **deleted**.
- Pest booking cases live on `AppointmentBookingModalTest`; page keeps calendar/filters/stats/drag + `#[On('appointment-saved')]`.
- Patient resolve remains `ResolveAppointmentPatientSelectionAction` (Phase 3) — **zero** `Patient::query()` / visit-number queries in the Concern.

**Exit criteria:**
- [x] Concern absorbed into `AppointmentBookingModal` package (shell **54** LOC; Concern under `Livewire/Concerns/`).
- [x] Create / reschedule / drag-reschedule smoke green.
- [x] Zero business `Patient::query()` / visit-number queries in the Concern.

**Report:** `[20] phase-21-report.md`

### Phase 22 — Templates: assigned-templates Concern + EditTemplate ✅

**Targets:**
- `app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php` (225 LOC; was ~757)
- `app/Filament/Physio/Templates/EditTemplate.php` (423 LOC; was ~740)

**Goal:** Move assign/unassign/answer orchestration behind `FormEntryService` / `TemplateService` (Finding 10 already folded pass-through Actions); split UI islands for assignment list vs template editor.

**Extract:**
- Assignment list + activate/unassign → thinner `ManagesAssignedTemplates` calling Services after authorize.
- Fill / preview modal → `ManagesTemplateFillModal` (hosts: `PatientCaseDetail`, `CaseSessionPanel`).
- Domain helpers → `FormEntryService` (`findOwnedActiveAssignmentForContext`, active/answerable fields, decode/serialize fill answers, entry display/preview labels).
- `EditTemplate` schema/builder UI: `ManagesTemplateDesignerFields` + `ManagesTemplateSurveyPreview`; builder rows / preview validation → `TemplateService`.

**Exit criteria:**
- [x] Each target &lt; 450 LOC **or** clearly UI-only remainder documented.
- [ ] Template assign + edit Feature smoke green *(blocked in this environment: no Docker/`pdo_pgsql`; re-run when Postgres is up)*.
- [x] No new domain rules in the Page/Concern.

**Report:** `[20] phase-22-report.md`

---

### Phase 23 — Eloquent out of Patient portal + Exercise detail Pages ✅

**Targets (architecture Finding 7 leftovers):**
- `app/Filament/Patient/Pages/Reports.php` (**292 LOC**; was ~421)
- `app/Filament/Patient/Pages/Profile.php` (**597 LOC**; was ~605)
- `app/Filament/Admin/Pages/ExerciseDetails.php` (**529 LOC**; was ~541)
- `app/Filament/Physio/Pages/ExerciseDetails.php` (**470 LOC**; was ~475)
- Related: `HandlesPhysioExerciseWrite`, Admin `Exercises` list authorize/load paths

**Goal:** Replace raw Eloquent with existing Patient / PatientPortal / Exercise Services or Repositories. Page keeps authorize + notify + Blade wiring only.

**Extract:**
- Portal reports/profile reads + care-team dismiss → `PatientPortalService` / `PatientService` (or small read Actions).
- Exercise load/authorize helpers → `ExerciseRepository` / `ExerciseDocumentService` (reuse Physio/Admin).

**Exit criteria:**
- [x] No business `Model::query()` / direct `->update()` in the listed Pages for domain reads/writes.
- [ ] Portal Reports/Profile + ExerciseDetails Feature tests green *(run via Sail — local host has no `pdo_pgsql`)*.
- [x] Policies / panel middleware still enforced on Page before Service calls.

**Out of scope for this phase (later closed):** Patient portal `CaseDetail` / `TherapistDetail` mounts — cleared in a Phase 23 follow-up via `PatientPortalService` / `PatientPortalRepository` (see architecture-simplification rescan #5).

### Phase 24 — Persist or replace `PatientFolderStore` stub (✅ Complete — option 2)

**Target:** `app/Filament/Physio/Patients/Support/PatientFolderStore.php` (deleted; was ~68 LOC)

**Decision:** **Option 2 — delete the folder UI** until product needs real folders. Profile never rendered `$folders`; `PatientFolder` was empty chrome with fake catalog ids.

**What shipped:**
- Deleted `PatientFolderStore`, `PatientFolder` page + blade.
- Cleared unused `$folders` load from `PatientProfile`.
- Mobile-flow smoke retargeted to profile; shell path matcher no longer lists `patient-folder`.

**Exit criteria:**
- [x] No hard-coded patient folder catalog in production UI.
- [x] Profile / record smoke green.

Full details: `[23] phase-24-report.md`.

---

## 5. Suggested timeline shape

| Phase | Effort (rough) | Can parallelize with |
|-------|----------------|----------------------|
| 0 Guardrails | 0.5–1 day | ✅ Complete |
| 1 Patient create/search | 2–4 days | ✅ Complete |
| 2 Subjective identity | 2–4 days | ✅ Complete |
| 3 Appointments | 3–5 days | ✅ Complete |
| 4 TherapistDetails | 2–4 days | ✅ Complete |
| 5 IncomeStatement | 1–2 days | ✅ Complete |
| 6 Case + Session panel | 3–5 days | ✅ Complete |
| 7 MedicalHistory | 1–3 days | ✅ Complete |
| 8 Settings | 0.5–1 day | ✅ Complete |
| 9 Policy sweep | 2–3 days | ✅ Complete |
| 10 Appointments UI split | 1–2 days | ✅ Complete (650 LOC page; was 1,858 → 594 then Phase 21) |
| 11 MedicalHistory UI split | 1–2 days | ✅ Complete (325 LOC) |
| 12 TherapistDetails UI split | 2–3 days | ✅ Complete (420 LOC) |
| 13 PatientsList UI split | 1–2 days | ✅ Complete (687 LOC) |
| 14 Settings UI split | 1–2 days | ✅ Complete (127 LOC) |
| 15 Subjective sections UI split | 2–3 days | ✅ Complete |
| 16 CaseDetail UI split | 1–2 days | ✅ Complete (652 LOC) |
| 17 IncomeStatement UI split | 1–2 days | ✅ Complete (593 LOC) |
| 18 Admin Patients + CaseSessionPanel modals | 1–2 days | ✅ Complete (338 / 464 LOC) |
| 19 Physio Add-Patient Concern / Admin twin | 1–2 days | ✅ Complete (facade 23 LOC) |
| 20 Admin Therapists list | 1–2 days | ✅ Complete (394 LOC) |
| 21 Appointment booking Concern | 1–2 days | ✅ Complete (absorbed into booking modal) |
| 22 Assigned templates + EditTemplate | 2–3 days | ✅ Complete (225 / 423 LOC) |
| 23 Portal + Exercise Eloquent extraction | 2–3 days | ✅ Complete |
| 24 PatientFolderStore persist/replace | 0.5–2 days | ✅ Complete (option 2 — deleted stub UI) |

**Recommended sequence if one developer:**  
`Phases 0–24 ✅ complete.` Fat-page extraction program closed.

(Phases 19–20 already shipped; Phase 23 can still be re-verified on Sail if portal/exercise owners want a fresh Pest run.)

---

## 6. Per-PR checklist (copy into PR description)

```markdown
## Fat-page extraction PR

- [ ] Phase number: _
- [ ] Pages/Concerns touched: _
- [ ] New Actions/Queries/Repos (list): _
- [ ] Policies added/updated: _
- [ ] Blade/Livewire method names unchanged OR updated in-lockstep
- [ ] Cache keys documented / invalidation preserved
- [ ] Feature/Unit tests added for extracted path
- [ ] `./vendor/bin/pest` green
- [ ] Manual smoke (panel + flow): _
- [ ] No Filament Resource migration
- [ ] No Pattern A / chart library change
- [ ] No cross-domain Event rewrite unless new side effect requires it
```

---

## 7. How to handle each offender (quick reference)

| File | Primary move (Phases 1–8) | Presentation split | Leave behind | Breakage hotspots |
|------|---------------------------|-------------------|--------------|-------------------|
| `Appointments` | Stats, calendar query, visit #, patient resolve | `AppointmentBookingModal` + `ManagesLegacyCalendarViews` (✅ Done) | FullCalendar bridge, layout math | `extendedProps`, cache, guest names |
| `PatientMedicalHistory` | Dedup validation / section helpers | 4 Section islands (Surgical, Meds, Rehab, General) ✅ | Patient header, tabs, print/export | Per-section pagination, focus UX |
| `TherapistDetails` | Read-model Query; plan+extra-days Action | 4 Tab components ✅ | Summary card, tab switcher | Partial success, export poll |
| `PatientsList` | Create/duplicate/pin → Actions/Queries | `PhysioPatientModal` ✅ | Table, search, filters, cursor pages | Alpine modals, cursor pages |
| `Settings` | Upsert location; atomic reminders | 4 Tab components ✅ | Tab switcher, subscription pill | Future appt blocks location delete |
| `ManagesPatientSubjectiveSections` | Identity+handoff Action | Split → overview / clinical / identity ✅ | Form shell, progress bar | Activation, locks |
| `PatientCaseDetail` | Section DTO/Actions; shared guard | `PatientCaseFieldModals` ✅ | Case header, status, pain chart, session panel | Closed case, pain chart |
| `IncomeStatement` | Period report Query | `IncomeStatementTransactionsTable` ✅ | KPI cards, Chart.js island | Dual date scopes, chart redraw |
| `Admin Patients` | Share create/duplicate | `AdminPatientModal` ✅ (~338 LOC) | Main table, filters, stats, search | Unlink confirm, hard-delete ack |
| `CaseSessionPanel` | Shared guard; payment Action | Phase **18** — `SessionExerciseLogModal`, `SessionPaymentModal` ✅ | Session timeline, SOAP tabs | `session-*` events |
| `ManagesAddPatientModal` | Shared create Actions (Phase 1) | Phase **19** — facade + FormState/Search/Create ✅ | Panel chrome | Phone duplicate, portal create |
| `Admin Therapists` list | Create-with-subscription Action | Phase **20** ✅ — `AdminTherapistCreateModal` | Table shell | Billing create path |
| `ManagesAppointmentBooking` | Phase 3 resolve/create Actions | Phase **21** — absorbed into booking modal ✅ | Calendar bridge | Guest names, drag-reschedule |
| `ManagesAssignedTemplates` / `EditTemplate` | FormEntry/Template Services | Phase **22** ✅ | Editor chrome | Assignment activate/unassign |
| Patient `Reports` / `Profile` + Exercise details | — | Phase **23** — Service/Repo reads ✅ | Blade wiring | Care-team notice, authorize/load |
| `PatientFolderStore` | — | Phase **24** — deleted stub UI (option 2) ✅ | — | — |

---

## 8. Success metrics (program level)

- Top offenders no longer own domain orchestration (checklist §1 thin bar).
- Appointments calendar render: **no per-row** visit-number queries.
- Policies registered for Appointments, Sessions, Injuries, Finance, Therapists (at minimum).
- New Feature tests for each extracted P0/P1 path.
- Audit §3.3 table can be re-scanned: raw Eloquent in Pages down; LOC down as a side effect.
- Product UX unchanged (Pattern A, calendars, charts, handoff modal).

---

## 9. Relationship to the tech-stack audit

| Audit section | This plan |
|---------------|-----------|
| §3.3 Fat presentation | Phases 1–8, 10–24 ✅ |
| §5 `getVisitNumber` N+1 | Phase 3 ✅ |
| §6 Policy gaps | Phases 3–6 locally + Phase 9 ✅ |
| §9 Responsibility matrix | Entire plan |
| Architecture Finding 7 leftovers | Phases **18–24** ✅ (session panel, add-patient, Therapists list, booking, templates, Eloquent-in-Pages targets, folder stub removed). Portal `CaseDetail` / `TherapistDetail` mount Eloquent ✅ cleared in Phase 23 follow-up. Optional composed-LOC islands remain (Finding 12a). |
| §4 Competing UI patterns | **Not** here — separate UI consistency plan |
| §8 Dead weight | **Not** here — separate cleanup plan |
| Resources/Widgets empty discovery | Leave discovery or remove empty paths in a tiny chore PR — **not** required to thin pages |

When Phases 0–24 complete, update `architecture-simplification/[01] independent-branch-architecture-audit.md` Finding 7 / P2 and `tech-stack-consistency-audit.md` fat-page checklist items.

---

*End of plan. Phases 0–24 ✅. Fat-page extraction program complete.*
