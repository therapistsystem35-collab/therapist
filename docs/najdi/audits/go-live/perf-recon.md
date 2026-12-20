# Performance recon (measure only)

Date 2026-12-01. Nothing was changed. Fix list: `decisions-2.md`. Every page: `perf-recon-pages.md`. Raw data: `/home/user/playwright-verify/locks/master-run/perf.json`. Script: `playwright-verify/css-harness/perf.mjs`.

## How it was measured
`claude/react-full-performance-prompt.md` is not in the repo or the lock folders, so its "Phase 1" could not be followed. The setup below is my own.

| Item | Value |
|---|---|
| Build | The finished tree of this run (`storage/app/css-b0/r2-settings`) |
| Data | Recorded fixtures. No server, no database |
| Runs | 3 per page and profile, median. Machine otherwise idle |
| Mobile | 390 x 844, CPU slowed 4x, each response delayed 150 ms plus gzip bytes at 200 KB/s |
| Desktop | 1440 x 900, no slowing, no delay |
| Language, theme | English, default theme |

Limits of these numbers:
- Server time is not included. Real pages are slower.
- The mobile network is approximate. Parallel downloads do not share the 200 KB/s, so pages with many files look better than they would be.
- No browser cache. This is a first visit.
- Use the numbers to rank pages and compare before and after. They are not production timings.

## What was measured
93 pages x 2 profiles, 186 results, no failures: Admin 34, Physio 21, Patient 6, Auth 8, Booking 21, public share links 3.

Not measured: Arabic, other themes, states inside a page (modals, tabs), the crash screen, the not-found page, the public marketing site, server and database time.

## By portal

| Portal | Pages | Mobile LCP median | Mobile LCP worst | Desktop LCP median | JS gzip median | CSS gzip median |
|---|---:|---:|---:|---:|---:|---:|
| Admin | 34 | 3.2 s | 3.7 s | 0.39 s | 366 KB | 42 KB |
| Physio | 21 | 2.9 s | 5.8 s | 0.49 s | 407 KB | 60 KB |
| Patient | 6 | 3.0 s | 3.6 s | 0.25 s | 304 KB | 45 KB |
| Auth | 8 | 2.6 s | 2.9 s | 0.19 s | 247 KB | 19 KB |
| Booking | 21 | 2.7 s | 2.9 s | 0.24 s | 269 KB | 22 KB |
| Share links | 3 | 2.5 s | 2.6 s | 0.20 s | 236 KB | 15 KB |

Mobile LCP over all 93 pages: 3 at or under 2.5 s, 86 between 2.5 and 4 s, 4 over 4 s. Desktop is fine everywhere (worst 0.8 s).

## Slowest pages on mobile

| Page | LCP | JS gzip | Cause |
|---|---:|---:|---|
| Physio case documents | 5.8 s | 797 KB | Survey library loaded up front |
| Physio session | 4.9 s | 797 KB | Same |
| Physio case | 4.8 s | 865 KB | Same, plus the chart library |
| Physio subscription | 4.3 s | 375 KB | Not traced |
| Physio exercise details | 3.9 s | 412 KB | Not traced |

## Findings

1. **The survey library loads on three busy physio pages.** `pages/physio/patients/case/CaseTemplateModals.tsx` line 6 imports `SurveyForm` statically, and `CaseDetailPage.tsx` imports that file. The built `CaseDetailPage` chunk therefore depends on the `SurveyForm` chunk (360 KB gzip JS, 38 KB gzip CSS). It is only needed when a template is opened. `TemplateFillModal.tsx` already loads it lazily. The earlier note "lazy (one page)" in `recon-2.2` is wrong.
2. **Data waits in a chain.** Every signed-in page calls `/api/me`, then the panel shell, then its own data. Some pages add a fourth and fifth step (physio patient cases: 5 in a row).
3. **A large shared start.** The entry file is 170 KB gzip (522 KB raw). A login page downloads 242 KB gzip of JavaScript.
4. **CSS still blocks first paint.** Physio sheet 61 KB gzip (415 KB raw), Patient 46 KB, Admin 43 KB.
5. **Layout shift.** Patient profile on mobile scores 0.46 (good is under 0.1). Also over 0.1: public exercise share 0.17 (mobile), physio analysis 0.17 (desktop), admin WhatsApp messages 0.15 (mobile), admin system activity 0.13, admin patients 0.11.
6. **Busy main thread on long lists.** Physio exercises, physio appointments, physio analysis and admin exercises block for 1.1 to 1.4 s on the slowed CPU. They render 650 to 1,750 elements.

## Budget check on this build
Run on a copy of the script pointed at this build. No budget number changed. `public/build` was not touched.

| Line | Now | Limit | Result |
|---|---:|---:|---|
| Total build | 7,515 KB | 6,348 KB | fail |
| Physio CSS | 415.3 KB | 146.5 KB | fail |
| Patient CSS | 295.7 KB | 146.5 KB | fail |
| Admin CSS | 288.3 KB | 146.5 KB | fail |
| Site home CSS | 100.1 KB | 98.1 KB | fail |
| Entry JS | 522.1 KB | 839.8 KB | pass |

The same five lines failed before this run.
