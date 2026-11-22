# FX2 pages report

Files touched: SystemErrors, PlanDetails, SystemActivity, AiUsage, SubscriptionPlans, Storage (pages/admin), lang/en/admin.php, lang/ar/admin.php.

| # | Finding | Change |
|---|---|---|
| 1 | System errors 375 overflow | The phone list (ListRow) was already used. Long unbroken tokens (class names, URLs) widened the row and pushed the actions off-screen. Title now `Text clamp breakAll`; the meta line is `Text block breakAll`. Not re-captured (no screenshots allowed). |
| 2 | Plan details header | `EntityHeader layout="identity"` (no avatar): actions get their own full-width row under the title below 1024. Edit, Delete, Add discount and the mobile row View buttons got `touch` (44 on phones). |
| 3 | System activity columns | "What happened" is now `truncate` with `titleOf` (description) and its inner description text is truncated; About keeps `wrap` and takes the remaining width. |
| 4 | AI usage | The no-data state no longer renders an inline DescriptionList. All six numbers are AdminStatCard in `StatGrid columns="auto"` in both states. Same numbers; in the no-data state Input/Output/Successful/Therapists now also show their helper lines. Removed the unused `zeroRow` and DescriptionList import. |
| 5 | Plans grid | `cardGridClass(count)`: 3 columns from 768 when the count divides by 3, 2 when even, otherwise one column (applies to plans and add-ons). Comparison table label: `DataTable` has `scrollLabel` (default `admin.ui.scrollable_table`), so the scroll region already gets an accessible name from FX1; I did not pass a custom label. |
| 6 | Storage status column | LAYOUT CHANGE: the Status column is removed. A non-normal status badge (near limit / at limit) shows in the Usage cell, beside the percent text above the bar. The bar colour carries normal. Phone rows unchanged (badge when not normal). Removed unused key `admin.storage.status` from both lang files. |
| 7 | Settings notifications 500 and CSP | Needs no client fix. The 500s in the app log are `ViteManifestNotFoundException` (public/build/manifest.json missing while a build was rewriting it, logged as local.ERROR at 20:41, 20:52, 22:33, 23:02, matching 500s in the docker access log). They are document GETs, not admin API calls. SystemSettings only calls its own settings GET/PUT, and `lib/api/admin/systemSettings.ts` is unchanged. The CSP refusals are inline scripts without a nonce, in the `script-src 'self' 'nonce-..' https://challenges.cloudflare.com` policy: that is Laravel's error page (inline scripts) rendered by the failed document load. SystemSettings has no script injection. Conclusion: environmental (vite build window), re-capture after the build to confirm. Not backend work. |
| 8 | Plan details sub-44 8 to 10 | The two new controls were extra mobile "View full subscription details" buttons (66x36) in the subscriptions list (more seeded subscription rows). Fixed with `touch`. |

## Checks
- tsc: no errors in my files (remaining errors are in DropdownMenu, physio exercises, booking test, LocationFormModal).
- vitest: SystemErrors, PlanDetails, SubscriptionPlans, AiUsage, Storage, SystemActivity, SystemSettings: 7 files, 85 tests pass, no assertion changed.
- php -l on both lang files OK; i18n:export OK.
- Guard filter: still 5 failed / 3 passed, same as before my edits. None of the failures name my files (I had added 4 layout-allowlist classes, then removed them). Remaining failures are booking screens, BookingLayout, PatientProfilePage and classless_divs 9 vs ceiling 7 (not from my files).

## Relabels and removed duplicates
None. Removed key: `admin.storage.status` (column header, unused).
