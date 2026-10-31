import { Link, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../lib/auth/AuthContext';
import type { PanelTheme } from '../lib/theme/tokens';
import { AppNav } from './layout/AppNav';
import { Badge, Button, Loading } from './ui';

function panelFromRole(role: string | null | undefined): PanelTheme {
    if (role === 'admin' || role === 'patient') {
        return role;
    }

    // API role is `therapist`; theme panel key is `physio`.
    return 'physio';
}

export function AppShell() {
    const { user, status, logout } = useAuth();
    const location = useLocation();
    const isAuthSurface =
        location.pathname === '/login' || location.pathname === '/two-factor';
    const panel = panelFromRole(user?.role);

    return (
        <div className="tl-app min-h-screen" data-panel={panel}>
            <header className="border-b border-tl-border bg-tl-surface shadow-tl-xs">
                <div className="mx-auto flex max-w-tl-content flex-wrap items-center justify-between gap-tl-inline px-tl-page-x py-3">
                    <div className="flex items-center gap-4">
                        <Link to="/" className="text-sm font-semibold tracking-tight text-tl-text">
                            TheraLink
                        </Link>
                        {!isAuthSurface ? <AppNav /> : null}
                    </div>
                    <div className="flex items-center gap-2 text-xs text-tl-muted">
                        {status === 'loading' ? <Loading label="Session…" /> : null}
                        {status === 'authenticated' && user ? (
                            <>
                                <span className="hidden sm:inline">{user.name}</span>
                                <Badge tone="neutral">{user.role ?? 'user'}</Badge>
                                <Button
                                    variant="ghost"
                                    className="!px-2 !py-1 text-xs"
                                    onClick={() => {
                                        void logout().then(() => {
                                            window.location.assign('/app/login');
                                        });
                                    }}
                                >
                                    Sign out
                                </Button>
                            </>
                        ) : null}
                        {status === 'guest' && !isAuthSurface ? (
                            <Link to="/login" className="text-tl-accent hover:underline">
                                Sign in
                            </Link>
                        ) : null}
                    </div>
                </div>
            </header>
            <main className="relative mx-auto max-w-tl-content px-tl-page-x py-tl-page-y">
                <Outlet />
            </main>
        </div>
    );
}
