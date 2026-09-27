# Phase 22 Report — Templates: Assigned Templates + EditTemplate

**Date:** 2026-09-13  
**Reference:** `docs/[01] Checkpoints/filament pages/[01] phased-fat-pages-plan.md` (§ Phase 22)

---

## 1. Executive Summary

Phase 22 thinned the two Phase-22 fat-page targets by moving assign/fill/builder orchestration into `FormEntryService` / `TemplateService` and splitting presentation Concerns.

| Target | Before | After | Notes |
|--------|--------|-------|-------|
| `ManagesAssignedTemplates.php` | ~757 | **225** | Assign / unassign / list only |
| `EditTemplate.php` | ~740 | **423** | Persist + locked-field wiring; UI Concerns extracted |

Both targets are under the &lt; 450 LOC exit threshold.

---

## 2. Component Architecture

### Assigned templates (case + session)

| Artifact | Responsibility |
|---|---|
| `ManagesAssignedTemplates` | Picker, assign, unassign, entry display labels; authorize then `FormEntryService` |
| `ManagesTemplateFillModal` | Fill/preview modal state, SurveyJS staging, save queue → `FormEntryService::saveAnswer` |
| Hosts | `PatientCaseDetail`, `CaseSessionPanel` (both traits) |

### Edit template

| Artifact | Responsibility |
|---|---|
| `EditTemplate` | Mount/authorize, create/update Actions, rules, discard, locked-field ids |
| `ManagesTemplateDesignerFields` | In-memory field-row chrome + locked messaging |
| `ManagesTemplateSurveyPreview` | Preview SurveyJS open/validate/close |
| `TemplateService` | Builder field rows, preview answer validation |

### Domain helpers added

**`FormEntryService`:** `findOwnedActiveAssignmentForContext`, `activeFields` / `answerableFields`, `decodedFillAnswers`, `serializeFillAnswerValue`, `draftFieldArrays`, `entryDisplayName` / `entryStatusLabel` / `entryPreviewText`.

**`TemplateService`:** `emptyBuilderFieldRow`, `builderFieldRowFromModel`, `builderFieldRowsFromTemplate`, `validatePreviewSurveyAnswers`.

No new domain rules were added on Pages/Concerns; authorize stays on the Livewire host before Service calls.

---

## 3. Test Verification

| Suite | Result |
|---|---|
| Feature: Case/Session template fill, TemplatesBuilder, PhysicalExam, Preview | **Not run** — local env has no Docker Postgres / `pdo_pgsql` (`could not find driver`) |
| `FormEntryAnswerSaveQueueTest` | 2 passed (DB-free) |

**Re-run when Postgres is available:**

```bash
./vendor/bin/pest \
  tests/Feature/Filament/Physio/CaseTemplateFillTest.php \
  tests/Feature/Filament/Physio/SessionTemplateFillTest.php \
  tests/Feature/Filament/Physio/TemplatesBuilderPageTest.php \
  tests/Feature/Filament/Physio/CaseDocumentsAndTemplatesPagesTest.php \
  tests/Feature/Filament/Physio/PhysicalExamTemplatesFlowTest.php \
  tests/Feature/Filament/Physio/PreviewTemplatePageTest.php
```

---

## 4. LOC Tracking Summary

| Metric | Pre-22 | Phase 22 Result | Net Δ |
|---|---|---|---|
| `ManagesAssignedTemplates.php` | ~757 | **225** | **−~532** |
| `EditTemplate.php` | ~740 | **423** | **−~317** |

Exit criteria for LOC and “no new domain rules in Page/Concern” are fulfilled. Feature smoke remains pending environment.

---

## 5. Deviations

1. **No nested Livewire island for the assignment list** — hosts already own Alpine modals and Pest drives parent methods (`assignSelectedTemplate`, `saveFillTemplateAnswers`). Split into two Concerns preserves the test surface without a Pest bridge.
2. **Create/Update custom template Actions retained** — they still apply `NameCasing` (not pure pass-throughs); Finding 10 already folded true pass-throughs.
3. **Feature smoke unchecked in plan** until Postgres is available in the runner.
