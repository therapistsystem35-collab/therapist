# F3: architecture guard fixes

## Result
| Guard | Before | After |
|---|---|---|
| DesignSystemContractGuardTest "pages and shells use the design system controls" | admin/shared entries: Admins, Therapists, Leads, NotificationsPageAdminRow, ExercisesPage | 0 in admin/shared (only not-ours BookingLayout etc. remain) |
| "pages only use layout allowlist classNames" (admin + shared) | 201 entries (about 182 not at HEAD) | 19, identical to HEAD (TherapistDetails 8, QuotaPanel 4, HeaderFacts 3, ActivityPanel 1, TemplatesPage 3 `contents`/`@container`) |
| PageMarkupRatchetTest classless_divs | 10 (ceiling 7) | 10 (see below) |
| PageMarkupRatchetTest variant_ternaries | 9 (ceiling 7) | 7 (passes) |
| Pest guard filter (6 classes) | 9 failed, 19 passed | 9 failed, 19 passed (same tests, ours removed from them) |

The 9 still-failing tests all fail on not-ours content: Button/Ltr className, DataTable color-mix, booking tlb-* prefixes, BookingLayout raw button, shadcn token names, UiDebt page_prefixes (130, booking), icon sizing in booking, and classless_divs.

classless_divs: HEAD already had 9 (physio Subscription x3, ExerciseDetailsModal, RemindersPreview, CategoriesTab, patient CaseDetailPage x3) against a ceiling of 7. We removed our one (SystemErrors). The extra one is pages/physio/RemindersPage.tsx:148, owned by another session. No ceiling was changed.

## New opt-in props and components (defaults unchanged)
- Button `hitArea="sm"|"md"` (the 44px pseudo-element hit area). Used by Admins, Therapists, ExercisesPage instead of className.
- Text: size `inherit`, `as="code"`, props `tabular`, `block`, `spaced`, `breakAll`.
- layout.tsx: Grid `columns="stepped"` and `gap="3"`; Cluster `wide` and `label`; new Inline, Clipped, Numeric, OrderedSection.
- StatCard / AdminStatCard `pressed` (filter toggle: ring, aria-pressed). Leads' pipeline cards use it instead of a raw button.
- DescriptionList `inline` and `columns="fit"`; new DescriptionGroup (ProfilePanel).
- DateRangeFilter `label`; AdminSwitch `help`; FileList `removeLabel` (IconButton remove); MeterValue (in Meter.tsx); PulseDot (in StatusDot.tsx); NoImageTile (in ExerciseCoverPlaceholder.tsx).
- New files in components/common: Disclosure, CodeBlock, ActivityFeed, LinkedCard (+ LinkedCardActionSpace), AdminNotificationRow (moved from pages/shared/NotificationsPageAdminRow.tsx, import updated in NotificationsPage.tsx).

## Files changed (by me)
components/common: Button, Text, StatCard, DescriptionList, Meter, DateRangeFilter, FileList, StatusDot, ExerciseCoverPlaceholder, admin/AdminStatCard, admin/AdminControls, layout/layout, plus new Disclosure, CodeBlock, ActivityFeed, LinkedCard, AdminNotificationRow.
pages/admin: Admins, Therapists, Leads, Dashboard, Analytics, AiUsage, Billing, BlogCategories, CompanyExpenses, ExerciseLibraryImport, PlanDetails, SubscriptionPlans, WhishPay, SystemActivity, SystemErrors, SystemSettings, PatientDetail, therapistDetails/ProfilePanel.
pages/shared: NotificationsPage (import only), exercises/ExercisesPage, exercises/ExerciseAttachments, exercises/ExerciseDetailsPage, templates/TemplatesPage.
variant ternaries hoisted into named consts (Therapists, PatientDetail, ExerciseDetailsPage).

Not touched: WhatsAppMessages.tsx, pages/physio/**, lib/dates/format.ts.

Small markup notes: SystemSettings form dropped `className="contents"` (parent is a plain section, no layout change); max-md:hidden became `hidden md:block`; Leads wrapper ring now lives inside StatCard.

## Tests
- `npx tsc --noEmit`: 4 errors, all the known ones.
- vitest (admin, shared, components): 139 files, 923 tests, all pass.
- Guard filter: see table.
