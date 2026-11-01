import { createBrowserRouter } from 'react-router-dom';
import { AdminShell } from './shells/AdminShell';
import { PhysioShell } from './shells/PhysioShell';
import { PatientShell } from './shells/PatientShell';
import { NotMigrated } from './pages/_preview/NotMigrated';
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
    { path: '/admin-dashboard', element: <AdminShell />, children: [...notMigrated] },
    { path: '/physio-dashboard', element: <PhysioShell />, children: [...notMigrated] },
    { path: '/patient-dashboard', element: <PatientShell />, children: [...notMigrated] },
    // Phase 1.7 dev-only showcase of the shared components (/next/_components). Lazy + DEV-gated:
    // never part of production builds.
    ...(import.meta.env.DEV
      ? [{ path: '/_components', lazy: async () => ({ Component: (await import('./pages/_dev/ComponentsShowcase')).ComponentsShowcase }) }]
      : []),
  ],
  { basename: spaConfig().basename },
);
