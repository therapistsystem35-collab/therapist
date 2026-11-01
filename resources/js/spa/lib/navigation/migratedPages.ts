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
  '/admin-dashboard/plan-details',
  '/admin-dashboard/billing',
  '/admin-dashboard/whish-pay',
  '/admin-dashboard/company-expenses',
  '/admin-dashboard/analytics',
  '/admin-dashboard/contact-submissions',
  '/admin-dashboard/storage',
  '/admin-dashboard/system-activity',
  '/admin-dashboard/system-errors',
  '/admin-dashboard/settings',
  '/admin-dashboard/seeds',
  '/admin-dashboard/blog-posts',
  '/admin-dashboard/blog-posts/create',
  '/admin-dashboard/blog-posts/:postId/edit',
  '/admin-dashboard/blog-categories',
  '/admin-dashboard/blog-categories/create',
  '/admin-dashboard/blog-categories/:categoryId/edit',
  '/admin-dashboard/notifications',
  '/patient-dashboard',
  '/patient-dashboard/profile',
  '/patient-dashboard/notifications',
  '/patient-dashboard/therapist/:encryptedPatientId',
  '/patient-dashboard/case/:encryptedInjuryId',
  '/patient-dashboard/book-appointment',
];
