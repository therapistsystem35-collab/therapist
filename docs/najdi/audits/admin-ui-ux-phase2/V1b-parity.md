# V1b - Physio and Patient parity after the admin UI polish

Verdict: Physio and Patient render pixel-identical before and after the uncommitted admin changes. 52 of 52 screenshot pairs
match once rendering noise is accounted for. The one raw difference (7 pixels) is rendering noise, not a code change.

## Method

- "Before": `git archive HEAD` into a scratch dir. "After": the working tree rsynced into a second scratch dir.
  Both exclude `docs/`, `storage/`, `.claude/`, `tmp/` and `.git`, so Tailwind v4's automatic source scan sees the same
  files on both sides. (A first build left `docs/` in the HEAD copy and Tailwind emitted 178 extra utilities from it; that was
  a harness artifact, fixed before any result below.)
- `resources/js/generated` (i18n bundles, tokens.json; gitignored) copied from the working tree into both copies, so both use
  the same bundles. The `admin.json` key changes do not affect Physio or Patient. `node_modules` symlinked.
- Each built with `npx vite build --outDir <scratch>/build-{head,after} --emptyOutDir`. Nothing was written to `public/build`,
  `bootstrap/ssr` or the project tree (building from copies avoids the documents plugin writing to `bootstrap/ssr`).
- Screens shot with a new fixture harness (`parity/tools/shots.mjs`, modelled on `profile-parity-shots.mjs` and the
  patient-parity harness). It serves `/build/**` from the chosen build dir (route fulfilled from disk), serves the SPA document
  with a physio or patient bootstrap (no login), and answers `/api/**` GET from fixtures. Non-GET requests get a 404. The
  patient fixtures are reused from `playwright-verify/patient-parity/fixtures.mjs`.
- Pages: Physio dashboard, patients list, exercises, templates, notifications; Physio patients "Add patient" FormModal,
  notifications "Mark all as read" ConfirmModal, exercises "New exercise" modal (viewport shot); Patient home, therapist,
  case, profile, notifications. Together they cover DataTable, Pagination, FilterBar, StatCard, ConfirmModal, FormModal,
  EmptyState, PageHeader, Card, Switch, shared NotificationsPage / ExercisesPage / TemplatesPage, Sidebar and AppShell
  (the Physio shell fixture has a collapsible "Library" group).
- 13 screens x 375 and 1440 x en and ar = 52 PNGs per run. Colored theme, reduced motion, transitions disabled.
- Runs: before, before (rerun), after, after (rerun). Comparison with PIL: per-pixel any-channel difference
  (`parity/tools/cmp.py`; pixelmatch is not installed). Noise is measured as before vs before-rerun and after vs after-rerun.
- No tests were run; no repo source touched. Fixtures answered every call (no unmocked API requests).

## Result table

Diff = pixels that differ between before and after (any channel). Noise = same measure between two runs of the same build
(before/before-rerun and after/after-rerun).

| page | width | locale | identical | diff px | noise px (before / after) |
|---|---|---|---|---|---|
| patient-case-active | 1440 | ar | yes | 0 | 0 / 0 |
| patient-case-active | 1440 | en | yes | 0 | 0 / 0 |
| patient-case-active | 375 | ar | yes | 0 | 1764 / 893 |
| patient-case-active | 375 | en | yes | 0 | 82 / 0 |
| patient-home-approved | 1440 | ar | yes | 0 | 0 / 0 |
| patient-home-approved | 1440 | en | yes | 0 | 0 / 0 |
| patient-home-approved | 375 | ar | yes | 0 | 0 / 0 |
| patient-home-approved | 375 | en | yes | 0 | 0 / 0 |
| patient-notifications | 1440 | ar | yes | 0 | 0 / 0 |
| patient-notifications | 1440 | en | yes | 0 | 0 / 0 |
| patient-notifications | 375 | ar | yes | 0 | 0 / 0 |
| patient-notifications | 375 | en | yes | 0 | 0 / 0 |
| patient-profile | 1440 | ar | yes | 0 | 0 / 0 |
| patient-profile | 1440 | en | yes | 0 | 0 / 0 |
| patient-profile | 375 | ar | yes | 0 | 0 / 0 |
| patient-profile | 375 | en | yes | 0 | 0 / 0 |
| patient-therapist | 1440 | ar | yes | 0 | 0 / 0 |
| patient-therapist | 1440 | en | yes | 0 | 0 / 0 |
| patient-therapist | 375 | ar | yes | 0 | 0 / 0 |
| patient-therapist | 375 | en | yes | 0 | 0 / 0 |
| physio-dashboard | 1440 | ar | yes | 0 | 6 / 6 |
| physio-dashboard | 1440 | en | yes | 0 | 0 / 0 |
| physio-dashboard | 375 | ar | yes | 0 | 0 / 0 |
| physio-dashboard | 375 | en | yes | 0 | 0 / 0 |
| physio-exercises | 1440 | ar | yes | 0 | 3 / 0 |
| physio-exercises | 1440 | en | yes | 0 | 0 / 0 |
| physio-exercises | 375 | ar | yes | 0 | 0 / 5 |
| physio-exercises | 375 | en | no | 7 | 7 / 0 |
| physio-exercises-new | 1440 | ar | yes | 0 | 0 / 0 |
| physio-exercises-new | 1440 | en | yes | 0 | 0 / 0 |
| physio-exercises-new | 375 | ar | yes | 0 | 0 / 0 |
| physio-exercises-new | 375 | en | yes | 0 | 0 / 0 |
| physio-notifications | 1440 | ar | yes | 0 | 0 / 0 |
| physio-notifications | 1440 | en | yes | 0 | 0 / 0 |
| physio-notifications | 375 | ar | yes | 0 | 0 / 0 |
| physio-notifications | 375 | en | yes | 0 | 0 / 0 |
| physio-notifications-markall | 1440 | ar | yes | 0 | 0 / 6 |
| physio-notifications-markall | 1440 | en | yes | 0 | 0 / 0 |
| physio-notifications-markall | 375 | ar | yes | 0 | 0 / 0 |
| physio-notifications-markall | 375 | en | yes | 0 | 0 / 0 |
| physio-patients | 1440 | ar | yes | 0 | 0 / 0 |
| physio-patients | 1440 | en | yes | 0 | 0 / 0 |
| physio-patients | 375 | ar | yes | 0 | 0 / 0 |
| physio-patients | 375 | en | yes | 0 | 0 / 0 |
| physio-patients-add | 1440 | ar | yes | 0 | 0 / 0 |
| physio-patients-add | 1440 | en | yes | 0 | 0 / 0 |
| physio-patients-add | 375 | ar | yes | 0 | 0 / 0 |
| physio-patients-add | 375 | en | yes | 0 | 0 / 0 |
| physio-templates | 1440 | ar | yes | 0 | 0 / 0 |
| physio-templates | 1440 | en | yes | 0 | 0 / 0 |
| physio-templates | 375 | ar | yes | 0 | 0 / 0 |
| physio-templates | 375 | en | yes | 0 | 0 / 0 |
Only one row is not zero: `physio-exercises-375-en` (7 px). It is rendering noise: before vs before-rerun gives the same 7
pixels at the same bounding box (x 16-359, y 446-457), the values are +-1 on one colour channel in a gradient, and
before-rerun vs after is byte-for-pixel identical. Other pairs also show nonzero noise (patient case 375 charts,
physio-dashboard 1440 ar, a few single-digit pixel counts) in both the before and the after runs; none of those coincide
with a before-vs-after difference.

## Built CSS

The shared sheets differ, as expected: `physio.css` and `patient.css` each grew by 1,806 bytes. Cause: 25 new Tailwind utilities
now emitted because the shared files use them in admin-only branches, plus the theme layer gaining `--tracking-wide`:
`after:-inset-y-3`, `after:inset-x-0`, `after:content-['']`, `basis-60`, `basis-64`, `before:bg-primary`, `before:inset-y-0`,
`before:start-0`, `before:w-[3px]`, `bg-muted-foreground/50`, `break-all`, `grid-cols-[minmax(0,1fr)_auto_auto]`,
`grid-cols-[repeat(auto-fit,minmax(5rem,1fr))]`, `lg:gap-6`, `lg:grid-cols-[12rem_minmax(0,1fr)]`, `max-h-80`,
`max-lg:min-h-14`, `max-w-56`, `md:[&_[data-slot=toggle-group]]:flex-nowrap`, `min-w-6`, `ps-10`,
`sm:grid-cols-[minmax(7rem,11rem)_minmax(0,1fr)_auto_auto]`, `tracking-wide`. Nothing was removed. These rules only act on an
element that carries the class; no Physio or Patient element in the 13 screens does. The `admin.css` additions are all scoped
under `:root[data-portal="admin"]` and are not part of the physio or patient sheets.

## Differences found

None that are real. Nothing to fix.

## Why the shared edits are inert for Physio and Patient (from `git diff`)

- `DataTable.tsx`: `primary` (min-w-44) and the sticky `whitespace-nowrap` apply only with `appearance="admin"`.
  `alwaysShow` is only set when both `perPageOptions` and `onPerPage` are passed and only acts with `look="admin"`
  (`Pagination.tsx`, `keepVisible`).
- `PageHeader.tsx`: `flex-1 basis-64` and `shrink-0` are inside the `admin` ternary.
- `StatCard.tsx`: the link wrapper renders only when `to` or `onClick` is passed (compact variant).
- `CollapsibleCard.tsx`: `titleCase` defaults to `upper`, the previous classes.
- `IconButton.tsx`: `busy` defaults to false. `List.tsx`: `status` is optional.
- `ConfirmModal.tsx`, `FormModal.tsx`: only add `data-slot="modal-footer"`, which only `admin.css` selects.
- `SidebarNavGroups.tsx`: `splitDeveloperItems` runs only when `shell.panel === 'admin'`.
- `NotificationsPage.tsx`, `ExercisesPage.tsx`, `TemplatesPage.tsx`: Physio and Patient shots are identical, in both
  directions, so the admin branches (`panel === 'admin'`) do not leak.

## Coverage limits

- Colored theme only (the patient white and dark themes were not shot). Physio exercise details, template editor, settings,
  appointments, analysis and income pages were not shot; they use the same shared components, but a class collision on those
  pages is not excluded by this run.
- Fixture data is static; empty, loading and error states of the shared lists were not shot.

## Files

- Screenshots (gitignored): `docs/najdi/audits/admin-ui-ux-screens/parity/{before,before-rerun,after,after-rerun}/`
- Scripts: `docs/najdi/audits/admin-ui-ux-screens/parity/tools/shots.mjs` and `cmp.py`
