# Recon 2.1: CSS leftovers (R1, v1 written 01:00, read-only)

Tree: `/home/user/myproject` (= s0, branch `work/from-play`). Nothing was edited except this file. Counts come from `styling-source-ceilings.php` (the guard enforces them in both directions, so ceiling = real count) and from a postcss listing of each file.
Rule of thumb used below: "zero-change" means the same computed style in every state the harness renders. Unlayered CSS beats every layered utility, so every conversion below must be checked for conflicts with kit utilities and `!important`.

## 1. Inventory

Styling rules = the guard's count (rules that are not @font-face, @keyframes, @theme, @custom-variant, @utility, @property, custom-property-only, third-party, html/body class toggles).

| File | Lines | Rules | Hex | Verdict |
|---|---|---|---|---|
| `patient/profile.css` | 176 | 23 | 22 | convertible (plan 3.3) |
| `styles/booking-public.css` | 315 | 22 | 2 | blocked: server first paint prints the classes (3.8) |
| `documents/critical/css-gate.css` | 140 | 13 | 1 | permanent: raw CSS inlined before Vite (3.9) |
| `styles/settings-skin.css` | 67 | 12 | 0 | partly convertible; `#location-form` unproven (3.5) |
| `patient/case-detail.css` | 76 | 10 | 1 | convertible after FormModal opt-in props (3.1) |
| `patient/book-appointment.css` | 78 | 9 | 5 | convertible, cause of the old failure unproven (3.2) |
| `styles/app.css` | 159 | 9 | 0 | permanent: `@layer base` globals (sidebar scrollbar, svg.lucide, body) |
| `documents/critical/physio-theme.css` | 92 | 6 | 0 | permanent: critical, raw (3.9) |
| `canvas/calendar/fullcalendar.css` | 651 | 7 (+78 third-party, 4 custom-only) | 0 | 7 convertible (3.6) |
| `patient/therapist-detail.css` | 38 | 2 | 0 | convertible (3.4) |
| `styles/print.css` | 48 | 2 | 0 | permanent: `html`/`body` base rules for the PDF page |
| `styles/patient-shell.css` | 9 | 1 | 0 | blocked: unlayered on purpose (3.7) |
| `styles/dark-theme.css` | 161 | 1 | 0 | the one counted rule is `color-scheme: dark` in a 138-declaration variable block |
| `styles/chart-palette.css` | 144 | 1 | 0 | `.insight-scroll-shadow`, convertible (3.6) |
| `pages/auth/login.css` | 162 | 0 | 0 | already 0 counted rules (see 2) |
| `styles/admin.css` | 124 | 0 | 0 | at 0 (see 2) |
| `styles/panel-theme.css` | 107 | 0 | 0 | variables only |
| `styles/physio.css`, `patient.css`, `auth.css`, `booking.css`, `public.css`, `palette.css`, `tokens.css`, `patient-tokens.css`, `appointment-palette.css`, `reminders-skin.css` | | 0 | 0 | imports, `@source not`, variables, `@theme`, keyframes |
| `canvas/survey/survey-font.css`, `surveyjs-physio.css` | 10 / 26 | 0 | 0 | third party; PHP prints `.tpl-survey-section*` (SurveyJsTemplateMapper.php:479) |
| `styles/site.css`, `site-chrome.css`, `site/*.css` (home 3593 lines, not-found 1520, blog 1135, about 1075, policies 674, contact 622, phone-picker 202, errors 99) | 8k+ | not counted | | marketing site, outside the guard and this track |

Total counted: 118 rules, 33 hex, 0 `@apply`. Imports of CSS from TS: `documents/boot.ts` 3, `PrintLayout.tsx` 1, `Calendar.tsx` 1, `SurveyForm.tsx` 3, `AuthPages.tsx` 1, `LoginPage.tsx` 1.

## 2. Files at 0 counted rules that still have lines
- `login.css`: body/html class toggles (`body.auth-theme-gradient`, `.tl-fit-viewport`), the `.tl-login` variable block (palette, shadows, three SVG data-URI motifs), three media blocks that only set variables, five keyframes. All allowed by type. Nothing to convert. It cannot be deleted: the utilities read these variables.
- `admin.css`: variables, `@source not` lines, `@supports` keyframes. Nothing to convert.
- `panel-theme.css`: variable blocks (colored/white/dark rail). Nothing to convert.

## 3. Conversion plans

### 3.1 case-detail.css (10 rules, 1 hex) via FormModal
What it styles: the exercises modal `#patient-session-exercises` from outside.
- body `[data-modal-body]`: flex column, `min-height:0`, `overflow:hidden`, `padding-bottom:0`, `scrollbar-gutter:auto`.
- footer (`> :last-child`): `padding-block:1rem`; its buttons `min-height:48px`.
- portal-wide overlay: `rgba(15,23,42,.55)` plus `blur(4px)` on `[data-portal="patient"] [data-slot="dialog-overlay"]`.
- at <=767 the dialog is a sheet (`inset:.75rem`, no max size, `translate:0 0`, radius 1rem, header/footer inline padding 1rem, body `flex:1 1 auto`, footer column-reverse, buttons full width); at <=480 `inset-inline:.5rem`.

Why still CSS: `FormModal` has `className` only on the content via fixed `SIZE`/`PHYSIO` strings; no hooks for the body, footer, or overlay; `DialogContent` renders `DialogOverlay` with no className.

Opt-in props needed (all default `undefined`, so defaults stay byte-identical because `cn(x, undefined)` adds nothing):
1. `ui/dialog.tsx`: `DialogContent` gets `overlayClassName?: string`, passed as `<DialogOverlay className={overlayClassName} />` (the overlay already merges `className` through `cn`).
2. `FormModal.tsx`: `contentClassName` (appended last in the `DialogContent` `cn(...)`), `bodyClassName` (appended to the body class, all three branches: physio, flush, default), `footerClassName` (appended to the footer `cn`), `overlayClassName` (forwarded).
3. Destructure the four props in `FormModal` and add them to `FormModalProps`. No other change.

Conversion once the props exist (props passed only by `CaseExercisesModal`):
- `bodyClassName`: `flex flex-col min-h-0 overflow-hidden pb-0 [scrollbar-gutter:auto]` (the physio body already is `min-h-0 flex-1 overflow-y-auto overflow-x-hidden overscroll-contain modal-scrollbar`; `overflow-hidden` in the same layer must win: put it last and check twMerge keeps it; `cn` is a custom twMerge, see `lib/cn.ts`).
- `footerClassName`: `py-4 [&_button]:min-h-12` and the <=767 block with `upto-767:` variants (`upto-767:flex-col-reverse upto-767:items-stretch upto-767:px-4 upto-767:[&_button]:w-full upto-767:[&_button]:min-w-0 upto-767:[&_button]:justify-center`).
- `contentClassName`: the <=767 sheet as `upto-767:inset-0`... exact values `upto-767:inset-3 upto-767:w-auto upto-767:max-w-none upto-767:h-auto upto-767:max-h-none upto-767:translate-x-0 upto-767:translate-y-0 upto-767:rounded-2xl upto-480:inset-x-2`. Header padding `upto-767:[&>:first-child]:px-4`.
- Risk 1 (important): the dialog content already has `max-h-[calc(100dvh-4rem)]`, `sm:max-w-[680px]`, `max-lg:*` utilities (only when `mobileFullScreen`, which the case modal does not set), and the base `top-[50%] left-[50%] translate-x-[-50%]`. Between 640 and 767 px `sm:max-w-[680px]` and `upto-767:max-w-none` both apply; the winner depends on variant order in the generated sheet. Prove at 640-767 or put the override on a more specific selector.
- Risk 2: the overlay rule is portal-wide, so it also colours every other patient dialog (booking confirm modal, discard prompt, `ConfirmModal`). `overlayClassName` on one FormModal is not enough. Two zero-change options: (a) pass the same `overlayClassName` from every patient FormModal/ConfirmModal call site, or (b) add `[[data-portal=patient]_&]:bg-[rgba(15,23,42,0.55)] [[data-portal=patient]_&]:backdrop-blur-[4px]` to the default `DialogOverlay` class string (no change outside patient, but the default class string changes). Recommendation: (a) first, find all patient dialogs with `grep -rn "FormModal\|ConfirmModal" pages/patient shells/patient` (only `CaseExercisesModal` and `BookAppointmentPage` import them directly; `ConfirmModal` is used in BookAppointmentPage too).
- Risk 3: `[data-slot=dialog-overlay]` also has `bg-black/50` in the same layer; the arbitrary `bg-[rgba(...)]` must win via `cn` (twMerge handles bg colour conflicts).
- Proof: harness states `exercises-modal`, `exercises-modal-empty`, `exercises-modal-hover-link` (they expect `#patient-session-exercises` and `[data-slot="dialog-overlay"]`), at 390 and 1440, both themes. Add a 700 px width check by hand.
- Blocker for the harness: the states still `expect` removed classes (`.cd-case-download-btn`, `.cd-exercises-modal-body`...). Point `states-c1.mjs` at the `data-pt` hooks first, otherwise the modal states are dropped and the diff proves nothing (the 68 missing shots of Wave 0).

### 3.2 book-appointment.css (9 rules, 5 hex)
Styles the `.tm-btn` buttons of `BookAppointmentPage.tsx`: confirm (`tm-btn--primary`, line 275) and two ghost cancel buttons in `.pt-book-row-actions` (lines 313, 318). The `pt-book` class is on the page column (line 29).

Effective cascade (needed for a zero-change port):
- base: height 2.5rem, `min-height:48px`, padding `0 1.2rem`, radius .65rem, 14px/600, inline-flex centred, gap .45rem, `width:auto; min-width:max-content`, no wrap, 0.15s colour transitions, `touch-action:manipulation`. At <=767: `width:100%; min-width:0`.
- ghost: bg transparent, border 1px; the LAST ghost rule overrides colour to `--pt-text-secondary` and border to `--pt-border-strong` (the `#374151` / `#d1d5db` values never show). Hover (higher specificity than the late override): bg `#f9fafb`, border `#cbd5e1`, only when not disabled.
- primary: bg/border `--pt-primary`, text `#fff`, padding `0 1.25rem` (wins over base 1.2rem), hover `--pt-primary-dark`.
- `:disabled`: opacity .55, `not-allowed`, `pointer-events:none`.
- row actions at <=767: `width:auto; min-width:max-content` (more specific than the full-width rule).
- No dark rules in this file, so dark uses the `--pt-*` tokens only.

Why the earlier port failed (354-689 px on `time-picked*`, both 1440 and others): not proven. I could not find a rendering reason in the CSS. The two best hypotheses:
1. Reuse of `homeButtonClass` / `tmBtnShape` (`pages/patient/components/homeClasses.ts` line 74). That string carries `dark:text-white`, `dark:bg-[#1e293b]`, a different ghost colour (`#374151` / `#d1d5db` shown, not the late token override) and `h-10 min-h-[48px]`. A 600 px height jump is not explained by colours, but it explains dark diffs.
2. Hook loss: `states-c1.mjs` line 101-105 `expect`s `.pt-book .tm-btn--primary[data-pt="btn-primary"]`, `:hover`, `:disabled`, and clicks `.pt-book .tm-btn--primary`. If the port renamed or dropped `tm-btn`/`tm-btn--primary`, the step fails and the harness shoots a different page state (no day picked: shorter page). That matches "8 `time-picked*` differ, 36 others identical" and a large px difference. Only the confirm button is rendered in those states; the cancel-button states (`cancellable-*`) would fail the same way, so check whether they were in the identical 36.
Next step (cheap, before porting): diff one old/new `time-picked` pair and read the style snapshot of the confirm button; if the button is simply absent, it is hypothesis 2.
Plan: keep the class names `tm-btn tm-btn--primary tm-btn--ghost pt-book-row-actions` as hooks (UiDebt counts them, the file is in the exempt list), add utilities with the cascade above, using `upto-767:` variants, `hover:enabled:`, `disabled:`; ghost colour tokens: `text-pt-text-secondary border-pt-border-strong` (check `cn.ts` twMerge group names, e.g. `pt-text-secondary` is registered). Primary `px-5`, base `px-[1.2rem]`. Use `[&:hover:not(:disabled)]` for the ghost hover to keep the specificity order. Proof: all 14 book-appointment states (white, time-picked, -hover, -booking, cancellable, -hover).

### 3.3 profile.css picker panels (23 rules, 22 hex)
Styles `flag-select__*` classes printed by `pickerClasses()` in `components/patient/profile/profilePickerClasses.ts` (the argument `_withDial` is unused today) and used by `FlagSelect.tsx` lines 103-120. Two variants through ancestors: `.phone-country-input` (dir=ltr wrapper, line 213) and `.nationality-select` (line 148). Rules: panel (absolute, z-index 60/40, `top:calc(100% + .25rem/.375rem)`, width `min(22rem,90vw)` / `min(22rem,calc(100vw - 2rem))`, border, radius, bg, shadow), search, options (max-height 15/16rem, `overflow-y:auto`), option (flex, padding, hover/focus bg, `[aria-selected=true]` for phone, divider), main/meta (ellipsis, colours), nationality panel (`inset-inline-end:0`, width 100%, min-width), 44px min-heights, and a dark block (`#0b1326`, white text, border `rgba(255,255,255,.32)`, hover `#182744`).
Why still CSS: the harness `fitHeight` (capture.mjs line 99) selects `[class*="overflow-y-auto"]` and `[class*="overflow-auto"]` and grows the viewport to `scrollHeight`; converting `overflow-y:auto` to `overflow-y-auto` made 18 shots grow.
Fix: write it as `[overflow-y:auto]`. The substring `overflow-y-auto` is not in that class text (hyphen replaced by colon), so the selector does not match, and the rendered style is identical. (`overflow-y:auto` also contains no `overflow-auto`.) Do not use `overflow-auto` either.
Plan:
- Make `pickerClasses(withDial)` return class strings per variant: `withDial` = phone, else nationality; the base rules are merged into each (specificity of the old rules is 4-5 classes, so the combined values must be applied as final values; no layer conflicts expected inside the picker, since the panel elements are plain divs). Keep the `flag-select__*` names as hooks (UiDebt does not count them: `flag-select` is not a banned prefix).
- Nationality at <=640 `min-height:44px` on search/option is already 44px in the base nationality rules: those two media rules are redundant and can be dropped (zero change, verify with the nationality shots at 390).
- Dark: use `dark:` (custom variant, `[data-theme=dark]`) with the exact hex values.
- Hex: the 22 hex move into TSX as arbitrary values (like `homeClasses.ts` already does). Check `DesignSystemTokenGuardTest` for a hex-in-tsx rule before: `profilePickerClasses.ts` already has `rgba(15,23,42,0.08)`, so rgba arbitrary values pass; run the guard.
- `--pt-primary-ring` etc. are not involved. Proof: profile shots with picker open (states for phone and nationality, light and dark, 390 and 1440, Arabic) - confirm the harness has open-picker states; if not, add them to `states-c1.mjs` first (blocker: without them nothing proves the panel).

### 3.4 therapist-detail.css (2 counted rules + a variable block)
- `.contact-link` (inline-flex, centred, gap 6px, min-height 48px, `color:inherit`, no underline, `overflow-wrap:anywhere`, `touch-action:manipulation`) is printed only by `TherapistDetailView.tsx` lines 93 and 98. `TherapistDetailPage.test.tsx` line 79 queries `a.contact-link`, so keep the class as a hook.
- Dark rule: `[data-theme=dark] .td-page .contact-link { color: var(--white) }`.
- Convert: `inline-flex items-center gap-1.5 min-h-12 text-inherit no-underline [overflow-wrap:anywhere] touch-manipulation dark:text-white`. `--white` must be the same value as Tailwind white: use `dark:text-(--white)` to be exact.
- Risk: layered utility vs any unlayered anchor rule (check `grep -rn "td-page a\|a {" patient-tokens.css`); `min-h-12` = 3rem = 48px (same).
- The `.td-empty` block is variables only (not counted). Optional: move to `[--td-empty-icon-surface:#f3f4f6] dark:[--...]` on `emptyClass`; `cn.ts` line 68 lists those names for twMerge.
- After this the file can be deleted and its import removed from `patient.css`. Harness: `patient.therapist-detail` white, base, dark states.

### 3.5 settings-skin.css (12 rules)
Styles kit `[data-slot=input|native-select|textarea|label|native-select-icon]` inside `[data-settings-skin]` (set by `Settings.tsx` on every section except Booking) and `#location-form` (the location modal, portal, not under the skin attribute). Rules: radius .6rem, 14px/1.5, no shadow, 2.5rem height, padding rules with `:not([class*="ps-"])` / `:not([class*="pe-"])`, light-only border/background/text via `html:not([data-theme=dark])`, label weight 600, muted text grey-500 (`.text-muted-foreground:not([data-state])`), phones 16px.
Why still CSS: these selectors use `:is([data-settings-skin], #location-form)` with an id (specificity 1,x,x) and sit unlayered, so they beat every kit utility including state variants (`aria-invalid:border-*`, `focus-visible:border-ring`, `shadow-xs`). A layered port can lose to those state utilities, so the invalid/focus states would change. And the `#location-form` modal is not rendered by the harness ("a view the screenshot harness does not render").
Plan: a `settingsSkinFieldClass` string put on the Settings root and on the location form element, using descendant arbitrary variants (`[&_[data-slot=input]]:rounded-[0.6rem] ...`, light-only through `not-dark:` or `[html:not([data-theme=dark])_&]:`). Where the old rule overrode a kit state colour, add `!`. Only prove-able for the sections the harness renders; so: convert the `[data-settings-skin]` half only after capturing invalid and focus states; leave `#location-form` selectors until a location-modal state exists in the harness (add it). The 12 rules drop only when both halves are done. Recommend this lane be last of the CSS lanes.

### 3.6 Small ones
- `chart-palette.css` `.insight-scroll-shadow` (1 rule; four-layer background, `local`/`scroll` attachments): printed by `HeatmapTable.tsx` line 52. Convert to `[background:linear-gradient(to_right,var(--card)_30%,transparent)_left_center/24px_100%_no-repeat_local,...]` or keep as `@utility insight-scroll-shadow {...}` (allowed by type in the guard, zero-risk). The element already has `overflow-x-auto` (not matched by `fitHeight`).
- `fullcalendar.css` 7 counted rules: `.appt-day-head`, `__weekday`, `__number`, `.appt-ev`, `__title`, `__time/__meta`, `__meta`, printed by React in `Calendar.tsx` lines 52-79 (content hooks). They are under `.appointments-page .appt-fc-root` (specificity 3 classes). The third-party `.fc-day-today .appt-day-head__weekday` override (line 537+, not counted) needs a `[.fc-day-today_&]:` variant. Risk: FullCalendar injects its own unlayered CSS; `appt-ev__title` also has `fc-event-title`, so any property FC sets on it would beat a layered utility. Check computed style of these spans before and after; expect equal only if FC sets none of these properties.
- `print.css` 2 rules (`html` print-color-adjust, `body` font-size/line-height inside `@layer base`) and `app.css` 9 base rules: no element to carry utilities; keep (allow list).
- `dark-theme.css`: keep. Option: change the guard so a rule whose only non-custom declaration is `color-scheme` is not counted (guard edit, no visual change).

### 3.7 patient-shell.css (1 rule): blocked
`[data-portal="patient"] .pshell :is(a,button,summary,input,select,textarea):focus-visible { outline: 3px solid var(--pt-primary); outline-offset: 3px }`.
It is unlayered so it beats the kit's layered `outline-*` utilities (the profile picker search field shows the ring because of it). As a layered utility it loses (the earlier attempt differed on the search field ring). As an `!important` utility it would also beat the kit's own `outline-none!` (for example `pickerFocusClass` `focus:outline-none!` in `profilePickerClasses.ts`), which currently beats this rule because important beats normal; that would add a ring where there is none today. No zero-change conversion exists without first changing the kit. Recommendation: keep as the single allowed unlayered rule (add it to the strict-mode allow list with a comment).

### 3.8 booking-public.css (22 rules, 2 hex): blocked as is
Remaining rules in `@layer components`: `.tlb-gutter`, `.tl-nav__logo` (+focus, +`[data-booking-header]` focus), `.tlb-wordmark`, `.tlb-headcard` (+ghost, +min-width 40rem), `.tlb-ghost-line*`, `.tlb-ghost-pill`, `.tlb-card`, `.tlb-band`, `.tlb-skeleton`. `app/Domains/Booking/Presentation/BookingDocumentShell.php` prints these class names before React mounts, and `BookingLayout.tsx` uses the same ones so there is no shift. The rest of the file is variables, `@theme`, and `@layer base` html/body rules.
Possible later: Tailwind scans the project from the repo root, so utilities in the PHP file would be generated, but the PHP shell and the React layout must carry identical strings and the HTML first-paint must be compared byte for byte; also layer order changes (components to utilities). Not a night lane. Keep in the allow list.

### 3.9 Critical CSS: permanent
`documents/critical/css-gate.css` (13 rules: `html.tl-css-pending #root`, loader, brand mark) and `physio-theme.css` (6) are imported with `?raw` by `documents/boot.ts` and appended as `<style>` before the Vite sheet. No Tailwind build touches them, so they cannot be utilities. Already layered (`tl-critical`). Allow-list them with a reason. Their hex count 1 (`#ffffff` in the loader) stays.

## 4. StylingSourceGuardTest
Allowed by type (not counted): `@font-face`, `@keyframes`/`-webkit-keyframes`, `@theme`, `@custom-variant`, `@utility`, `@property`; custom-property-only rules; selectors all matching `.fc-`, `.sd-`, `.sv-`, `.svc-`, `.tpl-survey-section`, `.fc`; selectors all `html.x` / `body.x`. Excluded files: `styles/site/**`, `site.css`, `site-chrome.css`. Other tests: no `@apply`; CSS imports only from the 6 listed TS files; static inline styles 0 everywhere (the map is empty).
Ceilings today (rules / hex): css-gate 13/1, physio-theme 6/0, fullcalendar 7/0, app 9/0, booking-public 22/2, chart-palette 1/0, dark-theme 1/0, patient-shell 1/0, book-appointment 9/5, case-detail 10/1, profile 23/22, therapist-detail 2/0, print 2/0, settings-skin 12/0; every other file 0/0 (survey-font, surveyjs-physio, login, admin, appointment-palette, auth, booking, palette, panel-theme, patient-tokens, patient, physio, public, reminders-skin, tokens).
Strict mode (no ceilings, only an allow list of files plus reasons) is blocked by: profile (23), case-detail (10), book-appointment (9), settings-skin (12), therapist-detail (2), chart-palette (1), fullcalendar (7), patient-shell (1, blocked), booking-public (22, blocked), app/print/css-gate/physio-theme/dark-theme (permanent, allow-list). Proposed final allow list: `css-gate`, `physio-theme`, `app` (9), `print` (2), `dark-theme` (1), `booking-public` (22), `patient-shell` (1) = 54 rules, versus 118 today. Strict is possible only after the six convertible files reach 0 (lanes 3.1 to 3.6).

## 5. Architecture guard entries removable with no visual or copy change
`UiDebtGuardTest` `UI_DEBT_PARITY_EXEMPT_FILES` (the list is mirrored in `scripts/ui-debt.sh` line 47 `parity_exempt=(`; edit both). Token counts measured now with the guard's own patterns:

| Entry | tm- | fi- | laralcn- | page prefix | Removable now |
|---|---|---|---|---|---|
| `pages/patient/CaseDetailPage.tsx` | 0 | 0 | 0 | 0 | yes, delete the line |
| `pages/physio/settings/RemindersPreview.tsx` | 0 | 0 | 0 | 0 | yes (it is also in the other exempt lists, see below) |
| `pages/physio/DashboardPage.tsx` | 0 | 0 | 0 | 1 (`physio-dashboard-stats-heading`, an id and its `aria-labelledby`) | after renaming the id (e.g. `dashboard-stats-heading`) in both places |
| `pages/physio/patients/case/session/ExerciseDetailsModal.tsx` | 0 | 0 | 0 | 1 (a comment/route word `exercise-details`; check the match) | after rewording the text |
| `pages/physio/settings/CategoriesTab.tsx` | 0 | 0 | 0 | 1 (comment `pcd-icon-btn--edit`) | after rewording the comment |
| `pages/physio/settings/PracticeTab.tsx` | 0 | 0 | 0 | 1 (comment `stg-badge`) | after rewording the comment |
| `pages/patient/HomePage.tsx` | 0 | 0 | 0 | 2 (`pt-text-muted` and `pt-home-amber-dot` are Tailwind token class names that match the prefix pattern) | no: they are real class names |
| `pages/patient/PatientTrail.test.tsx` | 0 | 0 | 0 | 2 (`pt-desktop-breadcrumb`, the class the test queries) | no |
| `pages/patient/components/CaseExercisesModal.tsx` | 1 (`tm-modal`, comment) | 0 | 0 | 2 (`cd-exercises-modal` comment, `exercise-row` is a `data-pt` value) | after rewording comments and the data hook (harness `states-c1.mjs` does not use it; it uses `.cd-exercise-card`, already stale) |
| `pages/patient/BookAppointmentPage.tsx` | 7 | | | 3 | after 3.2 only |
| `pages/shared/NotificationsPage.tsx` | 2 | 1 | | 22 | no (large) |
| `components/common/SettingsCard.tsx`, `booking-settings/classes.ts` | 2 / 5 | | | | no |
| `pages/physio/settings/LocationFormModal.tsx` | 1 (comment) | | | 1 (comment) | after rewording two comments |

`REACT_ONLY_PARITY_EXEMPT_FILES` (`tests/Support/ReactOnlyDebt.php` line 52, mirrored in `scripts/ui-debt.sh` line 179 `string_exempt`): `RemindersPreview.tsx`. It still has 11 JSX text matches ("TheraLink", "WhatsApp Business", "Appointment Reminder", ...), so it is NOT removable without moving that copy to `lang/` (a copy change). Keep.
Other exempt lists (not yet verified, candidates only; to verify, remove one entry and run that one guard test through `run-locked.sh pest`): `DesignSystemContractGuardTest` `DESIGN_SYSTEM_PARITY_EXEMPT_FILES` (about 27 files: patient pages and shell, physio Settings tabs, `GlobalPopups.tsx`), `PortalTokenGuardTest` (17 entries incl. `patient-tokens.css`, `NotificationRow`, `ToolbarIconButton`, booking-settings parts), `UiLayerImportGuardTest` (`BookingInfo.tsx`, `RemindersPreview.tsx`), `SpaIconImportGuardTest` (`CaseIcons.tsx`, `HomeIcons.tsx`, `shells/patient/icons.tsx`), `InlineStylesGuardTest` (`GlobalPopups.tsx`), `DesignSystemTokenGuardTest` (`NotificationRow`, `ToolbarIconButton`, `patient.css`, `GlobalPopups`). The final report of the previous track already removed `patient-shell.css` and `painMap.css` from PortalToken. `patient.css` now has 0 counted rules and no tokens: check line 425 of the token guard for the reason it is still listed.
Ceiling files: `styling-source-ceilings.php` (lower the numbers with each lane; delete a file entry only when the file is deleted); `page-markup-ceilings.php` (37/53/7/6/3) and `react-only-ceilings.php` (all 0) need no change tonight.
Exact edit per removable entry: delete the one array line in `UiDebtGuardTest.php` and the same line in `scripts/ui-debt.sh`, and the matching lines in the other lists only if the file is also listed there and its own guard stays green.

## 6. `@source not` scoping
State: all six sheets already carry folder-level exclusions (admin 36 lines, physio 21, patient 38). Auth, booking and public also exclude every non-closure FILE (auth 237 lines, booking 238, public 240); `portalSources.test.ts` enforces that for these three (`SPLIT`) and for all six enforces "no closure file sits in an excluded folder" and "every excluded folder exists". Each sheet also excludes `../../site`, `mail`, `print`, `renderer`, tests, docs.
Missing for the panels: one `@source not '../<path>';` per source file outside the portal closure that no folder line covers. I recomputed the closures with the test's own algorithm (script in the R1 scratchpad). Result:

| Sheet | Closure | Files outside closure not yet excluded | Where |
|---|---|---|---|
| admin | 322 of 1009 | 94 (about 330 KB source) | `components/common` 49 files (`Table`, `StatTile`, `FilesBrowser`, `Pill`, `RecordTable`...), `lib/api/physio` 10, `components/common/layout` 5, `shells` 5 (the other three shells), `components/common/modal` 4, `lib/auth` 4, `exercises` 3, `charts` 2, `components/ui` 2 (`radio-card`, `radio-pill-group`), `shells/shared/ThemeSelector.tsx` |
| physio | 493 of 1009 | 104 (about 760 KB source) | `pages/admin` 42 files, `lib/api/admin` 16, `components/common` 24, `shells` 5, `lib/auth` 4, `components/common/admin` 3 |
| patient | 207 of 1009 | 225 (about 1.2 MB source) | `components/common` 101, `pages/admin` 42, `lib/api/admin` 18, `shells/shared` 12, `components/ui` 10, `layout` 7, `modal` 5, `shells` 5 |

Which globs each portal really uses (so folder lines can replace many file lines):
- admin: only `pages/admin`, admin shell, the shared kit it imports (`components/ui`, parts of `components/common`), `pages/shared/*`. Never `pages/physio`, `pages/patient`, `components/patient|physio` (already excluded).
- physio: `pages/physio`, `pages/shared`, `shells/PhysioShell.tsx`. Never `pages/admin` (42 files, add `@source not '../pages/admin';`; the existing line only names `pages/admin/therapistDetails`; check that no physio file imports from `pages/admin`: the test would fail if it did), never `lib/api/admin`, `components/common/admin`.
- patient: `pages/patient`, `components/patient`, `pages/shared` (notifications), `shells/PatientShell.tsx` + `shells/patient`. Never `pages/admin`, `lib/api/admin`, `lib/admin`, `components/ui` 10 files, 101 files of `components/common`.
Plan: (1) add `pages/admin` folder lines to physio and patient (the single biggest block, 42 files each, no new test needed); (2) extend `SPLIT` in `portalSources.test.ts` to admin, physio, patient and add the file lines the test prints (it prints the exact `@source not` lines); (3) rebuild and diff every page at 0 px and 0 style (the harness covers it) plus the size numbers for the budget; (4) `CssReachabilityGuardTest` has two rules that matter: every `var(--x)` in `resources/js` (ts, tsx, css, html) must be defined somewhere (not per sheet, so exclusion cannot break it), and every class in `canvas/**/*.css` must be printed by a source file (exclusion does not matter either). So the guard is unaffected by `@source not`; the only real safety net is `portalSources.test.ts` plus the pixel diff.
Risks: class names assembled in a file outside the closure but only reached through `import.meta.glob`, string-built imports or dynamic route modules; `main.tsx` and `router.tsx` special cases; a closure computed on static/dynamic imports misses a class string defined in an excluded `.ts` file that a kept file reads through a string key. The pixel diff catches these. Expected saving: not measured here (no build run). The previous report estimated admin 347 to about 260 KB, physio 419 to about 370 KB, patient 415 to about 260 KB raw.

## 7. Suggested lane order (for the editing lanes)
1. FormModal/dialog opt-in props + case-detail (3.1); also fix `states-c1.mjs` hooks first.
2. therapist-detail (3.4), chart-palette (3.6, via `@utility` or arbitrary background).
3. profile pickers with `[overflow-y:auto]` (3.3).
4. book-appointment after diffing the old failure (3.2).
5. fullcalendar 7 rules (3.6).
6. settings-skin `[data-settings-skin]` half (3.5).
7. Guard entries (section 5) and the `@source not` lane (section 6).
8. Strict guard last, with the allow list in section 4.

Open items to refine after 01:45: confirm the hypothesis in 3.2 from the old diff images; check which patient dialogs exist (3.1 risk 2); run each exempt-list candidate through its guard.
