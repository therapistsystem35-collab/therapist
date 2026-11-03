# Physio templates — locked decisions and implementation plan

Locked: 2026-10-08.

This is the product lock for the physio template library (list, builder, case fill, responses). Implementation follows this file. The Responses tab follows the information architecture in `docs/[09] Sweid/google-form-response.md`, with the load rule in section 4 below.

## 1. What exists today

There is no draft and no publish. **Save template** writes a custom template and it is assignable immediately (`templates.is_active` defaults on).

Two owners:

| Kind | Who edits the form | Physio library action |
|---|---|---|
| System (clinic) | Admin only | Hide or show. No edit, no delete. |
| Custom | Owning therapist | Edit, deactivate, or hard-delete. |

A **section** in the builder (`TemplateFieldType::Section`) is one info row in a single flat question list. It does not own the questions under it. Grid questions are seed-only and are not in the builder menu.

Assignment creates a `FormEntry` (`filled_at` null). The first saved answer stamps `filled_at`. Answers can be overwritten. There is no Submit. The patient panel does not fill templates. The therapist fills from the case workspace (case assignment and the session block on that case).

After any answer exists on a question, the server locks that question's label, type, required flag, and options. The therapist can still add questions, reorder, and remove a question. Removal of an answered question sets `archived_at`. Archived questions are then dropped by `FormEntryService::activeFields()`, so they disappear from the case fill modal and from the responses helpers. `saveAnswer()` also rejects an archived field.

Hard-delete of the whole template is blocked while any `FormAnswer` exists. The library then offers **Deactivate** (`templates.is_active = false`), which hides it from new assignment and leaves entries in place.

Removing an assignment sets `form_entries.is_active = false`. The answers stay, so the question stays locked.

The template details page has **Questions** and **Responses** tabs. Responses is rendered disabled (`responsesTabEnabled()` returns false) with the title "Responses are not available yet". The panel partial and `ManagesTemplateResponses` already exist and are unused.

## 2. Vocabulary

The word "section" in the decision conversation means a **question**. The builder info row stays a separate, non-answerable block. There is no grouping: every question and every info block sits in one flat list.

| Term | Meaning |
|---|---|
| Draft | Custom template that is saved and not assignable. |
| Published | Custom template that can be assigned. |
| Question | An answerable field. This is what "section" meant in the decisions. |
| Info block | The existing section-header field. Display only. Not a group. |
| Deactivate question | Hide that question from new fills. Do not delete it. |
| Filled question | A question that still has at least one `FormAnswer` on any entry. |
| Response | One assignment (`FormEntry`) and its answers for one patient on one case or session. |

## 3. Locked decisions

### 3.1 Draft and publish

- A new custom template can be saved as a **draft**.
- A draft is editable without restriction (no answers can exist) and cannot be assigned.
- **Publish** makes it assignable. Publish does not freeze the form.
- Questions freeze only when they still have answers, as in section 3.2.
- A published template with no remaining answers can return to draft.
- A published template that still has any answer cannot return to draft. Stop new use with template **Deactivate** (already on the library). Existing responses stay.
- Templates that already exist when this ships are **published**. They are live in clinics today.
- System templates stay published and read-only for the physio. They do not get a draft.

Title, description, and case/session flags stay editable after publish. Changing case/session does not rewrite existing assignments. It only changes where new assignments are offered.

### 3.2 Questions after someone has answered

A question that still has at least one answer:

- Cannot change label, type, required, options, or scale/grid config.
- Cannot be deleted.
- Can be **deactivated**. Deactivated questions do not appear on new fills.
- Can be reordered.

A question with no remaining answers, including one that used to have answers:

- Can be edited freely.
- Can be deleted.
- Can be deactivated and activated again.

The therapist can add new questions and new info blocks on a published template at any time. New questions can be edited and deleted until they have an answer.

Info blocks never have answers, so they stay editable and deletable. Deactivating an info block only hides it from fills that happen after that.

### 3.3 Where a deactivated question still shows

Deactivate is not a wipe.

If patient A answered question 1, then question 1 is deactivated:

- Patient A's response still shows question 1 and the answer, read-only.
- Opening that same fill on the case details page still shows question 1, read-only.
- A new assignment of the same template does not show question 1.
- An older entry that never answered question 1 does not show it after deactivation.

This rule applies to every viewer of a fill: the case fill modal, the session block on the case, and the Responses tab. Any later export or print of a fill uses the same rule.

### 3.4 Answers are read-only, and a fill can be deleted

On a fill the therapist already saved:

- Each answered question is read-only. The answer is not edited in place.
- Unanswered active questions on that same entry can still be filled.
- The therapist can delete one answer (example: clear question 2 on patient A's response).
- The therapist can delete the whole response.

Deleting an answer removes that `FormAnswer`. If no answer remains for that question on any response, the question unlocks and can be edited or deleted. If another patient still has an answer, the question stays locked.

Deleting a response removes that entry and its answers, then the same unlock check runs.

Template hard-delete stays blocked while any answer remains. Delete the responses first; once none remain, hard-delete works as it does today. Deactivate remains the way to hide a template that still has history.

### 3.5 Repeat assignment

The same template may be assigned more than once on the same case or session.

The template has a therapist-controlled boolean, default **on** (repeats allowed, which matches today). When it is off, a second assignment is refused while that case or session already has an active entry for that template. After the response is deleted, assignment is allowed again.

### 3.6 Who fills

The therapist fills templates on the case details page, including the session block that already lives there. The patient panel does not fill templates.

### 3.7 Responses tab

Responses is the other tab on the template details page, next to Questions. It is for published templates that can have entries. Drafts have an empty state and no submissions.

Follow `google-form-response.md`: three views of the same data, not a table dump.

| Tab | Question it answers |
|---|---|
| Overview | What is happening across the whole form? |
| Questions | What did everyone answer to this question? |
| Submissions | What did this patient submit? |

Submissions is one page per response. Previous / next (and "N of M") moves between responses. That response's answers load when the page is opened, not all patients up front. Deactivated questions that have an answer on that response are included, read-only, in the original order, with info blocks that were part of the form at fill time when they are still needed to read the form. Questions with no answer on that response and deactivated questions this patient never answered are omitted.

Overview and Questions aggregate stored answers, including answers on questions that are now deactivated. They do not load every submission body into the page.

Visual language stays the physio template builder (existing type, spacing, tabs, empty states, Heroicons, Chart.js only where a distribution needs a chart). No new visual system.

## 4. Current behavior versus the lock

| Topic | Today | Lock |
|---|---|---|
| Save | Live immediately | Draft, then Publish |
| Filled question definition | Content locked; delete archives | Content locked; deactivate only; delete forbidden |
| Archived / deactivated question on an old fill | Hidden (`activeFields` drops `archived_at`) | Shown read-only wherever that fill is opened |
| Answer on the case fill | Can be overwritten | Read-only. Delete the answer or the response to clear it |
| Remove assignment | Soft-hide; answers remain; question stays locked | Delete the response and its answers; question unlocks if nothing remains |
| Info block | Flat section row | Same. Not a group. Always editable |
| Repeat assign | Not blocked | Allowed unless the template boolean is off |
| Responses tab | Disabled | Overview, Questions, Submissions. One response loaded per page |
| Patient fill | None | Stays none |

`archived_at` can remain the storage for "deactivated question". The change is who still displays that field: any viewer of an entry that has an answer for it. Do not add a second hide flag.

## 5. Implementation plan

One vertical slice per phase. Domain rules land in Actions / `TemplateService` / `FormEntryService` before the page grows. Pages stay validate, authorize, DTO, Action.

### Phase 1 — Draft and publish ✅

- ✅ Add a template status (`draft` / `published`). Backfill existing rows to `published`.
- ✅ Builder: **Save draft** and **Publish**. Publish validates the same field rules as save today.
- ✅ Assignment (`assignToCase`, `assignToSession`) rejects drafts.
- ✅ Library shows status. Drafts are not offered in the assign picker.
- ✅ Unpublish only when the template has no remaining answers. Otherwise the action is the existing deactivate.
- ✅ Tests: draft cannot be assigned; publish can; unpublish blocked while an answer exists; existing templates read as published.

### Phase 2 — Question lock, deactivate, and unlock ✅

- ✅ Builder, per question: edit and delete only while that question has zero answers. Otherwise show **Deactivate** / **Activate**. Info blocks keep edit and delete.
- ✅ Add question stays available on published templates.
- ✅ Stop using "delete" for answered questions. Deactivate sets `archived_at` and leaves the row.
- ✅ `answeredFieldIds` / the content lock count **remaining** answers only (already true if rows are deleted).
- ✅ New assignment and the fill form's editable set skip deactivated questions.
- ✅ Shared field-visibility query for "fields to show on this entry": active questions, plus deactivated questions that have an answer on this entry. Case fill, session fill, and Responses all use it.
- ✅ Those historical questions render read-only. `saveAnswer()` rejects a field that already has an answer on that entry, and rejects a deactivated field that has no answer on that entry.
- ✅ Tests: deactivate hides from a new assignment; old entry still shows the answer read-only; last answer deleted unlocks edit and delete; a second patient's answer keeps the lock.

### Phase 3 — Delete an answer and delete a response ✅

- ✅ Case fill: read-only answered fields, with an explicit delete for one answer and for the whole response. Pattern A confirm. No in-place edit of a saved answer.
- ✅ Delete answer and delete response go through the domain, remove the answer rows, and are audited.
- ✅ Library "remove assignment" on a filled entry becomes this delete (answers gone), not `is_active = false` leaving answers behind. Unfilled assignments can still be removed the same way.
- ✅ Repeat-assignment boolean on the template, default on. Enforce it in both assign methods.
- ✅ Tests: delete question 2's answer while 1 and 3 remain; question 2 unlocks only when no other entry still has it; repeat flag off blocks a second active assignment and allows one after delete.

### Phase 4 — Responses tab ✅

Reference: `docs/[09] Sweid/google-form-response.md`.

- ✅ Enable the existing Responses tab on the template details page.
- ✅ **Submissions first.** Paginate the entry list on the server. Opening a page loads that one entry's answers. Previous / next and "N of M". Read-only question/answer layout in template order, including deactivated questions this entry answered. Empty, loading, and missing-entry states.
- ✅ **Overview.** Counts and one card per question, type-aware (distribution for select, checkboxes, scale, number; latest text list for short text and paragraph). Include deactivated questions that still have answers.
- ✅ **Questions.** One question at a time across submissions, with server pagination for text lists. Same type-aware rendering. Do not hydrate every submission to render one question.
- ✅ Search on Submissions (patient name). Sort newest first.
- ✅ Mobile: list, then detail. Do not compress the desktop split.
- ✅ Tests: tab hidden or empty on drafts; submissions page does not eager-load every entry's answers; a deactivated answered question appears on that patient's page and on Overview.

### Phase 5 — Close the loop ✅

- ✅ Physio template feature tests that were skipped during the hold stay on and cover the new rules.
- ✅ Case fill and Responses share one visibility helper (Phase 2). Add a guard or feature test so a new viewer cannot call `activeFields()` and drop answered deactivated questions.
- ✅ Browser pass on the builder, case fill, and Responses tab: draft, publish, fill, deactivate question, open old fill, delete one answer, delete response, submissions pager.

## 6. Out of scope

- Patient-panel filling.
- Grouping questions under sections.
- Editing a saved answer in place.
- Versioned copies of the form.
- Turning Grid into a builder type.
- Changing system-template authorship (admin still owns those forms).
