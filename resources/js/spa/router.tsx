import type { ComponentType } from 'react';
import { createBrowserRouter, type RouteObject } from 'react-router-dom';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { PanelShell } from './shells/PanelShell';
import { AuthLayout } from './shells/AuthLayout';
import { NotFoundPage, RouteErrorPage } from './pages/shared/RouteErrorPage';
import { isChunkLoadError, reloadForNewDeploy } from './lib/navigation/staleChunk';
import { spaConfig } from './lib/spaConfig';
import { appQueryClient } from './lib/api/queryClient';

/** A chunk that 404s after a deploy reloads the page once; otherwise the error reaches the errorElement. */
async function importPage<T>(load: () => Promise<T>): Promise<T> {
  try {
    return await load();
  } catch (error) {
    if (isChunkLoadError(error) && reloadForNewDeploy()) {
      return new Promise<T>(() => undefined);
    }
    throw error;
  }
}

/**
 * Lazy route for a page module's named export. Each page is its own chunk, so a portal
 * downloads only the pages it opens (FullCalendar, Chart.js, SurveyJS stay off `main`).
 */
function page<K extends string>(load: () => Promise<Record<K, ComponentType>>, name: K) {
  return async () => ({ Component: (await importPage(load))[name] });
}

/**
 * Starts the case page's two reads while its chunk downloads, beside /me and /shell instead of after them.
 * Same keys and functions as useCaseDetail / useCaseDocuments, so the page finds them in flight. A failure stays
 * quiet here (the page's own read reports it); a 401 still reaches the API client's login redirect.
 */
async function prefetchCasePage(load: () => Promise<typeof import('./lib/api/physio/cases')>) {
  const queryClient = appQueryClient();
  const params = new URLSearchParams(window.location.search);
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  if (patientId === '' || caseId === '') return;
  const {caseDetailQuery, caseDocumentsQuery} = await load();
  void queryClient.prefetchQuery({ ...caseDetailQuery(patientId, caseId), meta: { quiet: true } });
  void queryClient.prefetchQuery({ ...caseDocumentsQuery(patientId, caseId), meta: { quiet: true } });
}

/**
 * Starts the physio home's read while its chunk downloads, the same way as prefetchCasePage. Only when the document
 * was opened on the home page: that first load is the waterfall (entry → shell → page chunk → data) this removes.
 */
async function prefetchPhysioDashboard(load: () => Promise<typeof import('./lib/api/physio/dashboard')>) {
  if (window.location.pathname.replace(/\/+$/, '') !== '/physio-dashboard') return;
  const { physioDashboardQuery } = await load();
  void appQueryClient().prefetchQuery({ ...physioDashboardQuery(), meta: { quiet: true } });
}

/** First load of a lazy page inside a shell: the shell paints, the content area waits. */
function PageFallback() {
  return <SectionOverlay show variant="spinner" />;
}

/** Hosts without a shell (auth, booking, public) paint nothing until the page chunk arrives. */
function BlankFallback() {
  return null;
}

/**
 * One route table. Paths are the live panel URLs (`/physio-dashboard/patients`).
 * basename comes from the server (SpaController → window.__theralinkSpa) and is empty.
 *
 * The shell of the served panel is preloaded by main.tsx before the first render (shells/PanelShell.tsx), so it
 * still starts its shell-data request at once. Pages sit under a pathless route whose HydrateFallback renders inside the shell's <Outlet /> (React Router renders the
 * fallback in place of the nearest route that has one). The same route's errorElement and `*`
 * child keep a crashed page or an unknown panel URL inside the shell; the root route catches the rest.
 */
const routes: RouteObject[] = [
    {
      element: <AuthLayout />,
      HydrateFallback: BlankFallback,
      children: [
        { path: '/login', lazy: page(() => import('./pages/auth/LoginPage'), 'LoginPage') },
        { path: '/forgot-password', lazy: page(() => import('./pages/auth/AuthPages'), 'ForgotPasswordPage') },
        { path: '/verify-reset-otp', lazy: page(() => import('./pages/auth/AuthPages'), 'VerifyResetOtpPage') },
        { path: '/reset-password/:token', lazy: page(() => import('./pages/auth/AuthPages'), 'ResetPasswordPage') },
        { path: '/two-factor-challenge', lazy: page(() => import('./pages/auth/AuthPages'), 'TwoFactorChallengePage') },
        { path: '/activate/:token', lazy: page(() => import('./pages/auth/AuthPages'), 'ActivatePage') },
        { path: '/user/confirm-password', lazy: page(() => import('./pages/auth/AuthPages'), 'ConfirmPasswordPage') },
        { path: '/email/verify', lazy: page(() => import('./pages/auth/AuthPages'), 'VerifyEmailPage') },
      ],
    },
    { path: '/book/:slug/:step?', HydrateFallback: BlankFallback, lazy: page(() => import('./pages/booking/BookingFlow'), 'BookingFlow') },
    {
      path: '/map/:code',
      HydrateFallback: BlankFallback,
      lazy: async () => {
        const { AppointmentLinkPage } = await importPage(() => import('./pages/public/AppointmentLinkPage'));
        return { element: <AppointmentLinkPage purpose="map" /> };
      },
    },
    {
      path: '/contact/:code',
      HydrateFallback: BlankFallback,
      lazy: async () => {
        const { AppointmentLinkPage } = await importPage(() => import('./pages/public/AppointmentLinkPage'));
        return { element: <AppointmentLinkPage purpose="contact" /> };
      },
    },
    { path: '/e/:token', HydrateFallback: BlankFallback, lazy: page(() => import('./pages/public/ExerciseSharePage'), 'ExerciseSharePage') },
    { path: '/booking/:token/change', HydrateFallback: BlankFallback, lazy: page(() => import('./pages/booking/BookingManage'), 'BookingManage') },
    { path: '/booking/:token/cancel/:kind', HydrateFallback: BlankFallback, lazy: page(() => import('./pages/booking/BookingManage'), 'BookingManage') },
    { path: '/booking/accept/:token', HydrateFallback: BlankFallback, lazy: page(() => import('./pages/booking/BookingManage'), 'BookingManage') },
    { path: '/booking/reject/:token', HydrateFallback: BlankFallback, lazy: page(() => import('./pages/booking/BookingManage'), 'BookingManage') },
    { path: '/booking/:token', HydrateFallback: BlankFallback, lazy: page(() => import('./pages/booking/BookingManage'), 'BookingManage') },
    {
      path: '/admin-dashboard',
      element: <PanelShell panel="admin" />,
      children: [
        {
          HydrateFallback: PageFallback,
          errorElement: <RouteErrorPage />,
          children: [
            { index: true, lazy: page(() => import('./pages/admin/Dashboard'), 'AdminDashboard') },
            { path: 'admins', lazy: page(() => import('./pages/admin/Admins'), 'AdminsPage') },
            { path: 'therapists', lazy: page(() => import('./pages/admin/Therapists'), 'TherapistsPage') },
            { path: 'therapist-details', lazy: page(() => import('./pages/admin/TherapistDetails'), 'TherapistDetailsPage') },
            { path: 'patients', lazy: page(() => import('./pages/admin/Patients'), 'PatientsPage') },
            { path: 'patient-detail', lazy: page(() => import('./pages/admin/PatientDetail'), 'PatientDetailPage') },
            { path: 'exercises', lazy: page(() => import('./pages/admin/Exercises'), 'ExercisesPage') },
            { path: 'exercise-details', lazy: page(() => import('./pages/admin/ExerciseDetails'), 'ExerciseDetailsPage') },
            { path: 'exercise-library-import', lazy: page(() => import('./pages/admin/ExerciseLibraryImport'), 'ExerciseLibraryImportPage') },
            { path: 'assessment-dictionary', lazy: page(() => import('./pages/admin/AssessmentDictionary'), 'AssessmentDictionaryPage') },
            { path: 'templates', lazy: page(() => import('./pages/admin/Templates'), 'TemplatesPage') },
            { path: 'subscription-plans', lazy: page(() => import('./pages/admin/SubscriptionPlans'), 'SubscriptionPlansPage') },
            { path: 'subscription-plans/view-mode', lazy: page(() => import('./pages/admin/SubscriptionPlansViewMode'), 'SubscriptionPlansViewModePage') },
            { path: 'plan-details', lazy: page(() => import('./pages/admin/PlanDetails'), 'PlanDetailsPage') },
            { path: 'billing', lazy: page(() => import('./pages/admin/Billing'), 'BillingPage') },
            { path: 'whish-pay', lazy: page(() => import('./pages/admin/WhishPay'), 'WhishPayPage') },
            { path: 'company-expenses', lazy: page(() => import('./pages/admin/CompanyExpenses'), 'CompanyExpensesPage') },
            { path: 'analytics', lazy: page(() => import('./pages/admin/Analytics'), 'AnalyticsPage') },
            { path: 'ai-usage', lazy: page(() => import('./pages/admin/AiUsage'), 'AiUsagePage') },
            { path: 'ai-brief-limits', lazy: page(() => import('./pages/admin/CaseBriefLimits'), 'CaseBriefLimitsPage') },
            { path: 'leads', lazy: page(() => import('./pages/admin/Leads'), 'LeadsPage') },
            { path: 'contact-submissions', lazy: page(() => import('./pages/admin/ContactSubmissions'), 'ContactSubmissionsPage') },
            { path: 'storage', lazy: page(() => import('./pages/admin/Storage'), 'StoragePage') },
            { path: 'system-activity', lazy: page(() => import('./pages/admin/SystemActivity'), 'SystemActivityPage') },
            { path: 'system-errors', lazy: page(() => import('./pages/admin/SystemErrors'), 'SystemErrorsPage') },
            { path: 'blocked-numbers', lazy: page(() => import('./pages/admin/BlockedNumbers'), 'BlockedNumbersPage') },
            { path: 'whatsapp-messages', lazy: page(() => import('./pages/admin/WhatsAppMessages'), 'WhatsAppMessagesPage') },
            { path: 'settings', lazy: page(() => import('./pages/admin/SystemSettings'), 'SystemSettingsPage') },
            { path: 'seeds', lazy: page(() => import('./pages/admin/Seeds'), 'SeedsPage') },
            { path: 'blog-posts', lazy: page(() => import('./pages/admin/BlogPosts'), 'BlogPostsPage') },
            { path: 'blog-posts/create', lazy: page(() => import('./pages/admin/BlogPostForm'), 'BlogPostFormPage') },
            { path: 'blog-posts/:postId/edit', lazy: page(() => import('./pages/admin/BlogPostForm'), 'BlogPostFormPage') },
            { path: 'blog-posts/authors', lazy: page(() => import('./pages/admin/BlogAuthors'), 'BlogAuthorsPage') },
            { path: 'blog-posts/authors/create', lazy: page(() => import('./pages/admin/BlogAuthors'), 'BlogAuthorFormPage') },
            { path: 'blog-posts/authors/:authorId/edit', lazy: page(() => import('./pages/admin/BlogAuthors'), 'BlogAuthorFormPage') },
            { path: 'blog-categories', lazy: page(() => import('./pages/admin/BlogCategories'), 'BlogCategoriesPage') },
            { path: 'blog-categories/create', lazy: page(() => import('./pages/admin/BlogCategories'), 'BlogCategoryFormPage') },
            { path: 'blog-categories/:categoryId/edit', lazy: page(() => import('./pages/admin/BlogCategories'), 'BlogCategoryFormPage') },
            { path: 'notifications', lazy: page(() => import('./pages/shared/NotificationsPage'), 'NotificationsPage') },
            { path: '*', element: <NotFoundPage /> },
          ],
        },
      ],
    },
    {
      path: '/physio-dashboard',
      element: <PanelShell panel="physio" />,
      children: [
        {
          HydrateFallback: PageFallback,
          errorElement: <RouteErrorPage />,
          children: [
            {
              index: true,
              lazy: () => {
                void prefetchPhysioDashboard(() => import('./lib/api/physio/dashboard')).catch(() => undefined);
                return page(() => import('./pages/physio/DashboardPage'), 'PhysioDashboardPage')();
              },
            },
            { path: 'income-statement', lazy: page(() => import('./pages/physio/IncomeStatementPage'), 'IncomeStatementPage') },
            { path: 'analysis', lazy: page(() => import('./pages/physio/AnalysisPage'), 'PhysioAnalysisPage') },
            { path: 'reminders', lazy: page(() => import('./pages/physio/RemindersPage'), 'RemindersPage') },
            { path: 'notifications', lazy: page(() => import('./pages/shared/NotificationsPage'), 'NotificationsPage') },
            { path: 'subscription', lazy: page(() => import('./pages/physio/Subscription'), 'SubscriptionPage') },
            { path: 'settings', lazy: page(() => import('./pages/physio/Settings'), 'SettingsPage') },
            { path: 'exercises/details', lazy: page(() => import('./pages/physio/ExerciseDetails'), 'ExerciseDetailsPage') },
            { path: 'exercises', lazy: page(() => import('./pages/physio/exercises/PhysioExercisesPage'), 'PhysioExercisesPage') },
            { path: 'templates/create', lazy: page(() => import('./pages/physio/TemplateEditorPage'), 'TemplateEditorPage') },
            { path: 'templates', lazy: page(() => import('./pages/physio/Templates'), 'TemplatesPage') },
            { path: 'library', lazy: page(() => import('./pages/physio/library/PhysioLibraryPage'), 'PhysioLibraryPage') },
            { path: 'patients/medical-history', lazy: page(() => import('./pages/physio/patients/MedicalHistoryPage'), 'MedicalHistoryPage') },
            { path: 'patients/profile', lazy: page(() => import('./pages/physio/patients/PatientProfilePage'), 'PatientProfilePage') },
            { path: 'patients', lazy: page(() => import('./pages/physio/Patients'), 'PhysioPatientsPage') },
            { path: 'patients/subjective-info', lazy: page(() => import('./pages/physio/patients/SubjectiveInfoPage'), 'SubjectiveInfoPage') },
            { path: 'patients/cases', lazy: page(() => import('./pages/physio/patients/PatientCasesPage'), 'PatientCasesPage') },
            {
              path: 'patients/case',
              lazy: () => {
                // Keep the physiotherapy API out of patient and public bundles.
                void prefetchCasePage(() => import('./lib/api/physio/cases')).catch(() => undefined);
                return page(() => import('./pages/physio/patients/CaseDetailPage'), 'CaseDetailPage')();
              },
            },
            { path: 'patients/session', lazy: page(() => import('./pages/physio/patients/PatientSessionPage'), 'PatientSessionPage') },
            { path: 'patients/case-documents', lazy: page(() => import('./pages/physio/patients/CaseDocumentsPage'), 'CaseDocumentsPage') },
            { path: 'patients/appointments', lazy: page(() => import('./pages/physio/patients/AppointmentsChainPage'), 'AppointmentsChainPage') },
            { path: 'appointments', lazy: page(() => import('./pages/physio/AppointmentsPage'), 'AppointmentsPage') },
            { path: '*', element: <NotFoundPage /> },
          ],
        },
      ],
    },
    {
      path: '/patient-dashboard',
      element: <PanelShell panel="patient" />,
      children: [
        {
          HydrateFallback: PageFallback,
          errorElement: <RouteErrorPage />,
          children: [
            { index: true, lazy: page(() => import('./pages/patient/HomePage'), 'HomePage') },
            { path: 'profile', lazy: page(() => import('./pages/patient/ProfilePage'), 'ProfilePage') },
            { path: 'notifications', lazy: page(() => import('./pages/shared/NotificationsPage'), 'NotificationsPage') },
            { path: 'therapist/:encryptedPatientId', lazy: page(() => import('./pages/patient/TherapistDetailPage'), 'TherapistDetailPage') },
            { path: 'case/:encryptedInjuryId', lazy: page(() => import('./pages/patient/CaseDetailPage'), 'CaseDetailPage') },
            { path: 'care', lazy: page(() => import('./pages/patient/HomePage'), 'CarePage') },
            { path: 'visits', lazy: page(() => import('./pages/patient/BookAppointmentPage'), 'VisitsPage') },
            { path: 'online-booking', lazy: page(() => import('./pages/patient/BookAppointmentPage'), 'OnlineBookingPage') },
            { path: 'book-appointment', lazy: page(() => import('./pages/patient/BookAppointmentPage'), 'BookAppointmentPage') },
            { path: '*', element: <NotFoundPage /> },
          ],
        },
      ],
    },
    // Dev-only showcase of the shared components (/_components). Lazy and gated on Vite dev.
    ...(import.meta.env.DEV
      ? [{ path: '/_components', HydrateFallback: BlankFallback, lazy: page(() => import('./pages/_dev/ComponentsShowcase'), 'ComponentsShowcase') }]
      : []),
];

export const router = createBrowserRouter(
  [{ errorElement: <RouteErrorPage fullPage />, children: [...routes, { path: '*', element: <NotFoundPage fullPage /> }] }],
  { basename: spaConfig().basename },
);
