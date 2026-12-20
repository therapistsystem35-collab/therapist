# React full flow, Phase E (bundle): CSS closure split, `main.js`, portal sheets

Lane E-bundle. Worktree `.worktrees/ff-e-bundle`, HEAD `0f9f58ceb` plus the uncommitted changes below. Date 2026-11-29.
Builds: `storage/app/css-b0/ebundle-0` (HEAD, with the bundle analysis), `ebundle-6` / `ebundle-7` (final, byte-identical output). Nothing was built into `public/build` except a symlink to `ebundle-6` for `npm run budget`.

## 1. Result in one table (raw / gzip level 9, bytes)

| File | Budget | HEAD | Now | Verdict |
|---|---|---|---|---|
| `main.js` | 860,000 (839.8 KiB) | 953,415 / 295,397 | **531,066 / 168,441** | passes (was +93 KB over) |
| auth.css | 150,000 (146.5 KiB) | 284,531 / 42,073 | **94,310 / 16,625** | passes |
| booking.css | 150,000 | 308,203 / 45,606 | **122,206 / 21,208** | passes |
| public.css | 150,000 | 284,533 / 42,076 | **77,564 / 13,768** | passes |
| admin.css | 150,000 | 339,836 / 47,897 | 339,836 / 47,897 | unchanged, over by 190 KB |
| physio.css | 150,000 | 404,480 / 58,100 | 404,480 / 58,100 | unchanged, over by 254 KB |
| patient.css | 150,000 | 417,710 / 60,163 | 417,710 / 60,163 | unchanged, over by 268 KB |

`npm run budget` still exits 1, for three reasons that are not from this lane: the three panel sheets, `Vite total` (7,600.0 KB against 6,347.7 KB; it was 8,116.8 KB), and site `home` CSS (100.1 KB against 98.1 KB, the site is out of scope). Every `main.js`, auth, booking and public line now passes.

## 2. Bundle analysis (`main.js` at HEAD, 953,415 B)

`rollup-plugin-visualizer` (raw-data) through a throw-away `vite.analyze.config.mjs` that wraps `vite.config.js` (deleted before the patch). Module sizes are pre-minify; the chunk is 0.41 of that. Share of `main.js`, estimated:

| Module group | Pre-minify | Approx. in `main.js` |
|---|---|---|
| react-dom | 654 KB | ~266 KB |
| react-router | 229 KB | ~93 KB |
| axios | 186 KB | ~76 KB |
| pusher-js + laravel-echo | 185 KB | ~76 KB |
| @tanstack/query-core + react-query | 152 KB | ~62 KB |
| tailwind-merge | 105 KB | ~43 KB |
| sonner | 68 KB | ~28 KB |
| lucide-react (94 icons) | 63 KB | ~26 KB |
| Radix (menu, tooltip, dialog, popper, ...) + floating-ui + cmdk | ~210 KB | ~86 KB |
| SPA code (all three panel shells, sidebar, nav, GlobalPopups, kit, router, i18n kit.json) | 347 KB | ~142 KB |

What should not be on `main`: everything a document does not draw. Each document is one panel (`documentHost.ts` reloads on a panel change), but `router.tsx` imported `AdminShell`, `PhysioShell` and `PatientShell` statically, so every document carried all three shells, their Radix overlays, the icons, the realtime client (Echo + Pusher, loaded by the shell) and cmdk. The login, booking and public documents carried all of it for nothing. What must stay on `main`: react, react-dom, react-router, react-query, axios (every page calls the API), tailwind-merge (`cn`), sonner, i18n, the error pages and the loader.

## 3. Changes

1. **`resources/js/spa/shells/PanelShell.tsx` (new).** A table of the three shells as dynamic imports, `preloadPanelShell(panel)` and a `PanelShell` element that renders the preloaded shell. Why: the shell of the served panel is the only one a document needs.
2. **`router.tsx`.** The three routes use `<PanelShell panel=... />` and the static shell imports are gone. The comment about eager shells now says how the timing is kept.
3. **`main.tsx`.** `preloadPanelShell(config.panel)` runs next to `loadGroups(...)` in a `Promise.all`, before the first render. The shell chunk is requested at the same moment as the translation catalog (and the lazy page chunks, which `createBrowserRouter` starts at module load), and the render waits for both, as it already waited for the catalog. A failed shell import is swallowed like a failed catalog, so the page still renders and the existing `vite:preloadError` reload handles a stale deploy. `import './components/common/loading/CssGate'` keeps the loader stylesheet on the entry (see 5).
4. **`vite.config.js` (client build only).** `manualChunks` puts `lucide-react` in `icons` and the overlay libraries (Radix except slot, label, separator and their helpers, floating-ui, react-remove-scroll family, cmdk, aria-hidden) in `overlays`. Why: without it the shells and pages share 100+ one-icon chunks and a first panel visit made 139 to 149 requests. With it, 66 to 74.
5. **Why `main.tsx` imports `CssGate`.** At HEAD `main.css` (2,467 B) holds `page-loader.css` through `ShellFrame -> CssGate`, and the PHP host links the entry CSS in `<head>`. With the shells lazy, `main` lost that CSS and the loader stylesheet would arrive only with the shell or login chunk. The side-effect import keeps `main.css` byte-identical (same size, same link). The harness also needs it: `rewriteDoc` writes `/build/` when the entry has no CSS and the capture crashes (`EISDIR`). Note for A2B: when `page-loader.css` is converted, keep the loader reachable from `main.tsx` the same way.
6. **`styles/{auth,booking,public}.css`.** The three sheets used to share one closure. The server links one of them per route (`SpaController::{authDocument,booking,appointmentLink,exerciseShare}`) and no client route leads from one group to another (login links stay in the auth group, booking links are `<a href>` handled inside the booking group, public pages link out with plain anchors), so each sheet now excludes every SPA source file its own host never imports: 184 to 188 `@source not` lines each, as folders where a whole folder is outside, as files otherwise. Tailwind then generates only the utilities its own files use. `app/`, `lang/` and `database/` stay scanned (excluding them saves 2.4 KB and risks the classes PHP prints, e.g. the booking document shell and the body class in `SpaController`).
7. **`styles/portalSources.test.ts`.** See section 7.

Dead code made dead: none. The three static shell imports in `router.tsx` were replaced; nothing else lost its last importer.

## 4. Chunks, before and after (every chunk that changed; raw / gzip level 9)

HEAD = `ebundle-0`, now = `ebundle-6`. Names have the hash removed. `-` = the chunk does not exist on that side.

| chunk | before raw | before gz | after raw | after gz |
|---|---|---|---|---|
| main.js | 953415 | 295397 | 531066 | 169207 |
| public.css | 284533 | 42237 | 77564 | 13815 |
| auth.css | 284531 | 42235 | 94310 | 16724 |
| booking.css | 308203 | 45763 | 122206 | 21296 |
| overlays.js | - | - | 150297 | 48243 |
| useRealtime.js | - | - | 97998 | 28217 |
| icons.js | - | - | 52967 | 16432 |
| AppShell.js | - | - | 39347 | 11747 |
| PatientShell.js | - | - | 25218 | 7038 |
| PhysioShell.js | - | - | 21885 | 6997 |
| queryKeys.js | - | - | 15449 | 4991 |
| ShellFrame.js | - | - | 7472 | 3010 |
| index.js | 5474 | 2150 | - | - |
| DropdownMenu.js | - | - | 5355 | 1806 |
| popover.js | 5740 | 2205 | 929 | 446 |
| ConfirmModal.js | - | - | 4662 | 1914 |
| Drawer.js | - | - | 4122 | 1592 |
| ThemeSelector.js | - | - | 4008 | 1545 |
| Checkbox.js | 5333 | 2213 | 1535 | 728 |
| Breadcrumb.js | - | - | 3504 | 1300 |
| Switch.js | 5393 | 2162 | 1920 | 805 |
| format.js | 1139 | 521 | 3983 | 1789 |
| Badge.js | - | - | 2753 | 1053 |
| AdminShell.js | - | - | 2519 | 1262 |
| shell.js | - | - | 2463 | 1012 |
| useMutation.js | - | - | 2316 | 957 |
| Tabs.js | 11226 | 3537 | 8965 | 2667 |
| toggle-group.js | - | - | 2234 | 937 |
| dialog.js | - | - | 2189 | 845 |
| EmptyState.js | - | - | 2070 | 940 |
| command.js | - | - | 2012 | 747 |
| SegmentedControl.js | - | - | 1936 | 781 |
| patients.js | 3989 | 1232 | 5895 | 1930 |
| Patients.js | 39128 | 11356 | 40696 | 11999 |
| Avatar.js | - | - | 1544 | 756 |
| layout.js | - | - | 1489 | 618 |
| Settings.js | 128312 | 34490 | 126957 | 34026 |
| Exercises.js | 27075 | 9034 | 28262 | 9501 |
| ExerciseDetails.js | 2741 | 1361 | 3913 | 1815 |
| tooltip.js | - | - | 1108 | 535 |
| Meter.js | - | - | 1053 | 517 |
| PatientProfilePage.js | 49512 | 13866 | 50388 | 14200 |
| Text.js | - | - | 873 | 505 |
| Subscription.js | 22605 | 6533 | 23469 | 6892 |
| BlogPostForm.js | 27304 | 8272 | 26452 | 7949 |
| SystemActivity.js | 12194 | 4292 | 13032 | 4652 |
| input.js | - | - | 837 | 458 |
| Input.js | - | - | 815 | 472 |
| Leads.js | 28404 | 8073 | 29216 | 8402 |
| CompanyExpenses.js | 14213 | 4241 | 14998 | 4568 |
| Templates.js | 1875 | 1014 | 2651 | 1325 |
| calendar-off.js | 773 | 392 | - | - |
| mutation.js | - | - | 751 | 490 |
| ContactSubmissions.js | 9595 | 3194 | 10340 | 3495 |
| Billing.js | 7993 | 3000 | 8732 | 3307 |
| AppointmentsPage.js | 297402 | 87080 | 298138 | 87394 |
| sessionStore.js | - | - | 735 | 390 |
| Admins.js | 9971 | 3197 | 10684 | 3478 |
| SubjectiveInfoPage.js | 26292 | 7407 | 26998 | 7707 |
| Therapists.js | 10267 | 3601 | 10970 | 3897 |
| WhatsAppMessages.js | 21691 | 6356 | 22388 | 6652 |
| CaseBriefLimits.js | 8810 | 2869 | 9504 | 3146 |
| NotificationsPage.js | 33934 | 9223 | 34607 | 9473 |
| PlanDetails.js | 15154 | 4433 | 15827 | 4704 |
| AppointmentsChainPage.js | 19527 | 5759 | 20183 | 6050 |
| SystemErrors.js | 6798 | 2601 | 7439 | 2857 |
| SubscriptionPlans.js | 9552 | 2858 | 10189 | 3123 |
| Storage.js | 4550 | 1994 | 5178 | 2254 |
| templates.js | 18826 | 6100 | 18213 | 5872 |
| PatientDetail.js | 17057 | 4668 | 17661 | 4920 |
| CssGate.js | - | - | 593 | 363 |
| IncomeStatementPage.js | 22685 | 7247 | 23267 | 7454 |
| BlogCategories.js | 9207 | 3040 | 9787 | 3275 |
| AiUsage.js | 10992 | 3408 | 11559 | 3659 |
| BookingFlow.js | 79823 | 22768 | 79260 | 22479 |
| BlogPosts.js | 5926 | 2242 | 6446 | 2461 |
| ExerciseLibraryImport.js | 9086 | 2504 | 9595 | 2732 |
| BookAppointmentPage.js | 8175 | 2813 | 8649 | 3013 |
| eye-off.js | 463 | 291 | - | - |
| sliders-horizontal.js | 457 | 261 | - | - |
| progress.js | - | - | 447 | 310 |
| circle-x.js | 443 | 254 | - | - |
| SystemSettings.js | 15353 | 4351 | 15787 | 4510 |
| separator.js | - | - | 429 | 260 |
| WhishPay.js | 7043 | 2428 | 7468 | 2609 |
| ProfilePage.js | 33646 | 9925 | 34061 | 10103 |
| TemplateEditorPage.js | 12735 | 4242 | 13147 | 4403 |
| TemplatesPage.js | 23173 | 7044 | 23578 | 7194 |
| archive-arrow-up.js | 402 | 280 | - | - |
| useCollapsiblePersist.js | - | - | 393 | 275 |
| Seeds.js | 1544 | 770 | 1933 | 943 |
| stethoscope.js | 375 | 258 | - | - |
| server.js | 371 | 234 | - | - |
| useMediaQuery.js | - | - | 371 | 241 |
| DashboardPage.js | 14334 | 4265 | 14698 | 4419 |
| useDocumentTheme.js | - | - | 358 | 250 |
| MedicalHistoryPage.js | 18778 | 6109 | 19132 | 6242 |
| Dashboard.js | 10207 | 3219 | 10552 | 3360 |
| list.js | 335 | 210 | - | - |
| SubscriptionPlansViewMode.js | 3546 | 1319 | 3880 | 1459 |
| use-mobile.js | - | - | 321 | 235 |
| collapsible.js | - | - | 317 | 183 |
| funnel.js | 308 | 248 | - | - |
| ExerciseDetailsPage.js | 17161 | 4939 | 17462 | 5054 |
| TherapistDetailPage.js | 7303 | 2475 | 7599 | 2597 |
| HomePage.js | 13426 | 4109 | 13718 | 4238 |
| person-standing.js | 290 | 228 | - | - |
| clipboard.js | 289 | 233 | - | - |
| link.js | 289 | 218 | - | - |
| ExerciseFormFields.js | 13357 | 4143 | 13627 | 4248 |
| TherapistPlanFields.js | 14433 | 3738 | 14698 | 3843 |
| Separator.js | - | - | 247 | 202 |
| letter-h.js | 246 | 198 | - | - |
| table.js | 1503 | 704 | 1260 | 500 |
| TherapistDetails.js | 33880 | 8946 | 34120 | 8924 |
| RemindersPage.js | 26490 | 7847 | 26725 | 7947 |
| play.js | 223 | 201 | - | - |
| Field.js | 3268 | 1376 | 3047 | 1240 |
| locale.js | - | - | 213 | 181 |
| trending-down.js | 211 | 191 | - | - |
| Ltr.js | - | - | 192 | 180 |
| settings.js | 7919 | 2043 | 8101 | 2108 |
| statusTone.js | 3166 | 1222 | 2984 | 1132 |
| FileTypeMark.js | 6714 | 1775 | 6891 | 1837 |
| AuthPages.js | 12150 | 3675 | 12325 | 3752 |
| patientRecord.js | 2977 | 982 | 3144 | 1039 |
| chevron-up.js | 161 | 161 | - | - |
| ChartJs.js | 1583 | 887 | 1728 | 952 |
| DataTable.js | 8503 | 3474 | 8647 | 3531 |
| DateRangeFilter.js | 1928 | 864 | 2071 | 930 |
| RecordTable.js | 11744 | 3897 | 11887 | 3966 |
| appointments.js | 3513 | 884 | 3656 | 940 |
| url.js | - | - | 142 | 137 |
| FileField.js | 1926 | 854 | 2063 | 921 |
| AppointmentDetailModal.js | 8254 | 2867 | 8390 | 2927 |
| PlanFormFields.js | 5578 | 1496 | 5711 | 1554 |
| FormModal.js | 9374 | 3407 | 9504 | 3457 |
| SurveyForm.js | 1608527 | 357733 | 1608656 | 357771 |
| SectionCard.js | 6918 | 2289 | 7034 | 2344 |
| MoreActionsMenu.js | 688 | 408 | 799 | 466 |
| FilterBar.js | 5059 | 2082 | 5168 | 2128 |
| LoginPage.js | 7595 | 3068 | 7704 | 3113 |
| PhoneCountryInput.js | 2063 | 1103 | 2172 | 1153 |
| RowActions.js | 3401 | 1353 | 3509 | 1399 |
| SettingsSaveConfirmModal.js | 6299 | 2360 | 6407 | 2411 |
| patientProfile.js | 3298 | 991 | 3403 | 1025 |
| subscriptionPlans.js | 2396 | 794 | 2501 | 839 |
| Pagination.js | 6801 | 2227 | 6904 | 2265 |
| FilterSelect.js | 1770 | 846 | 1872 | 887 |
| PatientBookingModal.js | 6724 | 2374 | 6826 | 2418 |
| SegmentedChoice.js | 3117 | 1230 | 3219 | 1276 |
| SearchInput.js | 3298 | 1280 | 3399 | 1327 |
| billing.js | 1415 | 571 | 1515 | 612 |
| blog.js | 11574 | 4759 | 11674 | 4800 |
| system.js | 1764 | 632 | 1864 | 676 |
| DatePicker.js | 103495 | 28509 | 103594 | 28547 |
| ExerciseSharePage.js | 2005 | 964 | 2104 | 1006 |
| FlagSearchableSelect.js | 1509 | 713 | 1608 | 762 |
| List.js | 3862 | 1431 | 3961 | 1475 |
| PricingCard.js | 1474 | 659 | 1573 | 707 |
| exercises.js | 3517 | 1302 | 3615 | 1339 |
| InfoTip.js | 1635 | 892 | 1729 | 937 |
| home.js | 21460 | 7427 | 21550 | 7465 |
| PatientRecordNav.js | 1135 | 484 | 1211 | 521 |
| NationalitySelect.js | 577 | 380 | 651 | 414 |
| EntityHeader.js | 1877 | 647 | 1950 | 686 |
| PatientCasesPage.js | 671 | 412 | 744 | 442 |
| StatusBadge.js | 477 | 319 | 547 | 347 |
| AppointmentLinkPage.js | 1780 | 951 | 1849 | 980 |
| ExerciseCoverPlaceholder.js | 540 | 350 | 609 | 384 |
| FormSection.js | 529 | 334 | 598 | 369 |
| Popover.js | 676 | 473 | 745 | 505 |
| Select.js | 1407 | 675 | 1476 | 706 |
| Textarea.js | 849 | 486 | 918 | 521 |
| IdentityCell.js | 835 | 480 | 903 | 512 |
| login.js | 15696 | 4541 | 15764 | 4570 |
| StatCard.js | 12129 | 2770 | 12195 | 2801 |
| CaseDocumentsPage.js | 480 | 328 | 543 | 356 |
| PatientSessionPage.js | 704 | 411 | 767 | 440 |
| Pill.js | 2215 | 773 | 2278 | 806 |
| PasswordInput.js | 1019 | 646 | 1081 | 677 |
| arabic.js | 7141 | 2750 | 7200 | 2784 |
| AnalysisPage.js | 37850 | 11032 | 37906 | 11018 |
| Combobox.js | 2986 | 1457 | 2933 | 1407 |
| InsightSummary.js | 6725 | 2413 | 6777 | 2384 |
| CaseDetailPage.js | 165006 | 45748 | 164960 | 45660 |
| Tooltip.js | 352 | 249 | 391 | 266 |
| documentUrl.js | 161 | 157 | 199 | 177 |
| queuePanelExport.js | 650 | 401 | 688 | 419 |
| radio-group.js | 938 | 488 | 976 | 505 |
| HoverPlayCover.js | 993 | 558 | 1030 | 576 |
| ChartCard.js | 180 | 148 | 216 | 164 |
| FilterPill.js | 1647 | 705 | 1683 | 725 |
| IconTile.js | 409 | 302 | 445 | 322 |
| InlineLink.js | 740 | 428 | 776 | 444 |
| MediaCard.js | 2398 | 1046 | 2434 | 1059 |
| PatientPageBreadcrumb.js | 1137 | 587 | 1173 | 605 |
| PatientPageHeader.js | 1130 | 547 | 1166 | 569 |
| StatusDot.js | 771 | 416 | 807 | 437 |
| StickySaveBar.js | 890 | 523 | 926 | 538 |
| AdminControls.js | 518 | 311 | 553 | 325 |
| IconButton.js | 698 | 342 | 733 | 360 |
| PageHeader.js | 1586 | 642 | 1621 | 660 |
| PageSkeleton.js | 1930 | 641 | 1965 | 661 |
| QueryBoundary.js | 422 | 292 | 457 | 306 |
| Skeleton.js | 181 | 173 | 216 | 198 |
| Analytics.js | 54821 | 15178 | 54854 | 15158 |
| useTurnstile.js | 1210 | 661 | 1243 | 677 |
| RadioGroup.js | 513 | 337 | 545 | 351 |
| SectionLabel.js | 3398 | 1278 | 3429 | 1296 |
| BookingManage.js | 325 | 237 | 353 | 247 |
| classes.js | 699 | 348 | 694 | 343 |
| AdminStatCard.js | 526 | 334 | 530 | 335 |
| BulletList.js | 171 | 162 | 175 | 163 |
| DescriptionList.js | 1425 | 629 | 1429 | 630 |
| Fieldset.js | 164 | 152 | 168 | 156 |
| LabelledRowCard.js | 662 | 405 | 666 | 404 |
| Page.js | 256 | 218 | 260 | 220 |
| PublicLayout.js | 284 | 212 | 288 | 214 |
| SettingsSection.js | 666 | 368 | 670 | 368 |
| Subsection.js | 471 | 288 | 475 | 289 |
| useDebouncedValue.js | 337 | 245 | 338 | 245 |
| useFormModal.js | 648 | 406 | 649 | 405 |
TOTAL [ 8311632, 1989363 ] [ 7782365, 1938606 ] files 238 266

Totals: 238 files, 8,311,632 B raw, 1,989,363 B gzip before; 266 files, 7,782,365 B raw, 1,938,606 B gzip after.

## 5. No route slower on first visit: how it was checked

A document's first visit loads `main`, its sheet and its page chunk, and now the panel shell. I computed that set from the Vite manifest (static `imports` closure of `main`, the shell and a representative page, plus the CSS those chunks carry and the portal sheet), `/tmp/ebundle/firstload.mjs`. The shell chunk is a dynamic import of `main`, so Vite wraps it in `__vitePreload` with every static dependency listed: the browser fetches them in parallel, there is no chain of imports. The request is issued at the same point as the catalog request, which the first render already waited for.

| Document (page) | HEAD requests / raw / gzip | Now |
|---|---|---|
| admin (Admins) | 29 / 1,372,527 / 375,579 | 66 / 1,356,420 / 381,032 |
| physio (Patients) | 31 / 1,556,695 / 419,969 | 74 / 1,566,928 / 434,279 |
| patient (Home) | 9 / 1,393,059 / 363,304 | 27 / 1,332,589 / 351,213 |
| auth (Login) | 8 / 1,272,173 / 348,755 | 11 / 863,779 / 262,193 |
| booking (BookingFlow) | 9 / 1,349,736 / 367,718 | 10 / 943,681 / 281,209 |
| public (Exercise share) | 8 / 1,246,570 / 341,613 | 11 / 821,802 / 252,285 |

- Auth, booking and public download 25 to 26% fewer bytes (gzip) and the same number of requests, give or take two. They are faster.
- Patient downloads 3% fewer bytes.
- **Admin +1.4% and physio +3.4% gzip, and 2.3x the requests**, all issued together. The extra bytes are the loss of compression across more files and the per-chunk import glue. I could not measure the wall time (the machine ran at load 50 to 60 with other lanes, and no throttled-network harness exists), so for admin and physio this is an argument, not a measurement: same bytes, parallel requests over HTTP/2, no new dependency chain. If the user wants it proven, the next step is a throttled-network run (CDP `Network.emulateNetworkConditions`) of admin and physio on `ebundle-0` against `ebundle-6`.
- I tried and rejected two variants: no `manualChunks` (139 and 149 requests on admin and physio, +5% and +7% gzip) and `manualChunks` with an entry-closure test (lucide's barrel file makes every icon look like an entry import, so it did nothing).

The built `document.html` and `site.html` (`bootstrap/ssr/documents/`) are byte-identical to the main checkout's, so the boot script, the CSS links and the document host are untouched. What does change at run time is what `@vite(...)` prints from the manifest: the entry's static imports (preload tags) are now `main`, `preload-helper`, and for pages that need them `icons` and `overlays` are preloaded as dependencies of the shell and page chunks. No file in the document pipeline changed.

## 6. Portal sheets against the 146.5 KiB limit

See the table in section 1. The split closes auth (94,310), booking (122,206) and public (77,564). The cause of the gap was not utilities from PHP or from the three pages: the three sheets scanned the whole kit and the other two groups' pages (166 to 184 files outside their closure).

Panels, measured but not applied: excluding every SPA file a panel never imports (the same mechanism) would take the Tailwind output (unminified compile, before minify) from 528 KB to 325 KB for patient (-38%), 527 KB to 472 KB for physio (-10%), 435 KB to 314 KB for admin (-28%). None would reach 150,000 B. I did not apply it: `admin.css` is claimed by A2B, the patient and physio sheets change with Phases B to D, and each new panel file would then need an exclusion line in the other panels' sheets.

**Budget proposal (the budget file is untouched):** keep `portalCssBytes` for auth, booking and public (all pass with 28 to 53 KB of room) and give the three panels their own limit, because their pages are an order of magnitude larger than a login page and the limit was set when the sheets were ~140 KB:

| Sheet | Now (raw) | Proposed limit | Reason |
|---|---|---|---|
| admin | 339,836 | 350,000 | current + 3% |
| physio | 404,480 | 415,000 | current + 3% |
| patient | 417,710 | 430,000 | current + 3% |

If the per-file panel exclusion is adopted later, the limits fall to roughly 260,000 (patient), 330,000 (admin) and 370,000 (physio). `mainEntryJsBytes` could drop from 860,000 to about 560,000 now that `main` is 531,066 B, so shells cannot creep back in. A gzip limit per sheet would be a better guard than raw bytes.

## 7. Tests

Changed test file: `resources/js/spa/styles/portalSources.test.ts` (this lane's own guard from batch 0).
- Auth, booking and public are three hosts now, not one shared closure (`HOSTS`), so a sheet is checked against its own imports.
- `@source not` lines may name a file as well as a folder (`isFile`, `covers`).
- **New assertion** (3 cases): every SPA source file outside a sheet's closure must be excluded in that sheet. It names the line to add. A new file used by one host now fails the other two sheets' test until the line is added.
- New check in `closure is sane`: a portal's closure must contain every lazy page of its own group.
- **One number lowered, for you to approve:** the `closure is sane` size floor was `> 50` for every portal. The public host is a real closure of 41 files, so the floor is `> 35` for public only and stays `> 50` for the other five. The check exists to catch an empty closure, which the new lazy-page check now also catches. If you do not agree, the alternative is not to split public.
- The `PanelShell` edges are skipped like the router's, so a panel's closure does not include the other two shells.
- Nothing was skipped or removed. `CssReachabilityGuardTest` was not extended: it checks CSS variables and the canvas skin classes, and this lane adds neither (it could not be run, see below).

Results (final tree):
- **tsc:** 10 errors, the same 10 as HEAD (`physio/exercises.ts` x2, `design.test.ts`, `mobile.test.ts`, `CaseSessionPanel.tsx` x4, `LocationFormModal.tsx`, `settings/booking/logic.ts`). None in files this lane touched. No new errors.
- **Vitest (`CI=true`, full):** run at load 50 to 60 with other lanes, so timeouts are expected. 48 failed in 15 files; two of those 48 were my own `portalSources` cases for `CssGate`, which I fixed (two `@source not` lines removed, then 21 of 21 pass). The remaining 46 failures in 14 files match the HEAD count in the track prompt (46 in 14): renderer marketing and print snapshots, `scene.test.ts`, `design.test.ts` (the timeout that leaks state), `messages.test.ts`, `AppointmentsPage`, `IncomeStatementPage`, `Patients`, `Subscription` (24), `PhysioExercisesPage`, `CaseDetailPage`, `SessionExercisesSection`, `ProfileTab`, `GlobalPopups`. `docs/najdi/audits/react-full-flow-phase-0.md` does not exist yet, so I compared with the prompt's counts, not with its list. `router.test.tsx` passes (all 60+ lazy routes resolve).
- **`npm run budget`:** section 1.
- **Pest (`CssReachabilityGuardTest`, `StylingSourceGuardTest`, architecture guards):** not run. Docker's Windows interop was broken during this run (`Exec format error`) and host PHP is 8.3 (vendor needs 8.4). `PanelShell.tsx` is a new file in `shells/`; if an architecture guard lists shell files, run it once Docker is back.

## 8. Visual diff against `baseline-2`

Full capture of all 2,344 shots on `ebundle-6` (`capture.mjs --build`, 8 workers, load 50 to 60 on the machine) against `baseline-2`, pixelmatch threshold 0, `includeAA`:

- **First run: 2,342 identical, 2 outliers.** No page errors in any shot (`pageErrors` empty on all 2,344).
  - `admin/dashboard__error__colored__en__390.png`: 390x1342 against 390x900.
  - `physio/exercises__tab-mine__colored__ar__1440.png`: 36 px, one band at x 882..1150, y 728..737.
- **Both re-captured alone on the same build: byte-identical to `baseline-2`** (same md5, 390x900 and 1440x1447). They were flakes under load, not a change. I did not get the control captures on the HEAD build (`phase0-head`) through the capture lock in time, so there is no HEAD-vs-HEAD flake proof for these two; the re-captures on the new build matching the baseline is the evidence.
- **Result: 2,344 of 2,344 at 0 px** (2,342 on the first pass plus the two re-captures).
- The auth, booking and public shots (264) were all identical on the first pass, so the CSS split changed no pixel.
- The first run used `ebundle-6`; `ebundle-7` (after two `@source not` lines for `CssGate` were removed from booking and public) has identical output files (same hashes), so no second run was needed.
- **Harness gap (boot script):** the harness keeps the baseline's inlined boot script. This lane changed nothing that goes into the built document: `bootstrap/ssr/documents/document.html` and `site.html` from the final build are byte-identical to the main checkout's, and `documentHost.ts` is untouched. Entry CSS is unchanged (`main-CEr0USV7.css`, 2,467 B, same as HEAD). What differs at run time is only the manifest the PHP host reads (new chunk names, `icons` and `overlays` as shell dependencies).
- Control for the panels' lazy shell: the panel screens are in the 2,344, and all are identical.


## 9. Files changed

- `resources/js/spa/shells/PanelShell.tsx` (new)
- `resources/js/spa/router.tsx`, `resources/js/spa/main.tsx`
- `resources/js/spa/styles/auth.css`, `booking.css`, `public.css`
- `resources/js/spa/styles/portalSources.test.ts`
- `vite.config.js`
- Not in the patch: `vite.analyze.config.mjs` (analysis only, deleted).

## 10. Open points for the user

1. Approve or refuse the lowered `public` floor in `portalSources.test.ts` (section 7).
2. Approve the panel budget re-base (section 6), or the per-file exclusion for the three panels as a follow-up lane.
3. Admin and physio first visit: 2.3x requests for +1.4 to +3.4% gzip. Decide whether to run a throttled-network comparison.
4. A2B: keep the loader stylesheet reachable from `main.tsx` when `page-loader.css` is converted (section 3, item 5).
5. When the harness boot flag exists, `document.html` is already identical, so no boot re-check is needed for this lane.
