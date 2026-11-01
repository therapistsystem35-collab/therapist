/**
 * Pages already served by React (plan Phase 1.5 + page loop step 9).
 *
 * Every link inside the SPA goes through <PanelLink> / panelHref(): a path listed here stays in React
 * (`/next/...` during the preview), anything else is a full page load to today's Filament URL. So the
 * sidebar can list every page from day one and navigation always works.
 *
 * When a page is done: add its route in router.tsx AND its path pattern here (same pattern, without
 * the basename; `:param` segments allowed, e.g. '/patient-dashboard/case/:id').
 */
export const MIGRATED_PAGES: readonly string[] = [
  '/admin-dashboard',
  '/admin-dashboard/admins',
  '/admin-dashboard/therapists',
  '/admin-dashboard/therapist-details',
  '/admin-dashboard/patients',
  '/admin-dashboard/patient-detail',
  '/admin-dashboard/exercises',
  '/admin-dashboard/exercise-details',
  '/admin-dashboard/exercise-library-import',
  '/admin-dashboard/templates',
  '/admin-dashboard/subscription-plans',
  '/admin-dashboard/subscription-plans/view-mode',
  '/admin-dashboard/notifications',
  '/patient-dashboard',
  '/patient-dashboard/profile',
  '/patient-dashboard/notifications',
  '/patient-dashboard/therapist/:encryptedPatientId',
  '/patient-dashboard/case/:encryptedInjuryId',
  '/patient-dashboard/book-appointment',
];
