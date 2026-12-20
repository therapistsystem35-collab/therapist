# Continuation prompt: TheraLink Flows 2–4

Resume the work in `/home/user/myproject`. Read this file, `progress.md`, `recon.md`, and the original brief at `/home/user/.codex/attachments/30f533f5-17cf-4cbe-8df2-69495f6bd054/Pasted text.txt` before editing. Continue from the current repository state; do not redo completed work or ask the user to repeat approved choices.

## User decisions

- Physio dashboard: approved option A.
- Patients page: approved option A.
- Header: approved design.
- Patient booking-strike badge: approved in the patient identity header; hide it at zero or when unavailable.
- Skip the MotionCare comparison, as explicitly requested.
- Before implementation, use the local seeded account and take before screenshots and patient-page measurements. This has been completed.
- Do not commit.

## Completed

### Phase 1: recon and design

- Recon is in `docs/najdi/audits/flows-2-4/recon.md`.
- Responsive options are in `docs/najdi/audits/flows-2-4/mockups/flows-2-4-options.html`.
- Before screenshots are in `docs/najdi/audits/flows-2-4/before/`: dashboard, patients, patient profile, and header open/closed views; English and Arabic; requested widths.
- Before patient-row measurements are in `docs/najdi/audits/flows-2-4/before/measurements.json`: 278px at 390, 326px at 1024, 248px at 1440, each at 900px viewport height.

### Phase 2: patient booking card

- Removed the patient-profile Online booking card, its card-only translations and reset mutation/test.
- Kept the patient-specific missed online-booking count as a labelled identity-header badge. It is hidden at zero or when unavailable.
- Existing separate reset functionality for pending booking requests remains.
- Focused `PatientProfilePage.test.tsx` and `Patients.test.tsx` passed together: 83 tests across 2 files.

### Phase 3: patients list

- Added Total/Open/Closed count controls that filter through the existing Case filter, synchronize with its selection, expose `aria-pressed`, and clear back to All when selected again.
- Added active-filter chips, one Clear filters action, filter-aware empty copy, and responsive collapsed filters.
- Added Recently opened as a popover. After user review, reduced the search width so the trigger fits on the same toolbar row at desktop; on phones it sits beside More filters. No horizontal overflow at 390px.
- The first table row was measured at 296.5px from the viewport top at 1440×900, within the 320px target.
- After screenshots: `docs/najdi/audits/flows-2-4/after-phase3/patients-en-1440.png`, `patients-recently-opened-1440.png`, and `patients-recently-opened-390.png`.

### Separate Online booking Analytics request

- Backend counts accepted online booking requests linked to online appointments in the selected date range; cancelled appointments are excluded. Total is derived from New plus Returning. Fixed-data SQL feature tests passed: 2 tests, 5 assertions.
- An earlier lower-page stacked New/Returning bar graph with a Total count passed 32 SPA tests and browser checks at 390px and 1440px in English and Arabic. The browser fixture showed 5 total = 3 New + 2 Returning; the seeded account showed the zero state. Screenshots of that verified version are in `docs/najdi/audits/analytics-online-booking/`.
- **Current uncommitted UI state needs follow-up:** `AnalysisPage.tsx` now has an `OnlineBookingCard` with three tile-style metrics and share percentages, inserted before the other analytics panels. Related test and English/Arabic translation files are also modified. This conflicts with the user's latest direction: keep Online booking lower on the page and present the information as a graph rather than cards. Do not treat the previous browser screenshots or SPA test run as verification of this current state. Inspect and preserve these edits, resolve the conflict in favor of the user's latest direction, then rerun the SPA tests, build, and browser checks.

## Still to do

### Phase 4: Flow 2 header (HUS-92)

- Keep the star summary icon, profile button, existing search, and breadcrumb.
- Move language and theme controls into a labelled profile menu, grouped with current choices marked. Use the other language's own script; fix the language icon.
- Preserve existing save behavior. Verify outside click, Escape, focus return, keyboard use, and fit at 390px in both directions.

### Phase 5: approved physio dashboard (HUS-93)

- Implement approved option A with existing data only: welcome banner, three key metrics, today's schedule, pending follow-ups, quick actions, and recent patients.
- Keep today's schedule dominant; make the current/next appointment easy to spot. Keep the banner short and above the fold.
- Preserve existing metric links and provide loading, empty, and error states for each area.
- At 390px order sections: schedule, follow-ups, metrics, quick actions, recent patients (unless the approved mockup specifies otherwise).
- After implementing the physio version, STOP and ask the user to review/approve it, as the original brief requires.

### Phase 6: admin header/dashboard (HUS-94)

- Only after approval of the physio dashboard, apply the shared header/card style to admin while keeping admin's own data and sections. Admin has no language switch. Do not copy physio sections into admin.

### Phase 7: final QA and report (HUS-106, HUS-108, HUS-111)

- Add/update focused frontend tests for header/profile menu, theme and locale, dashboard states, patient filters, and removed profile card.
- Run full frontend tests, type check, and build. Report exact results and distinguish any pre-existing failures with evidence.
- Browser-check changed Flows 2–4 screens at 390, 768, 1024, and 1440; all themes; Arabic for physio. Check overflow, contrast, keyboard behavior, focus, and console errors. Capture after screenshots next to before screenshots and review them visually.
- Write `docs/najdi/audits/flows-2-4/report.md` with status by issue, files changed, verification, unfinished items, decisions to review, and suggested Linear status. Do not edit Linear.

## Working rules from the original brief

- Follow the original phase order. Keep `progress.md` current with done/next/blocked.
- Read a file before changing it. Fix only requested flows; list unrelated issues in the report.
- For Flows 2–4, use the React app and current `work/from-play` branch only. No Filament, Livewire, Blade, database changes, or backend changes except translations. The separate Analytics endpoint change above was explicitly requested and is complete; do not broaden it.
- Do not touch VPS, staging, production, or their databases. Keep other work intact.
- Do not stage, commit, push, merge, stash, reset, checkout, restore, or switch branches. Use existing Tailwind tokens/components/icons; logical properties; preserve English and Arabic support and accessibility.
- Continue using local account `physio@example.com` / `password` at `http://localhost:8080`. Playwright is installed under `/tmp/theralink-playwright`; its Chromium libraries are under `/tmp/theralink-playwright-libs/root/usr/lib/x86_64-linux-gnu`.

## Repository state at handoff

- Branch: `work/from-play`. HEAD: `215428341547c16ec3a30b57d7dae2485a3f1851` (`feat(analytics): add online booking analytics repository and related translations`). Do not amend, reset, or rewrite it. The user's no-commit instruction remains in force.
- Current worktree is **not clean**. Modified files include `resources/js/spa/pages/physio/AnalysisPage.tsx`, `resources/js/spa/pages/physio/AnalysisPage.test.tsx`, both English and Arabic analytics translation parts, and `docs/najdi/audits/flows-2-4/progress.md`; this continuation prompt is new. Preserve these changes. The Analytics UI/test/translation edits need verification against the latest user request.

## Immediate next action

Inspect the current Analytics diff and finish the requested lower-page graph design without discarding existing edits; then rerun SPA tests, Vite build, and browser checks. After that, continue Phase 4 by checking the current header files and tests. Do not repeat Phase 1 or Phase 2. Follow the original approval stop after Phase 5.
