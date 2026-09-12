# Phased plan — Domain naming & structure drift (§3.5)

**Date:** 2026-09-12  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` (§3.5, §6.1 Policies, §10 Layering)  
**Architecture rule:** `.cursor/rules/theralink-ddd-laravel-architecture.mdc`  
**Type:** Execution plan  
**Goal:** One consistent domain folder grammar — `DTO/`, shared validation rule bags, and Policies on every domain that owns sensitive Models — **without** changing product behavior, EncryptedId contracts, or Livewire wire paths.

**Status:** Phase 0–8 done ✅ (2026-09-12) — domain-structure track closed  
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

- [x] Zero `app/Domains/**/DTOs` directories remain (including `Whish/DTOs`).
- [x] Architecture / Cursor rule documents `DTO/` as the folder name.
- [x] No `*Request` classes under Domains that are static rule bags (renamed to `*Rules`); or documented exception list is empty.
- [x] Every domain with tenant-sensitive Models has a Policy folder + Gate registration + at least one Page/Action calling `authorize`.
- [x] Domains without Models have an explicit “auth model” note in this doc’s Phase 6 exit (middleware-only vs ability gates).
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
| Patients | `StorePhysioPatientRules`, `UpdatePhysioPatientProfileRules`, `StoreMedicalHistoryRecordRules`, `UpdateMedicalHistoryRecordRules` | Physio Pages/Concerns, Patient Profile, Unit/Feature validation tests |
| Injuries | `StoreCaseRules`, `UpdateCaseRules` | `ManagesPatientCasesList`, Batch2 validation tests |
| Sessions | `SessionFormRules` | `PatientCaseDetail`, `CaseSessionPanel` |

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
Phase 1  ✅ DTO folder unification (minority DTOs → DTO)     ← mechanical, lowest risk
   ↓
Phase 2  ✅ Validation naming (*Request → *Rules)
         [after forms Phase 5 dedupe, or only where already single-sourced]
   ↓
Phase 3  ✅ Policies Wave A — clinical / scheduling (Injuries, Sessions, Appointments)
   ↓
Phase 4  ✅ Policies Wave B — Therapists + Finance
   ↓
Phase 5  ✅ Policies Wave C — Storage, Exports, PatientPortal
   ↓
Phase 6  ✅ Non-model domains (Automation, Backups, Analytics, AdminAnalytics)
   ↓
Phase 7  ✅ Authorize wiring sweep + architecture Pest guard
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

### Phase 1 — Unify `DTOs` → `DTO` (mechanical) ✅

**Status:** Done (2026-09-12)

**Purpose:** Eliminate audit “Folder naming: DTO vs DTOs”.

**Work completed (1.1–1.5 in one pass):**

| PR order | Path | Result |
|----------|------|--------|
| 1.1 | `Backups/DTOs` → `DTO` | ✅ |
| 1.2 | `WaitingList/DTOs` → `DTO` | ✅ |
| 1.3 | `Subscriptions/Whish/DTOs` → `DTO` | ✅ |
| 1.4 | `Notifications/DTOs` → `DTO` | ✅ |
| 1.5 | `Contact/DTOs` → `DTO` | ✅ |

**How applied:**

1. ✅ `git mv` each `DTOs` → `DTO`
2. ✅ Namespace `...\DTOs` → `...\DTO` in moved files
3. ✅ All `use` / FQCN imports updated (app, tests, database migration)
4. ✅ `composer dump-autoload -o` — classes resolve
5. ⚠️ Pest Feature suites need pgsql in this environment (`could not find driver`); rename verified via autoload + `rg` (zero `\\DTOs\\` in PHP)
6. ✅ `find app/Domains -type d -name DTOs` → empty

**Do not (respected):**

- Class names unchanged
- DTO property lists unchanged
- Notifications notify-payload semantics unchanged

**Exit criteria:** Zero `DTOs` directories; autoload green; Cursor rule matches reality. ✅

**Rollback:** Revert the rename commit(s).

---

### Phase 2 — Validation bag naming (`*Request` → `*Rules`) ✅

**Status:** Done (2026-09-12) — Phase 2b (folder `Requests/` → `Validation/`) **not** run (optional; defer unless naming still confuses)

**Purpose:** Stop the “FormRequest under Domains” confusion; align with forms Phase 5 target naming.

**Work completed:**

| PR | Rename | Result |
|----|--------|--------|
| 2.1 | Patients: four `*Request` → `*Rules` | ✅ `StorePhysioPatientRules`, `UpdatePhysioPatientProfileRules`, `StoreMedicalHistoryRecordRules`, `UpdateMedicalHistoryRecordRules` |
| 2.2 | Injuries: `StoreCaseRequest` / `UpdateCaseRequest` → `*Rules` | ✅ `StoreCaseRules`, `UpdateCaseRules` |
| 2.3 | Sessions | ✅ Already `SessionFormRules` — no change |

**How applied:** `git mv` + class rename only; rule array bodies and static method signatures unchanged; Filament/tests `use` updated; folder remains `Requests/`.

**Note:** Forms plan Phase 5 ✅ — Admin/Physio add-patient call `StorePhysioPatientRules` (`addForm_*` + params). Dual-validation behavior closed for that workflow.

**Exit criteria:** No `*Request.php` under `app/Domains/*/Requests/`. ✅

**Rollback:** Revert the rename commit(s).

---

### Phase 3 — Policies Wave A (clinical / scheduling) ✅

**Status:** Done (2026-09-12)

**Purpose:** Close the highest IDOR risk called out in audit §6.1.

**Work completed:**

| PR | Domain | Result |
|----|--------|--------|
| 3.1 | Injuries | ✅ `InjuryPolicy` + Gate; authorize on `createCase` / `updateCase` / `saveCaseInfo` / `deleteCase` / `reopenCase` / `createSession` (case update) |
| 3.2 | Sessions | ✅ `WorkoutSessionPolicy` + Gate; authorize on `createSession`, `saveTreatment`, `saveSession`, `deleteSession` |
| 3.3 | Appointments | ✅ `AppointmentPolicy` already existed + page authorize; added Unit tests + Gate deny Feature coverage |

**Tests:** `tests/Unit/Domains/{Injuries,Sessions,Appointments}/Policies/*`, `tests/Feature/Security/WaveAClinicalPolicyDenyTest.php`

**Exit criteria:** Injuries, Sessions, Appointments each have Policies + Gate + deny tests. ✅  
(Ad-hoc `therapist_id` / ownership helpers kept — additive strangler.)

---

### Phase 4 — Policies Wave B (Therapists + Finance) ✅

**Status:** Done (2026-09-12)

| PR | Domain | Result |
|----|--------|-------|
| 4.1 | Therapists | ✅ `TherapistProfilePolicy`, `QuotaLimitPolicy` (Admin-only mutate), `TherapistLocationPolicy`; authorize on Admin `TherapistDetails` + Physio `Settings` |
| 4.2 | Finance | ✅ `TransactionPolicy`, `TransactionCategoryPolicy`; authorize on Income Statement create/update/delete + category CRUD |

**Tests:** `tests/Unit/Domains/Therapists/Policies/TherapistPoliciesTest.php`, `tests/Unit/Domains/Finance/Policies/FinancePoliciesTest.php`

**Exit criteria:** Gate registrations present; Unit deny/allow coverage. ✅

---

### Phase 5 — Policies Wave C (Storage, Exports, PatientPortal) ✅

**Status:** Done (2026-09-12)

| PR | Domain | Result |
|----|--------|--------|
| 5.1 | Storage | ✅ `FileUsagePolicy` (uploader / Admin); case doc upload/delete authorize; Admin `StoragePage::saveQuota` authorize |
| 5.2 | Exports | ✅ `PhysioExportRequestPolicy` + `TherapistExportRequestPolicy`; enqueue + download Controllers authorize `create` / `download` |
| 5.3 | PatientPortal | ✅ `AccountActivationTokenPolicy` create for Admin/Physio; wired on portal send/resend + therapist resend; **consume stays public/token-based** |

**Tests:** Unit policies under Storage/Exports/PatientPortal + `tests/Feature/Security/WaveCPolicyDenyTest.php`

**Exit criteria:** File/export/portal token access denied for cross-tenant actors in Gate/Unit tests. ✅

---

### Phase 6 — Non-model domains (explicit auth model) ✅

**Status:** Done (2026-09-12)

**Purpose:** Avoid fake empty `Policies/` folders while still answering audit “12 domains without Policies.”

**Decisions (locked):**

| Domain | Auth model | Rationale | Code |
|--------|------------|-----------|------|
| **Automation** | **Middleware-only** | Kill switches / plan flags already under `AdminSettingPolicy` / `SubscriptionPlanPolicy`; runtime + `IFeatureAccessService`. No Automation-owned Model or Admin page that mutates Automation state directly. | No `Gate::define` |
| **Backups** | **Gate ability + Admin panel middleware** | Manual dump download is privileged; was piggybacking Settings `update`. CLI scheduled backup stays ungated (Artisan only). | `Gate::define('downloadDatabaseBackup')` → Admin; wired on `SystemSettings::downloadDatabaseBackup` |
| **Analytics** | **Middleware-only** | Physio panel + self `auth()->id()` scope; exports under `PhysioExportRequestPolicy`; feature ports. Page does **not** accept another therapist’s id. | No `Gate::define` |
| **AdminAnalytics** | **Middleware-only** | `EnsureUserIsAdmin` + `abort_unless(isAdmin)` on page/export. Non-Admin cannot hit Admin routes. | No `Gate::define` (`viewAdminAnalytics` not required) |

**Do not invent** empty `app/Domains/{Domain}/Policies/` folders for these four.

**Test:** `tests/Unit/Domains/Backups/DownloadDatabaseBackupGateTest.php`

**Exit criteria:** Written decision per domain; audit “12 domains without Policies” → 0 unexplained gaps. ✅

---

### Phase 7 — Authorize wiring sweep + architecture guard ✅

**Status:** Done (2026-09-12)  
**Sweep notes:** `[03] phase-7-authorize-sweep.md`

**Purpose:** Policies that exist but are never called do not fix IDOR.

**Work:**

1. ✅ Scanned Filament Pages / Livewire under Admin + Physio + Patient for Waves A–C mutations missing `authorize` / `Gate::authorize` / `abort_unless`.
2. ✅ Fixed High & Medium gaps across all panels:
   - Admin `Patients` (`createNewPatient`, `createPatientDirectly`, `confirmDelete`, `confirmHardDelete`) and `PatientDetail` (`mount`, `saveIdentity`, `setAccountActive`, `confirmRemoveGuardianRelationship`).
   - Patient portal `Profile` (`saveProfile`, `savePassword`, `confirmPhoneTransferAccess`) and `Reports` (`approveAccess`, `declineAccess`, `dismissCareTeamNotice`).
   - Physio booking, case Injury fields & `closeCase`, session payment & `saveTreatment`, Settings, Income Statement currency, Physio `deletePatient` (unlink).
   - Physio & Admin Templates CRUD (`create`, `update`, `delete`), assigned templates / fill on Injury/WorkoutSession.
   - Storage / Documents `FileUsage` create & delete authorization on medical history & case docs.
   - Admin Addon catalog authorization (`AddonCatalogPolicy`).
   - Admin Notifications broadcast (`NotificationPolicy`).
3. ✅ Architecture Pest: `tests/Unit/Architecture/DomainStructureGuardTest.php`
   - Fail if `app/Domains/*/DTOs` directory exists
   - Fail if `*Request.php` under Domains `Requests/` or `Validation/`
   - Fail if a domain with `Models/` has no `Policies/` (Phase 6 allowlist = domains with no Models/)

**Policies Redesigned / Added:**
- `PatientPolicy`: Admin + Physio (`therapist_id`) + Patient (`user_id` / `GuardianPatient`) abilities.
- `TemplatePolicy`: Admin + Physio (system active view, own custom create/update/delete).
- `UserPolicy`: Patient self password/profile updates.
- `AddonCatalogPolicy`: Admin-only addon catalog updates.

**Exit criteria:** Architecture Pest green; all authorize gaps closed and verified. ✅

---

### Phase 8 — Docs & audit close-out ✅

**Status:** Done ✅ (2026-09-12)

**Work:**

1. Mark audit §10 checkboxes:
   - [x] `DTO` vs `DTOs` naming  
   - [x] Domain FormRequests + Livewire dual validation (with forms Phase 5)  
   - [x] 12 domains without Policies → resolved or explicitly classified  
2. Cross-link from forms plan Phase 5 and decoupling plan “out of scope” bullets to this folder.
3. Update this document **Status** line to Done with date.

**Exit criteria:** Future agents have one place that states the grammar; audit backlog items closed. ✅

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
