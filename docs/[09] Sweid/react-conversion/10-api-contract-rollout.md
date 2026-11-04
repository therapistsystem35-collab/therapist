# API contract rollout

The admin subscription plans area is the reference for how Laravel answers and React calls the API:

- **PHP:** each endpoint answers through a Resource in `app/Http/Resources/<Panel>/<Area>/`. Labels come from a domain `Presenters/` class. Write answers use `MutationResultResource`.
- **TypeScript:** `resources/js/spa/lib/api/<panel>/<area>.ts` holds the response types, the `useQuery` hooks and the writes (`useApiMutation`). Every key of the area starts with one root key in `queryKeys.ts`, and every write invalidates that root.
- **Pages** import hooks and types only. They don't call `api.*`, build URLs or map 422 errors.
- **JSON field names don't change.** Each migrated endpoint gets an `assertJsonStructure` test in its `tests/Feature/Api` file.

Each item below is its own chat and PR. They are ordered by bug risk and API calls per file:

1. `admin/TherapistDetails` (15 calls) with `Therapists` and `TherapistCreateModal`
2. `physio/AppointmentsPage` (12) with `patients/AppointmentsChainPage`
3. `physio/patients/PatientProfilePage` (12) with `SleepPatternCard` and `BookingStrikesCard`
4. Physio case: `CaseDetailPage`, `CaseDocumentsPage`, `CaseBriefExtras`, `caseSuggestions`, `SubjectiveInfoPage`, `MedicalHistoryPage`
5. Exercises, admin and physio together: `Exercises`, `ExerciseDetails`, `ExerciseLibraryImport`
6. Admin blog: `BlogCategories`, `BlogPostForm`, `BlogPosts`
7. Admin money: `Billing`, `WhishPay`, `CompanyExpenses`
8. Physio settings tabs and `LocationsPanel`
9. Admin operations: `Admins`, `Patients`, `PatientDetail`, `Leads`, `ContactSubmissions`, `BroadcastModal`, `CaseBriefLimits`, `SystemSettings`, `SystemErrors`, `SystemActivity`, `Seeds`, `Storage`, `AiUsage`, `Dashboard`, `Analytics`
10. Physio remaining: `Patients`, `Subscription`, `IncomeStatementPage`, `AnalysisPage`, `Templates`, `TemplateEditorPage`, `TemplateResponsesPanel`, `DashboardPage`, `Settings`
11. Patient portal: `BookAppointmentPage`, `CaseDetailPage`, `ProfilePage`, `HomePage`, `TherapistDetailPage`
12. `shared/NotificationsPage`

Known issue found during the pilot: `SubscriptionPlanPricing::formatStorage(2048)` returns `2.0 GB`, because `2048 / 1024` is the int `2` and `2 === floor(2)` compares an int with a float. The public pricing pages use it too, so fixing it changes rendered output.
