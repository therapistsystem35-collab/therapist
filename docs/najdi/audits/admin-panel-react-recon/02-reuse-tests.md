## 14. What already exists in the React SPA and is reused as is

The admin pages on the branch already use the shared kit. There is no second pattern to introduce.

| Need | Existing part (resources/js/spa/…) |
|---|---|
| Shell | `shells/shared/AppShell.tsx`, `ShellFrame.tsx`, `SidebarNavGroups.tsx`, `SidebarBrandHeader.tsx`, `SidebarAccountFooter.tsx`, `AccountMenu.tsx`, `MobileNav.tsx`, `PageBreadcrumb.tsx`, `NavBadges.tsx`, `PanelPageSearch.tsx` (built, not used by admin), `ThemeSelector.tsx` |
| Page layout | `components/common/layout/DetailHeader.tsx`, `EntityHeader.tsx`, `Toolbar.tsx`, `ToolbarHeader.tsx`, `FormSection.tsx`, `StickySaveBar.tsx` |
| Tables | `components/common/Table.tsx`, `TableFrame.tsx`, `loading/TableOverlay.tsx`, `Pagination.tsx`, `ui/table.tsx` |
| Filters / dates | `FilterBar.tsx`, `FilterSelect.tsx`, `FilterPill.tsx`, `FilterMenuButton.tsx`, `SearchableSelect.tsx`, `Combobox.tsx`, `DateRangeFilter.tsx`, `PeriodPicker.tsx`, `ui/calendar.tsx` (react-day-picker 10) |
| Modals | `ui/dialog.tsx`, `ui/alert-dialog.tsx`, `ui/sheet.tsx`, `common/Drawer.tsx`, `modal/ConfirmModal.tsx`, `modal/SettingsSaveConfirmModal.tsx`, `ModalCloseButton.tsx` |
| Toasts | `common/Toaster.tsx` (sonner 2) |
| Charts | `common/ChartCard.tsx`, `canvas/charts/ChartJs.tsx` (chart.js 4.4.1), `StatCard.tsx`, `SummaryStrip.tsx`, `styles/chart-palette.css` |
| Files | `FileField.tsx`, `FileList.tsx`, `loading/UploadProgress.tsx` |
| Status | `Badge.tsx`, `StatusDot.tsx`, `StatePill.tsx`, `ui/badge.tsx` |
| States | `ui/empty.tsx`, `ErrorState.tsx`, `QueryBoundary.tsx`, `loading/ContentLoader.tsx`, `PageSkeleton.tsx`, `ui/skeleton.tsx` |
| Icons | lucide-react 1.67 through `components/common/icons` (`resolveIcon` maps heroicon names) |
| Data | @tanstack/react-query 5, react-router-dom 7, zod 4 |
| Tokens | `styles/tokens.css`, `palette.css`, `panel-theme.css` (colored/white/dark for physio and admin), `admin.css`, `dark-theme.css`, `chart-palette.css` |

PhysioShell uses `header="full"` (search, breadcrumb, locale toggle, theme selector, daily briefing). AdminShell uses `header="none"`.

## 15. Tests

### Branch (already on work/from-play)

| Area | Files |
|---|---|
| Admin API (Pest) | 21: `tests/Feature/Api/Admin{Analytics,AiUsageAndBriefLimits,BlogCategories,BlogPosts,Broadcast,CompanyExpensesAndAnalytics,ContactSubmissions,Dashboard,Exercises,Leads,Patients,PlanDetailsAndBilling,Seeds,Storage,SystemActivity,SystemErrors,SystemSettings,TemplatesAndPlans,Therapists,Users,WhishPay}Test.php` |
| Exports | `tests/Feature/Exports/AdminExportDownloadTest.php`, `AdminExportQueueTest.php` |
| Auth | `tests/Feature/Auth/AdminResetUserPasswordSessionRevocationTest.php`, `AdminDeactivateAccountSessionRevocationTest.php` |
| Analytics domain | `tests/Feature/Domains/Analytics/AdminAnalytics{Capture,Snapshot}Test.php`, `tests/Unit/Domains/Analytics/Admin/*` |
| Shell / SPA | `tests/Feature/Api/SpaBedrockTest.php`, `SpaShellTest.php`, `tests/Feature/Ui/SpaDocumentTest.php`, `PageStylesInHeadTest.php`, `tests/Feature/Notifications/SidebarUnreadNotificationBadgeTest.php`, `tests/Unit/Architecture/DesignSystemTokenGuardTest.php` |
| i18n | `tests/Feature/I18n/I18nExportCommandTest.php` (en/ar key parity) |
| Vitest pages | 31 `resources/js/spa/pages/admin/*.test.ts(x)` + `shells/AdminShell.test.tsx` + `lib/api/admin/{therapists,subscriptionPlans}.test.ts` |
| Browser | none on this branch (main has `tests/Browser/Admin/OpsSmokeTest.php`, `PeopleLibrarySmokeTest.php`) |

### Main Filament admin tests (56 in `tests/Feature/Filament/Admin/`)

All of them assert on Livewire components or Blade output, so none can run on this branch. Coverage on the branch:

- **No equivalent**: `WhatsAppMessagesPageTest` (page missing), `TemplatesPageTest` and `TemplatesBuilderTest` (no `Templates.test.tsx`; API test only), `AdminExercisesPageTest` and `AdminExerciseDetailsPageTest` (no `Exercises`/`ExerciseDetails` page test; API test only), `LoadingAssetsTest` (Filament only), `Shared/PanelPageSearchTest` (search not used in admin), both Browser smoke tests.
- **Not matched by name, needs a case-level check**: NotificationDetailModal, TherapistPatientIdentityPermission, TherapistDetailsExport, TherapistValidityDaysTable, AdminPatientHardDelete, AdminPatientSearchRateLimit, AdminLegacyChoiceEdit, AdminPatientIdentityAudit, TherapistDetailsStorage, BlogResourcesAccess, TherapistExceptionHandling.
- **Equivalent by screen**: the rest map to a branch page test and/or an `Api/Admin*Test.php`. Case-by-case parity was not checked.
