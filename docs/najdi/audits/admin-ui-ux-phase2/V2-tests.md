# V2 verification: tests, lint, scope (admin UI polish, work/from-play)

## 1. tsc and oxlint
- `npx tsc --noEmit`: 4 errors, all known and not ours: lib/api/physio/exercises.ts(205,82) and (230,82), lib/booking/mobile.test.ts(2,30), pages/physio/settings/LocationFormModal.tsx(178,54). Nothing else.
- `npx oxlint resources/js/spa`: 8 errors, 140 warnings. Errors, none in admin files or files we changed:
  - components/patient/profile/withNodes.tsx:9:29 no-control-regex
  - components/patient/profile/ProfileScreen.tsx:263, :277, :291 autocomplete-valid
  - pages/physio/settings/LocationFormModal.tsx:178:54 no-unused-vars
  - components/patient/profile/FlagSelect.tsx:86:176 no-autofocus
  - shells/patient/usePatientSidebar.ts:86:5 set-state-in-effect
  - pages/physio/patients/PatientBookingModal.tsx:79:7 set-state-in-effect
- Warnings in admin files (AiUsage, Analytics, Leads) and components/common/List.tsx:70 are role/ARIA preferences, not errors.

## 2. SPA tests (`npm run test:spa`)
Test Files 4 failed / 266 passed (270). Tests 10 failed / 2155 passed (2165). None of the failing files is modified in the working tree.
- lib/i18n/messages.test.ts "refuses a group the browser does not ship": still fails (promise resolved with `{ booking: ... }`). Known, not ours.
- pages/physio/AppointmentsPage.test.tsx, 7 failures (loads the visible range, view chosen, period label, Previous/Next, 3 small-screen agenda tests). Assertions: "expected '2026-05-31T00:00:00Z' to contain '2026-06-07'", "Nothing to press", "Timed out waiting for the next week / week label", "expected [] to have a length of 7". Date and timing driven.
- pages/physio/IncomeStatementPage.test.tsx "maps a stale analytics tab value to Accounting": "Timed out waiting for the transactions" (10s).
- pages/physio/Patients.test.tsx "reads its filters from the URL...": `api.unmatched` contains an unexpected GET /physio/recent-patients (feature added in commit 53cc6b42a, test not updated).
- Re-ran the 3 physio files alone: the same 9 fail deterministically, so not load flakes.
- Diagnosis: physio pages and tests are untouched by the uncommitted diff. The three pages do import shared components that we changed (List, DataTable, Pagination, PageHeader, and others), so a shared-component effect cannot be excluded. A clean HEAD baseline could not be built (git archive without generated i18n files fails everywhere). Most likely they belong to the physio port session. Worth one check by a person: revert nothing, but see whether Patients/Appointments tests fail at the last commit.

## 3. PHP lint
`php -l` in the container: lang/en/admin.php and lang/ar/admin.php both "No syntax errors detected".

## 4. Pest (`--parallel --processes=4 --exclude-testsuite=Browser`)
No other artisan test/pest process in /proc or in the container before starting.
- Run 1: 21 failed, 35 skipped, 5843 passed (33570 assertions), 548s.
- Run 2: 21 failed, 35 skipped, 5843 passed (33570 assertions). The failure lists are identical.
- tests/Feature/I18n/*: no failures.
- TranslationSourceGuardTest: fails only on the known `kit.save` in SubjectiveInfoPage.tsx (en and ar). Not ours. The `x.k` I18nProvider failure is a vitest one and did not appear in the SPA run.

Failures (21) and attribution:
OURS (uncommitted admin work):
- DesignSystemContractGuardTest "pages and..." (kit usage): pages/admin/Admins.tsx:91 `<Button>` passes className (git blame: uncommitted), pages/admin/Therapists.tsx `<Button>` className, pages/admin/Leads.tsx:255 raw `<button>` (uncommitted), pages/shared/NotificationsPageAdminRow.tsx raw `<button>` (untracked new file). Others in the same list: pages/shared/exercises/ExercisesPage.tsx (modified file, `<Button>` className), shells/BookingLayout.tsx raw button (not ours).
- DesignSystemContractGuardTest "pages only..." (page-only class tokens): about 122 entries in pages/admin (Dashboard 24, Leads 17, SystemErrors 12, TherapistDetails 8, SystemActivity 6, SystemSettings 6, Analytics 5, Therapists 5, Admins 4, AiUsage 4, Billing 4, others 1-2 each) plus about 78 in pages/shared and 3 in pages/physio. Admin and shared entries are from the modified files, so ours or partly ours. Booking entries (437) are not ours.
- PageMarkupRatchetTest: classless_divs 10 vs ceiling 7, variant_ternaries 9 vs ceiling 7. Includes 1 in pages/shared and 25 booking markers; attribution mixed, needs a per-file check of which pages raised the counts.
- UiDebtGuardTest: page_prefixes 130. Mostly booking tlb-* prefixes (126 in the "pages do not..." test), so mostly not ours.
NOT OURS / PRE-EXISTING:
- DesignSystemTokenGuardTest and DataDisplayPrimitiveGuardTest: `[color-mix(` in components/common/DataTable.tsx. The line exists at HEAD; our diff only added `whitespace-nowrap` to it. Pre-existing, though it sits in a file we modified.
- ComponentKitGuardTest: components/common/Button.tsx and Ltr.tsx accept className (neither is modified by us).
- DesignSystemContractGuardTest "pages do not use tlb-*" (126, all pages/booking) and "pages size icons" (25 booking, 1 shared).
- TranslationSourceGuardTest: kit.save (known).
- ErrorPagesBuildTest x5: public/build/errors/404.html missing. A build (V1a's vite build) was running or had not produced it; not ours.
- PhysioSettingsTest (Mockery final class FeatureAccessService), PhysioAssignedTemplatesTest (Array to string in SurveyJsTemplateMapper.php:620), PhysioSessionExercisesTest x2 (ExerciseFactory not found), LoginSpaTest maintenanceNotice null, BookingOtpDeliveryTest retry: backend, unrelated to admin lang or admin pages.

## 5. Scope
`git diff --stat`: 82 files changed, 2885 insertions, 1495 deletions.
Outside resources/js/, lang/en/admin.php, lang/ar/admin.php, docs/najdi/: none (no changed or untracked files).
Under pages/physio/**, shells/physio/**, lang-parts, lang/*/portal.php: none changed.
Untracked: docs/najdi/audits/admin-ui-ux-phase2-continue-prompt.md, docs/najdi/audits/admin-ui-ux-phase2/, resources/js/spa/lib/admin/nav.ts, nav.test.ts, resources/js/spa/pages/shared/NotificationsPageAdminRow.tsx.
Shared surface changed (13 files):
- components/common: CollapsibleCard.tsx, DataTable.tsx, IconButton.tsx, List.tsx, List.test.tsx, Pagination.tsx, StatCard.tsx, admin/AdminStatCard.tsx, layout/PageHeader.tsx, modal/ConfirmModal.tsx, modal/FormModal.tsx
- shells/shared/SidebarNavGroups.tsx
- styles/admin.css
Also changed outside pages/admin: pages/shared/templates/TemplatesPage.tsx and .test.tsx, pages/shared/exercises/ExercisesPage.tsx.
