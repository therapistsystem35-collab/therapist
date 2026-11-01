# Physio exercises and templates

Clinical library + template designer. Exercise library uses plain integer ids; template designer links use EncryptedId `template_id`.

### Feature: Physio exercises

#### Purpose

Therapist-owned + default-library catalog: filter, pin, activate/deactivate, create/edit custom exercises.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard/exercises` |
| Nav | Clinical · **Exercises** · sort 40 |
| Trait | `RequiresActiveTherapistSubscription` |
| IDs | Plain integer (no EncryptedId) |

#### UI structure

Header **New exercise**; overflow **Manage library** → Settings `?section=exercises`. Alpine B1 filters → `physio.api.exercises`. Pattern A create/edit. Selection toolbar Activate/Deactivate.

#### User operations

##### List / create / edit / pin / visibility

- Filters: All / My exercises / Default library; Body area, Muscle, Difficulty, Status, Sort; **Clear all**; **Load more**.
- **New exercise** → Pattern A **Create exercise** · **Create exercise** / **Saving…**. Fields: Name*, Description, Target muscle, Equipment, Body area, Difficulty, Instructions, Video URL, Attachments (max 5 × 20 MB), Status.
- Validation `ExerciseFormRules::physioPayloadRules`: name required max 255 → “Exercise name is required.”; instructions max 65000; video `ExerciseVideoUrl`; catalog `Rule::in`; `is_active` required → “Please choose exercise status.”; docs mimes + max 20480.
- `CreateExerciseAction` → `{name} was saved to your library.` Rate 30/60.
- Edit own only → `UpdateExerciseAction` → `{name} was saved.` Default library cannot update.
- Pin max 15 → “You can pin at most 15 exercises.” `PinExerciseAction` / `UnpinExerciseAction`.
- Visibility: `SetExerciseVisibilityAction` / ForMany / ForFilter → `{n} exercise(s) activated/deactivated.`

#### States

Default status filter active; filtered empty **No exercises found** vs true-empty create copy.

#### Related features

Exercise details; Settings exercises tab; session add exercise.

#### Code references

- `Exercises.php`, `ManagesPhysioExerciseCreateForm`, `ExerciseFormRules`, `physio-api/exercises`

---

### Feature: Physio exercise details

#### Purpose

Overview, gallery, session usage; edit/delete/upload for owned custom exercises.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard/exercises/details?exercise={plainInt}` |
| Nav | Hidden |
| Subscription trait | **Not** used — direct URL while locked **Unverified** |

#### UI structure

Eyebrow Exercise library; badges; **Edit** / **Delete**; overview; attachments; session usage Alpine API.

#### User operations

##### Edit / delete / attachments

- Edit Pattern A → `UpdateExerciseAction` → `{name} was saved.`
- Delete confirm **Delete exercise?** → `DeleteExerciseAction` → `{name} was removed from your library.` or session-linked block.
- Upload: mimes pdf/jpg/jpeg/png/webp max 20480 → **Attachment uploaded successfully.**
- Policy: view defaults only if active; update/delete only owned non-default.

#### States

`can_edit` / `can_delete`; max 5 attachments.

#### Related features

Physio exercises list.

#### Code references

- `ExerciseDetails.php`, session-usage JSON controller

---

### Feature: Physio templates

#### Purpose

System + custom clinical forms library; activate/deactivate/hide; hard-delete unused custom; open designer.

#### Access and navigation

| Item | Value |
|---|---|
| List | `/physio-dashboard/templates` · Clinical sort 50 · subscription trait |
| Designer | `/physio-dashboard/templates/create` (+ EncryptedId `template_id`) · nav hidden |
| Hold | `TemplateManagementHold::active()` currently **false** |

#### UI structure

List: search (Alpine B2), **Create template**, cards System/Custom Active/Inactive Draft/Published. Designer: SurveyJS-style builder; hides sidebar/mobile nav via CSS while sidebar stays in DOM.

#### User operations

##### List actions

| Context | Menu | Confirm | Result |
|---|---|---|---|
| Inactive | **Activate** | **Activate template?** | **Template activated.** |
| System active | **Deactivate** | **Deactivate template?** | **Template deactivated.** (hide for therapist) |
| Custom, no answers | **Delete** | **Delete template?** | **Template deleted.** |
| Custom, has answers | **Deactivate** | **Deactivate template?** | **Template deactivated.** |

Edit disabled: “Shared templates are managed by the clinic…” / “You can only edit custom templates you created.” Delete with answers: “This template cannot be deleted because it has filled clinical answers. Deactivate it instead.”

##### Designer (create / edit)

- URL `/physio-dashboard/templates/create` ± `?template_id={EncryptedId}`. Trait `RequiresActiveTherapistSubscription`. System templates → preview/responses only (“This is a system template…”).
- Chrome: **Back to templates**; Draft/Published badge; **Patient view** toggle. Saves: **Save draft** / **Return to draft** / **Save changes** / **Publish**. Tabs when editing: **Questions** · **Responses** · **Deactivated**.
- Metadata: name (placeholder **Untitled template**); **Form description**; **Applies to** Case/Session; **Allow repeat assignment**. Field types: Short answer, Number, Paragraph, Dropdown, Yes / No, Date, Checkboxes, Linear scale, Section. **Add question** / **Add section**.
- Preview Pattern A: **Preview template** · **Complete** / **Checking…** · **Close** → “Preview looks valid.”
- Page `validate()`: `newTemplate_name` required max 255 → “Template name is required.”; desc max 5000; appliesTo “Select at least one template context.”; fields min:1 → “Add at least one field.”; field type via `TemplateFieldType::validationInRule()`; publication `draft|published`.
- Domain: cannot return to draft with answers → “This template has filled answers, so it cannot return to draft. Deactivate it instead.”; answered fields locked.
- Processing: `TemplateService::createCustomTemplate` / `updateCustomTemplate`. Toasts: **Draft saved.** / **Template published.** / **Changes saved.** / **Template returned to draft.** After create, history URL gains EncryptedId.
- Responses: `TemplateResponseService` overview/questions/submissions; search max 80. Exact empty copy partially **Unverified**.

#### States

Empty **No templates yet** / filtered **No templates match your search**. Designer `questionsReadOnly`; Return to draft disabled when published + has answers.

#### Related features

Case/session assigned templates; admin templates.

#### Code references

- `TemplatesList.php`, `EditTemplate.php`, `ManagesTemplateDesignerFields`, `ManagesTemplateSurveyPreview`, `ManagesTemplateResponses`, `TemplateService`
