# React + Tailwind full flow: final report

Branch `work/from-play`, base `0f9f58ceb`. 2026-11-29. Prompts: `claude/react-tailwind-full-flow-prompt.md`, plus the user's follow-up of the same day (bring Docker back, clear the queue, finish every phase), plus the "fast plan" the user approved at about 17:25.

Nothing is committed or staged. Every phase is in the working tree of the main checkout, and each phase also has its own patch, so it can be committed separately (see section 1).

## 1. Files per phase, ready to commit

Each patch is relative to the one before it, in this order: B, A2, C, D, E, brand blue. To commit one phase at a time from the working tree, run `git apply --cached /home/user/playwright-verify/locks/<patch>`, check `git diff --cached`, then commit. Do the next phase after that. The file lists are next to the patches as `<name>.files`.

| # | Phase | Patch (`/home/user/playwright-verify/locks/`) | Files | Suggested commit message |
|---|---|---|---|---|
| 1 | B: leftover CSS | `phase-b.patch` | 57 (6 new, 3 deleted) | `refactor(spa): move painMap, page loader, admin kit and settings/templates skins to Tailwind; layer the critical CSS` |
| 2 | A2: approved bug fixes | `phase-a2.patch` | 7 (2 new) | `fix(physio): Arabic Appointments no longer crashes (#185); translate the WhatsApp reminders sidebar item` |
| 3 | C: patient and booking CSS | `phase-c.patch` | 48 (19 new, 2 deleted) | `refactor(spa): convert patient home, notifications, shell, case detail, profile and booking CSS to Tailwind; split ProfileScreen` |
| 4 | D: code health | `phase-d.patch` | 61 | `refactor(spa): kit props instead of className, file splits, tokens for the last hex literals, lower guard ceilings` |
| 5 | E: types and bundle | `phase-e.patch` | 22 (3 new) | `perf(spa): lazy panel shells and per-host CSS closures; fix the remaining tsc errors` |
| 6 | Brand blue (visible change) | `phase-brand-blue.patch` | 14 | `style(spa): use the brand blue for Patient and Physio dark instead of sky blues` |

Test files changed, and why:
- `tests/Unit/Views/PainMapArtworkTest.php` (B): the painMap CSS assertion moved to `PainMapImage.test.tsx`, as approved in the prompt.
- `tests/Unit/Architecture/styling-source-ceilings.php` (B, C, D) and `page-markup-ceilings.php` (D): ceilings lowered only, never raised. Entries for deleted files were removed.
- `tests/Unit/Architecture/PortalTokenGuardTest.php` (C): two entries removed from the exempt list (`patient-shell.css` and `painMap.css` no longer need it). This tightens the guard.
- New tests: `Calendar.test.tsx` cases and `localizeShell.physioNav.test.ts` (A2); the `portalSources.test.ts` cases (E); `PainMapImage.test.tsx` checks (B).
- E-bundle lowered the public "closure is sane" floor in `portalSources.test.ts` from 50 to 35. **This waits for the user's OK** (section 7).

## 2. What each phase did

- **B:**
  - `painMap.css`, `page-loader.css` and `templates-skin.css` deleted.
  - `admin.css` 25 → 0 rules; `settings-skin.css` 39 → 12.
  - The critical CSS is in a `tl-critical` layer.
  - SurveyJS stays CSS, with the reason recorded.
  - Report: `react-full-flow-phase-b.md`.
- **A2** (approved by the user at about 16:00 on 2026-11-29):
  - the `ar-u-nu-latn` FullCalendar locale is built once, which fixes the Arabic Appointments crash;
  - the `reminders` key is added to the Physio shell translations.
  - Proof: of the 454 Arabic Physio shots, 16 Appointments shots and 244 shots with the sidebar label box differ; nothing else does. Report: `react-full-flow-phase-a.md`.
- **C:**
  - `patient/home.css` and `patient/notifications.css` deleted;
  - `case-detail.css` 63 → 10; `profile.css` 100 → 23; `patient-shell.css` 35 → 1; `booking-public.css` 23 → 22;
  - `ProfileScreen.tsx` 496 → 90 lines, split into 16 files under 200 lines.
  - Reports: `react-full-flow-phase-c-c2-*.md`; the C1 coverage is in `react-full-flow-phase-c1.md`.
- **D:**
  - Kit components take opt-in props instead of `className` (`faceClassName`, `contentClassName`), plus new kit parts.
  - Large files split: `RowActions`, `FilterBar`, `Pagination`, `CaseExamTab`, admin `TherapistDetails`.
  - The last guarded hex literals moved to tokens.
  - `kit.save` and hard-coded copy props fixed.
  - The `Sidebar.tsx` and `GlobalPopups.tsx` splits were reverted, because their guards pin file paths (section 7).
  - Report: `react-full-flow-phase-d.md`.
- **E:**
  - tsc 10 → 0.
  - The panel shells are lazy, so `main.js` went from 931 KB to about 519 KB.
  - auth, booking and public each carry only their own utilities.
  - Reports: `react-full-flow-phase-e-tests.md` and `react-full-flow-phase-e-bundle.md`.

## 3. Final checks on the merged tree (B + A2 + C + D + E)

| Check | Phase 0 (HEAD) | Final |
|---|---|---|
| tsc | 10 errors | **0** |
| Vitest (`CI=true`) | 47 failed / 14 files | **42 failed / 11 files**, every one in the Phase 0 list (Subscription 24, Appointments 7, marketing 2, print 2, and one each in messages, IncomeStatement, PhysioExercisesPage, CaseDetailPage, SessionExercisesSection, ProfileTab and GlobalPopups). The load-sensitive `design.test.ts` and `scene.test.ts` passed this time |
| Architecture guards | 11 failed / 110 passed | **6 failed / 115 passed**, all 6 already failed at HEAD |
| Pest ×2 | 16 failed / 5,986 passed, both runs | **12 failed / 5,987 passed, both runs, identical**: the 5 Feature tests from the A1 recon and 7 architecture tests, all in the Phase 0 list. A guard fix after that run took the architecture count to 6 |
| Screenshots, 2,712 shots against baseline-2 | — | 2,644 of 2,712 compared on build `final-2`: **2,379 identical, 265 different, 68 not captured**
- **260 different = A2, exactly.** All Arabic Physio. The diff-box script put 16 on the Appointments page and 244 inside the sidebar-label box, with 0 anywhere else.
- **3 different = a regression, fixed:** `patient/notifications__*__ar__1440`. Main's guard fix `text-left` → `text-end` moved Arabic dates to the right, because the `<time>` has `dir="auto"`. Restored with `rtl:…:[text-align:left]` (build `final-4`): all 18 shots of that route and width are identical.
- **2 different = load flakes:** `admin/admins__error__ar__390` and `patient/case-detail__empty__ar__390` (12 px). Both are identical when re-captured alone on `final-4`.
- **68 not captured:** C1 states for patient `home` (cards, guardian notices, hovers) and `case-detail` (closed-case download, exercises modal). Their harness `expect`/hover selectors still name classes the C2 home lane removed (`.cd-case-download-btn`, `.pt-therapist-card .tm-btn--primary` and others), so the harness dropped them. The C2 home lane proved these states at 0 px with its own before/after capture (96 shots), but they were **not re-captured on the final tree**. Follow-up: point `states-c1.mjs` at the `data-pt` hooks and re-run.
- **After `final-2`:** the `@source not` lines in auth/booking/public CSS and the `GlobalPopups` revert. Re-capture of auth, booking, public and Physio at 1440 on `final-3`: 620 shots: **448 identical, 172 different, all A2** (Arabic Physio: 5 Appointments plus 167 sidebar-label boxes, 0 other). Auth 72, booking 168, public 24 and every English Physio 1440 shot are identical. Summaries: `react-css-to-tailwind-screens/diffs/{final-full,final3-recheck,final4-recheck,a2-arabic-physio,phaseB-full}/`. |

The fast plan replaced the per-phase full checks with this one final check. Each phase was still checked per file (lane diffs) and with the architecture guards after each merge. Phase B also had its own full check: 2,694 of 2,712 identical, and the 18 others were the known notifications load flake, which matched at 0 px when re-captured alone twice and on HEAD.

## 4. Bundle budget (numbers unchanged, as instructed)

| Sheet | Phase 0 | Final | Limit | Gap | Proposed limit |
|---|---:|---:|---:|---:|---:|
| `main.js` | 931.1 KB | under limit | 839.8 KB | — | about 560 KB |
| auth.css | 277.9 KB | 100.6 KB | 146.5 KB | passes | keep |
| booking.css | 301.0 KB | 127.0 KB | 146.5 KB | passes | keep |
| public.css | 277.9 KB | 84.9 KB | 146.5 KB | passes | keep |
| admin.css | 331.9 KB | 347.3 KB | 146.5 KB | +200.8 KB | 360 KB now, about 260 KB after excluding admin's unused sources |
| physio.css | 395.0 KB | 419.4 KB | 146.5 KB | +272.9 KB | 430 KB now, about 370 KB after excluding |
| patient.css | 407.9 KB | 415.3 KB | 146.5 KB | +268.8 KB | 430 KB now, about 260 KB after excluding |
| Vite total | 8,116.8 KB | 7,700.5 KB | 6,347.7 KB | +1,352.8 KB | 7,800 KB |
| site home CSS | 100.1 KB | 100.1 KB | 98.1 KB | +2.0 KB | out of scope (marketing site) |

The panel sheets grew a little because converted page CSS became utilities. The same `@source not` exclusion used for auth, booking and public would cut them by 10 to 38%, but none would reach 146.5 KB. **The limits are the user's decision.**

## 5. Brand blue

Applied last, as its own patch (`phase-brand-blue.patch`, 14 files). This is a visible change on purpose. Full detail: `react-full-flow-brand-blue.md`.

- **Patient:** every sky accent (`#0ea5e9`, dark `#38bdf8`, the sky tints, the dark profile/home button `#2563eb`/`#60a5fa`) now reads the guideline blue `--brand-patient` `#0369a1` (dark `--dark-primary-patient` `#0a7cbc`). The tints are `color-mix` steps of it. This covers the tokens the C2 lanes created (`--pt-prof-*`, the home, case, profile and shell class files).
- **Physio dark:** the leftover `#5ba4e0` / `#7bb6e7` / `#8ed0ff` in reminders, charts, appointment pills, the calendar (`fullcalendar.css`) and the sidebar (`panel-theme.css`) now use `--dark-primary-physio` `#2a7ac0`, with `--dark-primary-ink-physio` for text on dark.
- **Site contact form:** the focus colour uses the site blue instead of the Admin blue.
- **Proof** (its own before/after, never against baseline-2): BEFORE = the final merged tree (`final-2`), AFTER = plus brand blue (`bb2-1`), at 1440 px:
  - Patient en: 62 of 70 shots changed;
  - Patient ar: 62 of 70 changed;
  - Physio dark: 6 of 59 changed (analysis, appointments ×2, patient appointments ×2, reminders);
  - Admin dark: 0 of 37 changed.
  - Every change seen in the 14 crops (`react-css-to-tailwind-screens/brand-blue-review/`, git-excluded) is a blue accent: buttons, links, tints, rings, icons, chart bars, calendar chips.
- **Contrast:** white on the new Patient primary is about 5.9:1, against about 2.8:1 on the old sky. Dark `--pt-primary` as text is 3.93:1. No such text appeared in the dark crops (those uses carry `dark:text-white` or sit on a light surface).
- **Not covered** by the fast-plan proof: narrow widths, Physio colored/white and Arabic, and 20 Patient hover/click states per locale that timed out under load.
- **Kept, for your decision:** the info status tone (`#1d4ed8`, dark `#60a5fa`), the marketing hero connector `#60A5FA` ("per mockup"), the chart indigo, the online-booking cyan, the WhatsApp preview, the auth gradient and the 404 art.
- **Note:** this departs from the live Filament Patient panel (`PatientPanelProvider` primary `#0EA5E9`), as the user asked.

## 6. Housekeeping done

- Renderer memory restored to 1 GiB / 2 GiB: done at about 19:40 (`docker update --memory 1g --memory-swap 2g myproject-renderer-1`; inspect shows 1,073,741,824 / 2,147,483,648, container healthy).
- Temporary shots, diff images, scratch builds and the old lock script were deleted. Kept: `baseline`, `baseline-2`, and the `summary.md` / `summary.json` files.
- Worktrees under `.worktrees/` (git-ignored) are kept for review; see section 9.

## 7. Waiting on the user's decision

1. **Budget limits** for admin, physio and patient CSS and the Vite total (section 4).
2. **Public closure floor:** `portalSources.test.ts` was lowered from 50 to 35 for public only, because public's real closure is 41 files. Approve, or I revert it.
3. **Guard path updates for two finished splits.**
   - `Sidebar.tsx` (271 → 159 lines plus `SidebarProvider.tsx` and `sidebarPersist.ts`): `ShellSidebarGuardTest` reads `Sidebar.tsx` alone.
   - `GlobalPopups.tsx` (454 → 98 lines plus `briefing/`): the parity-exempt lists in `DesignSystemTokenGuardTest`, `DesignSystemContractGuardTest` and `InlineStylesGuardTest` name `GlobalPopups.tsx`.
   - Both splits are reverted until you approve moving those paths. D1's worktree `.worktrees/ff-d1` still has both splits.
4. **`BookingDocumentShell.php`** prints 22 class names for the booking first paint. Converting them needs this backend change.
5. **From the A1 recon:**
   - the 404 page: English or Arabic;
   - `PhysioAssignedTemplatesTest`: fixture fix, backend 422 hardening, or both;
   - the fixes in sections 4.2 to 4.4 for `LoginSpaTest`, `PhysioSessionExercisesTest` and `PhysioSettingsTest`;
   - the plan-lock copy.
6. **42 outdated Vitest expectations** (Subscription 24, Appointments 7, and others; list in `react-full-flow-phase-0.md` §3.2). They wait for your OK.
7. **Brand blue:** the info status blue (#1d4ed8) and the marketing hero connector (#60A5FA, "per mockup") were kept.

## 8. Follow-ups (not done, with the reason)

- **`patient/book-appointment.css`** (9 rules): the utility port differed by 354 to 689 px on the `time-picked` confirm button. Reverted.
- **`profile.css` picker panels** (23 rules left): the conversion failed 18 shots, because the harness's `fitHeight` stretches any element with `overflow-y-auto`. The `[overflow-y:auto]` fix was built but not proven by the 18:05 cut.
- **`case-detail.css`** (10 rules): it styles `FormModal` from outside. It needs opt-in `contentClassName` / `bodyClassName` / `footerClassName` on `FormModal`.
- **`patient-shell.css`** (1 rule): the unlayered focus ring. As a layered utility it loses to the kit inputs' outline.
- **`therapist-detail.css`** and **`login.css`**: not converted (out of time).
- **Strict `StylingSourceGuardTest`:** not switched on, because files outside the allow list still have rules.
- **Guard entries left in C2 files:** DesignSystemContract ×4 and UiDebt (booking screens' raw controls, the `pt-*` utility prefix rename, the `HomeTherapistCard` `tm-btn`). The exact fixes are in `react-full-flow-phase-d.md` §2.4.
- **C1 harness `expect` selectors** still name some removed classes (`.pt-guardian-banner`, `.tm-btn--primary` and others). Shots are still taken; only warnings fire.
- **Queue container (`myproject-queue-1`):**
  - Until the 16:29 reboot it crash-looped with `bash: docker/queue-workers.sh: No such file or directory` (exit 127, 256+ restarts since about boot), although the file exists in the checkout and is visible over `\\wsl.localhost`.
  - After the reboot it started normally.
  - Likely cause: Docker Desktop started the container before the WSL share behind its bind mount (`\\wsl.localhost\Ubuntu\home\user\myproject -> /var/www/html`) was ready, and the restart loop kept the empty mount.
  - Suggested fix: make the container wait for the file (for example, an entrypoint check that `docker/queue-workers.sh` exists before `exec`, or `restart: on-failure` with a delay). I changed nothing, per instructions.

## 9. Time lost to waiting

| Cause | Time | Effect |
|---|---|---|
| WSL Windows-interop break (`docker.exe` "Exec format error"); Docker itself kept running | about 11:02 → 15:50 (workaround) / 16:29 (reboot): **about 4 h 50 min** | Pest, architecture guards, `i18n:export` and every commit were blocked |
| Capture lock without a queue | Phase 0 single-shot reruns about 2 h; five jobs 31 → 75 min each; brand blue gave up after 40 min | Fixed at about 15:30 with a first-come queue; 3 slots from 15:51 |
| Full 2,712-shot captures under load (load 15 → 38) | 45 → 90 min each; Phase 0 ran two, Phase B one, the final one | The main reason the original plan needed 5 → 7 h |
| Laptop closed and reboot | 16:04 → 16:29, plus lost background jobs (C2 lane captures, Phase 0 Pest) re-run | About 25 min plus about 40 min of re-runs |
| Lane cut-offs (fast plan) | C2 18:05, D1 18:25 | Unproven work left as follow-ups (section 8) |

## 10. Worktrees and builds (git-ignored, safe to delete after review)

- `.worktrees/ff-int-a2`: the merged tree, the same as the main checkout's working tree, with its own `vendor`.
- `.worktrees/ff-bb2`: the merged tree plus brand blue.
- `.worktrees/ff-d1`: D1 with both splits.
- `.worktrees/ff-c2-*`, `ff-a2b`, `ff-e-*`, `ff-int`, `ff-phase0`, `ff-applycheck`, `ff-brand-blue`: lane copies.
- Builds: `storage/app/css-b0/*` in each.
