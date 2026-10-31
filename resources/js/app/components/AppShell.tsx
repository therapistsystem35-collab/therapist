import { Link, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../lib/auth/AuthContext';
import { AppNav } from './layout/AppNav';
import { Badge, Button, Loading } from './ui';

export function AppShell() {
    const { user, status, logout } = useAuth();
    const location = useLocation();
    const isAuthSurface =
        location.pathname === '/login' || location.pathname === '/two-factor';

    return (
        <div className="min-h-screen bg-zinc-50 font-sans text-zinc-900">
            <header className="border-b border-zinc-200 bg-white">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div className="flex items-center gap-4">
                        <Link to="/" className="text-sm font-semibold tracking-tight">
                            TheraLink
                        </Link>
                        {!isAuthSurface ? <AppNav /> : null}
                    </div>
                    <div className="flex items-center gap-2 text-xs text-zinc-500">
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
                            <Link to="/login" className="text-sky-700 hover:underline">
                                Sign in
                            </Link>
                        ) : null}
                    </div>
                </div>
            </header>
            <main className="relative mx-auto max-w-6xl px-4 py-8">
                <Outlet />
            </main>
        </div>
    );
}
