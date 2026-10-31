# Phase 1 — Frontend inventory checklist (React conversion)

**Date:** 2026-10-31  
**Source:** live codebase scan (`app/Filament/**`, panel providers, `routes/web.php`, policies).  
**Companion:** [3-conversion-steps-outline.md](./3-conversion-steps-outline.md) Phase 1.

### Legend

| Column | Meaning |
|--------|---------|
| **R/W** | `R` read-heavy · `W` writes (modals/Actions) · `R+W` both |
| **EncId** | Public IDs via `EncryptedId` (or noted exception) |
| **Policy** | Primary Gate/policy authorize target(s) |
| **API** | `none` = Livewire/Filament only · `partial` = some JSON/export already · `exists` = usable JSON for that surface |
| **Batch** | React batch from outline A–J (sub-batches as `F1`…) |

**Global facts**
- **No `routes/api.php` today.** Almost all UI I/O is Livewire; thin JSON exists only for exercise library + exports + a few public beacons.
- Panels: Admin `/admin-dashboard` · Physio `/physio-dashboard` · Patient `/patient-dashboard` · Public Filament panel `/home` has **0 pages** (marketing is Blade controllers).
- Registration: Admin/Physio/Patient = `discoverPages`; Admin also `discoverResources` (Blog only).
- Auth is **shared Fortify** `/login` (not per-panel Filament login).

---

## 0. Shared chrome (all authenticated panels)

| Surface | Where today | R/W | EncId | Policy | API | Batch | Notes |
|---------|-------------|-----|-------|--------|-----|-------|-------|
| Login / logout / 2FA / verify email | Fortify + `resources/views/auth/*` + `app/Core/Auth` | R+W | — | role middleware | **none** (form posts) | **A** | Need SPA session + CSRF/Sanctum |
| Password recovery OTP | `PasswordRecoveryController` + auth views | R+W | token | — | **none** | **A** | Keep as web or expose JSON |
| Account activation | `/activate/{token}` | R+W | token | `AccountActivationTokenPolicy` | **none** | **A** | |
| Panel shell / nav / laralcn | PanelProviders + laralcn blades | R | — | panel middleware | **none** | **A** | React layout per role |
| CSS gate / page loader | shared loading components | R | — | — | — | **A** | Recreate in React |
| Notifications inbox | `*/Pages/Notifications` + `BaseNotificationsPage` | R+W | — | `NotificationPolicy` | **none** (+ Echo) | **D** | Admin also broadcast |
| Notification badge | `App\Livewire\NotificationBadge` | R | — | inbox | **none** (+ Echo) | **D** / shell | |
| Contact submission badge | `ContactSubmissionBadge` (Admin sidebar) | R | — | `ContactSubmissionPolicy` | **none** | **D** / Admin | |
| Export auto-download | `ExportAutoDownload` + Echo `export_ready` | R | export id | export policies | **partial** (download GETs) | **H** | |
| Theme selector | `PhysioThemeSelector` / `PatientThemeSelector` | W | — | user/profile | **none** | **D** | |
| Realtime Echo/Reverb | `filament-realtime.js` + channels | R | — | channel auth | broadcasting/auth | **A**/shell | |
| Uploads (Livewire temp) | many pages `WithFileUploads` | W | — | per model | **none** | per feature | Max 20 MB; need multipart API |
| Chart.js | Analysis, Income, Admin Analytics, AI Usage, pain charts | R | — | per page | **none** (Livewire series) | **H** / **F** | |
| FullCalendar | Physio Appointments | R+W | — | `AppointmentPolicy` | **none** (`$wire.getCalendarEvents`) | **E** | |
| SurveyJS | Admin Templates + Physio EditTemplate + fill modals | R+W | template EncId | `TemplatePolicy` | **none** | **G** | |

### Existing non-Livewire JSON / download surface (reuse or wrap)

| Path | Use | Batch |
|------|-----|-------|
| `GET /physio-api/exercises` · `…/session-usage` | Exercise library grid (Physio) | Exercise batches |
| `GET /admin-api/exercises` · `…/session-usage` | Exercise library grid (Admin) | Exercise batches |
| `POST /physio-dashboard/exports/*` + download | PDF/XLSX queue exports | **H** |
| `POST /admin-dashboard/exports/*` + download | Admin exports | **H** |
| `GET /patient-dashboard/exports/*` + view PDF | Patient reports | **I** |
| `GET /csrf-token` | Public/auth CSRF | **A** |
| `POST /waiting-list` | Public waitlist (JSON if XHR) | **J** |
| Webhooks Twilio / Whish | Keep server-side | — (not React UI) |

---

## 1. Auth + role home (Batch A) — not Filament pages, but first React work

| Item | Route / class | R/W | EncId | Policy / gate | API | Actions / services (key) | Batch |
|------|---------------|-----|-------|---------------|-----|--------------------------|-------|
| Login | `/login` Fortify | W | — | Turnstile + role redirect | **needs** | `LoginRequest`, Core Auth services | **A** |
| 2FA challenge | Fortify 2FA routes | W | — | — | **needs** | Fortify 2FA | **A** |
| Verify email | Fortify | R+W | — | — | **needs** | — | **A** |
| Forgot / OTP / reset | custom + Fortify reset POST | W | token | — | **needs** | Password recovery Actions/Services | **A** |
| Activate account | `/activate/{token}` | W | token | activation policy | **needs** | portal activation | **A** |
| Admin home | `Admin\Pages\Dashboard` → `/admin-dashboard` | R | — | admin middleware | **needs** | dashboard services (page-local) | **A** |
| Physio home | `Physio\Pages\Dashboard` | R | — | `PatientPolicy` viewAny (+ subscription) | **needs** | `GetTherapistAppointmentStatsAction` | **A** |
| Patient home | `Patient\Pages\Reports` (nav **Home**) | R+W | case EncId for links | patient + `updateReportsAccess` | **needs** | portal report services | **A** then deepen **I** |

---

## 2. Admin panel (`/admin-dashboard`)

### 2.1 Custom Pages

| Page | Class | Slug | R/W | EncId | Policy (primary) | API | Key Actions / islands | Batch |
|------|-------|------|-----|-------|------------------|-----|----------------------|-------|
| Dashboard | `Admin\Pages\Dashboard` | `/` | R | — | admin | **needs** | — | **A** |
| Analytics | `Admin\Pages\Analytics` | `analytics` | R | — | analytics reads | **needs** | Chart series via page; User query in page | **H** |
| Therapists | `Admin\Pages\Therapist\Therapists` | `therapists` | R+W | list ids | `TherapistProfilePolicy` | **partial** `GET+POST /api/admin/therapists` | Create via `CreateTherapistAction` (React modal); update/delete still Filament | **B** ✅ → **C** ✅ create |
| Therapist details | `…\Therapist\TherapistDetails` | `therapist-details?therapist_id=` | R+W | **Laravel encrypt()** (not EncryptedId) | profile + subscription + quota | **needs** | Tabs: Profile (`UpdateTherapistAction`, `ResendTherapistActivationAction`), Subscription (`AssignPlan…`, `GrantReferralGift…`), Quota tables, Activity; `RequestTherapistExportAction` | **C** then detail sub-batch |
| Patients | `Admin\Pages\Patients` | `patients` | R+W | EncryptedId | `PatientPolicy` | **partial** `GET+POST /api/admin/patients` | `AdminCreatePatientAction` (React create); unlink/link-existing still Filament | **B** ✅ → **C** ✅ create |
| Patient detail | `Admin\Pages\PatientDetail` | `patient-detail?patient=` | R+W | EncryptedId | `PatientPolicy` | **needs** | `UpdateGuardianContactAction`, `RemoveGuardianRelationshipAction` | **C** |
| Admins | `Admin\Pages\Admins` | `admins` | R+W | — | `UserPolicy` | **needs** | `CreateAdminUserAction`, `UpdateAdminUserAction` | **C** |
| Exercises | `Admin\Pages\Exercises` | `exercises` | R+W | exercise id | `ExercisePolicy` | **partial** (`/admin-api/exercises`) | `ListExerciseLibraryAction`, `CreateExerciseAction`, `UpdateExerciseAction` | catalog after **B** |
| Exercise details | `Admin\Pages\ExerciseDetails` | `exercise-details?exercise_id=` | R+W | query id | `ExercisePolicy` | **partial** (session-usage JSON) | `Update/DeleteExercise*`, upload/delete docs | with exercises |
| Library import | `Admin\Pages\ExerciseLibraryImport` | `exercise-library-import` | W | — | `ExercisePolicy` + admin | **needs** | `ImportExerciseLibraryAction`, `WipeExercisesAction`, `Backfill…`, `DeleteExerciseAction` | late Admin |
| Templates | `Admin\Pages\Templates` | `templates` | R+W | — | `TemplatePolicy` | **needs** | SurveyJS designer; create/update authorize | **G** |
| Subscription Plans | `Admin\Pages\SubscriptionPlans` | `subscription-plans` | R+W | — | `SubscriptionPlanPolicy`, addon | **needs** | plan CRUD authorize; `UpdateAddonCatalogAction` | Admin plans |
| Plan details | `Admin\Pages\PlanDetails` | `plan-details?plan_id=` | R+W | plan_id | `SubscriptionPlanPolicy` | **needs** | plan edit | with plans |
| View mode | `Admin\Pages\SubscriptionPlansViewMode` | `subscription-plans/view-mode` | R | — | plans | **needs** | preview | with plans |
| Billing | `Admin\Pages\Billing` | `billing` | R+W | — | `PaymentPolicy` | **needs** | `AdminPaymentsTable` → `UpdatePaymentAmountAction` | Admin finance |
| Company Expenses | `Admin\Pages\CompanyExpenses` | `company-expenses` | R+W | — | expense policies | **needs** | Create/Update/Delete CompanyExpense + Category Actions | Admin finance |
| Whish Pay | `Admin\Pages\WhishPay` | `whish-pay` | R+W | — | payments / settings | **needs** | Whish config/ops UI | Admin finance |
| Leads | `Admin\Pages\Leads` | `leads` | R+W | — | `TherapistLeadPolicy` | **needs** | `CreateTherapistLeadAction`, `UpdateTherapistLeadAction` | Admin intake |
| Contact Submissions | `Admin\Pages\ContactSubmissions` | `contact-submissions` | R+W | — | `ContactSubmissionPolicy` | **needs** (+ export POST) | mark viewed / manage; badge | **D**/Admin |
| Storage | `Admin\Pages\Storage\StoragePage` | `storage` | R | — | `FileUsagePolicy` | **needs** | storage metrics | late Admin |
| AI Usage | `Admin\Pages\AiUsage` | `ai-usage` | R | — | AI models / admin | **needs** | charts | **H** |
| AI Brief Limits | `Admin\Pages\CaseBriefLimits` | `ai-brief-limits` | R+W | — | `CaseAgentBriefLimitPolicy` | **needs** | limits CRUD | Admin AI |
| Settings | `Admin\Pages\SystemSettings` | `settings` | R+W | — | `AdminSettingPolicy` + Gates | **needs** | `UpdateAdminProfileAction`; backup Gate `downloadDatabaseBackup` | **D** |
| System Activity | `Admin\Pages\SystemActivity` | `system-activity` | R | — | `AuditLogPolicy` | **needs** | audit list | late Admin |
| System Errors | `Admin\Pages\SystemErrors` | `system-errors` | R | — | `SystemErrorPolicy` | **needs** | errors list | late Admin |
| Seeds | `Admin\Pages\Seeds` | `seeds` | W | — | Gate `runCatalogSeeder` | **needs** | seeder UI | late Admin |
| Notifications | `Admin\Pages\Notifications` | `notifications` | R+W | — | `NotificationPolicy` | **needs** | inbox + `BroadcastNotificationAction` | **D** |

### 2.2 Admin Livewire islands (page-bound)

| Island | Used on | R/W | Batch |
|--------|---------|-----|-------|
| `AdminTherapistCreateModal` | Therapists | W | **C** |
| `AdminTherapistProfileTab` | Therapist details | R+W | therapist detail |
| `AdminTherapistSubscriptionTab` | Therapist details | R+W | therapist detail |
| `AdminTherapistQuotaLimitsTab` + `TherapistQuotaLimitsTable` / `TherapistValidityDaysTable` | Therapist details | R+W | therapist detail |
| `AdminTherapistActivityTab` | Therapist details | R | therapist detail |
| `TherapistSubscriptionHistoryTable` | Subscription tab | R | therapist detail |
| `AdminPatientModal` | Patients | W | **C** |
| `AdminPaymentsTable` | Billing | R+W | Admin finance |

### 2.3 Filament Resources leftover (Blog)

| Page | Class | R/W | Policy | API | Actions | Batch |
|------|-------|-----|--------|-----|---------|-------|
| List/Create/Edit Blog Posts | `BlogPostResource\Pages\*` | R+W | `BlogPostPolicy` (**not Gate::policy registered**) | **needs** | `Create/Update/Publish/Unpublish/DeleteBlogPostAction` | **J** / Admin content |
| List/Create/Edit Categories | `BlogCategoryResource\Pages\*` | R+W | `BlogCategoryPolicy` (unregistered) | **needs** | Create/Update/Delete category Actions | **J** / Admin content |

---

## 3. Physio panel (`/physio-dashboard`)

### 3.1 Top-level pages

| Page | Class | Slug | R/W | EncId | Policy | API | Key Actions / islands | Batch |
|------|-------|------|-----|-------|--------|-----|----------------------|-------|
| Dashboard | `Physio\Pages\Dashboard` | `/` | R | — | `PatientPolicy` viewAny | **needs** | `GetTherapistAppointmentStatsAction` | **A** |
| Appointments | `Physio\Pages\Appointments` | `appointments` | R+W | — | `AppointmentPolicy` | **needs** | calendar Livewire fetch; stats Action; `AppointmentBookingModal` → `CreateAppointmentAction`, `ResolveAppointmentPatientSelectionAction` | **E** |
| Patients list | `Physio\Pages\PatientsList` | `patients` | R+W | EncryptedId | `PatientPolicy` | **partial** `GET+POST /api/physio/patients` | `CreatePatientAction` (React create); pin/link-existing still Filament | **B** ✅ → **C** ✅ create |
| Exercises | `Physio\Pages\Exercises` | `exercises` | R+W | — | `ExercisePolicy` | **partial** `/physio-api/exercises` | list/pin/visibility Actions; create form concerns | after **B** |
| Exercise details | `Physio\Pages\ExerciseDetails` | `exercises/details?exercise=` | R+W | query | `ExercisePolicy` | **partial** | update/delete + doc upload/delete Actions | with exercises |
| Templates list | `Physio\Pages\TemplatesList` | `templates` | R | EncId links | `TemplatePolicy` | **needs** | list/navigate | **G** |
| Edit / create template | `Physio\Templates\EditTemplate` | `templates/create` (+ query id) | R+W | `template_id` EncId | `TemplatePolicy` | **needs** | SurveyJS designer Concerns | **G** |
| Analytics | `Physio\Pages\Analysis` | `analysis` | R (+book) | — | `PatientPolicy` viewAny | **needs** (+ export POSTs) | chart Livewire loaders; can open `AppointmentBookingModal` | **H** |
| My Income | `Physio\Pages\Finance\IncomeStatement` | `income-statement` | R+W | — | `TransactionPolicy` viewStatement | **needs** (+ export) | `IncomeStatementTransactionsTable`; `UpdateTherapistCurrencyAction` | **H** |
| Subscription | `Physio\Pages\Subscription` | `subscription` | R | — | `SubscriptionPolicy` | **needs** | `SubscriptionHistoryTable` | **D** |
| Settings | `Physio\Pages\Settings` | `settings?section=` | R+W | — | profile / locations / … | **needs** | tab islands (below) | **D** |
| Notifications | `Physio\Pages\Notifications` | `notifications` | R+W | — | `NotificationPolicy` | **needs** | inbox | **D** |

### 3.2 Physio settings tab islands

| Island | R/W | Key Actions | Batch |
|--------|-----|-------------|-------|
| `PhysioSettingsProfileTab` | R+W | `UpdateAuthenticatedUserProfileAction`, timezone/currency, `RevokeDeviceSessionAction`, `RearmTherapistUpcomingRemindersAction` | **D** |
| `PhysioSettingsSecurityTab` | R+W | password / 2FA (Fortify-ish) | **D** |
| `PhysioSettingsRemindersTab` | R+W | reminder display/settings/timing Actions | **D** |
| `PhysioSettingsLocationsTab` | R+W | `TherapistLocationPolicy` | **D** |
| `PhysioSettingsExerciseLibraryTab` | W | `SetDefaultLibraryModeAction` | **D** |
| `PhysioSettingsCategoriesTab` | R+W | finance categories | **D** |

### 3.3 Physio patient-record pages (query EncryptedIds; **no nav**)

| Page | Class | Slug | R/W | EncId | Policy | API | Key Actions / islands | Batch |
|------|-------|------|-----|-------|--------|-----|----------------------|-------|
| Patient profile | `…\PatientProfile` | `patients/profile` | R+W | `patient_id` | `PatientPolicy` | **needs** | reminders Action; unlink; `PatientGlobalDocumentsModal` (upload/delete patient+injury docs) | **F0** profile |
| Cases list hub | `…\PatientCases` | `patients/cases` | R+W | `patient_id` | patient + injury | **needs** | `CreateCaseAction` | **F1** |
| Case detail | `…\PatientCaseDetail` | `patients/case` | R+W | patient + case (+ session) | `InjuryPolicy`, `WorkoutSessionPolicy` | **needs** | `SavePainMapAction`, `DeleteCaseAction`; islands: `CaseSessionPanel`, `PatientCaseFieldModals`, `CaseAgentBriefSheet` | **F2–F5** |
| Session detail | `…\PatientSessionDetail` | `patients/session` | R | session EncId | session | **needs** | redirects into case+session | **F2** |
| Case documents | `…\PatientCaseDocuments` | `patients/case-documents` | R+W | case | injury docs | **needs** | upload/delete injury docs | **F3** |
| Medical history | `…\PatientMedicalHistory` | `patients/medical-history` | R+W | patient | `PatientPolicy` | **needs** | section islands → MedicalHistory / Surgical / Rehab / Medication **Services** | **G** |
| Subjective info | `…\PatientSubjectiveInfo` | `patients/subjective-info` | R+W | patient (+ case) | patient | **needs** | overview/clinical islands; portal identity Action; booking modal | **G** |
| Appointments chain | `…\PatientAppointmentsChain` | `patients/appointments` | R | patient | appointments | **needs** | patient-scoped appt history | **E** / **F** |

### 3.4 Case / session Livewire islands (Batch F sub-slices)

| Island | R/W | Domain touchpoints | Sub-batch |
|--------|-----|--------------------|-----------|
| `PatientCaseFieldModals` | W | `UpdateCaseReferralBackgroundAction`, `UpdatePatientProfileDetailsAction` | **F2** |
| `CaseAgentBriefSheet` | R+W | CaseAgentBrief policies / AI | **F2** |
| `CaseSessionPanel` | R+W | Session + Transaction services | **F2** hub |
| `SessionTreatmentSection` | R+W | SessionService / InjuryService | **F3** notes/treatment |
| `SessionAssignedTemplates` | R+W | FormEntryService, TemplateService; SurveyJS fill | **F4** / **G** |
| `SessionExerciseLogModal` | R+W | SessionExerciseService; `AssertExerciseAssignableAction`; export program | **F5** |
| `SessionPaymentModal` | W | `RecordSessionPaymentAction` | **F4** payments |
| Medical history sections (4) | R+W | history services | **G** |
| `SubjectiveOverviewSection` / `SubjectiveClinicalIntakeSection` | R+W | profile + portal identity Actions | **G** |
| `PatientGlobalDocumentsModal` | R+W | patient/injury document Actions | **F0**/docs |
| `AppointmentBookingModal` | W | `CreateAppointmentAction` (+ resolve patient) | **E** |
| `IncomeStatementTransactionsTable` | R+W | transactions | **H** |
| `SubscriptionHistoryTable` | R | subscriptions | **D** |

### 3.5 Physio panel-shell mounts (not page-bound)

| Component | Role | Batch |
|-----------|------|-------|
| `PhysioDailyBriefing` | daily briefing UI | **A**/shell |
| `PhysioExpiryNoticeModal` | subscription expiry | **A**/shell |
| `PhysioReferralGiftModal` | referral gift | shell |
| `CaseAgentBriefUsageMeter` | AI quota meter | **F**/shell |
| `PhysioThemeSelector` | theme | **D** |
| `ExportAutoDownload` / `NotificationBadge` | shared | **H** / **D** |

---

## 4. Patient panel (`/patient-dashboard`)

| Page | Class | Slug | R/W | EncId | Policy | API | Key Actions | Batch |
|------|-------|------|-----|-------|--------|-----|-------------|-------|
| Home (Reports) | `Patient\Pages\Reports` | `/` | R+W | links EncId | patient + reports access | **partial** (PDF view/export GETs) | report preferences authorize | **A** then **I** |
| Profile | `Patient\Pages\Profile` | `profile` | R+W | — | `PatientPolicy`, `updatePassword` | **needs** | `UpdateSharedPatientIdentityAction`, `TransferGuardianPortalAccessAction`, `SetPatientAppointmentRemindersAction` | **I** |
| Case detail | `Patient\Pages\CaseDetail` | `case/{encryptedInjuryId}` | R | route EncId | `InjuryPolicy` | **partial** (PDF) | read services | **I** |
| Therapist detail | `Patient\Pages\TherapistDetail` | `therapist/{encryptedPatientId}` | R | route EncId | patient/therapist view | **needs** | read | **I** |
| Notifications | `Patient\Pages\Notifications` | `notifications` | R+W | — | `NotificationPolicy` | **needs** | inbox | **D** / **I** |

Island: `PatientThemeSelector` on Profile — Batch **D**/**I**.

---

## 5. Public site (not Filament pages) — Batch J

| Route | Controller / view | R/W | API | Batch |
|-------|-------------------|-----|-----|-------|
| `/{locale}/home` | `HomeController` | R | **none** (Blade) | **J** optional |
| `/{locale}/about`, `policies` | Route::view | R | — | **J** |
| `/{locale}/contact` | `ContactController` | R+W | **none** | **J** |
| Blog index/category/article/feed/sitemap | `BlogController` / SEO | R | **none** | **J** (or keep Blade) |
| Blog media / preview | media + signed preview | R | — | with blog |
| Waitlist | `POST /waiting-list` | W | **partial** JSON | **J** |
| Exercise share `/e/{token}` | `ExerciseShareController` | R | **none** | can stay Blade |
| Whish / Twilio webhooks | server | — | keep | — |

**Public Filament panel:** `PublicPanelProvider` → `pages([])` — nothing to migrate.

---

## 6. Policies to wire on every new API (checklist)

Registered `Gate::policy` (must authorize in controllers, same as Pages today):

`SubscriptionPlan`, `Subscription`, `Payment`, `AddonCatalog`, `AdminSetting`, `AuditLog`, `SystemError`, `CaseAgentBrief*`, `ContactSubmission`, `OutboundMessage`, `TherapistLead`, `CompanyExpense`, `ExpenseCategory`, `Exercise`, `Patient`, `Injury`, `WorkoutSession`, `AppointmentSchedule`, `TherapistProfile`, `QuotaLimit`, `TherapistLocation`, `Transaction`, `TransactionCategory`, `Template`, `User`, `Notification`, `FileUsage`, export request models ×4, `AccountActivationToken`.

**Gates:** `downloadDatabaseBackup`, `runCatalogSeeder`.

**Gap:** Blog policies exist on disk but are **not** `Gate::policy`-registered — fix when building Blog API.

**Tenant rule:** case/session/export guards must keep `injuries.therapist_id === actingTherapistId` (patient-user alone is not enough). EncryptedId ≠ authz.

---

## 7. Recommended React batch order (ranked)

| Order | Batch | First concrete targets | Risk |
|------:|-------|------------------------|------|
| 1 | **A** | Auth (login/2FA/reset/activate) + shell + role dashboards | Foundation |
| 2 | **B** | Physio `PatientsList` read + Admin `Patients`/`Therapists` read lists | Low write |
| 3 | **C** | Create/edit modals on those lists (+ Admin patient/therapist detail writes) | Medium |
| 4 | **D** | Notifications (3 panels) + Physio Settings tabs + Subscription page + badges | Medium |
| 5 | **E** | Appointments + FullCalendar + booking modal | High UI |
| 6 | **F0–F1** | Patient profile + cases list/create | High clinical start |
| 7 | **F2–F5** | Case detail → session panel → treatment → payments → exercise log | Highest |
| 8 | **G** | Medical history, subjective, SurveyJS templates + fill | Highest specialized |
| 9 | **H** | Physio/Admin analytics, income, exports/PDF, Chart.js | Medium |
| 10 | Exercises library (Admin+Physio) | Extend `/physio-api`/`admin-api` | Medium |
| 11 | **I** | Patient portal pages | Medium (reuse EncId patterns) |
| 12 | Admin finance / plans / leads / storage / seeds / errors | After core Physio | Medium–low product risk |
| 13 | **J** | Public site + Blog — Blade live; quiet design-locked React later | See [6-public-site-quiet-transfer-plan.md](./6-public-site-quiet-transfer-plan.md); J0 freeze OK in parallel; not panel cutover |

**Spike (Phase 2):** smallest end-to-end = Authenticated Physio **Patients list read-only** (Batch B) after Auth shell (A).

---

## 8. Counts (inventory completeness)

| Area | Count |
|------|------:|
| Admin custom Filament Pages | 27 |
| Admin Blog Resource pages | 6 |
| Physio Pages (incl. patient-folder + EditTemplate) | 20 |
| Patient Pages | 5 |
| Public Filament Pages | 0 |
| Distinct page-mounted Livewire islands (Admin+Physio+Patient) | ~35+ |
| Panel-shell Livewire (`app/Livewire` + meters) | ~8 |
| Existing dedicated JSON library endpoints | 4 (+ exports/downloads) |
| `Gate::policy` registrations | 33 (+ 2 Gates) |

---

## 9. How to use this doc

For each row when starting a batch:

1. Confirm Actions/Services still match (grep page + concerns).
2. Add thin API controller → **existing Action** (no domain rewrite).
3. `authorize` + EncryptedId decode + tenant guard.
4. Build React page; ship under `/app/...` strangler URL.
5. Delete Filament/Livewire only after parity.

Update this checklist’s **API** column from `needs` → `exists` as endpoints land.
