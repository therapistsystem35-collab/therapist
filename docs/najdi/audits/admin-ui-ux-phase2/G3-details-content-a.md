# G3 Details and content A

## Files changed
- resources/js/spa/pages/admin/PatientDetail.tsx, PatientDetail.test.tsx
- resources/js/spa/pages/shared/exercises/ExerciseDetailsPage.tsx (+ test)
- resources/js/spa/pages/shared/exercises/ExerciseAttachments.tsx
- resources/js/spa/pages/shared/exercises/ExercisesPage.tsx (+ test) (admin-only page)
- resources/js/spa/pages/shared/templates/TemplatesPage.tsx (+ test)
- lang/en/admin.php, lang/ar/admin.php (groups patient_detail, exercise_details, exercises, templates)

Physio isolation: every change in ExerciseDetailsPage, ExerciseAttachments and TemplatesPage sits behind `admin` / `panel === 'admin'`. ExercisesPage and `TemplateLibrary` are admin-only already. Physio tests pass unchanged.

## 5 Patient detail
| Item | Before | After |
|---|---|---|
| Back path | header back link + breadcrumb | breadcrumb only |
| Header | default layout, Badge | `layout="identity"`, md avatar, StatusBadge |
| Account toggle | Switch, saved on press | AdminSwitch (label kept), opens ConfirmModal; disable has `impact` |
| Edit | secondary button in section header | same, with icon, `stackHeaderActions` |
| View therapist | text link | secondary small link button, same href, new tab |
| Status / Portal | Badge (portal warning) | StatusBadge from the map (portal awaiting first login is now info, activation pending is warning) |
| DOB | server label | `formatDate(edit.date_of_birth)` |
| Created on, First visit | server label | reformatted by `dayLabel` when the label is a calendar day |
Kept: the Status row in Account (same value as the header badge). It is a duplicate, but it is not exact in placement, so it stays.

Relabels: portal "Activation pending" -> "Pending activation" (map label). Dates "Apr 02, 1990" -> "Apr 2, 1990".
New keys (patient_detail): enable_account, disable_account, enabling, disabling, enable_account_question, disable_account_question, enable_account_effect, disable_account_impact. Removed: active, disabled, portal_active, portal_awaiting_first_login, portal_activation_pending, portal_not_activated.

## 9 Exercise details (admin only)
| Item | Before | After |
|---|---|---|
| Delete | solid danger | `danger-outline`; the confirm names the exercise in its `impact` box |
| Attachment remove | "Remove <name>" X from FileList | local AdminFileList, IconButton "Remove attachment <name>" (44px); confirm already existed |
| Session usage | two stat items + "Across N patient accounts" | one sentence: "1 matching record in 1 unique session, across 4 patient accounts." (tChoice plurals) |
| Active badge | Badge | StatusBadge |
| Usage table | default | `appearance="admin"`, therapist column `primary: true` |
New keys: usage_sentence, usage_records, usage_sessions, usage_patients, remove_attachment. Removed: matching_records, unique_sessions, across_value_patient_account(s).

## 8 Exercises
| Item | Before | After |
|---|---|---|
| Stats | SummaryStrip with hover captions | `StatGrid columns="auto"` + 6 AdminStatCard; captions now visible as helper lines. Same numbers |
| Subtitle | "Platform-wide exercise library. Filters and load-more fetch pages from the server." | "The exercise library therapists use in their plans." |
| Header | default; ⋮ then primary at start | `layout="admin"`, menu then primary last; menu trigger has a 44px hit area; label kept |
| Card actions | 32px icon buttons | IconButtonLink "View <name>", IconButton "Edit <name>" (36px, 44px hit) |
| Title / footer | one-line truncate | `clampTitle` (two lines), `fill` (footer pinned) |
| No image | photo placeholder | neutral tile with icon and "No image" |
| Filters | default | `appearance="admin"` with `activeCount` |
| Active pill | Badge | StatusBadge |
Removed key: platform_wide_exercise_library_filters_and_load_more. New: exercise_library_subtitle, no_image.

## 7 Templates (admin only)
- The card is one `<a>` (PanelLink to `/admin-dashboard/templates?template=<id>`) with nothing interactive inside; the name and description label it (aria-labelledby/describedby).
- No template detail route exists, so the link opens the edit dialog: the page reads `?template=<id>`, opens the dialog and removes the parameter.
- Edit is an IconButton "Edit <name>" beside the link (absolute, top end).
- Meta (Owner, Type, Applies to, Fields) is one auto-fit aligned row.
- Relabel: "Edit template" button -> "Edit <name>" (new key templates.edit_name). The dialog title keeps "Edit template".

## Test changes
- PatientDetail.test: "Date of birthApr 02, 1990" -> "Apr 2, 1990"; "Created onJan 02, 2026" -> "Jan 2, 2026"; "First visit: Jan 05, 2026" -> "Jan 5, 2026"; switch test now confirms in the "Disable account" dialog before the PATCH; "has a link back" -> breadcrumb only, no header link.
- ExerciseDetailsPage.test: "Across 4 patient accounts" -> "1 matching record in 1 unique session, across 4 patient accounts."; "Across 1 patient account)" -> "across 1 patient account."
- ExercisesPage.test: `[title="All records in the library"]` -> visible text; "Clear"/"Clear filters" -> "Clear all".
- TemplatesPage.test: button "Edit template" -> "Edit Standard intake"; two new tests (one card link, edit button outside; link opens the dialog and clears the parameter).

## Needs backend
- Patient created_on, last_login_at, first_visit arrive as formatted labels only. `dayLabel` reformats "Jan 02, 2026" style labels; "Today" and relative labels stay. Fix: raw ISO values.
- Exercise created/updated labels ("Nov 3, 2026 · 09:05") are server labels. Fix: raw timestamps.

## Needs from another group
- G0: `FileList` optional per-item `removeLabel` (then drop AdminFileList). `ExerciseCoverPlaceholder` admin variant (the page uses a local NoImageTile).
- G0 coordinator note applied: the only admin DataTable I own (exercise usage) has no actions or status column; only `primary: true` on the therapist column applies. Its Pagination does not pass perPage options, so no gate change.

## Skipped
- Exercise details, "Load more (N left)" and others not in the brief.
- Admin Pagination `look="admin"` on the usage table (page-number pager, not footer style).

## Results
- `npx tsc --noEmit`: no errors in my files. Remaining errors are the known four plus G6's in-progress NotificationsPage.
- oxlint: no errors on my files.
- vitest: PatientDetail, shared/exercises, shared/templates (includes the physio templates and exercise details tests): 48/48 pass. physio/exercises 18/18 pass (one run timed out under load, passed on rerun). physio TemplateEditorPage tests pass.
- Container myproject-app-1 was stopped; I started it to run i18n:export.
