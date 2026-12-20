# Flow 5 recon: case page, ROM and strength split, Progress, compare, speed

Date: 2026-12-17
Branch: `work/from-play`
Linear: HUS-85 (HUS-95, 96, 97, 98, 112)
Scope: read-only. No source, schema or data changed. DB reads ran on the local dev DB `therapist` inside `SET default_transaction_read_only = on`, plus one read-only `tinker` decode of the three old answers.

## 0. Decisions needed before Phase 2

| # | Question | Recommendation |
|---|---|---|
| D1 | How do we track what the split created, so rollback never touches hand-made forms? No table has soft delete, and adding a column to `form_entries` is not allowed. | **A new additive table `form_entry_splits`**: `id`, `old_form_entry_id`, `new_form_entry_id`, `part` (`rom`/`strength`), `run_id` (uuid), `created_at`, unique (`old_form_entry_id`, `part`). It is a schema-only migration and writes no data. Alternative: use `audit_logs` rows (`template.split`) as the ledger, with no migration but a looser link. |
| D2 | How do we hide old forms? | `form_entries.is_active = false`. Every reader already filters on it (§1.4), and therapists can't reach a toggle for it today. Never hard delete. |
| D3 | Where do the Arabic names come from? `templates.name` is English only, and no system template is translated today. | **A display-time lang map** keyed by system template name (`physio.system_templates.*`), used where template names go out to the SPA. No schema change. Alternative: a new `name_ar` column (needs a migration). |
| D4 | Should the new templates allow session-level use? The old template is `applies_to_case=true`, `applies_to_session=false`, so session-level old forms can't exist through the app. | Keep **case-only**, as an exact copy of the old flags. Progress still reads session-level forms in case that changes later. |
| D5 | The May 14 Sarah form stores the plain text `Demo answer` in both grid fields. It is not valid grid JSON and comes from an older seed. | **Copy the raw encrypted-at-rest string byte for byte** and check it the same way. Progress treats undecodable values as null (no point). Don't fix it in place. |
| D6 | How does compare match exercises? `exercise_id` in the session payload is `Crypt::encryptString` and differs on every response, so two sessions can't be matched by id. | Match on the client by **exercise name plus side**, with no change to the endpoint. Alternative: add a stable non-secret key (this changes the session response, against rule 5). |
| D7 | ROM colours: there are only 5 categorical tokens (`--chart-1` to `--chart-5`), for 7 joints × 2 sides. | One colour per joint, which cycles after 5, plus a **distinct point shape per joint**, solid for Left and dashed for Right, plus a text legend. By default only changed joints show, so few lines are drawn. No new colours. |
| D8 | Running the seeder again brings the old template back: `PhysicalExamTemplateSeeder` upserts by name with `is_active => true`, and admins can run it from the Seeds page. | Take the old template **out of the seeder** and seed the two new ones there. The old-name constant stays only for the split command. |

## 1. Template storage

### 1.1 Tables and models

| Table | Model | Role | Soft delete |
|---|---|---|---|
| `templates` | `App\Domains\Templates\Models\Template` | System and custom templates. Columns: `type` (`system`/`custom`), `status`, `is_active`, `is_default`, `applies_to_case`, `applies_to_session`, `allows_repeat`, `user_id`. | No |
| `template_fields` | `TemplateField` | Fields. Unique (`template_id`, `field_key`). `archived_at` hides a field. `option_json` holds the grid rows, columns and input. | No (`archived_at` only) |
| `form_entries` | `FormEntry` | An assignment. Either `injury_id` (case level, `session_id` null) or `session_id` (session level, `injury_id` null), enforced in `FormEntryRepository::createAssignment`. Also has `assigned_at`, `filled_at`, `therapist_id`, `patient_user_id`, `is_active`. | No (`is_active`) |
| `form_answers` | `FormAnswer` | One answer per (`form_entry_id`, `template_field_id`), unique. `value` is **`encrypted`** (Laravel cast). | No |
| `therapist_hidden_templates` | (pivot) | Per-therapist hide of a system template. | No |

Note: `form_entries.injury_id` cascades on delete, and `form_answers` cascades from both its entry and its field.

### 1.2 `field_1` / `field_2`

The name of each SurveyJS question is `field_{template_fields.id}` (`SurveyJsTemplateMapper::questionName`, and `FillAssignedTemplateAction` uses `'field_'.$field->id`). It comes back as `theralinkFieldId` on the element. Locally:

| SurveyJS name | `template_fields.id` | `field_key` | Label | Type | Input |
|---|---|---|---|---|---|
| `field_1` | 1 | `range_of_motion` | Range of Motion | `grid` | number 0–360, suffix `°` |
| `field_2` | 2 | `muscle_strength` | Muscle Strength | `grid` | number 0–5, suffix `/5` |

Old system template: `templates.id = 1`, "ROM & Strength Assessment". The ids are local. On production the command must resolve fields by `field_key`, never by id.

A grid answer is stored as an encrypted JSON string, `{"neck":{"left":"70","right":"70"},…}` (`encodeGridValue` drops empty cells and rows, and empty means `{}`). The fill endpoint **deletes** an answer whose grid is empty, so normally an answer row means there is data. Seeded rows don't follow that rule (D5).

### 1.3 How system templates are created

`Database\Seeders\PhysicalExamTemplateSeeder` upserts by (`name`, `type=system`) and fields by (`template_id`, `field_key`). It runs from the admin Seeds page (`CatalogSeederKey::PhysicalExamTemplates`) and from local seeding. The new templates belong in the same seeder (D8).

### 1.4 What `is_active=false` hides today

- Case list `FormEntryRepository::listForCase`, session list `listForSession`, the filled lists used by the AI brief, `hasActiveAssignment`, and `TemplateResponseRepository` all filter `is_active = true`.
- `PhysicalExamSystemTemplates::isCompleted/summarize` skip inactive entries.
- `FormEntryService::setAssignmentActive` / `setCaseUsageActive` exist but **have no caller** in the API or SPA (dead code), so a therapist can't turn a hidden entry back on.
- `caseUsagesForTemplateQuery` does not filter `is_active`, but it is reached only through a template the therapist can see. Once the old system template is inactive, it is 404.

## 2. Counts (local DB `therapist`)

### 2.1 Results

| Level | Active | Total | Filled | Unfilled | Both fields | ROM only | Strength only | Neither |
|---|---|---|---|---|---|---|---|---|
| case | yes | 3 | 3 | 0 | 3 | 0 | 0 | 0 |
| session | — | 0 | 0 | 0 | 0 | 0 | 0 | 0 |

- Half filled (`filled_at` set and one field missing, or `filled_at` null with answers): **0**.
- Affected: **1 therapist** (id 4), **1 patient** (Sarah Demo, user 5), **1 case** (injury 2, "Lower Back Rehabilitation").
- Entries: id 1 (May 14), id 3 (Sep 26) and id 7 (Nov 01).
- Decoded values: entries 3 and 7 have 7 rows × 2 sides in both fields. **Entry 1 holds `Demo answer` in both fields** (D5). "Both fields" above counts answer rows, which is all SQL can see.
- No entries with both scopes or no scope. No `therapist_hidden_templates` rows for template 1.

There is **no session-level form and no half-filled form locally**. Phase 2 verification will create them on **local test data only** (and in Pest), and will say so.

### 2.2 SQL, for a copy of production

Answer values are encrypted, so SQL can only count whether an answer row exists. The command's `--dry-run` reports the decoded split (rows with real values, undecodable values like D5).

```sql
-- Old template and its two fields (resolve by key, not id)
SELECT id, name, is_active, applies_to_case, applies_to_session FROM templates
WHERE type = 'system' AND name = 'ROM & Strength Assessment';

SELECT f.id, f.field_key, f.type, f.archived_at FROM template_fields f
JOIN templates t ON t.id = f.template_id
WHERE t.type = 'system' AND t.name = 'ROM & Strength Assessment';

-- Assignments by level, active, filled, and answer-row presence per field
WITH old AS (SELECT id FROM templates WHERE type='system' AND name='ROM & Strength Assessment'),
     rom AS (SELECT f.id FROM template_fields f JOIN old ON f.template_id=old.id WHERE f.field_key='range_of_motion'),
     str AS (SELECT f.id FROM template_fields f JOIN old ON f.template_id=old.id WHERE f.field_key='muscle_strength'),
     e AS (
       SELECT fe.*,
         EXISTS (SELECT 1 FROM form_answers a WHERE a.form_entry_id=fe.id AND a.template_field_id IN (SELECT id FROM rom)) AS has_rom,
         EXISTS (SELECT 1 FROM form_answers a WHERE a.form_entry_id=fe.id AND a.template_field_id IN (SELECT id FROM str)) AS has_str
       FROM form_entries fe WHERE fe.template_id IN (SELECT id FROM old))
SELECT CASE WHEN session_id IS NULL THEN 'case' ELSE 'session' END AS level,
       is_active,
       count(*) AS total,
       count(*) FILTER (WHERE filled_at IS NOT NULL) AS filled,
       count(*) FILTER (WHERE filled_at IS NULL) AS unfilled,
       count(*) FILTER (WHERE has_rom AND has_str) AS both_fields,
       count(*) FILTER (WHERE has_rom AND NOT has_str) AS rom_only,
       count(*) FILTER (WHERE has_str AND NOT has_rom) AS strength_only,
       count(*) FILTER (WHERE NOT has_rom AND NOT has_str) AS neither,
       count(*) FILTER (WHERE filled_at IS NOT NULL AND NOT has_rom AND NOT has_str) AS filled_but_no_answers,
       count(*) FILTER (WHERE filled_at IS NULL AND (has_rom OR has_str)) AS unfilled_with_answers
FROM e GROUP BY 1, 2 ORDER BY 1, 2;

-- Therapists, patients, cases affected
SELECT count(DISTINCT fe.therapist_id) AS therapists,
       count(DISTINCT fe.patient_user_id) AS patients,
       count(DISTINCT COALESCE(fe.injury_id, ws.injury_id)) AS cases
FROM form_entries fe LEFT JOIN workout_sessions ws ON ws.id = fe.session_id
WHERE fe.template_id = (SELECT id FROM templates WHERE type='system' AND name='ROM & Strength Assessment');

-- Per therapist
SELECT fe.therapist_id, count(*) AS entries, count(*) FILTER (WHERE fe.filled_at IS NOT NULL) AS filled
FROM form_entries fe
WHERE fe.template_id = (SELECT id FROM templates WHERE type='system' AND name='ROM & Strength Assessment')
GROUP BY 1 ORDER BY 2 DESC;

-- Answers on fields other than the two (should be none)
SELECT a.template_field_id, count(*) FROM form_answers a JOIN form_entries fe ON fe.id = a.form_entry_id
WHERE fe.template_id = (SELECT id FROM templates WHERE type='system' AND name='ROM & Strength Assessment')
GROUP BY 1;

-- Scope sanity (both should be 0)
SELECT count(*) FILTER (WHERE injury_id IS NOT NULL AND session_id IS NOT NULL) AS both_scope,
       count(*) FILTER (WHERE injury_id IS NULL AND session_id IS NULL) AS no_scope
FROM form_entries
WHERE template_id = (SELECT id FROM templates WHERE type='system' AND name='ROM & Strength Assessment');

-- Therapist copies (section 3)
SELECT t.id, t.name, t.user_id, t.is_active, f.id AS field_id, f.label, f.type
FROM templates t JOIN template_fields f ON f.template_id = t.id
WHERE t.type = 'custom'
  AND (f.type = 'grid' OR t.name ~* '(rom|strength|range of motion|motion)'
       OR f.label ~* '(range of motion|muscle strength)' OR f.option_json::text ~* '"(deltoid|neck)"')
ORDER BY t.id;
```

## 3. Therapist copies

Locally there are **none**: no custom template has a grid field, a ROM or strength name, or the old row keys. Grid fields are only created by code: the admin and physio builders can't create them, but the SurveyJS mapper would keep a grid on an imported definition. The last query in §2.2 finds copies on production. The command won't touch `type='custom'` templates.

## 4. Where the old template appears, and behaviour after the split

| Place | Today | After the split |
|---|---|---|
| Assessments tab | `CaseDetailResource.assessments` ← `listForCase`: active **case-level** entries only, newest 50 | Old rows are gone. A ROM row and a strength row appear for each old one, with the same dates. Sarah: 6/6 becomes 9/9. |
| Session assessments | `CaseSessionResource.templates` ← `listForSession` | None locally. The old template can't be assigned to a session (D4). |
| Exam tab | `CaseExamTab` finds by name `ROM_TEMPLATE = 'ROM & Strength Assessment'`; `RomCard` reads `physical_exam.rom_strength_recorded` | Deleted (§5) |
| Overview To do card | Counts unfilled `data.assessments` | Unchanged: filled stays filled and unfilled forms make two unfilled ones (none locally) |
| Overview "physical examination" hint | `assessment_completed` ← `PhysicalExamSystemTemplates::isCompleted` (by **name**) | **`names()` must list the two new names**, or the hint and the patient-profile "assessment done/pending" flip to pending |
| Assessments tab count | `filled/assigned` from `data.assessments` | It grows by one for each converted form |
| Case report PDF and patient record print | `summarize()` gives `rom_strength_recorded` → `romRecorded` (`resources/js/print/PatientRecord.tsx`: "ROM recorded" yes/no) | `summarize()` must recognise the two new names, or the PDF reads "not recorded" |
| Closed-case write guard | `FormEntryService::writableEntry` blocks fills on a closed case for `names()` templates | The new names must be in `names()` to keep the same guard |
| Patient portal | The case pages show pain progression only. No form entries reach `Api/Patient/*`. | No change |
| Templates page (physio) | `listVisibleToTherapist`: system templates where `is_active` | Old one hidden once inactive. The two new ones appear. Their responses pages work as usual. |
| Templates page (admin) | `listAllForAdmin`: **every `is_default` template, active or not**. The card has no active flag, and admins can't toggle `is_active`. | **Would still list the old template.** Phase 2 filters inactive system templates out of the list (or marks them; filtering is my pick). |
| Template library import / assign list | `listAssignableToTherapist` (active only) | Old one hidden. New ones offered. |
| System Activity | `audit_logs` gets `template.response.deleted`, `template.answer.deleted` and `template.activated/deactivated` from the services | The command writes its own audit rows (new catalog action `template.split`, one per old entry, with old and new ids), so System Activity shows the conversion. Needs D1. |
| Analytics | No analytics repository reads `form_entries` or template names | No change |
| AI case brief | `CaseAgentContextAssembler` reads active filled entries generically | It sees two entries instead of one, with the same values |
| Seeders | `PhysicalExamTemplateSeeder` (old and new), `Local/FullCaseDemoSeeder` (ROM at `2026-05-14 09:30`), `CatalogSeederKey` copy | Seed the two new templates, drop the old one (D8), point the demo seeder at the new names, and update the Seeds page copy |
| Tests | §9 | Updated in Phase 2 |
| Lang | `physio.patients_case_detail_page.rom_strength`, `exam_assign_rom_hint`, … (en and ar) | Removed with the Exam tab (§5) |

## 5. Exam tab

- Files: `resources/js/spa/pages/physio/patients/case/CaseExamTab.tsx` (69 lines) and `CaseExamCards.tsx` (159 lines: `InspectionCard`, `RomCard`, `ExamActions`). They are read only by `CaseExamTab` and `CaseDetailPage`.
- The `exam` tab is wired in `CaseDetailPage.tsx` (tab list and `panels.exam`) and in `useCaseTab.ts` (`CASE_TABS`).
- Data: `CaseDetail.physical_exam` (`inspection`, `palpation`, `rom_strength_recorded`, `has_any_data`) from `CaseDetailResource::physicalExam()`, plus `data.assessments` found by name.
- Strings: the `examText.ts` helper (a generic `text()` used only by the Exam files) and the keys `exam`, `inspection_palpation`, `rom_strength`, `inspection`, `palpation`, `rom_recorded`, `rom_not_recorded`, `exam_*`, `all_assessments` in `resources/lang-parts/{en,ar}/physio/cases.php`. Each key is checked for other readers before it is deleted.
- Links to `?tab=exam`: **none** in the SPA, backend, emails or Playwright scripts. **Catch:** `useCaseTab` rewrites an unknown `tab` to **overview**. Once `exam` leaves `CASE_TABS`, `?tab=exam` needs an explicit legacy mapping to `assessments` (replace), next to `HASH_TABS`.
- `physical_exam` in the case response: the Exam tab is its only SPA reader. The key stays in the response (rule 5), and only the TS type comment changes.

## 6. Pain trend chart

- Component: `resources/js/spa/components/common/casepage/PainProgressionCard.tsx`. It wraps `ChartJs` (`components/common/canvas/charts/ChartJs.tsx`) with `painChartConfig` (before/after lines, `spanGaps: false`, shapes circle and rectRot, dashed "after").
- Data: `CaseDetail.pain_progression` ← `PainProgressionService::buildChartPayload($sessions)`, with points `{label, ordinal, before, after, progression}`. The summary line is `painTrendSummary` in `case/caseFormat.ts`.
- Library: **Chart.js**, already **lazy**. `loadChart()` does a dynamic `import('chart.js')` on the first chart, so `chart-*.js` is its own chunk. `ChartJs lazy` also waits for an IntersectionObserver.
- Reuse: the Pain card can reuse `PainProgressionCard` unchanged. ROM and strength can't reuse `painChartConfig`, which is pain-specific, but they reuse `ChartJs`, `readPalette`-style token reads (`--chart-1..5`, `--chart-grid`, `--chart-tick`, tooltip tokens) and the same `series()` shape. Load the Progress tab component through `React.lazy` so its code and Chart.js load only when Progress opens.

## 7. Data loading

The layer is **TanStack React Query**. `queryClient.ts` sets only `retry`, so `staleTime` = 0 and `refetchOnWindowFocus` = true (the defaults). Every case write (`useApiMutation` with `invalidates: [casesRoot]`) invalidates **every** `['physio','cases',…]` query: detail, documents, every cached session, template entries and the brief.

### 7.1 A session is fetched again on revisit

1. `staleTime: 0`: going back to a cached session mounts an observer on stale data and refetches it.
2. **Session ids are encrypted again on every response** (`EncryptedId::encode` = `Crypt::encryptString`). After any `detail.refetch()`, every list row has a new `id`, so clicking the same session builds a **new query key** (`caseSession(…, sessionId)`) and misses the cache. The page already works around this for highlighting by matching `case_ordinal`.
3. Any write in the panel invalidates `casesRoot`, which marks every cached session stale.

**Fix direction:** key session data by `case_ordinal` (stable for the page visit) or by a client-side id map. Set a long `staleTime` for case and session queries, and do targeted `setQueryData` after writes instead of invalidating the whole area.

### 7.2 The exercise library loads on every session open

`SessionExercisesSection` calls `useCreateExerciseModal(!closed)`, which runs `usePhysioExercises(BASE, enabled)`. That is **on for any open case as soon as the session panel mounts**, not when Add exercise or Create opens. The section is keyed `exercises-${session.id}`, so it remounts for every session, and with `staleTime: 0` it refetches each time. The edit-row `ExercisePicker` also runs two `usePhysioExercises` calls (base and filtered). With no filter the keys match and the call is deduped.

### 7.3 Duplicate fetches

These are the causes found in code. **I did not re-measure them in a browser in this recon.** The Phase 2 "before" table will be a real network capture.

- **Library twice per open:** while the new session loads, `keepPreviousData` paints the old session with `closed || waiting` = disabled. When the data arrives, a new `exercises-${id}` section mounts enabled and fetches. When the user later presses Add exercise, the picker mounts more observers, and any that find the data stale refetch.
- **Session several times:** (a) a key miss from the re-encrypted id (§7.1); (b) a window-focus refetch (on by default), which fires on every return to the tab; (c) after a save, the `casesRoot` invalidation refetches the session **and** `onChanged → detail.refetch()` refetches the case. `EditSessionModal onSaved={onChanged}` plus `useUpdateSession` invalidation means the **case is fetched twice** for one edit. (d) The case refetch issues new ids, so the next row click misses again.
- **Library up to 7×:** each session open (§7.2), plus focus refetches, plus `exercisesRoot` invalidation from the library's own pin/visibility writes.

That matches the "5× session / 7× library" run, which was not re-measured.

### 7.4 `/api/me`, then `shell`, then the case

`RequirePanel` (`lib/auth/guards.tsx`) renders nothing until `useMe` resolves. `ShellFrameInner` renders nothing until `useShell` resolves. Only then does the route's lazy page mount, and `useCaseDetail` and `useCaseDocuments` start. So it is a three-step waterfall. **The case request needs neither `me` nor `shell`**: the server checks ownership. It can start in parallel, from the `patients/case` route's `lazy()` (or a small `prefetchQuery` keyed on `patient_id`/`case_id` from `location.search`) while `/me` and `/shell` are in flight. A 401 still redirects through `RequirePanel`, and the prefetched data is simply dropped.

### 7.5 Requests per action today

Derived from code; not re-measured (see §7.3).

| Action | Requests |
|---|---|
| Open case (cold) | `/me` → `/physio/shell` → case + documents (in parallel with each other). From 1280px, Sessions with no `session_id` also auto-opens the latest session (+session, +library). |
| Switch tab | 0 (only Background/Files/etc. render from case data). A window-focus refetch can add case + documents. |
| Open session | session + exercise library (`page=1`) |
| Revisit session | session again (stale, or a new key after a case refetch) + library again |
| Previous / next | same as open session |
| Save in the session panel | case refetch ×1–2, every active `cases` query (session, documents), plus `onChanged` case refetch for edit/delete |

## 8. Session detail payload

`GET …/cases/{case}/sessions/{session}` → `CaseSessionResource` + `assignable_templates`:
`id` (encrypted), `case_ordinal`, `date`, `date_label`, `duration`, `pain_before`, `pain_after`, `progression`, `notes`, `feedback`, `treatment`, `closed`, `exercises_without_dose`, `exercises[]` (`id`, `exercise_id` both encrypted per response; `name`, `body_area`, `sets`, `reps`, `weight`, `duration_seconds`, `times_per_day`, `days_per_week`, `side`, `equipment`, `notes`), `templates[]` (`id`, `name`, `filled`, `assigned_at_label`, `filled_at_label`), `payment` (`total` formatted, `count`).

That is enough for compare **without a new endpoint**: date, duration, pain, notes, feedback, treatment, exercises (matched by name and side, D6), session assessments (name and filled), and payment. Payment has no "status" field, so compare shows "Recorded (count, total)" or "None" from `payment.count`/`total`.

## 9. Tests that pin current behaviour

Frontend (Vitest):
- `pages/physio/patients/CaseDetailPage.test.tsx`: tab names with `'Exam'` (lines 238, 251, 256), the header comment listing six tabs, `physical_exam` fixture, and `?tab=` rewrites (unknown → overview, line 291).
- `case/useCaseTab.test.tsx`: the resolve table (add `tab=exam` → assessments), and `leavesCaseView`.
- `case/session/CaseSessionPanel.test.tsx`, `SessionExercisesSection.test.tsx` and `SessionTemplatesSection.test.tsx` mock the session read and the library. The library-on-open expectation changes with E2.
- `case/caseUnsaved.test.tsx`: the guard. It must stay green, and compare and Progress get covered by it.

Backend (Pest):
- `tests/Unit/Domains/Templates/Seeders/PhysicalExamTemplateSeederTest.php`: old name, 3 templates, ROM fields.
- `tests/Unit/Core/Seeds/RunCatalogSeederActionTest.php`: `count()` of `names()` = 3.
- `tests/Feature/Exports/PhysicalExamExportRenderingTest.php`: builds the old template and expects `romRecorded`.
- `tests/Feature/Api/PhysioCaseSessionTemplateTest.php`: the `physical_exam` JSON shape (it stays).
- `tests/Feature/Api/PhysioPatientProfileTest.php` and `tests/Feature/Domains/ClosedCaseMutationGuardTest.php` use the other system names, which is still valid.

## 10. Risks and open questions

1. **Names drive behaviour.** `isCompleted`, `summarize`, the closed-case guard and the PDF all match on template **names**. Missing one means silent wrong badges or PDF text. Phase 2 updates `names()` in one place and adds the two new constants.
2. **The seeder brings the old template back** unless it is removed from the seeder (D8).
3. **Rollback after edits.** If a therapist edits a converted form after `--execute`, rollback would discard that edit. Recommendation: rollback **skips** any new entry whose answers or `filled_at` changed since creation (compared against the ledger, D1) and reports it, keeping both.
4. **Hand-made forms of the new templates** are never touched by rollback, because only ledger rows are removed.
5. **Values are encrypted.** The check compares the decrypted strings (`ROM.value === old.field_1.value`, `Strength.value === old.field_2.value`) and the answer counts. Copying the raw string (not re-encoding) keeps D5-type values and key order exact.
6. **`allows_repeat`.** The new templates copy `allows_repeat=true`, so several ROM forms per case are allowed, as today.
7. **One transaction per case.** Entries are grouped by `COALESCE(injury_id, session.injury_id)`. A failure rolls back that case only and is listed.
8. **Admin Templates page** lists inactive system templates (§4). That needs a small filter, a read-path change only.
9. **Encrypted id churn** (§7.1) is the main obstacle to "instant" revisits. Phase 2 must key caches by `case_ordinal`, or else stop the case refetch from replacing ids. Changing `EncryptedId` is out of scope.
10. **Window-focus refetch** is a global default. Changing it for the case area only is safer than changing it globally.
11. **Progress data.** The new `GET …/cases/{case}/progress` returns pain points (same as `pain_progression`), plus every active **filled** ROM and strength entry, at case and session level, with `filled_at` and values cast to number. Undecodable or empty values become `null`. It uses the same `PhysioRecords::case` ownership check.
12. **Colours** (D7): with more than 5 joints changed, colours repeat. Shapes, dashes and text labels carry the difference.
13. **No session-level or half-filled data locally.** The Phase 2 checks create them on local test data and in Pest, and the report says so.

Stopping here for approval before Phase 2.
