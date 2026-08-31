# Physio Panel Templates — Full Feature Audit

**Date:** 2026-09-01  
**Scope:** Physio panel templates feature, starting from Manage Templates (`/physio-dashboard/templates`) through builder, details, and downstream case/session assignment + fill  
**Method:** Static code review, domain logic tracing, test inventory (tests not executed in audit environment — PostgreSQL driver unavailable)  
**Verdict:** Core flows are **substantially complete and logically sound** for normal therapist use. Main risks are **assignment authorization gaps** (picker bypass via crafted IDs), **subscription lock inconsistency** on builder/details sub-pages, and **orphaned UI/helpers** on the list cards.

---

## Executive summary

| Area | Score | Status |
|------|-------|--------|
| List (browse, search, actions) | **Strong** | Real data, activate/deactivate/delete, system hide/unhide |
| Builder (create/edit) | **Strong** | Validation, field locking, preview, Survey designer |
| Details (preview, metadata) | **Strong** | Native read-only preview, toggle active, delete |
| Assignment + fill (case/session) | **Good** | Context filtering, validation, closed-case guards — **assignment service gaps** |
| Authorization (ownership) | **Good** | List/edit/view scoped — **assign path incomplete** |
| Subscription enforcement | **Partial** | List locked; builder/details bypass |
| Test coverage | **Strong** | ~65 tests across list, builder, details, fill |
| UI polish (list metadata) | **Partial** | PHP helpers exist; blade/CSS not fully wired |

**Bottom line**

- Therapists can manage templates, build forms, preview them, and use them on cases/sessions through the normal UI without obvious breakage.
- Answer integrity (field locking, archiving answered questions) is well implemented.
- Fix assignment hardening and subscription guards before treating the feature as production-hardened.

---

## 1. Feature map

| Layer | Entry point | Route | Purpose |
|-------|-------------|-------|---------|
| **List** | `App\Filament\Physio\Pages\TemplatesList` | `/physio-dashboard/templates` | Browse, search, activate/deactivate/delete |
| **Builder** | `App\Filament\Physio\Templates\EditTemplate` | `/physio-dashboard/templates/create` | Create + edit custom templates |
| **Details** | `App\Filament\Physio\Templates\TemplateDetails` | `/physio-dashboard/templates/details` | Read-only preview, metadata, toggle active, delete |
| **Assignment** | `ManagesAssignedTemplates` trait on case/session pages | Patient case detail, session panel | Assign, fill, unassign |
| **Domain** | `TemplateService`, `FormEntryService`, Actions | — | Business rules, persistence, audit logging |

### Flow diagram

```mermaid
flowchart TD
    A[Templates List] -->|Create| B[Edit Template Builder]
    A -->|View| C[Template Details]
    B -->|Save| D[CreateCustomTemplateAction / UpdateCustomTemplateAction]
    B -->|View| C
    C -->|Edit| B
    A -->|Activate / Deactivate / Delete| E[TemplateService]
    F[Case / Session Page] -->|Assign| G[AssignTemplateToCase / SessionAction]
    G --> H[FormEntry + FormAnswers]
    B -->|Preview modal| I[SurveyJsTemplateMapper + TemplateAnswerValidator]
```

### Key files

| Concern | Path |
|---------|------|
| List page | `app/Filament/Physio/Pages/TemplatesList.php` |
| List view | `resources/views/filament/physio/pages/templates.blade.php` |
| Builder | `app/Filament/Physio/Templates/EditTemplate.php` |
| Details | `app/Filament/Physio/Templates/TemplateDetails.php` |
| Template service | `app/Domains/Templates/Services/TemplateService.php` |
| Form entry service | `app/Domains/Templates/Services/FormEntryService.php` |
| Assignment trait | `app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php` |
| Repository | `app/Domains/Templates/Repositories/TemplateRepository.php` |

---

## 2. What works well

### 2.1 Manage Templates list

| Capability | Status | Notes |
|------------|--------|-------|
| Loads real templates (system + own custom) | ✅ | `ITemplateService::listVisibleToTherapist()` |
| Search (Alpine B2, in-memory) | ✅ | `x-model="search"` + `matches()` — follows filters B2 pattern |
| Create template link | ✅ | Links to `EditTemplate` |
| View → details page | ✅ | Encrypted `template_id` in URL |
| Edit (own custom only) | ✅ | Disabled + tooltip for system / foreign templates |
| Activate inactive custom | ✅ | Covered by `TemplatesListPageTest` |
| Deactivate used custom (soft) | ✅ | Preserves `FormAnswer` rows |
| Hard-delete unused custom | ✅ | Covered by tests |
| Hide/unhide system templates (per-therapist) | ✅ | Does not delete global system row |
| Cross-therapist IDOR on list actions | ✅ Blocked | `findVisibleTemplate()` scopes ownership |
| Subscription lock on list page | ✅ | `RequiresActiveTherapistSubscription` trait |
| Empty state + no search results | ✅ | Blade handles both |
| Zero-questions warning | ✅ | "No questions added yet" with warning styling |

### 2.2 Template builder

| Capability | Status | Notes |
|------------|--------|-------|
| Create with normalized fields | ✅ | Section, scale, multiselect, text, date, etc. |
| Stay on page after create (URL updates) | ✅ | `history.replaceState` into edit mode |
| Update unused template (full field edit) | ✅ | |
| Metadata-only edit on used templates | ✅ | Name, description, applies-to |
| Lock answered field content | ✅ | Label/type/options immutable once answered |
| Reorder fields (including answered) | ✅ | |
| Add fields to used templates | ✅ | |
| Archive answered fields on remove | ✅ | Hard-delete unanswered fields |
| Validation (name, labels, options, scale, types) | ✅ | Extensive `TemplatesBuilderPageTest` coverage |
| Grid type blocked in builder | ✅ | Seed/admin only |
| In-page Survey preview (no persistence) | ✅ | `previewTemplate()` + `completePreviewFill()` |
| Discard unsaved changes | ✅ | |
| Survey designer save path | ✅ | `saveFromSurvey()` |
| Name auto-casing | ✅ | `NameCasing::format()` via actions |
| At least one applies-to context | ✅ | Case and/or session required |
| Auth: only owner can edit | ✅ | `abort_unless` on mount |
| Remove field confirmation modal | ✅ | Cancel keeps field; confirm removes |

### 2.3 Template details

| Capability | Status | Notes |
|------------|--------|-------|
| Native read-only form preview (no SurveyJS) | ✅ | `template-preview-body` partial |
| Grid field preview (system templates) | ✅ | `PreviewTemplatePageTest` |
| Overview sidebar (owner, applies-to, status, usage count) | ✅ | |
| Toggle active (custom + system hide/unhide) | ✅ | System uses per-therapist hide, not global deactivate |
| Delete unused custom + redirect to list | ✅ | |
| Draft preview from session (`?draft=1`) | ✅ | Tested; see §4.2 for UI gap |
| System template: no edit button | ✅ | |
| Encrypted ID + visibility check | ✅ | 404 if not visible to therapist |

### 2.4 Downstream (assignment & fill)

Covered by `CaseTemplateFillTest`, `SessionTemplateFillTest`, `PhysicalExamTemplatesFlowTest`, `ClosedCaseReadOnlyTest`:

| Capability | Status |
|------------|--------|
| Case vs session context filtering in picker | ✅ |
| Duplicate assignment creates separate entries | ✅ (by design) |
| Fill validation per field type | ✅ |
| Archived fields hidden in fill modal | ✅ |
| Closed case blocks assign/fill mutations | ✅ |
| Hidden system templates excluded from picker | ✅ |
| Physical exam system templates on cases | ✅ |

---

## 3. Issues found

### 3.1 High — Assignment authorization gaps

`FormEntryService::assignToCase()` and `assignToSession()` validate:

- Template exists
- Global `is_active`
- Context (`applies_to_case` / `applies_to_session`)
- Therapist owns the case/session

**Missing checks:**

1. **Custom template ownership** — Therapist A could assign Therapist B's active custom template if they know the ID (e.g. crafted Livewire `assignPickerTemplateId`). No test covers this scenario.
2. **Therapist-hidden system templates** — A therapist who deactivated (hid) a shared template can still assign it by passing the template ID directly. The picker hides it, but the service does not re-check `isActiveForTherapist()`.

**Recommendation:** In `assignToCase` / `assignToSession`, resolve the template via `ITemplateService::findVisibleToTherapist()` and assert `isActiveForTherapist()` before creating the entry. Add unit/feature tests for both bypass attempts.

**Files:** `app/Domains/Templates/Services/FormEntryService.php`

---

### 3.2 Medium — Subscription lock bypass on builder/details

`TemplatesList` uses `RequiresActiveTherapistSubscription`. **`EditTemplate` and `TemplateDetails` do not.**

A hard-locked therapist (post-grace expiry) cannot open the list nav, but can still access:

- `/physio-dashboard/templates/create`
- `/physio-dashboard/templates/details?template_id=…`

directly if they know the URLs.

**Recommendation:** Add `RequiresActiveTherapistSubscription` (or equivalent `canAccess()`) to both template sub-pages. Extend `RequiresActiveTherapistSubscriptionTest` dataset.

**Files:** `app/Filament/Physio/Templates/EditTemplate.php`, `app/Filament/Physio/Templates/TemplateDetails.php`

---

### 3.3 Medium — List card UI helpers not wired

`TemplatesList` defines helpers that are **not used** in `templates.blade.php`:

- `templateCategoryBadges()` — Case / Session chips
- `templateOwnerLabel()` — Shared vs My custom
- `templateStatusLabel()` / `templateStatusVariant()`
- `contextualActionDisabled()` / `contextualActionDisabledReason()` — always return `false` / `null`

CSS classes from an earlier badge-separation pass (`template-category-chip`, `template-status-pill`, etc.) are also absent from current `templates.css`. The list works, but metadata therapists would expect (Case/Session, Active/Inactive, ownership) is only partially visible (inactive card styling exists; labels do not).

**Recommendation:** Either wire the helpers into `templates.blade.php` and restore CSS, or remove dead PHP methods to avoid drift.

**Files:** `app/Filament/Physio/Pages/TemplatesList.php`, `resources/views/filament/physio/pages/templates.blade.php`, `public/css/filament/Physio/Pages/templates.css`

---

### 3.4 Low — Dead draft-session write path

`EditTemplate::storeDraftInSession()` is **defined but never called** from PHP or Blade. Draft full-page preview (`TemplateDetails?draft=1`) only works if something writes `physio.templates.builder_draft` to the session (tests do this manually). There is no UI path from builder → draft details preview.

The in-builder **modal** preview (`previewTemplate()`) works. The **full-page draft preview** path appears orphaned.

**Recommendation:** Wire `storeDraftInSession()` before navigating to draft details, or remove the dead method and draft route if modal preview is the intended UX.

**Files:** `app/Filament/Physio/Templates/EditTemplate.php`, `app/Filament/Physio/Templates/TemplateDetails.php`

---

### 3.5 Low — Dead `toggleCaseUsageActive` on details page

`TemplateDetails::toggleCaseUsageActive()` is implemented and tested, but **no UI** renders case-usage rows or toggle buttons. Tests explicitly assert the case usage list is not shown. The method is unreachable from the UI — leftover from an earlier design.

**Recommendation:** Remove the method and related test calls, or restore case-usage UI if product needs per-case template toggling.

**Files:** `app/Filament/Physio/Templates/TemplateDetails.php`, `resources/views/filament/physio/templates/template-details.blade.php`

---

### 3.6 Low — Error handling on user actions

| Action | Behavior on failure |
|--------|---------------------|
| `performTemplateAction()` | No try/catch; exceptions bubble to Livewire |
| `assignSelectedTemplate()` | Same; `TemplateCannotBeAssignedException` uncaught |
| `saveTemplate()` | Generic toast + rethrow |

Functional, but therapists may see raw Livewire error overlays instead of Filament notifications for edge failures.

**Recommendation:** Wrap domain exceptions in try/catch with `notifyError()` on presentation-layer actions.

---

### 3.7 Low — `TemplatePolicy` is admin-only

Physio authorization is manual (`abort_unless`, service checks) rather than policy-based. `TemplatePolicy` only allows admins. Not broken for current flows, but inconsistent with project DDD guidance that policies should centralize authorization.

---

## 4. Edge-case matrix

| Scenario | Expected | Actual |
|----------|----------|--------|
| Empty template name on save | Reject | ✅ Validation |
| Zero questions on save | Reject | ✅ `min:1` + normalization |
| Neither case nor session selected | Reject | ✅ Custom rule |
| Edit system template | Blocked | ✅ Disabled edit + 403 on direct URL |
| View another therapist's custom template | 404 | ✅ `findVisibleToTherapist()` |
| Delete system template from list | Impossible | ✅ Uses hide, not delete |
| Deactivate used custom template | Soft deactivate | ✅ Answers preserved |
| Delete used custom template | Deactivate, not delete | ✅ |
| Mutate answered field label | Reject | ✅ `assertNoAnsweredFieldMutations` |
| Remove answered field | Archive, keep answers | ✅ |
| Remove unanswered field | Hard delete | ✅ |
| Assign inactive custom template | Blocked in picker | ✅ Service checks `is_active` |
| Assign hidden system template via picker | Not listed | ✅ |
| Assign hidden system template via crafted ID | Should block | ❌ Not checked in service |
| Assign another therapist's custom via crafted ID | Should block | ❌ Not checked in service |
| Assign same template twice to one case | Two entries | ✅ By design |
| Fill on closed case | Read-only / blocked | ✅ `assertCaseOpenForMutation` |
| Reactivate deactivated custom | Works from list/details | ✅ |
| Template with 0 questions in list | Warning shown | ✅ |
| Invalid encrypted `template_id` | 404 / error | ✅ Decrypt + visibility |
| Grid field in builder | Rejected | ✅ |
| Grid field in system template preview | Renders | ✅ |
| Subscription hard-lock → list | Denied | ✅ |
| Subscription hard-lock → builder/details | Should deny | ❌ Still accessible |

---

## 5. Architecture notes (positive)

- Clear DDD layering: Actions → Services → Repositories
- Answer integrity: answered fields archived, not silently mutated
- System vs custom semantics consistent between list and details
- Encrypted IDs in URLs (`EncryptedId::encode`)
- Audit logging on template update/delete/activate/hide (`IAuditLogService`)
- Native preview on details page (no CDN SurveyJS dependency)
- Search follows project **B2** filter pattern (in-memory Alpine on Livewire collection)
- Field locking message shows real case usage count when available
- `previewUrlFor()` consolidated to details URL (separate Preview page removed)

---

## 6. Test coverage inventory

Tests were **not executed** during this audit (environment: `could not find driver` for PostgreSQL). Coverage is inferred from test file inventory.

| File | Approx. tests | Focus |
|------|---------------|-------|
| `tests/Feature/Filament/Physio/TemplatesListPageTest.php` | 7 | List, actions, system/custom |
| `tests/Feature/Filament/Physio/TemplatesBuilderPageTest.php` | 32 | CRUD, validation, locking, preview, designer |
| `tests/Feature/Filament/Physio/TemplateDetailsPageTest.php` | 8 | Overview, toggle, delete |
| `tests/Feature/Filament/Physio/PreviewTemplatePageTest.php` | 3 | Grid preview, system, draft |
| `tests/Feature/Filament/Physio/CaseTemplateFillTest.php` | 15+ | Assign, fill, validation |
| `tests/Feature/Filament/Physio/SessionTemplateFillTest.php` | 5+ | Session context |
| `tests/Feature/Filament/Physio/PhysicalExamTemplatesFlowTest.php` | — | System ROM templates |
| `tests/Unit/Domains/Templates/Services/FormEntryAssignmentTest.php` | 10+ | Domain assignment rules |
| `tests/Unit/Domains/Templates/Repositories/TemplateRepositoryTest.php` | 7 | Visibility, hidden system |
| `tests/Unit/Domains/Templates/Actions/CreateCustomTemplateActionTest.php` | — | Action layer |

**Gaps to add:**

- Cross-therapist custom template assignment attempt
- Hidden system template assignment via crafted ID
- Subscription lock on `EditTemplate` / `TemplateDetails`

**Suggested verification command (Docker):**

```bash
docker compose exec -T app php artisan test --filter='TemplatesList|TemplatesBuilder|TemplateDetails|PreviewTemplate|CaseTemplateFill|SessionTemplateFill|FormEntryAssignment'
```

---

## 7. Recommended fixes (priority order)

| Priority | Item | Effort |
|----------|------|--------|
| P0 | Harden assignment — `findVisibleToTherapist()` + `isActiveForTherapist()` in `FormEntryService` | Small |
| P1 | Add `RequiresActiveTherapistSubscription` to `EditTemplate` and `TemplateDetails` | Small |
| P2 | Wire list card metadata (badges, owner, status) or remove dead helpers | Medium |
| P3 | Wire or remove `storeDraftInSession()` draft preview path | Small |
| P3 | Remove or restore `toggleCaseUsageActive` UI | Small |
| P4 | Wrap Livewire actions in try/catch with user-facing notifications | Small |

---

## 8. Related docs

| Doc | Relevance |
|-----|-----------|
| `docs/[12] najdi/audits/task-templates-badge-separation-implementation.md` | List card badge UI (partially implemented) |
| `docs/[12] najdi/audits/task-8-templates-ui-bugs-recon.md` | Historical UI bug recon |
| `docs/[12] najdi/audits/task-template-fillout-modal-recon.md` | Fill modal pattern |
| `docs/[08] Sweid/filters/[01] filters_inventory_by_pattern.md` | B2 search pattern on list |
| `docs/[07] Project_flow/[7.1] Physio Flow/physio_panel_testing_checklist.md` | Broader physio QA |

---

## 9. Sign-off

| Role | Assessment |
|------|------------|
| **Feature completeness** | Ready for normal therapist workflows |
| **Data integrity** | Strong (field locking, archiving) |
| **Security** | Needs assignment hardening |
| **Subscription gating** | Needs sub-page alignment |
| **UI polish** | List metadata incomplete |

**Overall:** Ship-ready for internal/beta use after P0–P1 fixes. P2+ are polish and cleanup.
