# Patient Portal — Progress & Session Visualization Upgrade: Phase 1 Recon

**Date:** 2026-09-09  
**Scope:** Read-only. No edits made.  
**Purpose:** Verify schema, exact file paths, pain-trend logic location, extraction feasibility, and current rendering state before Phase 2 implementation.

---

## 1. Schema — exact column names confirmed

### `workout_sessions`

| Column | Type | Nullable | Notes |
|---|---|---|---|
| `id` | bigint PK | — | |
| `injury_id` | FK → `injuries.id` | no | cascade delete |
| `therapist_id` | FK → `users.id` | no | cascade delete |
| `session_date` | date | no | |
| `pain_level_before` | unsignedTinyInteger | yes | 0–10 |
| `pain_level_after` | unsignedTinyInteger | yes | 0–10 |
| `progression_evaluation` | text | yes | encrypted |
| `duration_minutes` | unsignedInteger | yes | |
| `notes` | text | yes | encrypted |
| `feedback` | text | yes | encrypted (added 2026-08-30) |
| `treatment` | text | yes | encrypted (added 2026-08-30) |
| `created_at` / `updated_at` | timestamps | — | |

**Sources:** `database/migrations/2026_04_29_000016_create_workout_sessions_table.php`, `database/migrations/2026_08_30_000002_add_feedback_and_treatment_to_workout_sessions_table.php`

**⚠ CRITICAL — No `status` column.** There is no `status` (Planned/Completed/Cancelled) column on `workout_sessions` in any migration, past or present. The PRD's references to session status, "dot color by status," "completion rate" derived from session status, and a three-state (Planned/Completed/Cancelled) lifecycle are all **incorrect for this codebase**. This column has never existed. Downstream scope impacts are itemised in §8.

### `session_exercise`

| Column | Type | Nullable | Notes |
|---|---|---|---|
| `id` | bigint PK | — | |
| `session_id` | FK → `workout_sessions.id` | no | cascade delete |
| `exercise_id` | FK → `exercise.id` | no | cascade delete |
| `reps` | unsignedInteger | yes | |
| `sets` | unsignedInteger | yes | |
| `weight` | decimal(8,2) | yes | kg |
| `duration_seconds` | unsignedInteger | yes | |
| `eequipment` | string | yes | intentional typo — do not rename |
| `notes` | text | yes | |
| `created_at` / `updated_at` | timestamps | — | |

**No per-exercise completion / adherence flag exists.** `session_exercise` has no boolean or status column indicating whether an exercise was performed. "Adherence" can only be approximated at the session level (if the session even had exercises recorded), not per exercise.

**Source:** `database/migrations/2026_04_29_000024_create_session_exercise_table.php`

### `exercise` table typos (for reference — on the parent exercise record, not on `session_exercise`)

`target_munscle` and `difficulety_klevel` exist on the `exercise` table. These do not appear in session exercise display logic but must not be corrected if touched.

---

## 2. Pain-trend computation — where it lives on the physio side

**Class:** `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php`  
**Method:** `painChartPayload()` (lines 357–390)

```
public function painChartPayload(): array
{
    $sessions = $this->sessions
        ->sortBy([['session_date', 'asc'], ['id', 'asc']])
        ->values();

    $points = [];

    foreach ($sessions as $session) {
        $before = $session->pain_level_before;
        $after  = $session->pain_level_after;

        if ($before === null && $after === null) {
            continue;               // ← skip sessions with NO pain data
        }

        $points[] = [
            'label'       => $session->session_date?->format('M j') ?? '—',
            'ordinal'     => (int) ($session->getAttribute('case_ordinal') ?? 0),
            'before'      => $before !== null ? (int) $before : null,
            'after'       => $after  !== null ? (int) $after  : null,
            'progression' => filled($session->progression_evaluation)
                                 ? (string) $session->progression_evaluation
                                 : null,
        ];
    }

    return [
        'hasChart' => count($points) >= 2,   // ← gate: 2 sessions with ANY pain value
        'points'   => $points,
    ];
}
```

**Gate condition (exact):** `count($points) >= 2`, where a point is any session where at least one of `pain_level_before` / `pain_level_after` is not null. This is NOT tied to session status (which doesn't exist). Phase 2A must use this exact gate.

**What the physio UI actually renders:**  
The payload is serialised as JSON in a `<script type="application/json" id="pcd-pain-chart-payload">` element (detail.blade.php line ~948). A client-side Chart.js script draws a line chart on `#pcd-pain-chart-canvas`. There are NO dot-colored timeline markers or colored pain bars — the pain visualization is a single Chart.js line chart (two series: before / after).

**⚠ There is no "dot color by status" or "pain bar color-coding" (>=7 red, >=4 amber, else green) anywhere on the physio side.** The PRD describes a pattern that does not exist in the current physio implementation. The physio session carousel cards (`pcd-session-card`) show ordinal number, date, duration, and raw pain values as text — no color-coding.

---

## 3. Patient-side case detail — exact paths and current rendering

### PHP class
`app/Filament/Patient/Pages/CaseDetail.php`

- Route slug: `case/{encryptedInjuryId}`
- Sessions loaded: `injury.workoutSessions` eager-loaded with `sessionExercises.exercise` and `sessionExercises.exercise.documents`, ordered `session_date ASC, id ASC` in the eager-load, then **re-sorted DESC** in Blade for display.
- No separate patient session-detail page exists. Session detail is a modal (Alpine `exercisesModalOpen`) opened via the "Exercises" button on each session row.

### Blade view
`resources/views/filament/patient/pages/case-detail.blade.php`

#### Session list — outer level (table + mobile card)
Both the `<table>` (desktop) and `.cd-session-cards` (mobile) show per-session rows with:
- Date, duration, **comma-joined exercise names**, payment badge
- Action buttons: View report, Download PDF, Exercises (opens modal)

The comma-join is computed inline:
```php
$exerciseNames = $session->sessionExercises
    ->map(fn ($se) => $se->exercise?->name)
    ->filter()
    ->implode(', ');
```
This IS the "plain comma-joined exercise name string" the PRD refers to.

#### Session exercises modal (already rich — CONFIRMED)
When the "Exercises" button is clicked, `openExercisesModal(sessionId)` opens an Alpine modal. Inside, each `sessionExercise` is rendered with:
- Exercise name (`$exercise->name`)
- Stat chips: **sets** (if not null), **reps** (if not null), **duration_seconds** (if not null), **weight** (if not null)
- `eequipment` paragraph (if filled) — reads the intentional typo column correctly
- `$sessionExercise->notes` (exercise-level notes, if filled)
- Attachments (video URL + documents with signed URLs)

**Phase 2C is substantially already done for exercise detail.** The exercises modal at lines 287–459 is the canonical rich-exercise display.

#### What is NOT shown to the patient anywhere (confirmed)
- `workout_sessions.notes` (session-level therapist notes) — **not rendered anywhere in the patient blade**
- `workout_sessions.feedback` — not rendered
- `workout_sessions.treatment` — not rendered
- `workout_sessions.progression_evaluation` — not rendered

---

## 4. Session status values — CRITICAL FINDING

There are **no session status values** in this codebase. The column does not exist.

The word "status" in the physio blade refers exclusively to **case/injury status** (`injuries.status`: `active`, `on_hold`, `closed`), not session status. The Livewire check `$case->status === 'closed'` guards mutations on closed cases.

**Consequence for 2B:** "Dot color by status (Planned/Completed/Cancelled)" cannot be built — the data does not exist. See §8 for proposed substitutes.

**Consequence for 2A:** "Completion rate derived from session.status" cannot be built. The only meaningful completion-adjacent stat is total session count, or count of sessions that have recorded pain data.

---

## 5. Per-exercise completion / adherence flag

`session_exercise` has no adherence/completion boolean. Confirmed from migration. Session completion can only be approximated as: "a session exists = a session was performed." There is no concept of "planned but skipped exercise." This aligns with the PRD's own note; recording it here for completeness.

---

## 6. Extraction feasibility — `painChartPayload()` to a shared service

### Facts
- The method is 33 lines, standalone logic operating on a `Collection<WorkoutSession>`.
- It is called in Blade via `$this->painChartPayload()` on the physio `PatientCaseDetail` page.
- **Tests call it directly:**
  - `tests/Feature/Filament/Physio/CaseSessionEmbedTest.php` at lines 582, 618, 644, 677 — four test cases call `->instance()->painChartPayload()` via Livewire's test helper.
- `PatientInjuriesTherapistScopingTest` (`tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php`) tests only injury scoping/filtering, not pain chart computation. Extraction does not affect it.

### Verdict: **Duplicate rather than extract**

Extraction is low-risk technically (the method is pure: Collection in → array out), but the four `CaseSessionEmbedTest` cases call `->instance()->painChartPayload()` directly on the physio Page class. If the method is removed or delegated without keeping the same public signature, those tests fail. Options are:

**Option A — Duplicate (recommended):** Copy the logic to a new `PainProgressionService::buildChartPayload(Collection $sessions): array` in `app/Domains/Sessions/Services/`. Patient side calls the service. Physio side is untouched. Zero test risk. Tiny maintenance burden (the logic is 33 lines and unlikely to diverge). Flag this duplication in commit comments.

**Option B — Extract + keep thin wrapper:** Move logic to `PainProgressionService`, have `PatientCaseDetail::painChartPayload()` call it. Tests still pass (method stays on class). Slightly cleaner, but changes physio-side production code unnecessarily for a read-only patient feature.

**Decision needed:** This recon recommends **Option A (duplicate)** per the PRD's own "flag the choice" instruction. The risk of touching physio-side production code for a patient-only read feature is not justified when the logic fits in a 33-line service method.

---

## 7. Patient session detail page — separate or modal?

**No separate `PatientSessionDetail.php` exists.** The patient panel has five pages:
- `CaseDetail.php` (confirmed active, slug `case/{encryptedInjuryId}`)
- `Profile.php`
- `Reports.php`
- `TherapistDetail.php`
- `Notifications.php`

Session detail is exclusively an Alpine modal inside `case-detail.blade.php`. The "View report" and "Download PDF" links open a session PDF report in a new tab (via route `filament.patient.report.session.view` and `filament.patient.exports.session`), but there is no interactive session detail page in the patient panel.

---

## 8. Proposed Phase 2 scope — adjustments given actual data

### 2A — Case-level progress summary

**Can build:**
- Pain trend block using `painChartPayload()` logic (duplicated to service): `hasChart` when ≥2 sessions have any pain data. Mirrors physio gate exactly.
- Total session count stat.
- Case duration stat (injury_date → today for active, or → end_date for closed).

**Cannot build as described:**
- "Completion rate derived from session.status" — no session status exists. Substitute proposal: show no completion-rate stat, OR show "sessions with pain data recorded" as a meaningful engagement indicator. Needs explicit approval before proceeding.

### 2B — Session timeline visual upgrade

**Can build:**
- Timeline/ordinal visual styling for the session list (the physio side uses a card carousel — we can apply similar ordered list with ordinal markers).
- Pain level text per session (already shown as comma-join: "Pain 7→4").

**Cannot build as described:**
- "Dot color by status (Planned/Completed/Cancelled)" — no session status exists and the physio side does not have this either.
- Proposed substitute: color the pain-after value per session using the ≥7/≥4/else thresholds where `pain_level_after` is not null (this IS the "reuse therapist thresholds" intent, applied to the only available pain signal per session). OR: apply color to the ordinal dot based on whether the session has pain data at all (data-complete vs data-missing). Needs approval on which substitute.

### 2C — Session detail: richer exercise display

**Already done in modal:** The exercises modal already renders sets/reps/weight/duration/eequipment/notes/attachments with full stat-chip display. No work needed there.

**Remaining gap (confirmed):**
- `workout_sessions.notes` (session-level therapist notes, encrypted) is **not shown to the patient anywhere**. Whether to expose this is a product decision — the field is therapist-authored notes on the session, not a patient-facing field. The PRD says notes are "already fully patient-visible" and "no new consent gate needed." Adding session notes display to the exercises modal or the session card is straightforward technically.
- `workout_sessions.feedback` and `workout_sessions.treatment` — similar situation; also not currently shown to the patient.

---

## 9. N+1 / eager-loading assessment

The patient `CaseDetail` already eager-loads: `workoutSessions.sessionExercises.exercise` and `sessionExercises.exercise.documents`. Adding a pain summary block using the already-loaded `injury.workoutSessions` collection introduces zero new queries — the data is already in memory.

If Phase 2A adds a `PainProgressionService` call, it must accept the already-loaded collection rather than re-querying. This is the natural design given the service takes a `Collection` as input.

---

## 10. File path summary

| Item | Confirmed path |
|---|---|
| Patient case detail (PHP) | `app/Filament/Patient/Pages/CaseDetail.php` |
| Patient case detail (Blade) | `resources/views/filament/patient/pages/case-detail.blade.php` |
| Patient session detail (PHP) | Does not exist — modal only |
| Physio PatientCaseDetail (PHP) | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` |
| Physio case detail (Blade) | `resources/views/filament/physio/patients/cases/detail.blade.php` |
| WorkoutSession model | `app/Domains/Sessions/Models/WorkoutSession.php` |
| SessionExercise model | `app/Domains/Sessions/Models/SessionExercise.php` |
| SessionRepository | `app/Domains/Sessions/Repositories/SessionRepository.php` |
| SessionService | `app/Domains/Sessions/Services/SessionService.php` |
| CaseSessionEmbedTest (has painChartPayload tests) | `tests/Feature/Filament/Physio/CaseSessionEmbedTest.php` |
| PatientInjuriesTherapistScopingTest (safe) | `tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php` |

---

## 11. Open decisions required before Phase 2

> **STOP. These must be explicitly approved before Phase 2 proceeds.**

| # | Decision | Options |
|---|---|---|
| D1 | Extraction vs duplication of `painChartPayload()` | **Recommended: Duplicate** (Option A above). Extraction requires updating 4 physio tests; duplication leaves physio side untouched. |
| D2 | Completion-rate stat in 2A | (a) Omit entirely — only show total session count, (b) Show "sessions with pain data" count, (c) Show "sessions with exercises recorded" count |
| D3 | Substitute for "dot color by status" in 2B (session status does not exist) | (a) Color ordinal dot by pain-after level using ≥7/≥4 thresholds, (b) Color dot by "has pain data" (green) vs "no pain data" (gray), (c) No dot coloring — timeline styling only |
| D4 | Session-level notes in 2C | (a) Show `session.notes` in exercises modal header, (b) Show in session card as collapsible, (c) Omit (notes are therapist-authored; currently not shown to patient) |
| D5 | `feedback` and `treatment` fields visibility in 2C | These are also encrypted therapist-authored fields. Currently not shown. Show or omit? |
