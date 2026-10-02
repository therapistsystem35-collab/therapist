# Session "Add exercise" — full refresh and missing exercises (Phase 1 recon)

Status: **read-only recon, static analysis only. No root cause is confirmed.**
Part 4 (live repro) was NOT run (browser cannot start) — see "Limits of this audit" below.

## Limits of this audit (read first)

Update (round 2): the previously blocked files are now read (see "Round 2 findings"). The browser repro is **still not run**: Playwright's Chromium cannot start in this sandbox (`libnss3`, `libnspr4`, `libnssutil3`, `libsmime3` and `libasound` are missing for all three builds in `~/.cache/ms-playwright`; installing them needs sudo). No throwaway session was created, because it would be useless without the browser. **Nothing was written to the DB in either round**; the only DB access was SELECT.

- No browser repro, Network capture or before/after row snapshots yet. So **no refresh or missing-row cause below is "confirmed"**; the statements marked *verified in code* are certain, the rest are hypotheses.
- Not read: `DeleteExerciseAction` internals, `x-form-modal` lines 120+, `AssertExerciseAssignableAction`.
- `storage/logs/laravel.log` (250 MB) has nothing about session exercises or Livewire. The latest ERRORs are scheduler failures on missing tables `admin_export_requests` / `physio_export_requests`. Unrelated.

## Round 2 findings (verified in code)

1. **Closed-case guard never redirects.** `GuardsClosedPhysioCase.php:19-28`: `assertCaseOpenForMutation()` only calls `notifyError()` and returns `false`. Suspect 2.5 is **ruled out**; checklist item 4 is now a firm **No**.
2. **Form rules cannot bounce the page.** `SessionFormRules.php:92-103`: `exercise_id` required, integer, `exists:exercise,id`; sets 1-20; reps 1-500; duration 1-86400; weight 0-1000; strings max 255/1000. Failures raise a Livewire validation error (messages `:108-122`), never a redirect. One note: the visible `@error` blocks sit inside the `wire:ignore` form (`add-session-exercise-modal.blade.php:10`), so server-side error messages may not render (browser check still needed).
3. **Draft helpers exist only if the mixin is applied.** `public/js/filament/filament/modal-draft.js:176-277` defines `${prefix}DraftQueueSave`, `DraftAccidentalClose`, `DraftHandleSaved`, `DraftPrepareOpen` and others as methods returned by `theralinkModalDraftMixin(...)`, which the child merges in its `init()` (`session-exercise-log-modal.blade.php:75-114`) via `Object.assign(this, …)`. They do not exist on the **fallback** x-data object (`:14-46`). With the fallback, `x-on:input.debounce…="addExerciseDraftQueueSave($wire)"` (`add-session-exercise-modal.blade.php:22-23`), `alpine-close-method="addExerciseDraftAccidentalClose($wire)"` (`:5`) and `x-on:click="… addExerciseDraftCancel($wire)"` (`:269`) throw ReferenceError. The Cancel and backdrop close would also do nothing. Whether the fallback is actually used depends on script ordering; this is the first thing to read in the browser Console. `modal-draft-js.blade.php:2-12` loads the mixin script with `data-navigate-once`, with a comment about "undefined on first open", so the ordering problem is known.
4. **Selected session is restored ONLY from the URL.** `PatientCaseDetail.php:142-176` `mount()` → `resolveInitialSelectedSession()` (`:~385-392`) reads `request()->query('session_id')` (encrypted, `optionalEncryptedSessionIdFromQuery`, `:~395-415`). `$selectedSessionId` (`:81`) and `$cachedSessionIds` (`:84`) have no `#[Url]`, session storage or default. **After any full reload without `?session_id=`, no session is selected and no `CaseSessionPanel` is mounted** (`detail.blade.php:1317` `@if ($selectedSessionId !== null)`). There is no "latest session" fallback. The user sees the case page with no session open and may open another one, which reads like "my exercises are gone".
5. **A native submit would also lose the case.** `patient_id`/`case_id` come from the query (`decryptPatientId()`/`decryptCaseId()`, `mount()` `:145-146`). The form has no named inputs and no `action`, so a native GET navigates to the same path with an **empty query string** (`…/case?`). `mount()` would then fail to decrypt the ids. Expected result: error or 404 rather than a page with missing rows. This is a prediction, to be checked in the browser; if the user's refresh lands on a normal page, the refresh is probably not a native form GET and 419 (suspect 2.3) moves up.

## Round 3: selection vanishes for certain exercises ("Band Hip Lift")

Staging symptom: picking certain exercises clears the selection. The Livewire response then carries `exerciseForm_exercise_id: null` and the error "Please select an exercise." It is deterministic per exercise.

**Status: the mechanism is verified in code; the trigger for "Band Hip Lift" is NOT confirmed.** I have no staging DB access, and the row does not exist locally. The local `exercise` table has 17 rows (ids 1-12, 1125-1129), none named "Band Hip Lift", and no soft-delete column. A staging SELECT is needed (queries below).

### R3.1 What runs when `exerciseForm_exercise_id` changes, and what can clear or reject it

The message "Please select an exercise." is only the `required` rule (`SessionFormRules.php:111`). The `exists` failure says "The selected exercise is invalid." (`:112`). Not-assignable and duplicate errors have their own texts. So **the server received null**. Nothing on the server turns a valid id into null during an update.

Server side, `SessionExerciseLogModal`:
| Path | Can reject or clear? | Evidence |
|---|---|---|
| `updated()` → `validateCreateExerciseProperty()` | No; only handles `createDocuments*` / `createData.*` | `SessionExerciseLogModal.php:248-252`; `ManagesPhysioExerciseCreateForm.php:78-93` |
| `updated()` → `validateOnly(exerciseForm_exercise_id)` | Rejects only: `required`, `integer`, `exists:exercise,id`. Never clears. `exists` passes for any row, active or not, any owner. | `SessionExerciseLogModal.php:254-262`; `SessionFormRules.php:95` |
| `#[Validate]` attributes | None on this component | `SessionExerciseLogModal.php:55-67` |
| `resetCreateExerciseForm()` | **Clears to null.** Called from `mount()`, after a successful save, and by the client on modal open when no draft exists | `:287-298`, `:108`, `:339`; blade `:121-125` |
| `assertAssignable()` / `assertNoDuplicateExercise()` | Reject, **only in `saveExercise()`**, with different messages. Not run on select. | `:314-318`; `SessionExerciseService.php:39,102-112` |
| `searchSessionExerciseOptions($q)` | Does not touch the id; sets `exercisePickerSearch` and returns rows | `:210-221` |

Client side, `add-session-exercise-modal.blade.php`:
| Path | Can clear? | Evidence |
|---|---|---|
| `resetIfMissing()` | **Sets `selectedId = null` when the selected id is not in `options`.** `selectedId` is `@entangle(...).live` (`:40`), so the null is pushed to the server at once. That server request then fails `required` and gives exactly the symptom. | `:56-62` |
| … called from `x-init` | Once, on combobox init | `:75` |
| … called after `refreshOptions()` resolves | Every time a search response arrives | `:63-73` |
| `refreshOptions()` reads `this.query` **when the debounce fires**, not when the user typed | `:64`, debounced 300 ms at `:123` | |
| `select(row)` sets `query = ''` | Via x-model, without an input event, so it does not cancel a pending debounced call | `:51-55` |
| Draft restore / cancel | Can set or reset fields on open or cancel, not on select | `modal-draft.js:204-262` |

### R3.2 Most likely mechanism: debounce race in `refreshOptions()` (verified in code)

1. The therapist types "band hip". Each keystroke resets a 300 ms debounce (`:123`).
2. Within 300 ms of the last keystroke they click "Band Hip Lift" in the list currently shown. `select()` sets `selectedId` and **`query = ''`** (`:52-54`). The entangle pushes the id to the server.
3. The pending debounce fires. `refreshOptions()` reads `this.query`, which is now `''`, and calls `searchSessionExerciseOptions('')` (`:64-66`).
4. With an empty search the server returns the **default top-40 list**: pinned first, then by name, `limit 40`, assigned exercises removed (`ExerciseRepository.php:286-310`; `EXERCISE_PICKER_LIMIT = 40`, `SessionExerciseLogModal.php:71`).
5. If the chosen exercise is **not in that top-40 list**, `resetIfMissing()` sets `selectedId = null` (`:69`, `:56-62`). The entangle pushes null, `updated()` runs `validateOnly`, and the response shows null plus "Please select an exercise."

Why it looks deterministic per exercise:
- Exercises inside the unsearched top 40 always survive step 5.
- Exercises that can only be reached by searching (beyond position 40 in pinned/name order) are cleared whenever the user clicks quickly after typing.

Why it cannot reproduce locally: there are only 17 exercises locally, so every one is in the top 40.

The "panel re-render" the user sees is the child's own round trips: the entangle update, the `searchSessionExerciseOptions` call, and the null push, each re-rendering `SessionExerciseLogModal`.

A second path gives the same message without the race: **Enter in the search box** submits the form (`:116` is inside the `<form>`, `.prevent` at `:11`). `saveExercise()` then validates with nothing selected, which also yields "Please select an exercise." (`SessionExerciseLogModal.php:309-312`).

### R3.3 Picker vs. server conditions: can the picker offer something the server rejects?

| Condition | Picker query | Server | Mismatch? |
|---|---|---|---|
| Inactive (custom `is_active`, admin-inactive default, therapist override, library mode) | `physioLibraryBaseQuery` + `whereEffectiveActive` (`ExerciseRepository.php:294-297`) | `isAssignableByPhysio` uses the **same** base query + `whereEffectiveActive` (`:457-462`) | **No at query time.** Only a stale client list could offer a since-deactivated exercise, and that fails at save with the not-assignable message, not "Please select". |
| Another therapist's private exercise | Excluded by base query (`:594-598`) | Same | No |
| Soft deleted | No `deleted_at` column, no `SoftDeletes` | — | Not applicable |
| `target_munscle` / `difficulety_klevel` enum or null | Picker selects only `id, name` (`:295`); model casts only `source_exercise_id`, `is_active`, `is_default` (`Exercise.php:42-49`) | Not validated on select | **No** |
| Already assigned to this session | Filtered **server side at render/search time** only (`SessionExerciseLogModal.php:172-193`) | Rejected at save (`SessionExerciseService.php:102-112`) | **Yes, via stale list.** See R3.4. Fails with "already assigned", not "Please select". |

### R3.4 Do already-assigned exercises stay selectable? (verified in code)

**Yes, until the user searches or reloads.**
- `options` is evaluated once from `@js($availableExercisesForCreate …)` when the combobox's `x-data` initialises (`add-session-exercise-modal.blade.php:41-44`).
- The whole `<form>` is `wire:ignore` (`:10`), so re-renders never replace it. The `wire:key` md5 at `:35` has no effect inside an ignored subtree.
- Re-opening the modal only flips `createExerciseModalOpen` (`session-exercise-log-modal.blade.php:115-126`). Options are not re-read.
- After adding X, X stays in the unsearched list. Picking it again sends a valid id: `updated()` passes, and `saveExercise()` then fails with "This exercise is already assigned to the session." That is a real bug, but **not** this symptom. Typing a search refreshes `options` from the server, which drops assigned ids.

### R3.5 SELECTs needed on staging to confirm (none run; no staging access)

Replace `:therapist` and `:session`. Read-only:

```sql
-- 1. The row(s) and duplicates by name (custom copies of defaults share names via source_exercise_id)
select id, name, is_default, is_active, user_id, source_exercise_id, target_munscle, difficulety_klevel
from exercise where name ilike '%band hip lift%';

-- 2. Is it already assigned to the session where it fails?
select id, exercise_id from session_exercise where session_id = :session;

-- 3. Its rank in the unsearched picker order (pinned desc, name, id) among effectively-active rows.
--    > 40 confirms R3.2. Compare with an exercise that works.
--    (Run the picker query from ExerciseRepository.php:286-310 with limit removed and row_number() over that order.)
```

Expected if R3.2 is right: "Band Hip Lift" ranks above 40 in that order (or is excluded from the top 40 by pinned rows), and a working exercise ranks at or below 40. If it ranks within 40 and is not assigned, R3.2 is wrong; the next suspect is the Enter-to-submit path, and a HAR capture of the failing selection is needed.

### R3.6 Fix scope for Phase 2 (no code)

- `refreshOptions()`: capture the query at keystroke time, cancel the pending debounce in `select()`, and ignore out-of-order responses.
- `resetIfMissing()`: never null a selection just because a later search list does not contain it (keep `selected` cached separately from `options`).
- Enter in the search input: `keydown.enter.prevent` (select the highlighted row, never submit).
- Stale options: refresh `options` on modal open and after `session-exercises-changed`, or move the list out of `wire:ignore`.
- Regression tests: an Alpine/browser test for "select after fast typing keeps the id"; a Livewire test that `set('exerciseForm_exercise_id', id)` for an exercise outside the top 40 keeps the id and has no errors.

## Addendum to the repro plan (from review)

Use a throwaway session with 5-6 exercises plus a 12+ one. Add three exercises back to back without waiting for the modal to close; after each add record: DB row count and ids, whether a full reload happened (URL query string, first request type and status), and which session is selected afterwards. Then check whether a native reload can abort an in-flight `saveExercise` request and which of the added rows persisted.

Predictions from code, to be confirmed or refuted:
- Re-clicking "Add exercise" while `createExerciseSubmitting` is true is ignored (`add-session-exercise-modal.blade.php:12`), and the fieldset is disabled (`:21`). But the modal is closed by the `close-add-session-exercise-modal` browser event, and the flag resets to `false` in `.finally` (`:15`). "Fast back to back" adds are therefore serialised per component by Livewire, not truly parallel.
- A reload mid-request does not roll back: PHP finishes `saveExercise` after the client disconnects unless `ignore_user_abort` is off and the script is killed before the INSERT. So an add that already reached the server persists; one that never left the browser does not.
- Duplicate adds are rejected by the unique index plus `assertNoDuplicateExercise`; no row is ever replaced.

## 1. Flow map

Host page: `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` → `resources/views/filament/physio/patients/cases/detail.blade.php`.
(`PatientSessionDetail.php:43` only redirects to the case page with a session selected; covered by `CaseSessionEmbedTest.php:200`.)

| Step | File:lines |
|---|---|
| Case page mounts one `CaseSessionPanel` per cached session id | `cases/detail.blade.php:1315-1340` (`@foreach ($cachedSessionIds …)`, key `'session-'.$cachedSessionId`) |
| Panel (table, toolbar, Alpine root) | `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php`; `livewire/case-session-panel.blade.php` (744 lines; Alpine root `:2-20`, table `:465-600`) |
| Panel mounts child modal component at the end | `case-session-panel.blade.php:662-668` — `SessionExerciseLogModal`, `key('session-exercise-log-modal-'.sessionId)`, wrapped in `wire:key` div; skipped on closed case (`@unless ($isCaseClosed)`) |
| Toolbar → open modal | `case-session-panel.blade.php:170-185`: finds the child via `[data-session-exercise-log-modal="<id>"]`, calls `child.call('prepareAddExerciseModal')` |
| Child component | `app/Filament/Physio/Patients/Livewire/SessionExerciseLogModal.php` |
| `prepareAddExerciseModal` → dispatches browser event `add-session-exercise-modal-opened` | `SessionExerciseLogModal.php:228-236` |
| Child root + Alpine state (`createExerciseModalOpen`, `createExerciseSubmitting`) | `livewire/session-exercise-log-modal.blade.php:11-52` (root x-data, with a **fallback object** if `window.physioSessionExerciseLogModalPage` is not yet defined), `@script` `:53-140` |
| Modal markup | `sessions/partials/add-session-exercise-modal.blade.php` (inside `<x-form-modal>`) |
| `<form wire:ignore x-on:submit.prevent=…>` → `$wire.saveExercise()` | `add-session-exercise-modal.blade.php:9-17` |
| Submit button | `:273` `type="submit"`. Cancel `:265` `type="button"` |
| Combobox (Alpine, `@entangle('exerciseForm_exercise_id').live`, `searchSessionExerciseOptions`) | `add-session-exercise-modal.blade.php:33-160`; server `SessionExerciseLogModal.php:210-221` |
| `saveExercise()` | `SessionExerciseLogModal.php:300-343`: guard → `ensureSession()` → `authorize('update')` → `validate` → `assertAssignable` → DTO → `SessionExerciseService::add` |
| Service | `app/Domains/Sessions/Services/SessionExerciseService.php:28-51` (`assertCaseOpenForSession`, bounds check, `assertNoDuplicateExercise`, then repository) |
| Repository write | `app/Domains/Sessions/Repositories/SessionExerciseRepository.php:27-30` — `SessionExercise::create($attributes)` (single INSERT) |
| No Action class in this path | `app/Domains/Sessions/Actions` does not exist; the component calls the Service directly. `AddExerciseToSessionActionTest` name is historical. |
| After save | `SessionExerciseLogModal.php:339-342`: `resetCreateExerciseForm`, notify, `dispatch('session-exercises-changed')`, `dispatch('close-add-session-exercise-modal')` |
| Panel reacts | `ManagesSessionPanelExercises.php:69-74` `#[On('session-exercises-changed')]` → `unset($this->exercises); $this->exercisePage = $this->exercisesLastPage;` |
| Table data | `ManagesSessionPanelExercises.php:76-108` (`listForSession`, paginate by slice, `exercisePerPage = 10`); repo `SessionExerciseRepository.php:18-25` (`where session_id … orderBy id`, **no limit**) |
| Row keys | `case-session-panel.blade.php:469,539,565` — `wire:key="session-exercise-row-{{ $ex->id }}[-edit|-delete]"` (stable, id-based) |

### Which session does the modal target?

- `SessionExerciseLogModal::$sessionId` is `#[Locked]` (`:52-53`), set only in `mount()` (`:104-106`) after patient → case → session ownership checks (`:77-102`).
- The id arrives as a child component prop from `CaseSessionPanel::$sessionId` (`#[Locked]`, `:54-55`), itself mounted from `$cachedSessionId` on the case page (`detail.blade.php:1334`).
- There is **no "latest session" default** in the write path. `saveExercise()` uses `$session->id` from `$this->session`, re-fetched by the locked id (`:136-149`, `:306`).
- Encrypted ids (`EncryptedId`) exist only on the panel for URL building (`CaseSessionPanel.php:112-114`). The write path never decodes anything.

## 2. Refresh: root cause (not confirmed — ranked suspects)

### Checklist

| # | Question | Answer / evidence |
|---|---|---|
| 1 | Modal inside a `<form>` with no prevent? | **No (as written).** `add-session-exercise-modal.blade.php:11` has `x-on:submit.prevent`. But this is the only thing stopping a native submit: the form has no `method`/`action`, so an unbound handler submits a GET to the current URL. No `wire:submit` fallback. |
| 2 | Button `type=submit` + click handler both firing? | **No double fire.** `:273` is `type="submit"` with no click handler; Cancel is `type="button"`. |
| 3 | Enter in the search input submits the form? | **Yes in principle, handled.** The search input (`:116`) is `type="search"` inside the form, so Enter fires `submit`. `.prevent` swallows it and runs `$wire.saveExercise()`. Pressing Enter inside the search box therefore **saves the form**, not just searches (UX bug even when it works). If the handler is not bound, Enter is a native GET. |
| 4 | Server redirect or JS reload after save? | **No** in this path. `saveExercise()` has no redirect (`:300-343`). `grep` of `app/Filament/Physio` and `resources/views/filament/physio` finds redirects only in unrelated pages (`PatientCaseDetail.php:708` is `deleteCase`). `assertCaseOpenForMutation()` does not redirect (verified, round 2). |
| 5 | Dispatched event triggers a reload listener? | **No.** `session-exercises-changed` is handled only by `refreshSessionExercises` (`ManagesSessionPanelExercises.php:69`). `close-add-session-exercise-modal` is handled at `session-exercise-log-modal.blade.php:49`. No reload listener found. |
| 6 | Select inside `wire:ignore`? | **Yes.** The whole `<form>` is `wire:ignore` (`:10`). Consequences: (a) the combobox `wire:key` at `:35` (md5 of available ids) is meaningless, because morph never touches it and options are never refreshed server-side after a save; (b) `x-data` inside it is evaluated once; (c) `wire:model.blur` on Sets/Reps/etc. still works but nothing re-renders `@error` blocks inside the ignored region — **validation messages inside the form may never appear** (to verify in browser). The same `<form wire:ignore>` pattern is used in `pages/partials/exercise-form-modal.blade.php:9`. No double request observed in code. |

### Ranked suspects for the full-page refresh

1. **Submit handler not bound when the user submits (most plausible).** The root `x-data` (`session-exercise-log-modal.blade.php:14-46`) uses a fallback object when `window.physioSessionExerciseLogModalPage` is undefined. That function is defined in an `@script` block (`:53-140`) that runs after the component's first Alpine init. The fallback has no `init()`, so the draft mixin is never applied. Handlers such as `addExerciseDraftQueueSave($wire)` (`add-session-exercise-modal.blade.php:22-23`) and `addExerciseDraftAccidentalClose($wire)` (`:5`) are then undefined and throw. A throwing expression in the form's Alpine init can leave the `submit.prevent` listener unregistered. Then the browser does a native GET, which gives exactly "page refreshes, no error shown". Panel comment `case-session-panel.blade.php:659-661` already records past trouble with deferred or remorphed nested mounts. **Needs the browser console to confirm.**
2. **Nested-component remorph.** The child is nested in `CaseSessionPanel`, and the panel re-renders on `session-exercises-changed`, payment, and so on. When a re-render replaces the child's DOM, Alpine must re-init `<form wire:ignore>`. Same failure shape as (1), but on the second add in a session.
3. **Livewire "page expired" (419) reload.** Livewire 3 reloads the page when a request returns 419 (session or CSRF expiry; long-lived modal). No error shown. Would not be reproducible on a fresh session. Check the Network tab for a 419 on `/livewire/update`.
4. **Event fan-out across cached panels.** `session-exercises-changed` is a global Livewire event, and the case page mounts a panel per cached id (`detail.blade.php:1315-1340`; `CaseSessionEmbedTest.php:105` says the cache is selected-only, so this may be inert today). Cheap to verify.
5. ~~Closed-case guard redirect~~ — ruled out in round 2.

## 3. Missing exercises: root cause (not confirmed — ranked suspects)

### Checklist

| # | Question | Answer / evidence |
|---|---|---|
| 1 | `sync()` / `syncWithoutDetaching()`? | **No.** Only `SessionExercise::create` (`SessionExerciseRepository.php:29`). `WorkoutSession::sessionExercises()` is `hasMany` (`WorkoutSession.php:69-72`), not `belongsToMany`. |
| 2 | Delete-all-then-reinsert? | **No** in the add path. `remove()` deletes a single model (`SessionExerciseRepository.php:39-42`). I did not find a bulk `where(session_id)->delete()` in `app/` for the add path; `SessionAssignedTemplates` (template assignment) was not audited — see Phase 2 scope. |
| 3 | Write array built from stale component state? | **No.** The write is a single row from the form. The list is re-queried per render (`ManagesSessionPanelExercises.php:76-84`, no limit, no cache beyond the request). |
| 4 | Duplicate exercise in one session collapsing? | **Cannot happen by design.** Unique index `(session_id, exercise_id)` exists (migration `2026_04_29_000024…:28`; confirmed in the DB, index `session_exercise_session_id_exercise_id_unique`). `assertNoDuplicateExercise` (`SessionExerciseService.php:102-112`) turns it into a field error. Adding an already-assigned exercise should show an error, not replace anything. The picker also filters assigned ids (`SessionExerciseLogModal.php:172-193`). |
| 5 | Wrong session resolved? | **No evidence.** The id is locked and re-validated (see §1). |
| 6 | Stable `wire:key` per row? | **Yes** (`case-session-panel.blade.php:469,539,565`, id-based). Not a morph-key problem. |
| 7 | Native submit + Livewire request racing? | Possible only if suspect 2.1 happens. A native GET reload while a Livewire `saveExercise` is in flight would at worst lose the **new** row, not delete old ones. Not a deletion mechanism. |
| 8 | Observers or cascades deleting rows? | **Observer: no.** `SessionExerciseAnalyticsObserver` only busts the analytics cache (`:27-51`). **Cascades: yes, by FK.** `session_exercise.session_id` → `workout_sessions` and `session_exercise.exercise_id` → `exercise` are both `cascadeOnDelete` (migration `:16-17`). Deleting a library exercise would remove it from every session; `DeleteExerciseAction` / `ExerciseCannotBeDeleted` appear to guard this (**not read**). |
| 9 | Therapist-scoped exercise list dropping rows? | **No for the table.** `listForSession` is by `session_id` only, then `with('exercise')`. The therapist scope applies only to the picker (`ExerciseRepository::paginateOrSearchForPhysioSessionPicker`, `:286-310`) and never feeds a write. If an assigned exercise is later hidden or deactivated, the row still shows (`ExerciseAssignGuardTest.php:190`). |

### Ranked suspects — "some assigned exercises are gone after the refresh"

The code has no path that deletes rows on add, so the strongest explanation is that rows are **not deleted, only not shown**:

1. **Pagination (strongest).** The table pages in memory with `exercisePerPage = 10` (`ManagesSessionPanelExercises.php:58-60,101-108`). After a successful add, `refreshSessionExercises()` jumps to the **last page** (`:73`), so earlier rows seem to vanish. A full browser reload resets `exercisePage` to 1 and the number of visible rows changes again. Either way a session with more than 10 exercises will "lose" some in the UI without a single DELETE. The `# ` column (`blade:567`) renumbers by page offset, which makes it look worse. The user's "not all of them, only some" matches this.
2. **Row visible but unrecognisable.** `$ex->exercise?->name ?? '—'` (`blade:570`): if the library exercise was deleted or hidden, the row renders as "—". Would look like a missing exercise. Unlikely, since the FK cascades when the exercise is deleted.
3. **A genuine delete elsewhere** (template assignment or remove flow), not the add path. Only data can tell; see the repro plan.
4. **Native GET reload (suspect 2.1) racing a not-yet-committed INSERT** — loses the newly added row only.

I found no `sync`, delete-then-insert, or stale-array write anywhere in the add path.

## 4. Repro evidence

**Not collected.** Needed: (1) pick a session with more than 10 exercises (e.g. check `select session_id, count(*) from session_exercise group by 1 having count(*) > 10`; currently the top sessions have only 3 rows each, so **the local data cannot show the pagination hypothesis as is**); (2) snapshot `session_exercise` ids before/after (SELECT only); (3) DevTools Network (`/livewire/update` vs. a document GET) and Console (Alpine ReferenceError at modal open); (4) tail `laravel.log` during the run.

What was verified in the DB (SELECT only, read-only transaction): 202 `session_exercise` rows across 98 workout sessions; max 3 per session; unique index `(session_id, exercise_id)` and PK are the only indexes.

## 5. Tests

Existing coverage:
- `tests/Unit/Domains/Sessions/Actions/AddExerciseToSessionActionTest.php:27,49,69,87` — add, persist, return type, nullable fields.
- `tests/Feature/Filament/Physio/ExerciseAssignGuardTest.php:80-230` — assign through `SessionExerciseLogModal`, forged ids, deactivated exercises, picker, swap.
- `tests/Feature/Filament/Physio/CaseSessionEmbedTest.php:285` (duplicate → field error), `:322` (picker ordering), `:105` (panel cache eviction).
- `ClosedCaseReadOnlyTest.php`, `CrossTenantIdorProtectionTest.php` (guards); `UpdateExerciseInSessionActionTest`, `RemoveExerciseFromSessionActionTest`.

Not covered:
- Adding an exercise **preserves all existing rows and ids** for the session (no test asserts row ids/count before vs. after).
- Adding with more than `exercisePerPage` (10) rows: page after `session-exercises-changed`, and that every row is reachable.
- `saveExercise()` asserts **no redirect** (`assertNoRedirect`) and dispatches `session-exercises-changed` + `close-add-session-exercise-modal`.
- Isolation: adding to session A never touches session B's rows.
- Any browser-level test that the Add form is submitted via Livewire and not a native GET (no Browser/Dusk test for this modal).
- Enter in the search input.

## 6. Proposed Phase 2 fix scope (no code)

1. **Confirm first** (needs your OK for the write-producing repro): reproduce on a seeded session with more than 10 exercises; capture Console + Network. This decides between "pagination illusion" and "real deletion", and between "handler unbound" and "419".
2. **Refresh hardening (if 2.1/2.2 confirmed):**
   - Remove `wire:ignore` from the `<form>`, or scope it to the combobox only.
   - Stop depending on the `window.physioSessionExerciseLogModalPage` timing; make the fallback x-data complete, or guard `addExerciseDraft*` calls with `typeof … === 'function'`, as `:49-50` already does.
   - Make the form safe without JS: `method="post"`/`action="#"` is not enough; use `wire:submit.prevent="saveExercise"` as the server-driven path and keep Alpine only for the busy state.
   - Stop Enter in the search input from submitting (`x-on:keydown.enter.prevent`).
3. **Missing rows (if pagination confirmed):** after add, keep the user's page (or go to the new row's page and say so); consider showing "Showing 1-10 of N" more prominently, or default `exercisePerPage` higher. Do **not** change the write path.
4. **If a genuine delete is found:** fix at the source (then audit `SessionAssignedTemplates` and the exercise-delete cascade).
5. Out of scope here: scheduler errors from missing export tables.

## 7. Proposed regression tests (Pest)

1. `SessionExerciseLogModal::saveExercise` on a session with existing rows → ids and count of old rows unchanged, new row added, `assertNoRedirect`, dispatches both events.
2. Same, for two sessions of one case → the other session's rows untouched.
3. `CaseSessionPanel` with 12 exercises: after `session-exercises-changed`, `effectiveExercisePage` is deterministic and every row is reachable via `gotoExercisePage` (locks the intended pagination behaviour).
4. Duplicate add leaves rows untouched and adds a field error (extend `CaseSessionEmbedTest.php:285` with a before/after row assertion).
5. Closed case: `saveExercise` writes nothing.
6. Browser smoke (if Browser suite is available): open modal, press Enter in search, assert no document navigation and the request goes to `/livewire/update`.
