/**
 * Style-registry bundles per page — exact mirror of
 *   app/Filament/Physio/Support/PhysioStyleRegistry.php
 *   app/Filament/Admin/Support/AdminStyleRegistry.php
 * (Patient has no registry.) Paths are relative to /public, like the PHP registries.
 *
 * Physio's always-first daily-briefing.css lives in styles/physio.css (it directly follows the
 * panel list today), so it is not repeated here.
 *
 * Note: the PHP side dedupes with array_unique (first copy wins), so form-modal.css is NOT
 * always last — on the patient pages mobile-flow / case CSS come after it. Keep that.
 */

const FORM_MODAL = 'css/filament/form-modal.css';
const PCD = 'css/filament/Physio/physio-pcd-components.css';

const PHYSIO = {
  dashboard: 'css/filament/Physio/Pages/dashboard.css',
  pcd: PCD,
  modals: FORM_MODAL,
  mobileFlow: 'css/filament/Physio/Patient/mobile-flow.css',
  caseFull: 'css/filament/Physio/Patient/patientCaseDetail.css',
} as const;

const PHYSIO_CASE_AGENT_BRIEF = 'css/filament/Physio/Patient/case-agent-brief.css';

type PhysioBundle = keyof typeof PHYSIO;

/** Physio page classes, by short class name (app/Filament/Physio/**). */
export type PhysioPage =
  | 'Dashboard'
  | 'Analysis'
  | 'PatientsList'
  | 'PatientProfile'
  | 'PatientCases'
  | 'PatientSubjectiveInfo'
  | 'PatientMedicalHistory'
  | 'PatientAppointmentsChain'
  | 'PatientCaseDetail'
  | 'PatientCaseDocuments'
  | 'PatientSessionDetail'
  | 'Appointments'
  | 'Settings'
  | 'Exercises'
  | 'ExerciseDetails'
  | 'TemplatesList'
  | 'Subscription'
  | 'IncomeStatement'
  | 'EditTemplate'
  | 'Notifications';

const PHYSIO_PATIENT_CHROME: PhysioBundle[] = ['pcd', 'modals', 'mobileFlow'];

function physioBundlesFor(page: PhysioPage): PhysioBundle[] {
  switch (page) {
    case 'Dashboard':
      return ['dashboard'];
    case 'Analysis':
      return ['pcd'];
    case 'PatientsList':
    case 'PatientProfile':
    case 'PatientCases':
    case 'PatientSubjectiveInfo':
    case 'PatientMedicalHistory':
    case 'PatientAppointmentsChain':
      return PHYSIO_PATIENT_CHROME;
    case 'PatientCaseDetail':
    case 'PatientCaseDocuments':
    case 'PatientSessionDetail':
      return [...PHYSIO_PATIENT_CHROME, 'caseFull'];
    default:
      return ['pcd', 'modals'];
  }
}

/** Same list as PhysioStyleRegistry::resolve($page), minus daily-briefing.css (see top). */
export function physioBundleStyles(page: PhysioPage): string[] {
  const bundles = physioBundlesFor(page);
  const paths = [...bundles.map((b) => PHYSIO[b]), FORM_MODAL];

  if (bundles.includes('caseFull')) {
    paths.push(PHYSIO_CASE_AGENT_BRIEF);
  }

  return unique(paths);
}

const ADMIN = {
  dashboard: 'css/filament/Admin/Pages/admin-dashboard.css',
  pcd: PCD,
  modals: FORM_MODAL,
  blog: 'css/filament/Admin/Pages/blog.css',
} as const;

type AdminBundle = keyof typeof ADMIN;

/** Admin page classes, by short class name (app/Filament/Admin/**). Blog = any Blog* resource page. */
export type AdminPage =
  | 'Dashboard'
  | 'Therapists'
  | 'TherapistDetails'
  | 'Patients'
  | 'PatientDetail'
  | 'SubscriptionPlans'
  | 'SubscriptionPlansViewMode'
  | 'Billing'
  | 'Blog'
  | 'Analytics'
  | 'AiUsage'
  | 'Admins'
  | 'CaseBriefLimits'
  | 'CompanyExpenses'
  | 'ContactSubmissions'
  | 'Exercises'
  | 'ExerciseDetails'
  | 'ExerciseLibraryImport'
  | 'Leads'
  | 'Notifications'
  | 'PlanDetails'
  | 'Seeds'
  | 'StoragePage'
  | 'SystemActivity'
  | 'SystemErrors'
  | 'SystemSettings'
  | 'Templates'
  | 'WhishPay';

function adminBundlesFor(page: AdminPage): AdminBundle[] {
  switch (page) {
    case 'Blog':
      return ['pcd', 'modals', 'blog'];
    case 'Dashboard':
    case 'Therapists':
    case 'TherapistDetails':
    case 'Patients':
    case 'PatientDetail':
    case 'SubscriptionPlans':
    case 'SubscriptionPlansViewMode':
    case 'Billing':
      return ['dashboard', 'pcd', 'modals'];
    default:
      return ['pcd', 'modals'];
  }
}

/** Same list as AdminStyleRegistry::resolve($page). */
export function adminBundleStyles(page: AdminPage): string[] {
  return unique(adminBundlesFor(page).map((b) => ADMIN[b]));
}

function unique(paths: string[]): string[] {
  return [...new Set(paths)];
}
