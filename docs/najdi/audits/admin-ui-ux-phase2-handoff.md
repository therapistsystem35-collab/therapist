# Admin UI/UX Phase 2: handoff

Nov 21, 2026. This is for the next session that continues `claude/admin-ui-ux-polish` (Phase 2).

**Before starting:** run `git status` and `git diff --stat`. Then read the reports from Part A and Part B, or check their files if those sessions ended. Nothing has been staged or committed.

## Inputs

- **Recon:** [admin-ui-ux-recon.md](admin-ui-ux-recon.md). Sections 1 to 10, plus the Therapist Details design spec in section 10.
- **Defaults for the open questions:** recon section 9, Q1 to Q6. They are in use unless the user overrides them.
- **"Before" screenshots and DOM metrics:** `docs/najdi/audits/admin-ui-ux-screens/before/` (gitignored). The capture script is `/home/user/playwright-verify/admin-uiux-capture.mjs`.
- **Admin session cookie:** `/home/user/playwright-verify/admin-session-cookie.txt`. The Arabic cookie is `admin-locale-ar-cookie.txt`. Both expire. To make a new one, follow the tinker recipe in the memory note `no-browser-use-jsdom-alpine`, using `App\Domains\Users\Models\User` and `isAdmin()`.

## Status

| Part | State | Notes |
|---|---|---|
| Phase 1 recon | Done | |
| A. English lock | **Done** | `boot.ts` lock in place. Live check with `tl_locale=ar` on Dashboard, Leads and Exercises: `lang=en`, `dir=ltr`, sidebar on the left, 0 Arabic strings, no raw keys. Bare `toLocaleString` replaced with `formatCount`; `Ltr` atom applied to phones and emails; hard-coded English moved to admin keys (listed in the Part A report). Not yet checked: digits in the Analytics charts. ESLint cannot run, because the repo has no `eslint.config.*`. `lib/i18n/messages.test.ts` already fails on the `booking` group; that failure is not from this work |
| B. Building blocks | **Done**. 919/920 tests pass; the 1 failure is the pre-existing `messages.test.ts`. Physio fixture shots are byte-identical before and after. Admin pages not screenshotted yet. Next step: in each page, swap `text-success` text to the soft-foreground token, because admin `--success` #4CAF93 is 2.7:1 on white | Admin-scoped tokens in `styles/admin.css`; opt-in props on shared components (`StatCard variant="compact"`/`emptyText`, `StatGrid columns`, `DetailHeader layout="identity"`, `Card stackHeaderActions`, `RowActions size/touch`); StatusBadge map in `lib/admin/statusTone.ts`; formatters in `lib/admin/format.ts`; typed confirm in `ConfirmModal`; sidebar collapse below 1024 |
| C. Therapist Details | **Done** | Spec parts A to H shipped. 30/30 page tests pass. Screenshots in `after/therapist-details--*`. Leftovers: the toast still says "Therapist deactivated" (`admin.therapists.*`, F8); the copy-email tooltip and the accessible name share one label; the phone Remove action and the patient-usage meter are covered by tests only, because the dev therapist has no rows or limit. `TranslationSourceGuardTest` fails on `SubjectiveInfoPage.tsx` `kit.save` and `I18nProvider.test.tsx` `x.k`; those files belong to other sessions |
| C. Other pages (C.1 to C.27) | Not started | Use the recon section 6 per-page reviews, but apply the 6.0 corrections and exclusions first |
| D. Copy | Not started | Developer copy is listed under T8 in recon 6.1 |
| Verification 1 to 11 | Not started | |

## Next steps, in order

1. Confirm Parts A and B are complete: `npx tsc --noEmit` and `npx vitest run --config vitest.config.ts resources/js/spa`. Compare Physio screenshots before and after.
2. Therapist Details, following spec H.1 to H.13.
3. The remaining pages, in batches of about 5 pages per agent:
   1. Dashboard, Admins, Therapists, Patients, Patient detail, Leads.
   2. Templates, Exercises, Exercise details, Library import, Blog posts, Blog form, Blog categories.
   3. Analytics, AI usage, AI brief limits, Plans, Plans view mode, Plan details, Billing.
   4. Whish Pay, Company expenses, System errors, Storage, Contact submissions, System activity, Notifications (admin variant), Settings, Seeds.
   5. Sidebar "Developer" group, and dialogs.
4. Run the verification scripts (prompt verification 1 to 3). To re-capture, re-run `admin-uiux-capture.mjs` with `after/` as the output folder.
5. Write the report, `docs/najdi/audits/admin-ui-ux-report.md`:
   - files changed, one line each;
   - relabels, old to new;
   - removed duplicates;
   - everything marked *needs backend*, which includes the middleware order in `bootstrap/app.php`, the server date labels and the Seeds password copy.

## Rules to keep

- Do not change the data inventory.
- Do not touch the backend, except `lang/{en,ar}/admin.php`. `ar` holds English text by design, so keep the keys in both files in sync.
- Make every shared-component change opt-in, so Physio and Patient stay identical.
- Do not run git checkout, stash, commit, stage or push.
- Do not take any seed, wipe, import, clear or payment action while testing.
- Keep the user's unrelated uncommitted edits: booking, `ConfirmModal.tsx`, `SubjectiveInfoPage`, `patient_health` lang, and `lib/dates/format.ts`.
