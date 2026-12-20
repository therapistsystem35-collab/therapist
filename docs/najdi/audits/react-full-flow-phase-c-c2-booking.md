# Phase C2, lane c2-booking

## Files and rule counts (StylingSourceGuard counter, run standalone on host PHP)
| File | styling rules before | after |
|---|---|---|
| styles/patient/book-appointment.css | 9 | 9 (reverted, follow-up) |
| styles/patient-shell.css | 35 | 1 (the focus ring stays unlayered) |
| styles/patient/notifications.css | 36 | deleted (0) |
| styles/booking-public.css | 23 | 22 (the 22 are the PHP first-paint classes, see open questions) |

Ceilings updated in tests/Unit/Architecture/styling-source-ceilings.php (entries removed for deleted files, booking-public 23 to 22); PortalTokenGuardTest exempt entry for patient-shell.css removed. Not run (main runs Pest/guards).

## Dependency
`locks/b-after-snapshot.patch` (A2B: `moreContentClassName` on FilterBar, `contentClassName` on Popover and Drawer) applied to the working tree only. NotificationsPage needs it for the dark filter popover/drawer.

## Element checklist
- book-appointment: REVERTED to the index. A port to utilities differed by 354-689 px on the C1 `time-picked*` states at 1440 (the confirm button, now rendered by C1 states), so it is a follow-up. The C1 states also `expect` the hooks `.pt-book .tm-btn--primary` / `.pt-book-row-actions .tm-btn--ghost`.
- patient-shell: `.pshell` aliases, reduced-motion, coarse-pointer background, dark text override (D1/D2/D3) -> shellRootClass (shells/patient/classes.ts; the focus ring stays as the single rule in patient-shell.css because layered utilities lose to the kit inputs' own outline utilities (profile picker shots differed by the search-field ring); the two class names with `__` use String.raw so the scanned and runtime class match). Collapsed rail (`group/ps` wrapper + `group-data-[collapsible=icon]/ps:` and explicit selectors where the white theme must win), white theme logos/icons/shadows/rail hover, phone sheet (overlay, panel, inner, keyframes via `@theme inline` in patient.css), `html.pshell-sheet-open` (usePatientSidebar adds `overflow-hidden overscroll-none` to html and body, still adds the `pshell-sheet-open` hook), `html:has([data-pshell])` scroll padding and the `svg:not(.fc-icon)` 2em cap (classes added to `<html>` by PatientLayout while mounted). The sidebar components of lane A2B (Sidebar.tsx, ui/sidebar.tsx) are not involved: PatientSidebarBody is a patient shell file.
- notifications: controls, list, select-all, pagination, group label, rows, checkbox, filter trigger, responsive layouts, row-time bidi -> descendant arbitrary variants in NotificationsPage.tsx, patient only (`panel === 'patient'`), physio/admin classes unchanged (SEARCH_GROUP split into light/dark halves). Dark filter popover/drawer -> PATIENT_FILTERS via `moreContentClassName`. `max-[1100px]` was avoided (it excludes 1100px); `upto-1100` used.
- booking-public: `.tlb-country--picker button[role=combobox]` -> PICKER_TRIGGER in BookingCountryPicker.tsx.

## Verification
See the hand-back (shots, retries, tsc, Vitest). Extra proof: a computed-style probe (every element, all properties, plus ::before/::after) of patient home/notifications in states the harness did not capture (rail, rail hover, sheet, coarse pointer, reduced motion, white, Tab focus), base build vs new build. It found two real regressions (class names with `__` lost their backslash; the active mobile nav label lost to the white override) that are fixed.

## Open questions
- booking-public.css: 22 rules are the classes BookingDocumentShell.php prints for the first paint (plus html/body base rules); they need a PHP change (waits for the user's OK).
- design.test.ts country-picker tests time out under machine load (5 s); they pass alone.
- GlobalPopups.test.tsx fails at the base too (date-dependent), unrelated.

## Proof (against baseline-2, `--boot` build, 0 px threshold 0)
- booking portal, all 168 shots (incl. C1 states): 168 identical (run6, build c2-booking-8).
- patient portal full run (378 shots, run6): 336 identical, 18 different (profile picker states: the focus ring). Fix: ring rule kept in CSS; re-shot patient/profile (102 shots, build c2-booking-10): 102 identical.
- patient book-appointment: change reverted (see above); the 36 non-button states were identical, the 8 `time-picked*` differed.
- Not re-run after the final build: the remaining patient routes (home, notifications, therapist, case) were identical in run6 on build 8; the final tree differs only by the focus rule (restored to the old CSS) and the book-appointment revert. No retries were needed. C1 shell states (rail, sheet, white, coarse, reduced, hover) were part of run6.
- tsc (tsconfig.renderer.json): 0 errors (before the last two small edits). Vitest: shells, pages/patient, pages/shared/NotificationsPage, styles/portalSources, lib/booking, FilterBar all pass; design.test.ts country-picker tests time out under load but pass alone (17/17).
