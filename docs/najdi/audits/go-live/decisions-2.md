# Decisions 2: performance fix list

Date 2026-12-01. Ranked by gain for the effort. Nothing here has been applied. Numbers: `perf-recon.md`.

| Rank | Fix | Gain | Effort | Visual change |
|---:|---|---|---|---|
| 1 | Load the survey library only when a template is opened | 360 KB less JS and 38 KB less CSS (gzip) on physio case, session, documents | small | a short loading state inside the template window |
| 2 | Fetch `/api/me`, shell and page data together | removes 1 to 2 network round trips on every signed-in page | medium | none intended |
| 3 | Reserve space on Patient profile while data loads | layout shift 0.46 to under 0.1 | small | the loading state changes |
| 4 | Load realtime (pusher/echo) after the page | about 37 KB gzip later | small | none; notifications connect slightly later |
| 5 | Smaller CSS per panel | up to tens of KB of blocking CSS | medium to large | must be none |
| 6 | Page or virtualise the long lists | less blocking on exercises, appointments, analysis | medium | possible |
| 7 | Fix the other layout shifts | five pages back under 0.1 | small each | loading states change |
| 8 | Split the entry file | smaller first load everywhere | large | none intended |

## 1. Survey library (recommended first)
- Change: in `pages/physio/patients/case/CaseTemplateModals.tsx`, replace the static `SurveyForm` import with `lazy()`, as `session/TemplateFillModal.tsx` does.
- Proof needed: the three pages at 0 px, the template windows checked open, and the build manifest showing `CaseDetailPage` no longer imports `SurveyForm`. Then measure again.
- Your call: the loading state inside the window is new on first open.

## 2. Request chain
- Option A (frontend): start the page data request in the route loader, without waiting for `/api/me` and the shell. Needs care with signed-out users and permissions.
- Option B (backend): put the `me` and shell payload into the HTML document. Removes two round trips. Booking pages make no API call: their data is already in the document.
- Recommendation: measure the real server times first, then pick. I did not measure them.

## 3. and 7. Layout shift
I did not trace which element moves. The first step for each page is to record that, then size its placeholder.

## 4. Realtime
Behaviour change, so it was skipped before. About 37 KB gzip.

## 5. CSS
Per-file `@source not` is done in this run. What is left needs fewer classes in shared files, or splitting a sheet per route group. Do this after 1 and 2.

## 8. Entry file
Mostly libraries (react-dom, react-router, axios, query-core, tailwind-merge, sonner; app code about 75 KB before minify). No cheap saving. Lowest priority.

## Suggested order
1, then 3, then measure again, then decide 2.
