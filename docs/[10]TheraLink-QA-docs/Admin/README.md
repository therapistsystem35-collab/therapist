# TheraLink — Admin Panel QA Deep-Dive

Ten files, one per Admin page, each broken into four lenses:

- **🔒 Security** — ownership, PHI exposure, injection/tampering, audit trail integrity
- **🎨 UI** — states (empty/loading/error), responsiveness, clarity, destructive-action safety
- **⚡ Performance** — N+1 risk, cache behavior, query cost at scale, race-prone concurrent writes
- **🔀 Logic Flow** — business-rule edge cases, cascades, cross-page/cross-panel consistency

## Pages
1. `01-dashboard.md`
2. `02-therapist-management.md`
3. `03-patient-overview.md`
4. `04-subscription-plans.md`
5. `05-billing.md`
6. `06-exercise-library.md`
7. `07-templates.md`
8. `08-storage-overview.md`
9. `09-system-settings.md`
10. `10-notifications.md`

## How this differs from `docs/QA/admin/*`

`docs/QA/admin/` (the earlier scaffold) is the per-page `scenarios.md` + `checklist.md` pair
meant to track verification status over time (`[ ]`/`[x]`).

This set (`docs/QA-Admin/`) is a **deeper reference pass** — deliberately biased toward hard,
low-frequency, structurally risky scenarios (cascades, race conditions, cross-panel identity
bleed) rather than routine happy-path coverage, organized by lens (Security/UI/Performance/
Logic) instead of by scenario tag. Use this set to *find* the hard scenarios worth adding;
use `docs/QA/admin/` to *track* whether they've actually been verified.

Recurring structural risks flagged repeatedly across pages (worth fixing once, centrally,
rather than chasing per-page):

- **Therapist hard-delete guard (Jul 2026 — implemented)** — `TherapistDeletionGuardRepository`
  blocks hard-delete when any `patients` row (incl. soft-deleted), `injuries`,
  `appointment_schedules`, or `transactions` exists for the therapist. Only zero-footprint
  mistake accounts reach `User::forceDelete()`. DB `cascadeOnDelete()` on `users.id` would
  destroy clinical PHI if the guard were bypassed — QA should verify guard messages and that
  unlinked/soft-deleted history correctly blocks deletion.
- **`admin:patients:stats` staleness** — physio-side patient create/unlink doesn't bust this
  admin-side cache. Confirmed, documented, still open.
- **Guardian phone-only dedup** — no name-match warning; a typo'd phone number can silently
  attach a stranger as a child's guardian. Appears in Patient Overview, Subscription/Therapist
  creation flows, and the cross-panel guardian docs.
- **`plan_json` snapshot vs live plan** — several pages depend on knowing whether a therapist's
  effective limit is frozen at subscription time or recomputed live. Get one definitive answer
  and reference it everywhere instead of re-deriving it per page.
