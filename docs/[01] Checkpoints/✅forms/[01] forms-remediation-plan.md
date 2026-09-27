# TheraLink — Forms remediation plan (phased)

**Date:** 2026-09-12  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` (§4.1, §4.5, §8, §10 Forms / UI)  
**Also informed by:** `.cursor/rules/theralink-form-modal-pattern.mdc`, `.cursor/rules/theralink-loading-pattern.mdc`, `docs/[03] Skills/[01] ui report.md`  
**Type:** Execution plan only — no code changes in this document  
**Goal:** One form/modal stack (Pattern A + shared validation bags + Case 1 loading) without breaking Livewire morph, clinical saves, or existing Pest coverage

---

## 0. What “forms problems” means here

From the audit, forms debt is **not** “Filament Forms package missing.” Product already chose custom Blade + Alpine + Livewire. Problems to fix:

| Problem | Audit signal | Target |
|---------|--------------|--------|
| Competing modal shells | Pattern A vs leftover plan-modal era / custom shells | Pattern A (`x-form-modal` / `x-confirm-modal` + `tm-*`) for create/edit/confirm |
| Dual validation entry points | Domain `Requests/*` rule bags + Page `rules()` / ad-hoc arrays | One shared rule bag per workflow; Pages only call it |
| Loading mix on submit | `busy-button` + Alpine `*Submitting` vs raw `wire:loading` on modal buttons | Loading **Case 1** on every modal primary action |
| Fat Page form orchestration | 1k–1.9k LOC pages owning validate → persist → notify | Thin Page: validate → DTO → Action (extract later, per screen) |
| Shared CSS theming | `form-modal.css` Admin blue on all panels | ✅ Panel-scoped via `html:has(.fi-panel-*)` (Phase 2) |
| Dead / half-migrated assets | `plan-modal.css`, abandoned UI backup, uneven non-A modals | Delete only after zero references + tests green |

**Out of scope for this plan** (separate checkpoint tracks):

- Fat-page DDD extraction that is **not** form-adjacent (calendar N+1, income assembly, etc.) → `docs/[01] Checkpoints/filament pages/`
- Charts, Tabler icons, Volt/Flux removal, Policies for non-form domains
- Public marketing contact / waiting-list forms (keep HTTP controllers; do not force Pattern A)

---

## 1. Non-negotiable safety rules (every phase)

1. **One screen (or one modal family) per PR.** Never “migrate all modals” in one change.
2. **Freeze new debt:** any new create/edit modal must be Pattern A + Case 1 loading. No new Pattern B/C, no new `wire:loading` on modal primary buttons.
3. **Do not change Action / DTO / DB behavior** while migrating shell/loading/CSS. Persistence path stays:

   ```
   User input → Page/Livewire (authorize + validate) → DTO → Action → Service/Repository → DB → Event (if any)
   ```

4. **Validation changes are behavior changes.** If you unify rules, run the existing Pest suites for that domain **before** and **after**; add a case only when a rule was previously duplicated and divergent.
5. **Never remount Pattern A modals with `@if ($showModal)`.** Always Alpine `x-show` + always-included `@include`.
6. **SurveyJS / fill-template / pain-map** → Pattern A chrome (Phase 4 ✅); field/canvas bodies keep specialized CSS inside `x-form-modal`.
7. **Confirm / success / preview** may use `x-confirm-modal` (same `tm-*` system) — that counts as Pattern A stack, not a third legacy pattern.
8. **After each phase:** run the narrowest relevant Pest feature tests + smoke the touched Admin/Physio screens (open → validate fail → save → close → reopen empty).
9. **Do not delete CSS/JS** until `rg` shows zero product references and the page still loads styles via the intended bundle (`form-modal.css` / PhysioStyleRegistry / panel hooks).

---

## 2. Current state (post Phases 0–8)

| Layer | Reality (2026-09-12 close-out) |
|-------|----------------------|
| Pattern A | **Standard** — create/edit/view → `x-form-modal`; confirm/alert/celebration → `x-confirm-modal`. Inventory custom P0 = **0** |
| `plan-modal.css` | **Removed (Phase 1)** — Livewire event names `close-*-subscription-plan-modal` intentionally kept |
| Domain `Requests/` | Static `*Rules` bags (not Laravel `FormRequest`s) — patients/cases/sessions/MH shared; single-caller Page `rules()` may stay page-local |
| Non-A shells | **None** for product modals — fill-template / pain-map / previews / storage quota / appointment detail / templates action all Pattern A stack (specialized **body** CSS only) |
| Loading | Case 1 on modal write primaries; raw `wire:loading` remains on **lists / non-modal** controls (loading-pattern track) |
| Rules | Pattern A is mandatory for new Admin/Physio modals |

**Reference implementations (do not “improve” away from these):**

| Use case | Reference |
|----------|-----------|
| Standard create + edit | Admin Therapists + `AddTherapist.blade.php` |
| Alpine draft edit (card grid) | Admin Exercises |
| Alpine draft edit (`@foreach` cards) | `SubscriptionPlans` |
| Shared shell / CSS | `resources/views/components/form-modal.blade.php`, `public/css/filament/form-modal.css` |
| Confirm | `resources/views/components/confirm-modal.blade.php` |

---

## 3. Phase overview (order matters)

```
Phase 0  ✅ Inventory + freeze
   ↓
Phase 1  ✅ Dead shell cleanup (zero behavior risk)
   ↓
Phase 2  ✅ Shared shell hardening (CSS tokens, confirm vs form-modal)
   ↓
Phase 3  ✅ Loading Case 1 on existing Pattern A modals (screen-by-screen)
   ↓
Phase 4  ✅ Migrate remaining create/edit shells → Pattern A
   ↓
Phase 5  ✅ Validation consolidation (rule bags; kill duplicate Page rules)
   ↓
Phase 6  ✅ Thin form orchestration on fat Pages (DTO/Action only — no UI rewrite)
   ↓
Phase 7  ✅ Form a11y + error wiring polish
   ↓
Phase 8  ✅ Leftover deletion + checklist close-out
```

**Why this order:** remove dead weight and stabilize the shared shell first so later migrations copy one good target. Loading and shell migrations stay UI-only. Validation and Page thinning change behavior last, when the UI contract is stable.

---

## 4. Phase details

### Phase 0 — Inventory + freeze (½–1 day) — ✅ **DONE 2026-09-12**

**Purpose:** Know exact debt; stop growth.

**Deliverable:** `[02] forms-inventory.md` (living checklist — ~84 modals).

**Product decision (locked):** **Pattern A for all modals.** No permanent exceptions (including fill-template / pain-map / previews / storage quota). Allowed shells only: `x-form-modal` and `x-confirm-modal` (same `tm-*` stack).

**Freeze:** No new non-Pattern-A modals. New work = Pattern A + Loading Case 1.

**Exit criteria:** Met — inventory covers Admin + Physio + Patient + Shared; Phase 3–5 queues listed with owners/tests.

---

### Phase 1 — Dead / half-migrated form shell cleanup (low risk) — ✅ **DONE 2026-09-12**

**Purpose:** Remove leftover plan-modal era assets that confuse migrations.

**Completed:**

| Item | Action taken |
|------|----------------|
| `public/css/filament/Admin/Pages/plan-modal.css` | **Deleted** — zero Blade/PHP/`asset()` links; no `plan-modal__` usage outside that file |
| Livewire events `close-*-subscription-plan-modal` | **Kept** (Page + Blade + Pest still use these names) |
| `resources/views/components/ui.theralink-backup/` | ✅ Deleted in dead-weight Phase 1 (2026-09-12) |

**Verification:**

- `rg 'plan-modal\.css|plan-modal__'` under `resources` / `app` / `public` / `tests` → no product hits after delete  
- Sail: `it lets an admin create a subscription plan`, `it lets an admin update an existing plan`, `it prefills Starter feature toggles…` → **PASS** (Pattern A close events intact)  
- `SubscriptionPlansViewModePageTest` → **PASS** when run clean  
- Note: full `SubscriptionPlansPageTest.php` file can flake on shared `therapist_testing` migrate races (unrelated to this CSS delete)

**Exit criteria:** Met — no product dependency on `plan-modal.css`.

---

### Phase 2 — Shared shell hardening (still low behavior risk) — ✅ **DONE 2026-09-12**

**Purpose:** Make Pattern A the obvious, panel-correct target so later migrations do not copy Admin-blue Physio modals.

**Completed:**

1. **Panel-thematized `form-modal.css` + `loading.css`**
   - `--tm-brand` / `--color-primary` / `--tl-loading-*` on `html:has(.fi-panel-admin|physio|patient)` so **body-teleported** modals inherit the panel primary
   - Admin `#3e6ab3`; Physio / Patient `#1a6b9e` (live panel accents)
   - Admin panel also sets `--tl-loading-*` on `.fi-panel-admin`
   - No second modal CSS file
2. **Documented two allowed shells** — this plan + `.cursor/rules/theralink-form-modal-pattern.mdc` (“Allowed shells only”)
   - Create/edit/view → `x-form-modal`
   - Confirm / alert / celebration → `x-confirm-modal`
3. **Shared write confirms → Case 1 busy-button**
   - `settings-save-confirm-modal`, `devices-revoke-confirm-modal` (password confirm already used busy-button)
   - Per-page confirms with ad-hoc `x-show` spans remain Phase 3 queue → **done in Phase 3**
4. **Did not** rewrite large modal field markup

**Exit criteria:** Met — Physio/Patient modals get panel primary via html tokens; Admin keeps Admin primary; shared confirms use busy-button; style tests run below.

---

### Phase 3 — Loading Case 1 on existing Pattern A modals (medium, UI-only) — ✅ **DONE 2026-09-12**

**Purpose:** Eliminate delayed `wire:loading` flash / double-submit on saves that already use Pattern A.

**Completed (UI-only — no rules/Actions/field changes):**

1. Extended `<x-loading.busy-button>` with optional `idle-label-alpine` for dynamic idle labels  
2. Admin: exercises create/edit/details/upload/delete, templates create/edit, add-patient (`lock-when` + busy-button), contact delete, therapist delete/export/quota confirms, plan delete + discount toggle, settings backup confirm  
3. Verified SubscriptionPlans / discounts already Case 1  
4. Physio: category form, exercise edit, create/close case, assign/remove template, export lock, appointments + location forms, cancel/subscribe subscription (replaced `wire:loading`), patient confirms (activation/delete/guardian/deactivate/reactivate), location delete, settings save already done in Phase 2  
5. Patient: phone-transfer confirm → busy-button  

**Intentionally not Case 1 (no write primary / Phase 4 custom shells):**

- View-only / success / blocked info modals (system error, view discount, thank-you, unlink-blocked, …)  
- ~~`adjust-storage-quota-modal` and other **custom** shells → Phase 4~~ ✅ migrated  
- Non-modal page controls (Income Statement filter Apply `wire:loading`, Patient profile inline save) → loading-pattern / later polish  

**Exit criteria:** Met for Pattern A / confirm write modals — primary submit uses busy-button + lock; cancel/subscribe/contact no longer use `wire:loading` on modal primaries.

---

### Phase 4 — Migrate remaining create/edit shells → Pattern A — ✅ **DONE 2026-09-12**

**Purpose:** End competing create/edit UX. Leave intentional special cases documented.

#### 4A — Convert to Pattern A / `x-confirm-modal` (do these)

| Candidate | Notes |
|-----------|--------|
| Confirm-style patient activation / deactivate / delete / unlink / guardian handoff | Prefer `x-confirm-modal` if not already |
| Exercise delete confirm, category delete | Same |
| `adjust-storage-quota-modal` | Shared — migrate carefully (Admin + Physio) |
| `appointment-detail-modal` if it contains editable fields | If read-only detail, Pattern A “view” variant or keep read-only custom **documented** |
| Success toasts-as-modals (`assign-template-success`, upload success, subscribe thank-you) | Prefer Filament notification **or** `x-confirm-modal` celebration variant — pick one product pattern and stick to it |

#### 4B — Harder Pattern A migrations (still required — do last)

| Candidate | Approach |
|-----------|----------|
| `fill-template-modal` (+ store) | Keep SurveyJS body; wrap in `x-form-modal` / `tm-*` header-footer; drop `tpl-fillout-backdrop` |
| `pain-map-modal` | Canvas stays inside Pattern A dialog body |
| Text / attachment previews | Pattern A view variant (no fields) |
| `subscribe-thank-you-modal` | `x-confirm-modal` celebration variant |

No permanent exceptions. Sequence these after simple P0s (thank-you, previews, storage quota, appointment detail).

**Shipped this phase:**
- Storage quota, appointment detail, previews, thank-you → Pattern A / confirm celebration
- Pain map + fill-template → `x-form-modal` chrome (canvas / field body kept)
- Physio location delete, delete case, delete session, log session → Pattern A
- Expiry / referral gift → `x-confirm-modal` (+ `alpine-close-method` for dismiss ack)
- `confirm-modal` gained optional `alpine-close-method` (parity with form-modal)

**Phase 8 follow-up (done):** Admin `Patients` / `patient-detail` / subscription-history / templates action → `x-confirm-modal`; orphaned overlay CSS stripped (`tpl-fillout-backdrop`, `detail-overlay`, `template-action-modal*`).

**Exit criteria:** Met for inventory P0 create/edit/custom shells — Pattern A or confirm; fill-template still mounts when `$fillingEntryId` is set (content-bound).

---
### Phase 5 — Validation consolidation (behavior-sensitive) — ✅ **DONE 2026-09-12**

**Purpose:** Resolve audit “Domain FormRequests + Livewire `rules()` dual validation” without inventing Laravel HTTP FormRequests.

**Target architecture:**

```
app/Domains/{Domain}/Requests/{Workflow}Rules.php   # static rules() + messages() only
        ↑
Filament Page / Livewire Concern
        |  $this->validate(ThoseRules::rules(...), ThoseRules::messages())
        ↓
DTO → Action
```

**Rename guidance (optional, late in phase):**  
`Requests/StorePhysioPatientRequest` → `Requests/StorePhysioPatientRules` (or keep name, document “rule bag not HTTP FormRequest”). Prefer **one rename PR per domain** after call sites are single-sourced.

**Order:**

1. **Patients add/edit** — `StorePhysioPatientRules` / `UpdatePhysioPatientProfileRules`  
   Ensure Admin + Physio + Patient portal call the **same** static methods; delete duplicated arrays in Page classes.
2. **Cases** — `StoreCaseRules` / `UpdateCaseRules` via `ManagesPatientCasesList`
3. **Medical history** — store/update record rule bags on `PatientMedicalHistory`
4. **Sessions** — `SessionFormRules` shared by `PatientCaseDetail` + `CaseSessionPanel` (already partial — finish dedupe)
5. **Everything else** — if a Page still inlines large `rules()` for a modal, extract a domain rule bag **only when** a second caller exists or rules exceed ~15 lines

**How without breaking:**

- Extract → point Page at bag → run domain validation Pest (`Batch1ValidationFixesTest`, `Batch2ValidationFixesTest`, patient link tests, etc.).
- Do **not** move authorization into rule bags.
- Do **not** call Actions from rule bags.
- Keep Livewire attribute names (`createData.email`) as today; rule keys must continue to match wire paths.
- If Admin and Physio add-patient diverge intentionally, encode that as parameters on `rules(...)` (see existing `$linkingExistingUser`), not as two copy-pasted arrays.

**Shipped this phase:**
- `StorePhysioPatientRules` rewritten to `addForm_*` + panel params (`requireDobGender`, `phoneRequired`, guardian/password/practice flags); Admin + Physio pages call the bag
- Patient portal identity → `UpdatePhysioPatientProfileRules::patientPortalIdentityRules()`
- Case detail edit → `UpdateCaseRules::detailEditRules('caseEdit')` (list modal already on `StoreCaseRules` / `UpdateCaseRules`)
- Medical history chronic/allergy already bag-backed (unchanged)
- Sessions: `sharedSessionFieldMessages` + `exerciseFormMessages` on `SessionFormRules`; both callers use them
- Unit test `PatientLinkExistingUserTest` updated to `addForm_*` keys

**Exit criteria:** Met for Phase 5 workflows — shared rule bags only (no duplicate Page arrays for the same add-patient / case-detail / session message paths). Audit item narrowed to “shared rule bags only.” Single-caller large Page `rules()` (Settings, Templates, etc.) intentionally left page-local.

---

### Phase 6 — Thin form orchestration on fat Pages (coordinate with Filament-pages track) — ✅ **DONE 2026-09-12**

**Purpose:** Forms stay Pattern A, but Pages stop owning domain work.

**Only touch form submit paths** on the audit offenders when a form is already Phase 3–5 clean:

| Page / Concern | Form-related extract first | Phase 6 status |
|----------------|----------------------------|----------------|
| `PatientsList` / Admin `Patients` | create/update patient → already Actions? ensure Page only maps DTO | ✅ already thin (fat-pages Phase 1) |
| `ManagesPatientCasesList` | create/update case | ✅ already thin |
| `ManagesPatientSubjectiveSections` | profile section saves | ✅ already thin (fat-pages Phase 2) |
| `PatientMedicalHistory` | chronic/allergy CRUD | ✅ already thin |
| `CaseSessionPanel` | session + exercise form submits | ✅ session was thin; **exercise add/update thinned** (removed duplicate Eloquent; Action exception → field error; authorize on write) |
| `Appointments` | appointment create/update from modal (not visit-number N+1 — that’s pages track) | ✅ already thin (fat-pages Phase 3) |

**Per extract recipe:**

1. Identify submit method → list queries / calculations inside it.
2. Move to existing Action or new Action; accept readonly DTO only.
3. Page: authorize → validate → build DTO → `execute()` → notify → dispatch close.
4. Feature test hits Action (unit) + Page (feature) unhappy paths.
5. **No** Blade changes unless property names must shrink (avoid in same PR).

**Shipped this phase:**
- Confirmed five targets already authorize → validate → DTO → Action (no Forms extract needed).
- `CaseSessionPanel::saveExercise` / `updateExercise` / remove path: drop Page-level duplicate queries; catch `InvalidSessionExerciseException`; add `authorize('update', $session)`; resolve owned rows via `ISessionExerciseService::findById`.
- Pest: `CaseSessionEmbedTest` duplicate → Livewire field error (Action coverage already in Batch2).

**Residual (fat-pages track, not Forms):** shared case/session ownership guard polish, payment Concern, medical-history rehab/surgical dedup, subjective mega-section merge — see `filament pages/[01] phased-fat-pages-plan.md` Phase 6+.

**Do not:** Start a full 1900-LOC page rewrite under the forms banner. If extract is large, file it under `filament pages` and link back here.

**Exit criteria:** Met for the six form-submit targets — no raw Eloquent *business* queries in Page submit methods; exercise duplicate guard lives in the Action/Service with Pest coverage.

---

### Phase 7 — Form accessibility + error polish (can parallelize late Phase 3+) — ✅ **DONE 2026-09-12**

**Purpose:** Close UI-report gaps without changing validation logic.

**Work:**

1. `aria-invalid` + `aria-describedby` pointing at `.tm-error` ids on `tm-field` inputs (shared partial if one exists; otherwise incremental).
2. Focus trap / restore on `x-form-modal` (Alpine `x-trap` or documented equivalent) — one change in shared component, QA all panels.
3. Consistent sentence-case button labels (“Save changes”).
4. Ensure validation failure does not close modal (already Pattern A — regression-test).

**Shipped this phase:**
- `FormFieldA11y` helper + enhanced `<x-form-field-error>` (stable `id`, `role="alert"`)
- `x-trap.noscroll` on shared `form-modal` + `confirm-modal`
- Reference wiring: Admin `AddTherapist` + Physio `close-case-modal`; phone `error-wire-key`
- Sentence-case: `Save session`, `Save payment` (edit modals already used `Save changes`)
- Pest: `FormFieldA11yTest` + Therapists create validation keeps modal / announces errors
- Rule updated: `.cursor/rules/theralink-form-modal-pattern.mdc`

**Incremental follow-up:** other Pattern A fields still on raw `@error` spans can adopt `form-field-error` + `FormFieldA11y::toHtml` when touched.

**Exit criteria:** Met — shared shells trap focus; sample Admin + Physio modals announce errors; regression that validation does not dispatch close.

---

### Phase 8 — Close-out — ✅ **DONE 2026-09-12**

**Do:**

1. Re-run inventory; every row is A / confirm / listed exception. ✅
2. Delete any orphaned page-specific modal CSS left from Phase 4. ✅ (`tpl-fillout-backdrop` / panel chrome, `detail-overlay`, `template-action-modal*`)
3. Update audit checklist (§10 Forms) to done or pointer to remaining exceptions. ✅
4. Confirm `.cursor/rules/theralink-form-modal-pattern.mdc` still matches reality. ✅ (no permanent fill-template exception; specialized **body** CSS only)

**Shipped this phase:**
- Hand-rolled confirms → `x-confirm-modal`: Admin Patients unlink / blocked / hard-delete; Admin patient-detail remove-guardian; Physio subscription-history validity note; Physio templates activate/deactivate/delete
- Orphan modal-chrome CSS removed; field/content styles kept (`tpl-fillout-*` fields, `appt-detail-*`, `dc-*`)
- Inventory + tech-stack audit Forms checklist updated; Pattern A rule paths pointed at this checkpoint

**Deferred (not forms-shell blockers):** list-page `wire:loading` → loading-pattern track; residual inline styles in form blades; incremental `form-field-error` adoption; medical-history / profile **inline** (non-modal) forms; fat-page residuals → filament-pages.

**Case 1 polish (2026-09-12):** Admin Patients unlink + hard-delete; Physio Templates action confirm — busy-button + `lock-when`.

**Exit criteria:** Met — Forms section of tech-stack audit closed for modal shells; deferred items owned by other tracks.

---

## 5. Suggested PR / milestone sequencing

| Milestone | Phases | Approx. risk | Suggested proof |
|-----------|--------|--------------|-----------------|
| M1 | 0–1 | Very low | Inventory + `plan-modal.css` gone; plans tests |
| M2 | 2 | Low | Visual QA + style head tests |
| M3 | 3 (batch by panel area) | Medium | Per-area Pest + manual double-click save |
| M4 | 4A | Medium | Migrated modal Pest; exceptions documented |
| M5 | 5 | Medium–high | Domain validation Pest + create/edit feature tests |
| M6 | 6 (only hot form paths) | High | Action unit + page feature |
| M7 | 7–8 | Low–medium | a11y smoke + inventory zero P1 |

Parallelization: Phase 7 a11y on the shared component can start after Phase 2. Phase 6 can start per-screen as soon as that screen finished Phase 3–5.

---

## 6. Test matrix (minimum per forms PR)

| Change type | Must run |
|-------------|----------|
| CSS / shell only | `PageStylesInHeadTest`, `PhysioStyleRegistryTest`, visual smoke |
| Loading Case 1 | Existing page feature test + manual instant busy |
| Modal shell migration | Page feature test (create validation fail + success close) |
| Rule bag extract | Domain validation Pest + page feature for that form |
| Action extract | New/updated Action unit test + page feature |

Prefer existing tests under `tests/Feature/Filament/**` and `tests/Feature/Domains/**`. Add tests when a modal has none before migrating it.

---

## 7. Explicit “do not do” list (prevents collateral damage)

- Do not introduce Filament Form schemas / `mountAction` as a second standard.
- Do not reintroduce Pattern B (`$showModal` + `@if` mount) “temporarily.”
- Do not mix ApexCharts / Volt / Flux into form work.
- Do not encrypt / policy / UUID refactors inside form PRs.
- Do not rename Livewire close event names and CSS in the same PR as validation changes.
- Do not “fix” SurveyJS fill-template by wrapping it in `x-form-modal` without a dedicated UX design.
- ~~Do not delete `ui.theralink-backup` until a full dead-view `rg` proves zero includes~~ ✅ Deleted in dead-weight Phase 1 (2026-09-12).

---

## 8. Mapping back to the audit checklist

| Audit item (§10 Forms / related) | Handled in |
|----------------------------------|------------|
| Pattern A vs plan-modal legacy | Phase 1 + 4 + 8 ✅ (CSS gone; pages + leftover confirms Pattern A) |
| Loading: busy-button vs raw `wire:loading` | Phase 3 ✅ (modals); lists stay loading-pattern track |
| Domain FormRequests + Livewire dual validation | Phase 5 ✅ (shared rule bags) |
| Fat Filament Pages (form submit paths only) | Phase 6 ✅ |
| Inline styles in form blades | Deferred polish (not shell blocker) |
| Abandoned `ui.theralink-backup` | ✅ Dead-weight Phase 1 (2026-09-12) |
| Panel brand on shared modals | Phase 2 ✅ |

---

## 9. Status

**Forms remediation Phases 0–8 are complete.** No further forms-plan milestones.

Deferred elsewhere (not blockers for this track): list `wire:loading`, residual inline styles, incremental `form-field-error` adoption, medical-history/profile inline (non-modal) forms, fat-page residual under `filament pages/`.

---

*End of forms remediation plan.*
