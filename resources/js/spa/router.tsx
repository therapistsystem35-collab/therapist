import { createBrowserRouter } from 'react-router-dom';
import { AdminShell } from './shells/AdminShell';
import { PhysioShell } from './shells/PhysioShell';
import { PatientShell } from './shells/PatientShell';
import { AuthLayout } from './shells/AuthLayout';
import { LoginPage } from './pages/auth/LoginPage';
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
    { path: '/physio-dashboard', element: <PhysioShell />, children: [...notMigrated] },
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
