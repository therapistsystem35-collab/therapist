# Fresh branch simplification audit — broader view

**Date:** 2026-09-13 (re-verified **2026-09-19** against `3b80315c`)  
**Branch:** `dev` (working tree included)  
**Method:** Code-only scan of `app/`, `resources/views/filament/`, `bootstrap/`, and `tests/` as needed for ownership. **No prior checkpoint reports, plans, or audit markdown were read.** Supplemental passes folded in after verification: Filament ([Scan Filament fat/duplication](e5d6c597-ac12-4afd-91e0-8a30feaceed8)) → §1 / H1 / H1b; Domains ([Scan Domains layering bloat](923b5862-6b8d-445b-bb75-5dd98f9aa396)) → §4.3 / H4b / H7 / H11–H12.  
**Question:** Can the code related to this branch be simplified using a broader view?  
**Fix status:** Phase 0–1 ✅ · Phase 2 (H1b) ✅ · Phase 3–4 ✅ · Phase 5 ✅ · Phase 6 ✅ · Phase 7 ✅ · Phase 8 ✅ — see §8 tracker. **Re-verify 2026-09-19:** planned H1–H12 / Phases 0–8 still ✅ in code; residual ⚠️ = earned product surface only.

---

## 1. Verdict

**Yes — but not mainly by slicing more `Manages*` traits.**

The branch already moved a lot of UI weight into Concerns and Livewire children. From a system-wide view, remaining complexity clusters into four shapes:

1. ✅ **Dual ownership (systemic)** — H1 purge done for Settings, income, medical history, subjective, case field modals, Admin patient modal, Admin therapist **tabs**, Physio add-patient, Admin therapist create (`AdminTherapistCreateModal` sole host).
2. ✅ **Parallel twins collapsed** — document upload Actions share `DocumentFileUploader`; ✅ Physio/Therapist export engines + `ExportTenantStrategy`; ✅ Admin patient modal FormState/Search/Create/Delete facade; ✅ booking algorithm shared (`AppointmentBookingComposer` + `ResolvesAppointmentBookingLocations`); ✅ patient/case document UI shares `DocumentTablePreview` + `DocumentFileUsageGuard` (panel authorize/Actions stay separate — no branching mega-Concern).
3. ⚠️ **Presentation fat that is still real workflow** — appointment booking chrome, subscription-plan admin — large because the product surface is large (earned; §6). Dual-host on income/settings ✅ removed; CaseSessionPanel children ✅.
4. ✅ **Domain micro-layering** — Subscriptions expiry cluster merged into `SubscriptionExpiryService` + `TherapistSubscriptionPopupService` (H7). ✅ clinical-history CRUD shares `PatientOwnedCrud` + `ForwardsPatientOwnedCrud`; ✅ `PatientRepository` split; ✅ Notifications trim; ✅ document-upload in `DocumentFileUploader`.
5. ✅ **Legacy dead weight** — `ManagesLegacyCalendarViews` removed from production `Appointments` (file gone).

**Net:** Planned H1–H12 / Phases 0–8 ✅. Remaining ⚠️ are **earned product surface** — not unfinished dual-host / twin deletes.

**Composed size reality check** (host file lines ≠ what Livewire hydrates):

| Host | Host LOC | Nested composed ≈ |
|------|--------:|------------------:|
| `PatientCaseDetail` | 793 | ~2520+ (grew; still owns case templates/docs) |
| `PatientMedicalHistory` | 325 | ~2450 |
| `PatientSubjectiveInfo` | 120 | ~2165 |
| `Settings` | 127 | ~1940 |
| `PatientsList` (+ AddPatient nest) | 681 | ~1920 |
| `TherapistDetails` | 420 | ~1910 |
| `CaseSessionPanel` | 384 | ~1100 |
| `Appointments` | 633 | ~1490 |
| `IncomeStatement` | 593 | ~1480 |

---

## 2. Scope of “this branch”

Measured against merge-base with `main` plus the current dirty tree.

| Signal | Observation |
|--------|-------------|
| Scale | ~2.1k files touched historically on `dev`; Filament ≈ **35.7k** PHP LOC; Domains ≈ **59k** PHP LOC |
| Active WIP (uncommitted) | Originally: add-patient Concern split; booking under `Livewire/Concerns`; template fill / session children; Admin therapist create. **2026-09-19:** planned ownership work landed (see §8). |
| Presentation shape | **~61** Concern PHP files under `app/Filament/**/Concerns`; **~30** Livewire component hosts; densest remaining fat: booking, income transactions, settings reminders, SubscriptionPlans, case detail shell |
| Domain shape | Heavy Action density in Patients / Therapists / Subscriptions / Exports; polymorphic Interfaces: gateway + message channel (+ CompanyExpenses `I*` contracts still present — watch for 1:1 creep) |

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

### 4.1 Largest Filament PHP units (re-verified 2026-09-19)

| Lines | Path |
|------:|------|
| 793 | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` |
| 762 | `app/Filament/Physio/Concerns/ManagesIncomeStatementTransactions.php` |
| 712 | `app/Filament/Admin/Pages/SubscriptionPlans.php` |
| 703 | `app/Filament/Physio/Livewire/Concerns/ManagesAppointmentBooking.php` |
| 681 | `app/Filament/Physio/Pages/PatientsList.php` |
| 675 | `app/Filament/Physio/Concerns/ManagesPhysioSettingsReminders.php` |
| 644 | `app/Filament/Admin/Pages/Templates.php` |
| 499 | `app/Filament/Physio/Patients/Concerns/ManagesPatientCaseFieldModals.php` |
| 384 | `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php` |
| 23 | `app/Filament/Admin/Concerns/ManagesAdminPatientModal.php` (facade; FormState/Search/Create/Delete) |

### 4.2 Concern density by folder

| Count | Folder | Notes (2026-09-19) |
|------:|--------|-------------------|
| — | `Filament/**/Concerns` total | **~61** Concern PHP files (was ~54 at first audit) |
| — | Livewire component hosts | **~30** under `Filament/**/Livewire` (excl. Concerns) |

### 4.3 Domain Action / Service density (approx.)

| Domain | Actions | Services | Notes |
|--------|--------:|---------:|-------|
| Patients | 21 | 13 | Fat creates; clinical-history CRUD shared via traits; `PatientRepository` split (H11) |
| Therapists | 19 | 9 | Includes 341-line `CreateTherapistWithSubscriptionAction` |
| Subscriptions | 7+ addon | ~15 | Real billing call volume; expiry clustered in `SubscriptionExpiryService` + popup Service |
| Exports | 11 | 1 | Twin Physio/Therapist generate Actions (~750 LOC combined) |
| Notifications | 1 | 1 | **45 PHP files** vs ~4 Filament callers; `NotificationRepository` dual `forUser`/`forUsers` API (~406 LOC) |
| Sessions | **0** | 3 | **North-star pattern** — Service + DTO; Filament calls Services directly |
| Injuries | 7 | 5 | Upload Action twin of Patients/Exercises |
| Exercises | 8 | 1 | Action→Repo (no Service); 4 Presenters for library rows — OK |

True polymorphic Interfaces remaining: payment gateway + automation message channel + Turnstile (+ behavioral Notification contracts). **No 1:1 IService/IRepository maze** — keep it that way.

✅ **Dead weight cleared:** `PatientPresenter` deleted (tests retargeted to `UserNamePresenter` / `PatientRelationshipGuardRepository`). Patients `PhoneE164Normalizer` / `PhoneNumberRules` / `PatientDocumentStorage` `class_alias` stubs deleted; callers use Users / Storage owners.

---

## 5. Ranked simplification opportunities

### H1 — End dual-host trait mirroring (High) — largest lever ✅

Pattern (historical): Blade mounts a thin Livewire shell; Page still `use`s the same fat Concern so Pest can call methods on the page. Runtime hydrates **two** public property graphs.

| Concern family | Page (bridge) | Livewire (production) | Status |
|----------------|---------------|------------------------|--------|
| `ManagesAddPatient*` | `PatientsList` | `PhysioPatientModal` | ✅ |
| `ManagesAdminPatientModal` | Admin `Patients` | `AdminPatientModal` | ✅ dual-host ended · ✅ Concern split (FormState/Search/Create/Delete) |
| Settings ×4 | `Settings` | `PhysioSettings*Tab` | ✅ |
| Medical history ×4 | `PatientMedicalHistory` | `Patient*Section` | ✅ clinical on islands; docs/sleep stay page-owned |
| Subjective ×2 (+ portal) | `PatientSubjectiveInfo` | `Subjective*Section` | ✅ · booking on this page → `AppointmentBookingModal` |
| Case fields / templates | `PatientCaseDetail` | `PatientCaseFieldModals`, `SessionAssignedTemplates` | ✅ fields island-only · templates one host per context (`case` / `session`) |
| Income transactions | `IncomeStatement` | `IncomeStatementTransactionsTable` | ✅ (+ Quick Entry on island) |
| Admin therapist tabs ×4 | `TherapistDetails` | `AdminTherapist*Tab` | ✅ |

**Order that actually simplifies:** (1) own behavior only on the Livewire component → (2) test that component → (3) drop trait from the Page → (4) only then split leftover fat. More traits *before* step 3 is filing. — ✅ followed for H1 waves.

**Medical history (concrete):** ✅ Parent is shell (auth, breadcrumbs, sleep, counts, documents, event relays); clinical Concerns dropped; `loadSection` is lazy flag + event only.

**Subjective (concrete):** ✅ Overview/clinical/portal on islands. ✅ Shared `AppointmentBookingModal` on subjective page. ✅ Profile / AppointmentsChain keep panel-specific `ManagesPatientAppointmentBooking` chrome; shared clock/location algorithm via H3.

**Case templates (concrete):** ✅ One host per context via `templateAssignmentContext()` — Page=`case`, `SessionAssignedTemplates`=`session` (not Pest dual-host).

**Income statement / Settings (concrete):** ✅ Concerns dropped from parent Pages; islands sole owners.

✅ **Nearby (cleared):** Admin `Therapists` list dual-host of `ManagesAdminTherapistCreate` ended — `AdminTherapistCreateModal` is sole host; Pest retargeted; no `runningUnitTests()` Blade bridge.

---

### H1b — Delete or quarantine legacy calendar (High) ✅

✅ `ManagesLegacyCalendarViews` removed from production `Appointments` (Concern file gone from `app/`).

### H2 — Collapse the add-patient “production + Pest bridge” tax (High) ✅

✅ **Physio done:** Pest targets `PhysioPatientModal`; `ManagesAddPatient*` removed from `PatientsList`; no Pest-only modal include on list Blade.

✅ **Admin done:** dual-host of `ManagesAdminPatientModal` on Admin `Patients` page ended (island sole owner); Concern split to Physio-shaped facade:

```
ManagesAdminPatientModal (facade ~23 LOC)
 ├── ManagesAdminPatientFormState   // props, reset, practice flags
 ├── ManagesAdminPatientSearch      // search / select / rate-limit
 ├── ManagesAdminPatientCreate      // create + link + DTO
 └── ManagesAdminPatientDelete     // unlink + hard-delete (Admin-only)
```

---

### H3 — Shared UI algorithm: appointment time / location composers (High) ✅

✅ Pure collaborator: `Domains/Appointments/Support/AppointmentBookingComposer` (AM/PM ↔ 24h, duration presets, location default / save resolve, clinic-selection gate).

✅ Shared Livewire hooks: `Livewire/Concerns/ResolvesAppointmentBookingLocations` used by calendar booking, patient-chain booking, and `Appointments` page Alpine defaults.

| Concern | ~LOC | Role |
|---------|------:|------|
| `Livewire/Concerns/ManagesAppointmentBooking` | ~700 | Calendar / global booking modal (save/authorize stay here) |
| `Patients/Concerns/ManagesPatientAppointmentBooking` | ~230 | Patient-chain booking panel (save/authorize stay here) |

Hosts keep separate chrome and property names (`new*` vs `booking*`); algorithms are not duplicated. Subjective page ✅ uses shared `AppointmentBookingModal`. Profile / AppointmentsChain correctly retain the patient-chain panel (not a mega-merge).

---

### H4 — Shared Application pipeline: document uploads (High) ✅

| Action | Lines (adapter) |
|--------|------:|
| `UploadExerciseDocumentFileAction` | ~109 |
| `UploadInjuryDocumentFileAction` | ~116 |
| `UploadPatientDocumentFileAction` | ~101 |
| `UploadExerciseImageFileAction` | removed (gone) |

**Shared risk surface:** `Storage\Support\DocumentFileUploader` (+ `DocumentUploadPipeline`) owns validate → hash → duplicate resolve → quota → disk put → DB persist → file usage → audit → rollback delete.

Domain Actions are adapters: ownership checks, path builder, persist DTO, duplicate lookup. FileUsage no longer imported cross-domain into Actions (allowlist lines removed).

### H4b — Collapse clinical-history CRUD stacks (High) ✅

Kept thin section Services (Sessions shape: Service + DTO, Filament calls Services) with shared CRUD backbone:

- Repos: `PatientOwnedCrud` trait
- Services: `ForwardsPatientOwnedCrud` trait (list/count/paginate/find/delete)
- Create/update + light asserts stay on each Service (`MedicalHistory`, `Medication`, `SurgicalHistory`, `Rehabilitation`)

---

### H5 — Export twins (Medium–High) ✅

Shared export engine stack:

- `SharedExportLifecycle` (Generating → put → Ready + TTL; `completeWithContents` / `completeWithLocalFile`)
- `ExportTenantStrategy` + `ExportDownloadUrlEngine` / `ExpireExportsEngine` / `ReconcileStuckExportsEngine`
- Thin panel Action entrypoints for download / expire / reconcile

`GeneratePhysioExportAction` / `GenerateTherapistExportAction` keep product-specific producers (typed file vs bulk ZIP) but share the lifecycle shell.

---

### H6 — Stop treating “more Concerns” as the default next step on remaining fat (Medium) ✅

WIP that **is** coherent (✅ landed):

| Change | Why it helps |
|--------|----------------|
| `ManagesAddPatientModal` facade over FormState/Search/Create | Clear seams; single import |
| `ManagesAdminPatientModal` facade over FormState/Search/Create/Delete | Same seams as Physio + Admin delete chrome |
| Booking Concern moved beside `AppointmentBookingModal` | Ownership closer to runtime host |
| `ManagesTemplateFillModal` split from assignment list | Separates fill vs assign |
| `SessionExerciseLogModal` extracted from session panel | Real component boundary |
| `SessionPaymentModal` extracted from session panel | Payment writes leave the panel host |
| `SessionTreatmentSection` extracted from session panel | Inline treatment edit as child |
| `SessionAssignedTemplates` extracted from session panel | Session templates/fill sole-owned by island; case context stays on `PatientCaseDetail` |
| Admin `ManagesAdminTherapistCreate` extracted | Matches physio split direction |
| Template `ManagesTemplateDesignerFields` / SurveyPreview | EditTemplate was a designer kitchen sink |

Direction (kept):

- ✅ H1 parent dual-host largely deleted for listed surfaces.
- ⚠️ Facade traits that only `use` other traits are fine **once**; stacking facades of facades will obscure call graphs.
- ✅ `CaseSessionPanel` children: payment / template / treatment (not more traits on the same host). Panel keeps session edit/delete + exercise list.
- ✅ Admin patient modal Concern split (H2): FormState / Search / Create / Delete facade.

Remaining giants that are mostly **essential product surface** (leave alone unless a real island boundary appears):

- Income statement transactions Concern (764) — ✅ sole-owned by island
- SubscriptionPlans / PlanDetails admin pages
- Physio settings reminders (672) — ✅ sole-owned by tab island
- Patient Profile / Admin Exercises list

For these, prefer **Livewire islands or domain query services**, not trait shards that remain on the same Page.

---

### H7 — Domain layer: thin forwards, Subscriptions micro-services, Action vs Service rule (Medium) ✅ (per §8 Phase 8)

**North star already in tree:** Sessions (0 Actions) + clinical-history Services called from Filament. Prefer that for single-aggregate CRUD. Keep Actions for multi-aggregate / tx / upload / export.

Confirmed thin / near-thin Actions (2026-09-19):

- ✅ `DeleteTherapistAction` **removed** — Admin `Therapists` calls `TherapistService::deleteTherapist()` directly (Sessions rule)
- Template create/update — NameCasing then `TemplateService`
- Location create/update — `TherapistLocationService`
- Several Users Actions are correctly tiny (role forceFill) — **keep** those; they are not Service forwards

✅ Subscriptions expiry/popup cluster merged: `SubscriptionExpiryService` (in-app notices + auto-grace + WhatsApp queue/send) and `TherapistSubscriptionPopupService` (referral gift + plan-grace UI). Commands/jobs call the Service directly (Sessions rule). Leave `FeatureAccessService` / assignment / Whish alone — real Filament call volume.

**Cross-domain smells (Med):** `GetDailyBriefingAction` composing Patient list + Analytics Services; Repositories injecting `Users/Services/NameSearchService` (`PatientRepository`, `AdminPatientRepository`, `TherapistRepository`) — move name-search to Core/Support or a shared query helper so data layer does not depend on a cross-domain Service.

**Broader fix:**

- Delete Action classes that only wrap one Service method; call the Service from the authorized Page/Controller.
- Group expiry into `SubscriptionExpiryService` (clear sections) — stop adding new micro-services for single methods. Assignment / cancellation / Whish stay separate (real call volume).
- Do **not** reintroduce Interface folders for single implementations.
- Do **not** invent an `ExerciseService` *and* keep all Exercise Actions — pick Service-first *or* Action→Repo, not both later.

Large Actions that should **stay** Actions (multi-step): `AdminCreatePatientAction` (490), `CreateTherapistWithSubscriptionAction` (341), export generators, upload Actions (now thin adapters over `DocumentFileUploader`).

### H11 — Split `PatientRepository` god object (High–Medium) ✅

✅ `PatientRepository` trimmed (~230 LOC) with focused repos (`PhysioPatientListRepository`, `PatientFileNoRepository`, `PatientRelationshipGuardRepository`, etc.) — **no** new 1:1 interfaces.

### H12 — Shrink Notifications dual API / over-layer (Medium) ✅

✅ Trim landed (`NotificationRepository` ~270 LOC). Keep `notify(NotifiableEvent)` + router; further MessageBuilder+Rules merges optional.

---

### H8 — Admin ↔ Physio exercise write path + document Concern twins (Medium) ✅

Parallel stacks (historical):

- Admin: `HandlesAdminExercisePayload` + fat `ExerciseDetails` / `Exercises` pages
- Physio: `HandlesPhysioExerciseWrite` + `ManagesPhysioExerciseCreateForm` + page/details + `SessionExerciseLogModal`
- Documents: `ManagesPatientDocuments` ↔ `ManagesCaseDocuments`

✅ Exercise payload normalizer + rules in `Domains/Exercises`.  
✅ Shared document UI helpers (no panel-branching mega-Concern):

- `Filament/Support/DocumentTablePreview` — file/category truncation for medical-history + case document tables
- `Filament/Support/DocumentFileUsageGuard` — FileUsage delete authorize when a usage row exists
- `Filament/Support/DocumentUploadFailureHandler` — quota / rate-limit / invalid-file mapping

Panel Concerns keep authorize / upload Actions / refresh / notify.

---

### H9 — AppServiceProvider as registry dump (Low–Medium) ✅

`AppServiceProvider`: only **2** polymorphic `bind()`s (gateway + Turnstile) — correct. Weight is **26** `Gate::policy` (earned without Shield) + Event listens.

**Done:** Livewire aliases live in `FilamentLivewireServiceProvider` (registered in `bootstrap/providers.php`). Policy registration stays in `AppServiceProvider`. Not binding soup — no invented Interface folders.

---

### H10 — Debug / operational traits on hot pages (Low) ✅

`LogsFilterApplyDebug` is toggled by config and used from list pages. Fine as ops tooling; not expanded.

**Done:** Browser DevTools emission lives in `App\Core\Logging\FilterApplyBrowserDebug` (script builder). The trait only `$this->js(...)` when `APP_DEBUG` is on — list pages stay thin.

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
| Notification presenter / row presenters that have callers | UI shaping without bloating Models (Model query ban is correct). Dead `PatientPresenter` removed |

---

## 7. WIP coherence check (dirty tree)

| Item | Verdict |
|------|---------|
| Add-patient 3-way Concern + facade | ✅ **Good** — clear seams |
| PatientsList still using facade for Pest | ✅ **Done** — Pest retargeted to `PhysioPatientModal`; Concern off list page |
| Booking moved to `Livewire/Concerns` | ✅ **Ownership + shared algorithm** — `AppointmentBookingComposer` + `ResolvesAppointmentBookingLocations`; patient-chain panel chrome kept by design. Subjective page ✅ uses shared modal. |
| `ManagesTemplateFillModal` extraction | ✅ **Good** file split; ✅ one host per context (case vs session) |
| `SessionExerciseLogModal` | ✅ **Good** real component boundary |
| Admin therapist create Concern | ✅ extracted · ✅ sole host `AdminTherapistCreateModal` (list Pest bridge removed) |
| Admin patient modal | ✅ dual-host ended · ✅ FormState/Search/Create/Delete facade |
| Template designer Concerns | ✅ **Good** direction for EditTemplate |
| Domain repo/service touch-ups | ✅ PatientRepository / Notifications trim landed (H11/H12) |

Overall: H1 dual-host purge ✅ completed for the §5 table. ✅ H2 Admin Concern split done. ✅ H3 booking algorithm shared. ✅ H4/H4b/H5 twin merges done. ✅ Phase 7 CaseSessionPanel children done. ✅ Phase 8 dead weight cleared. Residual twins/earned fat (document Concerns, booking chrome) are product surface, not unfinished bridges.

---

## 8. Phased fix plan (edit this report as you complete)

**Rule:** one phase ≈ one PR. Order matters so each step **deletes coupling** rather than adding folders. Mark ☐ → ✅ here when done.  
**Non-goal:** “every Filament PHP file under N lines” via trait fission.

### Tracker

| Phase | Findings | Theme | Status |
|------:|----------|-------|--------|
| 0 | — | Freeze “one runtime owner” rule + dual-host inventory | ✅ (2026-09-19 re-verify) |
| 1 | H1 | Dual-host purge (Settings, income, medical, subjective, case, Admin therapist) | ✅ |
| 2 | H1b | Delete / quarantine `ManagesLegacyCalendarViews` | ✅ |
| 3 | H2 | Retarget Pest add-patient; split Admin patient modal | ✅ |
| 4 | H3 | Shared booking time/location composers | ✅ |
| 5 | H4, H4b | Upload pipeline Support + clinical-history CRUD collapse | ✅ |
| 6 | H5, H11, H12 | Export engine + PatientRepository split + Notifications trim | ✅ |
| 7 | H6 follow-on | CaseSessionPanel children (payment / template / treatment) | ✅ |
| 8 | H7, H8, H9, H10 | Thin Actions, exercise/document twins, provider hygiene, debug traits | ✅ |

**Residual ⚠️ (not unfinished phases):** earned booking / SubscriptionPlans / income / reminders surface; watch CompanyExpenses `I*` contracts for 1:1 Interface creep.

---

### Phase 0 — Ownership contract + inventory ✅

**Goal:** Everyone agrees: Page *or* Livewire child owns a workflow Concern — never both.

**Do**
1. List dual-host pairs from H1 table (Page bridge vs Livewire production).
2. Write success metric: parent `use` list shrinks; Pest targets children; islands remain sole mutators.
3. Forbid new Concern files unless a parent ownership path is deleted or a new Livewire host is created.

**Done when:** inventory checked against §5 H1 table; no code change required.

---

### Phase 1 — H1: Dual-host purge ✅

**Goal:** Runtime hydrates one public property graph per workflow.

**Order inside this phase (can be multiple PRs, same rules)**

| Wave | Surface | Page (drop trait) | Livewire (sole owner) | Status |
|------|---------|-------------------|------------------------|--------|
| 1a | Settings ×4 | `Settings` | `PhysioSettings*Tab` | ✅ |
| 1b | Income transactions | `IncomeStatement` | `IncomeStatementTransactionsTable` | ✅ |
| 1c | Medical history ×4 | `PatientMedicalHistory` | `Patient*Section` | ✅ |
| 1d | Subjective ×2 (+ portal) | `PatientSubjectiveInfo` | `Subjective*Section` | ✅ (+ booking modal on this page) |
| 1e | Case fields / templates | `PatientCaseDetail` | `PatientCaseFieldModals` / pick one host via `templateAssignmentContext()` | ✅ |
| 1f | Admin therapist tabs ×4 | `TherapistDetails` | `AdminTherapist*Tab` | ✅ |
| — | Physio add-patient (also H2) | `PatientsList` | `PhysioPatientModal` | ✅ |
| — | Admin patient modal dual-host | Admin `Patients` | `AdminPatientModal` | ✅ (+ Concern split FormState/Search/Create/Delete) |

**Per wave**
1. Own behavior only on the Livewire component.
2. Retarget Pest to that component.
3. Drop trait from the Page (shell keeps auth, breadcrumbs, counts, event relays only).
4. Only then split leftover fat — not before.

**Medical / subjective concrete:** ✅ stop parent `mount()` loading collections the islands own. ✅ Prefer shared `AppointmentBookingModal` on subjective (H3 shares clock/location algorithm with Profile/AppointmentsChain panels).

**Verify:** dual-owned Concerns for these surfaces = 0. ✅

---

### Phase 2 — H1b: Legacy calendar out ✅

**Goal:** Stop inflating `Appointments` composed LOC with `@legacy-inactive` code.

**Touch:** `ManagesLegacyCalendarViews` on `Appointments`.

**Do:** Delete or move behind a test-only harness; update tests that still call it.

**Verify:** trait gone from production `Appointments`. ✅

---

### Phase 3 — H2: Add-patient Pest bridge + Admin modal split ✅

**Goal:** `PatientsList` is not permanently coupled to create/search state it does not own in production; Admin catches up to Physio split shape.

**Do**
1. ✅ Point Pest at `PhysioPatientModal` (preferred) — never the list page.
2. ✅ Remove `ManagesAddPatient*` from `PatientsList`.
3. ✅ Split `ManagesAdminPatientModal` like Physio: FormState / Search / Create / Delete (Admin unlink+hard-delete) behind a thin facade — dual-host already ended.

**Verify:** ✅ production path only; no modal Concern on Physio list page. ✅ Admin modal facade ≪ 400 LOC; logic in focused traits.

---

### Phase 4 — H3: Shared booking time/location helper ✅

**Goal:** One algorithm for time-field / location defaults; keep panel-specific save/authorize.

**Touch:** `Livewire/Concerns/ManagesAppointmentBooking`, `Patients/Concerns/ManagesPatientAppointmentBooking`, `Pages/Appointments`.

**Do**
1. ✅ Extract pure collaborator `AppointmentBookingComposer` for location defaults, hour/minute/period sync, `compose*Time24`, duration options, clinic-selection gate.
2. ✅ Shared Livewire Concern `ResolvesAppointmentBookingLocations` for `requiresClinicLocationSelection` / `therapistLocations` / `defaultTherapistLocationId`.
3. ✅ Do **not** merge both UIs into one mega-component.
4. ✅ Do **not** shard the booking Concern further before this extract.

**Verify:** ✅ duplicated composers deleted; both hosts (+ Appointments Alpine defaults) call shared helper.

---

### Phase 5 — H4 / H4b: Upload pipeline + clinical-history CRUD ✅

**Goal:** One risk surface for uploads; one CRUD backbone for medical-history domain clones.

**Upload (H4)**
1. ✅ `DocumentFileUploader` (+ `DocumentUploadPipeline`): hash → duplicate → quota → disk → DB → usage → audit → rollback delete.
2. ✅ Domain Actions (`Upload*Document*`) are adapters (ownership / path / DTO / duplicate). Image upload Action removed earlier.

**Clinical history (H4b)**
- ✅ Keep thin Services; share `PatientOwnedCrud` (repos) + `ForwardsPatientOwnedCrud` (services). Create/update asserts stay per section.

**Verify:** ✅ upload unique logic in one pipeline; not 4× full history stacks.

---

### Phase 6 — H5 / H11 / H12: Exports + god/dual-API repos ✅

**Goal:** Stop twin pipelines and trim repo surface where call volume is tiny.

| Sub | Finding | Work | Status |
|-----|---------|------|--------|
| 6a | H5 | Shared export engine; keep panel Action entrypoints if product language differs | ✅ |
| 6b | H11 | Split `PatientRepository` (~1075 LOC) by concern (list, identity/file-no, unlink/hard-delete) — **no** new 1:1 interfaces | ✅ |
| 6c | H12 | Trim `NotificationRepository` `forUser`/`forUsers` aliases; consider merging MessageBuilder+Rules; keep `notify` + router | ✅ |

**Verify:** ✅ no new interfaces; PatientRepository no longer one god object; Notifications aliases gone; export download/expire/reconcile/lifecycle shared.

---

### Phase 7 — H6 follow-on: CaseSessionPanel children ✅

**Goal:** Further cuts are **children**, not more traits on the same component.

**Do:** ✅ Extract payment / template / treatment edit as Livewire children (follow `SessionExerciseLogModal` pattern). Leave essential giants (SubscriptionPlans, reminders, Profile) alone unless a real island boundary appears.

| Child | Owns |
|-------|------|
| `SessionPaymentModal` | Session fee quick-entry (already landed) |
| `SessionTreatmentSection` | Inline treatment notes edit / preview |
| `SessionAssignedTemplates` | Session assign / remove / fill (`ManagesAssignedTemplates` + `ManagesTemplateFillModal`) |

**Verify:** ✅ `CaseSessionPanel` ~384 LOC; template/treatment Concerns off the panel host; Pest targets the children.

---

### Phase 8 — Opportunistic domain / twin hygiene (H7–H10) ✅

| Item | Work | Status |
|------|------|--------|
| H7 | Delete Action classes that only wrap one Service method; merge Subscriptions expiry/popup micro-services; move name-search off cross-domain repo injection into Core/Support | ✅ |
| H8 | Shared exercise payload normalizer + rules in Domains/Exercises; optional document-UI helper — keep panel authorize/notify separate | ✅ |
| H9 | Move Livewire aliases out of `AppServiceProvider` for readability; keep `Gate::policy` | ✅ |
| H10 | Do not expand `LogsFilterApplyDebug`; optional single helper for DevTools emission | ✅ |
| Dead weight | Delete unused `PatientPresenter` + finish phone/`PatientDocumentStorage` `class_alias` → Users/Storage | ✅ |

**Must not:** reintroduce 1:1 `I*Service` / `I*Repository`; invent `ExerciseService` *and* keep all Exercise Actions.

---

## 9. Success metrics

| Metric | Suggest | Status |
|--------|---------|--------|
| Dual-owned Concerns | 0 islanded Concerns `use`d by both Page and its Livewire child | ✅ H1 table + Admin therapist create |
| Legacy calendar | `ManagesLegacyCalendarViews` gone from production `Appointments` | ✅ |
| `PatientsList` modal coupling | Production path only; no `ManagesAddPatient*` on the list page | ✅ |
| Upload Action unique logic | One shared pipeline (`DocumentFileUploader`); domain Actions are adapters (ownership/DTO/path) | ✅ |
| Clinical-history domain clones | Shared CRUD backbone (`PatientOwnedCrud` + `ForwardsPatientOwnedCrud`); thin section Services | ✅ |
| `PatientRepository` | Split by concern; no new 1:1 interfaces | ✅ |
| New 1:1 Interfaces | 0 | ✅ keep |
| New Concern files | Allowed only with a deleted parent ownership path or a new Livewire host | ✅ rule in force |
| Action vs Service | Single-aggregate CRUD → Service (Sessions rule); multi-step → Action | ✅ |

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

The branch is already mid-flight on the right structural idea (Livewire hosts + Concern seams + lean polymorphic Interfaces). ✅ H1 dual-host purge completed for the §5 table. ✅ H2 Admin Concern split done. ✅ H3 booking algorithm shared. ✅ H4/H4b/H5 upload/clinical-history/export twins done. ✅ H6/Phase 7 CaseSessionPanel children done. ✅ H9/H10 provider + filter-debug hygiene done. ✅ Phase 8 dead weight cleared (`PatientPresenter` + Patients phone/storage `class_alias` stubs).
