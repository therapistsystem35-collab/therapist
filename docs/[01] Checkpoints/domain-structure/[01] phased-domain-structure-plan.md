# Phased plan — Domain naming & structure drift (§3.5)

**Date:** 2026-09-12  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` (§3.5, §6.1 Policies, §10 Layering)  
**Architecture rule:** `.cursor/rules/theralink-ddd-laravel-architecture.mdc`  
**Type:** Execution plan  
**Goal:** One consistent domain folder grammar — `DTO/`, shared validation rule bags, and Policies on every domain that owns sensitive Models — **without** changing product behavior, EncryptedId contracts, or Livewire wire paths.

**Status:** Phase 0 done (2026-09-12) — Phases 1–8 not started  
**Inventory:** `[02] inventory.md`

---

## 0. What this plan fixes (and what it must not “fix”)

Audit §3.5 is three structural problems, not a rewrite of business logic:

| Audit signal | Real problem | Correct fix |
|--------------|--------------|-------------|
| `DTO` vs `DTOs` across domains | Same concept, two folder/namespace spellings | One canonical folder: **`DTO`** |
| Domain `Requests/` + Livewire `rules()` | Naming implies Laravel `FormRequest`; dual entry points confuse authors | Shared **rule bags** under a clear name; Pages only call them |
| Policies on a subset of domains | 12 domains lack `Policies/`; authorize is ad-hoc | Policy (+ `Gate::policy`) per sensitive Model, then `$this->authorize()` |

### Explicitly out of scope (other checkpoint tracks)

| Concern | Home |
|---------|------|
| Fat Filament page extraction | `docs/[01] Checkpoints/filament pages/` |
| Pattern A modals / loading / shell CSS | `docs/[01] Checkpoints/forms/` |
| Cross-domain Events / ports | `docs/[01] Checkpoints/Cross-domain coupling/` |
| ValueObjects introduction, UUID migration | Separate decision — do **not** mix into rename PRs |
| `System_Loggings` underscore domain rename | Optional later; high churn, zero audit §3.5 requirement |
| Changing Action signatures to DTO-only | Separate DDD track (audit §3.2) — do **not** mix with folder renames |

### Coordination with forms plan (critical)

`docs/[01] Checkpoints/forms/[01] forms-remediation-plan.md` **Phase 5** already owns **behavior**: dedupe duplicate Livewire `rules()` arrays into domain rule bags.

This plan owns **structure/naming** of those bags and the DTO/Policy folders.

**Order between the two:**

```
forms Phase 5 (dedupe rules, keep current class names)
        ↓
this plan Phase 2 (rename *Request → *Rules / optional folder move)
        ↓
forms checklist can mark “Domain FormRequests” resolved
```

If forms Phase 5 is not done yet, you may still run **this plan Phase 1 (DTO rename)** safely — it does not touch validation. Do **not** rename Requests while two Pages still hold divergent inline rule arrays for the same workflow.

---

## 1. Target conventions (decide once — Phase 0)

### 1.1 DTO folders → `DTO` (singular)

| Decision | Rationale |
|----------|-----------|
| Canonical folder / namespace segment | `app/Domains/{Domain}/DTO/` → `App\Domains\{Domain}\DTO\...` |
| Class names | Unchanged: `CreatePatientData`, `UpdateCaseData`, etc. |
| Why not `DTOs`? | Majority already uses `DTO`: **~125** PHP files in `DTO/` vs **~13** in `DTOs/` (+ Whish). Renaming the minority is lower blast radius. |
| Nested packages | Same rule: `Subscriptions/Whish/DTOs` → `Subscriptions/Whish/DTO`; `Subscriptions/Addons/DTO` already correct. |

Update `.cursor/rules/theralink-ddd-laravel-architecture.mdc` naming line to say folder `DTO/` (concept still “DTOs”).

### 1.2 Validation rule bags → `Requests/` folder, `*Rules` class names (then optional folder rename)

| Decision | Rationale |
|----------|-----------|
| Keep folder `Requests/` through Phase 2 | Matches forms plan Phase 5 target; avoids a second mass-move while deduping |
| Class suffix | `*Request` → `*Rules` (they are **not** Laravel `FormRequest`s — none extend `FormRequest` today) |
| API | Static `rules(...): array` + optional `messages(): array` only |
| Optional Phase 2b | If authors still confuse with HTTP FormRequests, rename folder `Requests/` → `Validation/` in a **separate** PR after `*Rules` rename is green |

**Do not** introduce real Laravel `FormRequest` classes under Domains. Panel validation stays Livewire `$this->validate(...)`.

### 1.3 Policies → every domain that owns a tenant-sensitive Model

| Decision | Rationale |
|----------|-----------|
| Location | `app/Domains/{Domain}/Policies/{Model}Policy.php` |
| Registration | `Gate::policy(Model::class, Policy::class)` in `AppServiceProvider` (existing pattern) |
| Domains with **no** Models (Automation, Backups, Analytics, AdminAnalytics) | No fake Model policies. Use **ability Policies** or document “panel middleware + Action-level checks only” — see Phase 6 |
| Pages | After Policy exists: replace ad-hoc `notifyUnauthorized` / missing checks with `$this->authorize('view', $model)` (or equivalent) on that screen’s write/read entry points |

**Copy these existing patterns:**

| Pattern | Reference |
|---------|-----------|
| Therapist owns patient | `Patients\Policies\PatientPolicy` |
| Admin CRUD | `Subscriptions\Policies\SubscriptionPlanPolicy`, `Exercises\Policies\ExercisePolicy` |
| Gate wiring | `AppServiceProvider` ~lines 336–398 |

---

## 2. Safety rules (every phase)

1. **One concern per PR.** Example: rename Contact `DTOs` → `DTO` is one PR. Do not also add `InjuryPolicy` in that PR.
2. **Behavior freeze on rename PRs.** Namespace/folder/class rename only. No rule changes, no Policy method logic changes, no Action edits beyond `use` imports.
3. **Mechanical rename checklist (DTO / Rules):**
   - Move file + update `namespace`
   - `rg` old namespace → update every `use` / FQCN (app, tests, database seeders if any)
   - Run `composer dump-autoload -o`
   - Run the narrowest Pest suite for that domain + one full `./vendor/bin/pest` before merge if the rename touches >1 domain
4. **Wire paths frozen.** Livewire attribute keys (`caseForm.title`, `createData.email`) must not change when renaming rule bag classes.
5. **Policies are additive first.** Ship Policy + `Gate::policy` + tests that assert **deny** for wrong therapist / wrong role **before** deleting ad-hoc checks. Prefer strangler: authorize() **in addition to** existing guard for one merge, then remove duplicate guard in a follow-up commit in the same PR if tests prove equivalence.
6. **EncryptedId is not authorization.** Adding a Policy must not remove therapist_id / ownership checks — fold those checks **into** the Policy.
7. **Do not swallow authorize failures.** Let `AuthorizationException` bubble (skipped by system_errors noise filter) or use Filament’s existing unauthorized handling — do not invent silent `return` without a user-visible deny.
8. **No cross-domain Service calls** while adding Policies (that belongs to the decoupling plan).
9. **Feature/Unit gate.** After every phase: relevant Pest green. For Policy phases: add Feature tests that hit the Page/Action as wrong user and expect 403 / unauthorized notification — never only Unit-test the Policy in isolation.
10. **Rollback.** Renames: revert the PR. Policies: unregister Gate + delete Policy class; Pages still compile if authorize calls are removed in the same revert.

### Definition of done (whole program)

- [ ] Zero `app/Domains/**/DTOs` directories remain (including `Whish/DTOs`).
- [ ] Architecture / Cursor rule documents `DTO/` as the folder name.
- [ ] No `*Request` classes under Domains that are static rule bags (renamed to `*Rules`); or documented exception list is empty.
- [ ] Every domain with tenant-sensitive Models has a Policy folder + Gate registration + at least one Page/Action calling `authorize`.
- [ ] Domains without Models have an explicit “auth model” note in this doc’s Phase 6 exit (middleware-only vs ability gates).
- [ ] Audit §10 items `DTO` vs `DTOs` and Domain FormRequests dual validation are checkable as done (dual validation behavior may be closed by forms Phase 5 + this Phase 2).
- [ ] Pest green; no new cross-domain coupling introduced.

---

## 3. Current state (snapshot for planning)

### 3.1 DTO vs DTOs

| Style | Domains / packages | ~PHP files |
|-------|--------------------|------------|
| **`DTO/` (majority — keep)** | AdminAnalytics, Analytics, Appointments, Automation, Exercises, Exports, Finance, Injuries, PatientPortal, Patients, Sessions, Settings, Storage, Subscriptions (+ Addons), System_Loggings, Templates, Therapists (+ Devices), Users | ~125 |
| **`DTOs/` (migrate)** | Backups, Contact, Notifications, WaitingList, Subscriptions/Whish | ~13 |

Approx. import blast radius (files referencing minority namespaces): Backups ~2, Contact ~22, Notifications ~16, WaitingList ~7, Whish ~9.

### 3.2 Domain `Requests/` (static rule bags — not FormRequests)

| Domain | Classes | Primary callers |
|--------|---------|-----------------|
| Patients | `StorePhysioPatientRequest`, `UpdatePhysioPatientProfileRequest`, `StoreMedicalHistoryRecordRequest`, `UpdateMedicalHistoryRecordRequest` | Physio Pages/Concerns, Patient Profile, Unit/Feature validation tests |
| Injuries | `StoreCaseRequest`, `UpdateCaseRequest` | `ManagesPatientCasesList`, Batch2 validation tests |
| Sessions | `SessionFormRules` (**already** `*Rules` naming) | `PatientCaseDetail`, `CaseSessionPanel` |

None extend `Illuminate\Foundation\Http\FormRequest`.

### 3.3 Policies coverage

**Have Policies (13 files / 10 domains):** Contact, Exercises, Notifications, Patients, Settings, Subscriptions (3), System_Loggings (2), Templates, Users, WaitingList.

**No Policies folder (12 domains):**

| Domain | Models present? | Risk if missing Policy |
|--------|-----------------|------------------------|
| Injuries | Injury, documents, pain, lifestyle, psych | **Critical** — clinical IDOR |
| Sessions | WorkoutSession, SessionExercise, SessionDocument | **Critical** |
| Appointments | AppointmentSchedule | **Critical** — calendar IDOR |
| Therapists | TherapistProfile, Location, QuotaLimit | **High** — admin/physio boundaries |
| Finance | Transaction, TransactionCategory | **High** — money |
| Storage | FileUsage | **High** — file access |
| Exports | *ExportRequest | **High** — data exfil |
| PatientPortal | AccountActivationToken | **High** — activation tokens |
| Automation | (none under Models/) | Medium — mostly capability/ports |
| Backups | (none) | Medium — admin ops |
| Analytics | (none) | Lower — read aggregates |
| AdminAnalytics | (none) | Lower — admin read/export |

---

## 4. Phase overview (order matters)

```
Phase 0  ✅ Conventions freeze + inventory PR checklist
   ↓
Phase 1  DTO folder unification (minority DTOs → DTO)     ← mechanical, lowest risk
   ↓
Phase 2  Validation naming (*Request → *Rules)
         [after forms Phase 5 dedupe, or only where already single-sourced]
   ↓
Phase 3  Policies Wave A — clinical / scheduling (Injuries, Sessions, Appointments)
   ↓
Phase 4  Policies Wave B — Therapists + Finance
   ↓
Phase 5  Policies Wave C — Storage, Exports, PatientPortal
   ↓
Phase 6  Non-model domains (Automation, Backups, Analytics, AdminAnalytics)
   ↓
Phase 7  Authorize wiring sweep + architecture Pest guard
   ↓
Phase 8  Docs / rules close-out + audit checklist
```

**Why this order:**

1. **Renames before Policies** — Policies PRs must not fight namespace churn.
2. **DTO before Requests** — DTO rename never touches validation behavior; builds rename muscle with tiny domains first.
3. **Clinical Policies before ops** — highest IDOR value first; copy `PatientPolicy` ownership pattern.
4. **Authorize sweep last** — once Policies exist, one pass to find Pages still missing `authorize`.
5. **Architecture test last** — fail-on-new-drift only after the tree is clean.

---

## 5. Phase details

### Phase 0 — Conventions freeze + inventory ✅

**Status:** Done (2026-09-12)

**Purpose:** Lock the three decisions in §1 so agents/humans stop inventing a fourth spelling.

**Work completed:**

1. ✅ Added **Domain folder grammar** to `.cursor/rules/theralink-ddd-laravel-architecture.mdc` (`DTO/`, `Requests/*Rules`, `Policies/` + freeze rules). Naming conventions updated to match.
2. ✅ Freeze new debt documented in the rule:
   - New DTO classes → **`DTO/` only**
   - New validation bags → `*Rules` under `Requests/` (or `Validation/` if Phase 2b already landed)
   - New sensitive Model → Policy + Gate registration in the **same** PR as the Model
3. ✅ Living inventory: `[02] inventory.md` (commands + Phase 0 snapshot tables).

**Exit criteria:** Rule file updated; team agrees `DTO` not `DTOs`; no new `DTOs/` folders opened. ✅

**Risk:** None (docs / rules only).

---

### Phase 1 — Unify `DTOs` → `DTO` (mechanical)

**Purpose:** Eliminate audit “Folder naming: DTO vs DTOs”.

**PR sequence (one domain/package per PR, smallest first):**

| PR order | Path | Why this order |
|----------|------|----------------|
| 1.1 | `Backups/DTOs` → `DTO` | ~1 class, ~2 refs — smoke the process |
| 1.2 | `WaitingList/DTOs` → `DTO` | Small public/admin surface |
| 1.3 | `Subscriptions/Whish/DTOs` → `DTO` | Nested package; keep Whish tests green |
| 1.4 | `Notifications/DTOs` → `DTO` | Broader refs; notification payload DTOs |
| 1.5 | `Contact/DTOs` → `DTO` | Highest minority blast radius (~22 files) |

**How without breaking:**

1. `git mv` directory `DTOs` → `DTO`.
2. Replace `namespace App\Domains\X\DTOs` → `...\DTO` in moved files.
3. Update all `use App\Domains\X\DTOs\...` across app + tests.
4. `composer dump-autoload -o`.
5. Run domain Pest + any Feature tests that import those DTOs.
6. Confirm `find app/Domains -type d -name DTOs` is empty after 1.5.

**Do not:**

- Rename DTO **class** names (`CreateXData` stays).
- Change DTO property lists.
- Touch Notifications “event” payload semantics (those DTOs are notify payloads — decoupling plan Category B).

**Exit criteria:** Zero `DTOs` directories; autoload + Pest green; Cursor rule matches reality.

**Rollback:** Revert the single-domain PR.

---

### Phase 2 — Validation bag naming (`*Request` → `*Rules`)

**Purpose:** Stop the “FormRequest under Domains” confusion; align with forms Phase 5 target naming.

**Prerequisite:** Prefer forms Phase 5 complete for Patients / Injuries / Sessions **or** confirm each workflow has a **single** rule bag caller path (no divergent duplicate arrays).

**PR sequence:**

| PR | Rename | Call sites to update |
|----|--------|----------------------|
| 2.1 | Patients: four `*Request` → `*Rules` | Physio Concerns/Pages, Patient `Profile`, Unit/Feature validation tests |
| 2.2 | Injuries: `StoreCaseRequest` / `UpdateCaseRequest` → `*Rules` | `ManagesPatientCasesList`, Batch2 tests |
| 2.3 | Sessions | Already `SessionFormRules` — **verify only**; move to `Validation/` only if Phase 2b runs |

**Optional Phase 2b (separate PR after 2.1–2.3 green):**

```
app/Domains/{Domain}/Requests/*Rules.php
        →
app/Domains/{Domain}/Validation/*Rules.php
```

Only if the team still finds `Requests/` misleading. Update forms plan target path in the same docs PR.

**How without breaking:**

- Class rename + namespace only; **rule array bodies unchanged**.
- Keep static method signatures (`rules(bool $linkingExistingUser = false)`, etc.).
- Re-run: `Batch1ValidationFixesTest`, `Batch2ValidationFixesTest`, patient link tests, medical history / case Feature tests as applicable.
- Smoke: open Add Patient / Edit Case / Session form → fail validation → succeed save.

**Do not:**

- Convert to Laravel `FormRequest`.
- Merge Admin vs Physio rule differences without an explicit product decision (use parameters).
- Put authorization inside rule bags.

**Exit criteria:** No `*Request.php` under `app/Domains/*/Requests/`; forms audit item can be closed together with forms Phase 5.

**Coordination note:** If forms Phase 5 and this Phase 2 collide in the same week, **one owner** does both for Patients in a single PR: dedupe then rename — never two parallel renames.

---

### Phase 3 — Policies Wave A (clinical / scheduling)

**Purpose:** Close the highest IDOR risk called out in audit §6.1.

**PR sequence:**

| PR | Domain | Primary Model(s) | Policy methods to start with | First authorize call sites |
|----|--------|------------------|------------------------------|----------------------------|
| 3.1 | Injuries | `Injury` (+ document if separate ability) | `viewAny`, `view`, `create`, `update`, `delete` (as product allows) | Case list create/update, case detail, pain map / documents Actions entry from Pages |
| 3.2 | Sessions | `WorkoutSession` (and document/exercise if needed) | `view`, `create`, `update` scoped via parent case/patient ownership | `CaseSessionPanel`, session create on `PatientCaseDetail` |
| 3.3 | Appointments | `AppointmentSchedule` | `viewAny`, `view`, `create`, `update`, `delete` for owning therapist | `Appointments` page mutations |

**Ownership pattern (copy Patients):**

```php
// Therapist may only touch rows tied to auth()->id() / therapist profile
// Admin panel paths: explicit isAdmin() branches only where Admin UI truly manages that model
```

**How without breaking:**

1. Write Policy + Unit tests (allow owner, deny other therapist, deny patient role).
2. `Gate::policy` registration.
3. Add `$this->authorize(...)` on Page/Livewire methods that load or mutate by id **without** removing existing `therapist_id` queries yet.
4. Feature test: therapist B cannot update therapist A’s case/session/appointment (encrypted id of A’s row).
5. Only then remove redundant ad-hoc checks that are now strictly duplicated.

**Do not:**

- Authorize only in the Action and skip the Page (Pages must authorize before work — architecture rule).
- Rely on EncryptedId alone.
- Change query scopes in the same PR as introducing the Policy unless required for equivalence.

**Exit criteria:** Injuries, Sessions, Appointments each have Policies + Gate + at least one Feature deny test; clinical Pages no longer “hope” middleware is enough.

---

### Phase 4 — Policies Wave B (Therapists + Finance)

| PR | Domain | Notes |
|----|--------|-------|
| 4.1 | Therapists | `TherapistProfile` / `QuotaLimit` / `TherapistLocation` — Admin vs self-service physio settings. Mirror existing Admin therapist pages’ intent; do not lock physio out of own profile settings. |
| 4.2 | Finance | `Transaction`, `TransactionCategory` — therapist-scoped money rows; Income Statement / finance Pages must authorize before assemble/mutate. |

**How without breaking:** Same additive pattern as Phase 3. Run finance and therapist Feature/Unit suites. Watch quota/limit Actions — Policy must not block Admin quota adjustments that today are intentional.

**Exit criteria:** Gate registrations present; wrong-tenant Feature tests green.

---

### Phase 5 — Policies Wave C (Storage, Exports, PatientPortal)

| PR | Domain | Notes |
|----|--------|-------|
| 5.1 | Storage | `FileUsage` — who may view/delete usage rows; keep UploadGuard validation separate from Policy |
| 5.2 | Exports | `PhysioExportRequest` / `TherapistExportRequest` — only owner (or Admin) may request/download; Controllers that stream downloads must authorize too |
| 5.3 | PatientPortal | `AccountActivationToken` — tight create/view/consume rules; do not break activation rate-limit tests |

**How without breaking:** Export **download Controllers** are a common miss — authorize in Controller **and** in the Page that enqueues the export. Portal activation paths already have Feature coverage — extend with deny cases, do not rewrite activation flow.

**Exit criteria:** File/export/portal token access denied for cross-tenant actors in tests.

---

### Phase 6 — Non-model domains (explicit auth model)

**Purpose:** Avoid fake empty `Policies/` folders while still answering audit “12 domains without Policies.”

| Domain | Recommended auth model | Work |
|--------|------------------------|------|
| Automation | Panel middleware + capability ports (`IFeatureAccessService`); optional `Gate::define('manageAutomation', ...)` if Admin UI mutates automation settings | Document; add Gate ability **only** if a Page mutates state without a Model |
| Backups | Admin-only Gate ability or Policy-on-Action pattern | If backups are Admin-only today, encode `isAdmin()` in a dedicated Policy class **without** a Model (`Gate::define`) |
| Analytics | Physio read of own aggregates — usually covered by panel + therapist_id in queries | Add Policy/ability only if a Page accepts another therapist’s id |
| AdminAnalytics | Admin panel middleware may suffice | Add `viewAdminAnalytics` ability if non-Admin can hit the route |

**Exit criteria:** Written decision per domain in this plan’s checklist (Policy vs ability vs middleware-only). Audit “12 domains” item becomes “0 unexplained gaps.”

---

### Phase 7 — Authorize wiring sweep + architecture guard

**Purpose:** Policies that exist but are never called do not fix IDOR.

**Work:**

1. Scan Filament Pages / Livewire under Admin + Physio + Patient for mutations that use domain Models from Waves A–C without `authorize` / `Gate::authorize` / `abort_unless`.
2. Fix **one panel area per PR** (e.g. Physio Patients hub only).
3. Add a Pest architecture test, e.g.:
   - Fail if `app/Domains/*/DTOs` directory exists
   - Fail if new `*Request.php` appears under Domains `Requests/` or `Validation/`
   - Optionally: fail if a domain with `Models/` has no `Policies/` **except** an allowlist matching Phase 6 decisions

**Exit criteria:** Architecture Pest green in CI; authorize gaps from the scan closed or ticketed with rationale.

---

### Phase 8 — Docs & audit close-out

**Work:**

1. Mark audit §10 checkboxes:
   - [x] `DTO` vs `DTOs` naming  
   - [x] Domain FormRequests + Livewire dual validation (with forms Phase 5)  
   - [x] 12 domains without Policies → resolved or explicitly classified  
2. Cross-link from forms plan Phase 5 and decoupling plan “out of scope” bullets to this folder.
3. Update this document **Status** line to Done with date.

**Exit criteria:** Future agents have one place that states the grammar; audit backlog items closed.

---

## 6. What order to run relative to other programs

| If you are also doing… | Do this first | Then |
|------------------------|---------------|------|
| Forms remediation | Forms Phases 0–4 (UI) | Forms Phase 5 dedupe → **this Phase 2** rename |
| Fat pages extraction | **This Phase 1** anytime; **Policies Phase 3+** before or while extracting clinical Pages (so new thin Pages call authorize) | Fat-page extracts must not invent new ad-hoc auth |
| Cross-domain decoupling | Independent of Phase 1–2 | Do not fire new Events from Policy classes |
| Security hotfix needed now | Jump to **Phase 3** (clinical Policies) even before Phase 2 | Still finish Phase 1 when possible to avoid namespace thrash |

**Recommended calendar shape (safe default):**

1. Phase 0 + Phase 1 (1–2 days of small PRs)  
2. Unblock / finish forms Phase 5 → Phase 2  
3. Phase 3 immediately after (security value)  
4. Phases 4–5 as capacity allows  
5. Phase 6–8 to close the program  

---

## 7. Per-PR checklist (copy into PR body)

```markdown
## Domain structure PR
- [ ] Single concern (DTO rename | Rules rename | one domain Policy wave | authorize sweep)
- [ ] No intentional behavior change (or behavior change listed explicitly for Policy deny paths)
- [ ] `rg` old namespace/class = zero hits
- [ ] `composer dump-autoload -o` if namespaces moved
- [ ] Pest: domain Unit + relevant Feature
- [ ] Manual smoke: touched screen validate-fail / save / unauthorized actor
- [ ] Gate::policy registered (Policy PRs only)
- [ ] No new DTOs/ folder, no new *Request rule bags, no new cross-domain Service calls
```

---

## 8. Quick reference — inventory commands

```bash
# Minority DTO folders (must be empty after Phase 1)
find app/Domains -type d -name DTOs

# Rule bag Request-named classes (must be empty after Phase 2)
find app/Domains -path '*/Requests/*Request.php'

# Domains with Models but without Policies
for d in app/Domains/*/; do
  name=$(basename "$d")
  if [ -d "${d}Models" ] && [ ! -d "${d}Policies" ]; then
    echo "$name"
  fi
done

# Gate registrations
rg "Gate::policy" app/Providers/AppServiceProvider.php
```

---

*End of plan. No code changes were made as part of this document.*
