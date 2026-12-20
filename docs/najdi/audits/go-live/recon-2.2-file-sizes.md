# Recon 2.2: file sizes, bundle budget and split candidates

Recon only. Nothing was changed, the budget script is untouched, no build was run. Measured 2026-11-30 about 02:00 on the s0 build (`.worktrees/s0/storage/app/css-b0/s0/assets`, 264 files, total 7,886,117 B = 7,701.3 KB, same as Wave 0). Gzip was measured with `gzip -c | wc -c` (default level 6).

## 1. Every JS and CSS chunk over 20 KB (53 files)

| Raw bytes | Gzip bytes | File |
|---:|---:|---|
| 1608627 | 359564 | SurveyForm-B5Px-6IB.js |
| 534654 | 169938 | main-DW_5yHhS.js |
| 431924 | 62659 | patient-B3qP5FPc.css |
| 431450 | 62360 | physio-DDj3V2eD.css |
| 356239 | 50622 | admin-Bk3edmKW.css |
| 329645 | 37973 | SurveyForm-DTvjBv4B.css |
| 298154 | 87281 | AppointmentsPage-BawMq0Q7.js |
| 204086 | 69635 | chart-DJQpBpr1.js |
| 153785 | 40692 | physio-CIaX0m2j.js |
| 150297 | 48270 | overlays-Bd_L0ub4.js |
| 138321 | 37762 | CaseDetailPage-B5aGMA6_.js |
| 130321 | 34619 | Settings-JK5F-JG5.js |
| 128396 | 22492 | booking-B-0S_k7x.css |
| 116890 | 35640 | admin-DCP1ixuF.js |
| 113613 | 33741 | physio-B5p2cnuW.js |
| 113417 | 33750 | admin-BHuXB4c1.js |
| 103595 | 28381 | DatePicker-BeuJeEi6.js |
| 102506 | 19584 | home-B9wfNept.css |
| 99605 | 17742 | auth-DSp7WkxT.css |
| 98000 | 28223 | useRealtime-mM3BQEFC.js |
| 83361 | 15061 | public-C_074ZSk.css |
| 79819 | 22379 | BookingFlow-CibDNjeS.js |
| 60625 | 12001 | blog-CHjmTFtB.css |
| 60155 | 12177 | about-0W3Rsmpl.css |
| 55762 | 11174 | contact-BTdromzh.css |
| 54857 | 15180 | Analytics-F7Nw4XRI.js |
| 52967 | 16363 | icons-CyZe1Z5V.js |
| 51587 | 10615 | policies-C4RQADeM.css |
| 50435 | 14211 | PatientProfilePage-B5WvV1kF.js |
| 41702 | 8797 | errors-CtQClB2-.css |
| 41097 | 11999 | ProfilePage-DOJMmFkC.js |
| 40919 | 11526 | booking-C_SEWqkH.js |
| 40288 | 10452 | NotificationsPage-BJUSwFSk.js |
| 39497 | 11784 | AppShell-Cpwnrp3p.js |
| 37907 | 11062 | AnalysisPage-gZ5UPrk1.js |
| 36472 | 9800 | marketing-BE9g219P.js |
| 33871 | 8898 | TherapistDetails-FIG3K0bu.js |
| 30437 | 9785 | booking-C72oP7QV.js |
| 29595 | 8771 | CaseDetailPage-BIOJsKoP.js |
| 29282 | 7888 | PatientShell-BgwQQz-G.js |
| 29217 | 8410 | Leads-B4ZFZYkq.js |
| 27015 | 7711 | SubjectiveInfoPage-B9E2klz1.js |
| 26715 | 8002 | RemindersPage-Ds4BAZYm.js |
| 26491 | 7979 | BlogPostForm-yb0cmtFg.js |
| 26035 | 8265 | marketing-C9fGhB-5.js |
| 23672 | 7278 | TemplatesPage-DpNygtel.js |
| 23471 | 6941 | Subscription-IgZXnNON.js |
| 23267 | 7464 | IncomeStatementPage-NpuBWopl.js |
| 23159 | 6544 | Patients-CmgTXW3d.js |
| 22390 | 6713 | WhatsAppMessages-ofCNC8_Y.js |
| 21918 | 7027 | PhysioShell-2yUiaVkI.js |
| 20808 | 4829 | not-found-jO2UEpB-.css |
| 20724 | 8448 | scene-CNujqjaM.js |

## 2. Budget limits vs actual

Limits from `scripts/check-build-budget.mjs`. KB = bytes / 1024.

| Budget line | Limit | Actual | Result |
|---|---:|---:|---|
| viteTotalBytes | 6,500,000 (6,347.7 KB) | 7,886,117 (7,701.3 KB) | FAIL, +1,386,117 B |
| viteSingleFileBytes | 1,750,000 | largest: SurveyForm js 1,608,627 | pass (141,373 B room) |
| mainEntryJsBytes | 860,000 | main 534,654 | pass (325,346 B room) |
| portalCssBytes, admin | 150,000 | 356,239 | FAIL, +206,239 |
| portalCssBytes, patient | 150,000 | 431,924 (421.8 KB) | FAIL, +281,924 |
| portalCssBytes, physio | 150,000 | 431,450 (421.3 KB) | FAIL, +281,450 |
| portalCssBytes, booking | 150,000 | 128,396 | pass |
| portalCssBytes, auth | 150,000 | 99,605 | pass |
| portalCssBytes, public | 150,000 | 83,361 | pass |
| site home css / js | 100,500 / 26,000 | 102,506 / 23,562 | css FAIL (+2,006), js pass |
| site about css / js | 62,000 / 6,500 | 60,155 / 5,685 | pass |
| site policies css / js | 53,000 / 2,500 | 51,587 / 2,152 | pass |
| site contact css / js | 57,000 / 16,500 | 55,762 / 15,381 | pass |
| site blog css / js | 62,000 / 3,000 | 60,625 / 2,507 | pass |
| site errors css / js | 43,000 / 0 | 41,702 / 0 | pass |
| site notFound css / js | 22,000 / 15,500 | 20,808 / 14,281 | pass |

Five failures, same as Wave 0: total, admin, patient, physio, site home CSS. The script has no gzip limits today.

## 3. Proposed new limits (not applied)

Savings input: lane L-scope's `@source not` sizes (raw, not proven yet): admin 356,239 to 295,244, patient 431,924 to 303,947, physio 431,450 to 422,605. That removes about 197,817 B, so the total would be about 7,688,300 B.

| Line | Now | Proposed | Reason |
|---|---:|---:|---|
| portal CSS, split per sheet (new) admin | 150,000 | 310,000 | Measured 295,244 after exclusion plus about 5% room. One shared 150 KB cap was never reachable for the panels. |
| portal CSS patient | 150,000 | 320,000 | 303,947 plus about 5%. |
| portal CSS physio | 150,000 | 435,000 | 422,605 plus about 3%. The exclusion barely helps physio, because it uses most of the kit. |
| portal CSS auth, booking, public | 150,000 | keep 150,000 | They pass (max 128,396). |
| viteTotalBytes | 6,500,000 | 7,800,000 | 7,688,300 expected after the exclusion plus about 1.5%. Without the exclusion use 7,950,000. Matches the 7,800 KB in `react-full-flow-final.md` §4. |
| site home cssBytes | 100,500 | 104,000 | 102,506 measured, +1.5%. Marketing site, out of scope. Or leave it failing and say so. |
| mainEntryJsBytes | 860,000 | 560,000 | Passes today at 534,654 (+4.7% room). A tighter cap keeps pages out of the entry. Matches the L-bundle proposal and the final report. |
| gzip caps (new, per sheet) | none | admin 56,000, patient 70,000, physio 70,000, main js 180,000 | Current gzip: 50,622 / 62,659 / 62,360 / 169,938, about +10%. Re-tighten once the post-exclusion gzip is measured (not measured yet). |

## 4. React source files over 300 lines (split candidates)

60 non-test files under `resources/js/spa` have more than 300 lines. The top 25 (tests excluded; the largest test, CaseDetailPage.test.tsx, has 1,615 lines):

| Lines | File |
|---:|---|
| 928 | `resources/js/spa/pages/physio/patients/MedicalHistoryPage.tsx` |
| 837 | `resources/js/spa/pages/admin/Analytics.tsx` |
| 723 | `resources/js/spa/components/ui/sidebar.tsx` |
| 698 | `resources/js/spa/pages/_dev/ComponentsShowcase.tsx` |
| 647 | `resources/js/spa/pages/physio/Patients.tsx` |
| 646 | `resources/js/spa/pages/physio/patients/SubjectiveInfoPage.tsx` |
| 618 | `resources/js/spa/pages/physio/settings/booking/WhereWhenCard.tsx` |
| 615 | `resources/js/spa/pages/shared/NotificationsPage.tsx` |
| 615 | `resources/js/spa/pages/admin/Patients.tsx` |
| 603 | `resources/js/spa/pages/physio/patients/PatientProfilePage.tsx` |
| 588 | `resources/js/spa/pages/physio/AppointmentsPage.tsx` |
| 564 | `resources/js/spa/components/common/booking-settings/BookingControls.tsx` |
| 562 | `resources/js/spa/components/common/RecordTable.tsx` |
| 556 | `resources/js/spa/components/common/DataTable.tsx` |
| 550 | `resources/js/spa/pages/physio/analysis/AnalysisPanels.tsx` |
| 541 | `resources/js/spa/pages/admin/analyticsCharts.ts` |
| 508 | `resources/js/spa/pages/physio/Subscription.tsx` |
| 501 | `resources/js/spa/pages/admin/BlogPostForm.tsx` |
| 495 | `resources/js/spa/pages/admin/Leads.tsx` |
| 493 | `resources/js/spa/pages/physio/settings/booking/logic.ts` |
| 488 | `resources/js/spa/pages/admin/SystemActivity.tsx` |
| 470 | `resources/js/spa/pages/physio/settings/booking/TimeOffCard.tsx` |
| 467 | `resources/js/spa/lib/api/physio/cases.ts` |
| 464 | `resources/js/spa/components/common/StatCard.tsx` |
| 454 | `resources/js/spa/shells/physio/GlobalPopups.tsx` |

Notes: `components/ui/sidebar.tsx` (723) is the shadcn file, better left alone. `_dev/ComponentsShowcase.tsx` (698) is dev only. The best real candidates are MedicalHistoryPage (928), admin Analytics (837, with analyticsCharts.ts 541), physio Patients (647), SubjectiveInfoPage (646), WhereWhenCard (618), NotificationsPage (615), admin Patients (615). Any split must keep the rendered output identical (0 px), so each one needs the baseline-3 diff.

## 5. Bundle candidates (from lane L-bundle)

Structure is already good: about 100 lazy routes, lazy panel shells, and separate chunks for Chart.js, survey-core, FullCalendar, DatePicker, pusher/echo, icons, overlays, and per-group per-locale i18n. Main is 534,654 raw / 169,938 gzip, mostly react-dom 645 KB, react-router 229, axios 186, query-core 106, tailwind-merge 105, sonner 68, app code about 75 (pre-minify).

| Candidate | Saving | Risk | Verdict |
|---|---|---|---|
| Lazy pusher/echo inside getEcho | about 37 KB gzip off the realtime chunk's eager use | Realtime starts later (first notification could lag). Behaviour change. | Skipped, not zero-change |
| `ar` date-fns locale loaded only for Arabic | about 3 KB gzip | One extra lazy fetch for Arabic users | Skipped |
| Lower mainEntryJsBytes to 560,000 | no bytes saved, guards regressions | None | Proposed |
| SurveyForm js (1,608,627 raw, 359,564 gzip) | none cheap | It is the single biggest file and lazy (one page). 141 KB under the single-file cap. Splitting survey-core would need a vendor chunk split. | Leave, watch the single-file cap |
| SurveyForm css (329,645 raw, 37,973 gzip) | possible | Loaded only with the survey. Check that it is not pulled in by other routes. | Follow-up |
| AppointmentsPage js (298,154), FullCalendar | none | Already isolated to one route | Leave |

## 6. Missing or unproven

- The `@source not` sizes are lane L-scope's, not measured here and not proven at 0 px.
- Gzip after the exclusion is not measured, so the gzip caps are based on today's sheets.
- The s0 build is a harness build, so a plain `npm run build` may differ by a few KB.
