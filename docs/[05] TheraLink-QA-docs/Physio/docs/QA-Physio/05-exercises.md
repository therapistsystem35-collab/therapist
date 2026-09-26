# Physio Panel — Page 5: Exercises

Admin Library (read-only) + My Exercises (private, `ExercisePolicy`-scoped), assigned to sessions with sets/reps/duration/weight.

## 🔒 Security

- Therapist attempts to edit/delete an Admin Library exercise via a crafted request — confirm `ExercisePolicy` rejects it server-side, not just hides the edit button in the UI.
- Therapist attempts to edit another therapist's private exercise by guessing/editing an exercise ID — confirm private exercises are strictly `user_id`-scoped and invisible/uneditable cross-therapist, both in list queries and direct-access attempts.
- Confirm the exercise picker used inside session creation enforces the same Admin-Library-read-only / My-Exercises-private boundary as the standalone Exercises page — three separate UI surfaces referencing one policy is an easy place for one to drift.
- Confirm image uploads on private exercises don't allow path traversal or filename injection via a crafted upload filename, given `exercises_image.image_url` isn't routed through the same hardened R2 pipeline as documents.

## 🎨 UI

- My Exercises vs Admin Library — confirm visually distinct sections/labels so a therapist never mistakes a private exercise for a shared library one (or vice versa) when quickly scanning a session-builder picker.
- Search/filter by target muscle or difficulty level — confirm usable once a therapist has accumulated many private exercises over time, not just a flat unfiltered list.
- Exercise assignment inline on a session — confirm sets/reps/duration/weight fields are clearly labeled with units (seconds vs minutes for duration; kg vs lbs for weight, if applicable) to avoid a therapist entering the wrong unit.
- Broken/missing exercise image — confirm a graceful fallback (icon/placeholder) rather than a broken-image icon in the picker grid.

## ⚡ Performance

- Search/filter race condition — type a term, clear, type a different term quickly; confirm the same fetch-sequence guard pattern used elsewhere (`sessionUsageFetchSeq`/`libraryFetchSeq`) applies here so results never flicker back to a stale query's response.
- Admin Library shared read — confirm this is cached appropriately, since every therapist in the system reads the same shared data; an uncached query here is multiplied by every therapist's every session-builder load.
- Confirm assigning an exercise to a session doesn't trigger a redundant full reload of the entire exercise picker list just to reflect the one new assignment.

## 🔀 Logic Flow

- Admin edits a shared library exercise's name/instructions after many therapists have already assigned it to historical sessions — confirm the live definition update doesn't retroactively alter what's shown on historical `session_exercise` rows (which should reflect the sets/reps/notes as assigned at the time, independent of later library edits).
- Admin deletes a library exercise that's actively referenced across many therapists' historical sessions — confirm this is a soft-delete/hide-from-new-assignment rather than a hard delete that would break existing `session_exercise` references.
- A therapist's private exercise is used across dozens of historical sessions, then the therapist edits or deletes it — confirm the same historical-integrity expectation applies at the private-exercise level too (past session data shouldn't retroactively change or break).
- Session created with an exercise assignment, then the underlying exercise (private or library) becomes unavailable (deleted/access revoked) — confirm the session still displays what was actually assigned historically, with a clear "exercise no longer available" indicator if the definition itself is gone, rather than a blank/error in the session view.
