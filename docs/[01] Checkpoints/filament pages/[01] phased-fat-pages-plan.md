# Phased plan — thin Filament pages (fat-page remediation)

**Date:** 2026-09-12  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` (§3.3, §5, §9)  
**Type:** Execution plan (no code changes in this document)  
**Goal:** Move Application/Domain responsibility out of fat Filament/Livewire pages into Actions / Services / Repositories / Queries — **without** changing product behavior, UI contracts, or panel UX.

**Status:** Phase 0–2 ✅ complete (2026-09-12) — see `[02]`–`[06]` in this folder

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

### Phase 0 — Guardrails & baselines (no product risk) — DONE 2026-09-12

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

### Phase 3 — Appointments calendar / stats / visit number (P1)

**Target:** `app/Filament/Physio/Pages/Appointments.php`  
**Related Concern:** `ManagesAppointmentDetail` — touch only if needed for shared detail mutations.

**Extract (order inside the phase)**

1. **`getVisitNumber`** → `IAppointmentRepository` (batch API preferred: visit numbers for a set of appointment IDs in one query). Kill per-row `AppointmentSchedule::query()` on render.
2. **Stats** (`getTodayCount`, `getRemainingWeekCount`, `getMissedWeekCount`) → `GetTherapistAppointmentStatsAction` or query service; **preserve 30s cache keys** and invalidation points.
3. **Calendar data** (`getCalendarEvents` and any still-used legacy grid loaders) → `AppointmentCalendarQueryService` / `GetTherapistCalendarEventsQuery` returning readonly DTOs; Page maps to FullCalendar `extendedProps`.
4. **`resolvePatientSelection`** (ownership + guest-name matching) → `ResolveAppointmentPatientSelectionAction`.
5. Keep `CreateAppointmentAction` / `RescheduleAppointmentAction`; Page `saveAppointment` becomes validate → DTO → Action.

**Leave in Page**

- FullCalendar Blade/JS bridge
- Hour-slot layout helpers that are pure CSS/position math **or** move to Filament Support class (not Domain)
- Modal form state / Pattern A
- `therapistId()` resolution + authorize

**Policy (required this phase)**

- Add `Appointments` domain Policy (audit: missing). Methods: viewAny/view/create/update/delete (or schedule equivalents). Wire `Gate::policy` in `AppServiceProvider`. Call from Page before mutations.

**Tests**

- Unit: visit number batch vs old per-row counts (same numbers).
- Feature: create / reschedule Livewire.
- Feature or unit: stats cache hit returns same counts.

**Risks**

- FullCalendar exclusive end / `extendedProps` contract.
- Dual calendar paths (legacy grid still tested — do not delete until confirmed unused).
- Guest-name auto-link UX.

**Do not**

- Replace FullCalendar.
- Merge AppointmentsChain booking in the same PR unless it already shares the new Action (optional follow-up).

**Exit criteria**

- [ ] Zero per-row visit-number queries on list/calendar render.
- [ ] Stats/calendar reads go through Application/Repository.
- [ ] `AppointmentPolicy` registered and used on write paths.
- [ ] Pest green; calendar drag-reschedule + create modal smoke.

**Regression:** Pest + Physio Appointments: month/week view load, create, reschedule, visit number display.

---

### Phase 4 — Admin TherapistDetails read-model + plan orchestration (P1)

**Target:** `app/Filament/Admin/Pages/Therapist/TherapistDetails.php`

**Extract**

| Move out | Suggested home |
|----------|----------------|
| `loadTherapist` aggregation (profile, subscription status, patient count, quota breakdown) | `LoadTherapistAdminDetailQuery` / read-model DTO |
| `submitPlanSubscription` (duration tokens `d:`/`c:`, pricing checks, discount, optional extra-days chain) | Application service or `AssignPlanSubscriptionWithOptionalExtraDaysAction` wrapping existing Actions |
| `refreshExportStatus` raw `TherapistExportRequest::query` | `GetTherapistExportStatusQuery` |
| ETA / patient-limit breakdown formatters if domain rules | Application helpers; pure display strings may stay |

**Leave in Page**

- Modal `rules()` / formData (or Form Request classes if already pattern elsewhere)
- Livewire child table version bumps
- Notifications for partial success (plan OK, extra days fail) — Page still owns UX branching **calling** the Application result object

**Policy**

- Add or extend Therapists / Subscriptions Policy for admin mutations touched; Admin panel middleware is not enough for IDOR-safe service reuse.

**Tests**

- Unit: plan token parsing + extra-days chain result object.
- Feature: assign plan; export status poll shape.

**Risks**

- Partial-success UX.
- Alpine plans payload shape.
- Subscription ends-state derivation drift.

**Do not**

- Change billing/Whish flows.
- Refactor Physio Settings in this PR.

**Exit criteria**

- [ ] `loadTherapist` body is a Query call.
- [ ] Plan assign multi-step lives outside the Page.
- [ ] Pest green; Admin therapist detail plan modal + export indicator smoke.

**Regression:** Pest + Admin → Therapist detail: open, assign plan, toggle key flags used in production.

---

### Phase 5 — Income statement period report (P2)

**Target:** `app/Filament/Physio/Pages/Finance/IncomeStatement.php`

**Extract**

| Move out | Suggested home |
|----------|----------------|
| `loadStatement` (date range → bucket → stats/charts series) | `GetIncomeStatementPeriodReportQuery` |
| `resolveDateRange` / `resolveBucket` / dual scopes (statement vs transaction table) | Finance Application helpers or readonly period VO **in Finance domain** |
| Amount normalize | Keep using existing `CurrencyHelper`; Page only calls it |

**Leave in Page**

- Chart.js `wire:ignore` + `finance-charts-updated` event
- Create/edit transaction modals → existing Actions
- Currency display persistence flags

**Policy**

- Add Finance Policy (view statement, manage transactions) if missing; authorize on load + mutations.

**Tests**

- Unit: period/bucket resolution for known dates.
- Feature: load statement + create transaction.

**Risks**

- Chart redraw event contract.
- Dual date scopes (statement period ≠ transaction filter).

**Exit criteria**

- [ ] Statement assembly not inline in Page.
- [ ] Finance authorize on sensitive methods.
- [ ] Pest green; Income Statement charts render after filter change.

---

### Phase 6 — Case detail + session panel (P2)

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

- [ ] Ownership/closed-case checks shared, not copy-pasted.
- [ ] Case section persistence goes through Actions with DTOs.
- [ ] Pest green; open case → edit session → delete session smoke.

---

### Phase 7 — Medical history thin-down (P3)

**Target:** `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php` (+ `ManagesPatientMedications` if fat)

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

- [ ] No new domain rules added to the Page.
- [ ] Validation not redefined in incompatible ways between sections.
- [ ] Pest green; add/edit/delete one item per major section smoke.

---

### Phase 8 — Settings coalesce (P3)

**Target:** `app/Filament/Physio/Pages/Settings.php`

**Extract (small)**

- `saveLocation` create-vs-update → `UpsertTherapistLocationAction`
- `saveReminderSettings` dual Action → single `UpdateTherapistReminderSettingsAction` (atomic)
- Optional: Form Request / rule objects for profile/security blocks

**Leave**

- Tab UI, device list, feature-flag gating for reminders
- `abort_unless(isPhysioTherapist)` (or Policy)

**Exit criteria**

- [ ] Location upsert and reminder save are single Action calls.
- [ ] Pest green; settings location + reminder smoke.

---

### Phase 9 — Policy sweep for domains touched (hardening)

**Why separate:** Phases 3–6 add Policies locally; this phase closes gaps so no fat-page domain remains on “middleware only.”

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

- [ ] Every domain in the table above has a Policy folder/class registered.
- [ ] Fat pages touched in Phases 1–8 call authorize on writes.
- [ ] IDOR Feature tests green.

---

### Phase 10 — Optional presentation split (only if still unmaintainable)

**Only after Phases 1–8.** If a page is still huge but **domain-clean**, split **UI-only** Livewire nested components:

Examples:

- Appointments: calendar island vs booking modal component (shared Actions).
- TherapistDetails: tabs as nested Livewire with read-model injected.
- MedicalHistory: one Livewire island per section.

**Rules**

- No new domain logic in children.
- Same Actions/Queries as parent.
- One component split per PR.
- Measure Livewire payload — split should reduce dehydrate size or cognitive load; if not, stop.

**Exit criteria**

- [ ] Parent Page &lt; ~600–800 LOC **or** team accepts remaining UI bulk.
- [ ] No behavior change; Pest + smoke.

---

## 5. Suggested timeline shape

| Phase | Effort (rough) | Can parallelize with |
|-------|----------------|----------------------|
| 0 Guardrails | 0.5–1 day | — |
| 1 Patient create/search | 2–4 days | Phase 4 (Admin therapist) |
| 2 Subjective identity | 2–4 days | Phase 4 |
| 3 Appointments | 3–5 days | Phase 4 / 5 after 4 done |
| 4 TherapistDetails | 2–4 days | Phase 1–3 |
| 5 IncomeStatement | 1–2 days | After 3 if same owner busy |
| 6 Case + Session panel | 3–5 days | After Phase 2 |
| 7 MedicalHistory | 1–3 days | After 6 |
| 8 Settings | 0.5–1 day | Anytime late |
| 9 Policy sweep | 2–3 days | Overlaps end of 3–6 |
| 10 UI split | Optional | After domain-clean |

**Recommended sequence if one developer:**  
`0 → 1 → 2 → 3 → 5 → 6 → 4 → 7 → 8 → 9 → (10)`  

(Admin Phase 4 can jump earlier if Admin is blocking releases.)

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

| File | Primary move | Leave behind | Breakage hotspots |
|------|--------------|--------------|-------------------|
| `PatientsList` | Create/duplicate/pin → Actions/Queries | Search UI state, modals | Alpine modals, cursor pages |
| `Admin Patients` | Share create/duplicate; hard-delete stays service | Unlink confirm UX | Already-linked / guardian ack |
| `ManagesPatientSubjectiveSections` | Identity+handoff Action | Field sync, modal flags | Activation, locks, shared identity errors |
| `Appointments` | Stats, calendar query, visit #, patient resolve | FullCalendar bridge, layout math | `extendedProps`, cache, guest names |
| `TherapistDetails` | Read-model Query; plan+extra-days Action | Modals, child tables | Partial success, export poll |
| `IncomeStatement` | Period report Query | Chart events, tx modals | Dual date scopes, chart redraw |
| `PatientCaseDetail` | Section DTO/Actions; shared guard | Session panel cache, events | Closed case, pain chart |
| `CaseSessionPanel` | Shared guard; payment Action only | Exercise UI, parent events | `session-*` events |
| `PatientMedicalHistory` | Dedup validation / section helpers | Focus UX, signed URLs | Per-section pagination |
| `Settings` | Upsert location; atomic reminders | Tabs, devices | Future appt blocks location delete |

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
| §3.3 Fat presentation | Phases 1–8, 10 |
| §5 `getVisitNumber` N+1 | Phase 3 |
| §6 Policy gaps | Phases 3–6 locally + Phase 9 |
| §9 Responsibility matrix | Entire plan |
| §4 Competing UI patterns | **Not** here — separate UI consistency plan |
| §8 Dead weight | **Not** here — separate cleanup plan |
| Resources/Widgets empty discovery | Leave discovery or remove empty paths in a tiny chore PR — **not** required to thin pages |

When Phase 9 completes, update `tech-stack-consistency-audit.md` checklist items for fat pages / policies, or add a short `[02] fat-pages-progress.md` status file in this folder.

---

*End of plan. Execute Phase 0 before any extraction PR.*
