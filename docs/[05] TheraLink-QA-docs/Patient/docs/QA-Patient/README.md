# TheraLink — Patient Panel QA Deep-Dive

Four files, one per Patient page, each broken into four lenses:

- **🔒 Security** — ownership, guardian-boundary integrity, PHI exposure, audit trail integrity
- **🎨 UI** — states (empty/loading/error), responsiveness, clarity, guardian-context ambiguity
- **⚡ Performance** — N+1 risk, cache behavior, query cost, on-demand PDF generation cost
- **🔀 Logic Flow** — consent state machine edge cases, cascades, guardian/claim transitions

## Pages
1. `01-my-files.md`
2. `02-therapist-detail.md`
3. `03-case-detail.md`
4. `04-profile.md`

## Why this panel is the densest for hard scenarios

The Patient panel is small (4 pages) but sits directly on top of the most intricate piece of
the whole system: the **guardian model** (no discriminator column — a guardian is identified
purely by having zero `patients` rows and one-or-more `guardian_patients` rows) layered on top
of the **reports-access consent state machine** (`not_applicable → pending → approved/declined`,
with a one-way `declined` and a 24-hour auto-decline job). Nearly every hard scenario in this
set is one of these two mechanisms interacting with something else:

- **Dual-role guardian+patient identity** — a `users.id` that is simultaneously a guardian
  (via `guardian_patients`) and a direct patient (via their own `patients` row). Appears on
  every page — this is the single most-repeated hard scenario across the whole panel.
- **Ownership check re-validation at every navigation, not just once per session.** Several
  scenarios specifically probe what happens when consent is revoked, a therapist is deleted,
  or a child claims their own account *while* a guardian already has a page open in a stale
  tab — the check must be re-derived fresh on each subsequent action, not cached from page load.
- **`declined` is one-way and scoped to reports-visibility only** — it never terminates the
  underlying relationship (appointments/contact still work per the documented design). Multiple
  scenarios test that this nuance is preserved everywhere it matters, not accidentally treated
  as a hard block somewhere.
- **Password-change scope (`auth()->user()` only) vs identity-edit scope (`patients.id`-scoped)
  are two genuinely different authorization boundaries on the same Profile page.** The most
  dangerous failure mode flagged in `04-profile.md` is a guardian's password-change attempt in
  "ward context" silently falling through to change the *guardian's own* password instead of
  correctly no-op'ing or erroring — worth prioritizing this specific check first.

## How this differs from `docs/QA/patient/*`

`docs/QA/patient/` (the earlier scaffold) is the per-page `scenarios.md` + `checklist.md` pair
for tracking verification status over time (`[ ]`/`[x]`). This set (`docs/QA-Patient/`) is a
deeper reference pass biased toward hard, structurally risky scenarios, organized by lens.
Use this set to *find* the hard scenarios; use `docs/QA/patient/` to *track* verification.
