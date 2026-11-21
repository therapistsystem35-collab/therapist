# Templates page: React parity recon

Branch `work/from-play`. Written 2026-11-21. Read only: no code was changed.

Production source: `origin/main` at `7ed32dccd` (2026-11-16, "Merge branch 'dev'"). It was extracted with `git archive` into a scratch folder and never checked out. Local `main` is older (`be1e0274c`, 2026-11-10), so it was not used. Paths marked `main:` are production. Unmarked paths are this branch.

Nothing was run in a browser. Values come from reading source and CSS. Rendered sizes marked "derived" were worked out from the cascade, not measured.

---

## 0. Headline findings

1. **The React page already exists, and React is far ahead of what this prompt assumes.** This branch has no Filament panel provider. Every `/physio-dashboard/*` URL is served by the SPA (`routes/panels.php:72-106`). React already has:
   - the Templates list: `resources/js/spa/pages/shared/templates/TemplatesPage.tsx`, shared with admin;
   - the editor: `resources/js/spa/pages/physio/TemplateEditorPage.tsx` with `components/common/canvas/form-builder/*`;
   - the responses panel;
   - assign and fill on the case and session pages.

   Phase 2 is therefore a **parity pass on existing React code**, not a new build.
2. **Production has far less than the prompt lists.** The production list has:
   - no tabs or admin/custom split, no filters, no sort, no pagination;
   - no field count, no dates, no counts anywhere;
   - no duplicate-template action and no reachable preview.

   Under hard rule 7, none of these get added.
3. **The real page is `TemplatesList` at `/physio-dashboard/templates`.**
   - `/physio-dashboard/patient-templates` does not exist on `main` or on this branch. It appears only in a docs note: `main:docs/[03] Skills/[01] ui report.md`.
   - `TemplatesList` has **no** dummy or prototype catalog. Its data comes from the database through `TemplateRepository::listVisibleToTherapist`.
   - The `TemplateManagementHold` flag returns `false`, so the page is live (`main:app/Filament/Physio/Templates/TemplateManagementHold.php:13-16`).
4. **Production saves only through Livewire.**
   - `EditTemplate::saveTemplate($fields, $publication)` is a Livewire action with no HTTP endpoint behind it (`main:app/Filament/Physio/Templates/EditTemplate.php:194-264`).
   - The list actions are Livewire methods too (`TemplatesList::performTemplateAction`).
   - This does **not** block the plan. This branch already has HTTP endpoints that call the same `TemplateService` methods (§9), and every production feature is covered by them.
5. **The React editor is a redesign, not a copy.**
   - React has: tabs Questions / Preview / Settings / Responses, a Settings tab with switches, a PageHeader, and inline archived cards.
   - Production has: a sticky toolbar with a back link, a status badge, a save-status pill and a Patient view toggle; tabs Questions / Responses / Deactivated; settings in a disclosure inside the title card, using pill toggles; a floating add bar; type chips in the empty state; and a docked footer with Cancel.
   - Matching production means restructuring the editor chrome. The field rows and their payload are already compatible.
6. **Production has no translations at all.**
   - The `main` list and editor blades contain zero `__()` calls (verified by grep). All copy is literal English.
   - On this branch, the Arabic values for `physio.templates.*`, `physio.template_editor_page.*` and `admin.templates.*` are **English copied into the ar files**.
   - `template_responses`, `practice_toasts` and `kit.form_builder` are properly Arabic.
7. **Lang file location conflicts with hard rule 2.**
   - `lang/en/physio.php` and `lang/ar/physio.php` only load part files (`lang/en/physio.php:8-21`).
   - The template strings live in `resources/lang-parts/{en,ar}/physio/templates.php`.
   - The admin and kit strings live in `lang/{en,ar}/admin.php` and `lang/{en,ar}/kit.php`.
   - Finishing Arabic needs at least the two `templates.php` part files. See open question Q1.

---

## 1. Templates area on `main`: files and reachability

| Kind | Path (`main:`) | Role |
|---|---|---|
| Page | `app/Filament/Physio/Pages/TemplatesList.php` (365 lines) | List. Slug `templates`, nav label "Templates", icon `heroicon-o-rectangle-stack`, group Clinical, sort 50 (`:29-37`). Active pattern `filament.physio.pages.templates*` (`:46-49`). |
| Page | `app/Filament/Physio/Templates/EditTemplate.php` (633 lines) | Create and edit, both at slug `templates/create` (`:47`); edit adds `?template_id=<encrypted>`. Not in nav (`:49`). |
| Concerns | `app/Filament/Physio/Templates/Concerns/ManagesTemplateDesignerFields.php`, `ManagesTemplateResponses.php`, `ManagesTemplateSurveyPreview.php` | Lock note, Responses tab, preview, which is unreachable (see §3). |
| Flag | `app/Filament/Physio/Templates/TemplateManagementHold.php` | Returns `false`. |
| View | `resources/views/filament/physio/pages/templates.blade.php` (251 lines) | List markup plus inline Alpine. |
| View | `resources/views/filament/physio/templates/edit-template.blade.php` (866 lines) | The whole editor. |
| Partials | `resources/views/filament/physio/templates/partials/template-survey-preview-modal.blade.php`, `template-responses-panel.blade.php`, `template-response-question-card.blade.php` | Preview modal (unreachable) and responses. `template-field-render.blade.php` and `rom-strength-fill-layout.blade.php` belong to the **case fill** modal, not to this page. |
| JS | `public/js/filament/physio/template-builder.js` (719 lines, Alpine draft), `template-questions-sortable.js` (pointer drag), `template-survey-preview.js`, `template-responses-charts.js` (Chart.js) | |
| CSS | `public/css/filament/Physio/Pages/templates.css` (4076 lines), `Physio/physio-pcd-components.css`, `form-modal.css`, `shared/empty-state.css`, `loading.css`, `Physio/physio-panel.css`, `Physio/theme-tokens.css`; on the editor also `Physio/Patient/template-fillout.css` and `Physio/Pages/surveyjs-physio.css` | Loaded through `PhysioStyleRegistry.php:132-139` and `@push` in the blades. |
| Admin, not in scope | `app/Filament/Admin/Pages/Templates.php` and its modals | Admin has a separate legacy SurveyJS designer. It shares only `TemplateService`, the enums and the mapper. |

Reachability:
- The sidebar Templates entry opens `TemplatesList` at `/physio-dashboard/templates`.
- The "Create template" button goes to `/physio-dashboard/templates/create`.
- Each card's "View" link goes to `/physio-dashboard/templates/create?template_id=…`.

Dead code on `main`, for information only:
- `TemplatesList::canEditTemplate()` and `editDisabledReason()` are never called by the blade.
- The `template-stat*`, `templates-header*` and `builder-layout*` CSS is never rendered.
- The editor defines breadcrumbs but never renders them.

---

## 2. Every control on the list (`main:…/pages/templates.blade.php`)

| Control | Production behaviour |
|---|---|
| Shell header | Normal physio header: Daily briefing, theme selector, account menu. Breadcrumb is a single unlinked "Templates". |
| H1 | "Templates" (`:50`). |
| Subtitle | "Build reusable patient intake and assessment forms." (`:51`). |
| Primary button | "Create template", plus icon, `pcd-btn pcd-btn--primary pcd-btn--section-edit` (`:68-71`). It sits in the **toolbar**, on the end side of the search, not in the header. |
| Search | `type=search`, placeholder "Search templates…", aria-label "Search templates", Alpine `x-model`. **Client-side, instant, no debounce.** Case-insensitive substring match on name or description (`:25-33, 58-65`). The query is not kept in the URL. |
| Tabs, source switch, filters, sort, page menu, pagination, counts | **None.** |
| Order | Fixed by the server: `is_default desc, applies_to_case desc, applies_to_session desc, name asc` (`main:app/Domains/Templates/Repositories/TemplateRepository.php:54-76`). No pagination. |
| Visible set | System templates that are active and not hidden by me, plus all of my custom templates, active or not. |
| Card | Article with: a 3px top accent bar; a 48px icon tile (chart-bar if session-only, else document-text); badges **System/Custom**, **Active/Inactive**, and **Draft/Published** for custom only; title, 2-line clamp, with `title=` tooltip; description, 2-line clamp, falling back to "No description provided." only when null. No dates, no field count. |
| Card actions, desktop | 1. Corner icon button, top end, showing the **contextual action**: trash for Delete, `arrow-path` for Activate, `archive-box` for Deactivate; danger style when Delete. 2. Full-width footer "View" button with an eye icon. |
| Card actions, ≤768px | The corner button is hidden. Below "View" sits a full-width **"More actions"** button that opens a menu with the single contextual action. |
| Contextual action | Inactive for me → "Activate". System → "Deactivate". Custom → "Delete" if no answers exist, else "Deactivate" (`TemplatesList.php:244-255`). There is always exactly one. |
| Confirm modal | One shared `x-confirm-modal`. Variant `alert` for Delete, `confirm` otherwise. Shows the name in bold, then the body. Cancel uses `tm-btn--cancel`; Confirm uses `tm-btn--danger` or `tm-btn--primary`, with busy label "Processing…". On failure the modal **stays open**, a toast shows the raw exception message, and nothing reloads. |
| Empty | `x-ui.empty-state`, document-text icon. Title "No templates yet", description "Create a reusable intake or assessment form to get started." **No button.** |
| No results | Magnifying-glass icon. Title "No templates match your search", description "Try a different name or clear the search field." **No clear button**; only the native clear on the search input. |
| Loading | **None.** The page is rendered on the server. |
| Error | **None.** |

Confirm copy (`TemplatesList.php:257-330`):

| Action | Heading | Body | Confirm |
|---|---|---|---|
| Activate | Activate template? | This template will appear again when assigning forms to patients. | Confirm |
| Deactivate, system | Deactivate template? | This shared template will stay in your library as inactive and will no longer appear when assigning forms to patients. Existing case entries are not affected. | Confirm |
| Deactivate, custom | Deactivate template? | Existing filled entries stay intact, but this template will no longer appear when assigning forms to patients. | Confirm |
| Delete | Delete template? | This action cannot be undone. The template has no filled entries yet, so it will be permanently deleted from your library. | Delete |

Toasts: "Template activated.", "Template deactivated.", "Template deleted.". On failure: the raw exception text, or "Template action could not be completed.".

---

## 3. Create and edit flow, field types (`main:…/edit-template.blade.php`, `template-builder.js`)

**Shell.** The editor is immersive: the sidebar, shell header and mobile nav are all hidden (`main:public/css/filament/Physio/laralcn-sidebar.css:1549-1579`). The page background is `#f8fafc` with a 72px grid.

**Toolbar** (sticky, top 0), left to right:
- "Back to templates" link, with no unsaved guard.
- Status badge: Draft or Published.
- Save-status pill: "Unsaved changes", "Saving…", "Saved" for 2.2s, or "Could not save".
- On the end side: "Patient view" switch, then the buttons.

**Buttons by state:**
- New template: "Save draft" (secondary) and "Publish" (primary).
- Existing draft: "Publish" only. Ctrl/Cmd+S is the only way to save a draft.
- Published: "Return to draft" (disabled once answered, with a tooltip) and "Save changes".
- Read only (system or not owned): no buttons.

**Tabs** (centred, animated underline):
- Questions.
- Responses, once saved.
- Deactivated, with a count chip; hidden when read only.

**Title card** (8px accent):
- Name input: placeholder "Untitled template", required, max 255, capitalised on blur, Latin only.
- Description textarea: placeholder "Form description", rows 2, max 5000, nullable; empty becomes null.
- "Settings" disclosure, closed by default. Inside: "Applies to" with pill toggles **Case** (default on) and **Session** (default off), and the pill **"Allow repeat assignment"** (default on). Error: "Select at least one template context."
- There is no category field.
- Read only: a static title, chips Case / Session / "System template", and the description only when it is not empty.

**Lock note.** Shown below the card when any question has answers. Copy: "{N} existing patient entries reference some of these questions, so their wording and type are locked to protect that data. You can still add new questions and reorder any question. A question that already has answers can be deactivated, not deleted." It has singular and unknown-count variants (`ManagesTemplateDesignerFields.php:39-56`).

**Field types** (`main:app/Domains/Templates/Enums/TemplateFieldType.php`):

| Stored | Builder label | Settings | Server validation (save) | Builder "patient view" | Fill (SurveyJS mapper) |
|---|---|---|---|---|---|
| text | Short answer | none | label required, ≤255 **bytes** | underline | `text`, maxLength 255 |
| number | Number | none | label | underline | `text` inputType number |
| textarea | Paragraph | none | label | long underline | `comment`, maxLength 5000 |
| select | Dropdown | options | 1–50 options, each ≤255 bytes, blanks dropped | disabled select "Choose…" | `dropdown` |
| boolean | Yes / No | none | label | radios Yes / No | `radiogroup` with '1' = Yes, '0' = No |
| date | Date | none | label | disabled date input | `text` inputType date |
| multiselect | Checkboxes | options | as select | disabled checkboxes | `checkbox` |
| scale | Linear scale | From, To, Step | min and max in −100..1000, step 1..100, max ≥ min | up to 11 ticks, then "Showing the first 11 points. Patients will still use {min}–{max}." | `rating`; dropdown display above 20 steps |
| section | Section (chips and add bar only) | none; required forced off | label | heading, hint "Section divider — patients see this as a heading." | `html` with eyebrow "Section" and an h3 |
| grid | not creatable; seed only | none | rejected on save | disabled grid | `matrixdropdown` |

New row defaults: type `text`, label `''`, required false, options `[]`, scale 0..10 step 1. Switching to a choice type with no options gives one blank option.

---

## 4. Builder behaviour on `main`

- **Add.**
  - The floating bar has "Add question" (inserts after the active card) and "Add section" (appends).
  - The empty state shows "No questions yet" / "Add a short answer, paragraph, or other question type to start building this template.". It has an "Add question" button and **type chips** in enum order, including Section. Chips append.
  - A new template starts with **no** rows. The Filament create state uses `fields []`, unlike this branch's API, which seeds one blank row.
- **Select.** Clicking a card makes it active, with a 0.35rem accent bar on the start side. Only the active card shows its footer.
- **Duplicate.** Footer icon button. Deep clone with `id null`, `archived false`, label + " (copy)". Hidden on locked questions.
- **Delete.** Footer icon button, with **no confirm and no undo**. Hidden on locked questions; a locked question shows "Deactivate" instead.
- **Deactivate and restore.** Deactivate archives the question and moves it to the **Deactivated** tab. That tab says "No deactivated questions" / "Questions you deactivate leave the form and show up here. Restore puts one back at the end of the form.". Restore appends the question to the end.
- **Required.** A checkbox labelled "Required" in the footer. Not shown on sections; disabled when locked.
- **Reorder.** **Pointer drag on the grip only.** There are no up/down buttons and no keyboard reorder on the physio page. Locked questions can still be reordered.
- **Options.**
  - Each row has a bullet (circle, or square for checkboxes), an input with placeholder "Option {n}", and a "Remove option" button. Remove is disabled when only one option remains.
  - "Add option" has no client-side cap.
  - Options cannot be reordered.
- **Limits.**
  - No limit on question count.
  - Name ≤255 characters; description ≤5000.
  - Label and option ≤255 **bytes**, on the server only. An Arabic label is rejected at about 127 characters.
  - At most 50 options per question.
- **Save errors.**
  - Errors for label, type and options show on the card.
  - **Scale errors are not shown.** The card only gets a red border.
  - Name and description errors show under their inputs.
  - The view scrolls to the first bad card.
  - A failed save shows a toast with the error text.
- **Unsaved changes.**
  - There is **no** `beforeunload` guard and no in-app guard.
  - The docked footer shows "You have unsaved edits on this page." with **Cancel** and the primary save button.
  - Cancel asks with `window.confirm("Discard unsaved edits to this template? Question order, wording, and details changes on this page will be lost.")`, reverts the changes and stays on the page.
- **Keyboard.** Ctrl/Cmd+S saves.
- **Preview.**
  - The SurveyJS preview modal exists in markup, but **nothing calls `openPreview()`**. I verified this with grep: the only reference is its definition at `template-builder.js:508`.
  - SurveyJS core is not loaded on the physio editor either.
  - The only preview in production is the inline **Patient view** switch.
- **Success toasts.** "Draft saved.", "Template published.", "Changes saved.", "Template returned to draft.".

---

## 5. Rules on `main`

- **System or admin templates** (`type=system` or `is_default`):
  - Read only in the editor. There is no copy-on-edit, no clone and no versioning.
  - A therapist can only **hide or unhide them for themselves** (`therapist_hidden_templates`). The card labels that action "Deactivate" or "Activate".
  - Only an admin can deactivate one globally.
- **Own custom templates:** the owner can edit, activate and deactivate them, and can hard delete one **only if no `form_answers` rows exist**.
- **Templates that are assigned but unanswered:**
  - They can be deleted. Their `form_entries.template_id` becomes NULL and the entry then shows "Deleted template".
  - The delete copy says "no filled entries", but the guard counts answers, not `filled_at`. **Copy as is; flagged, see Q9.**
- **Questions with answers:**
  - Label, type, required and options are locked, and the question cannot be deleted.
  - It can be reordered or deactivated.
  - The template cannot go back to draft: "This template has filled answers, so it cannot return to draft. Deactivate it instead."
- **Editing an assigned template:** unanswered changes flow into existing assignments. There is no snapshot.
- **Plan or subscription limit:** none. A subscription lock-out hides the nav item and blocks the page.

---

## 6. Measured values (`main` CSS)

File tags:
- **TPL** = `templates.css`
- **PANEL** = `physio-panel.css`
- **PCD** = `physio-pcd-components.css`
- **FM** = `form-modal.css`
- **EMP** = `shared/empty-state.css`

All paths are under `main:public/css/filament/`.

### 6.1 List

| Element | Property | Value | Source |
|---|---|---|---|
| Content gutter | padding-inline | 1rem; 1.25rem at ≥768px; 1.5rem at ≥1280px; 1rem at ≤640px | PANEL:38, 232-242, 414-419 |
| Content gutter | padding-block | 0.75rem top, 1rem bottom | laralcn-sidebar.css:939-947 |
| Page | background / text | `#f8fafc` / `#0f172a`; dark `#0b1326` / `#f8fafc` | TPL:16-22, 796 |
| Header | layout | column, gap .45rem, margin-bottom 1rem; at ≥768px a row aligned to flex-end with space-between | PANEL:129-172 |
| H1 | font | 28px / 700, letter-spacing −0.03em, line-height 1.25, `#0f172a` | PANEL:175-196 |
| Subtitle | font | .93rem (14.88px), line-height 1.5, `#6b7280` (dark `#94a3b8`), margin-top .35rem, max-width 70ch | PANEL:198-216 |
| Toolbar | box | padding 14px 16px, radius 18px, bg `#fff`, border 1px `#e5e7eb`, shadow `0 10px 28px rgba(15,23,42,.04)`, flex wrap, space-between, gap 1rem | TPL:338-353 |
| Search | width | `min(100%, 420px)`, flex `1 1 14rem` | TPL:355-361 |
| Search input | box | padding 10px 12px with padding-start 38px, radius 12px, border 1px `#e5e7eb`, font 14px; height about 40px (derived) | TPL:375-391, 548-550 |
| Search focus | ring | border `rgba(26,107,158,.5)`, shadow `0 0 0 4px rgba(26,107,158,.12)` | TPL:552-562 |
| Search icon | | 16px, start 12px, `#94a3b8` | TPL:363-373 |
| Create button | box | bg `#1A6B9E`, border 1px same, white text, padding 7px 14px, 13px / 500, min-height 34px, radius 8px, gap .375rem, 12px icon; hover `#155a7f`; full width at ≤768px | PCD:6-22, 65-83; TPL:2151-2155 |
| Grid | gap / margin-top | 16px / 18px | TPL:564-570 |
| Grid | columns | **container query on `main`**: 1 column below 36rem, 2 at ≥36rem (576px), 3 at ≥56rem (896px), 4 at ≥80rem (1280px) | TPL:576-592; PANEL:75-84 |
| Card | box | padding 1.15rem 1.15rem 1rem (14px at ≤480px), radius 16px, border 1px `#e5e7eb`, shadow `0 1px 2px rgba(15,23,42,.04), 0 8px 24px rgba(15,23,42,.05)`, min-height 12.75rem (204px), overflow hidden | TPL:594-629, 2266-2273 |
| Card hover | | translateY(−2px), border about `#afcbdd`, shadow `0 2px 4px rgba(15,23,42,.05), 0 14px 32px rgba(15,23,42,.08)` | TPL:608-612 |
| Accent bar | | 3px, `#1a6b9e`; inactive `#6b7280` at opacity .55 | TPL:631-643 |
| Inactive card | | bg `#f8fafc`, dashed border, no shadow, children at opacity .58 | TPL:645-668 |
| Icon tile | | 48px, radius .9rem, bg `#f8fafc`, `#6b7280`, inset 1px ring `#e5e7eb`, svg 22px; muted bg `#e2e8f0` with `#94a3b8` | TPL:670-713 |
| Body | | flex, gap 14px; main column gap .4rem, padding-end 2rem | TPL:677-728 |
| Badge | base | padding .15rem .5rem, radius 999px, 11px / 700, uppercase, letter-spacing .02em, line-height 1.3, gap .35rem | TPL:730-746 |
| Badge custom / published | | bg `rgba(26,107,158,.12)`, `#155a7f` | TPL:748-751, 775-778 |
| Badge system / draft | | bg `#f8fafc`, `#6b7280`, border 1px `#e5e7eb` | TPL:753-757, 769-773 |
| Badge active | | bg `#eaf3de`, `#3b6d11` | TPL:759-762 |
| Badge inactive | | bg `#f8fafc`, `#6b7280` | TPL:764-767 |
| Title | font | 1.05rem (16.8px) / 700, letter-spacing −0.01em, line-height 1.3, 2-line clamp; 1.0625rem at ≤768px; 1rem when the card is ≤25.99rem wide | TPL:780-794, 2210, 2284-2292 |
| Description | font | 14px, line-height 1.45, `#64748b`, 2-line clamp | TPL:822-834 |
| Corner button | box | 29.6px square, radius .5rem, border `#e2e8f0`, bg `#fff`, `#64748b`, top .7rem, end .7rem, icon 14.4px; hidden at ≤768px | TPL:836-881, 2197 |
| Corner danger | | `#dc2626` on `#fef2f2`, border `rgba(220,38,38,.22)`; hover `#b91c1c` on `#fee2e2` | TPL:865-875 |
| Actions row | | padding-top .9rem, border-top 1px `#eef2f7`, gap .5rem, full-width buttons | TPL:929-956 |
| View button | | `#155a7f` on `#fff`, border `#e5e7eb`, weight 650, padding 5px 12px, 11px font, min-height 34px; 48px tall with .9375rem font at ≤768px; hover `#1a6b9e` on `rgba(26,107,158,.12)` | PCD:41-71, 1559; TPL:958-969, 2214 |
| More actions (mobile) | | trigger full width, min-height 44px; dropdown radius 12px, padding 6px, shadow `0 18px 36px rgba(15,23,42,.14)`; item min-height 44px, 14px / 600, `#334155`; danger item `#e05a47` | TPL:1011-1073, 2201 |
| Empty state | | padding 4rem 1.25rem; icon wrap padding 1.25rem, radius 1rem, bg `#f3f4f6`, `#9ca3af`, icon 32px; title 16px / 600 `#111827`; description 14px `#6b7280`, max-width 22rem | EMP:2-84 |
| Confirm modal | | max-width 28rem; radius 1.25rem; header padding 1.25rem 1.5rem 1rem on `#f8fafc`; title 16.8px / 700; text .9rem `#374151`, line-height 1.55; footer padding 1.25rem 1.5rem on `#f8fafc` | FM:118-213, 652-662, 781, 868-881 |
| Confirm alert | | border `#fecaca`, header bg `#fef2f2`, icon 2.25rem on `#fee2e2` / `#dc2626`, title `#991b1b` | FM:785-822 |
| Overlay | | `rgba(15,23,42,.55)` with 4px blur; dark `rgba(2,6,23,.72)` | FM:92-110, 1262 |
| Modal buttons | | height 40px, radius .65rem, 14px / 600; cancel white with border `#d1d5db`; primary `#1a6b9e`; danger `#dc2626` (hover `#b91c1c`) | FM:668-737, 995-1004 |

### 6.2 Editor

| Element | Property | Value | Source |
|---|---|---|---|
| Page | padding | 1.5rem 2.5rem 2rem; at ≤768px 1rem 1rem 5.5rem | TPL:38-96, 2112-2116 |
| Toolbar | | sticky top 0, z 5, padding .5rem 0, gap .75rem 1rem; wraps at ≤767px | TPL:131-148, 239 |
| Back link | | 14px / 600, accent, icon 1.05rem | TPL:158-193 |
| Save pill | | padding .25rem .65rem, 12px / 600; dirty `#92400e` on `#fef3c7`; saved `#3b6d11` on `#eaf3de`; error red | TPL:1187-1218 |
| Patient view switch | | track 29.6 × 16.8px, knob .8rem, label 11.5px / 600 | TPL:1123-1171 |
| Primary save button | | `#1a6b9e`, padding 10px 16px, radius 12px, 13px / 700, shadow `0 8px 18px rgba(26,107,158,.22)`, hover lifts 1px | TPL:304-324 |
| Secondary button | | min-height 2.25rem, padding .4rem .85rem, radius .5rem, 13px / 600 | TPL:3166-3194 |
| Tabs | | tab min-height 2.5rem, padding .55rem 1rem, 14px / 600, muted; active accent with a 2px underline marker; count chip 1.25rem, 12px / 700 | TPL:3274-3350 |
| Canvas | | max-width 46rem (736px), gap .75rem | TPL:2481-2488 |
| Card | | radius .5rem, border about `#e9ebee`, shadow `0 1px 2px rgba(15,23,42,.04), 0 4px 14px rgba(15,23,42,.04)`; title card accent 8px; body padding 1.15rem 1.35rem 1.25rem | TPL:2490-2509 |
| Inputs inside `.builder-field` (name, description, question title) | effective | **13px**, padding .3rem .55rem, border 1px `#e5e7eb`, radius .5rem, min-height 2rem (description 3.5rem). The declared 1.5rem title size is overridden. Verified at TPL:1264-1283. | TPL:1264-1283 |
| Applies pill | | min-height 36px, padding 8px 14px, radius 999px, border `#dbe3ed`, 13px / 700; checked bg `#f1f5f9` with a 14px check | TPL:438-492 |
| Active question | | border mixes 45% accent, accent bar .35rem on the start side | TPL:2628-2642 |
| Question top row | | grid `minmax(0,1fr) minmax(10rem,13.5rem)`; one column at ≤900px | TPL:2700-2705, 3110 |
| Type select | | native, radius .375rem, 14px, padding .5rem .6rem | TPL:2724-2733 |
| Option bullet | | 1rem, 2px border `#94a3b8`; checkbox radius .2rem | TPL:2780-2790 |
| Scale input | | width 5.5rem, min-height 2.25rem; tick dot 1.15rem | TPL:2841-2891 |
| Footer row | | padding-top .65rem, border-top `#eef2f7`, icon buttons 2.25rem circles | TPL:2929-2967 |
| Add bar | | sticky top 5.5rem, radius 1.5rem, padding .45rem, buttons 2.5rem; at ≤900px fixed at bottom calc(5.5rem + safe area), end 1rem, laid out as a row | TPL:3021-3051, 3101-3108 |
| Type chip | | radius 999px, padding .35rem .75rem, 12px / 600 | TPL:3070-3084 |
| Docked footer | | sticky bottom, full bleed, padding .85rem, border-top `#e5e7eb`, bg `#fff`; at ≤768px buttons sit in a grid 1fr / 1.2fr, 48px tall | TPL:1841-1873, 3522-3550, 2118-2143 |
| Field error | | 11.5px / 600, `#dc2626` | TPL:1322-1328 |

**RTL:** production has **no** RTL rules on these pages, and it uses physical left and right throughout. React must use logical start and end (hard rule 8).

---

## 7. React today

| Piece | Path | Notes |
|---|---|---|
| Route | `resources/js/spa/router.tsx:148-149` | `templates` and `templates/create`. Lazy pages. |
| Nav | `app/Core/Spa/SpaShellBuilder.php:316` | "Templates", Clinical group, sort 50, active on `/templates` and `/templates/*`. This is server-built; do not touch. |
| Shell | `shells/PhysioShell.tsx:34-35` | The editor is `fullBleed` with a `compact` header. The sidebar and mobile nav still show; production hides both. |
| List | `pages/shared/templates/TemplatesPage.tsx` | Shared physio and admin. `PhysioTemplates` at `:214-308`. |
| Editor | `pages/physio/TemplateEditorPage.tsx` | Tabs, Ctrl+S, `beforeunload`, preview through the API. |
| Builder | `components/common/canvas/form-builder/{FormBuilder,QuestionCard,ChoiceOptionsEditor,FormBuilderColumn,types}.tsx` | Kit-level component, i18n `kit.form_builder.*`. |
| Responses | `pages/physio/TemplateResponsesPanel.tsx` | Meters, not charts. |
| Fill renderer | `components/common/canvas/survey/SurveyForm.tsx` | The single renderer, survey-core 3.0.2. Used by the case and session fill and by the editor Preview tab. |
| API | `lib/api/physio/templates.ts` | 7 hooks; see §9. |
| Reusable | `PageHeader`, `FilterBar` and `SearchInput`, `Card`, `Badge`, `IconTile`, `Button` and `ButtonLink`, `DropdownMenu`, `ConfirmModal`, `FormModal`, `Drawer`, `EmptyState`, `ErrorState`, `PageSkeleton`, `Skeleton`, `Tabs`, `Switch`, `toast` | Under `components/common/`. |
| Tokens | `styles/palette.css`, `tokens.css`, `physio.css` (`--primary: var(--brand)`), `panel-theme.css`, `dark-theme.css` | No template skin yet. The settings page uses a scoped Filament skin, `settings-skin.css`, and that is the method that already exists. |
| Unrelated | `pages/_dev/TemplateGallery.tsx` | Gallery of page **layouts**. It only shares the name; it is not form templates and it is not dead. |

---

## 8. Side by side

✅ = matches. ≈ = present but different. ❌ = missing. ➕ = React extra that production does not have.

### List

| Production | React today | Gap |
|---|---|---|
| H1 28px / 700 and subtitle | `PageHeader`, `text-page-title` | ≈ check sizes |
| Create button in the toolbar, end side | Create button in the **header** actions, shadcn primary, size md | ≈ move it and match the pcd-btn values |
| Toolbar card: radius 18, padding 14/16, shadow | Plain `FilterBar` row, search `sm:w-72` | ≈ |
| Search, instant | Search, instant, with a "Clear" ghost button | ≈; the spec adds the URL and a debounce (Q6) |
| Grid by container query 1/2/3/4 at 36/56/80rem | Tailwind `md:2 lg:3`, viewport-based, **no 4th column** | ❌ |
| 3px accent bar, 48px tile | No accent; `IconTile` 40px with a primary tint | ❌ |
| Uppercase 11px badges in 5 colour styles | shadcn `Badge`, neutral or success | ≈ |
| Title with 2-line clamp, 16.8px / 700 | `truncate`, one line, base / semibold | ≈ |
| Description, 2-line clamp, 14px | `line-clamp-3` | ≈ |
| Desktop: corner contextual icon button plus full-width "View" footer | Icon-only View plus an ellipsis menu at the top | ❌ |
| Mobile: full-width View plus "More actions" | Same icon buttons | ❌ |
| Action label translated (production has English) | Raw server enum `{template.action}` | ❌ i18n |
| Delete confirm "Delete" | Hard-coded `'Delete'` | ❌ i18n |
| Confirm modal copy | Same copy | ✅ copy; ≈ styles |
| Empty and no-results copy | Same | ✅; ≈ styles |
| No loading state | `PageSkeleton list` (rows) | ➕ the spec wants skeletons in the card layout |
| No error state | `ErrorState` with Try again | ➕ required by the spec |
| Draft / Published badge | Server `publication_label` in English | ❌ i18n (can be mapped from `publication`) |

### Editor

| Production | React today | Gap |
|---|---|---|
| Immersive: no sidebar, header or mobile nav | Compact header; sidebar and mobile nav visible | ❌ |
| Toolbar: back link, status badge, save pill, Patient view, buttons | `PageHeader` with title "Create/Edit template", status badge, subtitle text, buttons | ❌ |
| Buttons per state (draft shows Publish only) | Save draft / Move to draft and Publish / Save changes; a draft shows both | ≈ |
| Tabs Questions / Responses / Deactivated (count) | Questions (count) / Preview / Settings / Responses | ❌ |
| Settings disclosure in the title card, pills | Settings tab with `Switch` rows and extra descriptions | ❌ |
| Title and description inputs at an effective 13px with borders | Title `text-3xl`, borderless | ❌ |
| Lock note with count | Per-card "Has patient answers…" line only | ≈; no count (§9) |
| Question card: handle, title plus type grid, footer with duplicate, delete, deactivate, Required checkbox | Similar, plus Switch and a More menu with Move up/down | ≈ |
| Deactivated questions in their own tab, restore appends | Inline at opacity 70 with a "Deactivated" badge | ❌ |
| Add bar on the end side, sticky; fixed bottom at ≤900px | Toolbar sticky `bottom-4`, likely under the mobile nav | ❌ |
| Empty state with type chips; new template starts empty | No chips; the API seeds one blank row | ❌ chips; the seeded row comes from the API (keep) |
| Duplicate label + " (copy)" | Copy keeps the same label | ❌ |
| Reorder by drag only | Drag plus Move up/down menu, with option keyboard nav | ➕ the spec needs keyboard (keep) |
| Scale errors hidden | Scale errors shown | ➕ the spec requires field errors (keep) |
| Docked footer: unsaved copy, Cancel with confirm, save | None | ❌ |
| No `beforeunload` | `beforeunload` | ➕ the spec says match production (Q4) |
| Patient view switch (inline) | Preview tab (SurveyJS through the preview API) | ❌ / ➕ (Q3) |
| Responses with Chart.js charts | Meters | ❌ (`chart.js` 4.4.1 is already a dependency) |
| Read-only view | Read-only view | ✅ behaviour, ≈ chrome |

**React bugs found while reading** (fix in Phase 2):
- After a 422, the error effect re-runs on every render and forces the tab back to Questions. `TemplateEditorPage.tsx:121-138`: `fieldErrors` gets a new identity on each render.
- The error bag is keyed by row index, so errors drift after a reorder.
- `newTemplate_desc` errors have no inline slot.
- The responses chevrons do not mirror in RTL (`TemplateResponsesPanel.tsx:73,88`).
- The editor `Tabs` passes no `dir`.
- The preview POSTs on every keystroke.

---

## 9. API support per feature (this branch, frozen)

All routes use `auth:sanctum` plus `EnsureUserIsPhysioTherapist` (`routes/api.php:272-274`).

| Feature | Endpoint | Status |
|---|---|---|
| List | `GET /api/physio/templates` → `{data:[{id,name,description,is_system,is_active,publication,publication_label,icon,action,can_edit}]}`. No query params, no pagination, fixed order (`PhysioTemplateController@index`, `PhysioTemplateCardResource.php:47-60`). | Supported |
| Search | none | **Supported client side only.** Free: production does the same, and the list is unpaginated. |
| URL state for search | none needed | Client side only (`?search=`). |
| Admin/custom split, filters, sort, counts | none, and production has none | Not added (rule 7) |
| Field count or dates on cards | Not in the card resource; production does not show them | Not added |
| Activate, deactivate, hide, unhide, delete | `POST /api/physio/templates/{id}/action`, empty body; the server picks the branch, and `card.action` tells which one | Supported |
| Duplicate template | **No endpoint**; production has none | Not added |
| Load editor | `GET /api/physio/templates/editor?template_id=` → draft, `locked_field_ids`, `type_options`, `option_types`, `scale_*`, `can_save_draft`, `read_only`, `status`, `status_label` | Supported |
| Create, update (metadata and all fields) | `POST /api/physio/templates/editor` with `template_id`, `publication`, `newTemplate_name`, `newTemplate_desc`, `newTemplate_appliesToCase`, `newTemplate_appliesToSession`, `newTemplate_allowsRepeat`, `newTemplate_fields[]`. 201 on create, 200 on update. 422 keys `newTemplate_*`, `newTemplate_fields.{i}.{attr}`, `template`, `status`, `template_applies_to`. | Supported |
| Field add, edit, duplicate, delete, reorder, deactivate | No separate endpoints; done as array order, omission and `archived` inside the save | Supported (client side, as production) |
| Preview | `POST /api/physio/templates/editor/preview` → SurveyJS schema | Supported |
| Responses | `GET …/{id}/responses`, `GET …/{id}/responses/{entry}` | Supported |
| Deactivated count | from `archived` rows | Client side only, free |
| Lock-note entry **count** ("{N} existing patient entries…") | Not in the editor payload; production uses `FormEntryService::countCaseUsagesForTemplate` | **Not supported without backend change.** Production's count-free variant can be shown instead (Q7). |
| Translated status, publication, action labels | The server sends English labels, but also `status`, `publication` and `action` enum values | Client side: map the enums to lang keys |
| Translated "Section" eyebrow, Yes/No choices, "Untitled question" inside the SurveyJS schema | Built on the server (`SurveyJsTemplateMapper.php:236, 479, 511-512`) | **Not supported without backend change**, except by rewriting the schema in the client (Q8) |
| SurveyJS built-in strings in Arabic | `survey.locale` | Client side |

**Payload parity.**
- Filament sends `wire.saveTemplate(fields, publication)` through `/livewire/update`.
- Each row there has `id, uid, label, type, required, options, scale_min, scale_max, scale_step, grid_rows, grid_columns, grid_input, archived, _errors` (`main:template-builder.js:454`).
- React sends the same row keys, without `_errors` (`lib/api/physio/templates.ts:33-47`). The metadata travels as Livewire properties on one side and as JSON keys on the other.
- The server reads only `id, label, type, required, options, scale_*, archived`.
- A **live** Filament capture is not possible here. Running production code would need a checkout of `main`, which rule 4 forbids, and there is no production access. Proof will be a code-level comparison unless you can provide one devtools capture from production (Q10).

---

## 10. Assign and fill in React (must keep working)

- **Case page:** `pages/physio/patients/CaseDetailPage.tsx`, `case/CaseAssessmentsTab.tsx`, `case/CaseTemplateModals.tsx` (AssignTemplateModal, TemplateEntryModal, RemoveTemplateModal). Endpoints: `POST|GET|PUT|DELETE /api/physio/patients/{p}/cases/{c}/templates[/{entry}]`.
- **Session page:** `case/session/SessionTemplatesSection.tsx`, `AssignTemplateModal.tsx`, `TemplateFillModal.tsx`. Endpoints: `…/sessions/{s}/templates[/{entry}]`.
- **Shared pieces the Templates page must stay compatible with:**
  - `components/common/canvas/survey/SurveyForm.tsx`, the one renderer;
  - `components/common/casepage/TemplateEntryTable.tsx`;
  - `lib/api/physio/queryKeys.ts`. The editor invalidates `templatesRoot`. Assignable lists come from the case and session payloads (`assignable_templates`).
- **Server rules that matter:**
  - Only **published, active** templates with the right context can be assigned.
  - `allows_repeat=false` blocks a second active assignment.
  - Field edits reach existing entries, because there is no snapshot.
- **Server issue, frozen:** the case and session assignable lists can include drafts and hidden system templates. Assigning one then returns 422 (`TemplateService::listAssignableToTherapist :60-66`). This is backend, so it is reported only.

---

## 11. Strings

- **Production list (literal English):** "Templates", "Build reusable patient intake and assessment forms.", "Search templates…", "Search templates" (aria), "Create template", "System", "Custom", "Active", "Inactive", "Draft", "Published", "No description provided.", "View", "More actions", "Activate", "Deactivate", "Delete", "Cancel", "Confirm", "Processing…", "Template action", the confirm headings and bodies in §2, the empty and no-results copy, and the three toasts.
- **Production editor:** "Back to templates", "Patient view", "Preview fields as patients see them", "Save draft", "Publish", "Return to draft", "Save changes", "Take this template off the assign list", the answered-draft tooltip, "Unsaved changes", "Saving…", "Saved", "Could not save", "Questions", "Responses", "Deactivated", "Template name", "Untitled template", "Description", "Form description", "Settings", "Applies to", "Case", "Session", "Allow repeat assignment", "System template", the lock-note variants, "Question title", "Untitled question", "Section title", "Question type", the 9 type labels, "Section divider — patients see this as a heading.", "Option {n}", "Remove option", "Add option", "From", "To", "Step", the scale note, "Choose…", "Yes", "No", "Duplicate", "Delete", "Deactivate", "Required", "Restore", "Add question", "Add section", the empty-state and Deactivated-tab copy, "You have unsaved edits on this page.", "Cancel", the discard confirm, the 4 success toasts, "Template could not be saved.", and the validation messages in §3 and §4.
- **Already in React with en and ar both real:** `physio.template_responses.*`, `physio.practice_toasts.template_*`, `kit.form_builder.*`, `kit.*`.
- **In React, with ar as English copies:** all of `physio.templates.*` and `physio.template_editor_page.*` (`resources/lang-parts/ar/physio/templates.php:6-64`). Also `admin.templates.*`, which is out of scope.
- **Missing from React:**
  - list: card action labels (Activate / Deactivate / Delete), the "Delete" confirm label, Draft / Published, the search aria label, "Template type and status";
  - editor: back link (the key exists but is unused), Patient view and its title, Return to draft and its tooltips, the save pill states "Saved" and "Could not save", the Deactivated tab and its empty copy, "Applies to", "Allow repeat assignment" (the existing key carries different copy), "System template", the lock-note variants, "Untitled template", the 9 type labels (these come from the server, in English), the section hint, the scale note, "Choose…", " (copy)", "Restore", the docked footer copy, the discard confirm.

---

## 12. Tests today

- **SPA (vitest):**
  - `pages/shared/templates/TemplatesPage.test.tsx`: 4 physio and 3 admin tests.
  - `pages/physio/TemplateEditorPage.test.tsx`: 10 tests.
  - `TemplateEditorTrail.test.tsx`: 1 test.
  - `TemplateResponsesPanel.test.tsx`: 5 tests.
  - `components/common/casepage/TemplateEntryTable.test.tsx`: 5 tests.
  - `case/session/SessionTemplatesSection.test.tsx`: 10 tests.
  - `CaseDetailPage.test.tsx`, template block at about `:1101-1215`.
  - `CaseSessionPanel.test.tsx`, `PhysioShell.test.tsx:119-129`, `SidebarNavGroups.test.tsx`, `MobileNav.test.tsx`, `SurveyForm.test.tsx`.
  - The renderer snapshot tests under `resources/js/renderer/**`, for the kit.
- **Pest:**
  - `tests/Feature/Api/PhysioAssignedTemplatesTest.php` (11 tests), `PhysioCaseSessionTemplateTest.php`, `PhysioTemplateResponsesTest.php` (4), `PhysioTemplatesPatientsProfileTest.php`, `AdminTemplatesAndPlansTest.php`.
  - About 25 unit tests under `tests/Unit/Domains/Templates/**`.
  - `tests/Unit/Architecture/TemplateFillVisibilityGuardTest.php`.
  - UI architecture guards that constrain React: `DesignSystemContractGuardTest`, `InlineStylesGuardTest`, `CssReachabilityGuardTest`, `ComponentKitGuardTest`, `UiLayerImportGuardTest`, `UiDebtGuardTest`, `SpaIconImportGuardTest`.
- **Production-only tests** (`main:`): `tests/Feature/Filament/Physio/TemplatesListPageTest.php` and `tests/Browser/Physio/TemplateBuilderSmokeTest.php`. They are useful as a behaviour reference.

---

## 13. Risks and open questions

### Risks
- **R1.** `TemplatesPage.tsx` and `FormBuilder` are shared with admin, and the builder is a kit component used by the renderer snapshots. Restyling must be scoped to physio, for example with a `data-templates-skin` wrapper like `settings-skin.css`, so admin and the kit snapshots don't change.
- **R2.** Hiding the sidebar and mobile nav on the editor changes `PhysioShell`, which other pages use. The change must stay limited to the `/templates/create` route.
- **R3.** Production's grid uses container queries on `main`, while React's grid is viewport-based. Matching production needs `@container` on the React main column.
- **R4.** The UI guard tests (inline styles, CSS reachability, kit imports) may reject a Filament-style skin unless it follows the `settings-skin.css` precedent.
- **R5.** Arabic labels hit the server's byte-length check at about 127 characters (backend, frozen). Users will see "may not be greater than 255 characters" early.
- **R6.** There is no live production capture for payload parity (§9).

### Open questions: please decide before Phase 2

- **Q1. Lang files.** The template strings live in `resources/lang-parts/{en,ar}/physio/templates.php`. The two `lang/*/physio.php` files only `require` them. The editor's new labels also belong in `lang/{en,ar}/kit.php` (`kit.form_builder.*`). May I edit those lang-part files and `kit.php`? Without this I can't finish Arabic.
- **Q2. Editor chrome.** Restructure the editor to production's layout? That means:
  - immersive shell;
  - toolbar with back link, status badge, save pill and Patient view;
  - tabs Questions / Responses / Deactivated;
  - Settings as a disclosure in the title card, with pills;
  - docked footer with Cancel.

  This removes React's Settings tab. My recommendation is yes. Your rules point that way and the row logic stays the same.
- **Q3. Preview.** Production's only reachable preview is the inline **Patient view** switch; its preview modal is dead. Your spec E asks for a preview that reuses the fill renderer, so there is one renderer and not two. My recommendation is to put the **Patient view switch in production's spot** and have it swap the canvas for `SurveyForm`, which uses the existing preview endpoint, and to drop the separate Preview tab. The catch: production's patient view draws its own builder-style cards, so the look inside that view would differ from production. Should I go with that, or copy production's builder-style patient view exactly, which would be a second renderer?
- **Q4. Unsaved changes.** Your rule D5 says to behave as production and add no new warning. Production has **no** `beforeunload` and no route guard, only Cancel with a discard confirm. Should I remove React's existing `beforeunload` to match, or keep it?
- **Q5. Keyboard reorder.** Production has drag only. The spec requires mouse, touch and keyboard. Should I keep React's Move up / Move down menu and its keyboard support, styled into production's footer? I recommend keeping it.
- **Q6. Search.** Production filters instantly with no URL state and no clear button. The spec asks for URL state and a debounce. My plan is `?search=` with a 200ms debounce and no visible design change. Should I drop the React-only "Clear" button to match production? Its no-results text already tells the user to clear the field.
- **Q7. Lock note count.** The API has no usage count. Should I show production's count-free variant, "Existing filled patient entries reference some of these questions…", or leave the note out?
- **Q8. English text inside the server schema.** These strings are produced on the server in English: the "Section" eyebrow, the Yes / No choice text, and "Untitled question". Should I leave them in English, which is a backend item for you, or rewrite them in the client before rendering? Rewriting would mean the client changes server output, which may count as "faking" under rule 3.
- **Q9. Production quirks to copy or fix.** Each of these is something production does; tell me per item whether to copy it:
  - (a) An existing draft shows only Publish, so Ctrl+S is the only draft save. **Copy?**
  - (b) Scale errors are not shown on the field. **I'll show them, because spec C2 requires it.**
  - (c) Question delete has no confirm. **Copy.**
  - (d) The delete copy says "no filled entries" while the guard counts answers. **Copy, listed.**
  - (e) Duplicate appends " (copy)". **Copy.**
  - (f) The effective input font is 13px; the declared title size of 1.5rem is overridden. **Copy what renders.**
- **Q10. Payload proof.** Can you capture one `/livewire/update` request from production devtools for create, field types and reorder? Otherwise I'll prove parity by comparing the code.
- **Q11. Responses tab.** Production draws Chart.js doughnut, bar and line charts. React draws meters. Should I bring in charts with the existing `chart.js` dependency? I recommend yes, for parity.
- **Q12. Empty state button.** Spec G2 says "the production empty state and its button", but production's list empty state has **no** button. Should I keep it without one?

### Production features left out and why
- Duplicate template, admin/custom tabs, filters, sort, pagination, counts, field count and dates on cards: production doesn't have them (rule 7). Duplicate also has no endpoint.
- The preview modal: unreachable in production (Q3).
- Breadcrumbs inside the editor: defined but not rendered in production.

STOP. Waiting for your approval and answers to Q1–Q12 before Phase 2.
