# Admin UI/UX Phase 2: handoff

Nov 21, 2026. This is for the next session that continues `claude/admin-ui-ux-polish` (Phase 2).

**Before starting:** run `git status` and `git diff --stat`. Then read the reports from Part A and Part B, or check their files if those sessions ended. Nothing has been staged or committed.

## Inputs

- **Recon:** [admin-ui-ux-recon.md](admin-ui-ux-recon.md). Sections 1 to 10, plus the Therapist Details design spec in section 10.
- **Defaults for the open questions:** recon section 9, Q1 to Q6. They are in use unless the user overrides them.
- **"Before" screenshots and DOM metrics:** `docs/najdi/audits/admin-ui-ux-screens/before/` (gitignored, now emptied after the final report). The capture script is `/home/user/playwright-verify/admin-uiux-capture.mjs`.
- **Admin session cookie:** `/home/user/playwright-verify/admin-session-cookie.txt`. The Arabic cookie is `admin-locale-ar-cookie.txt`. Both expire. To make a new one, follow the tinker recipe in the memory note `no-browser-use-jsdom-alpine`, using `App\Domains\Users\Models\User` and `isAdmin()`.

## Status

Updated Nov 22, 2026. Full results, file list, parity tables and *needs backend* items: [admin-ui-ux-report.md](admin-ui-ux-report.md). Per-group reports are in `admin-ui-ux-phase2/`. Nothing is staged or committed.

| Part | State | Notes |
|---|---|---|
| Phase 1 recon | Done | |
| A. English lock | Done | Admin panel is en/ltr only. Live check: `lang=en`, `dir=ltr`, 0 Arabic text, 0 raw keys at 375, 768, 1024, 1440 |
| B. Building blocks | Done | Opt-in props and admin-scoped CSS only; Physio and Patient pixel-identical (64 screens, noise only) |
| C. Therapist Details | Done | Profile tab rebuilt in F2; page tests pass |
| C. Other pages (C.1 to C.27) and WhatsApp messages | Done | G0 to G6 plus fix-ups F1 to F3 and FX1 to FX4. WhatsApp messages: building blocks only, kept as in main by the user's decision (its table still scrolls at 768 and 1024) |
| D. Copy | Done | Every relabel, old and new, is in report section 4 |
| Verification 1 to 11 | Done | tsc 4 known errors; oxlint 8 errors, 143 warnings; test:spa 10 known failures, 2165 passed; Pest twice 21 failed, 5843 passed, identical; axe 0 violations; 0 unnamed controls; keyboard pass. Real sub-44 targets at 375: 214 to 71 |
| Report | Done | `admin-ui-ux-report.md` |
| Screenshot cleanup | Done | `before/`, `after/`, `parity/` emptied, `.gitignore` kept. `physio-reminders-screens/` kept on purpose. Parity scripts copied to `/home/user/playwright-verify/parity-tools/` |
| Physio WhatsApp reminders parity | Done (separate, user-requested) | See `physio-reminders-main-parity.md`; 9 tests pass |
| Commit | Not done | The owner reviews the diff and commits |

## Open items

- *Needs backend* (22 items): report section 9.
- Left for a later pass: report section 11 (date-time format mix, tables at 1280 to 1440, Analytics heatmap, 20px text links, WhatsApp messages table, 71 real sub-44 targets).
- Not ours and untouched: 9 Physio SPA tests, `messages.test`, booking guard failures, `classless_divs` at HEAD, Pest failures in other domains.

## Rules to keep

- Do not change the data inventory.
- Do not touch the backend, except `lang/{en,ar}/admin.php`. `ar` holds English text by design, so keep the keys in both files in sync.
- Make every shared-component change opt-in, so Physio and Patient stay identical.
- Do not run git checkout, stash, commit, stage or push.
- Do not take any seed, wipe, import, clear or payment action while testing.
- Keep the user's unrelated uncommitted edits: booking, `ConfirmModal.tsx`, `SubjectiveInfoPage`, `patient_health` lang, and `lib/dates/format.ts`.
