# Admin Panel — Page 6: Exercise Library (Admin)

`/admin-dashboard/exercises` — admin-authored exercises available read-only to all physio accounts, shared defaults distinct from private per-therapist exercises.

## 🔒 Security

- Physio attempts to edit/delete an Admin Library exercise via a crafted request (not just hidden UI) — confirm `ExercisePolicy` rejects it server-side regardless of what the Physio UI exposes.
- Confirm a therapist can't "adopt" or clone an Admin Library exercise into their own My Exercises in a way that silently forks it and later gets confused with the original during updates (e.g. admin edits the shared original, expecting all therapists using it to see the update, but a clone has already diverged).
- Image uploads on exercises (`exercises_image.image_url`) — confirm this upload path has its own file-type/size validation and doesn't bypass the same protections as the R2 document pipeline just because it's a simpler, non-R2 storage path.
- Confirm deleting an Admin Library exercise that's already referenced in existing `session_exercise` rows (historical patient sessions) doesn't retroactively corrupt or blank out those historical records — old sessions should keep showing what was actually assigned at the time.

## 🎨 UI

- Confirm the typo columns (`target_munscle`, `difficulety_klevel`) are never surfaced as visible labels to end users — they're intentional internal DB column names, not intended UI copy; verify no React page accidentally renders the raw column name instead of a properly-labeled field.
- Exercise Library list with many entries — confirm search/filter by target muscle or difficulty level is usable and doesn't require scrolling through a flat unfiltered list once the library grows past a couple dozen exercises.
- Confirm image thumbnails render consistently (broken image icon handling) if an `exercises_image.image_url` ever points to a since-removed or invalid URL.
- Equipment field — confirm free-text vs a controlled list is used consistently, so the same equipment isn't entered as "Resistance band" in one exercise and "resistance bands" in another, fragmenting any future filter-by-equipment feature.

## ⚡ Performance

- Confirm the Admin Library list (shared by every physio account) is cached or otherwise cheap to load repeatedly, since every single therapist in the system hits this same read-only data — a naive uncached query here is multiplied by every therapist's every page load that references the library.
- Confirm creating/editing a library exercise doesn't trigger a wasteful mass-invalidation across every therapist's cached data unnecessarily.

## 🔀 Logic Flow

- Admin edits an existing Admin Library exercise's name/instructions — confirm this change is reflected live for every therapist currently using it in an active session plan, and that historical `session_exercise` rows (which snapshot sets/reps/notes at assignment time) are unaffected by the definition change.
- Admin deletes a library exercise that's actively assigned across many therapists' current session plans — confirm this either soft-deletes (exercise disappears from "add new" pickers but historical references remain valid) or is blocked while in-use, rather than hard-deleting and breaking existing session references.
- Confirm the boundary between Admin Library (shared) and My Exercises (therapist-private) is enforced identically across every entry point — the exercise picker inside session creation, the exercise picker inside templates (if applicable), and the standalone Exercises page itself — since three separate UI surfaces referencing the same policy is a common place for one to drift out of sync with the others.
