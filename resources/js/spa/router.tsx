import { createBrowserRouter } from 'react-router-dom';
import { AdminShell } from './shells/AdminShell';
import { PhysioShell } from './shells/PhysioShell';
import { PatientShell } from './shells/PatientShell';
import { AuthLayout } from './shells/AuthLayout';
import { LoginPage } from './pages/auth/LoginPage';
import { ActivatePage, ConfirmPasswordPage, ForgotPasswordPage, ResetPasswordPage, TwoFactorChallengePage, VerifyEmailPage, VerifyResetOtpPage } from './pages/auth/AuthPages';
import { BookingFlow } from './pages/booking/BookingFlow';
import { AppointmentLinkPage } from './pages/public/AppointmentLinkPage';
import { ErrorPage } from './pages/public/ErrorPage';
import { ExerciseSharePage } from './pages/public/ExerciseSharePage';
import { BookingManage } from './pages/booking/BookingManage';
import { AdminDashboard } from './pages/admin/Dashboard';
import { AdminsPage } from './pages/admin/Admins';
import { TherapistsPage } from './pages/admin/Therapists';
import { TherapistDetailsPage } from './pages/admin/TherapistDetails';
import { PatientsPage } from './pages/admin/Patients';
import { PatientDetailPage } from './pages/admin/PatientDetail';
import { ExercisesPage } from './pages/admin/Exercises';
import { ExerciseDetailsPage } from './pages/admin/ExerciseDetails';
import { ExerciseLibraryImportPage } from './pages/admin/ExerciseLibraryImport';
import { TemplatesPage } from './pages/admin/Templates';
import { SubscriptionPlansPage } from './pages/admin/SubscriptionPlans';
import { SubscriptionPlansViewModePage } from './pages/admin/SubscriptionPlansViewMode';
import { PlanDetailsPage } from './pages/admin/PlanDetails';
import { BillingPage } from './pages/admin/Billing';
import { WhishPayPage } from './pages/admin/WhishPay';
import { CompanyExpensesPage } from './pages/admin/CompanyExpenses';
import { AnalyticsPage } from './pages/admin/Analytics';
import { AiUsagePage } from './pages/admin/AiUsage';
import { CaseBriefLimitsPage } from './pages/admin/CaseBriefLimits';
import { LeadsPage } from './pages/admin/Leads';
import { ContactSubmissionsPage } from './pages/admin/ContactSubmissions';
import { StoragePage } from './pages/admin/Storage';
import { SystemActivityPage } from './pages/admin/SystemActivity';
import { SystemErrorsPage } from './pages/admin/SystemErrors';
import { SystemSettingsPage } from './pages/admin/SystemSettings';
import { SeedsPage } from './pages/admin/Seeds';
import { BlogPostsPage } from './pages/admin/BlogPosts';
import { BlogPostFormPage } from './pages/admin/BlogPostForm';
import { BlogCategoriesPage, BlogCategoryFormPage } from './pages/admin/BlogCategories';
import { NotMigrated } from './pages/_preview/NotMigrated';
import { ExerciseDetailsPage as PhysioExerciseDetailsPage } from './pages/physio/ExerciseDetails';
import { ExercisesPage as PhysioExercisesPage } from './pages/physio/Exercises';
import { SettingsPage as PhysioSettingsPage } from './pages/physio/Settings';
import { SubscriptionPage as PhysioSubscriptionPage } from './pages/physio/Subscription';
import { PhysioAnalysisPage } from './pages/physio/AnalysisPage';
import { AppointmentsPage } from './pages/physio/AppointmentsPage';
import { PhysioDashboardPage } from './pages/physio/DashboardPage';
import { IncomeStatementPage } from './pages/physio/IncomeStatementPage';
import { PhysioPatientsPage } from './pages/physio/Patients';
import { TemplatesPage as PhysioTemplatesPage } from './pages/physio/Templates';
import { AppointmentsChainPage } from './pages/physio/patients/AppointmentsChainPage';
import { PatientProfilePage } from './pages/physio/patients/PatientProfilePage';
import { CaseDocumentsPage } from './pages/physio/patients/CaseDocumentsPage';
import { PatientCasesPage } from './pages/physio/patients/PatientCasesPage';
import { SubjectiveInfoPage } from './pages/physio/patients/SubjectiveInfoPage';
import { ProfilePage } from './pages/patient/ProfilePage';
import { HomePage } from './pages/patient/HomePage';
import { TherapistDetailPage } from './pages/patient/TherapistDetailPage';
import { CaseDetailPage } from './pages/patient/CaseDetailPage';
import { BookAppointmentPage } from './pages/patient/BookAppointmentPage';
import { NotificationsPage } from './pages/shared/NotificationsPage';
import { spaConfig } from './lib/spaConfig';

/**
 * All routes, one per Filament page. Paths mirror today's URLs exactly
 * (`/next/physio-dashboard/patients` ↔ `/physio-dashboard/patients`).
 * Pages are added here as they are migrated (Phase 2 loop) AND listed in
 * lib/navigation/migratedPages.ts; links go through <PanelLink>, so pages not migrated
 * yet open their old Filament URL. Any other /next URL inside a panel renders the shell
 * with <NotMigrated> (link to the Filament page).
 *
 * basename comes from the server (SpaController → window.__theralinkSpa): '/next' in the
 * preview, '' after cutover (plan Phase 1.5 / Phase 7).
 */
const notMigrated = [
  { index: true, element: <NotMigrated /> },
  { path: '*', element: <NotMigrated /> },
];

export const router = createBrowserRouter(
  [
    { path: '/login', element: <AuthLayout />, children: [{ index: true, element: <LoginPage /> }] },
    { path: '/forgot-password', element: <AuthLayout />, children: [{ index: true, element: <ForgotPasswordPage /> }] },
    { path: '/verify-reset-otp', element: <AuthLayout />, children: [{ index: true, element: <VerifyResetOtpPage /> }] },
    { path: '/reset-password/:token', element: <AuthLayout />, children: [{ index: true, element: <ResetPasswordPage /> }] },
    { path: '/two-factor-challenge', element: <AuthLayout />, children: [{ index: true, element: <TwoFactorChallengePage /> }] },
    { path: '/activate/:token', element: <AuthLayout />, children: [{ index: true, element: <ActivatePage /> }] },
    { path: '/user/confirm-password', element: <AuthLayout />, children: [{ index: true, element: <ConfirmPasswordPage /> }] },
    { path: '/email/verify', element: <AuthLayout />, children: [{ index: true, element: <VerifyEmailPage /> }] },
    { path: '/book/:slug/:step?', element: <BookingFlow /> },
    { path: '/map/:code', element: <AppointmentLinkPage purpose="map" /> },
    { path: '/contact/:code', element: <AppointmentLinkPage purpose="contact" /> },
    { path: '/e/:token', element: <ExerciseSharePage /> },
    { path: '/errors/:code', element: <ErrorPage /> },
    { path: '/booking/:token/cancel/:kind', element: <BookingManage /> },
    { path: '/booking/:token', element: <BookingManage /> },
    {
      path: '/admin-dashboard',
      element: <AdminShell />,
      children: [
        { index: true, element: <AdminDashboard /> },
        { path: 'admins', element: <AdminsPage /> },
        { path: 'therapists', element: <TherapistsPage /> },
        { path: 'therapist-details', element: <TherapistDetailsPage /> },
        { path: 'patients', element: <PatientsPage /> },
        { path: 'patient-detail', element: <PatientDetailPage /> },
        { path: 'exercises', element: <ExercisesPage /> },
        { path: 'exercise-details', element: <ExerciseDetailsPage /> },
        { path: 'exercise-library-import', element: <ExerciseLibraryImportPage /> },
        { path: 'templates', element: <TemplatesPage /> },
        { path: 'subscription-plans', element: <SubscriptionPlansPage /> },
        { path: 'subscription-plans/view-mode', element: <SubscriptionPlansViewModePage /> },
        { path: 'plan-details', element: <PlanDetailsPage /> },
        { path: 'billing', element: <BillingPage /> },
        { path: 'whish-pay', element: <WhishPayPage /> },
        { path: 'company-expenses', element: <CompanyExpensesPage /> },
        { path: 'analytics', element: <AnalyticsPage /> },
        { path: 'ai-usage', element: <AiUsagePage /> },
        { path: 'ai-brief-limits', element: <CaseBriefLimitsPage /> },
        { path: 'leads', element: <LeadsPage /> },
        { path: 'contact-submissions', element: <ContactSubmissionsPage /> },
        { path: 'storage', element: <StoragePage /> },
        { path: 'system-activity', element: <SystemActivityPage /> },
        { path: 'system-errors', element: <SystemErrorsPage /> },
        { path: 'settings', element: <SystemSettingsPage /> },
        { path: 'seeds', element: <SeedsPage /> },
        { path: 'blog-posts', element: <BlogPostsPage /> },
        { path: 'blog-posts/create', element: <BlogPostFormPage /> },
        { path: 'blog-posts/:postId/edit', element: <BlogPostFormPage /> },
        { path: 'blog-categories', element: <BlogCategoriesPage /> },
        { path: 'blog-categories/create', element: <BlogCategoryFormPage /> },
        { path: 'blog-categories/:categoryId/edit', element: <BlogCategoryFormPage /> },
        { path: 'notifications', element: <NotificationsPage /> },
        { path: '*', element: <NotMigrated /> },
      ],
    },
    {
      path: '/physio-dashboard',
      element: <PhysioShell />,
      children: [
        { index: true, element: <PhysioDashboardPage /> },
        { path: 'income-statement', element: <IncomeStatementPage /> },
        { path: 'analysis', element: <PhysioAnalysisPage /> },
        { path: 'notifications', element: <NotificationsPage /> },
        { path: 'subscription', element: <PhysioSubscriptionPage /> },
        { path: 'settings', element: <PhysioSettingsPage /> },
        { path: 'exercises/details', element: <PhysioExerciseDetailsPage /> },
        { path: 'exercises', element: <PhysioExercisesPage /> },
        { path: 'templates', element: <PhysioTemplatesPage /> },
        { path: 'patients/profile', element: <PatientProfilePage /> },
        { path: 'patients', element: <PhysioPatientsPage /> },
        { path: 'patients/subjective-info', element: <SubjectiveInfoPage /> },
        { path: 'patients/cases', element: <PatientCasesPage /> },
        { path: 'patients/case-documents', element: <CaseDocumentsPage /> },
        { path: 'patients/appointments', element: <AppointmentsChainPage /> },
        { path: 'appointments', element: <AppointmentsPage /> },
        ...notMigrated,
      ],
    },
    {
      path: '/patient-dashboard',
      element: <PatientShell />,
      children: [
        { index: true, element: <HomePage /> },
        { path: 'profile', element: <ProfilePage /> },
        { path: 'notifications', element: <NotificationsPage /> },
        { path: 'therapist/:encryptedPatientId', element: <TherapistDetailPage /> },
        { path: 'case/:encryptedInjuryId', element: <CaseDetailPage /> },
        { path: 'book-appointment', element: <BookAppointmentPage /> },
        { path: '*', element: <NotMigrated /> },
      ],
    },
    // Phase 1.7 dev-only showcase of the shared components (/next/_components). Lazy + DEV-gated:
    // never part of production builds.
    ...(import.meta.env.DEV
      ? [{ path: '/_components', lazy: async () => ({ Component: (await import('./pages/_dev/ComponentsShowcase')).ComponentsShowcase }) }]
      : []),
  ],
  { basename: spaConfig().basename },
);
