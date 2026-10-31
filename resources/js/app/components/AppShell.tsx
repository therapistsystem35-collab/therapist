import { Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../lib/auth/AuthContext';
import type { PanelTheme } from '../lib/theme/tokens';
import { PanelShell } from './layout/PanelShell';
import { Loading } from './ui';

function panelFromRole(role: string | null | undefined): PanelTheme {
    if (role === 'admin' || role === 'patient') {
        return role;
    }

    // API role is `therapist`; theme panel key is `physio`.
    return 'physio';
}

export function AppShell() {
    const { user, status } = useAuth();
    const location = useLocation();
    const isAuthSurface = location.pathname === '/login' || location.pathname === '/two-factor';
    const panel = isAuthSurface ? 'physio' : panelFromRole(user?.role);

    if (isAuthSurface) {
        return (
            <div className="tl-app tl-app--auth min-h-screen" data-panel="physio">
                <main className="tl-auth-main">
                    {status === 'loading' ? (
                        <div className="flex min-h-[40vh] items-center justify-center">
                            <Loading label="Checking session…" />
                        </div>
                    ) : (
                        <Outlet />
                    )}
                </main>
            </div>
        );
    }

    if (status === 'loading') {
        return (
            <div className="tl-app min-h-screen" data-panel={panel}>
                <div className="flex min-h-screen items-center justify-center">
                    <Loading label="Checking session…" />
                </div>
            </div>
        );
    }

    return (
        <div className="tl-app" data-panel={panel}>
            <PanelShell panel={panel} />
        </div>
    );
}
