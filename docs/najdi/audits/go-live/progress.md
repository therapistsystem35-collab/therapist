# Go-live progress

## Commit plan (2026-12-01, nothing is committed or staged)

Base: `7db021436` on `work/from-play`. Patches: `/home/user/playwright-verify/locks/master-run/commit-patches/` (outside the repo). Applying all 8 to a clean copy of the base gives the working tree: 25 code files, checked.

| # | Group | Files |
|---|---|---|
| 1 | Queue wait | `docker-compose.yml` |
| 2 | Guard stale entries and comment reword | `scripts/ui-debt.sh`, `UiDebtGuardTest.php`, `DesignSystemContractGuardTest.php`, `physio/settings/{CategoriesTab,PracticeTab,LocationFormModal}.tsx` |
| 3 | Therapist detail CSS | `TherapistDetailView.tsx`, `styles/patient/therapist-detail.css`, `styling-source-ceilings.php` |
| 4 | CSS scoping | `styles/{admin,patient,physio}.css` |
| 5 | Case modal | `FormModal.tsx`, `FormModal.test.tsx`, `ui/dialog.tsx`, `CaseExercisesModal.tsx`, `styles/patient/case-detail.css`, ceilings |
| 6 | Book appointment | `BookAppointmentPage.tsx`, `patient-tokens.css`, `patient.css`, `patient/book-appointment.css` (deleted), ceilings |
| 7 | Profile pickers | `profilePickerClasses.ts`, `patient-tokens.css`, `patient.css`, `patient/profile.css` (deleted), ceilings |
| 8 | Settings skin | `LocationFormModal.tsx`, `settingsSkin.ts`, `physio.css`, `settings-skin.css` (deleted), ceilings |
| 9 | Docs | `docs/najdi/audits/go-live/` |

Exact file lists: the `.files` file next to each patch. Several groups share a file (ceilings, `patient.css`, `patient-tokens.css`), so keep this order and do not use `git add <file>` for groups 1 to 8.

Copy and run. It stops at the first failure.

```bash
cd /home/user/myproject && git diff --cached --quiet || echo "STOP: something is already staged"
P=/home/user/playwright-verify/locks/master-run/commit-patches
c() { git apply --cached "$P/$1.patch" && git commit -m "$2" -m "Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>"; }
c 01-queue-wait "fix(docker): wait for the queue script before starting workers" &&
c 02-guard-stale-entries "chore(guards): drop stale parity entries and reword comments" &&
c 03-therapist-detail "refactor(spa): move therapist detail rules to utilities" &&
c 04-scope "build(css): skip files outside each portal's import closure" &&
c 05-case "refactor(spa): style the session exercises modal with utilities" &&
c 06-book "refactor(spa): convert book appointment CSS to utilities" &&
c 07-picker "refactor(spa): convert profile picker CSS to utilities" &&
c 08-settings "refactor(spa): convert the settings skin CSS to utilities" &&
git add docs/najdi/audits/go-live && git commit -m "docs(go-live): master run reports and recon" -m "Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>"
```

How to confirm:
- After all commits: `sha256sum -c --quiet docs/najdi/audits/go-live/s0-checksums/final-code.sha256` prints nothing, and `git status --short` shows no code file.
- Commits 1 to 3 match the s0 freeze (`s0-checksums/s0-r2.sha256`); checked here, 10 of 10 files. To check again after commit 3: `git show HEAD:<file> | sha256sum` against that file's line.
- Commits 4 to 8 were made after the freeze, so they do not match s0. They match `final-code.sha256`, the tree that was tested.

## Log

- 2026-11-30 resume check, read steps: no morning-report.md (run did not finish); main tree = s0 checksums; no overnight patch applied. Next: test runs.
- 2026-11-30 renderer memory: restored from 6g/8g to 1g/2g.
- 2026-11-30 tsc x2: 0 errors; Vitest 43 failed/2451 passed (baseline 42 + SystemErrors paging timeout). Next: Pest.
- 2026-11-30 SystemErrors.test.tsx alone: 14/14 pass (timing failure). Pest full: 11 failed/35 skipped/5988 passed, same list as overnight. Resume check done. Next: user decides which overnight patches to apply (start: w3-vitest, test-only).
- 2026-11-30 applied 11 w3-vitest patches (not staged); Vitest 0 failed, 2494 passed, 1 skipped. Stopped. Next: user decides on the remaining 13 patches.
- 2026-11-30 w3-pest: applied 1-2 of 5 (LoginSpa, AssignedTemplates), not staged. Waiting for user OK on patch 3 (Exercise factory). Then 4, 5, Pest once.
- 2026-11-30 w3-pest: patches 3-5 applied after user OK (factory columns verified), not staged. Next: Pest once.
- 2026-11-30 Pest after w3-pest: 6 failed/35 skipped/5993 passed (was 11); the 6 left are architecture guards (DataDisplayPrimitive 1, DesignSystemContract 4, UiDebt 1). Nothing staged. Stopped. Next: user decides on the remaining 8 patches.
- 2026-11-30 user asked to commit and push all changes to work/from-play. tsc 0, Vitest 0 failed, Pest 6 failed (architecture guards).
- 2026-11-30 MASTER RUN start (one agent; prompt copies are in /home/user/playwright-verify/locks/, `claude/` does not exist).
- S1 DONE: queue-fix, l-guards x2, l-misc applied (not staged, no container restart). Proof: arch guards 6 failed/115 passed before and after, same hit lists; therapist-detail 28/28 at 0 px vs baseline-3, 8/8 patient style files 0 differences. Next: S2.
- S4 DONE: guard-failures.md written (6 guards, nothing fixed). Done while S2 capture ran. Next: finish S2.
- renderer memory raised 1g/2g -> 6g/8g 19:43 (restore before stop)
- S2 tests DONE: tsc (both configs) 0 errors; Vitest 309 files, 2494 passed, 1 skipped, 0 failed; Pest 6 failed (the arch guards) / 35 skipped / 5993 passed. Shots part still running. S3 freeze done (.worktrees/s0-r2, 5799 files, checksums s0-checksums/s0-r2.sha256, build ok); baseline-3r capturing (existing s0 and baseline-3 kept, not overwritten).
- S2 DONE: brand blue proof (brand-blue-proof.md): 2712 compared, 2329 identical, 378 blue only, 5 others explained (2 x 1px rounding, 3 flaky ar notification states). 68 shots: 68/68 (wave0-68-shots.md). Next: S3.
- 22:53 session restart: scratchpad wiped (captures, helper scripts); baseline-3r not yet written. Tree = S1 applied; s0-r2 intact. Helpers now in /home/user/playwright-verify/locks/master-run/. Next: S3 recapture baseline-3r (resumable).
- 23:30 decisions-1.md written; resume notes in /home/user/playwright-verify/locks/master-run/RESUME.md. S3 running.
- S3 DONE (with 9 unstable shots): baseline-3r 2712 shots + 612 style files; second run: 2703 identical, 9 differ (8 Patient notifications toolbar height varies between loads; 1 admin subscription-plans captured blank in run 1). A third capture agrees with run 2 or run 1 on all of them. Run-2 versions kept in baseline-3r-alt (nothing overwritten). vs old baseline-3: 2700 identical, only these same two pages differ. Style problems: 4, physio appointments fixture gap. Old s0 and baseline-3 kept. Next: S5 l-scope.
- S6 DONE: i18n-coverage.md (every React route listed; not-found checked in 3 forms, Arabic OK; per-issue Arabic screenshots for patient/auth/booking/links; nothing applied). Done while the S5 l-scope capture ran.
- S5 l-scope DONE: @source not per file in admin/patient/physio sheets (raw css: admin 356->295 KB, patient 432->304 KB, physio 431->423 KB). Proof: 2448 admin/physio/patient shots 0 px vs baseline-3r (10 flaky ones matched on alt or recapture); computed styles 0 differences (one page differs only in React generated ids); auth/booking/public sheets byte identical; portalSources 21/21; arch guards unchanged 6/115. Next: l-case.
- S5 l-case DONE: FormModal opt-in contentClassName/bodyClassName/footerClassName/overlayClassName (Dialog overlayClassName); case modal frame moved to utilities with inclusive upto-767/upto-480; only the portal dialog-overlay rule stays in case-detail.css. Proof: admin/physio/patient 2448 shots, 0 missing, all 0 px vs baseline-3r (flaky notifications ones matched on alt or recapture), includes the exercises-modal states; computed styles 0 differences; widths 767/480/700 96/96 identical; tsc 0; Vitest 73 passed; arch guards unchanged 6/115. Next: l-book.
- S5 l-book DONE: BookAppointmentPage utilities, styles/patient/book-appointment.css deleted. One fix on top of the lane: its three literal colours broke the portal token guard, so they are now --pt-book-* tokens with the same values. Proof: patient 378 shots 0 missing, 0 px vs baseline-3r (6 flaky matched on alt); computed styles 0 differences; widths 767/768/430 60/60 identical; other portal sheets byte identical; tsc 0; Vitest 60 passed; arch guards 6/115 with the same hit counts. Next: l-picker.
- S5 l-picker DONE: profile phone/nationality picker panel moved to utilities with --pt-prof-pick-* tokens; styles/patient/profile.css deleted. Proof: patient 378 shots 0 missing, 0 px vs baseline-3r (6 flaky matched on alt; picker open and phone option hover states included); computed styles 0 differences; extra probe of both pickers rest/hover/focus/search-focus, 3 themes, en/ar, 390/1440: 768 element states, 0 differences; other portal sheets byte identical; tsc 0; Vitest 60 passed; arch guards 6/115 unchanged. Next: l-settings.
- S5 l-settings DONE: settings-skin.css deleted, rules are utilities in pages/physio/settings/settingsSkin.ts (inclusive upto-640). One conflict (comment) resolved; one lane bug fixed: the muted-text utility turned the select arrow grey on Profile and Reminders (the old CSS won by #location-form id specificity). Proof after the fix: physio 944 shots 0 missing, 944 identical; computed styles 0 differences; field probe (rest/focus/invalid/focus-invalid/disabled/hover, 6 tabs + location modal, 3 themes, en/ar, 390/1440) 1848 element states 0 differences; widths 640/641/700 330/330 identical (categories table-row hover cannot run below 701 in either build); other portal sheets byte identical; tsc 0; Vitest 822 passed; arch guards 6/115 unchanged. Next: shell/login leftovers.
- S5 patient-shell leftovers SKIPPED: the sheet is unlayered on purpose to beat kit utilities (recon-2.1 section 3.7); converting needs kit changes, not a leftover. Next: login leftovers.
- S5 login leftovers SKIPPED: 0 counted style rules left (recon-2.1 section 2), nothing to convert. Next: final test run, then S7.
- Final test run on the finished tree DONE: tsc (both) 0; Vitest 309 files, 2496 passed, 1 skipped, 0 failed (2 more tests than S2: l-case FormModal); Pest 5993 passed, 35 skipped, 6 failed (the same architecture guards). Next: S7 performance recon (alone).
- Final proof on the finished tree DONE: auth/booking/public 264 shots, 0 missing, all identical to baseline-3r; computed styles differ only in the booking 'send a new code' countdown link (1px width), which also differs between two runs of the same build. Admin was last captured at l-case (admin CSS byte identical since), patient at l-picker, physio at l-settings.
- S7 DONE: perf recon on the finished build, run alone, 93 pages x mobile/desktop x 3 (perf-recon.md, perf-recon-pages.md). The Phase 1 prompt file does not exist, so the setup is described in the report. Main finding: physio case/session/documents download the survey library up front. Next: S8.
- renderer memory restored 6g/8g -> 1g/2g 2026-12-01 08:14 EET.
- S8 DONE: morning-report.md, decisions-1.md (budget figures updated), decisions-2.md, commit plan above. Run complete.
