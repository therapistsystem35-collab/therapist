# TheraLink — Physio Panel QA Deep-Dive

Eleven files, one per Physio page, each broken into four lenses:

- **🔒 Security** — ownership, PHI exposure, injection/tampering, audit trail integrity
- **🎨 UI** — states (empty/loading/error), responsiveness, clarity, destructive-action safety
- **⚡ Performance** — N+1 risk, cache behavior, query cost at scale, race-prone concurrent writes
- **🔀 Logic Flow** — business-rule edge cases, cascades, cross-page consistency

## Pages
1. `01-dashboard.md`
2. `02-appointments.md`
3. `03-patients.md`
4. `04-cases-sessions.md`
5. `05-exercises.md`
6. `06-templates.md`
7. `07-storage-documents.md`
8. `08-analytics.md`
9. `09-finance-income-statement.md`
10. `10-settings.md`
11. `11-notifications.md`

## How this differs from `docs/QA/physio/*`

`docs/QA/physio/` (the earlier scaffold) is the per-page `scenarios.md` + `checklist.md` pair
for tracking verification status over time (`[ ]`/`[x]`).

This set (`docs/QA-Physio/`) is a **deeper reference pass**, biased toward hard, low-frequency,
structurally risky scenarios rather than routine happy-path coverage, organized by lens
instead of by scenario tag. Use this set to *find* the hard scenarios worth adding; use
`docs/QA/physio/` to *track* whether they've been verified.

## Recurring structural risks across multiple pages

Worth fixing once, centrally, rather than chasing per-page:

- **`generateFileNo()` race** (Patient Management) — non-atomic `SELECT MAX+1`; open backlog
  item (Task 28). Any two-tabs-at-once patient-creation scenario should assume this can fail
  until fixed.
- **`UploadGuard` TOCTOU** (Storage & Documents) — quota check isn't atomic against concurrent
  uploads; open backlog item (Task 29).
- **Historical-data integrity under later edits to shared definitions** — this shows up on
  Exercises (library exercise edited/deleted after use), Templates (custom template fields
  changed after submissions exist), and Finance (category renamed after transactions exist).
  The common principle worth stating once: **editing a shared definition must never alter or
  break what's already been recorded against it.** Worth a single cross-cutting regression
  test rather than three separate ad hoc checks.
- **Guardian phone-editing rule** (Patient Management) — same P0 gap flagged in the Admin and
  cross-panel docs: no documented rule for whether a ward can edit their own phone number after
  gaining independent portal access.
- **Shared `BaseNotificationsPage` scoping** (Notifications) — same component powers Admin,
  Physio, and Patient inboxes; a scoping bug here is a cross-role leak vector, not a
  panel-local cosmetic issue — worth one shared test suite instead of three separate ones.
