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
| Shared CSS theming | `form-modal.css` Admin blue on all panels | Panel-scoped tokens (Admin / Physio / Patient) |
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
6. **SurveyJS / fill-template / pain-map** still migrate to Pattern A (product decision) — do them **last** in Phase 4 as dedicated PRs; keep SurveyJS **inside** `x-form-modal` / `tm-*` chrome rather than a forever-custom overlay.
7. **Confirm / success / preview** may use `x-confirm-modal` (same `tm-*` system) — that counts as Pattern A stack, not a third legacy pattern.
8. **After each phase:** run the narrowest relevant Pest feature tests + smoke the touched Admin/Physio screens (open → validate fail → save → close → reopen empty).
9. **Do not delete CSS/JS** until `rg` shows zero product references and the page still loads styles via the intended bundle (`form-modal.css` / PhysioStyleRegistry / panel hooks).

---

## 2. Current state (snapshot for planning)

| Layer | Reality (2026-09-12) |
|-------|----------------------|
| Pattern A | Dominant — ~60 Blade files use `<x-form-modal>`; Admin plans/patients/exercises/therapists already on it |
| `plan-modal.css` | Still on disk under `public/css/filament/Admin/Pages/`; **no Blade/PHP link found** — leftover after SubscriptionPlans → Pattern A |
| Domain `Requests/` | Not Laravel `FormRequest`s — static rule bags used by Pages (`StorePhysioPatientRequest`, `StoreCaseRequest`, `SessionFormRules`, medical history, etc.). Useful; naming is the confusion |
| Non-A shells still live | e.g. `fill-template-modal` (SurveyJS), several confirm/success/preview partials, `pain-map-modal`, `appointment-detail-modal`, `adjust-storage-quota-modal`, finance `category-delete-modal` |
| Loading | Patterned busy-button widely present; raw `wire:loading` still common on lists and some modal footers |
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
Phase 0  Inventory + freeze
   ↓
Phase 1  Dead shell cleanup (zero behavior risk)
   ↓
Phase 2  Shared shell hardening (CSS tokens, confirm vs form-modal)
   ↓
Phase 3  Loading Case 1 on existing Pattern A modals (screen-by-screen)
   ↓
Phase 4  Migrate remaining create/edit shells → Pattern A (exclude SurveyJS)
   ↓
Phase 5  Validation consolidation (rule bags; kill duplicate Page rules)
   ↓
Phase 6  Thin form orchestration on fat Pages (DTO/Action only — no UI rewrite)
   ↓
Phase 7  Form a11y + error wiring polish
   ↓
Phase 8  Leftover deletion + checklist close-out
```

**Why this order:** remove dead weight and stabilize the shared shell first so later migrations copy one good target. Loading and shell migrations stay UI-only. Validation and Page thinning change behavior last, when the UI contract is stable.

---

## 4. Phase details

### Phase 0 — Inventory + freeze (½–1 day) — **DONE 2026-09-12**

**Purpose:** Know exact debt; stop growth.

**Deliverable:** `[02] forms-inventory.md` (living checklist — ~84 modals).

**Product decision (locked):** **Pattern A for all modals.** No permanent exceptions (including fill-template / pain-map / previews / storage quota). Allowed shells only: `x-form-modal` and `x-confirm-modal` (same `tm-*` stack).

**Freeze:** No new non-Pattern-A modals. New work = Pattern A + Loading Case 1.

**Exit criteria:** Met — inventory covers Admin + Physio + Patient + Shared; Phase 3–5 queues listed with owners/tests.

---

### Phase 1 — Dead / half-migrated form shell cleanup (low risk)

**Purpose:** Remove leftover plan-modal era assets that confuse migrations.

**Targets (verify with `rg` before delete):**

| Item | Action | Risk |
|------|--------|------|
| `public/css/filament/Admin/Pages/plan-modal.css` | Delete if still unreferenced | Low — already unused by Blade |
| Comments / class names still saying “plan-modal” in SubscriptionPlans tests/events | **Keep** event names (`close-*-subscription-plan-modal`) unless you update Page + Blade + Pest together | Medium if renamed carelessly |
| `resources/views/components/ui.theralink-backup/` | Do **not** delete in forms phase unless inventory proves unused by any form | Defer to dead-code epic |

**How without breaking:**

1. `rg 'plan-modal' resources app public tests` — expect only the CSS file and maybe docs.
2. Delete CSS only.
3. Run `tests/Feature/Filament/Admin/SubscriptionPlansPageTest.php` and PlanDetails-related tests.
4. Manual: Admin Subscription Plans create/edit/delete still opens Pattern A modals.

**Exit criteria:** No product dependency on `plan-modal.css`; plans flows green.

---

### Phase 2 — Shared shell hardening (still low behavior risk)

**Purpose:** Make Pattern A the obvious, panel-correct target so later migrations do not copy Admin-blue Physio modals.

**Work items (in order):**

1. **Panel-thematize `form-modal.css` + `loading.css`**
   - Scope primary/success tokens under `.fi-panel-admin`, `.fi-panel-physio`, `.fi-panel-patient` (or existing panel class hooks).
   - Prefer CSS variables already defined on panel shells; do not introduce a second modal CSS file.
2. **Document the two allowed shells in one place** (this plan + rule file if needed):
   - Create/edit → `x-form-modal`
   - Confirm / alert / celebration → `x-confirm-modal`
3. **Align `x-confirm-modal` loading** with Case 1 (`lock-when`, busy-button) where confirms perform writes.
4. **Do not** rewrite field markup of large modals (add-patient, medical history) in this phase.

**How without breaking:**

- CSS-only PRs first; visual QA Admin + Physio dark/light (Physio `darkMode` may be off — still check tokens).
- Keep class names `tm-*` stable; only change color/token values and selectors.
- Run `tests/Feature/Ui/PageStylesInHeadTest.php` and Physio style registry unit tests so `form-modal.css` remains linked exactly once where expected.

**Exit criteria:** Physio modals use Physio primary; Admin keeps Admin primary; no new modal CSS files; style tests green.

---

### Phase 3 — Loading Case 1 on existing Pattern A modals (medium, UI-only)

**Purpose:** Eliminate delayed `wire:loading` flash / double-submit on saves that already use Pattern A.

**Order (smallest → largest surface):**

1. Admin simple CRUD modals (discounts, addon catalog, admin user create/edit)
2. Admin SubscriptionPlans / PlanDetails (already Pattern A — verify Case 1 completeness)
3. Physio finance category/transaction modals
4. Physio exercises create/edit/upload
5. Admin/Physio add-patient (large — split PR if needed)
6. Case create/edit/discharge/notes/activities/referral modals
7. Appointments booking / location modals
8. Shared storage quota / therapist subscription modals

**Per-modal checklist:**

- [ ] Alpine `*Submitting` on same `x-data` as `*ModalOpen`
- [ ] Set submitting `true` synchronously before `$wire.*`
- [ ] Clear submitting on `livewire:end` / fail paths (match Therapists reference)
- [ ] `lock-when` on modal
- [ ] `fieldset` disabled while submitting
- [ ] `<x-loading.busy-button>` — **no** `wire:loading` / `wire:loading.remove` on primary
- [ ] Cancel + X disabled while submitting
- [ ] Existing Pest still asserts close dispatch + validation errors

**Do not in this phase:** Change `rules()`, Actions, or field lists.

**Exit criteria:** Touched modals have zero `wire:loading` on primary submit; busy state is instant; tests for those pages green.

---

### Phase 4 — Migrate remaining create/edit shells → Pattern A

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

**Per migration recipe (safe):**

1. Copy structure from Therapists / SubscriptionPlans — not from the exception shells.
2. Keep Livewire property names and Action calls identical initially (shell-only PR).
3. Replace open mechanism: Alpine flag + always-rendered include (remove `$showModal` / `@if` mount if present).
4. Wire `close-*` window events + `reset*Form()` on close.
5. Apply Phase 3 Case 1 loading in the **same** PR if the modal saves.
6. Update / add Pest: open state, validation fail keeps modal open, success dispatches close.
7. Only then delete old CSS classes for that modal (page-scoped CSS), not global `form-modal.css`.

**Exit criteria:** All P1 create/edit modals are Pattern A or listed exceptions; no new custom overlay CSS for standard fields.

---

### Phase 5 — Validation consolidation (behavior-sensitive)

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

1. **Patients add/edit** — `StorePhysioPatientRequest` / `UpdatePhysioPatientProfileRequest`  
   Ensure Admin + Physio + Patient portal call the **same** static methods; delete duplicated arrays in Page classes.
2. **Cases** — `StoreCaseRequest` / `UpdateCaseRequest` via `ManagesPatientCasesList`
3. **Medical history** — store/update record rule bags on `PatientMedicalHistory`
4. **Sessions** — `SessionFormRules` shared by `PatientCaseDetail` + `CaseSessionPanel` (already partial — finish dedupe)
5. **Everything else** — if a Page still inlines large `rules()` for a modal, extract a domain rule bag **only when** a second caller exists or rules exceed ~15 lines

**How without breaking:**

- Extract → point Page at bag → run domain validation Pest (`Batch1ValidationFixesTest`, `Batch2ValidationFixesTest`, patient link tests, etc.).
- Do **not** move authorization into rule bags.
- Do **not** call Actions from rule bags.
- Keep Livewire attribute names (`createData.email`) as today; rule keys must continue to match wire paths.
- If Admin and Physio add-patient diverge intentionally, encode that as parameters on `rules(...)` (see existing `$linkingExistingUser`), not as two copy-pasted arrays.

**Exit criteria:** No duplicate rule arrays for the same workflow; audit checklist item “Domain FormRequests + Livewire dual validation” can be marked resolved or narrowed to “shared rule bags only.”

---

### Phase 6 — Thin form orchestration on fat Pages (coordinate with Filament-pages track)

**Purpose:** Forms stay Pattern A, but Pages stop owning domain work.

**Only touch form submit paths** on the audit offenders when a form is already Phase 3–5 clean:

| Page / Concern | Form-related extract first |
|----------------|----------------------------|
| `PatientsList` / Admin `Patients` | create/update patient → already Actions? ensure Page only maps DTO |
| `ManagesPatientCasesList` | create/update case |
| `ManagesPatientSubjectiveSections` | profile section saves |
| `PatientMedicalHistory` | chronic/allergy CRUD |
| `CaseSessionPanel` | session + exercise form submits |
| `Appointments` | appointment create/update from modal (not visit-number N+1 — that’s pages track) |

**Per extract recipe:**

1. Identify submit method → list queries / calculations inside it.
2. Move to existing Action or new Action; accept readonly DTO only.
3. Page: authorize → validate → build DTO → `execute()` → notify → dispatch close.
4. Feature test hits Action (unit) + Page (feature) unhappy paths.
5. **No** Blade changes unless property names must shrink (avoid in same PR).

**Do not:** Start a full 1900-LOC page rewrite under the forms banner. If extract is large, file it under `filament pages` and link back here.

**Exit criteria:** Each migrated submit path has no raw Eloquent business queries in the Page method; Action has Pest coverage.

---

### Phase 7 — Form accessibility + error polish (can parallelize late Phase 3+)

**Purpose:** Close UI-report gaps without changing validation logic.

**Work:**

1. `aria-invalid` + `aria-describedby` pointing at `.tm-error` ids on `tm-field` inputs (shared partial if one exists; otherwise incremental).
2. Focus trap / restore on `x-form-modal` (Alpine `x-trap` or documented equivalent) — one change in shared component, QA all panels.
3. Consistent sentence-case button labels (“Save changes”).
4. Ensure validation failure does not close modal (already Pattern A — regression-test).

**Exit criteria:** Shared `form-modal` traps focus; sample Admin + Physio modals announce errors; no modal-wide behavior regressions.

---

### Phase 8 — Close-out

**Do:**

1. Re-run inventory; every row is A / confirm / listed exception.
2. Delete any orphaned page-specific modal CSS left from Phase 4.
3. Update audit checklist (§10 Forms) to done or pointer to remaining exceptions.
4. Confirm `.cursor/rules/theralink-form-modal-pattern.mdc` still matches reality (update rule only if product decision changed — e.g. fill-template exception).

**Exit criteria:** Forms section of tech-stack audit can be closed except explicitly deferred exceptions.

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
- Do not delete `ui.theralink-backup` until a full dead-view `rg` proves zero includes (separate dead-code phase).

---

## 8. Mapping back to the audit checklist

| Audit item (§10 Forms / related) | Handled in |
|----------------------------------|------------|
| Pattern A vs plan-modal legacy | Phase 1 + 4 |
| Loading: busy-button vs raw `wire:loading` | Phase 3 (modals); lists stay loading-pattern track |
| Domain FormRequests + Livewire dual validation | Phase 5 |
| Fat Filament Pages (form submit paths only) | Phase 6 |
| Inline styles in form blades | Prefer with Phase 4 migrations; large add-patient inline → optional follow-up CSS PR |
| Abandoned `ui.theralink-backup` | Phase 8 / dead-code epic — not required to finish forms |
| Panel brand on shared modals | Phase 2 |

---

## 9. Immediate next action

1. ~~Create `[02] forms-inventory.md`~~ **Done.**  
2. Ship **M1**: confirm/delete `plan-modal.css`.  
3. Ship **M2**: panel-thematize `form-modal.css`.  
4. Start **M3** from inventory Phase 3 queue (smallest Admin Case 1 gaps first).

---

*End of forms remediation plan.*
