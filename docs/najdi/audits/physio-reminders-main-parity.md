# Physio WhatsApp reminders: main parity

Route `/physio-dashboard/reminders`. Source of truth: origin/main `Reminders.php`, `reminders.blade.php` + 6 partials, `public/css/filament/Physio/Pages/reminders.css`, `Physio/feature-lock-screen.css`, `shared/empty-state.css`.

## Files changed
- `resources/js/spa/components/physio/reminders/RemindersView.tsx` (new): the ported markup and data wiring. Kept out of `pages/` so the design-system guards (no raw `<button>`, no page-only classes, classless-div ratchet) are not touched.
- `resources/js/spa/components/physio/reminders/remindersFormat.ts` (new): chip tones, progress-bar segments, step labels, Arabic reprint of server times, hint keys, page window.
- `resources/js/spa/pages/physio/RemindersPage.tsx`: now only mounts `RemindersView` (removes the old classless div at line 148).
- `resources/js/spa/styles/reminders-skin.css` (new) + one `@import` line in `styles/physio.css`: reminders.css and feature-lock-screen.css ported verbatim.
- `resources/lang-parts/{en,ar}/physio/reminders.php`: full key set rewritten (`upgrade` kept, used by PlanLockDialog).
- `resources/js/spa/pages/physio/RemindersPage.test.tsx` (new, 9 tests).
- Screenshots + `capture.log` in `docs/najdi/audits/physio-reminders-screens/` (gitignored; `.gitignore` is `*` / `!.gitignore`). Script: `/home/user/playwright-verify/reminders-main-parity-shots.mjs`.

## Parity table
| Section | Main | React |
|---|---|---|
| Header | h1 28px/700, subtitle .93rem muted | same markup and CSS; subtitle copy now main's |
| Paused notice | amber `.rm-notice`, info icon, 2 lines | same (`InfoIcon` at 1.5 stroke for heroicon-o) |
| Tabs | segmented, Past first then Upcoming | same order (React had Upcoming first) |
| Search | 16rem..24rem, icon inset, 400 ms debounce, maxlength 100, `dir=auto` | same, debounce synced to `q` |
| Range | segmented control, Past only | same |
| Filters | pills with counts; red count on Not delivered, amber on No confirmation | same; tone from API `tone` |
| List | 3-col table (Patient, Appointment, Status), day group rows on Upcoming, cards at <=54rem container, phone layout <=30rem | same CSS container queries |
| Row | name link (or plain), appointment + location small, chip, 4-segment bar, latest event / "Sends ...", toggle, hint + Open patient | same; Past shows `appointment`, Upcoming shows time |
| Tracker | 4 steps, dot + connector, vertical at <=54rem | same, opens from toggle |
| Read note, pagination | info note; "Showing X to Y of Z reminders", Previous, 5-page window, Next | same; scrolls to tabs on page change |
| Empty states | search / filter / range / past / upcoming, with Clear search, Show all, Search all dates, Show all dates | same copy, shared physio EmptyState look |
| Lock screen | `tl-feature-lock` card, plan badge, title, body, button | same |
| Locale | English only | en + real Arabic, Latin digits (physio numerals), `Ltr` for untranslatable server English and plan name |

## Deliberate differences
- Font is the SPA `--font-sans` (Manrope then IBM Plex Sans Arabic) instead of `--tl-font-sans`.
- Tokens main reads from `.fi-panel-physio` are defined on `.rm-page` / `.tl-feature-lock`; dark selector is `[data-portal="physio"][data-theme="dark"]`.
- Loading: list dims to 60% while refetching (main shows a Livewire overlay); a blank 10rem box before the first answer.
- Hints and step labels are translated client-side from label + tab (backend sends English).
- Rows navigate with the SPA router (main uses `wire:navigate`).
- Fixed an old React bug: "Sends Sends ..." (the API already includes "Sends").

## Needs backend
- Arabic for server-printed strings: `appointment` ("Tue, Nov 17, 2026 at 9:00 AM"), `day_label` ("Tomorrow · Thu, Nov 12"), `sends_at` ("Sends Wed, Nov 11 at 9:00 AM"). Source: `TherapistReminderLogService` (`sendsAtLabel`, appointment/day labels). Currently shown as-is, wrapped in `Ltr` under Arabic. `latest_event` and step `time` ("M j, g:i A") are reprinted in Arabic client-side.
- Lock screen title/body on main come from `PhysioPlanFeature::lockedTitle()`; React rebuilds them from `upgrade_plan` (no gap).
- Sidebar item "WhatsApp reminders" stays English in Arabic (shell labels, other session).

## Verification
- `npx tsc --noEmit`: only the known errors (exercises.ts x2, booking mobile.test.ts, LocationFormModal).
- `vitest run resources/js/spa/pages/physio/RemindersPage.test.tsx`: 9 passed.
- `i18n:export` run in container; `npx vite build` ok.
- Architecture guards (DesignSystemContractGuardTest, PageMarkupRatchetTest, InlineStyles, CssReachability, ComponentKit, token, import and related, 10 failures overall): none name RemindersPage, RemindersView or reminders-skin.css. PageMarkupRatchetTest reports classless_divs 9 vs ceiling 7; none from this page (it was 10 with the old RemindersPage.tsx:148). The 10 failures come from other files (Button.tsx, DataTable.tsx, booking and admin pages).
- Screenshots (user physio@example.com, GET only, tl_locale cookie): past, past-expanded, upcoming, empty-search, locked, each at 1440 and 375 in en and ar. Lock shots use an intercepted GET answer.
