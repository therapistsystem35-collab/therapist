# Phase C2, lane c2-home: patient home and case detail CSS to Tailwind

Worktree `.worktrees/ff-c2-home` (base HEAD 0f9f58ceb + A2 + B index). 2026-11-29.

## Files and rule counts (declaration blocks)
| File | Lines before/after | Rules before | Rules after |
|---|---|---|---|
| styles/patient/home.css | 441 / deleted | 62 | 0 (file and its `@import` in patient.css removed) |
| styles/patient/case-detail.css | 468 / 76 | 63 | 10 (2 media queries kept) |

## Element checklist, home
- `.pt-home-top`, `.pt-guardian-banner`, `.pt-care-team-notices`, `.pt-care-team-notice(-body/-title/-message/-dismiss)`: `homeTop/GuardianBanner/Notices/Notice*Class` in pages/patient/components/homeClasses.ts, used in HomePage.tsx.
- `.tm-btn`, `--primary/--cancel/--ghost` (scoped `.pt-home`): `homeButtonClass(face)` (page header) and `homeCardButtonClass(face)` (card action row, adds `flex-1`).
- `.pt-therapist-card` + `--approved/--pending/--declined/--waiting`: `homeCardClass(status)`.
- `.badge-inactive`: `homeInactiveBadgeClass`. `.pt-therapist-card-contact` (+li, svg), `.contact-link`: `homeContactList/Item/LinkClass`. `.pt-therapist-tag(+variants)`: `homeTagClass(face)`.
- `.tl-empty-state--compact` + title/description: `homeCompactEmpty*Class`.
- Dark blankets (`.pt-home` text tags and svg white, `.pt-home-top` p/span/button/svg white, card `*` border .24): `dark:[&_:is(...)]:text-white` on `homePageClass` / `homeTopClass`; the card-descendant border blanket became explicit dark borders on the elements that have a border (inactive badge, tags, buttons).
- Hooks removed (no remaining users, grep of resources/js, tests, app): `pt-home`, `pt-therapist-card-actions`, `pt-therapist-card-tags`.
- The `.contact-link` in TherapistDetailView was never styled by home.css (rule was scoped `.pt-home`), left as is.

## Element checklist, case detail
- `.cd-case-download-btn/-row`: `caseDownloadButtonClass`, `caseDownloadRowClass` (caseClasses.ts). `.cd-page` dark blanket: `dark:[&_:is(...)]:text-white` on `casePageClass`; hook class removed.
- Modal body content (`.cd-exercises-modal-body`, empty state, session info, exercise cards, chips, attachments, visually-hidden): new pages/patient/components/caseModalClasses.ts, used in CaseExercisesModal.tsx. Empty-state colours now use `tl-empty-*` (same values as the removed `--cd-empty-*`). `cd-visually-hidden` became `sr-only`; the no-rule hook `cd-session-exercises-panel` was dropped.
- LEFT in case-detail.css (kit styled from outside): `#patient-session-exercises [data-modal-body]`, its footer and footer button rules, the two max-width media blocks, and `[data-slot="dialog-overlay"]` (portal-wide dialog overlay). FormModal/DialogContent have no className hooks. Requests recorded in locks/status.md for A2B.

## 0 px evidence
Build `storage/app/css-b0/c2home-2` (home.css gone, case-detail trimmed); control `c2home-pre` (index state). Harness: boot-aware scratch copy with extra states (variants the baseline never renders), locale en and ar, colored and dark, 390 and 1440:
- home vs baseline-2: 32 of 32 identical.
- case-detail vs baseline-2: 24 of 24 identical.
- pre vs post on the extra states (home: guardian banner, two notices, seven card faces, open contact lists, hover on ghost/primary/cancel/dismiss/card; 50 shots; case: closed case with and without pain data, exercises modal full and empty, hover on video/file link and download button; 46 shots): 96 of 96 identical.
- C1 states: a first run (76 home + 44 case-detail shots, shared harness) finished but its diffs were lost when the machine rebooted at 16:29, and the scratch shots with it. The re-run is queued (it waits behind the full Phase B check that holds all 3 capture slots): `scratchpad/c2h-final/run.sh`, results in `scratchpad/c2h-final/diff-home/summary.md` and `diff-case-detail/summary.md` (baseline-2, patient, home and case-detail routes, default + extra + C1 states, build c2home-2). NOT yet proven at 0 px for the C1 states.
- Note for the C1 harness: its `expect` selectors still name the removed classes (`.pt-guardian-banner`, `.tm-btn--primary`, `.cd-case-download-btn`, `.cd-stat-chip`, ...). The shots are still taken; only the "expected but not rendered" warnings fire. Update `states-c1.mjs` selectors to `[data-pt=...]` if the warnings matter.
- Retries: none needed. A first home pre-run had 8 hover shots in Arabic time out (English-only selectors); fixed by making those states en-only.
Scratch shots stay outside the repo.

## Checks
- tsc: 10 errors, same files as HEAD (physio exercises/CaseSessionPanel/LocationFormModal/booking), none in my files.
- Vitest: pages/patient (6 files) + styles/portalSources.test.ts: 7 files, 57 tests pass. No test file changed.
- Pest guards to run later by main: CssReachabilityGuardTest (and the ceilings guard if it lists styles/patient/home.css or case-detail.css; grep found no reference).

## Not done (kit opt-in props)
A2B's closure released the kit, but converting the 10 remaining case-detail.css rules needs `contentClassName`, `headerClassName`, `bodyClassName`, `footerClassName` on FormModal plus `!` utilities to beat `sm:max-w-*`/`translate-*` at 767px, and the portal-wide `[data-slot="dialog-overlay"]` rule cannot be per-modal at all (it recolours every patient dialog). I did not start it: no scratch harness survived the reboot to prove the modal at 0 px, and the capture queue is full. The `cd-empty-*` removal from lib/cn.ts / tokens.css is also left (generated tokens; tokens:build).

## Index note
A stray `git rm --cached -n` of mine left `styles/patient/home.css` unstaged-deleted in the index of this worktree (the `-n` dry run did not stop it). I could not restore the index entry (denied). The patch therefore carries the home.css deletion as a separate hunk made against HEAD (blob equals the base), so it still applies on top of b-snapshot-1.patch.

## Open questions
- `cd-empty-*` tokens in lib/cn.ts and tokens.css are now unused (A2B).
- In case-detail dark the exercise cards stay light with white text (production behaviour, copied as-is).
