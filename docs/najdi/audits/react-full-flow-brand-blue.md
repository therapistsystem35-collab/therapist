# Lane brand-blue: report (final, on the merged A2-E tree, worktree ff-bb2)

Patch: `locks/phase-brand-blue.patch` (base = HEAD + b + phase-c + phase-d + phase-e), files in `locks/phase-brand-blue.files`. Build: `ff-bb2/storage/app/css-b0/bb2-1`.
BEFORE = main's final-2 capture of the merged tree without this patch; AFTER = bb2-1. Note bb2-1 was built before main's last sync (GlobalPopups, @source-not lines in auth/booking/public.css), so ignore daily-briefing popup differences in Physio; none showed up.

## What changed in this pass (on top of the patch described below)
Sky blues that the C2 lanes moved into new places, retargeted the same way:
| Where | Old | New |
|---|---|---|
| patient-tokens.css --pt-prof-callout-bg / -border / -text | #e0f2fe / #bae6fd / #0369a1 | brand 12% on white / brand 27% on white / brand |
| --pt-prof-sel-card-border-hover | #bae6fd | brand 27% on white |
| --pt-prof-sel-card-shadow-hover | rgba(14,165,233,.1) | brand 7% transparent |
| --pt-prof-sel-active-bg / -border / -shadow | #e0f2fe / #0369a1 / rgba(14,165,233,.16) | brand 12% on white / brand / brand 12% transparent |
| --pt-prof-eye-hover (light, dark) | #0ea5e9, #7bb6e7 | brand, var(--pt-primary-deeper) (dark ink) |
| profileClasses.ts, profilePickerClasses.ts focus shadow | rgba(14,165,233,.16) | var(--pt-primary-ring) |
| homeClasses.ts dark button | dark:bg #2563eb, dark:border #60a5fa | token bg (dark primary), dark:border var(--pt-primary-deeper) |
| caseModalClasses.ts video attachment link | #0ea5e9 / hover #0284c7 | text-pt-primary / hover:text-pt-primary-dark (the video link now matches the other links; the param is kept as _kind) |
| shells/patient/classes.ts dark mobile-nav active label | #8bc5f2 | var(--pt-primary-deeper) |
| panel-theme.css physio dark --sidebar-accent | rgba(91,164,224,.16) | dark primary 24% transparent |
| fullcalendar.css physio dark --appt-now, --appt-fc-brand-blue, scheduled bg / text / accent | #5ba4e0, .18 alpha, #9ec9ea | dark primary, dark primary 26%, ink var, dark primary |

Grep after the pass: no #0ea5e9 #0284c7 #38bdf8 #7dd3fc #e0f2fe #bae6fd #2563eb #5ba4e0 #7bb6e7 #8bc5f2 or sky rgba left in resources/js/spa except comments, `--dark-info` #60a5fa (info), and the site hero connector #60A5FA (kept).

## Tokens changed (patient-tokens.css, `[data-portal="patient"]`)
Brand = `var(--brand-patient)` #0369a1, dark = `var(--dark-primary-patient)` #0a7cbc. Tints are `color-mix(in srgb, <brand> N%, white|transparent)`.

| Token | Old | New |
|---|---|---|
| --pt-primary, --pt-panel-accent, --primary (light, white) | #0ea5e9 | brand |
| --pt-primary-dark (hover) | #0284c7 | brand 82% + black (new derived step) |
| --pt-panel-accent-hover (light, white) | #0284c7 | var(--pt-primary-dark) |
| --pt-primary-deeper | #0369a1 | brand (same colour) |
| --pt-primary-soft, --pt-prof-icon-bg, white sidebar-accent | #e0f2fe | brand 12% on white |
| --pt-primary-border, --pt-prof-icon-border | #bae6fd | brand 27% on white |
| --pt-primary-ring | rgba(14,165,233,.18) | brand 12% transparent |
| --pt-shadow-primary | .28 sky | brand 20% transparent |
| --pt-panel-accent-soft | .12 sky | brand 8% transparent |
| --pt-panel-input-ring | .25 sky | brand 17% transparent |
| --pt-prof-icon, --pt-prof-chevron-open, white sidebar-accent-text | #0369a1 | brand |
| --pt-prof-input-border-focus, white sidebar-ring | #0ea5e9 | brand |
| dark --primary, --pt-primary, --pt-panel-accent | #38bdf8 | dark primary |
| dark --pt-primary-dark, --pt-panel-accent-hover | #7dd3fc | dark primary 82% + black |
| dark --pt-primary-deeper | #bae6fd | dark primary 35% + white (ink, 11.0:1 on #0f172a) |
| dark primary-soft, accent-soft, sidebar-accent | .16, .18, .16 sky | dark primary 26, 28, 26% transparent |
| dark primary-ring, input-ring | .24 sky | dark primary 38% transparent |
| dark sidebar-ring | .5 sky | dark primary 80% transparent |
| dark sidebar-accent-text | #e0f2fe | dark primary 15% + white |
| dark --pt-shadow-primary | rgba(91,164,224,.2) | dark primary 34% transparent |
| dark --pt-panel-accent-contrast | #08111f | #ffffff (white on #0a7cbc 4.54:1; #08111f only 4.16:1) |
| dark profile button bg, hover | #2563eb | var(--pt-primary), var(--pt-primary-dark) |
| dark profile button border, hover border | #60a5fa | dark ink step |

The comment at :72 states why (brand rule 4, user request 2026-11-29, differs from Filament #0EA5E9).
Check in the shots: `--pt-panel-accent-contrast` also feeds `--sidebar-primary` in patient-shell.css, so the dark active sidebar pill may turn white. If it does, revert that one token (cost: 4.16:1 button text in dark).
C2-PROFILE claims the Profile lines of this file. I edited :340-346, :354 and :543-546 as the brief asked, so expect a small merge there.

## Physio dark
| File | Change |
|---|---|
| reminders-skin.css | New `--rm-fill`, `--rm-fill-hover` (light = the old primary, so light is unchanged; dark = --dark-primary-physio and 82% + black). Dark `--physio-primary` = ink var (text and links, 10.2:1), hover = ink 80% + white. soft-bg 24%, border-soft 45%, tint 12% of the dark primary. `--rm-blue` = dark primary, `--rm-blue-ink` = ink var, `--rm-blue-soft` 26%. |
| components/physio/reminders/remindersClasses.ts | Two classes (current-page button, lock button) use `bg-(--rm-fill)`, `border-(--rm-fill)`, hover `bg-(--rm-fill-hover)`. This is the only non-CSS edit. One token cannot be both the white-text fill (4.52:1) and link text on the dark page (3.95:1). |
| chart-palette.css:126 | `--chart-volume` = --dark-primary-physio |
| appointment-palette.css:90 | pill 24% of dark primary, pill text = ink var (7.75:1) |
| site/contact.css:224-225 | focus border var(--tl-blue), ring color-mix 12% of it |

## Shots (AFTER vs BEFORE, pixelmatch threshold 0)
Scope, because main's BEFORE capture and the capture queue left about 50 minutes: Patient en 1440 (90 shots, all themes), Patient ar 1440 (90), Physio dark en 1440 (59), Admin dark en 1440 (50). Narrow widths, Physio colored/white and Physio ar were not captured. 20 Patient shots per locale failed to capture under load (hover/click timeouts) and are absent from both.
| Portal | Compared | Identical | Changed |
|---|---|---|---|
| Patient en 1440 | 70 | 8 | 62 |
| Patient ar 1440 | 70 | 8 | 62 |
| Physio dark en 1440 | 59 | 53 | 6 |
| Admin dark en 1440 | 37 (13 have no BEFORE yet) | 37 | 0 |

Patient identical (no blue token paints): book-appointment default / cancellable-bookings / cancellable-hover / white, home loading, therapist-detail empty. Physio changed: analysis default dark (chart volume bars), appointments default and create-modal (calendar today, scheduled status), patient-appointments default and schedule-modal (same calendar), reminders default (rm-blue tokens). All Physio changes are in blue-token areas; every other Physio dark shot is 0 px. Admin dark is 0 px, so `appointment-palette.css` dark does not reach Admin.
Changed shots (name, pixels), per portal:
```
## patient
book-appointment__time-picked-booking__colored(54819) book-appointment__time-picked-hover__colored(54767) book-appointment__time-picked__colored(54823) book-appointment__time-picked__dark(54837) case-detail__default__colored(124144) case-detail__default__dark(116177) case-detail__empty__colored(106294) case-detail__error__colored(3836) case-detail__session-rows-unpaid__colored(125016) case-detail__white__white(133922) home__coarse-pointer__colored(61672) home__coarse-pointer__dark(71462) home__default__colored(61672) home__default__dark(71462) home__empty__colored(8875) home__error__colored(3836) home__hover-book__colored(61597) home__rail-collapsed-hover__white(66477) home__rail-collapsed__colored(64744) home__rail-collapsed__dark(66477) home__rail-collapsed__white(66477) home__reduced-motion__colored(61672) home__reduced-motion__dark(71462) home__white__white(71450) notifications__default__colored(8031) notifications__default__dark(17537) notifications__empty__colored(8031) notifications__error__colored(7291) notifications__white__white(17434) profile__danger-disabled__colored(63160) profile__danger-hover__colored(86282) profile__default__colored(11220) profile__default__dark(21020) profile__focus-input__colored(11220) profile__form-422__colored(11219) profile__form-422__dark(21018) profile__guardian-danger-zone__colored(86282) profile__guardian-danger-zone__dark(76568) profile__hover-button-real__colored(11194) profile__hover-button__colored(11220) profile__password-open__colored(18902) profile__password-open__dark(28707) profile__phone-transfer-confirming__colored(117784) profile__phone-transfer-hover-cancel__colored(117784) profile__phone-transfer-modal__colored(117784) profile__phone-transfer-modal__dark(98753) profile__picker-nationality__colored(7073) profile__picker-nationality__dark(16867) profile__picker-phone-option-hover__colored(12270) profile__picker-phone__colored(12270) profile__picker-phone__dark(22070) profile__reduced-motion__colored(11220) profile__save-busy__colored(11169) profile__selector-hover__colored(92402) profile__theme-menu-hover__colored(26666) profile__theme-menu__colored(19681) profile__theme-menu__dark(28408) profile__white__white(20992) therapist-detail__default__colored(50536) therapist-detail__default__dark(9790) therapist-detail__error__colored(3836) therapist-detail__white__white(60314) 
## patient-ar
book-appointment__time-picked-booking__colored(54811) book-appointment__time-picked-hover__colored(54795) book-appointment__time-picked__colored(54812) book-appointment__time-picked__dark(54829) case-detail__default__colored(117735) case-detail__default__dark(116247) case-detail__empty__colored(106415) case-detail__error__colored(4556) case-detail__session-rows-unpaid__colored(118286) case-detail__white__white(127482) home__coarse-pointer__colored(57420) home__coarse-pointer__dark(67194) home__default__colored(57420) home__default__dark(67194) home__empty__colored(4611) home__error__colored(4556) home__hover-book__colored(57419) home__rail-collapsed-hover__white(62227) home__rail-collapsed__colored(60492) home__rail-collapsed__dark(62239) home__rail-collapsed__white(62227) home__reduced-motion__colored(57420) home__reduced-motion__dark(67194) home__white__white(67167) notifications__default__colored(7807) notifications__default__dark(17313) notifications__empty__colored(7807) notifications__error__colored(8075) notifications__white__white(17222) profile__danger-disabled__colored(63190) profile__danger-hover__colored(86293) profile__default__colored(11225) profile__default__dark(20913) profile__focus-input__colored(11225) profile__form-422__colored(11225) profile__form-422__dark(20913) profile__guardian-danger-zone__colored(86293) profile__guardian-danger-zone__dark(76488) profile__hover-button-real__colored(11204) profile__hover-button__colored(11225) profile__password-open__colored(18803) profile__password-open__dark(28502) profile__phone-transfer-confirming__colored(117801) profile__phone-transfer-hover-cancel__colored(117801) profile__phone-transfer-modal__colored(117801) profile__phone-transfer-modal__dark(98805) profile__picker-nationality__colored(7074) profile__picker-nationality__dark(16756) profile__picker-phone-option-hover__colored(12275) profile__picker-phone__colored(12275) profile__picker-phone__dark(21963) profile__reduced-motion__colored(11225) profile__save-busy__colored(11181) profile__selector-hover__colored(92413) profile__theme-menu-hover__colored(26676) profile__theme-menu__colored(19686) profile__theme-menu__dark(28312) profile__white__white(20875) therapist-detail__default__colored(50536) therapist-detail__default__dark(9763) therapist-detail__error__colored(4556) therapist-detail__white__white(60283) 
## physio
analysis__default__dark(195866) appointments__create-modal__dark(6981) appointments__default__dark(10284) patient-appointments__default__dark(21948) patient-appointments__schedule-modal__dark(14700) reminders__default__dark(2702) 
```
Check: I viewed 14 before/after crops (home colored/dark/white, profile colored/dark/ar, case-detail dark, notifications dark, therapist detail, home dark ar, analysis, appointments, patient appointments, reminders). Every change is a blue accent: buttons, links, tints, rings, icons, chart bars, calendar today and scheduled chips. Crops: `docs/najdi/audits/react-css-to-tailwind-screens/brand-blue-review/` (git-excluded).

## The two open risks
1. Dark patient active sidebar pill: NOT white. It stays a dark navy pill (home, profile, case-detail dark shots), so the `--pt-panel-accent-contrast` white change is safe.
2. Dark `--pt-primary` as text (3.93:1): in the dark shots no primary-coloured text on a dark surface showed up. Components that use `text-pt-primary` carry `dark:text-white` or sit on a light surface (case modal icon on #e8f2f8). Remaining uses are fills and rings, where 3.93:1 passes the 3:1 non-text rule. Not a blocker; a patient ink token is only needed if a new text use appears.

## Contrast (computed, WCAG)
| Pair | Before | After |
|---|---|---|
| Patient light: white on primary button | 2.77 | 5.93 |
| Patient light: white on hover | 4.10 | 7.87 |
| Patient light: link and focus ring on white | 2.77 | 5.93 |
| Patient dark: button text on primary | 8.83 | 4.54 |
| Patient dark: primary as text on #0f172a | 8.33 | 3.93 (below 4.5 as text; ring passes 3:1) |
| Patient dark: ink step as text | n/a | 11.03 |
| Physio dark: white on fill | 2.68 | 4.52 |
| Physio dark: reminders links | 6.66 | 10.20 |
| Physio dark: scheduled pill text | 8.48 | 7.75 |
| Physio dark: fill as focus ring on page | 6.66 | 3.95 (passes 3:1) |

Open: patient dark `--pt-primary` is also used as text by other patient components (3.93, below AA). The fix needs a patient ink token and class changes, which the brief excluded. Needs a decision.

## Checks
- tsc: 0 errors on ff-bb2. Vitest: pages/patient, shells/patient, components/patient, styles, physio Reminders: 9 files, 78 tests passed. No test edited. No Pest (main runs it).
- Mail: the mail token export (`resources/js/generated/tokens.json`, `scripts/tokens-export.mjs`) is untouched. It cannot resolve color-mix, so check its output before the next export.

## Kept, needs user decision
info #1d4ed8 / #60a5fa, chart indigo, online-booked cyan, WhatsApp preview, auth gradient, site hero connector #60A5FA (site/home.css:150), not-found SVG art, Admin #3e6ab3, rail #2080be (booking-public --tl-blue), site/auth #1a6b9e, mail tokens. Physio dark link hover (ink 80% + white) and fill hover (82% + black) are my picks.
Not captured: narrow widths, Physio colored/white, Physio ar. Same token values apply there.
