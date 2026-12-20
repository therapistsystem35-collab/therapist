# Templates: backend follow-ups

Branch `work/from-play`, 2026-11-21. These items came up during the Templates React parity port. The backend is frozen for that port, so none of them was changed. Each item gives the file, the line and the smallest fix.

## 1. English text built into the SurveyJS schema

The server builds these strings in English. The React fill form and the editor's Patient view show them as sent, so they stay English in Arabic mode.

| Text | File and line | Smallest fix |
|---|---|---|
| Section eyebrow "Section" | `app/Domains/Templates/Support/SurveyJsTemplateMapper.php:479` (literal inside the `sprintf` HTML) | Replace the literal with `e(__('physio.template_fill.section'))` and add that key to `resources/lang-parts/{en,ar}/physio/templates.php`. |
| Boolean choices "Yes" / "No" | `app/Domains/Templates/Support/SurveyJsTemplateMapper.php:511-512` | Use `__('kit.form_builder.yes')` and `__('kit.form_builder.no')`. Both keys already exist with Arabic values. |
| Fallback labels "Untitled question" / "Untitled section" | `app/Domains/Templates/Support/SurveyJsTemplateMapper.php:236` | Use `__('physio.template_fill.untitled_question')` and `__('physio.template_fill.untitled_section')`, and add both keys. |

The schema is built per request, so `__()` uses the request locale. That locale is the `tl_locale` cookie on `/api`. As other endpoints already do, the request must go through Sanctum's stateful pipeline with a Referer for the cookie to decrypt.

## 2. Lock note has no entry count

Production shows "{N} existing patient entries reference some of these questions…", using `FormEntryService::countCaseUsagesForTemplate()` (`app/Domains/Templates/Services/FormEntryService.php:532-535`). The React editor's payload has no count, so React shows production's count-free variant: "Existing filled patient entries reference some of these questions…".

- File: `app/Domains/Templates/Presenters/TemplateEditorPresenter.php:57`, next to `locked_field_ids`.
- Smallest fix: add `'locked_entry_count' => $template !== null && $lockedIds !== [] ? $this->formEntries->countCaseUsagesForTemplate((int) $template->id, $therapistId) : 0`. This needs `FormEntryService` and the therapist id passed into the presenter. Add the field to `TemplateEditorResource`.
- React would then pick the singular, plural or count-free copy, as production does in `ManagesTemplateDesignerFields.php:39-56` on `main`.

## 3. Assignable list offers templates that cannot be assigned

The case and session "Assign template" pickers list templates from `TemplateService::listAssignableToTherapist()`. That list checks only the `is_active` column and the context.

- File: `app/Domains/Templates/Services/TemplateService.php:60-66`.
- Effect:
  - **Draft** custom templates are offered, and **system templates the therapist has hidden** are offered too.
  - Picking either returns 422: "Draft templates cannot be assigned. Publish the template first." (from `FormEntryService::resolveAssignableTemplate`, `app/Domains/Templates/Services/FormEntryService.php:720-737`). A hidden system template returns 404 or 422 instead.
- The payloads only carry `id` and `name`, so the React picker cannot filter these itself (`app/Http/Resources/Physio/Cases/CaseDetailResource.php:121`, `app/Http/Resources/Physio/Cases/CaseSessionResource.php:85`).
- Smallest fix: in the filter at `:63`, replace `$template->isActive()` with `$this->isActiveForTherapist($template, $therapistId)` (`:304-312`, which also checks the hide state). Also add `&& $template->status === TemplatePublicationStatus::Published`.

## 4. Extra: labels and options are measured in bytes

This is not one of the three items you asked for. I'm listing it because it shows up as soon as the page is used in Arabic.

- Files: `app/Domains/Templates/Services/TemplateService.php:528` (question label) and `:559` (option). Both use `strlen()`, which counts bytes.
- Effect: Arabic text is 2 bytes per letter, so a label over about 127 Arabic letters is rejected with "may not be greater than 255 characters". The answer validator uses `mb_strlen()` (`app/Domains/Templates/Support/TemplateAnswerValidator.php:297`).
- Smallest fix: change both calls to `mb_strlen()`.
