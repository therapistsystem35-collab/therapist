# React full flow: Phase C1 (harness coverage for the states never rendered)

Date: 2026-11-29. Build: `storage/app/css-b0/phase0-head` (HEAD `0f9f58ceb`). No repo code changed. This doc is the only file written in the repo.

## 1. Result
- **368 new shots** added to `baseline-2` (2,344 -> 2,712): patient 234, physio 130, admin 4. 81 new states. Add-only (see 5).
- **Self-check:** two full runs (run-a, run-b, 368 shots each) compared at pixel threshold 0. 366 identical, 2 different. Both were unstable states and were fixed in the state definitions (section 3). The fixed 18 shots (3 exercises-modal states + notifications white) were re-shot twice: **18/18 identical, 0 px**. The other 350 shots were identical between run-a and run-b. The final set is run-a with those 18 replaced by the fixed shots.
- Every new state declares `expect` selectors (and `expectMedia` for the media states). A state that can't be reached is **dropped** and the run exits non-zero. Final runs: 0 dropped.
- Docker was not needed (fixtures, build folder, host Chromium).

## 2. How the new states work (harness additions, all opt-in)
- `--c1` flag: run only the new states. Without it the old states plus the C1 states run.
- Per-state options: `context` (e.g. `hasTouch: true` makes `(pointer: coarse)` true), `media` (`emulateMedia`, reduced motion), `init` (init script, used to collapse the sidebar through `localStorage`), `add` (extra GET answers, e.g. session exercises and booking slots), `post[].hold` (keeps a write pending so busy/disabled/spinner faces render), `expect`, `expectMedia`.
- Hover states hover in `afterFit`, after the harness's own `mouse.move(0,0)`, and expect a `:hover` match.
- Probe: after the last step every leftover selector (from `leftover-selectors.json`, built by `extract-selectors.mjs` from the CSS files named in the batch reports) is tested with `querySelector`, media rules with `matchMedia`. The matches are stored per shot in `baseline-2/run-c1.json` (`selectors`).

## 3. Instabilities found and fixed
- `case-detail / exercises-modal`: the pain chart (Chart.js, running clock) behind the blurred overlay was still animating (diff box x53-1153, y531-703). The open step now waits 3 s before opening the modal (all three exercises-modal states).
- `notifications / white`: the known notifications flake (controls card 3-4 px height). The state now waits for the `notif-filter-btn` hook (width >= 768 only; it is absent on the phone layout) and 1.5 s.
- Earlier dev-run fixes (wrong selectors): profile theme menu trigger, Booking tab has no `data-settings-skin` (`Settings.tsx:90`), first profile input not hoverable.

## 4. Old hover states are duplicates of the default view
`capture.mjs` moves the mouse to (0,0) after the steps and before the screenshot, so every old `hover-*` state loses its hover. Checked with `cmp`: these `baseline-2` shots are byte-identical to the same route's default shot (colored, en, 1440): `patient/profile__hover-button`, `physio/patients__hover-button`, `physio/exercises__hover-tab`, `admin/analytics__hover-tab`. The fifth old hover state (`admin.therapists hover-button`) has the same cause by code (not compared). Old states are unchanged. New counterparts (`hover-button-real`, `hover-tab-real`, hover in `afterFit`, `:hover` expected) exist for all five: admin therapists, admin analytics, physio patients, physio exercises, patient profile.

## 5. baseline-2 addition
Lifted `u+w` on `baseline-2`, `admin`, `physio`, `patient` only; `cp` no-clobber (checked beforehand: 0 name collisions); wrote `run-c1.json` (per-shot records incl. matched selectors; the old `run.json` is untouched); `chmod -R a-w` again. Verified byte-equal copies; the PNG count is 2,712 (2,344 + 368). No existing file was overwritten.

## 6. New shots
Names follow `<portal>/<route>__<state>__<theme>__<locale>__<width>.png`. Each row below is a state group (both locales unless the locales column says otherwise).

| Route / state | Shots | Themes | Locales | Widths | Leftover selectors matched (union) |
|---|---:|---|---|---|---:|
| admin.analytics / hover-tab-real | 2 | colored | ar, en | 1440 | 0 |
| admin.therapists / hover-button-real | 2 | colored | ar, en | 1440 | 0 |
| patient.book-appointment / cancellable-bookings | 8 | colored, dark | ar, en | 390, 1440 | 7 |
| patient.book-appointment / cancellable-hover | 2 | colored | ar, en | 1440 | 5 |
| patient.book-appointment / time-picked | 8 | colored, dark | ar, en | 390, 1440 | 6 |
| patient.book-appointment / time-picked-booking | 4 | colored | ar, en | 390, 1440 | 6 |
| patient.book-appointment / time-picked-hover | 2 | colored | ar, en | 1440 | 5 |
| patient.book-appointment / white | 4 | white | ar, en | 390, 1440 | 7 |
| patient.case-detail / closed-download-disabled | 4 | colored | ar, en | 390, 1440 | 7 |
| patient.case-detail / closed-download-hover | 2 | colored | ar, en | 1440 | 6 |
| patient.case-detail / closed-no-pain | 8 | colored, dark | ar, en | 390, 1440 | 10 |
| patient.case-detail / closed-with-pain | 8 | colored, dark | ar, en | 390, 1440 | 9 |
| patient.case-detail / exercises-modal | 8 | colored, dark | ar, en | 390, 1440 | 44 |
| patient.case-detail / exercises-modal-empty | 4 | colored | ar, en | 390, 1440 | 21 |
| patient.case-detail / exercises-modal-hover-link | 2 | colored | ar, en | 1440 | 33 |
| patient.case-detail / session-rows-unpaid | 4 | colored | ar, en | 390, 1440 | 5 |
| patient.case-detail / white | 4 | white | ar, en | 390, 1440 | 7 |
| patient.home / cards-actionable | 8 | colored, dark | ar, en | 390, 1440 | 36 |
| patient.home / cards-closed-out | 8 | colored, dark | ar, en | 390, 1440 | 41 |
| patient.home / cards-hover-approve | 2 | colored | ar, en | 1440 | 18 |
| patient.home / cards-hover-decline | 2 | colored | ar, en | 1440 | 18 |
| patient.home / cards-hover-past-record | 2 | colored | ar, en | 1440 | 18 |
| patient.home / coarse-pointer | 8 | colored, dark | ar, en | 390, 1440 | 28 |
| patient.home / guardian-notices | 8 | colored, dark | ar, en | 390, 1440 | 38 |
| patient.home / hover-book | 2 | colored | ar, en | 1440 | 15 |
| patient.home / notice-dismiss-hover | 2 | colored | ar, en | 1440 | 22 |
| patient.home / rail-collapsed | 12 | colored, dark, white | ar, en | 768, 1440 | 47 |
| patient.home / rail-collapsed-hover | 2 | white | ar, en | 1440 | 37 |
| patient.home / reduced-motion | 8 | colored, dark | ar, en | 390, 1440 | 29 |
| patient.home / reduced-motion-sheet | 2 | colored | ar, en | 390 | 24 |
| patient.home / sheet-open | 6 | colored, dark, white | ar, en | 390 | 38 |
| patient.home / white | 4 | white | ar, en | 390, 1440 | 19 |
| patient.notifications / white | 4 | white | ar, en | 390, 1440 | 21 |
| patient.profile / danger-disabled | 4 | colored | ar, en | 390, 1440 | 14 |
| patient.profile / danger-hover | 2 | colored | ar, en | 1440 | 21 |
| patient.profile / guardian-danger-zone | 8 | colored, dark | ar, en | 390, 1440 | 30 |
| patient.profile / hover-button-real | 2 | colored | ar, en | 1440 | 4 |
| patient.profile / password-open | 8 | colored, dark | ar, en | 390, 1440 | 10 |
| patient.profile / phone-transfer-confirming | 4 | colored | ar, en | 390, 1440 | 37 |
| patient.profile / phone-transfer-hover-cancel | 2 | colored | ar, en | 1440 | 33 |
| patient.profile / phone-transfer-modal | 8 | colored, dark | ar, en | 390, 1440 | 50 |
| patient.profile / picker-nationality | 8 | colored, dark | ar, en | 390, 1440 | 23 |
| patient.profile / picker-phone | 8 | colored, dark | ar, en | 390, 1440 | 25 |
| patient.profile / picker-phone-option-hover | 2 | colored | ar, en | 1440 | 18 |
| patient.profile / reduced-motion | 4 | colored | ar, en | 390, 1440 | 11 |
| patient.profile / save-busy | 2 | colored | ar, en | 1440 | 5 |
| patient.profile / selector-hover | 2 | colored | ar, en | 1440 | 21 |
| patient.profile / theme-menu | 8 | colored, dark | ar, en | 390, 1440 | 21 |
| patient.profile / theme-menu-hover | 2 | colored | ar, en | 1440 | 14 |
| patient.profile / white | 4 | white | ar, en | 390, 1440 | 9 |
| patient.therapist-detail / white | 4 | white | ar, en | 390, 1440 | 8 |
| physio.dashboard / brief-meter | 6 | colored, dark, white | ar, en | 1440 | 0 |
| physio.dashboard / brief-meter-sheet | 6 | colored, dark, white | ar, en | 390 | 0 |
| physio.exercises / hover-tab-real | 2 | colored | ar, en | 1440 | 0 |
| physio.patients / hover-button-real | 2 | colored | ar, en | 1440 | 0 |
| physio.settings / dark-tab-booking | 4 | dark | ar, en | 390, 1440 | 0 |
| physio.settings / dark-tab-categories | 4 | dark | ar, en | 390, 1440 | 4 |
| physio.settings / dark-tab-exercises | 4 | dark | ar, en | 390, 1440 | 0 |
| physio.settings / dark-tab-practice | 4 | dark | ar, en | 390, 1440 | 7 |
| physio.settings / dark-tab-reminders | 4 | dark | ar, en | 390, 1440 | 9 |
| physio.settings / dark-tab-security | 4 | dark | ar, en | 390, 1440 | 8 |
| physio.settings / hover-categories-filter-button | 4 | colored, dark | ar, en | 1440 | 9 |
| physio.settings / hover-categories-soft-info | 4 | colored, dark | ar, en | 1440 | 9 |
| physio.settings / hover-categories-table-row | 4 | colored, dark | ar, en | 1440 | 9 |
| physio.settings / hover-exercises-switch | 4 | colored, dark | ar, en | 1440 | 1 |
| physio.settings / hover-practice-add-location | 4 | colored, dark | ar, en | 1440 | 12 |
| physio.settings / hover-practice-soft-danger | 4 | colored, dark | ar, en | 1440 | 12 |
| physio.settings / hover-practice-soft-info | 4 | colored, dark | ar, en | 1440 | 12 |
| physio.settings / hover-practice-soft-neutral | 4 | colored, dark | ar, en | 1440 | 12 |
| physio.settings / hover-practice-timezone-combobox | 4 | colored, dark | ar, en | 1440 | 12 |
| physio.settings / hover-profile-input | 4 | colored, dark | ar, en | 1440 | 17 |
| physio.settings / hover-profile-native-select | 4 | colored, dark | ar, en | 1440 | 17 |
| physio.settings / hover-profile-phone-dial | 4 | colored, dark | ar, en | 1440 | 17 |
| physio.settings / hover-profile-save-button | 4 | colored, dark | ar, en | 1440 | 17 |
| physio.settings / hover-reminders-native-select | 4 | colored, dark | ar, en | 1440 | 14 |
| physio.settings / hover-reminders-radio-pill | 4 | colored, dark | ar, en | 1440 | 14 |
| physio.settings / hover-security-change-password | 4 | colored, dark | ar, en | 1440 | 12 |
| physio.settings / hover-security-input-end-button | 4 | colored, dark | ar, en | 1440 | 12 |
| physio.settings / location-modal-add | 12 | colored, dark, white | ar, en | 390, 1440 | 16 |
| physio.settings / location-modal-edit | 8 | colored, dark | ar, en | 390, 1440 | 16 |
| physio.settings / location-modal-hover-input | 2 | colored | ar, en | 1440 | 15 |

State intent (what each group renders):
- patient.home: collapsed rail (colored/white/dark, 768 and 1440), rail hover (white), phone sheet open (390, three themes, also with reduced motion), white theme, coarse pointer, reduced motion, guardian banner + care-team notices, notice dismiss hover, cards (approved active/inactive, pending with countdown, pending expired, declined, waiting, approved with no cases), `.tm-btn` primary/ghost/cancel/disabled faces and their hovers, book button hover.
- patient.profile: white; guardian banner, identity selector, danger zone (enabled, disabled with hint), danger and selector hover; phone-transfer modal (plus confirming/spinner and cancel hover); phone and nationality pickers (and option hover); theme menu (and hover); password card open with eye button; save busy (spinner); reduced motion; real hover on Save changes.
- patient.notifications / therapist-detail / book-appointment / case-detail: white theme. Book appointment: day and time picked (confirm `.tm-btn--primary`, hover, busy/disabled), cancellable bookings (ghost buttons, hover). Case detail: closed case with pain data, closed case without pain data (download row), download hover and disabled (generating), unpaid / red / neutral dots, exercises modal (rich content with chips, equipment, notes, video/image/file attachments), empty exercises modal, attachment hover.
- physio.dashboard: brief usage meter in colored, white and dark at 1440 (35% fill) and in the phone sidebar sheet at 390 (90%).
- physio.settings: dark mode for the six non-Profile tabs at 390 and 1440 (Profile is already shot in dark); hover states (colored and dark, 1440) for save/default button, phone dial, native select, input, soft neutral/danger/info buttons, add location, time-zone combobox, radio pill, table row, filter/popover trigger, input-end button, change password, switch; `#location-form` modal (add in three themes, edit in two, input hover).
- admin.therapists, admin.analytics, physio.patients, physio.exercises, patient.profile: the `*-real` hover counterparts (section 4).

## 7. Leftover selectors still matched by no new shot
From `node coverage.mjs`: patient 265/306 matched (41 not), physio settings-skin 38/39 (1 not). Many of the 41 are dark-theme notifications rules (the existing dark default notifications shots show them, but the probe only runs on new states) and focus-only rules (`:focus`, `:focus-visible`, which need keyboard focus). Full list:

```
patient-shell.css :: [data-portal="patient"][data-theme="dark"] .pshell[data-page="notifications"]
patient/home.css :: [data-portal="patient"] .pt-home-top .pt-care-team-notice-dismiss:disabled
patient/home.css :: [data-portal="patient"] .pt-home .contact-link:hover
patient/home.css :: [data-portal="patient"] .pt-home .contact-link:focus
patient/home.css :: [data-portal="patient"][data-theme="dark"] .pt-home .pt-therapist-card:hover
patient/home.css :: [data-portal="patient"][data-theme="dark"] .pt-home :is(.tm-btn--cancel:hover, .tm-btn--ghost:hover:not(:disabled))
patient/home.css :: [data-portal="patient"][data-theme="dark"] .pt-home .tm-btn--primary:hover
patient/case-detail.css :: [data-portal="patient"][data-theme="dark"] .cd-empty-state
patient/case-detail.css :: [data-portal="patient"] .cd-attachment-link--video:hover
patient/case-detail.css :: [data-portal="patient"][data-theme="dark"] .cd-page .cd-case-download-btn:hover
patient/profile.css :: [data-portal="patient"] .pt-eye-btn:hover
patient/profile.css :: [data-portal="patient"] .pt-prof-page .flag-select__option:focus
patient/profile.css :: [data-portal="patient"] .pt-prof-page .phone-country-input .flag-select__option:focus
patient/profile.css :: [data-portal="patient"] .patient-theme-selector__menu-item:focus-visible
patient/profile.css :: [data-portal="patient"] .pt-prof-modal__close:hover:not(:disabled)
patient/profile.css :: [data-portal="patient"][data-theme="dark"] .pt-prof-page .pt-prof-spinner
patient/profile.css :: [data-portal="patient"][data-theme="dark"] .pt-prof-page .pt-eye-btn:hover
patient/profile.css :: [data-portal="patient"][data-theme="dark"] .pt-prof-modal__close:hover:not(:disabled)
patient/profile.css :: [data-portal="patient"][data-theme="dark"] .pt-prof-modal .pt-prof-btn--cancel:hover
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] :is(
    .pt-notif-controls,
    .pt-notif-controls [data-slot="input-group"],
    .pt-notif-controls [data-pt="notif-filter-btn"],
    .pt-notif-list,
    .pt-notif-selectall
)
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] .pt-notif-list [role="listitem"]
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] :is(
    .pt-notif-controls [data-slot="input-group"] :is(input, svg),
    .pt-notif-controls [data-pt="notif-filter-btn"] svg,
    [data-pt="group-label"],
    [data-pt="row-from"],
    [data-pt="row-title"],
    [data-pt="row-time"],
    .pt-notif-list [role="button"] :is(div, span, time),
    [data-pt="pagination"] :is(p, strong, span, button)
)
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] .pt-notif-controls input::placeholder
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] .pt-notif-list [role="button"]:hover
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] .pt-notif-controls [data-pt="notif-filter-btn"]:hover
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] .pt-notif-controls [data-pt="notif-filter-btn"][aria-expanded="true"]
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] .pt-notif-list [role="button"]
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] .pt-notif-list [role="button"]:is([data-unread="true"], [data-selected="true"]):hover
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] :is(.pt-notif-list, .pt-notif-selectall) [role="checkbox"]
patient/notifications.css :: [data-portal="patient"] .pt-notif-list [data-pt="row-title"] > span[aria-hidden="true"]
patient/notifications.css :: [data-portal="patient"] .pt-notif-controls > div > div:nth-child(1) div:has(> [data-slot="input-group"])  @media (min-width: 768px)
patient/notifications.css :: [dir="rtl"] [data-portal="patient"] [data-pt~="row-time"]
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] [role="dialog"]:has([data-pt~="notif-filters"])
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] [role="dialog"]:has([data-pt~="notif-filters"]) :is(span, p, label, h2, h3, legend, button, input)
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] [role="dialog"]:has([data-pt~="notif-filters"]) [data-slot="toggle-group-item"]
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] [role="dialog"]:has([data-pt~="notif-filters"]) [data-slot="toggle-group-item"]:hover
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] [role="dialog"]:has([data-pt~="notif-filters"]) [data-slot="toggle-group-item"][data-state="on"]
patient/notifications.css :: [data-portal="patient"][data-theme="dark"] [role="dialog"]:has([data-pt~="notif-filters"]) :is(input, [data-slot="input-group"])
patient/therapist-detail.css :: [data-portal="patient"][data-theme="dark"] .td-page .contact-link
patient/therapist-detail.css :: [data-portal="patient"] .td-empty
patient/therapist-detail.css :: [data-portal="patient"][data-theme="dark"] .td-empty
## physio: 38/39 matched, 1 not
settings-skin.css :: html:not([data-theme="dark"]) [data-settings-skin] [data-slot="filter-menu-button"]
```

Not reachable with these fixtures / why:
- Notifications dark rules (filters dialog with `notif-filters`, selected/unread rows, `aria-expanded` filter button, checkboxes, row-title chevron, RTL row-time): the notifications fixture has no filter dialog opened and no unread/selected rows. Candidates for a follow-up C1 round (notifications states).
- `:focus` / `:focus-visible` rules (contact link, flag option, theme menu item): need keyboard focus states.
- Dark hovers on home cards/buttons, download button, eye button, modal close/cancel: the new hover states run in colored only (dark hovers add 2x shots).
- `.cd-empty-state` dark, `.pt-prof-spinner` dark, `.cd-attachment-link--video:hover`, `.td-empty` (therapist detail with no cases), `.pt-care-team-notice-dismiss:disabled` (busy dismiss), `.pt-eye-btn:hover`, `.pt-prof-modal__close:hover`.
- `settings-skin.css` `[data-slot="filter-menu-button"]` (light): no Settings tab in the fixtures renders a FilterMenuButton (Categories uses a popover trigger).

## 8. Files changed (harness only, outside the repo)
Working copy `/home/user/playwright-verify/css-harness-c1/`, folded back into `/home/user/playwright-verify/css-harness/` as additions: `states-c1.mjs` (new states), `extract-selectors.mjs`, `leftover-selectors.json`, `coverage.mjs`, `shots-404.mjs` (new files); `capture.mjs` and `lib.mjs` (additions: `--c1`, context/media/init/add/hold/expect/expectMedia, selector probe, `newContext(extra)`). Behaviour changes to old runs: none to shots; the run now exits non-zero when a shot is dropped or has problems (before: always 0). `states.mjs`, `steps.mjs`, `routes.mjs`, `diff.mjs` and fixtures unchanged. Note: the shared harness still has the A2B-reported EISDIR problem (`href="/build/"` when the build's main has no css); not part of this lane.

## 9. Arabic 404 preview (Phase A extra task)
Shots: `docs/najdi/audits/react-css-to-tailwind-screens/phase-a-404-preview/` (git-excluded): `404__{en,ar-injected,ar-cookie}__{390,768,1024,1440}.png`, `404__{en,ar-injected}__stretch-open__{1440,390}.png`, `probe.json`. Script: `shots-404.mjs`.
- **Runtime:** a GET on an unknown URL on the local app returns 404. With the Arabic `tl_locale` cookie the html tag is `lang="ar"` (so the cookie reaches unknown URLs; the recon's "second cause" is refuted), but there is **no `dir`** and the whole body is **English** (no Arabic glyphs; h1 "This page pulled a muscle.").
- **With injected `lang="ar" dir="rtl"`:** no horizontal overflow at 390/768/1024/1440. The card and stretch stage grids mirror by themselves; the spine, tray and figure correctly stay as drawn. Recon predictions in `not-found.css`:
  - Confirmed: `.nf-card` padding does not flip (32px left / 36px right at 768, unchanged in RTL).
  - Confirmed: `.nf-game__tip-icon` keeps `margin-right: 2px`, so the gap sits on the wrong side.
  - Confirmed: `.nf-stretch__toggle` keeps `margin-left: -6px` at 768 and up (0 on phones).
  - Confirmed: `.nf-stretch__panel` keeps `text-align: left` (the panel's title and step text are left-aligned in an RTL card).
- **Extra problems seen** (English copy in RTL, would go away with real Arabic strings): sentence-final punctuation jumps to the line start ("`.This page pulled a muscle`"), and "0 of 6 in place" reorders to "of 6 in place 0" (a number inside English text; needs `bdi`/LTR wrapper or real strings).

## 10. Not done / pending
Nothing pending for C1. STOP for review of the new shots.
