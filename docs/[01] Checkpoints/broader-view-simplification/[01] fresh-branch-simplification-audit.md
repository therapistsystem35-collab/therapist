# Fresh branch simplification audit — broader view

**Date:** 2026-09-13  
**Branch:** `dev` (working tree included)  
**Method:** Code-only scan of `app/`, `resources/views/filament/`, `bootstrap/`, and `tests/` as needed for ownership. **No prior checkpoint reports, plans, or audit markdown were read.** Supplemental passes folded in after verification: Filament ([Scan Filament fat/duplication](e5d6c597-ac12-4afd-91e0-8a30feaceed8)) → §1 / H1 / H1b; Domains ([Scan Domains layering bloat](923b5862-6b8d-445b-bb75-5dd98f9aa396)) → §4.3 / H4b / H7 / H11–H12.  
**Question:** Can the code related to this branch be simplified using a broader view?  
**Fix status:** Phases 0–8 in **§8 Phased fix plan** — ☐ not started

---

## 1. Verdict

**Yes — but not mainly by slicing more `Manages*` traits.**

The branch already moved a lot of UI weight into Concerns and Livewire children. From a system-wide view, remaining complexity clusters into four shapes:

1. **Dual ownership (systemic)** — ~20 `Manages*` traits are still composed on **both** a Page (often Pest bridge) and a Livewire island whose Blade is already production. Not just medical history / subjective / add-patient: also Settings tabs, income-statement transactions, case field modals, Admin patient modal, Admin therapist tabs.
2. **Parallel twins** — Admin/Physio patient create + exercise payload helpers, calendar vs patient-chain booking time UI, patient vs case document Concerns, document upload Actions, Physio/Therapist export Actions.
3. **Presentation fat that is still real workflow** — appointment booking, case session panel, subscription-plan admin — large because the product surface is large, not because folders are wrong. (Income-statement / settings look “fat” mainly because of dual-host, not missing folders.)
4. **Domain micro-layering + clones** — thin Action→Service forwards; Subscriptions micro-Services; **four parallel clinical-history Service+Repo+DTO stacks**; god `PatientRepository` (~1075 LOC); Notifications domain overbuilt vs ~4 Filament touchpoints; document-upload Action clones (see H4).
5. **Legacy dead weight** — `ManagesLegacyCalendarViews` (~396 LOC) is marked `@legacy-inactive` on `Appointments` but still inflates composed size.

**Net:** Meaningful simplification is still available (~15–25% of Patients/Notifications/upload boilerplate is removable without dissolving domain boundaries). Highest ROI is ending **dual-host trait mirroring**, **collapsing parallel CRUD/upload twins**, and **trimming god/dual-API repos** — not inventing another round of trait files or 1:1 Interfaces.

**Composed size reality check** (host file lines ≠ what Livewire hydrates):

| Host | Host LOC | Nested composed ≈ |
|------|--------:|------------------:|
| `PatientCaseDetail` | 652 | ~2520 |
| `PatientMedicalHistory` | 325 | ~2450 |
| `PatientSubjectiveInfo` | 120 | ~2165 |
| `Settings` | 127 | ~1940 |
| `PatientsList` (+ AddPatient nest) | 687 | ~1920 |
| `TherapistDetails` | 420 | ~1910 |
| `CaseSessionPanel` | 752 | ~1510 |
| `Appointments` | 633 | ~1490 |
| `IncomeStatement` | 593 | ~1480 |

---

## 2. Scope of “this branch”

Measured against merge-base with `main` plus the current dirty tree.

| Signal | Observation |
|--------|-------------|
| Scale | ~2.1k files touched historically on `dev`; Filament ≈ **35.7k** PHP LOC; Domains ≈ **59k** PHP LOC |
| Active WIP (uncommitted) | Add-patient Concern split; appointment booking moved under `Livewire/Concerns`; template fill modal extracted; `SessionExerciseLogModal`; Admin therapist create Concern; Template designer Concerns; thin domain service/repo edits |
| Presentation shape | **54** Concern PHP files under `app/Filament/**/Concerns`; **27** Livewire components; densest trait hosts: medical history (8), subjective (7), case detail (7), admin therapist details (7), physio settings (6) |
| Domain shape | Heavy Action density in Patients / Therapists / Subscriptions / Exports; Interfaces mostly reduced to true polymorphic drivers (`ISubscriptionPaymentGateway`, `IMessageChannel`, `ITurnstileService`) |

This audit treats “branch code” as the **current Filament + Domain architecture on `dev`**, with emphasis on the surfaces the WIP is actively reshaping.

---

## 3. Broader thesis

```
File size ↓  ≠  system simpler
Trait count ↑ ≠  system simpler
Livewire child + parent still composing same Concern = complexity relocated, not removed
```

**Simplification that works here:**

- One runtime owner per workflow (Page *or* Livewire child, not both).
- Shared pure helpers for repeated UI algorithms (time field composers, phone/duplicate flows already partly shared).
- Shared Application pipeline for repeated upload/export algorithms where rules are the same shape.
- Call Services directly for single-aggregate CRUD; reserve Actions for multi-step / multi-table / event-ending work.

**Simplification that does not work here:**

- Splitting a 700-line Concern into three 250-line Concerns while the same Page still mounts all of them *and* a child that also mounts them.
- Keeping a “Pest bridge” that forces production Pages to keep full modal Concern surface area forever.
- Adding 1:1 `I*Service` / `I*Repository` wrappers (already largely gone — keep it that way).

---

## 4. Inventory snapshot (code facts)

### 4.1 Largest Filament PHP units (current tree)

| Lines | Path |
|------:|------|
| 765 | `app/Filament/Physio/Livewire/Concerns/ManagesAppointmentBooking.php` |
| 764 | `app/Filament/Physio/Concerns/ManagesIncomeStatementTransactions.php` |
| 752 | `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php` |
| 712 | `app/Filament/Admin/Pages/SubscriptionPlans.php` |
| 711 | `app/Filament/Admin/Concerns/ManagesAdminPatientModal.php` |
| 687 | `app/Filament/Physio/Pages/PatientsList.php` |
| 672 | `app/Filament/Physio/Concerns/ManagesPhysioSettingsReminders.php` |
| 654 | `app/Filament/Admin/Pages/Templates.php` |
| 652 | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` |
| 629 | `app/Filament/Physio/Patients/Concerns/ManagesPatientCaseFieldModals.php` |

### 4.2 Concern density by folder

| Count | Folder |
|------:|--------|
| 19 | `Filament/Physio/Patients/Concerns` |
| 16 | `Filament/Physio/Concerns` |
| 9 | `Filament/Concerns` (shared) |
| 7 | `Filament/Admin/Concerns` |
| 2 | `Filament/Physio/Templates/Concerns` (WIP) |
| 1 | `Filament/Physio/Livewire/Concerns` (booking moved here) |

### 4.3 Domain Action / Service density (approx.)

| Domain | Actions | Services | Notes |
|--------|--------:|---------:|-------|
| Patients | 21 | 13 | Fat creates + **4× clinical-history CRUD clones**; `PatientRepository` ~1075 LOC / ~38 methods |
| Therapists | 19 | 9 | Includes 341-line `CreateTherapistWithSubscriptionAction` |
| Subscriptions | 9+ addon | 18 | Real billing call volume; many 2–3 method Services around expiry/popups |
| Exports | 11 | 1 | Twin Physio/Therapist generate Actions (~750 LOC combined) |
| Notifications | 1 | 1 | **45 PHP files** vs ~4 Filament callers; `NotificationRepository` dual `forUser`/`forUsers` API (~406 LOC) |
| Sessions | **0** | 3 | **North-star pattern** — Service + DTO; Filament calls Services directly |
| Injuries | 7 | 5 | Upload Action twin of Patients/Exercises |
| Exercises | 8 | 1 | Action→Repo (no Service); 4 Presenters for library rows — OK |

True polymorphic Interfaces remaining: payment gateway + automation message channel + Turnstile (+ behavioral Notification contracts). **No 1:1 IService/IRepository maze** — keep it that way.

**Dead / leftover:** `Patients/Presenters/PatientPresenter` — no production `app/` callers (tests only). Patients phone Support files are `@deprecated` `class_alias` → Users — finish migration and delete.

---

## 5. Ranked simplification opportunities

### H1 — End dual-host trait mirroring (High) — largest lever

Pattern: Blade mounts a thin Livewire shell; Page still `use`s the same fat Concern so Pest can call methods on the page. Runtime hydrates **two** public property graphs.

| Concern family | Page (bridge) | Livewire (production) |
|----------------|---------------|------------------------|
| `ManagesAddPatient*` | `PatientsList` | `PhysioPatientModal` |
| `ManagesAdminPatientModal` | Admin `Patients` | `AdminPatientModal` |
| Settings ×4 | `Settings` | `PhysioSettings*Tab` |
| Medical history ×4 | `PatientMedicalHistory` | `Patient*Section` |
| Subjective ×2 (+ portal) | `PatientSubjectiveInfo` | `Subjective*Section` |
| Case fields / templates | `PatientCaseDetail` | `PatientCaseFieldModals`, `CaseSessionPanel` |
| Income transactions | `IncomeStatement` | `IncomeStatementTransactionsTable` (47 L shell + 764 L trait) |
| Admin therapist tabs ×4 | `TherapistDetails` | `AdminTherapist*Tab` |

**Order that actually simplifies:** (1) own behavior only on the Livewire component → (2) test that component → (3) drop trait from the Page → (4) only then split leftover fat. More traits *before* step 3 is filing.

**Medical history (concrete):** Parent still `use`s all clinical Concerns + documents while islands already own writes; `mount()` still loads chronic/allergy collections the islands own. Keep shell only — auth, breadcrumbs, sleep pattern, section counts, documents (if page-owned), event relays.

**Subjective (concrete):** Same. Prefer shared `AppointmentBookingModal` over a second `ManagesPatientAppointmentBooking` (~288 LOC) time-field stack on profile/subjective pages.

**Case templates (concrete):** `ManagesAssignedTemplates` + `ManagesTemplateFillModal` on **both** `PatientCaseDetail` and `CaseSessionPanel` — pick one host per context via `templateAssignmentContext()` hooks.

**Income statement / Settings (concrete):** Classic “extracted but not owned” — 47–45 L tab shells still leave the 600–760 L Concern on the parent Page.

---

### H1b — Delete or quarantine legacy calendar (High)

`ManagesLegacyCalendarViews` (~396 LOC) on `Appointments` is explicitly `@legacy-inactive` (“FullCalendar replacement — do not call from new code”) but still contributes to ~1490 composed LOC on that page. If only tests keep it alive, move behind a test-only harness or delete with test updates. Pure dead weight relative to product.

### H2 — Collapse the add-patient “production + Pest bridge” tax (High)

Current pattern (coherent but costly):

- Facade: `ManagesAddPatientModal` → FormState + Search + Create (good composition).
- Production: nested `PhysioPatientModal` Livewire.
- Tests: `PatientsList` still `use`s the full modal Concern; Blade includes the modal partial only when `app()->runningUnitTests()`.

**Broader cost:** `PatientsList` remains 687 LOC and permanently coupled to create/search state it does not own in production.

**Simplification options (pick one):**

1. Point Pest at `PhysioPatientModal` directly (preferred) and remove modal Concern from `PatientsList`.
2. Keep a tiny test-only harness component — never the list page.

Admin side is worse for the same family: `ManagesAdminPatientModal` is still a **711-line monolith** (search, create, link, soft/hard delete). Physio already showed the split shape; Admin has not followed.

---

### H3 — Shared UI algorithm: appointment time / location composers (High)

Near-duplicate public APIs:

| Concern | Lines | Role |
|---------|------:|------|
| `Livewire/Concerns/ManagesAppointmentBooking` | 765 | Calendar / global booking modal |
| `Patients/Concerns/ManagesPatientAppointmentBooking` | 288 | Patient-chain booking panel |

Shared concepts already duplicated by name: `requiresClinicLocationSelection`, `therapistLocations`, hour/minute/period sync, `compose*Time24`, duration options.

**Broader fix:** Extract a small pure collaborator (or shared Concern with hooks) for time-field normalization + location defaults. Keep save/authorize paths panel-specific. Do **not** merge both UIs into one mega-component — merge the algorithm, not the chrome.

Moving booking under `Livewire/Concerns` (WIP) is directionally right for calendar ownership; it does not by itself remove the patient-chain twin.

---

### H4 — Shared Application pipeline: document uploads (High)

| Action | Lines |
|--------|------:|
| `UploadExerciseDocumentFileAction` | 178 |
| `UploadInjuryDocumentFileAction` | 178 |
| `UploadPatientDocumentFileAction` | 163 |
| `UploadExerciseImageFileAction` | 135 |

Same choreography: hash → duplicate path → quota reserve → disk put → DB transaction → rollback delete.

Storage facade is already centralized (`Storage\Support\PatientDocumentStorage`; Patients namespace is a deprecated `class_alias`). The **Actions** are still copy-pasted.

**Broader fix:** One internal uploader (Support/Service) parameterized by table/path/DTO mapper; thin domain Actions become adapters. This removes ~400–500 LOC of near-identical risk surface (quota + R2 + duplicates).

### H4b — Collapse clinical-history CRUD stacks (High)

Domain-side twin of medical-history UI fat. Four near-identical pipelines serve **one** Physio medical-history surface:

- Services: `MedicalHistoryService`, `MedicationService`, `SurgicalHistoryService`, `RehabilitationService`
- Matching Repos + Create/Update DTO pairs

Same shape: list/count/paginate/create/update/delete + light validation. **Sessions already shows the target:** Service + DTO, **0 Actions**, Filament calls Services directly.

**Broader fix (pick one):** one `ClinicalHistoryService` with typed section handlers, **or** keep thin Services but share a patient-owned CRUD repository/trait. Pairs with H1 UI ownership purge — don’t only thin Concerns while leaving 4× domain clones.

---

### H5 — Export twins (Medium–High)

`GeneratePhysioExportAction` (348) + `GenerateTherapistExportAction` (402) are structural twins. Same for expire/download URL Actions.

**Broader fix:** Shared export engine with panel/tenant strategy objects. Keep separate Action entrypoints if product language differs, but stop maintaining two full pipelines.

---

### H6 — Stop treating “more Concerns” as the default next step on remaining fat (Medium)

WIP that **is** coherent:

| Change | Why it helps |
|--------|----------------|
| `ManagesAddPatientModal` facade over FormState/Search/Create | Clear seams; single import |
| Booking Concern moved beside `AppointmentBookingModal` | Ownership closer to runtime host |
| `ManagesTemplateFillModal` split from assignment list | Separates fill vs assign |
| `SessionExerciseLogModal` extracted from session panel | Real component boundary |
| Admin `ManagesAdminTherapistCreate` extracted | Matches physio split direction |
| Template `ManagesTemplateDesignerFields` / SurveyPreview | EditTemplate was a designer kitchen sink |

WIP / direction risk:

- Facade traits that only `use` other traits are fine **once**; stacking facades of facades will obscure call graphs.
- Splitting without deleting parent ownership (H1) increases file count while Pages stay fat.
- `CaseSessionPanel` is still 752 LOC after exercise-log extraction — next cuts should be payment / template / treatment edit as **children**, not more traits on the same component.

Remaining giants that are mostly **essential product surface** (simplify carefully):

- Income statement transactions Concern (764)
- SubscriptionPlans / PlanDetails admin pages
- Physio settings reminders (672)
- Patient Profile (597) / Admin Exercises list (533)

For these, prefer **Livewire islands or domain query services**, not trait shards that remain on the same Page.

---

### H7 — Domain layer: thin forwards, Subscriptions micro-services, Action vs Service rule (Medium)

**North star already in tree:** Sessions (0 Actions) + clinical-history Services called from Filament. Prefer that for single-aggregate CRUD. Keep Actions for multi-aggregate / tx / upload / export.

Confirmed thin / near-thin Actions:

- `DeleteTherapistAction` — catch + forward to `TherapistService`
- Template create/update — NameCasing then `TemplateService`
- Location create/update — `TherapistLocationService`
- Several Users Actions are correctly tiny (role forceFill) — **keep** those; they are not Service forwards

Subscriptions has many Services with **2–3 public methods** (`SubscriptionExpiryGraceService`, `ReferralGiftPopupService`, expiry WhatsApp/grace/sender siblings). Filament call volume is real (~38 files) but skewed to `FeatureAccessService` / assignment / Whish — leave those; merge the expiry/popup cluster.

**Cross-domain smells (Med):** `GetDailyBriefingAction` composing Patient list + Analytics Services; Repositories injecting `Users/Services/NameSearchService` (`PatientRepository`, `AdminPatientRepository`, `TherapistRepository`) — move name-search to Core/Support or a shared query helper so data layer does not depend on a cross-domain Service.

**Broader fix:**

- Delete Action classes that only wrap one Service method; call the Service from the authorized Page/Controller.
- Group expiry / assignment / cancellation into fewer Services with clear sections — or keep micro-services but stop adding new ones for single methods.
- Do **not** reintroduce Interface folders for single implementations.
- Do **not** invent an `ExerciseService` *and* keep all Exercise Actions — pick Service-first *or* Action→Repo, not both later.

Large Actions that should **stay** Actions (multi-step): `AdminCreatePatientAction` (490), `CreateTherapistWithSubscriptionAction` (341), export generators, upload pipelines (until H4 lands).

### H11 — Split `PatientRepository` god object (High–Medium)

`Patients/Repositories/PatientRepository.php` (~1075 LOC, ~38 methods) mixes list/search, counts/analytics, ownership finds, mutations, file-no generation, guardian, hard-delete/clinical guards (`assertUnlinkAllowed`, `buildHardDeleteSummary`).

**Broader fix:** focused query objects / repos (list, identity/file-no, unlink/hard-delete) **without** adding interfaces. Keep business guards out of the list/search path.

### H12 — Shrink Notifications dual API / over-layer (Medium)

`NotificationRepository` (~406 LOC) duplicates almost every op as `forUser` **and** `forUsers`, plus aliases (`markRead` → `markAsRead`). Domain has ~45 PHP files (Events/Routing/Recipients/Messages/Contracts) for ~4 Filament touchpoints.

Architecture is coherent for multi-audience routing, but cost/benefit is poor. **Keep** `notify(NotifiableEvent)` + router if typed events stay; delete repo aliases; consider merging per-channel MessageBuilder+Rules into fewer files. Not a “delete the domain” item.

---

### H8 — Admin ↔ Physio exercise write path + document Concern twins (Medium)

Parallel stacks:

- Admin: `HandlesAdminExercisePayload` (367) + fat `ExerciseDetails` / `Exercises` pages
- Physio: `HandlesPhysioExerciseWrite` (213) + `ManagesPhysioExerciseCreateForm` + page/details + `SessionExerciseLogModal`
- Documents: `ManagesPatientDocuments` (398) ↔ `ManagesCaseDocuments` (234) — same authorize→upload/update/delete→`FileUsage` shape

Validation/payload shaping overlaps; authorization and creater-type side effects differ. Exercise write reuse on the new session modal is already a good pattern.

**Broader fix:** Shared payload normalizer + rules bag in `Domains/Exercises`; optional shared document-UI helper for refresh/notify. Keep panel-specific authorize/notify in Filament. Avoid a shared Filament Concern that secretly branches on panel.

---

### H9 — AppServiceProvider as registry dump (Low–Medium)

`AppServiceProvider` (~357 LOC): only **2** polymorphic `bind()`s (gateway + Turnstile) — correct. Weight is **26** `Gate::policy` (earned without Shield) + Livewire aliases + Event listens.

**Broader fix:** Move Livewire aliases to a Filament/Livewire provider for readability; keep policy registration. Not binding soup — don’t “simplify” by inventing Interface folders.

---

### H10 — Debug / operational traits on hot pages (Low)

`LogsFilterApplyDebug` (~213 LOC) is toggled by config and used from list pages. Fine as ops tooling; do not expand it. If filter Apply logging stays rare, consider moving browser DevTools emission behind a single helper so list pages do not feel heavier than they are.

---

## 6. What should NOT be simplified away

| Area | Why complexity is earned |
|------|--------------------------|
| EncryptedId + Policies + therapist scoping | Security model; never “simplify” by exposing raw IDs or trusting UI |
| Multi-step patient/therapist create Actions | User + profile + links + events + passwords belong in one transactional Action |
| Quota-aware uploads | Easy to get wrong; share carefully (H4), do not inline into Pages |
| Closed-case guards | Cross-cutting clinical invariant; trait is appropriate |
| Chart.js-owned Filament pages | Product standard; keep Page thin on data wiring only |
| Polymorphic gateway / message channel Interfaces | Real alternate drivers |
| Sessions Service-first shape | Canonical single-aggregate pattern — expand this, don’t Action-wrap it |
| Fat multi-step Creates / exports / Whish | Earned product complexity |
| Notification presenter / row presenters that have callers | UI shaping without bloating Models (Model query ban is correct). Drop dead `PatientPresenter` only |

---

## 7. WIP coherence check (dirty tree)

| Item | Verdict |
|------|---------|
| Add-patient 3-way Concern + facade | **Good** — clear seams |
| PatientsList still using facade for Pest | **Debt** — remove after tests retarget (H2) |
| Booking moved to `Livewire/Concerns` | **Ownership move, not a shrink** — still ~765 LOC / ~38 methods; twin on patient pages remains (H3). Prefer domain/UI helpers over further trait shards. |
| `ManagesTemplateFillModal` extraction | **Good** file split; dual host on CaseDetail + CaseSessionPanel remains (H1) |
| `SessionExerciseLogModal` | **Good** real component boundary |
| Admin therapist create Concern | **Good**; Admin patient modal still monolith (H2) |
| Template designer Concerns | **Good** direction for EditTemplate |
| Domain repo/service touch-ups in WIP | Neutral — keep Filament out of query details |

Overall: the WIP pattern is **coherent** when it creates a new runtime owner. It is **incomplete** when it only relocates methods while parents keep the same `use` list.

---

## 8. Phased fix plan (edit this report as you complete)

**Rule:** one phase ≈ one PR. Order matters so each step **deletes coupling** rather than adding folders. Mark ☐ → ✅ here when done.  
**Non-goal:** “every Filament PHP file under N lines” via trait fission.

### Tracker

| Phase | Findings | Theme | Status |
|------:|----------|-------|--------|
| 0 | — | Freeze “one runtime owner” rule + dual-host inventory | ☐ |
| 1 | H1 | Dual-host purge (Settings, income, medical, subjective, case, Admin therapist) | ☐ |
| 2 | H1b | Delete / quarantine `ManagesLegacyCalendarViews` | ☐ |
| 3 | H2 | Retarget Pest add-patient; split Admin patient modal | ☐ |
| 4 | H3 | Shared booking time/location composers | ☐ |
| 5 | H4, H4b | Upload pipeline Support + clinical-history CRUD collapse | ☐ |
| 6 | H5, H11, H12 | Export engine (if churn) + PatientRepository split + Notifications trim | ☐ |
| 7 | H6 follow-on | CaseSessionPanel children (payment / template / treatment) | ☐ |
| 8 | H7, H8, H9, H10 | Thin Actions, exercise/document twins, provider hygiene, debug traits | ☐ |

---

### Phase 0 — Ownership contract + inventory ☐

**Goal:** Everyone agrees: Page *or* Livewire child owns a workflow Concern — never both.

**Do**
1. List dual-host pairs from H1 table (Page bridge vs Livewire production).
2. Write success metric: parent `use` list shrinks; Pest targets children; islands remain sole mutators.
3. Forbid new Concern files unless a parent ownership path is deleted or a new Livewire host is created.

**Done when:** inventory checked against §5 H1 table; no code change required.

---

### Phase 1 — H1: Dual-host purge ☐

**Goal:** Runtime hydrates one public property graph per workflow.

**Order inside this phase (can be multiple PRs, same rules)**

| Wave | Surface | Page (drop trait) | Livewire (sole owner) |
|------|---------|-------------------|------------------------|
| 1a | Settings ×4 | `Settings` | `PhysioSettings*Tab` |
| 1b | Income transactions | `IncomeStatement` | `IncomeStatementTransactionsTable` |
| 1c | Medical history ×4 | `PatientMedicalHistory` | `Patient*Section` |
| 1d | Subjective ×2 (+ portal) | `PatientSubjectiveInfo` | `Subjective*Section` |
| 1e | Case fields / templates | `PatientCaseDetail` | `PatientCaseFieldModals` / pick one host via `templateAssignmentContext()` |
| 1f | Admin therapist tabs ×4 | `TherapistDetails` | `AdminTherapist*Tab` |

**Per wave**
1. Own behavior only on the Livewire component.
2. Retarget Pest to that component.
3. Drop trait from the Page (shell keeps auth, breadcrumbs, counts, event relays only).
4. Only then split leftover fat — not before.

**Medical / subjective concrete:** stop parent `mount()` loading collections the islands own. Prefer shared `AppointmentBookingModal` over a second patient-chain time-field stack (pairs with Phase 4).

**Verify:** dual-owned Concerns for these surfaces = 0.

---

### Phase 2 — H1b: Legacy calendar out ☐

**Goal:** Stop inflating `Appointments` composed LOC with `@legacy-inactive` code.

**Touch:** `ManagesLegacyCalendarViews` on `Appointments`.

**Do:** Delete or move behind a test-only harness; update tests that still call it.

**Verify:** trait gone from production `Appointments`.

---

### Phase 3 — H2: Add-patient Pest bridge + Admin modal split ☐

**Goal:** `PatientsList` is not permanently coupled to create/search state it does not own in production; Admin catches up to Physio split shape.

**Do**
1. Point Pest at `PhysioPatientModal` (preferred) or a tiny test-only harness — never the list page.
2. Remove `ManagesAddPatient*` from `PatientsList`.
3. Split `ManagesAdminPatientModal` (711 LOC monolith) like Physio: FormState / Search / Create (or equivalent) + Livewire host; then drop Page dual-host.

**Verify:** production path only; no modal Concern on list page; Admin modal no longer single 700+ LOC blob on Page.

---

### Phase 4 — H3: Shared booking time/location helper ☐

**Goal:** One algorithm for time-field / location defaults; keep panel-specific save/authorize.

**Touch:** `Livewire/Concerns/ManagesAppointmentBooking` (765), `Patients/Concerns/ManagesPatientAppointmentBooking` (288).

**Do**
1. Extract pure collaborator (or shared Concern with hooks) for `requiresClinicLocationSelection`, location defaults, hour/minute/period sync, `compose*Time24`, duration options.
2. Do **not** merge both UIs into one mega-component.
3. Do **not** shard the 765-line booking Concern further before this extract.

**Verify:** duplicated composers deleted; both hosts call shared helper.

---

### Phase 5 — H4 / H4b: Upload pipeline + clinical-history CRUD ☐

**Goal:** One risk surface for uploads; one CRUD backbone for medical-history domain clones.

**Upload (H4)**
1. Internal Support/Service: hash → duplicate → quota → disk → DB → rollback delete.
2. Thin domain Actions (`Upload*Document*`, image) become adapters (&lt; ~40 LOC).

**Clinical history (H4b)** — pick one
- One `ClinicalHistoryService` with typed section handlers, **or**
- Keep thin Services but share a patient-owned CRUD repository/trait.

Target shape: Sessions (Service + DTO, 0 Actions, Filament calls Services). Pair with Phase 1 UI ownership — don’t only thin Concerns while leaving 4× domain clones.

**Verify:** upload unique logic in one pipeline; not 4× full history stacks.

---

### Phase 6 — H5 / H11 / H12: Exports + god/dual-API repos ☐

**Goal:** Stop twin pipelines and trim repo surface where call volume is tiny.

| Sub | Finding | Work | Status |
|-----|---------|------|--------|
| 6a | H5 | Shared export engine; keep panel Action entrypoints if product language differs | ☐ |
| 6b | H11 | Split `PatientRepository` (~1075 LOC) by concern (list, identity/file-no, unlink/hard-delete) — **no** new 1:1 interfaces | ☑ |
| 6c | H12 | Trim `NotificationRepository` `forUser`/`forUsers` aliases; consider merging MessageBuilder+Rules; keep `notify` + router | ☑ |

**Verify:** no new interfaces; PatientRepository no longer one god object; Notifications aliases gone.

---

### Phase 7 — H6 follow-on: CaseSessionPanel children ☐

**Goal:** Further cuts are **children**, not more traits on the same component.

**Do:** Extract payment / template / treatment edit as Livewire children (follow `SessionExerciseLogModal` pattern). Leave essential giants (SubscriptionPlans, reminders, Profile) alone unless a real island boundary appears.

**Verify:** `CaseSessionPanel` LOC drops via child ownership, not trait shards on the same host.

---

### Phase 8 — Opportunistic domain / twin hygiene (H7–H10) ☐

| Item | Work | Status |
|------|------|--------|
| H7 | Delete Action classes that only wrap one Service method; merge Subscriptions expiry/popup micro-services; move name-search off cross-domain repo injection into Core/Support | ☑ |
| H8 | Shared exercise payload normalizer + rules in Domains/Exercises; optional document-UI helper — keep panel authorize/notify separate | ☑ |
| H9 | Move Livewire aliases out of `AppServiceProvider` for readability; keep `Gate::policy` | ☐ |
| H10 | Do not expand `LogsFilterApplyDebug`; optional single helper for DevTools emission | ☐ |
| Dead weight | Delete unused `PatientPresenter` + finish phone `class_alias` → Users migration | ☐ |

**Must not:** reintroduce 1:1 `I*Service` / `I*Repository`; invent `ExerciseService` *and* keep all Exercise Actions.

---

## 9. Success metrics

| Metric | Suggest | Status |
|--------|---------|--------|
| Dual-owned Concerns | 0 islanded Concerns `use`d by both Page and its Livewire child | ☐ |
| Legacy calendar | `ManagesLegacyCalendarViews` gone from production `Appointments` | ☐ |
| `PatientsList` modal coupling | Production path only; no `ManagesAddPatient*` on the list page | ☐ |
| Upload Action unique logic | One shared pipeline; domain Actions &lt; ~40 LOC adapters | ☐ |
| Clinical-history domain clones | Shared CRUD backbone or one service; not 4× full stacks | ☐ |
| `PatientRepository` | Split by concern; no new 1:1 interfaces | ☑ |
| New 1:1 Interfaces | 0 | ☐ |
| New Concern files | Allowed only with a deleted parent ownership path or a new Livewire host | ☐ |
| Action vs Service | Single-aggregate CRUD → Service (Sessions rule); multi-step → Action | ☑ |

---

## 10. Direct answer

**Can the branch-related code be simplified with a broader view?**

**Yes.** The important simplifications are cross-cutting:

- finish extracting **ownership**, not methods;
- collapse **Admin/Physio, upload/export, and clinical-history CRUD twins**;
- trim **god/dual-API repos** (`PatientRepository`, `NotificationRepository`) and Notifications cost where call volume is tiny;
- use **Sessions as the Action vs Service rule**; stop growing pass-throughs;
- treat remaining 600–700 LOC workflow Concerns as candidates for **children or shared algorithms**, not endless trait shards.

Do **not** chase: more 1:1 Interfaces, wrapping every Service in an Action, or dissolving Patients/Subscriptions/Therapists product domains.

The branch is already mid-flight on the right structural idea (Livewire hosts + Concern seams + lean polymorphic Interfaces). The broader-view gap is **completing deletes and twin merges**, so complexity leaves the system instead of changing directory.
