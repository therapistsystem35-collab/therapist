/**
 * Role guards mirroring panel middleware:
 * EnsureUserIsAdmin, EnsureUserIsPhysioTherapist (+ subscription guard), EnsureUserIsPatient.
 *
 * The server already enforces the same middleware on the panel host routes and on every /api group,
 * so this guard only handles what happens later in the browser: the session expiring (→ login)
 * or the account no longer matching the panel (→ that account's own panel).
 */
import type { ReactNode } from 'react';
import { useEffect } from 'react';
import { isAxiosError } from 'axios';
import { useMe } from './useMe';
import type { Panel } from '../spaConfig';
import { clearSessionUiPrefs } from '../uiPrefs/sessionStore';

/** Panel roots; the login page redirects by role from here. */
const PANEL_HOME: Record<Panel, string> = {
  admin: '/admin-dashboard',
  physio: '/physio-dashboard',
  patient: '/patient-dashboard',
};

export function RequirePanel({ panel, children }: { panel: Panel; children: ReactNode }) {
  const { data: me, error, isPending } = useMe();
  const unauthenticated = isAxiosError(error) && error.response?.status === 401;
  const wrongPanel = me !== undefined && me.panel !== panel;

  useEffect(() => {
    if (unauthenticated) {
      clearSessionUiPrefs();
      window.location.assign('/login');
    } else if (wrongPanel) {
      window.location.assign(me?.panel ? PANEL_HOME[me.panel] : '/login');
    }
  }, [unauthenticated, wrongPanel, me?.panel]);

  // While loading or leaving, render nothing: the CSS gate loader stays on screen.
  if (isPending || unauthenticated || wrongPanel) {
    return null;
  }

  return <>{children}</>;
}
